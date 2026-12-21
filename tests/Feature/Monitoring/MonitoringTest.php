<?php

namespace Tests\Feature\Monitoring;

use App\Enums\AccidentCategory;
use App\Enums\AttendanceCodeType;
use App\Enums\AttendanceRequestStatus;
use App\Enums\AttendanceRequestType;
use App\Enums\EmployeePosition;
use App\Enums\LogsheetStatus;
use App\Enums\MachineStatus;
use App\Enums\PermissionName;
use App\Enums\ReportModule;
use App\Enums\ReportStatus;
use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Models\AccidentReport;
use App\Models\AttendanceCode;
use App\Models\AttendanceRequest;
use App\Models\DailyEngineReport;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\FireExtinguisher;
use App\Models\FireExtinguisherCheck;
use App\Models\Inspection;
use App\Models\InspectionResult;
use App\Models\K3HydrantInspection;
use App\Models\KondisiAbnormal;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\Operasi5s5rJadwal;
use App\Models\OperasiFlmMonitoring;
use App\Models\OperasiPatrolCheckEntry;
use App\Models\OperasiPatrolCheckJadwal;
use App\Models\OperasiPatrolCheckMesin;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReading;
use App\Models\OperatorStartStop;
use App\Models\PatrolLocation;
use App\Models\ReportWorkflow;
use App\Models\SecurityPatrol;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Services\Monitoring\InputCatalog;
use App\Services\Monitoring\InputCompleteness;
use App\Services\Monitoring\ReportMonitoring;
use Database\Seeders\LogsheetParameterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class MonitoringTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private ServiceUnit $serviceUnit;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->serviceUnit = ServiceUnit::factory()->create();
        $this->unit = Unit::factory()->forServiceUnit($this->serviceUnit)->create(['is_active' => true, 'name' => 'PLTD Uji']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_super_admin_opens_every_monitoring_page(): void
    {
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $query = ['month' => 8, 'year' => 2026];

        $this->actingAs($admin)->get(route('monitoring.index', $query))->assertOk()
            ->assertInertia(fn ($page) => $page->component('monitoring/index')->has('input.groups', count(InputCatalog::GROUPS))->has('laporan.counts'));
        $this->actingAs($admin)->get(route('monitoring.logsheet', $query))->assertOk()
            ->assertInertia(fn ($page) => $page->component('monitoring/logsheet')->has('kpis')->has('hourly_comparison')->has('daily_comparison')->has('machine_comparison'));
        $this->actingAs($admin)->get(route('monitoring.input', $query))->assertOk()
            ->assertInertia(fn ($page) => $page->component('monitoring/input')->has('entries')->has('units', 1)->where('units.0.name', 'PLTD Uji'));
        $this->actingAs($admin)->get(route('monitoring.laporan', $query))->assertOk()
            ->assertInertia(fn ($page) => $page->component('monitoring/laporan')->has('matrix', 1)->has('modules', count(ReportModule::cases())));
    }

    public function test_roles_without_the_permission_are_refused(): void
    {
        foreach ([RoleName::Operator, RoleName::StafOperasi, RoleName::Harmes, RoleName::Harlist] as $role) {
            $user = $this->userWithRole($role, $this->unit);
            $this->actingAs($user)->get(route('monitoring.index'))->assertForbidden();
            $this->actingAs($user)->get(route('monitoring.kehadiran'))->assertForbidden();
            $this->actingAs($user)->get(route('monitoring.logsheet'))->assertForbidden();
            $this->actingAs($user)->get(route('monitoring.patrol-check'))->assertForbidden();
            $this->actingAs($user)->get(route('monitoring.flm'))->assertForbidden();
            $this->actingAs($user)->get(route('monitoring.abnormal'))->assertForbidden();
            $this->actingAs($user)->get(route('monitoring.input'))->assertForbidden();
            $this->actingAs($user)->get(route('monitoring.laporan'))->assertForbidden();
        }
    }

    public function test_the_manager_ul_sees_only_the_units_of_its_ul(): void
    {
        // Manager UL holds monitoring.view by default (Portal Pemantauan), scoped to its UL.
        $manager = $this->userWithRole(RoleName::ManagerUl, $this->serviceUnit);
        Unit::factory()->create(['is_active' => true, 'name' => 'Unit Lain']);

        $this->actingAs($manager)->get(route('monitoring.input', ['month' => 8, 'year' => 2026]))->assertOk()
            ->assertInertia(fn ($page) => $page->has('units', 1)->where('units.0.name', 'PLTD Uji'));
    }

    public function test_completeness_counts_daily_machine_days_and_monthly_inputs(): void
    {
        $engine = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true]);
        Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true]);
        foreach (['2026-08-01', '2026-08-02', '2026-08-03'] as $date) {
            DailyEngineReport::factory()->forEngineOnDate($engine, $date)->create();
        }
        Operasi5s5rJadwal::query()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8, 'pelaksana' => 'Regu A', 'rencana' => [1], 'realisasi' => [], 'target' => 1]);

        $result = app(InputCompleteness::class)->build(collect([$this->unit]), 8, 2026, Carbon::parse('2026-10-02'));
        $cells = $result['units'][0]['cells'];

        $this->assertSame('past', $result['state']);
        // 3 machine-days of 2 machines × 31 days.
        $this->assertSame(['filled' => 3, 'expected' => 62, 'percent' => 5], array_intersect_key($cells['operasi_pengusahaan:daily_engine_reports'], array_flip(['filled', 'expected', 'percent'])));
        $this->assertSame(100, $cells['operasi:operasi_5s5r_jadwals']['percent']);
        $this->assertSame(0, $cells['operasi:operasi_flm_jadwals']['percent']);
        $this->assertNotNull($cells['operasi:operasi_5s5r_jadwals']['last']);
    }

    public function test_the_current_month_counts_only_the_days_so_far_and_a_future_month_is_not_due(): void
    {
        Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true]);

        $current = app(InputCompleteness::class)->build(collect([$this->unit]), 10, 2026, Carbon::parse('2026-10-02 09:00'));
        $this->assertSame('current', $current['state']);
        $this->assertSame(2, $current['days_due']);
        $this->assertSame(2, $current['units'][0]['cells']['operasi_pengusahaan:daily_engine_reports']['expected']);

        $future = app(InputCompleteness::class)->build(collect([$this->unit]), 12, 2026, Carbon::parse('2026-10-02 09:00'));
        $this->assertSame('future', $future['state']);
        $this->assertNull($future['units'][0]['cells']['operasi:operasi_flm_jadwals']['percent']);
        $this->assertNull($future['units'][0]['percent'] ?? null);
    }

    public function test_report_monitoring_flags_stuck_reports_and_missing_signers(): void
    {
        $koordinator = Employee::factory()->create(['unit_id' => $this->unit->id, 'position' => EmployeePosition::KoordinatorPemeliharaan->value, 'name' => 'Amir Koordinator', 'is_active' => true]);
        $workflow = ReportWorkflow::factory()->create([
            'module' => ReportModule::Har, 'unit_id' => $this->unit->id, 'month' => 8, 'year' => 2026,
            'status' => ReportStatus::Diajukan, 'submitted_at' => Carbon::parse('2026-09-01 08:00'),
        ]);
        $workflow->steps()->create(['stage' => 'pengesahan', 'sequence' => 1, 'caption' => 'Memeriksa', 'position' => EmployeePosition::KoordinatorPemeliharaan->value, 'employee_id' => $koordinator->id]);
        $workflow->logs()->create(['action' => 'ajukan', 'from_status' => 'draft', 'to_status' => 'diajukan', 'user_name' => 'Pembuat', 'created_at' => Carbon::parse('2026-09-01 08:00')]);

        $result = app(ReportMonitoring::class)->build(collect([$this->unit]), 8, 2026, Carbon::parse('2026-09-10 08:00'));

        $cell = $result['matrix'][0]['cells']['har'];
        $this->assertSame('diajukan', $cell['status']);
        $this->assertSame(9, $cell['days']);
        $this->assertTrue($cell['stuck']);
        $this->assertStringContainsString('Amir Koordinator', $cell['waiting_for']);
        $this->assertSame('belum', $result['matrix'][0]['cells']['k3']['status']);
        $this->assertCount(1, $result['stuck']);
        $this->assertSame(1, $result['counts']['diajukan']);

        $missing = $result['missing_signers'][0]['positions'];
        $this->assertContains(EmployeePosition::ManagerUl->value, $missing);
        $this->assertNotContains(EmployeePosition::KoordinatorPemeliharaan->value, $missing);
    }

    public function test_every_catalog_input_links_to_an_existing_page_and_table(): void
    {
        foreach (app(InputCatalog::class)->entries() as $entry) {
            $this->assertTrue(Route::has($entry['route']), "Route {$entry['route']} ({$entry['label']}) is missing.");
            $this->assertTrue(Schema::hasTable($entry['table']), "Table {$entry['table']} is missing.");
        }
    }

    public function test_the_sidebar_permission_is_in_the_catalogue(): void
    {
        $this->assertSame('monitoring.view', PermissionName::MonitoringView->value);
        $this->assertFalse($this->userWithRole(RoleName::Operator, $this->unit)->hasPermissionTo(PermissionName::MonitoringView));
        $this->assertTrue($this->userWithRole(RoleName::SuperAdmin)->hasPermissionTo(PermissionName::MonitoringView));
        $this->assertTrue($this->userWithRole(RoleName::ProjectLeaderOperasi, $this->unit)->hasPermissionTo(PermissionName::MonitoringView));
        $this->assertTrue($this->userWithRole(RoleName::KoordinatorOperasi, $this->unit)->hasPermissionTo(PermissionName::MonitoringView));
        $this->assertTrue($this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit)->hasPermissionTo(PermissionName::MonitoringView));
        $this->assertTrue($this->userWithRole(RoleName::TeamLeaderPemeliharaan, $this->unit)->hasPermissionTo(PermissionName::MonitoringView));
        $this->assertTrue($this->userWithRole(RoleName::KoordinatorK3, $this->unit)->hasPermissionTo(PermissionName::MonitoringView));
        $this->assertTrue($this->userWithRole(RoleName::TeamLeaderK3, $this->unit)->hasPermissionTo(PermissionName::MonitoringView));
    }

    public function test_project_leader_koordinator_and_tl_access_monitoring_for_their_own_bidang(): void
    {
        $query = ['month' => 8, 'year' => 2026];

        // Project Leader: full operational + all-module monitoring scoped to their own unit.
        $pl = $this->userWithRole(RoleName::ProjectLeaderOperasi, $this->unit);
        $this->actingAs($pl)->get(route('monitoring.index', $query))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('capabilities.kehadiran', true)
                ->where('capabilities.patrol_check', true)
                ->where('capabilities.flm', true)
                ->where('capabilities.abnormal', true));
        $this->actingAs($pl)->get(route('monitoring.kehadiran', $query))->assertOk();
        $this->actingAs($pl)->get(route('monitoring.patrol-check', $query))->assertOk();
        $this->actingAs($pl)->get(route('monitoring.flm', $query))->assertOk();
        $this->actingAs($pl)->get(route('monitoring.abnormal', $query))->assertOk();

        // Koordinator & TL Operasi / Pemeliharaan: Kehadiran, Patrol Check, FLM & Abnormal.
        foreach ([RoleName::KoordinatorOperasi, RoleName::TeamLeaderOperasi, RoleName::KoordinatorPemeliharaan, RoleName::TeamLeaderPemeliharaan] as $role) {
            $u = $this->userWithRole($role, $this->unit);
            $this->actingAs($u)->get(route('monitoring.kehadiran', $query))->assertOk();
            $this->actingAs($u)->get(route('monitoring.patrol-check', $query))->assertOk();
            $this->actingAs($u)->get(route('monitoring.flm', $query))->assertOk();
            $this->actingAs($u)->get(route('monitoring.abnormal', $query))->assertOk();
        }

        // Koordinator & TL K3: Kehadiran, Patrol Check (K3), Kelengkapan Input, Laporan — no FLM / Abnormal.
        foreach ([RoleName::KoordinatorK3, RoleName::TeamLeaderK3] as $role) {
            $k3 = $this->userWithRole($role, $this->unit);
            $this->actingAs($k3)->get(route('monitoring.kehadiran', $query))->assertOk();
            $this->actingAs($k3)->get(route('monitoring.patrol-check', $query))->assertOk()
                ->assertInertia(fn ($page) => $page->has('sections.k3')->missing('sections.operasi'));
            $this->actingAs($k3)->get(route('monitoring.flm', $query))->assertForbidden();
            $this->actingAs($k3)->get(route('monitoring.abnormal', $query))->assertForbidden();
        }

        // Koordinator Logistik: Kehadiran, Input, Laporan — no Patrol Check / FLM / Abnormal.
        $log = $this->userWithRole(RoleName::KoordinatorLogistik, $this->unit);
        $this->actingAs($log)->get(route('monitoring.kehadiran', $query))->assertOk();
        $this->actingAs($log)->get(route('monitoring.input', $query))->assertOk();
        $this->actingAs($log)->get(route('monitoring.patrol-check', $query))->assertForbidden();
        $this->actingAs($log)->get(route('monitoring.flm', $query))->assertForbidden();
        $this->actingAs($log)->get(route('monitoring.abnormal', $query))->assertForbidden();
    }

    public function test_operational_monitoring_pages_report_attendance_requests_patrol_flm_and_abnormal_data(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-10 10:00:00', 'Asia/Makassar'));

        $codeP = AttendanceCode::query()->firstOrCreate(
            ['code' => 'P'],
            ['label' => 'Pagi', 'type' => AttendanceCodeType::Shift, 'hitung_hadir' => true, 'jam_mulai' => '08:00:00', 'jam_selesai' => '16:00:00', 'sort_order' => 1, 'is_active' => true],
        );
        $codeSkt = AttendanceCode::query()->firstOrCreate(
            ['code' => 'SKT'],
            ['label' => 'Sakit', 'type' => AttendanceCodeType::Absence, 'hitung_hadir' => false, 'sort_order' => 6, 'is_active' => true],
        );

        $empA = Employee::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'regu' => 'A', 'position' => 'Operator', 'name' => 'Op Satu']);
        $empB = Employee::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'regu' => 'B', 'position' => 'Operator', 'name' => 'Op Dua']);

        $schedule = WorkSchedule::query()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8, 'group_type' => ScheduleGroupType::Shift]);
        $schedule->entries()->create(['employee_id' => $empA->id, 'work_date' => '2026-08-03', 'attendance_code_id' => $codeP->id, 'regu' => 'A']);
        $schedule->entries()->create(['employee_id' => $empA->id, 'work_date' => '2026-08-04', 'attendance_code_id' => $codeSkt->id, 'regu' => 'A']);

        EmployeePresence::factory()->create([
            'unit_id' => $this->unit->id,
            'employee_id' => $empA->id,
            'work_date' => '2026-08-03',
            'check_in_at' => '2026-08-03 00:00:00',
            'late_minutes' => 0,
        ]);

        AttendanceRequest::query()->create([
            'unit_id' => $this->unit->id,
            'employee_id' => $empA->id,
            'substitute_employee_id' => $empB->id,
            'type' => AttendanceRequestType::TukarShift,
            'status' => AttendanceRequestStatus::Disetujui,
            'start_date' => '2026-08-05',
            'end_date' => '2026-08-05',
            'swap_date' => '2026-08-05',
            'reason' => 'Keperluan keluarga',
        ]);

        // Patrol Check schedule + abnormal finding
        OperasiPatrolCheckJadwal::query()->create([
            'unit_id' => $this->unit->id,
            'year' => 2026,
            'month' => 8,
            'regu' => 'A',
            'rencana' => ['3' => 'P'],
            'realisasi' => [3],
            'sort_order' => 1,
        ]);
        $patrolSheet = OperasiPatrolCheckMesin::query()->create([
            'unit_id' => $this->unit->id,
            'year' => 2026,
            'month' => 8,
            'nama_mesin' => 'MIRRLEES #1',
            'format' => OperasiPatrolCheckMesin::FORMAT_CHECKLIST,
            'items' => [],
        ]);
        OperasiPatrolCheckEntry::query()->create([
            'patrol_check_mesin_id' => $patrolSheet->id,
            'tanggal' => '2026-08-03',
            'shift' => 'Shift A (Pagi)',
            'jam' => '09:30',
            'operator_name' => 'Op Satu',
            'items' => [
                ['system' => 'MESIN', 'peralatan' => 'Turbo Charger', 'status' => 'TN', 'catatan' => 'Bocor oli ringan', 'tindak_lanjut' => 'flm'],
            ],
        ]);

        // FLM finding
        OperasiFlmMonitoring::query()->create([
            'unit_id' => $this->unit->id,
            'year' => 2026,
            'month' => 8,
            'no_urut' => 1,
            'mesin' => 'MIRRLEES #1',
            'tanggal' => '2026-08-03',
            'masalah' => 'Rembes oli turbo',
            'status' => 'open',
            'kategori' => OperasiFlmMonitoring::KATEGORI_NON_RUTIN,
        ]);

        // Kondisi Abnormal
        KondisiAbnormal::query()->create([
            'unit_id' => $this->unit->id,
            'year' => 2026,
            'month' => 8,
            'no_urut' => 1,
            'tanggal' => '2026-08-03',
            'uraian_kondisi' => 'Suhu exhaust tinggi',
            'is_abnormal' => 1,
            'durasi_abnormal' => 2,
            'is_gangguan' => 0,
            'durasi_gangguan' => 0,
            'tl_pendek_sr' => true,
        ]);

        $pl = $this->userWithRole(RoleName::ProjectLeaderOperasi, $this->unit);
        $query = ['month' => 8, 'year' => 2026];

        $this->actingAs($pl)->get(route('monitoring.kehadiran', $query))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.hadir', 1)
                ->where('summary.sakit', 1)
                ->where('summary.tukar_shift', 1)
                ->has('requests', 1));

        $this->actingAs($pl)->get(route('monitoring.patrol-check', $query))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.planned', 1)
                ->where('summary.done', 1)
                ->where('summary.abnormal_findings', 1));

        $this->actingAs($pl)->get(route('monitoring.flm', $query))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.total', 1)
                ->where('summary.open', 1)
                ->where('summary.non_rutin', 1));

        $this->actingAs($pl)->get(route('monitoring.abnormal', $query))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.total', 1)
                ->where('summary.abnormal_count', 1)
                ->where('summary.tl_sr', 1));
    }

    public function test_operasi_patrol_monitoring_reads_the_monthly_format_input(): void
    {
        OperasiPatrolCheckJadwal::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8, 'regu' => 'B',
            'rencana' => ['4' => 'S', '5' => 'P', '6' => 'M'], 'realisasi' => [], 'sort_order' => 1,
        ]);
        OperasiPatrolCheckMesin::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8,
            'nama_mesin' => 'SWD #2', 'format' => OperasiPatrolCheckMesin::FORMAT_MONTHLY,
            'items' => [
                ['system' => 'PELUMAS', 'peralatan' => 'Tekanan LO', 'checks' => ['4' => 'N', '5' => 'T', '6' => ''], 'findings' => ['5' => ['catatan' => 'Tekanan turun', 'shift' => 'Pagi']]],
                // Older sheets saved "normal".
                ['system' => 'AIR', 'peralatan' => 'Suhu JW', 'checks' => ['4' => 'normal', '5' => 'N']],
            ],
        ]);

        $pl = $this->userWithRole(RoleName::ProjectLeaderOperasi, $this->unit);

        $this->actingAs($pl)->get(route('monitoring.patrol-check', ['month' => 8, 'year' => 2026]))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('sections.operasi.total_checks', 4)
                ->where('sections.operasi.normal_items', 3)
                ->where('summary.abnormal_findings', 1)
                ->has('sections.operasi.sheets', 1)
                ->where('sections.operasi.sheets.0.mesin', 'SWD #2')
                ->where('sections.operasi.sheets.0.days', 2)
                ->where('sections.operasi.sheets.0.checks', 4)
                ->where('sections.operasi.sheets.0.findings', 1)
                ->where('sections.operasi.sheets.0.last_date', '2026-08-05')
                // Days 4 and 5 have check marks without a shift row: done; day 6 was not checked.
                ->where('sections.operasi.regu.0.planned', 3)
                ->where('sections.operasi.regu.0.done', 2));
    }

    public function test_operasi_and_pemeliharaan_leaders_access_monitoring_logsheet_while_other_roles_are_forbidden(): void
    {
        $query = ['month' => 8, 'year' => 2026];

        foreach ([
            RoleName::KoordinatorOperasi,
            RoleName::TeamLeaderOperasi,
            RoleName::TeamLeaderOphar,
            RoleName::ProjectLeaderOperasi,
            RoleName::SuperAdmin,
        ] as $role) {
            $user = $role === RoleName::SuperAdmin
                ? $this->userWithRole($role)
                : $this->userWithRole($role, $this->unit);

            $this->actingAs($user)->get(route('monitoring.index', $query))->assertOk()
                ->assertInertia(fn ($page) => $page->where('capabilities.logsheet', true));

            $this->actingAs($user)->get(route('monitoring.logsheet', $query))->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('monitoring/logsheet')
                    ->where('capabilities.logsheet', true)
                    ->where('can_open_logsheet', true));
        }

        // Koordinator & TL Pemeliharaan also monitor the logsheet (user, 2026-12-02),
        // without links to the Logsheet Operator pages they cannot open.
        foreach ([RoleName::KoordinatorPemeliharaan, RoleName::TeamLeaderPemeliharaan] as $role) {
            $user = $this->userWithRole($role, $this->unit);
            $this->actingAs($user)->get(route('monitoring.index', $query))->assertOk()
                ->assertInertia(fn ($page) => $page->where('capabilities.logsheet', true));
            $this->actingAs($user)->get(route('monitoring.logsheet', $query))->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('monitoring/logsheet')
                    ->where('can_open_logsheet', false));
        }

        foreach ([
            RoleName::KoordinatorK3,
            RoleName::TeamLeaderK3,
            RoleName::KoordinatorLogistik,
            RoleName::Operator,
            RoleName::StafOperasi,
        ] as $role) {
            $user = $this->userWithRole($role, $this->unit);
            $this->actingAs($user)->get(route('monitoring.logsheet', $query))->assertForbidden();
        }
    }

    public function test_monitoring_logsheet_returns_chart_series_and_compares_against_previous_logsheet_and_previous_month(): void
    {
        $this->seed(LogsheetParameterSeeder::class);
        $loadParam = LogsheetParameter::query()->where('code', 'LOAD')->firstOrFail();

        $m1 = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => 'MESIN #1']);
        $m2 = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => 'MESIN #2']);

        $otherUnit = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Lain']);
        $mOther = Machine::factory()->create(['unit_id' => $otherUnit->id, 'is_active' => true, 'name' => 'MESIN LAIN']);

        $createLog = function (Unit $unit, Machine $machine, string $date, string $shift, LogsheetStatus $status, array $slotValues) use ($loadParam): void {
            $log = OperatorLogsheet::query()->create([
                'unit_id' => $unit->id,
                'engine_id' => $machine->id,
                'log_date' => $date,
                'shift' => $shift,
                'operator_name' => 'Op Uji',
                'status' => $status,
            ]);

            foreach ($slotValues as $slot => $val) {
                OperatorLogsheetReading::query()->create([
                    'logsheet_id' => $log->id,
                    'time_slot' => $slot,
                    'parameter_id' => $loadParam->id,
                    'value' => $val,
                ]);
            }
        };

        // Previous month logsheet (2026-07-31)
        $createLog($this->unit, $m1, '2026-07-31', 'B', LogsheetStatus::Submitted, [
            '01:00' => '1000',
            '02:00' => '1000',
        ]);

        // Selected month earlier logsheet (2026-08-05) -> avg 1300
        $createLog($this->unit, $m1, '2026-08-05', 'A', LogsheetStatus::Submitted, [
            '01:00' => '1200',
            '02:00' => '1400',
        ]);

        // Selected month latest logsheet (2026-08-10) -> avg 1600
        $createLog($this->unit, $m1, '2026-08-10', 'A', LogsheetStatus::Draft, [
            '01:00' => '1500',
            '02:00' => '1700',
        ]);

        // Second machine logsheet in unit
        $createLog($this->unit, $m2, '2026-08-04', 'C', LogsheetStatus::Submitted, [
            '01:00' => '900',
        ]);

        // Outside-scope unit logsheet (must never leak)
        $createLog($otherUnit, $mOther, '2026-08-10', 'A', LogsheetStatus::Submitted, [
            '01:00' => '9999',
        ]);

        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);

        // Default selection on latest August logsheet (2026-08-10) compared automatically with 2026-08-05
        $this->actingAs($koordinator)
            ->get(route('monitoring.logsheet', ['month' => 8, 'year' => 2026, 'engine_id' => $m1->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('monitoring/logsheet')
                ->where('selection.engine_id', $m1->id)
                ->where('selection.log_date', '2026-08-10')
                ->where('selection.compare_date', '2026-08-05')
                ->where('kpis.sheets_filled', 3)
                ->where('kpis.prev_sheets_filled', 1)
                ->where('hourly_comparison.has_data', true)
                ->where('hourly_comparison.current_meta.date', '2026-08-10')
                ->where('hourly_comparison.compare_meta.date', '2026-08-05')
                ->where('hourly_comparison.current_meta.avg', 1600)
                ->where('hourly_comparison.compare_meta.avg', 1300)
                ->where('hourly_comparison.avg_delta_percent', 23.1)
                ->where('hourly_comparison.series.0.values.0', 1500)
                ->where('hourly_comparison.series.1.values.0', 1200)
                // 03:00 has no reading on either logsheet: null, so the line breaks instead of dropping to 0.
                ->where('hourly_comparison.series.0.values.2', null)
                ->where('hourly_comparison.series.1.values.2', null)
                ->where('daily_comparison.has_data', true)
                ->where('machine_comparison.labels', ['MESIN #1', 'MESIN #2'])
                ->where('machine_comparison.metrics.avg_load.series.1.values.0', 1000)
                // MESIN #2 has no logsheet in July: no average (null, shown as "—"), 0 days filled.
                ->where('machine_comparison.metrics.avg_load.series.1.values.1', null)
                ->where('machine_comparison.metrics.peak_load.series.1.values.1', null)
                ->where('machine_comparison.metrics.days_filled.series.1.values.1', 0)
                ->has('shift_distribution', 2)
                ->has('machine_rows', 2));

        // Cross-month comparison: selecting 2026-08-05 compares automatically against 2026-07-31
        $this->actingAs($koordinator)
            ->get(route('monitoring.logsheet', ['month' => 8, 'year' => 2026, 'engine_id' => $m1->id, 'log_date' => '2026-08-05']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('hourly_comparison.current_meta.date', '2026-08-05')
                ->where('hourly_comparison.compare_meta.date', '2026-07-31'));

        // Ringkasan Monitoring card carries logsheet summary for Koordinator Operasi
        $this->actingAs($koordinator)
            ->get(route('monitoring.index', ['month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('operational.logsheet.sheets_filled', 3)
                ->where('operational.logsheet.prev_sheets_filled', 1)
                ->where('operational.logsheet.total_machines', 2));
    }

    public function test_monitoring_logsheet_reads_decimal_commas_and_keeps_the_31st_of_the_previous_month(): void
    {
        $this->seed(LogsheetParameterSeeder::class);
        $loadParam = LogsheetParameter::query()->where('code', 'LOAD')->firstOrFail();
        $machine = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => 'MESIN #1']);

        foreach (['2026-10-31' => '1000,5', '2026-11-03' => '1200,25'] as $date => $value) {
            $log = OperatorLogsheet::query()->create([
                'unit_id' => $this->unit->id, 'engine_id' => $machine->id, 'log_date' => $date,
                'shift' => 'A', 'operator_name' => 'Op Uji', 'status' => LogsheetStatus::Submitted,
            ]);
            OperatorLogsheetReading::query()->create([
                'logsheet_id' => $log->id, 'time_slot' => '01:00', 'parameter_id' => $loadParam->id, 'value' => $value,
            ]);
        }

        $tl = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $this->unit);

        // November (30 days) against October (31 days): the 31st of October is still on the chart.
        $this->actingAs($tl)
            ->get(route('monitoring.logsheet', ['month' => 11, 'year' => 2026, 'engine_id' => $machine->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('hourly_comparison.current_meta.date', '2026-11-03')
                ->where('hourly_comparison.compare_meta.date', '2026-10-31')
                ->where('hourly_comparison.current_meta.avg', 1200.25)
                ->where('hourly_comparison.compare_meta.avg', 1000.5)
                ->has('daily_comparison.labels', 31)
                ->where('daily_comparison.metrics.avg.series.1.values.30', 1000.5)
                // A day without any logsheet has no average/peak (null), but 0 filled hours.
                ->where('daily_comparison.metrics.avg.series.0.values.0', null)
                ->where('daily_comparison.metrics.peak.series.0.values.0', null)
                ->where('daily_comparison.metrics.slots.series.0.values.0', 0)
                ->where('kpis.avg_param', 1200.25));
    }

    public function test_monitoring_logsheet_keeps_readings_made_under_an_earlier_template_comparable(): void
    {
        $this->seed(LogsheetParameterSeeder::class);
        $oldLoad = LogsheetParameter::query()->where('code', 'LOAD')->firstOrFail();

        // The machine moved to its own template (its load is another parameter) after the readings were made.
        $template = LogsheetTemplate::query()->create(['code' => 'mirrlees-uji', 'name' => 'Mirrlees Uji', 'is_default' => false]);
        $newLoad = LogsheetParameter::factory()->create([
            'template_id' => $template->id, 'code' => 'L01_BEBAN', 'name' => 'Beban', 'input_type' => 'number', 'is_active' => true,
        ]);
        $machine = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => 'MIRRLEES #1', 'logsheet_template_id' => $template->id]);

        $log = OperatorLogsheet::query()->create([
            'unit_id' => $this->unit->id, 'engine_id' => $machine->id, 'log_date' => '2026-11-14',
            'shift' => 'B', 'operator_name' => 'Op Uji', 'status' => LogsheetStatus::Submitted,
        ]);
        // Stored like a MySQL TIME column ("01:00:00"); the sheet slot is "01:00".
        OperatorLogsheetReading::query()->create(['logsheet_id' => $log->id, 'time_slot' => '01:00:00', 'parameter_id' => $oldLoad->id, 'value' => '146']);

        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);

        $this->actingAs($koordinator)
            ->get(route('monitoring.logsheet', ['month' => 11, 'year' => 2026, 'engine_id' => $machine->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                // The old load parameter is offered and chosen because it holds the readings.
                ->where('selection.parameter_id', $oldLoad->id)
                ->where('logsheet_options.parameters', fn ($params) => collect($params)->pluck('id')->contains($oldLoad->id)
                    && collect($params)->pluck('id')->contains($newLoad->id))
                ->where('hourly_comparison.current_meta.avg', 146)
                ->where('hourly_comparison.series.0.values.0', 146)
                ->where('kpis.avg_param', 146));
    }

    public function test_monitoring_logsheet_shows_the_status_mesin(): void
    {
        $this->seed(LogsheetParameterSeeder::class);
        $load = LogsheetParameter::query()->where('code', 'LOAD')->firstOrFail();
        $machine = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => 'MESIN #1']);

        foreach (['2026-08-03' => [MachineStatus::Ops, null], '2026-08-04' => [MachineStatus::Fo, 'Trip governor'], '2026-08-05' => [null, null]] as $date => [$status, $note]) {
            $log = OperatorLogsheet::query()->create([
                'unit_id' => $this->unit->id, 'engine_id' => $machine->id, 'log_date' => $date, 'shift' => 'A',
                'status' => LogsheetStatus::Draft, 'machine_status' => $status, 'machine_status_note' => $note,
            ]);
            OperatorLogsheetReading::query()->create(['logsheet_id' => $log->id, 'time_slot' => '01:00', 'parameter_id' => $load->id, 'value' => '100']);
        }

        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);

        $this->actingAs($koordinator)
            ->get(route('monitoring.logsheet', ['month' => 8, 'year' => 2026, 'engine_id' => $machine->id, 'log_date' => '2026-08-04', 'compare_date' => '2026-08-03']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('hourly_comparison.current_meta.machine_status', 'FO')
                ->where('hourly_comparison.current_meta.machine_status_note', 'Trip governor')
                ->where('hourly_comparison.compare_meta.machine_status', 'OPS')
                // A sheet never marked counts as OPS: 2 OPS + 1 FO.
                ->where('machine_status_distribution', [
                    ['label' => 'OPS — Operasi', 'value' => 2],
                    ['label' => 'FO — Forced Outage', 'value' => 1],
                ])
                ->where('machine_rows.0.machine_status', 'OPS')
                ->where('machine_rows.0.status_days', ['OPS' => 2, 'FO' => 1]));
    }

    public function test_operasi_pengusahaan_completeness_counts_auto_pulled_operator_data(): void
    {
        $this->seed(LogsheetParameterSeeder::class);
        $loadParam = LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->where('code', 'LOAD')->firstOrFail();

        $engine1 = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => 'MESIN #1']);
        // Logsheet with OPS, PO, FO transitions + LOAD reading on 2026-08-03, plus same-day DailyEngineReport (should deduplicate).
        $log1 = OperatorLogsheet::query()->create([
            'unit_id' => $this->unit->id,
            'engine_id' => $engine1->id,
            'log_date' => '2026-08-03',
            'shift' => 'A',
            'status' => LogsheetStatus::Submitted,
            'slot_statuses' => ['01:00' => 'OPS', '08:00' => 'PO', '16:00' => 'FO'],
        ]);
        OperatorLogsheetReading::query()->create([
            'logsheet_id' => $log1->id,
            'time_slot' => '01:00',
            'parameter_id' => $loadParam->id,
            'value' => '150,5',
        ]);
        DailyEngineReport::factory()->forEngineOnDate($engine1, '2026-08-03')->create();
        // Second day only in operator_logsheets (not yet in daily_engine_reports).
        OperatorLogsheet::query()->create([
            'unit_id' => $this->unit->id,
            'engine_id' => $engine1->id,
            'log_date' => '2026-08-04',
            'shift' => 'B',
            'status' => LogsheetStatus::Draft,
            'slot_statuses' => ['01:00' => 'OPS'],
        ]);
        OperatorStartStop::query()->create([
            'unit_id' => $this->unit->id,
            'engine_id' => $engine1->id,
            'tanggal' => '2026-08-03',
            'start_time' => '01:00',
            'stop_time' => '16:00',
            'penyebab_stop' => 'gangguan',
        ]);

        // Second unit has ONLY OPS status on logsheet -> Jam Operasi = 100%, Jam Pemeliharaan & Jam Gangguan = 0%.
        $opsOnlyUnit = Unit::factory()->forServiceUnit($this->serviceUnit)->create(['is_active' => true, 'name' => 'PLTD OPS Saja']);
        $opsOnlyEngine = Machine::factory()->create(['unit_id' => $opsOnlyUnit->id, 'is_active' => true, 'name' => 'MESIN #2']);
        OperatorLogsheet::query()->create([
            'unit_id' => $opsOnlyUnit->id,
            'engine_id' => $opsOnlyEngine->id,
            'log_date' => '2026-08-03',
            'shift' => 'A',
            'status' => LogsheetStatus::Submitted,
            'slot_statuses' => ['01:00' => 'OPS'],
        ]);

        $result = app(InputCompleteness::class)->build(
            collect([$this->unit, $opsOnlyUnit]),
            8,
            2026,
            Carbon::parse('2026-08-05 10:00', 'Asia/Makassar'),
        );

        $unitCells = $result['units'][0]['cells'];
        $opsOnlyCells = $result['units'][1]['cells'];

        $this->assertGreaterThan(0, $result['groups']['operasi_pengusahaan']);
        // 2 unique machine-days (08-03 deduplicated + 08-04) out of 1 machine × 5 days due = 40%.
        $this->assertSame(2, $unitCells['operasi_pengusahaan:daily_engine_reports']['filled']);
        $this->assertSame(5, $unitCells['operasi_pengusahaan:daily_engine_reports']['expected']);
        $this->assertSame(40, $unitCells['operasi_pengusahaan:daily_engine_reports']['percent']);

        $this->assertSame(100, $unitCells['operasi_pengusahaan:operasi_jam_mesin:operasi']['percent']);
        $this->assertSame(100, $unitCells['operasi_pengusahaan:operasi_jam_mesin:pemeliharaan']['percent']);
        $this->assertSame(100, $unitCells['operasi_pengusahaan:operasi_jam_mesin:gangguan']['percent']);
        $this->assertSame(100, $unitCells['operasi_pengusahaan:operasi_mesin_harian:beban-tinggi']['percent']);
        $this->assertSame(100, $unitCells['operasi_pengusahaan:operasi_mesin_harian:kali-gangguan']['percent']);

        // Second unit only ran OPS, so only Jam Operasi is populated while PO/Gangguan/Beban stay 0%.
        $this->assertSame(100, $opsOnlyCells['operasi_pengusahaan:operasi_jam_mesin:operasi']['percent']);
        $this->assertSame(0, $opsOnlyCells['operasi_pengusahaan:operasi_jam_mesin:pemeliharaan']['percent']);
        $this->assertSame(0, $opsOnlyCells['operasi_pengusahaan:operasi_jam_mesin:gangguan']['percent']);
        $this->assertSame(0, $opsOnlyCells['operasi_pengusahaan:operasi_mesin_harian:beban-tinggi']['percent']);

        // Ringkasan Monitoring HTTP response reflects non-zero Operasi group percent.
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $this->actingAs($admin)->get(route('monitoring.index', ['month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('input.groups', fn ($groups) => collect($groups)
                    ->firstWhere('key', 'operasi_pengusahaan')['percent'] > 0));
    }

    public function test_k3_pengusahaan_completeness_counts_auto_pulled_project_k3_data(): void
    {
        $extinguisher = FireExtinguisher::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true]);
        FireExtinguisherCheck::query()->create([
            'unit_id' => $this->unit->id,
            'year' => 2026,
            'month' => 8,
            'fire_extinguisher_id' => $extinguisher->id,
            'tgl_periksa' => '2026-08-03',
            'kondisi_tabung' => 'baik',
        ]);
        K3HydrantInspection::query()->create([
            'unit_id' => $this->unit->id,
            'year' => 2026,
            'month' => 8,
            'no_urut' => 1,
            'lokasi' => 'Area Sentral',
            'jenis' => 'Hydrant Pilar',
            'tanggal' => '2026-08-03',
        ]);
        AccidentReport::query()->create([
            'unit_id' => $this->unit->id,
            'year' => 2026,
            'month' => 8,
            'category' => AccidentCategory::Instalasi,
            'is_nihil' => true,
        ]);
        $location = PatrolLocation::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true]);
        SecurityPatrol::query()->create([
            'unit_id' => $this->unit->id,
            'patrol_date' => '2026-08-03',
            'patrol_location_id' => $location->id,
            'total_scan' => 2,
        ]);
        $tempatKerja = Inspection::query()->create([
            'unit_id' => $this->unit->id,
            'year' => 2026,
            'month' => 8,
            'form_code' => 'tempat-kerja',
        ]);
        InspectionResult::query()->create([
            'inspection_id' => $tempatKerja->id,
            'item_ref' => '1',
            'kondisi' => 'baik',
        ]);
        // Empty P3K inspection (no results yet) should not count as filled.
        Inspection::query()->create([
            'unit_id' => $this->unit->id,
            'year' => 2026,
            'month' => 8,
            'form_code' => 'isi-p3k',
        ]);

        $result = app(InputCompleteness::class)->build(
            collect([$this->unit]),
            8,
            2026,
            Carbon::parse('2026-08-10 10:00', 'Asia/Makassar'),
        );

        $cells = $result['units'][0]['cells'];

        $this->assertGreaterThan(0, $result['groups']['k3_pengusahaan']);
        $this->assertSame(100, $cells['k3_pengusahaan:k3_pengusahaan_apar_apabs']['percent']);
        $this->assertSame(100, $cells['k3_pengusahaan:k3_pengusahaan_hydrants']['percent']);
        $this->assertSame(100, $cells['k3_pengusahaan:k3_pengusahaan_emergency_facilities']['percent']);
        $this->assertSame(100, $cells['k3_pengusahaan:k3_pengusahaan_kecelakaan_instalasis']['percent']);
        $this->assertSame(100, $cells['k3_pengusahaan:k3_pengusahaan_patrol_securities']['percent']);
        $this->assertSame(100, $cells['k3_pengusahaan:k3_pengusahaan_inspeksi_tempat_kerjas']['percent']);

        // Unfilled category and inspection without result rows stay 0%.
        $this->assertSame(0, $cells['k3_pengusahaan:k3_pengusahaan_kecelakaan_masyarakats']['percent']);
        $this->assertSame(0, $cells['k3_pengusahaan:k3_pengusahaan_pemeriksaan_p3ks']['percent']);
    }
}
