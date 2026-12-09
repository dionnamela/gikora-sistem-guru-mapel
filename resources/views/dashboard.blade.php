<x-layouts::app :title="__('Dashboard')">
    @php
        $statCards = [
            [
                'label' => 'Siswa terdaftar',
                'value' => $statistics['students'],
                'description' => 'Jumlah siswa di seluruh rombel',
                'href' => route('students.index'),
            ],
            [
                'label' => 'Rombel',
                'value' => $statistics['classGroups'],
                'description' => 'Kelompok belajar yang tersedia',
                'href' => route('class-groups.index'),
            ],
            [
                'label' => 'Tugas dibuat',
                'value' => $statistics['assignments'],
                'description' => 'Tugas dari seluruh rombel',
                'href' => route('assignments.index'),
            ],
            [
                'label' => 'Pengumpulan tugas',
                'value' => $statistics['submissions'],
                'description' => 'Nilai tugas yang sudah tercatat',
                'href' => route('assignments.index'),
            ],
            [
                'label' => 'Kriteria nilai',
                'value' => $statistics['criteria'],
                'description' => 'Kriteria penilaian yang tersedia',
                'href' => route('grades.index'),
            ],
            [
                'label' => 'Presensi tersimpan',
                'value' => $statistics['attendances'],
                'description' => 'Seluruh catatan kehadiran',
                'href' => route('attendance.history'),
            ],
        ];
    @endphp

    <div class="space-y-6">
        <header class="flex flex-col gap-4 border-b border-zinc-200 pb-5 dark:border-zinc-700 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-sky-700 dark:text-sky-300">
                    Gikora / Ringkasan sekolah
                </p>
                <h1 class="mt-2 text-3xl font-semibold tracking-tight text-zinc-900 dark:text-white">Dashboard</h1>
                <p class="mt-2 max-w-2xl text-sm text-zinc-600 dark:text-zinc-400">
                    Pantau data siswa, tugas, penilaian, dan kehadiran dalam satu tempat.
                </p>
            </div>

            <div class="border border-zinc-200 bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900">
                <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Tanggal</p>
                <p class="mt-1 text-sm font-semibold text-zinc-900 dark:text-white">{{ now()->format('d/m/Y') }}</p>
            </div>
        </header>

        <section aria-label="Ringkasan data" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($statCards as $statCard)
                <a
                    href="{{ $statCard['href'] }}"
                    wire:navigate
                    class="group border border-zinc-200 border-t-2 border-t-sky-700 bg-white p-5 transition-colors hover:border-zinc-400 dark:border-zinc-700 dark:border-t-sky-400 dark:bg-zinc-900 dark:hover:border-zinc-500"
                >
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ $statCard['label'] }}</p>
                            <p class="mt-3 text-3xl font-semibold tabular-nums tracking-tight text-zinc-950 dark:text-white">
                                {{ number_format($statCard['value'], 0, ',', '.') }}
                            </p>
                        </div>
                        <span class="mt-1 size-2 shrink-0 bg-sky-600 dark:bg-sky-400" aria-hidden="true"></span>
                    </div>
                    <div class="mt-4 flex items-end justify-between gap-3">
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $statCard['description'] }}</p>
                        <span class="shrink-0 text-xs font-semibold text-sky-700 group-hover:text-sky-800 dark:text-sky-300 dark:group-hover:text-sky-200">
                            Lihat data
                        </span>
                    </div>
                </a>
            @endforeach
        </section>

        <section class="grid gap-4 xl:grid-cols-5">
            <article class="border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900 xl:col-span-3">
                <div class="flex flex-col gap-1 border-b border-zinc-200 pb-4 dark:border-zinc-700 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Distribusi siswa per rombel</h2>
                        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Rombel dengan jumlah siswa terbanyak</p>
                    </div>
                    <a href="{{ route('class-groups.index') }}" wire:navigate class="text-sm font-medium text-sky-700 hover:text-sky-800 dark:text-sky-300 dark:hover:text-sky-200">
                        Kelola rombel
                    </a>
                </div>

                <div class="mt-5 space-y-5">
                    @forelse ($classGroupDistribution as $classGroup)
                        <div>
                            <div class="mb-2 flex items-center justify-between gap-3 text-sm">
                                <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ $classGroup['name'] }}</span>
                                <span class="tabular-nums text-zinc-600 dark:text-zinc-400">
                                    {{ number_format($classGroup['studentCount'], 0, ',', '.') }} siswa
                                </span>
                            </div>
                            <div
                                role="progressbar"
                                aria-label="Jumlah siswa rombel {{ $classGroup['name'] }}"
                                aria-valuemin="0"
                                aria-valuemax="{{ max(1, $largestClassGroupSize) }}"
                                aria-valuenow="{{ $classGroup['studentCount'] }}"
                                class="h-2 w-full bg-zinc-100 dark:bg-zinc-800"
                            >
                                <div class="h-full bg-sky-600 dark:bg-sky-400" style="width: {{ $classGroup['barWidth'] }}%"></div>
                            </div>
                        </div>
                    @empty
                        <div class="border border-dashed border-zinc-300 px-4 py-8 text-center dark:border-zinc-700">
                            <p class="text-sm font-medium text-zinc-800 dark:text-zinc-200">Belum ada data rombel</p>
                            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Tambahkan rombel untuk melihat distribusi siswa.</p>
                        </div>
                    @endforelse
                </div>
            </article>

            <article class="border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900 xl:col-span-2">
                <div class="flex items-start justify-between gap-3 border-b border-zinc-200 pb-4 dark:border-zinc-700">
                    <div>
                        <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Kehadiran hari ini</h2>
                        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Ringkasan berdasarkan status presensi</p>
                    </div>
                    <a href="{{ route('attendance.history') }}" wire:navigate class="text-sm font-medium text-sky-700 hover:text-sky-800 dark:text-sky-300 dark:hover:text-sky-200">
                        Riwayat
                    </a>
                </div>

                <p class="mt-5 text-2xl font-semibold tabular-nums text-zinc-950 dark:text-white">
                    {{ number_format($attendanceTodayCount, 0, ',', '.') }}
                    <span class="text-sm font-normal text-zinc-500 dark:text-zinc-400">catatan hari ini</span>
                </p>

                @if ($attendanceTodayCount > 0)
                    <div class="mt-4 flex h-3 w-full overflow-hidden bg-zinc-100 dark:bg-zinc-800" aria-hidden="true">
                        @foreach ($attendanceStatuses as $status)
                            @if ($status['percentage'] > 0)
                                <span
                                    @class([
                                        'h-full',
                                        'bg-emerald-500' => $status['key'] === 'hadir',
                                        'bg-amber-500' => $status['key'] === 'sakit',
                                        'bg-sky-500' => $status['key'] === 'izin',
                                        'bg-rose-500' => $status['key'] === 'alpa',
                                    ])
                                    style="width: {{ $status['percentage'] }}%"
                                ></span>
                            @endif
                        @endforeach
                    </div>
                @else
                    <div class="mt-4 border border-dashed border-zinc-300 px-3 py-4 text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                        Belum ada presensi tercatat hari ini.
                    </div>
                @endif

                <div class="mt-5 grid grid-cols-2 gap-3">
                    @foreach ($attendanceStatuses as $status)
                        <div class="flex items-center justify-between gap-2 border border-zinc-200 px-3 py-2 dark:border-zinc-700">
                            <span class="flex min-w-0 items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300">
                                <span
                                    @class([
                                        'size-2 shrink-0',
                                        'bg-emerald-500' => $status['key'] === 'hadir',
                                        'bg-amber-500' => $status['key'] === 'sakit',
                                        'bg-sky-500' => $status['key'] === 'izin',
                                        'bg-rose-500' => $status['key'] === 'alpa',
                                    ])
                                    aria-hidden="true"
                                ></span>
                                {{ $status['label'] }}
                            </span>
                            <span class="font-semibold tabular-nums text-zinc-900 dark:text-white">{{ number_format($status['count'], 0, ',', '.') }}</span>
                        </div>
                    @endforeach
                </div>
            </article>
        </section>

        <section class="grid gap-4 xl:grid-cols-5">
            <article class="border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900 xl:col-span-3">
                <div class="flex items-end justify-between gap-3 border-b border-zinc-200 pb-4 dark:border-zinc-700">
                    <div>
                        <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Tugas terbaru</h2>
                        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Aktivitas tugas yang baru ditambahkan</p>
                    </div>
                    <a href="{{ route('assignments.index') }}" wire:navigate class="text-sm font-medium text-sky-700 hover:text-sky-800 dark:text-sky-300 dark:hover:text-sky-200">
                        Semua tugas
                    </a>
                </div>

                <div class="mt-2">
                    @forelse ($recentAssignments as $assignment)
                        <a
                            href="{{ route('assignments.index') }}"
                            wire:navigate
                            class="flex items-center justify-between gap-4 border-b border-zinc-100 py-3 last:border-b-0 dark:border-zinc-800"
                        >
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ $assignment->name }}</span>
                                <span class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">{{ $assignment->classGroup?->name ?? 'Rombel tidak tersedia' }}</span>
                            </span>
                            <span class="shrink-0 text-xs tabular-nums text-zinc-500 dark:text-zinc-400">
                                {{ $assignment->assignment_date?->format('d/m/Y') ?? 'Tanpa tanggal' }}
                            </span>
                        </a>
                    @empty
                        <p class="py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">Belum ada tugas yang tersimpan.</p>
                    @endforelse
                </div>
            </article>

            <article class="border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900 xl:col-span-2">
                <div class="border-b border-zinc-200 pb-4 dark:border-zinc-700">
                    <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Akses cepat</h2>
                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Buka fitur yang sering digunakan</p>
                </div>

                <nav aria-label="Akses cepat" class="mt-2">
                    <a href="{{ route('grades.input') }}" wire:navigate class="flex items-center justify-between gap-3 border-b border-zinc-100 py-3 text-sm dark:border-zinc-800">
                        <span>
                            <span class="block font-medium text-zinc-800 dark:text-zinc-200">Input nilai</span>
                            <span class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">Masukkan dan tinjau nilai siswa</span>
                        </span>
                        <span class="text-sky-700 dark:text-sky-300" aria-hidden="true">&rarr;</span>
                    </a>
                    <a href="{{ route('attendance.index') }}" wire:navigate class="flex items-center justify-between gap-3 border-b border-zinc-100 py-3 text-sm dark:border-zinc-800">
                        <span>
                            <span class="block font-medium text-zinc-800 dark:text-zinc-200">Input presensi</span>
                            <span class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">Catat kehadiran harian</span>
                        </span>
                        <span class="text-sky-700 dark:text-sky-300" aria-hidden="true">&rarr;</span>
                    </a>
                    <a href="{{ route('assignments.index') }}" wire:navigate class="flex items-center justify-between gap-3 border-b border-zinc-100 py-3 text-sm dark:border-zinc-800">
                        <span>
                            <span class="block font-medium text-zinc-800 dark:text-zinc-200">Kelola tugas</span>
                            <span class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">Lihat rekap dan tugas per rombel</span>
                        </span>
                        <span class="text-sky-700 dark:text-sky-300" aria-hidden="true">&rarr;</span>
                    </a>
                    <a href="{{ route('students.index') }}" wire:navigate class="flex items-center justify-between gap-3 py-3 text-sm">
                        <span>
                            <span class="block font-medium text-zinc-800 dark:text-zinc-200">Data siswa</span>
                            <span class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">Lihat daftar siswa terdaftar</span>
                        </span>
                        <span class="text-sky-700 dark:text-sky-300" aria-hidden="true">&rarr;</span>
                    </a>
                </nav>
            </article>
        </section>
    </div>
</x-layouts::app>
