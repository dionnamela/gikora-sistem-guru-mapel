<?php

require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$rows = Illuminate\Support\Facades\DB::table('attendances')
    ->selectRaw("DATE_FORMAT(attendance_date, '%Y-%m') AS month, COUNT(*) AS total")
    ->whereBetween('attendance_date', ['2026-07-01', '2026-12-31'])
    ->groupBy('month')
    ->orderBy('month')
    ->get();

echo "Attendance total: ".App\Models\Attendance::count().PHP_EOL;
echo json_encode($rows, JSON_PRETTY_PRINT);
