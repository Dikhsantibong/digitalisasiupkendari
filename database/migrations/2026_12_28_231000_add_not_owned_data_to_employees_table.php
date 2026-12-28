<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The numbers a pegawai said they do not have ("Tidak punya": NPWP, BPJS, DPLK)
 * while completing the own profile, so the pemberitahuan can end (user, 2026-12-28).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->json('not_owned_data')->nullable()->after('dplk_account_number');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('not_owned_data');
        });
    }
};
