<?php

namespace Tests\Feature\Admin;

use App\Enums\BroadcastStatus;
use App\Enums\RoleName;
use App\Models\BroadcastLog;
use App\Models\BroadcastSchedule;
use App\Models\BroadcastTarget;
use App\Models\BroadcastTemplate;
use App\Models\Unit;
use App\Models\User;
use App\Services\Broadcast\BroadcastDispatcher;
use App\Services\Broadcast\BroadcastRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Who starts the sending (user, 2026-12-26: on production nothing was sent, not
 * even with Kirim sekarang): the page itself for Kirim sekarang / Kirim ulang,
 * the scheduler, and open pages while the scheduler does not run.
 */
class BroadcastPengirimanTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->admin = $this->userWithRole(RoleName::SuperAdmin);
        config([
            'wa_broadcast.delay_seconds' => 0,
            'wa_broadcast.driver' => 'fonnte',
            'wa_broadcast.fonnte.token' => 'token-utama',
            'wa_broadcast.fonnte.backup_token' => null,
        ]);
        Http::fake(['api.fonnte.com/send' => Http::response(['status' => true, 'id' => ['1']])]);
        Carbon::setTestNow(Carbon::create(2026, 12, 26, 7, 0, 0, 'Asia/Makassar'));
    }

    public function test_kirim_sekarang_sends_without_the_scheduler(): void
    {
        $schedule = $this->schedule(targets: 2);

        $this->actingAs($this->admin)->post(route('admin.broadcast.schedules.run', $schedule))
            ->assertRedirect(route('admin.broadcast.index', ['tab' => 'riwayat']));

        $this->assertSame([BroadcastStatus::Sent, BroadcastStatus::Sent], BroadcastLog::query()->get()->map(fn (BroadcastLog $log): BroadcastStatus => $log->status)->all());
        Http::assertSentCount(2);

        // Today's own schedule still has its turn.
        $this->assertNull($schedule->fresh()->last_run_on);
    }

    public function test_kirim_sekarang_says_when_there_is_nothing_to_send(): void
    {
        $schedule = $this->schedule(targets: 1);
        $schedule->template->update(['is_active' => false]);

        $this->actingAs($this->admin)->post(route('admin.broadcast.schedules.run', $schedule))->assertRedirect();

        $this->assertSame(0, BroadcastLog::query()->count());
        Http::assertNothingSent();
    }

    public function test_kirim_ulang_sends_without_the_scheduler(): void
    {
        $log = $this->waitingLog(['status' => BroadcastStatus::Manual, 'attempts' => 3, 'error' => 'token invalid']);

        $this->actingAs($this->admin)->post(route('admin.broadcast.logs.retry', $log))->assertRedirect();

        $this->assertSame(BroadcastStatus::Sent, $log->fresh()->status);
    }

    public function test_an_open_page_goes_on_with_waiting_messages(): void
    {
        $log = $this->waitingLog();

        $this->actingAs($this->admin)->get(route('admin.broadcast.index', ['tab' => 'riwayat']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('logs.0.status', 'pending'));

        $this->assertSame(BroadcastStatus::Sent, $log->fresh()->status);

        // At most once a minute: the page asks every few seconds.
        $next = $this->waitingLog();
        $this->actingAs($this->admin)->get(route('admin.broadcast.index'))->assertOk();
        $this->assertSame(BroadcastStatus::Pending, $next->fresh()->status);

        $this->travel(1)->minutes();
        $this->actingAs($this->admin)->get(route('admin.broadcast.index'))->assertOk();
        $this->assertSame(BroadcastStatus::Sent, $next->fresh()->status);
    }

    public function test_the_page_tells_whether_the_scheduler_runs(): void
    {
        config(['reports.pdf_php_binary' => '/opt/alt/php84/usr/bin/php']);
        $page = fn () => $this->actingAs($this->admin)->get(route('admin.broadcast.index'));

        $page()->assertInertia(fn ($inertia) => $inertia
            ->where('scheduler.running', false)
            ->where('scheduler.last_run_at', null)
            ->where('scheduler.cron', '* * * * * /opt/alt/php84/usr/bin/php '.base_path().'/artisan schedule:run >> /dev/null 2>&1'));

        // Sending from the page is not the scheduler.
        $this->artisan('broadcast:kirim', ['--dari-web' => true])->assertSuccessful();
        $page()->assertInertia(fn ($inertia) => $inertia->where('scheduler.running', false));

        $this->artisan('broadcast:kirim')->assertSuccessful();
        $page()->assertInertia(fn ($inertia) => $inertia->where('scheduler.running', true)->where('scheduler.last_run_at', '26/12/2026 07:00'));

        $this->travel(6)->minutes();
        $page()->assertInertia(fn ($inertia) => $inertia->where('scheduler.running', false)->where('scheduler.last_run_at', '26/12/2026 07:00'));
    }

    public function test_open_pages_stand_in_for_a_dead_scheduler(): void
    {
        config(['wa_broadcast.web_fallback' => true]);
        $schedule = $this->schedule(targets: 1);
        $operator = $this->userWithRole(RoleName::Operator, Unit::factory()->create());

        $this->actingAs($operator)->getJson(route('notifications.feed'))->assertOk()->assertJsonStructure(['unread', 'items']);

        $this->assertSame(BroadcastStatus::Sent, BroadcastLog::query()->sole()->status);
        $this->assertSame('2026-12-26', $schedule->fresh()->last_run_on->toDateString());

        // The next minute there is nothing left to send.
        $this->travel(1)->minutes();
        $this->actingAs($operator)->getJson(route('notifications.feed'))->assertOk();
        Http::assertSentCount(1);
    }

    public function test_open_pages_leave_it_to_a_running_scheduler(): void
    {
        config(['wa_broadcast.web_fallback' => true]);
        app(BroadcastRunner::class)->beat();
        $this->schedule(targets: 1);

        $this->actingAs($this->admin)->getJson(route('notifications.feed'))->assertOk();
        $this->assertSame(0, BroadcastLog::query()->count());

        // Switched off (a developer's computer): never, also without a scheduler.
        config(['wa_broadcast.web_fallback' => false]);
        $this->travel(10)->minutes();
        $this->actingAs($this->admin)->getJson(route('notifications.feed'))->assertOk();
        $this->assertSame(0, BroadcastLog::query()->count());
    }

    public function test_the_started_process_sends_everything_that_waits(): void
    {
        $logs = [$this->waitingLog(), $this->waitingLog(), $this->waitingLog()];
        $schedule = $this->schedule(targets: 1);

        $this->artisan('broadcast:kirim', ['--dari-web' => true, '--tanpa-jadwal' => true])->assertSuccessful();

        foreach ($logs as $log) {
            $this->assertSame(BroadcastStatus::Sent, $log->fresh()->status);
        }
        $this->assertNull($schedule->fresh()->last_run_on);
    }

    public function test_two_runs_never_send_at_the_same_time(): void
    {
        $log = $this->waitingLog();
        $busy = Cache::lock('broadcast:pengiriman', 60);
        $busy->get();

        $this->assertNull(app(BroadcastRunner::class)->run());
        $this->assertSame(BroadcastStatus::Pending, $log->fresh()->status);

        $busy->release();
        $this->assertSame(['queued' => 0, 'sent' => 1, 'retry' => 0, 'manual' => 0], app(BroadcastRunner::class)->run());
        $this->assertSame(BroadcastStatus::Sent, $log->fresh()->status);
    }

    public function test_messages_left_for_hours_are_not_sent_by_themselves(): void
    {
        $old = $this->waitingLog();
        $this->travel(4)->hours();
        $new = $this->waitingLog();

        $result = app(BroadcastDispatcher::class)->process(Carbon::now('Asia/Makassar'));

        $this->assertSame(['sent' => 1, 'retry' => 0, 'manual' => 1], $result);
        $this->assertSame(BroadcastStatus::Manual, $old->fresh()->status);
        $this->assertStringContainsString('Tidak terkirim dalam 3 jam', $old->fresh()->error);
        $this->assertSame(BroadcastStatus::Sent, $new->fresh()->status);
        $this->assertCount(1, $this->admin->fresh()->notifications);

        // The admin still decides to send it.
        $this->actingAs($this->admin)->post(route('admin.broadcast.logs.retry', $old))->assertRedirect();
        $this->assertSame(BroadcastStatus::Sent, $old->fresh()->status);
    }

    private function schedule(int $targets): BroadcastSchedule
    {
        $schedule = BroadcastSchedule::factory()->create([
            'broadcast_template_id' => BroadcastTemplate::factory()->create(['body' => 'Laporan {tanggal}'])->id,
            'send_time' => '06:30',
        ]);
        $schedule->targets()->sync(BroadcastTarget::factory()->count($targets)->create()->modelKeys());

        return $schedule;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function waitingLog(array $attributes = []): BroadcastLog
    {
        return BroadcastLog::query()->create([
            'dedupe_key' => 'uji|'.fake()->unique()->uuid(),
            'target_name' => 'WAG Uji',
            'destination' => '120363000@g.us',
            'message' => 'Pesan uji',
            'data_date' => '2026-12-26',
            'status' => BroadcastStatus::Pending,
            'attempts' => 0,
            ...$attributes,
        ]);
    }
}
