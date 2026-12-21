<?php

namespace App\Http\Controllers\Har;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\HarJadwal5s5r;
use App\Models\Holiday;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Jadwal\JadwalRealisasiSync;
use App\Services\Notifications\EventNotifier;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Jadwal Pelaksanaan 5S 5R Pemeliharaan (user, 2026-12-21). The planned days are
 * reminders for the PIC (or every Harmes / Harlist of the unit when no PIC is set,
 * see ScheduleCatalog `har:5s-5r`); a day counts as realised when the Input Program
 * 5S 5R Pemeliharaan has an entry that day ({@see JadwalRealisasiSync::har5s5rDays()}).
 */
class JadwalProgram5s5rController extends Controller
{
    /** Default pelaksana row of a new month. */
    public const DEFAULT_URAIAN = 'Pelaksanaan 5S 5R Pemeliharaan';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly EventNotifier $notifier,
        private readonly JadwalRealisasiSync $realisasiSync,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(
            $user->hasPermissionTo(PermissionName::HarInputView) ||
            $user->hasPermissionTo(PermissionName::HarLaporanView),
            403
        );

        $units = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'service_unit_id']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unitId = (int) ($request->integer('unit_id') ?: $units->first()->id);
        $unit = Unit::query()->with('serviceUnit')->findOrFail($unitId);
        abort_unless($user->canAccessUnit($unit), 403);

        $now = Carbon::now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $month = max(1, min(12, $month));
        $year = (int) ($request->integer('year') ?: $now->year);

        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;
        $holidays = Holiday::query()
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->get(['date', 'description']);

        $dowMap = [
            1 => 'SN',
            2 => 'SL',
            3 => 'RB',
            4 => 'KM',
            5 => 'JM',
            6 => 'SB',
            7 => 'MG',
        ];

        $days = collect(range(1, $daysInMonth))->map(function (int $day) use ($year, $month, $holidays, $dowMap): array {
            $date = Carbon::create($year, $month, $day);
            $holiday = $holidays->first(fn ($h): bool => Carbon::parse($h->date)->day === $day);
            $isWeekend = $date->isSaturday() || $date->isSunday();
            $isHoliday = $holiday !== null;

            return [
                'day' => $day,
                'dow' => $dowMap[$date->dayOfWeekIso] ?? $date->locale('id')->isoFormat('dd'),
                'is_weekend' => $isWeekend,
                'is_holiday' => $isHoliday,
                'is_red' => $isWeekend || $isHoliday,
                'holiday' => $holiday?->description,
            ];
        })->all();

        $savedRecords = HarJadwal5s5r::query()
            ->where('unit_id', $unit->id)
            ->where('year', $year)
            ->where('month', $month)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $syncedDays = $this->realisasiSync->har5s5rDays($unit->id, $year, $month);

        if ($savedRecords->isEmpty()) {
            $baseRows = [
                [
                    'id' => null,
                    'employee_id' => null,
                    'uraian' => self::DEFAULT_URAIAN,
                    'target' => (int) ceil($daysInMonth / 7),
                    'rencana' => [],
                    'realisasi' => [],
                    'keterangan' => '',
                ],
            ];
        } else {
            $baseRows = $savedRecords->map(fn (HarJadwal5s5r $item): array => [
                'id' => $item->id,
                'employee_id' => $item->employee_id,
                'uraian' => $item->uraian,
                'target' => $item->target ?? 1,
                'rencana' => $item->rencana ?? [],
                'realisasi' => $item->realisasi ?? [],
                'keterangan' => $item->keterangan ?? '',
            ])->all();
        }

        $rows = array_map(function (array $row) use ($syncedDays): array {
            $manual = (array) ($row['realisasi'] ?? []);

            return [
                ...$row,
                'realisasi_manual' => $manual,
                'realisasi_input' => $syncedDays,
                'realisasi' => JadwalRealisasiSync::mergeDayMap($manual, $syncedDays, 1),
            ];
        }, $baseRows);

        return Inertia::render('har/jadwal/program-5s-5r/index', [
            'unit' => [
                'id' => $unit->id,
                'name' => $unit->name,
                'service_unit_id' => $unit->service_unit_id,
                'service_unit_name' => $unit->serviceUnit?->name,
            ],
            'filters' => [
                'unit_id' => $unit->id,
                'month' => $month,
                'year' => $year,
            ],
            'options' => [
                'units' => $units->map(fn (Unit $u): array => ['id' => $u->id, 'name' => $u->name])->all(),
                'years' => range($now->year - 3, $now->year + 1),
                'employees' => Employee::query()
                    ->where('unit_id', $unit->id)
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name', 'position'])
                    ->all(),
            ],
            'links' => [
                'input' => route('har.input.program-5s5r.index', ['unit_id' => $unit->id, 'month' => $month, 'year' => $year]),
            ],
            'days' => $days,
            'rows' => $rows,
            'can_write' => $user->hasPermissionTo(PermissionName::HarInputWrite),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::HarInputWrite), 403);

        $unitId = $request->integer('unit_id');
        $unit = Unit::query()->findOrFail($unitId);
        abort_unless($user->canAccessUnit($unit), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.id' => ['nullable', 'integer'],
            'rows.*.employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->where('unit_id', $unit->id)],
            'rows.*.uraian' => ['required', 'string', 'max:255'],
            'rows.*.target' => ['required', 'integer', 'min:0'],
            'rows.*.rencana' => ['nullable', 'array'],
            'rows.*.realisasi' => ['nullable', 'array'],
            'rows.*.keterangan' => ['nullable', 'string'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $before = $this->notifier->todayScheduleRecipientKeys('har:5s-5r', $unit->id, $month, $year);

        DB::transaction(function () use ($validated, $user, $unitId, $month, $year): void {
            $existingIds = [];

            foreach ($validated['rows'] as $index => $rowData) {
                $rencana = collect($rowData['rencana'] ?? [])
                    ->filter(fn ($v): bool => $v !== null && trim((string) $v) !== '' && (int) $v > 0)
                    ->all();

                $realisasi = collect($rowData['realisasi'] ?? [])
                    ->filter(fn ($v): bool => $v !== null && trim((string) $v) !== '' && (int) $v > 0)
                    ->all();

                $target = (int) ($rowData['target'] ?? 1);
                $employeeId = isset($rowData['employee_id']) && $rowData['employee_id'] !== '' ? (int) $rowData['employee_id'] : null;

                if (! empty($rowData['id'])) {
                    $record = HarJadwal5s5r::query()
                        ->where('id', $rowData['id'])
                        ->where('unit_id', $unitId)
                        ->first();

                    if ($record) {
                        $record->update([
                            'employee_id' => $employeeId,
                            'uraian' => $rowData['uraian'],
                            'target' => $target,
                            'rencana' => $rencana,
                            'realisasi' => $realisasi,
                            'keterangan' => $rowData['keterangan'] ?? null,
                            'sort_order' => $index,
                            'input_by' => $user->id,
                        ]);
                        $existingIds[] = $record->id;

                        continue;
                    }
                }

                $newRecord = HarJadwal5s5r::create([
                    'unit_id' => $unitId,
                    'year' => $year,
                    'month' => $month,
                    'employee_id' => $employeeId,
                    'uraian' => $rowData['uraian'],
                    'target' => $target,
                    'rencana' => $rencana,
                    'realisasi' => $realisasi,
                    'keterangan' => $rowData['keterangan'] ?? null,
                    'sort_order' => $index,
                    'input_by' => $user->id,
                ]);
                $existingIds[] = $newRecord->id;
            }

            // Clean up any removed rows
            if (! empty($existingIds)) {
                HarJadwal5s5r::query()
                    ->where('unit_id', $unitId)
                    ->where('year', $year)
                    ->where('month', $month)
                    ->whereNotIn('id', $existingIds)
                    ->delete();
            }
        });

        $this->notifier->scheduleUpdated($unit, 'har:5s-5r', $month, $year, $user, $before);
        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan Jadwal 5S 5R Pemeliharaan {$unit->name} {$month}/{$year}",
            $unit,
            unit: $unit->id,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => 'Jadwal 5S 5R Pemeliharaan berhasil disimpan.',
        ]);
    }

    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless(
            $user->hasPermissionTo(PermissionName::HarInputView) ||
            $user->hasPermissionTo(PermissionName::HarLaporanView),
            403
        );

        $unitId = (int) $request->integer('unit_id');
        $unit = Unit::query()->with('serviceUnit')->findOrFail($unitId);
        abort_unless($user->canAccessUnit($unit), 403);

        $now = Carbon::now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $month = max(1, min(12, $month));
        $year = (int) ($request->integer('year') ?: $now->year);

        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;
        $holidays = Holiday::query()
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->get(['date', 'description']);

        $dowMap = [
            1 => 'SN',
            2 => 'SL',
            3 => 'RB',
            4 => 'KM',
            5 => 'JM',
            6 => 'SB',
            7 => 'MG',
        ];

        $days = collect(range(1, $daysInMonth))->map(function (int $day) use ($year, $month, $holidays, $dowMap): array {
            $date = Carbon::create($year, $month, $day);
            $holiday = $holidays->first(fn ($h): bool => Carbon::parse($h->date)->day === $day);
            $isWeekend = $date->isSaturday() || $date->isSunday();
            $isHoliday = $holiday !== null;

            return [
                'day' => $day,
                'dow' => $dowMap[$date->dayOfWeekIso] ?? $date->locale('id')->isoFormat('dd'),
                'is_red' => $isWeekend || $isHoliday,
            ];
        })->all();

        $records = HarJadwal5s5r::query()
            ->where('unit_id', $unit->id)
            ->where('year', $year)
            ->where('month', $month)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $syncedDays = $this->realisasiSync->har5s5rDays($unit->id, $year, $month);

        if ($records->isEmpty()) {
            $mergedDefault = JadwalRealisasiSync::mergeDayMap([], $syncedDays, 1);
            $totalRealDefault = array_sum(array_map('intval', $mergedDefault));
            $rows = [
                [
                    'uraian' => self::DEFAULT_URAIAN,
                    'target' => $defaultTarget = (int) ceil($daysInMonth / 7),
                    'rencana' => [],
                    'realisasi' => $mergedDefault,
                    'total_rencana' => 0,
                    'total_realisasi' => $totalRealDefault,
                    'performance' => round(($totalRealDefault / $defaultTarget) * 100),
                ],
            ];
        } else {
            $rows = $records->map(function (HarJadwal5s5r $item) use ($syncedDays): array {
                $rencana = $item->rencana ?? [];
                $realisasi = JadwalRealisasiSync::mergeDayMap((array) ($item->realisasi ?? []), $syncedDays, 1);
                $totalRencana = array_sum(array_map('intval', $rencana));
                $totalRealisasi = array_sum(array_map('intval', $realisasi));
                $target = (int) ($item->target ?: 1);
                $performance = $target > 0 ? round(($totalRealisasi / $target) * 100) : 0;

                return [
                    'uraian' => $item->uraian,
                    'target' => $target,
                    'rencana' => $rencana,
                    'realisasi' => $realisasi,
                    'total_rencana' => $totalRencana,
                    'total_realisasi' => $totalRealisasi,
                    'performance' => $performance,
                ];
            })->all();
        }

        $monthNames = [
            1 => 'JANUARI', 2 => 'FEBRUARI', 3 => 'MARET', 4 => 'APRIL',
            5 => 'MEI', 6 => 'JUNI', 7 => 'JULI', 8 => 'AGUSTUS',
            9 => 'SEPTEMBER', 10 => 'OKTOBER', 11 => 'NOVEMBER', 12 => 'DESEMBER',
        ];
        $monthName = $monthNames[$month] ?? '';

        $logoLeftPath = public_path('logo/sidebar-logo.png');
        $logoRightPath = public_path('logo/mkp.jpg');
        $logoLeft = file_exists($logoLeftPath) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoLeftPath)) : null;
        $logoRight = file_exists($logoRightPath) ? 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($logoRightPath)) : null;

        $pdf = Pdf::loadView('har.jadwal.program-5s-5r-pdf', [
            'unit' => $unit,
            'month' => $month,
            'year' => $year,
            'monthName' => $monthName,
            'days' => $days,
            'rows' => $rows,
            'logoLeft' => $logoLeft,
            'logoRight' => $logoRight,
        ])->setPaper('a4', 'landscape');

        $safeUnitName = str_replace(' ', '_', $unit->name);

        return $pdf->download("Jadwal_5S5R_Pemeliharaan_{$safeUnitName}_{$month}_{$year}.pdf");
    }
}
