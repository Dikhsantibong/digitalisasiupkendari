<?php

namespace App\Services\Operasi;

use App\Enums\CalibrationFactorType;
use App\Enums\OpnameJenis;
use App\Models\CalibrationFactor;
use App\Models\DailyEngineReport;
use App\Models\Machine;
use App\Models\OperasiStandMeter;
use App\Models\OperatorOpname;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;

/**
 * Loads Stand Flow Meter BBM data for a UL & fuel type, pulling missing daily
 * readings read-only from Operator Opname BBM (`OperatorOpname`) with fallback
 * to `DailyEngineReport`. Never writes back to any upstream source table.
 */
class StandMeterSheet
{
    /**
     * @param  list<int>  $ulUnitIds
     * @param  list<array{code: string, name: string}>  $availableFuels
     * @param  EloquentCollection<int, Machine>  $machines
     * @return array{
     *     machine_parameters: list<array<string, mixed>>,
     *     readings: list<array<string, mixed>>,
     *     totals: array<string, mixed>,
     *     catatan: string,
     *     has_saved: bool,
     *     synced_from_source: bool
     * }
     */
    public function build(
        Unit $induk,
        string $fuelName,
        int $month,
        int $year,
        array $ulUnitIds,
        array $availableFuels,
        EloquentCollection $machines,
    ): array {
        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;
        $saved = $this->mergedStandMeter($induk, $fuelName, $month, $year, $ulUnitIds, $daysInMonth);
        $source = $this->loadSources($fuelName, $month, $year, $ulUnitIds, $availableFuels, $machines);

        $defaultParams = [];
        foreach ($machines as $mach) {
            $mId = $mach->id;
            $defaultParams[$mId] = [
                'id' => $mId,
                'name' => $mach->name,
                'stand_awal_bln_lalu' => round($source['opening'][$mId] ?? 0.0, 2),
                'faktor_koreksi' => $source['factors'][$mId] ?? 1.0,
                'faktor_kali' => 1.0,
            ];
        }

        if ($saved === null) {
            return $this->buildFromSources($machines, $defaultParams, $source['daily'], $daysInMonth);
        }

        return $this->mergeSavedWithSources($saved, $machines, $defaultParams, $source, $daysInMonth);
    }

    /**
     * @param  EloquentCollection<int, Machine>  $machines
     * @param  array<int, array{id: int, name: string, stand_awal_bln_lalu: float, faktor_koreksi: float, faktor_kali: float}>  $defaultParams
     * @param  array<int, array<int, array{awal: float|null, akhir: float|null}>>  $sourceDaily
     * @return array{
     *     machine_parameters: list<array<string, mixed>>,
     *     readings: list<array<string, mixed>>,
     *     totals: array<string, mixed>,
     *     catatan: string,
     *     has_saved: bool,
     *     synced_from_source: bool
     * }
     */
    private function buildFromSources(
        EloquentCollection $machines,
        array $defaultParams,
        array $sourceDaily,
        int $daysInMonth,
    ): array {
        $machineParameters = array_values($defaultParams);
        $runningAkhir = [];
        $machTotals = [];

        foreach ($machines as $mach) {
            $startVal = (float) ($defaultParams[$mach->id]['stand_awal_bln_lalu'] ?? 0.0);
            $runningAkhir[$mach->id] = $startVal;
            $machTotals[$mach->id] = ['awal' => round($startVal, 2), 'akhir' => 0.0, 'pemakaian' => 0.0];
        }

        $readings = [];
        $totalAdm = 0.0;
        $syncedFromSource = false;

        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dayMachs = [];
            $dailyAdm = 0.0;

            foreach ($machines as $mach) {
                $mId = $mach->id;
                $param = $defaultParams[$mId];
                $srcCell = $sourceDaily[$mId][$d] ?? null;
                $akhir = (float) ($srcCell['akhir'] ?? 0.0);

                if ($akhir > 0) {
                    $syncedFromSource = true;
                }

                if ($d === 1) {
                    $awal = (float) $param['stand_awal_bln_lalu'];
                } else {
                    $awal = $akhir === 0.0
                        ? 0.0
                        : ($runningAkhir[$mId] > 0.0 ? $runningAkhir[$mId] : (float) ($srcCell['awal'] ?? 0.0));
                }

                if ($akhir > 0.0) {
                    $runningAkhir[$mId] = $akhir;
                    $machTotals[$mId]['akhir'] = round($akhir, 2);
                }

                $pemakaian = 0.0;
                if ($akhir > 0.0 && $awal > 0.0 && $akhir >= $awal) {
                    $pemakaian = round(
                        ($akhir - $awal) * (float) $param['faktor_kali'] * (float) $param['faktor_koreksi'],
                        2
                    );
                }

                $dayMachs[$mId] = [
                    'machine_id' => $mId,
                    'awal' => round($awal, 2),
                    'akhir' => round($akhir, 2),
                    'pemakaian' => $pemakaian,
                ];

                $dailyAdm += $pemakaian;
                $machTotals[$mId]['pemakaian'] = round($machTotals[$mId]['pemakaian'] + $pemakaian, 2);
            }

            $adm = round($dailyAdm, 2);
            $totalAdm = round($totalAdm + $adm, 2);

            $readings[] = [
                'tgl' => $d,
                'machines' => $dayMachs,
                'adm' => $adm,
                'real' => 0.0,
                'selisih' => round(0.0 - $adm, 2),
            ];
        }

