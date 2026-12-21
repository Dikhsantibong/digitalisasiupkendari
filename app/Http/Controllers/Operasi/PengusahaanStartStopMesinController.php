<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Models\Machine;
use App\Models\OperatorStartStop;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Operator\StartStopSheet;
use App\Support\Indonesian;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Start Stop Mesin in Akses 2 — Input Operasi (user, 2026-12-22): the same
 * runs the operators fill in Start Stop Engine (operator_start_stops), shown
 * and edited per UL / lingkup TL — the machines of every unit of it. Saving
 * goes through {@see StartStopSheet}, like the Operator page.
 */
class PengusahaanStartStopMesinController extends Controller
{
    use AuthorizesFieldInput;
    use RendersReportPdf;
    use ResolvesOperasiUl;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly StartStopSheet $sheet,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, $units, $ulLabel, $ulUnitIds] = $this->resolveOperasiUl($request, $user);
        [$month, $year] = $this->period($request);

        return Inertia::render('pengusahaan/operasi/start-stop-mesin/index', [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'units' => $units->map(fn (array $unit): array => ['id' => $unit['id'], 'name' => $unit['name']])->values(),
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'period_label' => Indonesian::monthName($month).' '.$year,
            'days_in_month' => Carbon::create($year, $month, 1)->daysInMonth,
            'machines' => $this->machines($ulUnitIds),
            'rows' => $this->sheet->rows($ulUnitIds, $month, $year),
            'penyebab' => OperatorStartStop::PENYEBAB,
            'today' => Carbon::now('Asia/Makassar')->toDateString(),
            'can_write' => $this->canWrite($user),
        ]);
    }

    /**
     * The month's runs printed (and, with ?layout=1, its Excel).
     */
    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, , $ulLabel, $ulUnitIds] = $this->resolveOperasiUl($request, $user, requireParam: true);
        [$month, $year] = $this->period($request);
        $machines = collect($this->machines($ulUnitIds, activeOnly: false))->pluck('name', 'id');

        $rows = collect($this->sheet->rows($ulUnitIds, $month, $year))->map(fn (array $row): array => [
            ...$row,
            'tanggal_label' => Indonesian::longDate(Carbon::parse($row['tanggal'])),
            'mesin' => $machines->get($row['engine_id'], ''),
            'jam_operasi' => self::runHours($row['start_time'], $row['stop_time']),
        ])->all();

        return $this->streamReportPdf(
            $request,
            'operasi.start-stop-mesin.pdf',
            [
                'unit' => $this->displayUnitForPdf($induk, $ulLabel),
                'period_label' => Indonesian::monthName($month).' '.$year,
                'rows' => $rows,
                'penyebab' => OperatorStartStop::PENYEBAB,
                'total_jam' => round(collect($rows)->sum(fn (array $row): float => $row['jam_operasi'] ?? 0), 2),
                'gangguan' => collect($rows)->where('penyebab_stop', 'gangguan')->count(),
            ],
            sprintf('Start_Stop_Mesin_%s_%02d_%d.pdf', str_replace(' ', '_', $ulLabel), $month, $year),
            'landscape',
        );
    }

    /**
     * Hours from start to stop ("HH:MM"), as the page counts them: a stop at
     * or before the start is the next day; either time missing → null.
     */
    public static function runHours(string $start, string $stop): ?float
    {
        if (preg_match('/^\d{2}:\d{2}/', $start) !== 1 || preg_match('/^\d{2}:\d{2}/', $stop) !== 1) {
            return null;
        }

        $minutes = ((int) substr($stop, 0, 2) * 60 + (int) substr($stop, 3, 2)) - ((int) substr($start, 0, 2) * 60 + (int) substr($start, 3, 2));
        if ($minutes <= 0) {
            $minutes += 24 * 60;
        }

        return round($minutes / 60, 2);
    }

    public function sync(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canWrite($user), 403);

        $request->validate([
            'unit_id' => ['required', 'integer'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2020,2100'],
            'rows' => ['present', 'array', 'max:1000'],
            'deleted_ids' => ['nullable', 'array'],
            'deleted_ids.*' => ['integer'],
        ]);
        [$induk, , $ulLabel, $ulUnitIds] = $this->resolveOperasiUl($request, $user, requireParam: true);
        $month = $request->integer('month');
        $year = $request->integer('year');
        $machineUnits = Machine::query()->whereIn('unit_id', $ulUnitIds)->pluck('unit_id', 'id')->map(fn ($unitId): int => (int) $unitId)->all();

        $counts = $this->sheet->sync($user, $machineUnits, $ulUnitIds, $month, $year, (array) $request->input('rows', []), (array) $request->input('deleted_ids', []));

        $this->activityLogger->log(ActivityEvent::Updated, "Menyimpan Start Stop Mesin {$ulLabel} {$month}/{$year}: {$counts['created']} baru, {$counts['updated']} diubah, {$counts['deleted']} dihapus", $induk, unit: $induk->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Start Stop Mesin tersimpan ({$counts['created']} baru, {$counts['updated']} diubah, {$counts['deleted']} dihapus)."]);

        return redirect()->route('operasi.pengusahaan.start-stop-mesin.index', ['unit_id' => $induk->id, 'month' => $month, 'year' => $year]);
    }

    /**
     * The active machines of the UL; with several units the unit is named too,
     * since two units may each have a "MAN #1".
     *
     * @param  list<int>  $unitIds
     * @return list<array{id: int, name: string}>
     */
    private function machines(array $unitIds, bool $activeOnly = true): array
    {
        $machines = Machine::query()->with('unit:id,name')->whereIn('unit_id', $unitIds)
            ->when($activeOnly, fn ($query) => $query->where('is_active', true))
            ->orderBy('unit_id')->orderBy('name')->get();
        $severalUnits = $machines->pluck('unit_id')->unique()->count() > 1;

        return $machines->map(fn (Machine $machine): array => [
            'id' => $machine->id,
            'name' => $severalUnits ? "{$machine->unit?->name} · {$machine->name}" : $machine->name,
        ])->all();
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function period(Request $request): array
    {
        $now = Carbon::now('Asia/Makassar');

        return [
            max(1, min(12, (int) ($request->integer('month') ?: $now->month))),
            max(2020, min(2100, (int) ($request->integer('year') ?: $now->year))),
        ];
    }

    private function canView(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::OperasiPengusahaanView)
            || $user->hasPermissionTo(PermissionName::OperasiLaporanView);
    }

    private function canWrite(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::OperasiPengusahaanWrite);
    }
}
