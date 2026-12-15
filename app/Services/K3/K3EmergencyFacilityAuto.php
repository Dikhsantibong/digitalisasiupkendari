<?php

namespace App\Services\K3;

use App\Models\EmergencyEquipment;
use App\Models\EmergencyFacilityCheck;
use App\Models\FireExtinguisher;
use App\Models\FireExtinguisherCheck;
use App\Models\K3FireAlarmInspection;
use App\Models\K3HydrantInspection;
use App\Models\Unit;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Pemeriksaan Emergency Facility pulled from the K3 inputs of the month
 * (user, 2026-12-05):
 *
 * - "APAR Jenis …"   ← Master APAR (aktif, per jenis) + Inspeksi APAR: a tube
 *                      is Not Ready when its check of the month has a bad
 *                      condition or an expired date.
 * - Hydrant Pilar / Box Hydrant In door / Out door ← Inspeksi Hydrant.
 * - FACP             ← Inspeksi Fire Alarm (kondisi / panel indikator).
 * - every other row  ← Kesiapan Fasilitas Darurat, same equipment name
 *                      (bulanan, else the latest week of the month).
 *
 * A row without any matching input is left as it is.
 *
 * @phpstan-type Counts array{jml_total: int, jml_ready: int, jml_not_ready: int, sumber: string}
 */
class K3EmergencyFacilityAuto
{
    /** Values that mark a checked item as not ready. */
    private const BAD = ['tidak baik', 'rusak', 'bocor', 'kurang', 'kosong', 'tidak normal', 'tidak ada', 'expired', 'perlu isi ulang'];

    /**
     * Pulled counts per row, keyed like the rows given (null when no input matches).
     *
     * @param  array<int|string, array{grup: string, nama_peralatan: string}>  $rows
     * @return array<int|string, Counts|null>
     */
    public function counts(Unit $unit, int $month, int $year, array $rows): array
    {
        $sources = $this->sources($unit, $month, $year);

        return array_map(fn (array $row): ?array => $this->match((string) $row['nama_peralatan'], $sources), $rows);
    }

    /**
     * The rows with the pulled counts filled in (rows without a match unchanged).
     *
     * @template TRow of array{grup: string, nama_peralatan: string, jml_total: int, jml_ready: int, jml_not_ready: int}
     *
     * @param  list<TRow>  $rows
     * @return list<TRow>
     */
    public function fill(Unit $unit, int $month, int $year, array $rows): array
    {
        $counts = $this->counts($unit, $month, $year, $rows);

        foreach ($rows as $i => $row) {
            if ($counts[$i] !== null) {
                $rows[$i] = array_merge($row, array_diff_key($counts[$i], ['sumber' => true]));
            }
        }

        return $rows;
    }

    /**
     * @return array{apar: Collection<int, array{jenis: string, ready: bool}>, hydrant: Collection<int, array{kind: string, ready: bool}>, alarm: Collection<int, bool>, facility: Collection<string, Counts>}
     */
    private function sources(Unit $unit, int $month, int $year): array
    {
        $checks = FireExtinguisherCheck::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->get()->keyBy('fire_extinguisher_id');
        $endOfMonth = now()->setDate($year, $month, 1)->endOfMonth()->startOfDay();

        $apar = FireExtinguisher::query()->where('unit_id', $unit->id)->where('is_active', true)->get()
            ->map(function (FireExtinguisher $ext) use ($checks, $endOfMonth): array {
                $check = $checks->get($ext->id);
                $bad = $check !== null && (
                    $this->isBad($check->kondisi_tabung, $check->kondisi_nozzle, $check->indikator_tekanan, $check->kondisi_pin_segel)
                    || ($check->exp_date !== null && $check->exp_date->lt($endOfMonth))
                );

                return ['jenis' => $this->norm((string) $ext->jenis), 'ready' => ! $bad];
            });

        $hydrant = K3HydrantInspection::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->get()
            ->map(fn (K3HydrantInspection $h): array => [
                'kind' => $this->norm(trim(($h->jenis ?? '').' '.($h->lokasi ?? ''))),
                'ready' => ! $this->isBad($h->hose, $h->nozzle, $h->box, $h->tekanan),
            ]);

        $alarm = K3FireAlarmInspection::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->get()
            ->map(fn (K3FireAlarmInspection $a): bool => ! $this->isBad($a->kondisi, $a->panel_indikator));

        // Kesiapan Fasilitas Darurat: the monthly check, else the latest week (summed per equipment name across units in scope).
        $equipment = EmergencyEquipment::query()->where('unit_id', $unit->id)->pluck('name', 'id');
        $facility = collect();
        EmergencyFacilityCheck::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->get()
            ->sortBy(fn (EmergencyFacilityCheck $c): int => $c->week === null ? 99 : (int) $c->week)
            ->groupBy(fn (EmergencyFacilityCheck $c): string => $c->unit_id.':'.$c->emergency_equipment_id)
            ->each(function (Collection $list) use ($equipment, $facility): void {
                $check = $list->last();
                $name = $this->norm((string) ($equipment[$check->emergency_equipment_id] ?? ''));
                if ($name === '') {
                    return;
                }

                $prev = $facility->get($name);
                $facility->put($name, [
                    'jml_total' => (int) ($prev['jml_total'] ?? 0) + (int) $check->jml_total,
                    'jml_ready' => (int) ($prev['jml_ready'] ?? 0) + (int) $check->jml_ready,
                    'jml_not_ready' => (int) ($prev['jml_not_ready'] ?? 0) + (int) $check->jml_not_ready,
                    'sumber' => 'Kesiapan Fasilitas Darurat'.($check->week === null ? '' : ' (Minggu '.$check->week.')'),
                ]);
            });

        return ['apar' => $apar, 'hydrant' => $hydrant, 'alarm' => $alarm, 'facility' => $facility];
    }

