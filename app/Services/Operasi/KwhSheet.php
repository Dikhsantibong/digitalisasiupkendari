<?php

namespace App\Services\Operasi;

use App\Enums\CalibrationFactorType;
use App\Models\DailyEngineReport;
use App\Models\Machine;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * The kWh sheets of Operasi, all read from one input — the daily
 * kWh meter stands per mesin (Stand kWh Harian, stored on DailyEngineReport):
 *
 * - Stand kWh Harian: per day the PROD and PS stands (awal = yesterday's
 *   akhir), Produksi, Pemakaian Sendiri and kWh Nett;
 * - Stand kWh Meter untuk Transfer Pricing: the month's opening / closing
 *   stand per mesin of the PROD meter (hal 1) and the PS meter (hal 2);
 * - Energi Dibangkit (kWh Nett) and Energi Pemakaian Sendiri per day, with
 *   the machines grouped by merk.
 * - kWh Rekap: kWh produksi, kWh PS and kWh netto side by side;
 * - SFC and SFC Netto: liter BBM (every jenis BBM of the unit, Pemakaian
 *   Bahan Bakar) per kWh produksi / per kWh netto.
 *
 * kWh = (akhir − awal) × faktor koreksi (kalibrasi kWh) × faktor kali of the
 * meter (Master Mesin), computed by {@see OperasiCalculator}.
 */
class KwhSheet
{
    public function __construct(
        private readonly OperasiCalculator $calculator,
        private readonly UnitFuelTypes $fuels,
        private readonly KwhOpname $kwhOpname,
        private readonly PemakaianBbmSheet $bbm,
    ) {}

    /**
     * @return Collection<int, Machine>
     */
    public function machines(Unit $unit): Collection
    {
        return Machine::query()->where('unit_id', $unit->id)->where('is_active', true)->orderBy('name')->get();
    }

    /**
     * @return array{id: int, name: string, merk: string|null, type: string|null, serial_number: string|null}
     */
    public function machineInfo(Machine $machine): array
    {
        return [
            'id' => $machine->id,
            'name' => $machine->name,
            'merk' => Machine::resolveMerk($machine->merk, $machine->name),
            'type' => $machine->type,
            'serial_number' => $machine->serial_number,
        ];
    }

