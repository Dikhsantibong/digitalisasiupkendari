<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Per-machine logsheet templates for PLTD Langara:
 * - MAN #1 (FMKD-306-14.2.1-Fa Rev. 01): 2 hourly lembar (01:00–24:00)
 * - MAN #2 (FMKD-306-14.2.1-Fb Rev. 01): 2 hourly lembar (01:00–24:00)
 *
 * Keeps `LOAD` and `KWH_METER` codes so Jam Mesin, kWh, daily stats, and
 * Monitoring Logsheet keep reading them. Links only matching MAN #1 / MAN #2
 * engines inside PLTD Langara without touching any other machine or unit.
 */
return new class extends Migration
{
    private const MAN_1_CODE = 'man-1-pltd-langara';

    private const MAN_2_CODE = 'man-2-pltd-langara';

    public function up(): void
    {
        $now = now();
        $hourly = array_map(fn (int $h): string => sprintf('%02d:00', $h), range(1, 24));
        $sheets = json_encode([
            ['key' => 'logsheet-1', 'name' => 'Logsheet 1 (Operasi & Panel)', 'interval' => 'Setiap Jam', 'slots' => $hourly, 'summary' => false],
            ['key' => 'logsheet-2', 'name' => 'Logsheet 2 (Temperatur)', 'interval' => 'Setiap Jam', 'slots' => $hourly, 'summary' => false],
        ]);

        $unitIds = DB::table('units')
            ->where('code', 'PLTD-LANGARA')
            ->orWhereRaw('LOWER(TRIM(name)) = ?', ['pltd langara'])
            ->pluck('id');

        // 1. MAN #1 (PLTD Langara)
        $man1Id = $this->upsertTemplate(
            self::MAN_1_CODE,
            'MAN #1 (PLTD Langara)',
            'Form Log Sheet Mesin MAN #1 Sentral PLTD Langara (FMKD-306-14.2.1-Fa Rev. 01): Logsheet 1 Operasi & Panel, Logsheet 2 Temperatur — setiap jam (01:00–24:00).',
            $hourly,
            $sheets,
            $now,
        );

        $man1Params = [
            // Logsheet 1 (Operasi & Panel) — 17 parameters
            ['sheet_key' => 'logsheet-1', 'code' => 'LOAD', 'name' => 'LOAD', 'sub_channel' => null, 'unit_of_measure' => 'kW'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN1_COOLANT_TEMP', 'name' => 'COOLANT TEMP', 'sub_channel' => null, 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN1_VOLTAGE', 'name' => 'VOLTAGE', 'sub_channel' => null, 'unit_of_measure' => 'V'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN1_LUBE_OIL_PRES', 'name' => 'LUBE OIL PRES.', 'sub_channel' => null, 'unit_of_measure' => 'bar'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN1_LUBE_OIL_TEMP', 'name' => 'LUBE OIL TEMP', 'sub_channel' => null, 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN1_AMPERE_R', 'name' => 'AMPERE', 'sub_channel' => 'R', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN1_AMPERE_S', 'name' => 'AMPERE', 'sub_channel' => 'S', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN1_AMPERE_T', 'name' => 'AMPERE', 'sub_channel' => 'T', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN1_FREQ', 'name' => 'FREQ', 'sub_channel' => null, 'unit_of_measure' => 'Hz'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN1_RPM', 'name' => 'RPM', 'sub_channel' => null, 'unit_of_measure' => 'rpm'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN1_COS_PHI', 'name' => 'COS PHI', 'sub_channel' => null, 'unit_of_measure' => null],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN1_TURBO_TEMP_1', 'name' => 'TURBO TEMP', 'sub_channel' => '1', 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN1_TURBO_TEMP_2', 'name' => 'TURBO TEMP', 'sub_channel' => '2', 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN1_KVAR', 'name' => 'KVAR', 'sub_channel' => null, 'unit_of_measure' => 'kVAR'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN1_KWH_METER_ANALOG', 'name' => 'KWH METER ANALOG', 'sub_channel' => null, 'unit_of_measure' => 'kWh'],
            ['sheet_key' => 'logsheet-1', 'code' => 'KWH_METER', 'name' => 'KWH METER DIGITAL', 'sub_channel' => null, 'unit_of_measure' => 'kWh'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN1_DAILY_TANK_LEVEL', 'name' => 'DAILY TANK LEVEL', 'sub_channel' => null, 'unit_of_measure' => null],
        ];
        // Logsheet 2 (Temperatur) — 18 parameters
        foreach (range(1, 10) as $i) {
            $man1Params[] = ['sheet_key' => 'logsheet-2', 'code' => "MAN1_TEMP_GAS_BUANG_{$i}", 'name' => 'TEMPERATUR GAS BUANG', 'sub_channel' => (string) $i, 'unit_of_measure' => '°C'];
        }
        foreach (range(1, 7) as $i) {
            $man1Params[] = ['sheet_key' => 'logsheet-2', 'code' => "MAN1_TEMP_BAUT_CAP_MB_{$i}", 'name' => 'TEMPERATUR BAUT CAP MAIN BEARING', 'sub_channel' => (string) $i, 'unit_of_measure' => '°C'];
        }
        $man1Params[] = ['sheet_key' => 'logsheet-2', 'code' => 'MAN1_TEMP_CARTER', 'name' => 'TEMP CARTER', 'sub_channel' => null, 'unit_of_measure' => '°C'];
        $this->insertMissingParameters($man1Id, $man1Params, $now);

        // 2. MAN #2 (PLTD Langara)
        $man2Id = $this->upsertTemplate(
            self::MAN_2_CODE,
            'MAN #2 (PLTD Langara)',
            'Form Log Sheet Mesin MAN #2 Sentral PLTD Langara (FMKD-306-14.2.1-Fb Rev. 01): Logsheet 1 Operasi & Panel, Logsheet 2 Temperatur — setiap jam (01:00–24:00).',
            $hourly,
            $sheets,
            $now,
        );

        $man2Params = [
            // Logsheet 1 (Operasi & Panel) — 16 parameters
            ['sheet_key' => 'logsheet-1', 'code' => 'LOAD', 'name' => 'LOAD', 'sub_channel' => null, 'unit_of_measure' => 'kW'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN2_COOLANT_TEMP', 'name' => 'COOLANT TEMP', 'sub_channel' => null, 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN2_VOLTAGE', 'name' => 'VOLTAGE', 'sub_channel' => null, 'unit_of_measure' => 'V'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN2_LUBE_OIL_PRES', 'name' => 'LUBE OIL PRES.', 'sub_channel' => null, 'unit_of_measure' => 'bar'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN2_AMPERE_R', 'name' => 'AMPERE', 'sub_channel' => 'R', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN2_AMPERE_S', 'name' => 'AMPERE', 'sub_channel' => 'S', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN2_AMPERE_T', 'name' => 'AMPERE', 'sub_channel' => 'T', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN2_FREQ', 'name' => 'FREQ', 'sub_channel' => null, 'unit_of_measure' => 'Hz'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN2_RPM', 'name' => 'RPM', 'sub_channel' => null, 'unit_of_measure' => 'rpm'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN2_COS_PHI', 'name' => 'COS PHI', 'sub_channel' => null, 'unit_of_measure' => null],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN2_TURBO_TEMP_1', 'name' => 'TURBO TEMP', 'sub_channel' => '1', 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN2_TURBO_TEMP_2', 'name' => 'TURBO TEMP', 'sub_channel' => '2', 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN2_KVAR', 'name' => 'KVAR', 'sub_channel' => null, 'unit_of_measure' => 'kVAR'],
            ['sheet_key' => 'logsheet-1', 'code' => 'KWH_METER', 'name' => 'KWH METER', 'sub_channel' => null, 'unit_of_measure' => 'kWh'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN2_DAILY_TANK_CM', 'name' => 'DAILY TANK CM', 'sub_channel' => null, 'unit_of_measure' => 'cm'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MAN2_DAILY_TANK_LEVEL', 'name' => 'DAILY TANK LEVEL', 'sub_channel' => null, 'unit_of_measure' => null],
        ];
        // Logsheet 2 (Temperatur) — 21 parameters
        foreach (range(1, 12) as $i) {
            $man2Params[] = ['sheet_key' => 'logsheet-2', 'code' => "MAN2_TEMP_GAS_BUANG_{$i}", 'name' => 'TEMPERATUR GAS BUANG', 'sub_channel' => (string) $i, 'unit_of_measure' => '°C'];
        }
        foreach (range(1, 8) as $i) {
            $man2Params[] = ['sheet_key' => 'logsheet-2', 'code' => "MAN2_TEMP_BAUT_CAP_MB_{$i}", 'name' => 'TEMPERATUR BAUT CAP MAIN BEARING', 'sub_channel' => (string) $i, 'unit_of_measure' => '°C'];
        }
        $man2Params[] = ['sheet_key' => 'logsheet-2', 'code' => 'MAN2_TEMP_CARTER', 'name' => 'TEMP CARTER', 'sub_channel' => null, 'unit_of_measure' => '°C'];
        $this->insertMissingParameters($man2Id, $man2Params, $now);

        if ($unitIds->isEmpty()) {
            return;
        }

        DB::table('machines')
            ->whereIn('unit_id', $unitIds)
            ->whereRaw('LOWER(TRIM(name)) IN (?, ?)', ['man #1', 'man 1'])
            ->update(['logsheet_template_id' => $man1Id, 'updated_at' => $now]);

        DB::table('machines')
            ->whereIn('unit_id', $unitIds)
            ->whereRaw('LOWER(TRIM(name)) IN (?, ?)', ['man #2', 'man 2'])
            ->update(['logsheet_template_id' => $man2Id, 'updated_at' => $now]);
    }

    public function down(): void
    {
        $templateIds = DB::table('logsheet_templates')
            ->whereIn('code', [self::MAN_1_CODE, self::MAN_2_CODE])
            ->pluck('id');

        if ($templateIds->isEmpty()) {
            return;
        }

        DB::table('machines')->whereIn('logsheet_template_id', $templateIds)->update(['logsheet_template_id' => null]);
        $parameterIds = DB::table('logsheet_parameters')->whereIn('template_id', $templateIds)->pluck('id');
        if ($parameterIds->isNotEmpty()) {
            DB::table('operator_logsheet_readings')->whereIn('parameter_id', $parameterIds)->delete();
            DB::table('logsheet_parameters')->whereIn('template_id', $templateIds)->delete();
        }
        DB::table('logsheet_templates')->whereIn('id', $templateIds)->delete();
    }

    /**
     * @param  list<string>  $hourly
     */
    private function upsertTemplate(string $code, string $name, string $description, array $hourly, string $sheets, mixed $now): int
    {
        $id = DB::table('logsheet_templates')->where('code', $code)->value('id');
        if ($id !== null) {
            return (int) $id;
        }

        return (int) DB::table('logsheet_templates')->insertGetId([
            'code' => $code,
            'name' => $name,
            'description' => $description,
            'time_slots' => json_encode($hourly),
            'sheets' => $sheets,
            'is_default' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @param  list<array{sheet_key: string, code: string, name: string, sub_channel: string|null, unit_of_measure: string|null}>  $definitions
     */
    private function insertMissingParameters(int $templateId, array $definitions, mixed $now): void
    {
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
                'sheet_key' => $def['sheet_key'],
                'plant_type' => 'all',
                'code' => $def['code'],
                'group_label' => null,
                'name' => $def['name'],
                'sub_channel' => $def['sub_channel'],
                'unit_of_measure' => $def['unit_of_measure'],
                'input_type' => 'number',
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
};
