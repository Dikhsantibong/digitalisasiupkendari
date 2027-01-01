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
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The reviewer's logsheet (user, 2027-01-01): every lembar of the mesin with
 * all its parameters at once, also while the mesin stands still, and a running
 * mesin opened first.
 */
class LogsheetReviewSheetsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Machine $stopped;

    private Machine $running;

    private LogsheetParameter $load;

    private LogsheetParameter $temperature;

    private LogsheetParameter $cbm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->travelTo(Carbon::parse('2026-08-10 04:00', 'Asia/Makassar'));
        $this->unit = Unit::factory()->create();
        $template = LogsheetTemplate::query()->create([
            'code' => 'uji-lembar', 'name' => 'Uji Lembar', 'is_default' => false,
            'sheets' => [
                ['key' => 'operasi', 'name' => 'Logsheet 1', 'interval' => 'Setiap Jam', 'slots' => ['01:00', '02:00']],
                ['key' => 'cbm', 'name' => 'Logsheet CBM', 'interval' => 'Jam 18:00', 'slots' => ['18:00'], 'min_max' => true],
            ],
        ]);
        // The CBM column has the lowest sort_order: the figures still come from the first lembar.
        $this->cbm = LogsheetParameter::factory()->create(['template_id' => $template->id, 'sheet_key' => 'cbm', 'code' => 'CBM_LOAD', 'name' => 'Beban CBM', 'sort_order' => 1, 'is_active' => true]);
        $this->load = LogsheetParameter::factory()->create(['template_id' => $template->id, 'sheet_key' => 'operasi', 'code' => 'LOAD', 'name' => 'Beban', 'sort_order' => 2, 'is_active' => true]);
        $this->temperature = LogsheetParameter::factory()->create(['template_id' => $template->id, 'sheet_key' => 'operasi', 'code' => 'T1', 'name' => 'Temperatur', 'sort_order' => 3, 'is_active' => true]);

        $this->stopped = Machine::factory()->create(['name' => 'A Berhenti', 'unit_id' => $this->unit->id, 'is_active' => true, 'logsheet_template_id' => $template->id]);
        $this->running = Machine::factory()->create(['name' => 'B Jalan', 'unit_id' => $this->unit->id, 'is_active' => true, 'logsheet_template_id' => $template->id]);

        OperatorLogsheet::query()->create(['unit_id' => $this->unit->id, 'engine_id' => $this->stopped->id, 'log_date' => '2026-08-10', 'status' => LogsheetStatus::Draft, 'machine_status' => MachineStatus::Rsh]);
        $logsheet = OperatorLogsheet::query()->create(['unit_id' => $this->unit->id, 'engine_id' => $this->running->id, 'log_date' => '2026-08-10', 'status' => LogsheetStatus::Draft, 'machine_status' => MachineStatus::Ops]);
        $logsheet->readings()->createMany([
            ['time_slot' => '01:00', 'parameter_id' => $this->load->id, 'value' => 450],
            ['time_slot' => '02:00', 'parameter_id' => $this->load->id, 'value' => 470],
            ['time_slot' => '18:00', 'parameter_id' => $this->cbm->id, 'value' => 900],
        ]);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function open(RoleName $role, array $query = []): AssertableInertia
    {
        $user = $role === RoleName::SuperAdmin ? $this->userWithRole($role) : $this->userWithRole($role, $this->unit);
        $page = null;
        $this->actingAs($user)
            ->get(route('operator.logsheet.index', ['unit_id' => $this->unit->id, 'log_date' => '2026-08-10', ...$query]))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $assert) use (&$page): void {
                $page = $assert;
            });

        return $page;
    }

    public function test_a_reviewer_opens_a_running_machine_with_every_lembar_and_parameter(): void
    {
        foreach ([RoleName::SuperAdmin, RoleName::TeamLeaderOperasi, RoleName::KoordinatorOperasi] as $role) {
            $this->open($role)
                ->where('filters.engine_id', $this->running->id)
                ->has('review_sheets', 2)
                ->where('review_sheets.0.name', 'Logsheet 1')
                ->where('review_sheets.0.parameters.0.id', $this->load->id)
                ->where('review_sheets.0.parameters.1.id', $this->temperature->id)
                ->where('review_sheets.0.rows.1.values.p_'.$this->load->id, '470')
                ->where('review_sheets.0.rows.1.values.p_'.$this->temperature->id, null)
                ->where('review_sheets.1.name', 'Logsheet CBM')
                ->where('review_sheets.1.min_max', true)
                ->has('review_sheets.1.parameters', 1)
                ->where('review_sheets.1.rows.0.values.p_'.$this->cbm->id, '900')
                // The figures of the whole day, over all lembar together.
                ->where('stats.0.value', '3 / 3')
                ->where('stats.1.value', '470');
        }
    }

    public function test_a_stopped_machine_still_shows_its_parameters_with_the_status_of_each_hour(): void
    {
        $this->open(RoleName::TeamLeaderOperasi, ['engine_id' => $this->stopped->id])
            ->where('filters.engine_id', $this->stopped->id)
            ->has('review_sheets.0.parameters', 2)
            ->where('review_sheets.0.rows.0.filled', false)
            ->where('review_sheets.0.slot_status_at', ['01:00' => 'RSH', '02:00' => 'RSH'])
            ->where('review_sheets.1.slot_status_at', ['18:00' => 'RSH']);
    }

    public function test_one_lembar_can_be_picked_and_operators_keep_their_own_page(): void
    {
        $this->open(RoleName::TeamLeaderOperasi, ['engine_id' => $this->running->id, 'lembar' => 'cbm'])
            ->where('review_sheets', [])
            ->where('active_sheet.key', 'cbm')
            ->where('stats.0.value', '1 / 1');

        $this->open(RoleName::Operator, ['engine_id' => $this->running->id])
            ->where('review_mode', false)
            ->where('review_sheets', [])
            ->where('active_sheet.key', 'operasi')
            ->where('stats.0.value', '2 / 2');
    }
}
