<?php

namespace Tests\Feature\Reports;

use App\Enums\AttendanceRequestStatus;
use App\Enums\ReportModule;
use App\Enums\ReportStatus;
use App\Enums\RoleName;
use App\Models\AttendanceRequest;
use App\Models\Employee;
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
