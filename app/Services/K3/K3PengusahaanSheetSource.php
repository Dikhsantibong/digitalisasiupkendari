<?php

namespace App\Services\K3;

use App\Http\Controllers\K3\PengusahaanTimeFrameController;
use App\Models\ApdItem;
use App\Models\EmergencyEquipment;
use App\Models\EquipmentCertificate;
use App\Models\FireExtinguisher;
use App\Models\InspectionChecklist;
use App\Models\K3ActivityPlan;
use App\Models\K3ActivityType;
use App\Models\K3PengusahaanAlatTanggapDarurat;
use App\Models\K3PengusahaanAparApab;
use App\Models\K3PengusahaanApat;
use App\Models\K3PengusahaanApelKeamanan;
use App\Models\K3PengusahaanBukuTamu;
use App\Models\K3PengusahaanCertificate;
use App\Models\K3PengusahaanEmergencyFacility;
use App\Models\K3PengusahaanEvaluasiPengujian;
use App\Models\K3PengusahaanFireAlarm;
use App\Models\K3PengusahaanHydrant;
use App\Models\K3PengusahaanInspeksiRambu;
use App\Models\K3PengusahaanInspeksiTempatKerja;
use App\Models\K3PengusahaanInventarisApd;
use App\Models\K3PengusahaanJamKerja;
use App\Models\K3PengusahaanJamKerjaBulanan;
use App\Models\K3PengusahaanLaporanCctv;
use App\Models\K3PengusahaanMetodePengujian;
use App\Models\K3PengusahaanPatrolSecurity;
use App\Models\K3PengusahaanPemeriksaanP3k;
use App\Models\K3PengusahaanTimeFrame;
use App\Models\P3kBox;
use App\Models\Unit;
use App\Services\Reports\UlReportScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Where a lembar of the Laporan K3 & KAM gets its rows from while its Akses 2 —
 * K3 menu has not been saved for the month (user, 2026-12-28: the data is there
 * in the menus, the report has to print it). Used by {@see K3PengusahaanReport},
 * in this order:
 *
 * 1. {@see self::sameMonth()}: the same month in the other menus the page itself
 *    draws on (Input K3, Time Frame, Jadwal Shift & absensi, sertifikat);
 * 2. {@see self::lastSaved()}: the last month saved on the page, as the page opens with it;
 * 3. {@see self::list()}: the list the page opens with (data master, else its
 *    built-in rows) without the results the page fills in beforehand. Nobody
 *    checked those, and this report is signed. APAR, APD and alat tanggap
 *    darurat print from the master only: their built-in rows are the alat of one unit.
 *
 * Nothing is stored here; the drafts are models that were never saved.
 */
class K3PengusahaanSheetSource
{
    /**
     * The sheets that print their last saved month. Not the kecelakaan ones: an
     * accident (or NIHIL) of an earlier month must not be read as this month's.
     *
     * @var array<string, class-string<Model>>
     */
    private const MONTHLY = [
        'time-frame' => K3PengusahaanTimeFrame::class,
        'jam-kerja' => K3PengusahaanJamKerja::class,
        'jam-kerja-bulanan' => K3PengusahaanJamKerjaBulanan::class,
        'apar-apab' => K3PengusahaanAparApab::class,
        'apat' => K3PengusahaanApat::class,
        'hydrant' => K3PengusahaanHydrant::class,
        'fire-alarm' => K3PengusahaanFireAlarm::class,
        'alat-tanggap-darurat' => K3PengusahaanAlatTanggapDarurat::class,
        'emergency-facility' => K3PengusahaanEmergencyFacility::class,
        'pemeriksaan-p3k' => K3PengusahaanPemeriksaanP3k::class,
        'inventaris-apd' => K3PengusahaanInventarisApd::class,
        'inspeksi-rambu' => K3PengusahaanInspeksiRambu::class,
        'inspeksi-tempat-kerja' => K3PengusahaanInspeksiTempatKerja::class,
        'patrol-security' => K3PengusahaanPatrolSecurity::class,
        'apel-keamanan' => K3PengusahaanApelKeamanan::class,
        'laporan-cctv' => K3PengusahaanLaporanCctv::class,
        'buku-tamu' => K3PengusahaanBukuTamu::class,
        'metode-pengujian' => K3PengusahaanMetodePengujian::class,
    ];

