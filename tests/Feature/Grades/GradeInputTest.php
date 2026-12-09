<?php

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\ClassGroup;
use App\Models\GradeCriterion;
use App\Models\GradeScore;
use App\Models\Student;
use App\Models\User;
use Livewire\Livewire;

test('guests are redirected from the grade input page', function () {
    $this->get(route('grades.input'))
        ->assertRedirect(route('login'));
});

test('authenticated users can save scores for students in the selected class group', function () {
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

    $dailyTestCriterion = GradeCriterion::create([
        'name' => 'Ulangan Harian',
        'weight' => 20,
    ]);

    $component = Livewire::test('pages::grades.input')
        ->assertSee('Select a class group')
        ->set('classGroupId', (string) $classGroup->id)
        ->assertSee($student->name)
        ->assertDontSee($otherStudent->name)
        ->assertSee('Assignment Score')
        ->assertSee('readonly');

    $component
        ->set("scores.{$student->id}.{$dailyTestCriterion->id}", '82')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Student grades were saved successfully.');

    $this->assertDatabaseHas('grade_scores', [
        'student_id' => $student->id,
        'grade_criterion_id' => $dailyTestCriterion->id,
        'score' => 82,
    ]);
    $this->assertDatabaseCount('grade_scores', 1);

    $component
        ->set("scores.{$student->id}.{$dailyTestCriterion->id}", '')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseMissing('grade_scores', [
        'student_id' => $student->id,
        'grade_criterion_id' => $dailyTestCriterion->id,
    ]);
    $this->assertDatabaseCount('grade_scores', 0);
});

test('weighted averages use assignment task averages and ignore empty scores', function () {
    $classGroup = ClassGroup::create(['name' => '7 Filipi']);
    $otherClassGroup = ClassGroup::create(['name' => '8 Pluto']);
    $student = Student::create([
        'name' => 'Maya Putri',
        'birth_date' => '2012-07-24',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);
    $taskCriterion = GradeCriterion::query()->where('name', 'Nilai Tugas')->firstOrFail();
    $taskCriterion->update(['weight' => 20]);
    GradeScore::create([
        'student_id' => $student->id,
        'grade_criterion_id' => $taskCriterion->id,
        'score' => 100,
    ]);
    $dailyTestCriterion = GradeCriterion::create([
        'name' => 'Ulangan Harian',
        'weight' => 60,
    ]);
    GradeCriterion::create([
        'name' => 'Ulangan Tengah Semester',
        'weight' => 20,
    ]);
    $firstAssignment = Assignment::create([
        'class_group_id' => $classGroup->id,
        'name' => 'Tugas Pertama',
    ]);
    $secondAssignment = Assignment::create([
        'class_group_id' => $classGroup->id,
        'name' => 'Tugas Kedua',
    ]);
    $otherClassAssignment = Assignment::create([
        'class_group_id' => $otherClassGroup->id,
        'name' => 'Tugas Rombel Lain',
    ]);
    AssignmentSubmission::create([
        'assignment_id' => $firstAssignment->id,
        'student_id' => $student->id,
        'score' => 80.5,
    ]);
    AssignmentSubmission::create([
        'assignment_id' => $secondAssignment->id,
        'student_id' => $student->id,
        'score' => 90,
    ]);
    AssignmentSubmission::create([
        'assignment_id' => $otherClassAssignment->id,
        'student_id' => $student->id,
        'score' => 0,
    ]);
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::grades.input')
        ->set('classGroupId', (string) $classGroup->id)
        ->assertSee('value="85"', escape: false)
        ->assertSee('readonly')
        ->set("scores.{$student->id}.{$dailyTestCriterion->id}", '50')
        ->assertSee('Average Grade')
        ->assertSee('85')
        ->assertSee('69')
        ->assertDontSee('68.75')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('grade_scores', [
        'student_id' => $student->id,
        'grade_criterion_id' => $dailyTestCriterion->id,
        'score' => 50,
    ]);
    $this->assertDatabaseMissing('grade_scores', [
        'student_id' => $student->id,
        'grade_criterion_id' => $taskCriterion->id,
    ]);
});

test('scores cannot be saved for students outside the selected class group', function () {
    $classGroup = ClassGroup::create(['name' => '7 Filipi']);
    $otherClassGroup = ClassGroup::create(['name' => '8 Pluto']);
    Student::create([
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

    $component = Livewire::test('pages::grades.input')
        ->set('classGroupId', (string) $classGroup->id);
    $criteria = GradeCriterion::query()->whereIn('name', GradeCriterion::DEFAULT_CRITERIA)->get();
    $tamperedScores = [];

    foreach ($criteria as $criterion) {
        $tamperedScores[$otherStudent->id][$criterion->id] = '92';
    }

    $component
        ->set('scores', $tamperedScores)
        ->call('save')
        ->assertHasErrors('scores');

    $this->assertDatabaseCount('grade_scores', 0);
});

test('decimal and out of range scores are rejected without saving', function () {
    $classGroup = ClassGroup::create(['name' => '7 Filipi']);
    $student = Student::create([
        'name' => 'Maya Putri',
        'birth_date' => '2012-07-24',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);
    $this->actingAs(User::factory()->create());

    $component = Livewire::test('pages::grades.input')
        ->set('classGroupId', (string) $classGroup->id);
    $criterion = GradeCriterion::create([
        'name' => 'Ulangan Harian',
        'weight' => 100,
    ]);
    $scorePath = "scores.{$student->id}.{$criterion->id}";

    $component
        ->set($scorePath, '90.5')
        ->call('save')
        ->assertHasErrors([$scorePath => ['integer']])
        ->set($scorePath, '101')
        ->call('save')
        ->assertHasErrors([$scorePath => ['between']]);

    $this->assertDatabaseCount('grade_scores', 0);
});
