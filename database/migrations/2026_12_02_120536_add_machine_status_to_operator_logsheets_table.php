<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Status mesin per logsheet (mesin × tanggal, berlaku untuk semua lembar):
     * OPS / RSH / FO / MO / PO / MB. Null = belum ditandai = OPS, so every
     * existing logsheet stays fillable as before (user, 2026-12-02).
     */
    public function up(): void
    {
        Schema::table('operator_logsheets', function (Blueprint $table): void {
            $table->string('machine_status', 5)->nullable()->after('status');
            $table->string('machine_status_note', 255)->nullable()->after('machine_status');
        });
    }

    public function down(): void
    {
        Schema::table('operator_logsheets', function (Blueprint $table): void {
            $table->dropColumn(['machine_status', 'machine_status_note']);
        });
    }
};
