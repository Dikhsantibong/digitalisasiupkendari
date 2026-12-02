<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keterangan per tanggal (col => text) of a Logistik sheet row — the reason a
 * Patrol Checklist item is Tidak Normal (T) that day (user, 2026-12-03).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('logistik_jadwal_rows', function (Blueprint $table) {
            $table->json('day_notes')->nullable()->after('days');
        });
    }

    public function down(): void
    {
        Schema::table('logistik_jadwal_rows', function (Blueprint $table) {
            $table->dropColumn('day_notes');
        });
    }
};