    /**
     * Stand kWh Harian of every active machine.
     *
     * @return list<array{
     *     machine: array{id: int, name: string, merk: string|null, type: string|null, serial_number: string|null},
     *     faktor_koreksi: float, faktor_kali_produksi: float, faktor_kali_ps: float,
     *     stand_awal_produksi: float|null, stand_awal_ps: float|null,
     *     stand_akhir_produksi: float|null, stand_akhir_ps: float|null,
     *     has_previous: bool,
     *     rows: list<array{day: int, produksi_awal: float|null, produksi_akhir: float|null, produksi: float|null, ps_awal: float|null, ps_akhir: float|null, ps: float|null, nett: float|null}>,
     *     totals: array{produksi: float, ps: float, nett: float}
     * }>
     */
    public function harian(Unit $unit, int $month, int $year): array
    {
        return OperasiBookMemo::remember(
            'kwh-harian:'.OperasiBookMemo::scopeKey($unit, $month, $year),
            function () use ($unit, $month, $year): array {
                $startOfMonth = Carbon::create($year, $month, 1)->startOfDay();
                $machines = $this->machines($unit);
                $opnameByMachine = $this->kwhOpname->forMachines($machines, $month, $year);

                return $machines->map(function (Machine $machine) use ($month, $year, $startOfMonth, $opnameByMachine): array {
                    $grid = $this->calculator->buildDailyEngineGrid($machine, $month, $year);
                    $opname = $opnameByMachine[$machine->id] ?? [
                        'prev_closing' => ['produksi' => null, 'ps' => null],
                        'first_awal' => ['produksi' => null, 'ps' => null],
                        'daily' => [],
                        'lokasi' => ['produksi' => null, 'ps' => null],
                    ];

                    $faktorKoreksi = $this->calculator->factorFor($machine, CalibrationFactorType::Kwh, $year, $month);
                    $fkProduksi = (float) $machine->kwh_faktor_kali_produksi ?: 1.0;
                    $fkPs = (float) $machine->kwh_faktor_kali_ps ?: 1.0;

                    $prevReportProd = $this->previousKwhStand($machine->id, $startOfMonth->toDateString(), 'kwh_produksi_stand_akhir');
                    $prevReportPs = $this->previousKwhStand($machine->id, $startOfMonth->toDateString(), 'kwh_pakai_sendiri_stand_akhir');
                    $hasPrevReport = $prevReportProd !== null || $prevReportPs !== null;
                    $hasPrevOpname = $opname['prev_closing']['produksi'] !== null || $opname['prev_closing']['ps'] !== null;

                    $prevProduksi = $prevReportProd ?? $opname['prev_closing']['produksi'] ?? $opname['first_awal']['produksi'];
                    $prevPs = $prevReportPs ?? $opname['prev_closing']['ps'] ?? $opname['first_awal']['ps'];
                    $syncedFromOpname = ($prevReportProd === null && ($opname['prev_closing']['produksi'] !== null || $opname['first_awal']['produksi'] !== null))
                        || ($prevReportPs === null && ($opname['prev_closing']['ps'] !== null || $opname['first_awal']['ps'] !== null));

                    $rows = [];
                    $lastProduksi = null;
                    $lastPs = null;

                    foreach ($grid['rows'] as $row) {
                        $day = (int) $row['day'];
                        $opDay = $opname['daily'][$day] ?? null;

                        $reportProdAkhir = $this->number($row['kwh_produksi_stand_akhir']);
                        $reportPsAkhir = $this->number($row['kwh_pakai_sendiri_stand_akhir']);

                        $produksiAkhir = $reportProdAkhir;
                        if ($produksiAkhir === null && $opDay !== null && $opDay['produksi_akhir'] !== null) {
                            $produksiAkhir = $opDay['produksi_akhir'];
                            $syncedFromOpname = true;
                        }

                        $psAkhir = $reportPsAkhir;
                        if ($psAkhir === null && $opDay !== null && $opDay['ps_akhir'] !== null) {
                            $psAkhir = $opDay['ps_akhir'];
                            $syncedFromOpname = true;
                        }

                        $produksiAwal = $prevProduksi;
                        if ($produksiAwal === null && $reportProdAkhir === null && $opDay !== null && $opDay['produksi_awal'] !== null) {
                            $produksiAwal = $opDay['produksi_awal'];
                            $syncedFromOpname = true;
                        }

                        $psAwal = $prevPs;
                        if ($psAwal === null && $reportPsAkhir === null && $opDay !== null && $opDay['ps_awal'] !== null) {
                            $psAwal = $opDay['ps_awal'];
                            $syncedFromOpname = true;
                        }

                        $produksi = $produksiAkhir === null || $produksiAwal === null
                            ? null
                            : round(($produksiAkhir - $produksiAwal) * $faktorKoreksi * $fkProduksi, 2);
                        $ps = $psAkhir === null || $psAwal === null
                            ? null
                            : round(($psAkhir - $psAwal) * $faktorKoreksi * $fkPs, 2);

                        $rows[] = [
                            'day' => $day,
                            'produksi_awal' => $produksiAwal,
                            'produksi_akhir' => $produksiAkhir,
                            'produksi' => $produksi,
                            'ps_awal' => $psAwal,
                            'ps_akhir' => $psAkhir,
                            'ps' => $ps,
                            'nett' => $produksi === null && $ps === null ? null : round(($produksi ?? 0) - ($ps ?? 0), 2),
                        ];

                        $prevProduksi = $produksiAkhir ?? $prevProduksi;
                        $prevPs = $psAkhir ?? $prevPs;
                        $lastProduksi = $produksiAkhir ?? $lastProduksi;
                        $lastPs = $psAkhir ?? $lastPs;
                    }

                    $produksiTotal = round(array_sum(array_map(fn (array $r): float => (float) $r['produksi'], $rows)), 2);
                    $psTotal = round(array_sum(array_map(fn (array $r): float => (float) $r['ps'], $rows)), 2);
                    $first = $rows[0] ?? null;

                    return [
                        'machine' => $this->machineInfo($machine),
                        'faktor_koreksi' => $faktorKoreksi,
                        'faktor_kali_produksi' => $fkProduksi,
                        'faktor_kali_ps' => $fkPs,
                        'stand_awal_produksi' => $first['produksi_awal'] ?? null,
                        'stand_awal_ps' => $first['ps_awal'] ?? null,
                        'stand_akhir_produksi' => $lastProduksi ?? ($first['produksi_awal'] ?? null),
                        'stand_akhir_ps' => $lastPs ?? ($first['ps_awal'] ?? null),
                        'has_previous' => $hasPrevReport || $hasPrevOpname,
                        'synced_from_opname' => $syncedFromOpname,
                        'lokasi_produksi' => $opname['lokasi']['produksi'],
                        'lokasi_ps' => $opname['lokasi']['ps'],
                        'rows' => $rows,
                        'totals' => ['produksi' => $produksiTotal, 'ps' => $psTotal, 'nett' => round($produksiTotal - $psTotal, 2)],
                    ];
                })->values()->all();
            },
        );
    }

