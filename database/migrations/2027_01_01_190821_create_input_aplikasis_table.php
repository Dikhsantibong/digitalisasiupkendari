<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laporan Input Data Aplikasi of Operasi, Pemeliharaan and PdM (user, 2027-01-02):
 * one row per aplikasi, unit and month, with the days its data was input.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('input_aplikasis', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->string('module', 20);
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('nama');
            $table->json('days')->nullable();
            $table->unsignedSmallInteger('target')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['unit_id', 'module', 'year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('input_aplikasis');
    }
};
