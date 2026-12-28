<?php

namespace Tests\Feature\Notifications;

use App\Enums\RoleName;
use App\Models\K3KegiatanRutin;
use App\Models\K3PatrolCheckJadwal;
use App\Models\Unit;
use App\Services\Notifications\CoordinatorScheduleReminders;
use App\Services\Notifications\ReminderSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ChangesReminderSettings;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class CoordinatorScheduleRemindersTest extends TestCase
{
    use ChangesReminderSettings, InteractsWithAccessControl, RefreshDatabase;

    public function test_koordinator_receives_live_alert_for_missing_monthly_schedules_and_clears_when_filled(): void
    {
        $this->seedAccessControl();
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 9, 0, 0, 'Asia/Makassar'));

        $unit = Unit::factory()->create(['name' => 'PLTD Kolaka']);
        $coordK3 = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        // Sebelum ada jadwal K3 bulan Des 2026: koordinator mendapat 2 jadwal kosong.
        $this->actingAs($coordK3)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('coordinatorScheduleAlert.period_key', '2026-12')
                ->where('coordinatorScheduleAlert.total_missing', 2)
                ->has('coordinatorScheduleAlert.groups', 1)
                ->where('coordinatorScheduleAlert.groups.0.module', 'k3')
                ->where('coordinatorScheduleAlert.groups.0.missing_count', 2));

        // Setelah kedua jadwal bulanan K3 diisi, banner pengingat hilang otomatis.
        K3KegiatanRutin::create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'grup' => 'harian',
            'no_urut' => 1,
            'kegiatan' => 'Safety Briefing',
            'target' => 30,
            'jadwal' => [15],
            'sort_order' => 1,
        ]);
        K3PatrolCheckJadwal::create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'no_urut' => 1,
            'uraian' => 'Patrol Check K3L',
            'rencana' => [15],
            'realisasi' => [],
            'bobot_sla' => '1',
            'sort_order' => 1,
        ]);

        $this->actingAs($coordK3)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('coordinatorScheduleAlert', null));
    }

    public function test_the_hours_and_the_switch_follow_pengaturan_notifikasi(): void
    {
        $this->seedAccessControl();
        $coordK3 = $this->userWithRole(RoleName::KoordinatorK3, Unit::factory()->create());
        $at = fn (string $time): Carbon => Carbon::parse("2026-12-15 {$time}", 'Asia/Makassar');
        Carbon::setTestNow($at('19:00'));

        $this->assertSame(0, app(CoordinatorScheduleReminders::class)->run($at('19:00')));
        $this->setReminder(ReminderSettings::GENERAL, ['digest_time' => '10:00', 'digest_until' => '20:00']);
        $this->assertSame(0, app(CoordinatorScheduleReminders::class)->run($at('09:30')));
        $this->assertSame(1, app(CoordinatorScheduleReminders::class)->run($at('19:00')));

        $this->assertNotNull(app(CoordinatorScheduleReminders::class)->pendingFor($coordK3, $at('19:00')));
        $this->setReminder(ReminderSettings::COORDINATOR, active: false);
        $this->assertNull(app(CoordinatorScheduleReminders::class)->pendingFor($coordK3, $at('19:00')));
        $this->assertSame(0, app(CoordinatorScheduleReminders::class)->run($at('11:00')->addDay()));
    }

    public function test_non_koordinator_roles_do_not_receive_coordinator_schedule_alert(): void
    {
        $this->seedAccessControl();
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 9, 0, 0, 'Asia/Makassar'));

        $unit = Unit::factory()->create(['name' => 'PLTD Poasia']);

        foreach ([RoleName::SuperAdmin, RoleName::TeamLeaderOperasi, RoleName::Operator, RoleName::Harmes] as $role) {
            $scope = $role === RoleName::SuperAdmin ? null : $unit;
            $this->actingAs($this->userWithRole($role, $scope))
                ->get(route('dashboard'))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('coordinatorScheduleAlert', null));
        }
    }

    public function test_send_reminders_command_sends_daily_notification_to_koordinator_with_missing_schedules(): void
    {
        $this->seedAccessControl();
        $now = Carbon::create(2026, 12, 15, 8, 0, 0, 'Asia/Makassar');
        Carbon::setTestNow($now);

        $unit = Unit::factory()->create(['name' => 'PLTD Wua-Wua']);
        $coordK3 = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        $service = app(CoordinatorScheduleReminders::class);

        $firstRun = $service->run($now);
        $this->assertSame(1, $firstRun);
        $this->assertSame(1, $coordK3->notifications()->count());

        $data = $coordK3->notifications()->first()->data;
        $this->assertSame('k3', $data['module']);
        $this->assertStringContainsString('PLTD Wua-Wua', $data['title']);
        $this->assertStringContainsString('Patrol Check', $data['body']);
        $this->assertNotEmpty($data['url']);

        // Jalankan ulang di hari yang sama: terdeduplikasi, tidak mengirim ganda.
        $secondRun = $service->run($now);
        $this->assertSame(0, $secondRun);
        $this->assertSame(1, $coordK3->notifications()->count());
    }
}
