<?php

namespace Tests\Feature\Reports;

use App\Enums\EmployeePosition;
use App\Enums\PermissionName;
use App\Enums\ReportModule;
use App\Enums\ReportStatus;
use App\Enums\RoleName;
use App\Enums\UnitTlStructure;
use App\Models\Employee;
use App\Models\K3DocumentRecord;
use App\Models\OperasiReportDocument;
use App\Models\ReportWorkflow;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Reports\ApprovalInbox;
use App\Services\Reports\ReportSignatories;
use App\Services\Reports\ReportWorkflowService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * TL Ophar (user, 2026-11-18): in every unit except PLTD Poasia, Wua-Wua,
 * Bau-Bau and Kolaka the TL Operasi and TL Pemeliharaan are one TL Ophar, who
 * approves both divisi; a containerized unit has no TL: the TL Operasi of its
 * UL takes the TL step (user, 2026-12-23), or its Project Leader in a UL
 * without one. The four separate units keep their two TL.
 */
class TlOpharStructureTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const PERIOD = ['month' => 8, 'year' => 2026];

    private ServiceUnit $serviceUnit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->serviceUnit = ServiceUnit::factory()->create();
        $this->signer(EmployeePosition::ManagerUl, RoleName::ManagerUl, $this->serviceUnit, 'Citra Manager');
    }

    public function test_the_tl_ophar_approves_both_the_operasi_and_the_pemeliharaan_reports(): void
    {
        $unit = $this->unit('PLTD Raha', UnitTlStructure::Ophar);
        $ophar = $this->signer(EmployeePosition::TeamLeaderOphar, RoleName::TeamLeaderOphar, $unit, 'Rudi TL Ophar');
        $this->signer(EmployeePosition::KoordinatorPemeliharaan, RoleName::KoordinatorPemeliharaan, $unit, 'Amir Koordinator Har');
        $this->signer(EmployeePosition::KoordinatorOperasi, RoleName::KoordinatorOperasi, $unit, 'Ahmad Koordinator Operasi');
        $projectLeader = $this->signer(EmployeePosition::ProjectLeader, RoleName::ProjectLeaderOperasi, $unit, 'Herwin PL');
        $this->signer(EmployeePosition::OfficePemeliharaan, RoleName::KoordinatorPemeliharaan, $unit, 'Olla Office Har');
        $this->signer(EmployeePosition::OfficeOperasi, RoleName::KoordinatorOperasi, $unit, 'Oki Office Operasi');
        $target = ['unit_id' => $unit->id, ...self::PERIOD];

        // Pemeliharaan: the TL step is the TL Ophar (named so in the chain).
        $harMaker = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);
        $this->actingAs($harMaker)->post(route('har.laporan.document.store'), $target + [
            'format' => 'html',
            'content_html' => '<p>Laporan HAR</p><table id="ttd-pengesahan"><tr><td></td></tr></table><table id="ttd-laporan"><tr><td></td></tr></table>',
        ])->assertRedirect();
        $this->actingAs($harMaker)->post(route('report-workflow.submit', 'har'), $target)->assertSessionHasNoErrors();

        $har = $this->workflow('har', $unit);
        $step = $har->steps->firstWhere('sequence', 2);
        $this->assertSame('Team Leader Ophar', $step->position);
        $this->assertSame('Rudi TL Ophar', $step->employee->name);

        $this->actingAs($projectLeader)->post(route('report-workflow.verify', 'har'), $target)->assertSessionHasNoErrors();
        $this->actingAs($ophar)->post(route('report-workflow.approve', 'har'), $target)->assertSessionHasNoErrors();
        $this->assertSame(ReportStatus::Disetujui, $this->workflow('har', $unit)->status);

        // Operasi: the same TL Ophar approves.
        OperasiReportDocument::query()->create($target + ['format' => 'html', 'content_html' => '<p>Laporan</p>', 'report_code' => 'laporan-operasi-bulanan', 'content_version' => 7]);
        $operasiMaker = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);
        $this->actingAs($operasiMaker)->post(route('report-workflow.submit', 'operasi'), $target)->assertSessionHasNoErrors();
        $this->assertSame('Team Leader Ophar', $this->workflow('operasi', $unit)->steps->firstWhere('sequence', 2)->position);
        $this->actingAs($projectLeader)->post(route('report-workflow.verify', 'operasi'), $target)->assertSessionHasNoErrors();
        $this->actingAs($ophar)->post(route('report-workflow.approve', 'operasi'), $target)->assertSessionHasNoErrors();
        $this->assertSame(ReportStatus::Disetujui, $this->workflow('operasi', $unit)->status);
    }

    public function test_the_tl_operasi_of_the_ul_takes_the_tl_step_of_a_containerized_unit(): void
    {
        $induk = $this->unit('PLTD Poasia', UnitTlStructure::Terpisah);
        $tlOperasi = $this->signer(EmployeePosition::TeamLeaderOperasi, RoleName::TeamLeaderOperasi, $induk, 'Rudi TL Operasi');
        $tlHar = $this->signer(EmployeePosition::TeamLeaderPemeliharaan, RoleName::TeamLeaderPemeliharaan, $induk, 'Budi TL Har');
        $unit = $this->unit('PLTD Poasia Containerized', UnitTlStructure::Containerized);
        $projectLeader = $this->signer(EmployeePosition::ProjectLeader, RoleName::ProjectLeaderOperasi, $unit, 'Herwin PL');
        $koordinator = $this->signer(EmployeePosition::KoordinatorK3, RoleName::KoordinatorK3, $unit, 'Kiki Koordinator K3');
        // A TL Operasi of another UL is never asked.
        $this->signer(EmployeePosition::TeamLeaderOperasi, RoleName::TeamLeaderOperasi, Unit::factory()->create(['tl_structure' => UnitTlStructure::Terpisah]), 'Tono TL UL Lain');
        $target = ['unit_id' => $unit->id, ...self::PERIOD];
        $service = app(ReportWorkflowService::class);

        // Every laporan of the unit, still a draft: step 3 on screen is the UL's TL Operasi.
        // The Project Leader's own two reports (2026-12-24) have no TL step at all.
        foreach (ReportModule::cases() as $module) {
            if ($module->isProjectLeader()) {
                $this->assertSame([0, 3], array_column($service->present($koordinator, $module, $unit, 8, 2026)['steps'], 'sequence'), $module->value);

                continue;
            }
            $step = collect($service->present($koordinator, $module, $unit, 8, 2026)['steps'])->where('stage', 'pengesahan')->firstWhere('sequence', 2);
            $this->assertSame(['Team Leader Operasi', 'Rudi TL Operasi'], [$step['position'], $step['name']], $module->value);
        }

        K3DocumentRecord::query()->create($target + ['format' => 'html', 'content_html' => '<p>Laporan</p>', 'type' => 'bulanan', 'content_version' => 14]);
        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unit))->post(route('report-workflow.submit', 'k3'), $target)->assertSessionHasNoErrors();
        $this->actingAs($projectLeader)->post(route('report-workflow.verify', 'k3'), $target)->assertSessionHasNoErrors();

        // The Project Leader no longer signs twice; the TL Operasi finds it in the inbox, reads it and signs.
        $this->actingAs($projectLeader)->post(route('report-workflow.approve', 'k3'), $target)->assertForbidden();
        $this->actingAs($tlHar)->post(route('report-workflow.approve', 'k3'), $target)->assertForbidden();
        $this->assertSame(['approve'], array_column(app(ApprovalInbox::class)->queue($tlOperasi), 'action'));
        $this->actingAs($tlOperasi)->get(route('k3.laporan.document.edit', $target))->assertOk();
        $this->actingAs($tlOperasi)->post(route('report-workflow.approve', 'k3'), $target)->assertSessionHasNoErrors();
        $this->assertSame(ReportStatus::Disetujui, $this->workflow('k3', $unit)->status);

        // The names on other forms of the unit do not change.
        $this->assertSame('Herwin PL', app(ReportSignatories::class)->holder($unit, EmployeePosition::TeamLeaderPemeliharaan)?->name);
    }

    public function test_the_migration_moves_only_the_open_tl_steps_of_containerized_units(): void
    {
        $induk = $this->unit('PLTD Poasia', UnitTlStructure::Terpisah);
        $tl = $this->signer(EmployeePosition::TeamLeaderOperasi, RoleName::TeamLeaderOperasi, $induk, 'Rudi TL Operasi')->employee;
        $unit = $this->unit('PLTD Poasia Containerized', UnitTlStructure::Containerized);
        $leader = $this->signer(EmployeePosition::ProjectLeader, RoleName::ProjectLeaderOperasi, $unit, 'Herwin PL')->employee;
        $make = function (Unit $unit, int $month, ReportStatus $status, ?string $signedAt) use ($leader): ReportWorkflow {
            $workflow = ReportWorkflow::query()->create(['module' => ReportModule::K3, 'unit_id' => $unit->id, 'month' => $month, 'year' => 2026, 'status' => $status]);
            foreach ([1, 2] as $sequence) {
                $workflow->steps()->create(['stage' => 'pengesahan', 'sequence' => $sequence, 'caption' => 'Mengetahui', 'position' => 'Project Leader', 'employee_id' => $leader->id, 'signed_at' => $signedAt]);
            }

            return $workflow;
        };
        $open = $make($unit, 8, ReportStatus::Verifikasi, null);
        $signed = $make($unit, 9, ReportStatus::Disetujui, '2026-10-02 08:00:00');
        $other = $make($induk, 8, ReportStatus::Verifikasi, null);

        $migration = require database_path('migrations/2026_12_23_051000_move_open_tl_steps_of_containerized_units_to_the_ul_tl_operasi.php');
        $migration->up();
        $migration->up();

        $holders = fn (ReportWorkflow $workflow): array => $workflow->steps()->orderBy('sequence')->pluck('employee_id')->all();
        $this->assertSame([$leader->id, $tl->id], $holders($open));
        $this->assertSame('Team Leader Operasi', $open->steps()->where('sequence', 2)->sole()->position);
        $this->assertSame([$leader->id, $leader->id], $holders($signed));
        $this->assertSame([$leader->id, $leader->id], $holders($other));
    }

    public function test_a_containerized_unit_without_a_tl_operasi_in_its_ul_keeps_its_project_leader(): void
    {
        $unit = $this->unit('PLTD Poasia Containerized', UnitTlStructure::Containerized);
        $projectLeader = $this->signer(EmployeePosition::ProjectLeader, RoleName::ProjectLeaderOperasi, $unit, 'Herwin PL');
        $koordinator = $this->signer(EmployeePosition::KoordinatorK3, RoleName::KoordinatorK3, $unit, 'Kiki Koordinator K3');
        $this->signer(EmployeePosition::OfficeK3, RoleName::KoordinatorK3, $unit, 'Opi Office K3');
        // A TL K3 left in the unit is not asked: a containerized unit has no TL.
        $this->signer(EmployeePosition::TeamLeaderK3, RoleName::TeamLeaderK3, $unit, 'Sari TL K3');
        $target = ['unit_id' => $unit->id, ...self::PERIOD];

        K3DocumentRecord::query()->create($target + ['format' => 'html', 'content_html' => '<p>Laporan</p>', 'type' => 'bulanan', 'content_version' => 14]);
        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unit))->post(route('report-workflow.submit', 'k3'), $target)->assertSessionHasNoErrors();

        $step = $this->workflow('k3', $unit)->steps->firstWhere('sequence', 2);
        $this->assertSame('Project Leader', $step->position);
        $this->assertSame('Herwin PL', $step->employee->name);

        // The Project Leader approves (step 1) and then also takes the TL "Mengetahui" step (step 2).
        $this->assertSame('Kiki Koordinator K3', $this->workflow('k3', $unit)->steps->firstWhere('sequence', 0)->employee->name);
        $this->actingAs($koordinator)->post(route('report-workflow.verify', 'k3'), $target)->assertForbidden();
        $this->actingAs($projectLeader)->post(route('report-workflow.verify', 'k3'), $target)->assertSessionHasNoErrors();
        $this->actingAs($projectLeader)->post(route('report-workflow.approve', 'k3'), $target)->assertSessionHasNoErrors();
        $this->assertSame(ReportStatus::Disetujui, $this->workflow('k3', $unit)->status);
    }

    public function test_the_separate_units_keep_their_tl_operasi_and_tl_pemeliharaan(): void
    {
        $unit = $this->unit('PLTD Kolaka', UnitTlStructure::Terpisah);
        $this->signer(EmployeePosition::TeamLeaderOperasi, RoleName::TeamLeaderOperasi, $unit, 'Rudi TL Operasi');
        $this->signer(EmployeePosition::TeamLeaderPemeliharaan, RoleName::TeamLeaderPemeliharaan, $unit, 'Budi TL Har');
        $signatories = app(ReportSignatories::class);

        $this->assertSame('Rudi TL Operasi', $signatories->holder($unit, EmployeePosition::TeamLeaderOperasi)?->name);
        $this->assertSame('Budi TL Har', $signatories->holder($unit, EmployeePosition::TeamLeaderPemeliharaan)?->name);
        $this->assertSame('Team Leader Pemeliharaan', $signatories->positionLabel($unit, EmployeePosition::TeamLeaderPemeliharaan));
        $this->assertSame(EmployeePosition::TeamLeaderPemeliharaan, ReportModule::Logistik->teamLeaderPosition());

        // A unit loaded without the column still resolves its structure.
        $ophar = $this->unit('PLTD Raha', UnitTlStructure::Ophar);
        $this->signer(EmployeePosition::TeamLeaderOphar, RoleName::TeamLeaderOphar, $ophar, 'Rudi TL Ophar');
        $partial = Unit::query()->select(['id', 'name', 'service_unit_id'])->find($ophar->id);
        $this->assertSame('Rudi TL Ophar', app(ReportSignatories::class)->holder($partial, EmployeePosition::TeamLeaderPemeliharaan)?->name);
    }

    public function test_the_tl_ophar_role_opens_both_the_operasi_and_the_pemeliharaan_menus(): void
    {
        $unit = $this->unit('PLTD Raha', UnitTlStructure::Ophar);
        $ophar = $this->userWithRole(RoleName::TeamLeaderOphar, $unit);

        foreach ([PermissionName::OperasiPengusahaanView, PermissionName::OperasiPengusahaanWrite, PermissionName::OperasiLaporanView,
            PermissionName::HarPengusahaanView, PermissionName::HarPengusahaanWrite, PermissionName::HarLaporanView, PermissionName::LogistikLaporanView] as $permission) {
            $this->assertSame(
                $this->userWithRole(RoleName::TeamLeaderOperasi, $unit)->hasPermissionTo($permission) || $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $unit)->hasPermissionTo($permission),
                $ophar->hasPermissionTo($permission),
                $permission->value,
            );
        }
        $this->assertTrue($ophar->hasPermissionTo(PermissionName::OperasiPengusahaanView));
        $this->assertTrue($ophar->hasPermissionTo(PermissionName::HarPengusahaanView));

        $this->actingAs($ophar)->get(route('har.pengusahaan.index', ['section' => 'input', 'unit_id' => $unit->id]))->assertOk();
        $this->actingAs($ophar)->get(route('operasi.pengusahaan.index', ['section' => 'input', 'unit_id' => $unit->id]))->assertOk();
    }

    /** Reports name the TL Ophar "TL Operasi B" (user, 2026-12-20); the stored jabatan, role and signer stay. */
    public function test_reports_print_the_tl_ophar_as_tl_operasi_b(): void
    {
        $unit = $this->unit('PLTD Raha', UnitTlStructure::Ophar);
        $ophar = $this->signer(EmployeePosition::TeamLeaderOphar, RoleName::TeamLeaderOphar, $unit, 'Rudi Hartono');
        $this->signer(EmployeePosition::KoordinatorPemeliharaan, RoleName::KoordinatorPemeliharaan, $unit, 'Amir Koordinator Har');
        $this->signer(EmployeePosition::ProjectLeader, RoleName::ProjectLeaderOperasi, $unit, 'Herwin PL');
        $this->signer(EmployeePosition::OfficePemeliharaan, RoleName::KoordinatorPemeliharaan, $unit, 'Olla Office Har');
        $target = ['unit_id' => $unit->id, ...self::PERIOD];
        $signatories = app(ReportSignatories::class);

        $this->assertSame('TL Operasi B', $signatories->positionLabel($unit, EmployeePosition::TeamLeaderPemeliharaan));
        $this->assertSame('TL Operasi B', $signatories->positionLabel($unit, EmployeePosition::TeamLeaderOperasi));
        $this->assertSame('Rudi Hartono', $signatories->holder($unit, EmployeePosition::TeamLeaderOperasi)?->name);
        $this->assertSame('Team Leader Ophar', $ophar->employee->position);
        $this->assertSame('TL Ophar', RoleName::TeamLeaderOphar->label());
        $this->assertSame('Rudi Hartono', $signatories->nameFor(['tl_har_name' => 'TL Operasi B'], 'tl_har', $ophar->employee), 'The printed jabatan is never a name.');

        // A document saved earlier with the former jabatan text.
        $maker = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);
        $this->actingAs($maker)->post(route('har.laporan.document.store'), $target + [
            'format' => 'html',
            'content_html' => '<p>Mengetahui: Team Leader Ophar</p><table id="ttd-pengesahan"><tr><td></td></tr></table><table id="ttd-laporan"><tr><td></td></tr></table>',
        ])->assertRedirect();
        $this->actingAs($maker)->post(route('report-workflow.submit', 'har'), $target)->assertSessionHasNoErrors();
        $this->assertContains('Team Leader Ophar', $this->workflow('har', $unit)->steps->pluck('position')->all(), 'The stored step keeps the jabatan.');

        $this->actingAs($maker)->get(route('har.laporan.document.edit', $target))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('workflow.steps', fn ($steps): bool => collect($steps)->pluck('position')->contains('TL Operasi B')
                    && ! collect($steps)->pluck('position')->contains('Team Leader Ophar'))
                ->loadDeferredProps('document', fn (AssertableInertia $reload) => $reload
                    ->where('content', fn (string $html): bool => str_contains($html, 'Mengetahui: TL Operasi B') && ! str_contains($html, 'Team Leader Ophar'))));
    }

    public function test_every_pdf_prints_tl_operasi_b(): void
    {
        $html = '<p>Team Leader Ophar</p><p>TEAM LEADER OPHAR</p><p>Team Leader Operasi</p>';

        $pdf = Pdf::loadHTML($html);
        $printed = $pdf->getDomPDF()->getDom()->textContent;

        $this->assertSame(2, substr_count($printed, 'TL Operasi B'));
        $this->assertStringContainsString('Team Leader Operasi', $printed);
        $this->assertStringNotContainsStringIgnoringCase('ophar', $printed);

        $this->assertSame(['a' => ['TL Operasi B', 5, null]], EmployeePosition::reportTexts(['a' => ['Team Leader Ophar', 5, null]]));
        $this->assertNull(EmployeePosition::reportText(null));
        foreach (EmployeePosition::cases() as $position) {
            $this->assertSame($position === EmployeePosition::TeamLeaderOphar ? 'TL Operasi B' : $position->value, $position->reportLabel());
        }
    }

    private function unit(string $name, UnitTlStructure $structure): Unit
    {
        return Unit::factory()->forServiceUnit($this->serviceUnit)->create(['name' => $name, 'tl_structure' => $structure])->fresh();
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

    private function workflow(string $module, Unit $unit): ReportWorkflow
    {
        return ReportWorkflow::query()->where('module', $module)->where('unit_id', $unit->id)->with('steps.employee')->firstOrFail();
    }
}
