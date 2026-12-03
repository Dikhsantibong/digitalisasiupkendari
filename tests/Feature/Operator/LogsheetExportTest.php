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
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class LogsheetExportTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private LogsheetTemplate $mirrlees;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->seed(LogsheetParameterSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-03 00:30', 'Asia/Makassar'));
        $this->mirrlees = LogsheetTemplate::query()->where('code', 'mirrlees-pltd-poasia')->sole();
    }

    private function seedReading(
        Unit $unit,
        Machine $machine,
        string $date,
        string $slot,
        LogsheetParameter $param,
        string $value,
        int $userId,
        string $shift = 'A',
    ): OperatorLogsheet {
        $sheet = OperatorLogsheet::query()->firstOrCreate(
            ['engine_id' => $machine->id, 'log_date' => $date],
            ['unit_id' => $unit->id, 'input_by' => $userId, 'shift' => $shift],
        );

        $sheet->readings()->create([
            'time_slot' => $slot,
            'parameter_id' => $param->id,
            'value' => $value,
        ]);

        return $sheet;
    }

    public function test_koordinator_tl_operasi_tl_ophar_and_super_admin_can_download_merged_one_day_all_machines_pdf_and_excel(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        $mirrleesMachine = Machine::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'MIRRLEES #1',
            'logsheet_template_id' => $this->mirrlees->id,
            'is_active' => true,
        ]);
        $cumminsMachine = Machine::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'CUMMINS #2',
            'is_active' => true,
        ]);

        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $mirrleesLoad = LogsheetParameter::query()->ofTemplate($this->mirrlees)->where('code', 'L01_BEBAN')->firstOrFail();
        $cumminsLoad = LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->where('code', 'LOAD')->firstOrFail();

        $this->seedReading($unit, $mirrleesMachine, '2026-12-03', '01:00', $mirrleesLoad, '1000', $operator->id, 'C');
        $this->seedReading($unit, $cumminsMachine, '2026-12-03', '01:00', $cumminsLoad, '450', $operator->id, 'C');

        $expectedEntries = count($this->mirrlees->sheetList()) + 1;

        foreach ([
            RoleName::KoordinatorOperasi,
            RoleName::TeamLeaderOperasi,
            RoleName::TeamLeaderOphar,
            RoleName::ProjectLeaderOperasi,
            RoleName::SuperAdmin,
        ] as $role) {
            $actor = $role === RoleName::SuperAdmin
                ? $this->userWithRole($role)
                : $this->userWithRole($role, $unit);

            $query = [
                'unit_id' => $unit->id,
                'engine_scope' => 'all',
                'log_date' => '2026-12-03',
                'sheet_scope' => 'all',
                'include_summary' => 1,
                'download' => 1,
            ];

            $pdfResponse = $this->actingAs($actor)
                ->get(route('operator.logsheet.pdf', $query))
                ->assertOk()
                ->assertHeader('content-type', 'application/pdf');

            $disposition = (string) $pdfResponse->headers->get('content-disposition');
            $this->assertStringContainsString('attachment;', $disposition);
            $this->assertStringContainsString('Semua_Mesin_20261203.pdf', $disposition);

            $fpdi = new Fpdi;
            $pageCount = $fpdi->setSourceFile(StreamReader::createByString((string) $pdfResponse->getContent()));
            $this->assertGreaterThanOrEqual($expectedEntries + 1, $pageCount);

            $jsonResponse = $this->actingAs($actor)
                ->getJson(route('operator.logsheet.export-data', $query))
                ->assertOk()
                ->assertJsonPath('meta.total_machines', 2)
                ->assertJsonPath('meta.total_entries', $expectedEntries)
                ->assertJsonPath('meta.empty', false);

            $payload = $jsonResponse->json();
            $this->assertCount(2, $payload['summary']);
            $this->assertCount($expectedEntries, $payload['entries']);
        }
    }

    public function test_period_export_filters_only_filled_sheets_preserves_non_ops_status_and_validates_limits(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Bau-Bau', 'is_active' => true]);
        $machineA = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'MAK #1', 'is_active' => true]);
        $machineB = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'MAK #2', 'is_active' => true]);

        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $load = LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->where('code', 'LOAD')->firstOrFail();

        // Day 1: machineA has readings; machineB is empty OPS.
        $this->seedReading($unit, $machineA, '2026-12-01', '08:00', $load, '700', $operator->id, 'A');

        // Day 2: machineB has non-OPS outage status (FO), 0 readings; machineA is empty OPS.
        OperatorLogsheet::query()->create([
            'unit_id' => $unit->id,
            'engine_id' => $machineB->id,
            'log_date' => '2026-12-02',
            'shift' => 'B',
            'machine_status' => MachineStatus::Fo,
            'machine_status_note' => 'Gangguan turbocharger',
            'input_by' => $operator->id,
        ]);

        // Day 3: both empty OPS.
        $tlOperasi = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);

        $periodQuery = [
            'unit_id' => $unit->id,
            'engine_scope' => 'all',
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-03',
            'only_filled' => 1,
            'include_summary' => 1,
        ];

        $data = $this->actingAs($tlOperasi)
            ->getJson(route('operator.logsheet.export-data', $periodQuery))
            ->assertOk()
            ->assertJsonPath('meta.total_days', 3)
            ->assertJsonPath('meta.total_entries', 2)
            ->assertJsonPath('entries.0.engine', 'MAK #1')
            ->assertJsonPath('entries.0.logDate', '2026-12-01')
            ->assertJsonPath('entries.1.engine', 'MAK #2')
            ->assertJsonPath('entries.1.logDate', '2026-12-02')
            ->assertJsonPath('entries.1.machineStatus', 'FO')
            ->json();

        $this->assertCount(2, $data['summary']);
        $this->assertSame('700', $data['summary'][0]['peak_load']);
        $this->assertSame('FO', $data['summary'][1]['machine_status_code']);

        // Monthly preset for Project Leader and Super Admin works cleanly across full 31-day December month.
        $projectLeader = $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit);
        foreach ([$projectLeader, $superAdmin] as $actor) {
            $this->actingAs($actor)
                ->getJson(route('operator.logsheet.export-data', [
                    'unit_id' => $unit->id,
                    'engine_scope' => 'all',
                    'month' => 12,
                    'year' => 2026,
                    'only_filled' => 1,
                ]))
                ->assertOk()
                ->assertJsonPath('meta.total_days', 31)
                ->assertJsonPath('meta.total_entries', 2);

            $this->actingAs($actor)
                ->get(route('operator.logsheet.pdf', $periodQuery))
                ->assertOk()
                ->assertHeader('content-type', 'application/pdf');
        }

        // Empty period still produces a clean 1-page Rekapitulasi PDF and empty metadata.
        $emptyQuery = [
            'unit_id' => $unit->id,
            'engine_scope' => 'all',
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-05',
            'only_filled' => 1,
        ];

        $this->actingAs($superAdmin)
            ->getJson(route('operator.logsheet.export-data', $emptyQuery))
            ->assertOk()
            ->assertJsonPath('meta.empty', true)
            ->assertJsonPath('meta.total_entries', 0);

        $this->actingAs($superAdmin)
            ->get(route('operator.logsheet.pdf', $emptyQuery))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Over 31 days (32 days) and reversed dates return 422 validation errors.
        $this->actingAs($tlOperasi)
            ->getJson(route('operator.logsheet.export-data', [
                'unit_id' => $unit->id,
                'engine_scope' => 'all',
                'date_from' => '2026-11-01',
                'date_to' => '2026-12-02',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('date_to');

        $this->actingAs($tlOperasi)
            ->getJson(route('operator.logsheet.export-data', [
                'unit_id' => $unit->id,
                'engine_scope' => 'all',
                'date_from' => '2026-12-10',
                'date_to' => '2026-12-01',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('date_to');
    }

    public function test_selected_machines_unit_isolation_and_permission_enforcement(): void
    {
        $ownUnit = Unit::factory()->create(['name' => 'PLTD Kolaka', 'is_active' => true]);
        $foreignUnit = Unit::factory()->create(['name' => 'PLTD Wua-Wua', 'is_active' => true]);

        $m1 = Machine::factory()->create(['unit_id' => $ownUnit->id, 'name' => 'Unit 1', 'is_active' => true]);
        $m2 = Machine::factory()->create(['unit_id' => $ownUnit->id, 'name' => 'Unit 2', 'is_active' => true]);
        $foreignMachine = Machine::factory()->create(['unit_id' => $foreignUnit->id, 'name' => 'Foreign 1', 'is_active' => true]);

        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $ownUnit);
        $projectLeader = $this->userWithRole(RoleName::ProjectLeaderOperasi, $ownUnit);
        $siteLeader = $this->userWithRole(RoleName::SiteLeader, $ownUnit);

        // Selecting specific own machines (+ attempting to smuggle a foreign machine id) only exports own chosen machine.
        $this->actingAs($koordinator)
            ->getJson(route('operator.logsheet.export-data', [
                'unit_id' => $ownUnit->id,
                'engine_scope' => 'selected',
                'engine_ids' => $m1->id.','.$foreignMachine->id,
                'log_date' => '2026-12-03',
            ]))
            ->assertOk()
            ->assertJsonPath('meta.total_machines', 1)
            ->assertJsonPath('summary.0.engine_id', $m1->id);

        // Selecting exclusively another unit's machines is rejected cleanly.
        $this->actingAs($koordinator)
            ->getJson(route('operator.logsheet.export-data', [
                'unit_id' => $ownUnit->id,
                'engine_scope' => 'selected',
                'engine_ids' => (string) $foreignMachine->id,
                'log_date' => '2026-12-03',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('engine_ids');

        // Foreign unit access is forbidden for Koordinator Operasi / TL Operasi / TL Ophar / Project Leader.
        foreach ([$koordinator, $projectLeader] as $scopedActor) {
            $this->actingAs($scopedActor)
                ->getJson(route('operator.logsheet.export-data', [
                    'unit_id' => $foreignUnit->id,
                    'engine_scope' => 'all',
                    'log_date' => '2026-12-03',
                ]))
                ->assertForbidden();
        }

        // Role without operator.logsheet.view permission is forbidden on export-data as well as pdf.
        $this->actingAs($siteLeader)
            ->getJson(route('operator.logsheet.export-data', [
                'unit_id' => $ownUnit->id,
                'engine_scope' => 'all',
                'log_date' => '2026-12-03',
            ]))
            ->assertForbidden();

        $this->actingAs($siteLeader)
            ->get(route('operator.logsheet.pdf', [
                'unit_id' => $ownUnit->id,
                'engine_id' => $m2->id,
                'log_date' => '2026-12-03',
            ]))
            ->assertForbidden();
    }
}
