<?php

namespace App\Services\Dashboard;

use App\Models\HarLubeQuality;
use App\Models\HarVibration;
use App\Models\Machine;
use App\Models\PdmRealisasiPrediktif;
use App\Models\Unit;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * The PdM section of the dashboard, read from the visible units: Realisasi
 * Prediktif (rencana vs realisasi days), the Vibrasi tests (highest V/H max of
 * a test, mm/s; zones after ISO 10816: ≤ 4,5 Normal, ≤ 7,1 Waspada, above that
 * Alarm) and the Kualitas Pelumas tests (status of the latest test).
 */
class PdmDashboard
{
    public const WARNING = 4.5;

    public const ALARM = 7.1;

    /**
     * @param  Collection<int, Unit>  $units
     * @param  Carbon|DashboardPeriod  $now  a month by a date in it (the reports), or the period of the dashboard
     * @return array<string, mixed>
     */
    public function build(Collection $units, Carbon|DashboardPeriod $now): array
    {
        $unitIds = $units->pluck('id')->all();
        $period = DashboardPeriod::of($now);
        $months = $period->trend();
        $first = $period->all()[0];
        $start = Carbon::create($months[0]['year'], $months[0]['month'], 1)->startOfDay();
        $inMonth = fn (?CarbonInterface $date, array $m): bool => $date !== null && $date->month === $m['month'] && $date->year === $m['year'];
        // Of a past period: no test that came after it.
        $untilEnd = fn ($query) => $query->when($period->closed, fn ($q) => $q->whereDate('test_date', '<=', $period->end->toDateString()));

        $plans = PdmRealisasiPrediktif::query()->whereIn('unit_id', $unitIds)
            ->where(fn ($q) => $q->where('year', '>', $first['year'])->orWhere(fn ($q2) => $q2->where('year', $first['year'])->where('month', '>=', $first['month'])))
            ->get(['month', 'year', 'rencana', 'realisasi']);
        $days = fn (string $field): array => $period->sums(fn (array $m): int => (int) $plans->where('month', $m['month'])->where('year', $m['year'])->sum(fn (PdmRealisasiPrediktif $p): int => count($p->{$field} ?? [])));
        $rencana = $days('rencana');
        $realisasi = $days('realisasi');
        $share = fn (float $plan, float $real): float => $plan > 0 ? round(min(100, $real / $plan * 100), 1) : 0.0;

        $tests = $untilEnd(HarVibration::query()->whereIn('unit_id', $unitIds)->whereNotNull('test_date'))->orderBy('test_date')
            ->get(['id', 'unit_id', 'machine_id', 'test_date', 'measurements'])
            ->map(fn (HarVibration $test): array => [
                'unit_id' => $test->unit_id,
                'machine_id' => $test->machine_id,
                'date' => $test->test_date,
                'points' => count($test->measurements ?? []),
                'max' => $this->highest($test->measurements ?? []),
            ]);
        $lube = $untilEnd(HarLubeQuality::query()->whereIn('unit_id', $unitIds)->whereNotNull('test_date'))->orderBy('test_date')
            ->get(['unit_id', 'machine_id', 'test_date', 'status_text']);

        $windowTests = $tests->filter(fn (array $t): bool => $t['date']->gte($start));
        $anomalies = $period->sums(fn (array $m): int => $tests->filter(fn (array $t): bool => $inMonth($t['date'], $m) && $t['max'] > self::WARNING)->count());
        $points = $period->sums(fn (array $m): int => (int) $tests->filter(fn (array $t): bool => $inMonth($t['date'], $m))->sum('points'));
        $samples = $period->sums(fn (array $m): int => $lube->filter(fn (HarLubeQuality $l): bool => $inMonth($l->test_date, $m))->count());

        // Latest vibration and lube test per machine.
        $latestVibration = $tests->filter(fn (array $t): bool => $t['machine_id'] !== null)->keyBy('machine_id');
        $latestLube = $lube->filter(fn (HarLubeQuality $l): bool => $l->machine_id !== null)->keyBy('machine_id');
        $machineIds = $latestVibration->keys()->merge($latestLube->keys())->unique()->values();
        $machines = Machine::query()->whereIn('id', $machineIds)->get(['id', 'name', 'unit_id'])->keyBy('id');
        $unitNames = $units->pluck('name', 'id');

        $assets = $machineIds->map(function (int $id) use ($latestVibration, $latestLube, $machines, $unitNames): array {
            $vibration = $latestVibration->get($id);
            $machine = $machines->get($id);

            return [
                'asset' => ($machine?->name ?? 'Mesin').' — '.($unitNames[$machine?->unit_id ?? 0] ?? '—'),
                'vibration' => $vibration['max'] ?? null,
                'oil' => trim(ltrim((string) $latestLube->get($id)?->status_text, '- ')) ?: '—',
                ...$this->zone($vibration['max'] ?? null),
            ];
        })->sortByDesc(fn (array $asset): float => (float) $asset['vibration'])->values();

        // Highest reading per month of the machines tested most recently.
        $series = $windowTests->filter(fn (array $t): bool => $t['machine_id'] !== null)->groupBy('machine_id')
            ->sortByDesc(fn ($group) => $group->last()['date'])->take(3)
            ->map(fn ($group, int $id): array => [
                'name' => $machines->get($id)?->name ?? 'Mesin',
                'values' => array_map(fn (array $m): float => (float) $group->filter(fn (array $t): bool => $inMonth($t['date'], $m))->max('max'), $months),
            ])->values()->all();

        $alarm = $assets->where('status', 'Alarm')->count();

        return [
            'kpis' => [
                DashboardSupport::kpi('titik', 'Titik Ukur', $points['value'], null, 'number', 'up', $points['previous'], $points['trend']),
                DashboardSupport::kpi('realisasi', 'Realisasi Prediktif', $share($rencana['value'], $realisasi['value']), '%', 'decimal', 'up', $share($rencana['previous'], $realisasi['previous']), array_map($share, $rencana['trend'], $realisasi['trend'])),
                DashboardSupport::kpi('anomali', 'Anomali Terdeteksi', $anomalies['value'], null, 'number', 'down', $anomalies['previous'], $anomalies['trend']),
                DashboardSupport::kpi('sample', 'Sample Oli Diuji', $samples['value'], null, 'number', 'up', $samples['previous'], $samples['trend']),
                DashboardSupport::kpi('kritis', 'Aset Status Alarm', $alarm, 'aset', 'number', 'down'),
            ],
            'realisasi' => [
                'labels' => array_column($months, 'label'),
                'series' => [
                    ['name' => 'Rencana', 'values' => $rencana['trend']],
                    ['name' => 'Realisasi', 'values' => $realisasi['trend']],
                ],
            ],
            'condition' => [
                ['label' => 'Normal', 'value' => $assets->where('status', 'Normal')->count()],
                ['label' => 'Waspada', 'value' => $assets->where('status', 'Waspada')->count()],
                ['label' => 'Alarm', 'value' => $alarm],
            ],
            'vibration' => [
                'labels' => array_column($months, 'label'),
                'threshold' => self::ALARM,
                'series' => $series,
            ],
            'assets' => $assets->take(10)->all(),
        ];
    }

    /**
     * The highest V or H max reading of a test (values typed with a comma).
     *
     * @param  array<int, array<string, mixed>>  $measurements
     */
    private function highest(array $measurements): float
    {
        $max = 0.0;
        foreach ($measurements as $row) {
            foreach (['v_max', 'h_max'] as $field) {
                $value = str_replace(',', '.', (string) ($row[$field] ?? ''));
                if (is_numeric($value)) {
                    $max = max($max, (float) $value);
                }
            }
        }

        return round($max, 2);
    }

    /**
     * @return array{status: string, status_tone: string}
     */
    private function zone(?float $vibration): array
    {
        return match (true) {
            $vibration === null => ['status' => 'Belum Diukur', 'status_tone' => 'neutral'],
            $vibration > self::ALARM => ['status' => 'Alarm', 'status_tone' => 'danger'],
            $vibration > self::WARNING => ['status' => 'Waspada', 'status_tone' => 'warning'],
            default => ['status' => 'Normal', 'status_tone' => 'success'],
        };
    }
}
