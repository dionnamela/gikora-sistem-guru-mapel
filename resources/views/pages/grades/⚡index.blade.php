<?php

use App\Models\GradeCriterion;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Grade Processing')] class extends Component
{
    public ?int $editingCriterionId = null;

    public bool $isDefaultCriterion = false;

    public ?int $deletingCriterionId = null;

    public string $name = '';

    public string $weight = '';

    #[Computed]
    public function criterionBeingDeleted(): ?GradeCriterion
    {
        return $this->deletingCriterionId === null
            ? null
            : GradeCriterion::query()->find($this->deletingCriterionId);
    }

    public function mount(): void
    {
        GradeCriterion::ensureDefaults();
    }

    #[Computed]
    public function criteria(): Collection
    {
        return GradeCriterion::query()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function totalWeight(): float
    {
        return (float) $this->criteria->sum(
            fn (GradeCriterion $criterion): float => (float) $criterion->weight,
        );
    }

    #[Computed]
    public function remainingWeight(): float
    {
        return (float) max(0, 100 - $this->totalWeight);
    }

    public function create(): void
    {
        $this->resetForm();

        Flux::modal('grade-criterion-form')->show();
    }

    public function edit(int $criterionId): void
    {
        $criterion = GradeCriterion::findOrFail($criterionId);

        $this->resetValidation();
        $this->editingCriterionId = $criterion->id;
        $this->isDefaultCriterion = $criterion->is_default;
        $this->name = $criterion->is_default ? 'Assignment Score' : $criterion->name;
        $this->weight = (string) (int) $criterion->weight;

        Flux::modal('grade-criterion-form')->show();
    }

    public function requestDelete(int $criterionId): void
    {
        $criterion = $this->findDeletableCriterion($criterionId);

        $this->resetValidation();
        $this->deletingCriterionId = $criterion->id;

        Flux::modal('grade-criterion-delete')->show();
    }

    public function deleteCriterion(): void
    {
        if ($this->deletingCriterionId === null) {
            throw ValidationException::withMessages([
                'deletingCriterionId' => 'Select an additional criterion to delete.',
            ]);
        }

        $criterion = $this->findDeletableCriterion($this->deletingCriterionId);
        $criterion->deleteOrFail();

        Flux::modal('grade-criterion-delete')->close();
        $this->deletingCriterionId = null;
        session()->flash('status', 'The criterion and its associated student scores were deleted successfully.');
        unset($this->criteria, $this->totalWeight, $this->remainingWeight);
    }

    public function save(): void
    {
        $criterion = $this->editingCriterionId === null
            ? null
            : GradeCriterion::findOrFail($this->editingCriterionId);

        if ($criterion?->is_default) {
            $this->name = $criterion->name;
        }

        $this->name = trim($this->name);

        $uniqueName = Rule::unique('grade_criteria', 'name');

        if ($criterion !== null) {
            $uniqueName->ignore($criterion->id);
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100', $uniqueName],
            'weight' => ['required', 'integer', 'between:0,100'],
        ]);

        DB::transaction(function () use ($criterion, $validated): void {
            GradeCriterion::query()
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            $weightQuery = GradeCriterion::query();

            if ($criterion !== null) {
                $weightQuery->where('id', '!=', $criterion->id);
            }

            if ((float) $weightQuery->sum('weight') + (float) $validated['weight'] > 100) {
                throw ValidationException::withMessages([
                    'weight' => 'The total criterion weight cannot exceed 100%.',
                ]);
            }

            if ($criterion !== null) {
                $criterion->update([
                    'name' => $validated['name'],
                    'weight' => $validated['weight'],
                ]);

                return;
            }

            GradeCriterion::create([
                'name' => $validated['name'],
                'weight' => $validated['weight'],
            ]);
        });

        Flux::modal('grade-criterion-form')->close();
        session()->flash('status', 'The grading criterion was saved successfully.');
        $this->resetForm();
        unset($this->criteria, $this->totalWeight, $this->remainingWeight);
    }

    private function findDeletableCriterion(int $criterionId): GradeCriterion
    {
        $criterion = GradeCriterion::findOrFail($criterionId);

        if ($criterion->is_default) {
            throw ValidationException::withMessages([
                'deletingCriterionId' => 'Default criteria cannot be deleted.',
            ]);
        }

        return $criterion;
    }

    private function resetForm(): void
    {
        $this->reset(['editingCriterionId', 'isDefaultCriterion', 'name', 'weight']);
        $this->resetValidation();
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="space-y-1">
            <flux:heading size="xl">Grade Processing</flux:heading>
            <flux:subheading>Set grading criteria and weights for all class groups.</flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('grades.input')" icon="pencil-square" wire:navigate class="!rounded-none">
                Enter Grades
            </flux:button>
            <flux:button variant="primary" icon="plus" wire:click="create" class="!rounded-none">
                Add Criterion
            </flux:button>
        </div>
    </div>

    @if (session('status'))
        <div class="bg-green-50 px-4 py-3 text-sm text-green-800 dark:bg-green-900/30 dark:text-green-300">
            {{ session('status') }}
        </div>
    @endif
    <flux:error name="deletingCriterionId" />

    <div class="grid gap-4 sm:grid-cols-2">
            <div class="border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <p class="text-sm text-zinc-500 dark:text-zinc-400">Total Weight</p>
                <p class="mt-2 text-2xl font-semibold text-zinc-900 dark:text-white">
                    {{ number_format($this->totalWeight, 0) }}%
                </p>
            </div>
            <div class="border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <p class="text-sm text-zinc-500 dark:text-zinc-400">Remaining Weight to 100%</p>
                <p class="mt-2 text-2xl font-semibold text-zinc-900 dark:text-white">
                    {{ number_format($this->remainingWeight, 0) }}%
                </p>
            </div>
    </div>

    <div class="overflow-x-auto border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 dark:bg-zinc-800">
                    <tr>
                        <th class="w-16 px-4 py-3 text-left font-medium">No.</th>
                        <th class="px-4 py-3 text-left font-medium">Grading Criterion</th>
                        <th class="w-36 px-4 py-3 text-right font-medium">Weight</th>
                        <th class="w-32 px-4 py-3 text-center font-medium">Type</th>
                        <th class="w-44 px-4 py-3 text-right font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @forelse ($this->criteria as $criterion)
                        <tr wire:key="grade-criterion-{{ $criterion->id }}">
                            <td class="px-4 py-3 text-zinc-500 dark:text-zinc-400">{{ $loop->iteration }}</td>
                            <td class="px-4 py-3 font-medium text-zinc-900 dark:text-white">
                                {{ $criterion->is_default ? 'Assignment Score' : $criterion->name }}
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                {{ number_format((float) $criterion->weight, 0) }}%
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span @class([
                                    'inline-flex px-2.5 py-1 text-xs font-medium',
                                    'bg-blue-50 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300' => $criterion->is_default,
                                    'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' => ! $criterion->is_default,
                                ])>
                                    {{ $criterion->is_default ? 'Default' : 'Additional' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex justify-end gap-2">
                                    <flux:button size="sm" icon="pencil-square" wire:click="edit({{ $criterion->id }})" class="!rounded-none">
                                        Edit
                                    </flux:button>
                                    @unless ($criterion->is_default)
                                        <flux:button
                                            size="sm"
                                            variant="danger"
                                            icon="trash"
                                            wire:click="requestDelete({{ $criterion->id }})"
                                            class="!rounded-none"
                                        >
                                            Delete
                                        </flux:button>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-10 text-center text-zinc-500 dark:text-zinc-400">
                                No grading criteria yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
    </div>

    <p class="text-sm text-zinc-500 dark:text-zinc-400">
        Weights can be saved incrementally, but their total cannot exceed 100%.
    </p>

    <flux:modal name="grade-criterion-form" class="!rounded-none md:w-[28rem]">
        <form wire:submit="save" class="space-y-6">
            <div class="space-y-2">
                <flux:heading size="lg">
                    {{ $editingCriterionId === null ? 'Add Criterion' : 'Edit Criterion' }}
                </flux:heading>
                <flux:subheading>Enter the criterion name and its weight as a percentage.</flux:subheading>
            </div>

            <flux:field>
                <flux:label>Criterion Name</flux:label>
                <flux:input
                    wire:model="name"
                    placeholder="Example: Weekly Quiz"
                    :readonly="$isDefaultCriterion"
                    class="!rounded-none"
                />
                <flux:error name="name" />
            </flux:field>

            <flux:field>
                <flux:label>Weight</flux:label>
                <div class="flex items-center gap-2">
                    <flux:input type="number" wire:model="weight" min="0" max="100" step="1" placeholder="0" class="!rounded-none" />
                    <span class="text-sm text-zinc-500 dark:text-zinc-400">%</span>
                </div>
                <flux:error name="weight" />
            </flux:field>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button type="button" variant="ghost" class="!rounded-none">Cancel</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" class="!rounded-none">
                    Save
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="grade-criterion-delete" class="!rounded-none md:w-[28rem]">
        <form wire:submit="deleteCriterion" class="space-y-6">
            <div class="space-y-2">
                <flux:heading size="lg">Delete criterion?</flux:heading>
                <flux:text>
                    Are you sure you want to delete the {{ $this->criterionBeingDeleted?->is_default ? 'Assignment Score' : $this->criterionBeingDeleted?->name }} criterion?
                    All student scores saved for this criterion will also be deleted. This action cannot be undone.
                </flux:text>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button type="button" variant="ghost" class="!rounded-none">Cancel</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="danger" wire:loading.attr="disabled" class="!rounded-none">
                    Delete Criterion
                </flux:button>
            </div>
        </form>
    </flux:modal>
</div>