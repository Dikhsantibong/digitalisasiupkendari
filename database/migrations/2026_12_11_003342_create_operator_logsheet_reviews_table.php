<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daily review of the Logsheet Operator (user, 2026-12-11): one row per unit
 * and log date, reviewed first by the Koordinator Operasi, then the TL Operasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operator_logsheet_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->date('log_date');
            $table->foreignId('koordinator_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('koordinator_name')->nullable();
            $table->timestamp('koordinator_reviewed_at')->nullable();
            $table->foreignId('tl_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tl_name')->nullable();
            $table->timestamp('tl_reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['unit_id', 'log_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operator_logsheet_reviews');
    }
};
