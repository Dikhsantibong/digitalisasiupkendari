<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Logsheet PLTD Wua-Wua (user, 2026-12-09): a new template "MaK (PLTD Wua-Wua)"
 * following the paper form SMT-FM-KIT-01.05 "Logsheet Mesin MaK", the same for
 * every MaK machine, with three lembar read every hour (00:00–23:00):
 * 1. `logsheet-1` Logsheet 1 (Mesin): Load Delivery, Fuel Rack, Exhaust Gas
 *    Temperature, Governor, Cooling Water, Lub Oil, RPM, Voltage Source, Charge
 *    Air, Viscosense.
 * 2. `logsheet-2` Logsheet 2 (Panel): kWh meters, flowmeters & pemakaian
 *    HSD/MFO, SFC, R. Hours, Voltage, Current, kVAR, Exciter, Generator, Fuel.
 * 3. `logsheet-3` Logsheet 3 (Mesin): Beban, Temperature Cylinder Head /
 *    Crankcase Door / Camshaft Door, Arus pompa & elmot radiator.
 *
 * Only the PLTD Wua-Wua machines without a template are pointed at it; the
 * Cummins (default) and Mirrlees (PLTD Poasia) templates are not touched. Load
 * and kWh Meter keep the codes LOAD / KWH_METER so Jam Mesin, kWh and the
 * monitoring keep reading them.
 */
