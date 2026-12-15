<?php

namespace App\Services\Logistik;

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\Unit;
use App\Models\WorkScheduleEntry;
use App\Services\Operator\PresenceRecorder;
use App\Support\LogistikJadwal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Single source of truth for the "Jadwal Shift Operator Logistik & Gudang"
 * sheet: automatically pulls daily attendance ({@see EmployeePresence}),
 * scheduled work/leave codes ({@see WorkScheduleEntry}), and holiday/weekend
 * off days for every active Logistik employee of a unit.
 */
class LogistikShiftAttendance
{
    /**
     * Reusable query matching active Logistik employees across one or more units.
     *
     * @param  Builder<Employee>  $query
     * @return Builder<Employee>
     */
    public static function scopeLogistikEmployees(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(function (Builder $q): void {
                $q->where('division', 'logistik')
                    ->orWhereRaw("LOWER(COALESCE(position, '')) LIKE ?", ['%logistik%'])
                    ->orWhereRaw("LOWER(COALESCE(position, '')) LIKE ?", ['%gudang%'])
                    ->orWhereHas('user.roles', fn (Builder $rq) => $rq->where('roles.name', RoleName::KoordinatorLogistik->value));
            });
    }

    /**
     * Active Logistik employees of the unit (Team Leaders and service-unit roles excluded),
     * ordered by canonical Logistik position priority then name.
     *
     * @return EloquentCollection<int, Employee>
     */
    public function employees(Unit $unit): EloquentCollection
    {
        $priority = [
            EmployeePosition::KoordinatorLogistik->value => 0,
            EmployeePosition::OfficeLogistik->value => 1,
        ];

        $query = self::scopeLogistikEmployees(
            Employee::query()->where('unit_id', $unit->id),
        );

        return $query->with('user')
            ->orderBy('name')
            ->get(['id', 'unit_id', 'service_unit_id', 'user_id', 'name', 'nip', 'position', 'division', 'regu', 'is_shift_leader', 'is_active'])
            ->reject(fn (Employee $e): bool => $e->isTeamLeader() || $e->canonicalPosition()?->isServiceUnitLevel() === true)
            ->sortBy(fn (Employee $e): string => sprintf(
                '%d-%s',
                $priority[(string) $e->position] ?? 2,
                mb_strtolower($e->name),
            ))
            ->values();
    }

    /**
     * Auto-pulled rows in the exact shape expected by {@see JadwalSheetController},
     * PDF views, Excel export, and Laporan Logistik.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(Unit $unit, int $month, int $year, ?string $today = null): array
    {
        $employees = $this->employees($unit);
        if ($employees->isEmpty()) {
            return [];
        }

        $today ??= Carbon::now(PresenceRecorder::TIMEZONE)->toDateString();
        $columns = LogistikJadwal::columns('shift', $month, $year);
        $employeeIds = $employees->pluck('id')->all();
        $start = Carbon::create($year, $month, 1)->toDateString();
        $end = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        /** @var array<int, array<string, EmployeePresence>> $presences */
        $presences = [];
        foreach (EmployeePresence::query()
            ->where('unit_id', $unit->id)
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('work_date', [$start, $end])
            ->get() as $presence) {
            $presences[$presence->employee_id][$presence->work_date->toDateString()] = $presence;
        }

        /** @var array<int, array<string, WorkScheduleEntry>> $entries */
        $entries = [];
        foreach (WorkScheduleEntry::query()
            ->with('attendanceCode')
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('work_date', [$start, $end])
            ->whereHas('schedule', fn (Builder $q) => $q->where('unit_id', $unit->id)->where('year', $year)->where('month', $month))
            ->orderBy('id')
            ->get() as $entry) {
            $entries[$entry->employee_id][$entry->work_date->toDateString()] = $entry;
        }

        $columnCount = count($columns);

