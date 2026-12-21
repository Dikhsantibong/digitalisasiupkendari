<?php

namespace App\Http\Controllers\Har;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Enums\WorkOrderSource;
use App\Enums\WoWaitingReason;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Controller;
use App\Models\Machine;
use App\Models\MaintenanceCycle;
use App\Models\MaintenanceType;
use App\Models\ReportPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkGroup;
use App\Models\WorkOrder;
use App\Models\WoStatus;
use App\Services\ActivityLogger;
use App\Services\Notifications\EventNotifier;
use App\Support\JadwalPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Work Order input (modul HAR). An Excel-like grid: foreign keys are typed as
 * codes (maintenance type / work group / status / cycle / engine name) and
 * resolved server-side, so a block can be pasted straight from Excel/WPC.
 */
class WorkOrderController extends Controller
{
    use AuthorizesFieldInput, RendersReportPdf;

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    /** The WO groups of the page (its tabs) and the title each one prints. */
    private const GROUPS = [
        'all' => 'DAFTAR WORK ORDER',
        'PM' => 'DAFTAR WORK ORDER PREVENTIVE MAINTENANCE (PM)',
        'PDM' => 'DAFTAR WORK ORDER PREDICTIVE MAINTENANCE (PDM)',
        'CM' => 'DAFTAR WORK ORDER CORRECTIVE MAINTENANCE (CM)',
        'ENJI' => 'DAFTAR WORK ORDER REKOMENDASI ENJINIRING',
        'shutdown' => 'DAFTAR WORK ORDER WAITING SHUTDOWN',
        'material' => 'DAFTAR WORK ORDER WAITING MATERIAL & JASA',
    ];

    public function index(Request $request): Response
    {
        [$units, $unit, $month, $year, $orders] = $this->monthOrders($request);
        $user = $request->user();

        return Inertia::render('har/input/work-order/index', [
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            'rows' => $orders->map(fn (WorkOrder $wo): array => [
                'wonum' => $wo->wonum,
                'description' => $wo->description,
                'type_code' => $wo->maintenanceType?->code,
                'engine_name' => $wo->engine?->name,
                'assetnum' => $wo->assetnum,
                'work_group_code' => $wo->workGroup?->code,
                'owner_group' => $wo->owner_group,
                'status_code' => $wo->status?->code,
                'cycle_code' => $wo->cycle?->code,
                'report_date' => $wo->report_date?->format('Y-m-d'),
                'sched_start' => $wo->sched_start?->format('Y-m-d'),
                'sched_finish' => $wo->sched_finish?->format('Y-m-d'),
                'waiting_reason' => $wo->waiting_reason?->value,
                'priority_text' => $wo->priority_text,
                'materials' => $wo->materials ?? [],
            ])->all(),
            'options' => [
                'units' => $units->all(),
                'years' => range($year - 3, $year + 1),
                'maintenance_types' => MaintenanceType::query()->where('is_active', true)->orderBy('sort_order')->get(['code', 'name']),
                'work_groups' => WorkGroup::query()->where('is_active', true)->orderBy('sort_order')->get(['code', 'name']),
                'statuses' => WoStatus::query()->where('is_active', true)->orderBy('sort_order')->get(['code', 'name']),
                'cycles' => MaintenanceCycle::query()->where('is_active', true)->orderBy('sort_order')->get(['code', 'name']),
                'machines' => Machine::query()->where('unit_id', $unit->id)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'waiting_reasons' => collect(WoWaitingReason::cases())->map(fn (WoWaitingReason $r): array => ['value' => $r->value, 'label' => $r->label()])->all(),
            ],
            'can_write' => $this->canWrite($user),
        ]);
    }

