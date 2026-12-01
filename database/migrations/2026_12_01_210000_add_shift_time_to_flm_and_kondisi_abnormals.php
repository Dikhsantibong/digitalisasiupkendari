<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operasi_flm_monitorings', function (Blueprint $table): void {
            $table->string('jam', 5)->nullable()->after('tanggal');
        });

        Schema::table('kondisi_abnormals', function (Blueprint $table): void {
            $table->string('shift', 10)->nullable()->after('tanggal');
            $table->string('jam_kejadian', 5)->nullable()->after('shift');
        });
    }

    public function down(): void
    {
        Schema::table('operasi_flm_monitorings', function (Blueprint $table): void {
            $table->dropColumn('jam');
        });

        Schema::table('kondisi_abnormals', function (Blueprint $table): void {
            $table->dropColumn(['shift', 'jam_kejadian']);
        });
    }
};
