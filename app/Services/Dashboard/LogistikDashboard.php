<?php

namespace App\Services\Dashboard;

use App\Enums\OpnameJenis;
use App\Enums\PersediaanJenis;
use App\Models\FuelTank;
use App\Models\LogistikFormRow;
use App\Models\OperasiPemakaianBbm;
use App\Models\OperasiPersediaan;
use App\Models\OperatorOpname;
use App\Models\Unit;
use App\Services\Operasi\PelumasOpname;
use App\Services\Reports\UlReportScope;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * The Logistik section of the dashboard, read from the visible units:
 * Laporan Kondisi Stok Tools dan Material (the latest month each unit filled;
 * stok akhir = stok awal + masuk − keluar, ROP = pemakaian rata-rata × ILT +
 * safety stock, kritis = stok akhir ≤ ROP on a row with any movement),
 * Persediaan Bahan Bakar / Pelumas (penerimaan with the Fuel Facility receipts,
 * saldo akhir), Pemakaian Bahan Bakar and the capacity of the active fuel tanks
 * (Data Master).
 *
 * `withOpname` (the dashboard, user 2026-12-29) also reads what nobody typed in
 * from the operators' Opname: pemakaian BBM ({@see FuelFigures}), penerimaan
 * pelumas and the liter measured in the tanks. The Resume Bulanan and the
 * Laporan UL keep what was typed.
 */
class LogistikDashboard
{
    private const STOCK_FORM = 'kondisi-stok';

    /** An older Opname BBM no longer tells what is in the tanks. */
    private const TANK_OPNAME_DAYS = 31;

    public function __construct(
        private readonly FuelFigures $fuel,
        private readonly PelumasOpname $pelumasOpname,
        private readonly FinishedMonths $finished,
    ) {}

    /**
     * @param  Collection<int, Unit>  $units
     * @param  Carbon|DashboardPeriod  $now  a month by a date in it (the reports), or the period of the dashboard
     * @param  bool  $withOpname  inside {@see UlReportScope::withSheetsOf()} the units
     * @return array<string, mixed>
     */
    public function build(Collection $units, Carbon|DashboardPeriod $now, bool $withOpname = false): array
    {
        $unitIds = $units->pluck('id')->all();
        $period = DashboardPeriod::of($now);
        $months = $period->trend();
        $first = $period->all()[0];
        $since = fn ($query) => $query->where(fn ($q) => $q->where('year', '>', $first['year'])->orWhere(fn ($q2) => $q2->where('year', $first['year'])->where('month', '>=', $first['month'])));

        // On the dashboard a month that is over is read once, one without any input not at all.
        $ofMonth = fn (string $key, array $m, Closure $read): float => match (true) {
            ! $now instanceof DashboardPeriod => $read(),
            $this->finished->hasInput($m['month'], $m['year']) => $this->finished->remember($key, $m['month'], $m['year'], $read),
            default => 0.0,
        };

        $bbmIn = $this->rounded($period->sums(fn (array $m): float => $ofMonth('terima-'.implode(',', $unitIds).'-'.(int) $withOpname, $m, fn (): float => $this->fuel->received($units, $m['month'], $m['year'], $withOpname))), 1000);
        $persediaan = $since(OperasiPersediaan::query()->whereIn('unit_id', $unitIds)->where('jenis', PersediaanJenis::Pelumas))->get(['unit_id', 'month', 'year', 'entries']);
        $opnamePelumas = $withOpname ? $this->pelumasReceived($units, $period->all(), $persediaan) : [];
        $pelumasIn = $this->rounded($period->sums(fn (array $m): float => (float) $persediaan
            ->where('month', $m['month'])->where('year', $m['year'])
            ->sum(fn (OperasiPersediaan $r): float => FuelFigures::penerimaan($r->entries ?? [])) + ($opnamePelumas[DashboardSupport::key($m['year'], $m['month'])] ?? 0)));
        $usage = $withOpname ? null : $since(OperasiPemakaianBbm::query()->whereIn('unit_id', $unitIds))->get(['month', 'year', 'grand_total_liter']);
        $bbmOut = array_map(fn (array $m): float => round(($usage === null
            ? (float) $units->sum(fn (Unit $unit): float => $ofMonth("pakai-{$unit->id}", $m, fn (): float => (float) array_sum($this->fuel->usage($unit, $m['month'], $m['year'], true)['by_fuel'])))
            : (float) $usage->where('month', $m['month'])->where('year', $m['year'])->sum('grand_total_liter')) / 1000, 2), $months);
        $this->finished->keep();

        $stock = $this->stockRows($units, $period->end);
        $critical = array_values(array_filter($stock, fn (array $row): bool => $row['critical']));
        usort($critical, fn (array $a, array $b): int => ($a['stock'] - $a['min']) <=> ($b['stock'] - $b['min']));

        return [
            'kpis' => [
                DashboardSupport::kpi('nilai', 'Nilai Persediaan', round(array_sum(array_column($stock, 'value')), 2), null, 'rupiah', 'up'),
                DashboardSupport::kpi('item', 'Item Material', count($stock), null, 'number', 'up'),
                DashboardSupport::kpi('kritis', 'Stok Kritis', count($critical), 'item', 'number', 'down'),
                DashboardSupport::kpi('bbm', 'Penerimaan BBM', $bbmIn['value'], 'kL', 'decimal', 'up', $bbmIn['previous'], $bbmIn['trend']),
                DashboardSupport::kpi('pelumas', 'Penerimaan Pelumas', $pelumasIn['value'], 'L', 'number', 'up', $pelumasIn['previous'], $pelumasIn['trend']),
            ],
            'tanks' => $this->tanks($units, $withOpname ? $this->measuredTanks($units, $period->end) : [], $period),
            'fuel_flow' => [
                'labels' => array_column($months, 'label'),
                'series' => [
                    ['name' => 'Penerimaan (kL)', 'values' => $bbmIn['trend']],
                    ['name' => 'Pemakaian (kL)', 'values' => $bbmOut],
                ],
            ],
            'category' => [
                ['label' => 'Aman', 'value' => count(array_filter($stock, fn (array $row): bool => ! $row['critical']))],
                ['label' => 'Di Bawah ROP', 'value' => count(array_filter($critical, fn (array $row): bool => $row['stock'] > 0))],
                ['label' => 'Habis', 'value' => count(array_filter($critical, fn (array $row): bool => $row['stock'] <= 0))],
            ],
            'critical' => array_map(fn (array $row): array => array_intersect_key($row, array_flip(['code', 'name', 'unit', 'stock', 'min', 'uom'])), array_slice($critical, 0, 10)),
        ];
    }

