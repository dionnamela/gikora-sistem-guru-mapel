<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\Student;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class WeeklyAttendanceSeeder extends Seeder
{
    public function run(): void
    {
        $startDate = Carbon::create(2026, 7, 2);
        $endDate = Carbon::create(2026, 12, 31);

        $weeklyDates = [];

        for ($date = $startDate->copy(); $date->lte($endDate); $date->addWeek()) {
            $weeklyDates[] = $date->copy()->startOfDay();
        }

        foreach (Student::query()->orderBy('id')->cursor() as $student) {
            foreach ($weeklyDates as $index => $attendanceDate) {
                Attendance::query()->firstOrCreate([
                    'student_id' => $student->id,
                    'attendance_date' => $attendanceDate->toDateString(),
                ], [
                    'status' => $this->statusFor($student->id, $index),
                    'note' => null,
                ]);
            }
        }
    }

    private function statusFor(int $studentId, int $weekIndex): string
    {
        $value = ($studentId * 7 + $weekIndex * 5) % 100;

        if ($value < 84) {
            return 'hadir';
        }

        if ($value < 91) {
            return 'sakit';
        }

        if ($value < 96) {
            return 'izin';
        }

        return 'alpa';
    }
}
