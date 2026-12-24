<?php

namespace Tests\Feature\Operator;

use App\Enums\JamMesinJenis;
use App\Enums\MachineStatus;
use App\Enums\MesinHarianJenis;
use App\Enums\RoleName;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperasiJamMesin;
use App\Models\OperatorLogsheet;
use App\Models\Unit;
use App\Services\Operasi\JamMesinSheet;
use App\Services\Operasi\LogsheetMachineHours;
use App\Services\Operasi\MesinHarianSheet;
use Database\Seeders\LogsheetParameterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Status mesin per jam on the logsheet (user, 2026-12-09): picked on every
 * save, it fills Jam Pembangkit (24 jam per day) and Jumlah Kali Gangguan.
 */
class LogsheetSlotStatusTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Machine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->seed(LogsheetParameterSeeder::class);
        $this->travelTo(Carbon::parse('2026-08-10 00:30', 'Asia/Makassar'));
        $this->unit = Unit::factory()->create();
        $this->engine = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true]);
    }

    /**
     * @return array<string, int|string>
     */
    private function period(): array
    {
        return ['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'log_date' => '2026-08-10'];
    }

    private function loadParameter(): int
    {
        return (int) LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->where('code', 'LOAD')->value('id');
    }

    /**
     * @param  array<string, string>  $statuses
     */
    private function sheetOn(string $date, array $statuses): OperatorLogsheet
    {
        return OperatorLogsheet::factory()->create([
            'unit_id' => $this->unit->id,
            'engine_id' => $this->engine->id,
            'log_date' => $date,
            'slot_statuses' => $statuses,
        ]);
    }

    public function test_the_status_in_effect_at_each_hour_follows_the_recorded_times(): void
    {
        $this->assertNull(LogsheetMachineHours::statusAt([], null, '01:00'));
        // Before the first record: carried from the day before, else the first one of the day.
        $this->assertSame(MachineStatus::Ops, LogsheetMachineHours::statusAt(['07:57' => 'OPS'], null, '01:00'));
        $this->assertSame(MachineStatus::Rsh, LogsheetMachineHours::statusAt(['07:57' => 'OPS'], MachineStatus::Rsh, '07:00'));
        $this->assertSame(MachineStatus::Ops, LogsheetMachineHours::statusAt(['07:57' => 'OPS'], MachineStatus::Rsh, '08:00'));
        $this->assertSame(MachineStatus::Fo, LogsheetMachineHours::statusAt(['05:00' => 'OPS', '20:00' => 'FO'], null, '24:00'));

        // The page sends it per hour: the 9th ended in FO, the 10th ran from 05:00.
        $this->sheetOn('2026-08-09', ['01:00' => 'OPS', '20:00' => 'FO']);
        $this->sheetOn('2026-08-10', ['05:00' => 'OPS']);
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);
        $this->actingAs($tl)->get(route('operator.logsheet.index', $this->period()))
            ->assertInertia(fn ($page) => $page
                ->where('slot_status_at.01:00', 'FO')
                ->where('slot_status_at.04:00', 'FO')
                ->where('slot_status_at.05:00', 'OPS')
                ->where('slot_status_at.24:00', 'OPS'));
    }

    public function test_a_corrector_re_marks_past_empty_hours_and_fills_the_hours_the_machine_ran(): void
    {
        // A past day left "OPS" all day though the machine stood by until 03:00 (user, 2026-12-21).
        $sheet = $this->sheetOn('2026-08-09', ['01:00' => 'OPS']);
        $load = $this->loadParameter();
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);
        $day = ['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'log_date' => '2026-08-09'];

        $this->actingAs($tl)->post(route('operator.logsheet.sheet'), $day + [
            'sheet' => ['01:00' => [], '02:00' => [], '03:00' => ['p_'.$load => '300']],
            'statuses' => ['01:00' => 'RSH', '02:00' => 'RSH', '03:00' => 'OPS'],
        ])->assertSessionHasNoErrors();

        $sheet->refresh();
        $this->assertSame(['01:00' => 'RSH', '02:00' => 'RSH', '03:00' => 'OPS'], $sheet->slot_statuses);
        $this->assertSame(MachineStatus::Ops, $sheet->machine_status);
        $this->assertSame(['03:00'], $sheet->readings()->pluck('time_slot')->map(fn ($t): string => substr((string) $t, 0, 5))->all());

        // A whole day marked RSH afterwards (machine not running): saved although the day is not OPS.
        $this->actingAs($tl)->post(route('operator.logsheet.sheet'), $day + [
            'sheet' => ['04:00' => [], '24:00' => []],
            'statuses' => ['04:00' => 'RSH', '24:00' => 'RSH'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(MachineStatus::Rsh, $sheet->fresh()->machine_status);
        $this->assertSame(1, $sheet->readings()->count(), 'readings of a stopped hour are kept');
        $this->actingAs($tl)->get(route('operator.logsheet.index', $day))
            ->assertInertia(fn ($page) => $page->where('slot_status_at.02:00', 'RSH')->where('slot_status_at.03:00', 'OPS')->where('slot_status_at.12:00', 'RSH'));

        // An operator cannot change a past hour.
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $day + [
            'sheet' => ['05:00' => []], 'statuses' => ['05:00' => 'FO'],
        ])->assertSessionHasErrors('sheet');
    }

    public function test_each_saved_hour_records_its_status_and_a_stop_keeps_the_readings(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $load = $this->loadParameter();

        $this->actingAs($operator)->post(route('operator.logsheet.store'), $this->period() + [
            'time_slot' => '01:00', 'machine_status' => 'OPS', 'values' => ['p_'.$load => '250'],
        ])->assertSessionHasNoErrors();

        // FO at 02:00: what is typed is not saved, the 01:00 reading stays, the day is FO.
        $this->actingAs($operator)->post(route('operator.logsheet.store'), $this->period() + [
            'time_slot' => '02:00', 'machine_status' => 'FO', 'machine_status_note' => 'Trip', 'values' => ['p_'.$load => '999'],
        ])->assertSessionHasNoErrors();

        $sheet = OperatorLogsheet::query()->sole();
        $this->assertSame(['01:00' => 'OPS', '02:00' => 'FO'], $sheet->slot_statuses);
        $this->assertSame(MachineStatus::Fo, $sheet->machine_status);
        $this->assertSame('Trip', $sheet->machine_status_note);
        $this->assertSame(1, $sheet->readings()->count());

        // Picking OPS for the next hour opens the machine again without the status bar.
        $this->actingAs($operator)->post(route('operator.logsheet.store'), $this->period() + [
            'time_slot' => '03:00', 'machine_status' => 'OPS', 'values' => ['p_'.$load => '240'],
        ])->assertSessionHasNoErrors();

        $sheet->refresh();
        $this->assertSame(MachineStatus::Ops, $sheet->machine_status);
        $this->assertNull($sheet->machine_status_note);
        $this->assertSame(2, $sheet->readings()->count());

        $this->actingAs($operator)->get(route('operator.logsheet.index', $this->period()))
            ->assertInertia(fn ($page) => $page
                ->where('slot_statuses', ['01:00' => 'OPS', '02:00' => 'FO', '03:00' => 'OPS'])
                ->where('machine_status.code', 'OPS'));
    }

    public function test_a_save_without_a_status_still_works_as_before_and_counts_as_ops(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);

        $this->actingAs($operator)->post(route('operator.logsheet.store'), $this->period() + [
            'time_slot' => '01:00', 'values' => ['p_'.$this->loadParameter() => '250'],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['01:00' => 'OPS'], OperatorLogsheet::query()->sole()->slot_statuses);

        $this->actingAs($operator)->post(route('operator.logsheet.store'), $this->period() + [
            'time_slot' => '02:00', 'machine_status' => 'XX', 'values' => [],
        ])->assertSessionHasErrors('machine_status');
    }

    public function test_the_desktop_sheet_saves_a_status_per_hour_and_readings_only_while_ops(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $load = $this->loadParameter();

        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $this->period() + [
            'sheet' => ['01:00' => ['p_'.$load => '250'], '02:00' => ['p_'.$load => '999'], '03:00' => []],
            'statuses' => ['01:00' => 'OPS', '02:00' => 'MO', '03:00' => 'MO'],
        ])->assertSessionHasNoErrors();

        $sheet = OperatorLogsheet::query()->sole();
        $this->assertSame(['01:00' => 'OPS', '02:00' => 'MO', '03:00' => 'MO'], $sheet->slot_statuses);
        $this->assertSame(MachineStatus::Mo, $sheet->machine_status);
        $this->assertSame(['01:00'], $sheet->readings()->pluck('time_slot')->unique()->values()->all());

        // Hours sent without a status are refused while the machine is stopped (as before).
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $this->period() + [
            'sheet' => ['04:00' => ['p_'.$load => '260']],
        ])->assertSessionHasErrors('machine_status');

        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $this->period() + [
            'sheet' => ['04:00' => ['p_'.$load => '260']], 'statuses' => ['04:00' => 'ZZ'],
        ])->assertSessionHasErrors('statuses.04:00');
    }

    public function test_marking_the_status_today_records_the_minute_of_the_change(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $this->travelTo(Carbon::parse('2026-08-10 13:34', 'Asia/Makassar'));

        $this->actingAs($operator)->post(route('operator.logsheet.status'), $this->period() + ['machine_status' => 'FO'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['13:34' => 'FO'], OperatorLogsheet::query()->sole()->slot_statuses);

        // A past date has no time to record: only the day's status changes.
        $this->actingAs($operator)->post(route('operator.logsheet.status'), ['log_date' => '2026-08-09'] + $this->period())
            ->assertSessionHasErrors('machine_status');
        $this->actingAs($operator)->post(route('operator.logsheet.status'), ['machine_status' => 'RSH'] + ['log_date' => '2026-08-09'] + $this->period())
            ->assertSessionHasNoErrors();
        $this->assertNull(OperatorLogsheet::query()->whereDate('log_date', '2026-08-09')->sole()->slot_statuses);
    }

    public function test_the_hours_of_a_day_add_up_to_exactly_24_and_count_each_trip(): void
    {
        // Running, trip at 13:34, back at 15:00: 86 minutes FO, the rest OPS.
        $day = LogsheetMachineHours::day(['01:00' => 'OPS', '13:34' => 'FO', '15:00' => 'OPS'], MachineStatus::Ops);
        $this->assertSame(['OPS' => 1354, 'FO' => 86], $day['minutes']);
        $this->assertSame(1, $day['gangguan']);
        $this->assertSame(MachineStatus::Ops, $day['last']);

        $hours = LogsheetMachineHours::hours($day['minutes']);
        $this->assertSame(['operasi' => 22.57, 'gangguan' => 1.43], $hours);
        $this->assertSame(24.0, round(array_sum($hours), 2));

        // Three FO starts in a day are three gangguan; FO → FO is the same one.
        $day = LogsheetMachineHours::day(['02:00' => 'FO', '03:00' => 'FO', '04:00' => 'OPS', '10:00' => 'FO', '11:00' => 'OPS', '20:00' => 'FO'], MachineStatus::Ops);
        $this->assertSame(3, $day['gangguan']);
        $this->assertSame(['OPS' => 120 + 360 + 540, 'FO' => 120 + 60 + 240], $day['minutes']);

        // An FO carried from the day before is not counted again; with nothing before, it is.
        $this->assertSame(0, LogsheetMachineHours::day(['08:00' => 'FO'], MachineStatus::Fo)['gangguan']);
        $this->assertSame(1, LogsheetMachineHours::day(['08:00' => 'FO'], null)['gangguan']);

        // Thirds of an hour still make 24.00 (largest remainder), every status in its column.
        $hours = LogsheetMachineHours::hours(['OPS' => 480, 'PO' => 20, 'MO' => 20, 'FO' => 20, 'RSH' => 880, 'MB' => 20]);
        $this->assertSame(24.0, round(array_sum($hours), 2));
        $this->assertSame(8.0, $hours['operasi']);
        $this->assertEqualsWithDelta(15.0, $hours['standby'], 0.011);
        $this->assertSame(JamMesinJenis::Standby, MachineStatus::Mb->jamMesinJenis());
    }

    public function test_jam_pembangkit_and_kali_gangguan_fill_from_the_logsheet_across_days(): void
    {
        // 9 Aug: running, trip at 20:00 and still down at midnight. 10 Aug: back at 08:00.
        $this->sheetOn('2026-08-09', ['01:00' => 'OPS', '20:00' => 'FO']);
        $this->sheetOn('2026-08-10', ['08:00' => 'OPS', '24:00' => 'OPS']);
        $machines = [['id' => $this->engine->id, 'name' => $this->engine->name]];

        $jam = app(JamMesinSheet::class);
        $this->assertSame([9 => 20.0, 10 => 16.0], $jam->readings($this->unit, JamMesinJenis::Operasi, 8, 2026, $machines)[$this->engine->id]);
        $this->assertSame([9 => 4.0, 10 => 8.0], $jam->readings($this->unit, JamMesinJenis::Gangguan, 8, 2026, $machines)[$this->engine->id]);
        $this->assertSame([], $jam->readings($this->unit, JamMesinJenis::Standby, 8, 2026, $machines));
        $siap = $jam->siapOperasi($this->unit, 8, 2026, $machines);
        $this->assertSame(0.0, $siap['readings'][$this->engine->id][9]);
        $this->assertSame(24.0, $siap['readings'][$this->engine->id][11]);

        // One trip, on the 9th — the 10th only continues it.
        $this->assertSame([9 => 1.0], app(MesinHarianSheet::class)->readingsOf(MesinHarianJenis::KaliGangguan, $this->unit, 8, 2026, $machines)[$this->engine->id]);
    }

    public function test_the_jam_pembangkit_page_fills_logsheet_days_and_takes_a_correction_of_24_hours(): void
    {
        $statuses = ['01:00' => 'OPS', '12:00' => 'PO'];
        $this->sheetOn('2026-08-10', $statuses);
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);
        $period = ['unit_id' => $this->unit->id, 'month' => 8, 'year' => 2026];
        // A fresh service every time: the hours of the logsheet are kept for the length of one request.
        $hoursOnTheTenth = fn (): array => array_filter(array_map(
            fn (JamMesinJenis $jenis): ?float => app(JamMesinSheet::class)->readings($this->unit, $jenis, 8, 2026, [['id' => $this->engine->id]])[$this->engine->id][10] ?? null,
            array_column(JamMesinJenis::cases(), null, 'value'),
        ));

        $this->actingAs($tl)->get(route('operasi.pengusahaan.jam-pembangkit.index', $period))
            ->assertInertia(fn ($page) => $page
                ->where("from_logsheet.{$this->engine->id}.10", true)
                ->where("readings.operasi.{$this->engine->id}.10", 12)
                ->where("readings.pemeliharaan.{$this->engine->id}.10", 12));

        // Hours typed over a logsheet day must make 24 like any other day; nothing is saved otherwise.
        $this->actingAs($tl)->post(route('operasi.pengusahaan.jam-pembangkit.store'), $period + [
            'readings' => [
                'operasi' => [$this->engine->id => ['10' => 5, '11' => 24]],
                'gangguan' => [$this->engine->id => ['10' => 3]],
            ],
        ])->assertSessionHasErrors("readings.operasi.{$this->engine->id}.10");
        $this->assertSame(0, OperasiJamMesin::query()->count());

        // Saved as filled in by the logsheet: the day keeps following the logsheet.
        $this->actingAs($tl)->post(route('operasi.pengusahaan.jam-pembangkit.store'), $period + [
            'readings' => [
                'operasi' => [$this->engine->id => ['10' => 12, '11' => 24]],
                'pemeliharaan' => [$this->engine->id => ['10' => 12]],
            ],
        ])->assertSessionHasNoErrors();
        $this->assertEquals([10 => 12, 11 => 24], OperasiJamMesin::query()->where('jenis', JamMesinJenis::Operasi)->sole()->readings[$this->engine->id]);
        $logsheet = OperatorLogsheet::query()->sole();
        $logsheet->update(['slot_statuses' => ['01:00' => 'OPS', '18:00' => 'PO']]);
        $this->assertSame(['operasi' => 18.0, 'pemeliharaan' => 6.0], $hoursOnTheTenth());

        // A correction of 24 jam stays, whatever the logsheet says afterwards, and never changes the logsheet.
        $this->actingAs($tl)->post(route('operasi.pengusahaan.jam-pembangkit.store'), $period + [
            'readings' => [
                'operasi' => [$this->engine->id => ['10' => 20, '11' => 24]],
                'gangguan' => [$this->engine->id => ['10' => 4]],
            ],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['operasi' => 20.0, 'gangguan' => 4.0], $hoursOnTheTenth());
        $this->assertSame(['01:00' => 'OPS', '18:00' => 'PO'], $logsheet->fresh()->slot_statuses);
        $logsheet->update(['slot_statuses' => $statuses]);
        $this->assertSame(['operasi' => 20.0, 'gangguan' => 4.0], $hoursOnTheTenth());

        $this->actingAs($tl)->post(route('operasi.pengusahaan.jam-pembangkit.store'), $period + [
            'readings' => ['operasi' => [$this->engine->id => ['12' => 20]]],
        ])->assertSessionHasErrors("readings.operasi.{$this->engine->id}.12");
    }

    public function test_the_page_lists_every_machine_status_of_the_day_starting_unpicked(): void
    {
        $second = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => 'ZZ Mesin']);
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);

        $this->actingAs($operator)->get(route('operator.logsheet.index', $this->period()))
            ->assertInertia(fn ($page) => $page
                ->where('status_required', true)
                ->has('machine_statuses', 2)
                ->where('machine_statuses.0.code', null)
                ->where('machine_statuses.1.code', null));

        // One tap per machine on the list: saved silently (no toast), listed at once.
        $this->actingAs($operator)->post(route('operator.logsheet.status'), $this->period() + ['machine_status' => 'OPS', 'silent' => true])
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('inertia.flash_data');
        $this->actingAs($operator)->post(route('operator.logsheet.status'), ['engine_id' => $second->id, 'machine_status' => 'RSH', 'silent' => true] + $this->period())
            ->assertSessionHasNoErrors();

        $this->actingAs($operator)->get(route('operator.logsheet.index', $this->period()))
            ->assertInertia(fn ($page) => $page
                ->where('machine_statuses.0.code', 'OPS')
                ->where('machine_statuses.1.code', 'RSH')
                ->where('machine_statuses.1.label', 'Reserve Shutdown'));

        // A past date is not asked again; viewers never are.
        $this->actingAs($operator)->get(route('operator.logsheet.index', ['log_date' => '2026-08-09'] + $this->period()))
            ->assertInertia(fn ($page) => $page->where('status_required', false));
        $this->actingAs($this->userWithRole(RoleName::ManagerUp))->get(route('operator.logsheet.index', $this->period()))
            ->assertInertia(fn ($page) => $page->where('status_required', false));
    }
}
