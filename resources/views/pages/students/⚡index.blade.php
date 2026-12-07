<?php

use App\Models\ClassGroup;
use App\Models\Student;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Title('Students')] class extends Component {
    use WithPagination;
    use WithFileUploads;

    public ?int $studentId = null;
    public string $name = '';
    public string $birth_date = '';
    public ?int $class_group_id = null;
    public string $gender = '';
    public string $search = '';
    public $csvFile = null;

    #[Computed]
    public function students()
    {
        return Student::query()
            ->with('classGroup')
            ->when(trim($this->search) !== '', function ($query): void {
                $query->where('name', 'like', '%' . trim($this->search) . '%');
            })
            ->orderBy('name')
            ->paginate(10);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function classGroupOptions()
    {
        return ClassGroup::orderBy('name')->get(['id', 'name']);
    }

    public function create(): void
    {
        $this->resetForm();
        Flux::modal('student-form')->show();
    }

    public function openImport(): void
    {
        $this->reset('csvFile');
        $this->resetValidation();
        Flux::modal('student-import')->show();
    }

    public function edit(int $id): void
    {
        $student = Student::findOrFail($id);

        $this->resetValidation();
        $this->studentId = $student->id;
        $this->name = $student->name;
        $this->birth_date = $student->birth_date->format('Y-m-d');
        $this->class_group_id = $student->class_group_id;
        $this->gender = $student->gender;

        Flux::modal('student-form')->show();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'birth_date' => ['required', 'date', 'before:today'],
            'class_group_id' => ['required', 'exists:class_groups,id'],
            'gender' => ['required', Rule::in(['L', 'P'])],
        ]);

        if ($this->studentId) {
            Student::findOrFail($this->studentId)->update($validated);
            session()->flash('status', 'Student updated.');
        } else {
            Student::create($validated);
            session()->flash('status', 'Student created.');
        }

        Flux::modal('student-form')->close();
        $this->resetForm();
    }

    public function importStudents(): void
    {
        $this->validate([
            'csvFile' => ['required', 'file', 'extensions:csv', 'max:2048'],
        ]);

        $path = $this->csvFile->getRealPath();
        $handle = $path ? fopen($path, 'r') : false;

        if ($handle === false) {
            throw ValidationException::withMessages([
                'csvFile' => 'The uploaded CSV file could not be read.',
            ]);
        }

        try {
            $header = fgetcsv($handle, 0, ',', '"', '');

            if ($header === false) {
                throw ValidationException::withMessages([
                    'csvFile' => 'The CSV file is empty.',
                ]);
            }

            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]) ?? (string) $header[0];
            $columns = array_map(static fn ($column): string => trim((string) $column), $header);
            $columnIndexes = array_flip($columns);
            $requiredColumns = ['nama', 'rombel', 'jenis_kelamin', 'tanggal_lahir'];
            $missingColumns = array_diff($requiredColumns, array_keys($columnIndexes));

            if ($missingColumns !== [] || count($columnIndexes) !== count($columns)) {
                throw ValidationException::withMessages([
                    'csvFile' => 'The CSV must include the columns nama, rombel, jenis_kelamin, and tanggal_lahir exactly once.',
                ]);
            }

            $classGroupIds = [];

            foreach (ClassGroup::query()->get(['id', 'name']) as $classGroup) {
                $classGroupIds[$this->normalizeClassGroupName($classGroup->name)] = $classGroup->id;
            }

            $studentRows = [];
            $rowErrors = [];
            $lineNumber = 1;

            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $lineNumber++;

                if (count(array_filter($row, static fn ($value): bool => trim((string) $value) !== '')) === 0) {
                    continue;
                }

                if (count($row) !== count($columns)) {
                    $rowErrors[] = "Line {$lineNumber} has an unexpected number of columns.";
                    continue;
                }

                $name = trim((string) $row[$columnIndexes['nama']]);
                $classGroupName = trim((string) $row[$columnIndexes['rombel']]);
                $gender = strtoupper(trim((string) $row[$columnIndexes['jenis_kelamin']]));
                $birthDate = $this->parseCsvBirthDate(trim((string) $row[$columnIndexes['tanggal_lahir']]));
                $classGroupId = $classGroupIds[$this->normalizeClassGroupName($classGroupName)] ?? null;
                $issues = [];

                if ($name === '') {
                    $issues[] = 'nama is required';
                } elseif (mb_strlen($name) > 100) {
                    $issues[] = 'nama must not exceed 100 characters';
                }

                if ($classGroupId === null) {
                    $issues[] = "rombel '{$classGroupName}' does not exist";
                }

                if (! in_array($gender, ['L', 'P'], true)) {
                    $issues[] = 'jenis_kelamin must be L or P';
                }

                if ($birthDate === null) {
                    $issues[] = 'tanggal_lahir must use M/D/YYYY and be before today';
                }

                if ($issues !== []) {
                    $rowErrors[] = "Line {$lineNumber}: ".implode(', ', $issues).'.';
                    continue;
                }

                $studentRows[] = [
                    'name' => $name,
                    'birth_date' => $birthDate,
                    'class_group_id' => $classGroupId,
                    'gender' => $gender,
                ];
            }
        } finally {
            fclose($handle);
        }

        if ($rowErrors !== []) {
            $message = implode(' ', array_slice($rowErrors, 0, 5));

            if (count($rowErrors) > 5) {
                $message .= ' '.(count($rowErrors) - 5).' additional row errors were found.';
            }

            throw ValidationException::withMessages(['csvFile' => $message]);
        }

        if ($studentRows === []) {
            throw ValidationException::withMessages([
                'csvFile' => 'The CSV does not contain any student rows.',
            ]);
        }

        $importedCount = 0;
        $duplicateCount = 0;

        DB::transaction(function () use ($studentRows, &$importedCount, &$duplicateCount): void {
            $classGroupIds = array_values(array_unique(array_column($studentRows, 'class_group_id')));
            $existingKeys = [];

            foreach (Student::query()
                ->whereIn('class_group_id', $classGroupIds)
                ->get(['name', 'birth_date', 'class_group_id']) as $student) {
                $existingKeys[$this->studentImportKey(
                    $student->name,
                    $student->birth_date->toDateString(),
                    $student->class_group_id,
                )] = true;
            }

            foreach ($studentRows as $studentRow) {
                $key = $this->studentImportKey(
                    $studentRow['name'],
                    $studentRow['birth_date'],
                    $studentRow['class_group_id'],
                );

                if (isset($existingKeys[$key])) {
                    $duplicateCount++;
                    continue;
                }

                Student::create($studentRow);
                $existingKeys[$key] = true;
                $importedCount++;
            }
        });

        Flux::modal('student-import')->close();
        $this->reset('csvFile');
        $this->resetValidation();
        session()->flash('status', "Imported {$importedCount} students; skipped {$duplicateCount} duplicate rows.");
    }

    public function confirmDelete(int $id): void
    {
        $student = Student::findOrFail($id);

        $this->studentId = $student->id;
        $this->name = $student->name;

        Flux::modal('delete-student')->show();
    }

    public function delete(): void
    {
        Student::findOrFail($this->studentId)->delete();

        Flux::modal('delete-student')->close();
        session()->flash('status', 'Student deleted.');
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset(['studentId', 'name', 'birth_date', 'class_group_id', 'gender']);
        $this->resetValidation();
    }

    private function normalizeClassGroupName(string $name): string
    {
        return strtolower(preg_replace('/\s+/', ' ', trim($name)) ?? trim($name));
    }

    private function parseCsvBirthDate(string $value): ?string
    {
        $date = \DateTimeImmutable::createFromFormat('!n/j/Y', $value);
        $errors = \DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') >= now()->toDateString()
        ) {
            return null;
        }

        return $date->format('Y-m-d');
    }

    private function studentImportKey(string $name, string $birthDate, int $classGroupId): string
    {
        return serialize([$classGroupId, $birthDate, mb_strtolower($name)]);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading size="xl">Students</flux:heading>
            <flux:subheading>Manage student data</flux:subheading>
        </div>
        <div class="flex gap-2">
            <flux:button icon="arrow-up-tray" wire:click="openImport">
                Import CSV
            </flux:button>
            <flux:button variant="primary" icon="plus" wire:click="create">
                Add Student
            </flux:button>
        </div>
    </div>

    @if (session('status'))
    <div class="rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800 dark:bg-green-900/30 dark:text-green-300">
        {{ session('status') }}
    </div>
    @endif

    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
        <div class="border-b border-zinc-200 p-4 dark:border-zinc-700">
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Search students by name..."
                aria-label="Search students by name"
                class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 placeholder:text-zinc-500 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20 sm:max-w-sm dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-100 dark:placeholder:text-zinc-400" />
        </div>
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            <thead class="bg-zinc-50 dark:bg-zinc-800">
                <tr>
                    <th class="px-4 py-3 text-left font-medium">#</th>
                    <th class="px-4 py-3 text-left font-medium">Name</th>
                    <th class="px-4 py-3 text-left font-medium">Birth Date</th>
                    <th class="px-4 py-3 text-left font-medium">Class Group</th>
                    <th class="px-4 py-3 text-left font-medium">Gender</th>
                    <th class="px-4 py-3 text-right font-medium">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($this->students as $student)
                <tr wire:key="student-{{ $student->id }}">
                    <td class="px-4 py-3">{{ $this->students->firstItem() + $loop->index }}</td>
                    <td class="px-4 py-3">{{ $student->name }}</td>
                    <td class="px-4 py-3">{{ $student->birth_date->format('d-m-Y') }}</td>
                    <td class="px-4 py-3">{{ $student->classGroup?->name ?? '-' }}</td>
                    <td class="px-4 py-3">
                        <flux:badge size="sm" :color="$student->gender === 'L' ? 'blue' : 'pink'">
                            {{ $student->gender }}
                        </flux:badge>
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" icon="pencil-square" wire:click="edit({{ $student->id }})">
                                Edit
                            </flux:button>
                            <flux:button size="sm" variant="danger" icon="trash" wire:click="confirmDelete({{ $student->id }})">
                                Delete
                            </flux:button>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="px-4 py-8 text-center text-zinc-500">
                        {{ trim($search) !== '' ? 'No students found for your search.' : 'No students yet. Click "Add Student" to create one.' }}
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($this->students->hasPages())
    @php
        $lastPage = $this->students->lastPage();
        $currentPage = $this->students->currentPage();
        $startPage = max(1, $currentPage - 2);
        $endPage = min($lastPage, $startPage + 4);
        $startPage = max(1, $endPage - 4);
    @endphp
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-zinc-500 dark:text-zinc-400">
            Showing
            <span class="font-medium text-zinc-700 dark:text-zinc-200">{{ $this->students->firstItem() }}</span>
            to
            <span class="font-medium text-zinc-700 dark:text-zinc-200">{{ $this->students->lastItem() }}</span>
            of
            <span class="font-medium text-zinc-700 dark:text-zinc-200">{{ $this->students->total() }}</span>
            results
        </p>

        <nav role="navigation" aria-label="Pagination" class="flex flex-wrap items-center justify-center gap-1 sm:justify-end">
            <button
                type="button"
                wire:click="previousPage"
                wire:loading.attr="disabled"
                wire:target="previousPage,nextPage,setPage"
                @disabled($this->students->onFirstPage())
                class="inline-flex h-9 items-center rounded-md px-3 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-500 disabled:cursor-not-allowed disabled:text-zinc-300 disabled:hover:bg-transparent dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white dark:focus-visible:outline-zinc-400 dark:disabled:text-zinc-600 dark:disabled:hover:bg-transparent">
                Previous
            </button>

            <div class="flex items-center gap-1">
                @if ($startPage > 1)
                <button
                    type="button"
                    wire:click="setPage(1)"
                    wire:loading.attr="disabled"
                    wire:target="previousPage,nextPage,setPage"
                    aria-label="Go to page 1"
                    class="inline-flex h-9 min-w-9 items-center justify-center rounded-md px-2 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-500 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white dark:focus-visible:outline-zinc-400">
                    1
                </button>
                @if ($startPage > 2)
                <span aria-hidden="true" class="px-1 text-sm text-zinc-400 dark:text-zinc-500">...</span>
                @endif
                @endif

                @for ($page = $startPage; $page <= $endPage; $page++)
                    @if ($page === $currentPage)
                    <span
                        aria-current="page"
                        class="inline-flex h-9 min-w-9 items-center justify-center border-b-2 border-blue-600 px-2 text-sm font-semibold text-blue-700 dark:border-blue-400 dark:text-blue-300">
                        {{ $page }}
                    </span>
                    @else
                    <button
                        type="button"
                        wire:click="setPage({{ $page }})"
                        wire:loading.attr="disabled"
                        wire:target="previousPage,nextPage,setPage"
                        aria-label="Go to page {{ $page }}"
                        class="inline-flex h-9 min-w-9 items-center justify-center rounded-md px-2 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-500 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white dark:focus-visible:outline-zinc-400">
                        {{ $page }}
                    </button>
                    @endif
                @endfor

                @if ($endPage < $lastPage)
                @if ($endPage < $lastPage - 1)
                <span aria-hidden="true" class="px-1 text-sm text-zinc-400 dark:text-zinc-500">...</span>
                @endif
                <button
                    type="button"
                    wire:click="setPage({{ $lastPage }})"
                    wire:loading.attr="disabled"
                    wire:target="previousPage,nextPage,setPage"
                    aria-label="Go to page {{ $lastPage }}"
                    class="inline-flex h-9 min-w-9 items-center justify-center rounded-md px-2 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-500 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white dark:focus-visible:outline-zinc-400">
                    {{ $lastPage }}
                </button>
                @endif
            </div>

            <button
                type="button"
                wire:click="nextPage"
                wire:loading.attr="disabled"
                wire:target="previousPage,nextPage,setPage"
                @disabled($this->students->onLastPage())
                class="inline-flex h-9 items-center rounded-md px-3 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-500 disabled:cursor-not-allowed disabled:text-zinc-300 disabled:hover:bg-transparent dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white dark:focus-visible:outline-zinc-400 dark:disabled:text-zinc-600 dark:disabled:hover:bg-transparent">
                Next
            </button>
        </nav>
    </div>
    @endif

    {{-- CSV import modal --}}
    <flux:modal name="student-import" class="md:w-96">
        <form wire:submit="importStudents" class="space-y-6">
            <div>
                <flux:heading size="lg">Import Students</flux:heading>
                <flux:text class="mt-2">
                    Upload a CSV with the columns nama, rombel, jenis_kelamin, and tanggal_lahir. Dates must use M/D/YYYY.
                    Rows matching an existing student's name, class, and birth date are skipped.
                </flux:text>
            </div>

            <flux:field>
                <flux:label>CSV file</flux:label>
                <input
                    type="file"
                    wire:model="csvFile"
                    accept=".csv"
                    class="block w-full text-sm text-zinc-700 file:mr-4 file:rounded-lg file:border-0 file:bg-zinc-100 file:px-4 file:py-2 file:text-sm file:font-medium file:text-zinc-700 hover:file:bg-zinc-200 dark:text-zinc-300 dark:file:bg-zinc-800 dark:file:text-zinc-200 dark:hover:file:bg-zinc-700" />
                <flux:error name="csvFile" />
            </flux:field>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="importStudents,csvFile">
                    Import
                </flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Create / Edit modal --}}
    <flux:modal name="student-form" class="md:w-96">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">
                {{ $studentId ? 'Edit Student' : 'Add Student' }}
            </flux:heading>

            <flux:input wire:model="name" label="Name" placeholder="Full name" autofocus />

            <flux:input wire:model="birth_date" type="date" label="Birth Date" />

            <flux:select wire:model="class_group_id" label="Class Group" placeholder="Choose class group...">
                @foreach ($this->classGroupOptions as $classGroup)
                <flux:select.option value="{{ $classGroup->id }}">{{ $classGroup->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:radio.group wire:model="gender" label="Gender">
                <flux:radio value="L" label="Male (L)" />
                <flux:radio value="P" label="Female (P)" />
            </flux:radio.group>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Save</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Delete confirmation modal --}}
    <flux:modal name="delete-student" class="md:w-96">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Delete student?</flux:heading>
                <flux:text class="mt-2">
                    You are about to delete <strong>{{ $name }}</strong>. This action cannot be undone.
                </flux:text>
            </div>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="delete">Delete</flux:button>
            </div>
        </div>
    </flux:modal>
</div>