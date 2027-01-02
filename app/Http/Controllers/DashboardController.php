<?php

namespace App\Http\Controllers;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\ActivityLog;
use App\Models\LubricantType;
use App\Models\ReportWorkflow;
use App\Models\Unit;
use App\Models\User;
use App\Services\Dashboard\DashboardPeriod;
use App\Services\Dashboard\HarDashboard;
use App\Services\Dashboard\K3Dashboard;
use App\Services\Dashboard\LogistikDashboard;
use App\Services\Dashboard\MobileHomeSummary;
use App\Services\Dashboard\OperasiDashboard;
use App\Services\Dashboard\PdmDashboard;
use App\Services\Monitoring\InputCatalog;
use App\Services\Monitoring\InputCompleteness;
use App\Services\Operasi\OperasiBookMemo;
use App\Services\Operasi\UnitFuelTypes;
use App\Services\Operator\PresenceRecorder;
use App\Services\Reports\ApprovalInbox;
use App\Services\Reports\UlReportScope;
use App\Services\UpKendari\UpKendariDashboard;
use App\Support\Indonesian;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The landing page after sign in. Renders one chart section per module
 * (operasi, pemeliharaan, K3, logistik, PdM), each gated by permission so every
 * role gets its own dashboard (Super Admin, holding all permissions, sees all).
 *
 * Every figure is real and scoped to the units the viewer can see: the module
 * sections come from {@see OperasiDashboard}, {@see HarDashboard},
 * {@see K3Dashboard}, {@see LogistikDashboard} and {@see PdmDashboard} (read
 * from the inputs of each module, PRD.md §8.10), the rings from the input
 * completeness ({@see InputCompleteness}).
 */
class DashboardController extends Controller
{
    /** @var array<string, list<string>> module => its InputCatalog groups */
    private const MODULE_GROUPS = [
        'operasi' => ['operasi', 'operasi_pengusahaan', 'operator'],
        'har' => ['har', 'har_pengusahaan'],
        'k3' => ['k3', 'k3_pengusahaan'],
        'logistik' => ['logistik'],
        'pdm' => ['pdm'],
    ];

    /** Years before this one that can be picked. */
    private const YEARS_BACK = 3;

    public function __construct(
        private readonly InputCompleteness $completeness,
        private readonly UnitFuelTypes $fuelTypes,
        private readonly OperasiDashboard $operasiDashboard,
        private readonly HarDashboard $harDashboard,
        private readonly K3Dashboard $k3Dashboard,
        private readonly LogistikDashboard $logistikDashboard,
        private readonly PdmDashboard $pdmDashboard,
        private readonly ApprovalInbox $inbox,
    ) {}

    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        // Kantor induk UP Kendari & Manager UL land on the Portal Pemantauan.
        if ($user->usesPortal()) {
            return redirect()->route('portal.index');
        }

        /** @var Collection<int, Unit> $units */
        $units = Unit::query()->visibleTo($user)->with('serviceUnit:id,name')->orderBy('name')->get();

        // The UP office runs no mesin: it is no row of the plant figures.
        $plants = $units->reject(fn (Unit $unit): bool => $unit->type === UnitType::Up)->values();

        $now = Carbon::now();
        $period = $this->period($request, $now);

        $hasAny = fn (PermissionName ...$permissions): bool => collect($permissions)
            ->contains(fn (PermissionName $permission): bool => $user->hasPermissionTo($permission));

        $scope = [
            // TL & Staf Operasi hold only the Pengusahaan permissions (Akses 2).
            'operasi' => $hasAny(PermissionName::OperasiInputView, PermissionName::OperasiLaporanView, PermissionName::OperatorLogsheetView, PermissionName::OperasiPengusahaanView),
            'har' => $hasAny(PermissionName::HarInputView, PermissionName::HarLaporanView, PermissionName::HarExecutiveView),
            'k3' => $hasAny(PermissionName::K3InputView, PermissionName::K3LaporanView, PermissionName::K3MonitoringView),
            'logistik' => $hasAny(PermissionName::LogistikInputView, PermissionName::LogistikLaporanView),
            'pdm' => $hasAny(PermissionName::PdmInputView, PermissionName::PdmLaporanView),
            // Unit UP Kendari (user, 2026-12-24): its own section, from its Jadwal & Formulir.
            'up_kendari' => $hasAny(PermissionName::UpKendariJadwalView, PermissionName::UpKendariFormulirView),
            'units' => $user->can('viewAny', Unit::class),
        ];

