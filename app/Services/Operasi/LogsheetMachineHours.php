<?php

namespace App\Services\Operasi;

use App\Enums\JamMesinJenis;
use App\Enums\MachineStatus;
use App\Models\OperatorLogsheet;
use App\Models\Unit;
use Illuminate\Support\Carbon;

/**
 * Jam Pembangkit and Jumlah Kali Gangguan taken from the status mesin the
 * operator picks on every Logsheet save (user, 2026-12-09).
 *
 * A status recorded at a time holds from that time until the next recorded
 * one; from 00:00 to the first record of the day the machine is in the last
 * status of the days before (or, with none, the first status of the day), and
 * the last status of the day holds until 24:00 — so a day is always exactly 24
 * jam, split over Operasi / PO / MO / Gangguan / Standby
 * ({@see MachineStatus::jamMesinJenis()}). Hours are rounded to 0.01 jam by the
 * largest remainder, so the five always add up to 24.00. A gangguan is counted
 * each time the machine goes into FO from another status (an FO carried over
 * from the day before is not counted again). Only days with a recorded status
 * are given; the other days keep what was typed in.
 */
class LogsheetMachineHours
{
    private const MINUTES_PER_DAY = 1440;

    /** @var array<string, array{hours: array<string, array<int, array<int, float>>>, gangguan: array<int, array<int, int>>, days: array<int, array<int, true>>}> */
    private array $cache = [];

    /**
     * @param  list<int>  $machineIds
     * @return array{hours: array<string, array<int, array<int, float>>>, gangguan: array<int, array<int, int>>, days: array<int, array<int, true>>}
     */
    public function month(Unit $unit, int $month, int $year, array $machineIds): array
    {
        sort($machineIds);
        $key = $unit->id.'|'.$month.'|'.$year.'|'.implode(',', $machineIds);

        return $this->cache[$key] ??= $this->compute($month, $year, $machineIds);
    }

    /**
     * The hours of one day (minutes per status) from its recorded statuses.
     *
     * @param  array<string, string>  $statuses  "HH:MM" => status code
     * @return array{minutes: array<string, int>, gangguan: int, last: MachineStatus}
     */
    public static function day(array $statuses, ?MachineStatus $carried): array
    {
        $points = [];
        foreach ($statuses as $time => $code) {
            $status = MachineStatus::tryFrom((string) $code);
            $minute = self::minuteOf((string) $time);
            if ($status !== null && $minute !== null) {
                $points[$minute] = $status;
            }
        }
        ksort($points);

        $current = $carried ?? reset($points) ?: MachineStatus::Ops;
        $minutes = [];
        $gangguan = $carried === null && $current === MachineStatus::Fo ? 1 : 0;
        $from = 0;
        foreach ($points as $minute => $status) {
            $minutes[$current->value] = ($minutes[$current->value] ?? 0) + ($minute - $from);
            if ($status === MachineStatus::Fo && $current !== MachineStatus::Fo) {
                $gangguan++;
            }
            $current = $status;
            $from = $minute;
        }
        $minutes[$current->value] = ($minutes[$current->value] ?? 0) + (self::MINUTES_PER_DAY - $from);

        return ['minutes' => array_filter($minutes), 'gangguan' => $gangguan, 'last' => $current];
    }

    /**
     * The status the machine was in at a reading hour ("HH:MM"), by the same
     * rules as {@see day()}: the latest status recorded at or before that time;
     * before the first record of the day the status carried from the days
     * before, else the first one of the day. Null when nothing is known.
     *
     * @param  array<string, string>  $statuses  "HH:MM" => status code
     */
    public static function statusAt(array $statuses, ?MachineStatus $carried, string $slot): ?MachineStatus
    {
        $at = self::minuteOf($slot);
        $points = [];
        foreach ($statuses as $time => $code) {
            $status = MachineStatus::tryFrom((string) $code);
            $minute = self::minuteOf((string) $time);
            if ($status !== null && $minute !== null) {
                $points[$minute] = $status;
            }
        }
        ksort($points);

        $current = null;
        foreach ($points as $minute => $status) {
            if ($at === null || $minute > $at) {
                break;
            }
            $current = $status;
        }

        return $current ?? $carried ?? (reset($points) ?: null);
    }

