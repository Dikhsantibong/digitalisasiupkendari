<?php

namespace App\Services\Operasi;

use App\Models\LubricantType;
use Illuminate\Support\Collection;

/**
 * One column per jenis pelumas in the Laporan Operasi of a UL (2026-12-28).
 * Every unit has its own master Jenis Pelumas, so a UL holds the same oil once
 * per unit; the report adds up the jenis with the same name and satuan. The
 * first one stands for the group. A unit without such doubles is unchanged.
 *
 * Used by the report only: the menus keep one column per master row, as that
 * is what is typed there.
 */
class PelumasPerJenis
{
    /**
     * @param  iterable<array<string, mixed>|LubricantType>  $lubricants
     * @param  string  $field  the field that identifies a jenis: `key` or `id`
     * @return array<int|string, int|string> every jenis => the jenis that stands for its group
     */
    public function map(iterable $lubricants, string $field = 'key'): array
    {
        $first = [];
        $map = [];

        foreach ($lubricants as $lubricant) {
            $satuan = data_get($lubricant, 'unit_of_measure');
            $group = mb_strtoupper((string) preg_replace('/\s+/', ' ', trim((string) data_get($lubricant, 'name'))))
                .'|'.($satuan instanceof \BackedEnum ? $satuan->value : (string) $satuan);
            $id = data_get($lubricant, $field);
            $first[$group] ??= $id;
            $map[$id] = $first[$group];
        }

        return $map;
    }

    /**
     * Perincian / Rekap Pelumas (`build()` data). A counted sisa fisik of one
     * jenis makes the group counted; its other jenis then add the fisik they
     * print on their own (`$totals`).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, array<string, float>>  $totals  the totals() of the sheet before merging
     * @return array<string, mixed>
     */
    public function sheet(array $data, array $totals): array
    {
        $map = $this->map($data['lubricants']);
        if (! $this->hasDoubles($map)) {
            return $data;
        }

        $sum = fn (?array $amounts): array => $this->sum($map, $amounts ?? []);
        $line = fn (array $line): array => [...$line, 'amounts' => $sum($line['amounts'])];
        $counted = array_keys(($data['manual']['fisik'] ?? []) + $data['auto']['ba_fisik']);

        $data['lubricants'] = $this->firsts($data['lubricants'], $map);
        $data['auto'] = [
            ...$data['auto'],
            'awal' => $sum($data['auto']['awal']),
            'penerimaan' => array_map($line, $data['auto']['penerimaan']),
            'kirim_persediaan' => $sum($data['auto']['kirim_persediaan']),
            'pemakaian' => array_map($sum, $data['auto']['pemakaian']),
            'ba_fisik' => [],
        ];

        $manual = $data['manual'];
        if (isset($manual['non_mesin'])) {
            $manual['non_mesin'] = $sum($manual['non_mesin']);
            $manual['pengembalian'] = $line($manual['pengembalian']);
            $manual['pengiriman'] = array_map($line, $manual['pengiriman']);
        }
        if (isset($manual['alat_bantu'])) {
            $manual['alat_bantu'] = array_map($sum, $manual['alat_bantu']);
        }
        $countedGroups = array_intersect_key($map, array_flip($counted));
        $manual['fisik'] = $sum(array_map(
            fn (array $row): float => $row['fisik'],
            array_filter($totals, fn (string|int $key): bool => in_array($map[$key] ?? null, $countedGroups, true), ARRAY_FILTER_USE_KEY),
        ));
        $data['manual'] = $manual;

        return $data;
    }

