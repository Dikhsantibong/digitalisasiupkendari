<?php

namespace App\Services\Broadcast;

use App\Enums\MachineStatus;
use App\Models\LogsheetParameter;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReading;
use App\Models\Unit;
use App\Services\Operasi\LogsheetMachineHours;
use App\Services\Operator\OpnameSheet;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * The figures of the Laporan Data Engine of a unit at an hour, once for both
 * forms it is sent in: the chat ({@see Blocks\DataEngineBlock}) and the picture
 * ({@see EngineCard}). HOP, then each active machine with its daya terpasang,
 * DMN, DMN/SLO and DMP (Master Mesin) and its beban, kVAR, cos φ, status and keterangan
 * at that hour (Logsheet), Total Beban and Cadangan Daya.
 *
 * Nothing is guessed: a value that is not in the Logsheet of that hour or not in
 * the master is null.
 *
 * @phpstan-type Reading array{beban?: float, kvar?: float, cos_phi?: float}
 * @phpstan-type EngineRow array{name: string, capacity: float|null, dmn: float|null, dmn_slo: float|null, dmp: float|null, dmp_kw: float|null, load: float|null, kvar: float|null, cos_phi: float|null, status: string|null, note: string|null}
 * @phpstan-type Power array{installed: float|null, dmn: float|null, dmn_slo: float|null, dmp: float|null}
 * @phpstan-type Report array{hop: float|null, machines: list<EngineRow>, total_load: float, total_kvar: float|null, reserve: float|null, power: Power}
 */
class EngineReport
{
    /**
     * The generator load (kW) of a form, the main lembar first; the others only
     * count when the main one has no value at that hour.
     *
     * @var list<string>
     */
    private const LOAD_CODES = ['LOAD', 'L01_BEBAN', 'BEBAN', 'CCR1_POWER_MW', 'MAK_BEBAN_L3'];

    /** Master Mesin held MW on many machines (1,70) before 2026-12-28; below this a figure is MW. */
    public const MW_BELOW = 50;

    public function __construct(
        private readonly LogsheetMachineHours $machineHours,
        private readonly OpnameSheet $opname,
    ) {}

    /**
     * @return Report
     */
    public function of(Unit $unit, Carbon $date, string $slot): array
    {
        $machines = Machine::query()->where('unit_id', $unit->id)->where('is_active', true)->get()->sortBy('name', SORT_NATURAL)->values();
        $readings = $this->readings($machines, $date, $slot);
        $states = $this->states($machines, $date, $slot);

        $totalLoad = 0.0;
        $ready = 0.0;
        $rows = [];
        foreach ($machines as $machine) {
            $reading = $readings[$machine->id] ?? [];
            $load = $reading['beban'] ?? null;
            // A machine never marked but with a load was running.
            $status = $states[$machine->id]['status'] ?? ($load !== null ? MachineStatus::Ops : null);
            $supply = self::figure($machine->daya_mampu_pasok_kw ?? $machine->daya_mampu_netto_kw);
            $totalLoad += $load ?? 0.0;

            // Ready to serve = running or reserve; unknown as long as one of them has no daya mampu in the master.
            if ($status === MachineStatus::Ops || $status === MachineStatus::Rsh) {
                $ready = $ready === null || $supply === null ? null : $ready + self::kilowatt($supply);
            }

            $rows[] = [
                'name' => $machine->name,
                'capacity' => self::figure($machine->capacity_kw),
                'dmn' => self::figure($machine->daya_mampu_netto_kw),
                'dmn_slo' => self::figure($machine->daya_mampu_slo_kw),
                'dmp' => $supply,
                'dmp_kw' => $supply === null ? null : self::kilowatt($supply),
                'load' => $load,
                'kvar' => $reading['kvar'] ?? null,
                'cos_phi' => $reading['cos_phi'] ?? null,
                'status' => $status?->value,
                'note' => $this->note($status, $states[$machine->id]['note'] ?? null, $load, $slot),
            ];
        }

        return [
            'hop' => $this->opname->hariOperasi($unit, $date->toDateString()),
            'machines' => $rows,
            'total_load' => $totalLoad,
            'total_kvar' => array_filter(array_column($rows, 'kvar'), fn (?float $kvar): bool => $kvar !== null) === [] ? null : (float) array_sum(array_column($rows, 'kvar')),
            'reserve' => $ready === null ? null : max(0.0, $ready - $totalLoad),
            'power' => [
                'installed' => $this->total($rows, 'capacity'),
                'dmn' => $this->total($rows, 'dmn'),
                'dmn_slo' => $this->total($rows, 'dmn_slo'),
                'dmp' => $this->total($rows, 'dmp'),
            ],
        ];
    }

    /**
     * A master figure of all machines together (kW); null as long as one of them has none.
     *
     * @param  list<EngineRow>  $rows
     */
    private function total(array $rows, string $field): ?float
    {
        $figures = array_column($rows, $field);

        return $figures === [] || in_array(null, $figures, true) ? null : array_sum(array_map(self::kilowatt(...), $figures));
    }