    /**
     * Stand kWh Meter untuk Transfer Pricing: hal 1 (meter produksi) and
     * hal 2 (meter pemakaian sendiri). Hasil akhir is (stand akhir − stand
     * awal) × faktor kali, null when a stand is missing.
     *
     * @param  list<array<string, mixed>>|null  $harian
     * @return array{produksi: list<array<string, mixed>>, ps: list<array<string, mixed>>, total_produksi: float, total_ps: float}
     */
    public function transferPricing(Unit $unit, int $month, int $year, ?array $harian = null): array
    {
        $harian ??= $this->harian($unit, $month, $year);
        // Hasil akhir = (stand akhir − stand awal) × faktor kali of the meter; no kalibrasi factor.
        $line = fn (array $sheet, string $meter): array => [
            ...$sheet['machine'],
            'lokasi' => $sheet["lokasi_{$meter}"] ?? $sheet['machine']['name'],
            'stand_awal' => $sheet["stand_awal_{$meter}"],
            'stand_akhir' => $sheet["stand_akhir_{$meter}"],
            'faktor_kali' => $sheet["faktor_kali_{$meter}"],
            'hasil' => $sheet["stand_awal_{$meter}"] === null || $sheet["stand_akhir_{$meter}"] === null
                ? null
                : round(($sheet["stand_akhir_{$meter}"] - $sheet["stand_awal_{$meter}"]) * $sheet["faktor_kali_{$meter}"], 2),
        ];

        $produksi = array_map(fn (array $sheet): array => $line($sheet, 'produksi'), $harian);
        $ps = array_map(fn (array $sheet): array => $line($sheet, 'ps'), $harian);

        return [
            'produksi' => $produksi,
            'ps' => $ps,
            'total_produksi' => round(array_sum(array_column($produksi, 'hasil')), 2),
            'total_ps' => round(array_sum(array_column($ps, 'hasil')), 2),
        ];
    }

    /**
     * Energi Dibangkit (kWh Nett, `nett`) or Energi Pemakaian Sendiri (`ps`)
     * per day, machines grouped by merk with a JUMLAH per merk.
     *
     * @param  'produksi'|'nett'|'ps'  $field
     * @param  list<array<string, mixed>>|null  $harian
     * @return array{
     *     groups: list<array{merk: string, machines: list<array<string, mixed>>, totals_by_day: array<int, float>, total: float}>,
     *     values: array<int, array<int, float>>,
     *     totals_by_machine: array<int, float>,
     *     totals_by_day: array<int, float>,
     *     grand_total: float,
     *     days_in_month: int
     * }
     */
    public function energi(Unit $unit, int $month, int $year, string $field, ?array $harian = null): array
    {
        $harian ??= $this->harian($unit, $month, $year);
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        $values = [];
        foreach ($harian as $sheet) {
            foreach ($sheet['rows'] as $row) {
                $values[$sheet['machine']['id']][$row['day']] = (float) ($row[$field] ?? 0);
            }
        }

        $groups = collect($harian)
            ->groupBy(fn (array $sheet): string => strtoupper(trim((string) ($sheet['machine']['merk'] ?? ''))) ?: 'MESIN')
            ->map(function ($sheets, string $merk) use ($values, $daysInMonth): array {
                $ids = $sheets->pluck('machine.id')->all();
                $byDay = [];
                for ($day = 1; $day <= $daysInMonth; $day++) {
                    $byDay[$day] = round(array_sum(array_map(fn (int $id): float => $values[$id][$day] ?? 0.0, $ids)), 2);
                }

                return [
                    'merk' => $merk,
                    'machines' => $sheets->pluck('machine')->values()->all(),
                    'totals_by_day' => $byDay,
                    'total' => round(array_sum($byDay), 2),
                ];
            })
            ->values()
            ->all();

        $totalsByDay = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $totalsByDay[$day] = round(array_sum(array_map(fn (array $group): float => $group['totals_by_day'][$day], $groups)), 2);
        }

