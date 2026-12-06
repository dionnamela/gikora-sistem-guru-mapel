<?php

use App\Models\Attendance;
use App\Models\ClassGroup;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Flux\Flux;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Response;
use Dompdf\Dompdf;
use Dompdf\Options;

new #[Title('Attendance History')] class extends Component {
    use WithPagination;

    public string $classGroupId = '';
    public string $selectedDate = '';
    public string $startDate = '';
    public string $endDate = '';

    #[Computed]
    public function classGroups(): Collection
    {
        return ClassGroup::query()->orderBy('name')->get();
    }

    #[Computed]
    public function selectedClassGroup(): ?ClassGroup
    {
        if ($this->classGroupId === '') {
            return null;
        }

        return ClassGroup::query()->find($this->classGroupId);
    }

    #[Computed]
    public function history()
    {
        if ($this->classGroupId === '') {
            return null;
        }

        return Attendance::query()
            ->whereHas('student', function ($query): void {
                $query->where('class_group_id', $this->classGroupId);
            })
            ->select('attendance_date')
            ->distinct()
            ->orderByDesc('attendance_date')
            ->paginate(20);
    }

    #[Computed]
    public function dateSummary(string $date): array
    {
        $summary = [
            'hadir' => 0,
            'sakit' => 0,
            'izin' => 0,
            'alpa' => 0,
        ];

        Attendance::query()
            ->whereDate('attendance_date', $date)
            ->whereHas('student', function ($query): void {
                $query->where('class_group_id', $this->classGroupId);
            })
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->each(function ($total, $status) use (&$summary): void {
                if (array_key_exists($status, $summary)) {
                    $summary[$status] = (int) $total;
                }
            });

        return $summary;
    }

    #[Computed]
    public function selectedDateRecords(): Collection
    {
        if ($this->selectedDate === '') {
            return new Collection();
        }

        return Attendance::query()
            ->with('student:id,name,class_group_id')
            ->whereDate('attendance_date', $this->selectedDate)
            ->whereHas('student', function ($query): void {
                $query->where('class_group_id', $this->classGroupId);
            })
            ->join('students', 'students.id', '=', 'attendances.student_id')
            ->orderBy('students.name')
            ->get(['attendances.id', 'attendances.status', 'attendances.note', 'attendances.student_id']);
    }

    public function mount(): void
    {
        $this->startDate = today()->startOfMonth()->toDateString();
        $this->endDate = today()->toDateString();
    }

    public function showDateDetails(string $date): void
    {
        $this->selectedDate = $date;
        unset($this->selectedDateRecords);
        Flux::modal('attendance-date-details')->show();
    }

    public function updatedClassGroupId(): void
    {
        $this->resetPage();
        $this->selectedDate = '';
        unset($this->history, $this->selectedClassGroup, $this->selectedDateRecords);
    }

    public function openPdfFilter(): void
    {
        if ($this->classGroupId === '') {
            $this->addError('classGroupId', 'Please select a class group first.');
            return;
        }

        $this->resetValidation('classGroupId');
        Flux::modal('attendance-pdf-filter')->show();
    }

    public function exportPdf()
    {
        $validated = $this->validate([
            'classGroupId' => ['required', 'integer', 'exists:class_groups,id'],
            'startDate' => ['required', 'date_format:Y-m-d'],
            'endDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:startDate'],
        ]);

        $classGroup = ClassGroup::query()->findOrFail($validated['classGroupId']);
        $startDate = Carbon::parse($validated['startDate'])->startOfDay();
        $endDate = Carbon::parse($validated['endDate'])->endOfDay();

        $students = Student::query()
            ->where('class_group_id', $classGroup->id)
            ->orderBy('name')
            ->get(['id', 'name', 'gender']);

        $attendanceRecords = Attendance::query()
            ->whereBetween('attendance_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->whereIn('student_id', $students->modelKeys())
            ->orderBy('attendance_date')
            ->get(['student_id', 'attendance_date', 'status', 'note']);

        $recordedDates = $attendanceRecords->map(fn(Attendance $record): string => $record->attendance_date->toDateString())->unique()->sort()->values();

        $monthGroups = [];

        foreach ($recordedDates as $recordedDate) {
            $date = Carbon::parse($recordedDate);
            $monthKey = $date->format('Y-m');

            if (!isset($monthGroups[$monthKey])) {
                $monthGroups[$monthKey] = [
                    'label' => strtoupper($date->locale('id')->translatedFormat('F')),
                    'year' => $date->year,
                    'month' => $date->month,
                    'dates' => [],
                ];
            }

            $monthGroups[$monthKey]['dates'][] = $recordedDate;
        }

        $monthGroups = array_values($monthGroups);

        $attendanceByStudent = [];
        foreach ($attendanceRecords as $record) {
            $attendanceByStudent[$record->student_id][$record->attendance_date->toDateString()] = $record->status;
        }

        $html = view('pdf.attendance-recap', [
            'classGroup' => $classGroup,
            'students' => $students,
            'attendanceByStudent' => $attendanceByStudent,
            'monthGroups' => $monthGroups,
            'startDate' => $startDate,
            'endDate' => $endDate,
        ])->render();

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'Times-Roman');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $filename = 'rekap-absen-' . $classGroup->name . '-' . $validated['startDate'] . '-' . $validated['endDate'] . '.pdf';
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '-', $filename);

        Flux::modal('attendance-pdf-filter')->close();

        return Response::streamDownload(fn() => print $dompdf->output(), $filename, ['Content-Type' => 'application/pdf']);
    }

    public function exportExcel()
    {
        $validated = $this->validate([
            'classGroupId' => ['required', 'integer', 'exists:class_groups,id'],
            'startDate' => ['required', 'date_format:Y-m-d'],
            'endDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:startDate'],
        ]);

        $classGroup = ClassGroup::query()->findOrFail($validated['classGroupId']);
        $startDate = Carbon::parse($validated['startDate'])->startOfDay();
        $endDate = Carbon::parse($validated['endDate'])->endOfDay();

        $students = Student::query()
            ->where('class_group_id', $classGroup->id)
            ->orderBy('name')
            ->get(['id', 'name', 'gender']);

        $attendanceRecords = Attendance::query()
            ->whereBetween('attendance_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->whereIn('student_id', $students->modelKeys())
            ->orderBy('attendance_date')
            ->get(['student_id', 'attendance_date', 'status']);

        $recordedDates = $attendanceRecords->map(fn(Attendance $record): string => $record->attendance_date->toDateString())->unique()->sort()->values();

        $monthGroups = [];
        foreach ($recordedDates as $recordedDate) {
            $date = Carbon::parse($recordedDate);
            $monthKey = $date->format('Y-m');

            if (!isset($monthGroups[$monthKey])) {
                $monthGroups[$monthKey] = [
                    'label' => strtoupper($date->locale('id')->translatedFormat('F')),
                    'dates' => [],
                ];
            }

            $monthGroups[$monthKey]['dates'][] = $recordedDate;
        }

        $attendanceByStudent = [];
        foreach ($attendanceRecords as $record) {
            $attendanceByStudent[$record->student_id][$record->attendance_date->toDateString()] = $record->status;
        }

        $html = view('excel.attendance-recap', [
            'classGroup' => $classGroup,
            'students' => $students,
            'monthGroups' => array_values($monthGroups),
            'attendanceByStudent' => $attendanceByStudent,
            'startDate' => $startDate,
            'endDate' => $endDate,
        ])->render();

        $filename = 'rekap-absen-' . $classGroup->name . '-' . $validated['startDate'] . '-' . $validated['endDate'] . '.xls';
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '-', $filename);

        Flux::modal('attendance-pdf-filter')->close();

        return Response::streamDownload(fn() => print $html, $filename, ['Content-Type' => 'application/vnd.ms-excel; charset=UTF-8']);
    }
};
?>

