<?php

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\ClassGroup;
use App\Models\Student;
use Dompdf\Dompdf;
use Dompdf\Options;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Assignments')] class extends Component
{
    public ?int $selectedClassGroupId = null;

    public ?int $editingAssignmentId = null;

    public ?int $deleteAssignmentId = null;

    public string $deleteAssignmentName = '';

    public string $assignmentDate = '';

    public string $name = '';

    public string $material = '';

    public string $questions = '';

    public array $scores = [];

    public string $whatsAppMessage = '';

    public string $recapPdfPreview = '';

    public string $recapPdfFilename = '';

    #[Computed]
    public function classGroups(): Collection
    {
        return ClassGroup::query()
            ->withCount(['students', 'assignments'])
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function selectedClassGroup(): ?ClassGroup
    {
        if ($this->selectedClassGroupId === null) {
            return null;
        }

        return ClassGroup::query()
            ->withCount(['students', 'assignments'])
            ->find($this->selectedClassGroupId);
    }

    #[Computed]
    public function assignments(): Collection
    {
        if ($this->selectedClassGroupId === null) {
            return new Collection;
        }

        return Assignment::query()
            ->where('class_group_id', $this->selectedClassGroupId)
            ->withCount('submissions')
            ->orderByDesc('assignment_date')
            ->latest('id')
            ->get();
    }

    #[Computed]
    public function students(): Collection
    {
        if ($this->selectedClassGroupId === null) {
            return new Collection;
        }

        return Student::query()
            ->where('class_group_id', $this->selectedClassGroupId)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * @return array{
     *     assignments: Collection<int, Assignment>,
     *     studentRows: list<array{
     *         number: int,
     *         name: string,
     *         gender: string,
     *         scores: list<float|null>,
     *         average: float|null
     *     }>
     * }
     */
    #[Computed]
    public function assignmentRecapData(): array
    {
        if ($this->selectedClassGroupId === null) {
            return [
                'assignments' => new Collection,
                'studentRows' => [],
            ];
        }

        $students = Student::query()
            ->where('class_group_id', $this->selectedClassGroupId)
            ->orderBy('name')
            ->get(['id', 'name', 'gender']);

        $assignments = Assignment::query()
            ->where('class_group_id', $this->selectedClassGroupId)
            ->orderBy('assignment_date')
            ->orderBy('id')
            ->get(['id', 'name']);

        $submissions = AssignmentSubmission::query()
            ->whereIn('assignment_id', $assignments->modelKeys())
            ->whereIn('student_id', $students->modelKeys())
            ->get(['assignment_id', 'student_id', 'score']);

        $scoresByStudent = [];

        foreach ($submissions as $submission) {
            $scoresByStudent[$submission->student_id][$submission->assignment_id] = (float) $submission->score;
        }

        $studentRows = [];

        foreach ($students as $student) {
            $scores = [];
            $recordedScores = [];

            foreach ($assignments as $assignment) {
                $score = $scoresByStudent[$student->id][$assignment->id] ?? null;
                $scores[] = $score;

                if ($score !== null) {
                    $recordedScores[] = $score;
                }
            }

            $studentRows[] = [
                'number' => count($studentRows) + 1,
                'name' => $student->name,
                'gender' => $student->gender,
                'scores' => $scores,
                'average' => $recordedScores === [] ? null : array_sum($recordedScores) / count($recordedScores),
            ];
        }

        return [
            'assignments' => $assignments,
            'studentRows' => $studentRows,
        ];
    }

    #[Computed]
    public function gradedCount(): int
    {
        $count = 0;

        foreach ($this->scores as $score) {
            if ($score !== null && trim((string) $score) !== '') {
                $count++;
            }
        }

        return $count;
    }

    public function showClassGroupDetail(int $classGroupId): void
    {
        $classGroup = ClassGroup::query()->findOrFail($classGroupId);

        $this->selectedClassGroupId = $classGroup->id;
        $this->resetTaskForm();
        unset($this->selectedClassGroup, $this->assignments, $this->students, $this->assignmentRecapData);
    }

    public function backToClassGroups(): void
    {
        $this->selectedClassGroupId = null;
        $this->resetTaskForm();
        unset($this->classGroups, $this->selectedClassGroup, $this->assignments, $this->students, $this->assignmentRecapData);
    }

    public function openCreateModal(): void
    {
        if ($this->selectedClassGroupId === null) {
            return;
        }

        $this->resetTaskForm();
        $this->assignmentDate = today()->toDateString();
        $this->scores = $this->students->mapWithKeys(
            static fn (Student $student): array => [$student->id => ''],
        )->all();

        Flux::modal('assignment-form-modal')->show();
    }

    public function openEditModal(int $assignmentId): void
    {
        if ($this->selectedClassGroupId === null) {
            return;
        }

        $assignment = Assignment::query()
            ->where('class_group_id', $this->selectedClassGroupId)
            ->findOrFail($assignmentId);

        $this->resetValidation();
        $this->editingAssignmentId = $assignment->id;
        $this->assignmentDate = $assignment->assignment_date?->format('Y-m-d') ?? '';
        $this->name = $assignment->name;
        $this->material = $assignment->material;
        $this->questions = $this->sanitizeQuestions($assignment->questions);

        $students = $this->students;
        $existingSubmissions = AssignmentSubmission::query()
            ->where('assignment_id', $assignment->id)
            ->whereIn('student_id', $students->modelKeys())
            ->get(['student_id', 'score'])
            ->keyBy('student_id');

        $this->scores = $students->mapWithKeys(function (Student $student) use ($existingSubmissions): array {
            $submission = $existingSubmissions->get($student->id);

            return [
                $student->id => $this->formatScoreForInput($submission?->score),
            ];
        })->all();

        Flux::modal('assignment-form-modal')->show();
    }

    public function openScoresModal(): void
    {
        if ($this->selectedClassGroupId === null) {
            return;
        }

        $students = $this->students;

        foreach ($students as $student) {
            if (! array_key_exists($student->id, $this->scores)) {
                $this->scores[$student->id] = '';
            }
        }

        Flux::modal('assignment-scores-modal')->show();
    }

    public function applyScores(): void
    {
        $this->validate([
            'scores' => ['array'],
            'scores.*' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
        ], [
            'scores.*.numeric' => 'Score must be a number.',
            'scores.*.decimal' => 'Score may have at most 2 decimal places.',
            'scores.*.between' => 'Score must be between 0 and 100.',
        ]);

        Flux::modal('assignment-scores-modal')->close();
    }

    public function openWhatsAppModal(?int $hour = null): void
    {
        if ($this->selectedClassGroupId === null) {
            return;
        }

        $unsubmittedStudents = $this->students->filter(function (Student $student): bool {
            $score = $this->scores[$student->id] ?? null;

            return $score === null || trim((string) $score) === '';
        })->values();

        $this->setWhatsAppMessage($unsubmittedStudents, $this->name, $this->material, $hour);

        Flux::modal('assignment-whatsapp-modal')->show();
    }

    public function openAssignmentWhatsAppModal(int $assignmentId, ?int $hour = null): void
    {
        if ($this->selectedClassGroupId === null) {
            return;
        }

        $assignment = Assignment::query()
            ->where('class_group_id', $this->selectedClassGroupId)
            ->findOrFail($assignmentId);

        $submittedStudentIds = AssignmentSubmission::query()
            ->where('assignment_id', $assignment->id)
            ->pluck('student_id')
            ->all();

        $unsubmittedStudents = $this->students
            ->reject(static fn (Student $student): bool => in_array($student->id, $submittedStudentIds, true))
            ->values();

        $this->setWhatsAppMessage($unsubmittedStudents, $assignment->name, $assignment->material, $hour);

        Flux::modal('assignment-whatsapp-modal')->show();
    }

    public function closeFormModal(): void
    {
        Flux::modal('assignment-whatsapp-modal')->close();
        Flux::modal('assignment-scores-modal')->close();
        Flux::modal('assignment-form-modal')->close();
        $this->resetTaskForm();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'selectedClassGroupId' => ['required', 'integer', 'exists:class_groups,id'],
            'assignmentDate' => ['required', 'date_format:Y-m-d'],
            'name' => ['required', 'string', 'max:255'],
            'material' => ['required', 'string', 'max:255'],
            'questions' => ['nullable', 'string', 'max:65000'],
            'scores' => ['array'],
            'scores.*' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
        ], [
            'assignmentDate.required' => 'Date is required.',
            'assignmentDate.date_format' => 'Date must be a valid date.',
            'name.required' => 'Assignment name is required.',
            'material.required' => 'Material is required.',
            'scores.*.numeric' => 'Score must be a number.',
            'scores.*.decimal' => 'Score may have at most 2 decimal places.',
            'scores.*.between' => 'Score must be between 0 and 100.',
        ]);

        $students = Student::query()
            ->where('class_group_id', $validated['selectedClassGroupId'])
            ->orderBy('name')
            ->get(['id']);

        $isEditing = $this->editingAssignmentId !== null;

        DB::transaction(function () use ($validated, $students): void {
            $payload = [
                'class_group_id' => $validated['selectedClassGroupId'],
                'assignment_date' => $validated['assignmentDate'],
                'name' => trim($validated['name']),
                'material' => trim($validated['material']),
                'questions' => $this->sanitizeQuestions($validated['questions'] ?? ''),
            ];

            if ($this->editingAssignmentId !== null) {
                $assignment = Assignment::query()
                    ->where('class_group_id', $validated['selectedClassGroupId'])
                    ->findOrFail($this->editingAssignmentId);
                $assignment->update($payload);
            } else {
                $assignment = Assignment::create($payload);
            }

            $studentIdsToDelete = [];

            foreach ($students as $student) {
                $rawScore = $this->scores[$student->id] ?? null;
                $trimmedScore = is_string($rawScore) ? trim($rawScore) : $rawScore;

                if ($trimmedScore === null || $trimmedScore === '') {
                    $studentIdsToDelete[] = $student->id;

                    continue;
                }

                AssignmentSubmission::updateOrCreate(
                    [
                        'assignment_id' => $assignment->id,
                        'student_id' => $student->id,
                    ],
                    [
                        'score' => round((float) $trimmedScore, 2),
                    ],
                );
            }

            if ($studentIdsToDelete !== []) {
                AssignmentSubmission::query()
                    ->where('assignment_id', $assignment->id)
                    ->whereIn('student_id', $studentIdsToDelete)
                    ->delete();
            }
        });

        Flux::modal('assignment-scores-modal')->close();
        Flux::modal('assignment-form-modal')->close();
        $this->resetTaskForm();
        unset($this->assignments, $this->selectedClassGroup, $this->classGroups, $this->assignmentRecapData);

        session()->flash('status', $isEditing ? 'Assignment and scores updated.' : 'Assignment created.');
    }

    public function confirmDelete(int $assignmentId): void
    {
        if ($this->selectedClassGroupId === null) {
            return;
        }

        $assignment = Assignment::query()
            ->where('class_group_id', $this->selectedClassGroupId)
            ->findOrFail($assignmentId);

        $this->deleteAssignmentId = $assignment->id;
        $this->deleteAssignmentName = $assignment->name;

        Flux::modal('delete-assignment-modal')->show();
    }

    public function delete(): void
    {
        if ($this->selectedClassGroupId === null || $this->deleteAssignmentId === null) {
            return;
        }

        $assignment = Assignment::query()
            ->where('class_group_id', $this->selectedClassGroupId)
            ->findOrFail($this->deleteAssignmentId);

        $assignment->delete();

        Flux::modal('delete-assignment-modal')->close();
        $this->reset(['deleteAssignmentId', 'deleteAssignmentName']);
        unset($this->assignments, $this->selectedClassGroup, $this->classGroups, $this->assignmentRecapData);

        session()->flash('status', 'Assignment deleted.');
    }

    public function openRecapPdfPreview(): void
    {
        $recapPdf = $this->generateRecapPdf();
        $this->recapPdfPreview = base64_encode($recapPdf['content']);
        $this->recapPdfFilename = $recapPdf['filename'];

        Flux::modal('assignment-recap-preview')->show();
    }

    public function closeRecapPdfPreview(): void
    {
        Flux::modal('assignment-recap-preview')->close();
        $this->reset(['recapPdfPreview', 'recapPdfFilename']);
    }

    public function exportRecapPdf()
    {
        $recapPdf = $this->generateRecapPdf();

        return Response::streamDownload(fn () => print $recapPdf['content'], $recapPdf['filename'], ['Content-Type' => 'application/pdf']);
    }

    /**
     * @return array{content: string, filename: string}
     */
    private function generateRecapPdf(): array
    {
        $validated = $this->validate([
            'selectedClassGroupId' => ['required', 'integer', 'exists:class_groups,id'],
        ]);

        $classGroup = ClassGroup::query()->findOrFail($validated['selectedClassGroupId']);

        $recapData = $this->assignmentRecapData;

        $html = view('pdf.assignment-recap', [
            'classGroup' => $classGroup,
            'assignments' => $recapData['assignments'],
            'studentRows' => $recapData['studentRows'],
        ])->render();

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'Times-Roman');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $filename = 'rekap-tugas-'.$classGroup->name.'.pdf';
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '-', $filename);

        return [
            'content' => $dompdf->output(),
            'filename' => $filename,
        ];
    }

    private function sanitizeQuestions(?string $value): string
    {
        if ($value === null || trim($value) === '') {
            return '';
        }

        $cleaned = preg_replace('#<(script|style|iframe|object|embed)\b[^>]*>.*?</\1>#is', '', $value) ?? $value;
        $cleaned = preg_replace('#<br\b[^>]*>#i', "\n", $cleaned) ?? $cleaned;
        $cleaned = preg_replace('#</(?:p|div|li|h[1-6]|tr)>#i', "\n", $cleaned) ?? $cleaned;
        $cleaned = strip_tags($cleaned);
        $cleaned = html_entity_decode($cleaned, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $cleaned = strip_tags($cleaned);
        $cleaned = preg_replace("/\r\n|\r/", "\n", $cleaned) ?? $cleaned;
        $cleaned = preg_replace("/\n{3,}/", "\n\n", $cleaned) ?? $cleaned;

        return trim($cleaned);
    }

    private function resolveIndonesianGreeting(?int $hour = null): string
    {
        $resolvedHour = (($hour ?? now()->hour) % 24 + 24) % 24;

        if ($resolvedHour >= 4 && $resolvedHour < 11) {
            return 'pagi';
        }

        if ($resolvedHour >= 11 && $resolvedHour < 15) {
            return 'siang';
        }

        if ($resolvedHour >= 15 && $resolvedHour < 18) {
            return 'sore';
        }

        return 'malam';
    }

    private function setWhatsAppMessage(Collection $unsubmittedStudents, string $taskName, string $taskMaterial, ?int $hour): void
    {
        if ($unsubmittedStudents->isEmpty()) {
            $this->whatsAppMessage = '';

            return;
        }

        $greeting = $this->resolveIndonesianGreeting($hour);
        $taskName = trim($taskName) !== '' ? trim($taskName) : '-';
        $taskMaterial = trim($taskMaterial) !== '' ? trim($taskMaterial) : '-';
        $lines = [
            "Selamat {$greeting}, yang belum mengumpulkan {$taskName}, Materi : {$taskMaterial},",
        ];

        foreach ($unsubmittedStudents as $index => $student) {
            $lines[] = ($index + 1).'. '.$student->name;
        }

        $lines[] = 'Terimakasih';

        $this->whatsAppMessage = implode("\n", $lines);
    }

    private function formatScoreForInput(mixed $score): string
    {
        if ($score === null || $score === '') {
            return '';
        }

        $formatted = rtrim(rtrim((string) $score, '0'), '.');

        return $formatted === '' ? '0' : $formatted;
    }

    private function resetTaskForm(): void
    {
        $this->reset([
            'editingAssignmentId',
            'assignmentDate',
            'name',
            'material',
            'questions',
            'scores',
            'whatsAppMessage',
        ]);
        $this->resetValidation();
    }
};
?>

