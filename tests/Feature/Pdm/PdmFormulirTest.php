<?php

namespace Tests\Feature\Pdm;

use App\Enums\EmployeePosition;
use App\Enums\ReportModule;
use App\Enums\RoleName;
use App\Http\Controllers\Pdm\FormulirHubController;
use App\Models\Employee;
use App\Models\HarAxialConrod;
use App\Models\HarBatteryVoltage;
use App\Models\HarDocumentRecord;
use App\Models\HarPrelubeTest;
use App\Models\HarVibration;
use App\Models\Machine;
use App\Models\PdmDocumentRecord;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\Har\HarAxialConrodPdfBuilder;
use App\Services\Har\HarVibrationPdfBuilder;
use App\Services\Reports\FormulirSignatureService;
use App\Services\Reports\ReportWorkflowService;
use App\Services\Reports\SignatureQrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The 13 technical formulir moved from Akses 2 — Pengusahaan HAR to the PdM
 * module (user, 2026-12-03, fase 1): /pdm/formulir/{slug}, pages
 * pdm/formulir/{slug}/index, opened with pdm.input.view and saved with
 * pdm.input.write — and by Pemeliharaan too (user, 2026-12-08). The Data Mesin
 * is the formulir's own editable copy of Master Mesin. The kop is static, the
 * signatories come from the unit's jabatan holders and the PDF is rendered
 * from the saved data.
 */
class PdmFormulirTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const SLUGS = [
        'prelube-test',
        'hydrotest',
        'timing-injection-pump',
        'crankshaft-deflection',
        'counter-weight',
        'axial-conrod',
        'clearance-valve',
        'combustion-pressure',
        'injector-pressure',
        'motor-current',
        'vibration',
        'lube-quality',
        'battery-voltage',
    ];

    private Unit $unit;

    private Machine $machine;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true]);
        $this->machine = Machine::factory()->create([
            'unit_id' => $this->unit->id,
            'name' => 'MIRRLEES #3',
            'merk' => 'MIRRLEES #3',
            'type' => 'ESL 16 MK 2',
            'serial_number' => '01-99-88',
            'capacity_kw' => 2.00,
            'engine_rpm' => 750,
            'is_active' => true,
        ]);
    }

    public function test_machine_identity_is_automatically_pulled_from_master_machine(): void
    {
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $query = ['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => '2026-09-10'];

        $this->actingAs($pdm)
            ->get(route('har.formulir-pemeliharaan.crankshaft-deflection.index', $query))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('form.brand', 'MIRRLEES #3')
                ->where('form.model_type', 'ESL 16 MK 2')
                ->where('form.serial_number', '01-99-88')
                ->where('form.machine_number', '3')
                ->where('form.installed_power', '2.00')
                ->where('form.capable_power', '1.80')
                ->where('form.rpm', '750')
            );
    }

    public function test_every_formulir_opens_saves_and_prints_for_the_koordinator_pdm(): void
    {
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $query = ['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => '2026-09-10'];

        foreach (self::SLUGS as $slug) {
            $form = null;

            $this->actingAs($pdm)->get(route(FormulirHubController::routePrefix($slug).".{$slug}.index", $query))
                ->assertOk()
                ->assertInertia(function (AssertableInertia $page) use ($slug, &$form): void {
                    $page->component("pdm/formulir/{$slug}/index")
                        ->where('can_write', true)
                        ->where('has_saved', false)
                        ->has('document.number')
                        ->has('signatories', 3);
                    $form = $page->toArray()['props']['form'];
                });

            // The foto sampel pelumas is required (user, 2026-12-28).
            $photo = $slug === 'lube-quality' ? ['photo' => UploadedFile::fake()->image('sampel.jpg')] : [];
            if ($photo !== []) {
                $this->actingAs($pdm)->post(route(FormulirHubController::routePrefix($slug).".{$slug}.store"), [...$query, ...$form])
                    ->assertSessionHasErrors(['photo' => 'Foto eviden wajib diunggah.']);
            }

            // The page's own form posted back as-is saves the record.
            $this->actingAs($pdm)->post(route(FormulirHubController::routePrefix($slug).".{$slug}.store"), [...$query, ...$form, ...$photo])
                ->assertSessionHasNoErrors()
                ->assertRedirect(route(FormulirHubController::routePrefix($slug).".{$slug}.index", $query));

            $this->actingAs($pdm)->get(route(FormulirHubController::routePrefix($slug).".{$slug}.index", $query))
                ->assertInertia(fn (AssertableInertia $page) => $page->where('has_saved', true)->has('history', 1));

            $this->actingAs($pdm)->get(route(FormulirHubController::routePrefix($slug).".{$slug}.pdf", $query))
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
        }
    }

    public function test_saving_fills_the_static_kop_and_the_units_signatories(): void
    {
        $tlEmployee = Employee::factory()->forUnit($this->unit)->create(['position' => EmployeePosition::TeamLeaderPemeliharaan->value, 'name' => 'Budi TL']);
        $staf = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $stafEmployee = Employee::factory()->forUnit($this->unit)->create(['position' => 'Staf Pemeliharaan', 'name' => 'Sari Staf']);

        $this->actingAs($staf)->post(route('har.formulir-pemeliharaan.prelube-test.store'), [
            'unit_id' => $this->unit->id,
            'machine_id' => $this->machine->id,
            'test_date' => '2026-09-10',
            'cylinders_count' => 2,
            'checklist_items' => [
                ['cylinder' => 1, 'camshaft' => 'v', 'conrod' => 'v', 'piston' => 'X', 'rocker_arm' => 'v', 'notes' => 'Piston aus'],
                ['cylinder' => 2, 'camshaft' => 'v', 'conrod' => 'v', 'piston' => 'v', 'rocker_arm' => 'v', 'notes' => ''],
            ],
            'notes' => 'Catatan uji',
            // Kop & signatory fields are not editable: they are ignored.
            'document_number' => 'DIUBAH',
            'tl_har_name' => 'Nama Palsu',
        ])->assertSessionHasNoErrors();

        $record = HarPrelubeTest::query()->sole();
        $this->assertSame('FMKD-314-10.3.3.a-B12', $record->document_number);
        $this->assertSame($tlEmployee->id, $record->tl_har_id);
        $this->assertNull($record->tl_har_name);
        $this->assertSame($stafEmployee->id, $record->staff_har_id);
        $this->assertSame('form', $record->format);
        $this->assertSame('X', $record->checklist_items[0]['piston']);

        $this->actingAs($staf)->get(route('har.formulir-pemeliharaan.prelube-test.index', ['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => '2026-09-10']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('signatories.1.name', 'Budi TL')
                ->where('signatories.2.name', 'Sari Staf')
                ->where('form.cylinders_count', 2));
    }

    public function test_computed_values_are_recalculated_on_save(): void
    {
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $base = ['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => '2026-09-10'];

        $this->actingAs($pdm)->post(route('har.formulir-pemeliharaan.battery-voltage.store'), [
            ...$base,
            'cells_24v' => [['cell' => 1, 'voltage' => '2,10'], ['cell' => 2, 'voltage' => '2,30']],
            'cells_110v' => [['cell' => 1, 'voltage' => '1.9']],
            'charging_conditions' => [['mode' => 'FLOATING', 'item' => 'Rectifier', 'cond_24v' => 'OK', 'cond_110v' => 'OK', 'notes' => '']],
            'summary_24v' => ['max' => '99', 'min' => '99', 'total' => '99'],
        ])->assertSessionHasNoErrors();

        $battery = HarBatteryVoltage::query()->sole();
        $this->assertNotSame('99', $battery->summary_24v['max']);
        $this->assertNotSame('', $battery->summary_24v['total']);

        $this->actingAs($pdm)->post(route('pdm.formulir.vibration.store'), [
            ...$base,
            'measurements' => [['point' => 'A1', 'v_max' => '2', 'v_min' => '1', 'v_avg' => '9', 'h_max' => '', 'h_min' => '', 'h_avg' => '9', 'notes' => '']],
        ])->assertSessionHasNoErrors();

        $row = HarVibration::query()->sole()->measurements[0];
        $this->assertNotSame('9', $row['v_avg']);
        $this->assertSame('', $row['h_avg']);
    }

    public function test_the_formulir_moved_from_pemeliharaan_to_pdm(): void
    {
        $query = ['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => '2026-09-10'];

        // The HAR routes are gone; old links redirect to the PdM pages.
        foreach (['index', 'store', 'pdf', 'destroy'] as $action) {
            $this->assertFalse(app('router')->has("har.pengusahaan.prelube-test.{$action}"));
        }

        // The Koordinator PdM opens the hub; the Manager UL still prints the PDF (pdm.laporan.view).
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $this->actingAs($pdm)->get('/har/pengusahaan/prelube-test')->assertRedirect('/har/formulir-pemeliharaan/prelube-test');
        $this->actingAs($pdm)->get(route('pdm.formulir.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('pdm/formulir/index'));

        $serviceUnit = ServiceUnit::factory()->create();
        $this->unit->update(['service_unit_id' => $serviceUnit->id]);
        $manager = $this->userWithRole(RoleName::ManagerUl, $serviceUnit);
        $this->actingAs($manager)->get(route('har.formulir-pemeliharaan.prelube-test.pdf', $query))->assertOk();
        // Manager UL reads it through har.pengusahaan.view (user, 2026-12-08), without saving.
        $this->actingAs($manager)->get(route('har.formulir-pemeliharaan.prelube-test.index', $query))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('can_write', false));
    }

    public function test_pemeliharaan_opens_and_saves_every_formulir_too(): void
    {
        $query = ['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => '2026-09-10'];

        // Akses 1 (Koordinator), Akses 2 (TL, TL Ophar & Staf) and the Harmes / Harlist field staff (user, 2026-12-08 & 2026-12-30).
        foreach ([RoleName::KoordinatorPemeliharaan, RoleName::TeamLeaderPemeliharaan, RoleName::TeamLeaderOphar, RoleName::StafPemeliharaan, RoleName::Harmes, RoleName::Harlist] as $role) {
            $user = $this->userWithRole($role, $this->unit);
            $this->actingAs($user)->get(route('pdm.formulir.index'))->assertOk();

            foreach (self::SLUGS as $slug) {
                $this->actingAs($user)->get(route(FormulirHubController::routePrefix($slug).".{$slug}.index", $query))
                    ->assertOk()
                    ->assertInertia(fn (AssertableInertia $page) => $page->where('can_write', true));
            }
        }

        $staf = $this->userWithRole(RoleName::StafPemeliharaan, $this->unit);
        $this->actingAs($staf)->post(route('har.formulir-pemeliharaan.prelube-test.store'), [
            ...$query,
            'cylinders_count' => 1,
            'checklist_items' => [['cylinder' => 1, 'camshaft' => 'v', 'conrod' => 'v', 'piston' => 'v', 'rocker_arm' => 'v', 'notes' => '']],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, HarPrelubeTest::query()->count());

        // Harmes & Harlist can also save and export PDF on the PdM formulirs (vibration, combustion-pressure, lube-quality).
        foreach ([RoleName::Harmes, RoleName::Harlist] as $role) {
            $field = $this->userWithRole($role, $this->unit);
            foreach (['vibration', 'combustion-pressure', 'lube-quality'] as $slug) {
                $form = null;
                $this->actingAs($field)->get(route("pdm.formulir.{$slug}.index", $query))
                    ->assertOk()
                    ->assertInertia(function (AssertableInertia $page) use (&$form): void {
                        $page->where('can_write', true);
                        $form = $page->toArray()['props']['form'];
                    });

                $photo = $slug === 'lube-quality' ? ['photo' => UploadedFile::fake()->image('sampel.jpg')] : [];
                $this->actingAs($field)->post(route("pdm.formulir.{$slug}.store"), [...$query, ...$form, ...$photo])
                    ->assertSessionHasNoErrors();

                $this->actingAs($field)->get(route("pdm.formulir.{$slug}.pdf", $query))
                    ->assertOk()
                    ->assertHeader('Content-Type', 'application/pdf');
            }
        }

        // A record saved from Pemeliharaan is the same PdM record.
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $this->actingAs($pdm)->get(route('har.formulir-pemeliharaan.prelube-test.index', $query))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('has_saved', true));
    }

    public function test_the_upper_pemeliharaan_roles_only_read_the_formulir(): void
    {
        $query = ['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => '2026-09-10'];
        $asman = $this->userWithRole(RoleName::AsmanPemeliharaan, $this->unit);

        $this->actingAs($asman)->get(route('har.formulir-pemeliharaan.prelube-test.index', $query))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('can_write', false));
        $this->actingAs($asman)->post(route('har.formulir-pemeliharaan.prelube-test.store'), $query)->assertForbidden();
    }

    public function test_roles_outside_pdm_and_pemeliharaan_cannot_open_the_formulir(): void
    {
        $query = ['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => '2026-09-10'];

        foreach ([RoleName::KoordinatorK3, RoleName::Operator] as $role) {
            $user = $this->userWithRole($role, $this->unit);
            $this->actingAs($user)->get(route('pdm.formulir.index'))->assertForbidden();
            $this->actingAs($user)->get(route('har.formulir-pemeliharaan.prelube-test.index', $query))->assertForbidden();
            $this->actingAs($user)->post(route('har.formulir-pemeliharaan.prelube-test.store'), $query)->assertForbidden();
        }
    }

    public function test_the_machine_data_is_edited_in_the_formulir_only_never_in_master_mesin(): void
    {
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $query = ['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => '2026-09-10'];

        foreach (self::SLUGS as $slug) {
            $form = null;
            $this->actingAs($pdm)->get(route(FormulirHubController::routePrefix($slug).".{$slug}.index", $query))
                ->assertInertia(function (AssertableInertia $page) use (&$form): void {
                    $form = $page->toArray()['props']['form'];
                });

            $edited = array_intersect_key([
                'brand' => 'MERK FORMULIR',
                'model_type' => 'TYPE FORMULIR',
                'serial_number' => 'SN-FORMULIR',
                'machine_number' => '9',
                'installed_power' => '1234',
                'capable_power' => '1000',
                'rpm' => '500',
                'unit_sentral' => 'SENTRAL FORMULIR',
                'machine_name' => 'MESIN FORMULIR',
            ], $form);
            $this->assertNotEmpty($edited, "{$slug} has no Data Mesin field");

            $this->actingAs($pdm)->post(route(FormulirHubController::routePrefix($slug).".{$slug}.store"), [...$query, ...$form, ...$edited, ...($slug === 'lube-quality' ? ['photo' => UploadedFile::fake()->image('sampel.jpg')] : [])])
                ->assertSessionHasNoErrors();

            // The edited values come back on the page and in the PDF data …
            $this->actingAs($pdm)->get(route(FormulirHubController::routePrefix($slug).".{$slug}.index", $query))
                ->assertInertia(function (AssertableInertia $page) use ($edited, $slug): void {
                    foreach ($edited as $key => $value) {
                        $this->assertSame($value, (string) $page->toArray()['props']['form'][$key], "{$slug}.{$key}");
                    }
                });
        }

        // … while Master Mesin keeps its own values.
        $this->machine->refresh();
        $this->assertSame('MIRRLEES #3', $this->machine->merk);
        $this->assertSame('ESL 16 MK 2', $this->machine->type);
        $this->assertSame('01-99-88', $this->machine->serial_number);
        $this->assertSame(750, (int) $this->machine->engine_rpm);
    }

    public function test_a_cleared_machine_field_falls_back_to_master_mesin(): void
    {
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $query = ['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => '2026-09-10'];

        $this->actingAs($pdm)->post(route('har.formulir-pemeliharaan.prelube-test.store'), [
            ...$query,
            'brand' => '',
            'model_type' => 'TYPE FORMULIR',
            'cylinders_count' => 1,
            'checklist_items' => [['cylinder' => 1]],
        ])->assertSessionHasNoErrors();

        $this->actingAs($pdm)->get(route('har.formulir-pemeliharaan.prelube-test.index', $query))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('form.brand', 'MIRRLEES #3')
                ->where('form.model_type', 'TYPE FORMULIR'));
    }

    public function test_a_saved_formulir_can_be_deleted_by_the_koordinator_pdm(): void
    {
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $record = HarPrelubeTest::query()->create([
            'unit_id' => $this->unit->id,
            'machine_id' => $this->machine->id,
            'test_date' => '2026-09-10',
            'cylinders_count' => 1,
            'checklist_items' => [['cylinder' => 1]],
        ]);

        $this->actingAs($pdm)->delete(route('har.formulir-pemeliharaan.prelube-test.destroy', $record->id))->assertRedirect();
        $this->assertModelMissing($record);
    }

    /** Formulir Pemeliharaan vs Formulir PdM (user, 2026-12-11): own hubs & URLs, old links redirect. */
    public function test_the_pemeliharaan_formulir_live_under_har_and_the_pdm_menu_keeps_three(): void
    {
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $query = ['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => '2026-09-10'];

        $this->assertSame(['combustion-pressure', 'vibration', 'lube-quality'], array_keys(FormulirHubController::pdmControllers()));
        $this->assertCount(10, FormulirHubController::harControllers());

        $this->actingAs($pdm)->get(route('har.formulir-pemeliharaan.index'))
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('pdm/formulir/index')->where('scope', 'har'));
        $this->actingAs($pdm)->get(route('pdm.formulir.index'))
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('scope', 'pdm'));

        $this->assertStringContainsString('/har/formulir-pemeliharaan/hydrotest', route('har.formulir-pemeliharaan.hydrotest.index'));
        $this->actingAs($pdm)->get('/pdm/formulir/hydrotest?'.http_build_query($query))
            ->assertRedirect(route('har.formulir-pemeliharaan.hydrotest.index', $query));
        $this->actingAs($pdm)->get('/pdm/formulir/hydrotest/pdf?'.http_build_query($query))
            ->assertRedirect(route('har.formulir-pemeliharaan.hydrotest.pdf', $query));
        $this->actingAs($pdm)->get(route('har.formulir-pemeliharaan.hydrotest.index', $query))
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('pdf_url', fn (string $url) => str_contains($url, '/har/formulir-pemeliharaan/hydrotest/pdf')));
        $this->actingAs($pdm)->get(route('pdm.formulir.vibration.index', $query))->assertOk();
        $this->assertFalse(Route::has('pdm.formulir.hydrotest.index'));
    }

    public function test_standalone_formulir_pdf_uses_creator_qr_and_workflow_approval_instead_of_master_signature_or_static_stamp(): void
    {
        $sigPath = UploadedFile::fake()->image('ttd-pegawai.png', 100, 50)->store('signatures', 'public');
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        Employee::factory()->forUnit($this->unit)->create([
            'user_id' => $pdm->id,
            'name' => 'Pembuat Form Uji',
            'position' => EmployeePosition::KoordinatorPdm->value,
            'is_active' => true,
            'signature_path' => $sigPath,
        ]);

        $koordinatorHar = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);
        Employee::factory()->forUnit($this->unit)->create([
            'user_id' => $koordinatorHar->id,
            'name' => 'Koordinator HAR Uji',
            'position' => EmployeePosition::KoordinatorPemeliharaan->value,
            'is_active' => true,
            'signature_path' => $sigPath,
        ]);

        $pl = $this->userWithRole(RoleName::ProjectLeaderOperasi, $this->unit);
        Employee::factory()->forUnit($this->unit)->create([
            'user_id' => $pl->id,
            'name' => 'Project Leader Uji',
            'position' => EmployeePosition::ProjectLeader->value,
            'is_active' => true,
            'signature_path' => $sigPath,
        ]);

        $tl = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $this->unit);
        Employee::factory()->forUnit($this->unit)->create([
            'user_id' => $tl->id,
            'name' => 'TL Har Uji',
            'position' => EmployeePosition::TeamLeaderPemeliharaan->value,
            'is_active' => true,
            'signature_path' => $sigPath,
        ]);

        $ul = $this->unit->serviceUnit ?? ServiceUnit::factory()->create();
        if ($this->unit->service_unit_id === null) {
            $this->unit->forceFill(['service_unit_id' => $ul->id])->save();
        }
        $manager = $this->userWithRole(RoleName::ManagerUl, $ul);
        Employee::factory()->create([
            'unit_id' => null,
            'service_unit_id' => $ul->id,
            'user_id' => $manager->id,
            'name' => 'Manager UL Uji',
            'position' => EmployeePosition::ManagerUl->value,
            'is_active' => true,
            'signature_path' => $sigPath,
        ]);

        $axial = HarAxialConrod::query()->create([
            'unit_id' => $this->unit->id,
            'machine_id' => $this->machine->id,
            'test_date' => '2026-09-10',
            'cylinders_count' => 2,
            'measurements' => [['cylinder' => 1], ['cylinder' => 2]],
            'created_by' => $pdm->id,
        ]);
        $vibration = HarVibration::query()->create([
            'unit_id' => $this->unit->id,
            'machine_id' => $this->machine->id,
            'test_date' => '2026-09-10',
            'measurements' => [['pos' => 1, 'point' => 'A1', 'v_max' => '1,5', 'v_min' => '1,2', 'v_avg' => '1,35']],
            'created_by' => $pdm->id,
        ]);

        $sigService = app(FormulirSignatureService::class);

        // Before report approval: creator QR is auto-signed; TL & Manager slots are empty; no master signature / static stamp.
        foreach ([
            ['axial-conrod', $axial, HarAxialConrodPdfBuilder::class],
            ['vibration', $vibration, HarVibrationPdfBuilder::class],
        ] as [$slug, $record, $builderClass]) {
            $builder = app($builderClass);
            $data = $builder->buildData($this->unit, $this->machine, $record->toArray());
            $sig = $sigService->forTechnicalFormulir($slug, $record, $this->unit, 9, 2026, module: null, inlineQr: true);
            $data['signature_marks'] = $sig['marks'];
            $html = $builder->renderHtml($data);

            $this->assertStringNotContainsString($sigPath, $html);
            $this->assertStringNotContainsString('suryadi_stamp', $html);
            $this->assertStringNotContainsString('suryadi_sig', $html);
            $this->assertStringContainsString('data:image/png;base64,', (string) $sig['marks']['creator']['qr']);
            $this->assertNull($sig['marks']['tl']['qr']);
            $this->assertNull($sig['marks']['manager']['qr']);
        }

        // Verify standalone PDF routes return valid PDFs.
        $query = ['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => '2026-09-10'];
        $this->actingAs($pdm)->get(route('har.formulir-pemeliharaan.axial-conrod.pdf', $query))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($pdm)->get(route('pdm.formulir.vibration.pdf', $query))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        // Verify QR PNG endpoint returns 200 image/png with valid token and 404 when tampered.
        $qrService = app(SignatureQrService::class);
        $ref = $qrService->formulirCreatorRef('axc', $axial->id);
        $token = $qrService->tokenForRef($ref, $axial->id);
        $this->get(route('signature.qr', ['ref' => $ref, 'token' => $token]))
            ->assertOk()->assertHeader('content-type', 'image/png');
        $this->get(route('signature.qr', ['ref' => $ref, 'token' => 'tampered']))
            ->assertNotFound();

        // Approve HarPengusahaan workflow for axial-conrod & Pdm workflow for vibration.
        HarDocumentRecord::query()->create([
            'unit_id' => $this->unit->id,
            'type' => 'pengusahaan',
            'year' => 2026,
            'month' => 9,
            'format' => 'html',
            'content_html' => '<p>Test</p>',
            'content_version' => 12,
        ]);
        PdmDocumentRecord::query()->create([
            'unit_id' => $this->unit->id,
            'type' => 'bulanan',
            'year' => 2026,
            'month' => 9,
            'format' => 'html',
            'content_html' => '<p>Test</p>',
            'content_version' => 13,
        ]);

        $workflows = app(ReportWorkflowService::class);
        $harWf = $workflows->submit($koordinatorHar, ReportModule::HarPengusahaan, $this->unit, 9, 2026);
        $harWf = $workflows->approve($tl, $harWf);
        $workflows->ratify($manager, $harWf);

        $pdmWf = $workflows->submit($pdm, ReportModule::Pdm, $this->unit, 9, 2026);
        $pdmWf = $workflows->verify($pl, $pdmWf);
        $pdmWf = $workflows->approve($tl, $pdmWf);
        $workflows->ratify($manager, $pdmWf);

        $freshSigService = app(FormulirSignatureService::class);
        foreach ([
            ['axial-conrod', $axial],
            ['vibration', $vibration],
        ] as [$slug, $record]) {
            $sigAfter = $freshSigService->forTechnicalFormulir($slug, $record, $this->unit, 9, 2026, module: null, inlineQr: true);
            $this->assertStringStartsWith('data:image/png;base64,', (string) $sigAfter['marks']['tl']['qr']);
            $this->assertStringStartsWith('data:image/png;base64,', (string) $sigAfter['marks']['manager']['qr']);
            $this->assertStringStartsWith('data:image/png;base64,', (string) $sigAfter['marks']['creator']['qr']);
        }
    }
}
