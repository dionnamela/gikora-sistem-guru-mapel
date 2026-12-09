<?php

use App\Models\ClassGroup;
use App\Models\GradeCriterion;
use App\Models\GradeScore;
use App\Models\Student;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Enter Grades')] class extends Component
{
    public string $classGroupId = '';

    public array $scores = [];

    public function mount(): void
    {
        GradeCriterion::ensureDefaults();
    }

    #[Computed]
    public function classGroups(): Collection
    {
        return ClassGroup::query()
            ->orderBy('name')
            ->get();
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
            ->get(['id', 'name', 'gender']);
    }

    #[Computed]
    public function criteria(): Collection
    {
        return GradeCriterion::query()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'is_default', 'weight']);
    }

    /**
     * @return array<int, int>
     */
    #[Computed]
    public function assignmentAverages(): array
    {
        if ($this->classGroupId === '') {
            return [];
        }

        $studentIds = $this->students->modelKeys();

        if ($studentIds === []) {
            return [];
        }

        $averageRows = DB::table('assignment_submissions')
            ->join('assignments', 'assignment_submissions.assignment_id', '=', 'assignments.id')
            ->where('assignments.class_group_id', $this->classGroupId)
            ->whereIn('assignment_submissions.student_id', $studentIds)
            ->whereNotNull('assignment_submissions.score')
            ->select('assignment_submissions.student_id')
            ->selectRaw('AVG(assignment_submissions.score) as average_score')
            ->groupBy('assignment_submissions.student_id')
            ->get();

        $averages = [];

        foreach ($averageRows as $averageRow) {
            $averages[(int) $averageRow->student_id] = (int) round((float) $averageRow->average_score);
        }

        return $averages;
    }

    /**
     * @return array<int, int|null>
     */
    #[Computed]
    public function weightedAverages(): array
    {
        $averages = [];
        $criteria = $this->criteria;

        foreach ($this->students as $student) {
            $weightedTotal = 0;
            $scoredWeightTotal = 0;

            foreach ($criteria as $criterion) {
                $weight = (int) $criterion->weight;
                $score = $criterion->is_default
                    ? $this->assignmentAverages[$student->id] ?? null
                    : $this->scores[$student->id][$criterion->id] ?? null;

                if (
                    $weight <= 0
                    || (! is_string($score) && ! is_int($score))
                    || ! ctype_digit((string) $score)
                ) {
                    continue;
                }

                $score = (int) $score;

                if ($score > 100) {
                    continue;
                }

                $weightedTotal += $score * $weight;
                $scoredWeightTotal += $weight;
            }

            $averages[$student->id] = $scoredWeightTotal === 0
                ? null
                : (int) round($weightedTotal / $scoredWeightTotal);
        }

        return $averages;
    }

    public function updatedClassGroupId(): void
    {
        $this->resetValidation();
        unset($this->students);

        if ($this->classGroupId === '') {
            $this->scores = [];

            return;
        }

        $validated = $this->validate([
            'classGroupId' => ['required', 'integer', 'exists:class_groups,id'],
        ]);

        $this->loadScoresForClassGroup((int) $validated['classGroupId']);
    }

    public function save(): void
    {
        $validated = $this->validate([
            'classGroupId' => ['required', 'integer', 'exists:class_groups,id'],
            'scores' => ['present', 'array'],
            'scores.*' => ['present', 'array'],
            'scores.*.*' => ['nullable', 'integer', 'between:0,100'],
        ]);

        $classGroupId = (int) $validated['classGroupId'];
        $students = Student::query()
            ->where('class_group_id', $classGroupId)
            ->orderBy('id')
            ->get(['id']);
        $criteria = $this->criteria;
        $editableCriteria = $criteria->reject(
            static fn (GradeCriterion $criterion): bool => $criterion->is_default,
        );

        if ($students->isEmpty()) {
            throw ValidationException::withMessages([
                'classGroupId' => 'This class group has no students.',
            ]);
        }

        $expectedStudentIds = $students->modelKeys();
        $submittedStudentIds = array_map('intval', array_keys($validated['scores']));
        sort($expectedStudentIds);
        sort($submittedStudentIds);

        if ($expectedStudentIds !== $submittedStudentIds) {
            throw ValidationException::withMessages([
                'scores' => 'Scores may only be entered for students in the selected class group.',
            ]);
        }

        $expectedCriterionIds = $editableCriteria->modelKeys();
        sort($expectedCriterionIds);

        foreach ($validated['scores'] as $criterionScores) {
            $submittedCriterionIds = array_map('intval', array_keys($criterionScores));
            sort($submittedCriterionIds);

            if ($expectedCriterionIds !== $submittedCriterionIds) {
                throw ValidationException::withMessages([
                    'scores' => 'The submitted grading criteria do not match.',
                ]);
            }
        }

        $scoreRows = [];
        $savedScoreKeys = [];

        foreach ($validated['scores'] as $studentId => $criterionScores) {
            foreach ($criterionScores as $criterionId => $score) {
                if ($score === null || trim((string) $score) === '') {
                    continue;
                }

                $studentId = (int) $studentId;
                $criterionId = (int) $criterionId;
                $savedScoreKeys[$studentId.':'.$criterionId] = true;
                $scoreRows[] = [
                    'student_id' => $studentId,
                    'grade_criterion_id' => $criterionId,
                    'score' => (int) $score,
                ];
            }
        }

        $studentIds = $students->modelKeys();
        $criterionIds = $criteria->modelKeys();

        DB::transaction(function () use ($classGroupId, $studentIds, $criterionIds, $scoreRows, $savedScoreKeys): void {
            ClassGroup::query()
                ->whereKey($classGroupId)
                ->lockForUpdate()
                ->firstOrFail();

            $existingScores = GradeScore::query()
                ->whereIn('student_id', $studentIds)
                ->whereIn('grade_criterion_id', $criterionIds)
                ->lockForUpdate()
                ->get(['id', 'student_id', 'grade_criterion_id']);

            $scoreIdsToDelete = $existingScores
                ->reject(fn (GradeScore $gradeScore): bool => isset(
                    $savedScoreKeys[$gradeScore->student_id.':'.$gradeScore->grade_criterion_id],
                ))
                ->modelKeys();

            if ($scoreIdsToDelete !== []) {
                GradeScore::query()->whereIn('id', $scoreIdsToDelete)->delete();
            }

            if ($scoreRows !== []) {
                GradeScore::upsert(
                    $scoreRows,
                    uniqueBy: ['student_id', 'grade_criterion_id'],
                    update: ['score'],
                );
            }
        });

        session()->flash('status', 'Student grades were saved successfully.');
        unset($this->students);
    }

    private function loadScoresForClassGroup(int $classGroupId): void
    {
        $students = Student::query()
            ->where('class_group_id', $classGroupId)
            ->orderBy('name')
            ->get(['id']);
        $criteria = $this->criteria;
        $editableCriteria = $criteria->reject(
            static fn (GradeCriterion $criterion): bool => $criterion->is_default,
        );
        $existingScores = GradeScore::query()
            ->whereIn('student_id', $students->modelKeys())
            ->whereIn('grade_criterion_id', $editableCriteria->modelKeys())
            ->get(['student_id', 'grade_criterion_id', 'score'])
            ->keyBy(fn (GradeScore $gradeScore): string => $gradeScore->student_id.':'.$gradeScore->grade_criterion_id);

        $this->scores = [];

        foreach ($students as $student) {
            $this->scores[$student->id] = [];

            foreach ($editableCriteria as $criterion) {
                $scoreKey = $student->id.':'.$criterion->id;
                $gradeScore = $existingScores->get($scoreKey);
                $this->scores[$student->id][$criterion->id] = $gradeScore === null
                    ? ''
                    : (string) $gradeScore->score;
            }
        }
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="space-y-1">
            <flux:heading size="xl">Enter Grades</flux:heading>
            <flux:subheading>Select a class group, then enter a score from 0–100 for each criterion.</flux:subheading>
        </div>

        <flux:button :href="route('grades.index')" icon="arrow-left" wire:navigate class="!rounded-none">
            Criterion Settings
        </flux:button>
    </div>

    @if (session('status'))
        <div class="bg-green-50 px-4 py-3 text-sm text-green-800 dark:bg-green-900/30 dark:text-green-300">
            {{ session('status') }}
        </div>
    @endif

    <div class="max-w-sm">
        <flux:field>
            <flux:label>Class Group</flux:label>
            <flux:select wire:model.live="classGroupId" class="!rounded-none">
                <flux:select.option value="">Select a class group</flux:select.option>
                @foreach ($this->classGroups as $classGroup)
                    <flux:select.option :value="$classGroup->id">{{ $classGroup->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:error name="classGroupId" />
        </flux:field>
    </div>

    @if ($this->classGroups->isEmpty())
        <div class="border border-dashed border-zinc-300 px-6 py-12 text-center dark:border-zinc-700">
            <flux:heading size="lg">No class groups yet</flux:heading>
            <flux:text class="mt-2">Create a class group before entering grades.</flux:text>
            <div class="mt-5">
                <flux:button variant="primary" :href="route('class-groups.index')" wire:navigate class="!rounded-none">
                    Manage Class Groups
                </flux:button>
            </div>
        </div>
    @elseif ($this->classGroupId === '')
        <div class="border border-dashed border-zinc-300 px-6 py-12 text-center dark:border-zinc-700">
            <flux:text>Select a class group to display the student grade table.</flux:text>
        </div>
    @elseif ($this->students->isEmpty())
        <div class="border border-dashed border-zinc-300 px-6 py-12 text-center dark:border-zinc-700">
            <flux:text>This class group has no students.</flux:text>
        </div>
    @else
        <form wire:submit="save" class="space-y-4">
            <div class="overflow-x-auto border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
                <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                    <thead class="bg-zinc-50 dark:bg-zinc-800">
                        <tr>
                            <th scope="col" class="w-14 px-3 py-3 text-left font-medium">No.</th>
                            <th scope="col" class="min-w-52 px-3 py-3 text-left font-medium">Student Name</th>
                            <th scope="col" class="w-16 px-3 py-3 text-center font-medium">Gender</th>
                            @foreach ($this->criteria as $criterion)
                                <th
                                    scope="col"
                                    class="min-w-44 px-3 py-3 text-center font-medium"
                                    wire:key="grade-heading-{{ $criterion->id }}"
                                >
                                    {{ $criterion->is_default ? 'Assignment Score' : $criterion->name }}
                                </th>
                            @endforeach
                            <th scope="col" class="sticky right-0 z-20 w-28 bg-zinc-50 px-3 py-3 text-center font-medium dark:bg-zinc-800">
                                Average Grade
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($this->students as $student)
                            <tr wire:key="grade-student-{{ $student->id }}">
                                <td class="px-3 py-2 text-zinc-500 dark:text-zinc-400">{{ $loop->iteration }}</td>
                                <td class="px-3 py-2 font-medium text-zinc-900 dark:text-white">{{ $student->name }}</td>
                                <td class="px-3 py-2 text-center">{{ $student->gender }}</td>
                                @foreach ($this->criteria as $criterion)
                                    <td class="px-3 py-2 align-top" wire:key="grade-score-cell-{{ $student->id }}-{{ $criterion->id }}">
                                        @if ($criterion->is_default)
                                            <flux:input
                                                type="text"
                                                :value="$this->assignmentAverages[$student->id] ?? ''"
                                                readonly
                                                maxlength="3"
                                                aria-label="{{ $criterion->is_default ? 'Assignment Score' : $criterion->name }} - {{ $student->name }}"
                                                class="min-w-24"
                                                input:class="!rounded-none !border-zinc-200 dark:!border-zinc-700 !bg-zinc-50 dark:!bg-zinc-800 !shadow-none text-center"
                                            />
                                        @else
                                            <flux:input
                                                type="text"
                                                inputmode="numeric"
                                                wire:model.live.debounce.300ms="scores.{{ $student->id }}.{{ $criterion->id }}"
                                                maxlength="3"
                                                aria-label="{{ $criterion->is_default ? 'Assignment Score' : $criterion->name }} - {{ $student->name }}"
                                                class="min-w-24"
                                                input:class="!rounded-none !border-zinc-200 dark:!border-zinc-700 !shadow-none text-center"
                                            />
                                            @error("scores.{$student->id}.{$criterion->id}")
                                                <span class="mt-1 block text-xs text-red-600 dark:text-red-400">{{ $message }}</span>
                                            @enderror
                                        @endif
                                    </td>
                                @endforeach
                                <td class="sticky right-0 z-10 bg-white px-3 py-2 text-center font-semibold tabular-nums text-zinc-900 dark:bg-zinc-900 dark:text-white">
                                    {{ $this->weightedAverages[$student->id] ?? '—' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <flux:error name="scores" />

            <div class="flex justify-end">
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" class="!rounded-none">
                    Save Grades
                </flux:button>
            </div>
        </form>
    @endif
</div>
