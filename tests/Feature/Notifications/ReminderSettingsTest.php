<?php

namespace Tests\Feature\Notifications;

use App\Enums\RoleName;
use App\Models\ActivityLog;
use App\Models\ReminderSetting;
use App\Models\Unit;
use App\Models\User;
use App\Services\Notifications\ReminderSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ChangesReminderSettings;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Administrasi → Pengaturan Notifikasi (user, 2026-12-29): the switch and the
 * times of every automatic reminder. What each reminder does with them is
 * tested next to that reminder.
 */
class ReminderSettingsTest extends TestCase
{
    use ChangesReminderSettings, InteractsWithAccessControl, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->admin = $this->userWithRole(RoleName::SuperAdmin);
    }

    public function test_without_any_change_every_reminder_works_as_it_was_built(): void
    {
        $settings = app(ReminderSettings::class);

        $this->assertSame([
            'umum' => ['digest_time' => '06:30', 'digest_until' => '18:00'],
            'absen_masuk' => ['before_start_minutes' => 30, 'late_after_minutes' => 15],
            'absen_pulang' => ['after_end_minutes' => 15],
            'shift_besok' => ['from_time' => '19:00'],
            'logsheet' => ['late_after_minutes' => 30, 'closing_within_minutes' => 30],
            'mutasi' => ['before_end_minutes' => 60, 'hours_after_end' => 2],
            'ringkasan_jadwal' => [],
            'jadwal_tugas' => ['before_shift_minutes' => 30, 'repeat_minutes' => 120, 'until_time' => '22:00'],
            'jadwal_koordinator' => [],
            'flm' => ['after_days' => 3, 'from_time' => '07:00'],
            'laporan' => ['before_end_days' => 2, 'grace_days' => 5],
            'profil' => [],
        ], $this->valuesOf($settings));

        foreach (array_keys($this->valuesOf($settings)) as $reminder) {
            $this->assertTrue($settings->active($reminder), $reminder);
        }
    }

    public function test_only_who_manages_the_settings_opens_and_saves_the_page(): void
    {
        $unit = Unit::factory()->create();

        foreach ([RoleName::Operator, RoleName::KoordinatorOperasi, RoleName::TeamLeaderOperasi, RoleName::ProjectLeaderOperasi] as $role) {
            $user = $this->userWithRole($role, $unit);
            $this->actingAs($user)->get(route('admin.reminder-settings.index'))->assertForbidden();
            $this->actingAs($user)->put(route('admin.reminder-settings.update'), ['reminders' => $this->form(['logsheet' => ['active' => false]])])->assertForbidden();
        }

        $this->assertSame(0, ReminderSetting::query()->count());

        $this->actingAs($this->admin)->get(route('admin.reminder-settings.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/reminder-settings/index')
                ->where('last_change', null)
                ->where('scheduler.running', false)
                ->has('groups', 5)
                ->where('groups.0.reminders.0.switchable', false)
                ->where('groups.1.reminders.0.key', 'absen_masuk')
                ->where('groups.1.reminders.0.fields.0', [
                    'key' => 'before_start_minutes', 'type' => 'number', 'label' => 'Mulai sebelum shift', 'unit' => 'menit',
                    'default' => 30, 'min' => 5, 'max' => 60, 'value' => 30,
                ]));
    }

    public function test_only_what_differs_from_the_built_in_value_is_stored_and_it_applies_at_once(): void
    {
        $this->save(['logsheet' => ['active' => false], 'flm' => ['values' => ['after_days' => '5']], 'umum' => ['values' => ['digest_time' => '07:00']]])
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(['flm', 'logsheet', 'umum'], ReminderSetting::query()->orderBy('reminder')->pluck('reminder')->all());
        $flm = ReminderSetting::query()->where('reminder', 'flm')->sole();
        $this->assertSame([['after_days' => 5], true, $this->admin->id], [$flm->values, $flm->is_active, $flm->updated_by]);
        $this->assertFalse(app(ReminderSettings::class)->active(ReminderSettings::LOGSHEET));
        $this->assertSame(5, app(ReminderSettings::class)->number(ReminderSettings::FLM, 'after_days'));

        $operator = $this->userWithRole(RoleName::Operator, Unit::factory()->create());
        $this->assertSame('07:00', $operator->digestTime());
        $operator->forceFill(['notification_settings' => ['disabled' => [], 'digest_time' => '05:45']])->save();
        $this->assertSame('05:45', $operator->digestTime());

        $log = ActivityLog::query()->latest('id')->first();
        $this->assertStringContainsString('Logsheet per jam: dinonaktifkan', $log->description);
        $this->assertContains('FLM belum ditutup: setelah terbuka selama 3 → 5 hari', $log->properties['perubahan']);

        $this->actingAs($this->admin)->get(route('admin.reminder-settings.index'))
            ->assertInertia(fn ($page) => $page->where('last_change.by', $this->admin->name));

        // Back at the built-in values: no rows left; saving the same form again changes and logs nothing.
        $this->save([])->assertSessionHasNoErrors();
        $this->assertSame(0, ReminderSetting::query()->count());
        $logs = ActivityLog::query()->count();
        $this->save([])->assertSessionHasNoErrors();
        $this->assertSame($logs, ActivityLog::query()->count());
    }

    /** @return array<string, array{string, string, mixed}> */
    public static function refused(): array
    {
        return [
            'absen masuk is not open yet' => ['absen_masuk', 'before_start_minutes', 61],
            'after the hour has locked' => ['logsheet', 'late_after_minutes', 90],
            'repeated every minute' => ['jadwal_tugas', 'repeat_minutes', 1],
            'not a whole number' => ['flm', 'after_days', '2,5'],
            'empty' => ['mutasi', 'hours_after_end', ''],
            'not a time' => ['shift_besok', 'from_time', '25:00'],
            'in the night' => ['umum', 'digest_time', '02:00'],
            'ends before it starts' => ['umum', 'digest_until', '06:00'],
        ];
    }

    #[DataProvider('refused')]
    public function test_a_time_outside_its_limits_is_refused_with_the_limits(string $reminder, string $field, mixed $value): void
    {
        $this->save([$reminder => ['values' => [$field => $value]]])->assertSessionHasErrors("reminders.{$reminder}.values.{$field}");

        $this->assertStringStartsWith('Isi ', session('errors')->first("reminders.{$reminder}.values.{$field}"));
        $this->assertSame(0, ReminderSetting::query()->count());
    }

    public function test_an_unknown_reminder_is_refused(): void
    {
        $this->save(['tidak_ada' => ['active' => true]])->assertSessionHasErrors('reminders');
    }

    public function test_a_stored_value_outside_the_limits_counts_as_not_set(): void
    {
        $this->setReminder(ReminderSettings::LOGSHEET, ['late_after_minutes' => 500, 'closing_within_minutes' => '30 menit']);

        $this->assertSame(30, app(ReminderSettings::class)->number(ReminderSettings::LOGSHEET, 'late_after_minutes'));
        $this->assertSame(30, app(ReminderSettings::class)->number(ReminderSettings::LOGSHEET, 'closing_within_minutes'));
    }

    public function test_the_app_stays_open_while_the_migration_has_not_run(): void
    {
        Schema::drop('reminder_settings');
        $this->app->forgetInstance(ReminderSettings::class);

        $this->assertTrue(app(ReminderSettings::class)->active(ReminderSettings::LOGSHEET));
        $this->actingAs($this->userWithRole(RoleName::Operator, Unit::factory()->create()))->get(route('dashboard'))->assertOk();
    }

    /**
     * @param  array<string, array{active?: bool, values?: array<string, mixed>}>  $changes
     */
    private function save(array $changes): TestResponse
    {
        return $this->actingAs($this->admin)->put(route('admin.reminder-settings.update'), ['reminders' => $this->form($changes)]);
    }

    /**
     * The whole form at its built-in values, with the changes on top.
     *
     * @param  array<string, array{active?: bool, values?: array<string, mixed>}>  $changes
     * @return array<string, array{active: bool, values: array<string, mixed>}>
     */
    private function form(array $changes): array
    {
        $form = [];

        foreach (app(ReminderSettings::class)->groups() as $group) {
            foreach ($group['reminders'] as $reminder) {
                $form[$reminder['key']] = ['active' => true, 'values' => array_column($reminder['fields'], 'default', 'key')];
            }
        }

        return array_replace_recursive($form, $changes);
    }

    /**
     * @return array<string, array<string, int|string>>
     */
    private function valuesOf(ReminderSettings $settings): array
    {
        return collect($settings->groups())->flatMap(fn (array $group): array => $group['reminders'])
            ->mapWithKeys(fn (array $reminder): array => [$reminder['key'] => array_column($reminder['fields'], 'value', 'key')])->all();
    }
}
