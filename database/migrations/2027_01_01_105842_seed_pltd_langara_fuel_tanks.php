<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Master Tangki BBM PLTD Langara as given by the user (2027-01-01): 11 tangki
 * bulanan (storage). The tank of each mesin is left out on purpose: the user
 * does not want those in the master.
 *
 * Idempotent: a tank with the same name is updated in place. The new tanks hold
 * the jenis BBM the unit's tanks already hold (HSD when it has none), so the
 * jenis BBM on its sheets and reports stays what it was. Only the two sample
 * tanks of the first setup are deactivated, never deleted: their opname stays.
 * Any other tank of the unit is left as it is. A database without the unit (a
 * fresh install, the tests) is skipped.
 */
return new class extends Migration
{
    private const UNIT_CODE = 'PLTD-LANGARA';

    private const UNIT_NAME = 'PLTD Langara';

    private const SAMPLES = ['Tangki Timbun #1 (HSD)', 'Tangki Harian #1 (HSD)'];

    /** Tangki bulanan: the number the unit gives it => KL. */
    private const BULANAN = [1 => 25, 2 => 25, 3 => 25, 4 => 25, 5 => 45, 6 => 10, 7 => 10, 8 => 25, 9 => 25, 10 => 45, 11 => 25];

    public function up(): void
    {
        $unitId = DB::table('units')->where('code', self::UNIT_CODE)->value('id')
            ?? DB::table('units')->where('name', self::UNIT_NAME)->value('id');

        if ($unitId === null) {
            return;
        }

        $now = now();
        $fuel = $this->fuel((int) $unitId, $now);

        foreach ($this->tanks() as $number => $tank) {
            $attributes = [...$tank, 'code' => "T-{$number}", 'sort_order' => $number, 'is_active' => true, 'updated_at' => $now];
            $id = DB::table('fuel_tanks')->where('unit_id', $unitId)->where('name', $tank['name'])->value('id');

            if ($id !== null) {
                DB::table('fuel_tanks')->where('id', $id)->update($attributes);

                continue;
            }

            DB::table('fuel_tanks')->insert([...$attributes, ...$fuel, 'unit_id' => $unitId, 'created_at' => $now]);
        }

        DB::table('fuel_tanks')
            ->where('unit_id', $unitId)
            ->whereIn('name', self::SAMPLES)
            ->update(['is_active' => false, 'updated_at' => $now]);
    }

    public function down(): void
    {
        // Master data: kept on rollback (rows are deactivated rather than deleted).
    }

    /**
     * @return array<int, array{name: string, jenis: string, capacity_liter: int, is_daily_tank: bool}>
     */
    private function tanks(): array
    {
        $tanks = [];

        foreach (self::BULANAN as $number => $kiloliter) {
            $tanks[$number] = ['name' => "Tangki Bulanan {$number} ({$kiloliter} KL)", 'jenis' => 'storage', 'capacity_liter' => $kiloliter * 1_000, 'is_daily_tank' => false];
        }

        return $tanks;
    }

    /**
     * @return array{bbm_type_id: int, fuel_type: string}
     */
    private function fuel(int $unitId, mixed $now): array
    {
        $current = DB::table('fuel_tanks')->where('unit_id', $unitId)->where('is_active', true)->whereNotNull('bbm_type_id')
            ->orderBy('sort_order')->orderBy('id')->first(['bbm_type_id', 'fuel_type']);

        if ($current !== null) {
            return ['bbm_type_id' => (int) $current->bbm_type_id, 'fuel_type' => (string) $current->fuel_type];
        }

        $hsdId = DB::table('bbm_types')->where('unit_id', $unitId)->where('code', 'HSD')->value('id')
            ?? DB::table('bbm_types')->insertGetId([
                'unit_id' => $unitId,
                'code' => 'HSD',
                'name' => 'High Speed Diesel',
                'category' => 'HSD',
                'sort_order' => 0,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

        return ['bbm_type_id' => (int) $hsdId, 'fuel_type' => 'hsd'];
    }
};
