<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Machine;
use App\Models\Unit;
use App\Services\Master\MachinePowerData;
use Database\Seeders\MachineSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Daya terpasang, DMN, DMN/SLO and DMP from the user's "Data Master Mesin"
 * workbook (2026-12-28, MW) in Master Mesin (kW).
 */
class MachinePowerDataTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_28_120100_fill_daya_mesin_from_data_master_mesin.php';

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function mesin(string $unit, string $name, array $attributes = []): Machine
    {
        $unit = Unit::query()->where('name', $unit)->first() ?? Unit::factory()->create(['name' => $unit]);

        return Machine::factory()->create(['unit_id' => $unit->id, 'name' => $name, 'capacity_kw' => 1.7, ...$attributes]);
    }

    /**
     * @return list<float|null>
     */
    private function daya(Machine $machine): array
    {
        $machine->refresh();

        return array_map(
            fn (?string $value): ?float => $value === null ? null : (float) $value,
            [$machine->capacity_kw, $machine->daya_mampu_netto_kw, $machine->daya_mampu_slo_kw, $machine->daya_mampu_pasok_kw],
        );
    }

    public function test_the_migration_writes_the_workbook_in_kilowatt_whatever_the_spelling_of_the_unit(): void
    {
        $mak = $this->mesin('PLTD Wua-Wua', 'MAK #2');
        $wangi = $this->mesin('PLTD Wangi-Wangi', 'MITSUBISHI #2');
        $mikuasi = $this->mesin('PLTM Mikuasi', 'ZHEJIANG JINLUN #1', ['capacity_kw' => 800, 'daya_mampu_slo_kw' => 441]);
        $baruta = $this->mesin('PLTU Baruta', 'BARUTA #1', ['capacity_kw' => 7]);
        $lain = $this->mesin('PLTD Lain', 'MAK #2', ['daya_mampu_netto_kw' => 900]);

        (require database_path(self::MIGRATION))->up();

        $this->assertSame([2544.0, 1600.0, 1600.0, 1700.0], $this->daya($mak));
        // DMP 0: the mesin cannot supply — not "unknown".
        $this->assertSame([1330.0, 983.0, 983.0, 0.0], $this->daya($wangi));
        // Not in the workbook: daya terpasang and DMN/SLO of the master stay.
        $this->assertSame([800.0, 500.0, 441.0, 450.0], $this->daya($mikuasi));
        // ... unless the master's daya terpasang is less than the DMN (an old MW figure).
        $this->assertSame([null, 6000.0, 6000.0, 6000.0], $this->daya($baruta));
        $this->assertSame([1.7, 900.0, null, null], $this->daya($lain));
    }

    public function test_mesin_that_are_not_in_the_master_are_named(): void
    {
        $this->mesin('PLTD Wua-Wua', 'MAK #1');

        $missing = app(MachinePowerData::class)->apply();

        $this->assertCount(92, $missing);
        $this->assertNotContains('MAK #1 (PLTD Wua Wua)', $missing);
        $this->assertContains('MAK #2 (PLTD Wua Wua)', $missing);
    }

    public function test_only_empty_leaves_what_was_typed_in_the_master(): void
    {
        $typed = $this->mesin('PLTD Wua-Wua', 'MAK #1', ['capacity_kw' => 2500, 'daya_mampu_netto_kw' => 1650]);
        $empty = $this->mesin('PLTD Wua-Wua', 'MAK #2');

        app(MachinePowerData::class)->apply(onlyEmpty: true);

        $this->assertSame([2500.0, 1650.0, null, null], $this->daya($typed));
        $this->assertSame([2544.0, 1600.0, 1600.0, 1700.0], $this->daya($empty));
    }

    public function test_the_seeder_ends_with_the_same_figures(): void
    {
        Unit::factory()->create(['name' => 'PLTD Poasia', 'code' => 'PLTD-POASIA']);

        $this->seed(MachineSeeder::class);

        $this->assertSame([2860.0, 1700.0, 1700.0, 0.0], $this->daya(Machine::query()->where('name', 'MIRRLEES #4')->sole()));
    }

    public function test_dmn_slo_is_typed_and_shown_in_master_mesin(): void
    {
        $this->seedAccessControl();
        $machine = $this->mesin('PLTD Wua-Wua', 'MAK #1');
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $payload = ['unit_id' => $machine->unit_id, 'name' => 'MAK #1', 'type' => $machine->type, 'serial_number' => $machine->serial_number, 'is_active' => true];

        $this->actingAs($admin)->put(route('admin.machines.update', $machine), [...$payload, 'daya_mampu_slo_kw' => '1650.5'])->assertSessionHasNoErrors();
        $this->assertSame('1650.500', $machine->fresh()->daya_mampu_slo_kw);

        $this->actingAs($admin)->get(route('admin.machines.index'))
            ->assertInertia(fn ($page) => $page->where('machines.data.0.daya_mampu_slo_kw', '1650.500'));
        $this->actingAs($admin)->put(route('admin.machines.update', $machine), [...$payload, 'daya_mampu_slo_kw' => '-1'])->assertSessionHasErrors('daya_mampu_slo_kw');
    }
}
