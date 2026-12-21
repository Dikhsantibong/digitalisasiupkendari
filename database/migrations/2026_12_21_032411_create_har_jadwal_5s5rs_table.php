<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jadwal Pelaksanaan 5S 5R Pemeliharaan (user, 2026-12-21): per unit + bulan,
 * baris pelaksana dengan rencana / realisasi per tanggal ({day: 1}). Realisasi
 * juga terisi otomatis dari Input Program 5S 5R Pemeliharaan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('har_jadwal_5s5rs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('uraian')->default('Pelaksanaan 5S 5R Pemeliharaan');
            $table->unsignedInteger('target')->default(4);
            $table->json('rencana')->nullable();
            $table->json('realisasi')->nullable();
            $table->text('keterangan')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['unit_id', 'year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('har_jadwal_5s5rs');
    }
};
