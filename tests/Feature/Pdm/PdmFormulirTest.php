<?php

namespace Tests\Feature\Pdm;

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\HarBatteryVoltage;
use App\Models\HarPrelubeTest;
use App\Models\HarVibration;
use App\Models\Machine;
use App\Models\ServiceUnit;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The 13 technical formulir moved from Akses 2 — Pengusahaan HAR to the PdM
 * module (user, 2026-12-03, fase 1): /pdm/formulir/{slug}, pages
 * pdm/formulir/{slug}/index, opened with pdm.input.view and saved with
 * pdm.input.write. The kop is static, the signatories come from the unit's
 * jabatan holders and the PDF is rendered from the saved data.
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
            ->get(route('pdm.formulir.crankshaft-deflection.index', $query))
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

            $this->actingAs($pdm)->get(route("pdm.formulir.{$slug}.index", $query))
                ->assertOk()
                ->assertInertia(function (AssertableInertia $page) use ($slug, &$form): void {
                    $page->component("pdm/formulir/{$slug}/index")
                        ->where('can_write', true)
                        ->where('has_saved', false)
                        ->has('document.number')
                        ->has('signatories', 3);
                    $form = $page->toArray()['props']['form'];
                });

            // The page's own form posted back as-is saves the record.
            $this->actingAs($pdm)->post(route("pdm.formulir.{$slug}.store"), [...$query, ...$form])
                ->assertSessionHasNoErrors()
                ->assertRedirect(route("pdm.formulir.{$slug}.index", $query));

            $this->actingAs($pdm)->get(route("pdm.formulir.{$slug}.index", $query))
                ->assertInertia(fn (AssertableInertia $page) => $page->where('has_saved', true)->has('history', 1));

            $this->actingAs($pdm)->get(route("pdm.formulir.{$slug}.pdf", $query))
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
        }
    }

    public function test_saving_fills_the_static_kop_and_the_units_signatories(): void
    {
        $tlEmployee = Employee::factory()->forUnit($this->unit)->create(['position' => EmployeePosition::TeamLeaderPemeliharaan->value, 'name' => 'Budi TL']);
        $staf = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $stafEmployee = Employee::factory()->forUnit($this->unit)->create(['position' => 'Staf Pemeliharaan', 'name' => 'Sari Staf']);

        $this->actingAs($staf)->post(route('pdm.formulir.prelube-test.store'), [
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

        $this->actingAs($staf)->get(route('pdm.formulir.prelube-test.index', ['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => '2026-09-10']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('signatories.1.name', 'Budi TL')
                ->where('signatories.2.name', 'Sari Staf')
                ->where('form.cylinders_count', 2));
    }

    public function test_computed_values_are_recalculated_on_save(): void
    {
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $base = ['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => '2026-09-10'];

        $this->actingAs($pdm)->post(route('pdm.formulir.battery-voltage.store'), [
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

        // TL & Staf Pemeliharaan and the Harmes no longer open them.
        foreach ([RoleName::TeamLeaderPemeliharaan, RoleName::StafPemeliharaan, RoleName::KoordinatorPemeliharaan, RoleName::Harmes] as $role) {
            $user = $this->userWithRole($role, $this->unit);
            $this->actingAs($user)->get(route('pdm.formulir.index'))->assertForbidden();
            $this->actingAs($user)->get(route('pdm.formulir.prelube-test.index', $query))->assertForbidden();
            $this->actingAs($user)->post(route('pdm.formulir.prelube-test.store'), $query)->assertForbidden();
        }

        // The Koordinator PdM opens the hub; the Manager UL still prints the PDF (pdm.laporan.view).
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $this->actingAs($pdm)->get('/har/pengusahaan/prelube-test')->assertRedirect('/pdm/formulir/prelube-test');
        $this->actingAs($pdm)->get(route('pdm.formulir.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('pdm/formulir/index'));

        $serviceUnit = ServiceUnit::factory()->create();
        $this->unit->update(['service_unit_id' => $serviceUnit->id]);
        $manager = $this->userWithRole(RoleName::ManagerUl, $serviceUnit);
        $this->actingAs($manager)->get(route('pdm.formulir.prelube-test.pdf', $query))->assertOk();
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

        $this->actingAs($pdm)->delete(route('pdm.formulir.prelube-test.destroy', $record->id))->assertRedirect();
        $this->assertModelMissing($record);
    }
}
