<?php

namespace App\Services\K3;

use App\Http\Controllers\PublicMediaController;
use App\Models\EquipmentCertificate;
use App\Models\Holiday;
use App\Models\K3PengusahaanAlatTanggapDarurat;
use App\Models\K3PengusahaanAparApab;
use App\Models\K3PengusahaanApat;
use App\Models\K3PengusahaanApelKeamanan;
use App\Models\K3PengusahaanBukuTamu;
use App\Models\K3PengusahaanCertificate;
use App\Models\K3PengusahaanEmergencyFacility;
use App\Models\K3PengusahaanEvaluasiPengujian;
use App\Models\K3PengusahaanEvaluasiPengujianMeta;
use App\Models\K3PengusahaanFireAlarm;
use App\Models\K3PengusahaanHydrant;
use App\Models\K3PengusahaanInspeksiRambu;
use App\Models\K3PengusahaanInspeksiTempatKerja;
use App\Models\K3PengusahaanInventarisApd;
use App\Models\K3PengusahaanJamKerja;
use App\Models\K3PengusahaanJamKerjaBulanan;
use App\Models\K3PengusahaanKecelakaanInstalasi;
use App\Models\K3PengusahaanKecelakaanMasyarakat;
use App\Models\K3PengusahaanLaporanCctv;
use App\Models\K3PengusahaanMetodePengujian;
use App\Models\K3PengusahaanMetodePengujianMeta;
use App\Models\K3PengusahaanPatrolSecurity;
use App\Models\K3PengusahaanPemeriksaanP3k;
use App\Models\K3PengusahaanTimeFrame;
use App\Models\Unit;
use App\Services\Reports\UlReportScope;
use App\Support\Indonesian;
use App\Support\PdfText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The content of the Laporan K3 & KAM: every Akses 2 — K3 input and formulir of
 * a unit and month (pages/pengusahaan/k3), in the order of the menu, each as a
 * generic table section that the report body (Blade), the PDF of its own menu
 * and the spreadsheet grid render. Titles, columns, row order and the document
 * box follow the input page. A month the page has not saved prints what the
 * page draws on instead ({@see K3PengusahaanSheetSource}) and says so.
 *
 * Section shape: key, no, title, number (document no.), orientation, period
 * (line under the title, null = the month), document (label => value lines of
 * the kop: No. Dokumen, Revisi, Tanggal …), aside (lines of a kop without
 * document box), meta (label => value lines above the table), head & rows (rows
 * of cells {t: text, c: colspan, r: rowspan, a: l|c|r, b: bold, s: section row,
 * i: italic, red: day off, fill: rencana|realisasi|progres mark, bad: warning
 * text}), filled (whether the sheet has something to print), status (its line in
 * the Daftar Isi), source (where rows come from that the page has not saved,
 * null = the page itself), note (Catatan) and photos (URLs).
 */
class K3PengusahaanReport
{
    /** Every sheet, by the key of its page (k3/pengusahaan/{key}). */
    public const SHEETS = [
        'time-frame',
        'kecelakaan-instalasi',
        'kecelakaan-masyarakat',
        'jam-kerja',
        'jam-kerja-bulanan',
        'apar-apab',
        'apat',
        'hydrant',
        'fire-alarm',
        'alat-tanggap-darurat',
        'emergency-facility',
        'pemeriksaan-p3k',
        'inventaris-apd',
        'inspeksi-rambu',
        'inspeksi-tempat-kerja',
        'patrol-security',
        'apel-keamanan',
        'laporan-cctv',
        'buku-tamu',
        'certificate',
        'metode-pengujian',
        'evaluasi-pengujian',
    ];

    /** The sheets of the Formulir menu; the others are the Input menu (lib/pengusahaan-menus.ts). */
    public const FORMULIR = ['inspeksi-tempat-kerja', 'metode-pengujian', 'evaluasi-pengujian'];

    private int $days = 31;

    /** @var list<int> */
    private array $sundays = [];

    /**
     * The sheet being built when it was not saved on its page: the header with
     * its items, or the rows themselves.
     *
     * @var Model|Collection<int, Model>|null
     */
    private Model|Collection|null $draft = null;

    public function __construct(private readonly K3PengusahaanSheetSource $source) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function sections(Unit $unit, int $month, int $year): array
    {
        $sections = [];
        foreach (self::SHEETS as $index => $key) {
            $sections[] = ['no' => $index + 1] + $this->sheet($key, $unit, $month, $year);
        }

        return $sections;
    }

    /**
     * One sheet by its key — the page of the same name (k3/pengusahaan/{key}).
     *
     * @return array<string, mixed>
     */
    public function sheet(string $key, Unit $unit, int $month, int $year, ?string $periode = null): array
    {
        $sheet = $this->build($key, $unit, $month, $year, $periode);
        if ($sheet['filled']) {
            return $sheet;
        }

        $draft = $this->source->sameMonth($key, $unit, $month, $year, $periode);
        if ($draft !== null) {
            return [...$this->build($key, $unit, $month, $year, $periode, $draft), 'source' => $this->source->sameMonthNote($key, $unit, $month, $year)];
        }

        $unsaved = 'Lembar '.($key === 'evaluasi-pengujian' ? "tahun {$year}" : $this->monthName($month, $year)).' belum disimpan di menu input.';
        $last = $this->source->lastSaved($key, $unit, $month, $year, $periode);
        if ($last !== null) {
            $sheet = $this->build($key, $unit, $last[0], $last[1], $periode);
            $label = $this->monthName($last[0], $last[1]);

            return [...$sheet, 'period' => $sheet['period'] ?? $this->monthLabel($last[0], $last[1]), 'status' => "Data {$label}", 'source' => "{$unsaved} Yang tercetak adalah data terakhir, {$label}."];
        }

        $list = $this->source->list($key, $unit, $month, $year);

        return $list === null
            ? $sheet
            : [...$this->build($key, $unit, $month, $year, $periode, $list), 'status' => 'Belum diperiksa', 'source' => "{$unsaved} Yang tercetak baru daftarnya, hasilnya masih kosong."];
    }

