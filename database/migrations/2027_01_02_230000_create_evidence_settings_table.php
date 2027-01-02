<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan Eviden (user, 2027-01-02): whether a foto eviden is wajib. No row =
 * wajib as built in, so the table starts empty and nothing changes until the
 * Super Admin sets it on the page.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('evidence_settings', function (Blueprint $table) {
            $table->id();
            $table->string('input', 60)->unique();
            $table->boolean('is_required')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('evidence_settings');
    }
};
