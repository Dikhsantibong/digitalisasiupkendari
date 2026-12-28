<?php

namespace App\Services\K3;

use App\Enums\AttendanceCodeType;
use App\Enums\ContractStatus;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\Holiday;
use App\Models\K3PengusahaanJamKerja;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Services\Operator\AttendanceRoster;
use App\Services\Operator\WorkHours;
use App\Services\Reports\UlReportScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Laporan Hari Kerja dan Jam Kerja Karyawan filled from what the application
 * already records (user, 2026-12-28: "tarik saja data jam kerja yang ada"), for
 * a month the K3 menu has not saved yet:
 * - karyawan: the active employees of the UL, Tetap / Tidak Tetap from their
 *   status kontrak (none set: a Team Leader is Tetap), Shift when they have a regu;
 * - hari kerja: the average number of working days in the Jadwal Shift; an
 *   employee without a schedule (Team Leader) works office days;
 * - jam kerja: the average jam datang – jam pulang of the group's own absensi,
 *   else the length of the shift;
 * - cuti, ijin, sakit: the days with that code in the schedule.
 * Lembur is not recorded anywhere, so it stays empty. Nothing is stored.
 */
class JamKerjaKaryawan
{
    /** Hours of a working day (jam kerja standart of the form). */
    private const HOURS_PER_DAY = 8.0;

    /** Absence code => field prefix of the form. */
    private const ABSENCES = ['C' => 'cuti', 'I' => 'ijin', 'SKT' => 'sakit'];

    public function __construct(private readonly WorkHours $workHours, private readonly AttendanceRoster $roster) {}

    /** The month's form, not saved; null when no Jadwal Shift exists for the month. */
    public function draft(Unit $unit, int $month, int $year): ?K3PengusahaanJamKerja
    {
        $unitIds = UlReportScope::unitIdsFor($unit->id);
        $employees = Employee::query()->with('user')->whereIn('unit_id', $unitIds)->where('is_active', true)->get();
        $entries = WorkScheduleEntry::query()
            ->whereIn('work_schedule_id', WorkSchedule::query()->whereIn('unit_id', $unitIds)->where('year', $year)->where('month', $month)->select('id'))
            ->whereIn('employee_id', $employees->modelKeys())
            ->whereNotNull('attendance_code_id')
            ->with('attendanceCode')
            ->get()
            ->groupBy('employee_id');

        if ($entries->isEmpty()) {
            return null;
        }

        $period = Carbon::create($year, $month, 1);
        $minutes = EmployeePresence::query()
            ->whereIn('employee_id', $employees->modelKeys())
            ->whereDate('work_date', '>=', $period->toDateString())
            ->whereDate('work_date', '<=', $period->copy()->endOfMonth()->toDateString())
            ->get()
            ->groupBy('employee_id')
            ->map(fn (Collection $own): Collection => $own->map(fn (EmployeePresence $presence): ?int => $this->workHours->minutes($presence))->whereNotNull());
        $officeDays = count(array_keys($this->roster->planNonShift($year, $month, $this->holidays($year, $month)), 'P', true));

        $data = ['unit_id' => $unit->id, 'year' => $year, 'month' => $month];
        foreach (['tetap', 'tetap_shift', 'tidak_tetap', 'tidak_tetap_shift'] as $group) {
            $members = $employees->filter(fn (Employee $employee): bool => $this->group($employee) === $group);
            $worked = $members->flatMap(fn (Employee $employee): Collection => $minutes->get($employee->id, collect()));
            $data["karyawan_{$group}"] = $members->count();
            $data["hari_{$group}"] = (int) round((float) $members->avg(fn (Employee $employee): int => $entries->has($employee->id) ? $this->workingDays($entries[$employee->id]) : $officeDays));
            $data["jam_{$group}"] = match (true) {
                $members->isEmpty() => 0.0,
                $worked->isNotEmpty() => round($worked->avg() / 60, 2),
                default => $this->shiftHours($members->flatMap(fn (Employee $employee): Collection => $entries->get($employee->id, collect()))),
            };
        }

        foreach (self::ABSENCES as $code => $prefix) {
            $days = $entries->map(fn (Collection $own): int => $own->filter(fn (WorkScheduleEntry $entry): bool => $entry->attendanceCode?->code === $code)->count())->filter();
            $data["{$prefix}_orang"] = $days->count();
            $data["{$prefix}_hari"] = (int) $days->sum();
            $data["{$prefix}_jam"] = $days->sum() * self::HOURS_PER_DAY;
        }

        return new K3PengusahaanJamKerja([...$data, ...K3PengusahaanJamKerja::computeTotals($data)]);
    }

    private function group(Employee $employee): string
    {
        $permanent = $employee->contract_status === null
            ? $employee->isTeamLeader()
            : $employee->contract_status === ContractStatus::Pkwtt;

        return ($permanent ? 'tetap' : 'tidak_tetap').(filled($employee->regu) ? '_shift' : '');
    }

    /**
     * Planned working days: the worked shifts plus the days taken off with cuti,
     * ijin or sakit, which the form subtracts again as absensi.
     *
     * @param  Collection<int, WorkScheduleEntry>  $entries
     */
    private function workingDays(Collection $entries): int
    {
        return $entries->filter(fn (WorkScheduleEntry $entry): bool => $this->isWorkingShift($entry->attendanceCode)
            || isset(self::ABSENCES[$entry->attendanceCode?->code]))->count();
    }

    /**
     * Average length of the shifts, 08:00–16:00 = 8 hours.
     *
     * @param  Collection<int, WorkScheduleEntry>  $entries
     */
    private function shiftHours(Collection $entries): float
    {
        $hours = $entries->map(fn (WorkScheduleEntry $entry): ?AttendanceCode => $entry->attendanceCode)
            ->filter(fn (?AttendanceCode $code): bool => $this->isWorkingShift($code) && filled($code->jam_mulai) && filled($code->jam_selesai))
            ->map(function (AttendanceCode $code): float {
                [$start, $end] = array_map(fn (string $time): int => (int) explode(':', $time)[0] * 60 + (int) (explode(':', $time)[1] ?? 0), [$code->jam_mulai, $code->jam_selesai]);

                return ($end > $start ? $end - $start : $end + 1440 - $start) / 60;
            });

        return $hours->isEmpty() ? self::HOURS_PER_DAY : round((float) $hours->avg(), 2);
    }

    private function isWorkingShift(?AttendanceCode $code): bool
    {
        return $code !== null && $code->type === AttendanceCodeType::Shift && $code->hitung_hadir;
    }

    /** @return list<int> */
    private function holidays(int $year, int $month): array
    {
        return Holiday::query()->whereYear('date', $year)->whereMonth('date', $month)->pluck('date')
            ->map(fn (mixed $date): int => Carbon::parse($date)->day)->values()->all();
    }
}
