<?php

namespace App\Services\Operasi;

use App\Models\Employee;
use App\Models\OperasiPatrolCheckEntry;
use App\Models\OperasiPatrolCheckJadwal;
use App\Models\OperasiPatrolCheckMesin;
use App\Services\Operator\MutasiShiftWindow;
use Illuminate\Support\Carbon;

/**
 * Reads the Patrol Check Mesin input of a unit & month and tells which regu
 * did its patrol check on which day, so the Jadwal Patrol Check (Operasi) and
 * the operators' reminders follow the real input (user, 2026-12-02).
 *
 * A planned day (regu R, shift code P/S/M) counts as done when:
 * - a checklist entry dated that day names the regu ("Shift A (Pagi)"),
 *   or was saved by an operator of that regu, or — with no regu in it —
 *   names the same shift period (Pagi/Sore/Malam); or
 * - a monthly-format sheet has that day filled in the shift's row
 *   (shift_pagi / shift_sore / shift_malam); or
 * - a monthly-format sheet has check marks (N / T) on that day while no shift
 *   of that day is recorded anywhere: the day was patrolled, shift unknown, so
 *   every planned regu of the day counts (user, 2026-12-05).
 */
class PatrolCheckJadwalSync
{
    private const PERIOD_COLUMN = ['P' => 'shift_pagi', 'S' => 'shift_sore', 'M' => 'shift_malam'];

    private const PERIOD_NAME = ['P' => 'pagi', 'S' => 'sore', 'M' => 'malam'];

    /**
     * Synced realisasi per regu: regu → sorted days done.
     *
     * @param  array<string, array<string, string>>  $rencanaByRegu  regu → day → shift code
     * @return array<string, list<int>>
     */
    public function realisasiByRegu(int $unitId, int $year, int $month, array $rencanaByRegu): array
    {
        $done = $this->doneMarks($unitId, $year, $month);
        $result = [];

        foreach ($rencanaByRegu as $regu => $days) {
            $list = [];

            foreach ((array) $days as $day => $code) {
                if ($this->matches($done, (int) $day, (string) $regu, strtoupper((string) $code))) {
                    $list[] = (int) $day;
                }
            }

            sort($list);
            $result[(string) $regu] = $list;
        }

        return $result;
    }

    /**
     * Whether regu `$regu` did its patrol check on `$date` (shift code optional).
     */
    public function isDone(int $unitId, Carbon $date, string $regu, ?string $code = null): bool
    {
        $done = $this->doneMarks($unitId, $date->year, $date->month);

        return $this->matches($done, $date->day, strtoupper($regu), strtoupper((string) $code));
    }

    /**
     * Combined realisasi of a jadwal row: the hand-ticked days plus the synced ones.
     *
     * @param  list<int>  $synced
     * @return list<int>
     */
    public static function mergedRealisasi(OperasiPatrolCheckJadwal $row, array $synced): array
    {
        $days = array_map('intval', array_values((array) ($row->realisasi ?? [])));
        $merged = array_values(array_unique([...$days, ...$synced]));
        sort($merged);

        return $merged;
    }

    /**
     * @param  array{regu: array<int, array<string, true>>, period: array<int, array<string, true>>, checked: array<int, true>}  $done
     */
    private function matches(array $done, int $day, string $regu, string $code): bool
    {
        if (isset($done['regu'][$day][$regu])) {
            return true;
        }

        if (isset($done['checked'][$day]) && empty($done['regu'][$day]) && empty($done['period'][$day])) {
            return true;
        }

        $period = self::PERIOD_NAME[$code] ?? null;

        return $period !== null && isset($done['period'][$day][$period]);
    }

    /**
     * Day → regu codes / shift periods that have a patrol check recorded.
     *
     * @return array{regu: array<int, array<string, true>>, period: array<int, array<string, true>>, checked: array<int, true>}
     */
    private function doneMarks(int $unitId, int $year, int $month): array
    {
        $marks = ['regu' => [], 'period' => [], 'checked' => []];

        $sheets = OperasiPatrolCheckMesin::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->get();

        if ($sheets->isEmpty()) {
            return $marks;
        }

        // Monthly format: a filled day in a shift row = that shift patrolled (and regu if cell holds A–D).
        foreach ($sheets as $sheet) {
            foreach ((array) ($sheet->items ?? []) as $item) {
                foreach ((array) ($item['checks'] ?? []) as $day => $mark) {
                    if (OperasiPatrolCheckMesin::checkMark($mark) !== null && (int) $day >= 1) {
                        $marks['checked'][(int) $day] = true;
                    }
                }
            }

            foreach (self::PERIOD_COLUMN as $code => $column) {
                foreach ((array) ($sheet->{$column} ?? []) as $day => $value) {
                    $cellText = strtoupper(trim((string) $value));
                    if ($cellText !== '' && (int) $day >= 1) {
                        $marks['period'][(int) $day][self::PERIOD_NAME[$code]] = true;
                        if (preg_match('/^[A-D]$/', $cellText) === 1) {
                            $marks['regu'][(int) $day][$cellText] = true;
                        }
                    }
                }
            }
        }

        $entries = OperasiPatrolCheckEntry::query()
            ->whereIn('patrol_check_mesin_id', $sheets->pluck('id'))
            ->whereYear('tanggal', $year)
            ->whereMonth('tanggal', $month)
            ->get(['id', 'tanggal', 'shift', 'jam', 'input_by']);

        $reguOfUser = $entries->pluck('input_by')->filter()->unique()->isEmpty()
            ? collect()
            : Employee::query()
                ->where('unit_id', $unitId)
                ->whereIn('user_id', $entries->pluck('input_by')->filter()->unique())
                ->whereNotNull('regu')
                ->pluck('regu', 'user_id');

        foreach ($entries as $entry) {
            $day = (int) $entry->tanggal->day;
            $shift = (string) $entry->shift;
            $regu = null;

            if (preg_match('/\b(?:shift|regu)\s+([A-D])\b/i', $shift, $match) === 1) {
                $regu = strtoupper($match[1]);
            } elseif ($entry->input_by !== null && isset($reguOfUser[$entry->input_by])) {
                $regu = strtoupper(trim((string) $reguOfUser[$entry->input_by])) ?: null;
            }

            if ($regu !== null) {
                $marks['regu'][$day][$regu] = true;

                continue;
            }

            $period = ShiftScheduleLookup::detectShiftPeriod($shift);
            if ($period !== null) {
                $marks['period'][$day][strtolower($period)] = true;

                continue;
            }

            $timePeriod = MutasiShiftWindow::shiftForTime($entry->jam);
            if ($timePeriod !== null) {
                $marks['period'][$day][$timePeriod] = true;
            }
        }

        return $marks;
    }
}
