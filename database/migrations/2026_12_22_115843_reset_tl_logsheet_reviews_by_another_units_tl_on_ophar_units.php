<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The TL step of the Logsheet daily review on a unit with its own TL Ophar
 * (PLTD Langara) belongs to that TL Ophar, not to the TL Operasi of another
 * unit of the UL such as PLTD Wua-Wua (user, 2026-12-22). This clears the TL
 * marks left by such a TL Operasi, so the unit's TL Ophar approves those days
 * again. The Koordinator marks, the readings and every other unit stay as
 * they are.
 *
 * A mark is cleared only when its reviewer holds the TL Operasi role and has
 * no TL Operasi / TL Ophar assignment on the unit itself. The cleared marks are
 * written to storage/app/private/migration-backups first; down() puts back
 * those still empty.
 */
return new class extends Migration
{
    private const BACKUP_PREFIX = 'migration-backups/operator_logsheet_reviews_tl_ophar_units_';

    public function up(): void
    {
        $roleIds = DB::table('roles')->whereIn('name', ['tl_operasi', 'tl_ophar'])->pluck('id', 'name');
        if (! $roleIds->has('tl_operasi')) {
            return;
        }

        $wrong = DB::table('operator_logsheet_reviews as review')
            ->join('units', 'units.id', '=', 'review.unit_id')
            ->where('units.tl_structure', 'ophar')
            ->whereNotNull('review.tl_user_id')
            ->whereNotNull('review.tl_reviewed_at')
            // The reviewer is a TL Operasi…
            ->whereExists(fn ($query) => $query->select(DB::raw(1))->from('role_assignments')
                ->whereColumn('role_assignments.user_id', 'review.tl_user_id')
                ->where('role_assignments.role_id', $roleIds->get('tl_operasi')))
            // …who is not a TL of the unit itself.
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('role_assignments')
                ->whereColumn('role_assignments.user_id', 'review.tl_user_id')
                ->whereColumn('role_assignments.unit_id', 'review.unit_id')
                ->whereIn('role_assignments.role_id', $roleIds->values()->all()))
            ->get(['review.id', 'review.unit_id', 'review.log_date', 'review.tl_user_id', 'review.tl_name', 'review.tl_reviewed_at']);

        if ($wrong->isEmpty()) {
            return;
        }

        Storage::disk('local')->put(
            self::BACKUP_PREFIX.now()->format('Ymd_His').'.json',
            json_encode($wrong->values()->all(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        );

        DB::table('operator_logsheet_reviews')->whereIn('id', $wrong->pluck('id')->all())->update([
            'tl_user_id' => null,
            'tl_name' => null,
            'tl_reviewed_at' => null,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $files = collect(Storage::disk('local')->files('migration-backups'))
            ->filter(fn (string $file): bool => str_starts_with($file, self::BACKUP_PREFIX))
            ->sort()
            ->values();

        if ($files->isEmpty()) {
            return;
        }

        $rows = json_decode((string) Storage::disk('local')->get($files->last()), true, flags: JSON_THROW_ON_ERROR);

        foreach ($rows as $row) {
            // Only where nobody approved the day again since.
            DB::table('operator_logsheet_reviews')->where('id', $row['id'])->whereNull('tl_reviewed_at')->update([
                'tl_user_id' => DB::table('users')->where('id', $row['tl_user_id'])->exists() ? $row['tl_user_id'] : null,
                'tl_name' => $row['tl_name'],
                'tl_reviewed_at' => $row['tl_reviewed_at'],
            ]);
        }
    }
};
