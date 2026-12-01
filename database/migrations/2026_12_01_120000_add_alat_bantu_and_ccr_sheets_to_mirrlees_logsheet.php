<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds three sheets exclusively to PLTD Poasia (`mirrlees-pltd-poasia`),
 * leaving Cummins (Containerized) and every other unit untouched:
 * 1. `lokal-05`: Logsheet Lokal 05 (Alat Bantu) — setiap 2 jam (02:00–24:00),
 *    L/O PHE Mesin 01/02/04/05, J/W PHE Mesin 01/02/04/05, Tangki BBM HSD,
 *    T. Udara Storage, Radiator, Battery Charge 110V/24V, Auxiliary (PS).
 * 2. `ccr-01`: Logsheet CCR 1 — setiap jam (01:00–24:00), Power, Cos Q,
 *    Tegangan & Current 6.3 kV / 20 kV, Temperature Winding/Bearing/JW/LO,
 *    Excitasi AVR, Freq, RPM, plus kWh PS, kWh 20 kV, kWh 6.3 kV (kWh & kVAR).
 * 3. `ccr-02`: Logsheet CCR 2 (Penyulang Outgoing) — setiap jam (01:00–24:00),
 *    Coupling Andonohu, Feeder Express 5, Feeder Teluk, Feeder Express 1, Aux
 *    Trafo, Teg. Busbar.
 */
