<?php

namespace App\Services\Operasi;

use App\Enums\ScheduleGroupType;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Reads a unit's saved Jadwal Shift ({@see WorkSchedule} with group_type = shift)
 * so Operasi schedules (Jadwal FLM, Jadwal 5S5R) and Patrol Check follow-ups can
 * align automatically with active operator shift assignments.
 */
class ShiftScheduleLookup
{
    /**
     * Resolve which shift regu ('A'–'D') is scheduled on Shift Pagi ('P') for each
     * day of the month in the unit's Shift WorkSchedule.
     *
     * @return array{has_schedule: bool, days: array<string, string>}
     */
    public function morningShiftByDay(int $unitId, int $year, int $month): array
    {
        $schedule = $this->shiftSchedule($unitId, $year, $month);
        if ($schedule === null) {
            return ['has_schedule' => false, 'days' => []];
        }

        $entries = $schedule->entries->filter(fn (WorkScheduleEntry $e): bool => $e->attendanceCode !== null);
        if ($entries->isEmpty()) {
            return ['has_schedule' => false, 'days' => []];
        }

        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;
        $byDay = $entries->groupBy(fn (WorkScheduleEntry $e): int => (int) $e->work_date->day);
        $days = [];

        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dayEntries = $byDay->get($d, collect());
            $pagiEntries = $dayEntries->filter(fn (WorkScheduleEntry $e): bool => $this->matchesPeriod($e, 'Pagi'));
            $picked = $this->dominantRegu($pagiEntries);
            if ($picked !== null) {
                $days[(string) $d] = $picked;
            }
        }

