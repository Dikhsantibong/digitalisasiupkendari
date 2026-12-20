<?php

namespace Tests\Feature\Operator;

use App\Enums\LogsheetStatus;
use App\Enums\MachineStatus;
use App\Enums\RoleName;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\Unit;
use App\Services\Operator\LogsheetLayout;
use Database\Seeders\LogsheetParameterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * PLTD Langara logsheet templates:
 * - Sentral: Beban Mesin dan Penyulang (FMKD-306-14.2.1-Ff Rev. 01), 1 hourly sheet, 19 params, RSH fillable.
 * - MAN #1 (FMKD-306-14.2.1-Fa Rev. 01): 2 hourly sheets (17 + 18 params).
 * - MAN #2 (FMKD-306-14.2.1-Fb Rev. 01): 2 hourly sheets (16 + 21 params).
 * - CATERPILLAR (FMKD-306-14.2.1-Fc Rev. 01): 2 hourly sheets (16 + 21 params).
 * - CAT #2 (FMKD-306-14.2.1-Fc Rev. 01): 2 hourly sheets (16 + 13 params).
 * - Cummins #1 & #2 (FMKD-306-14.2.1-Fd Rev. 01): 1 hourly sheet (22 params).
 * - Mitsubishi #1 & #2 (FMKD-306-14.2.1-Fe Rev. 01): 1 hourly sheet (23 params).
 * The Logsheet CBM lembar of these templates: {@see LogsheetCbmLangaraTest}.
 */
class LogsheetLangaraTemplateTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private LogsheetTemplate $sentral;

    private LogsheetTemplate $man1;

    private LogsheetTemplate $man2;

    private LogsheetTemplate $cat1;

    private LogsheetTemplate $cat2;

    private LogsheetTemplate $cummins;

    private LogsheetTemplate $mitsubishi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->seed(LogsheetParameterSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-19 00:30', 'Asia/Makassar'));
        $this->sentral = LogsheetTemplate::query()->where('code', 'beban-mesin-penyulang-pltd-langara')->sole();
        $this->man1 = LogsheetTemplate::query()->where('code', 'man-1-pltd-langara')->sole();
        $this->man2 = LogsheetTemplate::query()->where('code', 'man-2-pltd-langara')->sole();
        $this->cat1 = LogsheetTemplate::query()->where('code', 'caterpillar-pltd-langara')->sole();
        $this->cat2 = LogsheetTemplate::query()->where('code', 'cat-2-pltd-langara')->sole();
        $this->cummins = LogsheetTemplate::query()->where('code', 'cummins-pltd-langara')->sole();
        $this->mitsubishi = LogsheetTemplate::query()->where('code', 'mitsubishi-pltd-langara')->sole();
    }

    public function test_pltd_langara_sentral_template_has_hourly_slots_and_19_parameters_with_grouped_feeder_headers(): void
    {
        $this->assertFalse($this->sentral->is_default);
        $this->assertSame('Logsheet Beban Mesin dan Penyulang (PLTD Langara)', $this->sentral->name);

        $sheets = $this->sentral->sheetList();
        $this->assertCount(1, $sheets);
        $this->assertSame('beban-mesin-penyulang', $sheets[0]['key']);
        $this->assertSame('Setiap Jam', $sheets[0]['interval']);
        $this->assertCount(24, $sheets[0]['slots']);
        $this->assertSame('01:00', $sheets[0]['slots'][0]);
        $this->assertSame('24:00', $sheets[0]['slots'][23]);
        $this->assertSame(['RSH'], $sheets[0]['fill_statuses']);

        $unit = Unit::factory()->create(['code' => 'PLTD-LANGARA', 'name' => 'PLTD Langara']);
        $engine = Machine::factory()->create([
            'unit_id' => $unit->id,
            'is_active' => true,
            'logsheet_template_id' => $this->sentral->id,
        ]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);

        $this->actingAs($operator)->get(route('operator.logsheet.index', [
            'unit_id' => $unit->id,
            'engine_id' => $engine->id,
            'log_date' => '2026-12-19',
        ]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('template.name', 'Logsheet Beban Mesin dan Penyulang (PLTD Langara)')
                ->where('template.is_default', false)
                ->has('sheets', 1)
                ->has('parameters', 19)
                ->where('parameters.0.name', 'MAN #1')
                ->where('parameters.7.name', 'TOTAL')
                ->where('parameters.8.name', 'FEEDER LANGARA')
                ->where('parameters.8.sub_channel', 'Load')
                ->where('parameters.12.name', 'FEEDER MUNSE')
                ->where('parameters.12.sub_channel', 'Load')
                ->where('parameters.16.name', 'TEG.')
                ->where('parameters.17.name', 'FREQ.')
                ->where('parameters.18.name', 'KET.')
                ->where('parameters.18.input_type', 'text')
                ->has('rows', 24)
                ->where('rows.0.time_slot', '01:00')
                ->where('rows.23.time_slot', '24:00'));

        $parameters = LogsheetParameter::query()->ofTemplate($this->sentral)->orderBy('sort_order')->get();
        $this->assertSame('LOAD', $parameters[7]->code);

        $headerRows = LogsheetLayout::headerRows($parameters);
        $this->assertCount(2, $headerRows);
        $this->assertSame(['label' => 'FEEDER LANGARA', 'colspan' => 4, 'rowspan' => 1], collect($headerRows[0])->firstWhere('label', 'FEEDER LANGARA'));
        $this->assertSame(['label' => 'FEEDER MUNSE', 'colspan' => 4, 'rowspan' => 1], collect($headerRows[0])->firstWhere('label', 'FEEDER MUNSE'));
        $this->assertSame(2, collect($headerRows[0])->firstWhere('label', 'MAN #1')['rowspan']);

        // Existing templates remain untouched.
        $this->assertSame([], LogsheetTemplate::query()->where('code', 'cummins-containerized')->sole()->sheets ?? []);
        $this->assertCount(7, LogsheetTemplate::query()->where('code', 'mirrlees-pltd-poasia')->sole()->sheetList());
        $this->assertCount(3, LogsheetTemplate::query()->where('code', 'mak-pltd-wua-wua')->sole()->sheetList());
    }

    public function test_operator_can_fill_sentral_hourly_readings_including_text_ket_and_while_rsh_and_export_pdf(): void
    {
        $unit = Unit::factory()->create(['code' => 'PLTD-LANGARA', 'name' => 'PLTD Langara']);
        $engine = Machine::factory()->create([
            'unit_id' => $unit->id,
            'is_active' => true,
            'logsheet_template_id' => $this->sentral->id,
        ]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);

        $params = LogsheetParameter::query()->ofTemplate($this->sentral)->get()->keyBy('code');
        $period = ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-12-19', 'lembar' => 'beban-mesin-penyulang'];

        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + [
            'sheet' => [
                '01:00' => [
                    'p_'.$params['LANGARA_MAN_1_KW']->id => '450',
                    'p_'.$params['LOAD']->id => '1200',
                    'p_'.$params['LANGARA_FEEDER_LANGARA_LOAD']->id => '650',
                    'p_'.$params['LANGARA_TEG']->id => '20',
                    'p_'.$params['LANGARA_FREQ']->id => '50.1',
                    'p_'.$params['LANGARA_KET']->id => 'Operasi normal',
                ],
            ],
        ])->assertSessionHasNoErrors();

        $logsheet = OperatorLogsheet::query()->where('engine_id', $engine->id)->sole();
        $this->assertEquals(1200, $logsheet->readings()->where('parameter_id', $params['LOAD']->id)->value('value'));
        $this->assertSame('Operasi normal', $logsheet->readings()->where('parameter_id', $params['LANGARA_KET']->id)->value('value_text'));

        // Switch machine status to RSH: sheet remains fillable and stays RSH.
        $logsheet->update(['status' => LogsheetStatus::Draft, 'machine_status' => MachineStatus::Rsh]);
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + [
            'sheet' => [
                '02:00' => [
                    'p_'.$params['LANGARA_FEEDER_LANGARA_LOAD']->id => '580',
                    'p_'.$params['LANGARA_KET']->id => 'Standby feeder',
                ],
            ],
            'statuses' => ['02:00' => 'RSH'],
        ])->assertSessionHasNoErrors();

        $this->assertSame(MachineStatus::Rsh, $logsheet->fresh()->currentMachineStatus());
        $response = $this->actingAs($operator)->get(route('operator.logsheet.pdf', $period));
        $response->assertOk();
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_man_1_template_has_two_hourly_sheets_grouped_headers_saves_both_sheets_and_exports_pdf(): void
    {
        $unit = Unit::factory()->create(['code' => 'PLTD-LANGARA', 'name' => 'PLTD Langara']);
        $engine = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'MAN #1', 'is_active' => true, 'logsheet_template_id' => $this->man1->id]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $period = ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-12-19'];

        $this->actingAs($operator)->get(route('operator.logsheet.index', $period))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('template.name', 'MAN #1 (PLTD Langara)')
                ->has('sheets', 4)
                ->where('sheets.0.name', 'Logsheet 1 (Operasi & Panel)')
                ->where('sheets.1.name', 'Logsheet 2 (Temperatur)')
                ->has('parameters', 17)
                ->where('parameters.0.name', 'LOAD')
                ->where('parameters.4.name', 'LUBE OIL TEMP')
                ->where('parameters.14.name', 'KWH METER ANALOG')
                ->where('parameters.15.name', 'KWH METER DIGITAL')
                ->where('parameters.16.name', 'DAILY TANK LEVEL')
                ->has('rows', 24)
                ->where('rows.0.time_slot', '01:00')
                ->where('rows.23.time_slot', '24:00'));

        $this->actingAs($operator)->get(route('operator.logsheet.index', $period + ['lembar' => 'logsheet-2']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('parameters', 18)
                ->where('parameters.0.name', 'TEMPERATUR GAS BUANG')
                ->where('parameters.0.sub_channel', '1')
                ->where('parameters.9.sub_channel', '10')
                ->where('parameters.10.name', 'TEMPERATUR BAUT CAP MAIN BEARING')
                ->where('parameters.16.sub_channel', '7')
                ->where('parameters.17.name', 'TEMP CARTER'));

        $s1Params = LogsheetParameter::query()->ofSheet($this->man1, 'logsheet-1')->orderBy('sort_order')->get();
        $s2Params = LogsheetParameter::query()->ofSheet($this->man1, 'logsheet-2')->orderBy('sort_order')->get();
        $this->assertSame('LOAD', $s1Params->first()->code);
        $this->assertSame('KWH_METER', $s1Params[15]->code);

        $h1 = LogsheetLayout::headerRows($s1Params);
        $h2 = LogsheetLayout::headerRows($s2Params);
        $this->assertSame(3, collect($h1[0])->firstWhere('label', 'AMPERE')['colspan']);
        $this->assertSame(2, collect($h1[0])->firstWhere('label', 'TURBO TEMP')['colspan']);
        $this->assertSame(10, collect($h2[0])->firstWhere('label', 'TEMPERATUR GAS BUANG')['colspan']);
        $this->assertSame(7, collect($h2[0])->firstWhere('label', 'TEMPERATUR BAUT CAP MAIN BEARING')['colspan']);

        $load = $s1Params->firstWhere('code', 'LOAD');
        $carter = $s2Params->firstWhere('code', 'MAN1_TEMP_CARTER');

        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + [
            'lembar' => 'logsheet-1',
            'sheet' => ['01:00' => ['p_'.$load->id => '510']],
        ])->assertSessionHasNoErrors();
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + [
            'lembar' => 'logsheet-2',
            'sheet' => ['01:00' => ['p_'.$carter->id => '72']],
        ])->assertSessionHasNoErrors();

        $logsheet = OperatorLogsheet::query()->where('engine_id', $engine->id)->sole();
        $this->assertEquals(510, $logsheet->readings()->where('parameter_id', $load->id)->value('value'));
        $this->assertEquals(72, $logsheet->readings()->where('parameter_id', $carter->id)->value('value'));

        $pdf = $this->actingAs($operator)->get(route('operator.logsheet.pdf', $period + ['lembar' => 'logsheet-1']));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_man_2_template_has_two_hourly_sheets_grouped_headers_saves_both_sheets_and_exports_pdf(): void
    {
        $unit = Unit::factory()->create(['code' => 'PLTD-LANGARA', 'name' => 'PLTD Langara']);
        $engine = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'MAN #2', 'is_active' => true, 'logsheet_template_id' => $this->man2->id]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $period = ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-12-19'];

        $this->actingAs($operator)->get(route('operator.logsheet.index', $period))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('template.name', 'MAN #2 (PLTD Langara)')
                ->has('sheets', 4)
                ->has('parameters', 16)
                ->where('parameters.0.name', 'LOAD')
                ->where('parameters.3.name', 'LUBE OIL PRES.')
                ->where('parameters.4.name', 'AMPERE')
                ->where('parameters.13.name', 'KWH METER')
                ->where('parameters.14.name', 'DAILY TANK CM')
                ->where('parameters.15.name', 'DAILY TANK LEVEL')
                ->has('rows', 24));

        $this->actingAs($operator)->get(route('operator.logsheet.index', $period + ['lembar' => 'logsheet-2']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('parameters', 21)
                ->where('parameters.0.name', 'TEMPERATUR GAS BUANG')
                ->where('parameters.11.sub_channel', '12')
                ->where('parameters.12.name', 'TEMPERATUR BAUT CAP MAIN BEARING')
                ->where('parameters.19.sub_channel', '8')
                ->where('parameters.20.name', 'TEMP CARTER'));

        $s1Params = LogsheetParameter::query()->ofSheet($this->man2, 'logsheet-1')->orderBy('sort_order')->get();
        $s2Params = LogsheetParameter::query()->ofSheet($this->man2, 'logsheet-2')->orderBy('sort_order')->get();
        $this->assertSame('LOAD', $s1Params->first()->code);
        $this->assertSame('KWH_METER', $s1Params[13]->code);
        $this->assertNull($s1Params->firstWhere('name', 'LUBE OIL TEMP'));

        $h2 = LogsheetLayout::headerRows($s2Params);
        $this->assertSame(12, collect($h2[0])->firstWhere('label', 'TEMPERATUR GAS BUANG')['colspan']);
        $this->assertSame(8, collect($h2[0])->firstWhere('label', 'TEMPERATUR BAUT CAP MAIN BEARING')['colspan']);

        $load = $s1Params->firstWhere('code', 'LOAD');
        $tankCm = $s1Params->firstWhere('code', 'MAN2_DAILY_TANK_CM');
        $gas12 = $s2Params->firstWhere('code', 'MAN2_TEMP_GAS_BUANG_12');

        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + [
            'lembar' => 'logsheet-1',
            'sheet' => ['01:00' => ['p_'.$load->id => '480', 'p_'.$tankCm->id => '95']],
        ])->assertSessionHasNoErrors();
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + [
            'lembar' => 'logsheet-2',
            'sheet' => ['01:00' => ['p_'.$gas12->id => '410']],
        ])->assertSessionHasNoErrors();

        $logsheet = OperatorLogsheet::query()->where('engine_id', $engine->id)->sole();
        $this->assertEquals(480, $logsheet->readings()->where('parameter_id', $load->id)->value('value'));
        $this->assertEquals(95, $logsheet->readings()->where('parameter_id', $tankCm->id)->value('value'));
        $this->assertEquals(410, $logsheet->readings()->where('parameter_id', $gas12->id)->value('value'));

        $pdf = $this->actingAs($operator)->get(route('operator.logsheet.pdf', $period + ['lembar' => 'logsheet-2']));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_caterpillar_template_has_two_hourly_sheets_grouped_headers_saves_both_sheets_and_exports_pdf(): void
    {
        $unit = Unit::factory()->create(['code' => 'PLTD-LANGARA', 'name' => 'PLTD Langara']);
        $engine = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'CATERPILLAR', 'is_active' => true, 'logsheet_template_id' => $this->cat1->id]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $period = ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-12-19'];

        $s1Params = LogsheetParameter::query()->ofSheet($this->cat1, 'logsheet-1')->orderBy('sort_order')->get();
        $s2Params = LogsheetParameter::query()->ofSheet($this->cat1, 'logsheet-2')->orderBy('sort_order')->get();
        $this->assertCount(16, $s1Params);
        $this->assertCount(21, $s2Params);
        $this->assertSame('LOAD', $s1Params->first()->code);
        $this->assertSame('KWH_METER', $s1Params[13]->code);

        $h1 = LogsheetLayout::headerRows($s1Params);
        $h2 = LogsheetLayout::headerRows($s2Params);
        $this->assertSame(3, collect($h1[0])->firstWhere('label', 'AMPERE')['colspan']);
        $this->assertSame(2, collect($h1[0])->firstWhere('label', 'TURBO TEMP')['colspan']);
        $this->assertSame(12, collect($h2[0])->firstWhere('label', 'TEMPERATUR GAS BUANG')['colspan']);
        $this->assertSame(8, collect($h2[0])->firstWhere('label', 'TEMPERATUR BAUT CAP MAIN BEARING')['colspan']);

        $load = $s1Params->firstWhere('code', 'LOAD');
        $carter = $s2Params->firstWhere('code', 'CAT1_TEMP_CARTER');

        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + [
            'lembar' => 'logsheet-1',
            'sheet' => ['01:00' => ['p_'.$load->id => '750']],
        ])->assertSessionHasNoErrors();
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + [
            'lembar' => 'logsheet-2',
            'sheet' => ['01:00' => ['p_'.$carter->id => '68']],
        ])->assertSessionHasNoErrors();

        $logsheet = OperatorLogsheet::query()->where('engine_id', $engine->id)->sole();
        $this->assertEquals(750, $logsheet->readings()->where('parameter_id', $load->id)->value('value'));
        $this->assertEquals(68, $logsheet->readings()->where('parameter_id', $carter->id)->value('value'));

        $pdf = $this->actingAs($operator)->get(route('operator.logsheet.pdf', $period + ['lembar' => 'logsheet-1']));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_cat_2_template_has_two_hourly_sheets_grouped_headers_saves_both_sheets_and_exports_pdf(): void
    {
        $unit = Unit::factory()->create(['code' => 'PLTD-LANGARA', 'name' => 'PLTD Langara']);
        $engine = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'CAT #2', 'is_active' => true, 'logsheet_template_id' => $this->cat2->id]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $period = ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-12-19'];

        $s1Params = LogsheetParameter::query()->ofSheet($this->cat2, 'logsheet-1')->orderBy('sort_order')->get();
        $s2Params = LogsheetParameter::query()->ofSheet($this->cat2, 'logsheet-2')->orderBy('sort_order')->get();
        $this->assertCount(16, $s1Params);
        $this->assertCount(13, $s2Params);
        $this->assertSame('LOAD', $s1Params->first()->code);
        $this->assertSame('KWH_METER', $s1Params[13]->code);
        $this->assertSame('Liter', $s1Params[15]->unit_of_measure);

        $h1 = LogsheetLayout::headerRows($s1Params);
        $h2 = LogsheetLayout::headerRows($s2Params);
        $this->assertSame(3, collect($h1[0])->firstWhere('label', 'ARUS (AMPERE)')['colspan']);
        $this->assertSame(6, collect($h2[0])->firstWhere('label', 'TEMPERATUR GAS BUANG')['colspan']);
        $this->assertSame(6, collect($h2[0])->firstWhere('label', 'TEMPERATUR BLOCK')['colspan']);

        $load = $s1Params->firstWhere('code', 'LOAD');
        $block6 = $s2Params->firstWhere('code', 'CAT2_TEMP_BLOCK_6');

        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + [
            'lembar' => 'logsheet-1',
            'sheet' => ['01:00' => ['p_'.$load->id => '420']],
        ])->assertSessionHasNoErrors();
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + [
            'lembar' => 'logsheet-2',
            'sheet' => ['01:00' => ['p_'.$block6->id => '82']],
        ])->assertSessionHasNoErrors();

        $logsheet = OperatorLogsheet::query()->where('engine_id', $engine->id)->sole();
        $this->assertEquals(420, $logsheet->readings()->where('parameter_id', $load->id)->value('value'));
        $this->assertEquals(82, $logsheet->readings()->where('parameter_id', $block6->id)->value('value'));

        $pdf = $this->actingAs($operator)->get(route('operator.logsheet.pdf', $period + ['lembar' => 'logsheet-2']));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_cummins_and_mitsubishi_shared_templates_have_expected_params_headers_save_and_export_pdf(): void
    {
        $unit = Unit::factory()->create(['code' => 'PLTD-LANGARA', 'name' => 'PLTD Langara']);
        $cumminsEngine = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'CUMMINS #1', 'is_active' => true, 'logsheet_template_id' => $this->cummins->id]);
        $mitsuEngine = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'MITSUBISHI #1', 'is_active' => true, 'logsheet_template_id' => $this->mitsubishi->id]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);

        // Cummins #1 & #2: 1 main sheet (22 params) + 2 CBM sheets
        $this->assertCount(3, $this->cummins->sheetList());
        $cumminsParams = LogsheetParameter::query()->ofSheet($this->cummins, 'logsheet-1')->orderBy('sort_order')->get();
        $this->assertCount(22, $cumminsParams);
        $this->assertSame('kPa', $cumminsParams->firstWhere('code', 'CUMMINS_LGR_LUBE_OIL_PRES')->unit_of_measure);
        $hc = LogsheetLayout::headerRows($cumminsParams);
        $this->assertSame(3, collect($hc[0])->firstWhere('label', 'VOLTAGE')['colspan']);
        $this->assertSame(3, collect($hc[0])->firstWhere('label', 'AMPERE')['colspan']);
        $this->assertSame(2, collect($hc[0])->firstWhere('label', 'FLOW METER')['colspan']);

        $cPeriod = ['unit_id' => $unit->id, 'engine_id' => $cumminsEngine->id, 'log_date' => '2026-12-19', 'lembar' => 'logsheet-1'];
        $cLoad = $cumminsParams->firstWhere('code', 'LOAD');
        $cFlowIn = $cumminsParams->firstWhere('code', 'CUMMINS_LGR_FLOW_METER_IN');
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $cPeriod + [
            'sheet' => ['01:00' => ['p_'.$cLoad->id => '600', 'p_'.$cFlowIn->id => '1234']],
        ])->assertSessionHasNoErrors();
        $cPdf = $this->actingAs($operator)->get(route('operator.logsheet.pdf', $cPeriod));
        $cPdf->assertOk();
        $this->assertStringStartsWith('%PDF-', $cPdf->getContent());

        // Mitsubishi #1 & #2: 1 main sheet (23 params) + 2 CBM sheets
        $this->assertCount(3, $this->mitsubishi->sheetList());
        $mitsuParams = LogsheetParameter::query()->ofSheet($this->mitsubishi, 'logsheet-1')->orderBy('sort_order')->get();
        $this->assertCount(23, $mitsuParams);
        $this->assertSame('L', $mitsuParams->firstWhere('code', 'MITSU_LGR_DAILY_TANK_LEVEL')->unit_of_measure);
        $hm = LogsheetLayout::headerRows($mitsuParams);
        $this->assertSame(3, collect($hm[0])->firstWhere('label', 'VOLTAGE')['colspan']);
        $this->assertSame(3, collect($hm[0])->firstWhere('label', 'WINDING TEMP.')['colspan']);
        $this->assertSame(3, collect($hm[0])->firstWhere('label', 'AMPERE')['colspan']);

        $mPeriod = ['unit_id' => $unit->id, 'engine_id' => $mitsuEngine->id, 'log_date' => '2026-12-19', 'lembar' => 'logsheet-1'];
        $mLoad = $mitsuParams->firstWhere('code', 'LOAD');
        $mWindR = $mitsuParams->firstWhere('code', 'MITSU_LGR_WINDING_TEMP_R');
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $mPeriod + [
            'sheet' => ['01:00' => ['p_'.$mLoad->id => '540', 'p_'.$mWindR->id => '88']],
        ])->assertSessionHasNoErrors();
        $mPdf = $this->actingAs($operator)->get(route('operator.logsheet.pdf', $mPeriod));
        $mPdf->assertOk();
        $this->assertStringStartsWith('%PDF-', $mPdf->getContent());
    }

    public function test_migrations_link_all_langara_engines_to_their_templates_and_template_editor_saves_cleanly(): void
    {
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $parameters = LogsheetParameter::query()->ofTemplate($this->sentral)->orderBy('sort_order')->get();
        $sheet = $this->sentral->sheetList()[0];

        $this->actingAs($admin)->put(route('operator.logsheet-template.update', $this->sentral), [
            'name' => $this->sentral->name,
            'description' => $this->sentral->description,
            'sheets' => [[
                'key' => $sheet['key'],
                'name' => $sheet['name'],
                'interval' => $sheet['interval'],
                'summary' => $sheet['summary'],
                'slots' => $sheet['slots'],
                'fill_statuses' => $sheet['fill_statuses'],
            ]],
            'parameters' => $parameters->map(fn (LogsheetParameter $p): array => [
                'id' => $p->id,
                'sheet_key' => $p->sheet_key,
                'code' => $p->code,
                'group_label' => $p->group_label,
                'name' => $p->name,
                'sub_channel' => $p->sub_channel,
                'unit_of_measure' => $p->unit_of_measure,
                'input_type' => $p->input_type,
                'options' => null,
                'normal_value' => $p->normal_value,
                'alarm_value' => $p->alarm_value,
                'trip_value' => $p->trip_value,
                'is_active' => $p->is_active,
            ])->all(),
        ])->assertSessionHasNoErrors();

        $langaraUnit = Unit::factory()->create(['code' => 'PLTD-LANGARA', 'name' => 'PLTD Langara']);
        $otherUnit = Unit::factory()->create(['code' => 'PLTD-BAUBAU', 'name' => 'PLTD Bau-Bau']);

        $man1 = Machine::factory()->create(['unit_id' => $langaraUnit->id, 'name' => 'MAN #1', 'logsheet_template_id' => null]);
        $man2 = Machine::factory()->create(['unit_id' => $langaraUnit->id, 'name' => 'MAN #2', 'logsheet_template_id' => null]);
        $cat1 = Machine::factory()->create(['unit_id' => $langaraUnit->id, 'name' => 'CATERPILLAR', 'logsheet_template_id' => null]);
        $cat2 = Machine::factory()->create(['unit_id' => $langaraUnit->id, 'name' => 'CAT #2', 'logsheet_template_id' => null]);
        $cummins1 = Machine::factory()->create(['unit_id' => $langaraUnit->id, 'name' => 'CUMMINS #1', 'logsheet_template_id' => null]);
        $cummins2 = Machine::factory()->create(['unit_id' => $langaraUnit->id, 'name' => 'CUMMINS #2', 'logsheet_template_id' => null]);
        $mitsu1 = Machine::factory()->create(['unit_id' => $langaraUnit->id, 'name' => 'MITSUBISHI #1', 'logsheet_template_id' => null]);
        $mitsu2 = Machine::factory()->create(['unit_id' => $langaraUnit->id, 'name' => 'MITSUBISHI #2', 'logsheet_template_id' => null]);
        $otherMan1 = Machine::factory()->create(['unit_id' => $otherUnit->id, 'name' => 'MAN #1', 'logsheet_template_id' => null]);
        $otherCummins = Machine::factory()->create(['unit_id' => $otherUnit->id, 'name' => 'CUMMINS #1', 'logsheet_template_id' => null]);

        (require database_path('migrations/2026_12_19_171500_create_pltd_langara_beban_mesin_penyulang_logsheet_template.php'))->up();
        (require database_path('migrations/2026_12_19_172500_create_pltd_langara_man_logsheet_templates.php'))->up();
        (require database_path('migrations/2026_12_19_173000_create_pltd_langara_remaining_machine_logsheet_templates.php'))->up();

        $this->assertSame($this->man1->id, $man1->fresh()->logsheet_template_id);
        $this->assertSame($this->man2->id, $man2->fresh()->logsheet_template_id);
        $this->assertSame($this->cat1->id, $cat1->fresh()->logsheet_template_id);
        $this->assertSame($this->cat2->id, $cat2->fresh()->logsheet_template_id);
        $this->assertSame($this->cummins->id, $cummins1->fresh()->logsheet_template_id);
        $this->assertSame($this->cummins->id, $cummins2->fresh()->logsheet_template_id);
        $this->assertSame($this->mitsubishi->id, $mitsu1->fresh()->logsheet_template_id);
        $this->assertSame($this->mitsubishi->id, $mitsu2->fresh()->logsheet_template_id);
        $this->assertNull($otherMan1->fresh()->logsheet_template_id);
        $this->assertNull($otherCummins->fresh()->logsheet_template_id);
    }
}
