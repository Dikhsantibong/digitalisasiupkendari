<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Template Patrol Check Pemeliharaan PLTD Wua-Wua (user, 2026-12-11): the
 * "Tindakan perawatan yang dilakukan" list of its own form. Only the PLTD
 * Wua-Wua machines without a HAR template are pointed at it; PLTD Poasia,
 * Poasia Containerized (default) and every saved month (which keeps the
 * template its rows were saved in) are untouched.
 */
return new class extends Migration
{
    private const CODE = 'pltd-wua-wua';

    /** @var list<string> */
    private const ITEMS = [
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
        'Periksa kebocoran saluran gas buang',
        'Memeriksa tegangan & kondisi battery',
        'Memeriksa level oli & kondisi trafo',
        'Memeriksa kondisi cubicle',
        'Memeriksa kondisi transfer pump BBM & filter ROT',
    ];

    public function up(): void
    {
        $templateId = DB::table('har_patrol_check_templates')->where('code', self::CODE)->value('id');

        if ($templateId === null) {
            $now = now();
            $templateId = DB::table('har_patrol_check_templates')->insertGetId([
                'code' => self::CODE,
                'name' => 'PLTD Wua-Wua (MaK)',
                'description' => 'Form patrol check pemeliharaan PLTD Wua-Wua: 18 tindakan perawatan harian mesin, N / T per tanggal.',
                'item_label' => 'TINDAKAN PERAWATAN',
                'items' => json_encode(array_map(
                    fn (string $item): array => ['key' => 'tindakan-perawatan', 'system' => 'TINDAKAN PERAWATAN YANG DILAKUKAN', 'peralatan' => $item],
                    self::ITEMS,
                )),
                'is_default' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $unitIds = DB::table('units')->where('code', 'PLTD-WUAWUA')->pluck('id');
        if ($unitIds->isNotEmpty()) {
            DB::table('machines')->whereIn('unit_id', $unitIds)->whereNull('har_patrol_check_template_id')
                ->update(['har_patrol_check_template_id' => $templateId]);
        }
    }

    public function down(): void
    {
        $templateId = DB::table('har_patrol_check_templates')->where('code', self::CODE)->value('id');
        if ($templateId !== null) {
            DB::table('machines')->where('har_patrol_check_template_id', $templateId)->update(['har_patrol_check_template_id' => null]);
            DB::table('har_patrol_check_templates')->where('id', $templateId)->delete();
        }
    }
};
