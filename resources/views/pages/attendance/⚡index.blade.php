<?php

use App\Models\Attendance;
use App\Models\ClassGroup;
use App\Models\Student;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Attendance')] class extends Component {
    public string $attendanceDate = '';
    public string $classGroupId = '';
    public array $attendance = [];

    public function mount(): void
    {
        $this->attendanceDate = today()->toDateString();
    }

    #[Computed]
    public function classGroups(): Collection
    {
        return ClassGroup::query()->orderBy('name')->get();
    }

    #[Computed]
    public function students(): Collection
    {
        if ($this->classGroupId === '') {
            return new Collection;
        }

        return Student::query()
            ->where('class_group_id', $this->classGroupId)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function updatedClassGroupId(): void
    {
        $this->loadAttendance();
    }

    public function updatedAttendanceDate(): void
    {
        $this->loadAttendance();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'attendanceDate' => ['required', 'date_format:Y-m-d'],
            'classGroupId' => ['required', 'integer', 'exists:class_groups,id'],
            'attendance' => ['required', 'array'],
            'attendance.*' => ['required', 'array:status,note'],
            'attendance.*.status' => ['required', Rule::in(Attendance::STATUSES)],
            'attendance.*.note' => ['nullable', 'string', 'max:1000'],
        ]);

        $students = Student::query()
            ->where('class_group_id', $validated['classGroupId'])
            ->orderBy('id')
            ->get(['id']);

        if ($students->isEmpty()) {
            throw ValidationException::withMessages([
                'classGroupId' => 'This class group does not have any students yet.',
            ]);
        }

        $expectedStudentIds = $students->modelKeys();
        $submittedStudentIds = array_map('intval', array_keys($validated['attendance']));
        sort($expectedStudentIds);
        sort($submittedStudentIds);

        if ($expectedStudentIds !== $submittedStudentIds) {
            throw ValidationException::withMessages([
                'attendance' => 'Attendance must be entered for every student in the selected class group.',
            ]);
        }

        $attendanceDate = Carbon::parse($validated['attendanceDate'])->startOfDay();
        $records = $students->map(function (Student $student) use ($validated, $attendanceDate): array {
            $entry = $validated['attendance'][$student->id];

            return [
                'student_id' => $student->id,
                'attendance_date' => $attendanceDate,
                'status' => $entry['status'],
                'note' => filled($entry['note'] ?? null) ? trim($entry['note']) : null,
            ];
        })->all();

        Attendance::upsert(
            $records,
            uniqueBy: ['student_id', 'attendance_date'],
            update: ['status', 'note', 'updated_at'],
        );

        session()->flash('status', 'Attendance saved successfully.');
    }

    private function loadAttendance(): void
    {
        $this->resetValidation();
        unset($this->students);

        if ($this->classGroupId === '' || ! Validator::make(
            ['attendanceDate' => $this->attendanceDate],
            ['attendanceDate' => ['required', 'date_format:Y-m-d']],
        )->passes()) {
            $this->attendance = [];

            return;
        }

        $students = $this->students;
        $existingAttendance = Attendance::query()
            ->whereDate('attendance_date', $this->attendanceDate)
            ->whereIn('student_id', $students->modelKeys())
            ->get(['student_id', 'status', 'note'])
            ->keyBy('student_id');

        $this->attendance = $students->mapWithKeys(function (Student $student) use ($existingAttendance): array {
            $existingRecord = $existingAttendance->get($student->id);

            return [
                $student->id => [
                    'status' => $existingRecord?->status ?? 'hadir',
                    'note' => $existingRecord?->note ?? '',
                ],
            ];
        })->all();
    }
};
?>

