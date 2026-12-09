<?php

namespace App\Http\Controllers\Har;

use App\Models\HarJadwalPatrolCheck;
use App\Models\Unit;

/**
 * Jadwal Piket Patrol Check Harian Pemeliharaan: the petugas are the unit's
 * Harmes / Harlist (user, 2026-12-10 — no longer the shift operators); the
 * realisasi also comes from the Patrol Check Pemeliharaan input.
 */
class JadwalPatrolCheckController extends BasePetugasJadwalController
{
    protected function modelClass(): string
    {
        return HarJadwalPatrolCheck::class;
    }

    protected function scheduleKey(): string
    {
        return 'har:patrol-check';
    }

    protected function page(): string
    {
        return 'har/jadwal/patrol-check/index';
    }

    protected function title(): string
    {
        return 'Jadwal Piket Patrol Check Harian';
    }

    protected function filePrefix(): string
    {
        return 'Jadwal_Patrol_Check';
    }

    protected function dayLabel(): string
    {
        return 'Hari Piket';
    }

    protected function inputDays(Unit $unit, int $year, int $month, array $rows): array
    {
        return $this->realisasiSync->harPatrolDaysForRows($unit->id, $year, $month, array_map(fn (array $row): array => [
            'employee_id' => $row['employee_id'],
            'rencana' => (array) ($row['record']?->rencana ?? []),
        ], $rows));
    }
}
