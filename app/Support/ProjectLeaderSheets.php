<?php

namespace App\Support;

use App\Models\ProjectLeaderSheet;

/**
 * The monthly inputs of the Project Leader (user, 2026-12-24): their columns
 * and the rows a month starts with. The page, the validation and the print all
 * read the columns from here. What Master Pegawai already holds (tenaga kerja,
 * BPJS, DPLK, formasi) is not asked again.
 *
 * Rows are stored in {@see ProjectLeaderSheet}, one value per column key; a
 * `check` column holds '1' or null, `jadwal-meeting` also holds the days of its
 * rencana and realisasi.
 */
final class ProjectLeaderSheets
{
    public const ADMINISTRASI = 'jadwal-administrasi';

    public const MEETING = 'jadwal-meeting';

    public const HAK_NORMATIF = 'hak-normatif';

    public const GRATIFIKASI = 'gratifikasi';

    public const RESPON_LAYANAN = 'respon-layanan';

    /** Parts of the Jadwal Perencanaan Administrasi, in print order. */
    public const BAGIAN = [
        'operasi' => 'OPERASI PEMBANGKIT',
        'pemeliharaan' => 'PEMELIHARAAN PEMBANGKIT',
        'logistik' => 'LOGISTIK & GUDANG PEMBANGKIT',
        'k3l' => 'K3L PEMBANGKIT',
    ];

    public const WEEKS = ['w1' => 'Week I', 'w2' => 'Week II', 'w3' => 'Week III', 'w4' => 'Week IV'];

    /** Status of a hak normatif. */
    public const PEMENUHAN = ['terpenuhi' => 'Terpenuhi', 'proses' => 'Proses', 'belum' => 'Belum Terpenuhi'];

    /** Status of a laporan (gratifikasi, pengaduan). */
    public const PENANGANAN = ['diproses' => 'Diproses', 'selesai' => 'Selesai'];

    private const DATE = ['type' => 'date', 'width' => 120];

    private const LONG = ['type' => 'multiline', 'width' => 190, 'max' => 1000];

