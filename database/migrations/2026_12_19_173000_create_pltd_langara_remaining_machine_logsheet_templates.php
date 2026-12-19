<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Remaining per-machine hourly logsheet templates for PLTD Langara:
 * - CATERPILLAR (FMKD-306-14.2.1-Fc Rev. 01): 2 hourly lembar (16 + 21 params)
 * - CAT #2 (FMKD-306-14.2.1-Fc Rev. 01): 2 hourly lembar (16 + 13 params)
 * - Cummins #1 & #2 (FMKD-306-14.2.1-Fd Rev. 01): 1 hourly lembar (22 params)
 * - Mitsubishi #1 & #2 (FMKD-306-14.2.1-Fe Rev. 01): 1 hourly lembar (23 params)
 *
 * Keeps `LOAD` and `KWH_METER` codes so Jam Mesin, kWh, daily stats, and
 * Monitoring Logsheet keep reading them. Links only matching engines inside
 * PLTD Langara without touching any other machine or unit.
 */
return new class extends Migration
{
    private const CAT_1_CODE = 'caterpillar-pltd-langara';

    private const CAT_2_CODE = 'cat-2-pltd-langara';

    private const CUMMINS_CODE = 'cummins-pltd-langara';

    private const MITSUBISHI_CODE = 'mitsubishi-pltd-langara';

    public function up(): void
    {
        $now = now();
        $hourly = array_map(fn (int $h): string => sprintf('%02d:00', $h), range(1, 24));
        $twoSheets = json_encode([
            ['key' => 'logsheet-1', 'name' => 'Logsheet 1 (Operasi & Panel)', 'interval' => 'Setiap Jam', 'slots' => $hourly, 'summary' => false],
            ['key' => 'logsheet-2', 'name' => 'Logsheet 2 (Temperatur)', 'interval' => 'Setiap Jam', 'slots' => $hourly, 'summary' => false],
        ]);
        $oneSheet = json_encode([
            ['key' => 'logsheet-1', 'name' => 'Logsheet 1 (Operasi & Panel)', 'interval' => 'Setiap Jam', 'slots' => $hourly, 'summary' => false],
        ]);

        // 1. CATERPILLAR (PLTD Langara) — 16 + 21 = 37 parameters
        $cat1Id = $this->upsertTemplate(
            self::CAT_1_CODE,
            'CATERPILLAR (PLTD Langara)',
            'Form Log Sheet Mesin CATERPILLAR Sentral PLTD Langara (FMKD-306-14.2.1-Fc Rev. 01): Logsheet 1 Operasi & Panel, Logsheet 2 Temperatur — setiap jam (01:00–24:00).',
            $hourly,
            $twoSheets,
            $now,
        );
        $cat1Params = [
            ['sheet_key' => 'logsheet-1', 'code' => 'LOAD', 'name' => 'LOAD', 'sub_channel' => null, 'unit_of_measure' => 'kW'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT1_COOLANT_TEMP', 'name' => 'COOLANT TEMP', 'sub_channel' => null, 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT1_VOLTAGE', 'name' => 'VOLTAGE', 'sub_channel' => null, 'unit_of_measure' => 'V'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT1_LUBE_OIL_PRES', 'name' => 'LUBE OIL PRES.', 'sub_channel' => null, 'unit_of_measure' => 'bar'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT1_AMPERE_R', 'name' => 'AMPERE', 'sub_channel' => 'R', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT1_AMPERE_S', 'name' => 'AMPERE', 'sub_channel' => 'S', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT1_AMPERE_T', 'name' => 'AMPERE', 'sub_channel' => 'T', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT1_FREQ', 'name' => 'FREQ', 'sub_channel' => null, 'unit_of_measure' => 'Hz'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT1_RPM', 'name' => 'RPM', 'sub_channel' => null, 'unit_of_measure' => 'rpm'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT1_COS_PHI', 'name' => 'COS PHI', 'sub_channel' => null, 'unit_of_measure' => null],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT1_TURBO_TEMP_1', 'name' => 'TURBO TEMP', 'sub_channel' => '1', 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT1_TURBO_TEMP_2', 'name' => 'TURBO TEMP', 'sub_channel' => '2', 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT1_KVAR', 'name' => 'KVAR', 'sub_channel' => null, 'unit_of_measure' => 'kVAR'],
            ['sheet_key' => 'logsheet-1', 'code' => 'KWH_METER', 'name' => 'KWH METER', 'sub_channel' => null, 'unit_of_measure' => 'kWh'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT1_DAILY_TANK_CM', 'name' => 'DAILY TANK CM', 'sub_channel' => null, 'unit_of_measure' => 'cm'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT1_DAILY_TANK_LEVEL', 'name' => 'DAILY TANK LEVEL', 'sub_channel' => null, 'unit_of_measure' => null],
        ];
        foreach (range(1, 12) as $i) {
            $cat1Params[] = ['sheet_key' => 'logsheet-2', 'code' => "CAT1_TEMP_GAS_BUANG_{$i}", 'name' => 'TEMPERATUR GAS BUANG', 'sub_channel' => (string) $i, 'unit_of_measure' => '°C'];
        }
        foreach (range(1, 8) as $i) {
            $cat1Params[] = ['sheet_key' => 'logsheet-2', 'code' => "CAT1_TEMP_BAUT_CAP_MB_{$i}", 'name' => 'TEMPERATUR BAUT CAP MAIN BEARING', 'sub_channel' => (string) $i, 'unit_of_measure' => '°C'];
        }
        $cat1Params[] = ['sheet_key' => 'logsheet-2', 'code' => 'CAT1_TEMP_CARTER', 'name' => 'TEMP CARTER', 'sub_channel' => null, 'unit_of_measure' => '°C'];
        $this->insertMissingParameters($cat1Id, $cat1Params, $now);

        // 2. CAT #2 (PLTD Langara) — 16 + 13 = 29 parameters
        $cat2Id = $this->upsertTemplate(
            self::CAT_2_CODE,
            'CAT #2 (PLTD Langara)',
            'Form Log Sheet Mesin CATERPILLAR #2 Sentral PLTD Langara (FMKD-306-14.2.1-Fc Rev. 01): Logsheet 1 Operasi & Panel, Logsheet 2 Temperatur — setiap jam (01:00–24:00).',
            $hourly,
            $twoSheets,
            $now,
        );
        $cat2Params = [
            ['sheet_key' => 'logsheet-1', 'code' => 'LOAD', 'name' => 'LOAD', 'sub_channel' => null, 'unit_of_measure' => 'kW'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT2_COOLANT_TEMP', 'name' => 'COOLANT TEMP', 'sub_channel' => null, 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT2_VOLTAGE', 'name' => 'VOLTAGE', 'sub_channel' => null, 'unit_of_measure' => 'V'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT2_LUBE_OIL_PRESS', 'name' => 'LUBE OIL PRESS', 'sub_channel' => null, 'unit_of_measure' => 'bar'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT2_ARUS_R', 'name' => 'ARUS (AMPERE)', 'sub_channel' => 'R', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT2_ARUS_S', 'name' => 'ARUS (AMPERE)', 'sub_channel' => 'S', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT2_ARUS_T', 'name' => 'ARUS (AMPERE)', 'sub_channel' => 'T', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT2_HOUR_METER', 'name' => 'HOUR METER', 'sub_channel' => null, 'unit_of_measure' => 'jam'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT2_FREQ', 'name' => 'FREQ', 'sub_channel' => null, 'unit_of_measure' => 'Hz'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT2_RPM', 'name' => 'RPM', 'sub_channel' => null, 'unit_of_measure' => 'rpm'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT2_COS_PHI', 'name' => 'COS PHI', 'sub_channel' => null, 'unit_of_measure' => null],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT2_TURBO_TEMP', 'name' => 'TURBO TEMP', 'sub_channel' => null, 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT2_KVAR', 'name' => 'KVAR', 'sub_channel' => null, 'unit_of_measure' => 'kVAR'],
            ['sheet_key' => 'logsheet-1', 'code' => 'KWH_METER', 'name' => 'KWH METER', 'sub_channel' => null, 'unit_of_measure' => 'kWh'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT2_DAILY_TANK_CM', 'name' => 'DAILY TANK CM', 'sub_channel' => null, 'unit_of_measure' => 'cm'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CAT2_DAILY_TANK_LITER', 'name' => 'DAILY TANK', 'sub_channel' => null, 'unit_of_measure' => 'Liter'],
        ];
        foreach (range(1, 6) as $i) {
            $cat2Params[] = ['sheet_key' => 'logsheet-2', 'code' => "CAT2_TEMP_GAS_BUANG_{$i}", 'name' => 'TEMPERATUR GAS BUANG', 'sub_channel' => (string) $i, 'unit_of_measure' => '°C'];
        }
        foreach (range(1, 6) as $i) {
            $cat2Params[] = ['sheet_key' => 'logsheet-2', 'code' => "CAT2_TEMP_BLOCK_{$i}", 'name' => 'TEMPERATUR BLOCK', 'sub_channel' => (string) $i, 'unit_of_measure' => '°C'];
        }
        $cat2Params[] = ['sheet_key' => 'logsheet-2', 'code' => 'CAT2_TEMP_CARTER', 'name' => 'TEMP CARTER', 'sub_channel' => null, 'unit_of_measure' => '°C'];
        $this->insertMissingParameters($cat2Id, $cat2Params, $now);

        // 3. Cummins #1 & #2 (PLTD Langara) — 22 parameters
        $cumminsId = $this->upsertTemplate(
            self::CUMMINS_CODE,
            'Cummins #1 & #2 (PLTD Langara)',
            'Form Log Sheet Mesin CUMMINS #1 & #2 Sentral PLTD Langara (FMKD-306-14.2.1-Fd Rev. 01) — diisi setiap jam (01:00–24:00).',
            $hourly,
            $oneSheet,
            $now,
        );
        $cumminsParams = [
            ['sheet_key' => 'logsheet-1', 'code' => 'LOAD', 'name' => 'LOAD', 'sub_channel' => null, 'unit_of_measure' => 'kW'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_COOLANT_TEMP', 'name' => 'COOLANT TEMP', 'sub_channel' => null, 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_TURBO_TEMP', 'name' => 'TURBO TEMP.', 'sub_channel' => null, 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_LUBE_OIL_PRES', 'name' => 'LUBE OIL PRES.', 'sub_channel' => null, 'unit_of_measure' => 'kPa'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_VOLTAGE_R', 'name' => 'VOLTAGE', 'sub_channel' => 'R', 'unit_of_measure' => 'V'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_VOLTAGE_S', 'name' => 'VOLTAGE', 'sub_channel' => 'S', 'unit_of_measure' => 'V'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_VOLTAGE_T', 'name' => 'VOLTAGE', 'sub_channel' => 'T', 'unit_of_measure' => 'V'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_AMPERE_R', 'name' => 'AMPERE', 'sub_channel' => 'R', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_AMPERE_S', 'name' => 'AMPERE', 'sub_channel' => 'S', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_AMPERE_T', 'name' => 'AMPERE', 'sub_channel' => 'T', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_HOUR_METER', 'name' => 'HOUR METER', 'sub_channel' => null, 'unit_of_measure' => 'jam'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_BAT_VOLT', 'name' => 'BAT VOLT.', 'sub_channel' => null, 'unit_of_measure' => 'V'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_FREQ', 'name' => 'FREQ', 'sub_channel' => null, 'unit_of_measure' => 'Hz'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_SPEED', 'name' => 'SPEED', 'sub_channel' => null, 'unit_of_measure' => 'rpm'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_COS_PHI', 'name' => 'COS PHI', 'sub_channel' => null, 'unit_of_measure' => null],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_KVAR', 'name' => 'KVAR', 'sub_channel' => null, 'unit_of_measure' => 'kVAR'],
            ['sheet_key' => 'logsheet-1', 'code' => 'KWH_METER', 'name' => 'KWH METER', 'sub_channel' => null, 'unit_of_measure' => 'kWh'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_KVAR_METER', 'name' => 'KVAR', 'sub_channel' => null, 'unit_of_measure' => 'kVAR'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_FLOW_METER_IN', 'name' => 'FLOW METER', 'sub_channel' => 'IN', 'unit_of_measure' => 'L'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_FLOW_METER_OUT', 'name' => 'FLOW METER', 'sub_channel' => 'OUT', 'unit_of_measure' => 'L'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_DAILY_TANK_CM', 'name' => 'DAILY TANK CM', 'sub_channel' => null, 'unit_of_measure' => 'cm'],
            ['sheet_key' => 'logsheet-1', 'code' => 'CUMMINS_LGR_DAILY_TANK_LEVEL', 'name' => 'DAILY TANK LEVEL', 'sub_channel' => null, 'unit_of_measure' => null],
        ];
        $this->insertMissingParameters($cumminsId, $cumminsParams, $now);

        // 4. Mitsubishi #1 & #2 (PLTD Langara) — 23 parameters
        $mitsuId = $this->upsertTemplate(
            self::MITSUBISHI_CODE,
            'Mitsubishi #1 & #2 (PLTD Langara)',
            'Form Log Sheet Mesin MITSUBISHI #1 & #2 Sentral PLTD Langara (FMKD-306-14.2.1-Fe Rev. 01) — diisi setiap jam (01:00–24:00).',
            $hourly,
            $oneSheet,
            $now,
        );
        $mitsuParams = [
            ['sheet_key' => 'logsheet-1', 'code' => 'LOAD', 'name' => 'LOAD', 'sub_channel' => null, 'unit_of_measure' => 'kW'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_COOLANT_TEMP', 'name' => 'COOLANT TEMP', 'sub_channel' => null, 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_EXHAUST_TEMP', 'name' => 'EXHAUST TEMP', 'sub_channel' => null, 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_LUBE_OIL_TEMP', 'name' => 'LUBE OIL TEMP.', 'sub_channel' => null, 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_LUBE_OIL_PRES', 'name' => 'LUBE OIL PRES.', 'sub_channel' => null, 'unit_of_measure' => 'bar'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_VOLTAGE_R', 'name' => 'VOLTAGE', 'sub_channel' => 'R', 'unit_of_measure' => 'V'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_VOLTAGE_S', 'name' => 'VOLTAGE', 'sub_channel' => 'S', 'unit_of_measure' => 'V'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_VOLTAGE_T', 'name' => 'VOLTAGE', 'sub_channel' => 'T', 'unit_of_measure' => 'V'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_WINDING_TEMP_R', 'name' => 'WINDING TEMP.', 'sub_channel' => 'R', 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_WINDING_TEMP_S', 'name' => 'WINDING TEMP.', 'sub_channel' => 'S', 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_WINDING_TEMP_T', 'name' => 'WINDING TEMP.', 'sub_channel' => 'T', 'unit_of_measure' => '°C'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_AMPERE_R', 'name' => 'AMPERE', 'sub_channel' => 'R', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_AMPERE_S', 'name' => 'AMPERE', 'sub_channel' => 'S', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_AMPERE_T', 'name' => 'AMPERE', 'sub_channel' => 'T', 'unit_of_measure' => 'A'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_HOUR_METER', 'name' => 'HOUR METER', 'sub_channel' => null, 'unit_of_measure' => 'jam'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_BAT_VOLT', 'name' => 'BAT VOLT.', 'sub_channel' => null, 'unit_of_measure' => 'V'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_FREQ', 'name' => 'FREQ', 'sub_channel' => null, 'unit_of_measure' => 'Hz'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_SPEED', 'name' => 'SPEED', 'sub_channel' => null, 'unit_of_measure' => 'rpm'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_COS_PHI', 'name' => 'COS PHI', 'sub_channel' => null, 'unit_of_measure' => null],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_KVAR', 'name' => 'KVAR', 'sub_channel' => null, 'unit_of_measure' => 'kVAR'],
            ['sheet_key' => 'logsheet-1', 'code' => 'KWH_METER', 'name' => 'KWH METER', 'sub_channel' => null, 'unit_of_measure' => 'kWh'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_DAILY_TANK_CM', 'name' => 'DAILY TANK CM', 'sub_channel' => null, 'unit_of_measure' => 'cm'],
            ['sheet_key' => 'logsheet-1', 'code' => 'MITSU_LGR_DAILY_TANK_LEVEL', 'name' => 'DAILY TANK LEVEL', 'sub_channel' => null, 'unit_of_measure' => 'L'],
        ];
        $this->insertMissingParameters($mitsuId, $mitsuParams, $now);

        $unitIds = DB::table('units')
            ->where('code', 'PLTD-LANGARA')
            ->orWhereRaw('LOWER(TRIM(name)) = ?', ['pltd langara'])
            ->pluck('id');

        if ($unitIds->isEmpty()) {
            return;
        }

        DB::table('machines')
            ->whereIn('unit_id', $unitIds)
            ->whereRaw('LOWER(TRIM(name)) IN (?, ?, ?, ?, ?, ?)', ['caterpillar', 'caterpillar #1', 'caterpillar 1', 'cat', 'cat #1', 'cat 1'])
            ->update(['logsheet_template_id' => $cat1Id, 'updated_at' => $now]);

        DB::table('machines')
            ->whereIn('unit_id', $unitIds)
            ->whereRaw('LOWER(TRIM(name)) IN (?, ?, ?, ?)', ['cat #2', 'cat 2', 'caterpillar #2', 'caterpillar 2'])
            ->update(['logsheet_template_id' => $cat2Id, 'updated_at' => $now]);

        DB::table('machines')
            ->whereIn('unit_id', $unitIds)
            ->whereRaw('LOWER(TRIM(name)) LIKE ?', ['cummins%'])
            ->update(['logsheet_template_id' => $cumminsId, 'updated_at' => $now]);

        DB::table('machines')
            ->whereIn('unit_id', $unitIds)
            ->where(function ($query): void {
                $query->whereRaw('LOWER(TRIM(name)) LIKE ?', ['mitsubishi%'])
                    ->orWhereRaw('LOWER(TRIM(name)) LIKE ?', ['mitsu%']);
            })
            ->update(['logsheet_template_id' => $mitsuId, 'updated_at' => $now]);
    }

    public function down(): void
    {
        $templateIds = DB::table('logsheet_templates')
            ->whereIn('code', [self::CAT_1_CODE, self::CAT_2_CODE, self::CUMMINS_CODE, self::MITSUBISHI_CODE])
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
