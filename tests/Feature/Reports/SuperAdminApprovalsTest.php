<?php

namespace Tests\Feature\Reports;

use App\Enums\AttendanceRequestStatus;
use App\Enums\EmployeePosition;
use App\Enums\LogsheetStatus;
use App\Enums\ReportModule;
use App\Enums\ReportStatus;
use App\Enums\RoleName;
use App\Enums\UnitTlStructure;
use App\Models\AttendanceRequest;
use App\Models\Employee;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReview;
use App\Models\OperatorMutasi;
use App\Models\ReportWorkflow;
use App\Models\ReportWorkflowStep;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\AttendanceCodeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Persetujuan for the Super Admin (user, 2026-12-11): a read-only monitor of
 * every approval across the units plus the monthly history of decisions.
 */
class SuperAdminApprovalsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->seed(AttendanceCodeSeeder::class);
        $this->unit = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Uji']);
    }

    private function pendingReport(): ReportWorkflow
    {
        $koordinator = Employee::factory()->create(['unit_id' => $this->unit->id, 'name' => 'Koordinator Uji', 'is_active' => true]);
        $workflow = ReportWorkflow::factory()->create([
            'module' => ReportModule::Har,
            'unit_id' => $this->unit->id,
            'month' => 11,
            'year' => 2026,
            'status' => ReportStatus::Diajukan,
            'submitted_at' => now()->subDays(4),
        ]);
        $workflow->steps()->create([
            'stage' => ReportWorkflowStep::STAGE_PENGESAHAN,
            'sequence' => 1,
            'caption' => 'Memeriksa',
            'position' => 'Koordinator Pemeliharaan',
            'employee_id' => $koordinator->id,
        ]);

        return $workflow;
    }

    public function test_the_super_admin_sees_every_pending_approval_of_the_units_without_action_buttons(): void
    {
        $this->pendingReport();
        $operator = Employee::factory()->create(['unit_id' => $this->unit->id, 'name' => 'Andi', 'is_active' => true]);
        AttendanceRequest::factory()->create(['unit_id' => $this->unit->id, 'employee_id' => $operator->id, 'status' => AttendanceRequestStatus::MenungguPersetujuan]);
        OperatorMutasi::factory()->create(['unit_id' => $this->unit->id, 'diserahkan_at' => now(), 'diterima_at' => null, 'penyerah_nama' => 'Budi']);

        $admin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($admin)->get(route('approvals.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/persetujuan/index')
                ->has('pending.laporan', 1)
                ->where('pending.laporan.0.unit', 'PLTD Uji')
                ->where('pending.laporan.0.waiting_for', 'Memeriksa · Koordinator Uji (Koordinator Pemeliharaan)')
                ->where('pending.laporan.0.waiting_days', 4)
                ->missing('pending.laporan.0.action')
                ->has('pending.absensi', 1)
                ->has('pending.mutasi', 1)
                ->has('pending.logsheet', 0)
                ->where('auth.approvals', 3));
    }

    /** User (2026-12-31): "prosesnya sudah sampai mana dan siapa yang harus menyetujui selanjutnya". */
    public function test_a_report_lists_every_step_with_its_jabatan_and_whose_turn_it_is(): void
    {
        $holder = fn (EmployeePosition $position, string $name): Employee => Employee::factory()->create(['unit_id' => $this->unit->id, 'name' => $name, 'position' => $position->value, 'is_active' => true]);
        $submitter = User::factory()->create(['name' => 'Akun Koordinator Uji']);
        $workflow = ReportWorkflow::factory()->create([
            'module' => ReportModule::Har, 'unit_id' => $this->unit->id, 'month' => 11, 'year' => 2026,
            'status' => ReportStatus::Diajukan, 'submitted_by' => $submitter->id, 'submitted_at' => now()->subDays(2),
        ]);
        $workflow->logs()->create(['user_name' => $submitter->name, 'jabatan' => 'Koordinator Pemeliharaan', 'action' => 'ajukan', 'from_status' => 'draft', 'to_status' => 'diajukan']);
        foreach ([
            // The Koordinator signed by submitting, and has left the data since.
            ['sequence' => 0, 'caption' => 'Disusun Oleh', 'position' => 'Koordinator Pemeliharaan', 'employee_id' => null, 'signed_at' => now()->subDays(2)],
            ['sequence' => 1, 'caption' => 'Disetujui Oleh', 'position' => 'Project Leader', 'employee_id' => $holder(EmployeePosition::ProjectLeader, 'Pemimpin Uji')->id],
            ['sequence' => 2, 'caption' => 'Mengetahui', 'position' => 'Team Leader Pemeliharaan', 'employee_id' => $holder(EmployeePosition::TeamLeaderPemeliharaan, 'TL Uji')->id],
            ['sequence' => 3, 'caption' => 'Mengetahui', 'position' => 'Manager UL', 'employee_id' => $holder(EmployeePosition::ManagerUl, 'Manager Uji')->id],
        ] as $step) {
            $workflow->steps()->create(['stage' => ReportWorkflowStep::STAGE_PENGESAHAN, ...$step]);
        }

        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))->get(route('approvals.index'))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('pending.laporan.0.submitted_by', 'Akun Koordinator Uji')
                ->where('pending.laporan.0.submitted_position', 'Koordinator Pemeliharaan')
                ->where('pending.laporan.0.steps', fn ($steps): bool => $steps->map(fn (array $step): array => [$step['sequence'], $step['position'], $step['name'], $step['signed_at'] !== null, $step['current']])->all() === [
                    [0, 'Koordinator Pemeliharaan', null, true, false],
                    [1, 'Project Leader', 'Pemimpin Uji', false, true],
                    [2, 'Team Leader Pemeliharaan', 'TL Uji', false, false],
                    [3, 'Manager UL', 'Manager Uji', false, false],
                ]));
    }

    public function test_a_logsheet_day_and_a_pengajuan_say_who_decides(): void
    {
        Carbon::setTestNow('2026-12-20 09:00:00');
        $this->unit->update(['tl_structure' => UnitTlStructure::Ophar]);
        Employee::factory()->create(['unit_id' => $this->unit->id, 'name' => 'Koordinator Uji', 'position' => EmployeePosition::KoordinatorOperasi->value, 'is_active' => true]);
        Employee::factory()->create(['unit_id' => $this->unit->id, 'name' => 'TL Ophar Uji', 'position' => EmployeePosition::TeamLeaderOphar->value, 'is_active' => true]);
        $engine = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true]);
        foreach (['2026-12-15', '2026-12-16'] as $date) {
            OperatorLogsheet::query()->create(['unit_id' => $this->unit->id, 'engine_id' => $engine->id, 'log_date' => $date, 'status' => LogsheetStatus::Submitted]);
        }
        OperatorLogsheetReview::query()->create(['unit_id' => $this->unit->id, 'log_date' => '2026-12-15', 'koordinator_name' => 'Koordinator Lama', 'koordinator_reviewed_at' => now()->subDay()]);

        $operator = Employee::factory()->create(['unit_id' => $this->unit->id, 'position' => 'Operator', 'regu' => 'A', 'is_active' => true]);
        $teknisi = Employee::factory()->create(['unit_id' => $this->unit->id, 'position' => 'Teknisi', 'regu' => null, 'division' => 'pemeliharaan', 'is_active' => true]);
        foreach ([$operator, $teknisi] as $index => $employee) {
            AttendanceRequest::factory()->create(['unit_id' => $this->unit->id, 'employee_id' => $employee->id, 'status' => AttendanceRequestStatus::MenungguPersetujuan, 'created_at' => now()->subHours(5 - $index)]);
        }

        $steps = fn (array $expected) => fn ($steps): bool => $steps->map(fn (array $step): array => [$step['position'], $step['name'], $step['signed_at'] !== null, $step['current']])->all() === $expected;

        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))->get(route('approvals.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->has('pending.logsheet', 2)
                ->where('pending.logsheet.0.status', 'Menunggu TL Ophar')
                ->where('pending.logsheet.0.steps', $steps([['Koordinator Operasi', 'Koordinator Lama', true, false], ['Team Leader Ophar', 'TL Ophar Uji', false, true]]))
                ->where('pending.logsheet.1.steps', $steps([['Koordinator Operasi', 'Koordinator Uji', false, true], ['Team Leader Ophar', 'TL Ophar Uji', false, false]]))
                ->where('pending.absensi.0.waiting_for', 'Koordinator Operasi atau Team Leader Ophar')
                ->where('pending.absensi.1.waiting_for', 'Team Leader Ophar'));
    }

    public function test_the_history_lists_the_decisions_of_the_chosen_month(): void
    {
        Carbon::setTestNow('2026-12-11 09:00:00');
        $workflow = $this->pendingReport();
        $workflow->logs()->create(['user_name' => 'Koordinator Uji', 'jabatan' => 'Koordinator Pemeliharaan', 'action' => 'tolak', 'from_status' => 'diajukan', 'to_status' => 'ditolak', 'note' => 'Lengkapi foto', 'created_at' => '2026-12-05 10:00:00']);
        $workflow->logs()->create(['user_name' => 'Staf', 'action' => 'ajukan', 'from_status' => 'draft', 'to_status' => 'diajukan', 'created_at' => '2026-11-20 10:00:00']);

        $decider = User::factory()->create(['name' => 'TL Operasi Uji']);
        $operator = Employee::factory()->create(['unit_id' => $this->unit->id, 'name' => 'Andi', 'is_active' => true]);
        AttendanceRequest::factory()->create([
            'unit_id' => $this->unit->id,
            'employee_id' => $operator->id,
            'status' => AttendanceRequestStatus::Disetujui,
            'decided_by' => $decider->id,
            'decided_at' => '2026-12-06 08:00:00',
        ]);

        $admin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($admin)->get(route('approvals.index', ['month' => 12, 'year' => 2026]))->assertOk()
            ->assertInertia(fn ($page) => $page->has('history', 2)
                ->where('history.0.type', 'absensi')
                ->where('history.0.by', 'TL Operasi Uji')
                ->where('history.1.action', 'Ditolak')
                ->where('history.1.note', 'Lengkapi foto'));

        $this->actingAs($admin)->get(route('approvals.index', ['month' => 12, 'year' => 2026, 'type' => 'laporan']))
            ->assertInertia(fn ($page) => $page->has('history', 1)->where('filters.type', 'laporan'));

        $this->actingAs($admin)->get(route('approvals.index', ['month' => 11, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->has('history', 1)->where('history.0.action', 'Diajukan'));

        $this->actingAs($admin)->get(route('approvals.index', ['type' => 'lain']))->assertSessionHasErrors('type');
    }

    public function test_the_super_admin_cannot_act_on_a_report_step(): void
    {
        $workflow = $this->pendingReport();
        $admin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($admin)
            ->post(route('report-workflow.verify', ['module' => ReportModule::Har->value]), ['unit_id' => $this->unit->id, 'month' => 11, 'year' => 2026])
            ->assertForbidden();

        $this->assertSame(ReportStatus::Diajukan, $workflow->fresh()->status);
    }

    public function test_other_roles_keep_their_own_inbox(): void
    {
        $harmes = $this->userWithRole(RoleName::Harmes, $this->unit);

        $this->actingAs($harmes)->get(route('approvals.index'))->assertForbidden();

        // Every operator receives the Lembar Mutasi handover (user, 2026-12-21): their own inbox, not the monitor.
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $this->actingAs($operator)->get(route('approvals.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('receives_mutasi', true));
    }
}
