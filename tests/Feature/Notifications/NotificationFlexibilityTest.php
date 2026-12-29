<?php

namespace Tests\Feature\Notifications;

use App\Enums\NotificationCategory;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\ReminderSetting;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\ReminderNotification;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\NotificationText;
use App\Services\Notifications\ReminderSender;
use App\Services\Notifications\ReminderSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use NotificationChannels\WebPush\WebPushChannel;
use Tests\Concerns\ChangesReminderSettings;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The texts, the channels and the recipients of the built-in notifications
 * (user, 2026-12-29: "bisa diatur fleksibel, dari narasinya, akan dikirim ke
 * user siapa"). That nothing changes without a setting is what the other tests
 * of this folder show.
 */
class NotificationFlexibilityTest extends TestCase
{
    use ChangesReminderSettings, InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private User $admin;

    private User $koordinator;

    private User $teamLeader;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->withoutDefer();
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Uji']);
        $this->admin = $this->userWithRole(RoleName::SuperAdmin);
        $this->koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);
        $this->teamLeader = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);
    }

    public function test_the_built_in_texts_use_only_codes_they_know(): void
    {
        foreach (NotificationCatalog::all() as $key => $notification) {
            $known = array_keys(NotificationCatalog::codes($key));

            foreach ($notification['messages'] ?? [] as $message => $text) {
                $this->assertSame([], array_diff(NotificationText::codes($text['title'].($text['body'] ?? '')), $known), "{$key}.{$message}");
                $this->assertLessThanOrEqual(ReminderSettings::TITLE_LIMIT, mb_strlen($text['title']), "{$key}.{$message}");
                $this->assertLessThanOrEqual(ReminderSettings::BODY_LIMIT, mb_strlen($text['body'] ?? ''), "{$key}.{$message}");
            }
        }
    }

    public function test_the_super_admin_rewrites_a_text(): void
    {
        $this->save('kondisi_abnormal', ['texts' => ['baru' => ['title' => 'Halo {nama}, cek {unit}', 'body' => "Laporan {oleh}:\n{uraian}[ selama {durasi} jam]"]]])
            ->assertSessionHasNoErrors();

        $this->saveAbnormal(['uraian_kondisi' => 'Suhu tinggi']);

        $data = $this->teamLeader->notifications()->sole()->data;
        $this->assertSame("Halo {$this->teamLeader->name}, cek PLTD Uji", $data['title']);
        $this->assertSame("Laporan {$this->koordinator->name}:\nSuhu tinggi", $data['body']);
    }

    public function test_a_text_back_at_the_built_in_one_is_not_stored(): void
    {
        $builtIn = NotificationCatalog::message('gangguan', 'baru');
        $this->save('gangguan', ['texts' => ['baru' => ['title' => 'Trip!', 'body' => $builtIn['body']]]])->assertSessionHasNoErrors();
        $this->assertSame(['baru' => ['title' => 'Trip!']], ReminderSetting::query()->sole()->texts);

        $this->save('gangguan', ['texts' => ['baru' => ['title' => $builtIn['title'], 'body' => $builtIn['body']]]])->assertSessionHasNoErrors();
        $this->assertSame(0, ReminderSetting::query()->count());
    }

    public function test_an_empty_text_and_an_unknown_code_are_refused(): void
    {
        $this->save('gangguan', ['texts' => ['baru' => ['title' => '', 'body' => 'x']]])->assertSessionHasErrors('reminders.gangguan.texts.baru.title');
        $this->save('gangguan', ['texts' => ['baru' => ['title' => 'x', 'body' => '{temuan} {unit}']]])
            ->assertSessionHasErrors(['reminders.gangguan.texts.baru.body' => 'Kode {temuan} tidak dikenal di teks ini.']);
        $this->save('gangguan', ['texts' => ['baru' => ['title' => str_repeat('a', 151)]]])
            ->assertSessionHasErrors(['reminders.gangguan.texts.baru.title' => 'Judul paling banyak 150 huruf.']);
        $this->assertSame(0, ReminderSetting::query()->count());
    }

    public function test_saving_one_part_keeps_the_others(): void
    {
        $this->save('logsheet', ['values' => ['late_after_minutes' => 20], 'texts' => ['jam' => ['title' => 'Isi {jam}']]])->assertSessionHasNoErrors();
        $this->save('logsheet', ['channels' => ['push' => false]])->assertSessionHasNoErrors();
        $this->save('logsheet', ['active' => false])->assertSessionHasNoErrors();

        $setting = ReminderSetting::query()->sole();
        $this->assertSame([false, ['late_after_minutes' => 20], ['jam' => ['title' => 'Isi {jam}']], ['push' => false], null],
            [$setting->is_active, $setting->values, $setting->texts, $setting->channels, $setting->audience]);
    }

    public function test_an_event_can_be_switched_off(): void
    {
        $this->setReminder('kondisi_abnormal', active: false);
        $this->saveAbnormal();

        $this->assertSame(0, $this->teamLeader->notifications()->count());
    }

    public function test_the_phone_can_be_left_out_and_without_the_bell_nothing_is_sent(): void
    {
        Notification::fake();
        $this->teamLeader->updatePushSubscription('https://push.example.test/1');

        $this->saveAbnormal();
        Notification::assertSentTo($this->teamLeader, ReminderNotification::class, fn (ReminderNotification $n, array $channels): bool => $channels === ['database', WebPushChannel::class]);

        Notification::fake();
        $this->setReminder('kondisi_abnormal', more: ['channels' => ['push' => false]]);
        $this->saveAbnormal();
        Notification::assertSentTo($this->teamLeader, ReminderNotification::class, fn (ReminderNotification $n, array $channels): bool => $channels === ['database']);

        Notification::fake();
        $this->setReminder('kondisi_abnormal', more: ['channels' => ['bell' => false]]);
        $this->saveAbnormal();
        Notification::assertNothingSent();
    }

    public function test_a_panel_can_be_switched_off_or_kept_for_some_roles_units_and_people(): void
    {
        $settings = fn (): ReminderSettings => app(ReminderSettings::class);
        $elsewhere = $this->userWithRole(RoleName::KoordinatorOperasi, Unit::factory()->create(['is_active' => true]));
        $shows = fn (): array => array_map(fn (User $user): bool => $settings()->shows(ReminderSettings::COORDINATOR, $user), [$this->koordinator, $this->teamLeader, $elsewhere]);

        $this->assertSame([true, true, true], $shows());

        $this->setReminder(ReminderSettings::COORDINATOR, more: ['channels' => ['panel' => false]]);
        $this->assertSame([false, false, false], $shows());

        $this->setReminder(ReminderSettings::COORDINATOR, more: ['channels' => null, 'audience' => ['roles' => [RoleName::KoordinatorOperasi->value]]]);
        $this->assertSame([true, false, true], $shows());

        $this->setReminder(ReminderSettings::COORDINATOR, more: ['audience' => ['unit_ids' => [$this->unit->id]]]);
        $this->assertSame([true, true, false], $shows());

        $this->setReminder(ReminderSettings::COORDINATOR, more: ['audience' => ['except_ids' => [$this->koordinator->id]]]);
        $this->assertSame([false, true, true], $shows());
    }

    public function test_the_pages_follow_the_panel_settings(): void
    {
        $this->travelTo('2026-10-05 02:00:00');
        $this->actingAs($this->koordinator)->get(route('dashboard'))->assertInertia(fn ($page) => $page->has('coordinatorScheduleAlert.title'));

        $this->setReminder(ReminderSettings::COORDINATOR, more: ['texts' => ['panel' => ['title' => 'Lengkapi {jumlah} jadwal {periode}']]]);
        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('coordinatorScheduleAlert.title', fn (string $title): bool => str_starts_with($title, 'Lengkapi ') && str_ends_with($title, 'jadwal Oktober 2026')));

        $this->setReminder(ReminderSettings::COORDINATOR, more: ['channels' => ['panel' => false]]);
        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('coordinatorScheduleAlert', null));
    }

    public function test_an_event_reaches_only_the_chosen_roles_and_units(): void
    {
        $projectLeader = $this->userWithRole(RoleName::ProjectLeaderOperasi, $this->unit);

        $this->setReminder('kondisi_abnormal', more: ['audience' => ['roles' => [RoleName::TeamLeaderOperasi->value]]]);
        $this->saveAbnormal();
        $this->assertSame([1, 0], [$this->teamLeader->notifications()->count(), $projectLeader->notifications()->count()]);

        $this->setReminder('kondisi_abnormal', more: ['audience' => ['unit_ids' => [Unit::factory()->create()->id]]]);
        $this->saveAbnormal();
        $this->assertSame(1, $this->teamLeader->notifications()->count());
    }

    public function test_somebody_else_can_get_a_copy_without_a_link_they_may_not_open(): void
    {
        $har = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);
        $harElsewhere = $this->userWithRole(RoleName::KoordinatorPemeliharaan, Unit::factory()->create(['is_active' => true]));
        $chosen = $this->userWithRole(RoleName::Operator, Unit::factory()->create(['is_active' => true]));

        $this->save('kondisi_abnormal', ['audience' => ['copy_roles' => [RoleName::KoordinatorPemeliharaan->value], 'copy_user_ids' => [(string) $chosen->id, (string) $this->teamLeader->id]]])
            ->assertSessionHasNoErrors();
        $this->saveAbnormal();

        $this->assertSame(['Kondisi abnormal · PLTD Uji', null], $this->titleAndUrl($har));
        $this->assertSame(['Kondisi abnormal · PLTD Uji', null], $this->titleAndUrl($chosen));
        $this->assertSame(0, $harElsewhere->notifications()->count(), 'A role gets a copy about its own unit only.');
        $this->assertSame(1, $this->teamLeader->notifications()->count(), 'Nobody gets it twice.');
        $this->assertNotNull($this->titleAndUrl($this->teamLeader)[1]);
    }

    public function test_the_copy_of_a_personal_notification_says_whom_it_is_about(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $this->setReminder(ReminderSettings::CHECK_IN, more: ['audience' => ['copy_user_ids' => [$this->teamLeader->id]]]);

        $reminder = fn (): ReminderNotification => app(ReminderSettings::class)->compose(ReminderSettings::CHECK_IN, 'segera', ['shift' => 'Shift Pagi'],
            NotificationCategory::Absensi, 'operator', '/operator/absensi', 'uji:1', $this->unit->id);

        $this->assertSame(2, app(ReminderSender::class)->sendToAll([$operator, $this->koordinator], $reminder()));
        $this->assertSame(0, app(ReminderSender::class)->sendToAll([$operator, $this->koordinator], $reminder()), 'Once per account.');

        $this->assertSame(['Shift Pagi segera dimulai', '/operator/absensi'], $this->titleAndUrl($operator));
        $copies = $this->teamLeader->notifications()->get()->map(fn ($n): array => [$n->data['title'], $n->data['url']]);
        $this->assertEqualsCanonicalizing([
            ["Tembusan untuk {$operator->name}: Shift Pagi segera dimulai", null],
            ["Tembusan untuk {$this->koordinator->name}: Shift Pagi segera dimulai", null],
        ], $copies->all());
    }

    public function test_an_account_that_silenced_the_kind_gets_no_copy(): void
    {
        $this->teamLeader->forceFill(['notification_settings' => ['disabled' => ['pekerjaan'], 'digest_time' => '06:30']])->save();
        $this->setReminder('work_order', more: ['audience' => ['copy_user_ids' => [$this->teamLeader->id, $this->koordinator->id]]]);

        app(ReminderSender::class)->sendToAll([], app(ReminderSettings::class)->compose('work_order', 'berubah', ['unit' => 'PLTD Uji', 'rincian' => '1 baru', 'oleh' => 'Budi'],
            NotificationCategory::Pekerjaan, 'har', '/har', 'uji:2', $this->unit->id));

        $this->assertSame([0, 1], [$this->teamLeader->notifications()->count(), $this->koordinator->notifications()->count()]);
    }

    public function test_a_role_unit_or_account_that_does_not_exist_is_refused(): void
    {
        $closed = Unit::factory()->create(['is_active' => false]);

        foreach (['roles' => ['tidak_ada'], 'unit_ids' => [$closed->id], 'except_ids' => [999999], 'copy_user_ids' => ['x'], 'copy_roles' => ['tidak_ada']] as $part => $list) {
            $this->save('gangguan', ['audience' => [$part => $list]])->assertSessionHasErrors("reminders.gangguan.audience.{$part}.0");
        }

        $this->assertSame(0, ReminderSetting::query()->count());
    }

    public function test_the_page_shows_what_is_set_and_everything_to_choose_from(): void
    {
        Employee::factory()->create(['unit_id' => $this->unit->id, 'user_id' => $this->teamLeader->id, 'position' => 'Team Leader', 'is_active' => true]);
        $locked = $this->userWithRole(RoleName::Operator, $this->unit);
        $locked->update(['is_active' => false]);
        $this->setReminder('gangguan', more: ['texts' => ['baru' => ['title' => 'Trip!']], 'channels' => ['push' => false], 'audience' => ['roles' => [RoleName::TeamLeaderOperasi->value]]]);

        $this->actingAs($this->admin)->get(route('admin.reminder-settings.index'))->assertOk()->assertInertia(fn ($page) => $page
            ->has('event_groups', 4)
            ->where('event_groups.0.reminders.1.key', 'gangguan')
            ->where('event_groups.0.reminders.1.channels', ['panel' => false, 'bell' => true, 'push' => false])
            ->where('event_groups.0.reminders.1.audience.roles', [RoleName::TeamLeaderOperasi->value])
            ->where('event_groups.0.reminders.1.messages.0.value.title', 'Trip!')
            ->where('event_groups.0.reminders.1.messages.0.default.title', 'Gangguan mesin · {unit}')
            ->where('options.units.0', ['value' => $this->unit->id, 'label' => 'PLTD Uji', 'detail' => null])
            ->where('options.users', fn ($users): bool => $users->contains(['value' => $this->teamLeader->id, 'label' => $this->teamLeader->name, 'detail' => 'Team Leader · PLTD Uji'])
                && ! $users->pluck('value')->contains($locked->id))
            ->has('options.roles.0.label'));
    }

    /** @param  array<string, mixed>  $input */
    private function save(string $notification, array $input): TestResponse
    {
        $response = $this->actingAs($this->admin)->put(route('admin.reminder-settings.update'), ['reminders' => [$notification => $input]]);
        $this->app->forgetInstance(ReminderSettings::class);

        return $response;
    }

    /** @param  array<string, mixed>  $extra */
    private function saveAbnormal(array $extra = []): void
    {
        $this->actingAs($this->koordinator)->post(route('operasi.input.kondisi-abnormal.store'), [
            'unit_id' => $this->unit->id, 'tanggal' => '2026-10-03', 'jenis' => 'abnormal', 'uraian_kondisi' => 'Uji',
            'eviden_file' => UploadedFile::fake()->image('eviden.jpg'), ...$extra,
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    /** @return array{string, string|null} */
    private function titleAndUrl(User $user): array
    {
        $data = $user->notifications()->sole()->data;

        return [$data['title'], $data['url']];
    }
}
