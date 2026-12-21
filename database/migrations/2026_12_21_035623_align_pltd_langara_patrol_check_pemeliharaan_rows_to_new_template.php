<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Move the PLTD Langara Patrol Check Pemeliharaan months already saved in the
 * old 29-item default format to the new 18-item `pltd-langara` template (a copy
 * of PLTD Wua-Wua) — user, 2026-12-21: "pindahkan saja di item baru dengan
 * isian normal semua". Every day that had a value becomes "N" on all 18 items;
 * a legacy "T" (none in the data this was written for) is kept on the matching
 * new item, like the Wua-Wua alignment. The old rows are backed up to
 * storage/app/private/migration-backups first. Only unit PLTD-LANGARA is
 * touched; a month already in the new format is skipped.
 */
return new class extends Migration
{
    private const TEMPLATE_CODE = 'pltd-langara';

    private const UNIT_CODE = 'PLTD-LANGARA';

    private const LEMBAR = 'patrol-check-pemeliharaan';

    private const LEGACY_SECTIONS = ['lubricating', 'fuel', 'cooling', 'air-exhaust', 'electrical'];

    /** @var array<string, string> */
    private const LEGACY_T_TO_NEW_ITEM = [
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
        $template = DB::table('har_patrol_check_templates')->where('code', self::TEMPLATE_CODE)->first();
        $items = $template === null ? [] : json_decode((string) $template->items, true);
        if (! is_array($items) || $items === []) {
            return;
        }

        $unitIds = DB::table('units')->where('code', self::UNIT_CODE)->pluck('id');
        if ($unitIds->isEmpty()) {
            return;
        }

        $savedRows = DB::table('har_lembar_rows')
            ->whereIn('unit_id', $unitIds)
            ->where('lembar', self::LEMBAR)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $groups = $savedRows->groupBy(fn ($row): string => "{$row->unit_id}|{$row->year}|{$row->month}|{$row->subject}")
            ->filter(fn ($rows): bool => ! $rows->contains(fn ($row): bool => $row->section === 'tindakan-perawatan')
                && $rows->contains(fn ($row): bool => in_array((string) $row->section, self::LEGACY_SECTIONS, true)));

        if ($groups->isEmpty()) {
            return;
        }

        Storage::disk('local')->put(
            'migration-backups/har_lembar_rows_pltd_langara_patrol_check_'.now()->format('Ymd_His').'.json',
            (string) json_encode($groups->flatten(1)->values()->all(), JSON_PRETTY_PRINT),
        );

        foreach ($groups as $groupRows) {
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

                    $target = self::LEGACY_T_TO_NEW_ITEM[$peralatan] ?? null;
                    if ($code === 'T' && $target !== null) {
                        $tTargetsByDay[(string) $dayKey][$target] = true;
                    }
                }
            }

            $first = $groupRows->first();
            $dayKeys = array_keys($daysPresent);
            usort($dayKeys, fn (string $a, string $b): int => (int) substr($a, 1) <=> (int) substr($b, 1));

            DB::transaction(function () use ($first, $items, $dayKeys, $tTargetsByDay): void {
                DB::table('har_lembar_rows')
                    ->where('unit_id', $first->unit_id)
                    ->where('lembar', self::LEMBAR)
                    ->where('year', $first->year)
                    ->where('month', $first->month)
                    ->where('subject', $first->subject)
                    ->delete();

                foreach (array_values($items) as $index => $item) {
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
                        'lembar' => self::LEMBAR,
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
        // Data alignment; the old rows are in storage/app/private/migration-backups.
    }
};
