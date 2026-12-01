<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operasi_flm_monitorings', function (Blueprint $table): void {
            $table->string('kategori', 20)->default('rutin')->after('status')->index();
            $table->string('source_key', 120)->nullable()->after('kategori')->unique();
        });

        Schema::table('kondisi_abnormals', function (Blueprint $table): void {
            $table->string('source_key', 120)->nullable()->after('eviden')->unique();
        });
    }

    public function down(): void
    {
        Schema::table('operasi_flm_monitorings', function (Blueprint $table): void {
            $table->dropUnique(['source_key']);
            $table->dropIndex(['kategori']);
            $table->dropColumn(['kategori', 'source_key']);
        });

        Schema::table('kondisi_abnormals', function (Blueprint $table): void {
            $table->dropUnique(['source_key']);
            $table->dropColumn('source_key');
        });
    }
};