    /**
     * The document box a page opens with before its first save.
     *
     * @var array<class-string<Model>, array<string, string>>
     */
    private const DOCUMENTS = [
        K3PengusahaanJamKerja::class => ['no_dokumen' => 'FMZ-08.4.4.10', 'tgl_berlaku' => '15 Okt 2014', 'revisi' => '0.0', 'halaman' => '1 dari 1'],
        K3PengusahaanJamKerjaBulanan::class => ['no_dokumen' => 'FMZ-08.4.4.11', 'tgl_berlaku' => '15 Okt 2014', 'revisi' => '0.0', 'halaman' => '1 dari 1'],
        K3PengusahaanAparApab::class => ['revisi' => '01', 'tanggal_dokumen' => '23 SEPTEMBER 2019'],
        K3PengusahaanApat::class => ['revisi' => '01', 'tanggal_dokumen' => '23 September 2019'],
        K3PengusahaanHydrant::class => ['revisi' => '00', 'tanggal_dokumen' => '23 SEPTEMBER 2019'],
        K3PengusahaanFireAlarm::class => ['revisi' => '00', 'tanggal_dokumen' => '23 SEPTEMBER 2019'],
        K3PengusahaanAlatTanggapDarurat::class => ['revisi' => '01', 'tanggal_dokumen' => '23 September 2019'],
        K3PengusahaanPemeriksaanP3k::class => ['revisi' => '01', 'tanggal_dokumen' => '23 September 2019'],
        K3PengusahaanInventarisApd::class => ['revisi' => '01', 'tanggal_dokumen' => '23 September 2019'],
        K3PengusahaanInspeksiRambu::class => ['revisi' => '01', 'tanggal_dokumen' => '23 September 2019'],
        K3PengusahaanInspeksiTempatKerja::class => ['revisi' => '01', 'tanggal_dokumen' => '23 September 2019'],
        K3PengusahaanApelKeamanan::class => ['revisi' => '00', 'tanggal_dokumen' => '23 SEPTEMBER 2019'],
        K3PengusahaanLaporanCctv::class => ['revisi' => '00', 'tanggal_dokumen' => '23 SEPTEMBER 2019'],
        K3PengusahaanBukuTamu::class => ['no_dokumen' => 'SMT-FM-AK3-06.04', 'revisi' => '01', 'tanggal_dokumen' => '23 SEPTEMBER 2019'],
    ];

    /** What the pages fill in beforehand although nobody checked it: left empty in {@see self::list()}. */
    private const UNCHECKED = [
        'tgl_periksa', 'tanggal_periksa', 'tanggal_inspeksi', 'tanggal', 'tgl_diisi_kembali',
        'kondisi_tabung', 'kondisi_nozzle_selang', 'indikator_tekanan', 'kondisi_pin_segel',
        'kondisi', 'jumlah', 'hose', 'nozzle', 'box_hydrant', 'kondisi_tekanan_air', 'panel_indikator',
        'siap_pakai', 'kadaluarsa', 'kosong', 'kondisi_lokasi', 'tingkat_pelanggaran', 'kondisi_pantau',
    ];

    /** Categories of the master APD that the form lists under II (pelengkap). */
    private const APD_PELENGKAP = ['Tangga', 'Lampu Penerangan', 'Sirkulator Udara/Kipas', 'TOA', 'Tongkat Rambu-Rambu', 'Rompi Nyala', 'Lampu Sorot'];

    public function __construct(
        private readonly PengusahaanProjectSync $projects,
        private readonly JamKerjaKaryawan $jamKerja,
    ) {}

