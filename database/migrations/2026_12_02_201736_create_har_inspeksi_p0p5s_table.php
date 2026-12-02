<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Laporan Pemeriksaan P0 - P5 (Input Pemeliharaan, user 2026-12-02): one
     * N / T check per machine on each date planned in the Jadwal P0 - P5;
     * saving it marks the jadwal's realisasi with the planned code.
     */
    public function up(): void
    {
        Schema::create('har_inspeksi_p0p5s', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('machine_id')->constrained()->cascadeOnDelete();
            $table->date('inspection_date');
            // The planned code (P0–P5) of that date.
            $table->string('code', 4);
            // {item label: 'N' | 'T'}
            $table->json('results')->nullable();
            // Mulai / selesai (WITA) of the Job Card.
            $table->string('mulai', 5)->nullable();
            $table->string('selesai', 5)->nullable();
            $table->text('catatan')->nullable();
            $table->foreignId('inspected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['machine_id', 'inspection_date']);
            $table->index(['unit_id', 'inspection_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('har_inspeksi_p0p5s');
    }
};
