<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Patrol Check Mesin Operasi PLTD Langara: a monthly (31-day N/T) template
 * containing 14 components (45 check items total). Only PLTD Langara machines
 * without an explicit non-default Patrol Check template are linked to it;
 * existing templates, other units, and saved historical months keep their rows.
 */
return new class extends Migration
{
    private const CODE = 'pltd-langara';

    /** @var array<string, list<string>> */
    private const ITEMS = [
        'Generator' => ['Getaran', 'Filter', 'Suhu'],
        'Governor' => ['Getaran', 'Level Minyak', 'Kebocoran'],
        'Pipa Oli' => ['Getaran', 'Kebocoran'],
        'Pipa Air Pendingin' => ['Getaran', 'Kebocoran'],
        'Exciter' => ['Tahanan Isolasi'],
        'Carter dan atau Block Mesin' => [
            'Getaran',
            'Bunyi Ketukan',
            'Suhu',
            'Kebocoran Asap',
            'Kebocoran Pelumas',
            'Kebocoran Air Pendingin',
        ],
        'Block Cam' => ['Getaran', 'Bunyi Ketukan', 'Suhu', 'Kebocoran Pelumas'],
        'Injection Pump' => ['Getaran', 'Tekanan', 'Suhu', 'Kebocoran'],
        'Turbo Charger' => [
            'Getaran',
            'Bunyi Ketukan',
            'Kondisi Minyak Pelumas',
            'Kebocoran Pelumas',
            'Level Minyak Pelumas',
            'Kebocoran Air Pendingin',
        ],
        'Cylinder Head' => [
            'Getaran',
            'Bunyi Ketukan',
            'Kebocoran BBM',
            'Kebocoran Pelumas',
            'Kebocoran Gas Pembakaran',
            'Kebocoran Air Pendingin',
        ],
        'Exhaust Manifold' => ['Kebocoran Gas Pembakaran'],
        'Saringan Oli' => ['Kebersihan'],
        'Air Intake' => ['Getaran', 'Tekanan', 'Kebocoran Udara', 'Strainer/Filter Udara'],
        'Pipa BBM' => ['Kebocoran', 'Kebersihan'],
    ];

    public function up(): void
    {
        $now = now();
        $templateId = DB::table('operasi_patrol_check_templates')
            ->where('code', self::CODE)
            ->value('id');

        if ($templateId === null) {
            $items = [];
            $no = 0;
            foreach (self::ITEMS as $component => $checks) {
                $no++;
                foreach ($checks as $check) {
                    $items[] = [
                        'system' => "{$no}. {$component}",
                        'peralatan' => $check,
                    ];
                }
            }

            $templateId = DB::table('operasi_patrol_check_templates')->insertGetId([
                'code' => self::CODE,
                'name' => 'PLTD Langara',
                'description' => 'Patrol Check Mesin Operasi PLTD Langara — 14 komponen (45 item), N/T per tanggal.',
                'format' => 'monthly',
                'meta' => null,
                'items' => json_encode($items),
                'is_default' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $unitIds = DB::table('units')
            ->where('code', 'PLTD-LANGARA')
            ->orWhereRaw('LOWER(TRIM(name)) = ?', ['pltd langara'])
            ->pluck('id');

        if ($unitIds->isEmpty()) {
            return;
        }

        $defaultTemplateId = DB::table('operasi_patrol_check_templates')
            ->where('is_default', true)
            ->orderBy('id')
            ->value('id');

        DB::table('machines')
            ->whereIn('unit_id', $unitIds)
            ->where(function ($query) use ($defaultTemplateId): void {
                $query->whereNull('patrol_check_template_id');
                if ($defaultTemplateId !== null) {
                    $query->orWhere('patrol_check_template_id', (int) $defaultTemplateId);
                }
            })
            ->update([
                'patrol_check_template_id' => $templateId,
                'updated_at' => $now,
            ]);
    }

    public function down(): void
    {
        $templateId = DB::table('operasi_patrol_check_templates')
            ->where('code', self::CODE)
            ->value('id');

        if ($templateId === null) {
            return;
        }

        DB::table('machines')
            ->where('patrol_check_template_id', $templateId)
            ->update(['patrol_check_template_id' => null]);

        DB::table('operasi_patrol_check_templates')
            ->where('id', $templateId)
            ->delete();
    }
};
