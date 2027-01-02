<?php

namespace App\Services\Dashboard;

use App\Enums\JamMesinJenis;
use App\Enums\MesinHarianJenis;
use App\Enums\PersediaanJenis;
use App\Models\Machine;
use App\Models\OperasiPemakaianBbm;
use App\Models\OperasiPemakaianPelumas;
use App\Models\Unit;
use App\Services\Operasi\JamMesinSheet;
use App\Services\Operasi\KinerjaMesinSheet;
use App\Services\Operasi\KinerjaTermalSheet;
use App\Services\Operasi\KwhSheet;
use App\Services\Operasi\MesinHarianSheet;
use App\Services\Operasi\PelumasOpname;
use App\Services\Operasi\PemakaianPelumasSheet;
use App\Services\Operasi\PersediaanSheet;
use App\Services\Reports\UlReportScope;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * The Operasi section of the dashboard, read from the Operasi
 * sheets of the visible units (PRD.md §10.1): Stand kWh Harian (kWh produksi /
 * PS / netto), Beban Tertinggi, Tara Kalor, Pemakaian Bahan Bakar (SFC netto =
 * liter ÷ kWh netto), Jam Pembangkit, Persediaan Bahan Bakar, Pemakaian
 * Pelumas, Kinerja Unit Mesin (daya mampu) and Data Kinerja Pembangkit Termal
 * (EAF, EFOR, CF). Nothing is estimated: a sheet not filled counts as zero.
 *
 * The Laporan UL asks for the figures `withOpname` (user, 2026-12-28), and since
 * 2026-12-29 so does the dashboard: the BBM and pelumas nobody typed in then
 * come from the operators' Opname and the tara kalor is computed, as in the
 * Laporan Operasi. The Resume Bulanan keeps what was typed.
 *
 * `checked` is the dashboard only: a stand typed wrong is left out and named
 * ({@see FuelFigures}), and a daya that Data Master holds in MW is read in kW.
 */
class OperasiDashboard
{
    /** Performance targets of the gauges (percent). */
    public const TARGETS = ['eaf' => 90.0, 'efor' => 5.0, 'cf' => 60.0];

    /** @var array<string, mixed> figures already read `withOpname`: the Laporan UL asks them for the UL and again per unit */
    private array $read = [];

    /** The dashboard only ({@see DashboardPeriod}): months that are over come from {@see FinishedMonths}. */
    private bool $keeps = false;

    public function __construct(
        private readonly KwhSheet $kwh,
        private readonly MesinHarianSheet $mesin,
        private readonly JamMesinSheet $jam,
        private readonly KinerjaMesinSheet $kinerja,
        private readonly KinerjaTermalSheet $termal,
        private readonly PersediaanSheet $persediaan,
        private readonly PemakaianPelumasSheet $pelumas,
        private readonly FuelFigures $fuel,
        private readonly PelumasOpname $pelumasOpname,
        private readonly FinishedMonths $finished,
    ) {}

