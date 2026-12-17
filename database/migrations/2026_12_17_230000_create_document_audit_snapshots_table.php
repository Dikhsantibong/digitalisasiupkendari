<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_audit_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('fingerprint', 64)->index();
            $table->string('category', 60);
            $table->string('document_title', 255);
            $table->string('route_name', 120)->nullable();
            $table->string('source_url', 500)->nullable();
            $table->string('module', 40)->nullable();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->foreignId('service_unit_id')->nullable()->constrained('service_units')->nullOnDelete();
            $table->unsignedTinyInteger('period_month')->nullable();
            $table->unsignedSmallInteger('period_year')->nullable();
            $table->date('period_date')->nullable();
            $table->string('period_label', 120)->nullable();
            $table->string('document_hash', 64);
            $table->unsignedSmallInteger('page_count')->default(1);
            $table->foreignId('exported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('exported_by_name', 150)->nullable();
            $table->string('exported_by_email', 150)->nullable();
            $table->string('exported_by_role', 120)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('generated_at');
            $table->timestamps();

            $table->index(['unit_id', 'generated_at']);
            $table->index(['service_unit_id', 'generated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_audit_snapshots');
    }
};