    /**
     * @param  array{value: float|int, previous: float|int, trend: list<float|int>}  $figures
     * @return array{value: float, previous: float, trend: list<float>}
     */
    private function rounded(array $figures, int $per = 1): array
    {
        $round = fn (float|int $amount): float => round($amount / $per, 2);

        return ['value' => $round($figures['value']), 'previous' => $round($figures['previous']), 'trend' => array_map($round, $figures['trend'])];
    }

    /**
     * Penerimaan pelumas of the Opname Pelumas, for the units and months
     * without a Persediaan Pelumas (of their own or of their TL).
     *
     * @param  Collection<int, Unit>  $units
     * @param  list<array{month: int, year: int, label: string}>  $months
     * @param  Collection<int, OperasiPersediaan>  $persediaan  the Persediaan Pelumas of these months
     * @return array<string, float> {@see DashboardSupport::key()} => amount
     */
    private function pelumasReceived(Collection $units, array $months, Collection $persediaan): array
    {
        $since = Carbon::create($months[0]['year'], $months[0]['month'], 1);
        $filled = OperatorOpname::query()->whereIn('unit_id', $units->modelKeys())->where('jenis', OpnameJenis::Pelumas)
            ->whereDate('tanggal', '>=', $since->toDateString())
            ->get(['unit_id', 'tanggal'])
            ->map(fn (OperatorOpname $opname): string => $opname->unit_id.'|'.DashboardSupport::key($opname->tanggal->year, $opname->tanggal->month))
            ->unique()->flip();
        $heads = UlReportScope::sheetHeads($units->modelKeys());
        $received = [];

        foreach ($units as $unit) {
            foreach ($months as $m) {
                $key = DashboardSupport::key($m['year'], $m['month']);
                $typed = $persediaan->whereIn('unit_id', [$unit->id, $heads[$unit->id]['tl'] ?? $unit->id])
                    ->where('month', $m['month'])->where('year', $m['year'])->isNotEmpty();

                if (! $typed && $filled->has("{$unit->id}|{$key}")) {
                    foreach ($this->pelumasOpname->stock($unit, $m['month'], $m['year']) as $stock) {
                        $received[$key] = ($received[$key] ?? 0) + array_sum($stock['penerimaan']);
                    }
                }
            }
        }

        return $received;
    }

    /**
     * The liter measured in each tank by the unit's latest Opname BBM.
     *
     * @param  Collection<int, Unit>  $units
     * @return array<int, array<int, float>> unit id => tank id => liter
     */
    private function measuredTanks(Collection $units, Carbon $now): array
    {
        $measured = [];
        $opnames = OperatorOpname::query()->whereIn('unit_id', $units->modelKeys())->where('jenis', OpnameJenis::Bbm)
            ->whereDate('tanggal', '<=', $now->toDateString())
            ->whereDate('tanggal', '>', $now->copy()->subDays(self::TANK_OPNAME_DAYS)->toDateString())
            ->orderByDesc('tanggal')
            ->get(['unit_id', 'tanggal', 'data']);

        foreach ($opnames as $opname) {
            if (isset($measured[$opname->unit_id])) {
                continue;
            }

            foreach ($opname->data ?? [] as $rows) {
                foreach ((array) $rows as $key => $row) {
                    if (str_starts_with((string) $key, 't') && is_numeric($row['liter'] ?? null)) {
                        $measured[$opname->unit_id][(int) substr((string) $key, 1)] = (float) $row['liter'];
                    }
                }
            }
        }

        return $measured;
    }

