<?php

namespace Tests\Feature\ProjectLeader;

use App\Enums\EmployeePosition;
use App\Enums\ReportModule;
use App\Enums\ReportStatus;
use App\Enums\RoleName;
use App\Enums\UnitType;
use App\Models\Employee;
use App\Models\ProjectLeaderDocumentRecord;
use App\Models\ProjectLeaderSheet;
use App\Models\ReportWorkflow;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\ProjectLeader\ProjectLeaderDocumentBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Laporan Koordinator Project and Laporan Integritas Layanan Publik (user,
 * 2026-12-24): their contents, and the approval Project Leader → Manager UL.
 */
class LaporanTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private User $leader;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        config(['reports.pdf_background' => false]);
        Carbon::setTestNow('2026-12-24 01:00:00');
        $this->seedAccessControl();

        $serviceUnit = ServiceUnit::factory()->create();
        $this->unit = Unit::factory()->forServiceUnit($serviceUnit)->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua', 'type' => UnitType::Pltd, 'is_active' => true]);
        $this->leader = $this->userWithRole(RoleName::ProjectLeaderOperasi, $this->unit);
        $this->manager = $this->userWithRole(RoleName::ManagerUl, $serviceUnit);
        Employee::factory()->create(['name' => 'Pemimpin Uji', 'position' => EmployeePosition::ProjectLeader->value, 'unit_id' => $this->unit->id, 'user_id' => $this->leader->id, 'is_active' => true]);
        Employee::factory()->create(['name' => 'Manajer Uji', 'position' => EmployeePosition::ManagerUl->value, 'unit_id' => null, 'service_unit_id' => $serviceUnit->id, 'user_id' => $this->manager->id, 'is_active' => true]);
        Employee::factory()->create(['name' => 'Mekanik Uji', 'position' => Employee::POSITION_HARMES, 'unit_id' => $this->unit->id, 'is_active' => true, 'bpjs_kpj' => 'KPJ-UJI', 'dplk_account_number' => 'DPLK-UJI']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @return array{unit_id: int, month: int, year: int}
     */
    private function target(int $month = 11): array
    {
        return ['unit_id' => $this->unit->id, 'month' => $month, 'year' => 2026];
    }

    private function body(ReportModule $module, int $month = 11): string
    {
        $builder = app(ProjectLeaderDocumentBuilder::class);

        return $builder->bodyHtml($builder->build($module, $this->unit, $month, 2026));
    }

    public function test_the_laporan_koordinator_project_holds_every_part_in_order(): void
    {
        $html = $this->body(ReportModule::KoordinatorProject);

        $at = -1;
        foreach (['LEMBAR PENGESAHAN', 'DAFTAR ISI', 'DATA TENAGA KERJA', 'FORMASI TENAGA KERJA', 'JADWAL SHIFT', 'JADWAL MEETING KONSOLIDASI', 'JADWAL PERENCANAAN ADMINISTRASI', 'JADWAL PENYAMPAIAN LAPORAN', 'PEMENUHAN HAK NORMATIF', 'BPJS KARYAWAN', 'DPLK KARYAWAN', 'STRUKTUR ORGANISASI'] as $part) {
            $position = strpos($html, $part, $at + 1);
            $this->assertNotFalse($position, "{$part} tidak ada atau salah urutan");
            $at = $position;
        }
        $this->assertStringContainsString('KPJ-UJI', $html);
        $this->assertStringContainsString('DPLK-UJI', $html);
        $this->assertStringContainsString('BELUM TERDAFTAR', $html);
        $this->assertStringContainsString('11 SITE', $html);
    }

    public function test_the_integritas_prints_nihil_until_something_is_reported(): void
    {
        $html = $this->body(ReportModule::Integritas);
        $this->assertStringContainsString('LAPORAN RESPON LAYANAN PUBLIK', $html);
        $this->assertStringContainsString('NIHIL', $html);
        $this->assertStringNotContainsString('DAFTAR ISI', $html);

        foreach (['gratifikasi' => ['detail' => 'Parsel <b>', 'status' => 'diproses'], 'respon-layanan' => ['jenis' => 'Kebisingan', 'status' => 'selesai']] as $sheet => $row) {
            ProjectLeaderSheet::factory()->create(['unit_id' => $this->unit->id, 'sheet' => $sheet, 'rows' => [$row]]);
        }

        $html = $this->body(ReportModule::Integritas);
        $this->assertStringContainsString('Parsel &lt;b&gt;', $html);
        $this->assertStringContainsString('Kebisingan', $html);
    }

    #[TestWith(['koordinator-project', 'Laporan Koordinator Project'])]
    #[TestWith(['integritas', 'Laporan Integritas Layanan Publik'])]
    public function test_the_report_is_opened_saved_and_generated_again(string $laporan, string $title): void
    {
        $this->actingAs($this->leader)->get(route('project-leader.laporan.edit', ['laporan' => $laporan, ...$this->target()]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('project-leader/laporan/document')
                ->where('laporan', ['key' => $laporan, 'title' => $title])->where('has_saved', false)->where('can_write', true)
                ->where('workflow.steps.0.caption', 'Dibuat Oleh')->where('workflow.steps.0.name', 'Pemimpin Uji')
                ->where('workflow.steps.1.caption', 'Mengetahui')->where('workflow.steps.1.name', 'Manajer Uji')
                ->loadDeferredProps(fn ($deferred) => $deferred->where('content', fn (string $html): bool => str_contains($html, 'LEMBAR PENGESAHAN'))->has('grid')->has('document_number')));

        $this->actingAs($this->leader)->post(route('project-leader.laporan.store', $laporan), [...$this->target(), 'format' => 'html', 'content_html' => '<p>Diubah</p>'])->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');
        $record = ProjectLeaderDocumentRecord::query()->sole();
        $this->assertSame([$laporan, '<p>Diubah</p>', $this->leader->id], [$record->type, $record->content_html, $record->created_by]);

        $this->actingAs($this->leader)->post(route('project-leader.laporan.regenerate', $laporan), $this->target())->assertSessionHasNoErrors();
        $this->assertStringContainsString('LEMBAR PENGESAHAN', $record->refresh()->content_html);
    }

    #[TestWith(['koordinator-project'])]
    #[TestWith(['integritas'])]
    public function test_the_report_prints_as_a_pdf(string $laporan): void
    {
        $response = $this->actingAs($this->leader)->get(route('project-leader.laporan.pdf', ['laporan' => $laporan, ...$this->target()]));

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
    }

    public function test_who_may_open_the_reports(): void
    {
        $edit = route('project-leader.laporan.edit', ['laporan' => 'koordinator-project', ...$this->target()]);

        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))->get($edit)->assertOk();
        // The Manager UL ratifies it, so follows it from the draft on, without editing; not of another UL.
        $this->actingAs($this->manager)->get($edit)->assertOk()->assertInertia(fn ($page) => $page->where('can_write', false));
        $this->actingAs($this->manager)->post(route('project-leader.laporan.store', 'koordinator-project'), [...$this->target(), 'format' => 'html', 'content_html' => '<p>x</p>'])->assertForbidden();

        $this->actingAs($this->userWithRole(RoleName::ManagerUl, ServiceUnit::factory()->create()))->get($edit)->assertForbidden();
        // Kantor induk: the report prints personal data of the employees.
        $this->actingAs($this->userWithRole(RoleName::ManagerUp))->get($edit)->assertForbidden();

        foreach ([RoleName::KoordinatorOperasi, RoleName::TeamLeaderOperasi, RoleName::Operator] as $role) {
            $user = $this->userWithRole($role, $this->unit);
            $this->actingAs($user)->get($edit)->assertForbidden();
            $this->actingAs($user)->get(route('project-leader.laporan.pdf', ['laporan' => 'integritas', ...$this->target()]))->assertForbidden();
        }

        $this->actingAs($this->leader)->get('/project-leader/laporan/lain')->assertNotFound();
    }

    public function test_the_project_leader_submits_and_the_manager_ul_makes_it_final(): void
    {
        $laporan = 'koordinator-project';
        $this->actingAs($this->leader)->post(route('project-leader.laporan.regenerate', $laporan), $this->target())->assertSessionHasNoErrors();
        $this->actingAs($this->leader)->post(route('report-workflow.submit', $laporan), $this->target())->assertSessionHasNoErrors();

        $workflow = ReportWorkflow::query()->where('module', $laporan)->sole();
        $this->assertSame(
            [[0, 'Dibuat Oleh', $this->leader->id], [3, 'Mengetahui', null]],
            $workflow->steps->map(fn ($step): array => [$step->sequence, $step->caption, $step->signed_by])->all(),
        );
        $this->assertSame(3, $workflow->currentStep()->sequence);
        $this->actingAs($this->leader)->post(route('project-leader.laporan.store', $laporan), [...$this->target(), 'format' => 'html', 'content_html' => '<p>x</p>'])->assertForbidden();
        // Its realisasi stands in the Jadwal Penyampaian of the report.
        $this->assertMatchesRegularExpression('/REALISASI.*?>\s*24\s*</s', $this->body(ReportModule::KoordinatorProject));

        $this->actingAs($this->leader)->post(route('report-workflow.ratify', $laporan), $this->target())->assertForbidden();
        $this->actingAs($this->manager)->get(route('project-leader.laporan.edit', ['laporan' => $laporan, ...$this->target()]))
            ->assertInertia(fn ($page) => $page->where('workflow.can.ratify', true)->where('workflow.action_labels.ratify.button', 'Ketahui'));
        $this->actingAs($this->manager)->post(route('report-workflow.ratify', $laporan), $this->target())->assertSessionHasNoErrors();

        $this->assertSame(ReportStatus::Final, $workflow->refresh()->status);
    }

    public function test_the_manager_ul_sends_it_back(): void
    {
        $this->actingAs($this->leader)->post(route('project-leader.laporan.regenerate', 'integritas'), $this->target())->assertSessionHasNoErrors();
        $this->actingAs($this->leader)->post(route('report-workflow.submit', 'integritas'), $this->target())->assertSessionHasNoErrors();
        $this->actingAs($this->manager)->post(route('report-workflow.reject', 'integritas'), [...$this->target(), 'reason' => 'Lengkapi kronologi kejadian'])->assertSessionHasNoErrors();

        $this->actingAs($this->leader)->get(route('project-leader.laporan.edit', ['laporan' => 'integritas', ...$this->target()]))
            ->assertInertia(fn ($page) => $page->where('can_write', true)->where('workflow.can.submit', true));
    }

    public function test_verifikasi_laporan_and_the_portal_follow_both_reports(): void
    {
        $own = ['koordinator-project', 'integritas'];
        foreach ([$this->leader, $this->userWithRole(RoleName::SuperAdmin)] as $user) {
            $this->actingAs($user)->get(route('monitoring.laporan', $this->target()))
                ->assertInertia(fn ($page) => $page->where('modules', fn ($modules): bool => collect($modules)->pluck('key')->intersect($own)->count() === 2));
        }
        // A TL sees the reports of the own bidang only.
        $this->actingAs($this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit))->get(route('monitoring.laporan', $this->target()))
            ->assertInertia(fn ($page) => $page->where('modules', fn ($modules): bool => collect($modules)->pluck('key')->intersect($own)->isEmpty()));

        $this->actingAs($this->leader)->post(route('project-leader.laporan.regenerate', 'integritas'), $this->target())->assertSessionHasNoErrors();
        $this->actingAs($this->leader)->post(route('report-workflow.submit', 'integritas'), $this->target())->assertSessionHasNoErrors();
        $this->actingAs($this->manager)->get(route('portal.index', $this->target()))
            ->assertInertia(fn ($page) => $page->component('portal/manager')->where('counts.waiting', 1)->where('counts.in_progress', 1));
        $this->travel(2)->days();
        $this->actingAs($this->manager)->post(route('report-workflow.ratify', 'integritas'), $this->target())->assertSessionHasNoErrors();
        $this->actingAs($this->leader)->get(route('monitoring.laporan', $this->target()))
            ->assertInertia(fn ($page) => $page->where('durations', fn ($durations): bool => (float) collect($durations)->firstWhere('module', 'Laporan Integritas Layanan Publik')['sahkan'] === 2.0));
    }

    public function test_the_laporan_hub_lists_both_reports_for_the_project_leader(): void
    {
        $this->actingAs($this->leader)->get(route('laporan.hub', $this->target()))
            ->assertInertia(fn ($page) => $page->where('groups', function ($groups): bool {
                $group = collect($groups)->firstWhere('key', 'project-leader');

                return $group['title'] === 'Project Leader' && $group['resume_url'] === null
                    && array_column($group['reports'], 'title') === ['Laporan Koordinator Project', 'Laporan Integritas Layanan Publik'];
            }));
    }
}
