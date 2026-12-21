<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Logsheet PLTD Wua-Wua 1–8 Desember 2026 from the unit's Excel "DESEMBER
 * 2026.xlsx" (sheet 01–08 = tanggal 1–8; user, 2026-12-21), extracted to
 * migrations/data/pltd_wua_wua_logsheet_2026_12_01_08.json (template
 * mak-pltd-wua-wua parameter codes; an hour counts only with ≥ 5 values; an
 * empty 00:00 takes the day before's "24:00" row, the same reading).
 *
 * Per machine (MAK #1–#5) and date: an hour with data is OPS and gets its
 * readings; an hour without data is RSH (standby). Only PLTD-WUAWUA machines on
 * the MaK template, only these 8 dates. Nothing an operator already saved is
 * overwritten — an existing reading, or an hour that already has a status or a
 * reading, stays as it is. The logsheets touched are backed up to
 * storage/app/private/migration-backups first.
 */
return new class extends Migration
{
    private const DATA = 'migrations/data/pltd_wua_wua_logsheet_2026_12_01_08.json';

    private const UNIT_CODE = 'PLTD-WUAWUA';

    private const TEMPLATE_CODE = 'mak-pltd-wua-wua';

    private const OPERATOR_NAME = 'Impor Excel Desember 2026';

    public function up(): void
    {
        $unitId = DB::table('units')->where('code', self::UNIT_CODE)->value('id');
        $template = DB::table('logsheet_templates')->where('code', self::TEMPLATE_CODE)->first(['id', 'time_slots']);
        if ($unitId === null || $template === null) {
            return;
        }

        /** @var array{codes: list<string>, machines: array<string, array<string, array<string, list<float|int|null>>>>} $data */
        $data = json_decode((string) file_get_contents(database_path(self::DATA)), true, flags: JSON_THROW_ON_ERROR);

        /** @var array<string, int> $parameterIds */
        $parameterIds = DB::table('logsheet_parameters')
            ->where('template_id', $template->id)
            ->where('is_active', true)
            ->pluck('id', 'code')
            ->all();
        /** @var array<string, int> $machineIds */
        $machineIds = DB::table('machines')
            ->where('unit_id', $unitId)
            ->where('logsheet_template_id', $template->id)
            ->whereIn('name', array_keys($data['machines']))
            ->pluck('id', 'name')
            ->all();
        if ($machineIds === []) {
            return;
        }

        /** @var list<string> $slots */
        $slots = array_values(json_decode((string) $template->time_slots, true) ?: []);
        $dates = array_keys(reset($data['machines']));

        $this->backup(array_values($machineIds), $dates);

        DB::transaction(function () use ($data, $parameterIds, $machineIds, $slots, $unitId): void {
            $now = now();

            foreach ($machineIds as $machineName => $machineId) {
                foreach ($data['machines'][$machineName] as $date => $hours) {
                    $logsheet = DB::table('operator_logsheets')->where('engine_id', $machineId)->whereDate('log_date', $date)->first();

                    /** @var array<string, array<int, true>> $existing slot => parameter ids already read */
                    $existing = [];
                    if ($logsheet !== null) {
                        DB::table('operator_logsheet_readings')->where('logsheet_id', $logsheet->id)
                            ->get(['time_slot', 'parameter_id'])
                            ->each(function (object $reading) use (&$existing): void {
                                $existing[substr((string) $reading->time_slot, 0, 5)][(int) $reading->parameter_id] = true;
                            });
                    }

                    /** @var array<string, string> $statuses */
                    $statuses = $logsheet !== null ? (json_decode((string) $logsheet->slot_statuses, true) ?: []) : [];
                    foreach ($slots as $slot) {
                        if (! isset($statuses[$slot])) {
                            $statuses[$slot] = isset($hours[$slot]) || isset($existing[$slot]) ? 'OPS' : 'RSH';
                        }
                    }
                    uksort($statuses, fn (string $a, string $b): int => strcmp(str_pad($a, 5, '0', STR_PAD_LEFT), str_pad($b, 5, '0', STR_PAD_LEFT)));
                    $machineStatus = (string) end($statuses);

                    if ($logsheet === null) {
                        $logsheetId = DB::table('operator_logsheets')->insertGetId([
                            'unit_id' => $unitId,
                            'engine_id' => $machineId,
                            'log_date' => $date,
                            'operator_name' => self::OPERATOR_NAME,
                            'status' => 'submitted',
                            'machine_status' => $machineStatus,
                            'slot_statuses' => json_encode($statuses),
                            'submitted_at' => $now,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    } else {
                        $logsheetId = $logsheet->id;
                        DB::table('operator_logsheets')->where('id', $logsheetId)->update([
                            'machine_status' => $machineStatus,
                            'slot_statuses' => json_encode($statuses),
                            'updated_at' => $now,
                        ]);
                    }

                    $rows = [];
                    foreach ($hours as $slot => $values) {
                        foreach ($values as $index => $value) {
                            $parameterId = $parameterIds[$data['codes'][$index]] ?? null;
                            if ($value === null || $parameterId === null || isset($existing[$slot][$parameterId])) {
                                continue;
                            }

                            $rows[] = [
                                'logsheet_id' => $logsheetId,
                                'time_slot' => $slot,
                                'parameter_id' => $parameterId,
                                'value' => $value,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                    }

                    foreach (array_chunk($rows, 500) as $chunk) {
                        DB::table('operator_logsheet_readings')->insert($chunk);
                    }
                }
            }
        });
    }

    /**
     * Data import; the logsheets as they were are in storage/app/private/migration-backups.
     */
    public function down(): void
    {
        //
    }

    /**
     * @param  list<int>  $machineIds
     * @param  list<string>  $dates
     */
    private function backup(array $machineIds, array $dates): void
    {
        $logsheets = DB::table('operator_logsheets')
            ->whereIn('engine_id', $machineIds)
            ->whereIn('log_date', $dates)
            ->get();
        if ($logsheets->isEmpty()) {
            return;
        }

        Storage::disk('local')->put(
            'migration-backups/operator_logsheets_pltd_wua_wua_2026_12_01_08_'.now()->format('Ymd_His').'.json',
            json_encode([
                'logsheets' => $logsheets,
                'readings' => DB::table('operator_logsheet_readings')->whereIn('logsheet_id', $logsheets->pluck('id'))->get(),
            ], JSON_PRETTY_PRINT),
        );
    }
};