    /**
     * The month's sheet from the other menus, not saved.
     *
     * @return Model|Collection<int, Model>|null
     */
    public function sameMonth(string $key, Unit $unit, int $month, int $year, ?string $periode = null): Model|Collection|null
    {
        return match ($key) {
            'time-frame' => $this->timeFrame($unit, $month, $year),
            'jam-kerja' => $this->jamKerja->draft($unit, $month, $year)?->forceFill($this->document(K3PengusahaanJamKerja::class, $unit, $month, $year)),
            'jam-kerja-bulanan' => $this->jamKerjaBulanan($unit, $month, $year),
            'certificate' => $this->filledOrNull(EquipmentCertificate::query()->with('category')->where('unit_id', $unit->id)->orderBy('jenis')->orderBy('id')->get()),
            default => $this->projects->draft($key, $unit, $year, $month, $periode),
        };
    }

    /** What the sheet says about its {@see self::sameMonth()} rows: only the jam kerja, which are computed. */
    public function sameMonthNote(string $key, Unit $unit, int $month, int $year): ?string
    {
        if ($key !== 'jam-kerja' && $key !== 'jam-kerja-bulanan') {
            return null;
        }

        $detailSaved = K3PengusahaanJamKerja::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->exists();

        return 'Belum disimpan di menu input. '.($detailSaved
            ? 'Dihitung dari Laporan Hari Kerja dan Jam Kerja Karyawan bulan ini.'
            : 'Dihitung dari Jadwal Shift, absensi, dan Master Pegawai; lembur tidak tercatat di aplikasi.');
    }

    /**
     * The last month before this one saved on the page: [month, year].
     *
     * @return array{0: int, 1: int}|null
     */
    public function lastSaved(string $key, Unit $unit, int $month, int $year, ?string $periode = null): ?array
    {
        $model = self::MONTHLY[$key] ?? null;
        $last = $model === null ? null : $model::query()
            ->where('unit_id', $unit->id)
            ->where(fn ($query) => $query->where('year', '<', $year)->orWhere(fn ($same) => $same->where('year', $year)->where('month', '<', $month)))
            ->when($key === 'emergency-facility' && $periode !== null, fn ($query) => $query->where('periode', $periode))
            ->when(method_exists($model, 'items'), fn ($query) => $query->has('items'))
            ->orderByDesc('year')->orderByDesc('month')
            ->first(['year', 'month']);

        return $last === null ? null : [(int) $last->getAttribute('month'), (int) $last->getAttribute('year')];
    }