<div class="space-y-6">
    <div>
        <flux:heading size="xl">Assignments</flux:heading>
        <flux:subheading>Select a class group to view assignments, create tasks, and enter student scores.</flux:subheading>
    </div>

    @if (session('status'))
        <div class="bg-green-50 px-4 py-3 text-sm text-green-800 dark:bg-green-900/30 dark:text-green-300">
            {{ session('status') }}
        </div>
    @endif

    @if ($selectedClassGroupId === null)
        {{-- Initial Class Groups Table --}}
        <div class="overflow-x-auto border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <div class="border-b border-zinc-200 px-5 py-4 dark:border-zinc-700">
                <flux:heading size="lg">Class Groups</flux:heading>
                <flux:subheading>Click Details to view and manage assignments for a class group.</flux:subheading>
            </div>

            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 dark:bg-zinc-800">
                    <tr>
                        <th scope="col" class="w-14 px-4 py-3 text-left font-medium">#</th>
                        <th scope="col" class="px-4 py-3 text-left font-medium">Class Group</th>
                        <th scope="col" class="px-4 py-3 text-center font-medium">Students</th>
                        <th scope="col" class="px-4 py-3 text-center font-medium">Assignments</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @forelse ($this->classGroups as $classGroup)
                        <tr wire:key="rombel-row-{{ $classGroup->id }}">
                            <td class="px-4 py-3 text-zinc-500">{{ $loop->iteration }}</td>
                            <td class="px-4 py-3 font-medium text-zinc-900 dark:text-zinc-100">
                                {{ $classGroup->name }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                <flux:badge size="sm" color="zinc" class="!rounded-none">{{ $classGroup->students_count }} {{ \Illuminate\Support\Str::plural('student', $classGroup->students_count) }}</flux:badge>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <flux:badge size="sm" :color="$classGroup->assignments_count > 0 ? 'blue' : 'zinc'" class="!rounded-none">
                                    {{ $classGroup->assignments_count }} {{ \Illuminate\Support\Str::plural('assignment', $classGroup->assignments_count) }}
                                </flux:badge>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <flux:button
                                    size="sm"
                                    variant="primary"
                                    icon="eye"
                                    class="!rounded-none"
                                    wire:click="showClassGroupDetail({{ $classGroup->id }})">
                                    Details
                                </flux:button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-zinc-500 dark:text-zinc-400">
                                No class groups yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        {{-- Class Group Detail & Assignments List --}}
        <div class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3 border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex flex-wrap items-center gap-3">
                    <flux:button size="sm" variant="ghost" icon="arrow-left" class="!rounded-none" wire:click="backToClassGroups">
                        Back
                    </flux:button>
                    <div>
                        <flux:heading size="lg">Class Group: {{ $this->selectedClassGroup?->name }}</flux:heading>
                        <flux:subheading>
                            {{ $this->students->count() }} {{ \Illuminate\Support\Str::plural('student', $this->students->count()) }} &bull; {{ $this->assignments->count() }} {{ \Illuminate\Support\Str::plural('assignment', $this->assignments->count()) }}
                        </flux:subheading>
                    </div>
                </div>

                <div class="flex flex-wrap gap-2">
                    <flux:button
                        icon="document-arrow-down"
                        class="!rounded-none"
                        wire:click="openRecapPdfPreview"
                        wire:loading.attr="disabled"
                        wire:target="openRecapPdfPreview">
                        Rekap PDF
                    </flux:button>
                    <flux:button variant="primary" icon="plus" class="!rounded-none" wire:click="openCreateModal">
                        Add Assignment
                    </flux:button>
                </div>
            </div>

            <div class="overflow-x-auto border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
                <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                    <thead class="bg-zinc-50 dark:bg-zinc-800">
                        <tr>
                            <th scope="col" class="w-14 px-4 py-3 text-left font-medium">#</th>
                            <th scope="col" class="px-4 py-3 text-left font-medium">Date</th>
                            <th scope="col" class="px-4 py-3 text-left font-medium">Assignment Name</th>
                            <th scope="col" class="px-4 py-3 text-left font-medium">Material</th>
                            <th scope="col" class="px-4 py-3 text-left font-medium">Questions</th>
                            <th scope="col" class="px-4 py-3 text-center font-medium">Graded</th>
                            <th scope="col" class="px-4 py-3 text-right font-medium">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @forelse ($this->assignments as $assignment)
                            @php($cleanQuestion = $this->sanitizeQuestions($assignment->questions))
                            <tr wire:key="assignment-row-{{ $assignment->id }}">
                                <td class="px-4 py-3 text-zinc-500">{{ $loop->iteration }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-zinc-700 dark:text-zinc-300">
                                    {{ $assignment->assignment_date?->format('d M Y') ?? '-' }}
                                </td>
                                <td class="px-4 py-3 font-medium text-zinc-900 dark:text-zinc-100">
                                    {{ $assignment->name }}
                                </td>
                                <td class="px-4 py-3 text-zinc-700 dark:text-zinc-300">
                                    {{ $assignment->material }}
                                </td>
                                <td class="max-w-xs px-4 py-3 text-zinc-500 dark:text-zinc-400">
                                    @if ($cleanQuestion !== '')
                                        <span class="block truncate">{{ \Illuminate\Support\Str::limit($cleanQuestion, 60) }}</span>
                                    @else
                                        <span>-</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <flux:badge size="sm" :color="$assignment->submissions_count > 0 ? 'green' : 'zinc'" class="!rounded-none">
                                        {{ $assignment->submissions_count }} / {{ $this->students->count() }}
                                    </flux:badge>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex justify-end gap-2">
                                        <flux:button
                                            size="sm"
                                            icon="chat-bubble-left-ellipsis"
                                            class="!rounded-none"
                                            x-on:click="$wire.openAssignmentWhatsAppModal({{ $assignment->id }}, (new Date()).getHours())">
                                            Chat WA
                                        </flux:button>
                                        <flux:button
                                            size="sm"
                                            icon="pencil-square"
                                            class="!rounded-none"
                                            wire:click="openEditModal({{ $assignment->id }})">
                                            Edit
                                        </flux:button>
                                        <flux:button
                                            size="sm"
                                            variant="danger"
                                            icon="trash"
                                            class="!rounded-none"
                                            wire:click="confirmDelete({{ $assignment->id }})">
                                            Delete
                                        </flux:button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-zinc-500 dark:text-zinc-400">
                                    No assignments for {{ $this->selectedClassGroup?->name }} yet. Click "Add Assignment" to create one.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- Create / Edit Assignment Modal --}}
    <flux:modal name="assignment-form-modal" class="w-full !rounded-none md:w-[92vw] md:max-w-3xl">
        <form wire:submit="save" class="space-y-5">
            <div>
                <flux:heading size="lg">
                    {{ $editingAssignmentId ? 'Edit Assignment' : 'Add Assignment' }}
                </flux:heading>
                <flux:subheading>
                    Class Group: {{ $this->selectedClassGroup?->name }}
                </flux:subheading>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <flux:input
                        type="date"
                        wire:model="assignmentDate"
                        label="Date"
                        class="!rounded-none"
                        required />
                    <flux:error name="assignmentDate" />
                </div>

                <div>
                    <flux:input
                        wire:model="name"
                        label="Assignment Name"
                        placeholder="e.g. Chapter 1 Exercise"
                        class="!rounded-none"
                        required />
                    <flux:error name="name" />
                </div>

                <div>
                    <flux:input
                        wire:model="material"
                        label="Material"
                        placeholder="e.g. Fractions"
                        class="!rounded-none"
                        required />
                    <flux:error name="material" />
                </div>
            </div>

            <flux:field>
                <flux:label>Questions (Optional)</flux:label>
                <div
                    x-data="{
                        getLineBounds(editor) {
                            const value = editor.value;
                            const start = editor.selectionStart;
                            const end = editor.selectionEnd;
                            const effectiveEnd = end > start && value[end - 1] === '\n' ? end - 1 : end;
                            const lineStart = start === 0 ? 0 : value.lastIndexOf('\n', start - 1) + 1;
                            const nextBreak = value.indexOf('\n', effectiveEnd);
                            const lineEnd = nextBreak === -1 ? value.length : nextBreak;

                            return { value, start, end, lineStart, lineEnd };
                        },
                        wrapSelection(before, after = before, placeholder = 'text') {
                            const editor = this.$refs.questionEditor;
                            const start = editor.selectionStart;
                            const end = editor.selectionEnd;
                            const selected = editor.value.slice(start, end);

                            editor.setRangeText(before + (selected || placeholder) + after, start, end, 'select');
                            editor.dispatchEvent(new Event('input', { bubbles: true }));
                            editor.focus();
                        },
                        applyHeading() {
                            const editor = this.$refs.questionEditor;
                            const { value, lineStart, lineEnd } = this.getLineBounds(editor);
                            const selected = value.slice(lineStart, lineEnd);
                            const lines = selected.split('\n');
                            const nonEmptyLines = lines.filter((line) => line.trim() !== '');
                            const allHeadings = nonEmptyLines.length > 0 && nonEmptyLines.every((line) => /^##\s+/.test(line));

                            const formatted = lines.map((line) => {
                                if (allHeadings) {
                                    return line.replace(/^##\s+/, '');
                                }

                                return line.trim() === '' && lines.length > 1 ? line : '## ' + line.replace(/^##\s+/, '');
                            }).join('\n');

                            editor.setRangeText(formatted, lineStart, lineEnd, 'select');
                            editor.dispatchEvent(new Event('input', { bubbles: true }));
                            editor.focus();
                        },
                        applyBulletList() {
                            const editor = this.$refs.questionEditor;
                            const { value, lineStart, lineEnd } = this.getLineBounds(editor);
                            const selected = value.slice(lineStart, lineEnd);
                            const lines = selected.split('\n');
                            const nonEmptyLines = lines.filter((line) => line.trim() !== '');
                            const allBulleted = nonEmptyLines.length > 0 && nonEmptyLines.every((line) => /^-\s+/.test(line));

                            const formatted = lines.map((line) => {
                                if (allBulleted) {
                                    return line.replace(/^-\s+/, '');
                                }

                                if (lines.length > 1 && line.trim() === '') {
                                    return '';
                                }

                                const cleaned = line.replace(/^(?:-\s+|\d+\.\s+)/, '');

                                return '- ' + cleaned;
                            }).join('\n');

                            const selectMode = lines.length === 1 && selected.trim() === '' ? 'end' : 'select';
                            editor.setRangeText(formatted, lineStart, lineEnd, selectMode);
                            editor.dispatchEvent(new Event('input', { bubbles: true }));
                            editor.focus();
                        },
                        applyOrderedList() {
                            const editor = this.$refs.questionEditor;
                            const { value, lineStart, lineEnd } = this.getLineBounds(editor);
                            const selected = value.slice(lineStart, lineEnd);
                            const lines = selected.split('\n');
                            const nonEmptyLines = lines.filter((line) => line.trim() !== '');
                            const allOrdered = nonEmptyLines.length > 0 && nonEmptyLines.every((line) => /^\d+\.\s+/.test(line));

                            let startNumber = 1;

                            if (!allOrdered && lineStart > 0) {
                                const prevLineStart = value.lastIndexOf('\n', Math.max(0, lineStart - 2)) + 1;
                                const prevLine = value.slice(prevLineStart, lineStart - 1);
                                const prevMatch = prevLine.match(/^\s*(\d+)\.\s+/);

                                if (prevMatch) {
                                    startNumber = parseInt(prevMatch[1], 10) + 1;
                                }
                            }

                            let counter = startNumber;
                            const formatted = lines.map((line) => {
                                if (allOrdered) {
                                    return line.replace(/^\d+\.\s+/, '');
                                }

                                if (lines.length > 1 && line.trim() === '') {
                                    return '';
                                }

                                const cleaned = line.replace(/^(?:-\s+|\d+\.\s+)/, '');
                                const numbered = `${counter}. ${cleaned}`;
                                counter++;

                                return numbered;
                            }).join('\n');

                            const selectMode = lines.length === 1 && selected.trim() === '' ? 'end' : 'select';
                            editor.setRangeText(formatted, lineStart, lineEnd, selectMode);
                            editor.dispatchEvent(new Event('input', { bubbles: true }));
                            editor.focus();
                        },
                        handleEnter(event) {
                            const editor = this.$refs.questionEditor;
                            const start = editor.selectionStart;
                            const end = editor.selectionEnd;

                            if (start !== end) {
                                return;
                            }

                            const value = editor.value;
                            const lineStart = start === 0 ? 0 : value.lastIndexOf('\n', start - 1) + 1;
                            const currentBeforeCursor = value.slice(lineStart, start);

                            const orderedMatch = currentBeforeCursor.match(/^(\s*)(\d+)\.\s(.*)$/);
                            if (orderedMatch) {
                                event.preventDefault();
                                const indent = orderedMatch[1];
                                const currentNumber = parseInt(orderedMatch[2], 10);
                                const content = orderedMatch[3];

                                if (content.trim() === '' && start === (value.indexOf('\n', start) === -1 ? value.length : value.indexOf('\n', start))) {
                                    editor.setRangeText('', lineStart, start, 'end');
                                } else {
                                    const insertion = `\n${indent}${currentNumber + 1}. `;
                                    editor.setRangeText(insertion, start, start, 'end');
                                }

                                editor.dispatchEvent(new Event('input', { bubbles: true }));
                                return;
                            }

                            const bulletMatch = currentBeforeCursor.match(/^(\s*)-\s(.*)$/);
                            if (bulletMatch) {
                                event.preventDefault();
                                const indent = bulletMatch[1];
                                const content = bulletMatch[2];

                                if (content.trim() === '' && start === (value.indexOf('\n', start) === -1 ? value.length : value.indexOf('\n', start))) {
                                    editor.setRangeText('', lineStart, start, 'end');
                                } else {
                                    const insertion = `\n${indent}- `;
                                    editor.setRangeText(insertion, start, start, 'end');
                                }

                                editor.dispatchEvent(new Event('input', { bubbles: true }));
                            }
                        }
                    }"
                    class="overflow-hidden border border-zinc-300 dark:border-zinc-600">
                    <div class="flex flex-wrap items-center gap-1 border-b border-zinc-200 bg-zinc-50 p-2 dark:border-zinc-700 dark:bg-zinc-800">
                        <button type="button" x-on:click.prevent="wrapSelection('**')" class="px-2 py-1 font-bold hover:bg-zinc-200 dark:hover:bg-zinc-700" title="Bold">B</button>
                        <button type="button" x-on:click.prevent="wrapSelection('_')" class="px-2 py-1 italic hover:bg-zinc-200 dark:hover:bg-zinc-700" title="Italic">I</button>
                        <button type="button" x-on:click.prevent="applyHeading()" class="px-2 py-1 text-sm font-semibold hover:bg-zinc-200 dark:hover:bg-zinc-700" title="Heading">H</button>
                        <span class="mx-1 h-5 border-s border-zinc-300 dark:border-zinc-600"></span>
                        <button type="button" x-on:click.prevent="applyBulletList()" class="px-2 py-1 text-xs hover:bg-zinc-200 dark:hover:bg-zinc-700" title="Bulleted list">UL</button>
                        <button type="button" x-on:click.prevent="applyOrderedList()" class="px-2 py-1 text-xs hover:bg-zinc-200 dark:hover:bg-zinc-700" title="Numbered list">OL</button>
                        <button type="button" x-on:click.prevent="wrapSelection('[', '](url)', 'link text')" class="px-2 py-1 text-xs hover:bg-zinc-200 dark:hover:bg-zinc-700" title="Insert link">URL</button>
                        <button type="button" x-on:click.prevent="wrapSelection('![', '](url)', 'image description')" class="px-2 py-1 text-xs hover:bg-zinc-200 dark:hover:bg-zinc-700" title="Insert image">IMG</button>
                    </div>
                    <textarea
                        x-ref="questionEditor"
                        x-on:keydown.enter="handleEnter($event)"
                        wire:model="questions"
                        rows="9"
                        class="block w-full resize-y border-0 bg-white px-4 py-3 text-sm text-zinc-900 outline-none placeholder:text-zinc-400 focus:ring-0 dark:bg-zinc-900 dark:text-zinc-100"
                        placeholder="Write questions here (optional)..."></textarea>
                </div>
                <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                    Questions are optional (plain text / Markdown, HTML tags are stripped automatically). Select multiple lines and click OL for automatic numbering (1, 2, 3, ...).
                </p>
                <flux:error name="questions" />
            </flux:field>

            <div class="flex flex-wrap items-center justify-between gap-3 border border-zinc-200 bg-zinc-50 px-4 py-3 dark:border-zinc-700 dark:bg-zinc-800/60">
                <div>
                    <div class="text-sm font-medium text-zinc-900 dark:text-zinc-100">Assignment / Student Scores</div>
                    <div class="text-xs text-zinc-500 dark:text-zinc-400">
                        Optional when creating an assignment. {{ $this->gradedCount }} of {{ $this->students->count() }} {{ \Illuminate\Support\Str::plural('student', $this->students->count()) }} graded.
                    </div>
                </div>
                <flux:button type="button" icon="users" class="!rounded-none" wire:click="openScoresModal">
                    Assignment
                </flux:button>
            </div>
            <flux:error name="scores" />
            <flux:error name="scores.*" />

            <div class="flex flex-wrap justify-end gap-2 pt-2">
                <flux:button type="button" variant="ghost" class="!rounded-none" wire:click="closeFormModal">
                    Cancel
                </flux:button>
                <flux:button type="submit" variant="primary" class="!rounded-none" wire:loading.attr="disabled" wire:target="save">
                    {{ $editingAssignmentId ? 'Save Changes' : 'Save Assignment' }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Student Scores Modal (Assignment) --}}
    <flux:modal name="assignment-scores-modal" class="w-full !rounded-none md:w-[90vw] md:max-w-2xl">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Assignment — Student Scores</flux:heading>
                <flux:subheading>
                    Class Group: {{ $this->selectedClassGroup?->name }}
                    @if (filled($name))
                        &bull; {{ $name }}
                    @endif
                </flux:subheading>
            </div>

            @if ($this->students->isEmpty())
                <div class="border border-dashed border-zinc-300 px-4 py-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                    This class group does not have any students yet.
                </div>
            @else
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    Scores are optional. Leave the score blank for students who have not completed the assignment.
                </p>

                <div class="max-h-[55vh] overflow-y-auto border border-zinc-200 dark:border-zinc-700">
                    <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                        <thead class="sticky top-0 bg-zinc-50 dark:bg-zinc-800">
                            <tr>
                                <th scope="col" class="w-12 px-4 py-3 text-left font-medium">#</th>
                                <th scope="col" class="px-4 py-3 text-left font-medium">Student Name</th>
                                <th scope="col" class="w-40 px-4 py-3 text-left font-medium">Score (0-100)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @foreach ($this->students as $student)
                                <tr wire:key="modal-student-score-{{ $student->id }}">
                                    <td class="px-4 py-2.5 text-zinc-500">{{ $loop->iteration }}</td>
                                    <td class="px-4 py-2.5 font-medium text-zinc-900 dark:text-zinc-100">
                                        {{ $student->name }}
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <input
                                            type="number"
                                            wire:model="scores.{{ $student->id }}"
                                            min="0"
                                            max="100"
                                            step="0.01"
                                            placeholder="Not graded"
                                            aria-label="Score for {{ $student->name }}"
                                            class="w-full rounded-none border border-zinc-300 bg-white px-3 py-1.5 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-100 dark:placeholder:text-zinc-500">
                                        <flux:error name="scores.{{ $student->id }}" />
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-2">
                @if ($this->students->isNotEmpty())
                    <flux:button
                        type="button"
                        icon="chat-bubble-left-ellipsis"
                        class="!rounded-none"
                        x-on:click="$wire.openWhatsAppModal((new Date()).getHours())">
                        Chat WA
                    </flux:button>
                @else
                    <div></div>
                @endif

                <div class="flex gap-2">
                    <flux:modal.close>
                        <flux:button type="button" variant="ghost" class="!rounded-none">Close</flux:button>
                    </flux:modal.close>
                    @if ($this->students->isNotEmpty())
                        <flux:button type="button" variant="primary" class="!rounded-none" wire:click="applyScores">
                            Save Scores
                        </flux:button>
                    @endif
                </div>
            </div>
        </div>
    </flux:modal>

    {{-- WhatsApp Reminder Text Modal --}}
    <flux:modal name="assignment-whatsapp-modal" class="w-full !rounded-none md:w-[90vw] md:max-w-xl">
        <div
            x-data="{
                copied: false,
                copyMessage() {
                    const textarea = this.$refs.waText;
                    if (!textarea || !textarea.value) {
                        return;
                    }

                    const markCopied = () => {
                        this.copied = true;
                        setTimeout(() => {
                            this.copied = false;
                        }, 2000);
                    };

                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(textarea.value).then(markCopied).catch(() => {
                            textarea.select();
                            document.execCommand('copy');
                            markCopied();
                        });
                    } else {
                        textarea.select();
                        document.execCommand('copy');
                        markCopied();
                    }
                }
            }"
            class="space-y-5">
            <div>
                <flux:heading size="lg">Chat WA</flux:heading>
                <flux:subheading>Copy the text below and send it manually via WhatsApp.</flux:subheading>
            </div>

            @if ($whatsAppMessage === '')
                <div class="border border-dashed border-zinc-300 px-4 py-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                    All students already have scores for this assignment.
                </div>
            @else
                <textarea
                    x-ref="waText"
                    wire:model="whatsAppMessage"
                    rows="10"
                    readonly
                    aria-label="WhatsApp reminder text"
                    class="block w-full resize-y rounded-none border border-zinc-300 bg-zinc-50 px-4 py-3 text-sm text-zinc-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20 dark:border-zinc-600 dark:bg-zinc-950 dark:text-zinc-100"></textarea>
            @endif

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button type="button" variant="ghost" class="!rounded-none">Close</flux:button>
                </flux:modal.close>
                @if ($whatsAppMessage !== '')
                    <flux:button
                        type="button"
                        variant="primary"
                        icon="clipboard-document"
                        class="!rounded-none"
                        x-on:click="copyMessage()">
                        <span x-show="!copied">Copy Text</span>
                        <span x-show="copied" x-cloak>Copied!</span>
                    </flux:button>
                @endif
            </div>
        </div>
    </flux:modal>

    {{-- Delete Confirmation Modal --}}
    <flux:modal name="assignment-recap-preview" class="w-full !rounded-none md:w-[95vw] md:max-w-6xl">
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">Preview Rekap Tugas</flux:heading>
                <flux:subheading>{{ $this->selectedClassGroup?->name }}</flux:subheading>
            </div>

            @if ($recapPdfPreview !== '')
                <iframe
                    src="data:application/pdf;base64,{{ $recapPdfPreview }}"
                    title="Preview PDF rekap tugas"
                    class="h-[70vh] w-full border border-zinc-200 dark:border-zinc-700"></iframe>
            @endif

            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" class="!rounded-none" wire:click="closeRecapPdfPreview">
                    Tutup
                </flux:button>
                <flux:button
                    type="button"
                    variant="primary"
                    icon="arrow-down-tray"
                    class="!rounded-none"
                    wire:click="exportRecapPdf"
                    wire:loading.attr="disabled"
                    wire:target="exportRecapPdf">
                    Unduh PDF
                </flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="delete-assignment-modal" class="!rounded-none md:w-96">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Delete assignment?</flux:heading>
                <flux:text class="mt-2">
                    You are about to delete <strong>{{ $deleteAssignmentName }}</strong> along with its student scores. This action cannot be undone.
                </flux:text>
            </div>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost" class="!rounded-none">Cancel</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" class="!rounded-none" wire:click="delete">Delete</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
