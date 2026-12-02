<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Template Patrol Check PEMELIHARAAN (separate from the Operasi Patrol Check
     * Mesin templates), user 2026-12-02: the item list of the Laporan Patrol
     * Check Pemeliharaan per machine. The default template is the format used
     * so far (Containerized / Cummins: 5 sistem); PLTD Poasia gets its own
     * 18-item form. Machines without a template keep the default.
     */
    public function up(): void
    {
        Schema::create('har_patrol_check_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            // Heading of the item column on the sheet (default "PERALATAN").
            $table->string('item_label', 60)->nullable();
            // list of {key, system, peralatan}: key/system group the rows into sections.
            $table->json('items')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::table('machines', function (Blueprint $table): void {
            $table->foreignId('har_patrol_check_template_id')->nullable()->after('patrol_check_template_id')
                ->constrained('har_patrol_check_templates')->nullOnDelete();
        });

        $now = now();
        $default = [
            ['lubricating', 'LUBRICATING SYSTEM', ['Lube Oil Line Pipe', 'Oil Line STC', 'Hosing T/C', 'Oil Filter Line', 'Breather Smoke', 'Seal Crankshaft']],
            ['fuel', 'FUEL SYSTEM', ['Fuel Line Pipe', 'Fuel Daily Tank', 'Fuel Flow Meter', 'PT Pump', 'Fuel Filter Line', 'Fuel Line STC']],
            ['cooling', 'COOLING SYSTEM', ['Water Line Pipe', 'Radiator Core', 'Radiator Hose & Pipe', 'Water Pump', 'Water Filter Line', 'Housing Thermostat']],
            ['air-exhaust', 'AIR INTAKE & EXHAUST SYSTEM', ['Air Intake Manifold', 'Air Intake Hose', 'Turbo Charger', 'Exhaust Manifold', 'Muffler Smoke']],
            ['electrical', 'ELECTRICAL SYSTEM', ['Battery', 'HMI Panel', 'GCP Panel', 'Transformer', 'Alternator Charging', 'Cubicle']],
        ];
        $defaultItems = [];
        foreach ($default as [$key, $system, $items]) {
            foreach ($items as $item) {
                $defaultItems[] = ['key' => $key, 'system' => $system, 'peralatan' => $item];
            }
        }

        DB::table('har_patrol_check_templates')->insert([
            'code' => 'containerized-default',
            'name' => 'Containerized / Cummins (Bawaan)',
            'description' => 'Format bawaan: peralatan per sistem (pelumasan, bahan bakar, pendingin, udara & gas buang, kelistrikan), N / T per tanggal.',
            'item_label' => null,
            'items' => json_encode($defaultItems),
            'is_default' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $poasiaItems = array_map(fn (string $item): array => ['key' => 'pemeriksaan', 'system' => 'PEMERIKSAAN HARIAN MESIN', 'peralatan' => $item], [
            'Memeriksa kebersihan mesin (lap mesin)',
            'Memeriksa warna gas buang mesin',
            'Membuang air kondensat dalam tangki bahan bakar',
            'Memeriksa kebocoran pelumas & BBM',
            'Memeriksa kebocoran air pada cylinder head',
            'Memeriksa kebocoran pelumas pada cylinder head',
            'Memeriksa kebocoran bahan bakar pada cylinder head',
            'Memeriksa kebocoran & kencangkan sambungan pada cyl. head',
            'Memeriksa kebocoran & kencangkan sambungan pada cyl. block',
            'Memeriksa temperatur turbocharger',
            'Memeriksa kekencangan baut terminal baterai',
            'Memeriksa kebocoran & kencangkan baut saluran udara masuk',
            'Memeriksa kebersihan lingkungan sekitar mesin',
            'Memeriksa kebocoran saluran gas buang',
            'Memeriksa tegangan & kondisi battery',
            'Memeriksa level oli & kondisi trafo',
            'Memeriksa kondisi cubicle',
            'Memeriksa kondisi transfer pump BBM & filter ROT',
        ]);

        $poasiaId = DB::table('har_patrol_check_templates')->insertGetId([
            'code' => 'pltd-poasia',
            'name' => 'PLTD Poasia (Mirrlees)',
            'description' => 'Form patrol check pemeliharaan PLTD Poasia: 18 uraian pemeriksaan harian mesin, N / T per tanggal.',
            'item_label' => 'URAIAN PEMERIKSAAN',
            'items' => json_encode($poasiaItems),
            'is_default' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Only PLTD Poasia's own machines; PLTD Poasia Containerized keeps the default format.
        $poasiaUnitIds = DB::table('units')->where('code', 'PLTD-POASIA')->pluck('id');
        if ($poasiaUnitIds->isNotEmpty()) {
            DB::table('machines')->whereIn('unit_id', $poasiaUnitIds)->update(['har_patrol_check_template_id' => $poasiaId]);
        }
    }

    public function down(): void
    {
        Schema::table('machines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('har_patrol_check_template_id');
        });
        Schema::dropIfExists('har_patrol_check_templates');
    }
};
