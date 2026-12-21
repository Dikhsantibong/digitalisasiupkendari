<?php

namespace App\Http\Controllers\Monitoring;

use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Controller;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Dashboard\SuperAdminOversight;
use App\Services\Monitoring\InputCatalog;
use App\Services\Monitoring\InputCompleteness;
use App\Services\Monitoring\LogsheetMonitoring;
use App\Services\Monitoring\ModuleAccess;
use App\Services\Monitoring\OperationalMonitoring;
use App\Services\Monitoring\ReportMonitoring;
use App\Services\Operator\PresenceRecorder;
use App\Support\Indonesian;
use App\Support\JadwalPdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menu Monitoring (Super Admin, Project Leader, Koordinator & TL bidang, or
 * any role holding `monitoring.view`): operational monitoring (kehadiran/sakit/
 * tukar shift, patrol check, FLM, abnormal), Kelengkapan Input and Verifikasi
 * Laporan across the units & modules the user can access. Read-only.
 */
class MonitoringController extends Controller
{
    use RendersReportPdf;

    public function __construct(
        private readonly InputCompleteness $completeness,
        private readonly ReportMonitoring $reports,
        private readonly ModuleAccess $access,
        private readonly OperationalMonitoring $operational,
        private readonly LogsheetMonitoring $logsheets,
        private readonly SuperAdminOversight $oversight,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        [$units, $filters, $options] = $this->scope($request);
        $caps = $this->access->capabilities($user);
        $input = $this->completeness->build($units, $filters['month'], $filters['year'], groups: $this->access->groups($user));
        $laporan = $this->reports->build($units, $filters['month'], $filters['year'], modules: $this->access->reportModules($user));

        return Inertia::render('monitoring/index', [
            'filters' => $filters,
            'options' => $options,
            'capabilities' => $caps,
            'period_label' => Indonesian::monthName($filters['month']).' '.$filters['year'],
            'operational' => $this->operational->overview($units, $filters['month'], $filters['year'], $user),
            'input' => [
                'state' => $input['state'],
                'percent' => $input['percent'],
                'groups' => $this->groupList($input['groups']),
                'lowest_units' => collect($input['units'])->filter(fn (array $u): bool => $u['percent'] !== null)->sortBy('percent')->take(5)
                    ->map(fn (array $u): array => ['id' => $u['id'], 'name' => $u['name'], 'percent' => $u['percent']])->values()->all(),
                'empty_inputs' => $this->emptyInputs($input),
            ],
            'laporan' => [
                'counts' => $laporan['counts'],
                'stuck' => array_slice($laporan['stuck'], 0, 5),
                'stuck_total' => count($laporan['stuck']),
                'open_rejections' => count(array_filter($laporan['rejections'], fn (array $r): bool => ! $r['resolved'])),
                'missing_signers' => $laporan['missing_signers'],
                'total' => count($laporan['matrix']) * count($laporan['modules']),
            ],
        ]);
    }

    /**
     * Monitoring Kepatuhan & Pengawasan: regu shift, logsheet kosong/tanpa status,
     * tugas terjadwal yang terlewat, koordinator belum menjadwalkan, dan mutasi tertunda.
     */
    public function kepatuhan(Request $request): Response
    {
        return Inertia::render('monitoring/kepatuhan', $this->kepatuhanData($request));
    }

    /**
     * PDF of Kepatuhan & Pengawasan with the page's filters (user, 2026-12-21):
     * who did not comply, then every finding. Its Excel is this page laid out
     * on a sheet (`?layout=1`, App\Http\Middleware\ExportPdfLayout).
     */
    public function kepatuhanPdf(Request $request): HttpResponse
    {
        $data = $this->kepatuhanData($request);
        $unitName = collect($data['options']['units'])->firstWhere('id', $data['filters']['unit_id'])['name'] ?? 'Semua Unit';

        return $this->streamReportPdf($request, 'monitoring.kepatuhan-pdf', [
            ...$data,
            'unit_label' => $unitName,
            'printed_at' => Carbon::now(PresenceRecorder::TIMEZONE)->format('d/m/Y H:i'),
            ...JadwalPdf::logos(),
        ], 'Kepatuhan_Pengawasan_'.str_replace(' ', '_', $data['period_label']).'.pdf', 'landscape');
    }

