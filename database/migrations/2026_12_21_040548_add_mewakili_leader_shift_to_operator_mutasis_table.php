<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every operator may hand over / receive the Lembar Mutasi (user, 2026-12-21);
 * when it is not the regu's Leader Shift, the sheet records whom they stand in
 * for, e.g. "Leader Shift Regu D (Budi)". Null = done by the Leader Shift.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operator_mutasis', function (Blueprint $table) {
            $table->string('penyerah_mewakili', 200)->nullable()->after('penyerah_nama');
            $table->string('penerima_mewakili', 200)->nullable()->after('penerima_nama');
        });
    }

    public function down(): void
    {
        Schema::table('operator_mutasis', function (Blueprint $table) {
            $table->dropColumn(['penyerah_mewakili', 'penerima_mewakili']);
        });
    }
};
