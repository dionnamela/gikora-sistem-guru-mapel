<?php

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\ClassGroup;
use App\Models\Student;
use App\Models\User;
use Livewire\Livewire;

test('guests are redirected from the assignments page', function () {
    $this->get(route('assignments.index'))
        ->assertRedirect(route('login'));
});

test('the assignment form shows students only from the selected class group', function () {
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

    Livewire::test('pages::assignments.index')
        ->assertSee('Pilih rombel')
        ->set('classGroupId', $classGroup->id)
        ->call('addTask')
        ->assertSee('Nama tugas')
        ->call('toggleAssignments')
        ->assertSee($student->name)
        ->assertDontSee($otherStudent->name);
});

test('a task and its scores are saved for every student in the selected class group', function () {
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

    Livewire::test('pages::assignments.index')
        ->set('classGroupId', $classGroup->id)
        ->call('addTask')
        ->set('name', 'Latihan Bab 1')
        ->set('material', 'Pecahan')
        ->set('questions', 'Selesaikan soal berikut.')
        ->call('toggleAssignments')
        ->set("scores.{$student->id}", 88.5)
        ->set("scores.{$anotherStudent->id}", 92)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Tugas dan nilai siswa berhasil disimpan.');

    $assignment = Assignment::query()->sole();

    $this->assertDatabaseHas('assignments', [
        'id' => $assignment->id,
        'class_group_id' => $classGroup->id,
        'name' => 'Latihan Bab 1',
        'material' => 'Pecahan',
        'questions' => 'Selesaikan soal berikut.',
    ]);
    $this->assertDatabaseHas('assignment_submissions', [
        'assignment_id' => $assignment->id,
        'student_id' => $student->id,
        'score' => 88.5,
    ]);
    $this->assertDatabaseHas('assignment_submissions', [
        'assignment_id' => $assignment->id,
        'student_id' => $anotherStudent->id,
        'score' => 92,
    ]);
    expect(AssignmentSubmission::query()->where('assignment_id', $assignment->id)->count())->toBe(2);
});

test('scores cannot be saved for students outside the selected class group', function () {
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

    Livewire::test('pages::assignments.index')
        ->set('classGroupId', $classGroup->id)
        ->call('addTask')
        ->set('name', 'Latihan Bab 1')
        ->set('material', 'Pecahan')
        ->set('questions', 'Selesaikan soal berikut.')
        ->call('toggleAssignments')
        ->set("scores.{$student->id}", 88)
        ->set("scores.{$otherStudent->id}", 92)
        ->call('save')
        ->assertHasErrors('scores');

    $this->assertDatabaseCount('assignments', 0);
    $this->assertDatabaseCount('assignment_submissions', 0);
});

test('scores outside the supported range are rejected without saving the task', function () {
    $classGroup = ClassGroup::create(['name' => '7 Filipi']);
    $student = Student::create([
        'name' => 'Maya Putri',
        'birth_date' => '2012-07-24',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::assignments.index')
        ->set('classGroupId', $classGroup->id)
        ->call('addTask')
        ->set('name', 'Latihan Bab 1')
        ->set('material', 'Pecahan')
        ->set('questions', 'Selesaikan soal berikut.')
        ->call('toggleAssignments')
        ->set("scores.{$student->id}", 101)
        ->call('save')
        ->assertHasErrors(["scores.{$student->id}" => ['between']]);

    $this->assertDatabaseCount('assignments', 0);
    $this->assertDatabaseCount('assignment_submissions', 0);
});
