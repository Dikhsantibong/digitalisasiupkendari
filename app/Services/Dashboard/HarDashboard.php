<?php

namespace App\Services\Dashboard;

use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use App\Models\Unit;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as BaseCollection;

/**
 * The Pemeliharaan section of the dashboard, read from the Work Order and
 * Service Request of the visible units. A WO / SR belongs to the month of its
 * report period; biaya = jasa (service_cost) + material (material_cost) of the
 * WO, null ("—") while no WO of the trend has one: no page asks for it yet.
 * Backlog = every WO whose status is not closed, oldest first.
 */
class HarDashboard
{
    /**
     * @param  Collection<int, Unit>  $units
     * @param  Carbon|DashboardPeriod  $now  a month by a date in it (the reports), or the period of the dashboard
     * @return array<string, mixed>
     */
    public function build(Collection $units, Carbon|DashboardPeriod $now): array
    {
        $unitIds = $units->pluck('id')->all();
        $period = DashboardPeriod::of($now);
        $labels = array_column($period->trend(), 'label');
        $first = $period->all()[0];

        $workOrders = $this->inWindow(WorkOrder::query(), $unitIds, $first['month'], $first['year'])
            ->with(['status:id,name,is_closed', 'maintenanceType:id,code,name'])
            ->get(['work_orders.*', 'report_periods.month as period_month', 'report_periods.year as period_year'])->toBase()
            ->groupBy(fn (WorkOrder $wo): string => DashboardSupport::key((int) $wo->period_year, (int) $wo->period_month));
        $requests = $this->inWindow(ServiceRequest::query(), $unitIds, $first['month'], $first['year'])
            ->get(['service_requests.status', 'report_periods.month as period_month', 'report_periods.year as period_year'])->toBase()
            ->groupBy(fn (ServiceRequest $sr): string => DashboardSupport::key((int) $sr->period_year, (int) $sr->period_month));

        $of = fn (BaseCollection $byMonth, array $months): BaseCollection => $byMonth
            ->only(array_map(fn (array $m): string => DashboardSupport::key($m['year'], $m['month']), $months))->flatten(1);

        $woCount = $period->figures(fn (array $months): int => $of($workOrders, $months)->count());
        $srCount = $period->figures(fn (array $months): int => $of($requests, $months)->count());
        $srOpen = $period->figures(fn (array $months): int => $of($requests, $months)->where('status', ServiceRequestStatus::Open)->count());
        $closedPercent = $period->figures(function (array $months) use ($of, $workOrders): float {
            $all = $of($workOrders, $months);

            return $all->isEmpty() ? 0.0 : round($all->filter(fn (WorkOrder $wo): bool => (bool) $wo->status?->is_closed)->count() / $all->count() * 100, 1);
        });
        $jasa = $period->figures(fn (array $months): float => round((float) $of($workOrders, $months)->sum('service_cost'), 2));
        $material = $period->figures(fn (array $months): float => round((float) $of($workOrders, $months)->sum('material_cost'), 2));
        $cost = array_map(fn (float $a, float $b): float => $a + $b, $jasa['trend'], $material['trend']);

        $counted = $of($workOrders, $period->months());
        // Open today, whichever period is shown: when a WO was closed is not recorded.
        $today = $period->closed ? Carbon::now() : $period->end;
        $backlog = WorkOrder::query()
            ->whereIn('unit_id', $unitIds)
            ->where(fn (Builder $query) => $query->whereNull('wo_status_id')->orWhereHas('status', fn (Builder $q) => $q->where('is_closed', false)))
            ->with(['status:id,name', 'engine:id,name'])
            ->orderByRaw('coalesce(sched_start, report_date, created_at)')
            ->get();

        $unitNames = $units->pluck('name', 'id');

        return [
            'kpis' => [
                DashboardSupport::kpi('wo', 'Work Order', $woCount['value'], null, 'number', 'up', $woCount['previous'], $woCount['trend']),
                DashboardSupport::kpi('wo_closed', 'WO Selesai', $closedPercent['value'], '%', 'decimal', 'up', $closedPercent['previous'], $closedPercent['trend']),
                DashboardSupport::kpi('sr_open', 'SR Terbuka', $srOpen['value'], null, 'number', 'down', $srOpen['previous'], $srOpen['trend']),
                DashboardSupport::kpi('cost', 'Biaya Pemeliharaan', array_sum($cost) > 0 ? $jasa['value'] + $material['value'] : null, null, 'rupiah', 'down', $jasa['previous'] + $material['previous'], $cost),
                DashboardSupport::kpi('backlog', 'Backlog WO', $backlog->count(), null, 'number', 'down'),
            ],
            'trend' => [
                'labels' => $labels,
                'series' => [
                    ['name' => 'Work Order', 'values' => $woCount['trend']],
                    ['name' => 'Service Request', 'values' => $srCount['trend']],
                ],
            ],
            'cost' => [
                'labels' => $labels,
                'series' => [
                    ['name' => 'Jasa', 'values' => $jasa['trend']],
                    ['name' => 'Material', 'values' => $material['trend']],
                ],
            ],
            'by_type' => $counted
                ->groupBy(fn (WorkOrder $wo): string => $wo->maintenanceType?->name ?? 'Tanpa jenis')
                ->map(fn ($group, string $label): array => ['label' => $label, 'value' => $group->count()])
                ->sortByDesc('value')->values()->all(),
            'by_status' => $counted
                ->groupBy(fn (WorkOrder $wo): string => $wo->status?->name ?? 'Tanpa status')
                ->map(fn ($group, string $label): array => ['label' => $label, 'value' => $group->count()])
                ->sortByDesc('value')->values()->all(),
            'backlog' => $backlog->take(8)->map(function (WorkOrder $wo) use ($today, $unitNames): array {
                $since = $wo->sched_start ?? $wo->report_date ?? $wo->created_at;

                return [
                    'code' => $wo->wonum,
                    'unit' => $unitNames[$wo->unit_id] ?? '—',
                    'asset' => $wo->engine?->name ?? ($wo->assetnum ?: '—'),
                    'task' => (string) $wo->description,
                    'priority' => $wo->priority_text ?: '—',
                    'priority_tone' => $this->priorityTone($wo->priority_text),
                    'status' => $wo->status?->name ?? '—',
                    'age' => $since === null ? 0 : max(0, (int) $since->copy()->startOfDay()->diffInDays($today->copy()->startOfDay())),
                ];
            })->values()->all(),
        ];
    }

    /**
     * Rows of the visible units whose report period falls in the window.
     *
     * @template TModel of WorkOrder|ServiceRequest
     *
     * @param  Builder<TModel>  $query
     * @param  list<int>  $unitIds
     * @return Builder<TModel>
     */
    private function inWindow(Builder $query, array $unitIds, int $month, int $year): Builder
    {
        $table = $query->getModel()->getTable();

        return $query
            ->join('report_periods', 'report_periods.id', '=', "{$table}.report_period_id")
            ->whereIn("{$table}.unit_id", $unitIds)
            ->where(fn (Builder $q) => $q->where('report_periods.year', '>', $year)->orWhere(fn (Builder $q2) => $q2->where('report_periods.year', $year)->where('report_periods.month', '>=', $month)));
    }

    private function priorityTone(?string $priority): string
    {
        $text = strtolower((string) $priority);

        return match (true) {
            $text === '' => 'neutral',
            str_contains($text, 'tinggi') || str_contains($text, 'high') || str_contains($text, 'urgent') || $text === '1' => 'danger',
            str_contains($text, 'sedang') || str_contains($text, 'medium') || $text === '2' => 'warning',
            default => 'info',
        };
    }
}