    /**
     * @return array{filters: array<string, mixed>, options: array<string, mixed>, capabilities: array<string, bool>, period_label: string, oversight: array<string, mixed>}
     */
    private function kepatuhanData(Request $request): array
    {
        $user = $request->user();
        [$units, $filters, $options] = $this->scope($request);
        $caps = $this->access->capabilities($user);
        abort_unless($caps['kepatuhan'], 403);

        $allowedModules = SuperAdminOversight::allowedModulesFor($user);
        $now = Carbon::now(PresenceRecorder::TIMEZONE);
        $isCurrentPeriod = $filters['month'] === $now->month && $filters['year'] === $now->year;
        $requestedRange = $request->string('range')->toString();
        $range = in_array($requestedRange, ['7d', 'month'], true)
            ? $requestedRange
            : (($filters['unit_id'] !== null || ! $isCurrentPeriod) ? 'month' : '7d');

        $oversight = $this->oversight->buildForPeriod(
            $units,
            $filters['month'],
            $filters['year'],
            $allowedModules,
            $range,
            maxItems: null,
            now: $now,
        );

        return [
            'filters' => [...$filters, 'range' => $range],
            'options' => $options,
            'capabilities' => $caps,
            'period_label' => Indonesian::monthName($filters['month']).' '.$filters['year'],
            'oversight' => $oversight,
        ];
    }

    public function kehadiran(Request $request): Response
    {
        $user = $request->user();
        [$units, $filters, $options] = $this->scope($request);
        $caps = $this->access->capabilities($user);
        abort_unless($caps['kehadiran'], 403);

        return Inertia::render('monitoring/kehadiran', [
            'filters' => $filters,
            'options' => $options,
            'capabilities' => $caps,
            'period_label' => Indonesian::monthName($filters['month']).' '.$filters['year'],
            ...$this->operational->attendance($units, $filters['month'], $filters['year']),
        ]);
    }

    /**
     * Monitoring Logsheet: 3D charts comparing current vs previous logsheets
     * (hourly, daily across months, and across machines).
     */
    public function logsheet(Request $request): Response
    {
        $user = $request->user();
        [$units, $filters, $options] = $this->scope($request);
        $caps = $this->access->capabilities($user);
        abort_unless($caps['logsheet'], 403);

        $engineId = $request->integer('engine_id') ?: ($request->integer('machine_id') ?: null);
        $lembar = trim($request->string('lembar')->toString()) ?: null;
        $parameterId = $request->integer('parameter_id') ?: null;
        $logDate = trim($request->string('log_date')->toString()) ?: null;
        $compareDate = trim($request->string('compare_date')->toString()) ?: null;

        return Inertia::render('monitoring/logsheet', [
            'filters' => $filters,
            'options' => $options,
            'capabilities' => $caps,
            // Koordinator / TL Pemeliharaan see the charts but not the Logsheet Operator pages.
            'can_open_logsheet' => $user->hasPermissionTo(PermissionName::OperatorLogsheetView),
            'period_label' => Indonesian::monthName($filters['month']).' '.$filters['year'],
            ...$this->logsheets->build(
                $units,
                $filters['month'],
                $filters['year'],
                $engineId,
                $lembar,
                $parameterId,
                $logDate,
                $compareDate,
            ),
        ]);
    }

    public function patrolCheck(Request $request): Response
    {
        $user = $request->user();
        [$units, $filters, $options] = $this->scope($request);
        $caps = $this->access->capabilities($user);
        abort_unless($caps['patrol_check'], 403);

        $areas = $user->isSuperAdmin() ? array_keys(ModuleAccess::AREAS) : $this->access->areas($user);

        return Inertia::render('monitoring/patrol-check', [
            'filters' => $filters,
            'options' => $options,
            'capabilities' => $caps,
            'period_label' => Indonesian::monthName($filters['month']).' '.$filters['year'],
            ...$this->operational->patrolCheck($units, $filters['month'], $filters['year'], $areas),
        ]);
    }

    public function flm(Request $request): Response
    {
        $user = $request->user();
        [$units, $filters, $options] = $this->scope($request);
        $caps = $this->access->capabilities($user);
        abort_unless($caps['flm'], 403);

        return Inertia::render('monitoring/flm', [
            'filters' => $filters,
            'options' => $options,
            'capabilities' => $caps,
            'period_label' => Indonesian::monthName($filters['month']).' '.$filters['year'],
            ...$this->operational->flm($units, $filters['month'], $filters['year'], $user),
        ]);
    }

    public function abnormal(Request $request): Response
    {
        $user = $request->user();
        [$units, $filters, $options] = $this->scope($request);
        $caps = $this->access->capabilities($user);
        abort_unless($caps['abnormal'], 403);

        $includeHarLh05 = $user->isSuperAdmin() || $this->access->hasArea($user, 'pemeliharaan');

        return Inertia::render('monitoring/abnormal', [
            'filters' => $filters,
            'options' => $options,
            'capabilities' => $caps,
            'period_label' => Indonesian::monthName($filters['month']).' '.$filters['year'],
            ...$this->operational->abnormal($units, $filters['month'], $filters['year'], $user, $includeHarLh05),
        ]);
    }