    /**
     * The sheet of exactly this month: as saved on its page, or from `$draft`.
     *
     * @param  Model|Collection<int, Model>|null  $draft
     * @return array<string, mixed>
     */
    private function build(string $key, Unit $unit, int $month, int $year, ?string $periode, Model|Collection|null $draft = null): array
    {
        $this->draft = $draft;
        $this->days = (int) Carbon::create($year, $month, 1)->daysInMonth;
        $this->sundays = array_values(array_filter(range(1, $this->days), fn (int $d): bool => Carbon::create($year, $month, $d)->isSunday()));

        return match ($key) {
            'time-frame' => $this->timeFrame($unit, $month, $year),
            'kecelakaan-instalasi' => $this->kecelakaan($key, 'Laporan Bulanan Kecelakaan Instalasi', K3PengusahaanKecelakaanInstalasi::class, $unit, $month, $year),
            'kecelakaan-masyarakat' => $this->kecelakaan($key, 'Laporan Bulanan Kecelakaan Masyarakat Umum', K3PengusahaanKecelakaanMasyarakat::class, $unit, $month, $year),
            'jam-kerja' => $this->jamKerja($unit, $month, $year),
            'jam-kerja-bulanan' => $this->jamKerjaBulanan($unit, $month, $year),
            'apar-apab' => $this->aparApab($unit, $month, $year),
            'apat' => $this->apat($unit, $month, $year),
            'hydrant' => $this->hydrant($unit, $month, $year),
            'fire-alarm' => $this->fireAlarm($unit, $month, $year),
            'alat-tanggap-darurat' => $this->alatTanggapDarurat($unit, $month, $year),
            'emergency-facility' => $this->emergencyFacility($unit, $month, $year, $periode),
            'pemeriksaan-p3k' => $this->pemeriksaanP3k($unit, $month, $year),
            'inventaris-apd' => $this->inventarisApd($unit, $month, $year),
            'inspeksi-rambu' => $this->inspeksiRambu($unit, $month, $year),
            'inspeksi-tempat-kerja' => $this->inspeksiTempatKerja($unit, $month, $year),
            'patrol-security' => $this->patrolSecurity($unit, $month, $year),
            'apel-keamanan' => $this->apelKeamanan($unit, $month, $year),
            'laporan-cctv' => $this->laporanCctv($unit, $month, $year),
            'buku-tamu' => $this->bukuTamu($unit, $month, $year),
            'certificate' => $this->certificates($unit, $month, $year),
            'metode-pengujian' => $this->metodePengujian($unit, $month, $year),
            'evaluasi-pengujian' => $this->evaluasiPengujian($unit, $year),
        };
    }

    /** @return array<string, mixed> */
    private function timeFrame(Unit $unit, int $month, int $year): array
    {
        $items = $this->draftRows() ?? K3PengusahaanTimeFrame::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('unit_id')->orderBy('sort_order')->orderBy('id')->get();
        $numbers = $this->numbers($items);
        // Red days as on the page: Sundays and the national holidays.
        $red = [...$this->sundays, ...Holiday::query()->whereYear('date', $year)->whereMonth('date', $month)->pluck('date')
            ->map(fn (mixed $date): int => Carbon::parse($date)->day)->all()];

        $rows = [];
        foreach ($items as $i => $item) {
            foreach (['rencana' => 'RENC', 'realisasi' => 'REAL'] as $field => $label) {
                $marked = array_map('intval', (array) ($item->{$field} ?? []));
                $row = $field === 'rencana'
                    ? [$this->cell((string) $numbers[$i], 'c', r: 2), $this->cell((string) $item->uraian_pelaporan, r: 2), $this->cell((string) $item->pic, 'c', r: 2)]
                    : [];
                $row[] = $this->cell($label, 'c', true);
                foreach (range(1, $this->days) as $d) {
                    $row[] = ['t' => in_array($d, $marked, true) ? '✓' : '', 'a' => 'c', 'fill' => in_array($d, $marked, true) ? $field : null, 'red' => in_array($d, $red, true)];
                }
                if ($field === 'rencana') {
                    $row[] = $this->cell((string) ($item->keterangan ?? ''), r: 2);
                }
                $rows[] = $row;
            }
        }

        return $this->section('time-frame', 'Time Frame Kinerja K3 dan Keamanan', 'landscape', [
            [$this->h('No', r: 2, w: '3%'), $this->h('Uraian Pelaporan', r: 2, w: '17%'), $this->h('PIC', r: 2, w: '8%'), $this->h('Status', r: 2, w: '4%'), $this->h('Tanggal', c: $this->days), $this->h('Keterangan', r: 2, w: '9%')],
            $this->dayHeader($red, 59),
        ], $rows, $items->isNotEmpty());
    }

    /**
     * @param  class-string<Model>  $model
     * @return array<string, mixed>
     */
    private function kecelakaan(string $key, string $title, string $model, Unit $unit, int $month, int $year): array
    {
        $record = $this->record($model, $unit, $month, $year);
        $items = collect($record?->getAttribute('items') ?? []);
        $numbers = $this->numbers($items);

        // Merged units: NIHIL only when no unit of the UL recorded an accident.
        $rows = $items->isEmpty() && $record?->getAttribute('is_nihil')
            ? [[...array_fill(0, 4, $this->cell('-', 'c')), ...array_fill(0, 4, $this->cell('NIHIL', 'c', true)), $this->cell('')]]
            : $items->values()->map(fn ($item, int $i): array => [
                $this->cell((string) $numbers[$i], 'c'),
                $this->cell($this->date($item->tanggal_kejadian), 'c'),
                $this->cell((string) $item->fungsi),
                $this->cell((string) $item->lokasi_kejadian),
                $this->cell((string) $item->luka_ringan, 'c'),
                $this->cell((string) $item->luka_berat, 'c'),
                $this->cell((string) $item->meninggal, 'c'),
                $this->cell($item->kerugian_material ? 'Rp '.number_format((float) $item->kerugian_material, 0, ',', '.') : '-', 'r'),
                $this->cell((string) $item->keterangan),
            ])->all();

        return $this->section($key, $title, 'landscape', [
            [$this->h('No', r: 2, w: '4%'), $this->h('Tanggal Kejadian', r: 2, w: '11%'), $this->h('Fungsi', r: 2, w: '15%'), $this->h('Lokasi Kejadian', r: 2, w: '18%'), $this->h('Akibat yang Ditimbulkan', c: 4), $this->h('Keterangan', r: 2, w: '16%')],
            [$this->h('Luka Ringan', w: '8%'), $this->h('Luka Berat', w: '8%'), $this->h('Meninggal', w: '8%'), $this->h('Kerugian Material', w: '12%')],
        ], $rows, $record !== null, note: $record?->getAttribute('catatan'), aside: [
            (string) $record?->getAttribute('lampiran_teks'),
            (string) $record?->getAttribute('nomor_keputusan'),
        ]);
    }

    /** @return array<string, mixed> */
    private function jamKerja(Unit $unit, int $month, int $year): array
    {
        $query = K3PengusahaanJamKerja::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month);
        $record = $this->draftRecord() ?? UlReportScope::first(clone $query);
        /** @var Collection<int, K3PengusahaanJamKerja> $records  one per unit of the UL until the page is saved again */
        $records = match (true) {
            $record === null => collect(),
            $this->draft !== null => collect([$record]),
            default => $query->get(),
        };
        $groups = ['tetap' => 'Tetap', 'tetap_shift' => 'Tetap (Shift)', 'tidak_tetap' => 'Tidak Tetap', 'tidak_tetap_shift' => 'Tidak Tetap (Shift)'];

        $value = fn (string $field): string => $this->num($record?->getAttribute($field));
        $total = fn (string $field): float => (float) $records->sum($field);
        $sum = fn (string $prefix): float => array_sum(array_map(fn (string $group): float => $total("{$prefix}_{$group}"), array_keys($groups)));
        $hours = array_map(fn (string $group): float => (float) $records->sum(
            fn (K3PengusahaanJamKerja $row): float => (float) $row->getAttribute("karyawan_{$group}") * (float) $row->getAttribute("hari_{$group}") * (float) $row->getAttribute("jam_{$group}")
        ), array_keys($groups));
        $absence = $total('cuti_jam') + $total('ijin_jam') + $total('sakit_jam');

        /** One line per kelompok karyawan: its label, four values, the sum and the unit. */
        $line = fn (string $label, array $values, string $sum, string $unitText, bool $bold = false): array => [
            $this->cell($label, bold: $bold),
            ...array_map(fn (string $text): array => $this->cell($text, 'c', $bold), array_values($values)),
            $this->cell($sum, 'c', true),
            $this->cell($unitText, 'c'),
        ];
        $values = fn (string $prefix): array => array_map(fn (string $group): string => $value("{$prefix}_{$group}"), array_keys($groups));

