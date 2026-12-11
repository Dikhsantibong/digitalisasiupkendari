<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drops the K3 tables no page, report or schedule uses any more (user,
 * 2026-12-11: "agar tidak ada tabel yang tidak di gunakan"): their menus
 * (Inventaris APD K3, Instruksi Kerja K3L, Pekerjaan Rutin, Jadwal On Call
 * K3L) were removed earlier and only the dummy seeder still wrote them.
 * `down()` recreates the empty tables.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = ['k3_apd_inventories', 'k3_instruksi_kerjas', 'k3_pekerjaan_rutins', 'k3_jadwal_on_calls'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('k3_instruksi_kerjas')) {
            Schema::create('k3_instruksi_kerjas', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
                $table->unsignedSmallInteger('year');
                $table->unsignedTinyInteger('month');
                $table->unsignedSmallInteger('no_urut')->nullable();
                $table->string('kegiatan');
                $table->string('waktu')->nullable();
                $table->string('pic')->nullable();
                $table->string('peserta')->nullable();
                $table->json('rencana')->nullable();   // list<int> hari rencana (RENC)
                $table->json('realisasi')->nullable(); // list<int> hari realisasi (REAL)
                $table->string('keterangan')->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['unit_id', 'year', 'month']);
            });
        }

        if (! Schema::hasTable('k3_apd_inventories')) {
            Schema::create('k3_apd_inventories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
                $table->unsignedSmallInteger('year');
                $table->unsignedTinyInteger('month');
                $table->string('grup')->default('Peralatan Keselamatan Kerja Utama');
                $table->string('subkategori')->nullable();
                $table->unsignedSmallInteger('no_urut')->nullable();
                $table->string('nama');
                $table->unsignedInteger('jumlah')->default(0);
                $table->string('satuan')->nullable();
                $table->string('lokasi')->nullable();
                $table->string('keterangan')->nullable();
                $table->string('foto')->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['unit_id', 'year', 'month', 'grup']);
            });
        }

        if (! Schema::hasTable('k3_pekerjaan_rutins')) {
            Schema::create('k3_pekerjaan_rutins', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
                $table->unsignedSmallInteger('year');
                $table->unsignedTinyInteger('month');
                $table->unsignedSmallInteger('no_urut')->nullable();
                $table->string('uraian');
                $table->json('rencana')->nullable();   // list<int> hari rencana (RENC)
                $table->json('realisasi')->nullable(); // list<int> hari realisasi (REAL)
                $table->string('paraf')->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['unit_id', 'year', 'month']);
            });
        }

        if (! Schema::hasTable('k3_jadwal_on_calls')) {
            Schema::create('k3_jadwal_on_calls', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
                $table->unsignedSmallInteger('year');
                $table->unsignedTinyInteger('month');
                $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
                $table->string('nama');
                $table->string('kode_prk')->nullable();
                $table->string('jabatan')->nullable();
                $table->json('schedule')->nullable(); // map of "YYYY-MM-DD" => shift code
                $table->unsignedInteger('total')->default(0);
                $table->decimal('nilai', 12, 2)->default(100000);
                $table->decimal('rupiah', 14, 2)->default(0);
                $table->unsignedInteger('sort_order')->default(0);
                $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['unit_id', 'year', 'month']);
            });
        }
    }
};
