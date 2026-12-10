<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('operasi_permit_to_works', 'eviden')) {
            return;
        }

        Schema::table('operasi_permit_to_works', function (Blueprint $table): void {
            $table->string('eviden', 255)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('operasi_permit_to_works', 'eviden')) {
            return;
        }

        Schema::table('operasi_permit_to_works', function (Blueprint $table): void {
            $table->dropColumn('eviden');
        });
    }
};
