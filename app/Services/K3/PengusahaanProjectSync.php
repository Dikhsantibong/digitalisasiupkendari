<?php

namespace App\Services\K3;

use App\Models\K3PengusahaanAparApab;
use App\Models\K3PengusahaanEmergencyFacility;
use App\Models\K3PengusahaanFireAlarm;
use App\Models\K3PengusahaanHydrant;
use App\Models\K3PengusahaanInspeksiRambu;
use App\Models\K3PengusahaanInspeksiTempatKerja;
use App\Models\K3PengusahaanKecelakaanInstalasi;
use App\Models\K3PengusahaanKecelakaanMasyarakat;
use App\Models\K3PengusahaanLaporanCctv;
use App\Models\K3PengusahaanMetodePengujian;
use App\Models\K3PengusahaanPatrolSecurity;
use App\Models\K3PengusahaanPemeriksaanP3k;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the Pengusahaan K3 sheets that have an Input Project K3 counterpart
 * in step with it (user, 2026-12-11: "ikut data yang ada di laporan
 * project"). Whenever an Input K3 page is saved, the matching Pengusahaan
 * sheet of that unit & month is rewritten from `PengusahaanProjectPull`
 * — the same rows as the Laporan Project K3. Only the data rows (and the
 * header fields the project knows, e.g. tanggal periksa / tim inspeksi) are
 * replaced; the Pengusahaan-only fields (No. dokumen, revisi, tanggal
 * dokumen, catatan, judul, evidence, lampiran, meta) are kept. A month the
 * project has no data for is left untouched.
 */
class PengusahaanProjectSync
{
    /** Input Project K3 page => the Pengusahaan sheets it feeds. */
    public const PAGES_BY_INPUT = [
        'apar-check' => ['apar-apab', 'emergency-facility'],
        'hydrant' => ['hydrant', 'emergency-facility'],
        'fire-alarm' => ['fire-alarm', 'emergency-facility'],
        'rambu' => ['inspeksi-rambu'],
        'cctv' => ['laporan-cctv'],
        'emergency-facility' => ['emergency-facility'],
        'emergency' => ['emergency-facility'],
        'accident' => ['kecelakaan-instalasi', 'kecelakaan-masyarakat'],
        'metode-pengujian' => ['metode-pengujian'],
        'patrol' => ['patrol-security'],
        'inspection' => ['inspeksi-tempat-kerja', 'pemeriksaan-p3k'],
    ];

    /**
     * Header-and-items sheets: model, defaults for a new sheet, and the pulled
     * header keys written to the sheet (`?` = only when the sheet has none).
     *
     * @var array<string, array{0: class-string<Model>, 1: array<string, mixed>, 2: list<string>}>
     */
    private const SHEETS = [
        'apar-apab' => [K3PengusahaanAparApab::class, ['no_dokumen' => 'SMT-FM-AK3-12.03', 'revisi' => '01', 'tanggal_dokumen' => '23 SEPTEMBER 2019'], []],
        'hydrant' => [K3PengusahaanHydrant::class, ['no_dokumen' => 'SMT-FM-AK3-12.06', 'revisi' => '00', 'tanggal_dokumen' => '23 SEPTEMBER 2019'], ['tanggal_periksa']],
        'fire-alarm' => [K3PengusahaanFireAlarm::class, ['no_dokumen' => 'SMT-FM-AK3-12.06', 'revisi' => '00', 'tanggal_dokumen' => '23 SEPTEMBER 2019'], ['tanggal_periksa']],
        'inspeksi-rambu' => [K3PengusahaanInspeksiRambu::class, ['no_dokumen' => 'SMT-FM-AK3-07.01', 'revisi' => '01', 'tanggal_dokumen' => '23 September 2019'], []],
        'laporan-cctv' => [K3PengusahaanLaporanCctv::class, ['no_dokumen' => 'SMT-FM-AK3-14.01', 'revisi' => '00', 'tanggal_dokumen' => '23 SEPTEMBER 2019'], []],
        'kecelakaan-instalasi' => [K3PengusahaanKecelakaanInstalasi::class, ['lampiran_teks' => 'Lampiran 1 Keputusan Direksi PT PLN (Persero)', 'nomor_keputusan' => 'Nomor :0251.P/DIR/2016'], ['is_nihil']],
        'kecelakaan-masyarakat' => [K3PengusahaanKecelakaanMasyarakat::class, ['lampiran_teks' => 'Lampiran 1 Keputusan Direksi PT PLN (Persero)', 'nomor_keputusan' => 'Nomor :0251.P/DIR/2016'], ['is_nihil']],
        'patrol-security' => [K3PengusahaanPatrolSecurity::class, ['judul' => 'PATROL CHECK SECURITY'], []],
        'inspeksi-tempat-kerja' => [K3PengusahaanInspeksiTempatKerja::class, ['no_dokumen' => 'SMT-FM-AK3-12-01', 'revisi' => '01', 'tanggal_dokumen' => '23 September 2019', 'departemen' => 'PLN NUSANTARA POWER'], ['tanggal_inspeksi', 'tim_inspektur', 'ketua_tim', 'inspektur', '?catatan']],
        'pemeriksaan-p3k' => [K3PengusahaanPemeriksaanP3k::class, ['no_dokumen' => 'SMT-FM-AK3-10.01', 'revisi' => '01', 'tanggal_dokumen' => '23 September 2019'], ['locations', '?catatan']],
    ];

    private const EMERGENCY_PERIODS = ['M1', 'M2', 'M3', 'M4', 'BULANAN'];

    public function __construct(private readonly PengusahaanProjectPull $pull) {}

    /** Call after an Input Project K3 page saved a unit & month. */
    public function afterInputSaved(string $input, Unit $unit, int $year, int $month): void
    {
        foreach (self::PAGES_BY_INPUT[$input] ?? [] as $page) {
            $this->sync($page, $unit, $year, $month);
        }
    }

    /**
     * Rewrite one Pengusahaan sheet from the Input Project K3 of the month.
     *
     * @return int The periods / sheets written (0 = the project has no data, nothing changed).
     */
    public function sync(string $page, Unit $unit, int $year, int $month): int
    {
        return match (true) {
            $page === 'emergency-facility' => $this->syncEmergencyFacility($unit, $year, $month),
            $page === 'metode-pengujian' => $this->syncMetodePengujian($unit, $year, $month),
            isset(self::SHEETS[$page]) => $this->syncSheet($page, $unit, $year, $month),
            default => 0,
        };
    }

    /**
     * The sheet {@see self::sync()} would write, not saved: what the Laporan K3 &
     * KAM prints for a month the sheet itself has not been saved.
     *
     * @return Model|Collection<int, Model>|null The sheet with its `items` (Emergency Facility & Metode Pengujian: the rows); null = the project has no data.
     */
    public function draft(string $page, Unit $unit, int $year, int $month, ?string $periode = null): Model|Collection|null
    {
        if ($page === 'emergency-facility') {
            $document = $this->defaultsFor(K3PengusahaanEmergencyFacility::class, $unit, $year, $month, [
                'no_dokumen' => 'SMT-FM-AK3-12.01', 'revisi' => '00', 'tanggal_dokumen' => '23 September 2019', 'halaman' => '1 dari 1',
            ]);
            $rows = collect($periode === null ? self::EMERGENCY_PERIODS : [$periode])->flatMap(fn (string $label): array => array_map(
                fn (array $item): Model => new K3PengusahaanEmergencyFacility([...$document, ...array_diff_key($item, ['id' => true]), 'unit_id' => $unit->id, 'year' => $year, 'month' => $month, 'periode' => $label]),
                $this->pull->for($page, $unit, $year, $month, $label)['items'] ?? [],
            ));

            return $rows->isEmpty() ? null : $rows->values();
        }

        $pulled = $this->pull->for($page, $unit, $year, $month);
        if ($pulled === null || $pulled['count'] === 0) {
            return null;
        }

        if ($page === 'metode-pengujian') {
            return collect($pulled['items'])->map(fn (array $item): Model => new K3PengusahaanMetodePengujian([...array_diff_key($item, ['id' => true]), 'unit_id' => $unit->id, 'year' => $year, 'month' => $month]));
        }

        [$modelClass, $defaults, $headerKeys] = self::SHEETS[$page];
        $header = array_intersect_key($pulled['header'], array_flip(array_map(fn (string $key): string => ltrim($key, '?'), $headerKeys)));
        $sheet = new $modelClass([...$this->defaultsFor($modelClass, $unit, $year, $month, $defaults), ...$header, 'unit_id' => $unit->id, 'year' => $year, 'month' => $month]);

        return $sheet->setRelation('items', $sheet->items()->getRelated()->newCollection(
            array_map(fn (array $item): Model => $sheet->items()->getRelated()->newInstance(array_diff_key($item, ['id' => true])), $pulled['items']),
        ));
    }

    private function syncSheet(string $page, Unit $unit, int $year, int $month): int
    {
        $pulled = $this->pull->for($page, $unit, $year, $month);

        if ($pulled === null || $pulled['count'] === 0) {
            return 0;
        }

        [$modelClass, $defaults, $headerKeys] = self::SHEETS[$page];

        DB::transaction(function () use ($modelClass, $defaults, $headerKeys, $pulled, $unit, $year, $month): void {
            /** @var Model $sheet */
            $sheet = $modelClass::query()->firstOrNew(['unit_id' => $unit->id, 'year' => $year, 'month' => $month]);

            if (! $sheet->exists) {
                $sheet->fill($this->defaultsFor($modelClass, $unit, $year, $month, $defaults));
                $sheet->input_by = auth()->id();
            }

            foreach ($headerKeys as $key) {
                $onlyWhenEmpty = str_starts_with($key, '?');
                $key = ltrim($key, '?');
                $value = $pulled['header'][$key] ?? null;

                if ($value === null || $value === '' || ($onlyWhenEmpty && filled($sheet->getAttribute($key)))) {
                    continue;
                }

                $sheet->setAttribute($key, $value);
            }

            $sheet->save();

            $items = $sheet->items();
            $fillable = $items->getRelated()->getFillable();
            $items->delete();

            foreach (array_values($pulled['items']) as $index => $item) {
                $row = array_intersect_key($item, array_flip($fillable));

                if (in_array('sort_order', $fillable, true)) {
                    $row['sort_order'] = $index;
                }

                $items->create($row);
            }
        });

        return 1;
    }

    /**
     * Document fields of a new sheet: the unit's latest earlier sheet, else the form defaults.
     *
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private function defaultsFor(string $modelClass, Unit $unit, int $year, int $month, array $defaults): array
    {
        $previous = $modelClass::query()
            ->where('unit_id', $unit->id)
            ->where(fn ($q) => $q->where('year', '<', $year)->orWhere(fn ($q2) => $q2->where('year', $year)->where('month', '<', $month)))
            ->orderByDesc('year')->orderByDesc('month')
            ->first();

        $values = [];
        foreach ($defaults as $key => $default) {
            $values[$key] = filled($previous?->getAttribute($key)) && $key !== 'is_nihil' ? $previous->getAttribute($key) : $default;
        }

        return $values;
    }

    private function syncEmergencyFacility(Unit $unit, int $year, int $month): int
    {
        $written = 0;

        foreach (self::EMERGENCY_PERIODS as $periode) {
            $pulled = $this->pull->for('emergency-facility', $unit, $year, $month, $periode);

            if ($pulled === null || $pulled['count'] === 0) {
                continue;
            }

            DB::transaction(function () use ($pulled, $periode, $unit, $year, $month): void {
                $existing = K3PengusahaanEmergencyFacility::query()
                    ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
                    ->orderBy('sort_order')->get();
                $document = $existing->firstWhere('periode', $periode) ?? $existing->first();

                K3PengusahaanEmergencyFacility::query()
                    ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->where('periode', $periode)
                    ->delete();

                foreach (array_values($pulled['items']) as $index => $item) {
                    K3PengusahaanEmergencyFacility::query()->create([
                        'unit_id' => $unit->id,
                        'year' => $year,
                        'month' => $month,
                        'periode' => $periode,
                        'no_dokumen' => $document?->no_dokumen ?? 'SMT-FM-AK3-12.01',
                        'revisi' => $document?->revisi ?? '00',
                        'tanggal_dokumen' => $document?->tanggal_dokumen ?? '23 September 2019',
                        'halaman' => $document?->halaman ?? '1 dari 1',
                        'grup' => $item['grup'],
                        'no_urut' => (int) $item['no_urut'],
                        'nama_peralatan' => $item['nama_peralatan'],
                        'jml_total' => $item['jml_total'],
                        'jml_ready' => $item['jml_ready'],
                        'jml_not_ready' => $item['jml_not_ready'],
                        'persen_kesiapan' => $item['persen_kesiapan'],
                        'lokasi' => $item['lokasi'] ?: null,
                        'kendala' => $item['kendala'] ?: null,
                        'tindak_lanjut' => $item['tindak_lanjut'] ?: null,
                        'sort_order' => $index + 1,
                        'input_by' => $document?->input_by ?? auth()->id(),
                    ]);
                }
            });

            $written++;
        }

        return $written;
    }

    private function syncMetodePengujian(Unit $unit, int $year, int $month): int
    {
        $pulled = $this->pull->for('metode-pengujian', $unit, $year, $month);

        if ($pulled === null || $pulled['count'] === 0) {
            return 0;
        }

        DB::transaction(function () use ($pulled, $unit, $year, $month): void {
            $inputBy = K3PengusahaanMetodePengujian::query()
                ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
                ->value('input_by') ?? auth()->id();

            K3PengusahaanMetodePengujian::query()
                ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
                ->delete();

            foreach (array_values($pulled['items']) as $index => $row) {
                K3PengusahaanMetodePengujian::query()->create([
                    ...array_diff_key($row, ['id' => true]),
                    'unit_id' => $unit->id,
                    'year' => $year,
                    'month' => $month,
                    'keterangan' => $row['keterangan'] !== '' ? $row['keterangan'] : null,
                    'sort_order' => $index,
                    'input_by' => $inputBy,
                ]);
            }
        });

        return 1;
    }
}
