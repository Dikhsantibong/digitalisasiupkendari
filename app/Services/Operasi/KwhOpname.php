<?php

namespace App\Services\Operasi;

use App\Enums\KwhMeterKategori;
use App\Enums\OpnameJenis;
use App\Models\KwhMeter;
use App\Models\Machine;
use App\Models\OperatorOpname;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Read-only lookup of Operator Opname kWh (`operator_opnames`, jenis = kwh)
 * mapped to each machine's `produksi` and `ps` kWh meters.
 *
 * Matches active/inactive `KwhMeter` records linked via `machine_id` (keys
 * `k{id}`), falling back to the legacy machine key (`m{machine_id}`) used when
 * a unit has no master kWh meter. Never writes to `operator_opnames`.
 */
class KwhOpname
{
    /**
     * @param  Collection<int, Machine>  $machines
     * @return array<int, array{
     *     prev_closing: array{produksi: float|null, ps: float|null},
     *     first_awal: array{produksi: float|null, ps: float|null},
     *     daily: array<int, array{produksi_awal: float|null, produksi_akhir: float|null, ps_awal: float|null, ps_akhir: float|null}>,
     *     lokasi: array{produksi: string|null, ps: string|null}
     * }>
     */
    public function forMachines(Collection $machines, int $month, int $year): array
    {
        if ($machines->isEmpty()) {
            return [];
        }

        $unitIds = $machines->pluck('unit_id')->unique()->values()->all();
        $machineIds = $machines->pluck('id')->all();
        $startOfMonth = Carbon::create($year, $month, 1)->toDateString();
        $endOfMonth = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $meters = KwhMeter::query()
            ->whereIn('machine_id', $machineIds)
            ->whereIn('kategori', [KwhMeterKategori::Produksi, KwhMeterKategori::Ps])
            ->orderByDesc('is_active')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'machine_id', 'kategori', 'name', 'is_active'])
            ->groupBy(fn (KwhMeter $meter): string => $meter->machine_id.'|'.$meter->kategori->value);

        $keys = [];
        $result = [];
        foreach ($machines as $machine) {
            $mId = $machine->id;
            $result[$mId] = [
                'prev_closing' => ['produksi' => null, 'ps' => null],
                'first_awal' => ['produksi' => null, 'ps' => null],
                'daily' => [],
                'lokasi' => ['produksi' => null, 'ps' => null],
            ];

            foreach ([KwhMeterKategori::Produksi->value, KwhMeterKategori::Ps->value] as $kategori) {
                $group = $meters->get("{$mId}|{$kategori}", collect());
                $candidates = $group->map(fn (KwhMeter $meter): string => "k{$meter->id}")->all();
                $candidates[] = "m{$mId}";
                $keys[$mId][$kategori] = $candidates;

                $active = $group->first(fn (KwhMeter $meter): bool => $meter->is_active);
                $result[$mId]['lokasi'][$kategori] = $active?->name ?? $group->first()?->name;
            }
        }

        $prevOpnames = OperatorOpname::query()
            ->whereIn('unit_id', $unitIds)
            ->where('jenis', OpnameJenis::Kwh)
            ->whereDate('tanggal', '<', $startOfMonth)
            ->orderByDesc('tanggal')
            ->limit(max(60, count($unitIds) * 35))
            ->get(['unit_id', 'tanggal', 'data']);

        foreach ($prevOpnames as $opname) {
            $data = (array) ($opname->data ?? []);
            foreach ($machines as $machine) {
                if ((int) $machine->unit_id !== (int) $opname->unit_id) {
                    continue;
                }
                $mId = $machine->id;
                foreach (['produksi', 'ps'] as $kategori) {
                    if ($result[$mId]['prev_closing'][$kategori] !== null) {
                        continue;
                    }
                    $entry = $this->findEntry((array) ($data[$kategori] ?? []), $keys[$mId][$kategori]);
                    if ($entry !== null && is_numeric($entry['akhir'] ?? null) && (float) $entry['akhir'] >= 0.0) {
                        $result[$mId]['prev_closing'][$kategori] = (float) $entry['akhir'];
                    }
                }
            }
        }

        $monthOpnames = OperatorOpname::query()
            ->whereIn('unit_id', $unitIds)
            ->where('jenis', OpnameJenis::Kwh)
            ->whereBetween('tanggal', [$startOfMonth, $endOfMonth])
            ->orderBy('tanggal')
            ->get(['unit_id', 'tanggal', 'data']);

        foreach ($monthOpnames as $opname) {
            $day = (int) $opname->tanggal->day;
            $data = (array) ($opname->data ?? []);
            foreach ($machines as $machine) {
                if ((int) $machine->unit_id !== (int) $opname->unit_id) {
                    continue;
                }
                $mId = $machine->id;
                foreach (['produksi', 'ps'] as $kategori) {
                    $entry = $this->findEntry((array) ($data[$kategori] ?? []), $keys[$mId][$kategori]);
                    if ($entry === null) {
                        continue;
                    }

                    $awal = is_numeric($entry['awal'] ?? null) && (float) $entry['awal'] >= 0.0 ? (float) $entry['awal'] : null;
                    $akhir = is_numeric($entry['akhir'] ?? null) && (float) $entry['akhir'] >= 0.0 ? (float) $entry['akhir'] : null;

                    if ($awal !== null && $result[$mId]['first_awal'][$kategori] === null) {
                        $result[$mId]['first_awal'][$kategori] = $awal;
                    }

                    if ($awal !== null || $akhir !== null) {
                        $result[$mId]['daily'][$day] ??= [
                            'produksi_awal' => null,
                            'produksi_akhir' => null,
                            'ps_awal' => null,
                            'ps_akhir' => null,
                        ];
                        if ($awal !== null) {
                            $result[$mId]['daily'][$day]["{$kategori}_awal"] = $awal;
                        }
                        if ($akhir !== null) {
                            $result[$mId]['daily'][$day]["{$kategori}_akhir"] = $akhir;
                        }
                    }
                }
            }
        }

        foreach ($result as &$item) {
            ksort($item['daily']);
        }
        unset($item);

        return $result;
    }

    /**
     * @param  array<array-key, mixed>  $section
     * @param  list<string>  $candidates
     * @return array<array-key, mixed>|null
     */
    private function findEntry(array $section, array $candidates): ?array
    {
        foreach ($candidates as $key) {
            if (is_array($section[$key] ?? null)) {
                return $section[$key];
            }
        }

        return null;
    }
}