    public function input(Request $request): Response
    {
        $user = $request->user();
        [$units, $filters, $options] = $this->scope($request);
        $caps = $this->access->capabilities($user);
        $input = $this->completeness->build($units, $filters['month'], $filters['year'], groups: $this->access->groups($user));

        return Inertia::render('monitoring/input', [
            'filters' => $filters,
            'options' => $options,
            'capabilities' => $caps,
            'period_label' => Indonesian::monthName($filters['month']).' '.$filters['year'],
            'groups' => $this->groupList($input['groups']),
            'state' => $input['state'],
            'days_due' => $input['days_due'],
            'days_in_month' => $input['days_in_month'],
            'percent' => $input['percent'],
            'entries' => array_map(fn (array $e): array => [
                ...$e,
                'url' => route($e['route'], [...$e['params'], 'unit_id' => '__UNIT__', 'month' => $filters['month'], 'year' => $filters['year']], false),
            ], $input['entries']),
            'units' => $input['units'],
        ]);
    }

    public function laporan(Request $request): Response
    {
        $user = $request->user();
        [$units, $filters, $options] = $this->scope($request);
        $caps = $this->access->capabilities($user);

        return Inertia::render('monitoring/laporan', [
            'filters' => $filters,
            'options' => $options,
            'capabilities' => $caps,
            'period_label' => Indonesian::monthName($filters['month']).' '.$filters['year'],
            'stuck_after_days' => ReportMonitoring::STUCK_AFTER_DAYS,
            ...$this->reports->build($units, $filters['month'], $filters['year'], modules: $this->access->reportModules($user)),
        ]);
    }

    /**
     * The units (accessible, active, optionally one Unit Layanan or Unit) and period.
     *
     * @return array{0: Collection<int, Unit>, 1: array{month: int, year: int, service_unit_id: int|null, unit_id: int|null}, 2: array{service_units: list<array{id: int, name: string}>, units: list<array{id: int, name: string}>, years: list<int>}}
     */
    private function scope(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::MonitoringView), 403);

        $now = Carbon::now(PresenceRecorder::TIMEZONE);
        $month = (int) ($request->integer('month') ?: $now->month);
        $year = (int) ($request->integer('year') ?: $now->year);
        abort_unless($month >= 1 && $month <= 12 && $year >= 2000 && $year <= 2100, 404);

        $serviceUnitId = $request->integer('service_unit_id') ?: null;
        $unitId = $request->integer('unit_id') ?: null;

        $availableUnits = Unit::query()->visibleTo($user)->where('is_active', true)
            ->when($serviceUnitId !== null, fn ($q) => $q->where('service_unit_id', $serviceUnitId))
            ->orderBy('name')->get(['id', 'name', 'service_unit_id']);

        $units = $unitId !== null
            ? $availableUnits->where('id', $unitId)->values()
            : $availableUnits;

        if ($unitId !== null && $units->isEmpty()) {
            $units = $availableUnits;
            $unitId = null;
        }

        $serviceUnits = ServiceUnit::query()->visibleTo($user)->orderBy('name')->get(['id', 'name'])
            ->map(fn (ServiceUnit $s): array => ['id' => $s->id, 'name' => $s->name])->all();

        $unitOptions = $availableUnits
            ->map(fn (Unit $u): array => ['id' => $u->id, 'name' => $u->name])
            ->values()
            ->all();

        return [
            $units,
            ['month' => $month, 'year' => $year, 'service_unit_id' => $serviceUnitId, 'unit_id' => $unitId],
            ['service_units' => $serviceUnits, 'units' => $unitOptions, 'years' => range($now->year + 1, $now->year - 4)],
        ];
    }

    /**
     * @param  array<string, int|null>  $groups
     * @return list<array{key: string, label: string, percent: int|null}>
     */
    private function groupList(array $groups): array
    {
        return array_map(fn (string $key): array => ['key' => $key, 'label' => InputCatalog::GROUPS[$key], 'percent' => $groups[$key] ?? null], array_keys($groups));
    }

    /**
     * Inputs that no unit has filled this period (the clearest "perlu tindakan").
     *
     * @param  array<string, mixed>  $input
     * @return list<array{label: string, group: string, units: int}>
     */
    private function emptyInputs(array $input): array
    {
        return collect($input['entries'])
            ->map(function (array $entry) use ($input): array {
                $empty = collect($input['units'])->filter(fn (array $u): bool => ($u['cells'][$entry['key']]['percent'] ?? null) === 0)->count();

                return ['label' => $entry['label'], 'group' => InputCatalog::GROUPS[$entry['group']], 'units' => $empty];
            })
            ->filter(fn (array $row): bool => $row['units'] > 0)
            ->sortByDesc('units')->take(8)->values()->all();
    }
}
