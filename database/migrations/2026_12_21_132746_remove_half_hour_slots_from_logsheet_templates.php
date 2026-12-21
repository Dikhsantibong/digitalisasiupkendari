<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The logsheet is filled per whole hour (user, 2026-12-21): drop every
 * half-hour slot ("17:30", "19:30", …) from the templates' time_slots and
 * the slots of each lembar. Data only — no column changes; readings are
 * never touched (a lembar left without slots falls back to the hourly
 * default).
 */
return new class extends Migration
{
    public function up(): void
    {
        $hourly = fn (array $slots): array => array_values(array_filter($slots, fn ($slot): bool => ! is_string($slot) || str_ends_with($slot, ':00')));

        foreach (DB::table('logsheet_templates')->get(['id', 'time_slots', 'sheets']) as $template) {
            $changes = [];

            $timeSlots = $template->time_slots !== null ? json_decode((string) $template->time_slots, true) : null;
            if (is_array($timeSlots) && $hourly($timeSlots) !== array_values($timeSlots)) {
                $changes['time_slots'] = $hourly($timeSlots) === [] ? null : json_encode($hourly($timeSlots));
            }

            $sheets = $template->sheets !== null ? json_decode((string) $template->sheets, true) : null;
            if (is_array($sheets)) {
                $cleaned = array_map(function ($sheet) use ($hourly) {
                    if (is_array($sheet) && is_array($sheet['slots'] ?? null)) {
                        $sheet['slots'] = $hourly($sheet['slots']);
                    }

                    return $sheet;
                }, $sheets);

                if ($cleaned !== $sheets) {
                    $changes['sheets'] = json_encode($cleaned);
                }
            }

            if ($changes !== []) {
                DB::table('logsheet_templates')->where('id', $template->id)->update($changes);
            }
        }
    }

    /**
     * Removed slots cannot be told apart afterwards; nothing to restore.
     */
    public function down(): void {}
};