<div class="space-y-6">
    <div>
        <flux:heading size="xl">Attendance</flux:heading>
        <flux:subheading>Record student attendance by date and class group.</flux:subheading>
    </div>

    @if (session('status'))
    <div class="bg-green-50 px-4 py-3 text-sm text-green-800 dark:bg-green-900/30 dark:text-green-300">
        {{ session('status') }}
    </div>
    @endif

    <form wire:submit="save" class="space-y-6">
        <div class="grid gap-4 border border-zinc-200 bg-white p-5 sm:grid-cols-2 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:input
                type="date"
                wire:model.live="attendanceDate"
                label="Attendance Date"
                class="!rounded-none"
                required />

            <flux:select
                wire:model.live="classGroupId"
                label="Class Group"
                class="!rounded-none"
                placeholder="Select a class group...">
                @foreach ($this->classGroups as $classGroup)
                <flux:select.option value="{{ $classGroup->id }}">{{ $classGroup->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:error name="attendanceDate" />
            <flux:error name="classGroupId" />
        </div>

        @if ($classGroupId === '')
        <div class="border border-dashed border-zinc-300 px-6 py-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
            Select a class group to view its students.
        </div>
        @elseif ($this->students->isEmpty())
        <div class="border border-dashed border-zinc-300 px-6 py-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
            There are no students in this class group yet.
        </div>
        @else
        <div class="overflow-x-auto border border-zinc-200 dark:border-zinc-700">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 dark:bg-zinc-800">
                    <tr>
                        <th scope="col" class="w-12 px-3 py-2.5 text-left font-medium">#</th>
                        <th scope="col" class="min-w-44 px-3 py-2.5 text-left font-medium">Student Name</th>
                        <th scope="col" class="min-w-72 px-3 py-2.5 text-left font-medium">Attendance</th>
                        <th scope="col" class="min-w-48 px-3 py-2.5 text-left font-medium">Note (optional)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($this->students as $student)
                    <tr wire:key="attendance-student-{{ $student->id }}">
                        <td class="px-3 py-2.5 text-zinc-500">{{ $loop->iteration }}</td>
                        <td class="px-3 py-2.5 font-medium text-zinc-900 dark:text-zinc-100">{{ $student->name }}</td>
                        <td class="px-3 py-2.5">
                            <div role="radiogroup" aria-label="Attendance status for {{ $student->name }}" class="flex flex-wrap gap-2">
                                <label class="min-w-16 flex-1 cursor-pointer">
                                    <input
                                        type="radio"
                                        wire:model="attendance.{{ $student->id }}.status"
                                        name="attendance-{{ $student->id }}"
                                        value="hadir"
                                        class="peer sr-only">
                                    <span class="flex items-center justify-center gap-2 border border-zinc-200 bg-white px-2.5 py-1.5 text-sm font-medium text-zinc-600 transition hover:border-green-300 hover:bg-green-50 peer-checked:border-green-500 peer-checked:bg-green-50 peer-checked:text-green-800 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-green-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:border-green-800 dark:hover:bg-green-950/40 dark:peer-checked:border-green-700 dark:peer-checked:bg-green-950/60 dark:peer-checked:text-green-200 dark:peer-focus-visible:outline-green-400">
                                        <span class="size-2 rounded-full bg-green-500"></span>
                                        Present
                                    </span>
                                </label>
                                <label class="min-w-16 flex-1 cursor-pointer">
                                    <input
                                        type="radio"
                                        wire:model="attendance.{{ $student->id }}.status"
                                        name="attendance-{{ $student->id }}"
                                        value="sakit"
                                        class="peer sr-only">
                                    <span class="flex items-center justify-center gap-2 border border-zinc-200 bg-white px-2.5 py-1.5 text-sm font-medium text-zinc-600 transition hover:border-yellow-300 hover:bg-yellow-50 peer-checked:border-yellow-500 peer-checked:bg-yellow-50 peer-checked:text-yellow-900 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-yellow-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:border-yellow-800 dark:hover:bg-yellow-950/40 dark:peer-checked:border-yellow-700 dark:peer-checked:bg-yellow-950/60 dark:peer-checked:text-yellow-200 dark:peer-focus-visible:outline-yellow-400">
                                        <span class="size-2 rounded-full bg-yellow-500"></span>
                                        Sick
                                    </span>
                                </label>
                                <label class="min-w-16 flex-1 cursor-pointer">
                                    <input
                                        type="radio"
                                        wire:model="attendance.{{ $student->id }}.status"
                                        name="attendance-{{ $student->id }}"
                                        value="izin"
                                        class="peer sr-only">
                                    <span class="flex items-center justify-center gap-2 border border-zinc-200 bg-white px-2.5 py-1.5 text-sm font-medium text-zinc-600 transition hover:border-blue-300 hover:bg-blue-50 peer-checked:border-blue-500 peer-checked:bg-blue-50 peer-checked:text-blue-800 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-blue-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:border-blue-800 dark:hover:bg-blue-950/40 dark:peer-checked:border-blue-700 dark:peer-checked:bg-blue-950/60 dark:peer-checked:text-blue-200 dark:peer-focus-visible:outline-blue-400">
                                        <span class="size-2 rounded-full bg-blue-500"></span>
                                        Excused
                                    </span>
                                </label>
                                <label class="min-w-16 flex-1 cursor-pointer">
                                    <input
                                        type="radio"
                                        wire:model="attendance.{{ $student->id }}.status"
                                        name="attendance-{{ $student->id }}"
                                        value="alpa"
                                        class="peer sr-only">
                                    <span class="flex items-center justify-center gap-2 border border-zinc-200 bg-white px-2.5 py-1.5 text-sm font-medium text-zinc-600 transition hover:border-red-300 hover:bg-red-50 peer-checked:border-red-500 peer-checked:bg-red-50 peer-checked:text-red-800 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-red-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:border-red-800 dark:hover:bg-red-950/40 dark:peer-checked:border-red-700 dark:peer-checked:bg-red-950/60 dark:peer-checked:text-red-200 dark:peer-focus-visible:outline-red-400">
                                        <span class="size-2 rounded-full bg-red-500"></span>
                                        Absent
                                    </span>
                                </label>
                            </div>
                            <flux:error name="attendance.{{ $student->id }}.status" />
                        </td>
                        <td class="px-3 py-2.5">
                            <flux:input
                                wire:model="attendance.{{ $student->id }}.note"
                                aria-label="Note for {{ $student->name }}"
                                placeholder="Optional"
                                size="sm"
                                class="!rounded-none" />
                            <flux:error name="attendance.{{ $student->id }}.note" />
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <flux:error name="attendance" />

        <div class="flex justify-end">
            <flux:button
                type="submit"
                variant="primary"
                class="!rounded-none"
                wire:loading.attr="disabled"
                wire:target="save">
                Save Attendance
            </flux:button>
        </div>
        @endif
    </form>
</div>