        return ['has_schedule' => true, 'days' => $days];
    }

    /**
     * Resolve working shift days (`hitung_hadir = true`, e.g. P / S / M) per employee ID
     * and per regu ('A'–'D') for a unit & month.
     *
     * @return array{
     *     has_schedule: bool,
     *     by_employee: array<int, list<int>>,
     *     employees_in_schedule: array<int, true>,
     *     by_regu: array<string, list<int>>,
     * }
     */
    public function workingShiftDays(int $unitId, int $year, int $month): array
    {
        $schedule = $this->shiftSchedule($unitId, $year, $month);
        if ($schedule === null) {
            return ['has_schedule' => false, 'by_employee' => [], 'employees_in_schedule' => [], 'by_regu' => []];
        }

        $entries = $schedule->entries->filter(fn (WorkScheduleEntry $e): bool => $e->attendanceCode !== null);
        if ($entries->isEmpty()) {
            return ['has_schedule' => false, 'by_employee' => [], 'employees_in_schedule' => [], 'by_regu' => []];
        }

        $byEmployee = [];
        $employeesInSchedule = [];
        $byRegu = [];

        foreach ($entries as $entry) {
            $employeeId = (int) $entry->employee_id;
            $employeesInSchedule[$employeeId] = true;

            if (! $entry->attendanceCode->hitung_hadir) {
                continue;
            }

            $day = (int) $entry->work_date->day;
            $byEmployee[$employeeId][] = $day;

            $regu = $this->entryRegu($entry);
            if ($regu !== null) {
                $byRegu[$regu][] = $day;
            }
        }

        $normalize = static function (array $map): array {
            foreach ($map as $k => $list) {
                $unique = array_values(array_unique($list));
                sort($unique);
                $map[$k] = $unique;
            }

            return $map;
        };

        return [
            'has_schedule' => true,
            'by_employee' => $normalize($byEmployee),
            'employees_in_schedule' => $employeesInSchedule,
            'by_regu' => $normalize($byRegu),
        ];
    }

    /**
     * The working shift (P / S / M) of each regu ('A'–'D') per day of the
     * month: the code most of the regu's operators hold that day (OFF, cuti
     * and other non-working codes are left out).
     *
     * @return array{has_schedule: bool, by_regu: array<string, array<string, string>>}
     */
    public function shiftCodesByRegu(int $unitId, int $year, int $month): array
    {
        $schedule = $this->shiftSchedule($unitId, $year, $month);
        if ($schedule === null) {
            return ['has_schedule' => false, 'by_regu' => []];
        }

        $entries = $schedule->entries->filter(fn (WorkScheduleEntry $e): bool => $e->attendanceCode !== null);
        if ($entries->isEmpty()) {
            return ['has_schedule' => false, 'by_regu' => []];
        }

        /** @var array<string, array<int, array<string, int>>> $counts regu → day → code → operators */
        $counts = [];

        foreach ($entries as $entry) {
            if (! $entry->attendanceCode->hitung_hadir) {
                continue;
            }

            $regu = $this->entryRegu($entry);
            $code = match (true) {
                $this->matchesPeriod($entry, 'Pagi') => 'P',
                $this->matchesPeriod($entry, 'Sore') => 'S',
                $this->matchesPeriod($entry, 'Malam') => 'M',
                default => null,
            };

            if ($regu === null || $code === null) {
                continue;
            }

            $day = (int) $entry->work_date->day;
            $counts[$regu][$day][$code] = ($counts[$regu][$day][$code] ?? 0) + 1;
        }

        $byRegu = [];

        foreach ($counts as $regu => $days) {
            ksort($days);

            foreach ($days as $day => $codes) {
                arsort($codes);
                $byRegu[$regu][(string) $day] = (string) array_key_first($codes);
            }
        }

        ksort($byRegu);

        return ['has_schedule' => true, 'by_regu' => $byRegu];
    }

    /**
     * Resolve the active regu ('A'–'D') on a specific date and optional shift label
     * (e.g. 'Pagi', 'Sore', 'Malam') from the unit's Shift WorkSchedule.
     */
    public function reguForDateAndShift(int $unitId, string $date, ?string $shiftLabel = null): ?string
    {
        $carbon = Carbon::parse($date);
        $schedule = $this->shiftSchedule($unitId, $carbon->year, $carbon->month);
        if ($schedule === null) {
            return null;
        }

        $dayEntries = $schedule->entries->filter(
            fn (WorkScheduleEntry $e): bool => $e->attendanceCode !== null
                && $e->attendanceCode->hitung_hadir
                && (int) $e->work_date->day === $carbon->day,
        );

        if ($dayEntries->isEmpty()) {
            return null;
        }

        $period = self::detectShiftPeriod($shiftLabel);
        if ($period !== null) {
            $matching = $dayEntries->filter(fn (WorkScheduleEntry $e): bool => $this->matchesPeriod($e, $period));

            return $this->dominantRegu($matching);
        }

        return null;
    }

    public static function detectShiftPeriod(?string $raw): ?string
    {
        $text = strtolower(trim((string) $raw));
        if ($text === '') {
            return null;
        }

        return match (true) {
            str_contains($text, 'pagi') || $text === 'p' => 'Pagi',
            str_contains($text, 'sore') || $text === 's' => 'Sore',
            str_contains($text, 'malam') || $text === 'm' => 'Malam',
            default => null,
        };
    }

    private function shiftSchedule(int $unitId, int $year, int $month): ?WorkSchedule
    {
        return WorkSchedule::query()
            ->with(['entries.attendanceCode', 'entries.employee:id,regu,is_shift_leader'])
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->where('group_type', ScheduleGroupType::Shift->value)
            ->first();
    }

    private function matchesPeriod(WorkScheduleEntry $entry, string $period): bool
    {
        $code = strtoupper(trim((string) ($entry->attendanceCode?->code ?? '')));
        $label = trim((string) ($entry->attendanceCode?->label ?? ''));

        return match ($period) {
            'Pagi' => $code === 'P' || strcasecmp($label, 'Pagi') === 0,
            'Sore' => $code === 'S' || strcasecmp($label, 'Sore') === 0,
            'Malam' => $code === 'M' || strcasecmp($label, 'Malam') === 0,
            default => false,
        };
    }

    private function entryRegu(WorkScheduleEntry $entry): ?string
    {
        $regu = strtoupper(trim((string) ($entry->regu ?: $entry->employee?->regu ?: '')));

        return preg_match('/^[A-Z]$/', $regu) === 1 ? $regu : null;
    }

    /**
     * Pick the regu with the most matching operators; tie-break by shift leader
     * presence, then alphabetically (A < B < C < D).
     *
     * @param  Collection<int, WorkScheduleEntry>  $entries
     */
    private function dominantRegu(Collection $entries): ?string
    {
        $stats = [];

        foreach ($entries as $entry) {
            $regu = $this->entryRegu($entry);
            if ($regu === null) {
                continue;
            }
            $stats[$regu] ??= ['count' => 0, 'leader' => 0];
            $stats[$regu]['count']++;
            if ($entry->employee?->is_shift_leader) {
                $stats[$regu]['leader'] = 1;
            }
        }

        if ($stats === []) {
            return null;
        }

        uksort($stats, function (string $a, string $b) use ($stats): int {
            return ($stats[$b]['count'] <=> $stats[$a]['count'])
                ?: ($stats[$b]['leader'] <=> $stats[$a]['leader'])
                ?: strcmp($a, $b);
        });

        return (string) array_key_first($stats);
    }
}