        return [
            'groups' => $groups,
            'values' => $values,
            'totals_by_machine' => array_map(fn (array $row): float => round(array_sum($row), 2), $values),
            'totals_by_day' => $totalsByDay,
            'grand_total' => round(array_sum($totalsByDay), 2),
            'days_in_month' => $daysInMonth,
        ];
    }

    /**
     * kWh Rekap: per tanggal and mesin (grouped by merk) the kWh produksi,
     * the kWh pemakaian sendiri and the kWh netto (produksi − PS), all from
     * Stand kWh Harian.
     *
     * @return array{
     *     groups: list<array{merk: string, machines: list<array<string, mixed>>}>,
     *     blocks: list<array{key: string, title: string, values: array<int, array<int, float>>, totals_by_machine: array<int, float>, totals_by_day: array<int, float>, grand_total: float}>,
     *     days_in_month: int
     * }
     */
    public function rekap(Unit $unit, int $month, int $year): array
    {
        $harian = $this->harian($unit, $month, $year);
        $blocks = [];
        $groups = [];

        foreach (['produksi' => 'kWh', 'ps' => 'kWh PS', 'nett' => 'kWh Netto'] as $field => $title) {
            $energi = $this->energi($unit, $month, $year, $field, $harian);
            $groups = array_map(fn (array $group): array => ['merk' => $group['merk'], 'machines' => $group['machines']], $energi['groups']);
            $blocks[] = [
                'key' => $field,
                'title' => $title,
                'values' => $energi['values'],
                'totals_by_machine' => $energi['totals_by_machine'],
                'totals_by_day' => $energi['totals_by_day'],
                'grand_total' => $energi['grand_total'],
            ];
        }

        return [
            'groups' => $groups,
            'blocks' => $blocks,
            'days_in_month' => Carbon::create($year, $month, 1)->daysInMonth,
        ];
    }

    /**
     * Spesifik Fuel Consumption (liter/kWh) per mesin per tanggal: the liters
     * of every jenis BBM of the unit ({@see UnitFuelTypes}, Pemakaian Bahan
     * Bakar) divided by the kWh produksi (SFC) or the kWh netto (SFC Netto) of
     * Stand kWh Harian; 0 when that kWh is not positive. A day's TOTAL, a
     * machine's JMH and the unit figure divide the summed liters by the
     * summed kWh.
     *
     * @param  'produksi'|'nett'  $basis
     * @return array{
     *     groups: list<array{merk: string, machines: list<array<string, mixed>>}>,
     *     fuels: list<array{code: string, name: string}>,
     *     values: array<int, array<int, float>>,
     *     totals_by_machine: array<int, float>,
     *     totals_by_day: array<int, float>,
     *     grand_total: float,
     *     days_in_month: int
     * }
     */
    public function sfc(Unit $unit, int $month, int $year, string $basis): array
    {
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $energi = $this->energi($unit, $month, $year, $basis);
        $fuels = array_map(fn (array $fuel): array => ['code' => $fuel['code'], 'name' => $fuel['name']], $this->fuels->forUnit($unit));
        $readings = $this->bbm->effectiveReadings($unit, $month, $year)['readings'];
        $machineIds = array_merge(...array_map(fn (array $group): array => array_column($group['machines'], 'id'), $energi['groups'] ?: [['machines' => []]]));
        $ratio = fn (float $liter, float $kwh): float => $kwh > 0 ? round($liter / $kwh, 4) : 0.0;

        $liters = [];
        foreach ($machineIds as $machineId) {
            for ($day = 1; $day <= $daysInMonth; $day++) {
                $liters[$machineId][$day] = array_sum(array_map(fn (array $fuel): float => (float) ($readings["{$fuel['code']}_{$machineId}"][$day] ?? $readings["{$fuel['code']}_{$machineId}"][(string) $day] ?? 0), $fuels));
            }
        }

        $values = [];
        $totalsByMachine = [];
        foreach ($machineIds as $machineId) {
            for ($day = 1; $day <= $daysInMonth; $day++) {
                $values[$machineId][$day] = $ratio($liters[$machineId][$day], (float) ($energi['values'][$machineId][$day] ?? 0));
            }
            $totalsByMachine[$machineId] = $ratio(array_sum($liters[$machineId]), array_sum(array_map('floatval', $energi['values'][$machineId] ?? [])));
        }

        $totalsByDay = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $dayLiter = array_sum(array_map(fn (int $id): float => $liters[$id][$day], $machineIds));
            $totalsByDay[$day] = $ratio($dayLiter, (float) $energi['totals_by_day'][$day]);
        }

        return [
            'groups' => array_map(fn (array $group): array => ['merk' => $group['merk'], 'machines' => $group['machines']], $energi['groups']),
            'fuels' => $fuels,
            'values' => $values,
            'totals_by_machine' => $totalsByMachine,
            'totals_by_day' => $totalsByDay,
            'grand_total' => $ratio(array_sum(array_map('array_sum', $liters)), (float) $energi['grand_total']),
            'days_in_month' => $daysInMonth,
        ];
    }

    private function previousKwhStand(int $machineId, string $beforeDate, string $column): ?float
    {
        $value = DailyEngineReport::query()
            ->where('engine_id', $machineId)
            ->whereDate('report_date', '<', $beforeDate)
            ->whereNotNull($column)
            ->orderByDesc('report_date')
            ->value($column);

        return $value === null ? null : (float) $value;
    }

    private function number(mixed $value): ?float
    {
        return $value === null || $value === '' ? null : (float) $value;
    }
}