    /**
     * Beban, kVAR and cos φ of each machine at the hour. Midnight is 24:00 on
     * the sheet of the day it closes, or 00:00 on the next day's in the forms
     * that start there.
     *
     * @param  Collection<int, Machine>  $machines
     * @return array<int, Reading>
     */
    private function readings(Collection $machines, Carbon $date, string $slot): array
    {
        $fields = LogsheetParameter::query()
            ->whereNull('group_label')
            ->where(fn ($query) => $query->whereIn('code', self::LOAD_CODES)->orWhere('code', 'like', '%KVAR')->orWhere('code', 'like', '%COS%'))
            ->get(['id', 'code'])
            ->mapWithKeys(fn (LogsheetParameter $parameter): array => [$parameter->id => self::fieldOf($parameter->code)])
            ->filter();

        $moments = [$date->toDateString() => $slot];
        if ($slot === '24:00') {
            $moments[$date->copy()->addDay()->toDateString()] = '00:00';
        } elseif ($slot === '00:00') {
            $moments[$date->copy()->subDay()->toDateString()] = '24:00';
        }

        $found = [];
        foreach ($moments as $day => $time) {
            $engines = OperatorLogsheet::query()->whereIn('engine_id', $machines->modelKeys())->whereDate('log_date', $day)->pluck('engine_id', 'id');

            OperatorLogsheetReading::query()
                ->whereIn('logsheet_id', $engines->keys())
                ->whereIn('parameter_id', $fields->keys())
                ->whereIn('time_slot', [$time, "{$time}:00"])
                ->whereNotNull('value')
                ->orderBy('parameter_id')
                ->get(['logsheet_id', 'parameter_id', 'value'])
                ->sortBy(fn (OperatorLogsheetReading $reading): int => $fields[$reading->parameter_id][1])
                ->each(function (OperatorLogsheetReading $reading) use ($engines, $fields, &$found): void {
                    $found[(int) $engines[$reading->logsheet_id]][$fields[$reading->parameter_id][0]] ??= (float) $reading->value;
                });
        }

        return $found;
    }

    /**
     * Which figure a logsheet parameter holds, with its order of preference.
     * The CBM lembar, the kWh meters and the feeders are not the generator's.
     *
     * @return array{0: 'beban'|'kvar'|'cos_phi', 1: int}|null
     */
    private static function fieldOf(string $code): ?array
    {
        $load = array_search($code, self::LOAD_CODES, true);

        return match (true) {
            $load !== false => ['beban', $load],
            preg_match('/^CBM_|KWH|FEEDER/', $code) === 1 => null,
            preg_match('/(^|_)KVAR$/', $code) === 1 => ['kvar', 0],
            preg_match('/(^|_)COS_(PHI|Q)$/', $code) === 1 => ['cos_phi', 0],
            default => null,
        };
    }

    /**
     * The status mesin at the hour, by the rules of the Logsheet: the one
     * recorded that day, else the last one entered on the days before.
     *
     * @param  Collection<int, Machine>  $machines
     * @return array<int, array{status: MachineStatus|null, note: string|null}>
     */
    private function states(Collection $machines, Carbon $date, string $slot): array
    {
        $sheets = OperatorLogsheet::query()->whereIn('engine_id', $machines->modelKeys())->whereDate('log_date', $date->toDateString())
            ->get(['id', 'engine_id', 'machine_status', 'machine_status_note', 'slot_statuses'])->keyBy('engine_id');
        $carried = $this->machineHours->lastKnown($machines->modelKeys(), $date->toDateString());

        return $machines->mapWithKeys(function (Machine $machine) use ($sheets, $carried, $slot): array {
            $sheet = $sheets->get($machine->id);
            $before = $carried[$machine->id] ?? null;
            $recorded = $sheet?->slot_statuses ?? [];
            $status = $recorded === [] && $sheet?->machine_status !== null
                ? $sheet->machine_status
                : LogsheetMachineHours::statusAt($recorded, $before['status'] ?? null, $slot);

            // A reason belongs to the status it was written with.
            $note = match (true) {
                $status === null => null,
                $sheet?->machine_status === $status => $sheet->machine_status_note,
                ($before['status'] ?? null) === $status => $before['note'],
                default => null,
            };

            return [$machine->id => ['status' => $status, 'note' => $note]];
        })->all();
    }

    private function note(?MachineStatus $status, ?string $note, ?float $load, string $slot): ?string
    {
        if (filled($note)) {
            return trim((string) $note);
        }

        return $status === MachineStatus::Ops && $load === null
            ? 'Logsheet pukul '.str_replace(':', '.', $slot).' belum diisi'
            : null;
    }

    /** A figure of Master Mesin in kW. */
    public static function kilowatt(float $value): float
    {
        return $value < self::MW_BELOW ? $value * 1000 : $value;
    }

    private static function figure(string|float|null $value): ?float
    {
        return $value === null ? null : (float) $value;
    }
}
