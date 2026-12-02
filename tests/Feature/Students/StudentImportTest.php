<?php

use App\Models\ClassGroup;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

test('students can be imported from csv while duplicate rows are skipped', function () {
    $classGroup = ClassGroup::create(['name' => '7 Filipi']);
    $this->actingAs(User::factory()->create());

    $csv = UploadedFile::fake()->createWithContent(
        'students.csv',
        "nama,rombel,jenis_kelamin,tanggal_lahir\n"
            ."Maya Putri,7 Filipi,P,7/24/2012\n"
            ."Rian Saputra,7 Filipi,L,4/22/2012\n"
            ."Maya Putri,7 Filipi,P,7/24/2012\n",
    );

    Livewire::test('pages::students.index')
        ->set('csvFile', $csv)
        ->call('importStudents')
        ->assertHasNoErrors()
        ->assertSessionHas('status', 'Imported 2 students; skipped 1 duplicate rows.');

    expect(Student::query()->count())->toBe(2);
    $this->assertDatabaseHas('students', [
        'name' => 'Maya Putri',
        'birth_date' => '2012-07-24',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);
});

test('students are not imported when a csv row references an unknown class group', function () {
    ClassGroup::create(['name' => '7 Filipi']);
    $this->actingAs(User::factory()->create());

    $csv = UploadedFile::fake()->createWithContent(
        'students.csv',
        "nama,rombel,jenis_kelamin,tanggal_lahir\n"
            ."Maya Putri,7 Filipi,P,7/24/2012\n"
            ."Rian Saputra,8 Pluto,L,4/22/2012\n",
    );

    Livewire::test('pages::students.index')
        ->set('csvFile', $csv)
        ->call('importStudents')
        ->assertHasErrors(['csvFile']);

    $this->assertDatabaseCount('students', 0);
});

test('students are not imported when a csv birth date is invalid', function () {
    ClassGroup::create(['name' => '7 Filipi']);
    $this->actingAs(User::factory()->create());

    $csv = UploadedFile::fake()->createWithContent(
        'students.csv',
        "nama,rombel,jenis_kelamin,tanggal_lahir\nMaya Putri,7 Filipi,P,2/30/2012\n",
    );

    Livewire::test('pages::students.index')
        ->set('csvFile', $csv)
        ->call('importStudents')
        ->assertHasErrors(['csvFile']);

    $this->assertDatabaseCount('students', 0);
});

test('students cannot be imported from a file without a csv extension', function () {
    $this->actingAs(User::factory()->create());

    $file = UploadedFile::fake()->createWithContent(
        'students.txt',
        "nama,rombel,jenis_kelamin,tanggal_lahir\nMaya Putri,7 Filipi,P,7/24/2012\n",
    );

    Livewire::test('pages::students.index')
        ->set('csvFile', $file)
        ->call('importStudents')
        ->assertHasErrors(['csvFile']);

    $this->assertDatabaseCount('students', 0);
});
