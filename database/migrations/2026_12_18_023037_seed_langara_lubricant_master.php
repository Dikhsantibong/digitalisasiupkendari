<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Lubricants of PLTD Langara as given by the user (2026-12-18).
 *
 * Additive and idempotent: a row whose old name is known is renamed in place
 * (its id — and so the Pemakaian Pelumas history and the machine links —
 * stays), a missing row is created, and the four come first in the master
 * order. Every other lubricant of the unit is left as it is. A database
 * without the unit (a fresh install, the tests) is skipped.
 */
return new class extends Migration
{
    private const UNIT = 'PLTD Langara';

    /**
     * @var list<array{name: string, from: string|null, uom: string}>
     */
    private const LUBRICANTS = [
        ['name' => 'MEDITRAN SX40W/15 CH-4', 'from' => 'Meditran SX 15W/40 CH-4', 'uom' => 'drum'],
        ['name' => 'MEDITRAN SXPLUS40/15 CI-4', 'from' => null, 'uom' => 'drum'],
        ['name' => 'MEDITRAN SAES40', 'from' => null, 'uom' => 'drum'],
        ['name' => 'MEDITRAN TRAFOLUBE A', 'from' => 'TravoLube A', 'uom' => 'liter'],
    ];

    public function up(): void
    {
        $unitId = DB::table('units')->where('name', self::UNIT)->value('id');

        if ($unitId === null) {
            return;
        }

        $now = now();
        $kept = [];

        foreach (self::LUBRICANTS as $order => $lubricant) {
            $query = fn () => DB::table('lubricant_types')->where('unit_id', $unitId);
            $id = $query()->where('name', $lubricant['name'])->value('id')
                ?? ($lubricant['from'] === null ? null : $query()->where('name', $lubricant['from'])->value('id'));
            $attributes = ['name' => $lubricant['name'], 'sort_order' => $order, 'is_active' => true, 'updated_at' => $now];

            if ($id !== null) {
                DB::table('lubricant_types')->where('id', $id)->update($attributes);
                $kept[] = (int) $id;

                continue;
            }

            $kept[] = (int) DB::table('lubricant_types')->insertGetId([
                'unit_id' => $unitId,
                'unit_of_measure' => $lubricant['uom'],
                'created_at' => $now,
                ...$attributes,
            ]);
        }

        // The unit's other lubricants follow the four, in their own order.
        $others = DB::table('lubricant_types')->where('unit_id', $unitId)->whereNotIn('id', $kept)
            ->orderBy('sort_order')->orderBy('id')->pluck('id');

        foreach ($others as $offset => $id) {
            DB::table('lubricant_types')->where('id', $id)->update(['sort_order' => count($kept) + $offset]);
        }
    }

    public function down(): void
    {
        // Master data: kept on rollback (rows were renamed or added, never deleted).
    }
};
