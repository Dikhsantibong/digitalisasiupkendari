<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Infografis Data Engine (user, 2026-12-28: pukul 06, 11, 14, 18 dan 19). The
 * schedules per jam that already send the Laporan Data Engine per unit get
 * those hours; every other schedule stays as it is. broadcast_logs.card = the
 * data the picture of a message is drawn from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('broadcast_schedules', function (Blueprint $table) {
            $table->json('image_hours')->nullable()->after('unit_ids');
        });

        Schema::table('broadcast_logs', function (Blueprint $table) {
            $table->json('card')->nullable()->after('message');
        });

        DB::table('broadcast_schedules')
            ->where('frequency', 'per_jam')
            ->where('per_unit', true)
            ->whereIn('broadcast_template_id', DB::table('broadcast_templates')->where('body', 'like', '%[[blok:data_engine]]%')->pluck('id'))
            ->update(['image_hours' => json_encode([6, 11, 14, 18, 19])]);
    }

    public function down(): void
    {
        Schema::table('broadcast_logs', function (Blueprint $table) {
            $table->dropColumn('card');
        });

        Schema::table('broadcast_schedules', function (Blueprint $table) {
            $table->dropColumn('image_hours');
        });
    }
};
