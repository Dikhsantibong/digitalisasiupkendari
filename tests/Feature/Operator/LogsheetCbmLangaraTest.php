<?php

namespace Tests\Feature\Operator;

use App\Enums\RoleName;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\Unit;
use App\Services\Operator\LogsheetLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Logsheet CBM per mesin of PLTD Langara (user, 2026-12-20): two lembar
 * added to the machine's own template, without touching any other template.
 * Read only at 18:00–21:00 and never locked (user, 2026-12-21).
 */
class LogsheetCbmLangaraTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_20_065259_add_cbm_logsheet_to_pltd_langara_templates.php';

    private const PEAK_MIGRATION = 'migrations/2026_12_21_151308_set_pltd_langara_cbm_sheets_to_peak_hours_always_open.php';

    private const PEAK_SLOTS = ['18:00', '19:00', '20:00', '21:00'];

    private const CBM_TEMPLATES = ['man-1-pltd-langara', 'man-2-pltd-langara', 'caterpillar-pltd-langara', 'cummins-pltd-langara', 'mitsubishi-pltd-langara'];

    private Unit $langara;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->travelTo(Carbon::parse('2026-12-20 00:30', 'Asia/Makassar'));
        $this->langara = Unit::factory()->create(['code' => 'PLTD-LANGARA', 'name' => 'PLTD Langara']);
    }

    /**
     * @return array<string, array{0: string, 1: int, 2: int, 3: array<string, int>, 4: array<string, int>}>
     */
    public static function forms(): array
    {
        $operation = ['AMPERE' => 3, 'BATTERAI TEMP' => 2, 'TURBOCHARGER' => 4];

        return [
            'MAN #1' => ['man-1-pltd-langara', 18, 18, $operation, ['TEMPERATUR GAS BUANG' => 10, 'TEMPERATUR BAUT CAP MAIN BEARING' => 7, 'TEMP CARTER' => 1]],
            'MAN #2' => ['man-2-pltd-langara', 18, 21, $operation, ['TEMPERATUR GAS BUANG' => 12, 'TEMPERATUR BAUT CAP MAIN BEARING' => 8, 'TEMP CARTER' => 1]],
            'CATERPILLAR' => ['caterpillar-pltd-langara', 18, 14, $operation, ['TEMPERATUR GAS BUANG' => 6, 'TEMPERATUR BAUT CAP MAIN BEARING' => 7, 'TEMP CARTER' => 1]],
            'CUMMINS' => ['cummins-pltd-langara', 18, 16, ['VOLTAGE' => 3, 'AMPERE' => 3, 'BATTERAI TEMP' => 2], ['TEMPERATUR GAS BUANG' => 6, 'TEMPERATUR BLOCK' => 7, 'TURBOCHARGER TEMP' => 2]],
            'MITSUBISHI' => ['mitsubishi-pltd-langara', 30, 24, ['CRANKCASE DOOR' => 16, 'MAIN BEARING STUD TEMPERATURE' => 9, 'TEMP. BEARING TURBO' => 4], ['LUB OIL' => 2, 'VOLTAGE' => 3, 'CURRENT' => 3, 'EXCITER' => 2, 'GENERATOR' => 3, 'TRAFO' => 2, 'BATTERY' => 5, 'ALTERNATOR' => 2]],
        ];
    }

    /**
     * @param  array<string, int>  $firstHeads
     * @param  array<string, int>  $secondHeads
     */
    #[DataProvider('forms')]
    public function test_each_machine_has_two_cbm_lembar_read_at_18_to_21_with_the_columns_of_its_form(string $code, int $first, int $second, array $firstHeads, array $secondHeads): void
    {
        $template = LogsheetTemplate::query()->where('code', $code)->sole();

        foreach (['cbm-1' => [$first, $firstHeads], 'cbm-2' => [$second, $secondHeads]] as $key => [$count, $heads]) {
            $sheet = $template->sheet($key);
            $this->assertSame($key, $sheet['key']);
            $this->assertStringStartsWith('Logsheet CBM', $sheet['name']);
            $this->assertSame('Jam 18:00 - 21:00', $sheet['interval']);
            $this->assertSame(self::PEAK_SLOTS, $sheet['slots']);
            $this->assertTrue($sheet['min_max']);
            $this->assertTrue($sheet['always_open']);
            $this->assertFalse($sheet['summary'], 'A summary lembar would drop out of the hourly reminders.');

            $parameters = LogsheetParameter::query()->ofSheet($template, $key)->orderBy('sort_order')->get();
            $this->assertCount($count, $parameters);
            $topRow = collect(LogsheetLayout::headerRows($parameters)[0]);
            foreach ($heads as $label => $columns) {
                $this->assertSame($columns, $topRow->firstWhere('label', $label)['colspan'] ?? null, "{$code} {$key} {$label}");
            }
        }

        // The main logsheet stays first, hourly and time-locked, and keeps the only LOAD.
        $this->assertSame('logsheet-1', $template->sheetList()[0]['key']);
        $this->assertCount(24, $template->sheet('logsheet-1')['slots']);
        $this->assertFalse($template->sheet('logsheet-1')['always_open']);
        $this->assertSame(['logsheet-1'], LogsheetParameter::query()->where('template_id', $template->id)->where('code', 'LOAD')->pluck('sheet_key')->all());
    }

    public function test_the_operator_fills_a_cbm_lembar_next_to_the_main_logsheet_and_prints_it(): void
    {
        $template = LogsheetTemplate::query()->where('code', 'mitsubishi-pltd-langara')->sole();
        $engine = $this->machine('MITSUBISHI #2', $template);
        $operator = $this->userWithRole(RoleName::Operator, $this->langara);
        $period = ['unit_id' => $this->langara->id, 'engine_id' => $engine->id, 'log_date' => '2026-12-20'];
        $id = LogsheetParameter::query()->where('template_id', $template->id)->pluck('id', 'code');

        foreach ([
            ['logsheet-1', ['LOAD' => '500']],
            ['cbm-1', ['CBM_LOAD' => '984', 'CBM_CRANKCASE_DOOR_16' => '74']],
            ['cbm-2', ['CBM_LUB_OIL_PRESS' => '7.37', 'CBM_GENERATOR_WINDING_TEMP' => '70,67,69', 'CBM_COS_PHI' => '0.98']],
        ] as [$lembar, $values]) {
            $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + [
                'lembar' => $lembar,
                'sheet' => ['18:00' => collect($values)->mapWithKeys(fn (string $value, string $code): array => ['p_'.$id[$code] => $value])->all()],
            ])->assertSessionHasNoErrors();
        }

        $logsheet = OperatorLogsheet::query()->where('engine_id', $engine->id)->sole();
        $value = fn (string $code, string $column = 'value'): mixed => $logsheet->readings()->where('parameter_id', $id[$code])->value($column);
        $this->assertEquals(500, $value('LOAD'));
        $this->assertEquals(984, $value('CBM_LOAD'));
        $this->assertEquals(7.37, $value('CBM_LUB_OIL_PRESS'));
        $this->assertSame('70,67,69', $value('CBM_GENERATOR_WINDING_TEMP', 'value_text'));

        $this->actingAs($operator)->get(route('operator.logsheet.index', $period + ['lembar' => 'cbm-1']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('sheets', 3)
                ->where('active_sheet.key', 'cbm-1')
                ->where('active_sheet.name', 'Logsheet CBM 1 (Temperatur)')
                ->where('active_sheet.min_max', true)
                ->where('stats', fn ($stats): bool => str_contains(json_encode($stats), '984'))
                ->where('active_sheet.always_open', true)
                ->has('parameters', 30)
                ->has('rows', 4));

        foreach (['cbm-1', 'cbm-2'] as $lembar) {
            $pdf = $this->actingAs($operator)->get(route('operator.logsheet.pdf', $period + ['lembar' => $lembar]))->assertOk();
            $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        }
    }

    public function test_the_footer_shows_max_then_min_like_the_form(): void
    {
        $template = LogsheetTemplate::query()->where('code', 'man-1-pltd-langara')->sole();
        $parameters = LogsheetParameter::query()->ofSheet($template, 'cbm-1')->where('code', 'CBM_LOAD')->get();
        $key = 'p_'.$parameters->first()->id;
        $rows = [['time_slot' => '18:00', 'values' => [$key => '110']], ['time_slot' => '19:00', 'values' => [$key => '215']]];

        $this->assertSame(
            [['label' => 'MAX', 'values' => [$key => '215']], ['label' => 'MIN', 'values' => [$key => '110']]],
            LogsheetLayout::footerRows($template->sheet('cbm-1'), $parameters, $rows),
        );
        $this->assertSame([], LogsheetLayout::footerRows($template->sheet('logsheet-1'), $parameters, $rows));
    }

    public function test_the_migration_changes_no_other_template_and_running_it_again_does_nothing(): void
    {
        $migration = require database_path(self::MIGRATION);
        $others = fn (): array => [
            DB::table('logsheet_templates')->whereNotIn('code', self::CBM_TEMPLATES)->orderBy('id')->get()->toArray(),
            DB::table('logsheet_parameters')->whereNotIn('template_id', DB::table('logsheet_templates')->whereIn('code', self::CBM_TEMPLATES)->pluck('id'))->orderBy('id')->get()->toArray(),
        ];
        $mainLembar = fn (): array => DB::table('logsheet_parameters')->whereIn('sheet_key', ['logsheet-1', 'logsheet-2'])->orderBy('id')->get()->toArray();
        $cbm = fn (): int => DB::table('logsheet_parameters')->whereIn('sheet_key', ['cbm-1', 'cbm-2'])->count();

        $after = [$others(), $mainLembar()];
        $this->assertNotEmpty($after[0][0]);
        $this->assertSame(195, $cbm());

        $migration->up();
        $this->assertSame(195, $cbm());

        $migration->down();
        $this->assertSame(0, $cbm());
        $this->assertEquals($after, [$others(), $mainLembar()], 'Without the CBM lembar everything else is the same.');

        $migration->up();
        $this->assertSame(195, $cbm());
        $this->assertEquals($after, [$others(), $mainLembar()]);
    }

    public function test_a_template_also_used_by_another_unit_is_left_alone(): void
    {
        $migration = require database_path(self::MIGRATION);
        $migration->down();
        $cummins = LogsheetTemplate::query()->where('code', 'cummins-pltd-langara')->sole();
        Machine::factory()->create(['unit_id' => Unit::factory()->create(['name' => 'PLTD Lain'])->id, 'logsheet_template_id' => $cummins->id]);

        $migration->up();

        $this->assertSame(['logsheet-1'], array_column($cummins->fresh()->sheetList(), 'key'));
        $this->assertSame(['logsheet-1', 'logsheet-2', 'cbm-1', 'cbm-2'], array_column(LogsheetTemplate::query()->where('code', 'man-1-pltd-langara')->sole()->sheetList(), 'key'));
    }

    public function test_the_template_editor_keeps_the_max_min_rows(): void
    {
        $template = LogsheetTemplate::query()->where('code', 'cummins-pltd-langara')->sole();

        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))->put(route('operator.logsheet-template.update', $template), [
            'name' => $template->name,
            'sheets' => $template->sheetList(),
            'parameters' => LogsheetParameter::query()->ofTemplate($template)->orderBy('sort_order')->get()
                ->map(fn (LogsheetParameter $p): array => $p->only(['id', 'sheet_key', 'code', 'group_label', 'name', 'sub_channel', 'unit_of_measure', 'input_type', 'is_active']))->all(),
        ])->assertSessionHasNoErrors();

        $this->assertTrue($template->refresh()->sheet('cbm-1')['min_max']);
        $this->assertFalse($template->sheet('logsheet-1')['min_max']);
        $this->assertTrue($template->sheet('cbm-1')['always_open']);
        $this->assertSame(self::PEAK_SLOTS, $template->sheet('cbm-1')['slots']);
        $this->assertFalse($template->sheet('logsheet-1')['always_open']);
    }

    public function test_the_cbm_hours_stay_open_and_editable_after_they_pass_while_the_main_logsheet_locks(): void
    {
        $template = LogsheetTemplate::query()->where('code', 'man-1-pltd-langara')->sole();
        $engine = $this->machine('MAN #1', $template);
        $operator = $this->userWithRole(RoleName::Operator, $this->langara);
        $period = ['unit_id' => $this->langara->id, 'engine_id' => $engine->id, 'log_date' => '2026-12-20'];
        $load = LogsheetParameter::query()->ofSheet($template, 'cbm-1')->where('code', 'CBM_LOAD')->value('id');
        $mainLoad = LogsheetParameter::query()->ofSheet($template, 'logsheet-1')->where('code', 'LOAD')->value('id');

        // Two days later every hour of 2026-12-20 is long past.
        $this->travelTo(Carbon::parse('2026-12-22 09:00', 'Asia/Makassar'));

        $this->actingAs($operator)->get(route('operator.logsheet.index', $period + ['lembar' => 'cbm-1']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('slots', self::PEAK_SLOTS)
                ->where('locked_slots', []));
        $this->actingAs($operator)->get(route('operator.logsheet.index', $period + ['lembar' => 'logsheet-1']))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('locked_slots', 24));

        // Filled, then edited again — the whole sheet and a single hour.
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['lembar' => 'cbm-1', 'sheet' => ['18:00' => ['p_'.$load => '410'], '21:00' => ['p_'.$load => '380']]])
            ->assertSessionHasNoErrors();
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['lembar' => 'cbm-1', 'sheet' => ['18:00' => ['p_'.$load => '420']]])
            ->assertSessionHasNoErrors();
        $this->actingAs($operator)->post(route('operator.logsheet.store'), $period + ['lembar' => 'cbm-1', 'time_slot' => '21:00', 'values' => ['p_'.$load => '390']])
            ->assertSessionHasNoErrors();

        $readings = OperatorLogsheet::query()->where('engine_id', $engine->id)->sole()->readings()->where('parameter_id', $load)->pluck('value', 'time_slot');
        $this->assertEquals(['18:00' => 420, '21:00' => 390], $readings->sortKeys()->all());

        // Only 18:00–21:00 are CBM hours; the main logsheet keeps its time lock.
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['lembar' => 'cbm-1', 'sheet' => ['01:00' => ['p_'.$load => '1']]])
            ->assertStatus(422);
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['lembar' => 'logsheet-1', 'sheet' => ['18:00' => ['p_'.$mainLoad => '500']]])
            ->assertSessionHasErrors('sheet');
    }

    public function test_the_peak_hours_migration_only_changes_the_cbm_lembar_and_rolls_back(): void
    {
        $migration = require database_path(self::PEAK_MIGRATION);
        $others = fn (): array => DB::table('logsheet_templates')->whereNotIn('code', self::CBM_TEMPLATES)->orderBy('id')->get()->toArray();
        $mainLembar = fn (): array => collect(LogsheetTemplate::query()->whereIn('code', self::CBM_TEMPLATES)->orderBy('id')->get())
            ->map(fn (LogsheetTemplate $t): array => array_values(array_filter($t->sheetList(), fn (array $sheet): bool => ! str_starts_with($sheet['key'], 'cbm-'))))->all();
        $before = [$others(), $mainLembar()];

        $migration->down();
        $sheet = LogsheetTemplate::query()->where('code', 'cummins-pltd-langara')->sole()->sheet('cbm-2');
        $this->assertCount(24, $sheet['slots']);
        $this->assertSame('Setiap Jam', $sheet['interval']);
        $this->assertFalse($sheet['always_open']);
        $this->assertEquals($before, [$others(), $mainLembar()]);

        $migration->up();
        $migration->up();
        $sheet = LogsheetTemplate::query()->where('code', 'cummins-pltd-langara')->sole()->sheet('cbm-2');
        $this->assertSame(self::PEAK_SLOTS, $sheet['slots']);
        $this->assertTrue($sheet['always_open']);
        $this->assertEquals($before, [$others(), $mainLembar()]);
    }

    private function machine(string $name, LogsheetTemplate $template): Machine
    {
        return Machine::factory()->create(['unit_id' => $this->langara->id, 'name' => $name, 'is_active' => true, 'logsheet_template_id' => $template->id]);
    }
}
