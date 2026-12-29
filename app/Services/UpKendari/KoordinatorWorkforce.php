<?php

namespace App\Services\UpKendari;

use App\Enums\ScheduleGroupType;
use App\Enums\UnitType;
use App\Enums\UpKendariPosition;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\Holiday;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Services\Monitoring\OperationalMonitoring;
use App\Services\Operator\AttendanceRoster;
use App\Services\Operator\PresenceRecorder;
use App\Services\ProjectLeader\WorkforceRoster;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;

/**
 * What the menu Koordinator Project of UP Kendari reads (user, 2026-12-29): the
 * tenaga kerja of Master Pegawai and their absensi, of the unit UP Kendari
 * itself and every open pembangkit. Nothing is stored or changed here.
 *
 * @phpstan-type Totals array{pegawai: int, jadwal_kerja: int, hadir: int, terlambat: int, tidak_hadir: int, sakit: int, izin: int, cuti: int, alpha: int, percent: int|null}
 * @phpstan-type AttendanceGroup array{unit: array{id: int, name: string}, totals: Totals, employees: list<array<string, mixed>>}
 */
class KoordinatorWorkforce
{
    private const COUNTS = ['jadwal_kerja', 'hadir', 'terlambat', 'tidak_hadir', 'sakit', 'izin', 'cuti', 'alpha'];

    private const DAY_NAMES = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    public function __construct(
        private readonly OperationalMonitoring $monitoring,
        private readonly WorkforceRoster $roster,
        private readonly AttendanceRoster $attendanceRoster,
    ) {}

    /**
     * UP Kendari first, then the open pembangkit per UL.
     *
     * @return Collection<int, Unit>
     */
    public function units(): Collection
    {
        return Unit::query()->where('is_active', true)->with('serviceUnit:id,name')->get()
            ->sort(fn (Unit $a, Unit $b): int => ($b->type === UnitType::Up) <=> ($a->type === UnitType::Up)
                ?: strnatcasecmp($a->serviceUnit->name ?? '', $b->serviceUnit->name ?? '')
                ?: strnatcasecmp($a->name, $b->name))
            ->values();
    }

    /**
     * Everyone under their own unit of Master Pegawai, in the order of the
     * Formasi (UP Kendari: of its structure, as its absensi). The Tim CBM PDM
     * is counted at UP Kendari, not again at PLTD Wua-Wua as the report of its
     * Project Leader does.
     *
     * @return SupportCollection<int, Employee>
     */
    public function employees(Unit $unit): SupportCollection
    {
        $employees = $this->roster->employees($unit)->where('unit_id', $unit->id);
        $structure = array_flip(array_column(UpKendariPosition::cases(), 'value'));

        return $employees->sortBy(fn (Employee $employee): int => $structure[(string) $employee->position] ?? count($structure))->values();
    }

    /**
     * The month per employee, with the totals of each unit.
     *
     * @param  Collection<int, Unit>  $units
     * @return list<AttendanceGroup>
     */
    public function attendance(Collection $units, int $month, int $year): array
    {
        $rows = collect($this->monitoring->attendance($units, $month, $year)['employees'])->groupBy('unit_id');

        return $units->map(function (Unit $unit) use ($rows): array {
            $employees = $rows->get($unit->id, collect())
                ->map(fn (array $row): array => collect($row)->only(['id', 'name', 'nip', 'position', 'regu', 'group_label', ...self::COUNTS, 'percent'])->all())
                ->values()->all();

            return ['unit' => ['id' => $unit->id, 'name' => $unit->name], 'totals' => $this->totals($employees), 'employees' => $employees];
        })->values()->all();
    }

    /**
     * @param  list<array<string, mixed>>  $employees
     * @return Totals
     */
    public function totals(array $employees): array
    {
        $sums = [];
        foreach (self::COUNTS as $key) {
            $sums[$key] = (int) array_sum(array_column($employees, $key));
        }

        return [
            'pegawai' => count($employees),
            ...$sums,
            // As in the Jadwal Shift: the attended part of the shifts that are due.
            'percent' => $sums['jadwal_kerja'] > 0
                ? (int) round(max(0, $sums['jadwal_kerja'] - $sums['tidak_hadir']) / $sums['jadwal_kerja'] * 100)
                : null,
        ];
    }