return new class extends Migration
{
    private const CODE = 'mak-pltd-wua-wua';

    public function up(): void
    {
        if (DB::table('logsheet_templates')->where('code', self::CODE)->exists()) {
            return;
        }

        $now = now();
        $hourly = array_map(fn (int $h): string => sprintf('%02d:00', $h), range(0, 23));

        $templateId = DB::table('logsheet_templates')->insertGetId([
            'code' => self::CODE,
            'name' => 'MaK (PLTD Wua-Wua)',
            'description' => 'Logsheet Mesin MaK PLTD Wua-Wua (SMT-FM-KIT-01.05): Logsheet 1 Mesin, Logsheet 2 Panel, Logsheet 3 Mesin — setiap jam.',
            'time_slots' => json_encode($hourly),
            'sheets' => json_encode([
                ['key' => 'logsheet-1', 'name' => 'Logsheet 1 (Mesin)', 'interval' => 'Setiap Jam', 'slots' => $hourly, 'summary' => false],
                ['key' => 'logsheet-2', 'name' => 'Logsheet 2 (Panel)', 'interval' => 'Setiap Jam', 'slots' => $hourly, 'summary' => false],
                ['key' => 'logsheet-3', 'name' => 'Logsheet 3 (Mesin)', 'interval' => 'Setiap Jam', 'slots' => $hourly, 'summary' => false],
            ]),
            'is_default' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $rows = [];
        $add = function (string $sheet, string $code, ?string $group, string $name, ?string $sub, ?string $uom, ?string $normal = null) use (&$rows, $templateId, $now): void {
            $rows[] = [
                'template_id' => $templateId, 'sheet_key' => $sheet, 'plant_type' => 'all', 'code' => $code,
                'group_label' => $group, 'name' => $name, 'sub_channel' => $sub, 'unit_of_measure' => $uom,
                'input_type' => 'number', 'options' => null, 'normal_value' => $normal, 'alarm_value' => null, 'trip_value' => null,
                'sort_order' => count($rows), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ];
        };
        $cylinders = range(1, 8);

        // Logsheet 1 (Mesin)
        $add('logsheet-1', 'LOAD', null, 'Load Delivery', null, 'kW');
        foreach ($cylinders as $c) {
            $add('logsheet-1', "MAK_FUEL_RACK_{$c}", null, 'Fuel Rack', "Cyl.{$c}", null);
        }
        foreach ($cylinders as $c) {
            $add('logsheet-1', "MAK_EXHAUST_{$c}", null, 'Exhaust Gas Temperature', "Cyl.{$c}", '°C');
        }
        $add('logsheet-1', 'MAK_GOV_LOAD_LIMIT', null, 'Governor', 'Load Limit', null);
        $add('logsheet-1', 'MAK_GOV_SPEED_SETTING', null, 'Governor', 'Speed Indicator Setting', null);
        $add('logsheet-1', 'MAK_CW_PRESS', 'Cooling Water', 'CW Temperature', 'Press.', 'bar');
        $add('logsheet-1', 'MAK_CW_IN', 'Cooling Water', 'CW Temperature', 'In', '°C');
        $add('logsheet-1', 'MAK_CW_OUT', 'Cooling Water', 'CW Temperature', 'Out', '°C');
        $add('logsheet-1', 'MAK_JW_PRESS', 'Cooling Water', 'JW Temperature', 'Press.', 'bar', '2,2-3');
        $add('logsheet-1', 'MAK_JW_IN', 'Cooling Water', 'JW Temperature', 'In', '°C');
        $add('logsheet-1', 'MAK_JW_OUT', 'Cooling Water', 'JW Temperature', 'Out', '°C', '70-89');
        $add('logsheet-1', 'MAK_LO_BACKWASH_IN', 'Lub Oil', 'Press Back Wash', 'In', 'bar');
        $add('logsheet-1', 'MAK_LO_BACKWASH_OUT', 'Lub Oil', 'Press Back Wash', 'Out', 'bar');
        $add('logsheet-1', 'MAK_LO_BACKWASH_DP', 'Lub Oil', 'Press Back Wash', 'ΔP', 'bar');
        $add('logsheet-1', 'MAK_LO_PANEL_PRESS', 'Lub Oil', 'Temp. Panel', 'Press.', 'bar', '2,4-4');
        $add('logsheet-1', 'MAK_LO_PANEL_IN', 'Lub Oil', 'Temp. Panel', 'In', '°C', '50-60');
        $add('logsheet-1', 'MAK_LO_PANEL_OUT', 'Lub Oil', 'Temp. Panel', 'Out', '°C', '60-75');
        $add('logsheet-1', 'MAK_RPM', null, 'RPM', null, 'rpm', '600');
        $add('logsheet-1', 'MAK_LO_ENGINE_PRESS', 'Lub Oil', 'Temp. Engine', 'Press.', 'bar');
        $add('logsheet-1', 'MAK_LO_ENGINE_IN', 'Lub Oil', 'Temp. Engine', 'In', '°C');
        $add('logsheet-1', 'MAK_LO_ENGINE_OUT', 'Lub Oil', 'Temp. Engine', 'Out', '°C');
        $add('logsheet-1', 'MAK_VS_AMP', null, 'Voltage Source', 'Amp.', 'A', '110');
        $add('logsheet-1', 'MAK_VS_TEG', null, 'Voltage Source', 'Teg', 'V', '24');
        $add('logsheet-1', 'MAK_CA_AIR_TEMP', 'Charge Air', 'Air Temp.', 'Bef. Cooler', '°C');
        $add('logsheet-1', 'MAK_CA_ENGINE_INLET', 'Charge Air', 'Engine Inlet', 'Temp.', '°C');
        $add('logsheet-1', 'MAK_VISCOSENSE', null, 'Viscosense', null, 'cSt');

        // Logsheet 2 (Panel)
        $add('logsheet-2', 'KWH_METER', null, 'KWH Meter', null, 'kWh');
        $add('logsheet-2', 'MAK_KWH_KIT', null, 'KWH KIT', null, 'kWh');
        $add('logsheet-2', 'MAK_KWH_AUX', null, 'KWH Auxiliary', null, 'kWh');
        $add('logsheet-2', 'MAK_KWH_PS', null, 'KWH PS', null, 'kWh');
        $add('logsheet-2', 'MAK_FLOW_HSD', null, 'Stand Flowmeter HSD', null, 'L');
        $add('logsheet-2', 'MAK_PEMAKAIAN_HSD', null, 'Pemakaian HSD', null, 'L');
        $add('logsheet-2', 'MAK_FLOW_MFO', null, 'Stand Flowmeter MFO', null, 'L');
        $add('logsheet-2', 'MAK_PEMAKAIAN_MFO', null, 'Pemakaian MFO', null, 'L');
        $add('logsheet-2', 'MAK_SFC', null, 'SFC', null, 'L/kWh');
        $add('logsheet-2', 'MAK_RUNNING_HOURS', null, 'R. Hours of Engine', null, 'Jam');
        foreach (['L1', 'L2', 'L3'] as $phase) {
            $add('logsheet-2', "MAK_VOLTAGE_{$phase}", null, 'Voltage', $phase, 'V');
        }
        foreach (['L1', 'L2', 'L3'] as $phase) {
            $add('logsheet-2', "MAK_CURRENT_{$phase}", null, 'Current', $phase, 'A');
        }
        $add('logsheet-2', 'MAK_KVAR', null, 'KVAR', null, 'kVAR');
        $add('logsheet-2', 'MAK_EXCITER_AMP', null, 'Exciter', 'Amp.', 'A');
        $add('logsheet-2', 'MAK_EXCITER_VOLT', null, 'Exciter', 'Volt', 'V');
        $add('logsheet-2', 'MAK_GEN_BEARING', 'Generator', 'Bearing', 'Temp.', '°C');
        $add('logsheet-2', 'MAK_GEN_INLET_AIR', 'Generator', 'Inlet Air', 'Temp.', '°C');
        $add('logsheet-2', 'MAK_GEN_OUTLET_AIR', 'Generator', 'Outlet Air', 'Temp.', '°C');
        $add('logsheet-2', 'MAK_GEN_WINDING', 'Generator', 'Winding', 'Temp.', '°C');
        $add('logsheet-2', 'MAK_COS_PHI', null, 'Cos φ', null, null);
        $add('logsheet-2', 'MAK_FUEL_PRESS', null, 'Fuel', 'Press', 'bar');
        $add('logsheet-2', 'MAK_FUEL_TEMP_IN', null, 'Fuel', 'Temp In', '°C');

        // Logsheet 3 (Mesin)
        $add('logsheet-3', 'MAK_BEBAN_L3', null, 'Beban', null, 'kW');
        foreach ([
            'CYL_HEAD' => 'Temperature Cylinder Head',
            'CRANKCASE' => 'Temperature Crankcase Door',
            'CAMSHAFT' => 'Temperature Camshaft Door',
        ] as $key => $label) {
            foreach ($cylinders as $c) {
                $add('logsheet-3', "MAK_{$key}_{$c}", null, $label, "Cyl. {$c}", '°C');
            }
        }
        $add('logsheet-3', 'MAK_ARUS_POMPA_JW', null, 'Arus', 'Pompa JW', 'A');
        $add('logsheet-3', 'MAK_ARUS_POMPA_CW', null, 'Arus', 'Pompa CW', 'A');
        foreach ([1, 2, 3] as $n) {
            $add('logsheet-3', "MAK_ARUS_RADIATOR_{$n}", null, 'Arus', "Elmot Radiator No. {$n}", 'A');
        }

        DB::table('logsheet_parameters')->insert($rows);

        $unitIds = DB::table('units')->where('code', 'PLTD-WUAWUA')->pluck('id');
        DB::table('machines')->whereIn('unit_id', $unitIds)->whereNull('logsheet_template_id')
            ->update(['logsheet_template_id' => $templateId, 'updated_at' => $now]);
    }

    public function down(): void
    {
        $templateId = DB::table('logsheet_templates')->where('code', self::CODE)->value('id');
        if ($templateId === null) {
            return;
        }

        DB::table('machines')->where('logsheet_template_id', $templateId)->update(['logsheet_template_id' => null]);
        $parameterIds = DB::table('logsheet_parameters')->where('template_id', $templateId)->pluck('id');
        DB::table('operator_logsheet_readings')->whereIn('parameter_id', $parameterIds)->delete();
        DB::table('logsheet_parameters')->where('template_id', $templateId)->delete();
        DB::table('logsheet_templates')->where('id', $templateId)->delete();
    }
};
