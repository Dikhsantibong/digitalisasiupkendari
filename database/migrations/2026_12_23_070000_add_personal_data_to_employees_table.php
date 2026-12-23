<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master Pegawai (user, 2026-12-23): status kontrak, alamat, no. KTP, no. NPWP,
 * e-mail (not the login e-mail), no. HP, ijazah with its jenjang, keterangan and
 * the sertifikat. Everything starts empty.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'contract_status',
        'address',
        'id_card_number',
        'npwp',
        'personal_email',
        'phone',
        'education_level',
        'diploma_path',
        'notes',
    ];

    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->string('contract_status', 32)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('id_card_number', 16)->nullable();
            $table->string('npwp', 32)->nullable();
            $table->string('personal_email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('education_level', 16)->nullable();
            $table->string('diploma_path')->nullable();
            $table->text('notes')->nullable();
        });

        Schema::create('employee_certificates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('file_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_certificates');
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
    }
};
