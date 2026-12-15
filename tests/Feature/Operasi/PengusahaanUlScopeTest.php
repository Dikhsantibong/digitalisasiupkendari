<?php

namespace Tests\Feature\Operasi;

use App\Enums\FuelType;
use App\Enums\JamMesinJenis;
use App\Enums\RoleName;
use App\Enums\StatusCodeCategory;
use App\Enums\TankFuelType;
use App\Models\DailyEngineReport;
use App\Models\FuelTank;
use App\Models\Machine;
use App\Models\OperasiJamMesin;
use App\Models\OperasiMesinHarian;
use App\Models\OperasiPemakaianBbm;
use App\Models\OperasiStandMeter;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\UnitStatusCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\Concerns\RecordsLogsheetLoad;
use Tests\TestCase;

/**
 * Verifies that every Akses Pengusahaan Operasi page exposes a UL-only filter,
 * combines data across all active units in the UL, cleans up superseded
 * sibling singleton rows on save, allows sub-unit users to manage their UL,
 * and rejects cross-UL writes with 403.
 */
class PengusahaanUlScopeTest extends TestCase
{
    use InteractsWithAccessControl, RecordsLogsheetLoad, RefreshDatabase;

    private ServiceUnit $ul;

    private ServiceUnit $foreignUl;

    private Unit $unitA;

    private Unit $unitB;

    private Unit $foreignUnit;

    private Machine $machineA;

    private Machine $machineB;

    private Machine $foreignMachine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $this->ul = ServiceUnit::factory()->create(['name' => 'UL PLTD Test']);
        $this->foreignUl = ServiceUnit::factory()->create(['name' => 'UL PLTD Lain']);

        $this->unitA = Unit::factory()->forServiceUnit($this->ul)->create(['name' => 'PLTD Unit A', 'is_active' => true]);
        $this->unitB = Unit::factory()->forServiceUnit($this->ul)->create(['name' => 'PLTD Unit B', 'is_active' => true]);
        $this->foreignUnit = Unit::factory()->forServiceUnit($this->foreignUl)->create(['name' => 'PLTD Foreign', 'is_active' => true]);

        $this->machineA = Machine::factory()->forUnit($this->unitA)->create(['name' => 'MESIN A1', 'fuel_type' => FuelType::HsdOnly, 'is_active' => true]);
        $this->machineB = Machine::factory()->forUnit($this->unitB)->create(['name' => 'MESIN B1', 'fuel_type' => FuelType::HsdOnly, 'is_active' => true]);
        $this->foreignMachine = Machine::factory()->forUnit($this->foreignUnit)->create(['name' => 'MESIN FOREIGN', 'fuel_type' => FuelType::HsdOnly, 'is_active' => true]);

