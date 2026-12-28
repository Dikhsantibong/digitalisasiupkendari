<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * User, 2026-12-28: only the units the application has been introduced to are
 * open; the Super Admin opens the others one by one (menu Unit Pembangkit).
 * Closing only hides: no data is changed or removed. UP Kendari (type `up`,
 * the head office, not a pembangkit) is left as it is.
 */
return new class extends Migration
{
    /** PLTD Poasia, PLTD Poasia Containerized, PLTD Wua-Wua, PLTD Langara. */
    private const OPEN = ['PLTD-POASIA', 'PLTD-POASIA-CONT', 'PLTD-WUAWUA', 'PLTD-LANGARA'];

    public function up(): void
    {
        // A database without these units (a new installation, the tests) keeps what it has.
        if (DB::table('units')->whereIn('code', self::OPEN)->count() !== count(self::OPEN)) {
            return;
        }

        DB::table('units')->whereIn('code', self::OPEN)->update(['is_active' => true]);
        DB::table('units')->whereNotIn('code', self::OPEN)->where('type', '!=', 'up')->update(['is_active' => false]);
    }

    /** Which units were open before is not known here: open them in Unit Pembangkit. */
    public function down(): void {}
};
