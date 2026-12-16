<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Patrol Check Pemeliharaan (user, 2026-12-16): a "T" (tidak normal) cell carries
 * its temuan like the Operasi patrol check — alasan, tindak lanjut FLM/CM and an
 * eviden photo — keyed by the grid column: {"<column>": {catatan, tindak_lanjut, eviden}}.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('har_lembar_rows', function (Blueprint $table) {
            $table->json('findings')->nullable()->after('cells');
        });
    }

    public function down(): void
    {
        Schema::table('har_lembar_rows', function (Blueprint $table) {
            $table->dropColumn('findings');
        });
    }
};