    /**
     * @param  Collection<int, Unit>  $units
     * @param  Carbon|DashboardPeriod  $now  a month by a date in it (the reports), or the period of the dashboard
     * @param  list<array{code: string, name: string}>  $fuels  jenis BBM of the visible units (master)
     * @param  list<string>  $lubricants  jenis pelumas of the visible units (master)
     * @param  bool  $withOpname  inside {@see UlReportScope::withSheetsOf()} the units
     * @param  bool  $checked  leave out the stands typed wrong and read a daya in MW as kW
     * @return array<string, mixed>
     */
    public function build(Collection $units, Carbon|DashboardPeriod $now, array $fuels, array $lubricants, bool $withOpname = false, bool $checked = false): array
    {
        $this->keeps = $now instanceof DashboardPeriod;
        $period = DashboardPeriod::of($now);
        $months = $period->months();
        $filled = $this->withInput($months);
        $trend = $this->withInput($period->trend());
        $previous = $this->withInput($period->previous());

        $current = [];
        $last = [];
        foreach ($units as $unit) {
            $current[$unit->id] = $this->energyOf($unit, $filled, $withOpname, $checked);
            $last[$unit->id] = $this->energyOf($unit, $previous, $withOpname, $checked);
        }
        $this->finished->keep();

        $daily = $this->daily($current, $period);
        ['nett' => $nettDaily, 'ps' => $psDaily, 'beban' => $bebanDaily, 'produksi' => $prodDaily] = $daily;

        $totals = $this->totals($current);
        $lastTotals = $this->totals($last);

        $performance = [];
        foreach ($units as $unit) {
            $performance[$unit->id] = $this->performanceOf(array_map(fn (array $m): array => $this->performance($unit, $m, $withOpname, $checked), $filled === [] ? [end($months)] : $filled));
        }
        $this->finished->keep();
        $operating = array_filter($performance, fn (array $row): bool => $row['operating']);
        $average = fn (string $field): float => $operating === [] ? 0.0 : round(array_sum(array_column($operating, $field)) / count($operating), 2);

        $section = [
            'kpis' => [
                DashboardSupport::kpi('netto', 'Produksi kWh Netto', round($totals['nett'] / 1000, 2), 'MWh', 'decimal', 'up', round($lastTotals['nett'] / 1000, 2), $nettDaily),
                DashboardSupport::kpi('ps', 'Pemakaian Sendiri', $totals['ps_percent'], '%', 'decimal', 'down', $lastTotals['ps_percent'], array_map(fn (float $ps, float $prod): float => $prod > 0 ? round($ps / $prod * 100, 2) : 0.0, $psDaily, $prodDaily)),
                DashboardSupport::kpi('beban', 'Beban Tertinggi', round($totals['beban'] / 1000, 2), 'MW', 'decimal', 'up', round($lastTotals['beban'] / 1000, 2), $bebanDaily),
                DashboardSupport::kpi('sfc', 'SFC Netto', $totals['sfc'], 'L/kWh', 'decimal3', 'down', $lastTotals['sfc']),
                DashboardSupport::kpi('tara_kalor', 'Tara Kalor', $totals['tara_kalor'], 'kCal/kWh', 'number', 'down', $lastTotals['tara_kalor']),
            ],
            'daily' => [
                'labels' => $daily['labels'],
                'series' => [
                    ['name' => 'kWh Netto (MWh)', 'values' => $nettDaily],
                    ['name' => 'Pemakaian Sendiri (MWh)', 'values' => $psDaily],
                    ['name' => 'Beban Tertinggi (MW)', 'values' => $bebanDaily],
                ],
            ],
            'jam_mesin' => $this->jamMesin($units, $filled),
            'gauges' => [
                ['label' => 'EAF', 'value' => $average('eaf'), 'target' => self::TARGETS['eaf'], 'good' => 'up'],
                ['label' => 'EFOR', 'value' => $average('efor'), 'target' => self::TARGETS['efor'], 'good' => 'down'],
                ['label' => 'CF', 'value' => $average('cf'), 'target' => self::TARGETS['cf'], 'good' => 'up'],
            ],
            'fuels' => $this->fuelStock($units, $filled, $fuels, $withOpname, $checked),
            'fuel_monthly' => $this->fuelMonthly($units, $period->trend(), $trend, $fuels, $withOpname, $checked),
            'left_out' => $checked ? $this->leftOut($units, $trend) : [],
            'pelumas' => $this->lubricants($units, $filled, $lubricants, $withOpname),
            'units' => $units->map(fn (Unit $unit): array => [
                'unit' => $unit->name,
                'daya_mampu' => $performance[$unit->id]['daya_mampu'],
                'beban_puncak' => round($current[$unit->id]['beban'] / 1000, 2),
                'produksi' => round($current[$unit->id]['nett'] / 1000, 2),
                'sfc' => $current[$unit->id]['nett'] > 0 ? round($current[$unit->id]['liter'] / $current[$unit->id]['nett'], 3) : 0.0,
                'tara_kalor' => $current[$unit->id]['tara_kalor'],
                'eaf' => $performance[$unit->id]['operating'] ? $performance[$unit->id]['eaf'] : null,
                'status' => $unit->status->label(),
                'status_tone' => $unit->status->tone(),
            ])->values()->all(),
        ];
        $this->finished->keep();

        return $section;
    }

    /**
     * The months read for the figures: the dashboard skips those without any input.
     *
     * @param  list<array{month: int, year: int, label: string}>  $months
     * @return list<array{month: int, year: int, label: string}>
     */
    private function withInput(array $months): array
    {
        return $this->keeps
            ? array_values(array_filter($months, fn (array $m): bool => $this->finished->hasInput($m['month'], $m['year'])))
            : $months;
    }

