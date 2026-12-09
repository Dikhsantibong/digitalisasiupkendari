<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Patrol Check Mesin PLTD Wua-Wua (user, 2026-12-09): a monthly (31-day N/T)
 * template with the MaK machine check list — 17 components, each with its own
 * checks (Getaran, Bunyi ketukan, Suhu, Kebocoran …). Only the PLTD Wua-Wua
 * machines without a Patrol Check template are pointed at it; the Cummins
 * (default) and PLTD Poasia checklist templates and every saved month (which
 * keeps its own items) are not touched.
 */
return new class extends Migration
{
    private const CODE = 'mak-pltd-wua-wua';

    /** @var array<string, list<string>> */
    private const ITEMS = [
        'CARTER dan atau BLOCK MESIN' => ['Getaran', 'Bunyi ketukan', 'Suhu', 'Kebocoran asap', 'Kebocoran pelumas'],
        'BLOCK CAM' => ['Getaran', 'Bunyi ketukan', 'Suhu', 'Kebocoran pelumas'],
        'GENERATOR' => ['Getaran', 'Filter', 'Suhu', 'Kebocoran pelumas'],
        'INJECTION PUMP' => ['Getaran pompa', 'Tekanan', 'Suhu', 'Kebocoran'],
        'GOVERNOR' => ['Getaran', 'Level minyak', 'Kebocoran'],
        'CYLINDER HEAD' => ['Getaran', 'Bunyi ketukan', 'Kebocoran pembakaran', 'Kebocoran bahan bakar', 'Kebocoran pendingin'],
        'TURBOCHARGER' => ['Getaran', 'Bunyi ketukan', 'Level pelumas', 'Kondisi pelumas', 'Kebocoran pelumas'],
        'EXH. MANIFOLD' => ['Getaran', 'Kebocoran exh. gas'],
        'AIR INTAKE' => ['Getaran', 'Strainer', 'Level pelumas'],
        'PIPA OLI' => ['Getaran', 'Kebocoran oli'],
        'PIPA BAHAN BAKAR' => ['Getaran', 'Kebocoran solar'],
        'PIPA AIR PENDINGIN' => ['Getaran', 'Kebocoran air'],
        'PIPA UDARA' => ['Getaran', 'Kebocoran udara'],
        'KOMPRESOR' => ['Getaran', 'Kebocoran udara'],
        'COC' => ['Getaran', 'Kebocoran oli'],
        'FILTER AUTOBACKWASH' => ['Getaran', 'Kebocoran oli'],
        'TABUNG UDARA' => ['Getaran', 'Kebocoran udara'],
    ];

    public function up(): void
    {
        if (DB::table('operasi_patrol_check_templates')->where('code', self::CODE)->exists()) {
            return;
        }

        $items = [];
        $no = 0;
        foreach (self::ITEMS as $component => $checks) {
            $no++;
            foreach ($checks as $check) {
                $items[] = ['system' => "{$no}. {$component}", 'peralatan' => $check];
            }
        }

        $now = now();
        $templateId = DB::table('operasi_patrol_check_templates')->insertGetId([
            'code' => self::CODE,
            'name' => 'MaK (PLTD Wua-Wua)',
            'description' => 'Patrol Check Mesin MaK PLTD Wua-Wua — 17 komponen, N/T per tanggal.',
            'format' => 'monthly',
            'meta' => null,
            'items' => json_encode($items),
            'is_default' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $unitIds = DB::table('units')->where('code', 'PLTD-WUAWUA')->pluck('id');
        DB::table('machines')->whereIn('unit_id', $unitIds)->whereNull('patrol_check_template_id')
            ->update(['patrol_check_template_id' => $templateId, 'updated_at' => $now]);
    }

    public function down(): void
    {
        $templateId = DB::table('operasi_patrol_check_templates')->where('code', self::CODE)->value('id');
        if ($templateId === null) {
            return;
        }

        DB::table('machines')->where('patrol_check_template_id', $templateId)->update(['patrol_check_template_id' => null]);
        DB::table('operasi_patrol_check_templates')->where('id', $templateId)->delete();
    }
};
