<?php

namespace App\Services\Broadcast\Blocks;

use App\Enums\MachineStatus;
use App\Models\LogsheetParameter;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReading;
use App\Models\Unit;
use App\Services\Broadcast\BroadcastContext;
use App\Services\Operasi\LogsheetMachineHours;
use App\Services\Operator\OpnameSheet;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Laporan Data Engine per jam (user, 2026-12-25), in the chat format the user
 * gave: per unit the HOP, then each active machine with its daya terpasang, DMN
 * and DMP (Master Mesin) and its beban, kVAR, cos φ, status and keterangan at
 * the hour of the message (Logsheet), closed by Total Beban and Cadangan Daya.
 *
 * Nothing is guessed: a value that is not in the Logsheet of that hour or not in
 * the master prints "-".
 *
 * @phpstan-type Reading array{beban?: float, kvar?: float, cos_phi?: float}
 */
class DataEngineBlock implements BroadcastBlock
{
    /**
     * The generator load (kW) of a form, the main lembar first; the others only
     * count when the main one has no value at that hour.
     *
     * @var list<string>
     */
    private const LOAD_CODES = ['LOAD', 'L01_BEBAN', 'BEBAN', 'CCR1_POWER_MW', 'MAK_BEBAN_L3'];

    /** Master Mesin holds MW on many machines (1,70); below this a figure is MW. */
    private const MW_BELOW = 50;

    public function __construct(
        private readonly LogsheetMachineHours $machineHours,
        private readonly OpnameSheet $opname,
    ) {}

    public function key(): string
    {
        return 'data_engine';
    }

    public function label(): string
    {
        return 'Data engine per jam';
    }

    public function description(): string
    {
        return 'HOP, daya terpasang, DMN, DMP, beban, kVAR, cos φ, status tiap mesin pada jam data, total beban dan cadangan daya.';
    }

    public function render(BroadcastContext $context): string
    {
        return $context->units()
            ->map(fn (Unit $unit): string => $this->unitText($unit, $context->date, $context->hour()))
            ->implode("\n\n\n");
    }

    private function unitText(Unit $unit, Carbon $date, string $slot): string
    {
        $machines = Machine::query()->where('unit_id', $unit->id)->where('is_active', true)->get()->sortBy('name', SORT_NATURAL)->values();
        $hop = $this->opname->hariOperasi($unit, $date->toDateString());
        $head = "{$unit->name}\nHOP: ".($hop === null ? '-' : $this->plain($hop)).' hari';

        if ($machines->isEmpty()) {
            return "{$head}\n(tidak ada mesin aktif)";
        }

        $readings = $this->readings($machines, $date, $slot);
        $states = $this->states($machines, $date, $slot);

        $totalLoad = 0.0;
        $ready = 0.0;
        $texts = [];
        foreach ($machines as $machine) {
            $reading = $readings[$machine->id] ?? [];
            $load = $reading['beban'] ?? null;
            // A machine never marked but with a load was running.
            $status = $states[$machine->id]['status'] ?? ($load !== null ? MachineStatus::Ops : null);
            $supply = $machine->daya_mampu_pasok_kw ?? $machine->daya_mampu_netto_kw;
            $totalLoad += $load ?? 0.0;

            // Ready to serve = running or reserve; unknown as long as one of them has no daya mampu in the master.
            if ($status === MachineStatus::Ops || $status === MachineStatus::Rsh) {
                $ready = $ready === null || $supply === null ? null : $ready + $this->kilowatt((float) $supply);
            }

            $texts[] = implode("\n", [
                "- {$machine->name}:",
                '  Daya Terpasang: '.$this->power($machine->capacity_kw, 2).' kW',
                '  DMN: '.$this->power($machine->daya_mampu_netto_kw, 3),
                '  DMP: '.$this->power($supply, 3),
                '  Beban: '.$this->plain($load).' kW',
                '  kVAR: '.$this->plain($reading['kvar'] ?? null),
                '  Cos φ: '.$this->plain($reading['cos_phi'] ?? null),
                '  Status: '.($status?->value ?? '-'),
                '  Keterangan: '.$this->note($status, $states[$machine->id]['note'] ?? null, $load, $slot),
            ]);
        }

        return implode("\n", [
            $head,
            implode("\n\n", $texts),
            '',
            'Total Beban: '.$this->total($totalLoad).' kW',
            'Cadangan Daya: '.($ready === null ? '-' : $this->total(max(0.0, $ready - $totalLoad))).' kW',
        ]);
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

    private function note(?MachineStatus $status, ?string $note, ?float $load, string $slot): string
    {
        if (filled($note)) {
            return trim((string) $note);
        }

        return $status === MachineStatus::Ops && $load === null
            ? 'Logsheet pukul '.str_replace(':', '.', $slot).' belum diisi'
            : '-';
    }

    private function kilowatt(float $value): float
    {
        return $value < self::MW_BELOW ? $value * 1000 : $value;
    }

    /** A master figure as it stands there: 0.52 / 0.400 (MW), 1000 (kW). */
    private function power(string|float|null $value, int $decimals): string
    {
        if ($value === null) {
            return '-';
        }

        return (float) $value < self::MW_BELOW ? number_format((float) $value, $decimals, '.', '') : $this->plain((float) $value);
    }

    /** A reading as it was typed, without trailing zeros: 1300, 141.44, 0.95. */
    private function plain(?float $value): string
    {
        return $value === null ? '-' : (string) round($value, 4);
    }

    private function total(float $value): string
    {
        return number_format($value, 2, ',', '.');
    }
}
