<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Input Project of UP Kendari and the saved Laporan CBM, PDM & Maturity Level
 * per semester (user, 2026-12-24).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('up_kendari_project_records', function (Blueprint $table): void {
            $table->id();
            $table->string('input', 40);
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->date('dated_at')->nullable();
            $table->json('data');
            $table->json('specs')->nullable();
            $table->json('files')->nullable();
            $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['input', 'sort_order']);
            $table->index(['input', 'dated_at']);
        });

        Schema::create('up_kendari_document_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('semester');
            $table->unsignedSmallInteger('year');
            $table->string('document_number')->nullable();
            $table->string('format')->default('html');
            $table->longText('content_html')->nullable();
            $table->json('content_grid')->nullable();
            $table->unsignedSmallInteger('content_version')->default(1);
            $table->json('snapshot')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['unit_id', 'semester', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('up_kendari_document_records');
        Schema::dropIfExists('up_kendari_project_records');
    }
};
