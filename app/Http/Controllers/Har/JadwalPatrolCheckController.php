<?php

namespace App\Http\Controllers\Har;

use App\Models\HarJadwalPatrolCheck;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Har\HarFieldStaff;
use App\Services\Har\PatrolCheckP0P5Plan;
use App\Services\Har\PetugasDutyPlanner;
use App\Services\Jadwal\JadwalRealisasiSync;
use App\Services\Notifications\EventNotifier;

/**
 * Jadwal Piket Patrol Check Harian Pemeliharaan: the petugas are the unit's
 * Harmes / Harlist (user, 2026-12-10 — no longer the shift operators); the
 * realisasi also comes from the Patrol Check Pemeliharaan input. The dates
 * and mesin follow the Jadwal P0 - P5 (user, 2027-01-02).
 */
class JadwalPatrolCheckController extends BasePetugasJadwalController
{
    public function __construct(
        ActivityLogger $activityLogger,
        EventNotifier $notifier,
        JadwalRealisasiSync $realisasiSync,
        HarFieldStaff $fieldStaff,
        PetugasDutyPlanner $planner,
        private readonly PatrolCheckP0P5Plan $p0p5Plan,
    ) {
        parent::__construct($activityLogger, $notifier, $realisasiSync, $fieldStaff, $planner);
    }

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

    /** The mesin patrolled: those with a P0 - P5 rencana this month (also read by the Laporan Pemeliharaan). */
    public function machines(Unit $unit, int $year, int $month): array
    {
        return $this->p0p5Plan->machines($unit, $year, $month);
    }

    protected function fixedDays(Unit $unit, int $year, int $month): array
    {
        return $this->p0p5Plan->days($unit, $year, $month);
    }

    protected function autoFillMessage(bool $fromShift, int $fixedDays): string
    {
        if ($fixedDays === 0) {
            return 'Jadwal P0 - P5 bulan ini belum diisi. '.parent::autoFillMessage($fromShift, $fixedDays);
        }

        return "{$this->title()} diisi otomatis pada {$fixedDays} tanggal sesuai Jadwal P0 - P5, "
            .($fromShift ? 'petugas menurut Jadwal Shift Harmes / Harlist.' : 'petugas bergiliran karena Jadwal Shift Harmes / Harlist belum diisi.');
    }
}
