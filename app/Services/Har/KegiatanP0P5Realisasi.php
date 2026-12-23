<?php

namespace App\Services\Har;

use App\Enums\MaintenanceScope;
use App\Enums\SchedulePlanType;
use App\Models\HarInspeksiP0P5;
use App\Models\HarJadwalP0P5;
use App\Models\HarLaporanKegiatan;
use App\Models\Machine;
use App\Models\MaintenanceSchedule;
use Illuminate\Support\Carbon;

/**
 * A P0 - P5 picked as Jenis HAR in the Laporan Kegiatan Pemeliharaan
 * (Pengusahaan) is the realisasi of that machine & tanggal in the Jadwal
 * P0 - P5 (user, 2026-12-23).
 *
 * Only what a save really changed is written, one day cell at a time: a cell
 * someone filled with another code is kept, and a cell cleared by hand on the
 * jadwal is not filled again by saving the report without changing that entry.
 * The realisasi sheet of Rencana & Realisasi Pemeliharaan, which the TL edits
 * apart from the jadwal, gets the same single cells and never a full mirror.
 */
class KegiatanP0P5Realisasi
{
    /**
     * The code per "machine id|date" in every saved report of these units
     * (Mesin and Listrik, any report month) on the given dates. The highest
     * code counts when a machine has several on one date.
     *
     * @param  list<int>  $unitIds
     * @param  list<string>  $dates  Y-m-d
     * @return array<string, string>
     */
    public function codes(array $unitIds, array $dates): array
    {
        if ($dates === []) {
            return [];
        }

        $machines = Machine::query()->whereIn('unit_id', $unitIds)->where('is_active', true)->get(['id', 'unit_id', 'name'])
            ->groupBy(fn (Machine $machine): string => mb_strtoupper(trim((string) $machine->name)));

        $codes = [];
        $entries = HarLaporanKegiatan::query()->whereIn('unit_id', $unitIds)
            ->whereDate('activity_date', '>=', min($dates))->whereDate('activity_date', '<=', max($dates))
            ->get(['id', 'source_unit_id', 'activity_date', 'groups']);

        foreach ($entries as $entry) {
            $date = $entry->activity_date->toDateString();
            if (! in_array($date, $dates, true)) {
                continue;
            }

            foreach ($entry->groups ?? [] as $group) {
                $code = strtoupper(trim((string) ($group['jenis_har'] ?? '')));
                $named = $machines->get(mb_strtoupper(trim((string) ($group['mesin'] ?? ''))));
                if ($named === null || preg_match('/^P[0-5]$/', $code) !== 1) {
                    continue;
                }

                // The same machine name can exist in several pembangkit: the entry's own one, else the only one.
                $machine = $named->firstWhere('unit_id', $entry->source_unit_id) ?? ($named->count() === 1 ? $named->first() : null);
                if ($machine !== null) {
                    $key = "{$machine->id}|{$date}";
                    $codes[$key] = max($codes[$key] ?? '', $code);
                }
            }
        }

        return $codes;
    }

    /**
     * Writes the difference between the codes before and after a save.
     *
     * @param  array<string, string>  $before
     * @param  array<string, string>  $after
     * @return array{recorded: list<string>, kept: list<string>} the new cells, and those kept because they hold another code
     */
    public function apply(array $before, array $after, ?int $userId): array
    {
        $result = ['recorded' => [], 'kept' => []];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
            $old = $before[$key] ?? null;
            $new = $after[$key] ?? null;
            if ($old === $new) {
                continue;
            }

            [$machineId, $date] = explode('|', $key);
            $machine = Machine::query()->findOrFail((int) $machineId);
            $day = Carbon::parse($date);

            // A saved Job Card of that date still proves the realisasi.
            if ($new === null && HarInspeksiP0P5::query()->where('machine_id', $machine->id)->whereDate('inspection_date', $date)->exists()) {
                continue;
            }

            $current = $this->writeCell($machine, $day, $old, $new, $userId);
            if ($new !== null) {
                $result[$current === $new ? 'recorded' : 'kept'][] = "{$machine->name} {$day->format('d/m/Y')} ({$current})";
            }
        }

        return $result;
    }

    /** Updates the day in the jadwal and in the TL's realisasi sheet; returns the jadwal's code. */
    private function writeCell(Machine $machine, Carbon $date, ?string $old, ?string $new, ?int $userId): ?string
    {
        $period = ['unit_id' => $machine->unit_id, 'year' => $date->year, 'month' => $date->month];
        $jadwal = HarJadwalP0P5::query()->lockForUpdate()->firstOrNew($period + ['machine_id' => $machine->id]);
        $realisasi = $this->withDay($jadwal->realisasi, $date->day, $old, $new);

        if ($realisasi !== HarP0P5ScheduleSync::days($jadwal->realisasi)) {
            $jadwal->realisasi = $realisasi;
            $jadwal->input_by ??= $userId;
            // Quietly: the model event mirrors the whole month over the TL's own sheet edits.
            $jadwal->saveQuietly();
        }

        $sheet = MaintenanceSchedule::query()->lockForUpdate()->firstOrNew($period + [
            'engine_id' => $machine->id,
            'scope' => MaintenanceScope::Har->value,
            'plan_type' => SchedulePlanType::Realisasi->value,
        ]);
        $days = $sheet->exists ? $this->withDay($sheet->schedule_data, $date->day, $old, $new) : $realisasi;

        if ($days !== HarP0P5ScheduleSync::days($sheet->schedule_data)) {
            $sheet->schedule_data = $days;
            if (! $sheet->exists) {
                $sheet->durasi_data = HarP0P5ScheduleSync::days($jadwal->durasi);
            }
            $sheet->input_by ??= $userId;
            $sheet->save();
        }

        return $realisasi[(string) $date->day] ?? null;
    }

    /**
     * The day map with one day set or cleared; another code typed there stays.
     *
     * @param  array<int|string, mixed>|null  $map
     * @return array<string, string>
     */
    private function withDay(?array $map, int $day, ?string $old, ?string $new): array
    {
        $days = HarP0P5ScheduleSync::days($map);
        $current = isset($days[(string) $day]) ? strtoupper($days[(string) $day]) : null;

        if ($current !== null && $current !== $old) {
            return $days;
        }

        if ($new === null) {
            unset($days[(string) $day]);
        } else {
            $days[(string) $day] = $new;
        }

        return $days;
    }
}
