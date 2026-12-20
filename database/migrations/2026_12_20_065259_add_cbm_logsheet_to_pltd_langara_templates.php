<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Logsheet CBM for the machines of PLTD Langara (user, 2026-12-20, from the
 * unit's "Form Log Sheet CBM" sheets): two more hourly lembar per template,
 * with the MAX / MIN footer of the form.
 * - MAN #1: 18 + 18 parameters; MAN #2: 18 + 21
 * - CATERPILLAR: 18 + 14
 * - Cummins #1 & #2: 18 + 16
 * - Mitsubishi #1 & #2: 30 + 24
 *
 * Only appends to these five templates, and only while no machine of another
 * unit uses them: existing lembar, parameters, readings and every other
 * template stay as they are. The load of the CBM lembar is `CBM_LOAD`, not
 * `LOAD`, so Beban Tertinggi and Jam Mesin keep reading the main logsheet.
 */
return new class extends Migration
{
    public function up(): void
    {
        $langaraIds = DB::table('units')
            ->where('code', 'PLTD-LANGARA')
            ->orWhereRaw('LOWER(TRIM(name)) = ?', ['pltd langara'])
            ->pluck('id');

        foreach ($this->forms() as $code => $forms) {
            $template = DB::table('logsheet_templates')->where('code', $code)->first(['id', 'sheets']);

            if ($template === null || DB::table('machines')->where('logsheet_template_id', $template->id)->whereNotIn('unit_id', $langaraIds)->exists()) {
                continue;
            }

            DB::transaction(function () use ($template, $code, $forms): void {
                $this->appendSheets($template, $code);
                $this->appendParameters((int) $template->id, $forms);
            });
        }
    }

    public function down(): void
    {
        foreach (DB::table('logsheet_templates')->whereIn('code', array_keys($this->forms()))->get(['id', 'sheets']) as $template) {
            $parameterIds = DB::table('logsheet_parameters')->where('template_id', $template->id)->whereIn('sheet_key', ['cbm-1', 'cbm-2'])->pluck('id');
            DB::table('operator_logsheet_readings')->whereIn('parameter_id', $parameterIds)->delete();
            DB::table('logsheet_parameters')->whereIn('id', $parameterIds)->delete();
            DB::table('logsheet_templates')->where('id', $template->id)->update([
                'sheets' => json_encode(array_values(array_filter(
                    json_decode((string) $template->sheets, true) ?: [],
                    fn (array $sheet): bool => ! in_array($sheet['key'], ['cbm-1', 'cbm-2'], true),
                ))),
            ]);
        }
    }

    private function appendSheets(object $template, string $code): void
    {
        // The Mitsubishi form has its temperatures on page 1 and the panel on page 2.
        $names = $code === 'mitsubishi-pltd-langara'
            ? ['cbm-1' => 'Logsheet CBM 1 (Temperatur)', 'cbm-2' => 'Logsheet CBM 2 (Panel & Generator)']
            : ['cbm-1' => 'Logsheet CBM 1 (Operasi & Panel)', 'cbm-2' => 'Logsheet CBM 2 (Temperatur)'];
        $sheets = json_decode((string) $template->sheets, true) ?: [];
        $hourly = array_map(fn (int $hour): string => sprintf('%02d:00', $hour), range(1, 24));

        foreach ($names as $key => $name) {
            if (! in_array($key, array_column($sheets, 'key'), true)) {
                $sheets[] = ['key' => $key, 'name' => $name, 'interval' => 'Setiap Jam', 'slots' => $hourly, 'summary' => false, 'min_max' => true];
            }
        }

        DB::table('logsheet_templates')->where('id', $template->id)->update(['sheets' => json_encode($sheets), 'updated_at' => now()]);
    }

    /**
     * @param  array<string, list<array{0: string, 1: string|null, 2: string, 3: string|null, 4: string|null, 5?: string}>>  $forms
     */
    private function appendParameters(int $templateId, array $forms): void
    {
        $existing = DB::table('logsheet_parameters')->where('template_id', $templateId)->pluck('code')->all();
        $order = (int) DB::table('logsheet_parameters')->where('template_id', $templateId)->max('sort_order');
        $now = now();

        foreach ($forms as $sheetKey => $parameters) {
            foreach ($parameters as $parameter) {
                [$code, $group, $name, $subChannel, $unit] = $parameter;
                $order++;

                if (in_array($code, $existing, true)) {
                    continue;
                }

                DB::table('logsheet_parameters')->insert([
                    'template_id' => $templateId,
                    'sheet_key' => $sheetKey,
                    'plant_type' => 'all',
                    'code' => $code,
                    'group_label' => $group,
                    'name' => $name,
                    'sub_channel' => $subChannel,
                    'unit_of_measure' => $unit,
                    'input_type' => $parameter[5] ?? 'number',
                    'sort_order' => $order,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * The CBM lembar of each template: [code, group, name, sub channel, satuan, input type].
     *
     * @return array<string, array<string, list<array{0: string, 1: string|null, 2: string, 3: string|null, 4: string|null, 5?: string}>>>
     */
    private function forms(): array
    {
        return [
            'man-1-pltd-langara' => ['cbm-1' => $this->operation(), 'cbm-2' => $this->temperatures(10, 7)],
            'man-2-pltd-langara' => ['cbm-1' => $this->operation(), 'cbm-2' => $this->temperatures(12, 8)],
            'caterpillar-pltd-langara' => ['cbm-1' => $this->operation(), 'cbm-2' => $this->temperatures(6, 7)],
            'cummins-pltd-langara' => [
                'cbm-1' => [
                    ['CBM_LOAD', null, 'LOAD', null, 'kW'],
                    ['CBM_COOLANT_TEMP', null, 'COOLANT TEMP', null, '°C'],
                    ['CBM_AFTER_TURBO_TEMP', null, 'AFTER TURBO TEMP', null, '°C'],
                    ['CBM_LUBE_OIL_PRES', null, 'LUBE OIL PRES.', null, 'kPa'],
                    ...$this->numbered('CBM_VOLTAGE', 'VOLTAGE', ['R', 'S', 'T'], 'V'),
                    ...$this->numbered('CBM_AMPERE', 'AMPERE', ['R', 'S', 'T'], 'A'),
                    ['CBM_BATT_VOLT', null, 'BATT VOLT', null, 'V'],
                    ['CBM_FREQ', null, 'FREQ', null, 'Hz'],
                    ['CBM_TRAFO_TEMP', null, 'TRAFO TEMP', null, '°C'],
                    ['CBM_COS_PHI', null, 'COS PHI', null, null],
                    ['CBM_KVAR', null, 'KVAR', null, 'kVAR'],
                    ['CBM_ALTERNATOR_TEMP', null, 'ALTERNATOR TEMP', null, '°C'],
                    ...$this->numbered('CBM_BATTERAI_TEMP', 'BATTERAI TEMP', [1, 2], '°C'),
                ],
                'cbm-2' => [
                    ...$this->numbered('CBM_TEMP_GAS_BUANG', 'TEMPERATUR GAS BUANG', range(1, 6), '°C'),
                    ...$this->numbered('CBM_TEMP_BLOCK', 'TEMPERATUR BLOCK', range(1, 7), '°C'),
                    ['CBM_TEMP_CARTER', null, 'TEMP CARTER', null, '°C'],
                    ...$this->numbered('CBM_TURBOCHARGER_TEMP', 'TURBOCHARGER TEMP', ['BLOWER', 'TURBIN'], '°C'),
                ],
            ],
            'mitsubishi-pltd-langara' => [
                'cbm-1' => [
                    ['CBM_LOAD', null, 'BEBAN TERTINGGI', null, 'kW'],
                    ...array_map(fn (int $i): array => ["CBM_CRANKCASE_DOOR_{$i}", null, 'CRANKCASE DOOR', "Cyl.{$i}", '°C'], range(1, 16)),
                    ...$this->numbered('CBM_MAIN_BEARING_STUD', 'MAIN BEARING STUD TEMPERATURE', range(1, 9), '°C'),
                    ...$this->numbered('CBM_BEARING_TURBO', 'TEMP. BEARING TURBO', ['BLOWER KIRI', 'BLOWER KANAN', 'TURBIN KIRI', 'TURBIN KANAN'], '°C'),
                ],
                'cbm-2' => [
                    // Columns under one heading with different satuan: group + name, so each
                    // column carries its own satuan in the phone form.
                    ['CBM_LUB_OIL_PRESS', 'LUB OIL', 'Press', null, 'bar'],
                    ['CBM_LUB_OIL_TEMP', 'LUB OIL', 'Temp', null, '°C'],
                    ['CBM_COOLANT_TEMP', null, 'COOLANT TEMP', null, '°C'],
                    ...$this->numbered('CBM_VOLTAGE', 'VOLTAGE', ['L1', 'L2', 'L3'], 'V'),
                    ...$this->numbered('CBM_CURRENT', 'CURRENT', ['L1', 'L2', 'L3'], 'A'),
                    ['CBM_EXCITER_ARUS', 'EXCITER', 'Arus', null, 'A'],
                    ['CBM_EXCITER_VOLT', 'EXCITER', 'Volt', null, 'V'],
                    ['CBM_GENERATOR_BEARING_TEMP', 'GENERATOR', 'Bearing Temp.', null, '°C'],
                    // Three readings in one cell on the form, e.g. "70,67,69".
                    ['CBM_GENERATOR_WINDING_TEMP', 'GENERATOR', 'Winding Temp.', null, '°C', 'text'],
                    ['CBM_COS_PHI', 'GENERATOR', 'COS φ', null, null],
                    ['CBM_KVAR', null, 'KVAR', null, 'kVAR'],
                    ['CBM_TRAFO_PARAMETER', null, 'TRAFO', 'PARAMETER', '°C'],
                    ['CBM_TRAFO_INFRA_RED', null, 'TRAFO', 'INFRA RED', '°C'],
                    ...array_map(fn (int $i): array => ["CBM_BATTERY_CELL_{$i}", 'BATTERY', 'TEMPERATURE', "CELL {$i}", '°C'], range(1, 4)),
                    ['CBM_BATTERY_TEGANGAN', 'BATTERY', 'TEGANGAN', null, 'VDC'],
                    ['CBM_ALTERNATOR_TEMP', 'ALTERNATOR', 'Temp', null, '°C'],
                    ['CBM_ALTERNATOR_TEGANGAN', 'ALTERNATOR', 'TEGANGAN', null, 'VDC'],
                ],
            ],
        ];
    }

    /**
     * Page 1 of the MAN and Caterpillar form.
     *
     * @return list<array{0: string, 1: string|null, 2: string, 3: string|null, 4: string|null}>
     */
    private function operation(): array
    {
        return [
            ['CBM_LOAD', null, 'LOAD', null, 'kW'],
            ['CBM_COOLANT_TEMP', null, 'COOLANT TEMP', null, '°C'],
            ['CBM_VOLTAGE', null, 'VOLTAGE', null, 'V'],
            ['CBM_ALTERNATOR_TEMP', null, 'ALTERNATOR TEMP', null, '°C'],
            ['CBM_LUBE_OIL_TEMP', null, 'LUBE OIL TEMP', null, '°C'],
            ...$this->numbered('CBM_AMPERE', 'AMPERE', ['R', 'S', 'T'], 'A'),
            ['CBM_FREQ', null, 'FREQ', null, 'Hz'],
            ['CBM_TRAFO_TEMP', null, 'TRAFO TEMP', null, '°C'],
            ['CBM_COS_PHI', null, 'COS PHI', null, null],
            ...$this->numbered('CBM_BATTERAI_TEMP', 'BATTERAI TEMP', [1, 2], '°C'),
            ['CBM_KVAR', null, 'KVAR', null, 'kVAR'],
            ...$this->numbered('CBM_BLOWER_TEMP', 'BLOWER TEMP', [1, 2], '°C', 'TURBOCHARGER'),
            ...$this->numbered('CBM_TURBO_TEMP', 'TURBO TEMP', [1, 2], '°C', 'TURBOCHARGER'),
        ];
    }

    /**
     * Page 2 of the MAN and Caterpillar form.
     *
     * @return list<array{0: string, 1: string|null, 2: string, 3: string|null, 4: string|null}>
     */
    private function temperatures(int $cylinders, int $bearings): array
    {
        return [
            ...$this->numbered('CBM_TEMP_GAS_BUANG', 'TEMPERATUR GAS BUANG', range(1, $cylinders), '°C'),
            ...$this->numbered('CBM_TEMP_BAUT_CAP_MB', 'TEMPERATUR BAUT CAP MAIN BEARING', range(1, $bearings), '°C'),
            ['CBM_TEMP_CARTER', null, 'TEMP CARTER', null, '°C'],
        ];
    }

    /**
     * One column per sub channel under a shared heading.
     *
     * @param  list<int|string>  $subChannels
     * @return list<array{0: string, 1: string|null, 2: string, 3: string, 4: string}>
     */
    private function numbered(string $code, string $name, array $subChannels, string $unit, ?string $group = null): array
    {
        return array_map(
            fn (int|string $sub): array => [$code.'_'.str_replace(' ', '_', (string) $sub), $group, $name, (string) $sub, $unit],
            $subChannels,
        );
    }
};