    /**
     * `required`: the column every filled row needs. `carry`: keys that start
     * empty when a new month takes over the rows of an earlier month; null = a
     * new month starts empty.
     *
     * @var array<string, array{title: string, heading: string, description: string, required: string, carry: list<string>|null, columns: list<array<string, mixed>>}>
     */
    public const SHEETS = [
        self::ADMINISTRASI => [
            'title' => 'Jadwal Administrasi Program',
            'heading' => 'JADWAL PERENCANAAN ADMINISTRASI PROGRAM / KEGIATAN KIT',
            'description' => 'Rencana administrasi program tiap bagian per minggu, dengan target jumlah, frekuensi, dan waktunya.',
            'required' => 'uraian',
            'carry' => [],
            'columns' => [
                ['key' => 'no', 'label' => 'No. Kegiatan', 'type' => 'text', 'width' => 64, 'max' => 8, 'center' => true],
                ['key' => 'uraian', 'label' => 'Uraian Kegiatan', 'type' => 'multiline', 'width' => 320, 'max' => 500],
                ['key' => 'w1', 'label' => 'Week I', 'type' => 'check', 'width' => 58],
                ['key' => 'w2', 'label' => 'Week II', 'type' => 'check', 'width' => 58],
                ['key' => 'w3', 'label' => 'Week III', 'type' => 'check', 'width' => 58],
                ['key' => 'w4', 'label' => 'Week IV', 'type' => 'check', 'width' => 58],
                ['key' => 'jumlah', 'label' => 'JML', 'type' => 'text', 'width' => 52, 'max' => 10, 'center' => true],
                ['key' => 'frekuensi', 'label' => 'Freq', 'type' => 'text', 'width' => 92, 'max' => 40, 'center' => true],
                ['key' => 'waktu', 'label' => 'Waktu', 'type' => 'text', 'width' => 130, 'max' => 60, 'center' => true],
                ['key' => 'keterangan', 'label' => 'Ket.', 'type' => 'multiline', 'width' => 210, 'max' => 300],
            ],
        ],
        self::MEETING => [
            'title' => 'Jadwal Meeting JPT',
            'heading' => 'JADWAL MEETING KONSOLIDASI PROGRAM & LAPORAN JPT PEMBANGKIT',
            'description' => 'Rencana dan realisasi meeting konsolidasi program dan laporan JPT per tanggal.',
            'required' => 'uraian',
            'carry' => ['rencana', 'realisasi', 'keterangan'],
            'columns' => [
                ['key' => 'uraian', 'label' => 'Agenda Meeting', 'type' => 'multiline', 'width' => 280, 'max' => 300],
                ['key' => 'target', 'label' => 'Target', 'type' => 'text', 'width' => 64, 'max' => 3, 'center' => true],
                ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'multiline', 'width' => 200, 'max' => 300],
            ],
        ],
        self::HAK_NORMATIF => [
            'title' => 'Pemenuhan Hak Normatif',
            'heading' => 'PEMENUHAN HAK NORMATIF TENAGA KERJA',
            'description' => 'Pemenuhan hak tenaga kerja tiap bulan. Jumlah peserta BPJS dan DPLK terisi dari Data Tenaga Kerja.',
            'required' => 'uraian',
            'carry' => ['jumlah', 'status', 'tanggal', 'keterangan'],
            'columns' => [
                ['key' => 'uraian', 'label' => 'Hak Normatif', 'type' => 'multiline', 'width' => 300, 'max' => 300],
                ['key' => 'jumlah', 'label' => 'Jumlah TK', 'type' => 'text', 'width' => 90, 'max' => 10, 'center' => true],
                ['key' => 'status', 'label' => 'Status', 'type' => 'select', 'width' => 150, 'options' => self::PEMENUHAN],
                ['key' => 'tanggal', 'label' => 'Tanggal Realisasi', ...self::DATE, 'width' => 140],
                ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'multiline', 'width' => 260, 'max' => 500],
            ],
        ],
        self::GRATIFIKASI => [
            'title' => 'Laporan Gratifikasi & Konflik Kepentingan',
            'heading' => 'LAPORAN GRATIFIKASI, KKN, KONFLIK KEPENTINGAN, PUNGUTAN LIAR, KONDISI KRIMINAL, PSIKOTROPIKA & ALKOHOL',
            'description' => 'Isi hanya bila ada kejadian. Bulan yang kosong tercetak NIHIL.',
            'required' => 'detail',
            'carry' => null,
            'columns' => [
                ['key' => 'tanggal', 'label' => 'Tanggal', ...self::DATE],
                ['key' => 'pelapor', 'label' => 'Nama Pelapor', 'type' => 'text', 'width' => 150, 'max' => 120],
                ['key' => 'jabatan', 'label' => 'Jabatan', 'type' => 'text', 'width' => 130, 'max' => 120],
                ['key' => 'detail', 'label' => 'Detail Insiden', ...self::LONG],
                ['key' => 'kronologi', 'label' => 'Kronologi Kejadian', ...self::LONG],
                ['key' => 'pihak', 'label' => 'Pihak yang Terlibat', 'type' => 'multiline', 'width' => 150, 'max' => 500],
                ['key' => 'kerugian', 'label' => 'Kerugian dan Kerusakan', 'type' => 'multiline', 'width' => 150, 'max' => 500],
                ['key' => 'tindakan', 'label' => 'Tindakan yang Diambil', ...self::LONG],
                ['key' => 'status', 'label' => 'Status', 'type' => 'select', 'width' => 110, 'options' => self::PENANGANAN],
            ],
        ],
        self::RESPON_LAYANAN => [
            'title' => 'Laporan Respon Layanan Publik',
            'heading' => 'LAPORAN RESPON LAYANAN PUBLIK',
            'description' => 'Pengaduan pelanggan dan penanganannya. Bulan yang kosong tercetak NIHIL.',
            'required' => 'jenis',
            'carry' => null,
            'columns' => [
                ['key' => 'tanggal', 'label' => 'Tanggal', ...self::DATE],
                ['key' => 'pelanggan', 'label' => 'Pelanggan', 'type' => 'text', 'width' => 160, 'max' => 160],
                ['key' => 'jenis', 'label' => 'Jenis Pengaduan', 'type' => 'multiline', 'width' => 180, 'max' => 500],
                ['key' => 'waktu', 'label' => 'Waktu Penanganan', 'type' => 'text', 'width' => 140, 'max' => 80],
                ['key' => 'analisa', 'label' => 'Analisa Laporan', ...self::LONG],
                ['key' => 'edukasi', 'label' => 'Edukasi', ...self::LONG],
                ['key' => 'kesimpulan', 'label' => 'Kesimpulan & Evaluasi', ...self::LONG],
                ['key' => 'status', 'label' => 'Status', 'type' => 'select', 'width' => 110, 'options' => self::PENANGANAN],
            ],
        ],
    ];

    /** Rows of a hak normatif whose Jumlah TK is counted from Master Pegawai: uraian contains => employees column. */
    public const REGISTERED = [
        'BPJS Ketenagakerjaan' => 'bpjs_kpj',
        'BPJS Kesehatan' => 'bpjs_health_number',
        'DPLK' => 'dplk_account_number',
    ];

    private const SHIFT_NOTE = 'Mengikuti daily meeting/ meeting shift operasi atau Har.';

    private const RUTIN = 'Sesuai waktu pencatatan rutin, review mingguan';

    private const MINGGUAN = 'Review setiap minggu';

    private const REALISASI = 'Review sesuai waktu realisasi, koordinasi bagian operasi';

    private const M24 = 'max tgl 24 (M -1)';

    private const M22 = 'max tgl 22 (M -1)';

    private const AKHIR = 'max tgl 30/31';

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::SHEETS);
    }

    /**
     * The rows of the first month a unit fills a lembar.
     *
     * @return list<array<string, mixed>>
     */
    public static function defaults(string $sheet): array
    {
        return match ($sheet) {
            self::ADMINISTRASI => self::administrasi(),
            self::MEETING => array_map(fn (array $row): array => ['uraian' => $row[0], 'target' => $row[1], 'keterangan' => null, 'rencana' => [], 'realisasi' => []], [
                ['Meeting konsolidasi program kerja JPT pembangkit', '1'],
                ['Meeting koordinasi mingguan Project Leader dengan seluruh bagian (Operasi, Pemeliharaan, K3L, Logistik, PdM)', '4'],
                ['Meeting evaluasi laporan project dan kelengkapan dokumen tagihan', '1'],
                ['Meeting konsolidasi laporan JPT pembangkit dengan Manager UL', '1'],
            ]),
            self::HAK_NORMATIF => array_map(fn (string $uraian): array => ['uraian' => $uraian, 'jumlah' => null, 'status' => null, 'tanggal' => null, 'keterangan' => null], [
                'Pembayaran upah bulanan',
                'Pembayaran upah lembur',
                'Penyerahan slip upah',
                'Tunjangan Hari Raya (THR) keagamaan',
                'BPJS Ketenagakerjaan',
                'BPJS Kesehatan',
                'DPLK',
                'Hak cuti dan istirahat kerja',
                'Alat pelindung diri (APD) dan pakaian kerja',
                'Pemeriksaan kesehatan tenaga kerja',
            ]),
            default => [],
        };
    }

    /**
     * Parts I–III were cut off in the user's picture and follow the kegiatan of
     * the SLA; part IV is as pictured. A target written once, on the first line
     * of a kegiatan, counts for all of its lines.
     *
     * @return list<array<string, string|null>>
     */
    private static function administrasi(): array
    {
        $input = fn (int $no): array => self::kegiatan($no, 'Melaksanakan input data rutin aplikasi on line pembangkit', '4', ['1', '20 kali/bln', self::AKHIR, self::RUTIN], '1set dokumen/ laporan input data rutin aplikasi on line pembangkit');
        $jadwal = fn (int $no, string $uraian, string $bagian, array $items): array => [
            self::row((string) $no, $uraian, '', [null, null, null, self::SHIFT_NOTE]),
            self::row(null, "Jadwal {$bagian} KIT;"),
            ...array_map(fn (string $item): array => str_contains($item, '5S 5R')
                ? self::row(null, "- {$item}", '1234', ['4', '1 kali/bln', self::M24])
                : self::row(null, "- {$item}", '3', ['1', '1 kali/bln', self::M24]), $items),
        ];
        $set = fn (int $no, string $uraian, array $items, string $weeks, array $target, string $heading = 'Set Dokumen;'): array => [
            self::row((string) $no, $uraian, '', $target),
            self::row(null, $heading),
            ...array_map(fn (string $item): array => self::row(null, "- {$item}", $weeks), $items),
        ];

        $parts = [
            'operasi' => [
                ...$jadwal(1, 'Rencana program/kegiatan, jadwal shift dan jadwal operasi KIT', 'Operasi', ['Jadwal shift operasi KIT', 'Jadwal kegiatan FLM KIT', 'Jadwal kegiatan blackstart KIT', 'Jadwal Program 5S 5R operasi KIT', 'Jadwal meeting shift operasi KIT', 'Jadwal inventarisasi operasi KIT', 'Jadwal pembuatan IK operasi KIT']),
                ...$set(2, 'Membuat IK dan review IK rutin operasi KIT', ['dokumen IK/ review IK operasi KIT'], '3', ['2', '1 kali/bln', self::M22]),
                ...self::kegiatan(3, 'Membuat data teknis mesin dan peralatan pembangkit', '3', ['5', '1 kali/bln', self::M22], '1set dokumen data teknis mesin dan peralatan pembangkit'),
                ...self::kegiatan(4, 'Membuat laporan/checklist kesiapan sistem blackstart', '3', ['1', '1 kali/bln', self::M22], '1set laporan/checklist kesiapan sistem blackstart'),
                ...self::kegiatan(5, 'Membuat laporan comissioning, NDC, performance test mesin dan peralatan pembangkit', '4', ['1', 'Tentative', self::AKHIR, self::REALISASI], '1set laporan comissioning, NDC, performance test'),
                ...self::kegiatan(6, 'Membuat laporan maturity level bagian operasi pembangkit', '4', ['1', '1 kali/semester', self::AKHIR]),
                ...self::kegiatan(7, 'Membuat laporan operasi pembangkit', '4', ['1', '1 kali/bln', self::AKHIR, self::MINGGUAN]),
                ...self::kegiatan(8, 'Membuat dokumen peralatan, material dan tools operasi', '3', ['1', '4 kali/bln', self::M22, self::MINGGUAN]),
                ...$set(9, 'Mengisi Logbook mutasi, Absensi shift/ meeting shift', ['Absensi', 'Kesiapan APD', 'Kesiapan material & peralatan', 'Realisasi kegiatan operasi', 'meeting shift'], '4', ['1', '30 kali/bln', self::AKHIR, self::RUTIN], 'Logbook mutasi shift;'),
                ...self::kegiatan(10, 'Pemeriksaan rutin kondisi mesin, peralatan, panel-panel, dan instalasi pembangkit', '4', ['1', '30 kali/bln', self::AKHIR, self::RUTIN], '1set patrol check pembangkit'),
                ...self::kegiatan(11, 'Penerimaan, pemeriksaan dan pengisian resource pembangkit (Oli, BBM, Air pendingin, bahan kimia)', '4', ['1', 'Tentative', self::AKHIR, self::RUTIN], '1set dokumen transaksi dan stok resource pembangkit'),
                ...self::kegiatan(12, 'Memonitoring dan mengkoordinasikan pengoperasian mesin dan peralatan pembangkit', '4', ['1', '30 kali/bln', self::AKHIR, self::RUTIN], '1set logsheet dan laporan operator'),
                ...self::kegiatan(13, 'Melaporkan kondisi abnormal mesin, peralatan bantu dan instalasi pembangkit', '4', ['1', 'Tentative', self::AKHIR, self::REALISASI], '1set laporan kondisi abnormal'),
                ...self::kegiatan(14, 'Melaksanakan FLM mesin dan peralatan pembangkit', '1234', ['4', '30 kali/bln', self::AKHIR, self::RUTIN], '1set laporan FLM pembangkit'),
                ...self::kegiatan(15, 'Melaksanakan 5S 5R operasi', '1234', ['4', '5 kali/bln', self::M22], '1set dokumen/ laporan 5S 5R operasi'),
                ...self::kegiatan(16, 'Melaksanakan PtW operasi', '3', ['1', 'Tentative', self::M22, self::REALISASI], '1set dokumen/ laporan PtW operasi'),
                ...self::kegiatan(17, 'Respon pelaporan kondisi abnormal dan gangguan pembangkit', '4', ['1', 'Tentative', self::AKHIR, self::REALISASI], '1set laporan/data gangguan pembangkit'),
                ...$input(18),
            ],
            'pemeliharaan' => [
                ...$jadwal(1, 'Rencana program/kegiatan, jadwal piket dan jadwal pemeliharaan KIT', 'Pemeliharaan', ['Jadwal kegiatan harian pemeliharaan KIT', 'Jadwal pemeliharaan rutin P0 - P5 KIT', 'Jadwal piket pemeliharaan KIT (on call)', 'Jadwal piket patrol check pemeliharaan KIT', 'Jadwal Program 5S 5R pemeliharaan KIT', 'Jadwal meeting pemeliharaan KIT', 'Jadwal pembuatan IK pemeliharaan KIT']),
                ...$set(2, 'Membuat IK dan review IK rutin pemeliharaan KIT', ['dokumen IK/ review IK pemeliharaan KIT'], '3', ['2', '1 kali/bln', self::M22]),
                ...$set(3, 'Membuat laporan/checklist pemeliharaan KIT', ['Job Plan dan Job card', 'SR PM & CM', 'Laporan kegiatan pemeliharaan'], '4', ['1', '20 kali/bln', self::AKHIR, self::RUTIN]),
                ...self::kegiatan(4, 'Membuat laporan maturity level bagian pemeliharaan pembangkit', '4', ['1', '1 kali/semester', self::AKHIR]),
                ...self::kegiatan(5, 'Membuat laporan pemeliharaan pembangkit', '4', ['1', '1 kali/bln', self::AKHIR, self::MINGGUAN]),
                ...self::kegiatan(6, 'Membuat dokumen peralatan, material dan tools pemeliharaan', '3', ['1', '4 kali/bln', self::M22, self::MINGGUAN]),
                ...$set(7, 'Mengisi Logbook pemeliharaan, Absensi/ daily meeting', ['Absensi', 'Kesiapan APD', 'Kesiapan material & peralatan', 'Realisasi kegiatan pemeliharaan', 'daily meeting'], '4', ['1', '20 kali/bln', self::AKHIR, self::RUTIN], 'Logbook mutasi harian;'),
                ...self::kegiatan(8, 'Pemeliharaan rutin kondisi mesin, peralatan, panel-panel, dan instalasi pembangkit', '4', ['1', '4 kali/bln', self::AKHIR, self::RUTIN], '1set patrol check pemeliharaan pembangkit'),
                ...self::kegiatan(9, 'Melaporkan kondisi abnormal mesin, peralatan bantu dan instalasi pembangkit', '4', ['1', 'Tentative', self::AKHIR, self::REALISASI], '1set laporan kondisi abnormal'),
                ...self::kegiatan(10, 'Melaksanakan 5S 5R pemeliharaan', '1234', ['4', '5 kali/bln', self::M22], '1set dokumen/ laporan 5S 5R pemeliharaan'),
                ...self::kegiatan(11, 'Mendukung pelaksanaan PtW pembangkit', '3', ['1', 'Tentative', self::M22, self::REALISASI], '1set dokumen/ laporan PtW pemeliharaan'),
                ...$input(12),
            ],
            'logistik' => [
                ...$jadwal(1, 'Rencana program/kegiatan, timeline dan jadwal Logistic & Gudang', 'Logistic & Gudang', ['Jadwal kegiatan harian Logistic & Gudang', 'Jadwal pemeliharaan Logistic & Gudang', 'Jadwal piket Logistic & Gudang (on call)', 'Jadwal piket patrol check Logistic & Gudang', 'Jadwal Program 5S 5R Logistic & Gudang', 'Jadwal meeting Logistic & Gudang', 'Jadwal pembuatan IK Logistic & Gudang']),
                ...$set(2, 'Membuat IK dan review IK rutin Logistic & Gudang', ['dokumen IK/ review IK Logistic & Gudang'], '3', ['2', '1 kali/bln', self::M22]),
                ...self::kegiatan(3, 'Membuat laporan maturity level bagian Logistic & Gudang', '4', ['1', '1 kali/semester', self::AKHIR]),
                ...self::kegiatan(4, 'Membuat laporan Logistic & Gudang pembangkit', '4', ['1', '1 kali/bln', self::AKHIR, self::MINGGUAN]),
                ...self::kegiatan(5, 'Menginventarisasi peralatan, material dan tools semua bagian', '3', ['1', '4 kali/bln', self::M22, self::MINGGUAN], '1set dokumen peralatan, material dan tools pembangkit'),
                ...$set(6, 'Mengisi Logbook kegiatan, Absensi/ daily meeting Logistic & Gudang', ['Absensi', 'Kesiapan APD', 'Realisasi kegiatan Logistic & Gudang', 'daily meeting'], '4', ['1', '20 kali/bln', self::AKHIR, self::RUTIN], 'Logbook mutasi harian;'),
                ...self::kegiatan(7, 'Melaksanakan pemeliharaan rutin Logistic & Gudang sesuai jadwal', '4', ['1', '4 kali/bln', self::AKHIR, self::RUTIN], '1set laporan pembersihan dan inventarisasi gudang'),
                ...self::kegiatan(8, 'Mendukung ketersediaan material untuk pemeliharaan korektif pembangkit', '4', ['1', 'Tentative', self::AKHIR, self::REALISASI], '1set data transaksi material'),
                ...self::kegiatan(9, 'Melaksanakan penerimaan dan pengeluaran material gudang', '4', ['1', '20 kali/bln', self::AKHIR, self::RUTIN], '1set dokumen penerimaan dan pengeluaran material'),
                ...self::kegiatan(10, 'Melaksanakan 5S 5R Logistic & Gudang', '1234', ['4', '15 kali/bln', self::M22], '1set dokumen/ laporan 5S 5R Logistic & Gudang'),
                ...$set(11, 'Membuat dan mengusulkan kertas kerja Logistic & Gudang', ['Dokumen usulan data material ellips', 'Dokumen RoP, RoQ, ILT stok tools dan material'], '3', ['1', '1 kali/bln', self::M22]),
                ...self::kegiatan(12, 'Mendukung pelaksanaan PtW Logistic & Gudang', '3', ['1', 'Tentative', self::M22, self::REALISASI], '1set dokumen/ laporan PtW Logistic & Gudang'),
                ...$input(13),
            ],
            'k3l' => [
                ...$jadwal(1, 'Rencana program/kegiatan, jadwal piket dan jadwal K3L KIT', 'K3L', ['Jadwal kegiatan harian K3L KIT', 'Jadwal kegiatan piket K3L KIT (on call)', 'Jadwal piket patrol check K3L KIT', 'Jadwal Program 5S 5R K3L KIT', 'Jadwal Meeting K3L KIT', 'Jadwal pembuatan IK K3L KIT']),
                ...$set(2, 'Membuat IK dan review IK rutin K3L KIT', ['dokumen IK/ review IK K3L KIT', 'dokumen IK/ review IK semua bagian KIT'], '3', ['2', '1 kali/bln', self::M22]),
                ...$set(3, 'Membuat laporan/ checklist K3L KIT', ['Laporan kegiatan patrol check K3L KIT', 'Laporan Unsafe action & unsafe condition K3L KIT'], '3', ['1', '20 kali/bln', self::M22]),
                ...$set(4, 'Melaksanakan dan mengawasi penggunaan safety tenaga kerja', ['Laporan peralatan dan APD K3L KIT', 'Laporan pengawasan APD semua bagian KIT'], '3', ['1', '1 kali/bln', self::M22]),
                ...self::kegiatan(5, 'Membuat laporan K3L KIT pembangkit', '4', ['1', '1 kali/bln', self::AKHIR, self::MINGGUAN]),
                ...self::kegiatan(6, 'Membuat dokumen peralatan, material dan tools K3L KIT', '3', ['1', '4 kali/bln', self::M22, self::MINGGUAN]),
                ...$set(7, 'Mengisi Logbook mutasi, Absensi/ meeting K3L KIT', ['Absensi', 'Kesiapan APD', 'Kesiapan material & peralatan', 'Realisasi kegiatan pemeliharaan', 'daily meeting dan meeting shift', 'kondisi K3 (unsafe action & unsafe condition)'], '4', ['1', '20 kali/bln', self::AKHIR, self::RUTIN], 'Logbook mutasi harian;'),
                ...self::kegiatan(8, 'Kegiatan pemeriksaan & pemeliharaan rutin kondisi K3L KIT', '4', ['1', '4 kali/bln', self::AKHIR, self::RUTIN]),
                ...$set(9, 'Memastikan kesiapan sistem fire fighting pembangkit', ['Laporan peralatan dan APD K3L KIT', 'Laporan peralatan fire fighting KIT'], '4', ['1', '4 kali/bln', self::AKHIR, self::RUTIN]),
                ...self::kegiatan(10, 'Membuat usulan rambu-rambu (kesehatan dan keselamatan)', '4', ['1', '1 kali/bln', self::AKHIR, self::MINGGUAN], '1set dokumen rambu-rambu K3L KIT'),
                ...self::kegiatan(11, 'Melaksanakan 5S 5R K3L KIT', '1234', ['4', '15 kali/bln', self::M22], '1set dokumen/ laporan 5S 5R K3L KIT'),
                ...self::kegiatan(12, 'Mendukung pelaksanaan PtW operasi', '3', ['1', 'Tentative', self::M22, self::REALISASI], '1set dokumen/ laporan PtW operasi'),
                ...$input(13),
            ],
        ];

        $rows = [];
        foreach ($parts as $bagian => $lines) {
            foreach ($lines as $line) {
                $rows[] = ['bagian' => $bagian, ...$line];
            }
        }

        return $rows;
    }

    /**
     * A kegiatan on one line: its name, the document under it, its weeks and target.
     *
     * @param  array{0: string|null, 1: string|null, 2: string|null, 3?: string|null}  $target
     * @return list<array<string, string|null>>
     */
    private static function kegiatan(int $no, string $uraian, string $weeks, array $target, ?string $document = null): array
    {
        return [self::row((string) $no, $document === null ? $uraian : "{$uraian}\n{$document}", $weeks, $target)];
    }

    /**
     * @param  string  $weeks  the weeks with a tick, e.g. "3" or "1234"
     * @param  list<string|null>  $target  [jumlah, frekuensi, waktu, keterangan]
     * @return array<string, string|null>
     */
    private static function row(?string $no, string $uraian, string $weeks = '', array $target = []): array
    {
        return [
            'no' => $no,
            'uraian' => $uraian,
            'w1' => str_contains($weeks, '1') ? '1' : null,
            'w2' => str_contains($weeks, '2') ? '1' : null,
            'w3' => str_contains($weeks, '3') ? '1' : null,
            'w4' => str_contains($weeks, '4') ? '1' : null,
            'jumlah' => $target[0] ?? null,
            'frekuensi' => $target[1] ?? null,
            'waktu' => $target[2] ?? null,
            'keterangan' => $target[3] ?? null,
        ];
    }
}
