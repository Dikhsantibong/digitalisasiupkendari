<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\OperasiPatrolCheckJadwal;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Notifications\EventNotifier;
use App\Services\Operasi\PatrolCheckJadwalSync;
use App\Services\Operasi\ShiftScheduleLookup;
use App\Services\Operator\AttendanceRoster;
use App\Support\JadwalPdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Jadwal Patrol Check (OPERASI), user 2026-12-02: one patrol check per shift.
 * Rows are the regu A–D; each planned day holds the shift the regu works that
 * day (P / S / M), filled automatically from the unit's Jadwal Shift. The
 * realisasi follows the Patrol Check Mesin input ({@see PatrolCheckJadwalSync})
 * plus any day ticked by hand, and the regu's operators get the daily reminder
 * through the schedule catalog (`operasi:patrol-check`).
 */
class JadwalPatrolCheckController extends Controller
{
    public const TABLE_KEY = 'operasi:patrol-check';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly EventNotifier $notifier,
        private readonly ShiftScheduleLookup $shiftLookup,
        private readonly PatrolCheckJadwalSync $sync,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        $units = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = $units->firstWhere('id', (int) $request->integer('unit_id')) ?? $units->first();
        [$month, $year] = $this->period($request);

        return Inertia::render('operasi/jadwal/patrol-check/index', [
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            'options' => [
                'units' => $units->all(),
                'years' => range(Carbon::now()->year - 3, Carbon::now()->year + 1),
                'shift_labels' => OperasiPatrolCheckJadwal::SHIFT_LABELS,
            ],
            'days_in_month' => (int) Carbon::create($year, $month, 1)->daysInMonth,
            'rows' => $this->rows($unit, $month, $year),
            'can_write' => $user->hasPermissionTo(PermissionName::OperasiInputWrite),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperasiInputWrite), 403);
        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'rows' => ['array', 'max:4'],
            'rows.*.regu' => ['required', 'string', Rule::in(AttendanceRoster::REGU), 'distinct'],
            'rows.*.rencana' => ['nullable', 'array'],
            'rows.*.rencana.*' => ['nullable', 'string', Rule::in(array_keys(OperasiPatrolCheckJadwal::SHIFT_LABELS))],
            'rows.*.realisasi' => ['nullable', 'array'],
            'rows.*.realisasi.*' => ['integer', 'between:1,31'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;
        $before = $this->notifier->todayScheduleRecipientKeys(self::TABLE_KEY, $unit->id, $month, $year);

        DB::transaction(function () use ($validated, $unit, $month, $year, $daysInMonth, $user): void {
            foreach ($validated['rows'] ?? [] as $row) {
                $this->saveRow(
                    $unit,
                    $year,
                    $month,
                    (string) $row['regu'],
                    self::cleanRencana($row['rencana'] ?? [], $daysInMonth),
                    self::cleanDays($row['realisasi'] ?? [], $daysInMonth),
                    $user,
                );
            }
        });

        $this->notifier->scheduleUpdated($unit, self::TABLE_KEY, $month, $year, $user, $before);
        $this->activityLogger->log(ActivityEvent::Updated, "Menyimpan Jadwal Patrol Check Operasi {$unit->name} {$month}/{$year}", $unit, unit: $unit->id);

        return back()->with('toast', ['type' => 'success', 'message' => 'Jadwal Patrol Check berhasil disimpan.']);
    }

