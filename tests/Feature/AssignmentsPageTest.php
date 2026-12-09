<?php

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\ClassGroup;
use App\Models\Student;
use App\Models\User;
use Livewire\Livewire;

test('guests are redirected to login when visiting assignments', function () {
    $this->get(route('assignments.index'))
        ->assertRedirect(route('login'));
});

test('assignments page initially lists class groups with detail action', function () {
    $this->actingAs(User::factory()->create());

    foreach (range(1, 9) as $index) {
        ClassGroup::create(['name' => "Kelas 9-{$index}"]);
    }

    $response = $this->get(route('assignments.index'));

    $response->assertOk()
        ->assertSee('Class Groups')
        ->assertSee('Kelas 9-1')
        ->assertSee('Kelas 9-9')
        ->assertSee('Details');
});

test('clicking detail shows assignments for the selected class group and tambah tugas button', function () {
    $this->actingAs(User::factory()->create());
    $classGroupA = ClassGroup::create(['name' => '9 Tesalonika']);
    $classGroupB = ClassGroup::create(['name' => '9 Filipi']);

    Assignment::create([
        'class_group_id' => $classGroupA->id,
        'name' => 'Tugas Aljabar',
        'material' => 'Persamaan Linear',
        'questions' => '1. Hitung 2x = 10',
    ]);

    Assignment::create([
        'class_group_id' => $classGroupB->id,
        'name' => 'Tugas Geometri',
        'material' => 'Segitiga',
        'questions' => '1. Hitung luas segitiga',
    ]);

    Livewire::test('pages::assignments.index')
        ->call('showClassGroupDetail', $classGroupA->id)
        ->assertSet('selectedClassGroupId', $classGroupA->id)
        ->assertSee('Add Assignment')
        ->assertSee('Tugas Aljabar')
        ->assertDontSee('Tugas Geometri');
});

test('teacher can add an assignment without questions and without student scores', function () {
    $this->actingAs(User::factory()->create());
    $classGroup = ClassGroup::create(['name' => '9 Efesus']);
    Student::create([
        'name' => 'Andi Pratama',
        'birth_date' => '2010-05-10',
        'class_group_id' => $classGroup->id,
        'gender' => 'L',
    ]);

    Livewire::test('pages::assignments.index')
        ->call('showClassGroupDetail', $classGroup->id)
        ->call('openCreateModal')
        ->set('assignmentDate', '2026-12-09')
        ->set('name', 'Tugas Praktik')
        ->set('material', 'Bilangan Bulat')
        ->set('questions', '')
        ->call('save')
        ->assertHasNoErrors();

    $assignment = Assignment::query()->first();

    expect($assignment)->not->toBeNull()
        ->and($assignment->class_group_id)->toBe($classGroup->id)
        ->and($assignment->assignment_date?->toDateString())->toBe('2026-12-09')
        ->and($assignment->name)->toBe('Tugas Praktik')
        ->and($assignment->material)->toBe('Bilangan Bulat')
        ->and($assignment->questions)->toBe('')
        ->and(AssignmentSubmission::query()->where('assignment_id', $assignment->id)->count())->toBe(0);
});

