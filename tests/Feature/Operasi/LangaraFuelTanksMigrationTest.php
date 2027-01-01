<?php

namespace Tests\Feature\Operasi;

use App\Enums\OpnameJenis;
use App\Enums\TankFuelType;
use App\Models\BbmType;
use App\Models\FuelTank;
use App\Models\Unit;
use App\Services\Operator\OpnameSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Master Tangki BBM PLTD Langara (user, 2027-01-01): 11 tangki bulanan, without
 * the tanks of its mesin.
 */
class LangaraFuelTanksMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migrate(): void
    {
        (require database_path('migrations/2027_01_01_105842_seed_pltd_langara_fuel_tanks.php'))->up();
    }

    public function test_it_fills_the_eleven_tanks_once_and_keeps_every_other_tank(): void
    {
        $langara = Unit::factory()->create(['code' => 'PLTD-LANGARA', 'name' => 'PLTD Langara']);
        $b50 = BbmType::factory()->forUnit($langara)->create(['code' => 'B50', 'name' => 'Biosolar B50']);
        $tank = fn (string $name, array $state = []): FuelTank => FuelTank::factory()->forUnit($langara)->create(['name' => $name, 'bbm_type_id' => $b50->id, 'fuel_type' => TankFuelType::Hsd, ...$state]);
        $samples = [$tank('Tangki Timbun #1 (HSD)'), $tank('Tangki Harian #1 (HSD)', ['is_daily_tank' => true])];
        $own = $tank('Tangki Tambahan Unit', ['sort_order' => 30]);
        $existing = $tank('Tangki Bulanan 5 (45 KL)', ['capacity_liter' => 1]);
        $otherUnit = FuelTank::factory()->create(['name' => 'Tangki Timbun #1 (HSD)', 'is_active' => true]);

        $this->migrate();
        $this->migrate();

        $tanks = FuelTank::query()->where('unit_id', $langara->id)->where('is_active', true)->where('code', 'like', 'T-%')->orderBy('sort_order')->get();

        $this->assertSame([
            ['T-1', 'Tangki Bulanan 1 (25 KL)', 25000, 'storage', false],
            ['T-2', 'Tangki Bulanan 2 (25 KL)', 25000, 'storage', false],
            ['T-3', 'Tangki Bulanan 3 (25 KL)', 25000, 'storage', false],
            ['T-4', 'Tangki Bulanan 4 (25 KL)', 25000, 'storage', false],
            ['T-5', 'Tangki Bulanan 5 (45 KL)', 45000, 'storage', false],
            ['T-6', 'Tangki Bulanan 6 (10 KL)', 10000, 'storage', false],
            ['T-7', 'Tangki Bulanan 7 (10 KL)', 10000, 'storage', false],
            ['T-8', 'Tangki Bulanan 8 (25 KL)', 25000, 'storage', false],
            ['T-9', 'Tangki Bulanan 9 (25 KL)', 25000, 'storage', false],
            ['T-10', 'Tangki Bulanan 10 (45 KL)', 45000, 'storage', false],
            ['T-11', 'Tangki Bulanan 11 (25 KL)', 25000, 'storage', false],
        ], $tanks->map(fn (FuelTank $t): array => [$t->code, $t->name, (int) $t->capacity_liter, $t->jenis->value, $t->is_daily_tank])->all());

        // The jenis BBM of the unit stays what its tanks already held.
        $this->assertSame([$b50->id], $tanks->pluck('bbm_type_id')->unique()->values()->all());
        $this->assertSame($existing->id, $tanks[4]->id);

        foreach ($samples as $sample) {
            $this->assertFalse($sample->fresh()->is_active);
        }
        $this->assertTrue($own->fresh()->is_active);
        $this->assertTrue($otherUnit->fresh()->is_active);
    }

    public function test_the_opname_bbm_counts_the_bulanan_tanks_as_fisik_and_has_no_tangki_service(): void
    {
        $langara = Unit::factory()->create(['code' => 'PLTD-LANGARA', 'name' => 'PLTD Langara']);

        $this->migrate();

        $sections = collect(app(OpnameSheet::class)->sections($langara, OpnameJenis::Bbm))->keyBy('key');
        $this->assertCount(11, $sections['fisik']['items']);
        $this->assertCount(0, collect($sections['administrasi']['items'] ?? [])->where('group', 'service'));
        $this->assertSame('HSD', BbmType::query()->where('unit_id', $langara->id)->sole()->code);
    }

    public function test_it_does_nothing_without_the_unit(): void
    {
        $this->migrate();

        $this->assertSame(0, FuelTank::query()->count());
    }
}
