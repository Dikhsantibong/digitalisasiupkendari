<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Logsheet CCR 1 PLTD Poasia (user, 2026-12-11): the Power sub kolom "MW"
 * reads "kW". Only the label and satuan change — the code (CCR1_POWER_MW) and
 * the values already typed are kept as they are, no conversion.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('logsheet_parameters')
            ->where('sheet_key', 'ccr-01')
            ->where('code', 'CCR1_POWER_MW')
            ->update(['sub_channel' => 'kW', 'unit_of_measure' => 'kW', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('logsheet_parameters')
            ->where('sheet_key', 'ccr-01')
            ->where('code', 'CCR1_POWER_MW')
            ->update(['sub_channel' => 'MW', 'unit_of_measure' => 'MW', 'updated_at' => now()]);
    }
};
