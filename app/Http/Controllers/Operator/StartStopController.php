<?php

namespace App\Http\Controllers\Operator;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Controller;
use App\Models\Machine;
use App\Models\OperatorStartStop;
use App\Models\Unit;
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
 * Start Stop Engine (modul Operator): the runs of each machine of a month —
 * start, CBG on, CBG off and stop per tanggal, several a day — filled like a
 * spreadsheet and saved at once. Stops caused by a gangguan are the Jumlah
 * Kali Gangguan of Operasi.
 *
 * Uses the logsheet permissions: operators & Project Leader write, TL /
 * Manager read.
 */
class StartStopController extends Controller
{
    use RendersReportPdf;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly StartStopSheet $sheet,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperatorLogsheetView), 403);

        $units = Unit::query()->visibleTo($user)->orderBy('name')->get(['id', 'name']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');
        $unit = $units->firstWhere('id', (int) $request->integer('unit_id')) ?? $units->first();
        [$month, $year] = $this->period($request);

        $rows = $this->sheet->rows([$unit->id], $month, $year);

        return Inertia::render('operator/start-stop/index', [
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'units' => $units,
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            'period_label' => Indonesian::monthName($month).' '.$year,
            'days_in_month' => Carbon::create($year, $month, 1)->daysInMonth,
            'machines' => Machine::query()->where('unit_id', $unit->id)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'rows' => $rows,
            'penyebab' => OperatorStartStop::PENYEBAB,
            'today' => Carbon::now('Asia/Makassar')->toDateString(),
            'can_write' => $user->hasPermissionTo(PermissionName::OperatorLogsheetWrite),
        ]);
    }

    /**
     * The month's runs printed (and, with ?layout=1, its Excel): the sheet of
     * Akses 2 Start Stop Mesin for this one unit.
     */
    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperatorLogsheetView), 403);

        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);
        [$month, $year] = $this->period($request);
        $machineNames = Machine::query()->where('unit_id', $unit->id)->pluck('name', 'id')->all();

        return $this->streamReportPdf(
            $request,
            'operasi.start-stop-mesin.pdf',
            ['unit' => $unit, 'judul' => 'Start Stop Engine', ...$this->sheet->printData([$unit->id], $machineNames, $month, $year)],
            sprintf('Start_Stop_Engine_%s_%02d_%d.pdf', str_replace(' ', '_', $unit->name), $month, $year),
            'landscape',
        );
    }

    /**
     * The month's sheet saved at once ({@see StartStopSheet::sync()}).
     */
    public function sync(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperatorLogsheetWrite), 403);

        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);

        $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2020,2100'],
            'rows' => ['present', 'array', 'max:1000'],
            'deleted_ids' => ['nullable', 'array'],
            'deleted_ids.*' => ['integer'],
        ]);
        $month = $request->integer('month');
        $year = $request->integer('year');
        $machineUnits = Machine::query()->where('unit_id', $unit->id)->pluck('unit_id', 'id')->map(fn ($unitId): int => (int) $unitId)->all();

        $counts = $this->sheet->sync($user, $machineUnits, [$unit->id], $month, $year, (array) $request->input('rows', []), (array) $request->input('deleted_ids', []));

        $this->activityLogger->log(ActivityEvent::Updated, "Menyimpan Start Stop Engine {$unit->name} {$month}/{$year}: {$counts['created']} baru, {$counts['updated']} diubah, {$counts['deleted']} dihapus", $unit, unit: $unit->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Start Stop Engine tersimpan ({$counts['created']} baru, {$counts['updated']} diubah, {$counts['deleted']} dihapus)."]);

        return redirect()->route('operator.start-stop.index', ['unit_id' => $unit->id, 'month' => $month, 'year' => $year]);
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
}
