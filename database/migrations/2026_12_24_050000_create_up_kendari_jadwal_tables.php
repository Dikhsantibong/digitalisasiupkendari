<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The yearly jadwal of UP Kendari (user, 2026-12-24): the settings of each
     * sheet & year, and the rencana / realisasi weeks per pembangkit.
     */
    public function up(): void
    {
        Schema::create('up_kendari_jadwal_sheets', function (Blueprint $table): void {
            $table->id();
            $table->string('jadwal', 40);
            $table->unsignedSmallInteger('year');
            $table->json('settings');
            $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['jadwal', 'year']);
        });

        Schema::create('up_kendari_jadwal_rows', function (Blueprint $table): void {
            $table->id();
            $table->string('jadwal', 40);
            $table->unsignedSmallInteger('year');
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_unit_id')->constrained('units')->cascadeOnDelete();
            $table->string('lama_perjalanan', 20)->nullable();
            $table->json('rencana')->nullable();
            $table->json('realisasi')->nullable();
            $table->timestamps();

            $table->unique(['jadwal', 'year', 'site_unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('up_kendari_jadwal_rows');
        Schema::dropIfExists('up_kendari_jadwal_sheets');
    }
};
