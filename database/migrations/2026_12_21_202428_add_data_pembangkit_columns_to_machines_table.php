<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data Pembangkit Tenaga Listrik of the Laporan Operasi (user, 2026-12-22):
 * the master mesin gets the columns of that page that it did not have yet.
 * All nullable — existing machines are unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->unsignedSmallInteger('tahun_operasi')->nullable()->after('tahun_pembuatan');
            $table->string('trafo_merk', 80)->nullable()->after('generator_cos_phi');
            $table->string('trafo_tegangan', 30)->nullable()->after('trafo_merk');
            $table->decimal('trafo_kapasitas_kva', 12, 2)->nullable()->after('trafo_tegangan');
            $table->string('sistem', 120)->nullable()->after('trafo_kapasitas_kva');
            $table->string('tegangan_jaringan', 20)->nullable()->after('sistem');
            $table->decimal('daya_mampu_gross_kw', 12, 2)->nullable()->after('capacity_kw');
            $table->decimal('daya_mampu_netto_kw', 12, 2)->nullable()->after('daya_mampu_gross_kw');
            $table->string('status_pembangkit', 20)->nullable()->after('daya_mampu_netto_kw');
            $table->date('slo_expired_at')->nullable()->after('status_pembangkit');
        });
    }

    public function down(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->dropColumn([
                'tahun_operasi', 'trafo_merk', 'trafo_tegangan', 'trafo_kapasitas_kva', 'sistem',
                'tegangan_jaringan', 'daya_mampu_gross_kw', 'daya_mampu_netto_kw', 'status_pembangkit', 'slo_expired_at',
            ]);
        });
    }
};
