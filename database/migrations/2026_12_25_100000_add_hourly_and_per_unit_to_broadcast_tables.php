<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Broadcast per jam, satu pesan per unit (user, 2026-12-25). Existing schedules
 * stay daily with one message per tujuan: every new column has that default.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('broadcast_schedules', function (Blueprint $table) {
            $table->string('frequency', 10)->default('harian')->after('broadcast_template_id');
            $table->unsignedTinyInteger('until_hour')->nullable()->after('send_time');
            $table->boolean('per_unit')->default(false)->after('data_day');
            $table->json('unit_ids')->nullable()->after('per_unit');
            $table->string('last_run_hour', 13)->nullable()->after('last_run_on');
        });

        Schema::table('broadcast_logs', function (Blueprint $table) {
            $table->string('unit_name', 120)->nullable()->after('target_name');
            $table->string('data_slot', 5)->nullable()->after('data_date');
        });
    }

    public function down(): void
    {
        Schema::table('broadcast_logs', function (Blueprint $table) {
            $table->dropColumn(['unit_name', 'data_slot']);
        });

        Schema::table('broadcast_schedules', function (Blueprint $table) {
            $table->dropColumn(['frequency', 'until_hour', 'per_unit', 'unit_ids', 'last_run_hour']);
        });
    }
};
