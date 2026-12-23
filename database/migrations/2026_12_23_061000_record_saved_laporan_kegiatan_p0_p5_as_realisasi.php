<?php

use App\Models\HarLaporanKegiatan;
use App\Models\Unit;
use App\Services\Har\KegiatanP0P5Realisasi;
use App\Services\Reports\UlReportScope;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A P0 - P5 picked in the Laporan Kegiatan Pemeliharaan is the realisasi of the
 * Jadwal P0 - P5 (user, 2026-12-23). Saving the page records what changes from
 * now on; this records the entries saved before. Only empty days are filled:
 * a realisasi already on the jadwal is never changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sync = app(KegiatanP0P5Realisasi::class);
        $done = [];

        DB::transaction(function () use ($sync, &$done): void {
            foreach (Unit::query()->whereIn('id', HarLaporanKegiatan::query()->distinct()->pluck('unit_id'))->orderBy('id')->get() as $unit) {
                $unitIds = UlReportScope::teamLeaderUnitIds($unit);
                if (in_array($unit->id, $done, true)) {
                    continue;
                }
                $done = [...$done, ...$unitIds];

                $dates = HarLaporanKegiatan::query()->whereIn('unit_id', $unitIds)->whereNotNull('activity_date')
                    ->pluck('activity_date')->map(fn ($date): string => $date->toDateString())->unique()->values()->all();
                $sync->apply([], $sync->codes($unitIds, $dates), null);
            }
        });
    }

    /** A recorded realisasi cannot be told apart from one typed on the jadwal, so nothing is removed. */
    public function down(): void {}
};
