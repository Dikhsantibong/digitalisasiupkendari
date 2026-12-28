<?php

namespace Tests\Feature\Notifications;

use App\Enums\LogsheetStatus;
use App\Enums\MachineStatus;
use App\Enums\RoleName;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReading;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Services\Notifications\LogsheetReminders;
use App\Services\Notifications\ReminderSettings;
use App\Services\Operator\PresenceRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ChangesReminderSettings;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Hourly Logsheet Operator reminders (user, 2026-12-11): each lembar at its own
 * interval, while the operator is on duty, until the hour is filled or locks.
 */
class LogsheetRemindersTest extends TestCase
{
    use ChangesReminderSettings, InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private User $operator;

    private Employee $employee;

    private Machine $engine;

    private LogsheetParameter $hourly;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true]);
        $this->operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $this->employee = Employee::factory()->create(['unit_id' => $this->unit->id, 'user_id' => $this->operator->id, 'position' => 'Operator', 'is_active' => true]);

        $template = LogsheetTemplate::query()->create([
            'code' => 'uji-interval', 'name' => 'Uji Interval', 'is_default' => false,
            'sheets' => [
                ['key' => 'lokal-01', 'name' => 'Lokal 01', 'interval' => 'Setiap Jam', 'slots' => array_map(fn (int $h): string => sprintf('%02d:00', $h), range(1, 24))],
                ['key' => 'lokal-03', 'name' => 'Lokal 03', 'interval' => 'Setiap 2 Jam', 'slots' => array_map(fn (int $h): string => sprintf('%02d:00', $h), range(1, 23, 2))],
                ['key' => 'lokal-04', 'name' => 'Lokal 04', 'interval' => 'Setiap 4 Jam', 'slots' => ['04:00', '08:00', '12:00', '16:00', '20:00', '24:00']],
            ],
        ]);
        $this->hourly = LogsheetParameter::factory()->create(['template_id' => $template->id, 'sheet_key' => 'lokal-01', 'code' => 'A1', 'input_type' => 'number', 'is_active' => true]);
        LogsheetParameter::factory()->create(['template_id' => $template->id, 'sheet_key' => 'lokal-03', 'code' => 'B1', 'input_type' => 'number', 'is_active' => true]);
        LogsheetParameter::factory()->create(['template_id' => $template->id, 'sheet_key' => 'lokal-04', 'code' => 'C1', 'input_type' => 'number', 'is_active' => true]);
        $this->engine = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => 'MIRRLEES #1', 'logsheet_template_id' => $template->id]);

        $pagi = AttendanceCode::factory()->create(['code' => 'P', 'label' => 'Pagi', 'jam_mulai' => '08:00', 'jam_selesai' => '16:00', 'hitung_hadir' => true]);
        $schedule = WorkSchedule::query()->firstOrCreate(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 10, 'group_type' => 'shift']);
        WorkScheduleEntry::factory()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $this->employee->id, 'work_date' => '2026-10-05', 'attendance_code_id' => $pagi->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_each_lembar_is_due_at_its_own_interval(): void
    {
        // 09:10: 09:00 of the hourly and the 2-hourly (odd hours) lembar; 08:00 stays open until it locks at 09:30.
        $this->assertSame(['09:00 Lokal 01', '09:00 Lokal 03', '08:00 Lokal 01', '08:00 Lokal 04'], $this->dueAt('2026-10-05 09:10'));
        // 10:40: only the hourly 10:00 (09:00 locked at 10:30).
        $this->assertSame(['10:00 Lokal 01'], $this->dueAt('2026-10-05 10:40'));
        // 12:05: hourly 12:00 and every-4-hours 12:00; the 11:00 reading is still open (locks 12:30).
        $due = $this->pending('2026-10-05 12:05');
        $this->assertSame([['12:00', 'Lokal 01'], ['12:00', 'Lokal 04'], ['11:00', 'Lokal 01'], ['11:00', 'Lokal 03']], array_map(fn (array $i): array => [$i['slot'], $i['sheet']], $due['items']));
        $this->assertSame('Waktunya isi logsheet jam 12:00', $due['title']);
        $this->assertStringContainsString('lembar=lokal-01', $due['items'][0]['url']);
        $this->assertSame('13:30', $due['items'][0]['deadline']);
        $this->assertFalse($due['items'][0]['late']);
        $this->assertTrue($due['items'][2]['late']);
    }

    public function test_a_filled_hour_and_a_machine_out_of_operation_are_not_reminded(): void
    {
        $logsheet = OperatorLogsheet::query()->create(['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'log_date' => '2026-10-05', 'status' => LogsheetStatus::Draft]);
        OperatorLogsheetReading::query()->create(['logsheet_id' => $logsheet->id, 'time_slot' => '09:00', 'parameter_id' => $this->hourly->id, 'value' => 250]);

        $this->assertNotContains('09:00 Lokal 01', $this->dueAt('2026-10-05 09:10'));
        $this->assertContains('09:00 Lokal 03', $this->dueAt('2026-10-05 09:10'));

        $logsheet->update(['machine_status' => MachineStatus::Rsh]);
        $this->assertNull($this->pending('2026-10-05 10:10'));
    }

    public function test_a_standby_machine_stays_quiet_on_a_day_not_started_yet_unless_its_lembar_is_filled_while_rsh(): void
    {
        // Standby since an earlier day, no logsheet yet on 5 Oct: still RSH, not reminded (user, 2026-12-11).
        OperatorLogsheet::query()->create(['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'log_date' => '2026-10-02', 'status' => LogsheetStatus::Draft, 'machine_status' => MachineStatus::Rsh]);
        $this->assertNull($this->pending('2026-10-05 09:10'));

        // The Super Admin keeps Lokal 03 filled while RSH (Template Form Mesin): only that lembar is reminded.
        $template = $this->engine->logsheetTemplate;
        $sheets = $template->sheets;
        $sheets[1]['fill_statuses'] = ['RSH'];
        $template->update(['sheets' => $sheets]);
        $this->assertSame(['09:00 Lokal 03'], $this->dueAt('2026-10-05 09:10'));

        // Back in operation the last day it was logged: every lembar again.
        OperatorLogsheet::query()->create(['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'log_date' => '2026-10-03', 'status' => LogsheetStatus::Draft, 'machine_status' => MachineStatus::Ops]);
        $this->assertContains('09:00 Lokal 01', $this->dueAt('2026-10-05 09:10'));
    }

    public function test_only_an_operator_on_duty_is_reminded(): void
    {
        $this->assertNull($this->pending('2026-10-05 07:10'), 'before the shift');
        $this->assertNull($this->pending('2026-10-05 16:10'), 'after the shift');
        $this->assertNull(app(LogsheetReminders::class)->pendingFor($this->userWithRole(RoleName::KoordinatorK3, $this->unit), $this->at('2026-10-05 09:10')));
    }

    public function test_the_push_goes_once_per_hour_and_the_panel_is_shared(): void
    {
        $reminders = app(LogsheetReminders::class);

        // Each push also warns about the previous hour about to lock (user, 2026-12-22): 08:00 locks at 09:30.
        $this->assertSame(2, $reminders->run($this->at('2026-10-05 09:05')));
        $this->assertSame(0, $reminders->run($this->at('2026-10-05 09:25')));
        $this->assertSame(2, $reminders->run($this->at('2026-10-05 10:00')));
        $this->assertSame(4, $this->operator->notifications()->count());
        $this->assertEqualsCanonicalizing(
            ['Waktunya isi logsheet jam 09:00', 'Logsheet jam 08:00 segera terkunci pukul 09:30', 'Waktunya isi logsheet jam 10:00', 'Logsheet jam 09:00 segera terkunci pukul 10:30'],
            $this->operator->notifications()->get()->pluck('data.title')->all(),
        );

        Carbon::setTestNow($this->at('2026-10-05 09:10'));
        $this->actingAs($this->operator)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('logsheetAlert.items.0.machine', 'MIRRLEES #1'));
    }

    public function test_an_hour_about_to_lock_warns_to_fill_it_or_update_the_status_mesin(): void
    {
        // 09:55: 09:00 locks at 10:30 — not yet within the last 30 minutes.
        $this->assertNull($this->pending('2026-10-05 09:55')['closing']);

        // 10:05: 09:00 (Lokal 01 & Lokal 03) locks at 10:30; 10:00 is just due.
        $due = $this->pending('2026-10-05 10:05');
        $this->assertSame('Waktunya isi logsheet jam 10:00', $due['title']);
        $this->assertSame('Logsheet jam 09:00 segera terkunci pukul 10:30', $due['closing']['title']);
        $this->assertStringContainsString('2 lembar jam 09:00 belum diisi (MIRRLEES #1)', $due['closing']['message']);
        $this->assertStringContainsString('perbarui status mesin (RSH / FO / MO / PO / MB) bila mesin tidak beroperasi', $due['closing']['message']);
        $this->assertSame([false, true, true], array_column($due['items'], 'closing'));

        // One push for the new hour plus one warning per hour about to lock, each only once.
        $reminders = app(LogsheetReminders::class);
        $this->assertSame(2, $reminders->run($this->at('2026-10-05 10:05')));
        $this->assertSame(0, $reminders->run($this->at('2026-10-05 10:15')));
        $this->assertContains('Logsheet jam 09:00 segera terkunci pukul 10:30', $this->operator->notifications()->get()->pluck('data.title')->all());

        // A lembar that never locks (always_open) is not warned about.
        $template = $this->engine->logsheetTemplate;
        $sheets = $template->sheets;
        $sheets[1]['always_open'] = true;
        $template->update(['sheets' => $sheets]);
        $this->assertStringContainsString('1 lembar jam 09:00', $this->pending('2026-10-05 10:05')['closing']['message']);

        // Once the status mesin is updated (machine not operating) the warning is gone.
        OperatorLogsheet::query()->create(['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'log_date' => '2026-10-05', 'status' => LogsheetStatus::Draft, 'machine_status' => MachineStatus::Fo]);
        $this->assertNull($this->pending('2026-10-05 10:05'));
    }

    public function test_the_times_and_the_switch_follow_pengaturan_notifikasi(): void
    {
        // Built-in: at 10:05 the hour 09:00 (locks 10:30) is late and about to lock.
        $this->assertSame('09:00', $this->pending('2026-10-05 10:05')['closing']['slot']);

        $this->setReminder(ReminderSettings::LOGSHEET, ['late_after_minutes' => 70, 'closing_within_minutes' => 10]);
        $this->assertNull($this->pending('2026-10-05 10:05')['closing']);
        $this->assertFalse($this->pending('2026-10-05 10:05')['late']);
        $this->assertTrue($this->pending('2026-10-05 10:15')['late']);
        $this->assertSame('09:00', $this->pending('2026-10-05 10:21')['closing']['slot']);

        $this->setReminder(ReminderSettings::LOGSHEET, active: false);
        $this->assertNull($this->pending('2026-10-05 10:05'));
        $this->assertSame(0, app(LogsheetReminders::class)->run($this->at('2026-10-05 10:05')));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function pending(string $wita): ?array
    {
        return app(LogsheetReminders::class)->pendingFor($this->operator, $this->at($wita));
    }

    /**
     * @return list<string>
     */
    private function dueAt(string $wita): array
    {
        return array_map(fn (array $i): string => $i['slot'].' '.$i['sheet'], $this->pending($wita)['items'] ?? []);
    }

    private function at(string $wita): Carbon
    {
        return Carbon::parse($wita, PresenceRecorder::TIMEZONE)->utc();
    }
}
