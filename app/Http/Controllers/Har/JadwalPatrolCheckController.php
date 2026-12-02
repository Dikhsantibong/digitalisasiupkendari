<?php

namespace App\Http\Controllers\Har;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\HarJadwalPatrolCheck;
use App\Models\Holiday;
use App\Models\Unit;
use App\Models\WorkScheduleEntry;
use App\Services\ActivityLogger;
use App\Services\Jadwal\JadwalRealisasiSync;
use App\Services\Notifications\EventNotifier;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class JadwalPatrolCheckController extends Controller
{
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

        // Ambil operator masing-masing unit selain Manager UL, Staf, dan seluruh TL
        $operators = $this->operators($unit);

        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;
        $holidays = Holiday::query()
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->get(['date', 'description']);

        $days = collect(range(1, $daysInMonth))->map(function (int $day) use ($year, $month, $holidays): array {
            $date = Carbon::create($year, $month, $day);
            $holiday = $holidays->first(fn ($h): bool => Carbon::parse($h->date)->day === $day);
            $isWeekend = $date->isSaturday() || $date->isSunday();
            $isHoliday = $holiday !== null;

            return [
                'day' => $day,
                'dow' => $date->locale('id')->isoFormat('dd'),
                'is_weekend' => $isWeekend,
                'is_holiday' => $isHoliday,
                'is_red' => $isWeekend || $isHoliday,
                'holiday' => $holiday?->description,
            ];
        })->all();

        $targetWorkingDays = collect($days)->where('is_red', false)->count();

        $savedRecords = HarJadwalPatrolCheck::query()
            ->where('unit_id', $unit->id)
            ->where('year', $year)
            ->where('month', $month)
            ->get()
            ->keyBy('employee_id');

        $baseRows = $operators->map(function (Employee $employee) use ($savedRecords): array {
            $saved = $savedRecords->get($employee->id);

            return [
                'employee_id' => $employee->id,
                'name' => $employee->name,
                'nip' => $employee->nip,
                'position' => $employee->position,
                'regu' => $employee->regu,
                'rencana' => $saved?->rencana ?? [],
                'realisasi' => $saved?->realisasi ?? [],
            ];
        })->all();

        $syncedByRow = $this->realisasiSync->harPatrolDaysForRows($unit->id, $year, $month, $baseRows);
        $rows = array_map(function (array $row, int $idx) use ($syncedByRow): array {
            $manual = (array) ($row['realisasi'] ?? []);
            $fromInput = $syncedByRow[$idx] ?? [];

            return [
                ...$row,
                'realisasi_manual' => $manual,
                'realisasi_input' => $fromInput,
                'realisasi' => JadwalRealisasiSync::mergeDayMap($manual, $fromInput, 1),
            ];
        }, $baseRows, array_keys($baseRows));

        return Inertia::render('har/jadwal/patrol-check/index', [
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
            ],
            'days' => $days,
            'target_working_days' => $targetWorkingDays,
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
            'rows' => ['array'],
            'rows.*.employee_id' => ['required', 'integer'],
            'rows.*.rencana' => ['nullable', 'array'],
            'rows.*.realisasi' => ['nullable', 'array'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $before = $this->notifier->todayScheduleRecipientKeys('har:patrol-check', $unit->id, $month, $year);

        DB::transaction(function () use ($validated, $user, $unitId, $month, $year): void {
            foreach ($validated['rows'] ?? [] as $row) {
                $rencana = collect($row['rencana'] ?? [])
                    ->filter(fn ($v): bool => $v !== null && trim((string) $v) !== '')
                    ->all();

                $realisasi = collect($row['realisasi'] ?? [])
                    ->filter(fn ($v): bool => $v !== null && trim((string) $v) !== '')
                    ->all();

                HarJadwalPatrolCheck::query()->updateOrCreate(
                    [
                        'unit_id' => $unitId,
                        'employee_id' => (int) $row['employee_id'],
                        'year' => $year,
                        'month' => $month,
                    ],
                    [
                        'rencana' => $rencana,
                        'realisasi' => $realisasi,
                        'input_by' => $user->id,
                    ]
                );
            }
        });

        $this->notifier->scheduleUpdated($unit, 'har:patrol-check', $month, $year, $user, $before);
        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan Jadwal Piket Patrol Check Harian {$unit->name} {$month}/{$year}",
            $unit,
            unit: $unit->id,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => 'Jadwal Piket Patrol Check Harian berhasil disimpan.',
        ]);
    }

    /**
     * Isi Otomatis sesuai Jadwal Shift (user, 2026-12-02): one patrol check per
     * working shift per day. For every day, each shift code worked that day
     * (P / S / M, or the non-shift working code) gets ONE petugas among the
     * listed staff scheduled on it in the unit's Jadwal Shift, rotating so the
     * duty is spread evenly. Rencana is rebuilt; realisasi is kept.
     */
    public function autoFill(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::HarInputWrite), 403);

        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $operators = $this->operators($unit);

        /** @var array<int, array<string, list<int>>> $onDuty day → shift code → employee ids */
        $onDuty = [];

        WorkScheduleEntry::query()
            ->with('attendanceCode')
            ->whereIn('employee_id', $operators->pluck('id'))
            ->whereHas('schedule', fn ($q) => $q->where('unit_id', $unit->id)->where('year', $year)->where('month', $month))
            ->get()
            ->each(function (WorkScheduleEntry $entry) use (&$onDuty): void {
                if ($entry->attendanceCode === null || ! $entry->attendanceCode->hitung_hadir) {
                    return;
                }

                $code = strtoupper((string) $entry->attendanceCode->code);
                $onDuty[(int) $entry->work_date->day][$code][] = (int) $entry->employee_id;
            });

        if ($onDuty === []) {
            return back()->with('toast', [
                'type' => 'warning',
                'message' => "Jadwal Shift unit {$unit->name} untuk periode {$month}/{$year} belum diisi untuk petugas patrol check.",
            ]);
        }

        ksort($onDuty);
        $order = $operators->pluck('id')->values()->flip()->all();
        $assigned = array_fill_keys($operators->pluck('id')->all(), 0);
        /** @var array<int, array<string, string>> $rencana employee → day → '1' */
        $rencana = [];

        foreach ($onDuty as $day => $codes) {
            ksort($codes);

            foreach ($codes as $employeeIds) {
                $candidates = array_values(array_unique($employeeIds));
                // Fewest duties so far first, then the page order (regu, name).
                usort($candidates, fn (int $a, int $b): int => ($assigned[$a] <=> $assigned[$b]) ?: ($order[$a] <=> $order[$b]));
                $pick = $candidates[0];
                $assigned[$pick]++;
                $rencana[$pick][(string) $day] = '1';
            }
        }

        $before = $this->notifier->todayScheduleRecipientKeys('har:patrol-check', $unit->id, $month, $year);
        $saved = HarJadwalPatrolCheck::query()
            ->where('unit_id', $unit->id)
            ->where('year', $year)
            ->where('month', $month)
            ->get()
            ->keyBy('employee_id');

        DB::transaction(function () use ($operators, $rencana, $saved, $unit, $year, $month, $user): void {
            foreach ($operators as $employee) {
                $plan = $rencana[$employee->id] ?? [];
                $existing = $saved->get($employee->id);

                if ($plan === [] && $existing === null) {
                    continue;
                }

                HarJadwalPatrolCheck::query()->updateOrCreate(
                    ['unit_id' => $unit->id, 'employee_id' => $employee->id, 'year' => $year, 'month' => $month],
                    ['rencana' => $plan, 'realisasi' => $existing?->realisasi ?? [], 'input_by' => $user->id],
                );
            }
        });

        $this->notifier->scheduleUpdated($unit, 'har:patrol-check', $month, $year, $user, $before);
        $this->activityLogger->log(ActivityEvent::Updated, "Isi otomatis Jadwal Piket Patrol Check Harian {$unit->name} {$month}/{$year}", $unit, unit: $unit->id);

        return back()->with('toast', [
            'type' => 'success',
            'message' => 'Jadwal Patrol Check berhasil diisi otomatis sesuai Jadwal Shift (1 shift 1 kali).',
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

        $operators = $this->operators($unit);

        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;
        $holidays = Holiday::query()
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->get(['date', 'description']);

        $days = collect(range(1, $daysInMonth))->map(function (int $day) use ($year, $month, $holidays): array {
            $date = Carbon::create($year, $month, $day);
            $holiday = $holidays->first(fn ($h): bool => Carbon::parse($h->date)->day === $day);
            $isWeekend = $date->isSaturday() || $date->isSunday();
            $isHoliday = $holiday !== null;

            return [
                'day' => $day,
                'is_red' => $isWeekend || $isHoliday,
            ];
        })->all();

        $targetWorkingDays = collect($days)->where('is_red', false)->count();

        $savedRecords = HarJadwalPatrolCheck::query()
            ->where('unit_id', $unit->id)
            ->where('year', $year)
            ->where('month', $month)
            ->get()
            ->keyBy('employee_id');

        $baseRows = $operators->map(function (Employee $employee) use ($savedRecords): array {
            $saved = $savedRecords->get($employee->id);

            return [
                'employee_id' => $employee->id,
                'name' => $employee->name,
                'nip' => $employee->nip,
                'position' => $employee->position,
                'regu' => $employee->regu,
                'rencana' => $saved?->rencana ?? [],
                'realisasi' => $saved?->realisasi ?? [],
            ];
        })->all();

        $syncedByRow = $this->realisasiSync->harPatrolDaysForRows($unit->id, $year, $month, $baseRows);
        $totalRencana = 0;
        $totalRealisasi = 0;

        $rows = array_map(function (array $row, int $idx) use ($syncedByRow, &$totalRencana, &$totalRealisasi): array {
            $rencana = (array) $row['rencana'];
            $realisasi = JadwalRealisasiSync::mergeDayMap((array) $row['realisasi'], $syncedByRow[$idx] ?? [], 1);

            $totalRencana += count($rencana);
            $totalRealisasi += count($realisasi);

            return [
                ...$row,
                'rencana' => $rencana,
                'realisasi' => $realisasi,
            ];
        }, $baseRows, array_keys($baseRows));

        $performance = $targetWorkingDays > 0 ? round(($totalRealisasi / $targetWorkingDays) * 100) : 0;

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

        $pdf = Pdf::loadView('har.jadwal.patrol-check-pdf', [
            'unit' => $unit,
            'month' => $month,
            'year' => $year,
            'monthName' => $monthName,
            'days' => $days,
            'rows' => $rows,
            'targetWorkingDays' => $targetWorkingDays,
            'totalRencana' => $totalRencana,
            'totalRealisasi' => $totalRealisasi,
            'performance' => $performance,
            'logoLeft' => $logoLeft,
            'logoRight' => $logoRight,
        ])->setPaper('a4', 'landscape');

        $safeUnitName = str_replace(' ', '_', $unit->name);

        return $pdf->download("Jadwal_Patrol_Check_{$safeUnitName}_{$month}_{$year}.pdf");
    }

    /**
     * Petugas listed on the Jadwal Patrol Check: the unit's active staff other
     * than Manager UL, Staf and every Team Leader.
     *
     * @return Collection<int, Employee>
     */
    private function operators(Unit $unit): Collection
    {
        return Employee::query()
            ->where('unit_id', $unit->id)
            ->where('is_active', true)
            ->where(function ($q): void {
                $q->where('position', 'like', '%operator%')
                    ->orWhere(function ($sub): void {
                        $sub->where('position', 'not like', '%manager%')
                            ->where('position', 'not like', '%manajer%')
                            ->where('position', 'not like', '%staf%')
                            ->where('position', 'not like', '%staff%')
                            ->where('position', 'not like', '%team leader%')
                            ->where('position', 'not like', '%tl %')
                            ->where('position', 'not like', 'tl%')
                            ->where('position', 'not like', '%tl');
                    });
            })
            ->where('position', 'not like', '%manager%')
            ->where('position', 'not like', '%manajer%')
            ->where('position', 'not like', '%staf%')
            ->where('position', 'not like', '%staff%')
            ->where('position', 'not like', '%team leader%')
            ->where('position', 'not like', '%tl %')
            ->where('position', 'not like', 'tl%')
            ->orderByRaw('regu is null, regu')
            ->orderBy('name')
            ->get(['id', 'name', 'nip', 'position', 'regu']);
    }
}
