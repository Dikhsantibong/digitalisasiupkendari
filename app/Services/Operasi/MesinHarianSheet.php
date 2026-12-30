<?php

namespace App\Services\Operasi;

use App\Enums\MesinHarianJenis;
use App\Enums\StatusCodeCategory;
use App\Models\EngineStatusLog;
use App\Models\LogsheetParameter;
use App\Models\Machine;
use App\Models\OperasiMesinHarian;
use App\Models\OperatorLogsheetReading;
use App\Models\OperatorStartStop;
use App\Models\Unit;
use App\Services\Broadcast\EngineReport;
use App\Services\Reports\UlReportScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Beban Tertinggi (the highest load of the day, kW, taken from the operators'
 * logsheet LOAD) and Jumlah Kali Gangguan
 * (the number of disturbances of the day) per mesin. Beban Tertinggi keeps a
 * daya mampu per machine (the DMN of Master Mesin until it is changed here, see
 * dayaMampu()) and takes the maximum; Jumlah Kali Gangguan sums and can be taken
 * from the Star-Stop gangguan entries, whose times and notes are listed.
 * Tara Kalor (kCal/kWh) is auto-calculated from daily BBM × kalor ÷ kWh
 * produksi (with manual cell overrides preserved in params.overrides) and averaged.
 */
class MesinHarianSheet
{
    public function __construct(
        private readonly LogsheetMachineHours $logsheetHours,
        private readonly KwhSheet $kwh,
        private readonly PemakaianBbmSheet $bbm,
        private readonly RekapPenerimaanBbmSheet $penerimaan,
    ) {}