<div>
    <div class="space-y-6">
        <div>
            <flux:heading size="xl">Attendance History</flux:heading>
            <flux:subheading>View attendance history for each class group.</flux:subheading>
        </div>

        <div class="border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:select wire:model.live="classGroupId" label="Class Group" class="!rounded-none"
                placeholder="Select a class group...">
                @foreach ($this->classGroups as $classGroup)
                    <flux:select.option value="{{ $classGroup->id }}">{{ $classGroup->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        @if ($classGroupId !== '')
            <div class="mt-4 flex justify-end gap-2">
                <flux:button icon="table-cells" wire:click="openPdfFilter">
                    Export Excel
                </flux:button>
                <flux:button icon="document-arrow-down" variant="primary" wire:click="openPdfFilter">
                    Export PDF Rekap
                </flux:button>
            </div>
        @endif

        @if ($classGroupId === '')
            <div
                class="border border-dashed border-zinc-300 px-6 py-10 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                Select a class group to view its attendance history.
            </div>
        @elseif ($this->history->isEmpty())
            <div
                class="border border-dashed border-zinc-300 px-6 py-10 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                There is no attendance history for {{ $this->selectedClassGroup?->name }} yet.
            </div>
        @else
            <div class="overflow-x-auto border border-zinc-200 dark:border-zinc-700">
                <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                    <thead class="bg-zinc-50 dark:bg-zinc-800">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left font-medium">Date</th>
                            <th scope="col"
                                class="px-4 py-3 text-center font-medium text-green-700 dark:text-green-300">Present
                            </th>
                            <th scope="col"
                                class="px-4 py-3 text-center font-medium text-yellow-700 dark:text-yellow-300">Sick</th>
                            <th scope="col"
                                class="px-4 py-3 text-center font-medium text-blue-700 dark:text-blue-300">Excused</th>
                            <th scope="col" class="px-4 py-3 text-center font-medium text-red-700 dark:text-red-300">
                                Absent</th>
                            <th scope="col" class="px-4 py-3 text-right font-medium">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($this->history as $record)
                            @php($dateSummary = $this->dateSummary($record->attendance_date->toDateString()))
                            <tr wire:key="attendance-date-{{ $record->attendance_date->toDateString() }}">
                                <td class="whitespace-nowrap px-4 py-3 font-medium text-zinc-900 dark:text-zinc-100">
                                    {{ $record->attendance_date->format('d M Y') }}
                                </td>
                                <td class="px-4 py-3 text-center">{{ $dateSummary['hadir'] }}</td>
                                <td class="px-4 py-3 text-center">{{ $dateSummary['sakit'] }}</td>
                                <td class="px-4 py-3 text-center">{{ $dateSummary['izin'] }}</td>
                                <td class="px-4 py-3 text-center">{{ $dateSummary['alpa'] }}</td>
                                <td class="px-4 py-3 text-right">
                                    <flux:button size="sm" icon="eye"
                                        wire:click="showDateDetails('{{ $record->attendance_date->toDateString() }}')">
                                        Details
                                    </flux:button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($this->history->hasPages())
                @php($lastPage = $this->history->lastPage())
                @php($currentPage = $this->history->currentPage())
                @php($startPage = max(1, $currentPage - 2))
                @php($endPage = min($lastPage, $startPage + 4))
                @php($startPage = max(1, $endPage - 4))
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">
                        Showing
                        <span
                            class="font-medium text-zinc-700 dark:text-zinc-200">{{ $this->history->firstItem() }}</span>
                        to
                        <span
                            class="font-medium text-zinc-700 dark:text-zinc-200">{{ $this->history->lastItem() }}</span>
                        of
                        <span class="font-medium text-zinc-700 dark:text-zinc-200">{{ $this->history->total() }}</span>
                        results
                    </p>

                    <nav role="navigation" aria-label="Pagination"
                        class="flex flex-wrap items-center justify-center gap-1 sm:justify-end">
                        <button type="button" wire:click="previousPage" wire:loading.attr="disabled"
                            wire:target="previousPage,nextPage,setPage" @disabled($this->history->onFirstPage())
                            class="inline-flex h-9 items-center rounded-md px-3 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-500 disabled:cursor-not-allowed disabled:text-zinc-300 disabled:hover:bg-transparent dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white dark:focus-visible:outline-zinc-400 dark:disabled:text-zinc-600 dark:disabled:hover:bg-transparent">
                            Previous
                        </button>

                        <div class="flex items-center gap-1">
                            @if ($startPage > 1)
                                <button type="button" wire:click="setPage(1)" wire:loading.attr="disabled"
                                    wire:target="previousPage,nextPage,setPage" aria-label="Go to page 1"
                                    class="inline-flex h-9 min-w-9 items-center justify-center rounded-md px-2 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-500 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white dark:focus-visible:outline-zinc-400">
                                    1
                                </button>
                                @if ($startPage > 2)
                                    <span aria-hidden="true"
                                        class="px-1 text-sm text-zinc-400 dark:text-zinc-500">...</span>
                                @endif
                            @endif

                            @for ($page = $startPage; $page <= $endPage; $page++)
                                @if ($page === $currentPage)
                                    <span aria-current="page"
                                        class="inline-flex h-9 min-w-9 items-center justify-center border-b-2 border-blue-600 px-2 text-sm font-semibold text-blue-700 dark:border-blue-400 dark:text-blue-300">
                                        {{ $page }}
                                    </span>
                                @else
                                    <button type="button" wire:click="setPage({{ $page }})"
                                        wire:loading.attr="disabled" wire:target="previousPage,nextPage,setPage"
                                        aria-label="Go to page {{ $page }}"
                                        class="inline-flex h-9 min-w-9 items-center justify-center rounded-md px-2 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-500 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white dark:focus-visible:outline-zinc-400">
                                        {{ $page }}
                                    </button>
                                @endif
                            @endfor

                            @if ($endPage < $lastPage)
                                @if ($endPage < $lastPage - 1)
                                    <span aria-hidden="true"
                                        class="px-1 text-sm text-zinc-400 dark:text-zinc-500">...</span>
                                @endif
                                <button type="button" wire:click="setPage({{ $lastPage }})"
                                    wire:loading.attr="disabled" wire:target="previousPage,nextPage,setPage"
                                    aria-label="Go to page {{ $lastPage }}"
                                    class="inline-flex h-9 min-w-9 items-center justify-center rounded-md px-2 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-500 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white dark:focus-visible:outline-zinc-400">
                                    {{ $lastPage }}
                                </button>
                            @endif
                        </div>

                        <button type="button" wire:click="nextPage" wire:loading.attr="disabled"
                            wire:target="previousPage,nextPage,setPage" @disabled($this->history->onLastPage())
                            class="inline-flex h-9 items-center rounded-md px-3 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-500 disabled:cursor-not-allowed disabled:text-zinc-300 disabled:hover:bg-transparent dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white dark:focus-visible:outline-zinc-400 dark:disabled:text-zinc-600 dark:disabled:hover:bg-transparent">
                            Next
                        </button>
                    </nav>
                </div>
            @endif
        @endif
    </div>

    <flux:modal name="attendance-date-details" class="md:w-[95vw] md:max-w-6xl">
        <div class="space-y-5">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <flux:heading size="lg">Attendance Details</flux:heading>
                    <flux:subheading>
                        {{ $selectedDate ? \Illuminate\Support\Carbon::parse($selectedDate)->format('d M Y') : '' }}
                    </flux:subheading>
                </div>
            </div>

            @if ($selectedDate !== '')
                @php($detailSummary = $this->dateSummary($selectedDate))
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div
                        class="border border-green-200 bg-green-50 px-4 py-3 dark:border-green-900 dark:bg-green-950/40">
                        <div class="text-xs text-green-700 dark:text-green-300">Present</div>
                        <div class="mt-1 text-xl font-semibold text-green-800 dark:text-green-200">
                            {{ $detailSummary['hadir'] }}</div>
                    </div>
                    <div
                        class="border border-yellow-200 bg-yellow-50 px-4 py-3 dark:border-yellow-900 dark:bg-yellow-950/40">
                        <div class="text-xs text-yellow-700 dark:text-yellow-300">Sick</div>
                        <div class="mt-1 text-xl font-semibold text-yellow-800 dark:text-yellow-200">
                            {{ $detailSummary['sakit'] }}</div>
                    </div>
                    <div class="border border-blue-200 bg-blue-50 px-4 py-3 dark:border-blue-900 dark:bg-blue-950/40">
                        <div class="text-xs text-blue-700 dark:text-blue-300">Excused</div>
                        <div class="mt-1 text-xl font-semibold text-blue-800 dark:text-blue-200">
                            {{ $detailSummary['izin'] }}</div>
                    </div>
                    <div class="border border-red-200 bg-red-50 px-4 py-3 dark:border-red-900 dark:bg-red-950/40">
                        <div class="text-xs text-red-700 dark:text-red-300">Absent</div>
                        <div class="mt-1 text-xl font-semibold text-red-800 dark:text-red-200">
                            {{ $detailSummary['alpa'] }}</div>
                    </div>
                </div>

                <div class="max-h-[60vh] overflow-auto border border-zinc-200 dark:border-zinc-700">
                    <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                        <thead class="sticky top-0 bg-zinc-50 dark:bg-zinc-800">
                            <tr>
                                <th scope="col" class="w-12 px-4 py-3 text-left font-medium">#</th>
                                <th scope="col" class="px-4 py-3 text-left font-medium">Student Name</th>
                                <th scope="col" class="px-4 py-3 text-left font-medium">Status</th>
                                <th scope="col" class="px-4 py-3 text-left font-medium">Note</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @forelse ($this->selectedDateRecords as $record)
                                <tr wire:key="attendance-detail-{{ $record->id }}">
                                    <td class="px-4 py-3 text-zinc-500">{{ $loop->iteration }}</td>
                                    <td class="px-4 py-3 font-medium text-zinc-900 dark:text-zinc-100">
                                        {{ $record->student->name }}</td>
                                    <td class="px-4 py-3">
                                        @if ($record->status === 'hadir')
                                            <flux:badge color="green">Present</flux:badge>
                                        @elseif ($record->status === 'sakit')
                                            <flux:badge color="yellow">Sick</flux:badge>
                                        @elseif ($record->status === 'izin')
                                            <flux:badge color="blue">Excused</flux:badge>
                                        @else
                                            <flux:badge color="red">Absent</flux:badge>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">{{ $record->note ?: '-' }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-8 text-center text-zinc-500">No attendance
                                        details for this date.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </flux:modal>

    <flux:modal name="attendance-pdf-filter" class="md:w-[520px]">
        <div class="space-y-5">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <flux:heading size="lg">Export Attendance Report</flux:heading>
                    <flux:subheading>{{ $this->selectedClassGroup?->name }}</flux:subheading>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <flux:label for="startDate">Start Date</flux:label>
                    <flux:input id="startDate" type="date" wire:model.defer="startDate"
                        placeholder="Select start date" class="!rounded-none"
                        aria-invalid="{{ $errors->has('startDate') ? 'true' : 'false' }}">
                    </flux:input>
                    <flux:error name="startDate" />
                </div>

                <div>
                    <flux:label for="endDate">End Date</flux:label>
                    <flux:input id="endDate" type="date" wire:model.defer="endDate"
                        placeholder="Select end date" class="!rounded-none"
                        aria-invalid="{{ $errors->has('endDate') ? 'true' : 'false' }}">
                    </flux:input>
                    <flux:error name="endDate" />
                </div>
            </div>

            <div class="flex justify-end gap-3">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                <flux:button wire:click="exportExcel" icon="table-cells" class="whitespace-nowrap">
                    Export Excel
                </flux:button>
                <flux:button wire:click="exportPdf" icon="arrow-down-tray" variant="primary"
                    class="whitespace-nowrap">
                    Export PDF
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