        $rows = $record === null ? [] : [
            $this->sectionRow('A. Karyawan', 7),
            $line('Jumlah karyawan', $values('karyawan'), $this->num($sum('karyawan')), 'Orang'),
            $this->sectionRow('B. Hari Kerja dan Jam Kerja / Orang / Bulan', 7),
            $line('Hari kerja', $values('hari'), '', 'Hari'),
            $line('Jam kerja', $values('jam'), '', 'Jam'),
            $this->sectionRow('C. Jumlah Jam Kerja Orang', 7),
            $line('Karyawan × hari kerja × jam kerja', array_map($this->num(...), $hours), $this->num(array_sum($hours)), 'Jam'),
            $this->sectionRow('D. Lembur', 7),
            $line('Jumlah lembur', $values('lembur'), $this->num($sum('lembur')), 'Jam'),
            $this->sectionRow('E. Jumlah Absensi Karyawan', 7),
            ...array_map(fn (string $prefix, string $label): array => [
                $this->cell($label),
                ['t' => $value("{$prefix}_orang").' orang', 'c' => 2, 'a' => 'c'],
                ['t' => $value("{$prefix}_hari").' hari', 'c' => 2, 'a' => 'c'],
                $this->cell($value("{$prefix}_jam"), 'c', true),
                $this->cell('Jam', 'c'),
            ], ['cuti', 'ijin', 'sakit'], ['Cuti', 'Ijin', 'Sakit']),
            [['t' => 'Jumlah absensi', 'c' => 5, 'b' => true], $this->cell($this->num($absence), 'c', true), $this->cell('Jam', 'c')],
            $this->sectionRow('F. Jumlah Jam Kerja Seluruh Karyawan', 7),
            [['t' => 'Jumlah jam kerja orang + lembur – absensi (C + D – E)', 'c' => 5, 'b' => true], $this->cell($this->num(array_sum($hours) + $sum('lembur') - $absence), 'c', true), $this->cell('Jam', 'c', true)],
        ];

