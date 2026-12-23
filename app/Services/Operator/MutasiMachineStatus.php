<?php

namespace App\Services\Operator;

use App\Enums\MachineStatus;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorMutasi;
use App\Services\Operasi\LogsheetMachineHours;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Status mesin of the Logsheet Operator (OPS / RSH / FO / MO / PO / MB) for a
 * Lembar Mutasi (user, 2026-12-02; synchronized 2026-12-11): the status each
 * machine's logsheet holds at the end of the sheet's shift, so the serah
 * terima always shows — and saves — the same status as the logsheet.
 */
class MutasiMachineStatus
{
    /**
     * Machine id => the status marked on its logsheet that day (a logsheet not
     * marked counts as OPS); a machine without one keeps its last non-OPS
     * status ({@see withCarried()}), else it is left out.
     *
     * @return array<int, array{code: string, label: string, note: string|null}>
     */
    public function forDate(int $unitId, string $tanggal): array
    {
        return $this->withCarried($unitId, $tanggal, OperatorLogsheet::query()
            ->where('unit_id', $unitId)
            ->whereDate('log_date', $tanggal)
            ->get(['id', 'engine_id', 'machine_status', 'machine_status_note'])
            ->mapWithKeys(fn (OperatorLogsheet $l): array => [(int) $l->engine_id => self::entry($l->currentMachineStatus(), $l->machine_status_note)])
            ->all());
    }

    /**
     * Add the machines without a logsheet that were left standby / out: the
     * last status entered stays in effect (user, 2026-12-23). One last seen
     * OPS keeps the status of the Mutasi itself.
     *
     * @param  array<int, array{code: string, label: string, note: string|null}>  $statuses
     * @return array<int, array{code: string, label: string, note: string|null}>
     */
    private function withCarried(int $unitId, string $tanggal, array $statuses): array
    {
        $missing = Machine::query()->where('unit_id', $unitId)->where('is_active', true)->whereNotIn('id', array_keys($statuses))->pluck('id')->all();

        foreach (app(LogsheetMachineHours::class)->lastKnown($missing, $tanggal) as $machineId => $last) {
            if (! $last['status']->allowsReadings()) {
                $statuses[$machineId] = self::entry($last['status'], $last['note']);
            }
        }

        return $statuses;
    }

    /**
     * Machine id => the status in effect at the end of the shift: the latest
     * time recorded on the logsheet (slot_statuses) before the shift ends —
     * for the malam shift the next day's logsheet until 08:00 too — else the
     * day's status. A machine without a logsheet: {@see withCarried()}.
     *
     * @return array<int, array{code: string, label: string, note: string|null}>
     */
    public function forShift(int $unitId, string $tanggal, string $shift): array
    {
        $bounds = MutasiShiftWindow::bounds($tanggal, $shift);

        if ($bounds === null) {
            return $this->forDate($unitId, $tanggal);
        }

        [, $end] = $bounds;
        $day = Carbon::parse($tanggal, MutasiShiftWindow::TIMEZONE)->startOfDay();
        $dates = [$day->toDateString()];

        if ($end->toDateString() !== $day->toDateString()) {
            $dates[] = $end->toDateString();
        }

        $logsheets = OperatorLogsheet::query()
            ->where('unit_id', $unitId)
            ->where(fn ($q) => collect($dates)->each(fn (string $date) => $q->orWhereDate('log_date', $date)))
            ->orderBy('log_date')
            ->get(['id', 'engine_id', 'log_date', 'machine_status', 'machine_status_note', 'slot_statuses']);

        $result = [];

        foreach ($logsheets->groupBy('engine_id') as $engineId => $sheets) {
            $own = $sheets->first(fn (OperatorLogsheet $l): bool => $l->log_date->toDateString() === $day->toDateString());
            $latest = null;
            $latestAt = null;
            $note = $own?->machine_status_note;

            foreach ($sheets as $sheet) {
                foreach ($sheet->slot_statuses ?? [] as $time => $code) {
                    $at = $this->slotTime($sheet->log_date->toDateString(), (string) $time);
                    $status = MachineStatus::tryFrom((string) $code);

                    if ($at === null || $status === null || $at->greaterThanOrEqualTo($end)) {
                        continue;
                    }

                    if ($latestAt === null || $at->greaterThanOrEqualTo($latestAt)) {
                        [$latest, $latestAt] = [$status, $at];
                        $note = $sheet->machine_status_note ?? $note;
                    }
                }
            }

            if ($latest === null && $own === null) {
                continue;
            }

            $result[(int) $engineId] = self::entry($latest ?? $own->currentMachineStatus(), $note);
        }

        return $this->withCarried($unitId, $day->toDateString(), $result);
    }

    /**
     * The machines of a Lembar Mutasi with their status synchronized to the
     * logsheet: a machine the logsheet marks takes that code; the others keep
     * theirs, as a logsheet code (old operasi / standby / gangguan mapped).
     *
     * @param  array<int, array<string, mixed>>  $mesin
     * @param  array<int, array{code: string, label: string, note: string|null}>  $logsheetStatus
     * @return list<array<string, mixed>>
     */
    public static function sync(array $mesin, array $logsheetStatus): array
    {
        return collect($mesin)->map(function (array $m) use ($logsheetStatus): array {
            $machineId = isset($m['machine_id']) ? (int) $m['machine_id'] : null;
            $m['status'] = $machineId !== null && isset($logsheetStatus[$machineId])
                ? $logsheetStatus[$machineId]['code']
                : OperatorMutasi::normalizeStatusMesin(isset($m['status']) ? (string) $m['status'] : null);

            return $m;
        })->values()->all();
    }

    /** "FO — Forced Outage" for a code. */
    public static function describe(string $code): string
    {
        $status = MachineStatus::tryFrom($code);

        return $status !== null ? "{$status->value} — {$status->label()}" : $code;
    }

    /**
     * @return array{code: string, label: string, note: string|null}
     */
    private static function entry(MachineStatus $status, ?string $note): array
    {
        return ['code' => $status->value, 'label' => $status->label(), 'note' => $note];
    }

    private function slotTime(string $date, string $time): ?CarbonInterface
    {
        if (preg_match('/^(\d{1,2}):(\d{2})$/', trim($time), $match) !== 1) {
            return null;
        }

        return Carbon::parse($date, MutasiShiftWindow::TIMEZONE)->startOfDay()
            ->addHours((int) $match[1])->addMinutes((int) $match[2]);
    }
}
