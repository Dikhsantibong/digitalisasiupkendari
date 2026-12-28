<?php

namespace Tests\Feature\Notifications;

use App\Enums\RoleName;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\OperatorMutasi;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Services\Notifications\MutasiHandoverReminders;
use App\Services\Notifications\ReminderSettings;
use App\Services\Operator\PresenceRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ChangesReminderSettings;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Leader Shift: hand over the Lembar Mutasi, from one hour before the Jadwal
 * Shift ends until it is handed over (user, 2026-12-11).
 */
class MutasiHandoverRemindersTest extends TestCase
{
    use ChangesReminderSettings, InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private User $leader;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true]);
        $this->leader = $this->userWithRole(RoleName::Operator, $this->unit);
        $this->employee = Employee::factory()->create(['unit_id' => $this->unit->id, 'user_id' => $this->leader->id, 'position' => 'Operator', 'regu' => 'A', 'is_shift_leader' => true, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_leader_is_reminded_an_hour_before_the_shift_ends_until_handed_over(): void
    {
        $this->schedule('2026-10-05', '08:00', '16:00');

        $this->assertNull($this->pending('2026-10-05 14:50'), 'more than an hour before the end');
        $soon = $this->pending('2026-10-05 15:05');
        $this->assertSame(['pagi', '2026-10-05', false, false], [$soon['shift'], $soon['tanggal'], $soon['late'], $soon['saved']]);
        $this->assertStringContainsString('shift=pagi', $soon['url']);
        $this->assertTrue($this->pending('2026-10-05 16:30')['late']);
        $this->assertNull($this->pending('2026-10-05 18:05'), 'two hours after the end');

        OperatorMutasi::factory()->create(['unit_id' => $this->unit->id, 'tanggal' => '2026-10-05', 'shift' => 'pagi', 'diserahkan_at' => null, 'diterima_at' => null]);
        $this->assertTrue($this->pending('2026-10-05 15:30')['saved']);

        OperatorMutasi::query()->update(['diserahkan_at' => now()]);
        $this->assertNull($this->pending('2026-10-05 15:30'), 'handed over');
    }

    public function test_a_night_shift_is_yesterdays_malam_sheet(): void
    {
        $this->schedule('2026-10-05', '22:00', '08:00');

        $pending = $this->pending('2026-10-06 07:10');
        $this->assertSame(['malam', '2026-10-05'], [$pending['shift'], $pending['tanggal']]);
    }

    /** Every operator on the shift gets it (user, 2026-12-21); a non-leader's text says it stands in for the Leader Shift. */
    public function test_every_operator_on_the_shift_gets_it_and_the_push_goes_once(): void
    {
        $this->schedule('2026-10-05', '08:00', '16:00');
        $member = $this->userWithRole(RoleName::Operator, $this->unit);
        $memberEmployee = Employee::factory()->create(['unit_id' => $this->unit->id, 'user_id' => $member->id, 'position' => 'Operator', 'regu' => 'A', 'is_shift_leader' => false, 'is_active' => true]);
        $this->schedule('2026-10-05', '08:00', '16:00', $memberEmployee);

        $offShift = $this->userWithRole(RoleName::Operator, $this->unit);
        Employee::factory()->create(['unit_id' => $this->unit->id, 'user_id' => $offShift->id, 'position' => 'Operator', 'regu' => 'B', 'is_shift_leader' => false, 'is_active' => true]);

        $memberPending = app(MutasiHandoverReminders::class)->pendingFor($member, $this->at('2026-10-05 15:10'));
        $this->assertSame('pagi', $memberPending['shift']);
        $this->assertStringContainsString('mewakili Leader Shift Regu A', $memberPending['message']);
        $this->assertStringNotContainsString('mewakili', $this->pending('2026-10-05 15:10')['message']);
        $this->assertNull(app(MutasiHandoverReminders::class)->pendingFor($offShift, $this->at('2026-10-05 15:10')), 'not on the shift');

        $reminders = app(MutasiHandoverReminders::class);
        $this->assertSame(2, $reminders->run($this->at('2026-10-05 15:05')));
        $this->assertSame(0, $reminders->run($this->at('2026-10-05 15:35')));
        $this->assertSame(1, $member->fresh()->unreadNotifications()->count());
        $this->assertSame(0, $offShift->fresh()->unreadNotifications()->count());

        Carbon::setTestNow($this->at('2026-10-05 15:10'));
        $this->actingAs($this->leader)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('mutasiAlert.shift', 'pagi'));
        $this->actingAs($member)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('mutasiAlert.shift', 'pagi'));

        // Handed over by anyone: nobody is reminded any more.
        OperatorMutasi::factory()->create(['unit_id' => $this->unit->id, 'tanggal' => '2026-10-05', 'shift' => 'pagi', 'diserahkan_at' => now(), 'diterima_at' => null]);
        $this->assertNull(app(MutasiHandoverReminders::class)->pendingFor($member, $this->at('2026-10-05 15:10')));
        $this->assertNull($this->pending('2026-10-05 15:10'));
    }

    public function test_the_times_and_the_switch_follow_pengaturan_notifikasi(): void
    {
        $this->schedule('2026-10-05', '08:00', '16:00');

        $this->setReminder(ReminderSettings::MUTASI, ['before_end_minutes' => 90, 'hours_after_end' => 4]);
        $this->assertNull($this->pending('2026-10-05 14:25'));
        $this->assertNotNull($this->pending('2026-10-05 14:35'));
        $this->assertNotNull($this->pending('2026-10-05 19:55'));
        $this->assertNull($this->pending('2026-10-05 20:00'));

        $this->setReminder(ReminderSettings::MUTASI, active: false);
        $this->assertNull($this->pending('2026-10-05 15:30'));
        $this->assertSame(0, app(MutasiHandoverReminders::class)->run($this->at('2026-10-05 15:30')));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function pending(string $wita): ?array
    {
        return app(MutasiHandoverReminders::class)->pendingFor($this->leader, $this->at($wita));
    }

    private function at(string $wita): Carbon
    {
        return Carbon::parse($wita, PresenceRecorder::TIMEZONE)->utc();
    }

    private function schedule(string $date, string $start, string $end, ?Employee $employee = null): void
    {
        $code = AttendanceCode::query()->firstOrCreate(
            ['code' => "S{$start}"],
            ['label' => "Shift {$start}", 'jam_mulai' => $start, 'jam_selesai' => $end, 'hitung_hadir' => true],
        );
        $schedule = WorkSchedule::query()->firstOrCreate(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 10, 'group_type' => 'shift']);
        WorkScheduleEntry::factory()->create(['work_schedule_id' => $schedule->id, 'employee_id' => ($employee ?? $this->employee)->id, 'work_date' => $date, 'attendance_code_id' => $code->id]);
    }
}
