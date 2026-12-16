<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Laporan Kegiatan Pemeliharaan (user, 2026-12-16): each entry remembers the
 * unit (pembangkit) it belongs to, so Harmes / Harlist / Koordinator
 * Pemeliharaan see only their own unit's entries and machines while the TL
 * keeps the whole UL. Existing entries get the unit whose active machines
 * hold every machine named in the entry, when exactly one unit of the UL does
 * (or the UL has one unit) — among several, the entry's own unit when it is one
 * of them; otherwise it stays null (seen by the TL only).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('har_laporan_kegiatans', function (Blueprint $table) {
            $table->foreignId('source_unit_id')->nullable()->after('unit_id')->constrained('units')->nullOnDelete();
        });

        $units = DB::table('units')->get(['id', 'service_unit_id'])->keyBy('id');
        $machines = DB::table('machines')->where('is_active', true)->get(['unit_id', 'name'])
            ->groupBy('unit_id')
            ->map(fn ($rows) => $rows->map(fn ($m): string => mb_strtoupper(trim((string) $m->name)))->all());

        DB::table('har_laporan_kegiatans')->orderBy('id')->get(['id', 'unit_id', 'groups'])->each(function ($entry) use ($units, $machines): void {
            $serviceUnitId = $units->get($entry->unit_id)?->service_unit_id;
            $ulUnits = $serviceUnitId === null
                ? [(int) $entry->unit_id]
                : $units->where('service_unit_id', $serviceUnitId)->keys()->map(fn ($id): int => (int) $id)->all();

            $names = collect(json_decode((string) $entry->groups, true) ?: [])
                ->map(fn ($group): string => mb_strtoupper(trim((string) ($group['mesin'] ?? ''))))
                ->reject(fn (string $name): bool => $name === '' || $name === 'UMUM')
                ->unique()->values();

            $candidates = count($ulUnits) === 1 ? $ulUnits : ($names->isEmpty() ? [] : array_values(array_filter(
                $ulUnits,
                fn (int $unitId): bool => $names->every(fn (string $name): bool => in_array($name, $machines->get($unitId, []), true)),
            )));

            // Same machine name in several units of the UL: the entry's own unit wins when it is one of them.
            $sourceUnitId = match (true) {
                count($candidates) === 1 => $candidates[0],
                in_array((int) $entry->unit_id, $candidates, true) => (int) $entry->unit_id,
                default => null,
            };
            if ($sourceUnitId !== null) {
                DB::table('har_laporan_kegiatans')->where('id', $entry->id)->update(['source_unit_id' => $sourceUnitId]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('har_laporan_kegiatans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_unit_id');
        });
    }
};
