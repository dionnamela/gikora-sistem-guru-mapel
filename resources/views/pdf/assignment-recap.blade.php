<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Rekap Nilai Tugas Mata Pelajaran Informatika</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 5mm;
        }

        body {
            margin: 0;
            font-family: "Times New Roman", serif;
            font-size: 12px;
            color: #000000;
        }

        .header {
            text-align: center;
            margin-bottom: 2px;
        }

        .header h1,
        .header h2,
        .header h3 {
            margin: 0;
            font-size: 11px;
        }

        .info {
            margin: 2px 0;
            font-size: 10px;
        }

        table.recap {
            width: 100%;
            border-collapse: collapse;
            font-size: 10px;
            margin-top: 1px;
            page-break-inside: avoid;
            page-break-before: avoid;
            page-break-after: avoid;
        }

        table.recap th,
        table.recap td {
            border: 1px solid #000000;
            text-align: center;
            vertical-align: middle;
            padding: 0;
            overflow: hidden;
        }

        table.recap th.semester-title,
        table.recap th,
        table.recap th.month,
        table.recap th.date {
            background: #ffffff;
            color: #000000;
            font-family: "Times New Roman", serif;
            font-size: 12px;
            font-weight: bold;
            height: 18px;
        }

        table.recap th {
            height: 14px;
            font-size: 10px;
        }

        table.recap td {
            height: 10px;
            font-size: 10px;
        }

        table.recap td.name {
            text-align: left;
            padding-left: 4px;
            font-size: 10px;
        }

        .legend {
            margin-top: 2px;
            font-size: 10px;
        }

        .signatures {
            width: 100%;
            margin-top: 5px;
            font-size: 10px;
            page-break-inside: avoid;
        }

        .signature-left,
        .signature-right {
            width: 50%;
            float: left;
            text-align: center;
        }

        .signature-space {
            height: 38px;
        }

        .signature-name {
            display: inline-block;
            min-width: 170px;
        }
    </style>
</head>

<body>
    <?php
    $wNo = 4.4;
    $wGender = 4.9;
    $wAverage = 12;
    $taskCount = max(1, $assignments->count());
    $wName = 46;
    $taskWidth = number_format(min(12, (194 - $wNo - $wName - $wGender - $wAverage) / $taskCount), 2, '.', '');
    $wName = number_format(194 - $wNo - $wGender - $wAverage - ($assignments->count() * (float) $taskWidth), 2, '.', '');
    $totalRows = max(25, count($studentRows));
    $sNo = "width: {$wNo}mm; max-width: {$wNo}mm;";
    $sName = "width: {$wName}mm; max-width: {$wName}mm;";
    $sGender = "width: {$wGender}mm; max-width: {$wGender}mm;";
    $sTask = "width: {$taskWidth}mm; max-width: {$taskWidth}mm;";
    $sAverage = "width: {$wAverage}mm; max-width: {$wAverage}mm;";
    ?>

    <div class="header">
        <h1>Rekap Nilai Tugas Mata Pelajaran Informatika</h1>
        <h2>SMP Gamaliel Palu</h2>
        <h3>Semester Genap 2026/2027</h3>
    </div>

    <div class="info">
        <strong>Rombel:</strong> {{ $classGroup->name }}
    </div>

    <table class="recap">
        <thead>
            <tr>
                <th rowspan="{{ $assignments->isNotEmpty() ? 2 : 1 }}" style="{{ $sNo }}">NO</th>
                <th rowspan="{{ $assignments->isNotEmpty() ? 2 : 1 }}" style="{{ $sName }}">NAMA SISWA</th>
                <th rowspan="{{ $assignments->isNotEmpty() ? 2 : 1 }}" style="{{ $sGender }}">L/P</th>
                @if ($assignments->isNotEmpty())
                    <th class="semester-title" colspan="{{ $assignments->count() }}">TUGAS</th>
                @endif
                <th rowspan="{{ $assignments->isNotEmpty() ? 2 : 1 }}" style="{{ $sAverage }}">RATA-RATA</th>
            </tr>
            @if ($assignments->isNotEmpty())
                <tr>
                    @foreach ($assignments as $assignment)
                        <th class="date" style="{{ $sTask }}">T{{ $loop->iteration }}</th>
                    @endforeach
                </tr>
            @endif
        </thead>
        <tbody>
            @for ($row = 0; $row < $totalRows; $row++)
                @php($student = $studentRows[$row] ?? null)
                <tr>
                    <td style="{{ $sNo }}">{{ $student['number'] ?? $row + 1 }}</td>
                    <td class="name" style="{{ $sName }}">{{ $student['name'] ?? '' }}</td>
                    <td style="{{ $sGender }}">{{ $student['gender'] ?? '' }}</td>
                    @foreach ($assignments as $index => $assignment)
                        @php($score = $student['scores'][$index] ?? null)
                        <td style="{{ $sTask }}">{{ $score === null ? '' : number_format($score, 2, '.', '') }}</td>
                    @endforeach
                    <td style="{{ $sAverage }}">
                        {{ $student ? ($student['average'] === null ? '-' : number_format($student['average'], 2, '.', '')) : '' }}
                    </td>
                </tr>
            @endfor
        </tbody>
    </table>

    <div class="legend">Keterangan: T = Tugas</div>

    <div class="signatures">
        <div class="signature-left">
            Mengetahui,<br>Kepala Sekolah
            <div class="signature-space"></div>
            <div class="signature-name">
                Ananda Wilsana, S.Pd., M.Pd.<br>
                NIP: 198505122011012007
            </div>
        </div>
        <div class="signature-right">
            Palu,<br>Guru Mata Pelajaran Informatika
            <div class="signature-space"></div>
            <div class="signature-name">Gideon Namlea Lesnusa, S.Kom</div>
        </div>
    </div>
</body>

</html>