    /**
     * The list the page opens with, without results.
     *
     * @return Model|Collection<int, Model>|null
     */
    public function list(string $key, Unit $unit, int $month, int $year): Model|Collection|null
    {
        return match ($key) {
            'time-frame' => $this->activities($unit),
            'metode-pengujian' => $this->certificates($unit)?->map(fn (Model $certificate, int $index): Model => new K3PengusahaanMetodePengujian([
                'no_urut' => (string) ($index + 1),
                'nama_peralatan' => $certificate->category?->name ?? 'Peralatan K3',
                'no_pengesahan' => $certificate->uji_terakhir_nomor ?: ($certificate->ijin_awal_nomor ?: '-'),
                'nama_kategori_alat' => $certificate->jenis,
                'sertifikasi_terakhir' => $certificate->uji_terakhir_tanggal?->format('Y-m-d') ?? '-',
                'sertifikasi_ulang' => $certificate->uji_ulang_tanggal?->format('Y-m-d') ?? '-',
                'keterangan' => $certificate->keterangan,
            ])),
            'evaluasi-pengujian' => $this->certificates($unit)?->map(fn (Model $certificate, int $index): Model => new K3PengusahaanEvaluasiPengujian([
                'no_urut' => (string) ($index + 1),
                'nama_kategori_alat' => $certificate->category?->name ?? 'Peralatan K3',
                'jenis' => $certificate->jenis,
                'kapasitas' => $certificate->kapasitas ?? '-',
                'keterangan' => $certificate->keterangan,
            ])),
            'apar-apab' => $this->masterSheet(K3PengusahaanAparApab::class, $this->extinguishers($unit)),
            'apat' => $this->sheet(K3PengusahaanApat::class, K3PengusahaanApat::buildDefaultRows()),
            'hydrant' => $this->sheet(K3PengusahaanHydrant::class, K3PengusahaanHydrant::buildDefaultRows()),
            'fire-alarm' => $this->sheet(K3PengusahaanFireAlarm::class, K3PengusahaanFireAlarm::buildDefaultRows()),
            'alat-tanggap-darurat' => $this->masterSheet(K3PengusahaanAlatTanggapDarurat::class, $this->emergencyEquipments($unit)),
            'pemeriksaan-p3k' => $this->p3k($unit),
            'inventaris-apd' => $this->masterSheet(K3PengusahaanInventarisApd::class, $this->apdItems($unit)),
            'inspeksi-rambu' => $this->sheet(K3PengusahaanInspeksiRambu::class, K3PengusahaanInspeksiRambu::DEFAULT_ITEMS),
            'inspeksi-tempat-kerja' => $this->sheet(K3PengusahaanInspeksiTempatKerja::class, $this->checklist($unit) ?: K3PengusahaanInspeksiTempatKerja::buildDefaultRows()),
            'patrol-security' => $this->sheet(K3PengusahaanPatrolSecurity::class, K3PengusahaanPatrolSecurity::defaultCheckpoints($unit, $year, $month)),
            'apel-keamanan' => $this->sheet(K3PengusahaanApelKeamanan::class, array_map(
                fn (array $row): array => ['jumlah_personil' => null, 'kelengkapan_atribut' => null] + $row,
                K3PengusahaanApelKeamanan::buildDefaultRows($year, $month, $unit),
            ), keep: ['tanggal']),
            'laporan-cctv' => $this->sheet(K3PengusahaanLaporanCctv::class, K3PengusahaanLaporanCctv::buildDefaultRows($year, $month)),
            'buku-tamu' => $this->sheet(K3PengusahaanBukuTamu::class, array_map(
                fn (array $row): array => ['jumlah_kehadiran_tamu' => null, 'tamu_pln' => null, 'instansi' => null, 'kontraktor' => null, 'lainnya' => null] + $row,
                K3PengusahaanBukuTamu::buildDefaultRows($year, $month),
            ), keep: ['tanggal']),
            default => null,
        };
    }

    /**
     * Time Frame Input K3 (k3/input/time-frame) of the month, one row per activity.
     *
     * @return Collection<int, Model>|null
     */
    private function timeFrame(Unit $unit, int $month, int $year): ?Collection
    {
        // Day => mark, as K3Dashboard reads it; the units of a UL share their activity codes.
        $days = fn (Collection $plans, string $field): array => $plans
            ->flatMap(fn (K3ActivityPlan $plan): array => array_keys(array_filter((array) $plan->getAttribute($field), fn (mixed $mark): bool => trim((string) $mark) !== '')))
            ->map(fn (int|string $day): int => (int) $day)->unique()->sort()->values()->all();

        return $this->filledOrNull(K3ActivityPlan::query()->with(['activityType', 'employee'])
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->get()
            ->filter(fn (K3ActivityPlan $plan): bool => $plan->activityType !== null)
            ->sortBy([fn (K3ActivityPlan $a, K3ActivityPlan $b): int => [$a->activityType->sort_order, $a->activityType->code] <=> [$b->activityType->sort_order, $b->activityType->code]])
            ->groupBy(fn (K3ActivityPlan $plan): string => (string) $plan->activityType->code)
            ->values()
            ->map(fn (Collection $plans, int $index): Model => new K3PengusahaanTimeFrame([
                'no_urut' => $index + 1,
                'uraian_pelaporan' => $plans->first()->activityType->name,
                'pic' => $plans->first()->pic ?: ($plans->first()->employee?->name ?? $plans->first()->activityType->default_pic),
                'rencana' => $days($plans, 'plan_days'),
                'realisasi' => $days($plans, 'real_days'),
                'keterangan' => $plans->map(fn (K3ActivityPlan $plan): string => trim((string) $plan->getAttribute('keterangan')))->first(fn (string $text): bool => $text !== ''),
            ])));
    }

