<?php

namespace Tests\Feature\Operator;

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\Holiday;
use App\Models\ServiceUnit;
use App\Models\ShiftPattern;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Services\Operator\AbsensiDocumentBuilder;
use Carbon\CarbonInterface;
use Database\Seeders\AttendanceCodeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AbsensiTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->seed(AttendanceCodeSeeder::class);
    }

    private function shiftEmployee(Unit $unit, string $regu = 'A'): Employee
    {
        return Employee::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'regu' => $regu, 'position' => 'Operator']);
    }

    private function nonShiftEmployee(Unit $unit, string $position = 'Project Leader'): Employee
    {
        return Employee::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'regu' => null, 'position' => $position]);
    }

    /**
     * The code stored for an employee on a date, looked up via the schedule of the given group.
     */
    private function codeOn(Unit $unit, Employee $employee, string $date, string $group = 'shift'): ?string
    {
        $schedule = WorkSchedule::query()->where('unit_id', $unit->id)->where('group_type', $group)
            ->where('year', (int) substr($date, 0, 4))->where('month', (int) substr($date, 5, 2))->first();

        $entry = $schedule?->entries()->where('employee_id', $employee->id)->get()
            ->first(fn ($e) => $e->work_date->toDateString() === $date);

        return $entry?->attendance_code_id === null ? null : AttendanceCode::query()->find($entry->attendance_code_id)?->code;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function target(Unit $unit, array $extra = []): array
    {
        return ['unit_id' => $unit->id, 'year' => 2026, 'month' => 8, ...$extra];
    }

    public function test_a_role_without_absensi_permission_is_forbidden(): void
    {
        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, Unit::factory()->create()))
            ->get(route('operator.absensi.index'))
            ->assertForbidden();
    }

    public function test_the_sheet_shows_operators_as_shift_and_leaders_as_non_shift(): void
    {
        $unit = Unit::factory()->create();
        $operator = $this->shiftEmployee($unit);
        $leader = $this->nonShiftEmployee($unit, 'Project Leader');
        $koordinator = $this->nonShiftEmployee($unit, 'Koordinator Operasi');
        // Staff outside the Non Shift jabatan list stay off the sheet.
        $this->nonShiftEmployee($unit, 'Staf Operasi');

        $this->actingAs($this->userWithRole(RoleName::ProjectLeaderOperasi, $unit))
            ->get(route('operator.absensi.index', $this->target($unit)))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('operator/absensi/index')
                ->where('can_write', true)
                ->where('period_label', 'Agustus 2026')
                ->has('days', 31)
                ->where('days.0.name', 'Sabtu')
                ->where('days.0.is_weekend', true)
                ->has('codes', 8)
                ->where('sections.0.key', 'shift')
                ->has('sections.0.employees', 1)
                ->where('sections.0.employees.0.id', $operator->id)
                ->where('sections.1.key', 'non_shift')
                ->has('sections.1.employees', 2)
                // Project Leader is listed before the Koordinator.
                ->where('sections.1.employees.0.id', $leader->id)
                ->where('sections.1.employees.1.id', $koordinator->id)
                ->has('patterns', 4));
    }

    public function test_all_non_shift_positions_appear_on_non_shift_and_team_leaders_never_appear(): void
    {
        $unit = Unit::factory()->create();
        $operator = $this->shiftEmployee($unit);

        $expectedNonShift = [
            $this->nonShiftEmployee($unit, EmployeePosition::ProjectLeader->value),
            $this->nonShiftEmployee($unit, EmployeePosition::KoordinatorOperasi->value),
            $this->nonShiftEmployee($unit, EmployeePosition::KoordinatorPemeliharaan->value),
            $this->nonShiftEmployee($unit, EmployeePosition::KoordinatorK3->value),
            $this->nonShiftEmployee($unit, EmployeePosition::KoordinatorLogistik->value),
            $this->nonShiftEmployee($unit, EmployeePosition::KoordinatorPdm->value),
            // Bagian Fuel Facility (2026-12-02): absen Non Shift even before the employee has an account.
            $this->nonShiftEmployee($unit, EmployeePosition::KoordinatorFuelFacility->value),
            $this->nonShiftEmployee($unit, EmployeePosition::OfficeOperasi->value),
            $this->nonShiftEmployee($unit, EmployeePosition::OfficePemeliharaan->value),
            $this->nonShiftEmployee($unit, EmployeePosition::OfficeK3->value),
            $this->nonShiftEmployee($unit, EmployeePosition::OfficeLogistik->value),
            $this->nonShiftEmployee($unit, EmployeePosition::OfficePdm->value),
            $this->nonShiftEmployee($unit, EmployeePosition::PicPdm->value),
            $this->nonShiftEmployee($unit, Employee::POSITION_HARMES),
            $this->nonShiftEmployee($unit, Employee::POSITION_HARLIST),
            $this->nonShiftEmployee($unit, Employee::POSITION_ASME),
        ];

        $stafUser = $this->userWithRole(RoleName::StafOperasi, $unit);
        $linkedStaf = Employee::factory()->create([
            'unit_id' => $unit->id,
            'user_id' => $stafUser->id,
            'is_active' => true,
            'regu' => null,
            'position' => 'Teknisi Administrasi Fuel Facility',
            'division' => 'operasi',
        ]);
        $expectedNonShift[] = $linkedStaf;

        // Every TL — including TL Pemeliharaan (linked), TL Ophar, free-text TL, and TL mistakenly given a regu — stays off both rosters.
        $tlHarUser = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $unit);
        $tlEmployees = [
            Employee::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'regu' => null, 'position' => EmployeePosition::TeamLeaderOperasi->value]),
            Employee::factory()->create(['unit_id' => $unit->id, 'user_id' => $tlHarUser->id, 'is_active' => true, 'regu' => null, 'position' => EmployeePosition::TeamLeaderPemeliharaan->value]),
            Employee::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'regu' => null, 'position' => EmployeePosition::TeamLeaderK3->value]),
            Employee::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'regu' => null, 'position' => EmployeePosition::TeamLeaderOphar->value]),
            Employee::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'regu' => 'A', 'position' => 'TL Operasi']),
        ];

        $plUser = $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit);

        $this->actingAs($plUser)
            ->get(route('operator.absensi.index', $this->target($unit)))
            ->assertOk()
            ->assertInertia(function ($page) use ($operator, $expectedNonShift, $tlEmployees): void {
                $shiftIds = collect($page->toArray()['props']['sections'][0]['employees'])->pluck('id')->all();
                $nonShiftIds = collect($page->toArray()['props']['sections'][1]['employees'])->pluck('id')->all();

                $this->assertSame([$operator->id], $shiftIds);
                foreach ($expectedNonShift as $employee) {
                    $this->assertContains($employee->id, $nonShiftIds, "Expected {$employee->position} on non_shift roster");
                }
                foreach ($tlEmployees as $tl) {
                    $this->assertNotContains($tl->id, $shiftIds, "TL {$tl->position} must not be on shift roster");
                    $this->assertNotContains($tl->id, $nonShiftIds, "TL {$tl->position} must not be on non_shift roster");
                }
            });

        // Posting a cell for a TL is ignored; generate fills all Non Shift staff and never fills TLs.
        $this->actingAs($plUser)->post(route('operator.absensi.store'), $this->target($unit, [
            'cells' => [['employee_id' => $tlEmployees[1]->id, 'day' => 3, 'code' => 'P']],
        ]))->assertRedirect();
        $this->assertNull($this->codeOn($unit, $tlEmployees[1], '2026-08-03', 'non_shift'));

        $this->actingAs($plUser)->post(route('operator.absensi.generate'), $this->target($unit))->assertRedirect();
        $this->assertSame('P', $this->codeOn($unit, $linkedStaf, '2026-08-03', 'non_shift'));
        $this->assertSame('OFF', $this->codeOn($unit, $linkedStaf, '2026-08-01', 'non_shift'));
        foreach ($tlEmployees as $tl) {
            $this->assertNull($this->codeOn($unit, $tl, '2026-08-03', 'non_shift'));
            $this->assertNull($this->codeOn($unit, $tl, '2026-08-03', 'shift'));
        }
    }

    public function test_the_operator_can_view_but_not_write(): void
    {
        $unit = Unit::factory()->create();

        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))
            ->get(route('operator.absensi.index', $this->target($unit)))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('can_write', false));

        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))
            ->post(route('operator.absensi.store'), $this->target($unit, ['cells' => []]))
            ->assertForbidden();

        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))
            ->post(route('operator.absensi.generate'), $this->target($unit))
            ->assertForbidden();
    }

    public function test_saved_cells_land_in_the_schedule_of_each_employees_roster(): void
    {
        $unit = Unit::factory()->create();
        $operator = $this->shiftEmployee($unit);
        $leader = $this->nonShiftEmployee($unit);
        $outsider = $this->nonShiftEmployee($unit, 'Staf Operasi');

        $this->actingAs($this->userWithRole(RoleName::ProjectLeaderOperasi, $unit))
            ->post(route('operator.absensi.store'), $this->target($unit, [
                'cells' => [
                    ['employee_id' => $operator->id, 'day' => 1, 'code' => 'P'],
                    ['employee_id' => $operator->id, 'day' => 2, 'code' => 'OFF'],
                    ['employee_id' => $leader->id, 'day' => 3, 'code' => 'P'],
                    ['employee_id' => $outsider->id, 'day' => 3, 'code' => 'P'],
                ],
            ]))
            ->assertRedirect();

        $this->assertSame('P', $this->codeOn($unit, $operator, '2026-08-01'));
        $this->assertSame('OFF', $this->codeOn($unit, $operator, '2026-08-02'));
        $this->assertSame('P', $this->codeOn($unit, $leader, '2026-08-03', 'non_shift'));
        $this->assertNull($this->codeOn($unit, $outsider, '2026-08-03', 'non_shift'));

        $shift = WorkSchedule::query()->where('unit_id', $unit->id)->where('group_type', 'shift')->first();
        $this->assertSame('A', $shift->entries()->first()->regu);
        $this->assertSame(2, $shift->entries()->count());
    }

    public function test_a_blank_or_unknown_code_clears_the_cell(): void
    {
        $unit = Unit::factory()->create();
        $employee = $this->shiftEmployee($unit);
        $user = $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit);

        $this->actingAs($user)->post(route('operator.absensi.store'), $this->target($unit, [
            'cells' => [['employee_id' => $employee->id, 'day' => 1, 'code' => 'P'], ['employee_id' => $employee->id, 'day' => 2, 'code' => 'S']],
        ]));

        $this->actingAs($user)->post(route('operator.absensi.store'), $this->target($unit, [
            'cells' => [['employee_id' => $employee->id, 'day' => 1, 'code' => null], ['employee_id' => $employee->id, 'day' => 2, 'code' => 'ZZZ']],
        ]))->assertRedirect();

        $this->assertNull($this->codeOn($unit, $employee, '2026-08-01'));
        $this->assertNull($this->codeOn($unit, $employee, '2026-08-02'));
    }

    public function test_generate_fills_shift_by_regu_and_non_shift_by_office_hours(): void
    {
        $unit = Unit::factory()->create();
        $reguA = $this->shiftEmployee($unit, 'A');
        $reguB = $this->shiftEmployee($unit, 'B');
        $leader = $this->nonShiftEmployee($unit);
        Holiday::factory()->create(['year' => 2026, 'date' => '2026-08-17', 'description' => 'Hari Kemerdekaan']);

        $this->actingAs($this->userWithRole(RoleName::ProjectLeaderOperasi, $unit))
            ->post(route('operator.absensi.generate'), $this->target($unit))
            ->assertRedirect();

        // Default cycle OFF,OFF,S,S,P,P,M,M: regu A starts at OFF, regu B two steps behind at M.
        $this->assertSame('OFF', $this->codeOn($unit, $reguA, '2026-08-01'));
        $this->assertSame('S', $this->codeOn($unit, $reguA, '2026-08-03'));
        $this->assertSame('OFF', $this->codeOn($unit, $reguA, '2026-08-09'));
        $this->assertSame('M', $this->codeOn($unit, $reguB, '2026-08-01'));

        // Non Shift: Saturday OFF, Monday P, national holiday OFF.
        $this->assertSame('OFF', $this->codeOn($unit, $leader, '2026-08-01', 'non_shift'));
        $this->assertSame('P', $this->codeOn($unit, $leader, '2026-08-03', 'non_shift'));
        $this->assertSame('OFF', $this->codeOn($unit, $leader, '2026-08-17', 'non_shift'));

        $this->assertSame(31, WorkSchedule::query()->where('unit_id', $unit->id)->where('group_type', 'shift')->first()
            ->entries()->where('employee_id', $reguA->id)->count());
    }

    public function test_generate_continues_the_rotation_from_the_previous_month(): void
    {
        $unit = Unit::factory()->create();
        $employee = $this->shiftEmployee($unit, 'A');
        $user = $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit);

        // July ends on P,P, so August 1 must carry on with M.
        $this->actingAs($user)->post(route('operator.absensi.store'), [
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 7,
            'cells' => [['employee_id' => $employee->id, 'day' => 30, 'code' => 'P'], ['employee_id' => $employee->id, 'day' => 31, 'code' => 'P']],
        ]);

        $this->actingAs($user)->post(route('operator.absensi.generate'), $this->target($unit))->assertRedirect();

        $this->assertSame('M', $this->codeOn($unit, $employee, '2026-08-01'));
        $this->assertSame('M', $this->codeOn($unit, $employee, '2026-08-02'));
        $this->assertSame('OFF', $this->codeOn($unit, $employee, '2026-08-03'));
    }

    public function test_generate_keeps_absence_codes_and_follows_the_unit_pattern(): void
    {
        $unit = Unit::factory()->create();
        $employee = $this->shiftEmployee($unit, 'A');
        ShiftPattern::factory()->forUnit($unit)->create(['regu' => 'A', 'sequence' => 'P,S,M,OFF']);
        $user = $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit);

        $this->actingAs($user)->post(route('operator.absensi.store'), $this->target($unit, [
            'cells' => [['employee_id' => $employee->id, 'day' => 5, 'code' => 'SKT']],
        ]));

        $this->actingAs($user)->post(route('operator.absensi.generate'), $this->target($unit))->assertRedirect();

        $this->assertSame('P', $this->codeOn($unit, $employee, '2026-08-01'));
        $this->assertSame('OFF', $this->codeOn($unit, $employee, '2026-08-04'));
        $this->assertSame('SKT', $this->codeOn($unit, $employee, '2026-08-05'));
        $this->assertNotNull(WorkSchedule::query()->where('unit_id', $unit->id)->where('group_type', 'shift')->first()->generated_at);
    }

    public function test_generate_carries_on_the_start_typed_on_screen_for_the_whole_regu(): void
    {
        $unit = Unit::factory()->create();
        $seeded = $this->shiftEmployee($unit, 'A');
        $mate = $this->shiftEmployee($unit, 'A');
        $user = $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit);

        // Only the first two days typed (not saved yet): Pagi, Pagi → Malam, Malam, Libur, Libur, Sore, Sore, Pagi …
        $this->actingAs($user)->post(route('operator.absensi.generate'), $this->target($unit, [
            'cells' => [['employee_id' => $seeded->id, 'day' => 1, 'code' => 'P'], ['employee_id' => $seeded->id, 'day' => 2, 'code' => 'P']],
        ]))->assertRedirect();

        $expected = ['P', 'P', 'M', 'M', 'OFF', 'OFF', 'S', 'S', 'P', 'P'];

        foreach ($expected as $index => $code) {
            $date = sprintf('2026-08-%02d', $index + 1);
            $this->assertSame($code, $this->codeOn($unit, $seeded, $date), "seeded {$date}");
            $this->assertSame($code, $this->codeOn($unit, $mate, $date), "regu mate {$date}");
        }

        $this->assertSame('OFF', $this->codeOn($unit, $seeded, '2026-08-29'));
        $this->assertSame(31, WorkSchedule::query()->where('unit_id', $unit->id)->where('group_type', 'shift')->first()
            ->entries()->where('employee_id', $mate->id)->count());
    }

    public function test_each_operator_carries_on_their_own_start_in_a_regu_of_four(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit);
        // The unit master has patterns for A–C only: regu D (four people) must still be filled.
        foreach (['A' => 'OFF,OFF,S,S,P,P,M,M', 'B' => 'S,P,P,M,M,OFF,OFF,S', 'C' => 'M,M,OFF,OFF,S,S,P,P'] as $regu => $sequence) {
            ShiftPattern::factory()->forUnit($unit)->create(['regu' => $regu, 'sequence' => $sequence]);
        }
        $team = collect(range(1, 4))->map(fn () => $this->shiftEmployee($unit, 'D'));
        $starts = [['P', 'P'], ['M', 'M'], ['OFF', 'OFF'], ['S', 'S']];

        // Saved first, then Isi Otomatis on the partly filled month.
        $cells = [];
        foreach ($team as $i => $employee) {
            foreach ($starts[$i] as $d => $code) {
                $cells[] = ['employee_id' => $employee->id, 'day' => $d + 1, 'code' => $code];
            }
        }
        $this->actingAs($user)->post(route('operator.absensi.store'), $this->target($unit, ['cells' => $cells]));
        $this->actingAs($user)->post(route('operator.absensi.generate'), $this->target($unit))->assertRedirect();

        // Day 3 of each: the step after its start in P,P,M,M,OFF,OFF,S,S.
        $this->assertSame('M', $this->codeOn($unit, $team[0], '2026-08-03'));
        $this->assertSame('OFF', $this->codeOn($unit, $team[1], '2026-08-03'));
        $this->assertSame('S', $this->codeOn($unit, $team[2], '2026-08-03'));
        $this->assertSame('P', $this->codeOn($unit, $team[3], '2026-08-03'));
        // …and the next cycle repeats the start.
        $this->assertSame('P', $this->codeOn($unit, $team[0], '2026-08-09'));
        $this->assertSame('M', $this->codeOn($unit, $team[1], '2026-08-10'));
        $this->assertSame('OFF', $this->codeOn($unit, $team[2], '2026-08-09'));
        $this->assertSame('S', $this->codeOn($unit, $team[3], '2026-08-10'));
    }

    public function test_a_regu_without_a_pattern_and_without_a_start_is_still_filled(): void
    {
        $unit = Unit::factory()->create();
        ShiftPattern::factory()->forUnit($unit)->create(['regu' => 'A', 'sequence' => 'OFF,OFF,S,S,P,P,M,M']);
        $reguD = $this->shiftEmployee($unit, 'D');

        $this->actingAs($this->userWithRole(RoleName::ProjectLeaderOperasi, $unit))
            ->post(route('operator.absensi.generate'), $this->target($unit))
            ->assertRedirect();

        $this->assertSame(31, WorkSchedule::query()->where('unit_id', $unit->id)->where('group_type', 'shift')->first()
            ->entries()->where('employee_id', $reguD->id)->whereNotNull('attendance_code_id')->count());
        $this->assertNotSame('OFF', $this->codeOn($unit, $reguD, '2026-08-01'), 'not off together with regu A');
    }

    public function test_a_start_outside_the_regu_rotation_repeats_as_its_own_cycle(): void
    {
        $unit = Unit::factory()->create();
        $employee = $this->shiftEmployee($unit, 'A');

        $this->actingAs($this->userWithRole(RoleName::ProjectLeaderOperasi, $unit))
            ->post(route('operator.absensi.generate'), $this->target($unit, [
                'cells' => collect(['P', 'S', 'M', 'OFF'])->map(fn ($code, $i) => ['employee_id' => $employee->id, 'day' => $i + 1, 'code' => $code])->all(),
            ]))
            ->assertRedirect();

        $this->assertSame('P', $this->codeOn($unit, $employee, '2026-08-05'));
        $this->assertSame('S', $this->codeOn($unit, $employee, '2026-08-06'));
        $this->assertSame('OFF', $this->codeOn($unit, $employee, '2026-08-08'));
    }

    public function test_reset_empties_the_month_for_writers_only(): void
    {
        $unit = Unit::factory()->create();
        $operator = $this->shiftEmployee($unit, 'A');
        $leader = $this->nonShiftEmployee($unit);
        $user = $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit);
        $this->actingAs($user)->post(route('operator.absensi.generate'), $this->target($unit));

        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))
            ->post(route('operator.absensi.reset'), $this->target($unit))
            ->assertForbidden();
        $this->assertNotNull($this->codeOn($unit, $operator, '2026-08-01'));

        $this->actingAs($user)->post(route('operator.absensi.reset'), $this->target($unit))->assertRedirect();

        $this->assertNull($this->codeOn($unit, $operator, '2026-08-01'));
        $this->assertNull($this->codeOn($unit, $leader, '2026-08-03', 'non_shift'));
        $this->assertSame(0, WorkSchedule::query()->where('unit_id', $unit->id)->get()->sum(fn (WorkSchedule $s) => $s->entries()->count()));
    }

    public function test_a_user_cannot_write_a_schedule_for_a_unit_they_cannot_access(): void
    {
        $ownUnit = Unit::factory()->create();
        $otherUnit = Unit::factory()->create();
        $employee = $this->shiftEmployee($otherUnit);

        $this->actingAs($this->userWithRole(RoleName::ProjectLeaderOperasi, $ownUnit))
            ->post(route('operator.absensi.store'), $this->target($otherUnit, [
                'cells' => [['employee_id' => $employee->id, 'day' => 1, 'code' => 'P']],
            ]))
            ->assertForbidden();
    }

    public function test_the_month_sheet_exports_to_pdf(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia']);
        $operator = $this->shiftEmployee($unit);
        $this->nonShiftEmployee($unit);
        $tl = $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit);

        $this->actingAs($tl)->post(route('operator.absensi.store'), $this->target($unit, [
            'cells' => [['employee_id' => $operator->id, 'day' => 1, 'code' => 'P'], ['employee_id' => $operator->id, 'day' => 2, 'code' => 'OFF']],
        ]))->assertRedirect();

        $this->actingAs($tl)->get(route('operator.absensi.pdf', $this->target($unit)))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unit))->get(route('operator.absensi.pdf', $this->target($unit)))->assertForbidden();
        $this->actingAs($tl)->get(route('operator.absensi.pdf', $this->target(Unit::factory()->create())))->assertForbidden();
    }

    public function test_attendance_follows_the_absen_masuk_not_the_generated_schedule(): void
    {
        $unit = Unit::factory()->create();
        $employee = $this->shiftEmployee($unit);
        $leader = $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit);

        // Scheduled P on 3, 4 and 5 Aug; absen masuk only on the 3rd (late on the 5th is absent).
        $this->actingAs($leader)->post(route('operator.absensi.store'), $this->target($unit, ['cells' => [
            ['employee_id' => $employee->id, 'day' => 3, 'code' => 'P'],
            ['employee_id' => $employee->id, 'day' => 4, 'code' => 'P'],
            ['employee_id' => $employee->id, 'day' => 5, 'code' => 'OFF'],
        ]]))->assertRedirect();
        EmployeePresence::factory()->create([
            'unit_id' => $unit->id, 'employee_id' => $employee->id, 'work_date' => '2026-08-03',
            'check_in_at' => '2026-08-02 23:58:00', 'check_out_at' => '2026-08-03 08:05:00', 'late_minutes' => null,
        ]);
        // An absen on a day OFF is "di luar jadwal".
        EmployeePresence::factory()->create(['unit_id' => $unit->id, 'employee_id' => $employee->id, 'work_date' => '2026-08-05', 'check_in_at' => '2026-08-05 00:10:00']);

        $this->actingAs($leader)->get(route('operator.absensi.index', $this->target($unit)))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('sections.0.employees.0.presence.3.in', '07:58')
                ->where('sections.0.employees.0.presence.3.out', '16:05')
                ->has('sections.0.employees.0.presence', 2)
                ->where('today', now('Asia/Makassar')->toDateString()));

        $roster = app(AbsensiDocumentBuilder::class)->build($unit, 8, 2026, ScheduleGroupType::Shift)['employees'][0];
        $this->assertSame([3 => 'hadir', 4 => 'tidak_hadir', 5 => 'di_luar_jadwal'], $roster['status']);
        $this->assertSame(2, $roster['hadir']);
        $this->assertSame(1, $roster['tidak_hadir']);
        $this->assertSame(0.5, $roster['percent']);
        $this->assertSame(['P' => 2, 'OFF' => 1], $roster['recap']);

        $this->actingAs($leader)->get(route('operator.absensi.pdf', $this->target($unit)))->assertOk();
    }

    public function test_super_admin_sees_presence_override_flag_while_other_roles_do_not(): void
    {
        $unit = Unit::factory()->create();
        $this->shiftEmployee($unit);

        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))
            ->get(route('operator.absensi.index', $this->target($unit)))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('is_super_admin', true));

        foreach ([
            RoleName::ProjectLeaderOperasi,
            RoleName::KoordinatorOperasi,
            RoleName::Operator,
            RoleName::TeamLeaderOperasi,
        ] as $role) {
            $this->actingAs($this->userWithRole($role, $unit))
                ->get(route('operator.absensi.index', $this->target($unit)))
                ->assertOk()
                ->assertInertia(fn ($page) => $page->where('is_super_admin', false));
        }
    }

    public function test_super_admin_can_change_tidak_hadir_to_hadir_and_back_to_tidak_hadir(): void
    {
        $unit = Unit::factory()->create(['latitude' => '-3.9912340', 'longitude' => '122.5123450']);
        $employee = $this->shiftEmployee($unit);
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);

        // Schedule P on 2026-08-03 (past date without check-in => tidak_hadir).
        $this->actingAs($superAdmin)->post(route('operator.absensi.store'), $this->target($unit, [
            'cells' => [['employee_id' => $employee->id, 'day' => 3, 'code' => 'P']],
        ]))->assertRedirect();

        $before = app(AbsensiDocumentBuilder::class)->build($unit, 8, 2026, ScheduleGroupType::Shift)['employees'][0];
        $this->assertSame([3 => 'tidak_hadir'], $before['status']);
        $this->assertSame(0, $before['hadir']);
        $this->assertSame(1, $before['tidak_hadir']);

        // Super Admin changes Tidak Hadir → Hadir.
        $this->actingAs($superAdmin)->post(route('operator.absensi.presence'), $this->target($unit, [
            'employee_id' => $employee->id,
            'day' => 3,
            'status' => 'hadir',
            'check_in' => '07:55',
            'check_out' => '16:02',
            'note' => 'Koreksi gangguan sinyal GPS',
        ]))->assertRedirect();

        $presence = EmployeePresence::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', '2026-08-03')
            ->first();
        $this->assertNotNull($presence);
        $this->assertSame('P', $presence->shift_code);
        $this->assertSame(0, $presence->late_minutes);
        $this->assertSame('07:55', $presence->check_in_at->timezone('Asia/Makassar')->format('H:i'));
        $this->assertSame('16:02', $presence->check_out_at?->timezone('Asia/Makassar')->format('H:i'));
        $this->assertSame('Koreksi gangguan sinyal GPS', $presence->check_in_note);

        $afterHadir = app(AbsensiDocumentBuilder::class)->build($unit, 8, 2026, ScheduleGroupType::Shift)['employees'][0];
        $this->assertSame([3 => 'hadir'], $afterHadir['status']);
        $this->assertSame(1, $afterHadir['hadir']);
        $this->assertSame(0, $afterHadir['tidak_hadir']);
        $this->assertSame(1.0, $afterHadir['percent']);

        // Super Admin changes Hadir → Terlambat (20 minutes).
        $this->actingAs($superAdmin)->post(route('operator.absensi.presence'), $this->target($unit, [
            'employee_id' => $employee->id,
            'day' => 3,
            'status' => 'terlambat',
            'check_in' => '08:20',
            'check_out' => '16:00',
            'late_minutes' => 20,
        ]))->assertRedirect();

        $presence->refresh();
        $this->assertSame(20, $presence->late_minutes);
        $afterLate = app(AbsensiDocumentBuilder::class)->build($unit, 8, 2026, ScheduleGroupType::Shift)['employees'][0];
        $this->assertSame([3 => 'terlambat'], $afterLate['status']);

        // Super Admin changes back → Tidak Hadir (removes presence record).
        $this->actingAs($superAdmin)->post(route('operator.absensi.presence'), $this->target($unit, [
            'employee_id' => $employee->id,
            'day' => 3,
            'status' => 'tidak_hadir',
        ]))->assertRedirect();

        $this->assertDatabaseMissing('employee_presences', ['id' => $presence->id]);
        $afterReset = app(AbsensiDocumentBuilder::class)->build($unit, 8, 2026, ScheduleGroupType::Shift)['employees'][0];
        $this->assertSame([3 => 'tidak_hadir'], $afterReset['status']);
        $this->assertSame(0, $afterReset['hadir']);
        $this->assertSame(1, $afterReset['tidak_hadir']);
    }

    /**
     * @return array<string, array{0: ?string, 1: string, 2: ?string, 3: string, 4: ?string}>
     */
    public static function correctedTimes(): array
    {
        return [
            'malam, masuk malam sebelumnya' => ['M', '23:40', '08:05', '2026-08-03 23:40', '2026-08-04 08:05'],
            'malam, belum pulang' => ['M', '21:05', null, '2026-08-03 21:05', null],
            'malam, masuk lewat tengah malam' => ['M', '00:15', '08:05', '2026-08-04 00:15', '2026-08-04 08:05'],
            'pagi' => ['P', '07:55', '16:02', '2026-08-04 07:55', '2026-08-04 16:02'],
            'sore, pulang lewat tengah malam' => ['S', '15:50', '00:10', '2026-08-04 15:50', '2026-08-05 00:10'],
            // What the dialog starts with for Sore, whose shift ends at 24:00.
            'sore, pulang tepat tengah malam' => ['S', '16:00', '00:00', '2026-08-04 16:00', '2026-08-05 00:00'],
            'libur, masuk malam' => ['OFF', '20:00', '23:00', '2026-08-04 20:00', '2026-08-04 23:00'],
            'belum dijadwalkan' => [null, '22:00', '06:00', '2026-08-04 22:00', '2026-08-05 06:00'],
        ];
    }

    #[DataProvider('correctedTimes')]
    public function test_the_corrected_times_land_on_the_right_date(?string $code, string $in, ?string $out, string $inAt, ?string $outAt): void
    {
        $unit = Unit::factory()->create(['latitude' => '-3.9912340', 'longitude' => '122.5123450']);
        $employee = $this->shiftEmployee($unit);
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        if ($code !== null) {
            $this->actingAs($superAdmin)->post(route('operator.absensi.store'), $this->target($unit, [
                'cells' => [['employee_id' => $employee->id, 'day' => 4, 'code' => $code]],
            ]))->assertRedirect();
        }
        $save = fn (array $data) => $this->actingAs($superAdmin)->post(route('operator.absensi.presence'), $this->target($unit, [
            'employee_id' => $employee->id, 'day' => 4, 'status' => 'hadir', 'check_in' => $in, 'check_out' => $out, ...$data,
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $times = function () use ($employee): array {
            $presence = EmployeePresence::query()->where('employee_id', $employee->id)->sole();
            $this->assertSame('2026-08-04', $presence->work_date->toDateString());

            return [$presence->check_in_at->timezone('Asia/Makassar')->format('Y-m-d H:i'), $presence->check_out_at?->timezone('Asia/Makassar')->format('Y-m-d H:i')];
        };

        $save([]);
        $this->assertSame([$inAt, $outAt], $times());

        // Saving the same times again, now with a note, moves nothing.
        $save(['note' => 'Lupa absen']);
        $this->assertSame([$inAt, $outAt], $times());

        // A record left one day late by the old correction is put right by saving it once more.
        EmployeePresence::query()->where('employee_id', $employee->id)->sole()->update([
            'check_in_at' => Carbon::parse($inAt, 'Asia/Makassar')->addDay()->utc(),
            'check_out_at' => $outAt === null ? null : Carbon::parse($outAt, 'Asia/Makassar')->addDay()->utc(),
        ]);
        $save([]);
        $this->assertSame([$inAt, $outAt], $times());
    }

    public function test_a_time_that_is_not_a_clock_time_is_refused_with_a_reason(): void
    {
        $unit = Unit::factory()->create(['latitude' => '-3.9912340', 'longitude' => '122.5123450']);
        $employee = $this->shiftEmployee($unit);

        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))->post(route('operator.absensi.presence'), $this->target($unit, [
            'employee_id' => $employee->id, 'day' => 4, 'status' => 'hadir', 'check_in' => '16:00', 'check_out' => '24:00',
        ]))->assertSessionHasErrors(['check_out' => 'Jam pulang harus berupa jam dan menit, misalnya 16:00.']);
        $this->assertSame(0, EmployeePresence::query()->count());
    }

    public function test_the_own_absen_of_a_malam_shift_keeps_its_evening_when_corrected(): void
    {
        $unit = Unit::factory()->create(['latitude' => '-3.9912340', 'longitude' => '122.5123450']);
        [$own, $marked] = [$this->shiftEmployee($unit), $this->shiftEmployee($unit)];
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $this->actingAs($superAdmin)->post(route('operator.absensi.store'), $this->target($unit, [
            'cells' => array_map(fn (Employee $employee): array => ['employee_id' => $employee->id, 'day' => 4, 'code' => 'M'], [$own, $marked]),
        ]))->assertRedirect();
        $on = fn (Employee $employee): EmployeePresence => EmployeePresence::query()->where('employee_id', $employee->id)->sole();
        $at = fn (?CarbonInterface $time): ?string => $time?->copy()->timezone('Asia/Makassar')->format('Y-m-d H:i');
        EmployeePresence::query()->create([
            'unit_id' => $unit->id, 'employee_id' => $own->id, 'work_date' => '2026-08-04', 'shift_code' => 'M', 'late_minutes' => 0,
            'check_in_at' => Carbon::parse('2026-08-03 22:50', 'Asia/Makassar')->utc(),
            'check_in_latitude' => '-3.9912340', 'check_in_longitude' => '122.5123450', 'check_in_distance_m' => 12,
        ]);

        // Only the forgotten jam pulang is sent: the jam masuk stays on the evening before.
        $payload = fn (array $data): array => $this->target($unit, ['employee_id' => $own->id, 'day' => 4, 'status' => 'hadir', ...$data]);
        $this->actingAs($superAdmin)->post(route('operator.absensi.presence'), $payload(['check_out' => '08:10']))->assertRedirect();
        $this->assertSame(['2026-08-03 22:50', '2026-08-04 08:10'], [$at($on($own)->check_in_at), $at($on($own)->check_out_at)]);
        $this->assertSame(12, $on($own)->check_in_distance_m);

        // The schedule cell is emptied afterwards: the absen still knows it was a Malam shift, however often it is saved.
        $this->actingAs($superAdmin)->post(route('operator.absensi.store'), $this->target($unit, [
            'cells' => [['employee_id' => $own->id, 'day' => 4, 'code' => null]],
        ]))->assertRedirect();
        foreach (['Lupa absen pulang', 'Sudah dicek'] as $note) {
            $this->actingAs($superAdmin)->post(route('operator.absensi.presence'), $payload(['check_in' => '22:50', 'check_out' => '08:10', 'note' => $note]))->assertRedirect();
            $this->assertSame(['2026-08-03 22:50', '2026-08-04 08:10', 'M', $note], [$at($on($own)->check_in_at), $at($on($own)->check_out_at), $on($own)->shift_code, $on($own)->check_in_note]);
        }

        // Marked by click: no time is typed, so the shift hours of the work date itself are used.
        $this->actingAs($superAdmin)->post(route('operator.absensi.presence-batch'), $this->target($unit, [
            'status' => 'terlambat', 'late_minutes' => 25, 'entries' => [['employee_id' => $marked->id, 'day' => 4]],
        ]))->assertRedirect();
        $this->assertSame(['2026-08-04 00:25', '2026-08-04 08:00'], [$at($on($marked)->check_in_at), $at($on($marked)->check_out_at)]);
    }

    public function test_non_super_admin_roles_cannot_override_presence(): void
    {
        $serviceUnit = ServiceUnit::factory()->create();
        $unit = Unit::factory()->create(['service_unit_id' => $serviceUnit->id]);
        $employee = $this->shiftEmployee($unit);

        foreach ([
            RoleName::ProjectLeaderOperasi,
            RoleName::KoordinatorOperasi,
            RoleName::TeamLeaderOperasi,
            RoleName::ManagerUl,
            RoleName::Operator,
        ] as $role) {
            $scope = $role === RoleName::ManagerUl ? $serviceUnit : $unit;
            $this->actingAs($this->userWithRole($role, $scope))
                ->post(route('operator.absensi.presence'), $this->target($unit, [
                    'employee_id' => $employee->id,
                    'day' => 3,
                    'status' => 'hadir',
                    'check_in' => '08:00',
                ]))
                ->assertForbidden();
        }

        $this->assertDatabaseCount('employee_presences', 0);
    }

    public function test_super_admin_marks_many_cells_hadir_at_once_and_back_to_tidak_hadir(): void
    {
        $unit = Unit::factory()->create(['latitude' => '-3.9912340', 'longitude' => '122.5123450']);
        $first = $this->shiftEmployee($unit);
        $second = $this->shiftEmployee($unit, 'B');
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($superAdmin)->post(route('operator.absensi.store'), $this->target($unit, [
            'cells' => [
                ['employee_id' => $first->id, 'day' => 3, 'code' => 'P'],
                ['employee_id' => $first->id, 'day' => 4, 'code' => 'P'],
                ['employee_id' => $second->id, 'day' => 3, 'code' => 'S'],
            ],
        ]))->assertRedirect();

        // An absen that already exists (late 20 minutes) is kept as it is by "Hadir".
        $this->actingAs($superAdmin)->post(route('operator.absensi.presence'), $this->target($unit, [
            'employee_id' => $first->id, 'day' => 4, 'status' => 'terlambat', 'check_in' => '08:20', 'late_minutes' => 20,
        ]))->assertRedirect();

        $this->actingAs($superAdmin)->post(route('operator.absensi.presence-batch'), $this->target($unit, [
            'status' => 'hadir',
            'entries' => [
                ['employee_id' => $first->id, 'day' => 3],
                ['employee_id' => $first->id, 'day' => 3],
                ['employee_id' => $first->id, 'day' => 4],
                ['employee_id' => $second->id, 'day' => 3],
            ],
        ]))->assertRedirect()->assertInertiaFlash('toast.message', '2 sel kehadiran diubah menjadi Hadir.');

        $presence = EmployeePresence::query()->where('employee_id', $second->id)->whereDate('work_date', '2026-08-03')->firstOrFail();
        $this->assertSame('S', $presence->shift_code);
        $this->assertSame(0, $presence->late_minutes);
        $this->assertSame('Diubah manual oleh Super Admin', $presence->check_in_note);
        $this->assertSame(20, EmployeePresence::query()->where('employee_id', $first->id)->whereDate('work_date', '2026-08-04')->value('late_minutes'));

        $roster = app(AbsensiDocumentBuilder::class)->build($unit, 8, 2026, ScheduleGroupType::Shift)['employees'];
        $this->assertSame([3 => 'hadir', 4 => 'terlambat'], collect($roster)->firstWhere('nip', $first->nip)['status']);
        $this->assertSame([3 => 'hadir'], collect($roster)->firstWhere('nip', $second->nip)['status']);

        $this->actingAs($superAdmin)->post(route('operator.absensi.presence-batch'), $this->target($unit, [
            'status' => 'tidak_hadir',
            'entries' => [
                ['employee_id' => $first->id, 'day' => 3],
                ['employee_id' => $first->id, 'day' => 4],
                ['employee_id' => $second->id, 'day' => 5],
            ],
        ]))->assertRedirect()->assertInertiaFlash('toast.message', '2 sel kehadiran diubah menjadi Tidak Hadir.');

        $this->assertSame(0, EmployeePresence::query()->where('employee_id', $first->id)->count());
        $this->assertSame(1, EmployeePresence::query()->where('employee_id', $second->id)->count());
    }

    public function test_super_admin_takes_the_late_mark_off_and_puts_it_on_for_many_cells(): void
    {
        $unit = Unit::factory()->create(['latitude' => '-3.9912340', 'longitude' => '122.5123450']);
        $employee = $this->shiftEmployee($unit);
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $batch = fn (array $data, array $days) => $this->actingAs($superAdmin)->post(route('operator.absensi.presence-batch'), $this->target($unit, $data + [
            'entries' => array_map(fn (int $day): array => ['employee_id' => $employee->id, 'day' => $day], $days),
        ]));
        $on = fn (int $day): ?EmployeePresence => EmployeePresence::query()->where('employee_id', $employee->id)->whereDate('work_date', sprintf('2026-08-%02d', $day))->first();

        $this->actingAs($superAdmin)->post(route('operator.absensi.store'), $this->target($unit, [
            'cells' => array_map(fn (int $day): array => ['employee_id' => $employee->id, 'day' => $day, 'code' => $day === 4 ? 'M' : 'P'], [3, 4, 5]),
        ]))->assertRedirect();
        $this->actingAs($superAdmin)->post(route('operator.absensi.presence'), $this->target($unit, [
            'employee_id' => $employee->id, 'day' => 3, 'status' => 'terlambat', 'check_in' => '08:20', 'late_minutes' => 20, 'note' => 'Macet',
        ]))->assertRedirect();
        // A night shift checked in after midnight: its recorded time must survive.
        $this->actingAs($superAdmin)->post(route('operator.absensi.presence'), $this->target($unit, [
            'employee_id' => $employee->id, 'day' => 4, 'status' => 'terlambat', 'check_in' => '22:30', 'late_minutes' => 30,
        ]))->assertRedirect();
        $afterMidnight = Carbon::parse('2026-08-05 00:10', 'Asia/Makassar')->timezone(config('app.timezone'));
        $on(4)->update(['check_in_at' => $afterMidnight, 'late_minutes' => 130]);

        // Tepat Waktu: only the late mark goes; the 5th has no absen and stays without one.
        $batch(['status' => 'tepat_waktu'], [3, 4, 5])->assertRedirect()->assertInertiaFlash('toast.message', '2 sel kehadiran diubah menjadi Tepat Waktu.');
        $this->assertSame(0, $on(3)->late_minutes);
        $this->assertSame('08:20', $on(3)->check_in_at->timezone('Asia/Makassar')->format('H:i'));
        $this->assertSame('Macet', $on(3)->check_in_note);
        $this->assertSame(0, $on(4)->late_minutes);
        $this->assertSame('2026-08-05 00:10', $on(4)->check_in_at->timezone('Asia/Makassar')->format('Y-m-d H:i'));
        $this->assertNull($on(5));
        $status = fn (): array => app(AbsensiDocumentBuilder::class)->build($unit, 8, 2026, ScheduleGroupType::Shift)['employees'][0]['status'];
        $this->assertSame('hadir', $status()[3]);

        // Terlambat: marks the existing absen, and records one from the shift start + the minutes where there is none.
        $batch(['status' => 'terlambat', 'late_minutes' => 25], [3, 5])->assertRedirect()->assertInertiaFlash('toast.message', '2 sel kehadiran diubah menjadi Terlambat 25 menit.');
        $this->assertSame(25, $on(3)->late_minutes);
        $this->assertSame('08:20', $on(3)->check_in_at->timezone('Asia/Makassar')->format('H:i'));
        $this->assertSame(25, $on(5)->late_minutes);
        $start = substr((string) AttendanceCode::query()->where('code', 'P')->value('jam_mulai'), 0, 5) ?: '08:00';
        $this->assertSame(Carbon::parse($start)->addMinutes(25)->format('H:i'), $on(5)->check_in_at->timezone('Asia/Makassar')->format('H:i'));
        $this->assertSame('terlambat', $status()[5]);

        // The same minutes again change nothing.
        $batch(['status' => 'terlambat', 'late_minutes' => 25], [3])->assertInertiaFlash('toast.type', 'info');
        $batch(['status' => 'terlambat', 'late_minutes' => 0], [3])->assertSessionHasErrors('late_minutes');
        $batch(['status' => 'sembarang'], [3])->assertSessionHasErrors('status');
    }

    public function test_presence_batch_is_super_admin_only_and_stays_inside_the_unit(): void
    {
        $unit = Unit::factory()->create();
        $other = Unit::factory()->create();
        $employee = $this->shiftEmployee($unit);
        $stranger = $this->shiftEmployee($other);
        $payload = fn (array $entries): array => $this->target($unit, ['status' => 'hadir', 'entries' => $entries]);

        foreach ([RoleName::ProjectLeaderOperasi, RoleName::KoordinatorOperasi, RoleName::Operator] as $role) {
            $this->actingAs($this->userWithRole($role, $unit))
                ->post(route('operator.absensi.presence-batch'), $payload([['employee_id' => $employee->id, 'day' => 3]]))
                ->assertForbidden();
        }

        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $this->actingAs($superAdmin)
            ->post(route('operator.absensi.presence-batch'), $payload([['employee_id' => $stranger->id, 'day' => 3]]))
            ->assertRedirect();
        $this->actingAs($superAdmin)
            ->post(route('operator.absensi.presence-batch'), $payload([['employee_id' => $employee->id, 'day' => 32]]))
            ->assertSessionHasErrors('entries.0.day');
        $this->actingAs($superAdmin)
            ->post(route('operator.absensi.presence-batch'), $this->target($unit, ['status' => 'terlambat', 'entries' => [['employee_id' => $employee->id, 'day' => 3]]]))
            ->assertSessionHasErrors('late_minutes');

        $this->assertDatabaseCount('employee_presences', 0);
    }
}
