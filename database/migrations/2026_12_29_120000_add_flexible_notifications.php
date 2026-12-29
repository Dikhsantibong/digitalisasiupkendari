<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifikasi se-fleksibel mungkin (user, 2026-12-29): the texts, the channels
 * and the recipients of every built-in notification (null = built-in), and the
 * notifications the Super Admin writes and schedules himself.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('reminder_settings', function (Blueprint $table) {
            $table->json('texts')->nullable()->after('values');
            $table->json('channels')->nullable()->after('texts');
            $table->json('audience')->nullable()->after('channels');
        });

        Schema::create('custom_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->text('body');
            $table->string('url', 500)->nullable();
            $table->string('tone', 12)->default('info');
            $table->json('audience');
            $table->boolean('send_bell')->default(true);
            $table->boolean('send_push')->default(true);
            $table->boolean('show_panel')->default(false);
            $table->boolean('panel_closable')->default(true);
            $table->unsignedSmallInteger('panel_hours')->default(24);
            $table->string('frequency', 12);
            $table->json('times')->nullable();
            $table->json('days')->nullable();
            $table->json('dates')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true)->index();
            // Slots up to this moment do not count: set when the schedule is made, changed or switched on.
            $table->timestamp('runs_after')->nullable();
            // The slot (WITA, Y-m-d H:i) the bell and the phones already got.
            $table->string('last_slot', 16)->nullable();
            // "Kirim sekarang": pressed at, and still waiting to be sent.
            $table->timestamp('manual_at')->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->unsignedInteger('last_sent_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('custom_notifications');

        Schema::table('reminder_settings', function (Blueprint $table) {
            $table->dropColumn(['texts', 'channels', 'audience']);
        });
    }
};
