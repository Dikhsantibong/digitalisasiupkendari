<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Master Tangki BBM PLTD Wua-Wua (user, 2026-12-10):
 * 4 storage tanks (40 KL, 100 KL, 600 XMFO KL, 1000 KL) and
 * 2 service/daily tanks (Pendam 8 KL, Banding 12 KL), all HSD.
 *
 * Idempotent: existing tanks with matching names are updated in place (preserving IDs),
 * missing tanks are inserted, and older active tanks of PLTD Wua-Wua outside this list
 * are deactivated without deletion so historical opname records stay intact.
 */
return new class extends Migration
{
    private const UNIT_CODE = 'PLTD-WUAWUA';

    private const UNIT_NAME = 'PLTD Wua-Wua';

    public function up(): void
    {
        $unitId = $this->unitId();

        if ($unitId === null) {
            return;
        }

        $now = now();
        $hsdId = $this->hsdBbmTypeId($unitId, $now);

        $tanks = [
            ['code' => 'T-40', 'name' => 'TANGKI 40 KL', 'jenis' => 'storage', 'liter' => 40_000, 'daily' => false],
            ['code' => 'T-100', 'name' => 'TANGKI 100 KL', 'jenis' => 'storage', 'liter' => 100_000, 'daily' => false],
            ['code' => 'T-600', 'name' => 'TANGKI 600 XMFO KL', 'jenis' => 'storage', 'liter' => 600_000, 'daily' => false],
            ['code' => 'T-1000', 'name' => 'TANGKI 1000 KL', 'jenis' => 'storage', 'liter' => 1_000_000, 'daily' => false],
            ['code' => 'T-8', 'name' => 'TANGKI PENDAM 8 KL', 'jenis' => 'service', 'liter' => 8_000, 'daily' => true],
            ['code' => 'T-12', 'name' => 'TANGKI BANDING 12 KL', 'jenis' => 'service', 'liter' => 12_000, 'daily' => true],
        ];

        $keep = [];

        foreach ($tanks as $order => $tank) {
            $attributes = [
                'code' => $tank['code'],
                'jenis' => $tank['jenis'],
                'bbm_type_id' => $hsdId,
                'fuel_type' => 'hsd',
                'capacity_liter' => $tank['liter'],
                'is_daily_tank' => $tank['daily'],
                'sort_order' => $order + 1,
                'is_active' => true,
                'updated_at' => $now,
            ];

            $existingId = DB::table('fuel_tanks')
                ->where('unit_id', $unitId)
                ->where('name', $tank['name'])
                ->value('id');

            if ($existingId !== null) {
                DB::table('fuel_tanks')->where('id', $existingId)->update($attributes);
                $keep[] = (int) $existingId;
            } else {
                $keep[] = (int) DB::table('fuel_tanks')->insertGetId([
                    'unit_id' => $unitId,
                    'name' => $tank['name'],
                    ...$attributes,
                    'created_at' => $now,
                ]);
            }
        }

        DB::table('fuel_tanks')
            ->where('unit_id', $unitId)
            ->where('is_active', true)
            ->whereNotIn('id', $keep)
            ->update(['is_active' => false, 'updated_at' => $now]);
    }

    public function down(): void
    {
        // Master data: kept on rollback (rows are deactivated rather than deleted).
    }

    private function unitId(): ?int
    {
        $id = DB::table('units')->where('code', self::UNIT_CODE)->value('id')
            ?? DB::table('units')->where('name', self::UNIT_NAME)->value('id');

        return $id === null ? null : (int) $id;
    }

    private function hsdBbmTypeId(int $unitId, mixed $now): int
    {
        $id = DB::table('bbm_types')
            ->where('unit_id', $unitId)
            ->where('code', 'HSD')
            ->value('id');

        if ($id !== null) {
            DB::table('bbm_types')->where('id', $id)->update([
                'is_active' => true,
                'updated_at' => $now,
            ]);

            return (int) $id;
        }

        return (int) DB::table('bbm_types')->insertGetId([
            'unit_id' => $unitId,
            'code' => 'HSD',
            'name' => 'High Speed Diesel',
            'material_code' => '8010001',
            'category' => 'HSD',
            'sort_order' => (int) DB::table('bbm_types')->where('unit_id', $unitId)->max('sort_order') + 1,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