    /** The month's Work Order as a list (`group`: one tab of the page). */
    public function pdf(Request $request): HttpResponse
    {
        [, $unit, $month, $year, $orders] = $this->monthOrders($request);
        $group = array_key_exists((string) $request->query('group'), self::GROUPS) ? (string) $request->query('group') : 'all';

        $rows = $orders->filter(fn (WorkOrder $wo): bool => match ($group) {
            'all' => true,
            'shutdown' => $wo->waiting_reason === WoWaitingReason::Shutdown,
            'material' => in_array($wo->waiting_reason, [WoWaitingReason::Material, WoWaitingReason::Jasa], true),
            default => strtoupper((string) $wo->maintenanceType?->code) === $group,
        })->map(fn (WorkOrder $wo): array => [
            $wo->wonum,
            $wo->description,
            $wo->maintenanceType?->code,
            $wo->engine?->name,
            $wo->assetnum,
            $wo->workGroup?->code,
            $wo->owner_group,
            $wo->status?->code,
            $wo->cycle?->code,
            $wo->report_date?->format('d/m/Y'),
            $wo->sched_start?->format('d/m/Y'),
            $wo->sched_finish?->format('d/m/Y'),
            $wo->waiting_reason?->label(),
            $wo->priority_text,
            collect($wo->materials ?? [])
                ->map(fn (array $line): string => implode(' · ', array_filter([$line['description'] ?? null, $line['stockcode'] ?? null, $line['amount'] ?? null])))
                ->filter()
                ->implode('; '),
        ])->values()->all();

        return $this->streamReportPdf($request, 'har.pengusahaan.daftar-pdf', [
            'name' => 'Work Order',
            'title' => self::GROUPS[$group].' BULAN '.JadwalPdf::monthName($month).' '.$year,
            'unitLabel' => strtoupper($unit->name),
            'columns' => [
                'WONUM' => '6%', 'DESKRIPSI' => null, 'JENIS' => '4%', 'MESIN' => '7%', 'ASSETNUM' => '6%',
                'WORK GROUP' => '5%', 'OWNER GROUP' => '5%', 'STATUS' => '5%', 'CYCLE' => '4%', 'REPORT DATE' => '6%',
                'SCHED START' => '6%', 'SCHED FINISH' => '6%', 'WAITING' => '6%', 'PRIORITAS' => '5%', 'MATERIAL / JASA' => '11%',
            ],
            'rows' => $rows,
            'centered' => [0, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13],
            ...JadwalPdf::harLogos(),
        ], sprintf('Work_Order_%s_%02d_%d.pdf', str_replace(' ', '_', $unit->name), $month, $year), 'landscape');
    }

    /**
     * Gate a read (page or PDF) and take the month's Work Order of the unit.
     *
     * @return array{0: Collection<int, Unit>, 1: Unit, 2: int, 3: int, 4: Collection<int, WorkOrder>}
     */
    private function monthOrders(Request $request): array
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        $units = Unit::query()->visibleTo($user)->orderBy('name')->get(['id', 'name']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = $units->firstWhere('id', (int) $request->integer('unit_id')) ?? $units->first();
        $now = Carbon::now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $year = (int) ($request->integer('year') ?: $now->year);

        $period = ReportPeriod::query()
            ->where('unit_id', $unit->id)->where('month', $month)->where('year', $year)->first();

        $orders = $period === null ? collect() : WorkOrder::query()
            ->where('unit_id', $unit->id)
            ->where('report_period_id', $period->id)
            ->with(['engine:id,name', 'maintenanceType:id,code', 'workGroup:id,code', 'status:id,code', 'cycle:id,code'])
            ->orderBy('report_date')
            ->get();

        return [$units, $unit, $month, $year, $orders];
    }

