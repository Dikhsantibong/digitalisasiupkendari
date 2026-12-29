<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Models\ActivityLog;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Services\Admin\EmployeeRewardRanking;
use App\Services\Operator\PresenceRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class RewardRankingTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $this->unit = Unit::factory()
            ->forServiceUnit(ServiceUnit::factory()->create())
            ->create(['name' => 'PLTD Reward Uji', 'is_active' => true]);
    }

    public function test_only_super_admin_can_access_reward_ranking(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);

        $this->withoutVite()
            ->actingAs($superAdmin)
            ->get(route('admin.reward.index'))
            ->assertOk();

        $this->actingAs($tl)->get(route('admin.reward.index'))->assertForbidden();
        $this->actingAs($operator)->get(route('admin.reward.index'))->assertForbidden();

        $this->actingAs($tl)->get(route('admin.reward.pdf'))->assertForbidden();
        $this->actingAs($operator)->get(route('admin.reward.pdf'))->assertForbidden();
    }

    public function test_fair_ranking_combines_attendance_inputs_logsheet_and_minimal_missed(): void
    {
        $now = Carbon::create(2026, 12, 10, 12, 0, 0, PresenceRecorder::TIMEZONE);
        Carbon::setTestNow($now);

        $machine = Machine::factory()->forUnit($this->unit)->create(['name' => 'MAK #1', 'is_active' => true]);

        $shiftP = AttendanceCode::query()->firstOrCreate(
            ['code' => 'P'],
            ['label' => 'Pagi', 'group_type' => ScheduleGroupType::Shift, 'hitung_hadir' => true, 'jam_mulai' => '08:00', 'jam_selesai' => '16:00', 'sort_order' => 1],
        );

        $schedule = WorkSchedule::query()->create([
            'unit_id' => $this->unit->id,
            'group_type' => ScheduleGroupType::Shift,
            'month' => 12,
            'year' => 2026,
        ]);

        // 1. Rajin Operator: on-time, active across 4 days, filled logsheets.
        $userRajin = $this->userWithRole(RoleName::Operator, $this->unit);
        $empRajin = Employee::factory()->forUnit($this->unit)->create([
            'user_id' => $userRajin->id,
            'name' => 'Budi Rajin',
            'position' => 'Operator',
            'regu' => 'A',
            'division' => 'operasi',
            'is_active' => true,
        ]);

        // 2. Kurang Operator: late + missed shift, few inputs, no logsheets.
        $userKurang = $this->userWithRole(RoleName::Operator, $this->unit);
        $empKurang = Employee::factory()->forUnit($this->unit)->create([
            'user_id' => $userKurang->id,
            'name' => 'Andi Kurang',
            'position' => 'Operator',
            'regu' => 'B',
            'division' => 'operasi',
            'is_active' => true,
        ]);

        // 3. K3 Non-Operator: on-time, active inputs, no logsheet obligation.
        $userK3 = $this->userWithRole(RoleName::KoordinatorK3, $this->unit);
        $empK3 = Employee::factory()->forUnit($this->unit)->create([
            'user_id' => $userK3->id,
            'name' => 'Citra K3',
            'position' => 'Officer K3',
            'division' => 'k3',
            'is_active' => true,
        ]);

        $nonShiftSchedule = WorkSchedule::query()->create([
            'unit_id' => $this->unit->id,
            'group_type' => ScheduleGroupType::NonShift,
            'month' => 12,
            'year' => 2026,
        ]);
        $codeD = AttendanceCode::query()->firstOrCreate(
            ['code' => 'D'],
            ['label' => 'Dinas', 'group_type' => ScheduleGroupType::NonShift, 'hitung_hadir' => true, 'jam_mulai' => '08:00', 'jam_selesai' => '17:00', 'sort_order' => 2],
        );

        foreach ([1, 2, 3, 4] as $day) {
            $date = sprintf('2026-12-%02d', $day);

            WorkScheduleEntry::query()->create([
                'work_schedule_id' => $schedule->id,
                'employee_id' => $empRajin->id,
                'work_date' => $date,
                'attendance_code_id' => $shiftP->id,
            ]);
            EmployeePresence::query()->create([
                'employee_id' => $empRajin->id,
                'user_id' => $userRajin->id,
                'unit_id' => $this->unit->id,
                'work_date' => $date,
                'check_in_at' => Carbon::parse("{$date} 07:55", PresenceRecorder::TIMEZONE)->utc(),
                'check_in_latitude' => -3.9722,
                'check_in_longitude' => 122.5149,
                'check_in_distance_m' => 10,
                'check_out_at' => Carbon::parse("{$date} 16:05", PresenceRecorder::TIMEZONE)->utc(),
                'late_minutes' => 0,
            ]);
            OperatorLogsheet::query()->create([
                'unit_id' => $this->unit->id,
                'engine_id' => $machine->id,
                'log_date' => $date,
                'shift' => 'P',
                'operator_employee_id' => $empRajin->id,
                'input_by' => $userRajin->id,
                'machine_status' => 'OPS',
            ]);
            ActivityLog::factory()->create([
                'user_id' => $userRajin->id,
                'unit_id' => $this->unit->id,
                'created_at' => Carbon::parse("{$date} 10:00", PresenceRecorder::TIMEZONE)->utc(),
            ]);

            WorkScheduleEntry::query()->create([
                'work_schedule_id' => $nonShiftSchedule->id,
                'employee_id' => $empK3->id,
                'work_date' => $date,
                'attendance_code_id' => $codeD->id,
            ]);
            EmployeePresence::query()->create([
                'employee_id' => $empK3->id,
                'user_id' => $userK3->id,
                'unit_id' => $this->unit->id,
                'work_date' => $date,
                'check_in_at' => Carbon::parse("{$date} 07:58", PresenceRecorder::TIMEZONE)->utc(),
                'check_in_latitude' => -3.9722,
                'check_in_longitude' => 122.5149,
                'check_in_distance_m' => 12,
                'check_out_at' => Carbon::parse("{$date} 17:00", PresenceRecorder::TIMEZONE)->utc(),
                'late_minutes' => 0,
            ]);
            ActivityLog::factory()->create([
                'user_id' => $userK3->id,
                'unit_id' => $this->unit->id,
                'created_at' => Carbon::parse("{$date} 11:00", PresenceRecorder::TIMEZONE)->utc(),
            ]);
        }

        // Kurang: scheduled 4 days, only checked in 1 day late (30 min).
        foreach ([1, 2, 3, 4] as $day) {
            $date = sprintf('2026-12-%02d', $day);
            WorkScheduleEntry::query()->create([
                'work_schedule_id' => $schedule->id,
                'employee_id' => $empKurang->id,
                'work_date' => $date,
                'attendance_code_id' => $shiftP->id,
            ]);
        }
        EmployeePresence::query()->create([
            'employee_id' => $empKurang->id,
            'user_id' => $userKurang->id,
            'unit_id' => $this->unit->id,
            'work_date' => '2026-12-01',
            'check_in_at' => Carbon::parse('2026-12-01 08:30', PresenceRecorder::TIMEZONE)->utc(),
            'check_in_latitude' => -3.9722,
            'check_in_longitude' => 122.5149,
            'check_in_distance_m' => 15,
            'check_out_at' => Carbon::parse('2026-12-01 16:00', PresenceRecorder::TIMEZONE)->utc(),
            'late_minutes' => 30,
        ]);

        $result = app(EmployeeRewardRanking::class)->forUnits(collect([$this->unit]), 12, 2026, $now);
        $byName = collect($result['rows'])->keyBy('name');

        $this->assertCount(3, $result['rows']);
        $this->assertGreaterThan($byName['Andi Kurang']['total_score'], $byName['Budi Rajin']['total_score']);
        $this->assertLessThan($byName['Andi Kurang']['rank'], $byName['Budi Rajin']['rank']);

        // K3 non-operator is not penalized for not filling operator logsheets.
        $this->assertNull($byName['Citra K3']['logsheet_score']);
        $this->assertEqualsWithDelta(100.0, array_sum($byName['Citra K3']['effective_weights']), 0.2);
        $this->assertGreaterThan($byName['Andi Kurang']['total_score'], $byName['Citra K3']['total_score']);

        // Highlights pick the right leaders.
        $this->assertSame('Budi Rajin', $result['highlights']['best_logsheet']['name']);
        $this->assertSame(0, $byName['Budi Rajin']['terlambat']);
        $this->assertSame(1, $byName['Andi Kurang']['terlambat']);

        Carbon::setTestNow();
    }

    public function test_reward_pdf_exports_successfully(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($superAdmin)
            ->get(route('admin.reward.pdf', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($superAdmin)
            ->get(route('admin.reward.pdf', ['unit_id' => 'all', 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
}
