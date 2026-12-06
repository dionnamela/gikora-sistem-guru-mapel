<?php

require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo json_encode([
    'groups' => App\Models\ClassGroup::orderBy('name')->get(['id', 'name'])->toArray(),
    'students' => App\Models\Student::count(),
    'attendance' => App\Models\Attendance::count(),
], JSON_PRETTY_PRINT);
