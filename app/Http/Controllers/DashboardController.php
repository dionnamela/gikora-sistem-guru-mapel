<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Attendance;
use App\Models\ClassGroup;
use App\Models\GradeCriterion;
use App\Models\Student;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $statistics = [
            'students' => Student::query()->count(),
            'classGroups' => ClassGroup::query()->count(),
            'assignments' => Assignment::query()->count(),
            'submissions' => AssignmentSubmission::query()->count(),
            'criteria' => GradeCriterion::query()->count(),
            'attendances' => Attendance::query()->count(),
        ];

        $classGroups = ClassGroup::query()
            ->select(['id', 'name'])
            ->withCount('students')
            ->orderByDesc('students_count')
            ->orderBy('name')
            ->limit(6)
            ->get();
        $largestClassGroupSize = (int) ($classGroups->max('students_count') ?? 0);
        $classGroupDistribution = $classGroups->map(
            static function (ClassGroup $classGroup) use ($largestClassGroupSize): array {
                $studentCount = (int) $classGroup->students_count;

                return [
                    'name' => $classGroup->name,
                    'studentCount' => $studentCount,
                    'barWidth' => $largestClassGroupSize > 0
                        ? (int) round($studentCount / $largestClassGroupSize * 100)
                        : 0,
                ];
            },
        );

        $attendanceCounts = Attendance::query()
            ->whereDate('attendance_date', today())
            ->select('status')
            ->selectRaw('count(*) as total')
            ->groupBy('status')
            ->get()
            ->keyBy('status');
        $attendanceTodayCount = (int) $attendanceCounts->sum('total');
        $attendanceLabels = [
            'hadir' => 'Hadir',
            'sakit' => 'Sakit',
            'izin' => 'Izin',
            'alpa' => 'Alpa',
        ];
        $attendanceStatuses = collect(Attendance::STATUSES)
            ->map(static function (string $status) use (
                $attendanceCounts,
                $attendanceLabels,
                $attendanceTodayCount,
            ): array {
                $count = (int) ($attendanceCounts->get($status)?->total ?? 0);

                return [
                    'key' => $status,
                    'label' => $attendanceLabels[$status],
                    'count' => $count,
                    'percentage' => $attendanceTodayCount > 0
                        ? (int) round($count / $attendanceTodayCount * 100)
                        : 0,
                ];
            });

        $recentAssignments = Assignment::query()
            ->with('classGroup:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get(['id', 'class_group_id', 'name', 'assignment_date']);

        return view('dashboard', compact(
            'statistics',
            'classGroupDistribution',
            'largestClassGroupSize',
            'attendanceStatuses',
            'attendanceTodayCount',
            'recentAssignments',
        ));
    }
}
