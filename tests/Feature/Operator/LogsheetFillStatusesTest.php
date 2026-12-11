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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * A lembar may stay fillable outside OPS (user, 2026-12-11): PLTD Poasia's
 * Logsheet CCR 2 is still read while the machine is RSH; other lembar are not.
 */
class LogsheetFillStatusesTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Machine $engine;

    private LogsheetTemplate $template;

    private LogsheetParameter $lokal;

    private LogsheetParameter $ccr;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->travelTo(Carbon::parse('2026-08-10 01:10', 'Asia/Makassar'));
        $this->unit = Unit::factory()->create();
        $this->template = LogsheetTemplate::query()->create([
            'code' => 'uji-ccr', 'name' => 'Uji CCR', 'is_default' => false,
            'sheets' => [
                ['key' => 'lokal-01', 'name' => 'Lokal 01', 'interval' => 'Setiap Jam', 'slots' => ['01:00', '02:00']],
                ['key' => 'ccr-02', 'name' => 'CCR 2', 'interval' => 'Setiap Jam', 'slots' => ['01:00', '02:00'], 'fill_statuses' => ['RSH']],
            ],
        ]);
        $this->lokal = LogsheetParameter::factory()->create(['template_id' => $this->template->id, 'sheet_key' => 'lokal-01', 'code' => 'L1', 'input_type' => 'number', 'is_active' => true]);
        $this->ccr = LogsheetParameter::factory()->create(['template_id' => $this->template->id, 'sheet_key' => 'ccr-02', 'code' => 'C1', 'input_type' => 'number', 'is_active' => true]);
        $this->engine = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'logsheet_template_id' => $this->template->id]);
        OperatorLogsheet::query()->create(['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'log_date' => '2026-08-10', 'status' => LogsheetStatus::Draft, 'machine_status' => MachineStatus::Rsh]);
    }

    public function test_ccr_2_is_filled_while_rsh_and_other_lembar_stay_locked(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $period = ['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'log_date' => '2026-08-10'];

        $this->actingAs($operator)->post(route('operator.logsheet.store'), $period + ['lembar' => 'lokal-01', 'time_slot' => '01:00', 'values' => ['p_'.$this->lokal->id => '5']])
            ->assertSessionHasErrors('machine_status');

        $this->actingAs($operator)->post(route('operator.logsheet.store'), $period + ['lembar' => 'ccr-02', 'time_slot' => '01:00', 'values' => ['p_'.$this->ccr->id => '120']])
            ->assertSessionHasNoErrors();
        // The same with the hour's status sent (the page sends RSH), via the sheet save.
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['lembar' => 'ccr-02', 'sheet' => ['02:00' => ['p_'.$this->ccr->id => '130']], 'statuses' => ['02:00' => 'RSH']])
            ->assertSessionHasNoErrors();

        $logsheet = OperatorLogsheet::query()->sole();
        $this->assertSame(['120', '130'], $logsheet->readings()->orderBy('time_slot')->pluck('value')->map(fn ($v): string => (string) (float) $v)->all());
        // The machine stays RSH: filling CCR 2 does not mark it OPS.
        $this->assertSame(MachineStatus::Rsh, $logsheet->currentMachineStatus());
        $this->assertSame(['01:00' => 'RSH', '02:00' => 'RSH'], $logsheet->slot_statuses);

        $this->actingAs($operator)->get(route('operator.logsheet.index', $period + ['lembar' => 'ccr-02']))
            ->assertInertia(fn ($page) => $page
                ->where('active_sheet.fill_statuses', ['RSH'])
                ->where('machine_statuses.0.fill_sheets', ['ccr-02']));
    }

    public function test_the_template_editor_keeps_the_setting(): void
    {
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $save = fn (array $ccrStatuses) => $this->actingAs($admin)->put(route('operator.logsheet-template.update', $this->template), [
            'name' => 'Uji CCR', 'machine_ids' => [$this->engine->id],
            'sheets' => [
                ['key' => 'lokal-01', 'name' => 'Lokal 01', 'interval' => 'Setiap Jam', 'summary' => false, 'slots' => ['01:00'], 'fill_statuses' => []],
                ['key' => 'ccr-02', 'name' => 'CCR 2', 'interval' => 'Setiap Jam', 'summary' => false, 'slots' => ['01:00'], 'fill_statuses' => $ccrStatuses],
            ],
            'parameters' => [
                ['id' => $this->lokal->id, 'sheet_key' => 'lokal-01', 'code' => 'L1', 'name' => 'L1', 'input_type' => 'number', 'is_active' => true],
                ['id' => $this->ccr->id, 'sheet_key' => 'ccr-02', 'code' => 'C1', 'name' => 'C1', 'input_type' => 'number', 'is_active' => true],
            ],
        ]);

        $save(['RSH', 'OPS'])->assertSessionHasErrors('sheets.1.fill_statuses.1');
        $save(['RSH'])->assertSessionHasNoErrors();

        $this->assertSame([[], ['RSH']], array_column($this->template->fresh()->sheetList(), 'fill_statuses'));
    }
}