test('teacher can add assignment with partial student scores and fill remaining scores when editing', function () {
    $this->actingAs(User::factory()->create());
    $classGroup = ClassGroup::create(['name' => '9 Kolose']);

    $studentA = Student::create([
        'name' => 'Bunga Sari',
        'birth_date' => '2010-08-12',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);

    $studentB = Student::create([
        'name' => 'Citra Lestari',
        'birth_date' => '2010-03-14',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);

    $component = Livewire::test('pages::assignments.index')
        ->call('showClassGroupDetail', $classGroup->id)
        ->call('openCreateModal')
        ->set('assignmentDate', '2026-12-08')
        ->set('name', 'Latihan Pecahan')
        ->set('material', 'Pecahan Campuran')
        ->set('questions', "1. Sederhanakan 4/8\n2. Hitung 1/2 + 1/4")
        ->call('openScoresModal')
        ->set("scores.{$studentA->id}", '88')
        ->call('applyScores')
        ->assertHasNoErrors()
        ->call('save')
        ->assertHasNoErrors();

    $assignment = Assignment::query()->firstOrFail();

    expect(AssignmentSubmission::query()->where('assignment_id', $assignment->id)->count())->toBe(1)
        ->and(AssignmentSubmission::query()->where('student_id', $studentA->id)->value('score'))->toBe('88.00')
        ->and(AssignmentSubmission::query()->where('student_id', $studentB->id)->exists())->toBeFalse();

    $component->call('openEditModal', $assignment->id)
        ->assertSet('assignmentDate', '2026-12-08')
        ->assertSet("scores.{$studentA->id}", '88')
        ->assertSet("scores.{$studentB->id}", '')
        ->set('assignmentDate', '2026-12-10')
        ->set('name', 'Latihan Pecahan Revisi')
        ->call('openScoresModal')
        ->set("scores.{$studentB->id}", '95.5')
        ->call('applyScores')
        ->assertHasNoErrors()
        ->call('save')
        ->assertHasNoErrors();

    $assignment->refresh();

    expect($assignment->name)->toBe('Latihan Pecahan Revisi')
        ->and($assignment->assignment_date?->toDateString())->toBe('2026-12-10')
        ->and(AssignmentSubmission::query()->where('assignment_id', $assignment->id)->count())->toBe(2)
        ->and(AssignmentSubmission::query()->where('student_id', $studentB->id)->value('score'))->toBe('95.50');
});

test('assignment requires name and material and validates score bounds', function () {
    $this->actingAs(User::factory()->create());
    $classGroup = ClassGroup::create(['name' => '9 Galatia']);
    $student = Student::create([
        'name' => 'Dani Wijaya',
        'birth_date' => '2010-07-21',
        'class_group_id' => $classGroup->id,
        'gender' => 'L',
    ]);

    Livewire::test('pages::assignments.index')
        ->call('showClassGroupDetail', $classGroup->id)
        ->call('openCreateModal')
        ->set('assignmentDate', '')
        ->set('name', '')
        ->set('material', '')
        ->call('save')
        ->assertHasErrors(['assignmentDate', 'name', 'material']);

    Livewire::test('pages::assignments.index')
        ->call('showClassGroupDetail', $classGroup->id)
        ->call('openCreateModal')
        ->call('openScoresModal')
        ->set("scores.{$student->id}", '105')
        ->call('applyScores')
        ->assertHasErrors(["scores.{$student->id}"]);
});

test('teacher can delete an assignment from the rombel list', function () {
    $this->actingAs(User::factory()->create());
    $classGroup = ClassGroup::create(['name' => '9 Roma']);
    $assignment = Assignment::create([
        'class_group_id' => $classGroup->id,
        'name' => 'Tugas Dihapus',
        'material' => 'Statistika',
        'questions' => '',
    ]);

    Livewire::test('pages::assignments.index')
        ->call('showClassGroupDetail', $classGroup->id)
        ->call('confirmDelete', $assignment->id)
        ->call('delete')
        ->assertHasNoErrors();

    expect(Assignment::query()->find($assignment->id))->toBeNull();
});

test('questions field strips html tags when saving and loading legacy html', function () {
    $this->actingAs(User::factory()->create());
    $classGroup = ClassGroup::create(['name' => '9 Korintus']);

    Livewire::test('pages::assignments.index')
        ->call('showClassGroupDetail', $classGroup->id)
        ->call('openCreateModal')
        ->set('assignmentDate', '2026-12-09')
        ->set('name', 'Tugas Aman')
        ->set('material', 'Aljabar')
        ->set('questions', '<ul><li>r3redafs</li><li>fasdfasfads</li></ul><script>alert(1)</script><img src=x onerror=alert(2)>')
        ->call('save')
        ->assertHasNoErrors();

    $assignment = Assignment::query()->firstOrFail();

    expect($assignment->questions)->toBe("r3redafs\nfasdfasfads");

    $legacyAssignment = Assignment::create([
        'class_group_id' => $classGroup->id,
        'name' => 'Tugas Lama HTML',
        'material' => 'Geometri',
        'questions' => '<ul><li>butir satu</li><li>butir dua</li></ul>',
    ]);

    Livewire::test('pages::assignments.index')
        ->call('showClassGroupDetail', $classGroup->id)
        ->call('openEditModal', $legacyAssignment->id)
        ->assertSet('questions', "butir satu\nbutir dua");
});

test('chat wa modal generates reminder text for unsubmitted students using time of day', function () {
    $this->actingAs(User::factory()->create());
    $classGroup = ClassGroup::create(['name' => '9 Yudea']);

    $submittedStudent = Student::create([
        'name' => 'Andi Pratama',
        'birth_date' => '2010-05-10',
        'class_group_id' => $classGroup->id,
        'gender' => 'L',
    ]);

    Student::create([
        'name' => 'Bunga Sari',
        'birth_date' => '2010-08-12',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);

    Student::create([
        'name' => 'Citra Lestari',
        'birth_date' => '2010-03-14',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);

    $component = Livewire::test('pages::assignments.index')
        ->call('showClassGroupDetail', $classGroup->id)
        ->call('openCreateModal')
        ->set('name', 'Tugas 1')
        ->set('material', 'Aljabar')
        ->call('openScoresModal')
        ->set("scores.{$submittedStudent->id}", '90');

    $component->call('openWhatsAppModal', 8)
        ->assertSet('whatsAppMessage', "Selamat pagi, yang belum mengumpulkan Tugas 1, Materi : Aljabar,\n1. Bunga Sari\n2. Citra Lestari\nTerimakasih");

    $component->call('openWhatsAppModal', 13)
        ->assertSet('whatsAppMessage', "Selamat siang, yang belum mengumpulkan Tugas 1, Materi : Aljabar,\n1. Bunga Sari\n2. Citra Lestari\nTerimakasih");

    $component->call('openWhatsAppModal', 16)
        ->assertSet('whatsAppMessage', "Selamat sore, yang belum mengumpulkan Tugas 1, Materi : Aljabar,\n1. Bunga Sari\n2. Citra Lestari\nTerimakasih");

    $component->call('openWhatsAppModal', 20)
        ->assertSet('whatsAppMessage', "Selamat malam, yang belum mengumpulkan Tugas 1, Materi : Aljabar,\n1. Bunga Sari\n2. Citra Lestari\nTerimakasih");
});

test('assignment chat wa lists only students without a saved submission for that assignment', function () {
    $this->actingAs(User::factory()->create());
    $classGroup = ClassGroup::create(['name' => '9 Zebulon']);
    $otherClassGroup = ClassGroup::create(['name' => '9 Nahum']);
    $submittedStudent = Student::create([
        'name' => 'Andi Pratama',
        'birth_date' => '2010-05-10',
        'class_group_id' => $classGroup->id,
        'gender' => 'L',
    ]);
    $unsubmittedStudent = Student::create([
        'name' => 'Bunga Sari',
        'birth_date' => '2010-08-12',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);
    Student::create([
        'name' => 'Citra Lestari',
        'birth_date' => '2010-03-14',
        'class_group_id' => $otherClassGroup->id,
        'gender' => 'P',
    ]);
    $assignment = Assignment::create([
        'class_group_id' => $classGroup->id,
        'name' => 'Tugas Persamaan',
        'material' => 'Aljabar',
        'questions' => '',
    ]);
    AssignmentSubmission::create([
        'assignment_id' => $assignment->id,
        'student_id' => $submittedStudent->id,
        'score' => 90,
    ]);

    Livewire::test('pages::assignments.index')
        ->call('showClassGroupDetail', $classGroup->id)
        ->call('openAssignmentWhatsAppModal', $assignment->id, 13)
        ->assertSet('whatsAppMessage', "Selamat siang, yang belum mengumpulkan Tugas Persamaan, Materi : Aljabar,\n1. Bunga Sari\nTerimakasih")
        ->assertDontSee('Citra Lestari');
});

test('teacher can download a landscape assignment recap for the selected class group', function () {
    $this->actingAs(User::factory()->create());
    $classGroup = ClassGroup::create(['name' => '9 Roma']);
    $otherClassGroup = ClassGroup::create(['name' => '9 Filipi']);
    $studentA = Student::create([
        'name' => 'Andi Pratama',
        'birth_date' => '2010-05-10',
        'class_group_id' => $classGroup->id,
        'gender' => 'L',
    ]);
    $studentB = Student::create([
        'name' => 'Bunga Sari',
        'birth_date' => '2010-08-12',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);
    $studentC = Student::create([
        'name' => 'Citra Lestari',
        'birth_date' => '2010-03-14',
        'class_group_id' => $classGroup->id,
        'gender' => 'P',
    ]);
    $taskOne = Assignment::create([
        'class_group_id' => $classGroup->id,
        'assignment_date' => '2026-12-01',
        'name' => 'Tugas Pertama',
        'material' => 'Aljabar',
        'questions' => '',
    ]);
    $taskTwo = Assignment::create([
        'class_group_id' => $classGroup->id,
        'assignment_date' => '2026-12-02',
        'name' => 'Tugas Kedua',
        'material' => 'Geometri',
        'questions' => '',
    ]);
    Assignment::create([
        'class_group_id' => $otherClassGroup->id,
        'assignment_date' => '2026-12-03',
        'name' => 'Tugas Kelas Lain',
        'material' => 'Statistika',
        'questions' => '',
    ]);
    AssignmentSubmission::create([
        'assignment_id' => $taskOne->id,
        'student_id' => $studentA->id,
        'score' => 80,
    ]);
    AssignmentSubmission::create([
        'assignment_id' => $taskTwo->id,
        'student_id' => $studentA->id,
        'score' => 100,
    ]);
    AssignmentSubmission::create([
        'assignment_id' => $taskOne->id,
        'student_id' => $studentB->id,
        'score' => 70,
    ]);

    $component = Livewire::test('pages::assignments.index')
        ->call('showClassGroupDetail', $classGroup->id)
        ->assertSee('Rekap PDF');

    $recapData = $component->get('assignmentRecapData');

    expect($recapData['assignments']->pluck('name')->all())->toBe(['Tugas Pertama', 'Tugas Kedua'])
        ->and($recapData['studentRows'][0]['scores'])->toBe([80.0, 100.0])
        ->and($recapData['studentRows'][0]['average'])->toBe(90.0)
        ->and($recapData['studentRows'][1]['average'])->toBe(70.0)
        ->and($recapData['studentRows'][2]['average'])->toBeNull()
        ->and($recapData['studentRows'][2]['scores'])->toBe([null, null]);

    $reportHtml = view('pdf.assignment-recap', [
        'classGroup' => $classGroup,
        'assignments' => $recapData['assignments'],
        'studentRows' => $recapData['studentRows'],
    ])->render();

    expect($reportHtml)->toContain('<html lang="en">')
        ->toContain('STUDENT NAME')
        ->toContain('GENDER')
        ->toContain('ASSIGNMENTS')
        ->toContain('A1')
        ->toContain('A2')
        ->toContain('AVERAGE')
        ->toContain('Note: A = Assignment')
        ->toContain('90.00')
        ->toContain('70.00');

    $component->call('openRecapPdfPreview')
        ->assertNoFileDownloaded()
        ->assertSet('recapPdfFilename', 'rekap-tugas-9-Roma.pdf')
        ->assertSee('Preview Rekap Tugas')
        ->assertSee('data:application/pdf;base64,');

    $component->call('exportRecapPdf')
        ->assertFileDownloaded('rekap-tugas-9-Roma.pdf');
});
