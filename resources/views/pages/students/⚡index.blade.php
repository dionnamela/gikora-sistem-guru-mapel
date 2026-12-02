<?php

use App\Models\ClassGroup;
use App\Models\Student;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Students')] class extends Component {
    use WithPagination;

    public ?int $studentId = null;
    public string $name = '';
    public string $birth_date = '';
    public ?int $class_group_id = null;
    public string $gender = '';

    #[Computed]
    public function students()
    {
        return Student::query()
            ->with('classGroup')
            ->orderBy('name')
            ->paginate(10);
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
};
?>

<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <flux:heading size="xl">Students</flux:heading>
            <flux:subheading>Manage student data</flux:subheading>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">
            Add Student
        </flux:button>
    </div>

    @if (session('status'))
    <div class="rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800 dark:bg-green-900/30 dark:text-green-300">
        {{ session('status') }}
    </div>
    @endif

    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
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
                        No students yet. Click "Add Student" to create one.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $this->students->links() }}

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