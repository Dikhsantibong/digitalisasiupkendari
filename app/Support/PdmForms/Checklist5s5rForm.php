<?php

namespace App\Support\PdmForms;

use App\Models\Machine;
use App\Models\PdmFormDocument;
use App\Models\Unit;
use App\Services\Jadwal\JadwalRealisasiSync;
use App\Services\Pdm\PdmPersonnel;

/**
 * "Laporan Inspeksi Checklist 5S5R Predictive Maintenance (PdM)" (user, 2026-12-11):
 * A. Identitas (pembangkit, tanggal pelaksanaan, waktu, PIC PDM), then B. Penilaian
 * 5S5R — five checklists (Ringkas, Rapi, Resik, Rawat, Rajin) with a Standar tick,
 * temuan, tindak lanjut & eviden — closed by the akumulatif kinerja per S.
 * The Tanggal Pelaksanaan (`tanggal`) is the realisasi day of the Jadwal 5S5R PdM
 * ({@see JadwalRealisasiSync::pdm5s5rDays()}).
 */
class Checklist5s5rForm extends PdmForm
{
    public const ITEMS = [
        'ringkas' => [
            'title' => '1. RINGKAS (SEIRI)',
            'note' => 'Tujuan: Memastikan hanya peralatan dan material yang diperlukan berada di area kerja.',
            'items' => ['Peralatan ukur hanya yang digunakan tersedia', 'Alat rusak dipisahkan', 'Material bekas dibuang', 'Dokumen lama diarsipkan', 'Area bebas barang tidak diperlukan'],
        ],
        'rapi' => [
            'title' => '2. RAPI (SEITON)',
            'note' => 'Tujuan: Menata seluruh peralatan agar mudah dicari.',
            'items' => ['Thermal Camera pada tempatnya', 'Vibration Meter tersimpan', 'Clamp Meter diberi label', 'Toolkit lengkap', 'Dokumen PDM diberi kode', 'Rak penyimpanan rapi', 'Label aset lengkap'],
        ],
        'resik' => [
            'title' => '3. RESIK (SEISO)',
            'note' => 'Tujuan: Menjaga kebersihan area Condition Monitoring.',
            'items' => ['Panel bersih dari debu', 'Generator bersih', 'Turbocharger bersih', 'Oil Cooler bersih', 'Bearing bersih', 'Tidak ada kebocoran oli', 'Area inspeksi bersih'],
        ],
        'rawat' => [
            'title' => '4. RAWAT (SEIKETSU)',
            'note' => 'Tujuan: Menjaga standar pelaksanaan Predictive Maintenance.',
            'items' => ['Checklist PDM tersedia', 'SOP tersedia', 'Instruksi Kerja tersedia', 'Kalibrasi alat masih berlaku', 'Jadwal PDM berjalan', 'History Equipment diperbarui', 'Data trending lengkap'],
        ],
        'rajin' => [
            'title' => '5. RAJIN (SHITSUKE)',
            'note' => 'Tujuan: Membentuk disiplin pelaksanaan PDM.',
            'items' => ['Inspeksi tepat waktu', 'Menggunakan APD lengkap', 'Data diinput tepat waktu', 'Temuan abnormal segera dilaporkan', 'Tindak lanjut selesai sesuai target', 'Briefing dilaksanakan', 'Housekeeping setelah pekerjaan'],
        ],
    ];

    public function key(): string
    {
        return 'checklist-5s5r';
    }

    public function title(): string
    {
        return 'Laporan Inspeksi Checklist 5S5R PdM';
    }

    public function description(): string
    {
        return 'Checklist Ringkas, Rapi, Resik, Rawat, Rajin: standar, temuan, tindak lanjut, dan eviden. Tanggal pelaksanaan mengisi realisasi Jadwal 5S5R PdM.';
    }

    public function kopLines(string $unitName): array
    {
        return [
            'JASA PENDUKUNG TEKNIS UP KENDARI 11 SITE-KIT',
            'LAPORAN PROJECT SENTRAL '.strtoupper($unitName),
            'LAPORAN INSPEKSI CHECKLIST 5S5R PREDICTIVE MAINTENANCE (PDM)',
        ];
    }

    public function headerColor(): string
    {
        return 'navy';
    }

    public function perDay(): bool
    {
        return true;
    }

