<?php

namespace Tests\Feature\Notifications;

use App\Enums\RoleName;
use App\Models\ActivityLog;
use App\Models\AttendanceCode;
use App\Models\CustomNotification;
use App\Models\Employee;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Services\Notifications\CustomNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * "Notifikasi buatan sendiri" on Pengaturan Notifikasi (user, 2026-12-29): the
 * Super Admin writes it, chooses who gets it, where it appears and when.
 */
class CustomNotificationsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Unit $other;

    private User $admin;

    private User $operator;

    private User $koordinator;

    private User $elsewhere;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->withoutDefer();
        $this->at('2026-10-05 07:00');
        $this->unit = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Uji']);
        $this->other = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Lain']);
        $this->admin = $this->userWithRole(RoleName::SuperAdmin);
        $this->operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $this->koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);
        $this->elsewhere = $this->userWithRole(RoleName::Operator, $this->other);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_goes_out_once_at_its_time_with_the_codes_filled_in(): void
    {
        Employee::factory()->create(['unit_id' => $this->unit->id, 'user_id' => $this->operator->id, 'position' => 'Operator Lokal', 'is_active' => true]);
        $this->notification(['title' => 'Selamat pagi {nama}', 'body' => '{hari}, {tanggal} pukul {jam}: apel di {unit}.', 'url' => '/dashboard', 'audience' => ['user_ids' => [$this->operator->id]]]);

        $this->assertSame(0, $this->sendDue('2026-10-05 07:55'));
        $this->assertSame(1, $this->sendDue('2026-10-05 08:00'));
        $this->assertSame(0, $this->sendDue('2026-10-05 08:05'));
        $this->assertSame(0, $this->sendDue('2026-10-05 23:55'));
        $this->assertSame(1, $this->sendDue('2026-10-06 08:05'));

        $data = $this->operator->notifications()->get()->firstWhere('data.body', 'Senin, 5 Oktober 2026 pukul 08:00: apel di PLTD Uji.')->data;
        $this->assertSame(["Selamat pagi {$this->operator->name}", '/dashboard', 'pengumuman'], [$data['title'], $data['url'], $data['category']]);
        $this->assertSame(2, $this->operator->notifications()->count());
        $this->assertSame(1, CustomNotification::query()->sole()->last_sent_count);
    }

    /** @return array<string, array{array<string, mixed>, list<string>}> */
    public static function schedules(): array
    {
        // 5 October 2026 is a Monday.
        return [
            'once' => [['frequency' => 'sekali', 'starts_on' => '2026-10-07'], ['2026-10-07 08:00']],
            'several hours a day' => [['times' => ['16:00', '08:00'], 'ends_on' => '2026-10-06'], ['2026-10-05 08:00', '2026-10-05 16:00', '2026-10-06 08:00', '2026-10-06 16:00']],
            'on some days of the week' => [['frequency' => 'mingguan', 'days' => [1, 5], 'ends_on' => '2026-10-15'], ['2026-10-05 08:00', '2026-10-09 08:00', '2026-10-12 08:00']],
            'on some dates of the month' => [['frequency' => 'bulanan', 'dates' => [6, 31]], ['2026-10-06 08:00', '2026-10-31 08:00', '2026-11-06 08:00', '2026-12-06 08:00']],
            'on the last date of the month' => [['frequency' => 'bulanan', 'dates' => [0]], ['2026-10-31 08:00', '2026-11-30 08:00']],
            'from a later date' => [['starts_on' => '2026-12-08'], ['2026-12-08 08:00', '2026-12-09 08:00', '2026-12-10 08:00']],
            'only by hand' => [['frequency' => 'manual', 'times' => null], []],
        ];
    }

    /**
     * @param  array<string, mixed>  $schedule
     * @param  list<string>  $expected  the moments it goes out until 10 December
     */
    #[DataProvider('schedules')]
    public function test_every_kind_of_schedule_goes_out_when_planned(array $schedule, array $expected): void
    {
        $notification = $this->notification($schedule);
        $planned = $sent = [];

        for ($next = $notification->nextSlot(now()); $next !== null && $next->format('Y-m-d') <= '2026-12-10'; $next = $notification->nextSlot($next)) {
            $planned[] = $next->format('Y-m-d H:i');
        }

        for ($now = $this->wita('2026-10-05 07:30'); $now->format('Y-m-d') <= '2026-12-10'; $now = $now->copy()->addMinutes(30)) {
            $slot = $notification->latestSlot($now, 1)?->format('Y-m-d H:i');
            $sent = $slot === null || in_array($slot, $sent, true) ? $sent : [...$sent, $slot];
        }

        $this->assertSame($expected, $planned);
        $this->assertSame($expected, $sent);
    }

    public function test_what_was_missed_for_hours_is_not_sent_any_more_and_nothing_before_it_was_made(): void
    {
        $this->notification();
        $this->assertSame(0, $this->sendDue('2026-10-05 14:30'), 'The server was down since the morning.');
        $this->assertGreaterThan(0, $this->sendDue('2026-10-06 11:00'), 'Three hours late still goes out.');

        CustomNotification::query()->delete();
        $this->at('2026-10-06 11:00');
        $this->notification();
        $this->assertSame(0, $this->sendDue('2026-10-06 11:05'));
    }

    public function test_the_recipients_are_chosen_by_role_unit_and_name(): void
    {
        $locked = $this->userWithRole(RoleName::Operator, $this->unit);
        $locked->update(['is_active' => false]);
        $operatorRole = RoleName::Operator->value;

        foreach ([
            [['all' => true], [$this->admin, $this->operator, $this->koordinator, $this->elsewhere]],
            [['roles' => [$operatorRole]], [$this->operator, $this->elsewhere]],
            [['unit_ids' => [$this->unit->id]], [$this->operator, $this->koordinator]],
            [['roles' => [$operatorRole], 'unit_ids' => [$this->unit->id]], [$this->operator]],
            [['roles' => [$operatorRole], 'user_ids' => [$this->koordinator->id]], [$this->operator, $this->elsewhere, $this->koordinator]],
            [['all' => true, 'except_ids' => [$this->admin->id, $this->operator->id]], [$this->koordinator, $this->elsewhere]],
            [['all' => true, 'on_duty' => true, 'user_ids' => [$this->admin->id]], [$this->admin]],
        ] as [$audience, $expected]) {
            $response = $this->actingAs($this->admin)->postJson(route('admin.custom-notifications.recipients'), ['audience' => $audience])->assertOk();

            $this->assertEqualsCanonicalizing(array_column($expected, 'id'), $response->json('people.*.id'), json_encode($audience));
            $this->assertSame(count($expected), $response->json('count'));
        }
    }

    public function test_only_who_works_that_day_when_asked_so(): void
    {
        $employee = Employee::factory()->create(['unit_id' => $this->unit->id, 'user_id' => $this->operator->id, 'is_active' => true]);
        $pagi = AttendanceCode::factory()->create(['code' => 'P', 'jam_mulai' => '08:00', 'jam_selesai' => '16:00', 'hitung_hadir' => true]);
        $schedule = WorkSchedule::query()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 10, 'group_type' => 'shift']);
        WorkScheduleEntry::factory()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'work_date' => '2026-10-05', 'attendance_code_id' => $pagi->id]);
        $this->notification(['audience' => ['roles' => [RoleName::Operator->value], 'on_duty' => true]]);

        $this->assertSame(1, $this->sendDue('2026-10-05 08:00'));
        $this->assertSame(0, $this->sendDue('2026-10-06 08:00'), 'Off on Tuesday.');
        $this->assertSame([1, 0], [$this->operator->notifications()->count(), $this->elsewhere->notifications()->count()]);
    }

    public function test_the_panel_stays_up_for_its_hours_for_its_recipients(): void
    {
        $notification = $this->notification([
            'title' => 'Apel {hari}', 'show_panel' => true, 'send_bell' => false, 'send_push' => false, 'panel_hours' => 4, 'panel_closable' => false,
            'tone' => 'penting', 'audience' => ['roles' => [RoleName::Operator->value]],
        ]);
        $panels = fn (User $user, string $at): array => app(CustomNotifications::class)->panelsFor($user, $this->wita($at));

        $this->assertSame([], $panels($this->operator, '2026-10-05 07:59'));
        $this->assertSame([[
            'id' => $notification->id, 'key' => "{$notification->id}:{$this->wita('2026-10-05 08:00')->getTimestamp()}:{$this->operator->id}",
            'title' => 'Apel Senin', 'message' => $notification->body, 'url' => null, 'tone' => 'penting', 'closable' => false,
        ]], $panels($this->operator, '2026-10-05 08:00'));
        $this->assertCount(1, $panels($this->operator, '2026-10-05 11:59'));
        $this->assertSame([], $panels($this->operator, '2026-10-05 12:00'));
        $this->assertSame([], $panels($this->koordinator, '2026-10-05 08:30'));

        // No bell, but the list says it went out.
        $this->assertSame(0, $this->sendDue('2026-10-05 08:00'));
        $this->assertSame([2, 0], [$notification->fresh()->last_sent_count, $this->operator->notifications()->count()]);

        $this->at('2026-10-05 09:00');
        $this->actingAs($this->operator)->get(route('dashboard'))->assertOk()
            ->assertInertia(fn ($page) => $page->has('customNotifications', 1)->where('customNotifications.0.title', 'Apel Senin'));

        $notification->update(['is_active' => false]);
        $this->assertSame([], $panels($this->operator, '2026-10-05 09:00'));
    }

    public function test_the_super_admin_makes_changes_and_deletes_one(): void
    {
        $this->actingAs($this->admin)->post(route('admin.custom-notifications.store'), $this->form(['title' => 'Apel pagi', 'times' => ['16:00', '08:00'], 'url' => url('/operator/absensi?x=1')]))
            ->assertSessionHasNoErrors()->assertRedirect();

        $notification = CustomNotification::query()->sole();
        $this->assertSame(['Apel pagi', ['08:00', '16:00'], '/operator/absensi?x=1', $this->admin->id],
            [$notification->title, $notification->times, $notification->url, $notification->created_by]);
        $this->assertStringContainsString('Membuat notifikasi buatan sendiri: Apel pagi', ActivityLog::query()->latest('id')->first()->description);

        $this->get(route('admin.reminder-settings.index'))->assertInertia(fn ($page) => $page
            ->has('own', 1)
            ->where('own.0.next_at', 'Sen, 5 Okt 2026 08.00')
            ->where('own.0.audience.roles', [RoleName::Operator->value])
            ->where('own.0.created_by', $this->admin->name));

        // Another hour after it went out today: the hour that has gone by does not count.
        $this->sendDue('2026-10-05 08:00');
        $this->at('2026-10-05 10:00');
        $this->put(route('admin.custom-notifications.update', $notification), $this->form(['title' => 'Apel', 'times' => ['09:00']]))->assertSessionHasNoErrors();
        $this->assertSame(0, $this->sendDue('2026-10-05 10:05'));
        $this->assertSame(2, $this->sendDue('2026-10-06 09:00'));

        $this->patch(route('admin.custom-notifications.toggle', $notification))->assertRedirect();
        $this->assertFalse($notification->fresh()->is_active);
        $this->assertSame(0, $this->sendDue('2026-10-07 09:00'));

        $this->delete(route('admin.custom-notifications.destroy', $notification))->assertRedirect();
        $this->assertSame(0, CustomNotification::query()->count());
        $this->assertSame(2, $this->operator->notifications()->count(), 'What was sent stays in the bell.');
    }

    public function test_send_now_reaches_everybody_at_once_and_again_when_pressed_again(): void
    {
        $notification = $this->notification(['frequency' => 'manual', 'times' => null, 'show_panel' => true, 'panel_hours' => 1, 'audience' => ['unit_ids' => [$this->unit->id]]]);
        $this->assertSame(0, $this->sendDue('2026-10-05 08:00'));

        $this->actingAs($this->admin)->post(route('admin.custom-notifications.send', $notification))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame([1, 1, 0], [$this->operator->notifications()->count(), $this->koordinator->notifications()->count(), $this->elsewhere->notifications()->count()]);
        $this->assertSame([2, null], [$notification->fresh()->last_sent_count, $notification->fresh()->queued_at]);
        $this->assertCount(1, app(CustomNotifications::class)->panelsFor($this->operator, now()));
        $this->assertSame([], app(CustomNotifications::class)->panelsFor($this->operator, now()->addMinutes(61)));

        $this->travel(1)->minutes();
        $this->post(route('admin.custom-notifications.send', $notification));
        $this->assertSame(2, $this->operator->notifications()->count());

        $notification->update(['is_active' => false]);
        $this->post(route('admin.custom-notifications.send', $notification))->assertStatus(422);
    }

    public function test_the_scheduler_sends_what_the_process_did_not(): void
    {
        $notification = $this->notification(['frequency' => 'manual', 'times' => null, 'audience' => ['user_ids' => [$this->operator->id]]]);
        $notification->forceFill(['queued_at' => now()])->save();

        $this->artisan('notifications:send-reminders')->expectsOutputToContain('buatan sendiri: 1')->assertSuccessful();
        $this->artisan('notifications:send-custom', ['notification' => $notification->id])->expectsOutputToContain('ke 0 akun')->assertSuccessful();

        $this->assertSame(1, $this->operator->notifications()->count());
    }

    public function test_a_form_that_would_reach_nobody_is_refused_in_plain_words(): void
    {
        $this->actingAs($this->admin);

        foreach ([
            [['audience' => ['on_duty' => true]], 'audience', 'Pilih siapa yang menerima.'],
            [['send_bell' => false, 'show_panel' => false], 'channels', 'Pilih paling sedikit satu: panel di aplikasi atau lonceng.'],
            [['title' => ''], 'title', 'Judul harus diisi.'],
            [['body' => 'Halo {siapa}'], 'body', 'Kode {siapa} tidak dikenal di teks ini.'],
            [['url' => 'javascript:alert(1)'], 'url', 'Isi alamat halaman aplikasi ini (misalnya /dashboard) atau alamat yang diawali https://.'],
            [['url' => '//lain.example.test'], 'url', 'Isi alamat halaman aplikasi ini (misalnya /dashboard) atau alamat yang diawali https://.'],
            [['times' => []], 'times', 'Isi paling sedikit satu jam.'],
            [['times' => ['25:00']], 'times.0', 'Isi jam yang benar dan berbeda satu sama lain.'],
            [['frequency' => 'mingguan'], 'days', 'Pilih harinya.'],
            [['frequency' => 'bulanan', 'dates' => []], 'dates', 'Pilih tanggalnya.'],
            [['frequency' => 'sekali'], 'starts_on', 'Isi tanggalnya.'],
            [['frequency' => 'sekali', 'starts_on' => '2026-10-04'], 'starts_on', 'Waktu ini sudah lewat, jadi tidak akan terkirim. Pilih waktu yang akan datang.'],
            [['starts_on' => '2026-10-09', 'ends_on' => '2026-10-08'], 'ends_on', 'Tanggal selesai tidak boleh sebelum tanggal mulai.'],
        ] as [$change, $field, $message]) {
            $this->post(route('admin.custom-notifications.store'), $this->form($change))->assertSessionHasErrors([$field => $message]);
        }

        $this->assertSame(0, CustomNotification::query()->count());
    }

    public function test_a_link_to_another_site_opens_only_from_a_notification_of_the_super_admin(): void
    {
        $this->notification(['url' => 'https://rapat.example.test/apel', 'audience' => ['user_ids' => [$this->operator->id]]]);
        $this->sendDue('2026-10-05 08:00');
        $sent = $this->operator->notifications()->sole();

        $this->actingAs($this->operator)->get(route('notifications.open', $sent->id))->assertRedirect('https://rapat.example.test/apel');

        $sent->update(['data' => [...$sent->data, 'category' => 'jadwal']]);
        $this->get(route('notifications.open', $sent->id))->assertRedirect(route('notifications.index'));
    }

    public function test_the_writer_gets_a_sample_of_the_text(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.custom-notifications.sample'), ['title' => 'Halo {nama}', 'body' => 'Hari {hari}'])->assertOk()->assertJson(['phone' => false]);
        $this->postJson(route('admin.custom-notifications.sample'), ['reminder' => 'gangguan', 'title' => 'Trip di {unit}', 'body' => '{uraian}[ ({durasi} jam)]'])->assertOk();
        $this->postJson(route('admin.custom-notifications.sample'), ['reminder' => 'gangguan', 'title' => '{temuan}'])->assertJsonValidationErrors('title');

        $this->assertEqualsCanonicalizing([["Halo {$this->admin->name}", 'Hari Senin'], ['Trip di PLTD Poasia', 'Suhu gas buang tinggi (2 jam)']],
            $this->admin->notifications()->get()->map(fn ($n): array => [$n->data['title'], $n->data['body']])->all());
    }

    public function test_only_who_manages_the_settings_may_do_any_of_this(): void
    {
        $notification = $this->notification();
        $this->actingAs($this->koordinator);

        $this->post(route('admin.custom-notifications.store'), $this->form())->assertForbidden();
        $this->put(route('admin.custom-notifications.update', $notification), $this->form())->assertForbidden();
        $this->patch(route('admin.custom-notifications.toggle', $notification))->assertForbidden();
        $this->delete(route('admin.custom-notifications.destroy', $notification))->assertForbidden();
        $this->post(route('admin.custom-notifications.send', $notification))->assertForbidden();
        $this->postJson(route('admin.custom-notifications.recipients'), ['audience' => ['all' => true]])->assertForbidden();
        $this->postJson(route('admin.custom-notifications.sample'), ['title' => 'x', 'body' => 'y'])->assertForbidden();

        $this->assertSame([1, 0], [CustomNotification::query()->count(), $this->operator->notifications()->count()]);
    }

    public function test_an_announcement_is_not_among_the_kinds_an_account_switches_off(): void
    {
        $this->actingAs($this->operator)->get(route('notifications.index'))->assertInertia(fn ($page) => $page
            ->where('settings.categories', fn ($kinds): bool => ! $kinds->pluck('key')->contains('pengumuman') && $kinds->count() === 5));
        $this->patch(route('notifications.settings.update'), ['disabled' => ['pengumuman'], 'digest_time' => '06:30'])->assertSessionHasErrors('disabled.0');
    }

    public function test_the_app_stays_open_while_the_migration_has_not_run(): void
    {
        Schema::drop('custom_notifications');

        $this->actingAs($this->operator)->get(route('dashboard'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.reminder-settings.index'))->assertOk();
        $this->assertSame(0, $this->sendDue('2026-10-05 08:00'));
    }

    /** @param  array<string, mixed>  $attributes */
    private function notification(array $attributes = []): CustomNotification
    {
        $notification = CustomNotification::factory()->create($attributes);
        $notification->forceFill(['runs_after' => now()])->save();

        return $notification;
    }

    /**
     * Daily at 08:00 to every operator, as the page sends it.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function form(array $changes = []): array
    {
        return [
            'title' => 'Judul', 'body' => 'Isi pesan', 'url' => '', 'tone' => 'info',
            'audience' => ['all' => false, 'roles' => [RoleName::Operator->value], 'unit_ids' => [], 'user_ids' => [], 'except_ids' => [], 'on_duty' => false],
            'send_bell' => true, 'send_push' => true, 'show_panel' => false, 'panel_closable' => true, 'panel_hours' => 24,
            'frequency' => 'harian', 'times' => ['08:00'], 'days' => [], 'dates' => [], 'starts_on' => '', 'ends_on' => '', 'is_active' => true,
            ...$changes,
        ];
    }

    private function wita(string $moment): Carbon
    {
        return Carbon::parse($moment, 'Asia/Makassar')->utc();
    }

    private function at(string $moment): void
    {
        Carbon::setTestNow($this->wita($moment));
    }

    /** What the scheduler does at this moment (WITA); returns how many went out. */
    private function sendDue(string $moment): int
    {
        $this->at($moment);

        return app(CustomNotifications::class)->run(now());
    }
}
