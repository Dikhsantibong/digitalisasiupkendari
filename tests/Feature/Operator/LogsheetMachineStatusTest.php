<?php

namespace Tests\Feature\Operator;

use App\Enums\MachineStatus;
use App\Enums\RoleName;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\Unit;
use Database\Seeders\LogsheetParameterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Status mesin on the logsheet (user, 2026-12-02): OPS / RSH / FO / MO / PO /
 * MB per machine per day for every lembar; readings only while OPS.
 */
class LogsheetMachineStatusTest extends TestCase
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

    public function test_a_sheet_without_a_status_is_ops_and_fills_as_before(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $load = LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->where('code', 'LOAD')->value('id');

        $this->actingAs($operator)->get(route('operator.logsheet.index', $this->period()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('machine_status.code', 'OPS')
                ->has('machine_status.options', 6)
                ->where('can_write', true));

        $this->actingAs($operator)->post(route('operator.logsheet.store'), $this->period() + [
            'time_slot' => '01:00', 'values' => ['p_'.$load => '250'],
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, OperatorLogsheet::query()->sole()->readings()->count());
    }

    public function test_a_stopped_machine_locks_every_save_and_back_to_ops_reopens_it(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $load = LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->where('code', 'LOAD')->value('id');

        // A reading made before the stop is kept.
        $this->actingAs($operator)->post(route('operator.logsheet.store'), $this->period() + [
            'time_slot' => '01:00', 'values' => ['p_'.$load => '250'],
        ])->assertSessionHasNoErrors();

        $this->actingAs($operator)->post(route('operator.logsheet.status'), $this->period() + [
            'machine_status' => 'FO', 'machine_status_note' => 'Trip jam 01:30',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $sheet = OperatorLogsheet::query()->sole();
        $this->assertSame(MachineStatus::Fo, $sheet->machine_status);
        $this->assertSame('Trip jam 01:30', $sheet->machine_status_note);
        $this->assertSame(1, $sheet->readings()->count(), 'Typed readings stay.');

        // Both save routes are refused while not OPS.
        $this->actingAs($operator)->post(route('operator.logsheet.store'), $this->period() + [
            'time_slot' => '02:00', 'values' => ['p_'.$load => '260'],
        ])->assertSessionHasErrors('machine_status');
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $this->period() + [
            'sheet' => ['02:00' => ['p_'.$load => '260']],
        ])->assertSessionHasErrors('machine_status');
        $this->assertSame(1, $sheet->readings()->count());

        $this->actingAs($operator)->get(route('operator.logsheet.index', $this->period()))
            ->assertInertia(fn ($page) => $page
                ->where('machine_status.code', 'FO')
                ->where('machine_status.label', 'Forced Outage')
                ->where('machine_status.note', 'Trip jam 01:30')
                // The permission stays; the page locks the readings itself.
                ->where('can_write', true));

        // Back to OPS: the note is cleared and the hours fill again.
        $this->actingAs($operator)->post(route('operator.logsheet.status'), $this->period() + ['machine_status' => 'OPS'])
            ->assertSessionHasNoErrors();
        $this->assertSame(MachineStatus::Ops, $sheet->fresh()->machine_status);
        $this->assertNull($sheet->fresh()->machine_status_note);

        $this->actingAs($operator)->post(route('operator.logsheet.store'), $this->period() + [
            'time_slot' => '02:00', 'values' => ['p_'.$load => '260'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, $sheet->readings()->count());
    }

    public function test_the_status_applies_to_every_lembar_of_the_machine_that_day(): void
    {
        $template = LogsheetTemplate::query()->create([
            'code' => 'dua-lembar', 'name' => 'Dua Lembar', 'is_default' => false,
            'sheets' => [
                ['key' => 'lokal-01', 'name' => 'Lokal 01', 'interval' => 'Setiap Jam', 'slots' => ['01:00', '02:00']],
                ['key' => 'lokal-02', 'name' => 'Lokal 02', 'interval' => 'Setiap Jam', 'slots' => ['01:00', '02:00']],
            ],
        ]);
        $first = LogsheetParameter::factory()->create(['template_id' => $template->id, 'sheet_key' => 'lokal-01', 'code' => 'A1', 'input_type' => 'number', 'is_active' => true]);
        $second = LogsheetParameter::factory()->create(['template_id' => $template->id, 'sheet_key' => 'lokal-02', 'code' => 'B1', 'input_type' => 'number', 'is_active' => true]);
        $this->engine->update(['logsheet_template_id' => $template->id]);
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);

        // Marked once (from any lembar)…
        $this->actingAs($operator)->post(route('operator.logsheet.status'), $this->period() + ['machine_status' => 'MO'])
            ->assertSessionHasNoErrors();

        // …every lembar is locked and labelled.
        foreach (['lokal-01' => $first, 'lokal-02' => $second] as $lembar => $parameter) {
            $this->actingAs($operator)->post(route('operator.logsheet.store'), $this->period() + [
                'lembar' => $lembar, 'time_slot' => '01:00', 'values' => ['p_'.$parameter->id => '5'],
            ])->assertSessionHasErrors('machine_status');

            $this->actingAs($operator)->get(route('operator.logsheet.index', $this->period() + ['lembar' => $lembar]))
                ->assertInertia(fn ($page) => $page->where('machine_status.code', 'MO'));
        }
    }

    public function test_langkah_1_saves_every_confirmed_status_at_once(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $second = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true]);
        $this->travelTo(Carbon::parse('2026-08-10 07:45', 'Asia/Makassar'));

        $this->actingAs($operator)->post(route('operator.logsheet.statuses'), [
            'log_date' => '2026-08-10',
            'machines' => [
                ['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'machine_status' => 'OPS'],
                ['unit_id' => $this->unit->id, 'engine_id' => $second->id, 'machine_status' => 'RSH'],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.toast.message', 'Status 2 mesin tersimpan — 1 mesin OPS siap diisi logsheetnya.');

        $sheets = OperatorLogsheet::query()->get()->keyBy('engine_id');
        $this->assertCount(2, $sheets);
        $this->assertSame(MachineStatus::Ops, $sheets[$this->engine->id]->machine_status);
        $this->assertSame(MachineStatus::Rsh, $sheets[$second->id]->machine_status);
        // Recorded at this minute, like a single tap.
        $this->assertSame(['07:45' => 'RSH'], $sheets[$second->id]->slot_statuses);
        $this->assertSame($operator->id, $sheets[$second->id]->input_by);
    }

    public function test_langkah_1_saves_only_the_changed_machines_of_the_phone_with_their_note(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $standby = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true]);
        OperatorLogsheet::factory()->create([
            'unit_id' => $this->unit->id, 'engine_id' => $standby->id, 'log_date' => '2026-08-09',
            'machine_status' => MachineStatus::Rsh, 'slot_statuses' => ['08:00' => 'RSH'], 'machine_status_note' => 'Cadangan',
        ]);
        $this->travelTo(Carbon::parse('2026-08-10 07:45', 'Asia/Makassar'));

        // The phone sends the machine that changed; the other keeps its last status and reason.
        $this->actingAs($operator)->post(route('operator.logsheet.statuses'), [
            'log_date' => '2026-08-10',
            'machines' => [['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'machine_status' => 'FO', 'machine_status_note' => ' Trip jam 07:30 ']],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $marked = OperatorLogsheet::query()->whereDate('log_date', '2026-08-10')->sole();
        $this->assertSame($this->engine->id, $marked->engine_id);
        $this->assertSame(MachineStatus::Fo, $marked->machine_status);
        $this->assertSame('Trip jam 07:30', $marked->machine_status_note);
        $statuses = collect($this->actingAs($operator)->get(route('operator.logsheet.index', ['unit_id' => $this->unit->id]))->viewData('page')['props']['machine_statuses'])->keyBy('id');
        $this->assertSame(['FO', 'Trip jam 07:30'], [$statuses[$this->engine->id]['code'], $statuses[$this->engine->id]['note']]);
        $this->assertSame(['RSH', 'Cadangan'], [$statuses[$standby->id]['code'], $statuses[$standby->id]['note']]);

        // The desktop sends every machine without notes: an unchanged status keeps its reason…
        $send = fn (string $engine, string $standbyStatus) => $this->actingAs($operator)->post(route('operator.logsheet.statuses'), [
            'log_date' => '2026-08-10',
            'machines' => [
                ['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'machine_status' => $engine],
                ['unit_id' => $this->unit->id, 'engine_id' => $standby->id, 'machine_status' => $standbyStatus],
            ],
        ])->assertSessionHasNoErrors();
        $note = fn (Machine $machine): ?string => OperatorLogsheet::query()->where('engine_id', $machine->id)->whereDate('log_date', '2026-08-10')->sole()->machine_status_note;

        $send('FO', 'RSH');
        $this->assertSame('Trip jam 07:30', $note($this->engine));
        $this->assertSame('Cadangan', $note($standby));

        // …another status drops it.
        $send('OPS', 'MO');
        $this->assertNull($note($this->engine));
        $this->assertNull($note($standby));

        $this->actingAs($operator)->post(route('operator.logsheet.statuses'), [
            'log_date' => '2026-08-10',
            'machines' => [['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'machine_status' => 'FO', 'machine_status_note' => str_repeat('a', 256)]],
        ])->assertSessionHasErrors('machines.0.machine_status_note');
    }

    public function test_langkah_1_at_once_is_all_or_nothing_and_refuses_other_units_and_readers(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $otherUnit = Unit::factory()->create();
        $foreign = Machine::factory()->create(['unit_id' => $otherUnit->id, 'is_active' => true]);

        // A machine of a unit the operator cannot open: refused, nothing saved.
        $this->actingAs($operator)->post(route('operator.logsheet.statuses'), [
            'log_date' => '2026-08-10',
            'machines' => [
                ['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'machine_status' => 'FO'],
                ['unit_id' => $otherUnit->id, 'engine_id' => $foreign->id, 'machine_status' => 'FO'],
            ],
        ])->assertForbidden();
        $this->assertSame(0, OperatorLogsheet::query()->count());

        // A machine of another unit sent under this unit: not found.
        $this->actingAs($operator)->post(route('operator.logsheet.statuses'), [
            'log_date' => '2026-08-10',
            'machines' => [['unit_id' => $this->unit->id, 'engine_id' => $foreign->id, 'machine_status' => 'FO']],
        ])->assertNotFound();

        // Every machine needs a valid status; an empty list is refused.
        $this->actingAs($operator)->post(route('operator.logsheet.statuses'), [
            'log_date' => '2026-08-10',
            'machines' => [['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'machine_status' => 'XX']],
        ])->assertSessionHasErrors('machines.0.machine_status');
        $this->actingAs($operator)->post(route('operator.logsheet.statuses'), ['log_date' => '2026-08-10', 'machines' => []])
            ->assertSessionHasErrors('machines');
        $this->assertSame(0, OperatorLogsheet::query()->count());

        // Without logsheet write access.
        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $this->unit))->post(route('operator.logsheet.statuses'), [
            'log_date' => '2026-08-10',
            'machines' => [['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'machine_status' => 'OPS']],
        ])->assertForbidden();
    }

    public function test_only_writers_mark_the_status_and_the_value_is_validated(): void
    {
        // A view-only role (Koordinator Operasi corrects since 2026-12-05).
        $viewer = $this->userWithRole(RoleName::ManagerUp);
        $this->actingAs($viewer)->post(route('operator.logsheet.status'), $this->period() + ['machine_status' => 'FO'])
            ->assertForbidden();
        $this->assertSame(0, OperatorLogsheet::query()->count());

        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $this->actingAs($operator)->post(route('operator.logsheet.status'), $this->period() + ['machine_status' => 'XX'])
            ->assertSessionHasErrors('machine_status');

        // A corrector (TL Operasi) may mark it too.
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);
        $this->actingAs($tl)->post(route('operator.logsheet.status'), $this->period() + ['machine_status' => 'RSH'])
            ->assertSessionHasNoErrors();
        $this->assertSame(MachineStatus::Rsh, OperatorLogsheet::query()->sole()->machine_status);

        // Another unit's machine is out of reach.
        $foreign = Machine::factory()->create(['unit_id' => Unit::factory()->create()->id]);
        $this->actingAs($operator)->post(route('operator.logsheet.status'), ['unit_id' => $this->unit->id, 'engine_id' => $foreign->id, 'log_date' => '2026-08-10', 'machine_status' => 'FO'])
            ->assertNotFound();
    }
}
