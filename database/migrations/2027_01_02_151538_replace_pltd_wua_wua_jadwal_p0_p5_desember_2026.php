<?php

use App\Models\HarJadwalP0P5;
use App\Services\Har\HarP0P5ScheduleSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Jadwal Pemeliharaan P0 - P5 of PLTD Wua-Wua, Desember 2026, from the unit's
 * own sheet (user, 2027-01-02). Data only, and it replaces the rencana and
 * realisasi saved for that month, as asked; the old rows go to
 * storage/app/private/migration-backups first. The sheet's ganti / tambah
 * pelumas is left out on request: the Jadwal Monitoring Pelumas is not touched.
 *
 * The DURASI rows of the sheet are empty, so the durations of the replaced days
 * go too. Jam operasi is not on the sheet and keeps what the unit typed.
 */
return new class extends Migration
{
    private const UNIT_CODE = 'PLTD-WUAWUA';

    private const YEAR = 2026;

    private const MONTH = 12;

    private const KETERANGAN = 'JADWAL MENGACU DENGAN PROGNOSA MESIN OPERASI 8 JAM';

    /**
     * Day => code per machine, as on the sheet.
     *
     * @var array<string, array{rencana: array<int, string>, realisasi: array<int, string>}>
     */
    private const SCHEDULES = [
        'MAK #1' => [
            'rencana' => [7 => 'P1', 14 => 'P2', 21 => 'P3', 28 => 'P1'],
            'realisasi' => [],
        ],
        'MAK #2' => [
            'rencana' => [8 => 'P2', 15 => 'P1', 22 => 'P2', 29 => 'P1'],
            'realisasi' => [17 => 'P1'],
        ],
        'MAK #3' => [
            'rencana' => [2 => 'P2', 9 => 'P3', 16 => 'P1', 23 => 'P2', 30 => 'P1'],
            'realisasi' => [2 => 'P2', 11 => 'P3'],
        ],
        'MAK #4' => [
            'rencana' => [1 => 'P1', 10 => 'P5', 17 => 'P1', 24 => 'P2', 31 => 'P1'],
            'realisasi' => [1 => 'P1', 9 => 'P5', 14 => 'P1'],
        ],
        'MAK #5' => [
            'rencana' => [3 => 'P2', 11 => 'P1', 18 => 'P2', 25 => 'P1'],
            'realisasi' => [3 => 'P2', 15 => 'P1'],
        ],
    ];

    public function up(): void
    {
        $unitId = DB::table('units')->where('code', self::UNIT_CODE)->value('id');
        if ($unitId === null) {
            return;
        }

        $machineIds = DB::table('machines')->where('unit_id', $unitId)->whereIn('name', array_keys(self::SCHEDULES))->pluck('id', 'name');
        if ($machineIds->isEmpty()) {
            return;
        }

        $this->backup((int) $unitId, $machineIds->values()->all());

        DB::transaction(function () use ($unitId, $machineIds): void {
            foreach ($machineIds as $name => $machineId) {
                // Saving mirrors the days into Rencana & Realisasi Pemeliharaan (HarP0P5ScheduleSync).
                HarJadwalP0P5::query()->updateOrCreate(
                    ['unit_id' => $unitId, 'machine_id' => $machineId, 'year' => self::YEAR, 'month' => self::MONTH],
                    [
                        'rencana' => HarP0P5ScheduleSync::days(self::SCHEDULES[$name]['rencana']),
                        'realisasi' => HarP0P5ScheduleSync::days(self::SCHEDULES[$name]['realisasi']),
                        'durasi' => [],
                        'warna' => ['rencana' => [], 'realisasi' => []],
                        'keterangan' => self::KETERANGAN,
                    ],
                );
            }
        });
    }

    public function down(): void
    {
        // Data replacement; the old rows are in storage/app/private/migration-backups.
    }

    /**
     * @param  list<int>  $machineIds
     */
    private function backup(int $unitId, array $machineIds): void
    {
        $period = ['unit_id' => $unitId, 'year' => self::YEAR, 'month' => self::MONTH];
        $jadwals = DB::table('har_jadwal_p0_p5s')->where($period)->whereIn('machine_id', $machineIds)->get();
        $sheets = DB::table('maintenance_schedules')->where($period)->where('scope', 'har')->whereIn('engine_id', $machineIds)->get();

        if ($jadwals->isEmpty() && $sheets->isEmpty()) {
            return;
        }

        Storage::disk('local')->put(
            'migration-backups/har_jadwal_p0_p5_pltd_wua_wua_2026_12_'.now()->format('Ymd_His').'.json',
            (string) json_encode(['har_jadwal_p0_p5s' => $jadwals->all(), 'maintenance_schedules' => $sheets->all()], JSON_PRETTY_PRINT),
        );
    }
};
