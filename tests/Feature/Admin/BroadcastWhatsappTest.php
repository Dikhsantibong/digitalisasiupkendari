<?php

namespace Tests\Feature\Admin;

use App\Enums\BroadcastStatus;
use App\Enums\RoleName;
use App\Models\BroadcastLog;
use App\Models\BroadcastSchedule;
use App\Models\BroadcastTarget;
use App\Models\BroadcastTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\Unit;
use App\Models\User;
use App\Services\Broadcast\BroadcastContext;
use App\Services\Broadcast\BroadcastDispatcher;
use App\Services\Broadcast\MessageComposer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Broadcast WhatsApp otomatis (user, 2026-12-21): daily schedules compose one
 * message per group; Fonnte sends it from the main number, the backup number
 * takes over when the main one is blocked, and the admin gets it to paste by
 * hand when nothing can send it.
 */
class BroadcastWhatsappTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->admin = $this->userWithRole(RoleName::SuperAdmin);
        config(['wa_broadcast.delay_seconds' => 0, 'wa_broadcast.driver' => 'log']);
        Carbon::setTestNow(Carbon::create(2026, 12, 21, 7, 0, 0, 'Asia/Makassar'));
    }

    public function test_only_broadcast_managers_open_the_page(): void
    {
        $unit = Unit::factory()->create();

        $this->actingAs($this->admin)->get(route('admin.broadcast.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/broadcast/index')
                ->where('gateway.driver', 'log')
                ->where('blocks.0.key', 'status_mesin'));

        $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $unit))->get(route('admin.broadcast.index'))->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))->post(route('admin.broadcast.templates.store'), ['name' => 'x', 'body' => 'y'])->assertForbidden();
    }

    public function test_template_values_and_data_blocks_are_filled(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Wua-Wua']);
        $mak = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'MAK #1', 'is_active' => true]);
        Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'MAK #2', 'is_active' => true]);
        OperatorLogsheet::factory()->create(['unit_id' => $unit->id, 'engine_id' => $mak->id, 'log_date' => '2026-12-20', 'machine_status' => 'OPS']);

        $text = app(MessageComposer::class)->compose(
            "*LAPORAN {unit}*\n{tanggal} / {tanggal_panjang}\n\n[[blok:status_mesin]]\n[[blok:tidak_ada]]",
            new BroadcastContext(Carbon::create(2026, 12, 20), $unit),
        );

        $this->assertStringContainsString('*LAPORAN PLTD Wua-Wua*', $text);
        $this->assertStringContainsString('20/12/2026 / Minggu, 20 Desember 2026', $text);
        $this->assertStringContainsString('• MAK #1: OPS', $text);
        $this->assertStringContainsString('• MAK #2: belum ada logsheet', $text);
        $this->assertStringContainsString('[blok tidak_ada tidak dikenal]', $text);
    }

    public function test_a_due_schedule_sends_once_per_group_per_day(): void
    {
        [$schedule, $targets] = $this->schedule(2);

        $this->artisan('broadcast:kirim')->assertSuccessful();
        $this->artisan('broadcast:kirim')->assertSuccessful();

        $logs = BroadcastLog::query()->get();
        $this->assertCount(2, $logs);
        $this->assertTrue($logs->every(fn (BroadcastLog $log): bool => $log->status === BroadcastStatus::Sent && $log->sent_via === 'log'));
        $this->assertSame('2026-12-20', $logs->first()->data_date->toDateString());
        $this->assertSame('2026-12-21', $schedule->fresh()->last_run_on->toDateString());

        // Not before its time, and not on a day it is not set for.
        BroadcastLog::query()->delete();
        $schedule->update(['last_run_on' => null, 'send_time' => '08:00']);
        $this->artisan('broadcast:kirim');
        $this->assertSame(0, BroadcastLog::query()->count());
        $schedule->update(['send_time' => '06:00', 'days' => [2, 3]]);
        $this->artisan('broadcast:kirim');
        $this->assertSame(0, BroadcastLog::query()->count());
    }

    public function test_fonnte_sends_from_the_main_number(): void
    {
        $this->useFonnte(backup: true);
        Http::fake(['api.fonnte.com/send' => Http::response(['status' => true, 'detail' => 'success! message in queue', 'id' => ['80367170']])]);
        [, $targets] = $this->schedule(1);

        $this->artisan('broadcast:kirim');

        $log = BroadcastLog::query()->sole();
        $this->assertSame(BroadcastStatus::Sent, $log->status);
        $this->assertSame('utama', $log->sent_via);
        $this->assertSame('80367170', $log->provider_message_id);
        Http::assertSent(fn (HttpRequest $request): bool => $request->hasHeader('Authorization', 'token-utama')
            && $request['target'] === $targets[0]->destination
            && $request['connectOnly'] === 'true');
    }

    public function test_the_backup_number_takes_over_when_the_main_one_is_blocked(): void
    {
        $this->useFonnte(backup: true);
        Http::fake(function (HttpRequest $request) {
            return $request->hasHeader('Authorization', 'token-utama')
                ? Http::response(['status' => false, 'reason' => 'device disconnected'])
                : Http::response(['status' => true, 'id' => ['55']]);
        });
        $this->schedule(1);

        $this->artisan('broadcast:kirim');

        $log = BroadcastLog::query()->sole();
        $this->assertSame(BroadcastStatus::Sent, $log->status);
        $this->assertSame('cadangan', $log->sent_via);
        $this->assertStringContainsString('[utama] device disconnected', $log->error);
    }

    public function test_when_no_number_can_send_the_admin_gets_it_to_send_by_hand(): void
    {
        $this->useFonnte(backup: true);
        $numberBack = false;
        Http::fake(function () use (&$numberBack) {
            return $numberBack
                ? Http::response(['status' => true, 'id' => ['9']])
                : Http::response(['status' => false, 'reason' => 'token invalid']);
        });
        $this->schedule(2);

        $this->artisan('broadcast:kirim');

        $logs = BroadcastLog::query()->get();
        $this->assertTrue($logs->every(fn (BroadcastLog $log): bool => $log->status === BroadcastStatus::Manual));
        $this->assertNotEmpty($logs->first()->message);

        // One notification for the run, linking to Riwayat.
        $notifications = $this->admin->fresh()->notifications;
        $this->assertCount(1, $notifications);
        $this->assertStringContainsString('perlu dikirim manual (2 pesan)', $notifications->first()->data['title']);
        $this->assertStringContainsString('terputus / diblokir', $notifications->first()->data['body']);
        $this->assertStringContainsString('tab=riwayat', $notifications->first()->data['url']);

        // Pasted by hand, or sent again once the number is back.
        $this->actingAs($this->admin)->post(route('admin.broadcast.logs.manual-done', $logs[0]))->assertRedirect();
        $this->assertSame(BroadcastStatus::ManualDone, $logs[0]->fresh()->status);

        $numberBack = true;
        $this->actingAs($this->admin)->post(route('admin.broadcast.logs.retry', $logs[1]))->assertRedirect();
        $this->artisan('broadcast:kirim', ['--tanpa-jadwal' => true]);
        $this->assertSame(BroadcastStatus::Sent, $logs[1]->fresh()->status);
    }

    public function test_a_temporary_failure_is_retried_then_handed_over(): void
    {
        $this->useFonnte(backup: false);
        Http::fake(['api.fonnte.com/send' => Http::response('down', 502)]);
        $this->schedule(1);
        $dispatcher = app(BroadcastDispatcher::class);

        $this->artisan('broadcast:kirim');
        $log = BroadcastLog::query()->sole();
        $this->assertSame(BroadcastStatus::Retry, $log->status);
        $this->assertSame(1, $log->attempts);
        $this->assertSame('2026-12-21 07:05', $log->next_attempt_at->timezone('Asia/Makassar')->format('Y-m-d H:i'));

        // Not before its time.
        $dispatcher->process(Carbon::now('Asia/Makassar')->addMinutes(2));
        $this->assertSame(1, $log->fresh()->attempts);

        $dispatcher->process(Carbon::now('Asia/Makassar')->addMinutes(5));
        $this->assertSame(BroadcastStatus::Retry, $log->fresh()->status);
        $dispatcher->process(Carbon::now('Asia/Makassar')->addMinutes(30));
        $this->assertSame(BroadcastStatus::Manual, $log->fresh()->status);
        $this->assertSame(3, $log->fresh()->attempts);
    }

    public function test_an_invalid_group_is_handed_over_without_retrying(): void
    {
        $this->useFonnte(backup: true);
        Http::fake(['api.fonnte.com/send' => Http::response(['status' => false, 'reason' => 'target invalid'])]);
        $this->schedule(1);

        $this->artisan('broadcast:kirim');

        $this->assertSame(BroadcastStatus::Manual, BroadcastLog::query()->sole()->status);
        Http::assertSentCount(1);
    }

    public function test_admin_manages_templates_targets_and_schedules(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia']);

        $this->actingAs($this->admin)->post(route('admin.broadcast.templates.store'), ['name' => 'Harian', 'body' => 'Halo {unit}', 'is_active' => true])->assertRedirect();
        $template = BroadcastTemplate::query()->where('name', 'Harian')->sole();

        $this->actingAs($this->admin)->post(route('admin.broadcast.targets.store'), ['name' => 'WAG', 'type' => 'group', 'destination' => '6281234567890', 'unit_id' => $unit->id])
            ->assertSessionHasErrors('destination');
        $this->actingAs($this->admin)->post(route('admin.broadcast.targets.store'), ['name' => 'WAG Poasia', 'type' => 'group', 'destination' => '120363042@g.us', 'unit_id' => $unit->id, 'is_active' => true])
            ->assertRedirect();
        $target = BroadcastTarget::query()->sole();

        $this->actingAs($this->admin)->post(route('admin.broadcast.schedules.store'), [
            'name' => 'Pagi', 'broadcast_template_id' => $template->id, 'send_time' => '07:30', 'days' => [1, 2, 3, 4, 5, 6, 7],
            'data_day' => 'kemarin', 'target_ids' => [$target->id], 'is_active' => true,
        ])->assertRedirect();
        $schedule = BroadcastSchedule::query()->sole();
        $this->assertNull($schedule->days);
        $this->assertSame(['harian', null, false, null], [$schedule->frequency, $schedule->until_hour, $schedule->per_unit, $schedule->unit_ids]);
        $this->assertSame([$target->id], $schedule->targets()->pluck('broadcast_targets.id')->all());

        $this->actingAs($this->admin)->postJson(route('admin.broadcast.preview'), ['body' => 'Halo {unit} {tanggal}', 'unit_id' => $unit->id])
            ->assertOk()->assertJsonPath('message', 'Halo PLTD Poasia 20/12/2026');

        // Kirim sekarang: composed now (its own key), sent by the next run.
        $this->actingAs($this->admin)->post(route('admin.broadcast.schedules.run', $schedule))->assertRedirect(route('admin.broadcast.index', ['tab' => 'riwayat']));
        $this->assertSame('Halo PLTD Poasia', BroadcastLog::query()->sole()->message);
        $this->assertSame($this->admin->id, BroadcastLog::query()->sole()->triggered_by);

        $this->actingAs($this->admin)->delete(route('admin.broadcast.templates.destroy', $template))->assertRedirect();
        $this->assertSame(0, BroadcastSchedule::query()->count());
        $this->assertSame(1, BroadcastLog::query()->count());
    }

    public function test_group_list_needs_the_fonnte_driver(): void
    {
        $this->actingAs($this->admin)->getJson(route('admin.broadcast.groups'))->assertStatus(422);

        $this->useFonnte(backup: false);
        Http::fake([
            'api.fonnte.com/fetch-group' => Http::response(['status' => true]),
            'api.fonnte.com/get-whatsapp-group' => Http::response(['status' => true, 'data' => [['id' => '120363042@g.us', 'name' => 'WAG Operasi']]]),
        ]);

        // Reading the list never asks WhatsApp again: that gets a number banned.
        $this->actingAs($this->admin)->getJson(route('admin.broadcast.groups'))
            ->assertOk()->assertJsonPath('groups.0.id', '120363042@g.us');
        Http::assertNotSent(fn (HttpRequest $request): bool => str_contains($request->url(), 'fetch-group'));

        // Perbarui does, once per ten minutes.
        $this->actingAs($this->admin)->getJson(route('admin.broadcast.groups', ['perbarui' => 1]))->assertOk();
        $this->actingAs($this->admin)->getJson(route('admin.broadcast.groups', ['perbarui' => 1]))->assertStatus(422);
        $this->assertCount(1, Http::recorded(fn (HttpRequest $request): bool => str_contains($request->url(), 'fetch-group')));
    }

    public function test_a_number_without_a_group_list_fetches_it_once(): void
    {
        $this->useFonnte(backup: false);
        Http::fake([
            'api.fonnte.com/fetch-group' => Http::response(['status' => true]),
            'api.fonnte.com/get-whatsapp-group' => Http::sequence()
                ->push(['status' => false, 'detail' => 'you have no whatsapp group yet'])
                ->push(['status' => true, 'data' => [['id' => '120363042@g.us', 'name' => 'WAG Operasi']]]),
        ]);

        $this->actingAs($this->admin)->getJson(route('admin.broadcast.groups'))
            ->assertOk()->assertJsonPath('groups.0.name', 'WAG Operasi');
        $this->assertCount(1, Http::recorded(fn (HttpRequest $request): bool => str_contains($request->url(), 'fetch-group')));
    }

    private function useFonnte(bool $backup): void
    {
        config([
            'wa_broadcast.driver' => 'fonnte',
            'wa_broadcast.fonnte.token' => 'token-utama',
            'wa_broadcast.fonnte.backup_token' => $backup ? 'token-cadangan' : null,
        ]);
    }

    /**
     * @return array{0: BroadcastSchedule, 1: list<BroadcastTarget>}
     */
    private function schedule(int $targets): array
    {
        $schedule = BroadcastSchedule::factory()->create([
            'broadcast_template_id' => BroadcastTemplate::factory()->create(['body' => 'Laporan {tanggal} {unit}'])->id,
            'send_time' => '06:30',
        ]);
        $list = BroadcastTarget::factory()->count($targets)->create()->all();
        $schedule->targets()->sync(array_map(fn (BroadcastTarget $t): int => $t->id, $list));

        return [$schedule, $list];
    }
}
