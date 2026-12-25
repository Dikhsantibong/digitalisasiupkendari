<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DMP (daya mampu pasok) of a mesin next to its DMN, for the hourly Data Engine
 * broadcast (user, 2026-12-25). Null = the same as daya_mampu_netto_kw (DMN),
 * which held both until now.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->decimal('daya_mampu_pasok_kw', 12, 3)->nullable()->after('daya_mampu_netto_kw');
        });
    }

    public function down(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->dropColumn('daya_mampu_pasok_kw');
        });
    }
};
