<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The CBM/PDM measurement formulir of UP Kendari (user, 2026-12-24).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('up_kendari_formulir_records', function (Blueprint $table): void {
            $table->id();
            $table->string('formulir', 40);
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_unit_id')->constrained('units')->cascadeOnDelete();
            $table->date('measured_at');
            $table->string('engine', 150)->nullable();
            $table->string('nomor_seri', 100)->nullable();
            $table->string('titik_ambil_data', 150)->nullable();
            $table->string('merk_tipe_oli', 150)->nullable();
            $table->json('values');
            $table->text('analisa')->nullable();
            $table->text('rekomendasi')->nullable();
            $table->text('keterangan')->nullable();
            $table->json('photos')->nullable();
            $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['formulir', 'measured_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('up_kendari_formulir_records');
    }
};
