<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('pdm_jadwal_piket_on_calls', 'realisasi')) {
            return;
        }

        Schema::table('pdm_jadwal_piket_on_calls', function (Blueprint $table): void {
            $table->json('realisasi')->nullable()->after('piket');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('pdm_jadwal_piket_on_calls', 'realisasi')) {
            return;
        }

        Schema::table('pdm_jadwal_piket_on_calls', function (Blueprint $table): void {
            $table->dropColumn('realisasi');
        });
    }
};
