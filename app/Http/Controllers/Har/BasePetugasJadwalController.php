<?php

namespace App\Http\Controllers\Har;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Unit;
use App\Models\WorkScheduleEntry;
use App\Services\ActivityLogger;
use App\Services\Har\HarFieldStaff;
use App\Services\Jadwal\JadwalRealisasiSync;
use App\Services\Notifications\EventNotifier;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A HAR jadwal per petugas (user, 2026-12-10): one row per Harmes / Harlist
 * of the unit with the planned days (rencana) and the realisasi, Isi Otomatis
 * from their Jadwal Shift (rotating over working days when it is empty) and
 * a PDF. Used by the Jadwal Piket Patrol Check and the Jadwal Inventarisasi
 * Tools & Material; each sheet names its model, schedule key, page and the
 * realisasi it reads from its input.
 */
abstract class BasePetugasJadwalController extends Controller
{
    public function __construct(
        protected readonly ActivityLogger $activityLogger,
        protected readonly EventNotifier $notifier,
        protected readonly JadwalRealisasiSync $realisasiSync,
        protected readonly HarFieldStaff $fieldStaff,
    ) {}

    /** @return class-string<Model> */
    abstract protected function modelClass(): string;

    /** The ScheduleCatalog key, e.g. har:patrol-check. */
    abstract protected function scheduleKey(): string;

    /** The Inertia page. */
    abstract protected function page(): string;

    /** The sheet's title, e.g. "Jadwal Piket Patrol Check Harian". */
    abstract protected function title(): string;

    /** The PDF file name prefix. */
    abstract protected function filePrefix(): string;

    /** What a ticked day means, e.g. "Hari Piket". */
    abstract protected function dayLabel(): string;

