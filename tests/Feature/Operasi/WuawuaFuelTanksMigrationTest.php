<?php

namespace Tests\Feature\Operasi;

use App\Enums\OpnameJenis;
use App\Enums\TankFuelType;
use App\Enums\TankJenis;
use App\Models\BbmType;
use App\Models\FuelTank;
use App\Models\Unit;
use App\Services\Operator\OpnameSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Master Tangki BBM PLTD Wua-Wua (migration 2026_12_10_060000):
 * 4 storage tanks (40 KL, 100 KL, 600 XMFO KL, 1000 KL) and 2 service/daily
 * tanks (Pendam 8 KL, Banding 12 KL), all HSD.
 */
class WuawuaFuelTanksMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_10_060000_seed_pltd_wua_wua_fuel_tanks.php'))->up();
    }

    public function test_it_seeds_all_six_wuawua_tanks_idempotently_and_deactivates_old_tanks(): void
    {
        $wuawua = Unit::factory()->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua']);
        $other = Unit::factory()->create(['code' => 'PLTD-LAIN', 'name' => 'PLTD Lain']);

        $hsd = BbmType::factory()->forUnit($wuawua)->create(['code' => 'HSD', 'name' => 'High Speed Diesel']);
        $oldTimbun = FuelTank::factory()->forUnit($wuawua)->create(['name' => 'Tangki Timbun #1 (HSD)', 'bbm_type_id' => $hsd->id]);
        $oldHarian = FuelTank::factory()->forUnit($wuawua)->create([
            'name' => 'Tangki Harian #1 (HSD)',
            'jenis' => TankJenis::Service,
            'is_daily_tank' => true,
            'bbm_type_id' => $hsd->id,
        ]);
        $existing40 = FuelTank::factory()->forUnit($wuawua)->create(['name' => 'TANGKI 40 KL', 'capacity_liter' => 1000, 'bbm_type_id' => $hsd->id]);
        $otherTank = FuelTank::factory()->forUnit($other)->create(['name' => 'Tangki Unit Lain']);

        $this->migrate();
        $firstIds = FuelTank::query()
            ->where('unit_id', $wuawua->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->pluck('id')
            ->all();

        $this->migrate(); // idempotent

        $tanks = FuelTank::query()
            ->where('unit_id', $wuawua->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $this->assertSame($firstIds, $tanks->pluck('id')->all());
        $this->assertCount(6, $tanks);
        $this->assertSame([
            'TANGKI 40 KL',
            'TANGKI 100 KL',
            'TANGKI 600 XMFO KL',
            'TANGKI 1000 KL',
            'TANGKI PENDAM 8 KL',
            'TANGKI BANDING 12 KL',
        ], $tanks->pluck('name')->all());
        $this->assertSame(['T-40', 'T-100', 'T-600', 'T-1000', 'T-8', 'T-12'], $tanks->pluck('code')->all());

        $this->assertSame($existing40->id, $tanks[0]->id, 'existing tank updated in place');
        $this->assertEquals(40_000, (float) $tanks[0]->capacity_liter);
        $this->assertEquals(100_000, (float) $tanks[1]->capacity_liter);
        $this->assertEquals(600_000, (float) $tanks[2]->capacity_liter);
        $this->assertEquals(1_000_000, (float) $tanks[3]->capacity_liter);
        $this->assertEquals(8_000, (float) $tanks[4]->capacity_liter);
        $this->assertEquals(12_000, (float) $tanks[5]->capacity_liter);

        foreach ([0, 1, 2, 3] as $idx) {
            $this->assertSame(TankJenis::Storage, $tanks[$idx]->jenis);
            $this->assertFalse($tanks[$idx]->is_daily_tank);
            $this->assertSame(TankFuelType::Hsd, $tanks[$idx]->fuel_type);
            $this->assertSame($hsd->id, $tanks[$idx]->bbm_type_id);
        }

        foreach ([4, 5] as $idx) {
            $this->assertSame(TankJenis::Service, $tanks[$idx]->jenis);
            $this->assertTrue($tanks[$idx]->is_daily_tank);
            $this->assertSame(TankFuelType::Hsd, $tanks[$idx]->fuel_type);
            $this->assertSame($hsd->id, $tanks[$idx]->bbm_type_id);
        }

        $this->assertFalse($oldTimbun->fresh()->is_active);
        $this->assertFalse($oldHarian->fresh()->is_active);
        $this->assertTrue($otherTank->fresh()->is_active);
    }

    public function test_it_creates_unit_hsd_bbm_type_if_missing_and_maps_to_opname_bbm_sections(): void
    {
        $wuawua = Unit::factory()->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua']);

        $this->migrate();

        $hsd = BbmType::query()->where('unit_id', $wuawua->id)->where('code', 'HSD')->first();
        $this->assertNotNull($hsd);
        $this->assertTrue($hsd->is_active);

        $sections = app(OpnameSheet::class)->sections($wuawua, OpnameJenis::Bbm);

        $fisik = collect($sections)->firstWhere('key', 'fisik');
        $administrasi = collect($sections)->firstWhere('key', 'administrasi');

        $this->assertSame([
            'TANGKI 40 KL',
            'TANGKI 100 KL',
            'TANGKI 600 XMFO KL',
            'TANGKI 1000 KL',
        ], collect($fisik['items'])->pluck('name')->all());

        $this->assertSame([
            'TANGKI PENDAM 8 KL',
            'TANGKI BANDING 12 KL',
        ], collect($administrasi['items'])->where('group', 'service')->pluck('name')->all());
    }

    public function test_it_is_a_noop_when_pltd_wuawua_does_not_exist(): void
    {
        $this->migrate();

        $this->assertSame(0, FuelTank::query()->count());
        $this->assertSame(0, BbmType::query()->count());
    }
}
