<?php

namespace Tests\Feature\Dashboard;

use App\Enums\EmployeePosition;
use App\Enums\LogsheetStatus;
use App\Enums\MachineStatus;
use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\K3PatrolCheckJadwal;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperasiPatrolCheckJadwal;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReading;
use App\Models\OperatorMutasi;
use App\Models\OperatorStartStop;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class SuperAdminOversightTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_role_access_and_unit_scoping_for_oversight(): void
    {
        $this->seedAccessControl();

        $unitA = Unit::factory()->create(['name' => 'PLTD Alpha']);
        $unitB = Unit::factory()->create(['name' => 'PLTD Beta']);

        // Super Admin: melihat seluruh modul & seluruh unit.
        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('scope.oversight', true)
                ->loadDeferredProps('super_admin_oversight', fn ($reload) => $reload
                    ->where('superAdminOversight.include_operasi_field', true)
                    ->where('superAdminOversight.allowed_modules', ['operasi', 'har', 'k3', 'pdm', 'logistik'])
                    ->has('superAdminOversight.units', 2)
                    ->has('superAdminOversight.logsheet_issues.summary')
                    ->has('superAdminOversight.mutasi_issues.summary')));

        // Project Leader: melihat seluruh modul pada unitnya saja.
        $this->actingAs($this->userWithRole(RoleName::ProjectLeaderOperasi, $unitA))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('scope.oversight', true)
                ->loadDeferredProps('super_admin_oversight', fn ($reload) => $reload
                    ->where('superAdminOversight.include_operasi_field', true)
                    ->where('superAdminOversight.allowed_modules', ['operasi', 'har', 'k3', 'pdm', 'logistik'])
                    ->has('superAdminOversight.units', 1)
                    ->where('superAdminOversight.units.0.id', $unitA->id)));

        // TL Pemeliharaan: melihat har, pdm, logistik tanpa logsheet/mutasi operasi.
        $this->actingAs($this->userWithRole(RoleName::TeamLeaderPemeliharaan, $unitA))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('scope.oversight', true)
                ->loadDeferredProps('super_admin_oversight', fn ($reload) => $reload
                    ->where('superAdminOversight.include_operasi_field', false)
                    ->where('superAdminOversight.allowed_modules', ['har', 'pdm', 'logistik'])
                    ->where('superAdminOversight.logsheet_issues', null)
                    ->where('superAdminOversight.mutasi_issues', null)));

        // TL Ophar: melihat operasi, har, pdm, logistik termasuk logsheet & mutasi.
        $this->actingAs($this->userWithRole(RoleName::TeamLeaderOphar, $unitA))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('scope.oversight', true)
                ->loadDeferredProps('super_admin_oversight', fn ($reload) => $reload
                    ->where('superAdminOversight.include_operasi_field', true)
                    ->where('superAdminOversight.allowed_modules', ['operasi', 'har', 'pdm', 'logistik'])));

        // Koordinator K3: hanya divisi k3.
        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unitB))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('scope.oversight', true)
                ->loadDeferredProps('super_admin_oversight', fn ($reload) => $reload
                    ->where('superAdminOversight.include_operasi_field', false)
                    ->where('superAdminOversight.allowed_modules', ['k3'])
                    ->where('superAdminOversight.units.0.id', $unitB->id)));

        // Operator & Staf: tidak mendapat oversight.
        foreach ([RoleName::Operator, RoleName::StafOperasi, RoleName::Harmes] as $nonLeaderRole) {
            $this->actingAs($this->userWithRole($nonLeaderRole, $unitA))
                ->get(route('dashboard'))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('scope.oversight', false)
                    ->where('superAdminOversight', null));
        }
    }

    public function test_shift_roster_lists_regus_members_leader_and_today_shift(): void
    {
        $this->seedAccessControl();
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Makassar'));

        $unit = Unit::factory()->create(['name' => 'PLTD Poasia']);
        $codeP = AttendanceCode::factory()->create(['code' => 'P', 'label' => 'Pagi', 'hitung_hadir' => true]);
        $codeS = AttendanceCode::factory()->create(['code' => 'S', 'label' => 'Sore', 'hitung_hadir' => true]);

        $leaderA = Employee::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'Edianto',
            'regu' => 'A',
            'is_shift_leader' => true,
            'position' => 'Leader Shift',
            'is_active' => true,
        ]);
        $memberA = Employee::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'Budi Operator',
            'regu' => 'A',
            'is_shift_leader' => false,
            'position' => 'Operator',
            'is_active' => true,
        ]);
        $memberB = Employee::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'Siti Operator',
            'regu' => 'B',
            'is_shift_leader' => true,
            'position' => 'Leader Shift',
            'is_active' => true,
        ]);
        // Team Leader harus dikecualikan meski punya regu.
        Employee::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'TL Operasi Excluded',
            'regu' => 'A',
            'position' => EmployeePosition::TeamLeaderOperasi->value,
            'is_active' => true,
        ]);

        $schedule = WorkSchedule::factory()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'group_type' => ScheduleGroupType::Shift,
        ]);
        WorkScheduleEntry::factory()->create([
            'work_schedule_id' => $schedule->id,
            'employee_id' => $leaderA->id,
            'work_date' => '2026-12-15',
            'attendance_code_id' => $codeP->id,
            'regu' => 'A',
        ]);
        WorkScheduleEntry::factory()->create([
            'work_schedule_id' => $schedule->id,
            'employee_id' => $memberA->id,
            'work_date' => '2026-12-15',
            'attendance_code_id' => $codeP->id,
            'regu' => 'A',
        ]);
        WorkScheduleEntry::factory()->create([
            'work_schedule_id' => $schedule->id,
            'employee_id' => $memberB->id,
            'work_date' => '2026-12-15',
            'attendance_code_id' => $codeS->id,
            'regu' => 'B',
        ]);

        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps('super_admin_oversight', fn ($reload) => $reload
                    ->where('superAdminOversight.shift_roster.summary.total_regus', 2)
                    ->where('superAdminOversight.shift_roster.summary.total_members', 3)
                    ->where('superAdminOversight.shift_roster.units.0.has_shift_schedule', true)
                    ->where('superAdminOversight.shift_roster.units.0.regus.0.regu', 'A')
                    ->where('superAdminOversight.shift_roster.units.0.regus.0.leader_name', 'Edianto')
                    ->where('superAdminOversight.shift_roster.units.0.regus.0.today_code', 'P')
                    ->where('superAdminOversight.shift_roster.units.0.regus.0.member_count', 2)
                    ->where('superAdminOversight.shift_roster.units.0.regus.1.regu', 'B')
                    ->where('superAdminOversight.shift_roster.units.0.regus.1.today_code', 'S')));
    }

    public function test_logsheet_issues_detects_missing_and_unmarked_machine_status(): void
    {
        $this->seedAccessControl();
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Makassar'));

        $template = LogsheetTemplate::create([
            'code' => 'TEST_3SLOT',
            'name' => 'Template Uji 3 Jam',
            'time_slots' => ['08:00', '09:00', '10:00'],
            'is_default' => false,
        ]);

        $unit = Unit::factory()->create(['name' => 'PLTD Wua-Wua']);
        $mMissing = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'MAK #1', 'is_active' => true, 'logsheet_template_id' => $template->id]);
        $mNoStatusWithReadings = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'MAK #2', 'is_active' => true, 'logsheet_template_id' => $template->id]);
        $mOpsNoInput = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'MAK #3', 'is_active' => true, 'logsheet_template_id' => $template->id]);
        $mOpsPartial = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'MAK #4', 'is_active' => true, 'logsheet_template_id' => $template->id]);
        $mCompliantRsh = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'MAK #5', 'is_active' => true, 'logsheet_template_id' => $template->id]);
        $mCompliantOps = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'MAK #6', 'is_active' => true, 'logsheet_template_id' => $template->id]);

        $param = LogsheetParameter::factory()->create();

        // MAK #2: punya readings pada 2026-12-14 tapi machine_status = null & slot_statuses = null.
        $noStatusSheet = OperatorLogsheet::factory()->create([
            'unit_id' => $unit->id,
            'engine_id' => $mNoStatusWithReadings->id,
            'log_date' => '2026-12-14',
            'status' => LogsheetStatus::Submitted,
            'machine_status' => null,
            'slot_statuses' => null,
            'operator_name' => 'Andi',
        ]);
        OperatorLogsheetReading::create([
            'logsheet_id' => $noStatusSheet->id,
            'time_slot' => '09:00',
            'parameter_id' => $param->id,
            'value' => 100,
        ]);

        // MAK #3: ditandai status OPS pada 2026-12-14 namun tidak ada satu pun jam yang diisi.
        OperatorLogsheet::factory()->create([
            'unit_id' => $unit->id,
            'engine_id' => $mOpsNoInput->id,
            'log_date' => '2026-12-14',
            'machine_status' => MachineStatus::Ops,
            'slot_statuses' => ['10:00' => 'OPS'],
            'operator_name' => 'Idris',
        ]);

        // MAK #4: hanya isi jam 08:00 pada 2026-12-14 tanpa menandai RSH/PO untuk jam 09:00 & 10:00.
        $partialSheet = OperatorLogsheet::factory()->create([
            'unit_id' => $unit->id,
            'engine_id' => $mOpsPartial->id,
            'log_date' => '2026-12-14',
            'machine_status' => MachineStatus::Ops,
            'slot_statuses' => ['08:00' => 'OPS'],
            'operator_name' => 'Budi',
        ]);
        OperatorLogsheetReading::create([
            'logsheet_id' => $partialSheet->id,
            'time_slot' => '08:00',
            'parameter_id' => $param->id,
            'value' => 210,
        ]);

        $fillAllSlots = function (int $sheetId) use ($param): void {
            foreach (['08:00', '09:00', '10:00'] as $slot) {
                OperatorLogsheetReading::create([
                    'logsheet_id' => $sheetId,
                    'time_slot' => $slot,
                    'parameter_id' => $param->id,
                    'value' => 250,
                ]);
            }
        };

        for ($day = 9; $day <= 15; $day++) {
            $date = sprintf('2026-12-%02d', $day);

            // MAK #5 selalu RSH (aman tidak perlu isi jam).
            OperatorLogsheet::factory()->create([
                'unit_id' => $unit->id,
                'engine_id' => $mCompliantRsh->id,
                'log_date' => $date,
                'machine_status' => MachineStatus::Rsh,
                'slot_statuses' => ['09:00' => 'RSH'],
            ]);

            // MAK #6 selalu OPS dengan semua jam due terisi penuh.
            $opsSheet = OperatorLogsheet::factory()->create([
                'unit_id' => $unit->id,
                'engine_id' => $mCompliantOps->id,
                'log_date' => $date,
                'machine_status' => MachineStatus::Ops,
            ]);
            $fillAllSlots($opsSheet->id);

            if ($day !== 14) {
                foreach ([$mNoStatusWithReadings, $mOpsNoInput, $mOpsPartial] as $m) {
                    $s = OperatorLogsheet::factory()->create([
                        'unit_id' => $unit->id,
                        'engine_id' => $m->id,
                        'log_date' => $date,
                        'machine_status' => MachineStatus::Ops,
                    ]);
                    $fillAllSlots($s->id);
                }
            }
            if ($day !== 15) {
                $s = OperatorLogsheet::factory()->create([
                    'unit_id' => $unit->id,
                    'engine_id' => $mMissing->id,
                    'log_date' => $date,
                    'machine_status' => MachineStatus::Ops,
                ]);
                $fillAllSlots($s->id);
            }
        }

        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps('super_admin_oversight', fn ($reload) => $reload
                    ->where('superAdminOversight.logsheet_issues.summary.total', 4)
                    ->where('superAdminOversight.logsheet_issues.summary.tidak_input_tanpa_status', 1)
                    ->where('superAdminOversight.logsheet_issues.summary.tanpa_status_mesin', 1)
                    ->where('superAdminOversight.logsheet_issues.summary.ops_tanpa_input', 1)
                    ->where('superAdminOversight.logsheet_issues.summary.ops_jam_kosong', 1)
                    ->where('superAdminOversight.logsheet_issues.items', function ($items) use ($mMissing, $mNoStatusWithReadings, $mOpsNoInput, $mOpsPartial): bool {
                        $collection = collect($items);
                        $missingRow = $collection->firstWhere('machine_id', $mMissing->id);
                        $partialRow = $collection->firstWhere('machine_id', $mOpsPartial->id);

                        return $missingRow !== null
                            && $missingRow['issue_type'] === 'tidak_input_tanpa_status'
                            && str_contains((string) $missingRow['url'], "engine_id={$mMissing->id}")
                            && str_contains((string) $missingRow['url'], 'log_date=2026-12-15')
                            && $collection->contains(fn ($i): bool => $i['machine_id'] === $mNoStatusWithReadings->id && $i['issue_type'] === 'tanpa_status_mesin')
                            && $collection->contains(fn ($i): bool => $i['machine_id'] === $mOpsNoInput->id && $i['issue_type'] === 'ops_tanpa_input')
                            && $partialRow !== null
                            && $partialRow['issue_type'] === 'ops_jam_kosong'
                            && $partialRow['filled_slots'] === 1
                            && $partialRow['expected_slots'] === 3
                            && $partialRow['missing_slots_count'] === 2;
                    })));
    }

    public function test_missed_schedules_and_unscheduled_coordinators_across_divisions(): void
    {
        $this->seedAccessControl();
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Makassar'));

        $unit = Unit::factory()->create(['name' => 'PLTD Kolaka']);
        $coordK3 = Employee::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'Rahmat K3',
            'position' => EmployeePosition::KoordinatorK3->value,
            'is_active' => true,
        ]);

        // Patrol Check Operasi Regu A direncanakan tgl 15 Des, belum ada input/realisasi.
        OperasiPatrolCheckJadwal::factory()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'regu' => 'A',
            'rencana' => ['15' => 'P'],
            'realisasi' => [],
        ]);

        // K3 Patrol Check tgl 15: satu belum realisasi, satu sudah realisasi.
        K3PatrolCheckJadwal::create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'no_urut' => 1,
            'employee_id' => $coordK3->id,
            'uraian' => 'Cek APAR Area Mesin',
            'rencana' => [15],
            'realisasi' => [],
            'bobot_sla' => '1',
            'sort_order' => 1,
        ]);
        K3PatrolCheckJadwal::create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'no_urut' => 2,
            'employee_id' => $coordK3->id,
            'uraian' => 'Cek Jalur Evakuasi',
            'rencana' => [15],
            'realisasi' => [15],
            'bobot_sla' => '1',
            'sort_order' => 2,
        ]);

        // Super Admin melihat 2 tugas terlewat (1 operasi, 1 k3) & koordinator K3 belum buat Kegiatan Rutin K3L.
        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps('super_admin_oversight', fn ($reload) => $reload
                    ->where('superAdminOversight.missed_schedules.summary.total', 2)
                    ->where('superAdminOversight.missed_schedules.summary.by_module.operasi', 1)
                    ->where('superAdminOversight.missed_schedules.summary.by_module.k3', 1)
                    ->where('superAdminOversight.unscheduled_coordinators.items', function ($items): bool {
                        $k3Row = collect($items)->firstWhere('module', 'k3');

                        return $k3Row !== null
                            && $k3Row['coordinator_name'] === 'Rahmat K3'
                            && collect($k3Row['missing_schedules'])->contains('key', 'k3:kegiatan-rutin')
                            && ! collect($k3Row['missing_schedules'])->contains('key', 'k3:patrol-check');
                    })));

        // TL K3 hanya melihat temuan divisi k3 (tidak melihat temuan operasi).
        $this->actingAs($this->userWithRole(RoleName::TeamLeaderK3, $unit))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps('super_admin_oversight', fn ($reload) => $reload
                    ->where('superAdminOversight.missed_schedules.summary.total', 1)
                    ->where('superAdminOversight.missed_schedules.items.0.module', 'k3')
                    ->where('superAdminOversight.missed_schedules.items.0.title', 'Cek APAR Area Mesin')));
    }

    public function test_mutasi_issues_detects_missing_unhanded_and_unreceived_ended_shifts(): void
    {
        $this->seedAccessControl();
        // 15 Des 2026 pukul 17:00 WITA:
        // - Hari 15 shift pagi (selesai 16:00) SUDAH berakhir
        // - Hari 15 shift sore (selesai 22:00) & malam BELUM berakhir
        // - Hari 14 shift malam selesai 15 Des 08:00 (SUDAH berakhir)
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 17, 0, 0, 'Asia/Makassar'));

        $unit = Unit::factory()->create(['name' => 'PLTD Bau-Bau']);

        // Penuhi semua slot masa lalu 9..14 Des kecuali 14 sore (belum_diserahkan) dan 14 malam (belum_diterima);
        // lalu 15 pagi dibiarkan belum dibuat sama sekali.
        for ($day = 9; $day <= 14; $day++) {
            $date = sprintf('2026-12-%02d', $day);
            foreach (['pagi', 'sore', 'malam'] as $shift) {
                if ($day === 14 && $shift === 'sore') {
                    // Draft — belum diserahkan.
                    OperatorMutasi::factory()->create([
                        'unit_id' => $unit->id,
                        'tanggal' => $date,
                        'shift' => $shift,
                        'regu_penyerah' => 'B',
                        'penyerah_nama' => 'Operator Draft',
                        'diserahkan_at' => null,
                        'diterima_at' => null,
                    ]);

                    continue;
                }
                if ($day === 14 && $shift === 'malam') {
                    // Sudah diserahkan tapi belum diterima.
                    OperatorMutasi::factory()->create([
                        'unit_id' => $unit->id,
                        'tanggal' => $date,
                        'shift' => $shift,
                        'regu_penyerah' => 'C',
                        'penyerah_nama' => 'Operator Penyerah',
                        'diserahkan_at' => '2026-12-15 08:05:00',
                        'diterima_at' => null,
                    ]);

                    continue;
                }

                OperatorMutasi::factory()->create([
                    'unit_id' => $unit->id,
                    'tanggal' => $date,
                    'shift' => $shift,
                    'regu_penyerah' => 'A',
                    'diserahkan_at' => $date.' 16:00:00',
                    'diterima_at' => $date.' 16:05:00',
                ]);
            }
        }

        $this->actingAs($this->userWithRole(RoleName::TeamLeaderOperasi, $unit))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps('super_admin_oversight', fn ($reload) => $reload
                    ->where('superAdminOversight.mutasi_issues.summary.total', 3)
                    ->where('superAdminOversight.mutasi_issues.summary.belum_dibuat', 1)
                    ->where('superAdminOversight.mutasi_issues.summary.belum_diserahkan', 1)
                    ->where('superAdminOversight.mutasi_issues.summary.belum_diterima', 1)));
    }

    public function test_monitoring_kepatuhan_page_works_for_leadership_roles_and_blocks_non_leaders(): void
    {
        $this->seedAccessControl();
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Makassar'));

        $unitA = Unit::factory()->create(['name' => 'PLTD Wua-Wua']);
        $unitB = Unit::factory()->create(['name' => 'PLTD Poasia']);
        Machine::factory()->create(['unit_id' => $unitA->id, 'name' => 'MAK #1', 'is_active' => true]);
        Machine::factory()->create(['unit_id' => $unitB->id, 'name' => 'MIRRLEES #1', 'is_active' => true]);

        // Super Admin dapat filter unit_id dan range=month pada /monitoring/kepatuhan.
        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))
            ->get(route('monitoring.kepatuhan', ['unit_id' => $unitA->id, 'month' => 12, 'year' => 2026, 'range' => 'month']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('monitoring/kepatuhan')
                ->where('filters.unit_id', $unitA->id)
                ->where('filters.range', 'month')
                ->where('capabilities.kepatuhan', true)
                ->has('oversight.units', 1)
                ->where('oversight.logsheet_issues.truncated', false)
                ->where('oversight.logsheet_issues.summary.total', 15));

        // TL Operasi & Koordinator K3 diizinkan membuka /monitoring/kepatuhan.
        $this->actingAs($this->userWithRole(RoleName::TeamLeaderOperasi, $unitA))
            ->get(route('monitoring.kepatuhan'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('monitoring/kepatuhan')
                ->where('oversight.allowed_modules', ['operasi'])
                ->where('oversight.units.0.id', $unitA->id));

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unitB))
            ->get(route('monitoring.kepatuhan'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('monitoring/kepatuhan')
                ->where('oversight.allowed_modules', ['k3'])
                ->where('oversight.include_operasi_field', false));

        // Operator / Staf ditolak (403).
        $this->actingAs($this->userWithRole(RoleName::Operator, $unitA))
            ->get(route('monitoring.kepatuhan'))
            ->assertForbidden();

        $this->actingAs($this->userWithRole(RoleName::StafOperasi, $unitA))
            ->get(route('monitoring.kepatuhan'))
            ->assertForbidden();
    }

    /**
     * Kepatuhan (user, 2026-12-21): hours the Start Stop Engine shows the machine stopped are not
     * "tidak input" but "status belum diperbarui" — except a lembar filled while standby (CCR 2,
     * fill_statuses RSH); every finding names the regu on duty and its people.
     */
    public function test_kepatuhan_checks_start_stop_and_names_the_regu_on_duty(): void
    {
        $this->seedAccessControl();
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Makassar'));

        $plain = LogsheetTemplate::create(['code' => 'TEST_PLAIN', 'name' => 'Plain', 'time_slots' => ['08:00', '09:00', '10:00'], 'is_default' => false]);
        $withCcr = LogsheetTemplate::create([
            'code' => 'TEST_CCR', 'name' => 'Mirrlees uji', 'is_default' => false, 'time_slots' => ['08:00', '09:00', '10:00'],
            'sheets' => [
                ['key' => 'lokal', 'name' => 'Lokal', 'slots' => ['08:00', '10:00']],
                ['key' => 'ccr-02', 'name' => 'CCR 2', 'slots' => ['09:00'], 'fill_statuses' => ['RSH']],
            ],
        ]);

        $unit = Unit::factory()->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        $stopped = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'CUMMINS #1', 'is_active' => true, 'logsheet_template_id' => $plain->id]);
        $stoppedCcr = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'MIRRLEES #1', 'is_active' => true, 'logsheet_template_id' => $withCcr->id]);
        $running = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'CUMMINS #2', 'is_active' => true, 'logsheet_template_id' => $plain->id]);

        // Both machines stopped on 1 Dec and never started again.
        foreach ([$stopped, $stoppedCcr] as $machine) {
            OperatorStartStop::factory()->create(['engine_id' => $machine->id, 'unit_id' => $unit->id, 'tanggal' => '2026-12-01', 'start_time' => '08:00', 'stop_time' => '12:00', 'penyebab_stop' => 'gangguan']);
        }

        // Regu A works Pagi on 14 Dec: Budi is its Leader Shift, Andi a member.
        $codeP = AttendanceCode::factory()->create(['code' => 'P', 'label' => 'Pagi', 'hitung_hadir' => true]);
        $budi = Employee::factory()->create(['unit_id' => $unit->id, 'name' => 'Budi', 'regu' => 'A', 'is_shift_leader' => true, 'is_active' => true, 'position' => 'Operator']);
        $andi = Employee::factory()->create(['unit_id' => $unit->id, 'name' => 'Andi', 'regu' => 'A', 'is_shift_leader' => false, 'is_active' => true, 'position' => 'Operator']);
        $schedule = WorkSchedule::factory()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 12, 'group_type' => ScheduleGroupType::Shift]);
        foreach ([$budi, $andi] as $employee) {
            WorkScheduleEntry::factory()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'work_date' => '2026-12-14', 'attendance_code_id' => $codeP->id, 'regu' => 'A']);
        }

        $response = $this->actingAs($this->userWithRole(RoleName::SuperAdmin))
            ->get(route('monitoring.kepatuhan', ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026, 'range' => '7d']))
            ->assertOk();
        $oversight = $response->viewData('page')['props']['oversight'];
        $onDay = collect($oversight['logsheet_issues']['items'])->where('date', '2026-12-14')->keyBy('machine_name');

        // Stopped machine: status not updated, not "tidak input"; link to Start Stop.
        $this->assertSame('stop_tanpa_status', $onDay['CUMMINS #1']['issue_type']);
        $this->assertSame(0, $onDay['CUMMINS #1']['missing_slots_count']);
        $this->assertSame(3, $onDay['CUMMINS #1']['stopped_slots_count']);
        $this->assertStringContainsString('Stop 01/12 12:00 (Gangguan)', $onDay['CUMMINS #1']['stop_note']);
        $this->assertStringContainsString('/operator/start-stop', $onDay['CUMMINS #1']['start_stop_url']);

        // CCR 2 is filled even on standby: its hour stays missing, the other hours are excused.
        $this->assertSame('tidak_input_tanpa_status', $onDay['MIRRLEES #1']['issue_type']);
        $this->assertSame(1, $onDay['MIRRLEES #1']['missing_slots_count']);
        $this->assertSame(['09:00'], $onDay['MIRRLEES #1']['missing_slots_sample']);
        $this->assertSame(2, $onDay['MIRRLEES #1']['stopped_slots_count']);

        // No start-stop: plain missing input.
        $this->assertSame('tidak_input_tanpa_status', $onDay['CUMMINS #2']['issue_type']);
        $this->assertSame(0, $onDay['CUMMINS #2']['stopped_slots_count']);
        $this->assertNull($onDay['CUMMINS #2']['stop_note']);
        $this->assertGreaterThan(0, $oversight['logsheet_issues']['summary']['stop_tanpa_status']);

        // The regu on duty, with names.
        $responsible = $onDay['CUMMINS #2']['responsible'];
        $this->assertSame('pagi', $responsible[0]['shift']);
        $this->assertSame(3, $responsible[0]['slots']);
        $this->assertSame([['regu' => 'A', 'leader_name' => 'Budi', 'members' => ['Andi']]], $responsible[0]['regus']);

        // "Siapa yang belum patuh": Regu A named by Budi; days without a shift schedule are unnamed.
        $rows = collect($oversight['violators']['rows'])->keyBy('key');
        $reguA = $rows["regu|{$unit->id}|A"];
        $this->assertSame('Budi', $reguA['name']);
        $this->assertSame(['Andi'], $reguA['members']);
        $this->assertSame(3, $reguA['counts']['logsheet']);
        $this->assertSame('Pagi', explode(' ', $reguA['shifts'][0]['label'])[0]);

        // The WhatsApp message lists every finding in full: hours as ranges, a fully empty day said so.
        $texts = array_column(array_filter($reguA['findings'], fn (array $f): bool => $f['category'] === 'logsheet'), 'text');
        $this->assertContains('Sen, 14 Des · CUMMINS #2 · belum diinput sama sekali (3 jam)', $texts);
        $this->assertContains('Sen, 14 Des · MIRRLEES #1 · belum diinput jam 09.00 (pagi)', $texts);
        $this->assertContains('Sen, 14 Des · CUMMINS #1 · status mesin belum diperbarui (mesin stop) jam 08.00–10.00 (pagi)', $texts);
        $this->assertSame(['08:00', '09:00', '10:00'], $responsible[0]['hours']);
        $mutasi = array_values(array_filter($reguA['findings'], fn (array $f): bool => $f['category'] === 'mutasi'));
        $this->assertNotEmpty($mutasi);
        $this->assertMatchesRegularExpression('/^\w{3}, \d+ Des · shift (Pagi|Sore|Malam)(, (Sore|Malam))* · belum /', $mutasi[0]['text']);
        $this->assertNull($rows["team|{$unit->id}|no-shift"]['name']);
        $this->assertSame('Jadwal Shift belum diisi', $rows["team|{$unit->id}|no-shift"]['role']);
        // Each finding counts once: 3 machines × the 6 other days (9–13 and 15 Dec).
        $this->assertSame(18, $rows["team|{$unit->id}|no-shift"]['counts']['logsheet']);
        $this->assertSame(count($oversight['logsheet_issues']['items']), $reguA['counts']['logsheet'] + $rows["team|{$unit->id}|no-shift"]['counts']['logsheet']);

        // The dashboard (limited list) does not build the violators list.
        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))->get(route('dashboard'))->assertOk();
    }

    /**
     * Kepatuhan PDF & Excel (user, 2026-12-21): the PDF names who did not comply with the page's
     * filters; `?layout=1` (the Excel) answers the same page; the page's own access applies.
     */
    public function test_kepatuhan_pdf_and_excel_name_who_did_not_comply(): void
    {
        $this->seedAccessControl();
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Makassar'));

        $template = LogsheetTemplate::create(['code' => 'TEST_PDF', 'name' => 'Plain', 'time_slots' => ['08:00', '09:00'], 'is_default' => false]);
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'CUMMINS #2', 'is_active' => true, 'logsheet_template_id' => $template->id]);
        $codeP = AttendanceCode::factory()->create(['code' => 'P', 'label' => 'Pagi', 'hitung_hadir' => true]);
        $budi = Employee::factory()->create(['unit_id' => $unit->id, 'name' => 'Budi', 'regu' => 'A', 'is_shift_leader' => true, 'is_active' => true, 'position' => 'Operator']);
        $andi = Employee::factory()->create(['unit_id' => $unit->id, 'name' => 'Andi', 'regu' => 'A', 'is_shift_leader' => false, 'is_active' => true, 'position' => 'Operator']);
        $schedule = WorkSchedule::factory()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 12, 'group_type' => ScheduleGroupType::Shift]);
        foreach ([$budi, $andi] as $employee) {
            WorkScheduleEntry::factory()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'work_date' => '2026-12-14', 'attendance_code_id' => $codeP->id, 'regu' => 'A']);
        }

        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $query = ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026, 'range' => '7d'];

        $this->actingAs($admin)->get(route('monitoring.kepatuhan.pdf', $query))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="Kepatuhan_Pengawasan_Desember_2026.pdf"');

        $layout = $this->actingAs($admin)->getJson(route('monitoring.kepatuhan.pdf', [...$query, 'layout' => 1]))
            ->assertOk()
            ->assertJsonPath('orientation', 'landscape')
            ->assertJsonPath('filename', 'Kepatuhan_Pengawasan_Desember_2026')
            ->json('html');
        $this->assertStringContainsString('MONITORING KEPATUHAN', $layout);
        $this->assertStringContainsString('PLTD Poasia', $layout);
        $this->assertStringContainsString('Regu A — Budi', $layout);
        $this->assertStringContainsString('Andi', $layout);
        $this->assertStringContainsString('CUMMINS #2', $layout);

        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))
            ->get(route('monitoring.kepatuhan.pdf', $query))
            ->assertForbidden();
    }
}
