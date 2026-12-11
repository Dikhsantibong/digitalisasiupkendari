<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jadwal Pembuatan IK PdM and Jadwal Piket On Call PdM (user, 2026-12-11):
 * the same sheets as the Pemeliharaan ones, kept apart for PdM & Matlev.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pdm_jadwal_pembuatan_iks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedSmallInteger('no_urut')->nullable();
            $table->string('instruksi_kerja');
            $table->string('pic_pembuat')->nullable();
            $table->json('rencana_bulan')->nullable();
            $table->json('realisasi_bulan')->nullable();
            $table->string('keterangan')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['unit_id', 'year']);
        });

        Schema::create('pdm_jadwal_piket_on_calls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('nama');
            $table->string('no_hp')->nullable();
            $table->string('kategori')->default('PDM');
            $table->unsignedInteger('target')->default(15);
            $table->json('piket')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['unit_id', 'year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pdm_jadwal_piket_on_calls');
        Schema::dropIfExists('pdm_jadwal_pembuatan_iks');
    }
};
