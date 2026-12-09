<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jadwal Inventarisasi Tools & Material Pemeliharaan per petugas (user,
 * 2026-12-10): like the Jadwal Piket Patrol Check, one row per Harmes /
 * Harlist per month with the planned days (rencana), the realisasi typed on
 * the jadwal and the days recorded automatically when that petugas checks
 * the Material & Peralatan kelengkapan (realisasi_cek).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('har_jadwal_inventaris', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->json('rencana')->nullable();
            $table->json('realisasi')->nullable();
            $table->json('realisasi_cek')->nullable();
            $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['unit_id', 'employee_id', 'year', 'month'], 'har_jadwal_inventaris_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('har_jadwal_inventaris');
    }
};
