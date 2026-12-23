<?php

namespace Tests\Feature\Operator;

use App\Enums\JamMesinJenis;
use App\Enums\MachineStatus;
use App\Enums\RoleName;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperasiJamMesin;
use App\Models\OperatorLogsheet;
use App\Models\Unit;
use App\Services\Dashboard\SuperAdminOversight;
use App\Services\Jadwal\JadwalRealisasiSync;
use App\Services\Monitoring\InputCompleteness;
use App\Services\Operasi\JamMesinSheet;
use App\Services\Operasi\LogsheetMachineHours;
use App\Services\Operator\MutasiMachineStatus;
use Database\Seeders\LogsheetParameterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use ReflectionMethod;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The last status mesin entered stays in effect until another one is entered
 * (user, 2026-12-23): the logsheet does not ask for it again every opening or
 * every day, and a machine on standby all day is not an empty logsheet.
 */
class LogsheetCarriedStatusTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Machine $running;

    private Machine $standby;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->seed(LogsheetParameterSeeder::class);
        $this->travelTo(Carbon::parse('2026-08-13 10:30', 'Asia/Makassar'));
        $this->unit = Unit::factory()->create(['is_active' => true]);
        // The standby machine comes first in the list.
        $this->standby = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => 'A Standby']);
        $this->running = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => 'B Jalan']);
    }

    /**
     * @param  array<string, string>  $slots
     */
    private function mark(Machine $machine, string $date, MachineStatus $status, array $slots, ?string $note = null): OperatorLogsheet
    {
        return OperatorLogsheet::factory()->create([
            'unit_id' => $machine->unit_id, 'engine_id' => $machine->id, 'log_date' => $date,
            'machine_status' => $status, 'slot_statuses' => $slots, 'machine_status_note' => $note,
        ]);
    }

    private function load(): int
    {
        return (int) LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->where('code', 'LOAD')->value('id');
    }

    /**
     * @return array<string, array<string, mixed>> "machine name|date" => finding
     */
    private function findings(string $from, string $to): array
    {
        $dates = [];
        for ($day = Carbon::parse($from, 'Asia/Makassar'); $day->lte(Carbon::parse($to, 'Asia/Makassar')); $day->addDay()) {
            $dates[] = $day->copy();
        }
        $build = new ReflectionMethod(SuperAdminOversight::class, 'buildLogsheetIssues');
        $issues = $build->invoke(app(SuperAdminOversight::class), Unit::query()->whereKey($this->unit->id)->get(), $dates, Carbon::now('Asia/Makassar'), null);

        return collect($issues['items'])->keyBy(fn (array $item): string => $item['machine_name'].'|'.$item['date'])->all();
    }

    public function test_the_logsheet_opens_with_the_last_status_of_the_days_before(): void
    {
        $this->mark($this->standby, '2026-08-10', MachineStatus::Rsh, ['08:00' => 'RSH'], 'Cadangan');
        $this->mark($this->running, '2026-08-12', MachineStatus::Ops, ['23:00' => 'OPS']);
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);

        // No status is unknown (null), so Langkah 1 does not come up; the running machine opens first.
        $this->actingAs($operator)->get(route('operator.logsheet.index', ['unit_id' => $this->unit->id]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('filters.engine_id', $this->running->id)
                ->where('machine_status.code', 'OPS')
                ->where('machine_statuses.0.code', 'RSH')
                ->where('machine_statuses.0.note', 'Cadangan')
                ->where('machine_statuses.1.code', 'OPS'));

        $this->actingAs($operator)->get(route('operator.logsheet.index', ['unit_id' => $this->unit->id, 'engine_id' => $this->standby->id]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('machine_status.code', 'RSH')
                ->where('machine_status.note', 'Cadangan')
                ->where('slot_status_at.09:00', 'RSH'));

        // Only read, never written: opening the page adds no logsheet.
        $this->assertSame(2, OperatorLogsheet::query()->count());

        // A machine never marked is still asked once.
        Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => 'C Baru']);
        $this->actingAs($operator)->get(route('operator.logsheet.index', ['unit_id' => $this->unit->id]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('status_required', true)->where('machine_statuses.2.code', null));
    }

    public function test_a_reviewer_sees_the_standby_status_and_a_running_machine_without_input_stays_unfilled(): void
    {
        $this->mark($this->standby, '2026-08-10', MachineStatus::Rsh, ['08:00' => 'RSH']);
        $this->mark($this->running, '2026-08-12', MachineStatus::Ops, ['23:00' => 'OPS']);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $this->unit))
            ->get(route('operator.logsheet.index', ['unit_id' => $this->unit->id, 'log_date' => '2026-08-13']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('machine_statuses.0.code', 'RSH')
                ->where('machine_statuses.1.code', null)
                // The table counts the standby machine as reported on the 12th.
                ->where('review_table.rows.0.log_date', '2026-08-12')
                ->where('review_table.rows.0.reported_machines', 2)
                ->where('review_table.rows.0.stopped_breakdown.RSH', 1));
    }

    public function test_a_machine_left_standby_takes_no_reading_until_it_is_marked_ops_again(): void
    {
        $this->mark($this->standby, '2026-08-10', MachineStatus::Rsh, ['08:00' => 'RSH']);
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $target = ['unit_id' => $this->unit->id, 'engine_id' => $this->standby->id, 'log_date' => '2026-08-13'];
        $hour = $target + ['time_slot' => '10:00', 'values' => ['p_'.$this->load() => '250']];

        $this->actingAs($operator)->post(route('operator.logsheet.store'), $hour)->assertSessionHasErrors('machine_status');
        $this->assertSame(1, OperatorLogsheet::query()->count());

        $this->actingAs($operator)->post(route('operator.logsheet.status'), $target + ['machine_status' => 'OPS'])->assertSessionHasNoErrors();
        $this->actingAs($operator)->post(route('operator.logsheet.store'), $hour)->assertSessionHasNoErrors();
        $this->assertSame(1, OperatorLogsheet::query()->whereDate('log_date', '2026-08-13')->sole()->readings()->count());
    }

    public function test_standby_all_day_is_not_a_finding_but_a_running_machine_without_input_is(): void
    {
        $this->mark($this->standby, '2026-08-10', MachineStatus::Rsh, ['08:00' => 'RSH']);
        $this->mark($this->running, '2026-08-10', MachineStatus::Ops, ['08:00' => 'OPS']);

        $findings = $this->findings('2026-08-11', '2026-08-12');
        $this->assertSame(['B Jalan|2026-08-12', 'B Jalan|2026-08-11'], array_keys($findings));
        $this->assertSame('tidak_input_tanpa_status', $findings['B Jalan|2026-08-12']['issue_type']);
        $this->assertSame('OPS', $findings['B Jalan|2026-08-12']['last_known_status']);

        // Back to OPS at 20:00 on the 12th: only the hours from then on are owed, not the standby ones.
        $this->mark($this->standby, '2026-08-12', MachineStatus::Ops, ['20:00' => 'OPS']);
        $findings = $this->findings('2026-08-11', '2026-08-12');
        $this->assertArrayNotHasKey('A Standby|2026-08-11', $findings);
        $this->assertSame(['20:00', '21:00', '22:00', '23:00', '24:00'], $findings['A Standby|2026-08-12']['missing_slots_sample']);

        // A machine never marked is still reported.
        Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => 'C Baru']);
        $this->assertSame('tidak_input_tanpa_status', $this->findings('2026-08-12', '2026-08-12')['C Baru|2026-08-12']['issue_type']);
    }

    public function test_a_lembar_filled_while_standby_is_still_owed(): void
    {
        $template = LogsheetTemplate::query()->create([
            'code' => 'uji-ccr', 'name' => 'Uji CCR', 'is_default' => false, 'time_slots' => ['08:00', '09:00', '10:00'],
            'sheets' => [
                ['key' => 'lokal', 'name' => 'Lokal', 'slots' => ['08:00', '10:00']],
                ['key' => 'ccr-02', 'name' => 'CCR 2', 'slots' => ['09:00'], 'fill_statuses' => ['RSH']],
            ],
        ]);
        $this->standby->update(['logsheet_template_id' => $template->id]);
        $this->mark($this->standby, '2026-08-10', MachineStatus::Rsh, ['08:00' => 'RSH']);

        $finding = $this->findings('2026-08-12', '2026-08-12')['A Standby|2026-08-12'];
        $this->assertSame(['09:00'], $finding['missing_slots_sample']);
        $this->assertSame('Lembar Standby Belum Diisi', $finding['issue_label']);

        // Out for a fault: that lembar is not filled either.
        $this->mark($this->standby, '2026-08-11', MachineStatus::Fo, ['08:00' => 'FO']);
        $this->assertArrayNotHasKey('A Standby|2026-08-12', $this->findings('2026-08-12', '2026-08-12'));
    }

    public function test_carried_days_follow_every_change_and_never_reach_the_future(): void
    {
        $this->mark($this->standby, '2026-08-09', MachineStatus::Rsh, ['08:00' => 'RSH']);
        $this->mark($this->standby, '2026-08-11', MachineStatus::Fo, ['08:00' => 'FO']);

        $days = app(LogsheetMachineHours::class)->carriedDays([$this->standby->id, $this->running->id], '2026-08-09', '2026-08-15');
        $this->assertSame(
            ['2026-08-10' => MachineStatus::Rsh, '2026-08-12' => MachineStatus::Fo, '2026-08-13' => MachineStatus::Fo],
            $days['resting'][$this->standby->id],
        );
        $this->assertNull($days['before'][$this->standby->id]['2026-08-09']);
        $this->assertSame(MachineStatus::Rsh, $days['before'][$this->standby->id]['2026-08-11']);
        $this->assertArrayNotHasKey($this->running->id, $days['resting']);
        $this->assertSame(['before' => [], 'resting' => []], app(LogsheetMachineHours::class)->carriedDays([], '2026-08-09', '2026-08-15'));
    }

    public function test_jam_pembangkit_counts_the_standby_days_and_keeps_typed_hours(): void
    {
        $this->mark($this->standby, '2026-08-10', MachineStatus::Rsh, ['00:00' => 'RSH']);
        $this->mark($this->running, '2026-08-10', MachineStatus::Ops, ['00:00' => 'OPS']);
        OperasiJamMesin::query()->create([
            'unit_id' => $this->unit->id, 'jenis' => JamMesinJenis::Pemeliharaan, 'month' => 8, 'year' => 2026,
            'readings' => [$this->standby->id => ['12' => 24]], 'totals_by_machine' => [], 'grand_total' => 24,
        ]);

        $jam = app(JamMesinSheet::class);
        $machines = $jam->machines($this->unit);
        $standby = $jam->readings($this->unit, JamMesinJenis::Standby, 8, 2026, $machines);
        // The 10th recorded, the 11th and 13th carried; the 12th was typed as pemeliharaan and stays so.
        $this->assertSame([10 => 24.0, 11 => 24.0, 13 => 24.0], $standby[$this->standby->id]);
        $this->assertSame([12 => 24.0], $jam->readings($this->unit, JamMesinJenis::Pemeliharaan, 8, 2026, $machines)[$this->standby->id]);
        // A running machine without input gets no hours made up.
        $this->assertSame([10 => 24.0], $jam->readings($this->unit, JamMesinJenis::Operasi, 8, 2026, $machines)[$this->running->id]);
    }

    public function test_the_mutasi_the_completeness_and_the_jadwal_read_the_last_status(): void
    {
        $this->mark($this->standby, '2026-08-10', MachineStatus::Rsh, ['08:00' => 'RSH'], 'Cadangan');
        $this->mark($this->running, '2026-08-10', MachineStatus::Ops, ['08:00' => 'OPS']);

        $mutasi = app(MutasiMachineStatus::class);
        foreach ([$mutasi->forShift($this->unit->id, '2026-08-12', 'pagi'), $mutasi->forDate($this->unit->id, '2026-08-12')] as $statuses) {
            $this->assertSame([$this->standby->id], array_keys($statuses));
            $this->assertSame('RSH', $statuses[$this->standby->id]['code']);
            $this->assertSame('Cadangan', $statuses[$this->standby->id]['note']);
        }

        $resting = new ReflectionMethod(InputCompleteness::class, 'restingDays');
        $days = $resting->invoke(app(InputCompleteness::class), [$this->unit->id], Carbon::parse('2026-08-01'), Carbon::parse('2026-08-31'));
        $this->assertCount(3, $days[$this->unit->id]);

        // The Logsheet row of the Jadwal: done on a day only when every machine stood by.
        $jadwal = new ReflectionMethod(JadwalRealisasiSync::class, 'restingLogsheetDays');
        $this->assertSame([], $jadwal->invoke(app(JadwalRealisasiSync::class), $this->unit->id, 2026, 8));
        $this->mark($this->running, '2026-08-11', MachineStatus::Po, ['08:00' => 'PO']);
        $this->assertSame([12, 13], $jadwal->invoke(app(JadwalRealisasiSync::class), $this->unit->id, 2026, 8));
    }
}
