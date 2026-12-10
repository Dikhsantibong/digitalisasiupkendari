<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Eviden foto per kegiatan of the Laporan Kegiatan Pemeliharaan (user,
     * 2026-12-11): a list of public-disk paths; null for entries without photos.
     */
    public function up(): void
    {
        Schema::table('har_laporan_kegiatans', function (Blueprint $table): void {
            $table->json('photos')->nullable()->after('no_wo_spki');
        });
    }

    public function down(): void
    {
        Schema::table('har_laporan_kegiatans', function (Blueprint $table): void {
            $table->dropColumn('photos');
        });
    }
};
