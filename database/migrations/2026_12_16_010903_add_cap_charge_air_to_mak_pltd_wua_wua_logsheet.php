<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Logsheet MaK PLTD Wua-Wua (user, 2026-12-16): column CAP (Charge Air Pressure)
 * in the Charge Air group, right after Engine Inlet on Logsheet 1. It takes the
 * same sort_order as Engine Inlet, so it follows it (parameters sort by
 * sort_order, then id) without renumbering any other parameter.
 */
return new class extends Migration
{
    private const TEMPLATE = 'mak-pltd-wua-wua';

    private const CODE = 'MAK_CA_CAP';

    public function up(): void
    {
        $templateId = DB::table('logsheet_templates')->where('code', self::TEMPLATE)->value('id');
        if ($templateId === null) {
            return;
        }

        $parameters = DB::table('logsheet_parameters')->where('template_id', $templateId);
        if ((clone $parameters)->where('code', self::CODE)->exists()) {
            return;
        }

        $engineInlet = (clone $parameters)->where('code', 'MAK_CA_ENGINE_INLET')->first(['sheet_key', 'sort_order']);
        if ($engineInlet === null) {
            return;
        }

        $now = now();
        DB::table('logsheet_parameters')->insert([
            'template_id' => $templateId,
            'sheet_key' => $engineInlet->sheet_key,
            'plant_type' => 'all',
            'code' => self::CODE,
            'group_label' => 'Charge Air',
            'name' => 'CAP',
            'sub_channel' => null,
            'unit_of_measure' => 'bar',
            'input_type' => 'number',
            'options' => null,
            'normal_value' => null,
            'alarm_value' => null,
            'trip_value' => null,
            'sort_order' => $engineInlet->sort_order,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        $templateId = DB::table('logsheet_templates')->where('code', self::TEMPLATE)->value('id');
        if ($templateId === null) {
            return;
        }

        $parameterIds = DB::table('logsheet_parameters')
            ->where('template_id', $templateId)->where('code', self::CODE)->pluck('id');
        DB::table('operator_logsheet_readings')->whereIn('parameter_id', $parameterIds)->delete();
        DB::table('logsheet_parameters')->whereIn('id', $parameterIds)->delete();
    }
};
