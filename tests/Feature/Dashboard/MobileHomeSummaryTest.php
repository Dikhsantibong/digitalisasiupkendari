<?php

namespace Tests\Feature\Dashboard;

use App\Enums\ActivityEvent;
use App\Enums\RoleName;
use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\OperasiFlmJadwal;
use App\Models\OperasiFlmMonitoring;
use App\Models\Unit;
use App\Models\User;
use App\Services\Dashboard\MobileHomeSummary;
use App\Services\Notifications\ScheduleTaskTracker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class MobileHomeSummaryTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_dashboard_sends_the_beranda_summary_only_when_asked(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->missing('beranda')
                ->reloadOnly('beranda', fn (Assert $reload) => $reload
                    ->has('beranda.missed')
                    ->has('beranda.activity.days', MobileHomeSummary::DAYS)
                    ->where('beranda.attendance', null)));
    }

    public function test_activity_counts_the_accounts_own_inputs_per_local_day_without_sign_ins(): void
    {
        // 10:00 WITA on 22 Dec.
        Carbon::setTestNow('2026-12-22 02:00:00');
        $user = User::factory()->create();

        // 23:30 WITA on 21 Dec is still 21 Dec locally (15:30 UTC).
        ActivityLog::factory()->for($user)->event(ActivityEvent::Updated)->create(['created_at' => '2026-12-21 15:30:00']);
        // 00:30 WITA on 22 Dec (16:30 UTC on 21 Dec) counts for 22 Dec.
        ActivityLog::factory()->for($user)->event(ActivityEvent::Created)->count(2)->create(['created_at' => '2026-12-21 16:30:00']);
        ActivityLog::factory()->for($user)->event(ActivityEvent::LoggedIn)->create(['created_at' => '2026-12-22 01:00:00']);
        // Before the 7-day window and another account's: not counted.
        ActivityLog::factory()->for($user)->event(ActivityEvent::Updated)->create(['created_at' => '2026-12-15 10:00:00']);
        ActivityLog::factory()->event(ActivityEvent::Updated)->create(['created_at' => '2026-12-22 01:00:00']);

        $summary = app(MobileHomeSummary::class)->build($user, now());

        $this->assertSame(3, $summary['activity']['total']);
        $this->assertSame('2026-12-16', $summary['activity']['days'][0]['date']);
        $this->assertSame(['date' => '2026-12-21', 'count' => 1], $summary['activity']['days'][5]);
        $this->assertSame(['date' => '2026-12-22', 'count' => 2], $summary['activity']['days'][6]);
    }

    public function test_attendance_counts_days_present_and_late_this_month(): void
    {
        Carbon::setTestNow('2026-12-22 02:00:00');
        $user = User::factory()->create();
        $unit = Unit::factory()->create();
        $employee = Employee::factory()->forUnit($unit)->create(['user_id' => $user->id]);

        foreach (['2026-12-01' => 0, '2026-12-02' => 12, '2026-12-22' => 0] as $date => $late) {
            EmployeePresence::factory()->create([
                'unit_id' => $unit->id,
                'employee_id' => $employee->id,
                'work_date' => $date,
                'late_minutes' => $late,
            ]);
        }
        // Last month: not counted.
        EmployeePresence::factory()->create(['unit_id' => $unit->id, 'employee_id' => $employee->id, 'work_date' => '2026-11-30']);

        $attendance = app(MobileHomeSummary::class)->build($user, now())['attendance'];

        $this->assertSame(['month' => 'Desember 2026', 'present' => 3, 'late' => 1], $attendance);
    }

    public function test_missed_tasks_are_empty_for_an_account_without_an_employee_record(): void
    {
        $user = User::factory()->create();

        $this->assertSame([], app(ScheduleTaskTracker::class)->missedForUser($user, now()));
        $this->assertSame(['count' => 0, 'items' => []], app(MobileHomeSummary::class)->build($user, now())['missed']);
    }

    /**
     * User (2026-12-22): "Isi" on a missed FLM task opens the Monitoring FLM of
     * that month already on the missed day (?tanggal=), not just the month.
     */
    public function test_a_missed_flm_task_links_to_the_input_on_that_day(): void
    {
        $this->seedAccessControl();
        Carbon::setTestNow(Carbon::parse('2026-12-22 02:00:00'));
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::Operator, $unit);
        Employee::factory()->forUnit($unit)->create(['user_id' => $user->id, 'name' => 'Aswadi', 'position' => 'Operator', 'regu' => 'B', 'is_active' => true]);
        OperasiFlmJadwal::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 12, 'section' => 'rutin', 'shift' => '',
            'label' => '08:00 sd 15:00', 'row_type' => 'shift', 'days' => ['21' => 'B'], 'target' => 0, 'sort_order' => 1,
        ]);

        $missed = app(MobileHomeSummary::class)->build($user, now())['missed'];

        $this->assertSame(1, $missed['count']);
        $this->assertSame('2026-12-21', $missed['items'][0]['date']);
        $this->assertStringStartsWith('/operasi/input/monitoring-flm?', (string) $missed['items'][0]['url']);
        $this->assertStringContainsString('tanggal=2026-12-21', (string) $missed['items'][0]['url']);
        $this->assertStringContainsString('month=12', (string) $missed['items'][0]['url']);

        // Once that day's finding is saved the task is no longer missed.
        OperasiFlmMonitoring::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 12, 'no_urut' => 1, 'mesin' => 'Mesin #1',
            'tanggal' => '2026-12-21', 'masalah' => 'Rembesan oli', 'kondisi_awal' => ['bersihkan'], 'status' => 'open',
            'reported_by' => $user->id, 'reporter_shift' => 'Pagi · Regu B', 'input_by' => $user->id,
        ]);
        $this->assertSame(0, app(MobileHomeSummary::class)->build($user, now())['missed']['count']);
    }
}
