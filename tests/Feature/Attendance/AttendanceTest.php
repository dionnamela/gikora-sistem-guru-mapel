<?php

use App\Models\Attendance;
use App\Models\ClassGroup;
use App\Models\Student;
use App\Models\User;
use Livewire\Livewire;

test('guests are redirected from the attendance page', function () {
    $this->get(route('attendance.index'))
        ->assertRedirect(route('login'));
});

test('the selected class group shows only its students with present as the default status', function () {
    $this->travelTo('2026-12-04 10:00:00');

    $classGroup = ClassGroup::create(['name' => '7 Filipi']);
    $otherClassGroup = ClassGroup::create(['name' => '8 Pluto']);
    $student = Student::create([
        'name' => 'Maya Putri',
        'birth_date' => '2012-07-24',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);
    $otherStudent = Student::create([
        'name' => 'Rian Saputra',
        'birth_date' => '2012-04-22',
        'class_group_id' => $otherClassGroup->id,
        'gender' => 'L',
    ]);
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::attendance.index')
        ->assertSet('attendanceDate', '2026-12-04')
        ->assertSet('classGroupId', '')
        ->assertSee('Select a class group...')
        ->set('classGroupId', $classGroup->id)
        ->assertSee($student->name)
        ->assertDontSee($otherStudent->name)
        ->assertSet("attendance.{$student->id}.status", 'hadir');
});

test('attendance records are saved for every student in the selected class group', function () {
    $this->travelTo('2026-12-04 10:00:00');

    $classGroup = ClassGroup::create(['name' => '7 Filipi']);
    $student = Student::create([
        'name' => 'Maya Putri',
        'birth_date' => '2012-07-24',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);
    $anotherStudent = Student::create([
        'name' => 'Rian Saputra',
        'birth_date' => '2012-04-22',
        'class_group_id' => $classGroup->id,
        'gender' => 'L',
    ]);
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::attendance.index')
        ->set('classGroupId', $classGroup->id)
        ->set("attendance.{$student->id}.status", 'sakit')
        ->set("attendance.{$student->id}.note", 'Demam')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Attendance saved successfully.');

    $this->assertDatabaseHas('attendances', [
        'student_id' => $student->id,
        'status' => 'sakit',
        'note' => 'Demam',
    ]);
    expect(Attendance::query()
        ->where('student_id', $student->id)
        ->whereDate('attendance_date', '2026-12-04')
        ->exists())->toBeTrue();

    $this->assertDatabaseHas('attendances', [
        'student_id' => $anotherStudent->id,
        'status' => 'hadir',
        'note' => null,
    ]);
    expect(Attendance::query()
        ->where('student_id', $anotherStudent->id)
        ->whereDate('attendance_date', '2026-12-04')
        ->exists())->toBeTrue();
});

test('existing attendance is loaded and updated without creating duplicates', function () {
    $this->travelTo('2026-12-04 10:00:00');

    $classGroup = ClassGroup::create(['name' => '7 Filipi']);
    $student = Student::create([
        'name' => 'Maya Putri',
        'birth_date' => '2012-07-24',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);
    Attendance::create([
        'student_id' => $student->id,
        'attendance_date' => '2026-12-04',
        'status' => 'izin',
        'note' => 'Urusan keluarga',
    ]);
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::attendance.index')
        ->set('classGroupId', $classGroup->id)
        ->assertSet("attendance.{$student->id}.status", 'izin')
        ->assertSet("attendance.{$student->id}.note", 'Urusan keluarga')
        ->set("attendance.{$student->id}.status", 'hadir')
        ->set("attendance.{$student->id}.note", '')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseCount('attendances', 1);
    $this->assertDatabaseHas('attendances', [
        'student_id' => $student->id,
        'status' => 'hadir',
        'note' => null,
    ]);
    expect(Attendance::query()
        ->where('student_id', $student->id)
        ->whereDate('attendance_date', '2026-12-04')
        ->exists())->toBeTrue();
});

test('attendance cannot be submitted for a student outside the selected class group', function () {
    $classGroup = ClassGroup::create(['name' => '7 Filipi']);
    $otherClassGroup = ClassGroup::create(['name' => '8 Pluto']);
    $student = Student::create([
        'name' => 'Maya Putri',
        'birth_date' => '2012-07-24',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);
    $otherStudent = Student::create([
        'name' => 'Rian Saputra',
        'birth_date' => '2012-04-22',
        'class_group_id' => $otherClassGroup->id,
        'gender' => 'L',
    ]);
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::attendance.index')
        ->set('classGroupId', $classGroup->id)
        ->set("attendance.{$otherStudent->id}.status", 'hadir')
        ->set("attendance.{$otherStudent->id}.note", '')
        ->call('save')
        ->assertHasErrors('attendance');

    $this->assertDatabaseCount('attendances', 0);
});

test('attendance rejects status values outside the available options', function () {
    $classGroup = ClassGroup::create(['name' => '7 Filipi']);
    $student = Student::create([
        'name' => 'Maya Putri',
        'birth_date' => '2012-07-24',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::attendance.index')
        ->set('classGroupId', $classGroup->id)
        ->set("attendance.{$student->id}.status", 'unknown')
        ->call('save')
        ->assertHasErrors(["attendance.{$student->id}.status"]);

    $this->assertDatabaseCount('attendances', 0);
});

test('guests are redirected from the attendance history page', function () {
    $this->get(route('attendance.history'))
        ->assertRedirect(route('login'));
});

test('attendance history shows records only for the selected class group', function () {
    $classGroup = ClassGroup::create(['name' => '7 Filipi']);
    $otherClassGroup = ClassGroup::create(['name' => '8 Pluto']);

    $student = Student::create([
        'name' => 'Maya Putri',
        'birth_date' => '2012-07-24',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);
    $otherStudent = Student::create([
        'name' => 'Rian Saputra',
        'birth_date' => '2012-04-22',
        'class_group_id' => $otherClassGroup->id,
        'gender' => 'L',
    ]);

    Attendance::create([
        'student_id' => $student->id,
        'attendance_date' => '2026-12-04',
        'status' => 'sakit',
        'note' => 'Demam',
    ]);
    Attendance::create([
        'student_id' => $otherStudent->id,
        'attendance_date' => '2026-12-04',
        'status' => 'alpa',
        'note' => null,
    ]);

    $this->actingAs(User::factory()->create());

    Livewire::test('pages::attendance.history')
        ->assertSet('classGroupId', '')
        ->assertSee('Select a class group to view')
        ->set('classGroupId', $classGroup->id)
        ->assertSee('04 Dec 2026')
        ->assertDontSee($student->name)
        ->assertDontSee($otherStudent->name)
        ->call('showDateDetails', '2026-12-04')
        ->assertSee($student->name)
        ->assertDontSee($otherStudent->name)
        ->assertSee('Demam')
        ->assertSee('Sick');
});
