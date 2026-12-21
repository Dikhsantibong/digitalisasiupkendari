<?php

namespace App\Services\Operasi;

use App\Enums\MachineStatus;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use Illuminate\Support\Carbon;

/**
 * Whether any machine of a unit was operating during a shift, read from the
 * status mesin of the Logsheet (user, 2026-12-22): while every machine is
 * stopped (RSH / FO / MO / PO / MB) the Patrol Check Operasi of that shift is
 * not due, so Kepatuhan and the reminders leave it out.
 *
 * Windows follow the shift: P 08–16, S 16–22, M 22–08 the next day; without a
 * shift code the whole day. The status at a time follows
 * {@see LogsheetMachineHours::statusAt()} (carried from the days before). A
 * machine whose status is unknown counts as operating, so nothing is excused
 * without a recorded status.
 */
class PatrolCheckMachineState
{
    /** @var array<string, array{0: int, 1: int}> shift code → [from hour, to hour] of the date */
    private const WINDOWS = ['P' => [8, 16], 'S' => [16, 22], 'M' => [22, 32]];

    /** @var array<int, list<int>> */
    private array $machinesByUnit = [];

    /** @var array<string, array{points: array<string, string>, carried: MachineStatus|null}> */
    private array $days = [];

    /** @var array<string, bool> */
    private array $results = [];

    /**
     * True when the unit has active machines and none of them was OPS at any
     * time of the shift.
     */
    public function noMachineRunning(int $unitId, Carbon $date, ?string $shiftCode = null): bool
    {
        $code = strtoupper(trim((string) $shiftCode));
        [$fromHour, $toHour] = self::WINDOWS[$code] ?? [0, 24];
        $dateString = $date->toDateString();
        $key = "{$unitId}|{$dateString}|{$fromHour}";

        if (array_key_exists($key, $this->results)) {
            return $this->results[$key];
        }

        $machineIds = $this->machinesByUnit[$unitId] ??= Machine::query()
            ->where('unit_id', $unitId)->where('is_active', true)
            ->pluck('id')->map(fn ($id): int => (int) $id)->all();

        if ($machineIds === []) {
            return $this->results[$key] = false;
        }

        foreach ($machineIds as $machineId) {
            if ($this->runsWithin($machineId, $dateString, $fromHour * 60, $toHour * 60)) {
                return $this->results[$key] = false;
            }
        }

        return $this->results[$key] = true;
    }

    /**
     * Whether the machine was OPS (or of unknown status) at any minute of
     * [from, to) counted from 00:00 of the date; may run into the next day.
     */
    private function runsWithin(int $machineId, string $date, int $from, int $to): bool
    {
        $day = Carbon::parse($date);

        foreach ([0, 1] as $offset) {
            $start = max($from - $offset * 1440, 0);
            $end = min($to - $offset * 1440, 1440);
            if ($start >= $end) {
                continue;
            }

            $dayString = $day->copy()->addDays($offset)->toDateString();
            ['points' => $points, 'carried' => $carried] = $this->day($machineId, $dayString);

            // The status only changes at a recorded time: check the window start and every change inside it.
            $moments = [$start];
            foreach (array_keys($points) as $time) {
                $minute = self::minuteOf($time);
                if ($minute !== null && $minute > $start && $minute < $end) {
                    $moments[] = $minute;
                }
            }

            foreach ($moments as $minute) {
                $status = LogsheetMachineHours::statusAt($points, $carried, sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60));
                if ($status === null || $status->allowsReadings()) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array{points: array<string, string>, carried: MachineStatus|null}
     */
    private function day(int $machineId, string $date): array
    {
        return $this->days["{$machineId}|{$date}"] ??= (function () use ($machineId, $date): array {
            $sheet = OperatorLogsheet::query()
                ->where('engine_id', $machineId)->whereDate('log_date', $date)
                ->first(['id', 'slot_statuses', 'machine_status']);

            $points = (array) ($sheet?->slot_statuses ?? []);
            if ($points === [] && $sheet?->machine_status !== null) {
                // A day saved before per-hour statuses: one status for the whole day.
                $points = ['00:00' => $sheet->machine_status->value];
            }

            return [
                'points' => array_map('strval', $points),
                'carried' => app(LogsheetMachineHours::class)->statusBefore($machineId, $date),
            ];
        })();
    }

    private static function minuteOf(string $time): ?int
    {
        return preg_match('/^(\d{1,2}):(\d{2})$/', $time, $match) === 1 ? (int) $match[1] * 60 + (int) $match[2] : null;
    }
}
