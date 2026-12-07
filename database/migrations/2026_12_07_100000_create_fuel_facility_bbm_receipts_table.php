<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fuel_facility_bbm_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->string('transport_mode', 20);
            $table->date('tanggal');
            $table->string('no_dokumen', 100)->nullable();
            $table->string('revisi', 30)->nullable();
            $table->string('tanggal_dokumen', 50)->nullable();
            $table->string('halaman', 30)->nullable();
            $table->string('no_delivery_order', 120)->nullable();
            $table->string('kode_gudang', 80)->nullable();
            $table->string('transportir', 160)->nullable();
            $table->string('volume_angkut', 120)->nullable();
            $table->string('tanki_storage', 120)->nullable();
            $table->string('keterlambatan', 120)->nullable();
            $table->string('temperatur', 60)->nullable();
            $table->string('density', 60)->nullable();
            $table->string('lokasi_ttd', 100)->nullable();
            $table->date('tanggal_ttd')->nullable();
            $table->string('nama_transportir', 120)->nullable();
            $table->string('nama_petugas_penerima', 120)->nullable();
            $table->text('catatan')->nullable();
            $table->json('details')->nullable();
            $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['unit_id', 'tanggal', 'transport_mode'], 'ff_bbm_receipts_unit_date_mode_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fuel_facility_bbm_receipts');
    }
};
