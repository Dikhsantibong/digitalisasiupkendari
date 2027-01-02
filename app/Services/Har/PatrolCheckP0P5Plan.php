<?php

namespace App\Services\Har;

use App\Models\Employee;
use App\Models\HarJadwalP0P5;
use App\Models\HarJadwalPatrolCheck;
use App\Models\Unit;
use App\Models\User;
use App\Services\Jadwal\JadwalRealisasiSync;
use App\Services\Notifications\EventNotifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The Jadwal Patrol Check Pemeliharaan follows the Jadwal P0 - P5 (user,
 * 2027-01-02: "p1 di mesin MAK, maka otomatis ada jadwal patrol check di
 * mesin tersebut"): a date with a P0 - P5 rencana is a patrol date of that
 * mesin. The machines are always read from {@see HarJadwalP0P5}, never
 * stored on the patrol jadwal.
 */
class PatrolCheckP0P5Plan
{
    private const SCHEDULE_KEY = 'har:patrol-check';

    public function __construct(
        private readonly HarFieldStaff $fieldStaff,
        private readonly PetugasDutyPlanner $planner,
        private readonly JadwalRealisasiSync $realisasiSync,
        private readonly EventNotifier $notifier,
    ) {}

    /**
     * The active mesin with a P0 - P5 rencana in the month, and its code per date.
     *
     * @return list<array{machine_id: int, name: string, days: array<string, string>}>
     */
    public function machines(Unit $unit, int $year, int $month): array
    {
        $lastDay = (int) Carbon::create($year, $month, 1)->daysInMonth;

        return HarJadwalP0P5::query()
            ->with('machine:id,name')
            ->where('unit_id', $unit->id)
            ->where('year', $year)
            ->where('month', $month)
            ->whereHas('machine', fn ($q) => $q->where('unit_id', $unit->id)->where('is_active', true))
            ->get()
            ->map(fn (HarJadwalP0P5 $jadwal): array => [
                'machine_id' => $jadwal->machine_id,
                'name' => $jadwal->machine->name,
                'days' => array_filter(
                    HarP0P5ScheduleSync::days($jadwal->rencana),
                    fn (int|string $day): bool => (int) $day >= 1 && (int) $day <= $lastDay,
                    ARRAY_FILTER_USE_KEY,
                ),
            ])
            ->filter(fn (array $machine): bool => $machine['days'] !== [])
            ->sortBy('name', SORT_NATURAL)
            ->values()
            ->all();
    }

    /**
     * The dates with a P0 - P5 rencana on any mesin.
     *
     * @return list<int>
     */
    public function days(Unit $unit, int $year, int $month): array
    {
        return self::daysOf($this->machines($unit, $year, $month));
    }

    /**
     * @param  list<array{days: array<string, string>}>  $machines
     * @return list<int>
     */
    public static function daysOf(array $machines): array
    {
        return collect($machines)
            ->flatMap(fn (array $machine): array => array_keys($machine['days']))
            ->map(fn (int|string $day): int => (int) $day)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * After the P0 - P5 rencana changed: a new date gets a petugas and, as
     * long as the patrol jadwal only holds P0 - P5 dates, a date that left
     * the rencana leaves it too. An empty patrol jadwal takes every date.
     * Typed extra dates, dates already patrolled and realisasi are kept.
     *
     * @param  list<int>  $before  {@see days()} before the save
     * @return array{added: int, removed: int}
     */
    public function follow(Unit $unit, int $year, int $month, array $before, User $actor): array
    {
        $after = $this->days($unit, $year, $month);
        $staff = $this->fieldStaff->forUnit($unit);

        if ($after === $before || $staff->isEmpty()) {
            return ['added' => 0, 'removed' => 0];
        }

        $records = HarJadwalPatrolCheck::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->whereIn('employee_id', $staff->pluck('id'))
            ->get()
            ->keyBy('employee_id');
        $plans = $staff->mapWithKeys(fn (Employee $employee): array => [
            $employee->id => HarP0P5ScheduleSync::days($records->get($employee->id)?->rencana),
        ])->all();
        $planned = collect($plans)->flatMap(fn (array $plan): array => array_keys($plan))->map(fn ($day): int => (int) $day)->unique()->all();

        $removed = [];

        if (array_diff($planned, $before) === []) {
            foreach ($this->openDays($unit, $year, $month, $staff->pluck('id')->all(), $plans, $records->map->realisasi->all()) as $employeeId => $days) {
                foreach (array_diff(array_intersect($days, $before), $after) as $day) {
                    unset($plans[$employeeId][(string) $day]);
                    $removed[$day] = true;
                }
            }
        }

        $added = array_values(array_diff($planned === [] ? $after : array_diff($after, $before), $planned));
        $duties = $this->planner->dutiesOn($added, $this->planner->onDuty($unit, $year, $month, $staff), $staff);

        foreach ($this->planner->assign($duties, $staff, array_map('count', $plans)) as $employeeId => $days) {
            $plans[$employeeId] += $days;
            ksort($plans[$employeeId]);
        }

        if ($added === [] && $removed === []) {
            return ['added' => 0, 'removed' => 0];
        }

        $recipients = $this->notifier->todayScheduleRecipientKeys(self::SCHEDULE_KEY, $unit->id, $month, $year);

        DB::transaction(function () use ($plans, $records, $unit, $year, $month, $actor): void {
            foreach ($plans as $employeeId => $plan) {
                $record = $records->get($employeeId);

                if ($record === null && $plan === []) {
                    continue;
                }

                $record ??= new HarJadwalPatrolCheck(['unit_id' => $unit->id, 'employee_id' => $employeeId, 'year' => $year, 'month' => $month, 'realisasi' => []]);

                if ($record->exists && HarP0P5ScheduleSync::days($record->rencana) === $plan) {
                    continue;
                }

                $record->fill(['rencana' => $plan, 'input_by' => $actor->id])->save();
            }
        });

        $this->notifier->scheduleUpdated($unit, self::SCHEDULE_KEY, $month, $year, $actor, $recipients);

        return ['added' => count($added), 'removed' => count($removed)];
    }

    /**
     * The planned days of each petugas that have no realisasi yet, typed or from the input.
     *
     * @param  list<int>  $employeeIds
     * @param  array<int, array<string, string>>  $plans
     * @param  array<int, array<string, mixed>|null>  $realisasi
     * @return array<int, list<int>>
     */
    private function openDays(Unit $unit, int $year, int $month, array $employeeIds, array $plans, array $realisasi): array
    {
        $inputDays = $this->realisasiSync->harPatrolDaysForRows($unit->id, $year, $month, array_map(
            fn (int $id): array => ['employee_id' => $id, 'rencana' => $plans[$id]],
            $employeeIds,
        ));

        return collect($employeeIds)->mapWithKeys(fn (int $id, int $index): array => [
            $id => array_values(array_diff(
                array_map('intval', array_keys($plans[$id])),
                array_map('intval', array_keys(HarP0P5ScheduleSync::days($realisasi[$id] ?? []))),
                $inputDays[$index] ?? [],
            )),
        ])->all();
    }
}
