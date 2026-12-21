<?php

use App\Enums\PermissionName;
use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Broadcast WhatsApp otomatis (user, 2026-12-21): templates of the chat,
 * destinations (WhatsApp groups / numbers, optionally one unit's data), daily
 * schedules and the log of every message (its text, status, retries and the
 * manual fallback). New tables only; and the permission `broadcast.kelola`
 * (Super Admin holds it through the Gate::before bypass).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('broadcast_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->text('body');
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('broadcast_targets', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('type', 10)->default('group');
            $table->string('destination', 120);
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('broadcast_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('broadcast_template_id')->constrained('broadcast_templates')->cascadeOnDelete();
            $table->string('send_time', 5);
            $table->json('days')->nullable();
            $table->string('data_day', 10)->default('kemarin');
            $table->boolean('is_active')->default(true);
            $table->date('last_run_on')->nullable();
            $table->timestamps();
        });

        Schema::create('broadcast_schedule_target', function (Blueprint $table) {
            $table->foreignId('broadcast_schedule_id')->constrained('broadcast_schedules')->cascadeOnDelete();
            $table->foreignId('broadcast_target_id')->constrained('broadcast_targets')->cascadeOnDelete();
            $table->primary(['broadcast_schedule_id', 'broadcast_target_id']);
        });

        Schema::create('broadcast_logs', function (Blueprint $table) {
            $table->id();
            $table->string('dedupe_key', 120)->unique();
            $table->foreignId('broadcast_schedule_id')->nullable()->constrained('broadcast_schedules')->nullOnDelete();
            $table->foreignId('broadcast_template_id')->nullable()->constrained('broadcast_templates')->nullOnDelete();
            $table->foreignId('broadcast_target_id')->nullable()->constrained('broadcast_targets')->nullOnDelete();
            $table->string('target_name', 120);
            $table->string('destination', 120);
            $table->date('data_date');
            $table->longText('message');
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->string('driver', 20)->nullable();
            $table->string('sent_via', 20)->nullable();
            $table->string('provider_message_id', 120)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Permission::query()->firstOrCreate(
            ['name' => PermissionName::BroadcastManage->value],
            ['group' => PermissionName::BroadcastManage->group(), 'display_name' => PermissionName::BroadcastManage->label()],
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('broadcast_logs');
        Schema::dropIfExists('broadcast_schedule_target');
        Schema::dropIfExists('broadcast_schedules');
        Schema::dropIfExists('broadcast_targets');
        Schema::dropIfExists('broadcast_templates');
        Permission::query()->where('name', PermissionName::BroadcastManage->value)->delete();
    }
};
