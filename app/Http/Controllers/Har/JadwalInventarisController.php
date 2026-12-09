<?php

namespace App\Http\Controllers\Har;

use App\Models\HarJadwalInventaris;
use App\Models\Unit;

/**
 * Jadwal Inventarisasi Tools & Material Pemeliharaan (user, 2026-12-10): per
 * Harmes / Harlist like the Jadwal Piket Patrol Check. The realisasi of a day
 * is recorded when that petugas saves the kelengkapan check (Lengkap / Tidak
 * Lengkap / Tidak Ada) in Input Material & Peralatan.
 */
class JadwalInventarisController extends BasePetugasJadwalController
{
    protected function modelClass(): string
    {
        return HarJadwalInventaris::class;
    }

    protected function scheduleKey(): string
    {
        return 'har:inventarisasi-tools';
    }

    protected function page(): string
    {
        return 'har/jadwal/inventaris-petugas/index';
    }

    protected function title(): string
    {
        return 'Jadwal Inventarisasi Tools & Material';
    }

    protected function filePrefix(): string
    {
        return 'Jadwal_Inventarisasi_Tools_Material';
    }

    protected function dayLabel(): string
    {
        return 'Hari Pengecekan';
    }

    protected function inputDays(Unit $unit, int $year, int $month, array $rows): array
    {
        return array_map(function (array $row): array {
            $days = array_map('intval', array_keys(array_filter((array) ($row['record']?->realisasi_cek ?? []))));
            sort($days);

            return $days;
        }, $rows);
    }
}
