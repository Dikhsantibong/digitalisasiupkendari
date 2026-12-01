<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Revises only the PLTD Poasia (`mirrlees-pltd-poasia`) logsheet template
 * without touching Cummins (Containerized) or any other unit template:
 * 1. Changes Lokal 04 (Cylinder Head) interval from "Setiap 4 Jam" to "Setiap 2 Jam".
 * 2. Adds Flow Meter (IN, OUT) & Stand kWh Incoming (Export, Import) to Lokal 01.
 * 3. Removes Beban from Lokal 02 (and any non-Lokal-01 sheets) so Beban stays only on Lokal 01.
 * 4. Removes Trafo, Level Oil, Temp Oil from Lokal 02.
 * 5. Removes Autonic (B1) from Lokal 03.
 * 6. Removes Press Cooling Tip, Kondisi Asap Silencer, Kondisi Asap Extraction from Lokal 03.
 */
return new class extends Migration
{
    /** Parameter codes removed on Lokal 02 & Lokal 03 of `mirrlees-pltd-poasia`. */
    private const REMOVED_CODES = [
        'TEMP_TRAFO',
        'LEVEL_OIL_TRAFO',
        'TEMP_OIL_TRAFO',
        'L03_AUTONIC_B1',
        'L03_PRESS_COOLING_TIP',
        'L03_ASAP_SILENCER',
        'L03_ASAP_EXTRACTION',
    ];

    /** New parameter codes appended to Lokal 01 of `mirrlees-pltd-poasia`. */
    private const ADDED_LOKAL_01_CODES = [
        'L01_FLOW_METER_IN',
        'L01_FLOW_METER_OUT',
        'L01_KWH_INCOMING_EXPORT',
        'L01_KWH_INCOMING_IMPORT',
    ];

    public function up(): void
    {
        $template = DB::table('logsheet_templates')->where('code', 'mirrlees-pltd-poasia')->first();
        if ($template === null) {
            return;
        }

        // 1. Change Cylinder Head interval from "Setiap 4 Jam" to "Setiap 2 Jam" (keeping its 01:00..23:00 slots).
        $sheets = collect(json_decode((string) $template->sheets, true) ?: [])
            ->map(fn (array $sheet): array => ($sheet['key'] ?? null) === 'cylinder-head'
                ? [...$sheet, 'interval' => 'Setiap 2 Jam']
                : $sheet)
            ->values()
            ->all();

        DB::table('logsheet_templates')->where('id', $template->id)->update([
            'sheets' => json_encode($sheets),
            'description' => 'Laporan Isian Data Operator Lokal — Mesin Mirrlees PLTD Poasia: Lokal 01 & 02 (setiap jam), Lokal 03 & Lokal 04 Cylinder Head (setiap 2 jam).',
            'updated_at' => now(),
        ]);

        // 2. Append Flow Meter (IN, OUT) and Stand kWh Incoming (Export, Import) to Lokal 01.
        $now = now();
        $order = (int) DB::table('logsheet_parameters')->where('template_id', $template->id)->max('sort_order') + 1;
        $additions = [
            ['code' => 'L01_FLOW_METER_IN', 'name' => 'Flow Meter', 'sub_channel' => 'IN', 'unit_of_measure' => 'L'],
            ['code' => 'L01_FLOW_METER_OUT', 'name' => 'Flow Meter', 'sub_channel' => 'OUT', 'unit_of_measure' => 'L'],
            ['code' => 'L01_KWH_INCOMING_EXPORT', 'name' => 'Stand kWh Incoming', 'sub_channel' => 'Export', 'unit_of_measure' => 'kWh'],
            ['code' => 'L01_KWH_INCOMING_IMPORT', 'name' => 'Stand kWh Incoming', 'sub_channel' => 'Import', 'unit_of_measure' => 'kWh'],
        ];

        $toInsert = [];
        foreach ($additions as $item) {
            if (DB::table('logsheet_parameters')->where('template_id', $template->id)->where('code', $item['code'])->exists()) {
                continue;
            }

            $toInsert[] = [
                'template_id' => $template->id,
                'sheet_key' => 'lokal-01',
                'plant_type' => 'all',
                'code' => $item['code'],
                'group_label' => null,
                'name' => $item['name'],
                'sub_channel' => $item['sub_channel'],
                'unit_of_measure' => $item['unit_of_measure'],
                'input_type' => 'number',
                'options' => null,
                'normal_value' => null,
                'alarm_value' => null,
                'trip_value' => null,
                'sort_order' => $order++,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($toInsert !== []) {
            DB::table('logsheet_parameters')->insert($toInsert);
        }

        // 3–6. Remove Beban outside Lokal 01, plus Trafo/Level Oil/Temp Oil, Autonic, Press Cooling Tip, and Kondisi Asap Silencer/Extraction.
        $paramIds = DB::table('logsheet_parameters')
            ->where('template_id', $template->id)
            ->where(function ($query): void {
                $query->whereIn('code', self::REMOVED_CODES)
                    ->orWhere(function ($bebanQuery): void {
                        $bebanQuery->where('sheet_key', '!=', 'lokal-01')
                            ->where(function ($q): void {
                                $q->whereIn('code', ['LOAD', 'L03_BEBAN', 'CH_BEBAN'])
                                    ->orWhereRaw('LOWER(name) = ?', ['beban']);
                            });
                    });
            })
            ->pluck('id')
            ->all();

        if ($paramIds !== []) {
            DB::table('operator_logsheet_readings')->whereIn('parameter_id', $paramIds)->delete();
            DB::table('logsheet_parameters')->whereIn('id', $paramIds)->delete();
        }
    }

    public function down(): void
    {
        $template = DB::table('logsheet_templates')->where('code', 'mirrlees-pltd-poasia')->first();
        if ($template === null) {
            return;
        }

        $sheets = collect(json_decode((string) $template->sheets, true) ?: [])
            ->map(fn (array $sheet): array => ($sheet['key'] ?? null) === 'cylinder-head'
                ? [...$sheet, 'interval' => 'Setiap 4 Jam']
                : $sheet)
            ->values()
            ->all();

        DB::table('logsheet_templates')->where('id', $template->id)->update([
            'sheets' => json_encode($sheets),
            'description' => 'Laporan Isian Data Operator Lokal — Mesin Mirrlees PLTD Poasia: Lokal 01 & 02 (setiap jam), Lokal 03 (setiap 2 jam), Lokal 04 Cylinder Head (setiap 4 jam).',
            'updated_at' => now(),
        ]);

        $addedIds = DB::table('logsheet_parameters')
            ->where('template_id', $template->id)
            ->whereIn('code', self::ADDED_LOKAL_01_CODES)
            ->pluck('id')
            ->all();

        if ($addedIds !== []) {
            DB::table('operator_logsheet_readings')->whereIn('parameter_id', $addedIds)->delete();
            DB::table('logsheet_parameters')->whereIn('id', $addedIds)->delete();
        }

        $now = now();
        $restore = [
            ['sheet_key' => 'lokal-02', 'code' => 'LOAD', 'name' => 'Beban', 'sub_channel' => null, 'unit_of_measure' => 'kW', 'input_type' => 'number', 'options' => null, 'normal_value' => '1500', 'alarm_value' => '1300', 'trip_value' => '2860', 'sort_order' => 0],
            ['sheet_key' => 'lokal-02', 'code' => 'TEMP_TRAFO', 'name' => 'Trafo', 'sub_channel' => null, 'unit_of_measure' => '°C', 'input_type' => 'number', 'options' => null, 'normal_value' => '85', 'alarm_value' => '80', 'trip_value' => '90', 'sort_order' => 28],
            ['sheet_key' => 'lokal-02', 'code' => 'LEVEL_OIL_TRAFO', 'name' => 'Level Oil', 'sub_channel' => null, 'unit_of_measure' => 'L/N/H', 'input_type' => 'choice', 'options' => json_encode(['L', 'N', 'H']), 'normal_value' => 'N', 'alarm_value' => 'L', 'trip_value' => 'H', 'sort_order' => 29],
            ['sheet_key' => 'lokal-02', 'code' => 'TEMP_OIL_TRAFO', 'name' => 'Temp Oil', 'sub_channel' => null, 'unit_of_measure' => '°C', 'input_type' => 'number', 'options' => null, 'normal_value' => '90', 'alarm_value' => '85', 'trip_value' => '95', 'sort_order' => 30],
            ['sheet_key' => 'lokal-03', 'code' => 'L03_AUTONIC_B1', 'name' => 'Autonic', 'sub_channel' => 'B1', 'unit_of_measure' => '°C', 'input_type' => 'number', 'options' => null, 'normal_value' => '50', 'alarm_value' => '47', 'trip_value' => '54', 'sort_order' => 64],
            ['sheet_key' => 'lokal-03', 'code' => 'L03_PRESS_COOLING_TIP', 'name' => 'Press Cooling Tip', 'sub_channel' => '1', 'unit_of_measure' => 'bar', 'input_type' => 'number', 'options' => null, 'normal_value' => '0,6', 'alarm_value' => '0,4', 'trip_value' => '1,2', 'sort_order' => 66],
            ['sheet_key' => 'lokal-03', 'code' => 'L03_ASAP_SILENCER', 'name' => 'Kondisi Asap Silencer', 'sub_channel' => '1', 'unit_of_measure' => null, 'input_type' => 'choice', 'options' => json_encode(['N', 'T', 'S']), 'normal_value' => 'N', 'alarm_value' => 'N/T - S', 'trip_value' => 'T', 'sort_order' => 68],
            ['sheet_key' => 'lokal-03', 'code' => 'L03_ASAP_EXTRACTION', 'name' => 'Kondisi Asap Extraction', 'sub_channel' => '1', 'unit_of_measure' => null, 'input_type' => 'choice', 'options' => json_encode(['N', 'T', 'S']), 'normal_value' => 'N', 'alarm_value' => 'N/T - S', 'trip_value' => 'T', 'sort_order' => 69],
        ];

        foreach ($restore as $item) {
            if (DB::table('logsheet_parameters')->where('template_id', $template->id)->where('code', $item['code'])->exists()) {
                continue;
            }

            DB::table('logsheet_parameters')->insert([
                ...$item,
                'template_id' => $template->id,
                'plant_type' => 'all',
                'group_label' => null,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