    /**
     * Fills `rencana` of every regu from the unit's Jadwal Shift (the shift the
     * regu works each day; OFF days stay empty). Hand-ticked realisasi is kept.
     */
    public function autoFill(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperasiInputWrite), 403);
        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $shifts = $this->shiftLookup->shiftCodesByRegu($unit->id, $year, $month);

        if (! $shifts['has_schedule'] || $shifts['by_regu'] === []) {
            return back()->with('toast', [
                'type' => 'warning',
                'message' => "Jadwal Shift unit {$unit->name} untuk periode {$month}/{$year} belum diisi.",
            ]);
        }

        $before = $this->notifier->todayScheduleRecipientKeys(self::TABLE_KEY, $unit->id, $month, $year);
        $saved = $this->savedRows($unit->id, $month, $year);

        DB::transaction(function () use ($shifts, $saved, $unit, $year, $month, $user): void {
            foreach (AttendanceRoster::REGU as $regu) {
                $this->saveRow(
                    $unit,
                    $year,
                    $month,
                    $regu,
                    $shifts['by_regu'][$regu] ?? [],
                    array_map('intval', (array) ($saved->get($regu)?->realisasi ?? [])),
                    $user,
                );
            }
        });

        $this->notifier->scheduleUpdated($unit, self::TABLE_KEY, $month, $year, $user, $before);
        $this->activityLogger->log(ActivityEvent::Updated, "Isi otomatis Jadwal Patrol Check Operasi {$unit->name} {$month}/{$year}", $unit, unit: $unit->id);

        return back()->with('toast', ['type' => 'success', 'message' => 'Jadwal Patrol Check berhasil diisi otomatis sesuai Jadwal Shift.']);
    }

    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        $unit = Unit::query()->with('serviceUnit')->findOrFail((int) $request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);
        [$month, $year] = $this->period($request);

        [$view, $data] = $this->pdfView($unit, $month, $year);

        return Pdf::loadView($view, $data)->setPaper('a4', 'landscape')
            ->download('Jadwal_Patrol_Check_Operasi_'.str_replace(' ', '_', $unit->name)."_{$month}_{$year}.pdf");
    }

    /**
     * The PDF view and its data for one unit & period.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdfView(Unit $unit, int $month, int $year): array
    {
        return ['operasi.jadwal.patrol-check-pdf', [
            'unit' => $unit,
            'month' => $month,
            'year' => $year,
            'monthName' => JadwalPdf::monthName($month),
            'daysInMonth' => (int) Carbon::create($year, $month, 1)->daysInMonth,
            'rows' => $this->rows($unit, $month, $year),
            ...JadwalPdf::logos(),
        ]];
    }

    /**
     * The four regu rows with their plan, synced + hand-ticked realisasi and kinerja.
     *
     * @return list<array{regu: string, pelaksana: string, rencana: array<string, string>, realisasi_manual: list<int>, realisasi_input: list<int>, realisasi: list<int>, rencana_count: int, realisasi_count: int, performance: int}>
     */
    private function rows(Unit $unit, int $month, int $year): array
    {
        $saved = $this->savedRows($unit->id, $month, $year);
        $rencanaByRegu = [];

        foreach (AttendanceRoster::REGU as $regu) {
            $rencanaByRegu[$regu] = (array) ($saved->get($regu)?->rencana ?? []);
        }

        $synced = $this->sync->realisasiByRegu($unit->id, $year, $month, $rencanaByRegu);
        $leaders = Employee::query()
            ->where('unit_id', $unit->id)
            ->where('is_active', true)
            ->where('is_shift_leader', true)
            ->whereIn('regu', AttendanceRoster::REGU)
            ->pluck('name', 'regu');

        return array_map(function (string $regu) use ($saved, $rencanaByRegu, $synced, $leaders): array {
            $row = $saved->get($regu);
            $rencana = $rencanaByRegu[$regu];
            $manual = array_values(array_map('intval', (array) ($row?->realisasi ?? [])));
            $fromInput = $synced[$regu] ?? [];
            $realisasi = $row !== null ? PatrolCheckJadwalSync::mergedRealisasi($row, $fromInput) : $fromInput;
            $planned = count($rencana);
            $doneOnPlan = count(array_filter($realisasi, fn (int $day): bool => isset($rencana[(string) $day])));

            return [
                'regu' => $regu,
                'pelaksana' => "Regu {$regu}".(isset($leaders[$regu]) ? " ({$leaders[$regu]})" : ''),
                'rencana' => $rencana,
                'realisasi_manual' => $manual,
                'realisasi_input' => $fromInput,
                'realisasi' => $realisasi,
                'rencana_count' => $planned,
                'realisasi_count' => count($realisasi),
                'performance' => $planned > 0 ? (int) round(min(100, $doneOnPlan / $planned * 100)) : 0,
            ];
        }, AttendanceRoster::REGU);
    }

    /**
     * @return Collection<string, OperasiPatrolCheckJadwal>
     */
    private function savedRows(int $unitId, int $month, int $year)
    {
        return OperasiPatrolCheckJadwal::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->get()
            ->keyBy('regu');
    }

    /**
     * @param  array<string, string>  $rencana
     * @param  list<int>  $realisasi
     */
    private function saveRow(Unit $unit, int $year, int $month, string $regu, array $rencana, array $realisasi, User $user): void
    {
        OperasiPatrolCheckJadwal::query()->updateOrCreate(
            ['unit_id' => $unit->id, 'year' => $year, 'month' => $month, 'regu' => $regu],
            [
                'rencana' => $rencana,
                'realisasi' => $realisasi,
                'sort_order' => (int) array_search($regu, AttendanceRoster::REGU, true),
                'input_by' => $user->id,
            ],
        );
    }

    /**
     * @return array<string, string> day → P/S/M, only valid days
     */
    private static function cleanRencana(mixed $rencana, int $daysInMonth): array
    {
        $clean = [];

        foreach ((array) $rencana as $day => $code) {
            $code = strtoupper(trim((string) $code));
            if ((int) $day >= 1 && (int) $day <= $daysInMonth && isset(OperasiPatrolCheckJadwal::SHIFT_LABELS[$code])) {
                $clean[(string) (int) $day] = $code;
            }
        }

        ksort($clean, SORT_NUMERIC);

        return $clean;
    }

    /**
     * @return list<int>
     */
    private static function cleanDays(mixed $days, int $daysInMonth): array
    {
        $clean = collect((array) $days)->map(fn ($d): int => (int) $d)
            ->filter(fn (int $d): bool => $d >= 1 && $d <= $daysInMonth)
            ->unique()->sort()->values()->all();

        return $clean;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function period(Request $request): array
    {
        $now = Carbon::now();

        return [
            max(1, min(12, (int) ($request->integer('month') ?: $now->month))),
            (int) ($request->integer('year') ?: $now->year),
        ];
    }

    private function canView(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::OperasiInputView)
            || $user->hasPermissionTo(PermissionName::OperasiLaporanView);
    }
}
