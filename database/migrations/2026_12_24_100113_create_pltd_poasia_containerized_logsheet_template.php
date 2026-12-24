<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Logsheet PLTD Poasia Containerized (user, 2026-12-24): sub-columns IN and OUT
 * under Coolant Temp, for this unit only. The machines read the default
 * template, which every unit without a form of its own shares, so the unit gets
 * its own copy of it with the two columns added; the default one is not touched.
 *
 * The readings already saved on these machines move to the copied parameters,
 * so earlier logsheets, exports and Beban Tertinggi stay complete.
 */
return new class extends Migration
{
    private const TEMPLATE = 'cummins-pltd-poasia-containerized';

    private const UNIT_CODE = 'PLTD-POASIA-CONT';

    private const UNIT_NAME = 'PLTD Poasia Containerized';

    public function up(): void
    {
        $unitId = DB::table('units')->where('code', self::UNIT_CODE)->orWhere('name', self::UNIT_NAME)->value('id');
        $default = DB::table('logsheet_templates')->where('is_default', true)->orderBy('id')->first();
        if ($unitId === null || $default === null || DB::table('logsheet_templates')->where('code', self::TEMPLATE)->exists()) {
            return;
        }

        $parameters = $this->parametersOf($default->id);
        if ($parameters === []) {
            return;
        }

        DB::transaction(function () use ($unitId, $default, $parameters): void {
            $now = now();
            $templateId = DB::table('logsheet_templates')->insertGetId([
                'code' => self::TEMPLATE,
                'name' => 'Cummins (PLTD Poasia Containerized)',
                'description' => 'Logsheet mesin Cummins PLTD Poasia Containerized — Coolant Temp dengan sub kolom IN dan OUT.',
                'time_slots' => $default->time_slots,
                'sheets' => $default->sheets,
                'patrol_items' => $default->patrol_items,
                'is_default' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $newIds = [];
            foreach ($this->withCoolantInOut($parameters) as $order => $parameter) {
                $sourceId = $parameter['id'];
                unset($parameter['id']);
                $newId = DB::table('logsheet_parameters')->insertGetId([
                    ...$parameter,
                    'template_id' => $templateId,
                    'sort_order' => $order,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                if ($sourceId !== null) {
                    $newIds[$sourceId] = $newId;
                }
            }

            // A machine someone already gave another form keeps it.
            $machineIds = DB::table('machines')->where('unit_id', $unitId)
                ->where(fn (Builder $q) => $q->whereNull('logsheet_template_id')->orWhere('logsheet_template_id', $default->id))
                ->pluck('id')->all();
            $this->moveReadings($machineIds, $newIds);
            DB::table('machines')->whereIn('id', $machineIds)->update(['logsheet_template_id' => $templateId, 'updated_at' => $now]);
        });
    }

    /**
     * Back to the default template; only what was typed in IN and OUT is lost.
     */
    public function down(): void
    {
        $templateId = DB::table('logsheet_templates')->where('code', self::TEMPLATE)->value('id');
        $defaultId = DB::table('logsheet_templates')->where('is_default', true)->orderBy('id')->value('id');
        if ($templateId === null || $defaultId === null) {
            return;
        }

        DB::transaction(function () use ($templateId, $defaultId): void {
            $defaultIds = array_column($this->parametersOf($defaultId), 'id', 'code');
            $oldIds = DB::table('logsheet_parameters')->where('template_id', $templateId)->pluck('code', 'id')
                ->map(fn (string $code): ?int => $defaultIds[$code] ?? null)->filter()->all();

            $machineIds = DB::table('machines')->where('logsheet_template_id', $templateId)->pluck('id')->all();
            $this->moveReadings($machineIds, $oldIds);
            DB::table('machines')->whereIn('id', $machineIds)->update(['logsheet_template_id' => null, 'updated_at' => now()]);

            $parameterIds = DB::table('logsheet_parameters')->where('template_id', $templateId)->pluck('id');
            DB::table('operator_logsheet_readings')->whereIn('parameter_id', $parameterIds)->delete();
            DB::table('logsheet_parameters')->whereIn('id', $parameterIds)->delete();
            DB::table('logsheet_templates')->where('id', $templateId)->delete();
        });
    }

    /**
     * The parameters of the default template in their order; rows without a template belong to it.
     *
     * @return list<array<string, mixed>>
     */
    private function parametersOf(int $defaultId): array
    {
        return DB::table('logsheet_parameters')
            ->where(fn (Builder $q) => $q->where('template_id', $defaultId)->orWhereNull('template_id'))
            ->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (object $parameter): array => (array) $parameter)->all();
    }

    /**
     * The same parameters with Coolant Temp IN and OUT right after the last Coolant Temp column.
     *
     * @param  list<array<string, mixed>>  $parameters
     * @return list<array<string, mixed>>
     */
    private function withCoolantInOut(array $parameters): array
    {
        $coolant = array_filter($parameters, fn (array $p): bool => str_starts_with((string) $p['code'], 'COOLANT_TEMP'));
        if ($coolant === []) {
            return $parameters;
        }

        $present = array_map(fn (array $p): string => strtoupper(trim((string) $p['sub_channel'])), $coolant);
        $added = [];
        foreach (array_diff(['IN', 'OUT'], $present) as $sub) {
            $added[] = [
                ...end($coolant),
                'id' => null,
                'code' => "COOLANT_TEMP_{$sub}",
                'sub_channel' => $sub,
                'is_active' => true,
            ];
        }
        array_splice($parameters, array_key_last($coolant) + 1, 0, $added);

        return $parameters;
    }

    /**
     * @param  list<int>  $machineIds
     * @param  array<int, int>  $parameterIds  from => to
     */
    private function moveReadings(array $machineIds, array $parameterIds): void
    {
        if ($machineIds === []) {
            return;
        }

        foreach ($parameterIds as $from => $to) {
            DB::table('operator_logsheet_readings')
                ->where('parameter_id', $from)
                ->whereIn('logsheet_id', fn (Builder $q) => $q->select('id')->from('operator_logsheets')->whereIn('engine_id', $machineIds))
                ->update(['parameter_id' => $to]);
        }
    }
};
