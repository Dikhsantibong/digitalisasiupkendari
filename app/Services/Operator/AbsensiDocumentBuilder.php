<?php

namespace App\Services\Operator;

use App\Enums\EmployeePosition;
use App\Enums\ScheduleGroupType;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\Holiday;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Support\Indonesian;
use Illuminate\Support\Carbon;

/**
 * Assembles the monthly attendance payload of one roster (header, calendar of
 * shift codes per employee, recap & attendance %, per-code totals). Consumed by
 * the Laporan Operasi, which embeds the Kerja Shift roster.
 */
class AbsensiDocumentBuilder
{
    public function __construct(
        private readonly AttendanceCalculator $calculator,
        private readonly AttendanceRoster $roster,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Unit $unit, int $month, int $year, ScheduleGroupType $groupType): array
    {
        $unit->loadMissing('serviceUnit:id,name');

        $codes = AttendanceCode::query()->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')->get();

        $employees = $this->roster->employees($unit, $groupType);
        $oppositeGroup = $groupType === ScheduleGroupType::Shift ? ScheduleGroupType::NonShift : ScheduleGroupType::Shift;
        $oppositeIds = $this->roster->employees($unit, $oppositeGroup)->pluck('id')->all();

        $schedules = WorkSchedule::query()->with('entries')
            ->where('unit_id', $unit->id)->where('year', $year)
            ->where('month', $month)->get();

        $primarySchedule = $schedules->firstWhere('group_type', $groupType->value);
        $activeIds = $employees->pluck('id')->all();

        // Preserve operators who were scheduled on this group's sheet earlier in the month
        // even if they were deactivated or had their regu cleared later (unless they now
        // sit on the opposite active roster).
        $extraEmployeeIds = $primarySchedule?->entries
            ->filter(fn ($entry): bool => $entry->attendance_code_id !== null
                && ! in_array($entry->employee_id, $activeIds, true)
                && ! in_array($entry->employee_id, $oppositeIds, true))
            ->pluck('employee_id')
            ->unique()
            ->values()
            ->all() ?? [];

        if ($extraEmployeeIds !== []) {
            $extraEmployees = Employee::query()
                ->whereIn('id', $extraEmployeeIds)
                ->orderBy('regu')
                ->orderBy('name')
                ->get(['id', 'name', 'nip', 'position', 'regu', 'is_shift_leader', 'user_id']);
            $employees = $employees->concat($extraEmployees)->values();
        }

        $employeeIds = $employees->pluck('id')->all();
        $orderedSchedules = $schedules->sortBy(fn (WorkSchedule $s): int => $s->group_type === $groupType->value ? 0 : 1);

        // Read entries across all unit schedules of the month (primary group first) just like
        // AbsensiController::index(), deduplicating by employee+date and preferring coded entries.
        $entryMap = [];
        foreach ($orderedSchedules as $schedule) {
            foreach ($schedule->entries as $entry) {
                if (! in_array($entry->employee_id, $employeeIds, true)) {
                    continue;
                }
                $key = "{$entry->employee_id}:{$entry->work_date->toDateString()}";
                if (! isset($entryMap[$key]) || ($entryMap[$key]->attendance_code_id === null && $entry->attendance_code_id !== null)) {
                    $entryMap[$key] = $entry;
                }
            }
        }

        $entries = collect(array_values($entryMap));
        $codeById = $codes->keyBy('id');

        $cells = [];
        foreach ($entries as $entry) {
            if ($entry->attendance_code_id === null) {
                continue;
            }
            $code = $codeById->get($entry->attendance_code_id)?->code;
            if ($code !== null) {
                $cells[$entry->employee_id][(int) $entry->work_date->day] = $code;
            }
        }

        $presences = EmployeePresence::query()
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereYear('work_date', $year)->whereMonth('work_date', $month)
            ->get();
        $recap = $this->calculator->summarise($entries, $codeById, $presences);

        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $holidayDates = Holiday::query()->whereYear('date', $year)->whereMonth('date', $month)->get(['date']);

        $days = collect(range(1, $daysInMonth))->map(function (int $day) use ($year, $month, $holidayDates): array {
            $date = Carbon::create($year, $month, $day);

            return [
                'day' => $day,
                'dow' => ['M', 'S', 'S', 'R', 'K', 'J', 'S'][$date->dayOfWeek],
                'name' => ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][$date->dayOfWeek],
                'is_weekend' => $date->isSunday(),
                // Saturday & Sunday, as highlighted on the Jadwal Shift page.
                'is_sat_sun' => $date->isWeekend(),
                'is_holiday' => $holidayDates->contains(fn ($h): bool => $h->date->day === $day),
            ];
        })->all();

        $periodLabel = Indonesian::monthName($month).' '.$year;

        return [
            'unit' => ['name' => $unit->name, 'service_unit' => $unit->serviceUnit?->name],
            'period' => ['label' => $groupType->label().' · '.$periodLabel],
            'period_label' => $periodLabel,
            'group_type' => $groupType->value,
            'group_label' => $groupType->label(),
            'month' => $month,
            'year' => $year,
            'days' => $days,
            'employees' => $employees->map(fn (Employee $e): array => [
                'id' => $e->id,
                'nip' => $e->nip,
                'name' => $e->name,
                'position' => EmployeePosition::reportText($e->position),
                'regu' => $e->regu,
                'is_shift_leader' => (bool) $e->is_shift_leader,
                'cells' => $cells[$e->id] ?? [],
                'recap' => $recap['per_employee'][$e->id]['counts'] ?? [],
                'hadir' => $recap['per_employee'][$e->id]['hadir'] ?? 0,
                'terlambat' => $recap['per_employee'][$e->id]['terlambat'] ?? 0,
                'tidak_hadir' => $recap['per_employee'][$e->id]['tidak_hadir'] ?? 0,
                'status' => $recap['per_employee'][$e->id]['days'] ?? [],
                'percent' => $recap['per_employee'][$e->id]['percent'] ?? null,
            ])->all(),
            'codes' => $codes->map(fn (AttendanceCode $c): array => ['code' => $c->code, 'label' => $c->label])->all(),
            'totals' => $recap['totals'],
            'document_number' => sprintf('ABS-OPS/%s/%02d-%d/%s', $unit->code ?? $unit->id, $month, $year, $groupType->value),
        ];
    }
}
