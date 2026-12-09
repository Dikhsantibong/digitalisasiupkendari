<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Status mesin per jam (user, 2026-12-09): "HH:MM" => OPS/RSH/FO/MO/PO/MB,
     * the source of Jam Pembangkit and Jumlah Kali Gangguan.
     */
    public function up(): void
    {
        Schema::table('operator_logsheets', function (Blueprint $table) {
            $table->json('slot_statuses')->nullable()->after('machine_status_note');
        });
    }

    public function down(): void
    {
        Schema::table('operator_logsheets', function (Blueprint $table) {
            $table->dropColumn('slot_statuses');
        });
    }
};
