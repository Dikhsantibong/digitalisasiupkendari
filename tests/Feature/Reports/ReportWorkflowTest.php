<?php

namespace Tests\Feature\Reports;

use App\Enums\EmployeePosition;
use App\Enums\ReportModule;
use App\Enums\ReportStatus;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\K3DocumentRecord;
use App\Models\LogistikDocumentRecord;
use App\Models\Machine;
use App\Models\OperasiReportDocument;
use App\Models\PdmDocumentRecord;
use App\Models\ReportWorkflow;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Reports\ReportSignatories;
use App\Services\Reports\ReportWorkflowService;
use Database\Seeders\EmployeeSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The Laporan Project workflow (user, 2026-12-16): disusun oleh the
 * Koordinator divisi (DRAFT → DIAJUKAN, signed at once) → disetujui oleh the
 * Project Leader (VERIFIKASI) → diketahui oleh the Team Leader sesuai modul
 * (DISETUJUI) → diketahui oleh the Manager UL, last (DISAHKAN → FINAL);
 * rejection at any step sends the report back for perbaikan; per-unit
 * signers and the audit trail.
 */
class ReportWorkflowTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const PERIOD = ['month' => 8, 'year' => 2026];

    private const REASON = 'Data belum lengkap, mohon diperbaiki';

    private Unit $unit;

    /** @var array<string, User> jabatan => the account linked to its employee */
    private array $signers = [];

    /** @var array<string, User> module => a maker (pembuat) with the module's write permission */
    private array $makers = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        Storage::fake('public');

        $serviceUnit = ServiceUnit::factory()->create();
        $this->unit = Unit::factory()->forServiceUnit($serviceUnit)->create(['name' => 'PLTD Poasia']);

        $this->signers[EmployeePosition::ManagerUl->value] = $this->signer(EmployeePosition::ManagerUl, RoleName::ManagerUl, $serviceUnit, 'Citra Manager');
        foreach ([
            [EmployeePosition::TeamLeaderPemeliharaan, RoleName::TeamLeaderPemeliharaan, 'Budi TL Har'],
            [EmployeePosition::TeamLeaderOperasi, RoleName::TeamLeaderOperasi, 'Rudi TL Operasi'],
            [EmployeePosition::TeamLeaderK3, RoleName::TeamLeaderK3, 'Sari TL K3'],
            [EmployeePosition::KoordinatorPemeliharaan, RoleName::KoordinatorPemeliharaan, 'Amir Koordinator Har'],
            [EmployeePosition::KoordinatorOperasi, RoleName::KoordinatorOperasi, 'Ahmad Koordinator Operasi'],
            [EmployeePosition::KoordinatorK3, RoleName::KoordinatorK3, 'Kiki Koordinator K3'],
            [EmployeePosition::KoordinatorLogistik, RoleName::KoordinatorLogistik, 'Lina Koordinator Logistik'],
            [EmployeePosition::KoordinatorPdm, RoleName::KoordinatorPdm, 'Dian Koordinator PDM'],
            [EmployeePosition::ProjectLeader, RoleName::ProjectLeaderOperasi, 'Herwin Project Leader'],
            [EmployeePosition::OfficePemeliharaan, RoleName::KoordinatorPemeliharaan, 'Olla Office Har'],
            [EmployeePosition::OfficeOperasi, RoleName::KoordinatorOperasi, 'Oki Office Operasi'],
            [EmployeePosition::OfficeK3, RoleName::KoordinatorK3, 'Opi Office K3'],
            [EmployeePosition::OfficeLogistik, RoleName::KoordinatorLogistik, 'Ola Office Logistik'],
            [EmployeePosition::PicPdm, RoleName::KoordinatorPdm, 'Pia PIC PDM'],
        ] as [$position, $role, $name]) {
            $this->signers[$position->value] = $this->signer($position, $role, $this->unit, $name);
        }

        $this->makers = [
            'har' => $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit),
            'operasi' => $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit),
            'k3' => $this->userWithRole(RoleName::KoordinatorK3, $this->unit),
            'logistik' => $this->userWithRole(RoleName::KoordinatorLogistik, $this->unit),
            'pdm' => $this->userWithRole(RoleName::KoordinatorPdm, $this->unit),
        ];
    }

    // Pengajuan

    public function test_a_saved_draft_is_submitted_with_the_approval_chain_frozen_and_the_document_locked(): void
    {
        $maker = $this->makers['har'];
        $this->actingAs($maker)
            ->get(route('har.laporan.document.edit', $this->target()))
            ->assertInertia(fn ($page) => $page
                ->where('workflow.status', 'draft')
                ->where('workflow.can.submit', true)
                ->where('workflow.can.verify', false)
                ->where('can_write', true)
                ->where('workflow.steps.0.caption', 'Disusun Oleh')
                ->where('workflow.steps.0.name', 'Amir Koordinator Har')
                ->where('workflow.steps.1.caption', 'Disetujui Oleh')
                ->where('workflow.steps.1.name', 'Herwin Project Leader')
                ->where('workflow.action_labels.verify.button', 'Setujui')
                ->where('workflow.action_labels.approve.button', 'Ketahui')
                ->where('workflow.action_labels.ratify.button', 'Ketahui'));

        // Pembuatan laporan comes first: nothing saved yet → cannot be diajukan.
        $this->actingAs($maker)->post(route('report-workflow.submit', 'har'), $this->target())->assertSessionHasErrors('workflow');

        $this->submit('har', 'Mohon diperiksa');

        $workflow = $this->workflow('har');
        $this->assertSame(ReportStatus::Diajukan, $workflow->status);
        $this->assertSame(
            [
                ['pengesahan', 0, 'Disusun Oleh', 'Koordinator Pemeliharaan'],
                ['pengesahan', 1, 'Disetujui Oleh', 'Project Leader'],
                ['pengesahan', 2, 'Mengetahui', 'Team Leader Pemeliharaan'],
                ['pengesahan', 3, 'Mengetahui', 'Manager UL'],
            ],
            $workflow->steps->map(fn ($step): array => [$step->stage, $step->sequence, $step->caption, $step->position])->all(),
        );
        // The Koordinator's "Disusun Oleh" is signed by the submission itself; the Project Leader is next.
        $composed = $workflow->steps->firstWhere('sequence', 0);
        $this->assertSame($maker->id, $composed->signed_by);
        $this->assertNotNull($composed->signed_at);
        $this->assertSame(1, $workflow->currentStep()->sequence);
        $this->actingAs($maker)->get(route('har.laporan.document.edit', $this->target()))
            ->assertInertia(fn ($page) => $page->where('workflow.status_label', 'Diajukan Koordinator — Menunggu Persetujuan Project Leader'));
        $this->assertDatabaseHas('report_workflow_logs', ['report_workflow_id' => $workflow->id, 'action' => 'ajukan', 'from_status' => 'draft', 'to_status' => 'diajukan', 'note' => 'Mohon diperiksa', 'user_id' => $maker->id]);

        // Locked while in process.
        $this->actingAs($maker)->post(route('har.laporan.document.store'), $this->target() + ['format' => 'html', 'content_html' => '<p>ubah</p>'])->assertForbidden();
        $this->actingAs($maker)->post(route('har.laporan.document.regenerate'), $this->target())->assertForbidden();
        $this->actingAs($maker)->post(route('report-workflow.submit', 'har'), $this->target())->assertForbidden();
    }

    public function test_a_report_diajukan_under_the_earlier_chain_finishes_that_way(): void
    {
        // Diajukan before 2026-12-16: 1 Koordinator memeriksa · 2 TL menyetujui · 3 Manager UL mengesahkan.
        $this->saveDocument(ReportModule::Har);
        $workflow = ReportWorkflow::query()->create(['module' => ReportModule::Har, 'unit_id' => $this->unit->id, ...self::PERIOD, 'status' => ReportStatus::Diajukan, 'submitted_by' => $this->makers['har']->id, 'submitted_at' => now()]);
        foreach ([
            [1, 'Memeriksa', EmployeePosition::KoordinatorPemeliharaan],
            [2, 'Menyetujui', EmployeePosition::TeamLeaderPemeliharaan],
            [3, 'Mengesahkan', EmployeePosition::ManagerUl],
        ] as [$sequence, $caption, $position]) {
            $workflow->steps()->create(['stage' => 'pengesahan', 'sequence' => $sequence, 'caption' => $caption, 'position' => $position->value, 'employee_id' => $this->signers[$position->value]->employee->id]);
        }

        $this->actingAs($this->signers[EmployeePosition::KoordinatorPemeliharaan->value])
            ->get(route('har.laporan.document.edit', $this->target()))
            ->assertInertia(fn ($page) => $page
                ->where('workflow.can.verify', true)
                ->where('workflow.status_label', ReportStatus::Diajukan->label())
                ->where('workflow.action_labels.verify.button', 'Verifikasi')
                ->where('workflow.action_labels.ratify.button', 'Sahkan'));
        $this->act('verify', 'har', EmployeePosition::ProjectLeader)->assertForbidden();

        $this->act('verify', 'har', EmployeePosition::KoordinatorPemeliharaan)->assertRedirect();
        $this->act('approve', 'har', EmployeePosition::TeamLeaderPemeliharaan)->assertRedirect();
        $this->act('ratify', 'har', EmployeePosition::ManagerUl)->assertRedirect();
        $this->assertSame(ReportStatus::Final, $this->workflow('har')->status);
    }

    public function test_a_role_without_the_module_write_permission_cannot_submit(): void
    {
        $this->saveDocument(ReportModule::Har);

        $this->actingAs($this->userWithRole(RoleName::Operator, $this->unit))
            ->post(route('report-workflow.submit', 'har'), $this->target())
            ->assertForbidden();
        $this->assertNull($this->workflow('har'));
    }

    public function test_submission_is_refused_while_a_chain_jabatan_has_no_active_employee(): void
    {
        // Neither a Koordinator nor the Office that would stand in for them.
        $this->deactivate(EmployeePosition::KoordinatorPemeliharaan, EmployeePosition::OfficePemeliharaan);
        $this->saveDocument(ReportModule::Har);

        $this->actingAs($this->makers['har'])->post(route('report-workflow.submit', 'har'), $this->target())
            ->assertSessionHasErrors(['workflow' => 'Pegawai aktif dengan jabatan Koordinator Pemeliharaan di PLTD Poasia belum terdaftar di Master Pegawai.']);
    }

    // Unit tanpa Koordinator bidang (PLTD Langara: hanya "Office Logistik", user 2026-12-28)

    public function test_the_office_composes_the_report_of_a_division_without_a_koordinator(): void
    {
        $this->deactivate(EmployeePosition::KoordinatorLogistik);
        $office = $this->signers[EmployeePosition::OfficeLogistik->value];
        $this->saveDocument(ReportModule::Logistik);

        $this->actingAs($office)->get(route('logistik.laporan.document.edit', $this->target()))
            ->assertInertia(fn ($page) => $page
                ->where('workflow.can.submit', true)
                ->where('workflow.steps.0.position', 'Koordinator Logistik')
                ->where('workflow.steps.0.name', 'Ola Office Logistik'));

        $this->actingAs($office)->post(route('report-workflow.submit', 'logistik'), $this->target())->assertSessionHasNoErrors();

        $composed = $this->workflow('logistik')->steps->firstWhere('sequence', 0);
        $this->assertSame('Koordinator Logistik', $composed->position);
        $this->assertSame($office->employee->id, $composed->employee_id);
        $this->assertSame($office->id, $composed->signed_by);
        $this->assertMatchesRegularExpression(
            '/Disusun Oleh.*Officer Logistik.*OLA OFFICE LOGISTIK/is',
            app(ReportWorkflowService::class)->signatureBlocks(ReportModule::Logistik, $this->unit, self::PERIOD['month'], self::PERIOD['year'])['pengesahan'],
        );
    }

    public function test_every_division_has_a_stand_in_and_a_koordinator_always_comes_first(): void
    {
        $name = fn (EmployeePosition $position): ?string => app(ReportSignatories::class)->holder($this->unit, $position)?->name;
        $standIns = [
            [EmployeePosition::KoordinatorPemeliharaan, 'Amir Koordinator Har', 'Olla Office Har'],
            [EmployeePosition::KoordinatorOperasi, 'Ahmad Koordinator Operasi', 'Oki Office Operasi'],
            [EmployeePosition::KoordinatorK3, 'Kiki Koordinator K3', 'Opi Office K3'],
            [EmployeePosition::KoordinatorLogistik, 'Lina Koordinator Logistik', 'Ola Office Logistik'],
            // No Office PDM in this unit: the PIC PDM.
            [EmployeePosition::KoordinatorPdm, 'Dian Koordinator PDM', 'Pia PIC PDM'],
        ];

        foreach ($standIns as [$position, $koordinator, $standIn]) {
            $this->assertSame($koordinator, $name($position));
            $this->deactivate($position);
            $this->assertSame($standIn, $name($position));
        }

        Employee::factory()->create(['unit_id' => $this->unit->id, 'position' => 'Office PDM', 'name' => 'Ofi Office PDM', 'is_active' => true]);
        $this->assertSame('Ofi Office PDM', $name(EmployeePosition::KoordinatorPdm));

        // Every other jabatan still needs its own holder.
        $this->deactivate(EmployeePosition::ProjectLeader, EmployeePosition::TeamLeaderK3, EmployeePosition::OfficeK3);
        foreach ([EmployeePosition::ProjectLeader, EmployeePosition::TeamLeaderK3, EmployeePosition::OfficeK3, EmployeePosition::KoordinatorK3] as $position) {
            $this->assertNull($name($position), $position->value);
        }
    }

    public function test_the_only_free_text_jabatan_with_the_koordinator_role_of_the_unit_stands_in(): void
    {
        $holder = fn (): ?Employee => app(ReportSignatories::class)->holder($this->unit, EmployeePosition::KoordinatorLogistik);
        $employee = fn (string $name, Unit $roleUnit, array $attributes = []): Employee => Employee::factory()->create([
            'unit_id' => $this->unit->id,
            'position' => 'Koordinator Logistik & Gudang',
            'name' => $name,
            'user_id' => $this->userWithRole(RoleName::KoordinatorLogistik, $roleUnit)->id,
            'is_active' => true,
            ...$attributes,
        ]);
        $this->deactivate(EmployeePosition::KoordinatorLogistik, EmployeePosition::OfficeLogistik);

        // The role of another unit, an inactive employee, or another jabatan of the chain does not count.
        $employee('Nina Unit Lain', Unit::factory()->create());
        $employee('Nana Nonaktif', $this->unit, ['is_active' => false]);
        $this->signers[EmployeePosition::KoordinatorOperasi->value]->assignRole(RoleName::KoordinatorLogistik, $this->unit);
        $this->assertNull($holder());

        $only = $employee('Nadia Logistik', $this->unit);
        $this->assertSame($only->id, $holder()?->id);

        // Two of them: nobody, never a guess.
        $employee('Nurul Logistik', $this->unit);
        $this->assertNull($holder());
    }

    // Test 1 — Koordinator menyusun laporan divisinya, Project Leader menyetujui

    public function test_each_report_is_composed_by_the_koordinator_of_its_division_and_approved_by_the_project_leader(): void
    {
        $expected = [
            'operasi' => EmployeePosition::KoordinatorOperasi,
            'har' => EmployeePosition::KoordinatorPemeliharaan,
            'k3' => EmployeePosition::KoordinatorK3,
            'logistik' => EmployeePosition::KoordinatorLogistik,
            'pdm' => EmployeePosition::KoordinatorPdm,
        ];

        foreach ($expected as $module => $koordinator) {
            $this->submit($module);
            $this->assertSame($koordinator->value, $this->workflow($module)->steps->first()->position, $module);
        }

        $koordinatorOperasi = $this->signers[EmployeePosition::KoordinatorOperasi->value];
        $projectLeader = $this->signers[EmployeePosition::ProjectLeader->value];

        // The Project Leader approves (Setujui) the Operasi report …
        $this->actingAs($projectLeader)
            ->get(route('operasi.laporan.document.edit', ['report' => 'laporan-operasi-bulanan', 'engine_id' => Machine::factory()->forUnit($this->unit)->create()->id] + $this->target()))
            ->assertInertia(fn ($page) => $page->where('workflow.can.verify', true)->where('workflow.can.reject', true));

        // … a Koordinator has nothing left to verify, in any divisi.
        foreach (['operasi', 'k3', 'logistik', 'har', 'pdm'] as $module) {
            $this->actingAs($koordinatorOperasi)->post(route('report-workflow.verify', $module), $this->target())->assertForbidden();
            $this->actingAs($koordinatorOperasi)->post(route('report-workflow.reject', $module), $this->target() + ['reason' => 'Bukan kewenangan'])->assertForbidden();
            $this->assertSame(ReportStatus::Diajukan, $this->workflow($module)->status, $module);
        }

        $this->act('verify', 'operasi', EmployeePosition::ProjectLeader, 'Data laporan telah diperiksa')->assertRedirect();

        $workflow = $this->workflow('operasi');
        $this->assertSame(ReportStatus::Verifikasi, $workflow->status);
        $this->assertSame($projectLeader->id, $workflow->verified_by);
        $this->assertSame('Data laporan telah diperiksa', $workflow->verification_note);
        $this->assertDatabaseHas('report_workflow_logs', ['report_workflow_id' => $workflow->id, 'user_id' => $projectLeader->id, 'jabatan' => 'Project Leader', 'action' => 'verifikasi', 'from_status' => 'diajukan', 'to_status' => 'verifikasi', 'note' => 'Data laporan telah diperiksa']);
    }

    public function test_a_project_leader_of_another_unit_or_an_unlinked_account_cannot_approve(): void
    {
        $otherUnit = Unit::factory()->forServiceUnit($this->unit->serviceUnit)->create();
        $otherProjectLeader = $this->signer(EmployeePosition::ProjectLeader, RoleName::ProjectLeaderOperasi, $otherUnit, 'Project Leader Unit Lain');
        $this->submit('har');

        $this->actingAs($otherProjectLeader)->post(route('report-workflow.verify', 'har'), $this->target())->assertForbidden();
        $this->act('verify', 'har', EmployeePosition::KoordinatorPemeliharaan)->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::SiteLeader, $this->unit))->post(route('report-workflow.verify', 'har'), $this->target())->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit))->post(route('report-workflow.verify', 'har'), $this->target())->assertForbidden();

        $this->assertSame(ReportStatus::Diajukan, $this->workflow('har')->status);
    }

    // Test 2 — Team Leader mengetahui hanya setelah Project Leader menyetujui

    public function test_the_team_leader_acknowledges_only_after_the_project_leader_approved(): void
    {
        $this->submit('k3');

        $this->act('approve', 'k3', EmployeePosition::TeamLeaderK3)->assertForbidden();
        $this->assertSame(ReportStatus::Diajukan, $this->workflow('k3')->status);

        $this->act('verify', 'k3', EmployeePosition::ProjectLeader)->assertRedirect();

        $this->actingAs($this->signers[EmployeePosition::TeamLeaderK3->value])
            ->get(route('k3.laporan.document.edit', $this->target()))
            ->assertInertia(fn ($page) => $page->where('workflow.can.approve', true)->where('workflow.can.verify', false)->where('workflow.can.ratify', false));

        $this->act('approve', 'k3', EmployeePosition::TeamLeaderK3, 'Sudah sesuai')->assertRedirect();

        $workflow = $this->workflow('k3');
        $this->assertSame(ReportStatus::Disetujui, $workflow->status);
        $this->assertDatabaseHas('report_workflow_logs', ['report_workflow_id' => $workflow->id, 'jabatan' => 'Team Leader K3 & Keamanan', 'action' => 'setujui', 'from_status' => 'verifikasi', 'to_status' => 'disetujui']);
        // The Project Leader cannot act twice.
        $this->act('verify', 'k3', EmployeePosition::ProjectLeader)->assertForbidden();
    }

    public function test_each_module_uses_its_correct_team_leader_for_approval(): void
    {
        $expected = [
            'har' => EmployeePosition::TeamLeaderPemeliharaan,
            'operasi' => EmployeePosition::TeamLeaderOperasi,
            'k3' => EmployeePosition::TeamLeaderK3,
            'logistik' => EmployeePosition::TeamLeaderPemeliharaan,
            'pdm' => EmployeePosition::TeamLeaderPemeliharaan,
        ];

        foreach ($expected as $module => $teamLeader) {
            $this->submit($module);
            $workflow = $this->workflow($module);
            $tlStep = $workflow->steps->where('stage', 'pengesahan')->firstWhere('sequence', 2);
            $this->assertNotNull($tlStep, "{$module}: pengesahan step 2 should exist");
            $this->assertSame($teamLeader->value, $tlStep->position, "{$module}: TL should be {$teamLeader->value}");

            // The wrong TL cannot approve.
            if ($teamLeader !== EmployeePosition::TeamLeaderPemeliharaan) {
                $this->act('verify', $module, EmployeePosition::ProjectLeader)->assertRedirect();
                $this->act('approve', $module, EmployeePosition::TeamLeaderPemeliharaan)->assertForbidden();
            }
        }
    }

    // Test 3 & 4 — Manager UL terakhir, lalu FINAL

    public function test_the_manager_ul_ratifies_last_and_the_report_becomes_final_and_locked(): void
    {
        $managerSignature = UploadedFile::fake()->image('ttd.png')->store('signatures', 'public');
        Employee::query()->where('position', EmployeePosition::ManagerUl->value)->update(['signature_path' => $managerSignature]);

        $this->submit('har');

        // Before the Project Leader: no pengesahan.
        $this->act('ratify', 'har', EmployeePosition::ManagerUl)->assertForbidden();
        $this->act('verify', 'har', EmployeePosition::ProjectLeader)->assertRedirect();

        // Before the Team Leader: still no pengesahan.
        $this->act('ratify', 'har', EmployeePosition::ManagerUl)->assertForbidden();
        $this->actingAs($this->signers[EmployeePosition::ManagerUl->value])
            ->get(route('har.laporan.document.edit', $this->target()))
            ->assertInertia(fn ($page) => $page->where('workflow.can.ratify', false)->where('workflow.can.reject', false));
        // Koordinator (disusun) and Project Leader (disetujui) are marked; TL, Manager UL and the in-report block are not yet.
        $partial = $this->documentContent();
        $this->assertSame(2, substr_count($partial, 'data:image/png;base64,'));
        $this->assertSame(2, substr_count($partial, '/verifikasi-ttd/'));
        [$beforeLaporan, $laporanBlock] = explode('id="ttd-laporan"', $partial, 2);
        $this->assertStringNotContainsString('data:image/png;base64,', $laporanBlock);
        $this->assertNotEmpty($beforeLaporan);

        $this->act('approve', 'har', EmployeePosition::TeamLeaderPemeliharaan)->assertRedirect();

        $this->actingAs($this->signers[EmployeePosition::ManagerUl->value])
            ->get(route('har.laporan.document.edit', $this->target()))
            ->assertInertia(fn ($page) => $page->where('workflow.can.ratify', true)->where('workflow.can.reject', true));
        $this->act('ratify', 'har', EmployeePosition::ManagerUl, 'Disahkan')->assertRedirect();

        $workflow = $this->workflow('har');
        $this->assertSame(ReportStatus::Final, $workflow->status);
        $this->assertNotNull($workflow->finalized_at);
        $this->assertSame(
            [['ajukan', 'draft', 'diajukan'], ['verifikasi', 'diajukan', 'verifikasi'], ['setujui', 'verifikasi', 'disetujui'], ['sahkan', 'disetujui', 'disahkan'], ['final', 'disahkan', 'final']],
            $workflow->logs->map(fn ($log): array => [$log->action, $log->from_status, $log->to_status])->all(),
        );
        $this->assertSame(['Project Leader', 'Team Leader Pemeliharaan', 'Manager UL'], $workflow->logs->slice(1, 3)->pluck('jabatan')->values()->all());

        // Signatures print on every slot once FINAL (the 4 pengesahan steps and the in-report Project Leader + Koordinator).
        $content = $this->documentContent();
        $this->assertSame(6, substr_count($content, 'data:image/png;base64,'));
        $this->assertSame(6, substr_count($content, '/verifikasi-ttd/'));
        $this->assertStringNotContainsString('Ditandatangani secara elektronik', $content);

        // FINAL cannot be edited, regenerated, re-submitted or rejected.
        $maker = $this->makers['har'];
        $this->actingAs($maker)->post(route('har.laporan.document.store'), $this->target() + ['format' => 'html', 'content_html' => '<p>x</p>'])->assertForbidden();
        $this->actingAs($maker)->post(route('har.laporan.document.regenerate'), $this->target())->assertForbidden();
        $this->actingAs($maker)->post(route('report-workflow.submit', 'har'), $this->target())->assertForbidden();
        $this->act('reject', 'har', EmployeePosition::ManagerUl)->assertForbidden();
        $this->actingAs($maker)->get(route('har.laporan.document.edit', $this->target()))
            ->assertInertia(fn ($page) => $page->where('can_write', false)->where('workflow.status', 'final'));
    }

    // Notifikasi alur persetujuan

    public function test_the_manager_ul_home_lists_what_waits_for_them_and_they_sahkan_or_tolak_from_it(): void
    {
        $manager = $this->signers[EmployeePosition::ManagerUl->value];
        $this->submit('har');
        $this->submit('k3');
        $this->act('verify', 'har', EmployeePosition::ProjectLeader)->assertRedirect();

        // Only approved by the Project Leader: not the Manager's turn yet.
        $this->actingAs($manager)->get(route('portal.index', self::PERIOD))->assertOk()
            ->assertInertia(fn ($page) => $page->component('portal/manager')->has('queue', 0)->where('counts.waiting', 0));

        $this->act('approve', 'har', EmployeePosition::TeamLeaderPemeliharaan)->assertRedirect();
        $this->act('verify', 'k3', EmployeePosition::ProjectLeader)->assertRedirect();
        $this->act('approve', 'k3', EmployeePosition::TeamLeaderK3)->assertRedirect();

        $this->actingAs($manager)->get(route('portal.index', self::PERIOD))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('portal/manager')
                ->where('counts.waiting', 2)
                ->has('queue', 2)
                ->where('queue.0.action', 'ratify')
                ->where('queue.0.unit_id', $this->unit->id)
                ->where('queue.0.action_button', 'Ketahui')
                ->where('queue.0.steps', fn ($steps): bool => collect($steps)->pluck('name')->all() === ['Amir Koordinator Har', 'Herwin Project Leader', 'Budi TL Har', 'Citra Manager']
                    && collect($steps)->last()['current'] === true && collect($steps)->first()['signed_at'] !== null)
                ->where('queue.0.document_url', fn (string $url): bool => str_contains($url, '/har/laporan/dokumen'))
                ->has('status.matrix', 1));

        // Sahkan one and tolak the other with the same routes the page posts to.
        $this->act('ratify', 'har', EmployeePosition::ManagerUl)->assertRedirect();
        $this->act('reject', 'k3', EmployeePosition::ManagerUl)->assertRedirect();

        $this->assertSame(ReportStatus::Final, $this->workflow('har')->status);
        $this->actingAs($manager)->get(route('portal.index', self::PERIOD))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('queue', 0)
                ->where('history.0.final', true)
                ->where('history', fn ($rows): bool => collect($rows)->pluck('title')->contains(ReportModule::Har->label()))
                ->where('counts.final', 1)
                ->where('counts.rejected', 1));
    }

    public function test_the_manager_ul_monthly_signature_count_is_not_capped_by_the_history_list(): void
    {
        $manager = $this->signers[EmployeePosition::ManagerUl->value];
        $employee = $manager->employee;

        // 14 signed steps this period (the history list shows only the latest 12).
        foreach (range(1, 14) as $i) {
            $workflow = ReportWorkflow::query()->create(['module' => ReportModule::Har, 'unit_id' => $this->unit->id, 'month' => $i <= 12 ? $i : 1, 'year' => 2000 + $i, 'status' => ReportStatus::Final]);
            $workflow->steps()->create(['stage' => 'pengesahan', 'sequence' => 3, 'caption' => 'Mengesahkan', 'position' => EmployeePosition::ManagerUl->value, 'employee_id' => $employee->id, 'signed_at' => Carbon::create(2026, 8, 10 + $i)]);
        }

        $this->actingAs($manager)->get(route('portal.index', self::PERIOD))->assertOk()
            ->assertInertia(fn ($page) => $page->where('counts.signed_this_month', 14)->has('history', 12));
    }

    public function test_the_project_leader_and_team_leader_find_their_turn_on_the_dashboard_and_the_persetujuan_page(): void
    {
        $koordinator = $this->signers[EmployeePosition::KoordinatorPemeliharaan->value];
        $tl = $this->signers[EmployeePosition::TeamLeaderPemeliharaan->value];
        $projectLeader = $this->signers[EmployeePosition::ProjectLeader->value];
        $this->submit('har');

        // The Project Leader's turn first ("Setujui"); the Koordinator composed it and has nothing to act on, the TL waits.
        $this->actingAs($projectLeader)->get(route('dashboard'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('auth.approvals', 1)->where('approvals.queue.0.action', 'verify')->where('approvals.queue.0.action_button', 'Setujui'));
        $this->actingAs($koordinator)->get(route('approvals.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->has('queue', 0));
        $this->actingAs($tl)->get(route('dashboard'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('auth.approvals', 0)->has('approvals.queue', 0));

        $this->act('verify', 'har', EmployeePosition::ProjectLeader)->assertRedirect();

        // Now the TL (who also inputs) sees it to ketahui, on the dashboard and on Persetujuan.
        $this->actingAs($tl)->get(route('dashboard'))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('dashboard')
                ->where('auth.approvals', 1)
                ->where('approvals.queue.0.action', 'approve')
                ->where('approvals.queue.0.action_button', 'Ketahui')
                ->where('approvals.queue.0.title', ReportModule::Har->label())
                // The modules' charts are untouched (still deferred).
                ->missing('har'));
        $this->actingAs($tl)->get(route('approvals.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('laporan/persetujuan')->has('queue', 1)->where('queue.0.action', 'approve'));
        $this->act('approve', 'har', EmployeePosition::TeamLeaderPemeliharaan)->assertRedirect();
        $this->actingAs($tl)->get(route('approvals.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->has('queue', 0)->where('history.0.caption', 'Mengetahui'));

        // The Project Leader's own step is in their history; no separate "Mengetahui" in-report signer any more.
        $this->actingAs($projectLeader)->get(route('approvals.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->has('queue', 0)->where('history.0.caption', 'Disetujui Oleh')->has('acknowledgements', 0));
    }

    public function test_the_project_leader_approves_and_the_tl_pemeliharaan_acknowledges_logistik_and_pdm_from_their_inbox(): void
    {
        $tl = $this->signers[EmployeePosition::TeamLeaderPemeliharaan->value];
        $projectLeader = $this->signers[EmployeePosition::ProjectLeader->value];

        foreach (['logistik' => EmployeePosition::KoordinatorLogistik, 'pdm' => EmployeePosition::KoordinatorPdm] as $module => $koordinatorPosition) {
            $this->submit($module);
            $this->assertSame($koordinatorPosition->value, $this->workflow($module)->steps->firstWhere('sequence', 0)->position);

            // Project Leader: Setujui on the dashboard & Persetujuan; the menu shows the count.
            $this->actingAs($projectLeader)->get(route('dashboard'))->assertOk()
                ->assertInertia(fn ($page) => $page->where('auth.approvals', 1)->where('approvals.queue.0.action', 'verify')->where('approvals.queue.0.module', $module));
            $this->actingAs($projectLeader)->get(route('approvals.index'))->assertOk()
                ->assertInertia(fn ($page) => $page->where('queue.0.title', ReportModule::from($module)->label()));
            $this->act('verify', $module, EmployeePosition::ProjectLeader)->assertRedirect();

            // Then the TL Pemeliharaan acknowledges it (not a TL Logistik / TL PdM).
            $this->actingAs($tl)->get(route('approvals.index'))->assertOk()
                ->assertInertia(fn ($page) => $page->where('queue', fn ($items): bool => collect($items)->contains(fn ($item): bool => $item['module'] === $module && $item['action'] === 'approve')));
            $this->act('approve', $module, EmployeePosition::TeamLeaderPemeliharaan)->assertRedirect();
            $this->assertSame(ReportStatus::Disetujui, $this->workflow($module)->status);
        }

        $this->assertNull(RoleName::tryFrom('tl_logistik'));
        $this->assertNull(RoleName::tryFrom('tl_pdm'));
    }

    public function test_each_step_notifies_the_signer_whose_turn_it_is_and_the_maker(): void
    {
        $this->withoutDefer();
        $maker = $this->makers['har'];
        $koordinator = $this->signers[EmployeePosition::KoordinatorPemeliharaan->value];
        $projectLeader = $this->signers[EmployeePosition::ProjectLeader->value];
        $teamLeader = $this->signers[EmployeePosition::TeamLeaderPemeliharaan->value];
        $manager = $this->signers[EmployeePosition::ManagerUl->value];
        $titles = fn (User $user): array => $user->notifications()->get()->sortBy('created_at')->map(fn ($n): string => $n->data['title'])->values()->all();

        $this->submit('har');
        $this->assertSame(['Laporan menunggu persetujuan Anda'], $titles($projectLeader));
        $this->assertSame([], $titles($koordinator), 'The Koordinator composed it: nothing to act on.');
        $this->assertSame([], $titles($teamLeader), 'Not the Team Leader\'s turn yet.');
        $this->assertStringStartsWith('/har/laporan/dokumen?', $projectLeader->notifications()->first()->data['url']);
        $this->assertSame('laporan', $projectLeader->notifications()->first()->data['category']);

        $this->act('verify', 'har', EmployeePosition::ProjectLeader);
        $this->assertSame(['Laporan menunggu Anda ketahui'], $titles($teamLeader));
        $this->assertSame(['Laporan Anda sudah disetujui Project Leader'], $titles($maker));

        $this->act('approve', 'har', EmployeePosition::TeamLeaderPemeliharaan);
        $this->assertSame(['Laporan menunggu Anda ketahui'], $titles($manager));

        $this->act('reject', 'har', EmployeePosition::ManagerUl);
        $this->assertContains('Laporan Anda ditolak', $titles($maker));
        $this->assertStringContainsString(self::REASON, $maker->notifications()->get()->firstWhere('data.title', 'Laporan Anda ditolak')->data['body']);
    }

    public function test_a_signer_who_switched_laporan_notifications_off_gets_none(): void
    {
        $this->withoutDefer();
        $projectLeader = $this->signers[EmployeePosition::ProjectLeader->value];
        $projectLeader->forceFill(['notification_settings' => ['disabled' => ['laporan']]])->save();

        $this->submit('har');

        $this->assertSame(0, $projectLeader->notifications()->count());
    }

    // Test 5 — Penolakan di tiap tahap

    public function test_the_project_leader_rejects_and_the_maker_fixes_and_resubmits(): void
    {
        $this->submit('logistik');

        $this->actingAs($this->signers[EmployeePosition::ProjectLeader->value])
            ->post(route('report-workflow.reject', 'logistik'), $this->target() + ['reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->act('reject', 'logistik', EmployeePosition::ProjectLeader)->assertSessionHasNoErrors();

        $this->assertRejectedAndResubmittable('logistik', 'Project Leader', 'diajukan');
    }

    public function test_the_team_leader_rejects_and_the_maker_fixes_and_resubmits(): void
    {
        $this->submit('har');
        $this->act('verify', 'har', EmployeePosition::ProjectLeader);
        $this->act('reject', 'har', EmployeePosition::TeamLeaderPemeliharaan)->assertSessionHasNoErrors();

        $this->assertRejectedAndResubmittable('har', 'Team Leader Pemeliharaan', 'verifikasi');
    }

    public function test_the_manager_ul_rejects_and_the_maker_fixes_and_resubmits(): void
    {
        $this->submit('pdm');
        $this->act('verify', 'pdm', EmployeePosition::ProjectLeader);
        $this->act('approve', 'pdm', EmployeePosition::TeamLeaderPemeliharaan);
        $this->act('reject', 'pdm', EmployeePosition::ManagerUl)->assertSessionHasNoErrors();

        $this->assertRejectedAndResubmittable('pdm', 'Manager UL', 'disetujui');
    }

    public function test_only_the_signer_whose_turn_it_is_may_reject(): void
    {
        $this->submit('har');

        $this->act('reject', 'har', EmployeePosition::KoordinatorPemeliharaan)->assertForbidden();
        $this->act('reject', 'har', EmployeePosition::TeamLeaderPemeliharaan)->assertForbidden();
        $this->act('reject', 'har', EmployeePosition::ManagerUl)->assertForbidden();
        $this->assertSame(ReportStatus::Diajukan, $this->workflow('har')->status);
    }

    // PdM: rantai yang sama; tanda tangan di dalam laporan = Project Leader + Koordinator PDM (tanpa PIC / staf)

    public function test_the_pdm_report_follows_the_same_chain_and_signs_inside_with_the_project_leader_and_koordinator_pdm(): void
    {
        $this->submit('pdm');

        $workflow = $this->workflow('pdm');
        $this->assertSame(['Koordinator PDM', 'Project Leader', 'Team Leader Pemeliharaan', 'Manager UL'], $workflow->steps->where('stage', 'pengesahan')->pluck('position')->values()->all());
        $this->assertCount(0, $workflow->steps->where('stage', 'tanda_tangan'));

        $this->actingAs($this->makers['pdm'])
            ->get(route('pdm.laporan.document.edit', $this->target()))
            ->assertInertia(fn ($page) => $page->loadDeferredProps('document', fn ($page) => $page->where('content', fn (string $content): bool => str_contains($content, 'HERWIN PROJECT LEADER') && str_contains($content, 'DIAN KOORDINATOR PDM') && ! str_contains($content, 'PIA PIC PDM'))));
    }

    public function test_the_in_report_block_is_the_project_leader_left_and_the_koordinator_right_without_office(): void
    {
        foreach ([ReportModule::Operasi, ReportModule::Har, ReportModule::K3, ReportModule::Logistik, ReportModule::Pdm] as $module) {
            $html = app(ReportWorkflowService::class)->signatureBlocks($module, $this->unit, self::PERIOD['month'], self::PERIOD['year'])['laporan'];

            $this->assertMatchesRegularExpression('/Disetujui Oleh.*Project Leader.*HERWIN PROJECT LEADER.*Disusun Oleh.*'.preg_quote(e(EmployeePosition::signerText(EmployeePosition::koordinatorFor($module->division())->value)), '/').'/is', $html, $module->value);
            $this->assertStringNotContainsStringIgnoringCase('Office ', $html, $module->value);
            $this->assertStringNotContainsString('PIC PDM', $html, $module->value);
        }
    }

    // Halaman pengesahan: atas kiri Disetujui Oleh Project Leader · atas kanan Disusun Oleh Koordinator ·
    // bawah kiri Mengetahui Manager UL · bawah kanan Mengetahui Team Leader

    public function test_the_lembar_pengesahan_prints_the_chain_in_workflow_order(): void
    {
        $this->saveDocument(ReportModule::Har);

        $content = $this->documentContent();
        $this->assertSame(1, preg_match('/<table\b[^>]*id="ttd-pengesahan".*?<\/table>/s', $content, $match));
        $this->assertMatchesRegularExpression('/<tr>.*Disetujui Oleh.*Project Leader.*HERWIN PROJECT LEADER.*Disusun Oleh.*Officer Pemeliharaan.*AMIR KOORDINATOR HAR.*<\/tr>\s*<tr>.*Mengetahui.*Manager UL.*CITRA MANAGER.*Mengetahui.*Team Leader Pemeliharaan.*BUDI TL HAR/s', $match[0]);
        $this->assertStringNotContainsString('colspan', $match[0]);
        $this->assertStringNotContainsString('MEMERIKSA', $match[0]);
        $this->assertStringNotContainsString('MENGESAHKAN', $match[0]);
    }

    public function test_all_five_divisions_render_the_two_by_two_lembar_pengesahan_layout(): void
    {
        $workflows = app(ReportWorkflowService::class);
        $expectations = [
            [ReportModule::Operasi, 'Team Leader Operasi', 'RUDI TL OPERASI', 'Officer Operasi', 'AHMAD KOORDINATOR OPERASI'],
            [ReportModule::Har, 'Team Leader Pemeliharaan', 'BUDI TL HAR', 'Officer Pemeliharaan', 'AMIR KOORDINATOR HAR'],
            [ReportModule::K3, 'Team Leader K3 & Keamanan', 'SARI TL K3', 'Officer K3', 'KIKI KOORDINATOR K3'],
            [ReportModule::Logistik, 'Team Leader Pemeliharaan', 'BUDI TL HAR', 'Officer Logistik', 'LINA KOORDINATOR LOGISTIK'],
            [ReportModule::Pdm, 'Team Leader Pemeliharaan', 'BUDI TL HAR', 'Officer PDM', 'DIAN KOORDINATOR PDM'],
        ];

        foreach ($expectations as [$module, $tlPosition, $tlName, $koordinatorPosition, $koordinatorName]) {
            $html = $workflows->signatureBlocks($module, $this->unit, self::PERIOD['month'], self::PERIOD['year'])['pengesahan'];

            $this->assertMatchesRegularExpression(
                '/width:50%.*DISETUJUI OLEH.*Project Leader.*HERWIN PROJECT LEADER.*width:50%.*DISUSUN OLEH.*'.preg_quote(e($koordinatorPosition), '/').'.*'.preg_quote(e($koordinatorName), '/').'.*<\/tr>\s*<tr>.*width:50%.*MENGETAHUI.*Manager UL.*CITRA MANAGER.*width:50%.*MENGETAHUI.*'.preg_quote(e($tlPosition), '/').'.*'.preg_quote(e($tlName), '/').'/is',
                $html,
                "Lembar Pengesahan mismatch for {$module->value}",
            );
        }
    }

    public function test_the_koordinator_signs_as_officer_while_the_jabatan_and_the_steps_stay_koordinator(): void
    {
        $workflows = app(ReportWorkflowService::class);
        foreach (['pengesahan', 'laporan'] as $block) {
            $html = $workflows->signatureBlocks(ReportModule::K3, $this->unit, self::PERIOD['month'], self::PERIOD['year'])[$block];
            $this->assertStringContainsString('Officer K3', $html, $block);
            $this->assertStringNotContainsString('Koordinator K3</div>', $html, $block);
        }

        // Also after it is diajukan: only the printed text differs from the frozen step.
        $this->submit('har');
        $this->assertSame('Koordinator Pemeliharaan', $this->workflow('har')->steps->firstWhere('sequence', 0)->position);
        $this->assertStringContainsString('Officer Pemeliharaan', $workflows->signatureBlocks(ReportModule::Har, $this->unit, self::PERIOD['month'], self::PERIOD['year'])['pengesahan']);
        $this->assertSame('Koordinator Pemeliharaan', $this->signers[EmployeePosition::KoordinatorPemeliharaan->value]->employee?->position);

        // Only the five Koordinator of a divisi: other texts are printed as they are.
        $this->assertSame('Koordinator Project', EmployeePosition::signerText('Koordinator Project'));
        $this->assertSame('TL Operasi B', EmployeePosition::signerText('Team Leader Ophar'));
        $this->assertNull(EmployeePosition::signerText(null));
    }

    public function test_two_signer_pengusahaan_lembar_pengesahan_places_manager_ul_left_and_team_leader_right(): void
    {
        $workflows = app(ReportWorkflowService::class);
        $expectations = [
            [ReportModule::OperasiPengusahaan, 'Team Leader Operasi', 'RUDI TL OPERASI'],
            [ReportModule::HarPengusahaan, 'Team Leader Pemeliharaan', 'BUDI TL HAR'],
            [ReportModule::K3Pengusahaan, 'Team Leader K3 & Keamanan', 'SARI TL K3'],
        ];

        foreach ($expectations as [$module, $tlPosition, $tlName]) {
            $html = $workflows->signatureBlocks($module, $this->unit, self::PERIOD['month'], self::PERIOD['year'])['pengesahan'];

            $this->assertMatchesRegularExpression(
                '/MENGESAHKAN.*Manager UL.*CITRA MANAGER.*MENYETUJUI.*'.preg_quote(e($tlPosition), '/').'.*'.preg_quote(e($tlName), '/').'/is',
                $html,
                "Pengusahaan Lembar Pengesahan mismatch for {$module->value}",
            );
        }
    }

    public function test_the_approvers_review_the_laporan_project_on_the_pdf_only_and_the_koordinator_keeps_editing(): void
    {
        $reviewOnly = function (User $user): bool {
            $flag = null;
            $this->actingAs($user)
                ->get(route('har.laporan.document.edit', $this->target()))
                ->assertOk()
                ->assertInertia(function ($page) use (&$flag): void {
                    $flag = $page->toArray()['props']['workflow']['review_only'];
                });

            return $flag;
        };

        // Draft: the Koordinator who composes it (and a maker without a jabatan) edit; the Project Leader only reviews.
        $this->assertFalse($reviewOnly($this->signers[EmployeePosition::KoordinatorPemeliharaan->value]));
        $this->assertFalse($reviewOnly($this->makers['har']));
        $this->assertTrue($reviewOnly($this->signers[EmployeePosition::ProjectLeader->value]));

        $this->submit('har');

        // Disetujui Oleh (Project Leader) and Mengetahui (Team Leader, Manager UL): PDF preview only.
        foreach ([EmployeePosition::ProjectLeader, EmployeePosition::TeamLeaderPemeliharaan, EmployeePosition::ManagerUl] as $position) {
            $this->assertTrue($reviewOnly($this->signers[$position->value]), $position->value);
        }
        $this->assertFalse($reviewOnly($this->signers[EmployeePosition::KoordinatorPemeliharaan->value]));
    }

    public function test_a_signer_without_the_module_permission_may_open_the_report_they_sign(): void
    {
        // TL Pemeliharaan approves (menyetujui) the PdM report without holding pdm.laporan.view.
        $teamLeader = $this->signers[EmployeePosition::TeamLeaderPemeliharaan->value];

        $this->actingAs($teamLeader)->get(route('pdm.laporan.document.edit', $this->target()))->assertForbidden();

        $this->submit('pdm');

        $this->actingAs($teamLeader)->get(route('pdm.laporan.document.edit', $this->target()))->assertOk();
    }

    // Satu pemegang jabatan per unit

    public function test_a_unit_has_at_most_one_active_project_leader(): void
    {
        $this->expectException(QueryException::class);

        Employee::factory()->create(['unit_id' => $this->unit->id, 'position' => 'Project Leader', 'is_active' => true]);
    }

    public function test_a_unit_has_at_most_one_office_per_division(): void
    {
        $this->expectException(QueryException::class);

        Employee::factory()->create(['unit_id' => $this->unit->id, 'position' => 'Office Pemeliharaan', 'is_active' => true]);
    }

    public function test_an_inactive_or_other_unit_holder_is_allowed(): void
    {
        Employee::factory()->create(['unit_id' => $this->unit->id, 'position' => 'Office Pemeliharaan', 'is_active' => false]);
        Employee::factory()->create(['unit_id' => Unit::factory()->create()->id, 'position' => 'Office Pemeliharaan', 'is_active' => true]);

        $this->assertSame(3, Employee::query()->where('position', 'Office Pemeliharaan')->count());
    }

    public function test_master_pegawai_rejects_a_second_holder_with_a_clear_message(): void
    {
        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))
            ->post(route('admin.employees.store'), ['name' => 'Koordinator Kedua', 'unit_id' => $this->unit->id, 'position' => 'Koordinator Operasi', 'is_active' => true])
            ->assertSessionHasErrors(['position' => 'Jabatan Koordinator Operasi di unit ini sudah dipegang pegawai aktif Ahmad Koordinator Operasi. Nonaktifkan pegawai tersebut terlebih dahulu.']);
    }

    public function test_the_employee_seeder_adds_every_signer_jabatan_once_per_unit_idempotently(): void
    {
        $units = Unit::factory()->count(2)->create();

        $this->seed(EmployeeSeeder::class);
        $this->seed(EmployeeSeeder::class);

        foreach ($units as $unit) {
            foreach (['Koordinator Pemeliharaan', 'Koordinator Operasi', 'Koordinator K3', 'Koordinator PDM', 'Koordinator Logistik', 'Project Leader', 'Office Pemeliharaan', 'Office Operasi', 'Office K3', 'Office PDM', 'Office Logistik', 'PIC PDM'] as $position) {
                $this->assertSame(1, Employee::query()->where('unit_id', $unit->id)->where('position', $position)->where('is_active', true)->count(), "{$unit->code} {$position}");
            }
        }
        $this->assertSame(1, Employee::query()->where('unit_id', $this->unit->id)->where('position', 'Koordinator Operasi')->count());
        $this->assertSame(Employee::query()->count(), Employee::query()->distinct()->count('nip'));
    }

    private function deactivate(EmployeePosition ...$positions): void
    {
        Employee::query()->where('unit_id', $this->unit->id)
            ->whereIn('position', array_column($positions, 'value'))
            ->update(['is_active' => false, 'singleton_key' => null]);
    }

    private function assertRejectedAndResubmittable(string $module, string $jabatan, string $rejectedFrom): void
    {
        $workflow = $this->workflow($module);
        $this->assertSame(ReportStatus::Ditolak, $workflow->status);
        $this->assertSame(self::REASON, $workflow->rejection_reason);
        $this->assertTrue($workflow->steps->every(fn ($step): bool => $step->signed_at === null));
        $this->assertDatabaseHas('report_workflow_logs', ['report_workflow_id' => $workflow->id, 'jabatan' => $jabatan, 'action' => 'tolak', 'from_status' => $rejectedFrom, 'to_status' => 'ditolak', 'note' => self::REASON]);

        // Perbaikan: editable again, then diajukan kembali from the start of the chain.
        $this->assertTrue(app(ReportWorkflowService::class)->isEditable(ReportModule::from($module), $this->unit->id, self::PERIOD['month'], self::PERIOD['year']));
        $this->actingAs($this->makers[$module])->post(route('report-workflow.submit', $module), $this->target())->assertSessionHasNoErrors();

        $workflow = $this->workflow($module);
        $this->assertSame(ReportStatus::Diajukan, $workflow->status);
        $this->assertSame('ajukan_kembali', $workflow->logs->last()->action);
    }

    private function signer(EmployeePosition $position, RoleName $role, ServiceUnit|Unit $scope, string $name): User
    {
        $user = $this->userWithRole($role, $scope);
        Employee::factory()->create([
            'unit_id' => $scope instanceof Unit ? $scope->id : null,
            'service_unit_id' => $scope instanceof ServiceUnit ? $scope->id : null,
            'name' => $name,
            'position' => $position->value,
            'user_id' => $user->id,
            'is_active' => true,
        ]);

        return $user->fresh();
    }

    /**
     * @return array{unit_id: int, month: int, year: int}
     */
    private function target(): array
    {
        return ['unit_id' => $this->unit->id, ...self::PERIOD];
    }

    private function saveDocument(ReportModule $module): void
    {
        $attributes = ['unit_id' => $this->unit->id, ...self::PERIOD, 'format' => 'html', 'content_html' => '<p>Laporan</p>'];

        match ($module) {
            ReportModule::Har => $this->actingAs($this->makers['har'])->post(route('har.laporan.document.store'), $this->target() + [
                'format' => 'html',
                'content_html' => '<p>Laporan HAR</p><table id="ttd-pengesahan"><tr><td></td></tr></table><table id="ttd-laporan"><tr><td></td></tr></table>',
            ])->assertRedirect(),
            ReportModule::Operasi => OperasiReportDocument::query()->create($attributes + ['report_code' => 'laporan-operasi-bulanan', 'content_version' => 7]),
            ReportModule::K3 => K3DocumentRecord::query()->create($attributes + ['type' => 'bulanan', 'content_version' => 14]),
            ReportModule::Logistik => LogistikDocumentRecord::query()->create($attributes + ['type' => 'bulanan', 'content_version' => 2]),
            ReportModule::Pdm => PdmDocumentRecord::query()->create(['content_html' => '<p>PdM</p><table id="ttd-laporan"><tr><td></td></tr></table>'] + $attributes + ['type' => 'bulanan', 'content_version' => 2]),
        };
    }

    private function submit(string $module, ?string $note = null): void
    {
        $this->saveDocument(ReportModule::from($module));
        $this->actingAs($this->makers[$module])->post(route('report-workflow.submit', $module), $this->target() + ['note' => $note])->assertSessionHasNoErrors();
    }

    /**
     * Verifikasi / Setujui / Sahkan / Tolak by the account linked to the given jabatan.
     */
    private function act(string $action, string $module, EmployeePosition $position, ?string $note = null): TestResponse
    {
        $payload = $action === 'reject' ? ['reason' => $note ?? self::REASON] : ['note' => $note];

        return $this->actingAs($this->signers[$position->value])->post(route('report-workflow.'.$action, $module), $this->target() + $payload);
    }

    private function workflow(string $module): ?ReportWorkflow
    {
        return ReportWorkflow::query()->where('module', $module)->where('unit_id', $this->unit->id)->with(['steps.employee', 'logs'])->first();
    }

    /**
     * The HAR document body as the editor shows it (with refreshed signature blocks).
     */
    private function documentContent(): string
    {
        $content = '';
        $this->actingAs($this->makers['har'])
            ->get(route('har.laporan.document.edit', $this->target()))
            ->assertInertia(function ($page) use (&$content): void {
                $page->loadDeferredProps('document', function ($page) use (&$content): void {
                    $content = $page->toArray()['props']['content'];
                });
            });

        return $content;
    }
}
