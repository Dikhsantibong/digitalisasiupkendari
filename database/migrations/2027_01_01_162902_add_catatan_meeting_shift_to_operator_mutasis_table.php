<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan meeting shift on the Lembar Mutasi, above the signatures (user, 2027-01-02).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operator_mutasis', function (Blueprint $table) {
            $table->text('catatan_meeting_shift')->nullable()->after('catatan');
        });
    }

    public function down(): void
    {
        Schema::table('operator_mutasis', function (Blueprint $table) {
            $table->dropColumn('catatan_meeting_shift');
        });
    }
};
