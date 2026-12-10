<?php

namespace App\Services\Har;

use App\Enums\MaintenanceScope;
use App\Enums\SchedulePlanType;
use App\Models\HarJadwalP0P5;
use App\Models\MaintenanceSchedule;

/**
 * Keeps the Rencana & Realisasi Pemeliharaan sheets of Akses 2
 * (maintenance_schedules, scope har) and the Jadwal / Laporan P0 - P5 of
 * Akses 1 (har_jadwal_p0_p5s) in step (user, 2026-12-10). The P0 - P5 day
 * codes (rencana, realisasi) and the realisasi durations are shared; jam
 * operasi, keterangan and the out-of-service note stay per page.
 *
 * Every save of a {@see HarJadwalP0P5} mirrors into the two har sheets (model
 * event), and the Akses 2 page writes its har day maps into HarJadwalP0P5.
 */
class HarP0P5ScheduleSync
{
    /** Copies the P0 - P5 day maps of a jadwal into the two har sheets. */
    public static function mirror(HarJadwalP0P5 $jadwal): void
    {
        $sheets = [
            SchedulePlanType::Rencana->value => ['schedule_data' => self::days($jadwal->rencana)],
            SchedulePlanType::Realisasi->value => ['schedule_data' => self::days($jadwal->realisasi), 'durasi_data' => self::days($jadwal->durasi)],
        ];

        foreach ($sheets as $plan => $values) {
            $sheet = MaintenanceSchedule::query()->firstOrNew([
                'unit_id' => $jadwal->unit_id,
                'year' => $jadwal->year,
                'month' => $jadwal->month,
                'engine_id' => $jadwal->machine_id,
                'scope' => MaintenanceScope::Har->value,
                'plan_type' => $plan,
            ]);

            if (! $sheet->exists && collect($values)->every(fn (array $days): bool => $days === [])) {
                continue;
            }

            $sheet->fill($values);
            $sheet->input_by ??= $jadwal->input_by;

            if ($sheet->isDirty()) {
                $sheet->save();
            }
        }
    }

    /**
     * Writes the har day maps saved on the Akses 2 page into the Jadwal
     * P0 - P5 of the machine (its own event then mirrors the same values back).
     *
     * @param  array<string, string>  $rencana
     * @param  array<string, string>  $realisasi
     * @param  array<string, string>  $durasi
     */
    public static function fromSheets(int $unitId, int $machineId, int $year, int $month, array $rencana, array $realisasi, array $durasi, ?int $userId): void
    {
        $jadwal = HarJadwalP0P5::query()->firstOrNew([
            'unit_id' => $unitId,
            'machine_id' => $machineId,
            'year' => $year,
            'month' => $month,
        ]);

        if (! $jadwal->exists && $rencana === [] && $realisasi === [] && $durasi === []) {
            return;
        }

        $jadwal->fill(['rencana' => $rencana, 'realisasi' => $realisasi, 'durasi' => $durasi]);

        if (! $jadwal->exists || $jadwal->isDirty()) {
            $jadwal->input_by = $userId;
            $jadwal->save();
        }
    }

    /**
     * A day map without blanks, keys as strings.
     *
     * @param  array<int|string, mixed>|null  $map
     * @return array<string, string>
     */
    public static function days(?array $map): array
    {
        return collect($map ?? [])
            ->filter(fn ($value): bool => $value !== null && trim((string) $value) !== '')
            ->mapWithKeys(fn ($value, $day): array => [(string) $day => trim((string) $value)])
            ->all();
    }
}