    public static function dayFromDocument(PdmFormDocument $doc): int
    {
        return (new self)->dayOf($doc);
    }

    public function dayRecapMeta(array $header, array $rows): array
    {
        $totalItems = 0;
        $standarMet = 0;
        $perSParts = [];

        foreach (self::ITEMS as $key => $spec) {
            ['items' => $items, 'met' => $met] = self::tally($rows[$key] ?? []);
            $totalItems += $items;
            $standarMet += $met;
            if ($items > 0) {
                $label = ucfirst(strtolower(strtok(substr($spec['title'], 3), ' ') ?: $key));
                $perSParts[] = "{$label}: {$met}/{$items}";
            }
        }

        $pct = $totalItems > 0 ? (int) round($standarMet / $totalItems * 100) : null;

        return [
            'actor' => (string) ($header['pic_pdm'] ?? ''),
            'metric_label' => "{$standarMet} / {$totalItems}".($pct !== null ? " ({$pct}%)" : ''),
            'detail_summary' => implode(' · ', $perSParts),
            'total_items' => $totalItems,
            'standar_met' => $standarMet,
            'kinerja_pct' => $pct,
        ];
    }

    public function fields(): array
    {
        return [
            self::field('nama_pembangkit', 'Nama Pembangkit', group: 'A. IDENTITAS'),
            self::field('tanggal', 'Tanggal Pelaksanaan', 'date', group: 'A. IDENTITAS'),
            self::field('waktu', 'Waktu', 'time', group: 'A. IDENTITAS'),
            self::field('pic_pdm', 'PIC PDM', group: 'A. IDENTITAS'),
            self::field('eviden_foto', 'Eviden (Foto)', 'images', 'footer'),
        ];
    }

    public function defaults(Unit $unit, int $month, int $year, ?Machine $machine): array
    {
        return [
            'nama_pembangkit' => $unit->name,
            'pic_pdm' => (string) PdmPersonnel::forUnit($unit)->first()?->name,
        ];
    }

    public function sections(): array
    {
        $columns = [
            self::col('item', 'Item Pemeriksaan', 'text', ['width' => 170]),
            self::col('standar', 'Standar', 'check', ['align' => 'c', 'width' => 55]),
            self::col('temuan', 'Temuan'),
            self::col('tindak_lanjut', 'Tindak Lanjut'),
            self::col('eviden', 'Eviden', 'image', ['align' => 'c', 'width' => 90]),
        ];

        $sections = [];
        foreach (self::ITEMS as $key => $spec) {
            $sections[] = [
                'key' => $key,
                'title' => $spec['title'],
                'note' => $spec['note'],
                'columns' => $columns,
                'rows' => array_map(fn (string $item): array => ['item' => $item, 'standar' => null], $spec['items']),
            ];
        }

        return $sections;
    }

    /**
     * Akumulatif per S: items checked, items meeting the standar and the kinerja.
     */
    public function summary(array $rows): ?array
    {
        $table = [];
        foreach (self::ITEMS as $key => $spec) {
            ['items' => $items, 'met' => $met] = self::tally($rows[$key] ?? []);
            $table[] = [
                strtoupper(strtok(substr($spec['title'], 3), ' ')),
                (string) $items,
                (string) $met,
                $items > 0 ? round($met / $items * 100).'%' : '-',
            ];
        }

        return ['title' => 'AKUMULATIF', 'columns' => ['Akumulatif', 'Item', 'Sesuai Standar', 'A. Kinerja'], 'rows' => $table];
    }

    /**
     * Rows saved before the Standar tick (rencana/realisasi numbers): a realisasi
     * above zero reads as meeting the standar.
     */
    public function upgradeRow(array $data): array
    {
        if (! array_key_exists('standar', $data) && is_numeric($data['realisasi'] ?? null)) {
            $data['standar'] = (float) $data['realisasi'] > 0 ? '1' : null;
        }

        return $data;
    }

    /**
     * Items of one S and how many meet the standar.
     *
     * @param  list<array<string, string|null>>  $rows
     * @return array{items: int, met: int}
     */
    public static function tally(array $rows): array
    {
        $rows = array_filter($rows, fn (array $row): bool => trim((string) ($row['item'] ?? '')) !== '');
        $met = array_filter($rows, fn (array $row): bool => ($row['standar'] ?? null) === '1');

        return ['items' => count($rows), 'met' => count($met)];
    }
}
