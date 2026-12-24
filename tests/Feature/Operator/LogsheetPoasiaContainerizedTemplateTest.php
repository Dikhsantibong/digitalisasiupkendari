<?php

namespace Tests\Feature\Operator;

use App\Enums\RoleName;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReading;
use App\Models\Unit;
use Database\Seeders\LogsheetParameterSeeder;
use Database\Seeders\PoasiaContainerizedLogsheetSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * PLTD Poasia Containerized (user, 2026-12-24): its own copy of the default
 * logsheet template with Coolant Temp IN and OUT; no other unit's form changes.
 */
class LogsheetPoasiaContainerizedTemplateTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const CODE = 'cummins-pltd-poasia-containerized';

    private Unit $containerized;

    private Machine $cummins;

    private Unit $otherUnit;

    private Machine $otherMachine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->seed(LogsheetParameterSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-24 00:30', 'Asia/Makassar'));

        $this->containerized = Unit::factory()->create(['code' => 'PLTD-POASIA-CONT', 'name' => 'PLTD Poasia Containerized']);
        $this->cummins = Machine::factory()->create(['unit_id' => $this->containerized->id, 'name' => 'CUMMINS #1', 'is_active' => true]);
        $this->otherUnit = Unit::factory()->create(['code' => 'PLTD-KOLAKA', 'name' => 'PLTD Kolaka']);
        $this->otherMachine = Machine::factory()->create(['unit_id' => $this->otherUnit->id, 'name' => 'DAIHATSU #1', 'is_active' => true]);
    }

    public function test_only_this_unit_gets_coolant_temp_in_and_out_and_the_shared_template_stays_the_same(): void
    {
        $default = LogsheetTemplate::default();
        $before = [$default->getAttributes(), $this->rowsOf($default)];

        $this->seed(PoasiaContainerizedLogsheetSeeder::class);

        $this->assertSame($before, [$default->fresh()->getAttributes(), $this->rowsOf($default)]);
        $this->assertNull($this->otherMachine->fresh()->logsheet_template_id);

        $template = LogsheetTemplate::query()->where('code', self::CODE)->sole();
        $this->assertSame($template->id, $this->cummins->fresh()->logsheet_template_id);
        $this->assertFalse($template->is_default);
        $this->assertSame($default->slots(), $template->slots());

        // The same columns in the same order; only IN and OUT are new, right after Coolant Temp 1 and 2.
        $columns = fn (LogsheetTemplate $t): array => LogsheetParameter::query()->ofTemplate($t)->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (LogsheetParameter $p): array => $p->only(['code', 'name', 'sub_channel', 'unit_of_measure', 'input_type', 'is_active']))->all();
        $expected = $columns($default);
        array_splice($expected, 3, 0, array_map(fn (string $sub): array => [
            'code' => "COOLANT_TEMP_{$sub}", 'name' => 'Coolant Temp', 'sub_channel' => $sub, 'unit_of_measure' => '°C', 'input_type' => 'number', 'is_active' => true,
        ], ['IN', 'OUT']));
        $this->assertSame($expected, $columns($template));

        // Both units open the same flat form, the containerized one with the two extra columns.
        $this->openSheet($this->containerized, $this->cummins)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('template.name', 'Cummins (PLTD Poasia Containerized)')
            ->where('template.flat_head', true)
            ->has('parameters', 24)
            ->where('parameters.1.label', 'Coolant Temp 1')
            ->where('parameters.2.label', 'Coolant Temp 2')
            ->where('parameters.3.label', 'Coolant Temp IN')
            ->where('parameters.4.label', 'Coolant Temp OUT')
            ->has('rows', 24));
        $this->openSheet($this->otherUnit, $this->otherMachine)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('template.is_default', true)
            ->where('template.flat_head', true)
            ->has('parameters', 22)
            ->where('parameters.3.label', 'Lube Oil Temp'));

        // Running it again changes nothing.
        $this->seed(PoasiaContainerizedLogsheetSeeder::class);
        $this->assertSame(24, $template->parameters()->count());
    }

    public function test_earlier_readings_of_the_unit_stay_on_its_sheet_and_other_units_keep_theirs(): void
    {
        $default = LogsheetTemplate::default();
        $values = ['LOAD' => 640, 'COOLANT_TEMP_1' => 81, 'COOLANT_TEMP_2' => 82, 'KWH_METER' => 5120];
        foreach ([$this->cummins, $this->otherMachine] as $machine) {
            $logsheet = OperatorLogsheet::query()->create(['unit_id' => $machine->unit_id, 'engine_id' => $machine->id, 'log_date' => '2026-12-20', 'status' => 'draft']);
            foreach ($values as $code => $value) {
                $logsheet->readings()->create(['time_slot' => '08:00', 'parameter_id' => $this->param($default, $code)->id, 'value' => $value]);
            }
        }
        $otherReadings = fn (): array => OperatorLogsheetReading::query()->whereRelation('logsheet', 'engine_id', $this->otherMachine->id)->orderBy('id')->get()->toArray();
        $before = $otherReadings();

        $this->seed(PoasiaContainerizedLogsheetSeeder::class);

        $this->assertSame($before, $otherReadings());
        $template = LogsheetTemplate::query()->where('code', self::CODE)->sole();
        $response = $this->openSheet($this->containerized, $this->cummins, '2026-12-20');
        $row = collect($response->inertiaProps('rows'))->firstWhere('time_slot', '08:00')['values'];
        foreach ($values as $code => $value) {
            $this->assertEquals($value, $row['p_'.$this->param($template, $code)->id], $code);
        }

        // Undone: the readings and the machine are back on the shared template.
        (require glob(database_path('migrations/*_create_pltd_poasia_containerized_logsheet_template.php'))[0])->down();
        $this->assertNull($this->cummins->fresh()->logsheet_template_id);
        $this->assertFalse(LogsheetTemplate::query()->where('code', self::CODE)->exists());
        $this->assertSame(8, OperatorLogsheetReading::query()->whereIn('parameter_id', LogsheetParameter::query()->ofTemplate($default)->select('id'))->count());
        $this->assertSame($before, $otherReadings());
    }

    public function test_the_operator_fills_in_and_out_and_they_are_in_the_pdf_and_excel(): void
    {
        $this->seed(PoasiaContainerizedLogsheetSeeder::class);
        $template = LogsheetTemplate::query()->where('code', self::CODE)->sole();
        $in = $this->param($template, 'COOLANT_TEMP_IN');
        $out = $this->param($template, 'COOLANT_TEMP_OUT');
        $period = ['unit_id' => $this->containerized->id, 'engine_id' => $this->cummins->id, 'log_date' => '2026-12-24'];
        $operator = $this->userWithRole(RoleName::Operator, $this->containerized);

        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['sheet' => [
            '01:00' => ['p_'.$in->id => '78,5', 'p_'.$out->id => '84'],
        ]])->assertSessionHasNoErrors();

        $readings = OperatorLogsheet::query()->sole()->readings()->pluck('value', 'parameter_id');
        $this->assertEquals(78.5, $readings[$in->id]);
        $this->assertEquals(84, $readings[$out->id]);

        $entry = $this->actingAs($operator)->getJson(route('operator.logsheet.export-data', $period))->assertOk()->json('entries.0');
        $this->assertFalse($entry['grouped']);
        $this->assertSame(['Load', 'Coolant Temp 1', 'Coolant Temp 2', 'Coolant Temp IN', 'Coolant Temp OUT', 'Lube Oil Temp'], array_slice(array_column($entry['parameters'], 'label'), 0, 6));
        $this->assertEquals(84, $entry['rows'][0]['values']['p_'.$out->id]);

        $pdf = $this->actingAs($operator)->get(route('operator.logsheet.pdf', $period))->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_a_machine_that_was_given_another_form_keeps_it(): void
    {
        $mirrlees = LogsheetTemplate::query()->where('code', 'mirrlees-pltd-poasia')->sole();
        $special = Machine::factory()->create(['unit_id' => $this->containerized->id, 'is_active' => true, 'logsheet_template_id' => $mirrlees->id]);

        $this->seed(PoasiaContainerizedLogsheetSeeder::class);

        $this->assertSame($mirrlees->id, $special->fresh()->logsheet_template_id);
        $this->assertNotNull($this->cummins->fresh()->logsheet_template_id);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rowsOf(LogsheetTemplate $template): array
    {
        return LogsheetParameter::query()->ofTemplate($template)->orderBy('id')->get()
            ->map(fn (LogsheetParameter $p): array => $p->getAttributes())->all();
    }

    private function param(LogsheetTemplate $template, string $code): LogsheetParameter
    {
        return LogsheetParameter::query()->ofTemplate($template)->where('code', $code)->sole();
    }

    private function openSheet(Unit $unit, Machine $machine, string $date = '2026-12-24'): TestResponse
    {
        return $this->actingAs($this->userWithRole(RoleName::Operator, $unit))->get(route('operator.logsheet.index', [
            'unit_id' => $unit->id, 'engine_id' => $machine->id, 'log_date' => $date,
        ]))->assertOk();
    }
}
