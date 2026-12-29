<?php

namespace Tests\Feature\Reports;

use App\Enums\EmployeePosition;
use App\Enums\ReportModule;
use App\Enums\ReportStatus;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\HarDocumentRecord;
use App\Models\K3DocumentRecord;
use App\Models\OperasiReportDocument;
use App\Models\Permission;
use App\Models\ReportWorkflow;
use App\Models\Role;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operasi\OperasiPengusahaanBook;
use App\Services\Reports\SignatureQrService;
use App\Services\Reports\UlReportScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The Laporan Pengusahaan workflow (Akses 2) of Operasi, Pemeliharaan and K3:
 * the divisi's Koordinator mengajukan (user, 2026-12-30; the Staf before) →
 * Team Leader menyetujui → Manager UL mengesahkan → FINAL. No Project Leader
 * takes part.
 */
class PengusahaanWorkflowTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const PERIOD = ['month' => 8, 'year' => 2026];

    private Unit $unit;

    /** @var array<string, User> jabatan => the account linked to its employee */
    private array $signers = [];

    /** @var array<string, User> module => the divisi's Staf */
    private array $staf = [];

    /** @var array<string, User> module => the divisi's Koordinator, who submits the report */
    private array $koordinator = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $serviceUnit = ServiceUnit::factory()->create();
        $this->unit = Unit::factory()->forServiceUnit($serviceUnit)->create(['name' => 'PLTD Poasia']);

        $this->signers['Manager UL'] = $this->signer(EmployeePosition::ManagerUl, RoleName::ManagerUl, $serviceUnit, 'Citra Manager');
        foreach ([
            [EmployeePosition::TeamLeaderOperasi, RoleName::TeamLeaderOperasi, 'Rudi TL Operasi'],
            [EmployeePosition::TeamLeaderPemeliharaan, RoleName::TeamLeaderPemeliharaan, 'Budi TL Har'],
            [EmployeePosition::TeamLeaderK3, RoleName::TeamLeaderK3, 'Sari TL K3'],
            [EmployeePosition::KoordinatorOperasi, RoleName::KoordinatorOperasi, 'Ahmad Koordinator Operasi'],
            [EmployeePosition::KoordinatorPemeliharaan, RoleName::KoordinatorPemeliharaan, 'Amir Koordinator Har'],
            [EmployeePosition::KoordinatorK3, RoleName::KoordinatorK3, 'Kiki Koordinator K3'],
        ] as [$position, $role, $name]) {
            $this->signers[$position->value] = $this->signer($position, $role, $this->unit, $name);
        }

        $this->staf = [
            'operasi-pengusahaan' => $this->userWithRole(RoleName::StafOperasi, $this->unit),
            'har-pengusahaan' => $this->userWithRole(RoleName::StafPemeliharaan, $this->unit),
            'k3-pengusahaan' => $this->userWithRole(RoleName::StafK3, $this->unit),
        ];
        $this->koordinator = [
            'operasi-pengusahaan' => $this->signers[EmployeePosition::KoordinatorOperasi->value],
            'har-pengusahaan' => $this->signers[EmployeePosition::KoordinatorPemeliharaan->value],
            'k3-pengusahaan' => $this->signers[EmployeePosition::KoordinatorK3->value],
        ];
    }

    public function test_the_koordinator_submits_the_team_leader_approves_and_the_manager_ul_ratifies(): void
    {
        $module = 'operasi-pengusahaan';
        $koordinator = $this->koordinator[$module];

        $this->actingAs($koordinator)
            ->get(route('operasi.laporan.pengusahaan.edit', $this->target()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('workflow.status', 'draft')
                ->where('workflow.can.submit', true)
                ->where('can_write', true)
                // The Laporan Pengusahaan keeps its editor for everyone (review-only is Laporan Project).
                ->where('workflow.review_only', false)
                ->where('workflow.submitter', ['position' => 'Koordinator Operasi', 'name' => 'Ahmad Koordinator Operasi'])
                // No step for the Koordinator and no in-report signers: only Team Leader and Manager UL.
                ->has('workflow.steps', 2)
                ->where('workflow.steps.0.caption', 'Menyetujui')
                ->where('workflow.steps.0.name', 'Rudi TL Operasi')
                ->where('workflow.steps.1.caption', 'Mengesahkan'));

        // Only a saved document can be diajukan.
        $this->actingAs($koordinator)->post(route('report-workflow.submit', $module), $this->target())->assertSessionHasErrors('workflow');
        $this->submit($module);

        $workflow = $this->workflow($module);
        $this->assertSame(ReportStatus::Verifikasi, $workflow->status);
        $this->assertSame(
            [['pengesahan', 2, 'Menyetujui', 'Team Leader Operasi'], ['pengesahan', 3, 'Mengesahkan', 'Manager UL']],
            $workflow->steps->map(fn ($step): array => [$step->stage, $step->sequence, $step->caption, $step->position])->all(),
        );
        $this->actingAs($koordinator)
            ->get(route('operasi.laporan.pengusahaan.edit', $this->target()))
            ->assertInertia(fn ($page) => $page
                ->where('workflow.submitter.position', 'Koordinator Operasi')
                ->where('workflow.submitter.name', $koordinator->name)
                ->where('workflow.status_label', 'Diajukan — Menunggu Persetujuan Team Leader')
                ->where('workflow.can.submit', false)
                ->where('can_write', false));

        // Locked while in process, for the Koordinator and the Staf.
        foreach ([$koordinator, $this->staf[$module]] as $editor) {
            $this->actingAs($editor)->post(route('operasi.laporan.pengusahaan.store'), $this->target() + ['format' => 'html', 'content_html' => '<p>ubah</p>'])->assertForbidden();
            $this->actingAs($editor)->post(route('operasi.laporan.pengusahaan.regenerate'), $this->target())->assertForbidden();
        }

        // The Koordinator has no approval step; nobody may skip the Team Leader.
        $this->act('verify', $module, EmployeePosition::KoordinatorOperasi)->assertForbidden();
        $this->act('ratify', $module, EmployeePosition::ManagerUl)->assertForbidden();

        $this->act('approve', $module, EmployeePosition::TeamLeaderOperasi)->assertSessionHasNoErrors();
        $this->assertSame(ReportStatus::Disetujui, $this->workflow($module)->status);

        $this->act('ratify', $module, EmployeePosition::ManagerUl)->assertSessionHasNoErrors();
        $workflow = $this->workflow($module);
        $this->assertSame(ReportStatus::Final, $workflow->status);
        $this->assertSame(['ajukan', 'setujui', 'sahkan', 'final'], $workflow->logs->pluck('action')->all());
    }

    public function test_each_signer_sees_their_turn_is_notified_and_finds_it_in_portal_and_monitoring(): void
    {
        $module = 'operasi-pengusahaan';
        $koordinator = $this->koordinator[$module];
        $tl = $this->signers[EmployeePosition::TeamLeaderOperasi->value];
        $manager = $this->signers['Manager UL'];
        $edit = fn (User $user) => $this->actingAs($user)->get(route('operasi.laporan.pengusahaan.edit', $this->target()))->assertOk();
        $documentUrl = route('operasi.laporan.pengusahaan.edit', $this->target(), false);

        $this->submit($module);

        // Team Leader: notified, may approve or reject, nothing else.
        $notice = $tl->notifications()->sole()->data;
        $this->assertSame('Laporan menunggu persetujuan Anda', $notice['title']);
        $this->assertSame('operasi', $notice['module']);
        $this->assertSame($documentUrl, $notice['url']);
        $edit($tl)->assertInertia(fn ($page) => $page
            ->where('workflow.can.approve', true)
            ->where('workflow.can.reject', true)
            ->where('workflow.can.verify', false)
            ->where('workflow.can.ratify', false)
            ->where('workflow.steps.0.current', true)
            ->where('workflow.review_only', false));
        $edit($manager)->assertInertia(fn ($page) => $page->where('workflow.can.ratify', false)->where('workflow.can.reject', false));
        $edit($koordinator)->assertInertia(fn ($page) => $page->where('workflow.can.approve', false)->where('workflow.can.reject', false));

        // Monitoring → Verifikasi Laporan lists it with a link to the document.
        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))->get(route('monitoring.laporan', self::PERIOD))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('modules', fn ($modules): bool => collect($modules)->contains('key', $module))
                ->where('matrix', fn ($rows): bool => collect($rows)->contains(fn ($row): bool => ($row['cells'][$module]['status'] ?? null) === 'verifikasi'
                    && ($row['cells'][$module]['url'] ?? null) === $documentUrl)));

        $this->act('approve', $module, EmployeePosition::TeamLeaderOperasi)->assertSessionHasNoErrors();

        // Manager UL: notified, finds it on the Portal ("menunggu saya") and may sahkan; the Koordinator hears it was approved.
        $this->assertSame('Laporan menunggu pengesahan Anda', $manager->notifications()->sole()->data['title']);
        $this->assertSame('Laporan Anda sudah disetujui', $koordinator->notifications()->sole()->data['title']);
        $this->actingAs($manager)->get(route('portal.index', self::PERIOD))
            ->assertOk()
            // The Manager UL home lists it under "Perlu Pengesahan Anda", ready to sahkan.
            ->assertInertia(fn ($page) => $page->component('portal/manager')->where('queue', fn ($items): bool => collect($items)->contains(fn ($item): bool => $item['title'] === 'Laporan Operasi'
                && $item['document_url'] === $documentUrl && $item['action'] === 'ratify')));
        $edit($manager)->assertInertia(fn ($page) => $page->where('workflow.can.ratify', true)->where('workflow.status', 'disetujui'));
        $edit($tl)->assertInertia(fn ($page) => $page->where('workflow.can.approve', false));

        $this->act('ratify', $module, EmployeePosition::ManagerUl)->assertSessionHasNoErrors();
        $this->assertTrue($koordinator->notifications()->get()->contains(fn ($n): bool => $n->data['title'] === 'Laporan Anda sudah disahkan (FINAL)'));
        $edit($koordinator)->assertInertia(fn ($page) => $page
            ->where('workflow.status', 'final')
            ->where('workflow.can.submit', false)
            ->where('can_write', false)
            ->where('workflow.steps', fn ($steps): bool => collect($steps)->every(fn ($step): bool => $step['signed'])));
    }

    public function test_the_team_leader_may_reject_and_the_koordinator_submits_again(): void
    {
        $module = 'operasi-pengusahaan';
        $this->submit($module);

        $this->act('reject', $module, EmployeePosition::TeamLeaderOperasi)->assertSessionHasNoErrors();
        $this->assertSame(ReportStatus::Ditolak, $this->workflow($module)->status);
        $this->assertSame('Laporan Anda ditolak', $this->koordinator[$module]->notifications()->sole()->data['title']);
        $this->actingAs($this->koordinator[$module])
            ->get(route('operasi.laporan.pengusahaan.edit', $this->target()))
            ->assertInertia(fn ($page) => $page->where('can_write', true)->where('workflow.can.submit', true));

        $this->actingAs($this->koordinator[$module])->post(route('report-workflow.submit', $module), $this->target())->assertSessionHasNoErrors();
        $this->assertSame(ReportStatus::Verifikasi, $this->workflow($module)->status);
        $this->assertSame('ajukan_kembali', $this->workflow($module)->logs->last()->action);
    }

    public function test_only_the_koordinator_of_the_divisi_submits_while_staf_and_team_leader_still_edit(): void
    {
        foreach ([
            'operasi-pengusahaan' => ['operasi', EmployeePosition::TeamLeaderOperasi, 'har-pengusahaan'],
            'har-pengusahaan' => ['har', EmployeePosition::TeamLeaderPemeliharaan, 'k3-pengusahaan'],
            'k3-pengusahaan' => ['k3', EmployeePosition::TeamLeaderK3, 'operasi-pengusahaan'],
        ] as $module => [$prefix, $teamLeader, $otherModule]) {
            $edit = route("{$prefix}.laporan.pengusahaan.edit", $this->target());
            $store = route("{$prefix}.laporan.pengusahaan.store");
            $body = $this->target() + ['format' => 'html', 'content_html' => '<p>Isi laporan</p>'];

            foreach ([$this->staf[$module], $this->signers[$teamLeader->value]] as $editor) {
                $this->actingAs($editor)->get($edit)->assertOk()
                    ->assertInertia(fn ($page) => $page->where('can_write', true)->where('workflow.can.submit', false));
                $this->actingAs($editor)->post($store, $body)->assertRedirect()->assertSessionHasNoErrors();
                $this->actingAs($editor)->post(route('report-workflow.submit', $module), $this->target())->assertForbidden();
            }

            // The Koordinator of another divisi neither opens nor submits it.
            $other = $this->koordinator[$otherModule];
            $this->actingAs($other)->get($edit)->assertForbidden();
            $this->actingAs($other)->post($store, $body)->assertForbidden();
            $this->actingAs($other)->post(route('report-workflow.submit', $module), $this->target())->assertForbidden();
            $this->assertNull($this->workflow($module));

            // Its own Koordinator completes, saves and submits it.
            $koordinator = $this->koordinator[$module];
            $this->actingAs($koordinator)->post($store, $body)->assertRedirect()->assertSessionHasNoErrors();
            $this->actingAs($koordinator)->get($edit)->assertOk()
                ->assertInertia(fn ($page) => $page->where('can_write', true)->where('workflow.can.submit', true));
            $this->actingAs($koordinator)->post(route('report-workflow.submit', $module), $this->target())->assertSessionHasNoErrors();
            $this->assertSame($koordinator->id, $this->workflow($module)->submitted_by);
        }
    }

    public function test_the_report_of_a_ul_is_submitted_by_the_koordinator_of_its_induk_unit(): void
    {
        $module = 'operasi-pengusahaan';
        $second = Unit::factory()->forServiceUnit($this->unit->serviceUnit)->create(['name' => 'PLTD Poasia Containerized']);
        $elsewhere = $this->userWithRole(RoleName::KoordinatorOperasi, $second);
        $this->saveDocument($module);

        $this->actingAs($elsewhere)->get(route('operasi.laporan.pengusahaan.edit', ['unit_id' => $second->id, ...self::PERIOD]))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.unit_id', $this->unit->id)
                ->where('workflow.can.submit', false)
                ->where('workflow.submitter.name', 'Ahmad Koordinator Operasi'));
        $this->actingAs($elsewhere)->post(route('report-workflow.submit', $module), $this->target())->assertForbidden();

        $this->submit($module, saved: true);
        $this->assertSame(ReportStatus::Verifikasi, $this->workflow($module)->status);
    }

    public function test_a_report_the_staf_submitted_before_goes_on_and_after_a_rejection_the_koordinator_submits_it(): void
    {
        $module = 'operasi-pengusahaan';
        $staf = $this->staf[$module];
        $this->submit($module);
        // As the Staf submitted it before 2026-12-30.
        $workflow = $this->workflow($module);
        $workflow->update(['submitted_by' => $staf->id]);
        $workflow->logs()->update(['user_id' => $staf->id, 'user_name' => $staf->name, 'jabatan' => 'Staf Operasi']);

        $this->actingAs($staf)->get(route('operasi.laporan.pengusahaan.edit', $this->target()))
            ->assertInertia(fn ($page) => $page->where('workflow.submitter', ['position' => 'Staf Operasi', 'name' => $staf->name]));

        $this->act('reject', $module, EmployeePosition::TeamLeaderOperasi)->assertSessionHasNoErrors();
        foreach ([$staf, $this->koordinator[$module]] as $user) {
            $this->assertSame('Laporan Anda ditolak', $user->notifications()->sole()->data['title']);
        }
        $this->actingAs($staf)->post(route('report-workflow.submit', $module), $this->target())->assertForbidden();
        $this->actingAs($this->koordinator[$module])->post(route('report-workflow.submit', $module), $this->target())->assertSessionHasNoErrors();
        $this->assertSame(ReportStatus::Verifikasi, $this->workflow($module)->status);
    }

    public function test_the_koordinator_gets_the_berita_acara_chapters_the_staf_gets(): void
    {
        $chapters = fn (User $user): array => UlReportScope::run($this->unit, fn (): array => collect(app(OperasiPengusahaanBook::class)->chapters($this->unit, 8, 2026, $user))
            ->mapWithKeys(fn (array $chapter): array => [$chapter['key'] => array_column($chapter['parts'], 'body')])->all());

        $koordinator = $chapters($this->koordinator['operasi-pengusahaan']);

        $this->assertStringContainsString('BERITA ACARA', strtoupper(implode('', $koordinator['ba-feeder'])));
        $this->assertSame($chapters($this->staf['operasi-pengusahaan']), $koordinator);
        // The menu Berita Acara itself stays closed.
        $this->actingAs($this->koordinator['operasi-pengusahaan'])
            ->get(route('operasi.pengusahaan.berita-acara.pdf', ['type' => 'feeder', ...$this->target()]))->assertForbidden();
    }

    public function test_the_koordinator_adds_attachments_until_the_report_is_submitted(): void
    {
        Storage::fake('local');
        $module = 'k3-pengusahaan';
        $koordinator = $this->koordinator[$module];
        $query = ['module' => $module, ...$this->target()];
        $upload = fn (): array => [...$query, 'title' => 'BA', 'files' => [UploadedFile::fake()->create('ba.pdf', 10, 'application/pdf')]];

        $this->actingAs($koordinator)->postJson(route('report-attachments.store'), $upload())->assertCreated();
        $this->actingAs($koordinator)->getJson(route('report-attachments.index', $query))->assertOk()->assertJsonPath('can_write', true)->assertJsonCount(1, 'attachments');
        $this->actingAs($this->koordinator['har-pengusahaan'])->getJson(route('report-attachments.index', $query))->assertForbidden();
        $this->actingAs($this->koordinator['har-pengusahaan'])->postJson(route('report-attachments.store'), $upload())->assertForbidden();

        $this->submit($module);
        $this->actingAs($koordinator)->postJson(route('report-attachments.store'), $upload())->assertForbidden();
    }

    public function test_the_qr_of_dibuat_oleh_names_the_jabatan_of_whoever_submitted_it(): void
    {
        $module = 'operasi-pengusahaan';
        $this->submit($module);
        $url = app(SignatureQrService::class)->verifyUrlForSubmission($this->workflow($module));

        $this->get($url)->assertOk()->assertSee('Ahmad Koordinator Operasi')->assertSee('Officer Operasi')->assertDontSee('Staf Operasi');

        $this->workflow($module)->logs()->update(['jabatan' => 'Staf Operasi']);
        $this->get($url)->assertOk()->assertSee('Staf Operasi')->assertDontSee('Officer Operasi');
    }

    public function test_the_migration_lets_the_koordinator_submit_in_an_existing_database(): void
    {
        $new = ['operasi.pengusahaan.submit' => 'koordinator_operasi', 'har.pengusahaan.submit' => 'koordinator_pemeliharaan', 'k3.pengusahaan.submit' => 'koordinator_k3'];
        Permission::query()->whereIn('name', array_keys($new))->delete();
        $before = DB::table('permission_role')->count();

        $migration = require database_path('migrations/2026_12_29_163606_grant_laporan_submit_to_koordinator.php');
        $migration->up();
        $migration->up();

        foreach ($new as $permission => $role) {
            $this->assertEqualsCanonicalizing([$role, 'super_admin'], Role::query()->whereHas('permissions', fn ($query) => $query->where('name', $permission))->pluck('name')->all());
        }
        $this->assertSame($before + 6, DB::table('permission_role')->count());

        $migration->down();
        $this->assertSame(0, Permission::query()->whereIn('name', array_keys($new))->count());
    }

    public function test_a_team_leader_does_not_approve_a_report_they_submitted(): void
    {
        $module = 'operasi-pengusahaan';
        // Only when Role & Akses lets the Team Leader submit too.
        Role::query()->where('name', RoleName::TeamLeaderOperasi->value)->sole()->permissions()
            ->attach(Permission::query()->where('name', ReportModule::OperasiPengusahaan->submitPermission()->value)->value('id'));
        $tl = $this->signers[EmployeePosition::TeamLeaderOperasi->value];
        $this->saveDocument($module);

        $this->actingAs($tl)->post(route('report-workflow.submit', $module), $this->target())->assertSessionHasNoErrors();
        $this->actingAs($tl)->post(route('report-workflow.approve', $module), $this->target())->assertForbidden();
    }

    public function test_pemeliharaan_and_k3_are_approved_by_their_own_team_leader(): void
    {
        foreach ([
            'har-pengusahaan' => [EmployeePosition::TeamLeaderPemeliharaan, 'har.laporan.pengusahaan.edit'],
            'k3-pengusahaan' => [EmployeePosition::TeamLeaderK3, 'k3.laporan.pengusahaan.edit'],
        ] as $module => [$teamLeader, $route]) {
            $this->actingAs($this->koordinator[$module])
                ->get(route($route, $this->target()))
                ->assertOk()
                ->assertInertia(fn ($page) => $page->has('workflow.steps', 2)->where('workflow.steps.0.position', $teamLeader->value));

            $this->submit($module);
            // Another divisi's Team Leader cannot approve it.
            $this->act('approve', $module, EmployeePosition::TeamLeaderOperasi)->assertForbidden();
            $this->act('approve', $module, $teamLeader)->assertSessionHasNoErrors();
            $this->act('ratify', $module, EmployeePosition::ManagerUl)->assertSessionHasNoErrors();
            $this->assertSame(ReportStatus::Final, $this->workflow($module)->status);
        }
    }

    public function test_the_laporan_project_chain_is_koordinator_project_leader_team_leader_manager(): void
    {
        $chain = array_map(fn (array $s): array => [$s['sequence'], $s['caption'], $s['position']->value], ReportModule::Operasi->pengesahanSigners());

        $this->assertSame([[0, 'Disusun Oleh', 'Koordinator Operasi'], [1, 'Disetujui Oleh', 'Project Leader'], [2, 'Mengetahui', 'Team Leader Operasi'], [3, 'Mengetahui', 'Manager UL']], $chain);
        $this->assertSame([], ReportModule::Operasi->reportSigners());
        // The Laporan Pengusahaan chain is untouched.
        $this->assertSame([[2, 'Menyetujui', 'Team Leader Operasi'], [3, 'Mengesahkan', 'Manager UL']], array_map(fn (array $s): array => [$s['sequence'], $s['caption'], $s['position']->value], ReportModule::OperasiPengusahaan->pengesahanSigners()));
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

    private function saveDocument(string $module): void
    {
        $attributes = ['unit_id' => $this->unit->id, ...self::PERIOD, 'format' => 'html', 'content_html' => '<p>Laporan Pengusahaan</p>'];

        match ($module) {
            'operasi-pengusahaan' => OperasiReportDocument::query()->create($attributes + ['report_code' => 'pengusahaan', 'content_version' => 4]),
            'har-pengusahaan' => HarDocumentRecord::query()->create($attributes + ['type' => 'pengusahaan']),
            'k3-pengusahaan' => K3DocumentRecord::query()->create($attributes + ['type' => 'pengusahaan']),
        };
    }

    private function submit(string $module, bool $saved = false): void
    {
        if (! $saved) {
            $this->saveDocument($module);
        }
        $this->actingAs($this->koordinator[$module])->post(route('report-workflow.submit', $module), $this->target())->assertSessionHasNoErrors();
    }

    private function act(string $action, string $module, EmployeePosition $position): TestResponse
    {
        $payload = $action === 'reject' ? ['reason' => 'Data belum lengkap, mohon diperbaiki'] : [];

        return $this->actingAs($this->signers[$position->value])->post(route('report-workflow.'.$action, $module), $this->target() + $payload);
    }

    private function workflow(string $module): ?ReportWorkflow
    {
        return ReportWorkflow::query()->where('module', $module)->where('unit_id', $this->unit->id)->with(['steps', 'logs'])->first();
    }
}
