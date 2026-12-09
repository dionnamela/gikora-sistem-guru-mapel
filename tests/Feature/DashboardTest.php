<?php

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Attendance;
use App\Models\ClassGroup;
use App\Models\Student;
use App\Models\User;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('the dashboard summarizes school records and recent activity', function () {
    $this->travelTo('2026-12-09 11:00:00');

    $classGroup = ClassGroup::create(['name' => '7 Filipi']);
    $firstStudent = Student::create([
        'name' => 'Maya Putri',
        'birth_date' => '2012-07-24',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);
    $secondStudent = Student::create([
        'name' => 'Rian Saputra',
        'birth_date' => '2012-04-22',
        'class_group_id' => $classGroup->id,
        'gender' => 'L',
    ]);
    $assignment = Assignment::create([
        'class_group_id' => $classGroup->id,
        'name' => 'Tugas Persamaan',
    ]);
    AssignmentSubmission::create([
        'assignment_id' => $assignment->id,
        'student_id' => $firstStudent->id,
        'score' => 90,
    ]);
    Attendance::create([
        'student_id' => $firstStudent->id,
        'attendance_date' => '2026-12-09',
        'status' => 'hadir',
    ]);
    Attendance::create([
        'student_id' => $secondStudent->id,
        'attendance_date' => '2026-12-09',
        'status' => 'sakit',
    ]);
    Attendance::create([
        'student_id' => $secondStudent->id,
        'attendance_date' => '2026-12-08',
        'status' => 'hadir',
    ]);
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Siswa terdaftar')
        ->assertSee('Rombel')
        ->assertSee('Tugas dibuat')
        ->assertSee('Pengumpulan tugas')
        ->assertSee('Kriteria nilai')
        ->assertSee('Presensi tersimpan')
        ->assertSee('Distribusi siswa per rombel')
        ->assertSee('2 siswa')
        ->assertSee('Kehadiran hari ini')
        ->assertSee('catatan hari ini')
        ->assertSee('Hadir')
        ->assertSee('Sakit')
        ->assertSee($classGroup->name)
        ->assertSee($assignment->name);
});