        return $employees->map(function (Employee $employee) use ($columns, $columnCount, $year, $month, $today, $presences, $entries): array {
            $days = [];
            $dayNotes = [];

            foreach ($columns as $column) {
                $day = (int) $column['col'];
                $colKey = (string) $day;
                $date = sprintf('%04d-%02d-%02d', $year, $month, $day);

                $presence = $presences[$employee->id][$date] ?? null;
                $entry = $entries[$employee->id][$date] ?? null;

                [$code, $note] = $this->resolveDay($presence, $entry, $column, $date, $today);

                if ($code !== '') {
                    $days[$colKey] = $code;
                }
                if ($note !== '') {
                    $dayNotes[$colKey] = $note;
                }
            }

            $pic = trim((string) $employee->position);

            return [
                'section' => null,
                'nama' => $employee->name,
                'pic' => $pic !== '' ? mb_strtoupper($pic) : 'OFFICER LOGISTIK',
                'employee_id' => $employee->id,
                'days' => (object) $days,
                'days_manual' => (object) [],
                'day_notes' => (object) $dayNotes,
                'synced_days' => [],
                'target' => null,
                'keterangan' => '',
                'evidence' => [],
                'evidence_urls' => [],
                'summary' => LogistikJadwal::summary('shift', $days, null, $columnCount),
            ];
        })->values()->all();
    }

    /**
     * Whether any actual presence or scheduled work entry exists for this unit's
     * active Logistik employees in the period.
     */
    public function hasData(Unit $unit, int $month, int $year): bool
    {
        $employees = $this->employees($unit);
        if ($employees->isEmpty()) {
            return false;
        }

        $employeeIds = $employees->pluck('id')->all();
        $start = Carbon::create($year, $month, 1)->toDateString();
        $end = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        if (EmployeePresence::query()
            ->where('unit_id', $unit->id)
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('work_date', [$start, $end])
            ->exists()) {
            return true;
        }

        return WorkScheduleEntry::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('work_date', [$start, $end])
            ->whereHas('schedule', fn (Builder $q) => $q->where('unit_id', $unit->id)->where('year', $year)->where('month', $month))
            ->exists();
    }

    /**
     * Summarises Logistik shift attendance data across multiple units for Monitoring
     * Kelengkapan Input ({@see InputCompleteness}).
     *
     * @param  list<int>  $unitIds
     * @return array<int, array{filled: int, last: string|null}>
     */
    public function completenessSummary(array $unitIds, int $month, int $year, Carbon $start, Carbon $end): array
    {
        if ($unitIds === [] || ! Schema::hasTable('employees')) {
            return [];
        }

        $employees = self::scopeLogistikEmployees(
            Employee::query()->whereIn('unit_id', $unitIds),
        )->with('user')->get(['id', 'unit_id', 'position', 'user_id'])
            ->reject(fn (Employee $e): bool => $e->isTeamLeader() || $e->canonicalPosition()?->isServiceUnitLevel() === true);

        if ($employees->isEmpty()) {
            return [];
        }

        /** @var array<int, list<int>> $byUnit */
        $byUnit = [];
        foreach ($employees as $employee) {
            if ($employee->unit_id !== null) {
                $byUnit[(int) $employee->unit_id][] = $employee->id;
            }
        }

        $allIds = $employees->pluck('id')->all();
        $out = [];
        $mergeUnit = function (int $unitId, int $count, mixed $lastRaw) use (&$out): void {
            if ($count <= 0) {
                return;
            }
            $stamp = $lastRaw === null ? null : Carbon::parse((string) $lastRaw)->toIso8601String();
            $current = $out[$unitId] ?? ['filled' => 0, 'last' => null];
            $latest = match (true) {
                $current['last'] === null => $stamp,
                $stamp === null => $current['last'],
                strcmp($current['last'], $stamp) >= 0 => $current['last'],
                default => $stamp,
            };
            $out[$unitId] = [
                'filled' => $current['filled'] + $count,
                'last' => $latest,
            ];
        };

        if (Schema::hasTable('employee_presences')) {
            $presences = DB::table('employee_presences')
                ->whereIn('unit_id', $unitIds)
                ->whereIn('employee_id', $allIds)
                ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
                ->selectRaw('unit_id, COUNT(*) as filled, MAX(updated_at) as last')
                ->groupBy('unit_id')
                ->get();

            foreach ($presences as $row) {
                $mergeUnit((int) $row->unit_id, (int) $row->filled, $row->last);
            }
        }

        if (Schema::hasTable('work_schedules') && Schema::hasTable('work_schedule_entries')) {
            $entries = DB::table('work_schedule_entries')
                ->join('work_schedules', 'work_schedules.id', '=', 'work_schedule_entries.work_schedule_id')
                ->whereIn('work_schedules.unit_id', $unitIds)
                ->where('work_schedules.year', $year)
                ->where('work_schedules.month', $month)
                ->whereIn('work_schedule_entries.employee_id', $allIds)
                ->whereBetween('work_schedule_entries.work_date', [$start->toDateString(), $end->toDateString()])
                ->selectRaw('work_schedules.unit_id as unit_id, COUNT(*) as filled, MAX(work_schedule_entries.updated_at) as last')
                ->groupBy('work_schedules.unit_id')
                ->get();

            foreach ($entries as $row) {
                $mergeUnit((int) $row->unit_id, (int) $row->filled, $row->last);
            }
        }

        return $out;
    }

    /**
     * Resolve one day's shift code (`P`, `OF`, `S`, `I`, `C`, `M`, or `''`) and tooltip note.
     *
     * @param  array{col: int, label: string, dow: string, dow_en: string, is_weekend: bool, is_holiday: bool, is_red: bool}  $column
     * @return array{0: string, 1: string}
     */
    private function resolveDay(
        ?EmployeePresence $presence,
        ?WorkScheduleEntry $entry,
        array $column,
        string $date,
        string $today,
    ): array {
        if ($presence !== null) {
            $in = $presence->check_in_at?->timezone(PresenceRecorder::TIMEZONE)->format('H:i');
            $out = $presence->check_out_at?->timezone(PresenceRecorder::TIMEZONE)->format('H:i');
            $note = match (true) {
                $in !== null && $out !== null => "Hadir {$in} – {$out}",
                $in !== null => "Hadir {$in}",
                default => 'Hadir',
            };
            if (($presence->late_minutes ?? 0) > 0) {
                $note .= " (terlambat {$presence->late_minutes} mnt)";
            }

            return ['P', $note];
        }

        $attendanceCode = $entry?->attendanceCode;
        if ($attendanceCode !== null) {
            $schedCode = strtoupper(trim($attendanceCode->code));
            $entryNote = trim((string) ($entry->note ?? ''));

            $mapped = match ($schedCode) {
                'SKT' => ['S', $entryNote !== '' ? $entryNote : 'Sakit'],
                'I' => ['I', $entryNote !== '' ? $entryNote : 'Izin'],
                'C' => ['C', $entryNote !== '' ? $entryNote : 'Cuti'],
                'A' => ['M', $entryNote !== '' ? $entryNote : 'Alpha / Mankir'],
                'OFF' => ['OF', 'Off / Libur'],
                default => null,
            };

            if ($mapped !== null) {
                return $mapped;
            }

            if ($attendanceCode->hitung_hadir) {
                if ($date < $today) {
                    return ['M', 'Tidak hadir (tanpa presensi)'];
                }

                return ['', $date === $today ? 'Menunggu presensi hari ini' : 'Terjadwal masuk'];
            }
        }

        if ($column['is_red']) {
            return ['OF', $column['is_holiday'] ? 'Hari Libur Nasional' : 'Libur Akhir Pekan'];
        }

        return ['', ''];
    }
}
