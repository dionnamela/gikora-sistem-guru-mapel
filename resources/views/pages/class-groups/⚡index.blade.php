<?php

use App\Models\ClassGroup;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Class Groups')] class extends Component {
    use WithPagination;

    public ?int $classGroupId = null;
    public string $name = '';

    #[Computed]
    public function classGroups()
    {
        return ClassGroup::query()
            ->orderBy('name')
            ->paginate(10);
    }

    public function create(): void
    {
        $this->resetForm();
        Flux::modal('class-group-form')->show();
    }

    public function edit(int $id): void
    {
        $classGroup = ClassGroup::findOrFail($id);

        $this->resetValidation();
        $this->classGroupId = $classGroup->id;
        $this->name = $classGroup->name;

        Flux::modal('class-group-form')->show();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('class_groups', 'name')->ignore($this->classGroupId),
            ],
        ]);

        if ($this->classGroupId) {
            ClassGroup::findOrFail($this->classGroupId)->update($validated);
            session()->flash('status', 'Class group updated.');
        } else {
            ClassGroup::create($validated);
            session()->flash('status', 'Class group created.');
        }

        Flux::modal('class-group-form')->close();
        $this->resetForm();
    }

    public function confirmDelete(int $id): void
    {
        $classGroup = ClassGroup::findOrFail($id);

        $this->classGroupId = $classGroup->id;
        $this->name = $classGroup->name;

        Flux::modal('delete-class-group')->show();
    }

    public function delete(): void
    {
        ClassGroup::findOrFail($this->classGroupId)->delete();

        Flux::modal('delete-class-group')->close();
        session()->flash('status', 'Class group deleted.');
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset(['classGroupId', 'name']);
        $this->resetValidation();
    }
};
?>

<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <flux:heading size="xl">Class Groups</flux:heading>
            <flux:subheading>Manage class groups (rombel)</flux:subheading>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">
            Add Class Group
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
                    <th class="px-4 py-3 text-right font-medium">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($this->classGroups as $classGroup)
                <tr wire:key="class-group-{{ $classGroup->id }}">
                    <td class="px-4 py-3">{{ $this->classGroups->firstItem() + $loop->index }}</td>
                    <td class="px-4 py-3">{{ $classGroup->name }}</td>
                    <td class="px-4 py-3">
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" icon="pencil-square" wire:click="edit({{ $classGroup->id }})">
                                Edit
                            </flux:button>
                            <flux:button size="sm" variant="danger" icon="trash" wire:click="confirmDelete({{ $classGroup->id }})">
                                Delete
                            </flux:button>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="3" class="px-4 py-8 text-center text-zinc-500">
                        No class groups yet. Click "Add Class Group" to create one.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $this->classGroups->links() }}

    {{-- Create / Edit modal --}}
    <flux:modal name="class-group-form" class="md:w-96">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">
                {{ $classGroupId ? 'Edit Class Group' : 'Add Class Group' }}
            </flux:heading>

            <flux:input
                wire:model="name"
                label="Name"
                placeholder="e.g. 9 Tesalonika"
                autofocus />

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
    <flux:modal name="delete-class-group" class="md:w-96">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Delete class group?</flux:heading>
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