<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jadwal Patrol Check Operasi: one row per regu (A–D) per unit & month;
     * `rencana` maps day → shift code (P/S/M) from the Jadwal Shift, `realisasi`
     * holds days ticked by hand (the Patrol Check input is synced on read).
     */
    public function up(): void
    {
        Schema::create('operasi_patrol_check_jadwals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('regu', 5);
            $table->json('rencana')->nullable();
            $table->json('realisasi')->nullable();
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['unit_id', 'year', 'month', 'regu']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operasi_patrol_check_jadwals');
    }
};
