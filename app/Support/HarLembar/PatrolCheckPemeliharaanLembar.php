<?php

namespace App\Support\HarLembar;

use App\Enums\PermissionName;
use App\Models\HarPatrolCheckTemplate;
use App\Models\Machine;
use App\Support\Indonesian;

/**
 * Laporan Patrol Check Pemeliharaan (Input Pemeliharaan, bulanan, per mesin):
 * per peralatan tiap sistem hasil pemeriksaan harian N (normal) atau T (tidak
 * normal), akhir pekan & hari libur merah, dengan catatan (Note).
 *
 * The items follow the machine's Template Patrol Check Pemeliharaan
 * ({@see HarPatrolCheckTemplate}, user 2026-12-02): PLTD Poasia has its own
 * 18-item form, every other machine the default 5-sistem format below.
 */
class PatrolCheckPemeliharaanLembar extends HarLembar
{
    /** @var array<string, array{0: string, 1: list<string>}> */
    public const SYSTEMS = [
        'lubricating' => ['LUBRICATING SYSTEM', ['Lube Oil Line Pipe', 'Oil Line STC', 'Hosing T/C', 'Oil Filter Line', 'Breather Smoke', 'Seal Crankshaft']],
        'fuel' => ['FUEL SYSTEM', ['Fuel Line Pipe', 'Fuel Daily Tank', 'Fuel Flow Meter', 'PT Pump', 'Fuel Filter Line', 'Fuel Line STC']],
        'cooling' => ['COOLING SYSTEM', ['Water Line Pipe', 'Radiator Core', 'Radiator Hose & Pipe', 'Water Pump', 'Water Filter Line', 'Housing Thermostat']],
        'air-exhaust' => ['AIR INTAKE & EXHAUST SYSTEM', ['Air Intake Manifold', 'Air Intake Hose', 'Turbo Charger', 'Exhaust Manifold', 'Muffler Smoke']],
        'electrical' => ['ELECTRICAL SYSTEM', ['Battery', 'HMI Panel', 'GCP Panel', 'Transformer', 'Alternator Charging', 'Cubicle']],
    ];

    /** @var list<array{key: string, title: string, items: list<array{peralatan: string}>}>|null */
    private ?array $templateSections = null;

    private ?string $itemLabel = null;

    /** The "tidak normal" code, the one that carries a temuan. */
    public const TROUBLE = 'T';

    /** Tindak lanjut of a temuan, as in the Operasi patrol check. */
    public const FOLLOW_UPS = ['flm', 'cm'];

    public function key(): string
    {
        return 'patrol-check-pemeliharaan';
    }

    /**
     * The machine's template; a month already saved in another template (e.g.
     * the default format before PLTD Poasia got its own) keeps that one.
     *
     * @param  list<array<string, mixed>>  $savedRows
     */
    public function forMachine(?Machine $machine, array $savedRows = []): static
    {
        $own = HarPatrolCheckTemplate::forMachine($machine);
        $default = HarPatrolCheckTemplate::default();
        $candidates = array_values(array_filter([$own, $default]));

        if ($candidates === []) {
            return $this;
        }

        $chosen = $candidates[0];
        if ($savedRows !== []) {
            $savedKeys = array_map(fn (array $row): string => ($row['section'] ?? '').'::'.trim((string) ($row['fields']['peralatan'] ?? '')), $savedRows);
            foreach ($candidates as $candidate) {
                if (array_intersect($savedKeys, self::itemKeys($candidate->sections())) !== []) {
                    $chosen = $candidate;
                    break;
                }
            }
        }

        $sections = $chosen->sections();
        if ($sections === []) {
            return $this;
        }

        $copy = clone $this;
        $copy->templateSections = $sections;
        $copy->itemLabel = $chosen->item_label;

        return $copy;
    }

    /**
     * @param  list<array{key: string, items: list<array{peralatan: string}>}>  $sections
     * @return list<string>
     */
    private static function itemKeys(array $sections): array
    {
        $keys = [];
        foreach ($sections as $section) {
            foreach ($section['items'] as $item) {
                $keys[] = $section['key'].'::'.$item['peralatan'];
            }
        }

        return $keys;
    }

    public function fieldPermission(): ?PermissionName
    {
        return PermissionName::HarLapanganPatrolCheckPemeliharaan;
    }

    public function title(): string
    {
        return 'Laporan Patrol Check Pemeliharaan';
    }

