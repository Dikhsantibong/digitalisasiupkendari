<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Foto eviden per PTW, like the Permit to Work of Operasi (user, 2026-12-31).
     */
    public function up(): void
    {
        if (Schema::hasColumn('pdm_permit_to_works', 'eviden')) {
            return;
        }

        Schema::table('pdm_permit_to_works', function (Blueprint $table): void {
            $table->string('eviden', 255)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('pdm_permit_to_works', 'eviden')) {
            return;
        }

        Schema::table('pdm_permit_to_works', function (Blueprint $table): void {
            $table->dropColumn('eviden');
        });
    }
};