    /**
     * The monthly recap computed from the month's Hari & Jam Kerja Karyawan (saved,
     * else {@see JamKerjaKaryawan}) and the kumulatif of the month before, as the page does.
     */
    private function jamKerjaBulanan(Unit $unit, int $month, int $year): ?K3PengusahaanJamKerjaBulanan
    {
        $detail = UlReportScope::first(K3PengusahaanJamKerja::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month))
            ?? $this->jamKerja->draft($unit, $month, $year);
        if ($detail === null) {
            return null;
        }

        $before = Carbon::create($year, $month, 1)->subMonth();
        $previous = UlReportScope::first(K3PengusahaanJamKerjaBulanan::query()->where('unit_id', $unit->id)->where('year', $before->year)->where('month', $before->month));
        $data = [
            'jam_kerja_komulatif_bulan_lalu' => $previous?->jam_kerja_komulatif_bulan_ini,
            'karyawan_tetap' => $detail->karyawan_tetap,
            'karyawan_tetap_shift' => $detail->karyawan_tetap_shift,
            'karyawan_tidak_tetap' => $detail->karyawan_tidak_tetap,
            'karyawan_tidak_tetap_shift' => $detail->karyawan_tidak_tetap_shift,
            'hari_kerja' => $detail->hari_tetap ?: $detail->hari_tidak_tetap,
            'jam_kerja_standart_karyawan' => $detail->total_jam_kerja_orang,
            'jam_kerja_lembur_karyawan' => $detail->total_lembur,
            'jam_absensi_karyawan' => $detail->total_absensi_jam,
        ];
        $computed = K3PengusahaanJamKerjaBulanan::computeRows($data);
        // Without the month before, the running total is unknown: left empty rather than started from zero.
        if ($previous === null) {
            $computed['jam_kerja_komulatif_bulan_ini'] = null;
        }

