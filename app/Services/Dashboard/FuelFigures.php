<?php

namespace App\Services\Dashboard;

use App\Enums\PersediaanJenis;
use App\Models\Machine;
use App\Models\OperasiPersediaan;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\Operasi\PemakaianBbmSheet;
use App\Services\Operasi\PersediaanSheet;
use App\Services\Reports\UlReportScope;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Pemakaian and Persediaan BBM of the visible units as their pages and the
 * Laporan Operasi show them: what was typed in, the rest from the Stand Flow
 * Meter / Opname BBM and the Fuel Facility receipts.
 *
 * `checked` (the dashboard only, user 2026-12-29) leaves out a stand typed
 * wrong: a day on which one mesin would have burnt more than it can in a whole
 * month at full load (225 million liter in one day). It is left out of the
 * figures and named, never corrected — the sheets keep what was typed.
 */
class FuelFigures
{
    /** Twice what a diesel burns, so a day that makes up for days without opname is never taken for a wrong stand. */
    private const MAX_LITERS_PER_KWH = 0.5;

    /** For a mesin without a kapasitas in Data Master: larger than any mesin of the units. */
    private const UNKNOWN_CAPACITY_KW = 20000;

    /** @var array<string, array{readings: array<string, array<int, float>>, by_fuel: array<string, float>, left_out: list<array{machine_id: int, date: string, liter: float}>}> */
    private array $usage = [];

    /** @var array<int, float|null>|null mesin id => kapasitas of Data Master */
    private ?array $capacities = null;

    public function __construct(
        private readonly PemakaianBbmSheet $bbm,
        private readonly PersediaanSheet $persediaan,
    ) {}

    /**
     * Pemakaian Bahan Bakar of one unit and month, the days not typed in from
     * the Stand Flow Meter / Opname BBM.
     *
     * @return array{readings: array<string, array<int, float>>, by_fuel: array<string, float>, left_out: list<array{machine_id: int, date: string, liter: float}>}
     */
    public function usage(Unit $unit, int $month, int $year, bool $checked = false): array
    {
        $key = implode('-', [$unit->id, $year, $month, (int) $checked, (int) UlReportScope::active()]);

        return $this->usage[$key] ??= $this->readUsage($unit, $month, $year, $checked);
    }

    /**
     * The Persediaan Bahan Bakar sheets of the month, see {@see PersediaanSheet::compute()}:
     * one per unit, or one for the units led by one TL when that TL files one
     * for them (`$together`), so the opening stock carries on from the BBM of
     * all of them.
     *
     * @param  Collection<int, Unit>  $units
     * @return list<array<string, array<string, mixed>>> per sheet: jenis BBM => block
     */
    public function stockSheets(Collection $units, int $month, int $year, bool $together, bool $checked = false): array
    {
        return $this->perSheet($units, $month, $year, $together, fn (Unit $unit): array => $this->stockSheet($unit, $month, $year, $checked));
    }

    /**
     * Penerimaan BBM of the month (liter): Fuel Facility, or as corrected in Persediaan.
     *
     * @param  Collection<int, Unit>  $units
     */
    public function received(Collection $units, int $month, int $year, bool $together): float
    {
        return array_sum($this->perSheet($units, $month, $year, $together, function (Unit $unit) use ($month, $year): float {
            $items = $this->persediaan->items($unit, PersediaanJenis::Bbm);
            $entries = $this->persediaan->entries($unit, PersediaanJenis::Bbm, $month, $year, $items, $this->persediaan->record($unit, PersediaanJenis::Bbm, $month, $year));

            return self::penerimaan($entries);
        }));
    }

    /**
     * Penerimaan of the entries of a Persediaan sheet (every item, every day).
     *
     * @param  array<array-key, mixed>  $entries
     */
    public static function penerimaan(array $entries): float
    {
        $total = 0.0;
        foreach ($entries as $days) {
            foreach ((array) $days as $fields) {
                $total += is_array($fields) && is_numeric($fields['penerimaan'] ?? null) ? (float) $fields['penerimaan'] : 0.0;
            }
        }

        return $total;
    }