    public function description(): string
    {
        return 'Patrol check harian per mesin: peralatan tiap sistem (pelumasan, bahan bakar, pendingin, udara & gas buang, kelistrikan) N normal / T tidak normal per tanggal.';
    }

    public function menu(): string
    {
        return 'input';
    }

    public function perMachine(): bool
    {
        return true;
    }

    public function fixedItems(): bool
    {
        return true;
    }

    public function sanitize(array $row, int $month, int $year): ?array
    {
        $sanitized = parent::sanitize($row, $month, $year);
        if ($sanitized === null) {
            return null;
        }

        $section = (string) ($sanitized['section'] ?? '');
        $peralatan = trim((string) ($sanitized['fields']['peralatan'] ?? ''));
        $allowedItems = array_column(collect($this->sections())->firstWhere('key', $section)['items'] ?? [], 'peralatan');

        if (! in_array($peralatan, $allowedItems, true)) {
            return null;
        }

        $sanitized['fields']['peralatan'] = $peralatan;

        // Temuan only for the T cells (user, 2026-12-16); a cell set back to N drops it.
        $submitted = is_array($row['findings'] ?? null) ? $row['findings'] : [];
        $findings = [];
        foreach ($sanitized['cells']['main'] ?? [] as $column => $code) {
            if ($code !== self::TROUBLE || ! is_array($submitted[$column] ?? null)) {
                continue;
            }

            $finding = $submitted[$column];
            $catatan = mb_substr(trim((string) ($finding['catatan'] ?? '')), 0, 500);
            $followUp = in_array($finding['tindak_lanjut'] ?? null, self::FOLLOW_UPS, true) ? $finding['tindak_lanjut'] : '';
            $eviden = is_string($finding['eviden'] ?? null) && $finding['eviden'] !== '' ? $finding['eviden'] : null;

            if ($catatan !== '' || $followUp !== '' || $eviden !== null) {
                $findings[(string) $column] = ['catatan' => $catatan, 'tindak_lanjut' => $followUp, 'eviden' => $eviden];
            }
        }
        $sanitized['findings'] = $findings === [] ? null : $findings;

        return $sanitized;
    }

    public function hasFindings(): bool
    {
        return true;
    }

    public function kopLines(string $unitName, int $month, int $year): array
    {
        return [
            'JASA PENDUKUNG TEKNIS 6 KIT',
            'LAPORAN PROJECT '.strtoupper($unitName),
            'PATROL CHECK PEMELIHARAAN',
            strtoupper(Indonesian::monthName($month)).' '.$year,
        ];
    }

    public function fields(): array
    {
        // A template with long uraian (PLTD Poasia) gets its own heading and a wider column.
        return $this->itemLabel !== null && $this->itemLabel !== ''
            ? [self::field('peralatan', $this->itemLabel, 'text', 'before', 260)]
            : [self::field('peralatan', 'PERALATAN', 'text', 'before', 130)];
    }

    public function grid(int $month, int $year): array
    {
        return self::days($month, $year);
    }

    public function cellType(): string
    {
        return 'pair';
    }

    public function codes(): array
    {
        return ['N' => 'Normal', 'T' => 'Tidak normal'];
    }

    public function noteLabel(): ?string
    {
        return 'Note';
    }

    public function sections(): array
    {
        if ($this->templateSections !== null) {
            return $this->templateSections;
        }

        return array_map(fn (string $key, array $system): array => [
            'key' => $key,
            'title' => $system[0],
            'items' => array_map(fn (string $item): array => ['peralatan' => $item], $system[1]),
        ], array_keys(self::SYSTEMS), self::SYSTEMS);
    }

    public function summary(array $rows, int $month, int $year): ?array
    {
        $bySection = collect($rows)->groupBy('section');
        $count = fn ($sectionRows, string $code): int => collect($sectionRows)->sum(fn (array $row): int => count(array_filter($row['cells']['main'] ?? [], fn (string $value): bool => $value === $code)));

        $lines = [];
        foreach ($this->sections() as $section) {
            $sectionRows = $bySection->get($section['key'], collect());
            $lines[] = [$section['title'], $count($sectionRows, 'N'), $count($sectionRows, 'T')];
        }
        $lines[] = ['TOTAL', collect($lines)->sum(1), collect($lines)->sum(2)];

        return [
            'title' => 'REKAP HASIL PATROL',
            'columns' => ['SISTEM', 'NORMAL (N)', 'TIDAK NORMAL (T)'],
            'rows' => $lines,
        ];
    }
}