    /**
     * @template T
     *
     * @param  array{month: int, year: int}  $month
     * @param  Closure(): T  $read
     * @return T
     */
    private function ofMonth(string $key, array $month, Closure $read): mixed
    {
        return $this->keeps ? $this->finished->remember($key, $month['month'], $month['year'], $read) : $read();
    }

    /**
     * The bars of the energy chart (MWh, MW): a month per day, up to today in
     * the running month; a year per month, its beban the highest day.
     *
     * @param  array<int, array<string, mixed>>  $byUnit  {@see self::energyOf()}
     * @return array{labels: list<string>, nett: list<float>, ps: list<float>, beban: list<float>, produksi: list<float>}
     */
    private function daily(array $byUnit, DashboardPeriod $period): array
    {
        $months = $period->months();
        $days = array_map(fn (array $m): array => range(1, $period->yearly ? 31 : $period->end->day), $months);
        $ofDay = fn (string $field, array $m, int $day): float => array_sum(array_map(
            fn (array $unit): float => (float) ($unit[$field][$this->dayKey($m, $day)] ?? 0),
            $byUnit,
        ));

        if (! $period->yearly) {
            $series = fn (string $field): array => array_map(fn (int $day): float => round($ofDay($field, $months[0], $day) / 1000, 2), $days[0]);
        } else {
            $series = function (string $field) use ($months, $days, $ofDay): array {
                return array_map(function (array $m, array $ofMonth) use ($field, $ofDay): float {
                    $amounts = array_map(fn (int $day): float => $ofDay($field, $m, $day), $ofMonth);

                    return round(($field === 'beban_by_day' ? max($amounts) : array_sum($amounts)) / 1000, 2);
                }, $months, $days);
            };
        }

        return [
            'labels' => $period->yearly ? array_column($months, 'label') : array_map('strval', $days[0]),
            'nett' => $series('nett_by_day'),
            'ps' => $series('ps_by_day'),
            'beban' => $series('beban_by_day'),
            'produksi' => $series('produksi_by_day'),
        ];
    }

    /**
     * @param  array{month: int, year: int}  $month
     */
    private function dayKey(array $month, int $day): string
    {
        return DashboardSupport::key($month['year'], $month['month']).'-'.$day;
    }

    /**
     * The energy of one unit over the months: amounts added up, the highest
     * beban, and the average tara kalor of the months that have one.
     *
     * @param  list<array{month: int, year: int, label: string}>  $months
     * @return array{produksi: float, ps: float, nett: float, beban: float, tara_kalor: float, liter: float, produksi_by_day: array<string, float>, ps_by_day: array<string, float>, nett_by_day: array<string, float>, beban_by_day: array<string, float>}
     */
    private function energyOf(Unit $unit, array $months, bool $withOpname, bool $checked): array
    {
        $perMonth = array_map(fn (array $m): array => $this->energy($unit, $m, $withOpname, $checked), $months);
        $sum = fn (string $field): float => (float) array_sum(array_column($perMonth, $field));
        $tara = array_filter(array_column($perMonth, 'tara_kalor'), fn (float $value): bool => $value > 0);
        $byDay = [];
        foreach (['produksi_by_day', 'ps_by_day', 'nett_by_day', 'beban_by_day'] as $field) {
            $byDay[$field] = [];
            foreach ($perMonth as $index => $energy) {
                foreach ($energy[$field] as $day => $value) {
                    $byDay[$field][$this->dayKey($months[$index], (int) $day)] = $value;
                }
            }
        }

        return [
            'produksi' => $sum('produksi'),
            'ps' => $sum('ps'),
            'nett' => $sum('nett'),
            'beban' => (float) max([0, ...array_column($perMonth, 'beban')]),
            'tara_kalor' => $tara === [] ? 0.0 : round(array_sum($tara) / count($tara), 2),
            'liter' => $sum('liter'),
            ...$byDay,
        ];
    }

