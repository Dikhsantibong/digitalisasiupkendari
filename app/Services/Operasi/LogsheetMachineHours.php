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

    /** The status the machine was left in before a date: the last one entered. */
    public function statusBefore(int $engineId, string $date): ?MachineStatus
    {
        return $this->lastKnown([$engineId], $date)[$engineId]['status'] ?? null;
    }

    /**
     * The last status entered on the Logsheet before a date, per machine. It
     * stays the machine's status until another one is entered, however many
     * days later (user, 2026-12-23); a machine never marked is left out.
     *
     * @param  list<int>  $machineIds
     * @return array<int, array{status: MachineStatus, note: string|null}>
     */
    public function lastKnown(array $machineIds, string $before): array
    {
        if ($machineIds === []) {
            return [];
        }

        $lastDates = OperatorLogsheet::query()
            ->selectRaw('engine_id, max(log_date) as last_date')
            ->whereIn('engine_id', $machineIds)
            ->whereDate('log_date', '<', Carbon::parse($before)->toDateString())
            ->where(fn ($query) => $query->whereNotNull('machine_status')->orWhereNotNull('slot_statuses'))
            ->groupBy('engine_id');

        $known = [];
        OperatorLogsheet::query()
            ->joinSub($lastDates, 'last', fn ($join) => $join->on('operator_logsheets.engine_id', '=', 'last.engine_id')->on('operator_logsheets.log_date', '=', 'last.last_date'))
            ->get(['operator_logsheets.engine_id', 'operator_logsheets.machine_status', 'operator_logsheets.machine_status_note', 'operator_logsheets.slot_statuses'])
            ->each(function (OperatorLogsheet $sheet) use (&$known): void {
                $status = self::endStatus($sheet);
                if ($status !== null) {
                    $known[(int) $sheet->engine_id] = ['status' => $status, 'note' => $sheet->machine_status_note];
                }
            });

        return $known;
    }

    /**
     * The status carried over the days of a period, per machine and date:
     * `before` = the status the machine entered the day with (null = never
     * marked); `resting` = the days nothing was entered (no status, no
     * reading) while that status was not OPS — a machine left on standby, not
     * a logsheet forgotten. Days after today are never resting.
     *
     * @param  list<int>  $machineIds
     * @return array{before: array<int, array<string, MachineStatus|null>>, resting: array<int, array<string, MachineStatus>>}
     */
    public function carriedDays(array $machineIds, string $from, string $to): array
    {
        $result = ['before' => [], 'resting' => []];
        if ($machineIds === []) {
            return $result;
        }

        $known = $this->lastKnown($machineIds, $from);
        $sheets = OperatorLogsheet::query()
            ->whereIn('engine_id', $machineIds)
            ->whereDate('log_date', '>=', $from)
            ->whereDate('log_date', '<=', $to)
            ->withExists('readings')
            ->get(['id', 'engine_id', 'log_date', 'machine_status', 'slot_statuses'])
            ->keyBy(fn (OperatorLogsheet $sheet): string => $sheet->engine_id.'|'.$sheet->log_date->toDateString());
        $today = Carbon::now('Asia/Makassar')->toDateString();

        foreach ($machineIds as $machineId) {
            $carried = $known[$machineId]['status'] ?? null;

            for ($day = Carbon::parse($from), $last = Carbon::parse($to); $day->lte($last); $day->addDay()) {
                $date = $day->toDateString();
                $result['before'][$machineId][$date] = $carried;

                $sheet = $sheets->get($machineId.'|'.$date);
                $entered = $sheet === null ? null : self::endStatus($sheet);
                if ($entered !== null) {
                    $carried = $entered;
                } elseif ($carried !== null && ! $carried->allowsReadings() && $date <= $today && ! ($sheet?->readings_exists ?? false)) {
                    $result['resting'][$machineId][$date] = $carried;
                }
            }
        }

        return $result;
    }

    /**
     * The status that kept the machine from running at a reading hour, by the
     * rules of {@see statusAt()}; null when it was OPS or never marked.
     */
    public static function stoppedAt(?OperatorLogsheet $sheet, ?MachineStatus $carried, string $slot): ?MachineStatus
    {
        $recorded = $sheet?->slot_statuses ?? [];
        // A day marked without a time (a past date) has one status for every hour.
        $status = $recorded === [] && $sheet?->machine_status !== null
            ? $sheet->machine_status
            : self::statusAt($recorded, $carried, $slot);

        return $status === null || $status->allowsReadings() ? null : $status;
    }

    /** The status a logsheet leaves the machine in; null when it holds none. */
    private static function endStatus(OperatorLogsheet $sheet): ?MachineStatus
    {
        if ($sheet->machine_status !== null) {
            return $sheet->machine_status;
        }
        $statuses = $sheet->slot_statuses ?? [];
        ksort($statuses);

        return MachineStatus::tryFrom((string) end($statuses));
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
            $carried = $this->statusBefore((int) $engineId, $start->toDateString());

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

    private static function minuteOf(string $time): ?int
    {
        if (preg_match('/^(\d{1,2}):(\d{2})$/', $time, $match) !== 1) {
            return null;
        }
        $minute = (int) $match[1] * 60 + (int) $match[2];

        return $minute >= 0 && $minute <= self::MINUTES_PER_DAY ? $minute : null;
    }
}