    /** The status the machine was left in before a date: the last one recorded (up to 5 days back). */
    public function statusBefore(int $engineId, string $date): ?MachineStatus
    {
        return $this->lastBefore($engineId, Carbon::parse($date));
    }

    /**
     * Minutes per Jam Pembangkit column as hours of 0.01 that add up to
     * exactly 24.00 (largest remainder).
     *
     * @param  array<string, int>  $minutes  status code => minutes
     * @return array<string, float> jenis value => hours
     */
    public static function hours(array $minutes): array
    {
        $byJenis = [];
        foreach ($minutes as $code => $count) {
            $jenis = MachineStatus::from($code)->jamMesinJenis()->value;
            $byJenis[$jenis] = ($byJenis[$jenis] ?? 0) + $count;
        }

        // Hundredths of an hour: minutes × 100 / 60, floored, the rest given to the largest remainders.
        $hundredths = [];
        $remainders = [];
        foreach ($byJenis as $jenis => $count) {
            $hundredths[$jenis] = intdiv($count * 100, 60);
            $remainders[$jenis] = ($count * 100) % 60;
        }
        $missing = intdiv(array_sum($byJenis) * 100, 60) - array_sum($hundredths);
        arsort($remainders);
        foreach (array_keys($remainders) as $jenis) {
            if ($missing <= 0) {
                break;
            }
            $hundredths[$jenis]++;
            $missing--;
        }

        return array_filter(array_map(fn (int $value): float => round($value / 100, 2), $hundredths));
    }

    /**
     * @param  list<int>  $machineIds
     * @return array{hours: array<string, array<int, array<int, float>>>, gangguan: array<int, array<int, int>>, days: array<int, array<int, true>>}
     */
    private function compute(int $month, int $year, array $machineIds): array
    {
        $result = ['hours' => array_fill_keys(array_map(fn (JamMesinJenis $jenis): string => $jenis->value, JamMesinJenis::cases()), []), 'gangguan' => [], 'days' => []];
        if ($machineIds === []) {
            return $result;
        }

        $start = Carbon::create($year, $month, 1)->startOfDay();
        $sheets = OperatorLogsheet::query()
            ->whereIn('engine_id', $machineIds)
            ->whereBetween('log_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
            ->whereNotNull('slot_statuses')
            ->orderBy('log_date')
            ->get(['id', 'engine_id', 'log_date', 'slot_statuses']);

        foreach ($sheets->groupBy('engine_id') as $engineId => $days) {
            $carried = $this->lastBefore((int) $engineId, $start);

            foreach ($days as $sheet) {
                $statuses = $sheet->slot_statuses ?? [];
                if ($statuses === []) {
                    continue;
                }

                $day = self::day($statuses, $carried);
                $date = (int) $sheet->log_date->day;
                foreach (self::hours($day['minutes']) as $jenis => $hours) {
                    $result['hours'][$jenis][(int) $engineId][$date] = $hours;
                }
                if ($day['gangguan'] > 0) {
                    $result['gangguan'][(int) $engineId][$date] = $day['gangguan'];
                }
                $result['days'][(int) $engineId][$date] = true;
                $carried = $day['last'];
            }
        }

        return $result;
    }

    /** The status the machine was left in before the month: the last one recorded. */
    private function lastBefore(int $engineId, Carbon $start): ?MachineStatus
    {
        $statuses = OperatorLogsheet::query()
            ->where('engine_id', $engineId)
            ->where('log_date', '<', $start->toDateString())
            ->whereNotNull('slot_statuses')
            ->orderByDesc('log_date')
            ->limit(5)
            ->get(['slot_statuses'])
            ->map(fn (OperatorLogsheet $sheet): array => $sheet->slot_statuses ?? [])
            ->first(fn (array $statuses): bool => $statuses !== []);

        if ($statuses === null) {
            return null;
        }
        ksort($statuses);

        return MachineStatus::tryFrom((string) end($statuses));
    }

    private static function minuteOf(string $time): ?int
    {
        if (preg_match('/^(\d{1,2}):(\d{2})$/', $time, $match) !== 1) {
            return null;
        }
        $minute = (int) $match[1] * 60 + (int) $match[2];

        return $minute >= 0 && $minute <= self::MINUTES_PER_DAY ? $minute : null;
    }
}
