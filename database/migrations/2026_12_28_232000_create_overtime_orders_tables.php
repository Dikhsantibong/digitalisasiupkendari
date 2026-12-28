<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Form lembur of the Pengajuan Absensi (user, 2026-12-28): the Surat
     * Perintah Kerja Lembur (SPKL) of MKP, the employees it assigns, and its
     * three signers (menugaskan, memeriksa, mengetahui). `starts_at` and
     * `ends_at` hold the local (WITA) date and hour as written on the form.
     */
    public function up(): void
    {
        Schema::create('overtime_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('sequence');
            $table->string('number', 60);
            $table->string('division', 30);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('day_type', 20);
            $table->text('description');
            $table->string('target');
            $table->text('reason');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->text('result')->nullable();
            $table->string('status', 30);
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['unit_id', 'year', 'month', 'sequence']);
            $table->index(['unit_id', 'status']);
            $table->index(['unit_id', 'starts_at']);
        });

        Schema::create('overtime_order_employees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('overtime_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('nip')->nullable();
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['overtime_order_id', 'employee_id']);
        });

        Schema::create('overtime_order_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('overtime_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('sequence');
            $table->string('stage', 20);
            $table->string('position');
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('nip')->nullable();
            $table->foreignId('signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_at')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['overtime_order_id', 'sequence']);
            $table->index(['employee_id', 'signed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('overtime_order_steps');
        Schema::dropIfExists('overtime_order_employees');
        Schema::dropIfExists('overtime_orders');
    }
};
