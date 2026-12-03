<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Eviden foto per titik Inspeksi Fire Alarm (user, 2026-12-03).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('k3_fire_alarm_inspections', 'foto_eviden')) {
            return;
        }

        Schema::table('k3_fire_alarm_inspections', function (Blueprint $table) {
            $table->string('foto_eviden', 1000)->nullable()->after('keterangan');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('k3_fire_alarm_inspections', 'foto_eviden')) {
            return;
        }

        Schema::table('k3_fire_alarm_inspections', function (Blueprint $table) {
            $table->dropColumn('foto_eviden');
        });
    }
};
