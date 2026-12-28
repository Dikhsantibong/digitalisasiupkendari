<?php

namespace App\Services\Master;

use App\Models\Machine;

/**
 * Daya terpasang, DMN, DMN/SLO and DMP of the mesin, from the "Data Master
 * Mesin" workbook the user gave (2026-12-28), kept beside the migrations. The
 * workbook is in MW, Master Mesin in kW.
 *
 * The workbook has no daya terpasang for PLTM Mikuasi and PLTU Baruta (0), and
 * its DMN/SLO of PLTM Mikuasi (441) cannot be MW: those are null in the file and
 * stay as they are in the master.
 */
class MachinePowerData
{
    private const FILE = 'migrations/data/daya_mesin_2026_12_28.json';

    /**
     * Write the figures into Master Mesin. A mesin is found by its unit and its
     * name, whatever the spelling of "Wua-Wua" / "WUA WUA".
     *
     * @param  bool  $onlyEmpty  leave a mesin alone that already has a DMN
     * @return list<string> the mesin of the workbook that are not in Master Mesin
     */
    public function apply(bool $onlyEmpty = false): array
    {
        $machines = Machine::query()->with('unit:id,name')->get()
            ->groupBy(fn (Machine $machine): string => $this->key((string) $machine->unit?->name, $machine->name));

        $missing = [];
        foreach ($this->rows() as $row) {
            $found = $machines->get($this->key($row['unit'], $row['mesin']));
            if ($found === null) {
                $missing[] = "{$row['mesin']} ({$row['unit']})";

                continue;
            }

            foreach ($found as $machine) {
                if (! $onlyEmpty || $machine->daya_mampu_netto_kw === null) {
                    $machine->update($this->attributes($machine, $row));
                }
            }
        }

        return $missing;
    }

    /**
     * @param  array{unit: string, mesin: string, terpasang: float|null, dmn: float, dmn_slo: float|null, dmp: float}  $row
     * @return array<string, float|null>
     */
    private function attributes(Machine $machine, array $row): array
    {
        $kilowatt = fn (?float $megawatt): ?float => $megawatt === null ? null : round($megawatt * 1000, 2);

        $attributes = array_filter([
            'capacity_kw' => $kilowatt($row['terpasang']),
            'daya_mampu_netto_kw' => $kilowatt($row['dmn']),
            'daya_mampu_slo_kw' => $kilowatt($row['dmn_slo']),
            'daya_mampu_pasok_kw' => $kilowatt($row['dmp']),
        ], fn (?float $value): bool => $value !== null);

        // Not in the workbook, and what the master holds is less than the DMN: an old MW or dummy figure.
        if ($row['terpasang'] === null && (float) $machine->capacity_kw < $attributes['daya_mampu_netto_kw']) {
            $attributes['capacity_kw'] = null;
        }

        return $attributes;
    }

    /** "PLTD WANGI-WANGI ( Sistem Isolated Wangi-Wangi )" and "PLTD Wangi-Wangi" are one unit. */
    private function key(string $unit, string $machine): string
    {
        $plain = fn (string $name): string => (string) preg_replace('/[^A-Z0-9]/', '', strtoupper((string) preg_replace('/\(.*\)/', '', $name)));

        return $plain($unit).'|'.$plain($machine);
    }

    /**
     * @return list<array{unit: string, mesin: string, terpasang: float|null, dmn: float, dmn_slo: float|null, dmp: float}>
     */
    private function rows(): array
    {
        return json_decode((string) file_get_contents(database_path(self::FILE)), true, flags: JSON_THROW_ON_ERROR);
    }
}
