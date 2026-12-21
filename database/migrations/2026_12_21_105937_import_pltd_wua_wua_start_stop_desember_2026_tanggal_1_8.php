<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Start Stop Engine PLTD Wua-Wua 1–8 Desember 2026 from the unit's rekap
 * "star stop msin.xlsx" (user, 2026-12-21). Data only — no schema change.
 *
 * One Excel run (start tgl-jam → stop tgl-jam) becomes one row when it stops
 * the same day, or the next day before its start time (the page's overnight
 * convention); a longer run becomes a start row on its start date and a stop
 * row on its stop date. Only rows dated 1–8 Des (a run still going on 8 Des
 * keeps only its start). A stop whose keterangan is a trip / breakdown is
 * "gangguan". CBG on/off are not in the rekap. A row already there (same
 * machine, tanggal, start & stop) is not added again; nothing is changed or
 * deleted.
 */
return new class extends Migration
{
    private const UNIT_CODE = 'PLTD-WUAWUA';

    /**
     * [mesin, tanggal, start, stop, penyebab_stop, keterangan] — "baris" = row of the Excel rekap.
     *
     * @var list<array{0: string, 1: string, 2: string|null, 3: string|null, 4: string, 5: string|null}>
     */
    private const ROWS = [
        ['MAK #2', '2026-12-01', '00:00', null, 'normal', null], // baris 18
        ['MAK #2', '2026-12-03', null, '14:16', 'normal', null], // baris 18
        ['MAK #2', '2026-12-03', '15:33', null, 'normal', null], // baris 19
        ['MAK #2', '2026-12-05', null, '12:09', 'gangguan', 'Patah baut injection pump cyl 4'], // baris 19
        ['MAK #2', '2026-12-05', '15:30', null, 'normal', null], // baris 20
        ['MAK #3', '2026-12-01', '00:00', null, 'normal', null], // baris 35
        ['MAK #3', '2026-12-02', null, '05:00', 'normal', null], // baris 35
        ['MAK #3', '2026-12-02', '15:57', '05:02', 'normal', null], // baris 36
        ['MAK #3', '2026-12-03', '12:10', '14:16', 'normal', null], // baris 37
        ['MAK #3', '2026-12-03', '15:30', '21:05', 'normal', null], // baris 38
        ['MAK #3', '2026-12-04', '11:16', '17:50', 'gangguan', 'Trip tanpa indikasi (berulang)'], // baris 39
        ['MAK #3', '2026-12-04', '22:09', null, 'normal', null], // baris 40
        ['MAK #3', '2026-12-08', null, '15:38', 'normal', null], // baris 40
        ['MAK #3', '2026-12-08', '16:06', null, 'normal', null], // baris 41
        ['MAK #4', '2026-12-01', '00:00', '05:00', 'normal', null], // baris 60
        ['MAK #4', '2026-12-01', '15:40', null, 'normal', null], // baris 61
        ['MAK #4', '2026-12-03', null, '14:16', 'normal', null], // baris 61
        ['MAK #4', '2026-12-03', '15:46', null, 'normal', null], // baris 62
        ['MAK #5', '2026-12-01', '00:00', null, 'normal', null], // baris 83
        ['MAK #5', '2026-12-03', null, '05:00', 'normal', null], // baris 83
        ['MAK #5', '2026-12-03', '10:36', null, 'normal', null], // baris 84
        ['MAK #5', '2026-12-04', null, '20:39', 'gangguan', 'Trip tanpa indikasi (berulang)'], // baris 84
        ['MAK #5', '2026-12-05', '16:42', null, 'normal', null], // baris 85
    ];

    public function up(): void
    {
        $unitId = DB::table('units')->where('code', self::UNIT_CODE)->value('id');
        if ($unitId === null) {
            return;
        }

        /** @var array<string, int> $machineIds */
        $machineIds = DB::table('machines')
            ->where('unit_id', $unitId)
            ->whereIn('name', array_unique(array_column(self::ROWS, 0)))
            ->pluck('id', 'name')
            ->all();
        $now = now();

        DB::transaction(function () use ($unitId, $machineIds, $now): void {
            foreach (self::ROWS as [$machine, $tanggal, $start, $stop, $penyebab, $keterangan]) {
                $machineId = $machineIds[$machine] ?? null;
                if ($machineId === null) {
                    continue;
                }

                $exists = DB::table('operator_start_stops')
                    ->where('engine_id', $machineId)
                    ->whereDate('tanggal', $tanggal)
                    ->where(fn ($query) => $start === null ? $query->whereNull('start_time') : $query->where('start_time', $start))
                    ->where(fn ($query) => $stop === null ? $query->whereNull('stop_time') : $query->where('stop_time', $stop))
                    ->exists();
                if ($exists) {
                    continue;
                }

                DB::table('operator_start_stops')->insert([
                    'unit_id' => $unitId,
                    'engine_id' => $machineId,
                    'tanggal' => $tanggal,
                    'start_time' => $start,
                    'stop_time' => $stop,
                    'penyebab_stop' => $penyebab,
                    'keterangan' => $keterangan,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    /**
     * Removes exactly the rows this import added (matched on every value).
     */
    public function down(): void
    {
        $unitId = DB::table('units')->where('code', self::UNIT_CODE)->value('id');
        if ($unitId === null) {
            return;
        }

        $machineIds = DB::table('machines')->where('unit_id', $unitId)->pluck('id', 'name')->all();
        foreach (self::ROWS as [$machine, $tanggal, $start, $stop, $penyebab, $keterangan]) {
            if (! isset($machineIds[$machine])) {
                continue;
            }

            DB::table('operator_start_stops')
                ->where('engine_id', $machineIds[$machine])
                ->whereDate('tanggal', $tanggal)
                ->where(fn ($query) => $start === null ? $query->whereNull('start_time') : $query->where('start_time', $start))
                ->where(fn ($query) => $stop === null ? $query->whereNull('stop_time') : $query->where('stop_time', $stop))
                ->where('penyebab_stop', $penyebab)
                ->whereNull('input_by')
                ->whereNull('cbg_on')
                ->whereNull('cbg_off')
                ->limit(1)
                ->delete();
        }
    }
};