    public function store(Request $request, EventNotifier $events): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canWrite($user), 403);

        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);

        $validated = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'rows' => ['array'],
            'rows.*.wonum' => ['nullable', 'string', 'max:100'],
            'rows.*.description' => ['nullable', 'string', 'max:1000'],
            'rows.*.type_code' => ['nullable', 'string'],
            'rows.*.engine_name' => ['nullable', 'string'],
            'rows.*.work_group_code' => ['nullable', 'string'],
            'rows.*.status_code' => ['nullable', 'string'],
            'rows.*.cycle_code' => ['nullable', 'string'],
            'rows.*.report_date' => ['nullable', 'date'],
            'rows.*.sched_start' => ['nullable', 'date'],
            'rows.*.sched_finish' => ['nullable', 'date'],
            'rows.*.waiting_reason' => ['nullable', 'string'],
            'rows.*.assetnum' => ['nullable', 'string', 'max:100'],
            'rows.*.owner_group' => ['nullable', 'string', 'max:50'],
            'rows.*.priority_text' => ['nullable', 'string', 'max:100'],
            'rows.*.materials' => ['nullable', 'array', 'max:50'],
            'rows.*.materials.*.description' => ['nullable', 'string', 'max:255'],
            'rows.*.materials.*.stockcode' => ['nullable', 'string', 'max:100'],
            'rows.*.materials.*.amount' => ['nullable', 'string', 'max:50'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $totalDays = (int) Carbon::create($year, $month, 1)->daysInMonth;

        $period = ReportPeriod::query()->firstOrCreate(
            ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            ['total_days' => $totalDays, 'total_hours' => $totalDays * 24],
        );

        // Master code lookups (global) + this unit's machines by name.
        $types = MaintenanceType::query()->pluck('id', 'code');
        $groups = WorkGroup::query()->pluck('id', 'code');
        $statuses = WoStatus::query()->pluck('id', 'code');
        $cycles = MaintenanceCycle::query()->pluck('id', 'code');
        $machines = Machine::query()->where('unit_id', $unit->id)->pluck('id', 'name');
        $reasons = collect(WoWaitingReason::cases())->map(fn (WoWaitingReason $r): string => $r->value);

        $submittedWonums = [];
        $created = [];
        $changed = [];

        DB::transaction(function () use ($validated, $unit, $period, $user, $types, $groups, $statuses, $cycles, $machines, $reasons, &$submittedWonums, &$created, &$changed): void {
            foreach ($validated['rows'] ?? [] as $row) {
                $wonum = trim((string) ($row['wonum'] ?? ''));
                if ($wonum === '') {
                    continue;
                }
                $submittedWonums[] = $wonum;

                $reason = in_array($row['waiting_reason'] ?? null, $reasons->all(), true)
                    ? $row['waiting_reason']
                    : null;

                $workOrder = WorkOrder::query()->updateOrCreate(
                    ['unit_id' => $unit->id, 'report_period_id' => $period->id, 'wonum' => $wonum],
                    [
                        'description' => $row['description'] ?? null,
                        'maintenance_type_id' => $types[$row['type_code'] ?? ''] ?? null,
                        'engine_id' => $machines[$row['engine_name'] ?? ''] ?? null,
                        'assetnum' => $this->text($row['assetnum'] ?? null),
                        'work_group_id' => $groups[$row['work_group_code'] ?? ''] ?? null,
                        'owner_group' => $this->text($row['owner_group'] ?? null),
                        'wo_status_id' => $statuses[$row['status_code'] ?? ''] ?? null,
                        'cycle_id' => $cycles[$row['cycle_code'] ?? ''] ?? null,
                        'report_date' => $row['report_date'] ?? null,
                        'sched_start' => $row['sched_start'] ?? null,
                        'sched_finish' => $row['sched_finish'] ?? null,
                        'waiting_reason' => $reason,
                        'priority_text' => $this->text($row['priority_text'] ?? null),
                        'materials' => $this->materials($row['materials'] ?? []),
                        'source' => WorkOrderSource::Manual,
                        'input_by' => $user->id,
                    ],
                );

                if ($workOrder->wasRecentlyCreated) {
                    $created[] = $wonum;
                } elseif ($workOrder->wasChanged('wo_status_id')) {
                    $changed[] = $wonum.' → '.($row['status_code'] ?? '-');
                }
            }

            // Rows removed from the grid are removed from this period.
            WorkOrder::query()
                ->where('unit_id', $unit->id)
                ->where('report_period_id', $period->id)
                ->whereNotIn('wonum', $submittedWonums === [] ? [''] : $submittedWonums)
                ->delete();
        });

        $events->workItems('wo', $unit, $month, $year, $created, $changed, $user);

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan Work Order {$unit->name} periode {$month}/{$year}",
            $unit,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Work Order disimpan.']);

        return back();
    }

    /**
     * Material/jasa lines of a waiting WO; blank lines dropped, null when none.
     *
     * @param  array<int, array<string, mixed>>|null  $lines
     * @return list<array{description: string|null, stockcode: string|null, amount: string|null}>|null
     */
    private function materials(?array $lines): ?array
    {
        $clean = collect($lines ?? [])
            ->map(fn (array $line): array => [
                'description' => $this->text($line['description'] ?? null),
                'stockcode' => $this->text($line['stockcode'] ?? null),
                'amount' => $this->text($line['amount'] ?? null),
            ])
            ->filter(fn (array $line): bool => array_filter($line) !== [])
            ->values()->all();

        return $clean === [] ? null : $clean;
    }

    private function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * Work orders & service requests are one data source for both accesses: the
     * Koordinator Pemeliharaan (Akses 1, har.input.*), the TL & Staf Pemeliharaan
     * (Akses 2, har.pengusahaan.*) and Harmes / Harlist (field permission).
     */
    private function canView(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::HarInputView, PermissionName::HarLapanganWorkOrder)
            || $user->hasPermissionTo(PermissionName::HarPengusahaanView);
    }

    private function canWrite(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::HarInputWrite, PermissionName::HarLapanganWorkOrder)
            || $user->hasPermissionTo(PermissionName::HarPengusahaanWrite);
    }
}