    /**
     * Daily Jadwal Shift & Absensi sheets (matching Operator Absensi) for all
     * selected units, loaded in batch queries.
     *
     * @param  Collection<int, Unit>  $units
     * @return array{days: list<array<string, mixed>>, codes: list<array<string, mixed>>, today: string, sheets: list<array<string, mixed>>}
     */
    public function attendanceSheets(Collection $units, int $month, int $year): array
    {
        $codes = AttendanceCode::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        $codeById = $codes->keyBy('id');
        $holidays = Holiday::query()->whereYear('date', $year)->whereMonth('date', $month)->get(['date', 'description']);
        $unitIds = $units->pluck('id')->all();

        $cells = [];
        $notes = [];
        if ($unitIds !== []) {
            $schedules = WorkSchedule::query()->with('entries')
                ->whereIn('unit_id', $unitIds)
                ->where('year', $year)
                ->where('month', $month)
                ->get();

            foreach ($schedules as $schedule) {
                foreach ($schedule->entries as $entry) {
                    $day = (int) $entry->work_date->day;
                    $code = $codeById->get($entry->attendance_code_id)?->code;
                    if ($code !== null) {
                        $cells[$schedule->unit_id][$entry->employee_id][$day] = $code;
                    }
                    if ($entry->attendance_request_id !== null && $entry->note !== null) {
                        $notes[$schedule->unit_id][$entry->employee_id][$day] = $entry->note;
                    }
                }
            }
        }

        $presence = [];
        if ($unitIds !== []) {
            $presences = EmployeePresence::query()
                ->whereIn('unit_id', $unitIds)
                ->whereYear('work_date', $year)
                ->whereMonth('work_date', $month)
                ->get();

            foreach ($presences as $p) {
                $presence[$p->unit_id][$p->employee_id][(int) $p->work_date->day] = [
                    'in' => $p->check_in_at->timezone(PresenceRecorder::TIMEZONE)->format('H:i'),
                    'out' => $p->check_out_at?->timezone(PresenceRecorder::TIMEZONE)->format('H:i'),
                    'late' => $p->late_minutes,
                    'shift' => $p->shift_code,
                    'note' => $p->check_in_note,
                ];
            }
        }

        $days = collect(range(1, Carbon::create($year, $month, 1)->daysInMonth))
            ->map(function (int $day) use ($year, $month, $holidays): array {
                $date = Carbon::create($year, $month, $day);
                $holiday = $holidays->first(fn (Holiday $h): bool => $h->date->day === $day);

                return [
                    'day' => $day,
                    'name' => self::DAY_NAMES[$date->dayOfWeek],
                    'is_weekend' => $date->isWeekend(),
                    'is_holiday' => $holiday !== null,
                    'holiday' => $holiday?->description,
                ];
            })->all();

        $sheets = $units->map(function (Unit $unit) use ($cells, $notes, $presence): array {
            $section = fn (ScheduleGroupType $group): array => [
                'key' => $group->value,
                'label' => $group === ScheduleGroupType::Shift ? 'Kerja Shift' : 'Non Shift',
                'employees' => $this->attendanceRoster->employees($unit, $group)->map(fn (Employee $e): array => [
                    'id' => $e->id,
                    'name' => $e->name,
                    'nip' => $e->nip,
                    'position' => $e->position,
                    'regu' => $e->regu,
                    'is_shift_leader' => (bool) $e->is_shift_leader,
                    'cells' => $cells[$unit->id][$e->id] ?? (object) [],
                    'notes' => $notes[$unit->id][$e->id] ?? (object) [],
                    'presence' => $presence[$unit->id][$e->id] ?? (object) [],
                ])->all(),
            ];

            return [
                'unit' => ['id' => $unit->id, 'name' => $unit->name],
                'sections' => [$section(ScheduleGroupType::Shift), $section(ScheduleGroupType::NonShift)],
            ];
        })->values()->all();

        return [
            'days' => $days,
            'codes' => $codes->map(fn (AttendanceCode $c): array => [
                'code' => $c->code,
                'label' => $c->label,
                'type' => $c->type->value,
                'hitung_hadir' => $c->hitung_hadir,
                'jam_mulai' => $c->jam_mulai,
                'jam_selesai' => $c->jam_selesai,
            ])->all(),
            'today' => Carbon::now(PresenceRecorder::TIMEZONE)->toDateString(),
            'sheets' => $sheets,
        ];
    }
}
