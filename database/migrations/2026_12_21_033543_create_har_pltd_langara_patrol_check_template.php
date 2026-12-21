<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Template Patrol Check Pemeliharaan PLTD Langara (user, 2026-12-21): a copy of
 * the PLTD Wua-Wua items ("Tindakan perawatan yang dilakukan"), as its own
 * template so either unit can later be changed without touching the other. Only
 * the PLTD Langara machines on no template or the default one are pointed at it;
 * PLTM Langara, other units and every saved month (which keeps the template its
 * rows were saved in) are untouched.
 */
return new class extends Migration
{
    private const CODE = 'pltd-langara';

    private const SOURCE_CODE = 'pltd-wua-wua';

    private const DEFAULT_CODE = 'containerized-default';

    private const UNIT_CODE = 'PLTD-LANGARA';

    public function up(): void
    {
        $source = DB::table('har_patrol_check_templates')->where('code', self::SOURCE_CODE)->first();
        if ($source === null) {
            return;
        }

        $templateId = DB::table('har_patrol_check_templates')->where('code', self::CODE)->value('id');
        if ($templateId === null) {
            $now = now();
            $templateId = DB::table('har_patrol_check_templates')->insertGetId([
                'code' => self::CODE,
                'name' => 'PLTD Langara',
                'description' => 'Form patrol check pemeliharaan PLTD Langara: salinan item PLTD Wua-Wua (tindakan perawatan harian mesin, N / T per tanggal).',
                'item_label' => $source->item_label,
                'items' => $source->items,
                'is_default' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $unitIds = DB::table('units')->where('code', self::UNIT_CODE)->pluck('id');
        if ($unitIds->isEmpty()) {
            return;
        }

        $defaultId = DB::table('har_patrol_check_templates')->where('code', self::DEFAULT_CODE)->value('id');

        DB::table('machines')
            ->whereIn('unit_id', $unitIds)
            ->where(function ($query) use ($defaultId): void {
                $query->whereNull('har_patrol_check_template_id');
                if ($defaultId !== null) {
                    $query->orWhere('har_patrol_check_template_id', $defaultId);
                }
            })
            ->update(['har_patrol_check_template_id' => $templateId]);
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
