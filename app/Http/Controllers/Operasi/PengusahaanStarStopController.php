<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operasi\StarStopStoreRequest;
use App\Models\EngineStatusLog;
use App\Models\Machine;
use App\Models\UnitStatusCode;
use App\Services\ActivityLogger;
use App\Services\Operasi\OperasiCalculator;
use App\Services\Reports\UlReportScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Akses 2 — Operasi (TL & Staf Operasi; operators through their
 * operasi.lapangan.* page permission). Page: pengusahaan/operasi/star-stop/index.
 *
 * The Star-Stop log (modul OPERASI, menu Input): the single source of machine
 * hours. Users record start/stop entries per machine; operating, maintenance,
 * disturbance and standby hours are derived by {@see OperasiCalculator}.
 */
class PengusahaanStarStopController extends Controller
{
    use AuthorizesFieldInput;
    use ResolvesOperasiUl;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly OperasiCalculator $calculator,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::OperasiPengusahaanView, PermissionName::OperasiLapanganStarStop), 403);

        [$induk, $units, , $ulUnitIds] = $this->resolveOperasiUl($request, $user);

        $machines = UlReportScope::run($induk, fn () => Machine::query()
            ->where('unit_id', $induk->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']));

        $engine = $machines->firstWhere('id', (int) $request->integer('engine_id')) ?? $machines->first();

        $now = Carbon::now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $year = (int) ($request->integer('year') ?: $now->year);

        $logs = $engine === null ? collect() : EngineStatusLog::query()
            ->where('engine_id', $engine->id)
            ->whereYear('report_date', $year)
            ->whereMonth('report_date', $month)
            ->with('statusCode:id,code,label,category')
            ->orderBy('start_datetime')
            ->get();

        return Inertia::render('pengusahaan/operasi/star-stop/index', [
            'filters' => [
                'unit_id' => $induk->id,
                'engine_id' => $engine?->id,
                'month' => $month,
                'year' => $year,
            ],
            'logs' => $logs->map(fn (EngineStatusLog $log): array => [
                'id' => $log->id,
                'report_date' => $log->report_date->toDateString(),
                'status_code' => $log->statusCode?->code,
                'status_label' => $log->statusCode?->label,
                'category' => $log->statusCode?->category?->value,
                'operator_name' => $log->operator_name,
                'dispatcher_name' => $log->dispatcher_name,
                'start_datetime' => $log->start_datetime?->format('Y-m-d H:i'),
                'stop_datetime' => $log->stop_datetime?->format('Y-m-d H:i'),
                'duration_minutes' => $log->duration_minutes,
                'keterangan' => $log->keterangan,
            ])->all(),
            'hours' => $engine === null ? null : $this->calculator->hoursSummary($engine, $month, $year),
            'engine' => $engine === null ? null : ['id' => $engine->id, 'name' => $engine->name],
            'options' => [
                'units' => $units->all(),
                'machines' => $machines->all(),
                'status_codes' => UnitStatusCode::query()
                    ->where(function ($query) use ($ulUnitIds): void {
                        $query->whereNull('unit_id')->orWhereIn('unit_id', $ulUnitIds);
                    })
                    ->where('is_active', true)
                    ->orderBy('code')
                    ->get(['id', 'code', 'label', 'category'])
                    ->all(),
                'years' => range($year - 2, $year + 1),
            ],
            'can_write' => $this->allowsFieldInput($user, PermissionName::OperasiPengusahaanWrite, PermissionName::OperasiLapanganStarStop),
        ]);
    }

    public function store(StarStopStoreRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::OperasiPengusahaanWrite, PermissionName::OperasiLapanganStarStop), 403);

        [$induk, , , $ulUnitIds] = $this->resolveOperasiUl($request, $user, requireParam: true);

        $engine = Machine::query()
            ->whereIn('unit_id', $ulUnitIds)
            ->findOrFail($request->integer('engine_id'));

        $statusCode = UnitStatusCode::query()
            ->where(function ($query) use ($ulUnitIds): void {
                $query->whereNull('unit_id')->orWhereIn('unit_id', $ulUnitIds);
            })
            ->findOrFail($request->integer('status_code_id'));

        $start = $request->date('start_datetime');
        $stop = $request->date('stop_datetime');

        EngineStatusLog::query()->create([
            'unit_id' => $engine->unit_id,
            'engine_id' => $engine->id,
            'report_date' => $request->date('report_date')->toDateString(),
            'status_code_id' => $statusCode->id,
            'operator_name' => $request->string('operator_name')->value() ?: null,
            'dispatcher_name' => $request->string('dispatcher_name')->value() ?: null,
            'start_datetime' => $start,
            'stop_datetime' => $stop,
            'duration_minutes' => (int) round($start->diffInMinutes($stop)),
            'keterangan' => $request->string('keterangan')->value() ?: null,
            'input_by' => $user->id,
        ]);

        $this->activityLogger->log(
            ActivityEvent::Created,
            "Menambah entri Star-Stop {$engine->name} ({$statusCode->code})",
            $engine,
            unit: $engine->unit_id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Entri Star-Stop ditambahkan.']);

        return back();
    }

    public function destroy(Request $request, EngineStatusLog $engineStatusLog): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::OperasiPengusahaanWrite, PermissionName::OperasiLapanganStarStop), 403);
        abort_unless($this->canAccessOperasiUlUnit($user, (int) $engineStatusLog->unit_id), 403);

        $engineStatusLog->delete();

        $this->activityLogger->log(
            ActivityEvent::Deleted,
            'Menghapus entri Star-Stop',
            unit: $engineStatusLog->unit_id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Entri Star-Stop dihapus.']);

        return back();
    }
}
