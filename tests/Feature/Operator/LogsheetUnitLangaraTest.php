<?php

namespace Tests\Feature\Operator;

use App\Enums\MachineStatus;
use App\Enums\RoleName;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReading;
use App\Models\OperatorUnitLogsheet;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\LogsheetParameterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Beban Mesin dan Penyulang PLTD Langara (user, 2027-01-01): one sheet per day
 * for all mesin, filled every hour, next to the logsheets per mesin.
 */
class LogsheetUnitLangaraTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const MESIN = ['LANGARA_MAN_1_KW', 'LANGARA_MAN_2_KW', 'LANGARA_CATERPILLAR_KW', 'LANGARA_CUMMINS_1_KW', 'LANGARA_CUMMINS_2_KW', 'LANGARA_MITSUBISHI_1_KW', 'LANGARA_MITSUBISHI_2_KW'];

    private Unit $langara;

    private Machine $man;

    private LogsheetTemplate $template;

    private User $operator;

    /** @var Collection<string, LogsheetParameter> */
    private Collection $parameters;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->seed(LogsheetParameterSeeder::class);
        $this->travelTo(Carbon::parse('2027-01-01 08:30', 'Asia/Makassar'));

        $this->langara = Unit::factory()->create(['code' => 'PLTD-LANGARA', 'name' => 'PLTD Langara']);
        $this->man = Machine::factory()->create([
            'unit_id' => $this->langara->id,
            'name' => 'MAN #1',
            'is_active' => true,
            'logsheet_template_id' => LogsheetTemplate::query()->where('code', 'man-1-pltd-langara')->value('id'),
        ]);
        $this->migrateLangara();
        $this->template = LogsheetTemplate::query()->where('code', 'beban-mesin-penyulang-pltd-langara')->sole();
        $this->parameters = LogsheetParameter::query()->ofTemplate($this->template)->get()->keyBy('code');
        $this->operator = $this->userWithRole(RoleName::Operator, $this->langara);
    }

    private function migrateLangara(): void
    {
        (require database_path('migrations/2027_01_01_121909_let_pltd_langara_fill_beban_mesin_penyulang_for_all_machines.php'))->up();
    }

    /**
     * @return array<string, mixed>
     */
    private function sheet(array $with = []): array
    {
        return ['unit_id' => $this->langara->id, 'log_date' => '2027-01-01', 'gabungan' => 1, ...$with];
    }

    /**
     * @param  array<string, int|float|string|null>  $byCode
     * @return array<string, int|float|string|null>
     */
    private function values(array $byCode): array
    {
        return collect($byCode)->mapWithKeys(fn (mixed $value, string $code): array => ['p_'.$this->parameters[$code]->id => $value])->all();
    }

    public function test_the_unit_offers_one_sheet_for_all_its_machines_beside_the_logsheets_per_machine(): void
    {
        $this->actingAs($this->operator)->get(route('operator.logsheet.index', ['unit_id' => $this->langara->id, 'log_date' => '2027-01-01']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('filters.engine_id', $this->man->id)
                ->missing('filters.gabungan')
                ->where('unit_sheet.name', 'Beban Mesin dan Penyulang')
                ->where('unit_sheet.open', false)
                ->where('unit_sheet.filled', 0)
                ->where('unit_sheet.total', 24)
                ->where('template.name', fn (string $name): bool => str_contains($name, 'MAN #1')));

        $this->get(route('operator.logsheet.index', $this->sheet()))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('filters.gabungan', 1)
                ->where('unit_sheet.open', true)
                ->where('unit_sheet.title', 'FORM LOGSHEET BEBAN MESIN DAN PENYULANG SENTRAL PLTD LANGARA')
                ->where('unit_sheet.document', 'No. Dokumen FMKD-306-14.2.1-Ff · Revisi 01 · 15 Oktober 2024')
                ->has('parameters', 19)
                ->has('rows', 24)
                ->where('rows.0.time_slot', '01:00')
                ->where('rows.23.time_slot', '24:00')
                // TOTAL adds up the seven mesin, not the feeders.
                ->where('parameters.7.sum_of', collect(self::MESIN)->map(fn (string $code): int => $this->parameters[$code]->id)->all())
                ->where('parameters.8.sum_of', [])
                ->has('stats', 3)
                ->where('can_write', true));
    }

    public function test_an_hour_and_a_table_of_hours_are_kept_in_one_sheet_of_the_unit(): void
    {
        $this->actingAs($this->operator)->post(route('operator.logsheet.store'), $this->sheet([
            'time_slot' => '08:00',
            'values' => $this->values(['LANGARA_MAN_1_KW' => 400, 'LANGARA_CUMMINS_2_KW' => 250.5, 'LOAD' => 650.5, 'LANGARA_KET' => 'Normal']),
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $this->post(route('operator.logsheet.sheet'), $this->sheet([
            'shift' => 'A',
            'sheet' => [
                '09:00' => $this->values(['LANGARA_MAN_1_KW' => 410, 'LOAD' => 410, 'LANGARA_FEEDER_MUNSE_R' => 12.5]),
                '10:00' => $this->values(['LANGARA_MAN_1_KW' => 420, 'LOAD' => 420]),
            ],
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $sheet = OperatorUnitLogsheet::query()->with('readings')->sole();
        $this->assertSame($this->langara->id, $sheet->unit_id);
        $this->assertSame($this->template->id, $sheet->template_id);
        $this->assertSame('A', $sheet->shift);
        $this->assertSame($this->operator->id, $sheet->input_by);
        $this->assertCount(9, $sheet->readings);
        $this->assertSame('Normal', $sheet->readings->firstWhere('parameter_id', $this->parameters['LANGARA_KET']->id)->value_text);

        // The logsheets per mesin, and all that is counted from them, are not touched.
        $this->assertSame(0, OperatorLogsheet::query()->count());
        $this->assertSame(0, OperatorLogsheetReading::query()->count());

        $this->get(route('operator.logsheet.index', $this->sheet()))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('unit_sheet.filled', 3)
            ->where('rows.7.filled', true)
            ->where('rows.7.values.p_'.$this->parameters['LANGARA_CUMMINS_2_KW']->id, '250.5')
            ->where('rows.7.values.p_'.$this->parameters['LANGARA_KET']->id, 'Normal')
            ->where('rows.10.filled', false));

        // Emptying an hour clears it.
        $this->post(route('operator.logsheet.store'), $this->sheet(['time_slot' => '10:00', 'values' => $this->values(['LANGARA_MAN_1_KW' => null, 'LOAD' => null])]))->assertSessionHasNoErrors();
        $this->assertCount(7, $sheet->fresh()->readings);
    }

    public function test_it_is_filled_whatever_the_status_of_the_machines_and_the_hours_lock_as_usual(): void
    {
        OperatorLogsheet::factory()->create([
            'unit_id' => $this->langara->id, 'engine_id' => $this->man->id, 'log_date' => '2027-01-01', 'machine_status' => MachineStatus::Mo,
        ]);

        $this->actingAs($this->operator)->post(route('operator.logsheet.store'), $this->sheet(['time_slot' => '08:00', 'values' => $this->values(['LOAD' => 300])]))
            ->assertSessionHasNoErrors();
        $this->post(route('operator.logsheet.store'), $this->sheet(['time_slot' => '05:00', 'values' => $this->values(['LOAD' => 300])]))
            ->assertSessionHasErrors('time_slot');
        $this->assertSame(['08:00'], OperatorUnitLogsheet::query()->sole()->readings->map(fn ($reading): string => substr($reading->time_slot, 0, 5))->all());

        // A corrector saves the locked hour; the status an hour of a mesin would get is ignored.
        $this->actingAs($this->userWithRole(RoleName::TeamLeaderOphar, $this->langara))
            ->post(route('operator.logsheet.sheet'), $this->sheet(['statuses' => ['05:00' => 'RSH'], 'sheet' => ['05:00' => $this->values(['LOAD' => 280])]]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertCount(2, OperatorUnitLogsheet::query()->sole()->readings);
        $this->assertSame(MachineStatus::Mo, OperatorLogsheet::query()->sole()->machine_status);

        // It has no status mesin of its own.
        $this->actingAs($this->operator)->post(route('operator.logsheet.status'), $this->sheet(['machine_status' => 'RSH']))->assertNotFound();
    }

    public function test_other_units_have_no_such_sheet_and_cannot_reach_this_one(): void
    {
        $other = Unit::factory()->create(['code' => 'PLTD-LAIN']);
        $engine = Machine::factory()->create(['unit_id' => $other->id, 'is_active' => true]);
        $operator = $this->userWithRole(RoleName::Operator, $other);

        $this->actingAs($operator)->get(route('operator.logsheet.index', ['unit_id' => $other->id, 'log_date' => '2027-01-01', 'gabungan' => 1]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('unit_sheet', null)
                ->where('filters.engine_id', $engine->id)
                ->missing('filters.gabungan'));

        $hour = ['time_slot' => '08:00', 'values' => $this->values(['LOAD' => 1])];
        $this->post(route('operator.logsheet.store'), ['unit_id' => $other->id, 'log_date' => '2027-01-01', 'gabungan' => 1, ...$hour])->assertNotFound();
        $this->post(route('operator.logsheet.store'), $this->sheet($hour))->assertForbidden();
        $this->get(route('operator.logsheet.pdf', $this->sheet()))->assertForbidden();
        $this->assertSame(0, OperatorUnitLogsheet::query()->count());
    }

    public function test_the_pdf_and_the_excel_carry_the_form_alone_or_with_all_machines(): void
    {
        $this->actingAs($this->operator)->post(route('operator.logsheet.store'), $this->sheet(['time_slot' => '08:00', 'values' => $this->values(['LANGARA_MAN_1_KW' => 400, 'LOAD' => 400])]))
            ->assertSessionHasNoErrors();

        $pdf = $this->get(route('operator.logsheet.pdf', $this->sheet(['include_summary' => 1])))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));

        $alone = $this->getJson(route('operator.logsheet.export-data', $this->sheet(['date_from' => '2026-12-31', 'date_to' => '2027-01-01', 'log_date' => null, 'only_filled' => 1, 'include_summary' => 1])))
            ->assertOk()->json();
        $this->assertSame(['Beban Mesin dan Penyulang'], array_column($alone['entries'], 'engine'));
        $this->assertSame('FORM LOGSHEET BEBAN MESIN DAN PENYULANG SENTRAL PLTD LANGARA', $alone['entries'][0]['unitSheet']['title']);
        $this->assertNull($alone['entries'][0]['machineStatus']);
        $this->assertEquals(400, collect($alone['entries'][0]['rows'])->firstWhere('time_slot', '08:00')['values']['p_'.$this->parameters['LOAD']->id]);

        // "Semua Mesin" of one day prints the mesin, then the sheet of the unit.
        $all = $this->getJson(route('operator.logsheet.export-data', ['unit_id' => $this->langara->id, 'log_date' => '2027-01-01', 'engine_scope' => 'all', 'sheet_scope' => 'all', 'include_summary' => 1]))
            ->assertOk()->json();
        $this->assertSame(['MAN #1', 'Beban Mesin dan Penyulang'], array_values(array_unique(array_column($all['entries'], 'engine'))));
        $this->assertSame(1, $all['meta']['total_machines']);
        $this->assertNull($all['entries'][0]['unitSheet']);
        $this->assertSame('Satu lembar untuk semua mesin', collect($all['summary'])->firstWhere('engine', 'Beban Mesin dan Penyulang')['machine_status_label']);
    }

    public function test_the_template_editor_names_the_unit_and_keeps_columns_that_hold_readings(): void
    {
        $this->actingAs($this->operator)->post(route('operator.logsheet.store'), $this->sheet(['time_slot' => '08:00', 'values' => $this->values(['LOAD' => 400])]))
            ->assertSessionHasNoErrors();

        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $this->actingAs($admin)->get(route('operator.logsheet-template.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('templates', fn (Collection $templates): bool => $templates->pluck('unit', 'id')->filter()->all() === [$this->template->id => 'PLTD Langara']));

        $this->delete(route('operator.logsheet-template.destroy', $this->template));
        $this->assertModelExists($this->template);
        $this->assertCount(1, OperatorUnitLogsheet::query()->sole()->readings);
    }

    public function test_the_migration_only_runs_for_pltd_langara_and_can_run_twice(): void
    {
        $before = LogsheetParameter::query()->ofTemplate($this->template)->count();
        $this->migrateLangara();
        $this->assertSame($before, LogsheetParameter::query()->ofTemplate($this->template)->count());
        $this->assertSame([$this->langara->id], LogsheetTemplate::query()->whereNotNull('unit_id')->pluck('unit_id')->all());

        // Removed from Master Data before the migration ran: the form is made again.
        LogsheetTemplate::query()->whereKey($this->template->id)->delete();
        $this->migrateLangara();
        $this->assertSame(19, LogsheetTemplate::forUnit($this->langara->id)->parameters()->count());

        LogsheetTemplate::query()->update(['unit_id' => null]);
        $this->langara->update(['code' => 'PLTD-X']);
        $this->migrateLangara();
        $this->assertSame(0, LogsheetTemplate::query()->whereNotNull('unit_id')->count());
    }
}