        FuelTank::factory()->forUnit($this->unitA)->create(['fuel_type' => TankFuelType::Hsd, 'capacity_liter' => 10000, 'is_active' => true]);
    }

    public function test_dropdown_only_lists_ul_and_combines_machines_and_data_across_units(): void
    {
        // Multi-unit user (Super Admin) must still only see 1 entry per UL in `units`, never per sub-unit.
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $tlUnitB = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unitB);

        // Seed legacy per-unit rows on both Unit A and Unit B.
        $this->logsheetLoad($this->machineA, '2026-09-01', [1100]);
        $this->logsheetLoad($this->machineB, '2026-09-01', [950]);

        OperasiJamMesin::query()->create([
            'unit_id' => $this->unitA->id,
            'jenis' => JamMesinJenis::Operasi,
            'month' => 9,
            'year' => 2026,
            'readings' => [$this->machineA->id => [2 => 10.0]],
            'totals_by_machine' => [$this->machineA->id => 10.0],
            'grand_total' => 10.0,
        ]);
        OperasiJamMesin::query()->create([
            'unit_id' => $this->unitB->id,
            'jenis' => JamMesinJenis::Operasi,
            'month' => 9,
            'year' => 2026,
            'readings' => [$this->machineB->id => [2 => 14.0]],
            'totals_by_machine' => [$this->machineB->id => 14.0],
            'grand_total' => 14.0,
        ]);

        // 1. Super Admin sees 1 option per UL (2 ULs), NOT 3 individual units.
        $this->actingAs($superAdmin)->get(route('operasi.pengusahaan.jam-pembangkit.index', [
            'unit_id' => $this->unitB->id,
            'month' => 9,
            'year' => 2026,
        ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('units', 2)
                ->where('filters.unit_id', $this->unitA->id)
                ->where('unit.name', 'UL PLTD Test')
                ->where('machines', fn ($list): bool => collect($list)->pluck('id')->all() === [$this->machineA->id, $this->machineB->id])
                ->where("readings.operasi.{$this->machineA->id}.2", 10)
                ->where("readings.operasi.{$this->machineB->id}.2", 14));

        // 2. Sub-unit TL on Unit B sees combined UL data across Unit A and Unit B.
        $this->actingAs($tlUnitB)->get(route('operasi.pengusahaan.beban-tinggi.index', [
            'month' => 9,
            'year' => 2026,
        ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('units', 1)
                ->where('units.0.id', $this->unitA->id)
                ->where('units.0.name', 'UL PLTD Test')
                ->where("readings.{$this->machineA->id}.1", 1100)
                ->where("readings.{$this->machineB->id}.1", 950));

        // 3. Pemakaian BBM, Stand Meter, Stand kWh, Star-Stop all expose combined UL machines.
        foreach ([
            'operasi.pengusahaan.pemakaian-bbm.index',
            'operasi.pengusahaan.stand-meter.index',
            'operasi.pengusahaan.stand-kwh.index',
        ] as $route) {
            $this->actingAs($tlUnitB)->get(route($route, ['month' => 9, 'year' => 2026]))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->has('units', 1)
                    ->where('filters.unit_id', $this->unitA->id));
        }

        // Legacy Stand Flow Meter records across Unit A and Unit B merge cleanly by day (`tgl`).
        OperasiStandMeter::query()->create([
            'unit_id' => $this->unitA->id,
            'fuel_name' => 'HSD',
            'month' => 9,
            'year' => 2026,
            'machine_parameters' => [['id' => $this->machineA->id, 'name' => $this->machineA->name, 'stand_awal_bln_lalu' => 0, 'faktor_koreksi' => 1, 'faktor_kali' => 1]],
            'readings' => [['tgl' => 1, 'machines' => [$this->machineA->id => ['machine_id' => $this->machineA->id, 'awal' => 0, 'akhir' => 100, 'pemakaian' => 100]], 'adm' => 100, 'real' => 100, 'selisih' => 0]],
            'totals' => ['machines' => [$this->machineA->id => ['awal' => 0, 'akhir' => 100, 'pemakaian' => 100]], 'adm' => 100, 'real' => 100, 'selisih' => 0],
        ]);
        OperasiStandMeter::query()->create([
            'unit_id' => $this->unitB->id,
            'fuel_name' => 'HSD',
            'month' => 9,
            'year' => 2026,
            'machine_parameters' => [['id' => $this->machineB->id, 'name' => $this->machineB->name, 'stand_awal_bln_lalu' => 0, 'faktor_koreksi' => 1, 'faktor_kali' => 1]],
            'readings' => [['tgl' => 1, 'machines' => [$this->machineB->id => ['machine_id' => $this->machineB->id, 'awal' => 0, 'akhir' => 50, 'pemakaian' => 50]], 'adm' => 50, 'real' => 50, 'selisih' => 0]],
            'totals' => ['machines' => [$this->machineB->id => ['awal' => 0, 'akhir' => 50, 'pemakaian' => 50]], 'adm' => 50, 'real' => 50, 'selisih' => 0],
        ]);

        $this->actingAs($tlUnitB)->get(route('operasi.pengusahaan.stand-meter.index', ['month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('readings', 30)
                ->where('readings.0.adm', 150)
                ->where('readings.0.real', 150)
                ->where('totals.adm', 150));
    }

    public function test_saving_ul_data_cleans_legacy_sibling_rows_and_preserves_entity_unit_ids(): void
    {
        $tlUnitB = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unitB);

        OperasiPemakaianBbm::query()->create([
            'unit_id' => $this->unitB->id,
            'month' => 9,
            'year' => 2026,
            'raw_readings' => ["HSD_{$this->machineB->id}" => [1 => 50]],
            'totals_by_fuel' => ['HSD' => 50],
            'totals_by_machine' => ["HSD_{$this->machineB->id}" => 50],
            'grand_total_liter' => 50,
        ]);

        // Saving combined UL Pemakaian BBM consolidates onto induk and removes Unit B's legacy row.
        $this->actingAs($tlUnitB)->post(route('operasi.pengusahaan.pemakaian-bbm.store'), [
            'unit_id' => $this->unitA->id,
            'month' => 9,
            'year' => 2026,
            'readings' => [
                "HSD_{$this->machineA->id}" => [1 => 120],
                "HSD_{$this->machineB->id}" => [1 => 80],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1, OperasiPemakaianBbm::query()->where('month', 9)->where('year', 2026)->count());
        $bbm = OperasiPemakaianBbm::query()->sole();
        $this->assertSame($this->unitA->id, $bbm->unit_id);
        $this->assertSame('200.00', $bbm->grand_total_liter);

        // Entity-keyed Stand kWh and Star-Stop save each machine's true unit_id cleanly.
        $this->actingAs($tlUnitB)->post(route('operasi.pengusahaan.stand-kwh.store'), [
            'unit_id' => $this->unitA->id,
            'month' => 9,
            'year' => 2026,
            'stands' => [
                $this->machineB->id => [1 => ['produksi' => 500, 'ps' => 20]],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $daily = DailyEngineReport::query()->where('engine_id', $this->machineB->id)->sole();
        $this->assertSame($this->unitB->id, $daily->unit_id);

        $status = UnitStatusCode::factory()->create(['category' => StatusCodeCategory::Operasi, 'is_active' => true]);
        $this->actingAs($tlUnitB)->post(route('operasi.pengusahaan.star-stop.store'), [
            'unit_id' => $this->unitA->id,
            'engine_id' => $this->machineB->id,
            'status_code_id' => $status->id,
            'report_date' => '2026-09-02',
            'start_datetime' => '2026-09-02 08:00:00',
            'stop_datetime' => '2026-09-02 12:00:00',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('engine_status_logs', [
            'unit_id' => $this->unitB->id,
            'engine_id' => $this->machineB->id,
        ]);

        // Writing to a foreign UL is forbidden.
        $this->actingAs($tlUnitB)->post(route('operasi.pengusahaan.beban-tinggi.store'), [
            'unit_id' => $this->foreignUnit->id,
            'month' => 9,
            'year' => 2026,
            'readings' => [$this->foreignMachine->id => [1 => 100]],
        ])->assertForbidden();
        $this->assertSame(0, OperasiMesinHarian::query()->where('unit_id', $this->foreignUnit->id)->count());
    }
}
