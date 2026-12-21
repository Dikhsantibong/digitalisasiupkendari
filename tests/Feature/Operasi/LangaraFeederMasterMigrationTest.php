<?php

namespace Tests\Feature\Operasi;

use App\Models\DailyFeederReading;
use App\Models\Feeder;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Master feeder PLTD Langara (migration 2026_12_21_131555): Munse & Langara,
 * the placeholder rows renamed in place, nothing else touched.
 */
class LangaraFeederMasterMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_21_131555_update_pltd_langara_master_feeders_munse_langara.php');
    }

    public function test_the_placeholders_become_munse_and_langara_keeping_their_ids_and_readings(): void
    {
        $langara = Unit::factory()->create(['name' => 'PLTD Langara']);
        $other = Unit::factory()->create(['name' => 'PLTD Lain']);
        $first = Feeder::factory()->create(['unit_id' => $langara->id, 'name' => 'Penyulang #1 PLTD Langara', 'sort_order' => 1]);
        $second = Feeder::factory()->create(['unit_id' => $langara->id, 'name' => 'Penyulang #2 PLTD Langara', 'sort_order' => 2]);
        $otherFeeder = Feeder::factory()->create(['unit_id' => $other->id, 'name' => 'Penyulang #1 PLTD Lain']);
        $reading = DailyFeederReading::factory()->create(['unit_id' => $langara->id, 'feeder_id' => $first->id]);

        $this->migration()->up();
        $this->migration()->up(); // idempotent

        $this->assertSame(['Munse', 'Langara'], Feeder::query()->where('unit_id', $langara->id)->orderBy('sort_order')->pluck('name')->all());
        $this->assertSame('Munse', $first->fresh()->name);
        $this->assertSame('Langara', $second->fresh()->name);
        $this->assertSame($first->id, $reading->fresh()->feeder_id);
        $this->assertSame('Penyulang #1 PLTD Lain', $otherFeeder->fresh()->name);

        $this->migration()->down();
        $this->assertSame('Penyulang #1 PLTD Langara', $first->fresh()->name);
    }

    public function test_missing_feeders_are_created_and_no_unit_means_no_change(): void
    {
        $this->migration()->up();
        $this->assertSame(0, Feeder::query()->count());

        $langara = Unit::factory()->create(['name' => 'PLTD Langara']);
        $this->migration()->up();

        $feeders = Feeder::query()->where('unit_id', $langara->id)->orderBy('sort_order')->get();
        $this->assertSame(['Munse', 'Langara'], $feeders->pluck('name')->all());
        $this->assertTrue($feeders->every(fn (Feeder $f): bool => $f->is_active && $f->feeder_type === 'outgoing'));
    }
}
