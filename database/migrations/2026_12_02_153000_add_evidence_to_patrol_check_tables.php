<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('har_lembar_meta', function (Blueprint $table): void {
            $table->json('evidence')->nullable()->after('catatan');
        });

        Schema::table('k3_pengusahaan_patrol_securities', function (Blueprint $table): void {
            $table->json('evidence')->nullable()->after('catatan');
        });

        Schema::create('k3_patrol_evidences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('path');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['unit_id', 'year', 'month'], 'k3_patrol_evidences_period_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('k3_patrol_evidences');

        Schema::table('k3_pengusahaan_patrol_securities', function (Blueprint $table): void {
            $table->dropColumn('evidence');
        });

        Schema::table('har_lembar_meta', function (Blueprint $table): void {
            $table->dropColumn('evidence');
        });
    }
};
