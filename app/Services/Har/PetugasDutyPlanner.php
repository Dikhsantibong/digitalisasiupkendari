<?php

namespace App\Services\Har;

use App\Models\Employee;
use App\Models\Unit;
use App\Models\WorkScheduleEntry;
use Illuminate\Database\Eloquent\Collection;

/**
 * Hands the duties of a HAR petugas jadwal (Patrol Check, Inventarisasi Tools
 * & Material) to the unit's Harmes / Harlist: one petugas per shift code
 * worked that day, whoever has the fewest duties first.
 */
class PetugasDutyPlanner
{
    /**
     * Who works on which day according to the unit's Jadwal Shift.
     *
     * @param  Collection<int, Employee>  $staff
     * @return array<int, array<string, list<int>>> day → shift code → employee ids; empty when none of them is scheduled
     */
    public function onDuty(Unit $unit, int $year, int $month, Collection $staff): array
    {
        $onDuty = [];

        WorkScheduleEntry::query()
            ->with('attendanceCode')
            ->whereIn('employee_id', $staff->pluck('id'))
            ->whereHas('schedule', fn ($q) => $q->where('unit_id', $unit->id)->where('year', $year)->where('month', $month))
            ->get()
            ->each(function (WorkScheduleEntry $entry) use (&$onDuty): void {
                if ($entry->attendanceCode === null || ! $entry->attendanceCode->hitung_hadir) {
                    return;
                }

                $onDuty[(int) $entry->work_date->day][strtoupper((string) $entry->attendanceCode->code)][] = (int) $entry->employee_id;
            });

        return $onDuty;
    }

    /**
     * The duties of the given days: the petugas who work that day, or every
     * petugas in turn when nobody is scheduled.
     *
     * @param  list<int>  $days
     * @param  array<int, array<string, list<int>>>  $onDuty
     * @param  Collection<int, Employee>  $staff
     * @return array<int, array<string, list<int>>>
     */
    public function dutiesOn(array $days, array $onDuty, Collection $staff): array
    {
        $everyone = ['*' => $staff->pluck('id')->map(fn ($id): int => (int) $id)->all()];

        return collect($days)->mapWithKeys(fn (int $day): array => [$day => $onDuty[$day] ?? $everyone])->all();
    }

    /**
     * One petugas per day and shift code.
     *
     * @param  array<int, array<string, list<int>>>  $duties
     * @param  Collection<int, Employee>  $staff  in page order
     * @param  array<int, int>  $assigned  duties each petugas already has (employee id → count)
     * @return array<int, array<string, string>> employee id → day → '1'
     */
    public function assign(array $duties, Collection $staff, array $assigned = []): array
    {
        ksort($duties);
        $order = $staff->pluck('id')->values()->flip()->all();
        $assigned += array_fill_keys($staff->pluck('id')->all(), 0);
        $rencana = [];

        foreach ($duties as $day => $codes) {
            ksort($codes);

            foreach ($codes as $employeeIds) {
                $candidates = array_values(array_unique($employeeIds));
                // Fewest duties so far first, then the page order.
                usort($candidates, fn (int $a, int $b): int => ($assigned[$a] <=> $assigned[$b]) ?: ($order[$a] <=> $order[$b]));
                $assigned[$candidates[0]]++;
                $rencana[$candidates[0]][(string) $day] = '1';
            }
        }

        return $rencana;
    }
}
