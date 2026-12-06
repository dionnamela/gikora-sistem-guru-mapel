<html xmlns:x="urn:schemas-microsoft-com:office:excel">

<head>
    <meta charset="UTF-8">
    <style>
        body,
        table {
            font-family: "Times New Roman", serif;
        }

        .title {
            font-size: 16px;
            font-weight: bold;
            text-align: center;
        }

        .subtitle {
            font-size: 13px;
            font-weight: bold;
            text-align: center;
        }

        table {
            border-collapse: collapse;
        }

        th,
        td {
            border: 1px solid #000000;
            text-align: center;
            vertical-align: middle;
        }

        th {
            background-color: #E5E5E5;
            font-weight: bold;
        }

        td.name {
            text-align: left;
        }

        td.attendance {
            width: 32px;
        }

        .number {
            width: 28px;
        }

        .name {
            width: 180px;
        }

        .gender {
            width: 30px;
        }
    </style>
</head>

<body>
    <table>
        <tr>
            <td colspan="100" class="title">Daftar Hadir Mata Pelajaran Informatika</td>
        </tr>
        <tr>
            <td colspan="100" class="subtitle">SMP Gamaliel Palu</td>
        </tr>
        <tr>
            <td colspan="100" class="subtitle">Tahun Ajaran 2026/2027 Semester 1</td>
        </tr>
        <tr>
            <td colspan="100"></td>
        </tr>
        <tr>
            <td><b>Rombel</b></td>
            <td colspan="99">: {{ $classGroup->name }}</td>
        </tr>
        <tr>
            <td><b>Periode</b></td>
            <td colspan="99">: {{ $startDate->format('d/m/Y') }} - {{ $endDate->format('d/m/Y') }}</td>
        </tr>
        <tr>
            <td colspan="100"></td>
        </tr>
    </table>

    @foreach ($monthGroups as $month)
        <table>
            <tr>
                <th class="number" rowspan="2">NO</th>
                <th class="name" rowspan="2">NAMA SISWA</th>
                <th class="gender" rowspan="2">L/P</th>
                <th colspan="{{ count($month['dates']) }}">{{ $month['label'] }}</th>
            </tr>
            <tr>
                @foreach ($month['dates'] as $recordedDate)
                    <th>{{ \Illuminate\Support\Carbon::parse($recordedDate)->format('d') }}</th>
                @endforeach
            </tr>
            @for ($row = 0; $row < max(25, $students->count()); $row++)
                @php($student = $students->get($row))
                <tr>
                    <td>{{ $row + 1 }}</td>
                    <td class="name">{{ $student?->name ?? '' }}</td>
                    <td>{{ $student?->gender ?? '' }}</td>
                    @foreach ($month['dates'] as $recordedDate)
                        @php($status = $student ? $attendanceByStudent[$student->id][$recordedDate] ?? null : null)
                        <td class="attendance">
                            @if ($status === 'hadir')
                                H
                            @elseif ($status === 'sakit')
                                S
                            @elseif ($status === 'izin')
                                I
                            @elseif ($status === 'alpa')
                                A
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endfor
        </table>
        <br>
    @endforeach

    <p>Keterangan: H = Hadir, S = Sakit, I = Izin, A = Alpa</p>

    <table style="width: 700px; margin-top: 20px; border-collapse: collapse;">
        <tr>
            <td style="border: 0; width: 50%; text-align: center;">Mengetahui,<br>Kepala Sekolah<br><br><br>Ananda
                Wilsana, S.Pd., M.Pd.<br>NIP: 198505122011012007</td>
            <td style="border: 0; width: 50%; text-align: center;">Palu, {{ now()->format('d/m/Y') }}<br>Guru Mata
                Pelajaran Informatika<br><br><br>Gideon Namlea Lesnusa, S.Kom</td>
        </tr>
    </table>
</body>

</html>
