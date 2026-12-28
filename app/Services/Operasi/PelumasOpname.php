<?php

namespace App\Services\Operasi;

use App\Models\Unit;
use App\Services\Operator\OpnameSheet;
use Illuminate\Support\Carbon;

/**
 * Pelumas of the operators' Opname Pelumas for the Laporan Operasi (user,
 * 2026-12-28): what Pemakaian Pelumas does not hold is taken from the opname.
 * Only the report asks for it (`embedded_in_report`); the menus, the stock and
 * the dashboards keep reading what was typed in Pengusahaan Operasi.
 *
 * The opname is per unit, not per mesin: its amount goes to the mesin only
 * when the jenis pelumas has one, else to a line "Semua mesin"
 * ({@see self::ALL_MACHINES}). It is never spread over the mesin.
 */
class PelumasOpname
{
    /** The machine id of the "Semua mesin" line in readings and rows. */
    public const ALL_MACHINES = 0;

    /** Printed under a sheet that holds amounts of the opname. */
    public const NOTE = 'Yang belum diisi di Pemakaian / Persediaan Pelumas diambil dari Opname Pelumas (Input Operator), yang dicatat per unit, bukan per mesin.';

    public function __construct(
        private readonly OpnameSheet $opname,
        private readonly PemakaianPelumasSheet $pelumas,
    ) {}

    /**
     * The month's pemakaian per "{lubricantId}_{machineId}" and day: Pemakaian
     * Pelumas, and for a jenis + day it does not hold the opname.
     *
     * @param  array<array-key, mixed>  $readings  raw_readings of Pemakaian Pelumas
     * @param  list<array{id: int, machines: list<array{id: int, name: string}>}>|null  $columns  PemakaianPelumasSheet::columns()
     * @return array{readings: array<string, array<int, float>>, shared: array<int, array<int, float>>, used: bool} `shared`: jenis pelumas → day → amount of all mesin together
     */
    public function fill(Unit $unit, int $month, int $year, array $readings, ?array $columns = null): array
    {
        $columns ??= $this->pelumas->columns($unit);
        $readings = $this->pelumas->sanitize($readings, $columns, Carbon::create($year, $month, 1)->daysInMonth);
        $usage = $this->opname->pelumasUsage($unit, $month, $year);
        $shared = [];
        $used = false;

        foreach ($columns as $lubricant) {
            $keys = array_map(fn (array $machine): string => $this->pelumas->key($lubricant['id'], $machine['id']), $lubricant['machines']);

            foreach ($usage[$lubricant['id']] ?? [] as $day => $amount) {
                if (array_filter($keys, fn (string $key): bool => isset($readings[$key][$day])) !== []) {
                    continue;
                }

                $used = true;
                if (count($keys) === 1) {
                    $readings[$keys[0]][$day] = $amount;
                } else {
                    $shared[$lubricant['id']][$day] = $amount;
                }
            }
        }

        return ['readings' => $readings, 'shared' => $shared, 'used' => $used];
    }

    /**
     * {@see self::fill()} for the Pemakaian Pelumas sheet: a jenis with amounts
     * of all mesin together gets the extra column "SEMUA MESIN".
     *
     * @param  array<array-key, mixed>  $readings
     * @param  list<array{id: int, machines: list<array{id: int, name: string}>}>  $columns
     * @return array{columns: list<array{id: int, machines: list<array{id: int, name: string}>}>, readings: array<string, array<int, float>>, used: bool}
     */
    public function fillSheet(Unit $unit, int $month, int $year, array $readings, array $columns): array
    {
        $filled = $this->fill($unit, $month, $year, $readings, $columns);

        foreach ($columns as $index => $lubricant) {
            if (isset($filled['shared'][$lubricant['id']])) {
                $columns[$index]['machines'][] = ['id' => self::ALL_MACHINES, 'name' => 'SEMUA MESIN'];
                $filled['readings'][$this->pelumas->key($lubricant['id'], self::ALL_MACHINES)] = $filled['shared'][$lubricant['id']];
            }
        }

        return ['columns' => $columns, 'readings' => $filled['readings'], 'used' => $filled['used']];
    }

    /**
     * The saldo awal and penerimaan of the jenis pelumas whose stand is the
     * stock, for a Persediaan Pelumas that was not filled.
     *
     * @return array<int, array{awal: float, penerimaan: array<int, float>}> by jenis pelumas id
     */
    public function stock(Unit $unit, int $month, int $year): array
    {
        return $this->opname->pelumasStock($unit, $month, $year);
    }
}