        return [
            'machine_parameters' => $machineParameters,
            'readings' => $readings,
            'totals' => [
                'machines' => $machTotals,
                'adm' => $totalAdm,
                'real' => 0.0,
                'selisih' => round(0.0 - $totalAdm, 2),
            ],
            'catatan' => '',
            'has_saved' => false,
            'synced_from_source' => $syncedFromSource,
        ];
    }

    /**
     * @param  array{machine_parameters: array<int, mixed>, readings: array<int, mixed>, totals: array<string, mixed>, catatan: string}  $saved
     * @param  EloquentCollection<int, Machine>  $machines
     * @param  array<int, array{id: int, name: string, stand_awal_bln_lalu: float, faktor_koreksi: float, faktor_kali: float}>  $defaultParams
     * @param  array{opening: array<int, float>, factors: array<int, float>, daily: array<int, array<int, array{awal: float|null, akhir: float|null}>>}  $source
     * @return array{
     *     machine_parameters: list<array<string, mixed>>,
     *     readings: list<array<string, mixed>>,
     *     totals: array<string, mixed>,
     *     catatan: string,
     *     has_saved: bool,
     *     synced_from_source: bool
     * }
     */
    private function mergeSavedWithSources(
        array $saved,
        EloquentCollection $machines,
        array $defaultParams,
        array $source,
        int $daysInMonth,
    ): array {
        $savedParamsById = [];
        foreach ($saved['machine_parameters'] ?? [] as $param) {
            if (isset($param['id'])) {
                $savedParamsById[(int) $param['id']] = $param;
            }
        }

        $savedRowsByDay = [];
        foreach ($saved['readings'] ?? [] as $row) {
            $day = (int) ($row['tgl'] ?? 0);
            if ($day >= 1 && $day <= $daysInMonth) {
                $savedRowsByDay[$day] = $row;
            }
        }

        $day1Machines = $savedRowsByDay[1]['machines'] ?? [];
        $machineParameters = [];
        $paramsById = [];

        foreach ($machines as $mach) {
            $mId = $mach->id;
            $param = $savedParamsById[$mId] ?? $defaultParams[$mId];

            $day1Saved = $day1Machines[$mId] ?? $day1Machines[(string) $mId] ?? null;
            $hasManualDay1Override = $day1Saved !== null
                && (float) ($day1Saved['awal'] ?? 0.0) === 0.0
                && (float) ($day1Saved['pemakaian'] ?? 0.0) > 0.0;

            if (! $hasManualDay1Override
                && (float) ($param['stand_awal_bln_lalu'] ?? 0.0) === 0.0
                && ($source['opening'][$mId] ?? 0.0) > 0.0) {
                $param['stand_awal_bln_lalu'] = round($source['opening'][$mId], 2);
            }

            $paramsById[$mId] = $param;
            $machineParameters[] = $param;
        }

        // Preserve any extra legacy machine parameter saved before deactivation so saved cells never drop.
        foreach ($savedParamsById as $mId => $param) {
            if (! isset($paramsById[$mId])) {
                $paramsById[$mId] = $param;
                $machineParameters[] = $param;
            }
        }

        $runningAkhir = [];
        $machTotals = [];
        foreach ($paramsById as $mId => $param) {
            $startVal = (float) ($param['stand_awal_bln_lalu'] ?? 0.0);
            $runningAkhir[$mId] = $startVal;
            $machTotals[$mId] = ['awal' => round($startVal, 2), 'akhir' => 0.0, 'pemakaian' => 0.0];
        }

        $readings = [];
        $totalAdm = 0.0;
        $totalReal = 0.0;
        $syncedFromSource = false;

        for ($d = 1; $d <= $daysInMonth; $d++) {
            $savedRow = $savedRowsByDay[$d] ?? null;
            $savedMachines = $savedRow['machines'] ?? [];
            $dayMachs = [];
            $dailyAdm = 0.0;

            foreach ($paramsById as $mId => $param) {
                $savedCell = $savedMachines[$mId] ?? $savedMachines[(string) $mId] ?? null;
                $savedAkhir = (float) ($savedCell['akhir'] ?? 0.0);
                $savedPemakaian = (float) ($savedCell['pemakaian'] ?? 0.0);

                if ($savedCell !== null && ($savedAkhir > 0.0 || $savedPemakaian > 0.0)) {
                    $cell = [
                        'machine_id' => $mId,
                        'awal' => round((float) ($savedCell['awal'] ?? 0.0), 2),
                        'akhir' => round($savedAkhir, 2),
                        'pemakaian' => round($savedPemakaian, 2),
                    ];

                    if ($savedAkhir > 0.0) {
                        $runningAkhir[$mId] = $savedAkhir;
                        $machTotals[$mId]['akhir'] = round($savedAkhir, 2);
                    }
                    if ($d === 1 && $cell['awal'] > 0.0) {
                        $machTotals[$mId]['awal'] = $cell['awal'];
                    }
                } else {
                    $srcCell = $source['daily'][$mId][$d] ?? null;
                    $srcAkhir = (float) ($srcCell['akhir'] ?? 0.0);

                    if ($srcAkhir > 0.0) {
                        $syncedFromSource = true;
                        $awal = $d === 1
                            ? (float) ($param['stand_awal_bln_lalu'] ?? 0.0)
                            : ($runningAkhir[$mId] > 0.0 ? $runningAkhir[$mId] : (float) ($srcCell['awal'] ?? 0.0));

                        $runningAkhir[$mId] = $srcAkhir;
                        $machTotals[$mId]['akhir'] = round($srcAkhir, 2);

                        $faktorKoreksi = (float) ($param['faktor_koreksi'] ?? 1.0) ?: 1.0;
                        $faktorKali = (float) ($param['faktor_kali'] ?? 1.0) ?: 1.0;
                        $pemakaian = $awal > 0.0 && $srcAkhir >= $awal
                            ? round(($srcAkhir - $awal) * $faktorKali * $faktorKoreksi, 2)
                            : 0.0;

                        $cell = [
                            'machine_id' => $mId,
                            'awal' => round($awal, 2),
                            'akhir' => round($srcAkhir, 2),
                            'pemakaian' => $pemakaian,
                        ];
                    } else {
                        $cell = [
                            'machine_id' => $mId,
                            'awal' => $d === 1 ? round((float) ($param['stand_awal_bln_lalu'] ?? 0.0), 2) : 0.0,
                            'akhir' => 0.0,
                            'pemakaian' => 0.0,
                        ];
                    }
                }

                $dayMachs[$mId] = $cell;
                $dailyAdm += (float) $cell['pemakaian'];
                $machTotals[$mId]['pemakaian'] = round($machTotals[$mId]['pemakaian'] + (float) $cell['pemakaian'], 2);
            }

            $adm = round($dailyAdm, 2);
            $real = round((float) ($savedRow['real'] ?? 0.0), 2);
            $totalAdm = round($totalAdm + $adm, 2);
            $totalReal = round($totalReal + $real, 2);

            $readings[] = [
                'tgl' => $d,
                'machines' => $dayMachs,
                'adm' => $adm,
                'real' => $real,
                'selisih' => round($real - $adm, 2),
            ];
        }

        return [
            'machine_parameters' => $machineParameters,
            'readings' => $readings,
            'totals' => [
                'machines' => $machTotals,
                'adm' => $totalAdm,
                'real' => $totalReal,
                'selisih' => round($totalReal - $totalAdm, 2),
            ],
            'catatan' => (string) ($saved['catatan'] ?? ''),
            'has_saved' => true,
            'synced_from_source' => $syncedFromSource,
        ];
    }

    /**
     * Read-only source lookup from Opname BBM (`OperatorOpname`) with fallback to
     * `DailyEngineReport`, plus CalibrationFactor per machine.
     *
     * @param  list<int>  $ulUnitIds
     * @param  list<array{code: string, name: string}>  $availableFuels
     * @param  EloquentCollection<int, Machine>  $machines
     * @return array{opening: array<int, float>, factors: array<int, float>, daily: array<int, array<int, array{awal: float|null, akhir: float|null}>>}
     */
    private function loadSources(
        string $fuelName,
        int $month,
        int $year,
        array $ulUnitIds,
        array $availableFuels,
        EloquentCollection $machines,
    ): array {
        if ($machines->isEmpty()) {
            return ['opening' => [], 'factors' => [], 'daily' => []];
        }

        $startOfMonth = Carbon::create($year, $month, 1)->toDateString();
        $endOfMonth = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $isMfo = str_contains(strtoupper($fuelName), 'MFO');
        $hasNonMfoFuel = collect($availableFuels)->contains(
            fn (array $f): bool => ! str_contains(strtoupper((string) ($f['code'] ?? '')), 'MFO')
        );
        $useOpnameBbm = ! $isMfo || ! $hasNonMfoFuel;
        $standCol = $isMfo ? 'flowmeter_mfo_stand_akhir' : 'flowmeter_hsd_stand_akhir';
        $calType = $isMfo ? CalibrationFactorType::Mfo->value : CalibrationFactorType::Hsd->value;

        $machineIds = $machines->pluck('id')->all();

        $opnamePrevClosing = [];
        $opnameFirstAwal = [];
        $opnameDaily = [];

        if ($useOpnameBbm) {
            $prevOpnames = OperatorOpname::query()
                ->whereIn('unit_id', $ulUnitIds)
                ->where('jenis', OpnameJenis::Bbm)
                ->whereDate('tanggal', '<', $startOfMonth)
                ->orderByDesc('tanggal')
                ->limit(60)
                ->get(['unit_id', 'tanggal', 'data']);

            foreach ($prevOpnames as $opname) {
                $admin = (array) ($opname->data['administrasi'] ?? []);
                foreach ($machineIds as $mId) {
                    if (isset($opnamePrevClosing[$mId])) {
                        continue;
                    }
                    $entry = $admin["m{$mId}"] ?? null;
                    if (is_array($entry) && is_numeric($entry['akhir'] ?? null) && (float) $entry['akhir'] > 0.0) {
                        $opnamePrevClosing[$mId] = (float) $entry['akhir'];
                    }
                }
            }

            $monthOpnames = OperatorOpname::query()
                ->whereIn('unit_id', $ulUnitIds)
                ->where('jenis', OpnameJenis::Bbm)
                ->whereBetween('tanggal', [$startOfMonth, $endOfMonth])
                ->orderBy('tanggal')
                ->get(['unit_id', 'tanggal', 'data']);

            foreach ($monthOpnames as $opname) {
                $day = (int) $opname->tanggal->day;
                $admin = (array) ($opname->data['administrasi'] ?? []);
                foreach ($machineIds as $mId) {
                    $entry = $admin["m{$mId}"] ?? null;
                    if (! is_array($entry)) {
                        continue;
                    }

                    $awal = is_numeric($entry['awal'] ?? null) && (float) $entry['awal'] > 0.0 ? (float) $entry['awal'] : null;
                    $akhir = is_numeric($entry['akhir'] ?? null) && (float) $entry['akhir'] > 0.0 ? (float) $entry['akhir'] : null;

                    if ($awal !== null && ! isset($opnameFirstAwal[$mId])) {
                        $opnameFirstAwal[$mId] = $awal;
                    }

                    if ($awal !== null || $akhir !== null) {
                        $opnameDaily[$mId][$day] = ['awal' => $awal, 'akhir' => $akhir];
                    }
                }
            }
        }

        // DailyEngineReport fallback (prev closing & month daily readings).
        $reportPrevClosing = [];
        foreach (DailyEngineReport::query()
            ->whereIn('engine_id', $machineIds)
            ->where('report_date', '<', $startOfMonth)
            ->whereNotNull($standCol)
            ->orderByDesc('report_date')
            ->get(['engine_id', $standCol]) as $rep) {
            if (! isset($reportPrevClosing[$rep->engine_id])) {
                $val = (float) $rep->{$standCol};
                if ($val > 0.0) {
                    $reportPrevClosing[$rep->engine_id] = $val;
                }
            }
        }

        $reportDaily = [];
        foreach (DailyEngineReport::query()
            ->whereIn('engine_id', $machineIds)
            ->whereBetween('report_date', [$startOfMonth, $endOfMonth])
            ->whereNotNull($standCol)
            ->get(['engine_id', 'report_date', $standCol]) as $rep) {
            $day = (int) $rep->report_date->day;
            $val = (float) $rep->{$standCol};
            if ($val > 0.0) {
                $reportDaily[$rep->engine_id][$day] = $val;
            }
        }

        $opening = [];
        $factors = [];
        $daily = [];

        foreach ($machines as $mach) {
            $mId = $mach->id;
            $opening[$mId] = $opnamePrevClosing[$mId]
                ?? $opnameFirstAwal[$mId]
                ?? $reportPrevClosing[$mId]
                ?? 0.0;

            $calFactor = ! OperasiCalculator::hasFactors() ? null : CalibrationFactor::query()
                ->where('unit_id', $mach->unit_id)
                ->where(function ($q) use ($mach): void {
                    $q->where('engine_id', $mach->id)->orWhereNull('engine_id');
                })
                ->where('effective_date', '<=', $endOfMonth)
                ->orderByRaw('CASE WHEN factor_type = ? THEN 0 ELSE 1 END', [$calType])
                ->orderByRaw('engine_id IS NULL')
                ->orderByDesc('effective_date')
                ->value('value');

            $factors[$mId] = $calFactor !== null ? round((float) $calFactor, 7) : 1.0;

            for ($d = 1; $d <= 31; $d++) {
                $opCell = $opnameDaily[$mId][$d] ?? null;
                $repAkhir = $reportDaily[$mId][$d] ?? null;
                $akhir = $opCell['akhir'] ?? $repAkhir ?? null;
                $awal = $opCell['awal'] ?? null;

                if ($akhir !== null || $awal !== null) {
                    $daily[$mId][$d] = ['awal' => $awal, 'akhir' => $akhir];
                }
            }
        }

        return [
            'opening' => $opening,
            'factors' => $factors,
            'daily' => $daily,
        ];
    }

    /**
     * Load saved Stand Flow Meter data for the UL. If multiple legacy per-unit
     * records exist before the UL merge, combine them day-by-day (by `tgl`) and
     * machine-by-machine rather than concatenating day lists.
     *
     * @param  list<int>  $ulUnitIds
     * @return array{machine_parameters: array<int, mixed>, readings: array<int, mixed>, totals: array<string, mixed>, catatan: string}|null
     */
    private function mergedStandMeter(Unit $induk, string $fuelName, int $month, int $year, array $ulUnitIds, int $daysInMonth): ?array
    {
        $records = OperasiStandMeter::query()
            ->whereIn('unit_id', $ulUnitIds)
            ->where('fuel_name', $fuelName)
            ->where('month', $month)
            ->where('year', $year)
            ->get();

        if ($records->isEmpty()) {
            return null;
        }

        if ($records->count() === 1) {
            $only = $records->first();

            return [
                'machine_parameters' => $only->machine_parameters ?? [],
                'readings' => $only->readings ?? [],
                'totals' => $only->totals ?? [],
                'catatan' => $only->catatan ?? '',
            ];
        }

        // Put sibling units first and the induk last so any induk value overrides overlapping keys cleanly.
        $ordered = $records->sortBy(fn (OperasiStandMeter $r): int => $r->unit_id === $induk->id ? 1 : 0)->values();

        $paramsById = [];
        $days = [];
        $catatan = '';

        foreach ($ordered as $record) {
            foreach ($record->machine_parameters ?? [] as $param) {
                if (isset($param['id'])) {
                    $paramsById[(int) $param['id']] = $param;
                }
            }

            foreach ($record->readings ?? [] as $row) {
                $day = (int) ($row['tgl'] ?? 0);
                if ($day < 1 || $day > $daysInMonth) {
                    continue;
                }

                $days[$day] ??= ['machines' => [], 'real' => 0.0];
                foreach ($row['machines'] ?? [] as $machineId => $cell) {
                    $mId = (int) ($cell['machine_id'] ?? $machineId);
                    $days[$day]['machines'][$mId] = $cell;
                }
                $days[$day]['real'] += (float) ($row['real'] ?? 0);
            }

            if ($catatan === '' && is_string($record->catatan) && trim($record->catatan) !== '') {
                $catatan = $record->catatan;
            }
        }

        $machineIds = array_keys($paramsById);
        $readings = [];
        $machTotals = [];
        foreach ($machineIds as $mId) {
            $machTotals[$mId] = ['awal' => 0.0, 'akhir' => 0.0, 'pemakaian' => 0.0];
        }
        $totalAdm = 0.0;
        $totalReal = 0.0;

        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dayMachines = $days[$d]['machines'] ?? [];
            $adm = 0.0;
            foreach ($dayMachines as $mId => $cell) {
                $pemakaian = (float) ($cell['pemakaian'] ?? 0);
                $adm += $pemakaian;
                if (! isset($machTotals[$mId])) {
                    $machTotals[$mId] = ['awal' => 0.0, 'akhir' => 0.0, 'pemakaian' => 0.0];
                }
                $machTotals[$mId]['pemakaian'] = round($machTotals[$mId]['pemakaian'] + $pemakaian, 2);
                if ((float) ($cell['akhir'] ?? 0) > 0) {
                    $machTotals[$mId]['akhir'] = (float) $cell['akhir'];
                }
                if ($d === 1 && (float) ($cell['awal'] ?? 0) > 0) {
                    $machTotals[$mId]['awal'] = (float) $cell['awal'];
                }
            }

            $adm = round($adm, 2);
            $real = round((float) ($days[$d]['real'] ?? 0), 2);
            $totalAdm = round($totalAdm + $adm, 2);
            $totalReal = round($totalReal + $real, 2);

            $readings[] = [
                'tgl' => $d,
                'machines' => $dayMachines,
                'adm' => $adm,
                'real' => $real,
                'selisih' => round($real - $adm, 2),
            ];
        }

        return [
            'machine_parameters' => array_values($paramsById),
            'readings' => $readings,
            'totals' => [
                'machines' => $machTotals,
                'adm' => $totalAdm,
                'real' => $totalReal,
                'selisih' => round($totalReal - $totalAdm, 2),
            ],
            'catatan' => $catatan,
        ];
    }
}
