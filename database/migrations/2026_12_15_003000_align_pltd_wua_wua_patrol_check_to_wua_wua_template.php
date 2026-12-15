<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Align all PLTD Wua-Wua machines (MAK #1 - #5) and any already-saved
 * Patrol Check Pemeliharaan months from the legacy 29-item default template
 * to the 18-item `pltd-wua-wua` template, preserving all saved day checks
 * without touching other units (PLTD Poasia, PLTD Poasia Containerized, etc.).
 */
return new class extends Migration
{
    private const WUA_WUA_CODE = 'pltd-wua-wua';

    private const DEFAULT_CODE = 'containerized-default';

    private const LEGACY_SECTIONS = ['lubricating', 'fuel', 'cooling', 'air-exhaust', 'electrical'];

    /** @var array<string, string> */
    private const LEGACY_T_TO_WUA_WUA = [
        'Lube Oil Line Pipe' => 'Memeriksa kebocoran pelumas & BBM',
        'Oil Line STC' => 'Memeriksa kebocoran pelumas & BBM',
        'Hosing T/C' => 'Memeriksa kebocoran pelumas & BBM',
        'Oil Filter Line' => 'Memeriksa kebocoran pelumas & BBM',
        'Breather Smoke' => 'Memeriksa kebocoran pelumas & BBM',
        'Seal Crankshaft' => 'Memeriksa kebocoran pelumas & BBM',
        'Fuel Line Pipe' => 'Memeriksa kebocoran pelumas & BBM',
        'Fuel Daily Tank' => 'Memeriksa kebocoran pelumas & BBM',
        'Fuel Flow Meter' => 'Memeriksa kebocoran pelumas & BBM',
        'PT Pump' => 'Memeriksa kebocoran pelumas & BBM',
        'Fuel Filter Line' => 'Memeriksa kebocoran pelumas & BBM',
        'Fuel Line STC' => 'Memeriksa kebocoran pelumas & BBM',
        'Water Line Pipe' => 'Memeriksa kebocoran air pada cylinder head',
        'Radiator Core' => 'Memeriksa kebocoran air pada cylinder head',
        'Radiator Hose & Pipe' => 'Memeriksa kebocoran air pada cylinder head',
        'Water Pump' => 'Memeriksa kebocoran air pada cylinder head',
        'Water Filter Line' => 'Memeriksa kebocoran air pada cylinder head',
        'Housing Thermostat' => 'Memeriksa kebocoran air pada cylinder head',
        'Air Intake Manifold' => 'Memeriksa kebocoran & kencangkan baut saluran udara masuk',
        'Air Intake Hose' => 'Memeriksa kebocoran & kencangkan baut saluran udara masuk',
        'Turbo Charger' => 'Memeriksa temperatur turbocharger',
        'Exhaust Manifold' => 'Periksa kebocoran saluran gas buang',
        'Muffler Smoke' => 'Memeriksa warna gas buang mesin',
        'Battery' => 'Memeriksa tegangan & kondisi battery',
        'HMI Panel' => 'Memeriksa kondisi cubicle',
        'GCP Panel' => 'Memeriksa kondisi cubicle',
        'Transformer' => 'Memeriksa level oli & kondisi trafo',
        'Alternator Charging' => 'Memeriksa kondisi cubicle',
        'Cubicle' => 'Memeriksa kondisi cubicle',
    ];

    public function up(): void
    {
        $wuaWua = DB::table('har_patrol_check_templates')
            ->where('code', self::WUA_WUA_CODE)
            ->first();

        if ($wuaWua === null) {
            return;
        }

        $wuaWuaItems = json_decode((string) $wuaWua->items, true);
        if (! is_array($wuaWuaItems) || $wuaWuaItems === []) {
            return;
        }

        $defaultTemplateId = DB::table('har_patrol_check_templates')
            ->where('code', self::DEFAULT_CODE)
            ->value('id');

        $unitIds = DB::table('units')
            ->where('code', 'PLTD-WUAWUA')
            ->orWhereRaw('LOWER(name) LIKE ?', ['%wua%wua%'])
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($unitIds === []) {
            return;
        }

        DB::table('machines')
            ->whereIn('unit_id', $unitIds)
            ->where(function ($q) use ($defaultTemplateId): void {
                $q->whereNull('har_patrol_check_template_id');
                if ($defaultTemplateId !== null) {
                    $q->orWhere('har_patrol_check_template_id', (int) $defaultTemplateId);
                }
            })
            ->update(['har_patrol_check_template_id' => $wuaWua->id]);

        $savedRows = DB::table('har_lembar_rows')
            ->whereIn('unit_id', $unitIds)
            ->where('lembar', 'patrol-check-pemeliharaan')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($savedRows->isEmpty()) {
            return;
        }

        $groups = $savedRows->groupBy(fn ($r): string => "{$r->unit_id}|{$r->year}|{$r->month}|{$r->subject}");

        foreach ($groups as $groupRows) {
            $hasTargetFormat = $groupRows->contains(fn ($r): bool => $r->section === 'tindakan-perawatan');
            $hasLegacyFormat = $groupRows->contains(fn ($r): bool => in_array((string) $r->section, self::LEGACY_SECTIONS, true));

            if ($hasTargetFormat || ! $hasLegacyFormat) {
                continue;
            }

            $daysPresent = [];
            $tTargetsByDay = [];

            foreach ($groupRows as $row) {
                $fields = json_decode((string) $row->fields, true);
                $cells = json_decode((string) $row->cells, true);
                $peralatan = trim((string) ($fields['peralatan'] ?? ''));
                $main = is_array($cells['main'] ?? null) ? $cells['main'] : [];

                foreach ($main as $dayKey => $value) {
                    $code = strtoupper(trim((string) $value));
                    if ($code !== 'N' && $code !== 'T') {
                        continue;
                    }

                    $daysPresent[(string) $dayKey] = true;

                    if ($code === 'T') {
                        $mappedTarget = self::LEGACY_T_TO_WUA_WUA[$peralatan] ?? null;
                        if ($mappedTarget !== null) {
                            $tTargetsByDay[(string) $dayKey][$mappedTarget] = true;
                        }
                    }
                }
            }

            $first = $groupRows->first();
            $dayKeys = array_keys($daysPresent);
            usort($dayKeys, fn (string $a, string $b): int => (int) substr($a, 1) <=> (int) substr($b, 1));

            DB::transaction(function () use ($first, $wuaWuaItems, $dayKeys, $tTargetsByDay): void {
                DB::table('har_lembar_rows')
                    ->where('unit_id', $first->unit_id)
                    ->where('lembar', 'patrol-check-pemeliharaan')
                    ->where('year', $first->year)
                    ->where('month', $first->month)
                    ->where('subject', $first->subject)
                    ->delete();

                foreach (array_values($wuaWuaItems) as $index => $item) {
                    $label = trim((string) ($item['peralatan'] ?? ''));
                    if ($label === '') {
                        continue;
                    }

                    $main = [];
                    foreach ($dayKeys as $dayKey) {
                        $main[$dayKey] = isset($tTargetsByDay[$dayKey][$label]) ? 'T' : 'N';
                    }

                    DB::table('har_lembar_rows')->insert([
                        'unit_id' => $first->unit_id,
                        'lembar' => 'patrol-check-pemeliharaan',
                        'year' => $first->year,
                        'month' => $first->month,
                        'subject' => $first->subject,
                        'section' => (string) ($item['key'] ?? 'tindakan-perawatan'),
                        'sort_order' => $index,
                        'fields' => json_encode(['peralatan' => $label]),
                        'cells' => json_encode(['main' => $main]),
                        'input_by' => $first->input_by,
                        'created_at' => $first->created_at ?? now(),
                        'updated_at' => now(),
                    ]);
                }
            });
        }
    }

    public function down(): void
    {
        // Data alignment migration; intentionally left empty.
    }
};
