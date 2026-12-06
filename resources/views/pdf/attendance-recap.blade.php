<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Daftar Hadir Mata Pelajaran Informatika</title>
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

        /* Tabel mengikuti tampilan Excel */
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

        .attendance-check {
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
            height: 28px;
        }

        .signature-name {
            display: inline-block;
            min-width: 170px;
        }
    </style>
</head>

<body>
    <?php
    // Setiap bulan memakai minimal 5 kolom tanggal (sama seperti Excel).
    $months = [];
    $totalDateCols = 0;
    foreach ($monthGroups as $month) {
        $slots = max(5, count($month['dates']));
        $months[] = ['label' => $month['label'], 'dates' => array_values($month['dates']), 'slots' => $slots];
        $totalDateCols += $slots;
    }
    $totalRows = max(25, $students->count());
    
    // Lebar kolom (mm) - proporsinya diambil dari tampilan Excel:
    // NO dan L/P kira-kira selebar 1 kolom tanggal, nama siswa kira-kira 10 kolom tanggal.
    // Halaman A4 portrait: 210 - 16 = 194mm
    $wNo = 4.4;
    $wName = 46;
    $wGender = 4.9;
    $wPercentage = 12;
    $wDate = number_format((194 - $wNo - $wName - $wGender - $wPercentage) / max(1, $totalDateCols), 2, '.', '');
    $statusCode = ['hadir' => 'H', 'sakit' => 'S', 'izin' => 'I', 'alpa' => 'A'];
    
    // Gaya lebar ditulis di setiap sel (dompdf tidak selalu mematuhi <col> / table-layout)
    $sNo = "width: {$wNo}mm; max-width: {$wNo}mm;";
    $sName = "width: {$wName}mm; max-width: {$wName}mm;";
    $sGender = "width: {$wGender}mm; max-width: {$wGender}mm;";
    $sDate = "width: {$wDate}mm; max-width: {$wDate}mm;";
    ?>
    <div class="header">
        <h1>Daftar Hadir Mata Pelajaran Informatika</h1>
        <h2>SMP Gamaliel Palu</h2>
        <h3>Semester Genap 2026/2027</h3>
    </div>

    <div class="info">
        <strong>Rombel:</strong> {{ $classGroup->name }} &nbsp;&nbsp;
        <strong>Periode:</strong> {{ $startDate->format('d/m/Y') }} - {{ $endDate->format('d/m/Y') }}
    </div>

    <table class="recap">
        <thead>
            <tr>
                <th rowspan="3" style="{{ $sNo }}">NO</th>
                <th rowspan="3" style="{{ $sName }}">NAMA SISWA</th>
                <th rowspan="3" style="{{ $sGender }}">L/P</th>
                <th colspan="{{ $totalDateCols }}">BULAN/TANGGAL</th>
                <th rowspan="3" style="width: {{ $wPercentage }}mm; max-width: {{ $wPercentage }}mm;">%</th>
            </tr>
            <tr>
                <?php foreach ($months as $m): ?>
                <th class="month" colspan="{{ $m['slots'] }}">{{ $m['label'] }}</th>
                <?php endforeach; ?>
            </tr>
            <tr>
                <?php foreach ($months as $m): ?>
                <?php for ($i = 0; $i < $m['slots']; $i++): ?>
                <th class="date" style="{{ $sDate }}">
                    {{ isset($m['dates'][$i]) ? \Illuminate\Support\Carbon::parse($m['dates'][$i])->format('d') : '' }}
                </th>
                <?php endfor; ?>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php for ($row = 0; $row < $totalRows; $row++): ?>
            <?php $student = $students->get($row); ?>
            <?php $presentCount = 0;
            $recordedCount = 0; ?>
            <tr>
                <td style="{{ $sNo }}">{{ $row + 1 }}</td>
                <td class="name" style="{{ $sName }}">{{ $student?->name ?? '' }}</td>
                <td style="{{ $sGender }}">{{ $student?->gender ?? '' }}</td>
                <?php foreach ($months as $m): ?>
                <?php for ($i = 0; $i < $m['slots']; $i++): ?>
                <?php
                $d = $m['dates'][$i] ?? null;
                $status = $student && $d ? $attendanceByStudent[$student->id][$d] ?? null : null;
                if ($student && $d) {
                    $recordedCount++;
                    if ($status === 'hadir') {
                        $presentCount++;
                    }
                }
                ?>
                <td style="{{ $sDate }}">{{ $statusCode[$status] ?? '' }}</td>
                <?php endfor; ?>
                <?php endforeach; ?>
                <td style="width: {{ $wPercentage }}mm; max-width: {{ $wPercentage }}mm;">
                    {{ $recordedCount > 0 ? number_format(($presentCount / $recordedCount) * 100, 1) . '%' : '0%' }}</td>
            </tr>
            <?php endfor; ?>
        </tbody>
    </table>

    <div class="legend">Keterangan: H = Hadir, S = Sakit, I = Izin, A = Alpa</div>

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