    /**
     * Realisasi days taken from the sheet's input, per row index.
     *
     * @param  list<array{employee_id: int, record: Model|null}>  $rows
     * @return array<int, list<int>>
     */
    abstract protected function inputDays(Unit $unit, int $year, int $month, array $rows): array;

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::HarInputView) || $user->hasPermissionTo(PermissionName::HarLaporanView), 403);

        $units = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'service_unit_id']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = Unit::query()->with('serviceUnit')->findOrFail((int) ($request->integer('unit_id') ?: $units->first()->id));
        abort_unless($user->canAccessUnit($unit), 403);

        [$month, $year] = $this->period($request);
        $days = $this->days($year, $month);

        return Inertia::render($this->page(), [
            'unit' => [
                'id' => $unit->id,
                'name' => $unit->name,
                'service_unit_id' => $unit->service_unit_id,
                'service_unit_name' => $unit->serviceUnit?->name,
            ],
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            'options' => [
                'units' => $units->map(fn (Unit $u): array => ['id' => $u->id, 'name' => $u->name])->all(),
                'years' => range(now()->year - 3, now()->year + 1),
            ],
            'days' => $days,
            'target_working_days' => collect($days)->where('is_red', false)->count(),
            'rows' => $this->rows($unit, $year, $month),
            'can_write' => $user->hasPermissionTo(PermissionName::HarInputWrite),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::HarInputWrite), 403);

        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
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
        // Only the unit's Harmes / Harlist can be planned.
        $staffIds = $this->fieldStaff->forUnit($unit)->pluck('id')->flip();
        $before = $this->notifier->todayScheduleRecipientKeys($this->scheduleKey(), $unit->id, $month, $year);

        DB::transaction(function () use ($validated, $user, $unit, $month, $year, $staffIds): void {
            foreach ($validated['rows'] ?? [] as $row) {
                if (! $staffIds->has((int) $row['employee_id'])) {
                    continue;
                }

                $this->modelClass()::query()->updateOrCreate(
                    ['unit_id' => $unit->id, 'employee_id' => (int) $row['employee_id'], 'year' => $year, 'month' => $month],
                    ['rencana' => self::marks($row['rencana'] ?? []), 'realisasi' => self::marks($row['realisasi'] ?? []), 'input_by' => $user->id],
                );
            }
        });

        $this->notifier->scheduleUpdated($unit, $this->scheduleKey(), $month, $year, $user, $before);
        $this->activityLogger->log(ActivityEvent::Updated, "Menyimpan {$this->title()} {$unit->name} {$month}/{$year}", $unit, unit: $unit->id);

        return back()->with('toast', ['type' => 'success', 'message' => "{$this->title()} berhasil disimpan."]);
    }

    /**
     * Isi Otomatis: every working day gets ONE petugas among the Harmes /
     * Harlist scheduled to work that day in the unit's Jadwal Shift (one per
     * shift code worked), rotating so the duty is spread evenly. Without any
     * Jadwal Shift entry, the petugas take turns over the working days (not
     * weekends / holidays). Rencana is rebuilt; realisasi is kept.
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
        $staff = $this->fieldStaff->forUnit($unit);

        if ($staff->isEmpty()) {
            return back()->with('toast', ['type' => 'warning', 'message' => "Belum ada Harmes / Harlist aktif di unit {$unit->name}."]);
        }

        /** @var array<int, array<string, list<int>>> $onDuty day → shift code → employee ids */
        $onDuty = [];

        WorkScheduleEntry::query()
            ->with('attendanceCode')
            ->whereIn('employee_id', $staff->pluck('id'))
            ->whereHas('schedule', fn ($q) => $q->where('unit_id', $unit->id)->where('year', $year)->where('month', $month))
            ->get()
            ->each(function (WorkScheduleEntry $entry) use (&$onDuty): void {
                if ($entry->attendanceCode === null || ! $entry->attendanceCode->hitung_hadir) {
                    return;
                }

                $onDuty[(int) $entry->work_date->day][strtoupper((string) $entry->attendanceCode->code)][] = (int) $entry->employee_id;
            });

        $fromShift = $onDuty !== [];

        if (! $fromShift) {
            foreach ($this->days($year, $month) as $day) {
                if (! $day['is_red']) {
                    $onDuty[$day['day']]['*'] = $staff->pluck('id')->all();
                }
            }
        }

        ksort($onDuty);
        $order = $staff->pluck('id')->values()->flip()->all();
        $assigned = array_fill_keys($staff->pluck('id')->all(), 0);
        /** @var array<int, array<string, string>> $rencana employee → day → '1' */
        $rencana = [];

        foreach ($onDuty as $day => $codes) {
            ksort($codes);

            foreach ($codes as $employeeIds) {
                $candidates = array_values(array_unique($employeeIds));
                // Fewest duties so far first, then the page order.
                usort($candidates, fn (int $a, int $b): int => ($assigned[$a] <=> $assigned[$b]) ?: ($order[$a] <=> $order[$b]));
                $assigned[$candidates[0]]++;
                $rencana[$candidates[0]][(string) $day] = '1';
            }
        }

        $before = $this->notifier->todayScheduleRecipientKeys($this->scheduleKey(), $unit->id, $month, $year);
        $saved = $this->records($unit, $year, $month);

        DB::transaction(function () use ($staff, $rencana, $saved, $unit, $year, $month, $user): void {
            foreach ($staff as $employee) {
                $plan = $rencana[$employee->id] ?? [];
                $existing = $saved->get($employee->id);

                if ($plan === [] && $existing === null) {
                    continue;
                }

                $this->modelClass()::query()->updateOrCreate(
                    ['unit_id' => $unit->id, 'employee_id' => $employee->id, 'year' => $year, 'month' => $month],
                    ['rencana' => $plan, 'realisasi' => $existing?->realisasi ?? [], 'input_by' => $user->id],
                );
            }
        });

        $this->notifier->scheduleUpdated($unit, $this->scheduleKey(), $month, $year, $user, $before);
        $this->activityLogger->log(ActivityEvent::Updated, "Isi otomatis {$this->title()} {$unit->name} {$month}/{$year}", $unit, unit: $unit->id);

        return back()->with('toast', [
            'type' => 'success',
            'message' => $fromShift
                ? "{$this->title()} berhasil diisi otomatis sesuai Jadwal Shift Harmes / Harlist."
                : "Jadwal Shift Harmes / Harlist belum diisi — {$this->title()} diisi bergiliran pada hari kerja.",
        ]);
    }

    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::HarInputView) || $user->hasPermissionTo(PermissionName::HarLaporanView), 403);

        $unit = Unit::query()->with('serviceUnit')->findOrFail((int) $request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);

        [$month, $year] = $this->period($request);
        $days = $this->days($year, $month);
        $targetWorkingDays = collect($days)->where('is_red', false)->count();
        $rows = $this->rows($unit, $year, $month);
        $totalRencana = array_sum(array_map(fn (array $r): int => count($r['rencana']), $rows));
        $totalRealisasi = array_sum(array_map(fn (array $r): int => count($r['realisasi']), $rows));

        $logoLeftPath = public_path('logo/sidebar-logo.png');
        $logoRightPath = public_path('logo/mkp.jpg');

        $pdf = Pdf::loadView('har.jadwal.patrol-check-pdf', [
            'title' => $this->title(),
            'dayLabel' => $this->dayLabel(),
            'unit' => $unit,
            'month' => $month,
            'year' => $year,
            'monthName' => mb_strtoupper(Carbon::create($year, $month, 1)->locale('id')->translatedFormat('F')),
            'days' => $days,
            'rows' => $rows,
            'targetWorkingDays' => $targetWorkingDays,
            'totalRencana' => $totalRencana,
            'totalRealisasi' => $totalRealisasi,
            'performance' => $targetWorkingDays > 0 ? round(($totalRealisasi / $targetWorkingDays) * 100) : 0,
            'logoLeft' => file_exists($logoLeftPath) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoLeftPath)) : null,
            'logoRight' => file_exists($logoRightPath) ? 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($logoRightPath)) : null,
        ])->setPaper('a4', 'landscape');

        return $pdf->download("{$this->filePrefix()}_".str_replace(' ', '_', $unit->name)."_{$month}_{$year}.pdf");
    }

    /**
     * The sheet rows: every Harmes / Harlist of the unit with the saved plan,
     * the typed realisasi and the days taken from the input. Also read by the
     * Laporan Pemeliharaan (HarReportBuilder), so both show the same people.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(Unit $unit, int $year, int $month): array
    {
        $saved = $this->records($unit, $year, $month);
        $staff = $this->fieldStaff->forUnit($unit)->values();
        $inputDays = $this->inputDays($unit, $year, $month, $staff->map(fn (Employee $e): array => [
            'employee_id' => $e->id,
            'record' => $saved->get($e->id),
        ])->all());

        return $staff->map(function (Employee $employee, int $index) use ($saved, $inputDays): array {
            $record = $saved->get($employee->id);
            $manual = (array) ($record?->realisasi ?? []);
            $fromInput = $inputDays[$index] ?? [];

            return [
                'employee_id' => $employee->id,
                'name' => $employee->name,
                'nip' => $employee->nip,
                'position' => $employee->position,
                'regu' => $employee->regu,
                'rencana' => (array) ($record?->rencana ?? []),
                'realisasi_manual' => $manual,
                'realisasi_input' => $fromInput,
                'realisasi' => JadwalRealisasiSync::mergeDayMap($manual, $fromInput, 1),
            ];
        })->all();
    }

    /**
     * @return Collection<int, Model>
     */
    protected function records(Unit $unit, int $year, int $month): Collection
    {
        return $this->modelClass()::query()
            ->where('unit_id', $unit->id)
            ->where('year', $year)
            ->where('month', $month)
            ->get()
            ->keyBy('employee_id');
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function period(Request $request): array
    {
        $now = Carbon::now();

        return [max(1, min(12, (int) ($request->integer('month') ?: $now->month))), (int) ($request->integer('year') ?: $now->year)];
    }

    /**
     * @return list<array{day: int, dow: string, is_weekend: bool, is_holiday: bool, is_red: bool, holiday: string|null}>
     */
    private function days(int $year, int $month): array
    {
        $holidays = Holiday::query()->whereYear('date', $year)->whereMonth('date', $month)->get(['date', 'description']);

        return collect(range(1, (int) Carbon::create($year, $month, 1)->daysInMonth))->map(function (int $day) use ($year, $month, $holidays): array {
            $date = Carbon::create($year, $month, $day);
            $holiday = $holidays->first(fn ($h): bool => Carbon::parse($h->date)->day === $day);
            $isWeekend = $date->isSaturday() || $date->isSunday();

            return [
                'day' => $day,
                'dow' => $date->locale('id')->isoFormat('dd'),
                'is_weekend' => $isWeekend,
                'is_holiday' => $holiday !== null,
                'is_red' => $isWeekend || $holiday !== null,
                'holiday' => $holiday?->description,
            ];
        })->all();
    }

    /**
     * The ticked days of a map (empty values dropped).
     *
     * @param  array<string, mixed>  $map
     * @return array<string, mixed>
     */
    private static function marks(array $map): array
    {
        return collect($map)->filter(fn ($v): bool => $v !== null && trim((string) $v) !== '')->all();
    }
}