    /**
     * @return array{readings: array<string, array<int, float>>, by_fuel: array<string, float>, left_out: list<array{machine_id: int, date: string, liter: float}>}
     */
    private function readUsage(Unit $unit, int $month, int $year, bool $checked): array
    {
        $columns = $this->bbm->columns($unit);
        $readings = $this->bbm->effectiveReadings($unit, $month, $year, $columns)['readings'];
        $leftOut = [];

        if ($checked) {
            $hours = Carbon::create($year, $month, 1)->daysInMonth * 24;

            foreach ($readings as $key => $days) {
                $machineId = (int) substr((string) strrchr($key, '_'), 1);
                $limit = $this->capacity($machineId) * $hours * self::MAX_LITERS_PER_KWH;

                foreach ($days as $day => $liter) {
                    if ($liter > $limit) {
                        unset($readings[$key][$day]);
                        $leftOut[] = ['machine_id' => $machineId, 'date' => Carbon::create($year, $month, $day)->toDateString(), 'liter' => $liter];
                    }
                }
            }
        }

        return [
            'readings' => $readings,
            'by_fuel' => $this->bbm->summarize($readings, $columns)['totals_by_fuel'],
            'left_out' => $leftOut,
        ];
    }

    private function capacity(int $machineId): float
    {
        $this->capacities ??= Machine::query()->pluck('capacity_kw', 'id')->all();
        $capacity = DashboardSupport::kilowatt((float) ($this->capacities[$machineId] ?? 0));

        return $capacity > 0 ? $capacity : self::UNKNOWN_CAPACITY_KW;
    }

    /**
     * @template T
     *
     * @param  Collection<int, Unit>  $units
     * @param  Closure(Unit): T  $read
     * @return list<T>
     */
    private function perSheet(Collection $units, int $month, int $year, bool $together, Closure $read): array
    {
        $filedTogether = $together && $units->count() > 1 ? $this->filedTogether($units, $month, $year) : [];
        $sheets = [];

        foreach ($units as $unit) {
            $head = $filedTogether[$unit->id] ?? null;
            if ($head !== null && $head !== $unit->id) {
                continue;
            }

            $sheets[] = $head === null ? $read($unit) : UlReportScope::runForTeamLeader($unit, fn (): mixed => $read($unit));
        }

        return $sheets;
    }

    /**
     * @return array<string, array<string, mixed>> per jenis BBM its Persediaan sheet
     */
    private function stockSheet(Unit $unit, int $month, int $year, bool $checked): array
    {
        $items = $this->persediaan->items($unit, PersediaanJenis::Bbm);
        if ($items === []) {
            return [];
        }

        $pemakaian = $checked
            ? fn (Unit $unit, PersediaanJenis $jenis, int $month, int $year, array $items): array => $this->persediaan->perItem($this->usage($unit, $month, $year, true)['readings'], $items)
            : $this->persediaan->pemakaian(...);
        $record = $this->persediaan->record($unit, PersediaanJenis::Bbm, $month, $year);
        $opening = $this->persediaan->openingOf($record, $this->persediaan->carriedOpening($unit, PersediaanJenis::Bbm, $month, $year, $items, pemakaian: $pemakaian), $items);

        return $this->persediaan->compute(PersediaanJenis::Bbm, $items, $opening, $this->persediaan->entries($unit, PersediaanJenis::Bbm, $month, $year, $items, $record), $pemakaian($unit, PersediaanJenis::Bbm, $month, $year, $items), Carbon::create($year, $month, 1)->daysInMonth);
    }

    /**
     * The units whose Persediaan BBM is one sheet of their TL: unit id => the
     * unit it is filed on. Left out are units with a sheet of their own, and
     * the units of a TL that are not all among `$units`.
     *
     * @param  Collection<int, Unit>  $units
     * @return array<int, int>
     */
    private function filedTogether(Collection $units, int $month, int $year): array
    {
        $ownSheet = OperasiPersediaan::query()
            ->whereIn('unit_id', $units->pluck('id'))
            ->where('jenis', PersediaanJenis::Bbm)
            ->where(fn ($query) => $query->where('year', '<', $year)->orWhere(fn ($q) => $q->where('year', $year)->where('month', '<=', $month)))
            ->distinct()
            ->pluck('unit_id');

        $heads = [];
        foreach (ServiceUnit::query()->whereIn('id', $units->pluck('service_unit_id')->filter()->unique())->get() as $ul) {
            foreach (UlReportScope::teamLeaderGroups($ul) as $group) {
                $ids = $group->pluck('id');
                $head = $group->first()->id;
                if ($group->count() > 1 && $ids->diff($units->pluck('id'))->isEmpty() && $ids->diff([$head])->intersect($ownSheet)->isEmpty()) {
                    $heads += array_fill_keys($ids->all(), $head);
                }
            }
        }

        return $heads;
    }
}
