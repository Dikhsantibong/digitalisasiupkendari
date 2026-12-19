<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Logsheet Beban Mesin dan Penyulang PLTD Langara: a new template following
 * FMKD-306-14.2.1-Ff Rev. 01 ("Form Logsheet Beban Mesin dan Penyulang Sentral
 * PLTD Langara"), filled hourly (01:00–24:00).
 *
 * Includes generator loads (MAN #1–#2, CATERPILLAR, CUMMINS #1–#2, MITSUBISHI
 * #1–#2, TOTAL), Feeder Langara & Feeder Munse (Load, R, S, T), TEG., FREQ.,
 * and KET. (text). Keeps `LOAD` on TOTAL so daily stats and monitoring keep
 * reading total load. Remains fillable while RSH (`fill_statuses: ['RSH']`).
 *
 * Only creates the sentral template without overwriting per-machine logsheet
 * templates (`MAN #1`, `MAN #2`, etc.); existing templates and other units are
 * not touched.
 */
return new class extends Migration
{
    private const CODE = 'beban-mesin-penyulang-pltd-langara';

    private const SHEET_KEY = 'beban-mesin-penyulang';

    public function up(): void
    {
        $now = now();
        $hourly = array_map(fn (int $h): string => sprintf('%02d:00', $h), range(1, 24));

        $templateId = DB::table('logsheet_templates')->where('code', self::CODE)->value('id');
        if ($templateId === null) {
            $templateId = DB::table('logsheet_templates')->insertGetId([
                'code' => self::CODE,
                'name' => 'Logsheet Beban Mesin dan Penyulang (PLTD Langara)',
                'description' => 'Form Logsheet Beban Mesin dan Penyulang Sentral PLTD Langara (FMKD-306-14.2.1-Ff Rev. 01) — diisi setiap jam (01:00–24:00).',
                'time_slots' => json_encode($hourly),
                'sheets' => json_encode([
                    [
                        'key' => self::SHEET_KEY,
                        'name' => 'Logsheet Beban Mesin dan Penyulang',
                        'interval' => 'Setiap Jam',
                        'slots' => $hourly,
                        'summary' => false,
                        'fill_statuses' => ['RSH'],
                    ],
                ]),
                'is_default' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $definitions = [
            ['code' => 'LANGARA_MAN_1_KW', 'name' => 'MAN #1', 'sub_channel' => null, 'unit_of_measure' => 'kW', 'input_type' => 'number'],
            ['code' => 'LANGARA_MAN_2_KW', 'name' => 'MAN #2', 'sub_channel' => null, 'unit_of_measure' => 'kW', 'input_type' => 'number'],
            ['code' => 'LANGARA_CATERPILLAR_KW', 'name' => 'CATERPILLAR', 'sub_channel' => null, 'unit_of_measure' => 'kW', 'input_type' => 'number'],
            ['code' => 'LANGARA_CUMMINS_1_KW', 'name' => 'CUMMINS #1', 'sub_channel' => null, 'unit_of_measure' => 'kW', 'input_type' => 'number'],
            ['code' => 'LANGARA_CUMMINS_2_KW', 'name' => 'CUMMINS #2', 'sub_channel' => null, 'unit_of_measure' => 'kW', 'input_type' => 'number'],
            ['code' => 'LANGARA_MITSUBISHI_1_KW', 'name' => 'MITSUBISHI #1', 'sub_channel' => null, 'unit_of_measure' => 'kW', 'input_type' => 'number'],
            ['code' => 'LANGARA_MITSUBISHI_2_KW', 'name' => 'MITSUBISHI #2', 'sub_channel' => null, 'unit_of_measure' => 'kW', 'input_type' => 'number'],
            ['code' => 'LOAD', 'name' => 'TOTAL', 'sub_channel' => null, 'unit_of_measure' => 'kW', 'input_type' => 'number'],
            ['code' => 'LANGARA_FEEDER_LANGARA_LOAD', 'name' => 'FEEDER LANGARA', 'sub_channel' => 'Load', 'unit_of_measure' => 'kW', 'input_type' => 'number'],
            ['code' => 'LANGARA_FEEDER_LANGARA_R', 'name' => 'FEEDER LANGARA', 'sub_channel' => 'R', 'unit_of_measure' => 'A', 'input_type' => 'number'],
            ['code' => 'LANGARA_FEEDER_LANGARA_S', 'name' => 'FEEDER LANGARA', 'sub_channel' => 'S', 'unit_of_measure' => 'A', 'input_type' => 'number'],
            ['code' => 'LANGARA_FEEDER_LANGARA_T', 'name' => 'FEEDER LANGARA', 'sub_channel' => 'T', 'unit_of_measure' => 'A', 'input_type' => 'number'],
            ['code' => 'LANGARA_FEEDER_MUNSE_LOAD', 'name' => 'FEEDER MUNSE', 'sub_channel' => 'Load', 'unit_of_measure' => 'kW', 'input_type' => 'number'],
            ['code' => 'LANGARA_FEEDER_MUNSE_R', 'name' => 'FEEDER MUNSE', 'sub_channel' => 'R', 'unit_of_measure' => 'A', 'input_type' => 'number'],
            ['code' => 'LANGARA_FEEDER_MUNSE_S', 'name' => 'FEEDER MUNSE', 'sub_channel' => 'S', 'unit_of_measure' => 'A', 'input_type' => 'number'],
            ['code' => 'LANGARA_FEEDER_MUNSE_T', 'name' => 'FEEDER MUNSE', 'sub_channel' => 'T', 'unit_of_measure' => 'A', 'input_type' => 'number'],
            ['code' => 'LANGARA_TEG', 'name' => 'TEG.', 'sub_channel' => null, 'unit_of_measure' => 'V', 'input_type' => 'number'],
            ['code' => 'LANGARA_FREQ', 'name' => 'FREQ.', 'sub_channel' => null, 'unit_of_measure' => 'Hz', 'input_type' => 'number'],
            ['code' => 'LANGARA_KET', 'name' => 'KET.', 'sub_channel' => null, 'unit_of_measure' => null, 'input_type' => 'text'],
        ];

        $existingCodes = DB::table('logsheet_parameters')
            ->where('template_id', $templateId)
            ->pluck('code')
            ->all();

        $rows = [];
        foreach ($definitions as $index => $def) {
            if (in_array($def['code'], $existingCodes, true)) {
                continue;
            }

            $rows[] = [
                'template_id' => $templateId,
                'sheet_key' => self::SHEET_KEY,
                'plant_type' => 'all',
                'code' => $def['code'],
                'group_label' => null,
                'name' => $def['name'],
                'sub_channel' => $def['sub_channel'],
                'unit_of_measure' => $def['unit_of_measure'],
                'input_type' => $def['input_type'],
                'options' => null,
                'normal_value' => null,
                'alarm_value' => null,
                'trip_value' => null,
                'sort_order' => $index,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            DB::table('logsheet_parameters')->insert($rows);
        }
    }

    public function down(): void
    {
        $templateId = DB::table('logsheet_templates')->where('code', self::CODE)->value('id');
        if ($templateId === null) {
            return;
        }

        DB::table('machines')->where('logsheet_template_id', $templateId)->update(['logsheet_template_id' => null]);
        $parameterIds = DB::table('logsheet_parameters')->where('template_id', $templateId)->pluck('id');
        if ($parameterIds->isNotEmpty()) {
            DB::table('operator_logsheet_readings')->whereIn('parameter_id', $parameterIds)->delete();
            DB::table('logsheet_parameters')->where('template_id', $templateId)->delete();
        }
        DB::table('logsheet_templates')->where('id', $templateId)->delete();
    }
};
