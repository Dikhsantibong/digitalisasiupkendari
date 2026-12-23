<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jadwal Kegiatan (user, 2026-12-23): days are ticked from the field input, and
 * stay adjustable by hand. `jadwal_off` keeps the input days taken off by hand.
 */
return new class extends Migration
{
    private const TABLES = [
        'k3_kegiatan_rutins',
        'operasi_jadwal_kegiatans',
        'har_jadwal_harians',
        'pdm_jadwal_harians',
        'logistik_jadwal_rows',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->json('jadwal_off')->nullable());
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('jadwal_off'));
        }
    }
};