return new class extends Migration
{
    private const ADDED_SHEET_KEYS = ['lokal-05', 'ccr-01', 'ccr-02'];

    public function up(): void
    {
        $template = DB::table('logsheet_templates')->where('code', 'mirrlees-pltd-poasia')->first();
        if ($template === null) {
            return;
        }

        $hourly = array_map(fn (int $h): string => sprintf('%02d:00', $h), range(1, 24));
        $even2h = array_map(fn (int $h): string => sprintf('%02d:00', $h), range(2, 24, 2));

        $sheets = collect(json_decode((string) $template->sheets, true) ?: []);
        foreach ([
            ['key' => 'lokal-05', 'name' => 'Logsheet Lokal 05 (Alat Bantu)', 'interval' => 'Setiap 2 Jam', 'slots' => $even2h, 'summary' => true],
            ['key' => 'ccr-01', 'name' => 'Logsheet CCR 1', 'interval' => 'Setiap Jam', 'slots' => $hourly, 'summary' => false],
            ['key' => 'ccr-02', 'name' => 'Logsheet CCR 2 (Penyulang Outgoing)', 'interval' => 'Setiap Jam', 'slots' => $hourly, 'summary' => false],
        ] as $newSheet) {
            if (! $sheets->contains(fn (array $sheet): bool => ($sheet['key'] ?? null) === $newSheet['key'])) {
                $sheets->push($newSheet);
            }
        }

        DB::table('logsheet_templates')->where('id', $template->id)->update([
            'sheets' => json_encode($sheets->values()->all()),
            'description' => 'Laporan Isian Data Operator Lokal & CCR — Mesin Mirrlees PLTD Poasia: Lokal 01 & 02 (setiap jam), Lokal 03, Lokal 04 Cylinder Head & Lokal 05 Alat Bantu (setiap 2 jam), CCR 1 & CCR 2 (setiap jam).',
            'updated_at' => now(),
        ]);

        $now = now();
        $order = (int) DB::table('logsheet_parameters')->where('template_id', $template->id)->max('sort_order') + 1;
        $existingCodes = DB::table('logsheet_parameters')
            ->where('template_id', $template->id)
            ->pluck('code')
            ->flip()
            ->all();

        $rows = [];
        $add = function (
            string $sheetKey,
            string $code,
            ?string $group,
            string $name,
            ?string $sub,
            ?string $uom,
            ?string $normal = null,
            ?string $alarm = null,
            ?string $trip = null,
        ) use (&$rows, &$order, $existingCodes, $template, $now): void {
            if (isset($existingCodes[$code])) {
                return;
            }

            $rows[] = [
                'template_id' => $template->id,
                'sheet_key' => $sheetKey,
                'plant_type' => 'all',
                'code' => $code,
                'group_label' => $group,
                'name' => $name,
                'sub_channel' => $sub,
                'unit_of_measure' => $uom,
                'input_type' => 'number',
                'options' => null,
                'normal_value' => $normal,
                'alarm_value' => $alarm,
                'trip_value' => $trip,
                'sort_order' => $order++,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        };

        // 1. Logsheet Lokal 05 (Alat Bantu) — 36 parameters, setiap 2 jam (02:00–24:00).
        foreach (['01', '02', '04', '05'] as $m) {
            $group = "L/O PHE Mesin {$m}";
            $add('lokal-05', "L05_LO_PHE_M{$m}_LO_IN", $group, 'Lube Oil', 'IN', '°C', '60', '56', '64');
            $add('lokal-05', "L05_LO_PHE_M{$m}_LO_OUT", $group, 'Lube Oil', 'OUT', '°C', '54', '50', '57');
            $add('lokal-05', "L05_LO_PHE_M{$m}_RW_OUT", $group, 'Raw Water', 'OUT', '°C', '49', '46', '52');
        }
        foreach (['01', '02', '04', '05'] as $m) {
            $group = "J/W PHE Mesin {$m}";
            $add('lokal-05', "L05_JW_PHE_M{$m}_JW_IN", $group, 'Jacket Water', 'IN', '°C', '76', '74', '80');
            $add('lokal-05', "L05_JW_PHE_M{$m}_JW_OUT", $group, 'Jacket Water', 'OUT', '°C', '66', '60', '74');
            $add('lokal-05', "L05_JW_PHE_M{$m}_RW_OUT", $group, 'Raw Water', 'OUT', 'bar', '1,2', '0,9', '0,7');
        }
        $add('lokal-05', 'L05_TANGKI_HSD_1', 'Tangki BBM HSD', 'Service Tank', '1', 'Ltr', '3000', '1000', '4000');
        $add('lokal-05', 'L05_TANGKI_HSD_2', 'Tangki BBM HSD', 'Service Tank', '2', 'Ltr', '3000', '1000', '4000');
        $add('lokal-05', 'L05_T_UDARA_STORAGE', null, 'T. Udara Storage', null, 'bar', '26', '24', '30');
        $add('lokal-05', 'L05_RAD_CWP_IN', 'Radiator', 'CWP Press', 'IN', 'bar', '1', '0,8', '0,6');
        $add('lokal-05', 'L05_RAD_CWP_OUT', 'Radiator', 'CWP Press', 'OUT', 'bar', '1', '0,8', '1,2');
        $add('lokal-05', 'L05_RAD_JML_FAN', 'Radiator', 'Jml. Fan Ops', null, 'Unit', '5', '2', '8');
        $add('lokal-05', 'L05_BATT_110_AMP', 'Battery Charge', 'Output 110 Volt', 'Amp', 'A');
        $add('lokal-05', 'L05_BATT_110_VOLT', 'Battery Charge', 'Output 110 Volt', 'Volt', 'V', '110', '90', '140');
        $add('lokal-05', 'L05_BATT_24_AMP', 'Battery Charge', 'Output 24 Volt', 'Amp', 'A');
        $add('lokal-05', 'L05_BATT_24_VOLT', 'Battery Charge', 'Output 24 Volt', 'Volt', 'V', '24', '20', '30');
        $add('lokal-05', 'L05_AUX_PS_AMP', null, 'Auxiliary (PS)', 'Amp', 'A');
        $add('lokal-05', 'L05_AUX_PS_VOLT', null, 'Auxiliary (PS)', 'Volt', 'V');

        // 2. Logsheet CCR 1 — 33 parameters, setiap jam (01:00–24:00).
        $add('ccr-01', 'CCR1_POWER_MVA', null, 'Power', 'MVA', 'MVA');
        $add('ccr-01', 'CCR1_POWER_MW', null, 'Power', 'MW', 'MW');
        $add('ccr-01', 'CCR1_POWER_KVAR', null, 'Power', 'kVAR', 'kVAR');
        $add('ccr-01', 'CCR1_COS_Q', null, 'Cos Q', null, null);
        foreach (['U', 'V', 'W'] as $phase) {
            $add('ccr-01', "CCR1_TEG_63_{$phase}", null, 'Tegangan 6.3 kV', $phase, 'kV');
        }
        foreach (['R', 'S', 'T'] as $phase) {
            $add('ccr-01', "CCR1_CURR_63_{$phase}", null, 'Current 6.3 kV', $phase, 'A');
        }
        foreach (['U', 'V', 'W'] as $phase) {
            $add('ccr-01', "CCR1_TEG_20_{$phase}", null, 'Tegangan 20 kV', $phase, 'kV');
        }
        foreach (['R', 'S', 'T'] as $phase) {
            $add('ccr-01', "CCR1_CURR_20_{$phase}", null, 'Current 20 kV', $phase, 'A');
        }
        foreach (['U', 'V', 'W'] as $phase) {
            $add('ccr-01', "CCR1_TEMP_WINDING_{$phase}", 'Temperature', 'Winding', $phase, '°C');
        }
        $add('ccr-01', 'CCR1_TEMP_BEARING_NDS', 'Temperature', 'Bearing', 'NDS', '°C');
        $add('ccr-01', 'CCR1_TEMP_BEARING_DS', 'Temperature', 'Bearing', 'DS', '°C');
        $add('ccr-01', 'CCR1_TEMP_JW', 'Temperature', 'J/W', null, '°C');
        $add('ccr-01', 'CCR1_TEMP_LO', 'Temperature', 'L/O', null, '°C');
        $add('ccr-01', 'CCR1_EXC_AVR_ARUS', 'Excitasi', 'AVR', 'Arus', 'A');
        $add('ccr-01', 'CCR1_EXC_AVR_TEG', 'Excitasi', 'AVR', 'Teg.', 'V');
        $add('ccr-01', 'CCR1_FREQ', null, 'Freq', null, 'Hz');
        $add('ccr-01', 'CCR1_RPM', null, 'RPM', null, 'RPM');
        $add('ccr-01', 'CCR1_KWH_PS_KWH', null, 'kWh PS', 'kWh', 'kWh');
        $add('ccr-01', 'CCR1_KWH_PS_KVAR', null, 'kWh PS', 'kVAR', 'kVAR');
        $add('ccr-01', 'CCR1_KWH_20KV_KWH', null, 'kWh 20 kV', 'kWh', 'kWh');
        $add('ccr-01', 'CCR1_KWH_20KV_KVAR', null, 'kWh 20 kV', 'kVAR', 'kVAR');
        $add('ccr-01', 'CCR1_KWH_63KV_KWH', null, 'kWh 6.3 kV', 'kWh', 'kWh');
        $add('ccr-01', 'CCR1_KWH_63KV_KVAR', null, 'kWh 6.3 kV', 'kVAR', 'kVAR');

        // 3. Logsheet CCR 2 (Penyulang Outgoing) — 22 parameters, setiap jam (01:00–24:00).
        foreach ([
            'ANDONOHU' => 'Coupling Andonohu',
            'EXPRESS5' => 'Feeder Express 5',
            'TELUK' => 'Feeder Teluk',
            'EXPRESS1' => 'Feeder Express 1',
        ] as $key => $label) {
            $add('ccr-02', "CCR2_{$key}_KW", $label, 'kW', null, 'kW');
            $add('ccr-02', "CCR2_{$key}_KVAR", $label, 'kVAR', null, 'kVAR');
            foreach (['R', 'S', 'T'] as $phase) {
                $add('ccr-02', "CCR2_{$key}_CURR_{$phase}", $label, 'Current', $phase, 'A');
            }
        }
        $add('ccr-02', 'CCR2_AUX_TRAFO', null, 'Aux Trafo', null, null);
        $add('ccr-02', 'CCR2_TEG_BUSBAR', null, 'Teg. Busbar', null, 'kV');

        if ($rows !== []) {
            DB::table('logsheet_parameters')->insert($rows);
        }
    }

    public function down(): void
    {
        $template = DB::table('logsheet_templates')->where('code', 'mirrlees-pltd-poasia')->first();
        if ($template === null) {
            return;
        }

        $paramIds = DB::table('logsheet_parameters')
            ->where('template_id', $template->id)
            ->whereIn('sheet_key', self::ADDED_SHEET_KEYS)
            ->pluck('id')
            ->all();

        if ($paramIds !== []) {
            DB::table('operator_logsheet_readings')->whereIn('parameter_id', $paramIds)->delete();
            DB::table('logsheet_parameters')->whereIn('id', $paramIds)->delete();
        }

        $sheets = collect(json_decode((string) $template->sheets, true) ?: [])
            ->reject(fn (array $sheet): bool => in_array($sheet['key'] ?? null, self::ADDED_SHEET_KEYS, true))
            ->values()
            ->all();

        DB::table('logsheet_templates')->where('id', $template->id)->update([
            'sheets' => json_encode($sheets),
            'description' => 'Laporan Isian Data Operator Lokal — Mesin Mirrlees PLTD Poasia: Lokal 01 & 02 (setiap jam), Lokal 03 & Lokal 04 Cylinder Head (setiap 2 jam).',
            'updated_at' => now(),
        ]);
    }
};
