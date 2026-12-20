<?php

namespace Tests\Feature\Operator;

use App\Enums\RoleName;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\ShiftPattern;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use Database\Seeders\AttendanceCodeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Isi Otomatis adapts to what the user filled in (user, 2026-12-20): one day is
 * enough, a regu needs no Leader Shift, filled cells and other months stay.
 * Rows are written as one letter per day, O = OFF, "." = empty.
 */
class JadwalShiftAutoFillTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const CYCLE = 'PPSSMMOO';

    private Unit $unit;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->seed(AttendanceCodeSeeder::class);
        $this->unit = Unit::factory()->create();
        $this->user = $this->userWithRole(RoleName::ProjectLeaderOperasi, $this->unit);
    }

    public function test_one_day_carries_on_last_months_rotation_for_the_whole_regu(): void
    {
        $leader = $this->operator('A', leader: true);
        $mate = $this->operator('A');
        // July really ran P,P,S,S,M,M,OFF,OFF and ended on the first Pagi.
        $this->store(7, [$leader->id => $this->rotation(self::CYCLE, 2, 31), $mate->id => $this->rotation(self::CYCLE, 2, 31)]);

        $this->generate(8, [$leader->id => 'P']);

        // 31 July = P, so 1 August is the second Pagi.
        $this->assertStringEndsWith('OOP', $this->row($leader, 7));
        $this->assertSame($this->rotation(self::CYCLE, 1, 31), $this->row($leader, 8));
        $this->assertSame($this->row($leader, 8), $this->row($mate, 8));
    }

    public function test_one_day_that_restarts_the_rotation_begins_a_new_block(): void
    {
        $operator = $this->operator('A');
        // July ended on OFF, OFF: a Sore on 1 August is a fresh start in the same rotation.
        $this->store(7, [$operator->id => $this->rotation(self::CYCLE, 1, 31)]);

        $this->generate(8, [$operator->id => 'S']);

        $this->assertSame($this->rotation(self::CYCLE, 2, 31), $this->row($operator, 8));
    }

    public function test_one_day_per_regu_without_any_history_gives_four_regu_that_never_share_a_shift(): void
    {
        $team = collect(['A' => 'P', 'B' => 'S', 'C' => 'M', 'D' => 'O'])->map(fn (string $code, string $regu): array => [$this->operator($regu), $code]);

        $this->generate(8, $team->mapWithKeys(fn (array $row): array => [$row[0]->id => $row[1]])->all());

        $rows = $team->map(fn (array $row): string => $this->row($row[0], 8));
        foreach ($team as $regu => [, $code]) {
            $this->assertSame($code.$code, substr($rows[$regu], 0, 2), "regu {$regu} starts a block");
        }
        $this->assertOneReguPerShift($rows->values()->all());
    }

    public function test_one_regu_filled_for_one_day_moves_the_other_regu_out_of_its_way(): void
    {
        $team = collect(['A', 'B', 'C', 'D'])->mapWithKeys(fn (string $regu): array => [$regu => $this->operator($regu)]);

        $this->generate(8, [$team['A']->id => 'P']);

        $this->assertStringStartsWith('PP', $this->row($team['A'], 8));
        $this->assertOneReguPerShift($team->map(fn (Employee $e): string => $this->row($e, 8))->values()->all());
    }

    public function test_a_regu_without_a_leader_shift_follows_what_most_of_its_members_have(): void
    {
        $odd = $this->operator('A', name: 'Aan');
        $second = $this->operator('A', name: 'Budi');
        $third = $this->operator('A', name: 'Candra');
        $empty = $this->operator('A', name: 'Dedi');

        $this->generate(8, [$odd->id => 'MM', $second->id => 'PPSS', $third->id => 'PPSS']);

        $this->assertStringStartsWith('MM', $this->row($odd, 8));
        $this->assertSame($this->rotation(self::CYCLE, 0, 31), $this->row($second, 8));
        $this->assertSame($this->row($second, 8), $this->row($third, 8));
        $this->assertSame($this->row($second, 8), $this->row($empty, 8), 'not the first name of the alphabet');
    }

    public function test_complete_rows_are_not_changed_when_the_button_is_pressed_again(): void
    {
        // Regu A has no Leader Shift: one member filled in by hand on two days.
        $covering = $this->operator('A');
        $leader = $this->operator('B', leader: true);
        $rows = [
            $covering->id => substr_replace($this->rotation(self::CYCLE, 0, 31), 'SM', 14, 2),
            $leader->id => $this->rotation(self::CYCLE, 2, 31),
        ];
        ShiftPattern::factory()->forUnit($this->unit)->create(['regu' => 'A', 'sequence' => 'OFF,OFF,S,S,P,P,M,M']);
        $this->store(8, $rows);

        $this->generate(8);

        $this->assertSame($rows[$covering->id], $this->row($covering, 8));
        $this->assertSame($rows[$leader->id], $this->row($leader, 8));

        // A correction in the middle of the month changes that cell only.
        $this->generate(8, [$covering->id => str_repeat('.', 19).'O']);
        $this->assertSame(substr_replace($rows[$covering->id], 'O', 19, 1), $this->row($covering, 8));
        $this->assertSame($rows[$leader->id], $this->row($leader, 8));
    }

    public function test_an_operator_added_to_a_filled_month_follows_the_regu(): void
    {
        $leader = $this->operator('C', leader: true);
        $this->store(8, [$leader->id => $this->rotation(self::CYCLE, 5, 31)]);
        $new = $this->operator('C');

        $this->generate(8);

        $this->assertSame($this->rotation(self::CYCLE, 5, 31), $this->row($new, 8));
        $this->assertSame($this->row($new, 8), $this->row($leader, 8));
    }

    public function test_typing_date_one_again_starts_the_row_over_with_the_mates_that_moved_along(): void
    {
        $leader = $this->operator('A', leader: true);
        $mate = $this->operator('A');
        $own = $this->operator('A');
        $other = $this->operator('B');
        $this->store(8, [
            $leader->id => $this->rotation(self::CYCLE, 0, 31), $mate->id => $this->rotation(self::CYCLE, 0, 31),
            $own->id => $this->rotation(self::CYCLE, 4, 31), $other->id => $this->rotation(self::CYCLE, 2, 31),
        ]);

        $this->generate(8, [$leader->id => 'O']);

        $this->assertSame($this->rotation(self::CYCLE, 6, 31), $this->row($leader, 8));
        $this->assertSame($this->row($leader, 8), $this->row($mate, 8));
        $this->assertSame($this->rotation(self::CYCLE, 4, 31), $this->row($own, 8), 'had its own schedule');
        $this->assertSame($this->rotation(self::CYCLE, 2, 31), $this->row($other, 8));
    }

    public function test_the_rest_of_the_month_follows_the_days_typed_after_a_change_of_pattern(): void
    {
        $operator = $this->operator('A');
        $this->store(8, [$operator->id => substr($this->rotation(self::CYCLE, 0, 31), 0, 10)]);

        // From the 11th the operator starts over with Malam.
        $this->generate(8, [$operator->id => str_repeat('.', 10).'MM']);

        $row = $this->row($operator, 8);
        $this->assertSame('PPSSMMOOPP', substr($row, 0, 10), 'the filled days stay');
        $this->assertSame('MMOO', substr($row, 10, 4));
        $this->assertStringNotContainsString('.', $row);
    }

    public function test_without_any_start_the_month_goes_on_where_last_month_stopped(): void
    {
        $operator = $this->operator('A');
        // The master turns the other way round than the unit really does.
        $this->travelTo('2026-07-01');
        ShiftPattern::factory()->forUnit($this->unit)->create(['regu' => 'A', 'sequence' => 'OFF,OFF,S,S,P,P,M,M']);
        $this->travelTo('2026-07-20');
        $this->store(7, [$operator->id => $this->rotation(self::CYCLE, 0, 31)]);

        $this->generate(8);
        $this->assertSame($this->rotation(self::CYCLE, 31 % 8, 31), $this->row($operator, 8));

        // A master changed after that month was filled is a new decision: it wins.
        $this->travelTo('2026-08-20');
        ShiftPattern::query()->where('unit_id', $this->unit->id)->update(['sequence' => 'P,S,M,OFF', 'updated_at' => now()]);
        $this->generate(9);
        $this->assertStringContainsString('PSMOPSMO', $this->row($operator, 9));
    }

    public function test_filling_one_month_never_touches_another_month_or_unit(): void
    {
        $a = $this->operator('A', leader: true);
        $b = $this->operator('B');
        $office = Employee::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'regu' => null, 'position' => 'Project Leader']);
        $elsewhere = Employee::factory()->create(['unit_id' => Unit::factory()->create()->id, 'is_active' => true, 'regu' => 'A', 'position' => 'Operator']);
        // July complete, September only partly filled, both with hand-made changes.
        $this->store(7, [$a->id => substr_replace($this->rotation(self::CYCLE, 3, 31), 'CC', 9, 2), $b->id => $this->rotation(self::CYCLE, 5, 31), $office->id => 'PPSP']);
        $this->store(9, [$a->id => 'SSM', $b->id => '....O']);
        $schedule = WorkSchedule::query()->create(['unit_id' => $elsewhere->unit_id, 'year' => 2026, 'month' => 8, 'group_type' => 'shift', 'input_by' => $this->user->id]);
        $schedule->entries()->create(['employee_id' => $elsewhere->id, 'work_date' => '2026-08-01', 'attendance_code_id' => AttendanceCode::query()->where('code', 'M')->value('id')]);
        $snapshot = fn (): array => [
            WorkScheduleEntry::query()->where(fn ($q) => $q->whereDate('work_date', '<', '2026-08-01')->orWhereDate('work_date', '>', '2026-08-31')->orWhere('employee_id', $elsewhere->id))
                ->orderBy('id')->get()->map->getAttributes()->all(),
            WorkSchedule::query()->where(fn ($q) => $q->where('month', '!=', 8)->orWhere('unit_id', '!=', $this->unit->id))->orderBy('id')->get()->map->getAttributes()->all(),
        ];
        $before = $snapshot();
        $this->travel(1)->hours();

        $this->generate(8, [$a->id => 'M']);
        $this->generate(8);
        $this->generate(8, [$a->id => 'P', $b->id => 'O']);

        $this->assertSame($before, $snapshot());
        $this->assertStringNotContainsString('.', $this->row($a, 8));
        $this->assertStringNotContainsString('.', $this->row($b, 8));
        $this->assertSame(31, WorkScheduleEntry::query()->where('employee_id', $a->id)
            ->whereDate('work_date', '>=', '2026-08-01')->whereDate('work_date', '<=', '2026-08-31')->count(), 'one cell per day');
    }

    public function test_a_non_shift_cell_filled_by_hand_stays(): void
    {
        $office = Employee::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'regu' => null, 'position' => 'Project Leader']);
        $this->store(8, [$office->id => '..S']);

        $this->generate(8);

        // 1–2 August 2026 is a weekend, Monday the 3rd was set to Sore by hand.
        $this->assertStringStartsWith('OOSPPPPOO', $this->row($office, 8));
    }

    private function operator(string $regu, bool $leader = false, ?string $name = null): Employee
    {
        return Employee::factory()->create([
            'unit_id' => $this->unit->id, 'is_active' => true, 'regu' => $regu, 'position' => 'Operator', 'is_shift_leader' => $leader,
            ...($name !== null ? ['name' => $name] : []),
        ]);
    }

    private function rotation(string $cycle, int $turn, int $days): string
    {
        return implode('', array_map(fn (int $day): string => $cycle[($turn + $day) % strlen($cycle)], range(0, $days - 1)));
    }

    /**
     * @param  array<int, string>  $rows  employee id => one letter per day
     */
    private function store(int $month, array $rows): void
    {
        $this->submit('store', $month, $rows);
    }

    /**
     * @param  array<int, string>  $rows
     */
    private function generate(int $month, array $rows = []): void
    {
        $this->submit('generate', $month, $rows);
    }

    /**
     * @param  array<int, string>  $rows
     */
    private function submit(string $action, int $month, array $rows): void
    {
        $cells = [];

        foreach ($rows as $employeeId => $row) {
            foreach (str_split($row) as $index => $letter) {
                if ($letter !== '.') {
                    $cells[] = ['employee_id' => $employeeId, 'day' => $index + 1, 'code' => $letter === 'O' ? 'OFF' : $letter];
                }
            }
        }

        $this->actingAs($this->user)->post(route("operator.absensi.{$action}"), ['unit_id' => $this->unit->id, 'year' => 2026, 'month' => $month, 'cells' => $cells])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    private function row(Employee $employee, int $month): string
    {
        $codes = AttendanceCode::query()->pluck('code', 'id');
        $row = str_repeat('.', Carbon::create(2026, $month, 1)->daysInMonth);

        foreach (WorkScheduleEntry::query()->where('employee_id', $employee->id)->get() as $entry) {
            if ($entry->work_date->month === $month && $entry->attendance_code_id !== null) {
                $row[$entry->work_date->day - 1] = $codes[$entry->attendance_code_id] === 'OFF' ? 'O' : $codes[$entry->attendance_code_id];
            }
        }

        return $row;
    }

    /**
     * @param  list<string>  $rows
     */
    private function assertOneReguPerShift(array $rows): void
    {
        for ($day = 0; $day < 31; $day++) {
            $codes = array_map(fn (string $row): string => $row[$day], $rows);
            sort($codes);
            $this->assertSame(['M', 'O', 'P', 'S'], $codes, 'day '.($day + 1));
        }
    }
}
