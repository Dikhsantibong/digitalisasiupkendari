<?php

namespace Tests\Feature\Operasi;

use App\Enums\RoleName;
use App\Enums\TankFuelType;
use App\Models\BbmType;
use App\Models\FuelTank;
use App\Models\Unit;
use App\Services\Master\UnitMasterImportService;
use App\Services\Operasi\UnitFuelTypes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class BbmTypePerUnitTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_bbm_types_master_filters_by_unit_and_isolates_crud_per_unit(): void
    {
        $this->seedAccessControl();

        $poasia = Unit::factory()->create(['name' => 'PLTD Poasia']);
        $wuaWua = Unit::factory()->create(['name' => 'PLTD Wua-Wua']);

        $poasiaBbm = BbmType::factory()->forUnit($poasia)->create([
            'code' => 'B50',
            'name' => 'Biosolar B50 Poasia',
            'sort_order' => 1,
        ]);
        $wuaBbm = BbmType::factory()->forUnit($wuaWua)->create([
            'code' => 'HSD',
            'name' => 'HSD Wua-Wua',
            'sort_order' => 1,
        ]);

        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($superAdmin)
            ->get(route('operasi.master.index', ['resource' => 'bbm-types', 'unit_id' => $wuaWua->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('operasi/master/index')
                ->where('resource.slug', 'bbm-types')
                ->where('resource.unit_scoped', true)
                ->where('filters.unit_id', $wuaWua->id)
                ->has('units', 2)
                ->has('rows', 1)
                ->where('rows.0.id', $wuaBbm->id)
                ->where('rows.0.code', 'HSD'));

        // Same code ("B50") is allowed on another unit (Wua-Wua), even though Poasia already has it.
        $this->actingAs($superAdmin)
            ->post(route('operasi.master.store', 'bbm-types'), [
                'unit_id' => $wuaWua->id,
                'code' => 'B50',
                'name' => 'Biosolar B50 Wua-Wua',
                'material_code' => '8010050',
                'category' => 'Biodiesel',
                'sort_order' => 2,
                'is_active' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('bbm_types', [
            'unit_id' => $wuaWua->id,
            'code' => 'B50',
            'name' => 'Biosolar B50 Wua-Wua',
        ]);

        // Duplicate code within the same unit is rejected cleanly via validation.
        $this->actingAs($superAdmin)
            ->post(route('operasi.master.store', 'bbm-types'), [
                'unit_id' => $wuaWua->id,
                'code' => 'B50',
                'name' => 'Duplicate B50',
                'is_active' => 1,
            ])
            ->assertSessionHasErrors('code');

        // A unit-scoped coordinator cannot view, create, edit, or delete another unit's Jenis BBM.
        $poasiaCoordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $poasia);

        $this->actingAs($poasiaCoordinator)
            ->post(route('operasi.master.store', 'bbm-types'), [
                'unit_id' => $wuaWua->id,
                'code' => 'MFO',
                'name' => 'Marine Fuel Oil',
                'is_active' => 1,
            ])
            ->assertForbidden();

        $this->actingAs($poasiaCoordinator)
            ->put(route('operasi.master.update', ['bbm-types', $wuaBbm->id]), [
                'unit_id' => $wuaWua->id,
                'code' => 'HSD',
                'name' => 'Hacked',
                'is_active' => 1,
            ])
            ->assertForbidden();

        $this->actingAs($poasiaCoordinator)
            ->delete(route('operasi.master.destroy', ['bbm-types', $wuaBbm->id]))
            ->assertForbidden();

        $this->actingAs($poasiaCoordinator)
            ->put(route('operasi.master.update', ['bbm-types', $poasiaBbm->id]), [
                'unit_id' => $poasia->id,
                'code' => 'B50',
                'name' => 'Biosolar B50 Poasia Updated',
                'is_active' => 1,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Biosolar B50 Poasia Updated', $poasiaBbm->fresh()->name);
    }

    public function test_fuel_tanks_master_only_allows_bbm_types_belonging_to_the_selected_unit(): void
    {
        $this->seedAccessControl();

        $poasia = Unit::factory()->create(['name' => 'PLTD Poasia']);
        $wuaWua = Unit::factory()->create(['name' => 'PLTD Wua-Wua']);

        $poasiaBbm = BbmType::factory()->forUnit($poasia)->create(['code' => 'B50', 'name' => 'Biosolar B50 Poasia']);
        $wuaBbm = BbmType::factory()->forUnit($wuaWua)->create(['code' => 'HSD', 'name' => 'HSD Wua-Wua']);

        $admin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($admin)
            ->get(route('operasi.master.index', ['resource' => 'fuel-tanks', 'unit_id' => $poasia->id]))
            ->assertOk()
            ->assertInertia(function ($page) use ($poasiaBbm): void {
                $fields = collect($page->toArray()['props']['resource']['fields']);
                $bbmField = $fields->firstWhere('key', 'bbm_type_id');

                $this->assertSame(
                    [['value' => $poasiaBbm->id, 'label' => $poasiaBbm->name]],
                    $bbmField['options'] ?? [],
                );
            });

        $this->actingAs($admin)
            ->post(route('operasi.master.store', 'fuel-tanks'), [
                'unit_id' => $poasia->id,
                'code' => 'T1',
                'name' => 'Tangki Poasia',
                'bbm_type_id' => $wuaBbm->id,
                'fuel_type' => 'hsd',
                'is_active' => 1,
            ])
            ->assertSessionHasErrors('bbm_type_id');
    }

    public function test_migration_backfills_global_bbm_types_per_unit_and_remaps_existing_fuel_tanks(): void
    {
        $poasia = Unit::factory()->create(['name' => 'PLTD Poasia']);
        $wuaWua = Unit::factory()->create(['name' => 'PLTD Wua-Wua']);

        $now = now();
        $globalHsdId = DB::table('bbm_types')->insertGetId([
            'unit_id' => null,
            'code' => 'HSD',
            'name' => 'High Speed Diesel',
            'material_code' => '8010001',
            'category' => 'HSD',
            'sort_order' => 0,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $globalB50Id = DB::table('bbm_types')->insertGetId([
            'unit_id' => null,
            'code' => 'B50',
            'name' => 'Biosolar B50 (HSD B50)',
            'material_code' => null,
            'category' => 'Biodiesel',
            'sort_order' => 1,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $poasiaTank = FuelTank::factory()->create([
            'unit_id' => $poasia->id,
            'bbm_type_id' => $globalB50Id,
            'fuel_type' => TankFuelType::Hsd,
            'is_active' => true,
        ]);
        $wuaTank = FuelTank::factory()->create([
            'unit_id' => $wuaWua->id,
            'bbm_type_id' => $globalHsdId,
            'fuel_type' => TankFuelType::Hsd,
            'is_active' => true,
        ]);

        $migration = require database_path('migrations/2026_12_07_080000_scope_bbm_types_per_unit.php');
        $migration->up();

        $this->assertSame(0, DB::table('bbm_types')->whereNull('unit_id')->count());
        $this->assertSame(['B50', 'HSD'], BbmType::query()->where('unit_id', $poasia->id)->orderBy('code')->pluck('code')->all());
        $this->assertSame(['B50', 'HSD'], BbmType::query()->where('unit_id', $wuaWua->id)->orderBy('code')->pluck('code')->all());

        $poasiaTank->refresh();
        $wuaTank->refresh();

        $this->assertNotNull($poasiaTank->bbm_type_id);
        $this->assertNotNull($wuaTank->bbm_type_id);
        $this->assertSame($poasia->id, $poasiaTank->bbmType->unit_id);
        $this->assertSame('B50', $poasiaTank->bbmType->code);
        $this->assertSame($wuaWua->id, $wuaTank->bbmType->unit_id);
        $this->assertSame('HSD', $wuaTank->bbmType->code);
        $this->assertSame('8010001', $wuaTank->bbmType->material_code);

        $fuelService = app(UnitFuelTypes::class);
        $this->assertSame(['B50'], $fuelService->codes($poasia));
        $this->assertSame(['HSD'], $fuelService->codes($wuaWua));
    }

    public function test_master_import_scopes_bbm_types_snapshot_and_tank_validation_to_the_unit(): void
    {
        $poasia = Unit::factory()->create(['name' => 'PLTD Poasia']);
        $wuaWua = Unit::factory()->create(['name' => 'PLTD Wua-Wua']);

        $b50 = BbmType::factory()->forUnit($poasia)->create(['code' => 'B50', 'name' => 'Biosolar B50', 'is_active' => true]);
        BbmType::factory()->forUnit($wuaWua)->create(['code' => 'HSD', 'name' => 'High Speed Diesel', 'is_active' => true]);

        $service = app(UnitMasterImportService::class);
        $snapshot = $service->unitSnapshot($poasia);

        $this->assertSame(
            [['id' => $b50->id, 'code' => 'B50', 'name' => 'Biosolar B50']],
            $snapshot['bbm_types'],
        );

        $invalidPreview = $service->preview($poasia, [
            'pegawai' => [],
            'tangki_bbm' => [
                ['row_number' => 5, 'kode' => 'T1', 'nama' => 'Tangki Test', 'jenis_tangki' => 'Storage', 'jenis_bbm' => 'HSD', 'kelompok_bbm' => 'HSD', 'kapasitas_liter' => '50000', 'tangki_harian' => 'Tidak', 'urutan' => '1', 'aktif' => 'Ya'],
            ],
            'pelumas' => [],
            'kwh_meter' => [],
        ]);

        $this->assertFalse($invalidPreview['can_import']);
        $this->assertNotEmpty($invalidPreview['errors']);

        $validPreview = $service->preview($poasia, [
            'pegawai' => [],
            'tangki_bbm' => [
                ['row_number' => 5, 'kode' => 'T1', 'nama' => 'Tangki Test', 'jenis_tangki' => 'Storage', 'jenis_bbm' => 'B50', 'kelompok_bbm' => 'HSD', 'kapasitas_liter' => '50000', 'tangki_harian' => 'Tidak', 'urutan' => '1', 'aktif' => 'Ya'],
            ],
            'pelumas' => [],
            'kwh_meter' => [],
        ]);

        $this->assertTrue($validPreview['can_import']);
        $this->assertSame([], $validPreview['errors']);
    }
}