        return $this->section('jam-kerja', 'Laporan Hari Kerja dan Jam Kerja Karyawan', 'portrait', [
            [$this->h('Uraian', r: 2, w: '30%'), $this->h('Karyawan', c: 4), $this->h('Jumlah', r: 2, w: '12%'), $this->h('Satuan', r: 2, w: '10%')],
            array_map(fn (string $label): array => $this->h($label, w: '12%'), array_values($groups)),
        ], $rows, $record !== null, $this->documentBox($record, 'FMZ-08.4.4.10', date: 'tgl_berlaku', dateLabel: 'Tgl. Berlaku', pages: true), $record?->getAttribute('catatan'));
    }

    /** @return array<string, mixed> */
    private function jamKerjaBulanan(Unit $unit, int $month, int $year): array
    {
        $record = $this->draftRecord() ?? UlReportScope::first(K3PengusahaanJamKerjaBulanan::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month));
        $lines = [
            ['Jam Kerja Komulatif Bulan Lalu', 'jam_kerja_komulatif_bulan_lalu', 'Jam Kerja Karyawan'],
            ['Karyawan Tetap', 'karyawan_tetap', 'Karyawan'],
            ['Karyawan Tetap (Shift)', 'karyawan_tetap_shift', 'Karyawan'],
            ['Karyawan Tidak Tetap', 'karyawan_tidak_tetap', 'Karyawan'],
            ['Karyawan Tidak Tetap (Shift)', 'karyawan_tidak_tetap_shift', 'Karyawan'],
            ['Jumlah Karyawan', 'jumlah_karyawan', 'Karyawan'],
            ['Hari Kerja', 'hari_kerja', 'Hari'],
            ['Jam Kerja Standart', 'jam_kerja_standart', 'Jam Kerja'],
            ['Jam Kerja Standart Karyawan', 'jam_kerja_standart_karyawan', 'Jam Kerja Karyawan'],
            ['Jam Kerja Lembur Karyawan', 'jam_kerja_lembur_karyawan', 'Jam Kerja Karyawan'],
            ['Jam Kerja Seluruh Karyawan', 'jam_kerja_seluruh_karyawan', 'Jam Kerja Karyawan'],
            ['Jam Absensi Karyawan', 'jam_absensi_karyawan', 'Jam Kerja Karyawan'],
            ['Jam Kerja Realisasi Karyawan', 'jam_kerja_realisasi_karyawan', 'Jam Kerja Karyawan'],
            ['Jam Kerja Komulatif s/d Bulan ini', 'jam_kerja_komulatif_bulan_ini', 'Jam Kerja Karyawan'],
        ];
        // The computed lines the form prints bold.
        $bold = ['jumlah_karyawan', 'jam_kerja_standart', 'jam_kerja_seluruh_karyawan', 'jam_absensi_karyawan', 'jam_kerja_realisasi_karyawan', 'jam_kerja_komulatif_bulan_ini'];

        $rows = $record === null ? [] : array_map(fn (array $line, int $i): array => [
            $this->cell((string) ($i + 1), 'c'),
            $this->cell($line[0], bold: in_array($line[1], $bold, true)),
            $this->cell($this->num($record->getAttribute($line[1])), 'r', in_array($line[1], $bold, true)),
            $this->cell($line[2], 'c'),
        ], $lines, array_keys($lines));

        return $this->section('jam-kerja-bulanan', 'Laporan Bulanan Jumlah Jam Kerja Karyawan', 'portrait', [
            [$this->h('No', w: '7%'), $this->h('Uraian', w: '45%'), $this->h('Jumlah', w: '20%'), $this->h('Satuan', w: '28%')],
        ], $rows, $record !== null, $this->documentBox($record, 'FMZ-08.4.4.11', date: 'tgl_berlaku', dateLabel: 'Tgl. Berlaku', pages: true), $record?->getAttribute('catatan'));
    }

    /** @return array<string, mixed> */
    private function aparApab(Unit $unit, int $month, int $year): array
    {
        $record = $this->record(K3PengusahaanAparApab::class, $unit, $month, $year);
        $items = collect($record?->getAttribute('items') ?? []);
        $numbers = $this->numbers($items);
        $rows = $items->values()->map(fn ($it, int $i): array => [
            $this->cell((string) $numbers[$i], 'c'),
            $this->cell((string) $it->no_rfid, 'c'),
            $this->cell((string) $it->lokasi),
            $this->cell($this->date($it->tgl_periksa), 'c'),
            $this->cell((string) $it->merk_apar, 'c'),
            $this->cell((string) $it->jenis_apar, 'c'),
            $this->cell($this->num($it->berat_kg), 'c'),
            $this->cell($this->condition($it->kondisi_tabung), 'c'),
            $this->cell($this->condition($it->kondisi_nozzle_selang), 'c'),
            $this->cell($this->condition($it->indikator_tekanan), 'c'),
            $this->cell($this->condition($it->kondisi_pin_segel), 'c'),
            $this->cell((string) $it->keterangan),
        ])->all();

        return $this->section('apar-apab', 'Kondisi Alat Pemadam Api Ringan dan Besar (APAR-APAB)', 'landscape', [
            [$this->h('No', r: 2, w: '4%'), $this->h('No. RFID', r: 2, w: '9%'), $this->h('Lokasi', r: 2, w: '16%'), $this->h('Tgl Periksa', r: 2, w: '8%'), $this->h('Merek APAR', r: 2, w: '9%'), $this->h('Jenis APAR', r: 2, w: '9%'), $this->h('Berat (kg)', r: 2, w: '5%'), $this->h('Kondisi', c: 4), $this->h('Keterangan', r: 2, w: '12%')],
            [$this->h('Tabung', w: '7%'), $this->h('Nozzle / Selang', w: '7%'), $this->h('Indikator Tekanan', w: '7%'), $this->h('Pin / Segel', w: '7%')],
        ], $rows, $record !== null, $this->documentBox($record, 'SMT-FM-AK3-12.03'), $record?->getAttribute('catatan'));
    }

    /** @return array<string, mixed> */
    private function apat(Unit $unit, int $month, int $year): array
    {
        $record = $this->record(K3PengusahaanApat::class, $unit, $month, $year);

        return $this->simple('apat', 'Kondisi Alat Pemadam Api Tradisional (APAT)', $record, 'SMT-FM-AK3-12.04', 'portrait',
            ['Nama Alat' => '34%', 'Tanggal Inspeksi' => '15%', 'Kondisi' => '13%', 'Jumlah' => '9%', 'Keterangan' => '24%'],
            fn ($it): array => [(string) $it->nama_alat, $this->date($it->tanggal_inspeksi), (string) $it->kondisi, (string) $it->jumlah, (string) $it->keterangan],
            ['c' => [1, 2, 3]],
        );
    }

    /** @return array<string, mixed> */
    private function hydrant(Unit $unit, int $month, int $year): array
    {
        $record = $this->record(K3PengusahaanHydrant::class, $unit, $month, $year);

        return $this->simple('hydrant', 'Pemeriksaan Hydrant', $record, 'SMT-FM-AK3-12.06', 'portrait',
            ['Lokasi' => '25%', 'Tanggal Periksa' => '12%', 'Hose' => '9%', 'Nozzle' => '9%', 'Box Hydrant' => '9%', 'Kondisi Tekanan Air' => '12%', 'Keterangan' => '19%'],
            fn ($it): array => [(string) $it->lokasi, $this->date($it->tanggal_periksa), (string) $it->hose, (string) $it->nozzle, (string) $it->box_hydrant, (string) $it->kondisi_tekanan_air, (string) $it->keterangan],
            ['c' => [1, 2, 3, 4, 5]],
        );
    }

    /** @return array<string, mixed> */
    private function fireAlarm(Unit $unit, int $month, int $year): array
    {
        $record = $this->record(K3PengusahaanFireAlarm::class, $unit, $month, $year);

        return $this->simple('fire-alarm', 'Pemeriksaan Fire Alarm', $record, 'SMT-FM-AK3-12.06', 'portrait',
            ['Lokasi' => '28%', 'Tanggal Periksa' => '14%', 'Kondisi' => '13%', 'Panel Indikator' => '15%', 'Keterangan' => '25%'],
            fn ($it): array => [(string) $it->lokasi, $this->date($it->tanggal_periksa), (string) $it->kondisi, (string) $it->panel_indikator, (string) $it->keterangan],
            ['c' => [1, 2, 3]],
        );
    }

    /** @return array<string, mixed> */
    private function alatTanggapDarurat(Unit $unit, int $month, int $year): array
    {
        $record = $this->record(K3PengusahaanAlatTanggapDarurat::class, $unit, $month, $year);
        $items = collect($record?->getAttribute('items') ?? []);
        $numbers = $this->numbers($items);
        $rows = $items->values()->map(fn ($it, int $i): array => [
            $this->cell((string) $numbers[$i], 'c'),
            $this->cell((string) $it->jenis),
            $this->cell((string) $it->siap_pakai, 'c'),
            $this->cell((string) $it->kadaluarsa, 'c'),
            $this->cell((string) $it->kosong, 'c'),
            $this->cell($this->date($it->tgl_diisi_kembali), 'c'),
            $this->cell((string) $it->keterangan),
        ])->all();

        return $this->section('alat-tanggap-darurat', 'Daftar Alat Tanggap Darurat', 'portrait', [
            [$this->h('No', r: 2, w: '5%'), $this->h('Jenis', r: 2, w: '32%'), $this->h('Kondisi (Jumlah)', c: 3), $this->h('Diisi Kembali Tgl', r: 2, w: '13%'), $this->h('Keterangan', r: 2, w: '20%')],
            [$this->h('Siap Pakai', w: '10%'), $this->h('Kadaluarsa', w: '10%'), $this->h('Kosong', w: '10%')],
        ], $rows, $record !== null, $this->documentBox($record, 'SMT-FM-AK3-03.03'), $record?->getAttribute('catatan'));
    }

    /** @return array<string, mixed> */
    private function emergencyFacility(Unit $unit, int $month, int $year, ?string $periode = null): array
    {
        $items = $this->draftRows() ?? K3PengusahaanEmergencyFacility::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->when($periode !== null, fn ($query) => $query->where('periode', $periode))
            ->orderByRaw("CASE periode WHEN 'M1' THEN 1 WHEN 'M2' THEN 2 WHEN 'M3' THEN 3 WHEN 'M4' THEN 4 ELSE 5 END")
            ->orderBy('unit_id')->orderBy('sort_order')->orderBy('no_urut')->get();

        $rows = [];
        foreach ($items->groupBy('periode') as $label => $group) {
            if ($periode === null) {
                $rows[] = $this->sectionRow('Periode '.($label === 'BULANAN' ? 'Bulanan' : $label), 9);
            }
            foreach ($group->groupBy('grup') as $grup => $list) {
                $rows[] = $this->sectionRow((string) $grup, 9, italic: true);
                $numbers = $this->numbers($list);
                foreach ($list->values() as $i => $it) {
                    $rows[] = [
                        $this->cell((string) $numbers[$i], 'c'),
                        $this->cell((string) $it->nama_peralatan),
                        $this->cell((string) $it->jml_total, 'c'),
                        $this->cell((string) $it->jml_ready, 'c'),
                        $this->cell((string) $it->jml_not_ready, 'c'),
                        $this->cell((string) $it->persen_kesiapan, 'c'),
                        $this->cell((string) $it->lokasi),
                        $this->cell((string) $it->kendala),
                        $this->cell((string) $it->tindak_lanjut),
                    ];
                }
            }
        }

        return $this->section('emergency-facility', 'Pemeriksaan Emergency Facility', 'landscape', [
            [$this->h('No', w: '4%'), $this->h('Nama Peralatan', w: '22%'), $this->h('Jml Total', w: '7%'), $this->h('Jml Ready', w: '7%'), $this->h('Jml Not Ready', w: '7%'), $this->h('% Kesiapan', w: '8%'), $this->h('Lokasi Penempatan', w: '16%'), $this->h('Kendala', w: '14%'), $this->h('Tindak Lanjut', w: '15%')],
        ], $rows, $items->isNotEmpty(), $this->documentBox($items->first(), 'SMT-FM-AK3-12.01', pages: true),
            period: $periode === null ? null : 'PERIODE '.($periode === 'BULANAN' ? 'BULANAN' : $periode).' — '.$this->monthLabel($month, $year));
    }

    /** @return array<string, mixed> */
    private function pemeriksaanP3k(Unit $unit, int $month, int $year): array
    {
        $record = $this->record(K3PengusahaanPemeriksaanP3k::class, $unit, $month, $year);
        // Every kotak once: merged units mostly name the same places.
        $locations = array_values(array_unique(array_map(strval(...), (array) ($record?->getAttribute('locations') ?: K3PengusahaanPemeriksaanP3k::DEFAULT_LOCATIONS))));
        $numbers = $this->numbers($record?->getAttribute('items') ?? []);
        $rows = [];
        foreach ($record?->items ?? [] as $i => $it) {
            $kondisi = is_array($it->kondisi_lokasi) ? $it->kondisi_lokasi : (array) json_decode((string) $it->kondisi_lokasi, true);
            $rows[] = [
                $this->cell((string) $numbers[$i], 'c'),
                $this->cell((string) $it->nama_isi),
                $this->cell((string) $it->standar_jumlah, 'c'),
                $this->cell((string) $it->satuan, 'c'),
                ...array_map(fn (string $loc): array => $this->cell((string) ($kondisi[$loc] ?? ''), 'c'), $locations),
                $this->cell((string) $it->keterangan),
            ];
        }

        return $this->section('pemeriksaan-p3k', 'Pemeriksaan Peralatan P3K', 'landscape', [
            [$this->h('No', r: 2, w: '4%'), $this->h('Isi Kotak P3K', r: 2, w: '22%'), $this->h('Standar Jumlah', r: 2, w: '7%'), $this->h('Satuan', r: 2, w: '7%'), $this->h('Jumlah per Lokasi', c: count($locations)), $this->h('Keterangan', r: 2, w: '13%')],
            array_map(fn (string $loc): array => $this->h($loc), $locations),
        ], $rows, $record !== null, $this->documentBox($record, 'SMT-FM-AK3-10.01'), $record?->getAttribute('catatan'));
    }

    /** @return array<string, mixed> */
    private function inventarisApd(Unit $unit, int $month, int $year): array
    {
        $record = $this->record(K3PengusahaanInventarisApd::class, $unit, $month, $year);
        $rows = [];
        foreach (collect($record?->getAttribute('items') ?? [])->groupBy(fn ($it): string => $it->kategori === 'I' ? 'I' : 'II')->sortKeys() as $kategori => $items) {
            $rows[] = $this->sectionRow($kategori === 'I' ? 'Peralatan Keselamatan Kerja Utama' : 'Peralatan Keselamatan Kerja Pelengkap', 4, no: (string) $kategori);

            // A numbered line is one alat, or a group ("Sarung Tangan") with its alat below it.
            $blocks = $items->groupBy(fn ($it): string => filled($it->nama_grup) ? 'grup|'.$it->nama_grup : "alat|{$it->no_grup}|{$it->nama_alat}")->values();
            $numbers = $this->numbers($blocks->map(fn (Collection $block) => $block->first()), 'no_grup');
            foreach ($blocks as $b => $block) {
                $group = (string) $block->first()->nama_grup;
                if (filled($group)) {
                    $rows[] = $this->sectionRow($group, 4, italic: true, no: (string) $numbers[$b]);
                }
                foreach ($block->values() as $i => $it) {
                    $rows[] = [
                        $this->cell(blank($group) && $i === 0 ? (string) $numbers[$b] : '', 'c'),
                        $this->cell((string) $it->nama_alat),
                        $this->cell((string) $it->jumlah, 'c'),
                        $this->cell((string) $it->lokasi),
                        $this->cell((string) $it->keterangan),
                    ];
                }
            }
        }

        return $this->section('inventaris-apd', 'Inventaris Alat Pelindung Diri', 'portrait', [
            [$this->h('No', w: '6%'), $this->h('Alat Pelindung Diri', w: '38%'), $this->h('Jumlah', w: '9%'), $this->h('Lokasi', w: '25%'), $this->h('Keterangan', w: '22%')],
        ], $rows, $record !== null, $this->documentBox($record, 'SMT-FM-AK3-01.01'), $record?->getAttribute('catatan'));
    }

    /** @return array<string, mixed> */
    private function inspeksiRambu(Unit $unit, int $month, int $year): array
    {
        $record = $this->record(K3PengusahaanInspeksiRambu::class, $unit, $month, $year);

        return $this->simple('inspeksi-rambu', 'Inspeksi Rambu-Rambu K3', $record, 'SMT-FM-AK3-07.01', 'portrait',
            ['Rambu-Rambu K3' => '33%', 'Lokasi' => '24%', 'Tingkat Pelanggaran' => '14%', 'Keterangan' => '24%'],
            fn ($it): array => [(string) $it->rambu_k3, (string) $it->lokasi, (string) $it->tingkat_pelanggaran, (string) $it->keterangan],
            ['c' => [2]],
            meta: $record ? ['Tanggal Inspeksi' => $this->date($record->getAttribute('tanggal_inspeksi'))] : [],
        );
    }

    /** @return array<string, mixed> */
    private function inspeksiTempatKerja(Unit $unit, int $month, int $year): array
    {
        $record = $this->record(K3PengusahaanInspeksiTempatKerja::class, $unit, $month, $year);
        $rows = [];
        foreach (collect($record?->getAttribute('items') ?? [])->groupBy('category') as $category => $list) {
            $rows[] = $this->sectionRow((string) $category, 6);
            $numbers = $this->numbers($list);
            foreach ($list->values() as $i => $it) {
                $rows[] = [
                    $this->cell((string) $numbers[$i], 'c'),
                    $this->cell((string) $it->item),
                    ...array_map(fn (string $status): array => $this->cell($it->status === $status ? '✓' : '', 'c', true), ['Y', 'N', 'NA']),
                    $this->cell((string) $it->comment),
                ];
            }
        }

        return $this->section('inspeksi-tempat-kerja', 'Checklist Inspeksi Tempat Kerja dan Fasilitas', 'portrait', [
            [$this->h('No', w: '6%'), $this->h('Item', w: '51%'), $this->h('Y', w: '6%'), $this->h('N', w: '6%'), $this->h('NA', w: '6%'), $this->h('Comment', w: '25%')],
        ], $rows, $record !== null, $this->documentBox($record, 'SMT-FM-AK3-12-01'), $record?->getAttribute('catatan'), $record === null ? [] : [
            'Tanggal Inspeksi' => $this->date($record->getAttribute('tanggal_inspeksi')),
            'Tim Inspektur' => $this->text($record->getAttribute('tim_inspektur')),
            'Departemen' => $this->text($record->getAttribute('departemen')),
            'Ketua Tim' => $this->text($record->getAttribute('ketua_tim')),
            'Lokasi' => $this->text($record->getAttribute('lokasi')),
            'Inspektur' => $this->text($record->getAttribute('inspektur')),
        ]);
    }

    /** @return array<string, mixed> */
    private function patrolSecurity(Unit $unit, int $month, int $year): array
    {
        $record = $this->record(K3PengusahaanPatrolSecurity::class, $unit, $month, $year);
        $days = range(1, $this->days);
        $points = collect($record?->getAttribute('items') ?? [])->map(fn ($it): array => [
            'name' => (string) ($it->lokasi_kode ?: $it->lokasi_nama),
            'scans' => $scans = array_map(fn (int $d): int => (int) (((array) $it->scans)[(string) $d] ?? 0), $days),
            'total' => array_sum($scans),
        ]);
        $grand = (int) $points->sum('total');
        // Counted from the scans, so rows, TOTAL and percentages always agree.
        $percent = fn (int $total): string => number_format($grand > 0 ? $total / $grand * 100 : 0, 2, ',', '.').'%';
        $day = fn (int $count, int $index, bool $bold = false): array => ['t' => (string) ($count ?: ''), 'a' => 'c', 'b' => $bold, 'red' => in_array($index + 1, $this->sundays, true)];

        $rows = $points->map(fn (array $point): array => [
            $this->cell($point['name'], 'c', true),
            ...array_map($day, $point['scans'], array_keys($point['scans'])),
            $this->cell((string) $point['total'], 'c', true),
            $this->cell($percent($point['total']), 'c'),
        ])->values()->all();
        if ($rows !== []) {
            $rows[] = [
                $this->cell('TOTAL', 'c', true),
                ...array_map(fn (int $d): array => $day((int) $points->sum(fn (array $point): int => $point['scans'][$d - 1]), $d - 1, true), $days),
                $this->cell((string) $grand, 'c', true),
                $this->cell($percent($grand), 'c', true),
            ];
        }

        return $this->section('patrol-security', 'Patrol Check Security', 'landscape', [
            [$this->h('Lokasi', r: 2, w: '7%'), $this->h('Tanggal (Jumlah Scan)', c: $this->days), $this->h('Total', r: 2, w: '5%'), $this->h('Persentase', r: 2, w: '7%')],
            $this->dayHeader($this->sundays, 81),
        ], $rows, $record !== null, note: $record?->getAttribute('catatan'), photos: collect((array) $record?->getAttribute('evidence'))
            ->map(fn (mixed $path): ?string => is_string($path) ? K3EvidencePhotos::diskPath($path) : null)
            ->filter()->map(fn (string $path): string => PublicMediaController::url($path))->values()->all());
    }

    /** @return array<string, mixed> */
    private function apelKeamanan(Unit $unit, int $month, int $year): array
    {
        $record = $this->record(K3PengusahaanApelKeamanan::class, $unit, $month, $year);
        $rows = collect($record?->items ?? [])->sortBy([['tanggal', 'asc'], ['sort_order', 'asc']])->values()->map(fn ($it, int $i): array => [
            $this->cell((string) ($i + 1), 'c'),
            $this->cell($this->date($it->tanggal), 'c'),
            $this->cell((string) $it->tim_regu, 'c'),
            $this->cell((string) $it->shift, 'c'),
            $this->cell((string) $it->waktu_apel, 'c'),
            $this->cell((string) $it->jumlah_personil, 'c'),
            $this->cell((string) $it->kelengkapan_atribut, 'c'),
            $this->cell((string) $it->keterangan),
        ])->all();

        return $this->section('apel-keamanan', 'Laporan Apel Satuan Keamanan', 'portrait', [
            [$this->h('No', w: '6%'), $this->h('Tanggal', w: '13%'), $this->h('Tim Regu', w: '10%'), $this->h('Shift', w: '10%'), $this->h('Waktu Apel', w: '11%'), $this->h('Jumlah Personil', w: '11%'), $this->h('Kelengkapan Atribut', w: '15%'), $this->h('Keterangan', w: '24%')],
        ], $rows, $record !== null, $this->documentBox($record, 'SMT-FM-AK3-13.13'), $record?->getAttribute('catatan'));
    }

    /** @return array<string, mixed> */
    private function laporanCctv(Unit $unit, int $month, int $year): array
    {
        $record = $this->record(K3PengusahaanLaporanCctv::class, $unit, $month, $year);

        return $this->simple('laporan-cctv', 'Laporan Kondisi CCTV', $record, 'SMT-FM-AK3-14.01', 'portrait',
            ['Tanggal' => '12%', 'Lokasi CCTV' => '32%', 'Waktu Pantau' => '13%', 'Kondisi Pantau' => '13%', 'Keterangan' => '25%'],
            fn ($it): array => [
                $this->date($it->tanggal),
                PdfText::normalize((string) $it->lokasi_cctv),
                PdfText::normalize((string) $it->waktu_pantau),
                PdfText::normalize((string) $it->kondisi_pantau),
                PdfText::normalize((string) $it->keterangan),
            ],
            ['c' => [0, 2, 3]],
        );
    }

    /** @return array<string, mixed> */
    private function bukuTamu(Unit $unit, int $month, int $year): array
    {
        $record = $this->record(K3PengusahaanBukuTamu::class, $unit, $month, $year);
        $items = collect($record?->items ?? []);
        $numbers = $this->numbers($items);
        $count = fn (mixed $value): string => $value === null ? '-' : (string) $value;
        $rows = $items->values()->map(fn ($it, int $i): array => [
            $this->cell((string) $numbers[$i], 'c'),
            $this->cell($this->date($it->tanggal), 'c'),
            $this->cell($count($it->jumlah_kehadiran_tamu), 'c'),
            $this->cell($count($it->tamu_pln), 'c'),
            $this->cell($count($it->instansi), 'c'),
            $this->cell($count($it->kontraktor), 'c'),
            $this->cell($count($it->lainnya), 'c'),
            $this->cell((string) $it->keterangan),
        ])->all();
        if ($items->isNotEmpty() && $items->contains(fn ($it): bool => $it->jumlah_kehadiran_tamu !== null)) {
            $rows[] = [
                ['t' => 'JUMLAH', 'c' => 2, 'a' => 'c', 'b' => true],
                ...array_map(fn (string $f): array => $this->cell((string) $items->sum($f), 'c', true), ['jumlah_kehadiran_tamu', 'tamu_pln', 'instansi', 'kontraktor', 'lainnya']),
                $this->cell(''),
            ];
        }

        return $this->section('buku-tamu', 'Laporan Mutasi Buku Tamu', 'portrait', [
            [$this->h('No', r: 2, w: '5%'), $this->h('Tanggal', r: 2, w: '13%'), $this->h('Jumlah Kehadiran Tamu', r: 2, w: '14%'), $this->h('Jenis Tamu', c: 4), $this->h('Keterangan', r: 2, w: '28%')],
            [$this->h('Tamu PLN', w: '10%'), $this->h('Instansi', w: '10%'), $this->h('Kontraktor', w: '10%'), $this->h('Lainnya', w: '10%')],
        ], $rows, $record !== null, $this->documentBox($record, 'SMT-FM-AK3-06.04'), $record?->getAttribute('catatan'));
    }

    /** @return array<string, mixed> */
    private function certificates(Unit $unit, int $month, int $year): array
    {
        $items = $this->draftRows() ?? K3PengusahaanCertificate::query()->with('category')->where('unit_id', $unit->id)->orderBy('jenis')->orderBy('id')->get();
        // The list is not kept per month: the status is the one at the end of the report month (today at the latest).
        $statusDate = Carbon::create($year, $month, 1)->endOfMonth()->startOfDay()->min(Carbon::today());
        $rows = $items->values()->map(function (K3PengusahaanCertificate|EquipmentCertificate $it, int $i) use ($statusDate): array {
            $status = match (true) {
                $it->ijin_awal_tanggal === null && $it->uji_terakhir_tanggal === null && $it->uji_ulang_tanggal === null => 'BELUM',
                $it->uji_ulang_tanggal !== null && Carbon::parse($it->uji_ulang_tanggal)->lt($statusDate) => 'EXPIRED',
                default => 'AKTIF',
            };

            return [
                $this->cell((string) ($i + 1), 'c'),
                $this->cell((string) ($it->category?->name ?? '-')),
                $this->cell((string) $it->jenis),
                $this->cell((string) $it->kapasitas, 'c'),
                $this->cell((string) $it->lokasi),
                $this->cell((string) $it->merk_manufacture),
                $this->cell((string) $it->no_seri, 'c'),
                $this->cell((string) $it->regulasi),
                $this->cell((string) $it->ijin_awal_nomor),
                $this->cell($this->date($it->ijin_awal_tanggal), 'c'),
                $this->cell((string) $it->uji_terakhir_nomor),
                $this->cell($this->date($it->uji_terakhir_tanggal), 'c'),
                $this->cell($this->date($it->uji_ulang_tanggal), 'c'),
                ['bad' => $status !== 'AKTIF'] + $this->cell($status, 'c', true),
                $this->cell((string) $it->batasan_uji, 'c'),
                $this->cell((string) $it->keterangan),
            ];
        })->all();

        return $this->section('certificate', 'Daftar Monitoring Sertifikasi Peralatan', 'landscape', [
            [$this->h('No', r: 2, w: '3%'), $this->h('Nama Kategori Alat', r: 2, w: '6.5%'), $this->h('Jenis', r: 2, w: '7.5%'), $this->h('Kapasitas', r: 2, w: '5%'), $this->h('Lokasi', r: 2, w: '6.5%'), $this->h('Merk Manufacture', r: 2, w: '6.5%'), $this->h('No. Seri Alat', r: 2, w: '5.5%'), $this->h('Regulasi Peraturan', r: 2, w: '6.5%'), $this->h('Ijin Pemakaian Awal', c: 2), $this->h('Pemeriksaan Pengujian Terakhir', c: 2), $this->h('Pengujian Ulang', r: 2, w: '5.5%'), $this->h('Status', r: 2, w: '4.7%'), $this->h('Batasan Uji', r: 2, w: '4.7%'), $this->h('Keterangan', r: 2, w: '8.5%')],
            [$this->h('Nomor', w: '9.3%'), $this->h('Tanggal', w: '5.5%'), $this->h('Nomor', w: '9.3%'), $this->h('Tanggal', w: '5.5%')],
        ], $rows, $items->isNotEmpty(), period: 'S/D '.$this->monthLabel($month, $year));
    }

    /** @return array<string, mixed> */
    private function metodePengujian(Unit $unit, int $month, int $year): array
    {
        $items = $this->draftRows() ?? K3PengusahaanMetodePengujian::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('sort_order')->orderBy('id')->get();
        $meta = UlReportScope::first(K3PengusahaanMetodePengujianMeta::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month));
        $tests = ['uji_visual' => 'Uji Visual', 'uji_fungsi' => 'Uji Fungsi', 'uji_beban' => 'Uji Beban', 'uji_hydro' => 'Uji Hydro', 'ndt' => 'NDT', 'uji_ultrasonic_thickness' => 'Uji Ultrasonic Thickness', 'uji_ketahanan' => 'Uji Ketahanan'];
        $numbers = $this->numbers($items);
        $rows = $items->values()->map(fn ($it, int $i): array => [
            $this->cell((string) $numbers[$i], 'c'),
            $this->cell((string) $it->nama_peralatan),
            $this->cell((string) $it->no_pengesahan),
            $this->cell((string) $it->nama_kategori_alat),
            ...array_map(fn (string $test): array => $this->cell($this->text($it->{$test}), 'c'), array_keys($tests)),
            $this->cell($this->date($it->sertifikasi_terakhir), 'c'),
            $this->cell($this->date($it->sertifikasi_ulang), 'c'),
            $this->cell((string) $it->keterangan),
        ])->all();

        return $this->section('metode-pengujian', 'Formulir Metode Pengujian Peralatan', 'landscape', [
            [$this->h('No', r: 2, w: '3%'), $this->h('Nama Peralatan', r: 2, w: '9%'), $this->h('No. Pengesahan', r: 2, w: '12%'), $this->h('Nama Kategori Alat', r: 2, w: '13%'), $this->h('Metode Pemeriksaan', c: 7), $this->h('Sertifikasi', c: 2), $this->h('Keterangan', r: 2, w: '9%')],
            [...array_map(fn (string $label): array => $this->h($label, w: '6%'), array_values($tests)), $this->h('Terakhir', w: '6%'), $this->h('Ulang', w: '6%')],
        ], $rows, $items->isNotEmpty(), $this->documentBox($meta, '-', 'nomor_dokumen', 'tanggal_terbit', 'Tanggal Terbit', pages: true), $meta?->getAttribute('catatan'));
    }

    /** @return array<string, mixed> */
    private function evaluasiPengujian(Unit $unit, int $year): array
    {
        $items = $this->draftRows() ?? K3PengusahaanEvaluasiPengujian::query()->where('unit_id', $unit->id)->where('year', $year)->orderBy('sort_order')->orderBy('id')->get();
        $meta = UlReportScope::first(K3PengusahaanEvaluasiPengujianMeta::query()->where('unit_id', $unit->id)->where('year', $year));
        $numbers = $this->numbers($items);
        $rows = $items->values()->map(function ($it, int $i) use ($numbers): array {
            $done = array_map('intval', (array) ($it->progres_bulan ?? []));

            return [
                $this->cell((string) $numbers[$i], 'c'),
                $this->cell((string) $it->nama_kategori_alat),
                $this->cell((string) $it->jenis),
                $this->cell((string) $it->kapasitas, 'c'),
                $this->cell((string) $it->temuan_sertifikat),
                ...array_map(fn (int $m): array => ['t' => in_array($m, $done, true) ? '✓' : '', 'a' => 'c', 'fill' => in_array($m, $done, true) ? 'progres' : null], range(1, 12)),
                $this->cell((string) $it->keterangan),
            ];
        })->all();
        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

        return $this->section('evaluasi-pengujian', 'Formulir Evaluasi Hasil Pengujian Peralatan', 'landscape', [
            [$this->h('No', r: 2, w: '3%'), $this->h('Nama Kategori Alat', r: 2, w: '10%'), $this->h('Jenis', r: 2, w: '13%'), $this->h('Kapasitas', r: 2, w: '8%'), $this->h('Temuan yang Ada di Dalam Sertifikat', r: 2, w: '20%'), $this->h("Progres Tindak Lanjut {$year}", c: 12), $this->h('Keterangan', r: 2, w: '13%')],
            array_map(fn (string $m): array => $this->h($m), $months),
        ], $rows, $items->isNotEmpty(), $this->documentBox($meta, 'FMG-08-2.3.60', 'nomor_dokumen', 'tanggal_terbit', 'Tanggal Terbit', pages: true), $meta?->getAttribute('catatan'), period: "TAHUN {$year}");
    }

    /**
     * A header + items form rendered as a numbered table.
     *
     * @param  array<string, string|null>  $columns  label => width
     * @param  callable(mixed): list<string>  $map
     * @param  array{c?: list<int>}  $align  centred column indexes (after No)
     * @param  array<string, string>  $meta
     * @return array<string, mixed>
     */
    private function simple(string $key, string $title, ?Model $record, string $defaultNumber, string $orientation, array $columns, callable $map, array $align = [], array $meta = []): array
    {
        $centred = $align['c'] ?? [];
        $items = collect($record?->getAttribute('items') ?? [])->values();
        $numbers = $this->numbers($items, $items->first()?->getAttribute('no_id') !== null ? 'no_id' : 'no_urut');
        $rows = $items->map(function ($it, int $i) use ($map, $centred, $numbers): array {
            $values = $map($it);

            return [
                $this->cell((string) $numbers[$i], 'c'),
                ...array_map(fn (string $v, int $index): array => $this->cell($v, in_array($index, $centred, true) ? 'c' : 'l'), $values, array_keys($values)),
            ];
        })->all();

        $head = [[$this->h('No', w: '5%'), ...array_map(fn (string $label, ?string $w): array => $this->h($label, w: $w), array_keys($columns), $columns)]];

        return $this->section($key, $title, $orientation, $head, $rows, $record !== null, $this->documentBox($record, $defaultNumber), $record?->getAttribute('catatan'), $meta);
    }

    /**
     * @param  list<list<array<string, mixed>>>  $head
     * @param  list<list<array<string, mixed>>>  $rows
     * @param  array<string, string>  $document  lines of the kop's document box
     * @param  array<string, string>  $meta
     * @param  list<string>  $aside  lines of the kop of a form without document box
     * @param  list<string>  $photos
     * @return array<string, mixed>
     */
    private function section(string $key, string $title, string $orientation, array $head, array $rows, bool $filled, array $document = [], ?string $note = null, array $meta = [], array $aside = [], array $photos = [], ?string $period = null): array
    {
        $aside = array_values(array_filter(array_map(trim(...), $aside), fn (string $line): bool => $line !== '' && $line !== '-'));

        return [
            'key' => $key,
            'title' => $title,
            'number' => $document['No. Dokumen'] ?? implode(' — ', $aside),
            'orientation' => $orientation,
            'period' => $period,
            'document' => $document,
            'aside' => $aside,
            'meta' => $meta,
            'head' => $head,
            'rows' => $rows,
            'filled' => $filled,
            'status' => $filled ? 'Terisi' : 'Belum diisi',
            'source' => null,
            'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            'photos' => $photos,
        ];
    }

    /**
     * The document box of the kop as saved on the input page. The default number
     * is the one the page opens with; revision and date are never made up.
     *
     * @return array<string, string>
     */
    private function documentBox(?Model $record, string $defaultNumber, string $number = 'no_dokumen', string $date = 'tanggal_dokumen', string $dateLabel = 'Tanggal', bool $pages = false): array
    {
        $issued = $this->parseDate($record?->getAttribute($date));

        return [
            'No. Dokumen' => $this->text($record?->getAttribute($number), $defaultNumber),
            'Revisi' => $this->text($record?->getAttribute('revisi')),
            $dateLabel => $issued !== null ? Indonesian::longDate($issued) : $this->text($record?->getAttribute($date)),
            ...($pages ? ['Halaman' => $this->text($record?->getAttribute('halaman'))] : []),
        ];
    }

    /**
     * The number of each row: as saved when every row has its own, else 1, 2, 3 …
     * (the rows of several units of the UL put together repeat their numbers).
     *
     * @param  iterable<int, Model>  $items
     * @return list<int>
     */
    private function numbers(iterable $items, string $field = 'no_urut'): array
    {
        $saved = collect($items)->values()->map(fn (Model $item): int => (int) $item->getAttribute($field));

        return $saved->every(fn (int $number): bool => $number > 0) && $saved->unique()->count() === $saved->count()
            ? $saved->all()
            : $saved->keys()->map(fn (int $index): int => $index + 1)->all();
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function record(string $model, Unit $unit, int $month, int $year): ?Model
    {
        return $this->draftRecord() ?? UlReportScope::first($model::query()->with('items')->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->latest('id'));
    }

    private function draftRecord(): ?Model
    {
        return $this->draft instanceof Model ? $this->draft : null;
    }

    /** @return Collection<int, Model>|null */
    private function draftRows(): ?Collection
    {
        return $this->draft instanceof Collection ? $this->draft : null;
    }

    /**
     * One column per day of the month, together `$width` percent of the paper.
     *
     * @param  list<int>  $redDays
     * @return list<array<string, mixed>>
     */
    private function dayHeader(array $redDays, int $width): array
    {
        return array_map(fn (int $d): array => [...$this->h((string) $d, w: round($width / $this->days, 2).'%'), 'red' => in_array($d, $redDays, true)], range(1, $this->days));
    }

    /** @return array<string, mixed> */
    private function h(string $text, int $c = 1, int $r = 1, ?string $w = null): array
    {
        return ['t' => $text, 'c' => $c, 'r' => $r, 'w' => $w];
    }

    /** @return array<string, mixed> */
    private function cell(string $text, string $align = 'l', bool $bold = false, int $r = 1): array
    {
        return ['t' => $text, 'a' => $align, 'b' => $bold, 'r' => $r];
    }

    /**
     * A full-width heading row; with `$no` the number stands in its own column.
     *
     * @return list<array<string, mixed>>
     */
    private function sectionRow(string $text, int $span, bool $italic = false, ?string $no = null): array
    {
        $style = ['b' => true, 's' => true, 'i' => $italic];

        return [
            ...($no !== null ? [['t' => $no, 'a' => 'c'] + $style] : []),
            ['t' => $text, 'c' => $span] + $style,
        ];
    }

    private function monthLabel(int $month, int $year): string
    {
        return 'BULAN '.mb_strtoupper($this->monthName($month, $year));
    }

    private function monthName(int $month, int $year): string
    {
        return Indonesian::monthName($month).' '.$year;
    }

    private function text(mixed $value, string $empty = '-'): string
    {
        $text = trim(PdfText::normalize((string) $value));

        return $text !== '' ? $text : $empty;
    }

    /** "baik" => "Baik", "ok" => "OK": the kondisi of an APAR is stored in lower case. */
    private function condition(mixed $value): string
    {
        $text = $this->text($value);

        return $text === 'ok' ? 'OK' : Str::ucfirst($text);
    }

    private function date(mixed $value): string
    {
        return $this->parseDate($value)?->format('d/m/Y') ?? $this->text($value);
    }

    /**
     * A date as the pages store it: a date column, "2026-11-05" or "05/11/2026".
     * The day comes first in the last form: Carbon::parse would read it as 11 May.
     */
    private function parseDate(mixed $value): ?Carbon
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }

        $text = trim((string) $value);
        [$year, $month, $day] = match (true) {
            preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?!\d)/', $text, $m) === 1 => [(int) $m[1], (int) $m[2], (int) $m[3]],
            preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $text, $m) === 1 => [(int) $m[3], (int) $m[2], (int) $m[1]],
            default => [0, 0, 0],
        };

        return checkdate($month, $day, $year) ? Carbon::create($year, $month, $day) : null;
    }

    private function num(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        $number = (float) $value;

        return floor($number) === $number ? number_format($number, 0, ',', '.') : number_format($number, 2, ',', '.');
    }
}