    /**
     * @param  array{apar: Collection<int, array{jenis: string, ready: bool}>, hydrant: Collection<int, array{kind: string, ready: bool}>, alarm: Collection<int, bool>, facility: Collection<string, Counts>}  $sources
     * @return Counts|null
     */
    private function match(string $name, array $sources): ?array
    {
        $key = $this->norm($name);

        if (str_starts_with($key, 'apar')) {
            $jenis = trim((string) preg_replace('/^apar( jenis)?/', '', $key));
            $aliases = match (true) {
                $jenis === 'powder' => ['powder', 'dry chemical', 'dry chemical powder', 'dcp'],
                $jenis === 'co2' => ['co2', 'carbon dioxide'],
                default => [$jenis],
            };
            $tubes = $sources['apar']->filter(fn (array $t): bool => $jenis !== '' && in_array($t['jenis'], $aliases, true));

            return $this->tally($tubes->pluck('ready'), 'Master APAR & Inspeksi APAR');
        }

        if (str_contains($key, 'hydrant')) {
            $filter = match (true) {
                str_contains($key, 'pilar') || str_contains($key, 'pillar') => fn (string $k): bool => str_contains($k, 'pilar') || str_contains($k, 'pillar'),
                str_contains($key, 'in door') || str_contains($key, 'indoor') => fn (string $k): bool => str_contains($k, 'indoor') || str_contains($k, 'in door'),
                str_contains($key, 'out door') || str_contains($key, 'outdoor') => fn (string $k): bool => (str_contains($k, 'outdoor') || str_contains($k, 'out door') || str_contains($k, 'box')) && ! str_contains($k, 'indoor') && ! str_contains($k, 'in door'),
                default => fn (string $k): bool => true,
            };

            return $this->tally($sources['hydrant']->filter(fn (array $h): bool => $filter($h['kind']))->pluck('ready'), 'Inspeksi Hydrant');
        }

        if ($key === 'facp') {
            return $this->tally($sources['alarm'], 'Inspeksi Fire Alarm');
        }

        return $sources['facility']->get($key);
    }

    /**
     * @param  Collection<int, bool>  $ready
     * @return Counts|null
     */
    private function tally(Collection $ready, string $source): ?array
    {
        if ($ready->isEmpty()) {
            return null;
        }

        $readyCount = $ready->filter()->count();

        return ['jml_total' => $ready->count(), 'jml_ready' => $readyCount, 'jml_not_ready' => $ready->count() - $readyCount, 'sumber' => $source];
    }

    private function isBad(mixed ...$values): bool
    {
        foreach ($values as $value) {
            $text = Str::lower(trim((string) $value));
            if ($text !== '' && in_array($text, self::BAD, true)) {
                return true;
            }
        }

        return false;
    }

    private function norm(string $value): string
    {
        return trim((string) preg_replace('/\s+/', ' ', Str::lower($value)));
    }
}
