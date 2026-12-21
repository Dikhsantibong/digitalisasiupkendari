<?php

namespace Tests\Feature\Operator;

use App\Enums\RoleName;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\Unit;
use App\Services\Operasi\MesinHarianSheet;
use App\Services\Operator\LogsheetLayout;
use Database\Seeders\LogsheetParameterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Logsheet per jenis mesin (user, 2026-11-21): PLTD Poasia reads the Mirrlees
 * form (Logsheet Lokal02), PLTD Poasia Containerized keeps the Cummins one;
 * templates (parameters, slots, patrol check items, machines) are managed by
 * Super Admin.
 */
class LogsheetTemplateTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private LogsheetTemplate $mirrlees;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->seed(LogsheetParameterSeeder::class);
        // Hours lock 90 min (1 hour 30 min) after their time (WITA): the tests start at 00:30 on the day they fill.
        $this->travelTo(Carbon::parse('2026-11-20 00:30', 'Asia/Makassar'));
        $this->mirrlees = LogsheetTemplate::query()->where('code', 'mirrlees-pltd-poasia')->sole();
    }

    private function param(LogsheetTemplate $template, string $code): LogsheetParameter
    {
        return LogsheetParameter::query()->ofTemplate($template)->where('code', $code)->sole();
    }

    public function test_a_mirrlees_machine_shows_its_own_form_and_a_cummins_machine_keeps_the_original(): void
    {
        $unit = Unit::factory()->create();
        $mirrlees = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'logsheet_template_id' => $this->mirrlees->id]);
        $cummins = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);

        $this->actingAs($operator)->get(route('operator.logsheet.index', ['unit_id' => $unit->id, 'engine_id' => $mirrlees->id, 'log_date' => '2026-11-20', 'lembar' => 'lokal-02']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('template.name', 'Mirrlees (PLTD Poasia)')
                ->where('template.is_default', false)
                // 2 × 9 stud main bearing, ruangan, crankshaft, oil in/out, level oli run/stop, back wash in/out, expansion tank (no Beban / Trafo).
                ->has('parameters', 27)
                ->where('parameters.0.group_label', 'Temperature Stud Main Bearing')
                ->where('parameters.0.name', 'Bank A')
                ->where('parameters.0.normal_value', '60')
                ->where('parameters.0.trip_value', '65')
                ->has('rows', 24)
                ->where('slots.23', '24:00'));

        $this->actingAs($operator)->get(route('operator.logsheet.index', ['unit_id' => $unit->id, 'engine_id' => $cummins->id, 'log_date' => '2026-11-20']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('template.is_default', true)
                ->has('parameters', 22)
                // Hourly only, no half-hour slots (user, 2026-12-21).
                ->has('rows', 24));
    }

    public function test_the_mirrlees_form_saves_numbers_choices_and_texts(): void
    {
        $unit = Unit::factory()->create();
        $engine = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'logsheet_template_id' => $this->mirrlees->id]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $period02 = ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-11-20', 'lembar' => 'lokal-02'];
        $studA1 = $this->param($this->mirrlees, 'STUD_A1');
        $level = $this->param($this->mirrlees, 'LEVEL_EXPANSION_TANK');
        $oli = $this->param($this->mirrlees, 'LEVEL_OLI_RUN');

        // A choice outside L/N/H is refused; 17:30 is not a Mirrlees slot.
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period02 + ['sheet' => ['01:00' => ['p_'.$level->id => 'X']]])
            ->assertSessionHasErrors('sheet.01:00.p_'.$level->id);
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period02 + ['sheet' => ['17:30' => ['p_'.$studA1->id => '61']]])
            ->assertStatus(422);

        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period02 + ['sheet' => [
            '01:00' => ['p_'.$studA1->id => '61', 'p_'.$level->id => 'N', 'p_'.$oli->id => 'MAX -2'],
            '02:00' => ['p_'.$studA1->id => '62'],
        ]])->assertSessionHasNoErrors();

        $sheet = OperatorLogsheet::query()->sole();
        $this->assertSame('N', $sheet->readings()->where('parameter_id', $level->id)->value('value_text'));
        $this->assertSame('MAX -2', $sheet->readings()->where('parameter_id', $oli->id)->value('value_text'));

        $this->actingAs($operator)->get(route('operator.logsheet.index', $period02))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('rows.0.values.p_'.$studA1->id, '61')
                ->where('rows.0.values.p_'.$level->id, 'N')
                ->where('rows.0.values.p_'.$oli->id, 'MAX -2'));

        // Lokal 01 carries Beban plus Flow Meter IN/OUT and Stand kWh Incoming Export/Import.
        $period01 = ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-11-20', 'lembar' => 'lokal-01'];
        $l01Beban = $this->param($this->mirrlees, 'L01_BEBAN');
        $flowIn = $this->param($this->mirrlees, 'L01_FLOW_METER_IN');
        $flowOut = $this->param($this->mirrlees, 'L01_FLOW_METER_OUT');
        $kwhExport = $this->param($this->mirrlees, 'L01_KWH_INCOMING_EXPORT');
        $kwhImport = $this->param($this->mirrlees, 'L01_KWH_INCOMING_IMPORT');

        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period01 + ['sheet' => [
            '01:00' => ['p_'.$l01Beban->id => '1520', 'p_'.$flowIn->id => '120.5', 'p_'.$flowOut->id => '95.2', 'p_'.$kwhExport->id => '4200', 'p_'.$kwhImport->id => '150'],
            '02:00' => ['p_'.$l01Beban->id => '1610', 'p_'.$kwhExport->id => '4250'],
        ]])->assertSessionHasNoErrors();

        $this->actingAs($operator)->get(route('operator.logsheet.index', $period01))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('stats.1.value', '1610')
                ->where('stats.3.value', '4250'));

        // The grouped PDF prints, and Beban Tertinggi (Operasi) reads the Mirrlees L01_BEBAN.
        $this->actingAs($operator)->get(route('operator.logsheet.pdf', $period01))->assertOk()->assertHeader('content-type', 'application/pdf');
        $beban = app(MesinHarianSheet::class)->bebanFromLogsheet($unit, 11, 2026, [['id' => $engine->id]]);
        $this->assertEqualsWithDelta(1610.0, $beban[$engine->id][20], 0.001);
    }

    public function test_super_admin_manages_a_template_and_its_machines(): void
    {
        $unit = Unit::factory()->create();
        $machine = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true]);
        $admin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($admin)->post(route('operator.logsheet-template.store'), ['name' => 'SWD Kolaka', 'copy_from' => $this->mirrlees->id])->assertRedirect();
        $template = LogsheetTemplate::query()->where('name', 'SWD Kolaka')->sole();
        // Lokal 01 (40) + Lokal 02 (27) + Lokal 03 (34) + Lokal 04 Cylinder Head (16) + Lokal 05 Alat Bantu (36) + CCR 1 (33) + CCR 2 (22).
        $this->assertSame(208, $template->parameters()->count());
        $this->assertCount(7, $template->sheetList());

        $first = $template->parameters()->orderBy('sort_order')->first();
        $this->actingAs($admin)->put(route('operator.logsheet-template.update', $template), [
            'name' => 'SWD Kolaka',
            'time_slots' => ['02:00', '01:00'],
            'patrol_items' => [['system' => 'COOLING SYSTEM', 'peralatan' => 'Radiator']],
            'parameters' => [
                ['id' => $first->id, 'code' => 'LOAD', 'name' => 'Beban', 'unit_of_measure' => 'kW', 'input_type' => 'number', 'is_active' => true],
                ['name' => 'Tekanan Udara', 'sub_channel' => 'A', 'unit_of_measure' => 'bar', 'input_type' => 'number', 'is_active' => true],
                ['name' => 'Level', 'input_type' => 'choice', 'options' => 'L, N, H', 'normal_value' => 'N', 'is_active' => true],
            ],
            'machine_ids' => [$machine->id],
        ])->assertSessionHasNoErrors();

        $template->refresh();
        $this->assertSame(['01:00', '02:00'], $template->time_slots);
        $this->assertSame([['system' => 'COOLING SYSTEM', 'peralatan' => 'Radiator']], $template->patrol_items);
        $this->assertSame(['LOAD', 'TEKANAN_UDARA_A', 'LEVEL'], $template->parameters()->orderBy('sort_order')->pluck('code')->all());
        $this->assertSame(['L', 'N', 'H'], $this->param($template, 'LEVEL')->options);
        $this->assertSame($template->id, $machine->fresh()->logsheet_template_id);

        // A new Patrol Check sheet of that machine starts from the template's items.
        $this->actingAs($admin)->get(route('operasi.input.patrol-check-mesin.index', ['unit_id' => $unit->id, 'machine_id' => $machine->id]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('items', 1)->where('items.0.peralatan', 'Radiator'));

        // A parameter with readings is only deactivated when removed.
        $sheet = OperatorLogsheet::query()->create(['unit_id' => $unit->id, 'engine_id' => $machine->id, 'log_date' => '2026-11-20', 'status' => 'draft']);
        $sheet->readings()->create(['time_slot' => '01:00', 'parameter_id' => $first->id, 'value' => 1500]);
        $this->actingAs($admin)->put(route('operator.logsheet-template.update', $template), [
            'name' => 'SWD Kolaka', 'time_slots' => ['01:00'], 'machine_ids' => [],
            'parameters' => [['name' => 'Level', 'input_type' => 'text', 'is_active' => true]],
        ])->assertSessionHasNoErrors();
        $this->assertFalse($first->fresh()->is_active);
        $this->assertNull($machine->fresh()->logsheet_template_id);

        // Used template cannot be deleted; the default one never.
        $this->actingAs($admin)->delete(route('operator.logsheet-template.destroy', $template));
        $this->assertNotNull($template->fresh());
        $this->actingAs($admin)->delete(route('operator.logsheet-template.destroy', LogsheetTemplate::default()))->assertStatus(422);
    }

    public function test_pltd_poasia_reads_four_lembar_each_with_its_own_interval(): void
    {
        $unit = Unit::factory()->create();
        $engine = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'logsheet_template_id' => $this->mirrlees->id]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $period = ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-11-22'];

        $this->actingAs($operator)->get(route('operator.logsheet.index', $period))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('sheets', 7)
                ->where('sheets.0.name', 'Logsheet Lokal 01')
                ->where('sheets.1.name', 'Logsheet Lokal 02')
                ->where('sheets.3.name', 'Logsheet Lokal 04 (Cylinder Head)')
                ->where('sheets.4.name', 'Logsheet Lokal 05 (Alat Bantu)')
                ->where('sheets.5.name', 'Logsheet CCR 1')
                ->where('sheets.6.name', 'Logsheet CCR 2 (Penyulang Outgoing)')
                ->where('active_sheet.key', 'lokal-01')
                ->where('active_sheet.summary', true)
                // Beban, jam operasi, BBM, speed, governor, exhaust A1–B8 + T/C (2), jacket water … inter cooler, Flow Meter IN/OUT, Stand kWh Incoming Export/Import.
                ->has('parameters', 40)
                ->where('parameters.5.group_label', 'Exhaust Temperature')
                ->where('parameters.5.sub_channel', 'A1')
                ->where('parameters.36.name', 'Flow Meter')
                ->where('parameters.36.sub_channel', 'IN')
                ->where('parameters.37.name', 'Flow Meter')
                ->where('parameters.37.sub_channel', 'OUT')
                ->where('parameters.38.name', 'Stand kWh Incoming')
                ->where('parameters.38.sub_channel', 'Export')
                ->where('parameters.39.name', 'Stand kWh Incoming')
                ->where('parameters.39.sub_channel', 'Import')
                ->has('rows', 24));

        $this->actingAs($operator)->get(route('operator.logsheet.index', $period + ['lembar' => 'lokal-02']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('active_sheet.summary', true)
                ->has('parameters', 27)
                ->where('parameters.0.group_label', 'Temperature Stud Main Bearing')
                ->has('rows', 24));

        $this->actingAs($operator)->get(route('operator.logsheet.index', $period + ['lembar' => 'lokal-03']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('active_sheet.interval', 'Setiap 2 Jam')
                ->where('active_sheet.summary', true)
                // Cam & crank shaft door bank A/B (32), Press C O C, Press T Service Udara (no Beban, Autonic, Press Cooling Tip, Asap).
                ->has('parameters', 34)
                ->where('parameters.0.group_label', 'Temperature Cam Shaft Door')
                ->where('parameters.0.sub_channel', 'A1')
                ->has('rows', 12)
                ->where('rows.0.time_slot', '01:00')
                ->where('rows.11.time_slot', '23:00'));

        $this->actingAs($operator)->get(route('operator.logsheet.index', $period + ['lembar' => 'cylinder-head']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('active_sheet.interval', 'Setiap 2 Jam')
                ->has('parameters', 16)
                ->where('parameters.0.group_label', 'Temperature Cylinder Head')
                ->where('parameters.0.sub_channel', 'A1')
                ->has('rows', 12));

        // Only Lokal 01 carries Beban; Trafo/Level Oil/Temp Oil, Autonic, Press Cooling Tip, and Asap are removed; Level Oli Mesin/Carter stays.
        $this->assertTrue(LogsheetParameter::query()->ofSheet($this->mirrlees, 'lokal-01')->where('name', 'Beban')->exists());
        $this->assertFalse(LogsheetParameter::query()->ofSheet($this->mirrlees, 'lokal-02')->where('name', 'Beban')->exists());
        $this->assertFalse(LogsheetParameter::query()->ofSheet($this->mirrlees, 'lokal-03')->where('name', 'Beban')->exists());
        $this->assertFalse(LogsheetParameter::query()->ofSheet($this->mirrlees, 'cylinder-head')->where('name', 'Beban')->exists());

        $mirrleesCodes = LogsheetParameter::query()->ofTemplate($this->mirrlees)->pluck('code');
        foreach (['TEMP_TRAFO', 'LEVEL_OIL_TRAFO', 'TEMP_OIL_TRAFO', 'L03_AUTONIC_B1', 'L03_PRESS_COOLING_TIP', 'L03_ASAP_SILENCER', 'L03_ASAP_EXTRACTION'] as $removed) {
            $this->assertFalse($mirrleesCodes->contains($removed), "Expected {$removed} removed from Mirrlees");
        }
        $this->assertTrue($mirrleesCodes->contains('LEVEL_OLI_RUN'));
        $this->assertTrue($mirrleesCodes->contains('LEVEL_OLI_STOP'));

        // Cummins default template (used by other units / Containerized) remains untouched with LOAD, FLOW_METER_IN/OUT, KWH_METER.
        $cumminsCodes = LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->pluck('code');
        foreach (['LOAD', 'FLOW_METER_IN', 'FLOW_METER_OUT', 'KWH_METER'] as $kept) {
            $this->assertTrue($cumminsCodes->contains($kept), "Cummins default template must still have {$kept}");
        }

        // Lokal 03 and Lokal 02 share 01:00: saving one never clears the other; 02:00 is not a Lokal 03 slot.
        $l03 = LogsheetParameter::query()->ofSheet($this->mirrlees, 'lokal-03')->where('code', 'L03_CAM_A1')->sole();
        $l02 = $this->param($this->mirrlees, 'STUD_A1');
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['lembar' => 'lokal-03', 'sheet' => ['01:00' => ['p_'.$l03->id => '60'], '03:00' => ['p_'.$l03->id => '64']]])
            ->assertSessionHasNoErrors();
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['lembar' => 'lokal-02', 'sheet' => ['01:00' => ['p_'.$l02->id => '59']]])->assertSessionHasNoErrors();
        $this->actingAs($operator)->post(route('operator.logsheet.store'), $period + ['lembar' => 'lokal-03', 'time_slot' => '02:00', 'values' => []])->assertSessionHasErrors('time_slot');

        $sheet = OperatorLogsheet::query()->sole();
        $this->assertSame(3, $sheet->readings()->count());
        $this->actingAs($operator)->get(route('operator.logsheet.index', $period + ['lembar' => 'lokal-03']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rows.0.values.p_'.$l03->id, '60')->where('stats.0.value', '2 / 12')->where('lembar_dipilih', true));

        // The phone's lembar choice: filled hours per lembar; no lembar picked yet.
        $this->actingAs($operator)->get(route('operator.logsheet.index', $period))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('lembar_dipilih', false)
                ->where('sheets.0.filled', 0)->where('sheets.0.total', 24)
                ->where('sheets.1.filled', 1)->where('sheets.1.total', 24)
                ->where('sheets.2.filled', 2)->where('sheets.2.total', 12)
                ->where('sheets.3.filled', 0));

        // MIN / MAX / RATA2 of Lokal 03, printed on its PDF.
        [$min, $max, $avg] = LogsheetLayout::summaryRows(collect([$l03]), [['time_slot' => '01:00', 'values' => ['p_'.$l03->id => '60']], ['time_slot' => '03:00', 'values' => ['p_'.$l03->id => '64']]]);
        $this->assertSame(['60', '64', '62'], [$min['values']['p_'.$l03->id], $max['values']['p_'.$l03->id], $avg['values']['p_'.$l03->id]]);
        $this->actingAs($operator)->get(route('operator.logsheet.pdf', $period + ['lembar' => 'lokal-03']))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Lokal 05 (Alat Bantu) — 36 parameters, Setiap 2 Jam (02:00..24:00), summary MIN/MAX/RATA2.
        $this->actingAs($operator)->get(route('operator.logsheet.index', $period + ['lembar' => 'lokal-05']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('active_sheet.key', 'lokal-05')
                ->where('active_sheet.interval', 'Setiap 2 Jam')
                ->where('active_sheet.summary', true)
                ->has('parameters', 36)
                ->where('parameters.0.group_label', 'L/O PHE Mesin 01')
                ->where('parameters.35.name', 'Auxiliary (PS)')
                ->has('rows', 12)
                ->where('rows.0.time_slot', '02:00')
                ->where('rows.11.time_slot', '24:00'));

        $l05 = $this->param($this->mirrlees, 'L05_TANGKI_HSD_1');
        $this->actingAs($operator)->post(route('operator.logsheet.store'), $period + ['lembar' => 'lokal-05', 'time_slot' => '01:00', 'values' => []])->assertSessionHasErrors('time_slot');
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['lembar' => 'lokal-05', 'sheet' => ['02:00' => ['p_'.$l05->id => '3050']]])->assertSessionHasNoErrors();
        $this->actingAs($operator)->get(route('operator.logsheet.pdf', $period + ['lembar' => 'lokal-05']))->assertOk()->assertHeader('content-type', 'application/pdf');

        // CCR 1 — 33 parameters, Setiap Jam (01:00..24:00), including kWh PS / kWh 20 kV / kWh 6.3 kV (kWh & kVAR).
        $this->actingAs($operator)->get(route('operator.logsheet.index', $period + ['lembar' => 'ccr-01']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('active_sheet.key', 'ccr-01')
                ->where('active_sheet.interval', 'Setiap Jam')
                ->where('active_sheet.summary', false)
                ->has('parameters', 33)
                ->where('parameters.0.name', 'Power')
                ->where('parameters.0.sub_channel', 'MVA')
                ->where('parameters.27.name', 'kWh PS')
                ->where('parameters.27.sub_channel', 'kWh')
                ->where('parameters.28.name', 'kWh PS')
                ->where('parameters.28.sub_channel', 'kVAR')
                ->where('parameters.29.name', 'kWh 20 kV')
                ->where('parameters.30.name', 'kWh 20 kV')
                ->where('parameters.31.name', 'kWh 6.3 kV')
                ->where('parameters.32.name', 'kWh 6.3 kV')
                ->has('rows', 24)
                ->where('rows.0.time_slot', '01:00')
                ->where('rows.23.time_slot', '24:00'));
        $ccr1 = $this->param($this->mirrlees, 'CCR1_KWH_PS_KWH');
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['lembar' => 'ccr-01', 'sheet' => ['01:00' => ['p_'.$ccr1->id => '1200']]])->assertSessionHasNoErrors();
        $this->actingAs($operator)->get(route('operator.logsheet.pdf', $period + ['lembar' => 'ccr-01']))->assertOk()->assertHeader('content-type', 'application/pdf');

        // CCR 2 (Penyulang Outgoing) — 22 parameters, Setiap Jam (01:00..24:00).
        $this->actingAs($operator)->get(route('operator.logsheet.index', $period + ['lembar' => 'ccr-02']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('active_sheet.key', 'ccr-02')
                ->where('active_sheet.interval', 'Setiap Jam')
                ->where('active_sheet.summary', false)
                ->has('parameters', 22)
                ->where('parameters.0.group_label', 'Coupling Andonohu')
                ->where('parameters.20.name', 'Aux Trafo')
                ->where('parameters.21.name', 'Teg. Busbar')
                ->has('rows', 24));
        $ccr2 = $this->param($this->mirrlees, 'CCR2_ANDONOHU_KW');
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['lembar' => 'ccr-02', 'sheet' => ['01:00' => ['p_'.$ccr2->id => '480']]])->assertSessionHasNoErrors();
        $this->actingAs($operator)->get(route('operator.logsheet.pdf', $period + ['lembar' => 'ccr-02']))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Mixed-depth header grid must leave zero gaps and zero overlaps on every row for lokal-05, ccr-01, and ccr-02.
        foreach (['lokal-05', 'ccr-01', 'ccr-02'] as $sheetKey) {
            $params = LogsheetParameter::query()->ofSheet($this->mirrlees, $sheetKey)->orderBy('sort_order')->get();
            $headerRows = LogsheetLayout::headerRows($params);
            $depth = count($headerRows);
            $occupied = [];

            foreach ($headerRows as $r => $cells) {
                $col = 0;
                foreach ($cells as $cell) {
                    while (isset($occupied["{$r}:{$col}"])) {
                        $col++;
                    }
                    for ($dr = 0; $dr < $cell['rowspan']; $dr++) {
                        for ($dc = 0; $dc < $cell['colspan']; $dc++) {
                            $coord = ($r + $dr).':'.($col + $dc);
                            $this->assertArrayNotHasKey($coord, $occupied, "Overlap at {$sheetKey} {$coord}");
                            $occupied[$coord] = true;
                        }
                    }
                    $col += $cell['colspan'];
                }
            }

            $this->assertCount($depth * $params->count(), $occupied, "Header matrix gap on {$sheetKey}");
        }
    }

    public function test_lokal_01_reference_notes_merge_over_the_exhaust_columns_like_the_form(): void
    {
        $parameters = LogsheetParameter::query()->ofSheet($this->mirrlees, 'lokal-01')->orderBy('sort_order')->get();
        $cells = LogsheetLayout::referenceCells($parameters, 'normal_value');

        // Beban … Governor one cell each, then one note over Exhaust A1–B8, then T/C.
        $this->assertSame(['1500', 'JAM', 'MFO', '1000', '75-90'], array_column(array_slice($cells, 0, 5), 'value'));
        $this->assertSame(16, $cells[5]['colspan']);
        $this->assertStringStartsWith('Pada beban 1900 - 2300 kw', $cells[5]['value']);
        $this->assertSame(1, $cells[6]['colspan']);
        $this->assertSame($parameters->count(), array_sum(array_column($cells, 'colspan')));

        // Short equal values (Lokal 02 stud bearing "60") stay one cell per column; "Pembacaan langsung" merges IN / OUT.
        $lokal02 = LogsheetParameter::query()->ofSheet($this->mirrlees, 'lokal-02')->orderBy('sort_order')->get();
        $cells02 = LogsheetLayout::referenceCells($lokal02, 'normal_value');
        $this->assertSame(1, $cells02[0]['colspan']);
        $this->assertContains(['value' => 'Pembacaan langsung', 'colspan' => 2], $cells02);

        $unit = Unit::factory()->create();
        $engine = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'logsheet_template_id' => $this->mirrlees->id]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $period = ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-11-22'];
        $bbm = $parameters->firstWhere('code', 'L01_BBM');
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['lembar' => 'lokal-01', 'sheet' => ['01:00' => ['p_'.$bbm->id => 'XYZ']]])->assertSessionHasErrors();
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['lembar' => 'lokal-01', 'sheet' => ['01:00' => ['p_'.$bbm->id => 'MFO']]])->assertSessionHasNoErrors();
        $this->actingAs($operator)->get(route('operator.logsheet.pdf', $period + ['lembar' => 'lokal-01']))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_super_admin_edits_the_lembar_of_a_template(): void
    {
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $this->actingAs($admin)->post(route('operator.logsheet-template.store'), ['name' => 'Deutz'])->assertRedirect();
        $template = LogsheetTemplate::query()->where('name', 'Deutz')->sole();

        $this->actingAs($admin)->put(route('operator.logsheet-template.update', $template), [
            'name' => 'Deutz',
            'sheets' => [
                ['key' => 'utama', 'name' => 'Lokal 01', 'interval' => 'Setiap Jam', 'summary' => false, 'slots' => ['02:00', '01:00']],
                ['key' => 'lembar-2', 'name' => 'Lokal 02', 'interval' => 'Setiap 2 Jam', 'summary' => true, 'slots' => ['01:00', '03:00']],
            ],
            'parameters' => [
                ['sheet_key' => 'utama', 'code' => 'LOAD', 'name' => 'Beban', 'input_type' => 'number', 'is_active' => true],
                ['sheet_key' => 'lembar-2', 'name' => 'Suhu', 'input_type' => 'number', 'is_active' => true],
            ],
        ])->assertSessionHasNoErrors();

        $template->refresh();
        $this->assertSame(['01:00', '02:00'], $template->sheet('utama')['slots']);
        $this->assertTrue($template->sheet('lembar-2')['summary']);
        $this->assertSame(['utama', 'lembar-2'], $template->parameters()->orderBy('sort_order')->pluck('sheet_key')->all());

        // Back to one lembar: a plain template again.
        $this->actingAs($admin)->put(route('operator.logsheet-template.update', $template), [
            'name' => 'Deutz',
            'sheets' => [['key' => 'utama', 'name' => 'Lokal 01', 'slots' => ['01:00']]],
            'parameters' => [['name' => 'Beban', 'code' => 'LOAD', 'input_type' => 'number', 'is_active' => true]],
        ])->assertSessionHasNoErrors();
        $template->refresh();
        $this->assertNull($template->sheets);
        $this->assertSame(['01:00'], $template->time_slots);
    }

    public function test_the_logsheet_is_filled_per_whole_hour_without_half_hour_slots(): void
    {
        // The default (Cummins) form and the template editor offer whole hours only.
        $this->assertSame(array_map(fn (int $h): string => sprintf('%02d:00', $h), range(1, 24)), LogsheetTemplate::DEFAULT_SLOTS);
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $this->actingAs($admin)->get(route('operator.logsheet-template.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('slot_options', 24)->where('slot_options.18', '19:00'));

        $template = LogsheetTemplate::query()->create(['code' => 'uji-jam', 'name' => 'Uji Jam']);
        $this->actingAs($admin)->put(route('operator.logsheet-template.update', $template), [
            'name' => 'Uji Jam', 'time_slots' => ['19:00', '19:30'], 'machine_ids' => [],
            'parameters' => [['name' => 'Beban', 'input_type' => 'number', 'is_active' => true]],
        ])->assertSessionHasErrors('time_slots.1');

        // An operator cannot save 19:30 on a machine of the default form.
        $unit = Unit::factory()->create();
        $cummins = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $this->travelTo(Carbon::parse('2026-11-20 19:40', 'Asia/Makassar'));
        $this->actingAs($operator)->post(route('operator.logsheet.store'), [
            'unit_id' => $unit->id, 'engine_id' => $cummins->id, 'log_date' => '2026-11-20', 'time_slot' => '19:30', 'values' => [],
        ])->assertSessionHasErrors('time_slot');

        // Templates saved earlier with half-hours lose them (data migration); readings stay.
        $old = LogsheetTemplate::query()->create([
            'code' => 'lama-setengah-jam', 'name' => 'Lama',
            'time_slots' => ['17:00', '17:30', '18:00', '18:30'],
            'sheets' => [['key' => 'utama', 'name' => 'Utama', 'interval' => null, 'slots' => ['19:00', '19:30', '20:00']]],
        ]);
        $sheet = OperatorLogsheet::query()->create(['unit_id' => $unit->id, 'engine_id' => $cummins->id, 'log_date' => '2026-11-19', 'status' => 'draft']);
        $reading = $sheet->readings()->create(['time_slot' => '19:30', 'parameter_id' => LogsheetParameter::factory()->create(['template_id' => null, 'sheet_key' => null])->id, 'value' => 10]);

        $migration = require database_path('migrations/2026_12_21_132746_remove_half_hour_slots_from_logsheet_templates.php');
        $migration->up();
        $migration->up();

        $old->refresh();
        $this->assertSame(['17:00', '18:00'], $old->time_slots);
        $this->assertSame(['19:00', '20:00'], $old->sheets[0]['slots']);
        $this->assertSame('Utama', $old->sheets[0]['name']);
        $this->assertNotNull($reading->fresh());
        $this->assertSame($this->mirrlees->fresh()->time_slots, $this->mirrlees->time_slots, 'hourly templates untouched');
    }

    public function test_only_super_admin_changes_templates(): void
    {
        $unit = Unit::factory()->create();
        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);

        $this->actingAs($koordinator)->get(route('operator.logsheet-template.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('operator/logsheet-template/index')->where('can_manage', false));
        $this->actingAs($koordinator)->post(route('operator.logsheet-template.store'), ['name' => 'X'])->assertForbidden();
        $this->actingAs($koordinator)->put(route('operator.logsheet-template.update', $this->mirrlees), ['name' => 'X'])->assertForbidden();

        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))->get(route('operator.logsheet-template.index'))->assertForbidden();
    }
}