    /**
     * The material rows of each unit's latest Kondisi Stok (up to this month).
     *
     * @param  Collection<int, Unit>  $units
     * @return list<array{code: string, name: string, unit: string, stock: float, min: float, uom: string, value: float, critical: bool}>
     */
    private function stockRows(Collection $units, Carbon $now): array
    {
        $rows = [];

        foreach ($units as $unit) {
            $latest = LogistikFormRow::query()
                ->where('unit_id', $unit->id)->where('form', self::STOCK_FORM)
                ->where(fn ($q) => $q->where('year', '<', $now->year)->orWhere(fn ($q2) => $q2->where('year', $now->year)->where('month', '<=', $now->month)))
                ->orderByDesc('year')->orderByDesc('month')
                ->first(['year', 'month']);
            if ($latest === null) {
                continue;
            }

            $saved = LogistikFormRow::query()->where('unit_id', $unit->id)->where('form', self::STOCK_FORM)
                ->where('year', $latest->year)->where('month', $latest->month)->orderBy('sort_order')->get(['data']);

            foreach ($saved as $row) {
                $data = $row->data ?? [];
                $name = trim((string) ($data['nama'] ?? ''));
                if ($name === '') {
                    continue;
                }

                $number = fn (string $key): float => is_numeric($data[$key] ?? null) ? (float) $data[$key] : 0.0;
                $stock = $number('stok_awal') + $number('material_masuk') - $number('material_keluar');
                $rop = $number('pemakaian_rata') * $number('ilt') + $number('safety_stock');
                $moving = $number('stok_awal') > 0 || $number('material_masuk') > 0 || $number('material_keluar') > 0 || $number('pemakaian_rata') > 0;

                $rows[] = [
                    'code' => trim((string) ($data['kode_material'] ?? '')) ?: trim((string) ($data['stock_code'] ?? '')) ?: '—',
                    'name' => $name,
                    'unit' => $unit->name,
                    'stock' => round($stock, 2),
                    'min' => round($rop, 2),
                    'uom' => trim((string) ($data['satuan'] ?? '')),
                    'value' => round(max(0, $stock) * $number('harga_satuan'), 2),
                    'critical' => $moving && $stock <= $rop,
                ];
            }
        }

        return $rows;
    }

    /**
     * Fill level of each unit's active fuel tanks: the liter of the tanks
     * measured in its Opname BBM ÷ their capacity (Data Master), else the saldo
     * akhir of its latest Persediaan Bahan Bakar ÷ the capacity of all tanks.
     * A closed period shows the level at its end.
     *
     * @param  Collection<int, Unit>  $units
     * @param  array<int, array<int, float>>  $measured  {@see self::measuredTanks()}
     * @return list<array{label: string, value: int, capacity: float}>
     */
    private function tanks(Collection $units, array $measured, DashboardPeriod $period): array
    {
        $capacity = FuelTank::query()->whereIn('unit_id', $units->pluck('id'))->where('is_active', true)->where('capacity_liter', '>', 0)
            ->get(['id', 'unit_id', 'capacity_liter'])->toBase()->groupBy('unit_id')
            ->map(fn ($tanks) => $tanks->mapWithKeys(fn (FuelTank $tank): array => [$tank->id => (float) $tank->capacity_liter]));
        $rows = [];

        foreach ($units as $unit) {
            $tanks = $capacity[$unit->id] ?? collect();
            $opname = array_intersect_key($measured[$unit->id] ?? [], $tanks->all());
            $liter = (float) ($opname === [] ? $tanks : $tanks->only(array_keys($opname)))->sum();
            if ($liter <= 0) {
                continue;
            }

            $stock = $opname !== [] ? array_sum($opname) : array_sum(array_map('floatval', (array) (OperasiPersediaan::query()
                ->where('unit_id', $unit->id)->where('jenis', PersediaanJenis::Bbm)
                ->when($period->closed, fn ($query) => $query->where(fn ($q) => $q->where('year', '<', $period->end->year)->orWhere(fn ($q2) => $q2->where('year', $period->end->year)->where('month', '<=', $period->end->month))))
                ->orderByDesc('year')->orderByDesc('month')->value('closing') ?? [])));

            $rows[] = [
                'label' => $unit->name,
                'value' => (int) max(0, min(100, round($stock / $liter * 100))),
                'capacity' => round($liter / 1000, 1),
            ];
        }

        return $rows;
    }
}