    /**
     * Berita Acara Pemeriksaan Fisik Pelumas (`build()` data).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function beritaAcara(array $data): array
    {
        $map = $this->map($data['lubricants']);
        if (! $this->hasDoubles($map)) {
            return $data;
        }

        $rows = [];
        $items = [];
        foreach (array_unique($map) as $first) {
            $keys = array_keys($map, $first, true);
            foreach (array_keys($data['rows'][$first]) as $field) {
                $rows[$first][$field] = round(array_sum(array_map(fn (int|string $key): float => $data['rows'][$key][$field], $keys)), 2);
            }

            $liters = array_filter(array_map(fn (int|string $key): ?float => $data['items'][$key]['liter'], $keys), fn (?float $liter): bool => $liter !== null);
            $drums = array_filter(array_map(fn (int|string $key): ?float => $data['items'][$key]['drum'], $keys), fn (?float $drum): bool => $drum !== null);
            $items[$first] = [
                'drum' => $drums === [] ? null : round(array_sum($drums), 2),
                // The height of the oil in a drum cannot be added up.
                'cm' => count($keys) === 1 ? $data['items'][$first]['cm'] : null,
                'liter' => $liters === [] ? null : round(array_sum(array_map(
                    fn (int|string $key): float => $data['items'][$key]['liter'] ?? $data['rows'][$key]['administrasi'],
                    $keys,
                )), 2),
            ];
        }

        return [...$data, 'lubricants' => $this->firsts($data['lubricants'], $map), 'rows' => $rows, 'items' => $items];
    }

    /**
     * Ikhtisar Sentral: its figures and the jenis pelumas it lists.
     *
     * @param  array{summary: array<string, float>, mesins: array<int, array<string, mixed>>, inventory: array<string, array<string, mixed>>}  $figures
     * @param  Collection<int, LubricantType>  $lubricants
     * @return array{0: array{summary: array<string, float>, mesins: array<int, array<string, mixed>>, inventory: array<string, array<string, mixed>>}, 1: Collection<int, LubricantType>}
     */
    public function ikhtisar(array $figures, Collection $lubricants): array
    {
        $map = $this->map($lubricants, 'id');
        if (! $this->hasDoubles($map)) {
            return [$figures, $lubricants];
        }

        foreach ($figures['mesins'] as $machineId => $row) {
            $figures['mesins'][$machineId]['pemakaian_pelumas'] = $this->sum($map, (array) ($row['pemakaian_pelumas'] ?? []));
        }
        foreach ($figures['inventory'] as $row => $amounts) {
            $figures['inventory'][$row]['lubricants'] = $this->sum($map, (array) ($amounts['lubricants'] ?? []));
        }

        return [$figures, $lubricants->filter(fn (LubricantType $lubricant): bool => $map[$lubricant->id] === $lubricant->id)->values()];
    }

    /**
     * Pemakaian Pelumas: the columns (jenis × mesin) and their readings. The
     * mesin of all units come under one jenis, "SEMUA MESIN" last.
     *
     * @param  list<array{id: int, machines: list<array{id: int, name: string}>}>  $columns
     * @param  array<string, array<int, float>>  $readings
     * @return array{0: list<array{id: int, machines: list<array{id: int, name: string}>}>, 1: array<string, array<int, float>>}
     */
    public function pemakaian(array $columns, array $readings): array
    {
        $map = $this->map($columns, 'id');
        if (! $this->hasDoubles($map)) {
            return [$columns, $readings];
        }

        $merged = [];
        $days = [];
        foreach ($columns as $column) {
            $first = $map[$column['id']];
            $merged[$first] ??= [...$column, 'machines' => []];

            foreach ($column['machines'] as $machine) {
                $merged[$first]['machines'][$machine['id']] = $machine;
                foreach ($readings["{$column['id']}_{$machine['id']}"] ?? [] as $day => $amount) {
                    $key = "{$first}_{$machine['id']}";
                    $days[$key][$day] = round(($days[$key][$day] ?? 0) + $amount, 2);
                }
            }
        }

        return [
            array_values(array_map(function (array $column): array {
                $machines = collect($column['machines'])->sortBy(fn (array $machine): int => $machine['id'] === PelumasOpname::ALL_MACHINES ? 1 : 0);

                return [...$column, 'machines' => $machines->values()->all()];
            }, $merged)),
            $days,
        ];
    }

    /**
     * Only the mesin with pemakaian this month, for a sheet with more columns
     * than one table holds; a jenis without any keeps its JUMLAH column.
     *
     * @param  list<array{id: int, machines: list<array{id: int, name: string}>}>  $columns
     * @param  array<string, array<int, float>>  $readings
     * @return list<array{id: int, machines: list<array{id: int, name: string}>}>
     */
    public function usedMachines(array $columns, array $readings): array
    {
        return array_map(fn (array $column): array => [
            ...$column,
            'machines' => array_values(array_filter(
                $column['machines'],
                fn (array $machine): bool => array_sum($readings["{$column['id']}_{$machine['id']}"] ?? []) > 0,
            )),
        ], $columns);
    }

    /**
     * @param  array<int|string, int|string>  $map
     */
    private function hasDoubles(array $map): bool
    {
        return count(array_unique($map)) < count($map);
    }

    /**
     * @param  list<array<string, mixed>>  $lubricants
     * @param  array<int|string, int|string>  $map
     * @return list<array<string, mixed>>
     */
    private function firsts(array $lubricants, array $map): array
    {
        return array_values(array_filter($lubricants, fn (array $lubricant): bool => (string) $map[$lubricant['key']] === (string) $lubricant['key']));
    }

    /**
     * The amounts per jenis added up per group.
     *
     * @param  array<int|string, int|string>  $map
     * @param  array<int|string, mixed>  $amounts
     * @return array<int|string, float>
     */
    private function sum(array $map, array $amounts): array
    {
        $sum = [];
        foreach ($amounts as $key => $amount) {
            if (isset($map[$key])) {
                $sum[$map[$key]] = round(($sum[$map[$key]] ?? 0) + (float) $amount, 2);
            }
        }

        return $sum;
    }
}
