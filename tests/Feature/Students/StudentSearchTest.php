<?php

use App\Models\ClassGroup;
use App\Models\Student;
use App\Models\User;
use Livewire\Livewire;

test('student search filters names and returns to the first page', function () {
    $classGroup = ClassGroup::create(['name' => '7 Filipi']);

    foreach (range(1, 10) as $number) {
        Student::create([
            'name' => sprintf('Student %02d', $number),
            'birth_date' => '2012-07-24',
            'class_group_id' => $classGroup->id,
            'gender' => 'P',
        ]);
    }

    Student::create([
        'name' => 'Zoe Maya',
        'birth_date' => '2012-07-24',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);

    $this->actingAs(User::factory()->create());

    Livewire::test('pages::students.index')
        ->call('setPage', 2)
        ->assertSee('Zoe Maya')
        ->set('search', 'Maya')
        ->assertSee('Zoe Maya')
        ->assertDontSee('Student 01');
});
