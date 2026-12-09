<?php

use App\Models\ClassGroup;
use App\Models\GradeCriterion;
use App\Models\GradeScore;
use App\Models\Student;
use App\Models\User;
use Livewire\Livewire;

test('guests are redirected from the grade processing page', function () {
    $this->get(route('grades.index'))
        ->assertRedirect(route('login'));
});

test('authenticated users can view grade criteria for a class', function () {
    ClassGroup::create(['name' => '7 Filipi']);
    $this->actingAs(User::factory()->create());

    $this->get(route('grades.index'))
        ->assertOk()
        ->assertSee('Grade Processing')
        ->assertSee('Assignment Score')
        ->assertDontSee('Nilai Ulangan Harian')
        ->assertDontSee('Nilai Ulangan Tengah Semester')
        ->assertDontSee('Nilai Ulangan Akhir Semester');
});

test('grade criteria are shared across all class groups', function () {
    ClassGroup::create(['name' => '7 Filipi']);
    ClassGroup::create(['name' => '8 Pluto']);
    $this->actingAs(User::factory()->create());

    $component = Livewire::test('pages::grades.index')
        ->assertSee('Assignment Score')
        ->call('create')
        ->set('name', 'Kuis Bab 1')
        ->set('weight', '40')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Kuis Bab 1')
        ->assertSee('40%')
        ->assertDontSee('40.00%');

    $this->assertDatabaseHas('grade_criteria', [
        'name' => 'Nilai Tugas',
        'weight' => 0,
        'is_default' => true,
    ]);

    $this->assertDatabaseHas('grade_criteria', [
        'name' => 'Kuis Bab 1',
        'weight' => 40,
        'is_default' => false,
    ]);

    Livewire::test('pages::grades.index')
        ->assertSee('Assignment Score')
        ->assertSee('Kuis Bab 1');

    expect(GradeCriterion::query()->count())->toBe(2);
});

test('default criteria keep their names when their weights are edited', function () {
    $this->actingAs(User::factory()->create());

    $component = Livewire::test('pages::grades.index');
    $criterion = GradeCriterion::query()->where('name', 'Nilai Tugas')->firstOrFail();

    $component
        ->call('edit', $criterion->id)
        ->assertSet('name', 'Assignment Score')
        ->set('weight', '10')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('grade_criteria', [
        'name' => 'Nilai Tugas',
        'weight' => 10,
        'is_default' => true,
    ]);
    $this->assertDatabaseCount('grade_criteria', 1);
});

test('additional criteria and their scores are deleted after confirmation', function () {
    $classGroup = ClassGroup::create(['name' => '7 Filipi']);
    $student = Student::create([
        'name' => 'Maya Putri',
        'birth_date' => '2012-07-24',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);
    $this->actingAs(User::factory()->create());

    $component = Livewire::test('pages::grades.index');
    $criterion = GradeCriterion::create([
        'name' => 'Kuis Bab 1',
        'weight' => 10,
        'is_default' => false,
    ]);
    $score = GradeScore::create([
        'student_id' => $student->id,
        'grade_criterion_id' => $criterion->id,
        'score' => 87,
    ]);

    $component
        ->call('requestDelete', $criterion->id)
        ->assertHasNoErrors()
        ->assertSee('All student scores saved for this criterion will also be deleted.');

    $this->assertModelExists($criterion);
    $this->assertModelExists($score);

    $component
        ->call('deleteCriterion')
        ->assertHasNoErrors()
        ->assertSee('The criterion and its associated student scores were deleted successfully.');

    $this->assertModelMissing($criterion);
    $this->assertModelMissing($score);
});

test('default criteria cannot be deleted', function () {
    $this->actingAs(User::factory()->create());

    $component = Livewire::test('pages::grades.index');
    $criterion = GradeCriterion::query()->where('name', 'Nilai Tugas')->firstOrFail();

    $component
        ->call('requestDelete', $criterion->id)
        ->assertHasErrors('deletingCriterionId')
        ->set('deletingCriterionId', $criterion->id)
        ->call('deleteCriterion')
        ->assertHasErrors('deletingCriterionId');

    $this->assertModelExists($criterion);
});

test('the total grade criteria weight cannot exceed one hundred percent', function () {
    $classGroup = ClassGroup::create(['name' => '7 Filipi']);
    $this->actingAs(User::factory()->create());

    $component = Livewire::test('pages::grades.index')
        ->call('edit', GradeCriterion::query()->where('name', 'Nilai Tugas')->value('id'))
        ->set('weight', '70')
        ->call('save')
        ->assertHasNoErrors()
        ->call('create')
        ->set('name', 'Ulangan Harian')
        ->set('weight', '20.5')
        ->call('save')
        ->assertHasErrors('weight');

    $this->assertDatabaseMissing('grade_criteria', [
        'name' => 'Ulangan Harian',
    ]);

    $component
        ->set('weight', '31')
        ->call('save')
        ->assertHasErrors('weight')
        ->set('weight', '30')
        ->call('save')
        ->assertHasNoErrors();

    expect((float) GradeCriterion::query()->sum('weight'))->toBe(100.0);
});