    /**
     * kWh produksi / PS / netto and beban tertinggi per day, tara kalor and
     * the liters of BBM of one unit in one month.
     *
     * @param  array{month: int, year: int}  $month
     * @return array{produksi: float, ps: float, nett: float, beban: float, tara_kalor: float, liter: float, produksi_by_day: array<int, float>, ps_by_day: array<int, float>, nett_by_day: array<int, float>, beban_by_day: array<int, float>}
     */
    private function energy(Unit $unit, array $month, bool $withOpname, bool $checked): array
    {
        $read = fn (): array => $this->readEnergy($unit, $month['month'], $month['year'], $withOpname, $checked);

        return $withOpname
            ? $this->once("energy-{$unit->id}-{$month['year']}-{$month['month']}-".(int) $checked, fn (): array => $this->ofMonth("energy-{$unit->id}-".(int) $checked, $month, $read))
            : $read();
    }

    /**
     * @return array{produksi: float, ps: float, nett: float, beban: float, tara_kalor: float, liter: float, produksi_by_day: array<int, float>, ps_by_day: array<int, float>, nett_by_day: array<int, float>, beban_by_day: array<int, float>}
     */
    private function readEnergy(Unit $unit, int $month, int $year, bool $withOpname, bool $checked): array
    {
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $produksi = [];
        $ps = [];
        $nett = [];

        foreach ($this->kwh->harian($unit, $month, $year) as $sheet) {
            foreach ($sheet['rows'] as $row) {
                $produksi[$row['day']] = ($produksi[$row['day']] ?? 0) + (float) $row['produksi'];
                $ps[$row['day']] = ($ps[$row['day']] ?? 0) + (float) $row['ps'];
                $nett[$row['day']] = ($nett[$row['day']] ?? 0) + (float) $row['nett'];
            }
        }

        $machines = $this->mesin->machines($unit);
        $beban = $this->mesin->summarize(MesinHarianJenis::BebanTinggi, $this->mesin->bebanTertinggi($unit, $month, $year, $machines), $machines, $daysInMonth);
        $usage = $withOpname ? $this->fuel->usage($unit, $month, $year, $checked) : null;
        $taraReadings = $withOpname
            ? $this->mesin->taraKalor($unit, $month, $year, $machines)
            : $this->mesin->sanitize(MesinHarianJenis::TaraKalor, $this->mesin->record($unit, MesinHarianJenis::TaraKalor, $month, $year)?->readings ?? [], $machines, $daysInMonth);
        foreach ($usage['left_out'] ?? [] as $wrong) {
            unset($taraReadings[$wrong['machine_id']][(int) substr($wrong['date'], 8)]);
        }
        $tara = $this->mesin->summarize(MesinHarianJenis::TaraKalor, $taraReadings, $machines, $daysInMonth);

        return [
            'produksi' => (float) array_sum($produksi),
            'ps' => (float) array_sum($ps),
            'nett' => (float) array_sum($nett),
            'beban' => (float) $beban['total'],
            'tara_kalor' => round((float) $tara['total'], 2),
            'liter' => $usage === null
                ? (float) (OperasiPemakaianBbm::query()->where('unit_id', $unit->id)->where('month', $month)->where('year', $year)->value('grand_total_liter') ?? 0)
                : (float) array_sum($usage['by_fuel']),
            'produksi_by_day' => $produksi,
            'ps_by_day' => $ps,
            'nett_by_day' => $nett,
            'beban_by_day' => $beban['by_day'],
        ];
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    private function once(string $key, Closure $read): mixed
    {
        return $this->read[$key] ??= $read();
    }

    /**
     * Totals over the units: kWh netto, PS share of produksi, the highest
     * daily beban (sum of the units), SFC netto and the average tara kalor of
     * the units that filled it.
     *
     * @param  array<int, array<string, mixed>>  $byUnit
     * @return array{nett: float, ps_percent: float, beban: float, sfc: float, tara_kalor: float}
     */
    private function totals(array $byUnit): array
    {
        $produksi = (float) array_sum(array_column($byUnit, 'produksi'));
        $nett = (float) array_sum(array_column($byUnit, 'nett'));
        $liter = (float) array_sum(array_column($byUnit, 'liter'));
        $tara = array_filter(array_column($byUnit, 'tara_kalor'), fn (float $value): bool => $value > 0);
        $beban = [];
        foreach ($byUnit as $unit) {
            foreach ($unit['beban_by_day'] as $day => $value) {
                $beban[$day] = ($beban[$day] ?? 0) + $value;
            }
        }

        return [
            'nett' => $nett,
            'ps_percent' => $produksi > 0 ? round(array_sum(array_column($byUnit, 'ps')) / $produksi * 100, 2) : 0.0,
            'beban' => (float) max([0, ...array_values($beban)]),
            'sfc' => $nett > 0 ? round($liter / $nett, 3) : 0.0,
            'tara_kalor' => $tara === [] ? 0.0 : round(array_sum($tara) / count($tara), 2),
        ];
    }

    /**
     * {@see self::performance()} over the months: the averages of the months
     * with jam operasi, the daya mampu of the latest month.
     *
     * @param  non-empty-list<array{operating: bool, daya_mampu: float, eaf: float, efor: float, cf: float}>  $perMonth
     * @return array{operating: bool, daya_mampu: float, eaf: float, efor: float, cf: float}
     */
    private function performanceOf(array $perMonth): array
    {
        $latest = $perMonth[count($perMonth) - 1];
        $operating = array_filter($perMonth, fn (array $row): bool => $row['operating']);
        if (count($perMonth) === 1 || $operating === []) {
            return $latest;
        }

        $average = fn (string $field): float => round(array_sum(array_column($operating, $field)) / count($operating), 2);

        return ['operating' => true, 'daya_mampu' => $latest['daya_mampu'], 'eaf' => $average('eaf'), 'efor' => $average('efor'), 'cf' => $average('cf')];
    }

    /**
     * Daya mampu (MW) and the EAF / EFOR / CF averages of one unit; a unit
     * without jam operasi this month is left out of the averages. `checked`
     * reads a daya that Data Master holds in MW as kW: 2,5 instead of 2.500
     * makes the CF a thousand times too high.
     *
     * @param  array{month: int, year: int}  $month
     * @return array{operating: bool, daya_mampu: float, eaf: float, efor: float, cf: float}
     */
    private function performance(Unit $unit, array $month, bool $withOpname, bool $checked): array
    {
        $read = fn (): array => $this->readPerformance($unit, $month['month'], $month['year'], $checked);

        return $withOpname
            ? $this->once("performance-{$unit->id}-{$month['year']}-{$month['month']}-".(int) $checked, fn (): array => $this->ofMonth("performance-{$unit->id}-".(int) $checked, $month, $read))
            : $read();
    }

    /**
     * @return array{operating: bool, daya_mampu: float, eaf: float, efor: float, cf: float}
     */
    private function readPerformance(Unit $unit, int $month, int $year, bool $checked): array
    {
        $termal = $this->termal->build($unit, $month, $year);
        $operating = collect($termal['rows'])->contains(fn (array $row): bool => $row['operating'] && $row['source']['jam_operasi'] > 0);
        $kinerja = $this->kinerja->build($unit, $month, $year);
        $mampu = $checked
            ? array_sum(array_map(fn (array $row): float => DashboardSupport::kilowatt((float) $row['values']['daya_mampu']), $kinerja['rows']))
            : (float) $kinerja['totals']['daya_mampu'];

        return [
            'operating' => $operating,
            'daya_mampu' => round($mampu / 1000, 2),
            'eaf' => (float) ($termal['averages']['eaf'] ?? 0),
            'efor' => (float) ($termal['averages']['efor'] ?? 0),
            'cf' => $checked ? $this->capacityFactor($termal['rows']) : (float) ($termal['averages']['cf'] ?? 0),
        ];
    }

    /**
     * The average CF of the operating mesin, a daya terpasang in MW read as kW.
     *
     * @param  list<array<string, mixed>>  $rows  rows of {@see KinerjaTermalSheet::build()}
     */
    private function capacityFactor(array $rows): float
    {
        $values = array_map(function (array $row): float {
            $terpasang = (float) $row['source']['daya_terpasang'];

            return $terpasang > 0 && ! in_array('cf', $row['edited'], true)
                ? $row['values']['cf'] * $terpasang / DashboardSupport::kilowatt($terpasang)
                : (float) $row['values']['cf'];
        }, array_filter($rows, fn (array $row): bool => $row['operating']));

        return $values === [] ? 0.0 : round(array_sum($values) / count($values), 2);
    }

    /**
     * Hours of the Jam Pembangkit sheets of every machine in the months.
     *
     * @param  Collection<int, Unit>  $units
     * @param  list<array{month: int, year: int, label: string}>  $months
     * @return list<array{label: string, value: float}>
     */
    private function jamMesin(Collection $units, array $months): array
    {
        $labels = [
            JamMesinJenis::Operasi->value => 'Operasi',
            JamMesinJenis::Standby->value => 'Standby',
            JamMesinJenis::Pemeliharaan->value => 'Pemeliharaan (PO)',
            JamMesinJenis::MaintenanceOutage->value => 'MO',
            JamMesinJenis::Gangguan->value => 'Gangguan',
        ];
        $hours = array_fill_keys(array_keys($labels), 0.0);

        foreach ($units as $unit) {
            foreach ($months as $m) {
                $ofMonth = $this->ofMonth("jam-{$unit->id}", $m, function () use ($unit, $m): array {
                    $machines = $this->jam->machines($unit);

                    return collect(JamMesinJenis::cases())->mapWithKeys(fn (JamMesinJenis $jenis): array => [
                        $jenis->value => (float) $this->jam->summarize($this->jam->readings($unit, $jenis, $m['month'], $m['year'], $machines), $machines)['grand_total'],
                    ])->all();
                });
                foreach ($ofMonth as $jenis => $value) {
                    $hours[$jenis] += $value;
                }
            }
        }

        return array_map(fn (string $key): array => ['label' => $labels[$key], 'value' => round($hours[$key], 2)], array_keys($labels));
    }

    /**
     * Persediaan Bahan Bakar of the months per jenis BBM (liter): opening,
     * penerimaan, pemakaian, pengiriman and saldo akhir, from {@see FuelFigures::stockSheets()}.
     * Over several months the opening is that of the first month with a stock
     * or a movement, the saldo akhir that of the last.
     *
     * @param  Collection<int, Unit>  $units
     * @param  list<array{month: int, year: int, label: string}>  $months
     * @param  list<array{code: string, name: string}>  $fuels
     * @return list<array{code: string, name: string, awal: float, penerimaan: float, pemakaian: float, pengiriman: float, sisa: float}>
     */
    private function fuelStock(Collection $units, array $months, array $fuels, bool $withOpname, bool $checked): array
    {
        $kirim = array_keys($this->persediaan->kirimColumns(PersediaanJenis::Bbm));
        $empty = fn (string $code, string $name): array => ['code' => $code, 'name' => $name, 'awal' => 0.0, 'penerimaan' => 0.0, 'pemakaian' => 0.0, 'pengiriman' => 0.0, 'sisa' => 0.0];
        $rows = [];
        foreach ($fuels as $fuel) {
            $rows[$fuel['code']] = $empty($fuel['code'], $fuel['name']);
        }

        $opened = [];
        $unitIds = implode(',', $units->modelKeys());
        foreach ($months as $m) {
            $ofMonth = $this->ofMonth("stok-{$unitIds}-".(int) $withOpname.(int) $checked, $m, function () use ($units, $m, $withOpname, $checked, $kirim): array {
                $stock = [];
                foreach ($this->fuel->stockSheets($units, $m['month'], $m['year'], $withOpname, $checked) as $sheet) {
                    foreach ($sheet as $code => $block) {
                        $stock[$code] ??= ['awal' => 0.0, 'penerimaan' => 0.0, 'pemakaian' => 0.0, 'pengiriman' => 0.0, 'sisa' => 0.0];
                        $stock[$code]['awal'] += $block['opening'];
                        $stock[$code]['penerimaan'] += (float) ($block['total']['penerimaan'] ?? 0);
                        $stock[$code]['pemakaian'] += (float) ($block['total']['pemakaian'] ?? 0);
                        $stock[$code]['pengiriman'] += array_sum(array_map(fn (string $field): float => (float) ($block['total'][$field] ?? 0), $kirim));
                        $stock[$code]['sisa'] += (float) $block['total']['akhir'];
                    }
                }

                return $stock;
            });

            foreach ($ofMonth as $code => $row) {
                $rows[$code] ??= $empty((string) $code, (string) $code);
                if (! isset($opened[$code]) && array_filter($row) !== []) {
                    $opened[$code] = true;
                    $rows[$code]['awal'] = $row['awal'];
                }
                foreach (['penerimaan', 'pemakaian', 'pengiriman'] as $field) {
                    $rows[$code][$field] += $row[$field];
                }
                $rows[$code]['sisa'] = $row['sisa'];
            }
        }

        return array_values(array_map(fn (array $row): array => [
            ...$row,
            'awal' => round($row['awal'], 2),
            'penerimaan' => round($row['penerimaan'], 2),
            'pemakaian' => round($row['pemakaian'], 2),
            'pengiriman' => round($row['pengiriman'], 2),
            'sisa' => round($row['sisa'], 2),
        ], $rows));
    }

    /**
     * The stands left out of the months of the trend, newest first.
     *
     * @param  Collection<int, Unit>  $units
     * @param  list<array{month: int, year: int, label: string}>  $months
     * @return list<array{unit: string, machine: string, date: string, liter: float}>
     */
    private function leftOut(Collection $units, array $months): array
    {
        $rows = [];
        foreach ($units as $unit) {
            foreach ($months as $m) {
                foreach ($this->usage($unit, $m, true)['left_out'] as $wrong) {
                    $rows[] = ['unit' => $unit->name, ...$wrong];
                }
            }
        }

        if ($rows === []) {
            return [];
        }

        usort($rows, fn (array $a, array $b): int => strcmp($b['date'], $a['date']));
        $machines = Machine::query()->whereIn('id', array_column($rows, 'machine_id'))->pluck('name', 'id');

        return array_map(fn (array $row): array => ['unit' => $row['unit'], 'machine' => $machines[$row['machine_id']] ?? '—', 'date' => $row['date'], 'liter' => $row['liter']], $rows);
    }

    /**
     * {@see FuelFigures::usage()} without its days per mesin.
     *
     * @param  array{month: int, year: int}  $month
     * @return array{by_fuel: array<string, float>, left_out: list<array{machine_id: int, date: string, liter: float}>}
     */
    private function usage(Unit $unit, array $month, bool $checked): array
    {
        return $this->ofMonth("bbm-{$unit->id}-".(int) $checked, $month, fn (): array => array_diff_key($this->fuel->usage($unit, $month['month'], $month['year'], $checked), ['readings' => true]));
    }

    /**
     * Pemakaian Bahan Bakar per jenis BBM over the months of the trend (kL).
     *
     * @param  Collection<int, Unit>  $units
     * @param  list<array{month: int, year: int, label: string}>  $months
     * @param  list<array{month: int, year: int, label: string}>  $filled  {@see self::withInput()}
     * @param  list<array{code: string, name: string}>  $fuels
     * @return array{labels: list<string>, series: list<array{name: string, values: list<float>}>}
     */
    private function fuelMonthly(Collection $units, array $months, array $filled, array $fuels, bool $withOpname, bool $checked): array
    {
        $first = $months[0];
        $byMonth = [];

        if ($withOpname) {
            foreach ($filled as $m) {
                foreach ($units as $unit) {
                    foreach ($this->usage($unit, $m, $checked)['by_fuel'] as $code => $liter) {
                        $key = DashboardSupport::key($m['year'], $m['month']);
                        $byMonth[$key][$code] = ($byMonth[$key][$code] ?? 0) + $liter;
                    }
                }
            }
        } else {
            OperasiPemakaianBbm::query()
                ->whereIn('unit_id', $units->pluck('id'))
                ->where(fn ($query) => $query->where('year', '>', $first['year'])->orWhere(fn ($q) => $q->where('year', $first['year'])->where('month', '>=', $first['month'])))
                ->get(['month', 'year', 'totals_by_fuel'])
                ->each(function (OperasiPemakaianBbm $record) use (&$byMonth): void {
                    $key = DashboardSupport::key((int) $record->year, (int) $record->month);
                    foreach ((array) $record->totals_by_fuel as $code => $liter) {
                        $byMonth[$key][$code] = ($byMonth[$key][$code] ?? 0) + (float) $liter;
                    }
                });
        }

        return [
            'labels' => array_column($months, 'label'),
            'series' => array_map(fn (array $fuel): array => [
                'name' => "{$fuel['code']} (kL)",
                'values' => array_map(fn (array $m): float => round(($byMonth[DashboardSupport::key($m['year'], $m['month'])][$fuel['code']] ?? 0) / 1000, 2), $months),
            ], $fuels),
        ];
    }

    /**
     * Pelumas tambah and ganti of the months per jenis pelumas (liter), every
     * jenis of the master listed even when unused. The opname (`withOpname`) says
     * how much was used, not whether it was tambah or ganti: it counts as
     * tambah, as in a sheet saved before the two were split.
     *
     * @param  Collection<int, Unit>  $units
     * @param  list<array{month: int, year: int, label: string}>  $months
     * @param  list<string>  $lubricants
     * @return list<array{label: string, tambah: float, ganti: float}>
     */
    private function lubricants(Collection $units, array $months, array $lubricants, bool $withOpname): array
    {
        $rows = [];
        foreach ($lubricants as $name) {
            $rows[$name] = ['label' => $name, 'tambah' => 0.0, 'ganti' => 0.0];
        }

        $unitIds = implode(',', $units->modelKeys());
        foreach ($months as $m) {
            foreach ($this->ofMonth("pelumas-{$unitIds}-".(int) $withOpname, $m, fn (): array => $this->lubricantAmounts($units, $m['month'], $m['year'], $withOpname)) as [$name, $field, $liter]) {
                $rows[$name] ??= ['label' => $name, 'tambah' => 0.0, 'ganti' => 0.0];
                $rows[$name][$field] += $liter;
            }
        }

        return array_values(array_map(fn (array $row): array => [...$row, 'tambah' => round($row['tambah'], 2), 'ganti' => round($row['ganti'], 2)], $rows));
    }

    /**
     * @param  Collection<int, Unit>  $units
     * @return list<array{string, 'tambah'|'ganti', float}> jenis pelumas, field, liter of one mesin
     */
    private function lubricantAmounts(Collection $units, int $month, int $year, bool $withOpname): array
    {
        $amounts = [];
        foreach ($this->lubricantSheets($units, $month, $year, $withOpname) as $sheet) {
            $names = array_column($sheet['lubricants'], 'name', 'id');

            foreach (['tambah', 'ganti'] as $field) {
                foreach ($sheet[$field] as $key => $dayValues) {
                    $name = $names[(int) explode('_', (string) $key)[0]] ?? null;
                    if ($name !== null) {
                        $amounts[] = [$name, $field, (float) array_sum(array_map('floatval', $dayValues))];
                    }
                }
            }
        }

        return $amounts;
    }

    /**
     * One sheet per unit; `withOpname` one for a UL shown whole, as it then
     * holds the mesin and the jenis pelumas of all its units.
     *
     * @param  Collection<int, Unit>  $units
     * @return list<array{lubricants: list<array{id: int, name: string}>, tambah: array<string, array<int, float>>, ganti: array<string, array<int, float>>}>
     */
    private function lubricantSheets(Collection $units, int $month, int $year, bool $withOpname): array
    {
        $sheets = [];
        foreach ($units->groupBy('service_unit_id') as $ulId => $ofUl) {
            $induk = UlReportScope::induk($ofUl->first());
            $wholeUl = $withOpname && $ulId !== '' && $ofUl->count() > 1 && array_diff(UlReportScope::unitIdsFor($induk->id), $ofUl->modelKeys()) === [];

            array_push($sheets, ...($wholeUl
                ? [UlReportScope::run($induk, fn (): array => $this->lubricantSheet($induk, $month, $year, true))]
                : $ofUl->map(fn (Unit $unit): array => $this->lubricantSheet($unit, $month, $year, $withOpname))->values()->all()));
        }

        return $sheets;
    }

    /**
     * Pemakaian Pelumas Tambah & Ganti, with the opname for what it does not hold.
     *
     * @return array{lubricants: list<array{id: int, name: string}>, tambah: array<string, array<int, float>>, ganti: array<string, array<int, float>>}
     */
    private function lubricantSheet(Unit $unit, int $month, int $year, bool $withOpname): array
    {
        $sheet = $this->pelumas->tambahGanti($unit, $month, $year);
        if (! $withOpname) {
            return $sheet;
        }

        $record = UlReportScope::first(OperasiPemakaianPelumas::query()->where('unit_id', $unit->id)->where('month', $month)->where('year', $year));
        $filled = $this->pelumasOpname->fill($unit, $month, $year, $record?->raw_readings ?? []);
        $sheet['tambah'] = $this->pelumas->tambahOf($filled['readings'], $sheet['ganti']);
        foreach ($filled['shared'] as $lubricantId => $days) {
            $sheet['tambah'][$this->pelumas->key($lubricantId, PelumasOpname::ALL_MACHINES)] = $days;
        }

        return $sheet;
    }
}
