<?php

namespace Tests\Feature\Operator;

use App\Enums\RoleName;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\Unit;
use Database\Seeders\LogsheetParameterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Logsheet Mesin MaK PLTD Wua-Wua (user, 2026-12-09): three hourly lembar
 * (Logsheet 1 Mesin, Logsheet 2 Panel, Logsheet 3 Mesin), the same for every
 * MaK machine, without touching the Cummins and Mirrlees forms.
 */
class LogsheetMakTemplateTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private LogsheetTemplate $mak;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->seed(LogsheetParameterSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-09 00:30', 'Asia/Makassar'));
        $this->mak = LogsheetTemplate::query()->where('code', 'mak-pltd-wua-wua')->sole();
    }

    public function test_the_mak_form_has_three_hourly_lembar_like_the_paper_form(): void
    {
        $unit = Unit::factory()->create();
        $engine = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'logsheet_template_id' => $this->mak->id]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $period = ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-12-09'];

        $this->actingAs($operator)->get(route('operator.logsheet.index', $period))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('sheets', 3)
                ->where('sheets.0.name', 'Logsheet 1 (Mesin)')
                ->where('sheets.1.name', 'Logsheet 2 (Panel)')
                ->where('sheets.2.name', 'Logsheet 3 (Mesin)')
                ->where('active_sheet.key', 'logsheet-1')
                ->has('parameters', 41)
                ->where('parameters.0.name', 'Load Delivery')
                ->where('parameters.1.name', 'Fuel Rack')
                ->where('parameters.1.sub_channel', 'Cyl.1')
                ->where('parameters.9.name', 'Exhaust Gas Temperature')
                // CAP (Charge Air Pressure) right after Charge Air · Engine Inlet (user, 2026-12-16).
                ->where('parameters.38.name', 'Engine Inlet')
                ->where('parameters.39.group_label', 'Charge Air')
                ->where('parameters.39.name', 'CAP')
                ->where('parameters.39.sub_channel', null)
                ->where('parameters.40.name', 'Viscosense')
                ->has('rows', 24)
                ->where('rows.0.time_slot', '00:00')
                ->where('rows.23.time_slot', '23:00'));

        $this->actingAs($operator)->get(route('operator.logsheet.index', $period + ['lembar' => 'logsheet-2']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('parameters', 26)
                ->where('parameters.0.name', 'KWH Meter')
                ->where('parameters.25.name', 'Fuel'));

        $this->actingAs($operator)->get(route('operator.logsheet.index', $period + ['lembar' => 'logsheet-3']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('parameters', 30)
                ->where('parameters.0.name', 'Beban')
                ->where('parameters.1.name', 'Temperature Cylinder Head')
                ->where('parameters.29.sub_channel', 'Elmot Radiator No. 3'));

        // Load & kWh Meter keep their codes, so Jam Mesin / kWh keep reading them.
        $codes = LogsheetParameter::query()->ofTemplate($this->mak)->pluck('code');
        $this->assertTrue($codes->contains('LOAD'));
        $this->assertTrue($codes->contains('KWH_METER'));

        // The other forms are untouched.
        $this->assertSame(7, count(LogsheetTemplate::query()->where('code', 'mirrlees-pltd-poasia')->sole()->sheetList()));
        $this->assertSame([], LogsheetTemplate::default()->sheets ?? []);
    }

    public function test_an_operator_fills_the_midnight_hour_of_a_mak_lembar(): void
    {
        $unit = Unit::factory()->create();
        $engine = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'logsheet_template_id' => $this->mak->id]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $rpm = LogsheetParameter::query()->ofSheet($this->mak, 'logsheet-1')->where('code', 'MAK_RPM')->sole();
        $kwh = LogsheetParameter::query()->ofSheet($this->mak, 'logsheet-2')->where('code', 'KWH_METER')->sole();

        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), [
            'unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-12-09', 'lembar' => 'logsheet-1',
            'sheet' => ['00:00' => ['p_'.$rpm->id => '600']],
        ])->assertSessionHasNoErrors();
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), [
            'unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-12-09', 'lembar' => 'logsheet-2',
            'sheet' => ['00:00' => ['p_'.$kwh->id => '125000']],
        ])->assertSessionHasNoErrors();

        $logsheet = OperatorLogsheet::query()->where('engine_id', $engine->id)->sole();
        // Saving Logsheet 2 kept the RPM of Logsheet 1 at the same hour.
        $this->assertEquals(600, $logsheet->readings()->where('parameter_id', $rpm->id)->value('value'));
        $this->assertEquals(125000, $logsheet->readings()->where('parameter_id', $kwh->id)->value('value'));
    }

    /**
     * CAP (Charge Air Pressure) on Logsheet 1 (user, 2026-12-16) saves like any
     * reading and leaves the other Charge Air column untouched.
     */
    public function test_an_operator_fills_the_cap_charge_air_column(): void
    {
        $unit = Unit::factory()->create();
        $engine = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'logsheet_template_id' => $this->mak->id]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $cap = LogsheetParameter::query()->ofSheet($this->mak, 'logsheet-1')->where('code', 'MAK_CA_CAP')->sole();
        $inlet = LogsheetParameter::query()->ofSheet($this->mak, 'logsheet-1')->where('code', 'MAK_CA_ENGINE_INLET')->sole();
        $this->assertSame('bar', $cap->unit_of_measure);

        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), [
            'unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-12-09', 'lembar' => 'logsheet-1',
            'sheet' => ['00:00' => ['p_'.$inlet->id => '45', 'p_'.$cap->id => '2.4']],
        ])->assertSessionHasNoErrors();

        $logsheet = OperatorLogsheet::query()->where('engine_id', $engine->id)->sole();
        $this->assertEquals(2.4, $logsheet->readings()->where('parameter_id', $cap->id)->value('value'));
        $this->assertEquals(45, $logsheet->readings()->where('parameter_id', $inlet->id)->value('value'));
    }
}
