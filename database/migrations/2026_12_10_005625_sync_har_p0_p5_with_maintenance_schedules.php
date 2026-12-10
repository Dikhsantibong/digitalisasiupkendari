<?php

use App\Enums\MaintenanceScope;
use App\Enums\SchedulePlanType;
use App\Models\HarJadwalP0P5;
use App\Models\MaintenanceSchedule;
use App\Services\Har\HarP0P5ScheduleSync;
use Illuminate\Database\Migrations\Migration;

/**
 * Rencana & Realisasi Pemeliharaan (Akses 2) and the Jadwal P0 - P5 (Akses 1)
 * are one schedule from now on (user, 2026-12-10). Aligns the months saved
 * before: the Jadwal P0 - P5 wins where it exists; a machine-month that only
 * the Akses 2 sheets hold becomes a Jadwal P0 - P5.
 */
return new class extends Migration
{
    public function up(): void
    {
        HarJadwalP0P5::query()->orderBy('id')->each(fn (HarJadwalP0P5 $jadwal) => HarP0P5ScheduleSync::mirror($jadwal));

        MaintenanceSchedule::query()
            ->where('scope', MaintenanceScope::Har->value)
            ->whereNotNull('engine_id')
            ->get()
            ->groupBy(fn (MaintenanceSchedule $s): string => "{$s->unit_id}:{$s->engine_id}:{$s->year}:{$s->month}")
            ->each(function ($sheets): void {
                $first = $sheets->first();
                $exists = HarJadwalP0P5::query()->where('unit_id', $first->unit_id)->where('machine_id', $first->engine_id)
                    ->where('year', $first->year)->where('month', $first->month)->exists();

                if ($exists) {
                    return;
                }

                $rencana = $sheets->firstWhere('plan_type', SchedulePlanType::Rencana);
                $realisasi = $sheets->firstWhere('plan_type', SchedulePlanType::Realisasi);

                HarP0P5ScheduleSync::fromSheets(
                    $first->unit_id, $first->engine_id, $first->year, $first->month,
                    HarP0P5ScheduleSync::days($rencana?->schedule_data),
                    HarP0P5ScheduleSync::days($realisasi?->schedule_data),
                    HarP0P5ScheduleSync::days($realisasi?->durasi_data),
                    $realisasi?->input_by ?? $rencana?->input_by,
                );
            });
    }

    public function down(): void
    {
        // Data alignment only.
    }
};
