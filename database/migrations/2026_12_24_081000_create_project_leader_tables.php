<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laporan of the Project Leader (user, 2026-12-24): its monthly inputs, one row
 * per lembar, unit and month (App\Support\ProjectLeaderSheets), and the saved
 * documents of the Laporan Koordinator Project and Integritas Layanan Publik.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_leader_sheets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->string('sheet', 32);
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('year');
            $table->json('rows');
            $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['unit_id', 'sheet', 'month', 'year'], 'project_leader_sheets_period_unique');
        });

        Schema::create('project_leader_document_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('year');
            $table->string('document_number')->nullable();
            $table->string('format')->default('html');
            $table->longText('content_html')->nullable();
            $table->json('content_grid')->nullable();
            $table->unsignedSmallInteger('content_version')->default(1);
            $table->json('snapshot')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['unit_id', 'type', 'month', 'year'], 'project_leader_documents_period_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_leader_document_records');
        Schema::dropIfExists('project_leader_sheets');
    }
};
