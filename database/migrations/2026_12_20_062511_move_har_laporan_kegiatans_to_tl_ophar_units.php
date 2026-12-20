<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Laporan Kegiatan Pemeliharaan is kept per lingkup TL (user, 2026-12-20): an
 * entry of a unit with its own TL Ophar (source_unit_id, e.g. PLTD Langara)
 * that was filed on the UL's induk unit moves to that unit, so its TL Ophar
 * and Harmes keep seeing it. Only unit_id changes; running it again does nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        $opharUnitIds = DB::table('units')
            ->where('tl_structure', 'ophar')->whereNotNull('service_unit_id')->where('is_active', true)
            ->pluck('service_unit_id', 'id');

        foreach ($opharUnitIds as $unitId => $serviceUnitId) {
            DB::table('har_laporan_kegiatans')
                ->where('source_unit_id', $unitId)
                ->where('unit_id', '!=', $unitId)
                ->whereIn('unit_id', DB::table('units')->where('service_unit_id', $serviceUnitId)->pluck('id'))
                ->update(['unit_id' => $unitId]);
        }
    }

    public function down(): void
    {
        // The entries stay with their own unit; the per-UL report combines them either way.
    }
};