    /**
     * @return list<array{id: int, name: string, merk: string|null, type: string|null, serial_number: string|null, capacity_kw: float|null, daya_mampu: float|null}>
     */
    public function machines(Unit $unit): array
    {
        return Machine::query()
            ->where('unit_id', $unit->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Machine $machine): array => [
                'id' => $machine->id,
                'name' => $machine->name,
                'merk' => Machine::resolveMerk($machine->merk, $machine->name),
                'type' => $machine->type,
                'serial_number' => $machine->serial_number,
                'capacity_kw' => $machine->capacity_kw === null ? null : (float) $machine->capacity_kw,
                'daya_mampu' => $machine->daya_mampu_netto_kw === null ? null : (float) $machine->daya_mampu_netto_kw,
            ])
            ->all();
    }

    public function record(Unit $unit, MesinHarianJenis $jenis, int $month, int $year): ?OperasiMesinHarian
    {
        return UlReportScope::first(OperasiMesinHarian::query()->where('unit_id', $unit->id)->where('jenis', $jenis)->where('month', $month)->where('year', $year));
    }

    /**
     * @param  array<array-key, mixed>  $readings
     * @param  list<array{id: int}>  $machines
     * @return array<int, array<int, float>>
     */
    public function sanitize(MesinHarianJenis $jenis, array $readings, array $machines, int $daysInMonth): array
    {
        $clean = [];

        foreach ($machines as $machine) {
            $row = $readings[$machine['id']] ?? $readings[(string) $machine['id']] ?? null;
            if (! is_array($row)) {
                continue;
            }

            foreach ($row as $day => $value) {
                $day = (int) $day;
                $number = is_numeric($value) ? (float) $value : 0.0;
                $number = $jenis === MesinHarianJenis::KaliGangguan ? (float) (int) round($number) : round($number, 2);

                if ($day >= 1 && $day <= $daysInMonth && $number > 0) {
                    $clean[$machine['id']][$day] = min($number, (float) $jenis->maxValue());
                }
            }

            if (isset($clean[$machine['id']])) {
                ksort($clean[$machine['id']]);
            }
        }

        return $clean;
    }

    /**
     * Per machine and per day: the highest (beban), the sum (gangguan) or
     * the average of the filled cells (tara kalor). The unit figure is the
     * highest daily sum (beban), the month's sum (gangguan) or the average of
     * every filled cell (tara kalor).
     *
     * @param  array<int|string, array<int|string, float>>  $readings
     * @param  list<array{id: int}>  $machines
     * @return array{by_machine: array<int, float>, by_day: array<int, float>, total: float}
     */
    public function summarize(MesinHarianJenis $jenis, array $readings, array $machines, int $daysInMonth): array
    {
        $aggregation = $jenis->aggregation();
        $average = fn (array $values): float => ($filled = array_filter($values, fn (float $value): bool => $value > 0)) === [] ? 0.0 : array_sum($filled) / count($filled);

        $byMachine = [];
        $cells = [];
        foreach ($machines as $machine) {
            $values = array_map('floatval', array_values($readings[$machine['id']] ?? []));
            $cells = [...$cells, ...$values];
            $byMachine[$machine['id']] = round(match ($aggregation) {
                'max' => (float) ($values === [] ? 0 : max($values)),
                'sum' => array_sum($values),
                'average' => $average($values),
            }, 2);
        }

        $byDay = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $values = array_map(fn (array $machine): float => (float) ($readings[$machine['id']][$day] ?? 0), $machines);
            $byDay[$day] = round($aggregation === 'average' ? $average($values) : array_sum($values), 2);
        }

        return [
            'by_machine' => $byMachine,
            'by_day' => $byDay,
            'total' => round(match ($aggregation) {
                'max' => (float) max([0, ...array_values($byDay)]),
                'sum' => array_sum($byDay),
                'average' => $average($cells),
            }, 2),
        ];
    }

    /**
     * Beban Tertinggi per mesin per tanggal: the highest LOAD (kW) of the
     * operators' logsheet that day. A day without a logsheet keeps the value
     * saved on the sheet before. Cells manually edited in Pengusahaan (stored
     * in params.overrides) always win over the logsheet value without modifying
     * the Operator logsheet.
     *
     * @param  list<array{id: int}>  $machines
     * @return array<int, array<int, float>>
     */
    public function bebanTertinggi(Unit $unit, int $month, int $year, array $machines): array
    {
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $record = $this->record($unit, MesinHarianJenis::BebanTinggi, $month, $year);
        $saved = $this->sanitize(MesinHarianJenis::BebanTinggi, $record?->readings ?? [], $machines, $daysInMonth);
        $auto = $this->autoReadingsWithDays($unit, MesinHarianJenis::BebanTinggi, $month, $year, $machines);

        foreach ($auto['readings'] as $machineId => $days) {
            foreach ($days as $day => $value) {
                $saved[$machineId][$day] = $value;
            }
            ksort($saved[$machineId]);
        }

        $overrides = is_array($record?->params['overrides'] ?? null) ? $record->params['overrides'] : [];

        return $this->applyOverrides($saved, $overrides, $machines, $daysInMonth);
    }

    /**
     * The highest LOAD (kW) reading of each machine's logsheet per day.
     *
     * @param  list<array{id: int}>  $machines
     * @return array<int, array<int, float>>
     */
    public function bebanFromLogsheet(Unit $unit, int $month, int $year, array $machines): array
    {
        $max = [];
        foreach ($this->loadReadings($unit, $month, $year, array_column($machines, 'id')) as $row) {
            $day = (int) Carbon::parse($row->log_date)->day;
            $value = (float) $row->value;
            if ($value > ($max[$row->engine_id][$day] ?? 0)) {
                $max[$row->engine_id][$day] = $value;
            }
        }

        return $this->sanitize(MesinHarianJenis::BebanTinggi, $max, $machines, Carbon::create($year, $month, 1)->daysInMonth);
    }

    /**
     * The LOAD (kW) of each active mesin per day and logsheet hour ("HH:MM").
     * A mesin read twice in an hour (LOAD and Logsheet Lokal) counts once.
     *
     * @return array<int, array<string, array<int, float>>> day → jam → mesin id → kW
     */
    public function bebanPerJam(Unit $unit, int $month, int $year): array
    {
        return OperasiBookMemo::remember(
            'beban-per-jam:'.OperasiBookMemo::scopeKey($unit, $month, $year),
            function () use ($unit, $month, $year): array {
                $machineIds = Machine::query()->where('unit_id', $unit->id)->where('is_active', true)->pluck('id')->all();

                $loads = [];
                foreach ($this->loadReadings($unit, $month, $year, $machineIds) as $row) {
                    $day = (int) Carbon::parse($row->log_date)->day;
                    $jam = substr((string) $row->time_slot, 0, 5);
                    $loads[$day][$jam][$row->engine_id] = max((float) $row->value, $loads[$day][$jam][$row->engine_id] ?? 0.0);
                }

                return $loads;
            },
        );
    }

    /**
     * The LOAD (kW) readings of these mesin in the month's logsheets.
     *
     * @param  list<int>  $machineIds
     * @return Collection<int, OperatorLogsheetReading>
     */
    private function loadReadings(Unit $unit, int $month, int $year, array $machineIds): Collection
    {
        // Every logsheet template (jenis mesin) has its own LOAD parameter; PLTD Poasia
        // also reads Beban on Logsheet Lokal 01 (L01_BEBAN).
        $loadIds = LogsheetParameter::query()->whereIn('code', ['LOAD', 'L01_BEBAN'])->pluck('id')->all();
        if ($loadIds === [] || $machineIds === []) {
            return new Collection;
        }

        return OperatorLogsheetReading::query()
            ->join('operator_logsheets', 'operator_logsheets.id', '=', 'operator_logsheet_readings.logsheet_id')
            ->whereIn('operator_logsheets.unit_id', UlReportScope::unitIdsFor($unit->id))
            ->whereIn('operator_logsheets.engine_id', $machineIds)
            ->whereYear('operator_logsheets.log_date', $year)
            ->whereMonth('operator_logsheets.log_date', $month)
            ->whereIn('operator_logsheet_readings.parameter_id', $loadIds)
            ->whereNotNull('operator_logsheet_readings.value')
            ->get(['operator_logsheets.engine_id', 'operator_logsheets.log_date', 'operator_logsheet_readings.time_slot', 'operator_logsheet_readings.value'])
            ->toBase();
    }

    /**
     * Jumlah Kali Gangguan per mesin per tanggal: the stops recorded as
     * gangguan in Start Stop Engine (modul Operator) or FO in Logsheet Operator.
     * Cells manually edited in Pengusahaan (params.overrides) always win over
     * auto-pulled values without changing Operator data.
     *
     * @param  list<array{id: int}>  $machines
     * @return array<int, array<int, float>>
     */
    public function kaliGangguan(Unit $unit, int $month, int $year, array $machines): array
    {
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $record = $this->record($unit, MesinHarianJenis::KaliGangguan, $month, $year);
        $readings = $this->sanitize(MesinHarianJenis::KaliGangguan, $record?->readings ?? [], $machines, $daysInMonth);
        $auto = $this->autoReadingsWithDays($unit, MesinHarianJenis::KaliGangguan, $month, $year, $machines);

        foreach ($auto['auto_days'] as $machineId => $days) {
            foreach (array_keys($days) as $day) {
                $value = $auto['readings'][$machineId][$day] ?? null;
                if ($value !== null && $value > 0) {
                    $readings[$machineId][$day] = $value;
                } else {
                    unset($readings[$machineId][$day]);
                }
            }
            if (isset($readings[$machineId])) {
                ksort($readings[$machineId]);
            }
        }

        $overrides = is_array($record?->params['overrides'] ?? null) ? $record->params['overrides'] : [];

        return $this->applyOverrides($readings, $overrides, $machines, $daysInMonth);
    }

    /**
     * Tara Kalor (kCal/kWh) per mesin per tanggal: saved values, overlaid by
     * auto-calculated values from daily BBM × kalor ÷ kWh produksi, with
     * manual edits in params.overrides always winning.
     *
     * @param  list<array{id: int}>  $machines
     * @return array<int, array<int, float>>
     */
    public function taraKalor(Unit $unit, int $month, int $year, array $machines): array
    {
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $record = $this->record($unit, MesinHarianJenis::TaraKalor, $month, $year);
        $saved = $this->sanitize(MesinHarianJenis::TaraKalor, $record?->readings ?? [], $machines, $daysInMonth);
        $auto = $this->autoReadingsWithDays($unit, MesinHarianJenis::TaraKalor, $month, $year, $machines);

        foreach ($auto['readings'] as $machineId => $days) {
            foreach ($days as $day => $value) {
                $saved[$machineId][$day] = $value;
            }
            ksort($saved[$machineId]);
        }

        $overrides = is_array($record?->params['overrides'] ?? null) ? $record->params['overrides'] : [];

        return $this->applyOverrides($saved, $overrides, $machines, $daysInMonth);
    }

    /**
     * Daily Tara Kalor calculated from effective BBM consumption × weighted
     * fuel nilai_kalor (Rekap Penerimaan BBM, else 10289 × 0.949) ÷ daily kWh
     * produksi (Stand kWh Harian incl. Opname kWh).
     *
     * @param  list<array{id: int}>  $machines
     * @return array<int, array<int, float>>
     */
    public function taraKalorFromInputs(Unit $unit, int $month, int $year, array $machines): array
    {
        if ($machines === []) {
            return [];
        }

        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $defaultKalor = KinerjaTermalSheet::KCAL_PER_LITER * KinerjaTermalSheet::DENSITY;
        $kalorByFuel = $this->weightedKalorByFuel($unit, $month, $year);

        $kwhByMachine = collect($this->kwh->harian($unit, $month, $year))->keyBy('machine.id');
        $columns = $this->bbm->columns($unit);
        $bbmReadings = $this->bbm->effectiveReadings($unit, $month, $year, $columns)['readings'];

        $raw = [];
        foreach ($machines as $machine) {
            $mId = $machine['id'];
            $kwhRows = collect($kwhByMachine->get($mId)['rows'] ?? [])->keyBy('day');

            for ($day = 1; $day <= $daysInMonth; $day++) {
                $kwh = (float) ($kwhRows->get($day)['produksi'] ?? 0);
                if ($kwh <= 0) {
                    continue;
                }

                $kalori = 0.0;
                foreach ($columns as $fuel) {
                    $key = $this->bbm->key($fuel['code'], $mId);
                    $liter = (float) ($bbmReadings[$key][$day] ?? 0);
                    if ($liter > 0) {
                        $kalori += $liter * ($kalorByFuel[strtoupper($fuel['code'])] ?? $defaultKalor);
                    }
                }

                if ($kalori > 0) {
                    $raw[$mId][$day] = round($kalori / $kwh, 2);
                }
            }
        }

        return $this->sanitize(MesinHarianJenis::TaraKalor, $raw, $machines, $daysInMonth);
    }

    /**
     * Weighted average nilai_kalor per fuel code (upper-case) from Rekap Penerimaan BBM.
     *
     * @return array<string, float>
     */
    private function weightedKalorByFuel(Unit $unit, int $month, int $year): array
    {
        $record = $this->penerimaan->record(UlReportScope::induk($unit), $month, $year);
        $rows = $this->penerimaan->rows($this->penerimaan->sourceRows(UlReportScope::unitIdsFor($unit->id), $month, $year), $record?->overrides ?? []);

        $sum = [];
        $liters = [];
        foreach ($rows as $row) {
            $kalor = PersediaanSheet::liters((string) ($row['nilai_kalor'] ?? ''));
            $fuel = strtoupper(trim((string) ($row['jenis_bbm'] ?? '')));
            if ($kalor <= 0 || $fuel === '') {
                continue;
            }
            $liter = max(PersediaanSheet::liters((string) ($row['volume_liter'] ?? '')), 1.0);
            $sum[$fuel] = ($sum[$fuel] ?? 0.0) + $kalor * $liter;
            $liters[$fuel] = ($liters[$fuel] ?? 0.0) + $liter;
        }

        $result = [];
        foreach ($sum as $fuel => $total) {
            $result[$fuel] = $total / $liters[$fuel];
        }

        return $result;
    }

    /**
     * Pure auto-pulled readings (without saved readings or overrides) and the
     * map of (machineId => day => true) that currently have an Operator source.
     *
     * @param  list<array{id: int}>  $machines
     * @return array{readings: array<int, array<int, float>>, auto_days: array<int, array<int, true>>}
     */
    public function autoReadingsWithDays(Unit $unit, MesinHarianJenis $jenis, int $month, int $year, array $machines): array
    {
        if ($jenis === MesinHarianJenis::BebanTinggi) {
            $readings = $this->bebanFromLogsheet($unit, $month, $year, $machines);
            $autoDays = [];
            foreach ($readings as $machineId => $days) {
                foreach (array_keys($days) as $day) {
                    $autoDays[$machineId][$day] = true;
                }
            }

            return ['readings' => $readings, 'auto_days' => $autoDays];
        }

        if ($jenis === MesinHarianJenis::TaraKalor) {
            $readings = $this->taraKalorFromInputs($unit, $month, $year, $machines);
            $autoDays = [];
            foreach ($readings as $machineId => $days) {
                foreach (array_keys($days) as $day) {
                    $autoDays[$machineId][$day] = true;
                }
            }

            return ['readings' => $readings, 'auto_days' => $autoDays];
        }

        if ($jenis !== MesinHarianJenis::KaliGangguan) {
            return ['readings' => [], 'auto_days' => []];
        }

        $runs = OperatorStartStop::query()
            ->where('unit_id', $unit->id)
            ->whereIn('engine_id', array_column($machines, 'id'))
            ->whereYear('tanggal', $year)
            ->whereMonth('tanggal', $month)
            ->get(['engine_id', 'tanggal', 'penyebab_stop']);

        $readings = [];
        $autoDays = [];
        $startStopDays = [];

        foreach ($runs->groupBy(fn (OperatorStartStop $run): string => $run->engine_id.'|'.$run->tanggal->day) as $group) {
            $first = $group->first();
            $day = $first->tanggal->day;
            $autoDays[$first->engine_id][$day] = true;
            $startStopDays[$first->engine_id][$day] = true;
            $count = $group->where('penyebab_stop', 'gangguan')->count();
            if ($count > 0) {
                $readings[$first->engine_id][$day] = (float) $count;
            }
        }

        $fromLogsheet = $this->logsheetHours->month($unit, $month, $year, array_column($machines, 'id'));
        foreach ($fromLogsheet['days'] as $machineId => $days) {
            foreach (array_keys($days) as $day) {
                $autoDays[$machineId][$day] = true;
                $count = (float) ($fromLogsheet['gangguan'][$machineId][$day] ?? 0);
                $value = isset($startStopDays[$machineId][$day]) ? max($count, (float) ($readings[$machineId][$day] ?? 0)) : $count;
                if ($value > 0) {
                    $readings[$machineId][$day] = $value;
                } else {
                    unset($readings[$machineId][$day]);
                }
            }
        }

        foreach ($readings as &$row) {
            ksort($row);
        }
        unset($row);

        return ['readings' => array_filter($readings), 'auto_days' => $autoDays];
    }

    /**
     * Compute per-cell Pengusahaan overrides against current Operator auto-pulled
     * readings. Only cells with an active Operator source that differ from the
     * auto value are recorded (0.0 means explicitly cleared by the user).
     *
     * @param  array<int, array<int, float>>  $posted
     * @param  array{readings: array<int, array<int, float>>, auto_days: array<int, array<int, true>>}  $auto
     * @param  list<array{id: int}>  $machines
     * @return array<string, float>
     */
    public function overridesFrom(array $posted, array $auto, array $machines, int $daysInMonth): array
    {
        $overrides = [];

        foreach ($machines as $machine) {
            $machineId = $machine['id'];
            foreach (array_keys($auto['auto_days'][$machineId] ?? []) as $day) {
                if ($day < 1 || $day > $daysInMonth) {
                    continue;
                }

                $postedVal = round((float) ($posted[$machineId][$day] ?? 0.0), 2);
                $autoVal = round((float) ($auto['readings'][$machineId][$day] ?? 0.0), 2);

                if (abs($postedVal - $autoVal) > 0.001) {
                    $overrides["{$machineId}.{$day}"] = $postedVal;
                }
            }
        }

        return $overrides;
    }

    /**
     * Apply Pengusahaan manual cell overrides on top of readings.
     *
     * @param  array<int, array<int, float>>  $readings
     * @param  array<string, mixed>  $overrides
     * @param  list<array{id: int}>  $machines
     * @return array<int, array<int, float>>
     */
    public function applyOverrides(array $readings, array $overrides, array $machines, int $daysInMonth): array
    {
        if ($overrides === []) {
            return array_filter($readings);
        }

        $allowed = array_flip(array_column($machines, 'id'));

        foreach ($overrides as $key => $value) {
            $parts = explode('.', (string) $key);
            if (count($parts) !== 2) {
                continue;
            }

            $machineId = (int) $parts[0];
            $day = (int) $parts[1];
            if (! isset($allowed[$machineId]) || $day < 1 || $day > $daysInMonth) {
                continue;
            }

            $val = round((float) $value, 2);
            if ($val <= 0) {
                unset($readings[$machineId][$day]);
            } else {
                $readings[$machineId][$day] = $val;
                ksort($readings[$machineId]);
            }
        }

        return array_filter($readings);
    }

    /**
     * The readings of a sheet as every page and report must show them: Beban
     * Tertinggi from the logsheet, Jumlah Kali Gangguan from Start Stop
     * Engine, Tara Kalor from the BBM and kWh of the day.
     *
     * @param  list<array{id: int}>  $machines
     * @return array<int, array<int, float>>
     */
    public function readingsOf(MesinHarianJenis $jenis, Unit $unit, int $month, int $year, array $machines): array
    {
        return match ($jenis) {
            MesinHarianJenis::BebanTinggi => $this->bebanTertinggi($unit, $month, $year, $machines),
            MesinHarianJenis::KaliGangguan => $this->kaliGangguan($unit, $month, $year, $machines),
            MesinHarianJenis::TaraKalor => $this->taraKalor($unit, $month, $year, $machines),
        };
    }

    /**
     * Daya mampu per machine: this month's, else the DMN of Master Mesin (user,
     * 2026-12-28), else the latest earlier month's, else the daya terpasang. A
     * saved figure below {@see EngineReport::MW_BELOW} is the MW that Master
     * Mesin used to hold under a kW label: the DMN replaces it.
     *
     * @param  list<array{id: int, capacity_kw: float|null, daya_mampu?: float|null}>  $machines
     * @return array<int, float|null>
     */
    public function dayaMampu(Unit $unit, int $month, int $year, array $machines): array
    {
        $saved = $this->record($unit, MesinHarianJenis::BebanTinggi, $month, $year)?->params['daya_mampu'] ?? null;
        $previous = UlReportScope::first(OperasiMesinHarian::query()
            ->where('unit_id', $unit->id)
            ->where('jenis', MesinHarianJenis::BebanTinggi)
            ->where(fn ($query) => $query->where('year', '<', $year)->orWhere(fn ($q) => $q->where('year', $year)->where('month', '<', $month)))
            ->orderByDesc('year')
            ->orderByDesc('month')
        )?->params['daya_mampu'] ?? [];

        $result = [];
        foreach ($machines as $machine) {
            $master = $machine['daya_mampu'] ?? null;
            $own = $saved[$machine['id']] ?? $saved[(string) $machine['id']] ?? null;
            if ($master !== null && (float) $own > 0 && (float) $own < EngineReport::MW_BELOW) {
                $own = null;
            }
            $value = $own ?? $master ?? $previous[$machine['id']] ?? $previous[(string) $machine['id']] ?? $machine['capacity_kw'];
            $result[$machine['id']] = $value === null ? null : (float) $value;
        }

        return $result;
    }

    /**
     * The Star-Stop gangguan entries of the month: the count per machine per
     * day and a note per entry ("Tgl 11 MAK #1 jam 13:34 trip … jam 14:00
     * start kembali").
     *
     * @param  list<array{id: int, name: string}>  $machines
     * @return array{counts: array<int, array<int, float>>, notes: list<string>}
     */
    public function gangguanFromStarStop(Unit $unit, int $month, int $year, array $machines): array
    {
        $names = array_column($machines, 'name', 'id');
        $logs = EngineStatusLog::query()
            ->with('statusCode')
            ->where('engine_status_logs.unit_id', $unit->id)
            ->whereIn('engine_id', array_keys($names))
            ->whereYear('report_date', $year)
            ->whereMonth('report_date', $month)
            ->whereHas('statusCode', fn ($query) => $query->where('category', StatusCodeCategory::Gangguan->value))
            ->orderBy('report_date')
            ->orderBy('start_datetime')
            ->get();

        $counts = [];
        $notes = [];
        foreach ($logs as $log) {
            $day = (int) Carbon::parse($log->report_date)->day;
            $counts[$log->engine_id][$day] = ($counts[$log->engine_id][$day] ?? 0) + 1;

            $start = $log->start_datetime ? Carbon::parse($log->start_datetime)->format('H:i') : null;
            $stop = $log->stop_datetime ? Carbon::parse($log->stop_datetime)->format('H:i') : null;
            $what = trim(($log->statusCode?->label ?? 'gangguan').($log->keterangan ? ', '.$log->keterangan : ''));
            $notes[] = trim(sprintf('Tgl %s %s%s %s%s', Carbon::parse($log->report_date)->format('d/m'), $names[$log->engine_id] ?? '', $start ? " jam {$start}" : '', $what, $stop ? ", jam {$stop} start kembali" : ''));
        }

        return ['counts' => $this->sanitize(MesinHarianJenis::KaliGangguan, $counts, $machines, Carbon::create($year, $month, 1)->daysInMonth), 'notes' => $notes];
    }
}
