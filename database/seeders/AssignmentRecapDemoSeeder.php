<?php

namespace Database\Seeders;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\ClassGroup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AssignmentRecapDemoSeeder extends Seeder
{
    private const COMPLETION_RATES = [0.35, 0.5, 0.65, 0.8, 0.45, 0.7, 0.9, 0.55, 0.75, 1.0];

    private const MATERIALS = ['Bilangan Bulat', 'Pecahan', 'Aljabar', 'Geometri', 'Statistika'];

    public function run(): void
    {
        DB::transaction(function (): void {
            $classGroups = ClassGroup::query()
                ->withCount('assignments')
                ->orderBy('id')
                ->get();

            foreach ($classGroups as $classGroup) {
                $existingAssignmentCount = (int) $classGroup->assignments_count;
                $assignmentsToCreate = 10 - $existingAssignmentCount;

                if ($assignmentsToCreate <= 0) {
                    continue;
                }

                $students = $classGroup->students()
                    ->orderBy('id')
                    ->get(['id'])
                    ->values();

                $latestAssignmentDate = $classGroup->assignments()
                    ->whereNotNull('assignment_date')
                    ->max('assignment_date');

                $firstAssignmentDate = $latestAssignmentDate !== null
                    ? Carbon::parse($latestAssignmentDate)->addDay()
                    : today()->subDays($assignmentsToCreate - 1);

                for ($taskNumber = $existingAssignmentCount + 1; $taskNumber <= 10; $taskNumber++) {
                    $assignment = Assignment::create([
                        'class_group_id' => $classGroup->id,
                        'assignment_date' => $firstAssignmentDate->copy()->addDays($taskNumber - $existingAssignmentCount - 1),
                        'name' => "Tugas Simulasi {$taskNumber}",
                        'material' => self::MATERIALS[($taskNumber - 1) % count(self::MATERIALS)],
                        'questions' => '',
                    ]);

                    if ($students->isEmpty()) {
                        continue;
                    }

                    $completionRate = self::COMPLETION_RATES[($taskNumber - 1) % count(self::COMPLETION_RATES)];
                    $completionCount = (int) round($students->count() * $completionRate);
                    $startIndex = ($classGroup->id * 3 + $taskNumber * 7) % $students->count();

                    for ($studentOffset = 0; $studentOffset < $completionCount; $studentOffset++) {
                        $student = $students->get(($startIndex + $studentOffset) % $students->count());

                        AssignmentSubmission::create([
                            'assignment_id' => $assignment->id,
                            'student_id' => $student->id,
                            'score' => 60 + (($student->id * 17 + $taskNumber * 13 + $classGroup->id) % 41),
                        ]);
                    }
                }
            }
        });
    }
}
