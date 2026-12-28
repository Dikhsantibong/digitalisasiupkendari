<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DMN/SLO of a mesin, the daya mampu netto written in its Sertifikat Laik
 * Operasi, next to its DMN and DMP (user, 2026-12-28).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->decimal('daya_mampu_slo_kw', 12, 3)->nullable()->after('daya_mampu_netto_kw');
        });
    }

    public function down(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->dropColumn('daya_mampu_slo_kw');
        });
    }
};
