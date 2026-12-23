<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master Pegawai (user, 2026-12-24): the BPJS and DPLK numbers the Laporan
 * Koordinator Project prints, and until when a sertifikat is valid. Everything
 * starts empty.
 */
return new class extends Migration
{
    private const COLUMNS = ['bpjs_kpj', 'bpjs_member_code', 'bpjs_health_number', 'dplk_account_number'];

    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            foreach (self::COLUMNS as $column) {
                $table->string($column, 32)->nullable();
            }
        });

        Schema::table('employee_certificates', function (Blueprint $table): void {
            $table->date('valid_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employee_certificates', fn (Blueprint $table) => $table->dropColumn('valid_until'));
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
    }
};