        return new K3PengusahaanJamKerjaBulanan([...$this->document(K3PengusahaanJamKerjaBulanan::class, $unit, $month, $year), ...$data, ...$computed]);
    }

    /** @return Collection<int, Model>|null */
    private function activities(Unit $unit): ?Collection
    {
        $rows = K3ActivityType::query()->where('unit_id', $unit->id)->where('is_active', true)->orderBy('sort_order')->orderBy('code')->get()
            ->unique('code')
            ->map(fn (K3ActivityType $type): array => ['uraian_pelaporan' => $type->name, 'pic' => $type->default_pic ?? 'K3 & Keamanan'])
            ->values()->all() ?: PengusahaanTimeFrameController::DEFAULT_ITEMS;

        return collect($rows)->map(fn (array $row, int $index): Model => new K3PengusahaanTimeFrame([
            'no_urut' => $index + 1, 'uraian_pelaporan' => $row['uraian_pelaporan'], 'pic' => $row['pic'], 'rencana' => [], 'realisasi' => [],
        ]));
    }

    /**
     * The equipment of the Daftar Sertifikasi: the menu's own list, else the Input K3 one.
     *
     * @return Collection<int, Model>|null
     */
    private function certificates(Unit $unit): ?Collection
    {
        $own = K3PengusahaanCertificate::query()->with('category')->where('unit_id', $unit->id)->orderBy('id')->get();

        return $this->filledOrNull($own->isNotEmpty() ? $own : EquipmentCertificate::query()->with('category')->where('unit_id', $unit->id)->orderBy('id')->get());
    }

    /** @return list<array<string, mixed>> */
    private function extinguishers(Unit $unit): array
    {
        return FireExtinguisher::query()->where('unit_id', $unit->id)->where('is_active', true)->orderBy('sort_order')->orderBy('location')->get()
            ->map(fn (FireExtinguisher $tube): array => [
                'no_rfid' => $tube->rfid, 'lokasi' => $tube->location ?? $unit->name, 'merk_apar' => $tube->merk, 'jenis_apar' => $tube->jenis, 'berat_kg' => $tube->berat_kg,
            ])->all();
    }

    /** @return list<array<string, mixed>> */
    private function emergencyEquipments(Unit $unit): array
    {
        return EmergencyEquipment::query()->where('unit_id', $unit->id)->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (EmergencyEquipment $equipment): array => ['jenis' => $equipment->name, 'keterangan' => $equipment->location])->all();
    }

    private function p3k(Unit $unit): Model
    {
        $locations = P3kBox::query()->where('unit_id', $unit->id)->where('is_active', true)->orderBy('sort_order')->orderBy('code')->get()
            ->map(fn (P3kBox $box): string => $box->location ?: $box->code)->unique()->values()->all();
        $items = InspectionChecklist::query()->where('unit_id', $unit->id)->where('form_code', 'isi-p3k')->where('is_active', true)->orderBy('sort_order')->get()
            ->unique('item_text')->values()
            ->map(fn (InspectionChecklist $item): array => ['nama_isi' => $item->item_text, 'satuan' => 'buah'])->all();

        return $this->sheet(K3PengusahaanPemeriksaanP3k::class, $items ?: K3PengusahaanPemeriksaanP3k::buildDefaultRows())->fill(['locations' => $locations ?: null]);
    }

    /** @return list<array<string, mixed>> */
    private function apdItems(Unit $unit): array
    {
        $groups = ['I' => [], 'II' => []];

        return ApdItem::query()->with('category')->where('unit_id', $unit->id)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->map(function (ApdItem $item) use (&$groups): array {
                $category = $item->category?->name ?? 'Perlengkapan K3';
                $part = in_array($category, self::APD_PELENGKAP, true) ? 'II' : 'I';
                $groups[$part][$category] ??= count($groups[$part]) + 1;

                return ['kategori' => $part, 'no_grup' => $groups[$part][$category], 'nama_grup' => $category, 'nama_alat' => $item->name, 'lokasi' => $item->location];
            })->all();
    }

    /** @return list<array<string, mixed>> */
    private function checklist(Unit $unit): array
    {
        return InspectionChecklist::query()->where('unit_id', $unit->id)->where('form_code', 'tempat-kerja')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->map(function (InspectionChecklist $item): array {
                [$category, $text] = str_contains((string) $item->item_text, ' — ') ? explode(' — ', (string) $item->item_text, 2) : ['UMUM', (string) $item->item_text];

                return ['category' => trim($category), 'item' => trim($text)];
            })->all();
    }

    /**
     * @param  class-string<Model>  $model
     * @param  list<array<string, mixed>>  $rows
     */
    private function masterSheet(string $model, array $rows): ?Model
    {
        return $rows === [] ? null : $this->sheet($model, $rows);
    }

    /**
     * A sheet that was never saved, its unchecked columns empty.
     *
     * @param  class-string<Model>  $model
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $keep  columns that are not a result on this sheet
     */
    private function sheet(string $model, array $rows, array $keep = []): Model
    {
        $sheet = new $model(self::DOCUMENTS[$model] ?? []);
        $empty = array_fill_keys([...array_diff(self::UNCHECKED, $keep), 'id', 'status'], true);

        return $sheet->setRelation('items', $sheet->items()->getRelated()->newCollection(array_map(
            fn (array $row, int $index): Model => $sheet->items()->getRelated()->newInstance(array_diff_key($row, $empty) + ['sort_order' => $index]),
            $rows,
            array_keys($rows),
        )));
    }

    /**
     * The document box of the last saved month, else the one the page opens with.
     *
     * @param  class-string<Model>  $model
     * @return array<string, string>
     */
    private function document(string $model, Unit $unit, int $month, int $year): array
    {
        $previous = $model::query()->where('unit_id', $unit->id)
            ->where(fn ($query) => $query->where('year', '<', $year)->orWhere(fn ($same) => $same->where('year', $year)->where('month', '<', $month)))
            ->orderByDesc('year')->orderByDesc('month')
            ->first();

        return [...self::DOCUMENTS[$model], ...array_filter($previous?->only(array_keys(self::DOCUMENTS[$model])) ?? [], filled(...))];
    }

    /**
     * @template TRows of Collection
     *
     * @param  TRows  $rows
     * @return TRows|null
     */
    private function filledOrNull(Collection $rows): ?Collection
    {
        return $rows->isEmpty() ? null : $rows;
    }
}