        $modules = array_keys(array_filter(array_intersect_key($scope, self::MODULE_GROUPS)));
        // Real: how complete the inputs are this month (Monitoring → Kelengkapan Input). Read once, and only by the request that shows it.
        $read = null;
        $completeness = function () use (&$read, $modules, $units, $now): ?array {
            return $read ??= $modules === [] ? null : $this->completeness->build(
                $units,
                $now->month,
                $now->year,
                groups: array_merge(...array_map(fn (string $module): array => self::MODULE_GROUPS[$module], $modules)),
            );
        };

        return Inertia::render('dashboard', [
            'scope' => $scope,
            'periodLabel' => $period->label(),
            // Per month or per year (user, 2027-01-02): every module section follows it.
            'period' => [
                'yearly' => $period->yearly,
                'month' => $period->end->month,
                'year' => $period->end->year,
                'closed' => $period->closed,
                'compare' => $period->compareLabel(),
                'months' => collect(range(1, 12))->map(fn (int $month): array => ['value' => $month, 'label' => Indonesian::monthName($month)])->all(),
                'years' => $this->years($now),
                'current' => ['month' => $now->month, 'year' => $now->year],
            ],
            // Phone shell Beranda: missed tasks, own activity chart, attendance — only when the phone home asks.
            'beranda' => Inertia::optional(fn (): array => app(MobileHomeSummary::class)->build($user, $now)),
            'moduleHealth' => fn (): array => $this->moduleHealth($modules, $completeness()),
            'moduleActivity' => fn (): array => $this->groupCompleteness($completeness()),
            // Each module reads many sheets of every visible unit: loaded right after the page, one request per module.
            // Operasi and Logistik read what nobody typed in from the operators' Opname, as the reports do (user, 2026-12-29).
            'operasi' => $scope['operasi'] ? Inertia::defer(fn (): array => [
                ...OperasiBookMemo::run(fn (): array => UlReportScope::withSheetsOf($plants, fn (): array => $this->operasiDashboard->build($plants, $period, $this->unitFuels($plants), $this->unitLubricants($plants), withOpname: true, checked: true))),
                // A measure of one month: of a year its last one.
                'completeness_label' => Indonesian::monthName($period->end->month).' '.$period->end->year,
                'completeness' => $this->menuCompleteness(
                    $period->closed ? $this->completeness->build($units, $period->end->month, $period->end->year, groups: ['operasi_pengusahaan']) : $completeness(),
                    'operasi_pengusahaan',
                    $period->end,
                ),
            ], 'operasi') : null,
            'har' => $scope['har'] ? Inertia::defer(fn (): array => $this->harDashboard->build($units, $period), 'har') : null,
            'k3' => $scope['k3'] ? Inertia::defer(fn (): array => $this->k3Dashboard->build($units, $period), 'k3') : null,
            'logistik' => $scope['logistik'] ? Inertia::defer(fn (): array => OperasiBookMemo::run(fn (): array => UlReportScope::withSheetsOf($units, fn (): array => $this->logistikDashboard->build($units, $period, withOpname: true))), 'logistik') : null,
            'pdm' => $scope['pdm'] ? Inertia::defer(fn (): array => $this->pdmDashboard->build($units, $period), 'pdm') : null,
            'up_kendari' => $scope['up_kendari'] ? Inertia::defer(fn (): array => app(UpKendariDashboard::class)->build($user, $period), 'up_kendari') : null,
            'statusBreakdown' => $scope['units']
                ? collect(UnitStatus::cases())->map(fn (UnitStatus $s): array => [
                    'status' => $s->value, 'label' => $s->label(), 'tone' => $s->tone(), 'total' => $units->where('status', $s)->count(),
                ])->values()->all()
                : [],
            'units' => $scope['units'] ? $units->map(fn (Unit $unit): array => [
                'id' => $unit->id,
                'name' => $unit->name,
                'code' => $unit->code,
                'type' => $unit->type->label(),
                'status' => $unit->status->value,
                'status_label' => $unit->status->label(),
                'status_tone' => $unit->status->tone(),
                'service_unit' => $unit->serviceUnit?->name,
                'installed_capacity_mw' => $unit->installed_capacity_mw,
                'is_active' => $unit->is_active,
            ])->all() : [],
            'recentActivity' => $user->can('viewAny', ActivityLog::class) ? $this->recentActivity($user, $period) : [],
            // Team Leader / Koordinator / Project Leader approve and input: their inbox and the inputs left to fill.
            'approvals' => ApprovalInbox::applies($user) ? [
                'queue' => $this->inbox->queue($user, $units),
                'requests' => $this->inbox->requests($user),
                'overtimes' => $this->inbox->overtimes($user),
                'mutasi_handovers' => $this->inbox->mutasiHandovers($user),
                'acknowledgements' => array_slice($this->inbox->acknowledgements($user), 0, 5),
            ] : null,
            'inputTodo' => fn (): array => $this->inputTodo($completeness(), $now),
        ]);
    }

    /**
     * `?periode=tahun&year=` or `?month=&year=`; without them, or when they
     * name no month or year that can be picked, the running one.
     */
    private function period(Request $request, Carbon $now): DashboardPeriod
    {
        $month = $request->integer('month');
        $year = $request->integer('year');
        $month = in_array($month, range(1, 12), true) ? $month : $now->month;
        $year = in_array($year, $this->years($now), true) ? $year : $now->year;

        return $request->query('periode') === 'tahun'
            ? DashboardPeriod::year($year, $now)
            : DashboardPeriod::month($month, $year, $now);
    }

    /**
     * The years that can be picked, newest first.
     *
     * @return list<int>
     */
    private function years(Carbon $now): array
    {
        return range($now->year, $now->year - self::YEARS_BACK);
    }

    /**
     * Executive rings: per module the average input completeness of its groups.
     *
     * @param  list<string>  $modules
     * @param  array<string, mixed>|null  $completeness
     * @return list<array{key: string, label: string, value: float, caption: string}>
     */
    private function moduleHealth(array $modules, ?array $completeness): array
    {
        $labels = ['operasi' => 'Operasi', 'har' => 'Pemeliharaan', 'k3' => 'K3 & Keamanan', 'logistik' => 'Logistik', 'pdm' => 'PdM'];

        return array_map(function (string $module) use ($completeness, $labels): array {
            $values = array_filter(
                array_map(fn (string $group): ?int => $completeness['groups'][$group] ?? null, self::MODULE_GROUPS[$module]),
                fn (?int $value): bool => $value !== null,
            );

            return [
                'key' => $module,
                'label' => $labels[$module],
                'value' => $values === [] ? 0.0 : round(array_sum($values) / count($values), 1),
                'caption' => 'Kelengkapan input',
            ];
        }, $modules);
    }

    /**
     * Input completeness per group (percent), for the executive bar list.
     *
     * @param  array<string, mixed>|null  $completeness
     * @return list<array{label: string, value: int}>
     */
    private function groupCompleteness(?array $completeness): array
    {
        $rows = [];
        foreach ($completeness['groups'] ?? [] as $group => $percent) {
            if ($percent !== null) {
                $rows[] = ['label' => InputCatalog::GROUPS[$group] ?? $group, 'value' => $percent];
            }
        }

        return $rows;
    }

    /**
     * The input menus of the viewer's modules still incomplete this month,
     * least complete first, with a link to fill them (average over the units).
     *
     * @param  array<string, mixed>|null  $completeness
     * @return list<array{label: string, group: string, percent: int, url: string}>
     */
    private function inputTodo(?array $completeness, Carbon $now): array
    {
        if ($completeness === null || $completeness['units'] === []) {
            return [];
        }

        $rows = [];
        foreach ($completeness['entries'] as $entry) {
            $percents = array_filter(
                array_map(fn (array $unit): ?int => $unit['cells'][$entry['key']]['percent'] ?? null, $completeness['units']),
                fn (?int $value): bool => $value !== null,
            );
            if ($percents === []) {
                continue;
            }
            $percent = (int) round(array_sum($percents) / count($percents));
            if ($percent < 100) {
                $rows[] = [
                    'label' => $entry['label'],
                    'group' => InputCatalog::GROUPS[$entry['group']] ?? $entry['group'],
                    'percent' => $percent,
                    'url' => route($entry['route'], [...$entry['params'], 'month' => $now->month, 'year' => $now->year]),
                ];
            }
        }

        usort($rows, fn (array $a, array $b): int => $a['percent'] <=> $b['percent']);

        return array_slice($rows, 0, 8);
    }

    /**
     * Completeness of each menu of one group in a month (average over the
     * units), with a link to fill it.
     *
     * @param  array<string, mixed>|null  $completeness
     * @return list<array{label: string, percent: int|null, url: string}>
     */
    private function menuCompleteness(?array $completeness, string $group, Carbon $month): array
    {
        if ($completeness === null) {
            return [];
        }

        $rows = [];
        foreach ($completeness['entries'] as $entry) {
            if ($entry['group'] !== $group) {
                continue;
            }

            $percents = array_filter(
                array_map(fn (array $unit): ?int => $unit['cells'][$entry['key']]['percent'] ?? null, $completeness['units']),
                fn (?int $value): bool => $value !== null,
            );
            $rows[] = [
                'label' => $entry['label'],
                'percent' => $percents === [] ? null : (int) round(array_sum($percents) / count($percents)),
                'url' => route($entry['route'], [...$entry['params'], 'month' => $month->month, 'year' => $month->year]),
            ];
        }

        return $rows;
    }

    /**
     * The jenis BBM of the visible units, from the master (each code once).
     *
     * @param  Collection<int, Unit>  $units
     * @return list<array{code: string, name: string}>
     */
    private function unitFuels(Collection $units): array
    {
        return collect($units)
            ->flatMap(fn (Unit $unit): array => $this->fuelTypes->forUnit($unit))
            ->unique('code')
            ->map(fn (array $fuel): array => ['code' => $fuel['code'], 'name' => $fuel['name']])
            ->values()
            ->all();
    }

    /**
     * The jenis pelumas of the visible units, from the master (each name once).
     *
     * @param  Collection<int, Unit>  $units
     * @return list<string>
     */
    private function unitLubricants(Collection $units): array
    {
        return LubricantType::query()
            ->whereIn('unit_id', $units->pluck('id'))
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * User activity timeline covering data inputs through report approvals:
     * the latest, or the latest of a past period.
     *
     * @return list<array<string, mixed>>
     */
    private function recentActivity(User $user, DashboardPeriod $period): array
    {
        $moment = fn (Carbon $local): string => Carbon::parse($local->toDateTimeString(), PresenceRecorder::TIMEZONE)->utc()->toDateTimeString();

        return ActivityLog::query()
            ->visibleTo($user)
            ->when($period->closed, fn ($query) => $query->whereBetween('created_at', [$moment($period->start()), $moment($period->end)]))
            ->whereNotIn('event', [ActivityEvent::LoggedIn->value, ActivityEvent::LoggedOut->value])
            ->with(['user:id,name', 'unit:id,name'])
            ->latest('created_at')
            ->limit(30)
            ->get()
            ->map(function (ActivityLog $log): array {
                $stage = $this->classifyActivity($log);

                return [
                    'id' => $log->id,
                    'event' => $log->event->value,
                    'event_label' => $stage['label'],
                    'tone' => $stage['tone'],
                    'category' => $stage['category'],
                    'description' => $log->description,
                    'user' => $log->user?->name,
                    'unit' => $log->unit?->name,
                    'created_at' => $log->created_at?->toIso8601String(),
                ];
            })
            ->all();
    }

    /**
     * @return array{category: 'input'|'approval'|'system', label: string, tone: string}
     */
    private function classifyActivity(ActivityLog $log): array
    {
        $desc = $log->description;
        $isWorkflow = $log->subject_type === ReportWorkflow::class
            || preg_match('/^(Mengajukan|Menyerahkan|Memverifikasi|Menyetujui|Mengesahkan|Menolak|Membatalkan|Menerima|Bersedia)\b/i', $desc) === 1;

        if ($isWorkflow) {
            if (preg_match('/^Menolak\b/i', $desc) === 1) {
                return ['category' => 'approval', 'label' => 'Ditolak', 'tone' => 'danger'];
            }

            if (preg_match('/^Membatalkan\b/i', $desc) === 1) {
                return ['category' => 'approval', 'label' => 'Dibatalkan', 'tone' => 'warning'];
            }

            if (preg_match('/^Mengesahkan\b/i', $desc) === 1) {
                return ['category' => 'approval', 'label' => 'Disahkan', 'tone' => 'success'];
            }

            if (preg_match('/^(Menyetujui|Menerima|Bersedia)\b/i', $desc) === 1) {
                return ['category' => 'approval', 'label' => 'Disetujui', 'tone' => 'success'];
            }

            if (preg_match('/^Memverifikasi\b/i', $desc) === 1) {
                return ['category' => 'approval', 'label' => 'Diverifikasi', 'tone' => 'info'];
            }

            return ['category' => 'approval', 'label' => 'Diajukan', 'tone' => 'warning'];
        }

        $category = in_array($log->event, [
            ActivityEvent::Created,
            ActivityEvent::Updated,
            ActivityEvent::Deleted,
            ActivityEvent::Restored,
            ActivityEvent::Exported,
        ], true) ? 'input' : 'system';

        return [
            'category' => $category,
            'label' => $log->event->label(),
            'tone' => $log->event->tone(),
        ];
    }
}
