<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fuel Facility — Form Analisa Air Pendingin (Make Up / Raw Water), user
     * 2026-12-09: one sheet per unit per month, readings per tanggal.
     */
    public function up(): void
    {
        Schema::create('fuel_facility_cooling_water_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->json('readings')->nullable();
            $table->text('catatan')->nullable();
            $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['unit_id', 'year', 'month'], 'ff_cooling_water_unit_period_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fuel_facility_cooling_water_analyses');
    }
};
