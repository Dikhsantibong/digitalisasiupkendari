<?php

namespace Tests\Feature\Operasi;

use App\Models\LubricantType;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The lubricants of PLTD Langara given by the user (migration 2026_12_18_023037):
 * known rows renamed in place, missing ones added, nothing else touched.
 */
class LangaraLubricantMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_18_023037_seed_langara_lubricant_master.php'))->up();
    }

    public function test_it_renames_known_rows_adds_the_missing_ones_and_keeps_the_rest(): void
    {
        $langara = Unit::factory()->create(['name' => 'PLTD Langara']);
        $other = Unit::factory()->create(['name' => 'PLTD Wua-Wua']);
        $meditran = LubricantType::factory()->create(['unit_id' => $langara->id, 'name' => 'Meditran SX 15W/40 CH-4', 'sort_order' => 0]);
        $salyx = LubricantType::factory()->create(['unit_id' => $langara->id, 'name' => 'Salyx 420', 'sort_order' => 1]);
        $travo = LubricantType::factory()->create(['unit_id' => $langara->id, 'name' => 'TravoLube A', 'sort_order' => 3, 'is_active' => false]);
        $otherMeditran = LubricantType::factory()->create(['unit_id' => $other->id, 'name' => 'Meditran SX 15W/40 CH-4']);

        $this->migrate();
        $this->migrate();

        $this->assertSame('MEDITRAN SX40W/15 CH-4', $meditran->fresh()->name);
        $this->assertSame('MEDITRAN TRAFOLUBE A', $travo->fresh()->name);
        $this->assertTrue($travo->fresh()->is_active);
        $this->assertSame(
            ['MEDITRAN SX40W/15 CH-4', 'MEDITRAN SXPLUS40/15 CI-4', 'MEDITRAN SAES40', 'MEDITRAN TRAFOLUBE A', 'Salyx 420'],
            LubricantType::query()->where('unit_id', $langara->id)->orderBy('sort_order')->pluck('name')->all(),
        );
        $this->assertTrue($salyx->fresh()->is_active);
        $this->assertSame('Meditran SX 15W/40 CH-4', $otherMeditran->fresh()->name);
    }

    public function test_it_skips_a_database_without_the_unit(): void
    {
        $this->migrate();

        $this->assertSame(0, LubricantType::query()->count());
    }
}
