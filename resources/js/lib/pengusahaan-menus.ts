import {
    Activity,
    AlertTriangle,
    Award,
    BellRing,
    BookUser,
    Boxes,
    BriefcaseMedical,
    Building2,
    CalendarClock,
    CalendarRange,
    Cctv,
    ClipboardCheck,
    ClipboardList,
    Clock,
    Container,
    Cog,
    Droplet,
    Droplets,
    FileSignature,
    FileSpreadsheet,
    Flame,
    Fuel,
    Gauge,
    HardHat,
    LifeBuoy,
    NotebookPen,
    PackageSearch,
    Plug,
    Power,
    ShieldAlert,
    ShieldCheck,
    Signpost,
    SquarePen,
    Timer,
    Hourglass,
    Truck,
    UserCheck,
    UserX,
    Wrench,
    Zap,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { MenuFill } from '@/lib/menu-fill';
import harServiceRequest from '@/routes/har/input/service-request';
import harWorkOrder from '@/routes/har/input/work-order';
import harPengusahaan from '@/routes/har/pengusahaan';
import harPengusahaanInputLogistik from '@/routes/har/pengusahaan/input-logistik';
import harPengusahaanLaporanKegiatan from '@/routes/har/pengusahaan/laporan-kegiatan';
import harPengusahaanRencanaRealisasi from '@/routes/har/pengusahaan/rencana-realisasi';
import k3Pengusahaan from '@/routes/k3/pengusahaan';
import k3PengusahaanAlatTanggapDarurat from '@/routes/k3/pengusahaan/alat-tanggap-darurat';
import k3PengusahaanAparApab from '@/routes/k3/pengusahaan/apar-apab';
import k3PengusahaanApat from '@/routes/k3/pengusahaan/apat';
import k3PengusahaanApelKeamanan from '@/routes/k3/pengusahaan/apel-keamanan';
import k3PengusahaanBukuTamu from '@/routes/k3/pengusahaan/buku-tamu';
import k3PengusahaanCertificate from '@/routes/k3/pengusahaan/certificate';
import k3PengusahaanEmergencyFacility from '@/routes/k3/pengusahaan/emergency-facility';
import k3PengusahaanEvaluasiPengujian from '@/routes/k3/pengusahaan/evaluasi-pengujian';
import k3PengusahaanFireAlarm from '@/routes/k3/pengusahaan/fire-alarm';
import k3PengusahaanHydrant from '@/routes/k3/pengusahaan/hydrant';
import k3PengusahaanInspeksiRambu from '@/routes/k3/pengusahaan/inspeksi-rambu';
import k3PengusahaanInspeksiTempatKerja from '@/routes/k3/pengusahaan/inspeksi-tempat-kerja';
import k3PengusahaanInventarisApd from '@/routes/k3/pengusahaan/inventaris-apd';
import k3PengusahaanJamKerja from '@/routes/k3/pengusahaan/jam-kerja';
import k3PengusahaanJamKerjaBulanan from '@/routes/k3/pengusahaan/jam-kerja-bulanan';
import k3PengusahaanKecelakaanInstalasi from '@/routes/k3/pengusahaan/kecelakaan-instalasi';
import k3PengusahaanKecelakaanMasyarakat from '@/routes/k3/pengusahaan/kecelakaan-masyarakat';
import k3PengusahaanLaporanCctv from '@/routes/k3/pengusahaan/laporan-cctv';
import k3PengusahaanMetodePengujian from '@/routes/k3/pengusahaan/metode-pengujian';
import k3PengusahaanPatrolSecurity from '@/routes/k3/pengusahaan/patrol-security';
import k3PengusahaanPemeriksaanP3k from '@/routes/k3/pengusahaan/pemeriksaan-p3k';
import k3PengusahaanTimeFrame from '@/routes/k3/pengusahaan/time-frame';
import operasiPengusahaan from '@/routes/operasi/pengusahaan';
import operasiPengusahaanBaFisikPelumas from '@/routes/operasi/pengusahaan/ba-fisik-pelumas';
import operasiPengusahaanBebanTinggi from '@/routes/operasi/pengusahaan/beban-tinggi';
import operasiPengusahaanBeritaAcara from '@/routes/operasi/pengusahaan/berita-acara';
import operasiPengusahaanDailyReport from '@/routes/operasi/pengusahaan/daily-report';
import operasiPengusahaanEnergiDibangkit from '@/routes/operasi/pengusahaan/energi-dibangkit';
import operasiPengusahaanEnergiPemakaianSendiri from '@/routes/operasi/pengusahaan/energi-pemakaian-sendiri';
import operasiPengusahaanFjk from '@/routes/operasi/pengusahaan/fjk';
import operasiPengusahaanInventarisMesin from '@/routes/operasi/pengusahaan/inventaris-mesin';
import operasiPengusahaanJamPembangkit from '@/routes/operasi/pengusahaan/jam-pembangkit';
import operasiPengusahaanKaliGangguan from '@/routes/operasi/pengusahaan/kali-gangguan';
import operasiPengusahaanKinerja from '@/routes/operasi/pengusahaan/kinerja';
import operasiPengusahaanKinerjaTermal from '@/routes/operasi/pengusahaan/kinerja-termal';
import operasiPengusahaanKwhRekap from '@/routes/operasi/pengusahaan/kwh-rekap';
import operasiPengusahaanKwhTp from '@/routes/operasi/pengusahaan/kwh-tp';
import operasiPengusahaanPelumasTambahGanti from '@/routes/operasi/pengusahaan/pelumas-tambah-ganti';
import operasiPengusahaanPemakaianBbm from '@/routes/operasi/pengusahaan/pemakaian-bbm';
import operasiPengusahaanPemakaianPelumas from '@/routes/operasi/pengusahaan/pemakaian-pelumas';
import operasiPengusahaanPerincianBbm from '@/routes/operasi/pengusahaan/perincian-bbm';
import operasiPengusahaanPerincianPelumas from '@/routes/operasi/pengusahaan/perincian-pelumas';
import operasiPengusahaanPersediaanBbm from '@/routes/operasi/pengusahaan/persediaan-bbm';
import operasiPengusahaanPersediaanPelumas from '@/routes/operasi/pengusahaan/persediaan-pelumas';
import operasiPengusahaanRekapBbm from '@/routes/operasi/pengusahaan/rekap-bbm';
import operasiPengusahaanRekapPelumas from '@/routes/operasi/pengusahaan/rekap-pelumas';
import operasiPengusahaanRekapPenerimaanBbm from '@/routes/operasi/pengusahaan/rekap-penerimaan-bbm';
import operasiPengusahaanSfc from '@/routes/operasi/pengusahaan/sfc';
import operasiPengusahaanSfcNetto from '@/routes/operasi/pengusahaan/sfc-netto';
import operasiPengusahaanStandKwh from '@/routes/operasi/pengusahaan/stand-kwh';
import operasiPengusahaanStandMeter from '@/routes/operasi/pengusahaan/stand-meter';
import operasiPengusahaanStartStopMesin from '@/routes/operasi/pengusahaan/start-stop-mesin';
import operasiPengusahaanTaraKalor from '@/routes/operasi/pengusahaan/tara-kalor';
import operasiPengusahaanTugBbm from '@/routes/operasi/pengusahaan/tug-bbm';
import operasiPengusahaanTugPelumas from '@/routes/operasi/pengusahaan/tug-pelumas';

/** The operators' permission to fill the Operasi inputs. */
export const OPERATOR_PENGUSAHAAN_INPUT = 'operasi.pengusahaan.input';

/**
 * The Koordinator Operasi and Koordinator K3 fill the inputs of their divisi
 * too (user, 2026-12-29), without the Berita Acara, Formulir and Laporan.
 */
export const KOORDINATOR_OPERASI_INPUT = 'operasi.pengusahaan.input_all';
export const KOORDINATOR_K3_INPUT = 'k3.pengusahaan.input';

/** The HAR Pengusahaan inputs also opened to Harmes, Harlist & Koordinator Pemeliharaan. */
export const HAR_PENGUSAHAAN_INPUT_PERMISSIONS = [
    'har.lapangan.schedule',
    'har.lapangan.laporan_kegiatan',
    'har.lapangan.input_logistik',
] as const;

/**
 * Akses 2 — Pengusahaan (Team Leader & Staf) of Operasi, Pemeliharaan & K3.
 *
 * Akses 1 — Laporan Project (Project Leader & Koordinator) keeps the existing
 * Jadwal / Input / Formulir menus. Akses 2 has its own menu per module (the
 * sections below, each a hub page), shown to roles holding the module's
 * `*.pengusahaan.view` permission — set per role in Role & Akses. Both
 * reports (Laporan Pembangkit & Laporan Pengusahaan) share one door: the
 * module's Laporan page, each card behind its own permission.
 *
 * To add a TL/Staf page: build the page (its controller authorises with the
 * module's pengusahaan permission, or a new permission of its own), then
 * append it to PENGUSAHAAN_MENUS with its module, section & `fill`. Nothing else
 * needs to change: the hub page and the sidebar read this list.
 */
export type PengusahaanModuleKey = 'operasi' | 'har' | 'k3';

export type PengusahaanSectionKey = 'input' | 'formulir';

export const PENGUSAHAAN_MODULES: {
    key: PengusahaanModuleKey;
    title: string;
    /** The report its inputs fill, as named on the Laporan page. */
    report: string;
    /** That report as the menus name it: "Input Laporan K3". */
    menuReport: string;
    /** Any one of these opens the module's Pengusahaan menus. */
    permission: string | string[];
    hub: (section: PengusahaanSectionKey) => string;
}[] = [
    {
        key: 'operasi',
        title: 'Operasi',
        report: 'Laporan Operasi',
        menuReport: 'Laporan Operasi',
        // The operators & the Koordinator Operasi fill the Operasi inputs too.
        permission: [
            'operasi.pengusahaan.view',
            OPERATOR_PENGUSAHAAN_INPUT,
            KOORDINATOR_OPERASI_INPUT,
        ],
        hub: (section) => operasiPengusahaan.index(section).url,
    },
    {
        key: 'har',
        title: 'Pemeliharaan',
        report: 'Laporan Pemeliharaan',
        menuReport: 'Laporan Pemeliharaan',
        permission: [
            'har.pengusahaan.view',
            ...HAR_PENGUSAHAAN_INPUT_PERMISSIONS,
        ],
        hub: (section) => harPengusahaan.index(section).url,
    },
    {
        key: 'k3',
        title: 'K3 & Keamanan',
        report: 'Laporan K3 & Keamanan',
        menuReport: 'Laporan K3',
        permission: ['k3.pengusahaan.view', KOORDINATOR_K3_INPUT],
        hub: (section) => k3Pengusahaan.index(section).url,
    },
];

/**
 * The menu sections of every module's Akses 2 (no Jadwal), in order (mirrors
 * PengusahaanController::SECTIONS). `modules` renames a section for one module:
 * Operasi's Formulir holds its Berita Acara (and TUG 9).
 */
export const PENGUSAHAAN_SECTIONS: {
    key: PengusahaanSectionKey;
    title: string;
    icon: LucideIcon;
    modules?: Partial<
        Record<PengusahaanModuleKey, { title: string; icon: LucideIcon }>
    >;
}[] = [
    { key: 'input', title: 'Input', icon: SquarePen },
    {
        key: 'formulir',
        title: 'Formulir',
        icon: ClipboardCheck,
        modules: { operasi: { title: 'Berita Acara', icon: FileSignature } },
    },
];

/** The title and icon of a section for one module. */
export function pengusahaanSection(
    key: PengusahaanSectionKey,
    module: PengusahaanModuleKey,
): { title: string; icon: LucideIcon } {
    const section = PENGUSAHAAN_SECTIONS.find((item) => item.key === key)!;

    return section.modules?.[module] ?? section;
}

/**
 * The menu name of a section: after the report it fills ("Input Laporan
 * Operasi", user 2026-12-30), so it reads apart from the Akses 1 "Input Laporan
 * Project". A section with a name of its own (Berita Acara) keeps it.
 */
export function pengusahaanMenuTitle(
    key: PengusahaanSectionKey,
    module: PengusahaanModuleKey,
): string {
    const { title } = pengusahaanSection(key, module);
    const section = PENGUSAHAAN_SECTIONS.find((item) => item.key === key)!;
    const { menuReport } = PENGUSAHAAN_MODULES.find(
        (item) => item.key === module,
    )!;

    return section.modules?.[module] ? title : `${title} ${menuReport}`;
}

/** The sub-headings of a hub, in display order. */
export const PENGUSAHAAN_MENU_GROUPS = [
    'Bahan Bakar',
    'Pelumas',
    'kWh',
    'Rekap',
] as const;

export type PengusahaanMenuGroup = (typeof PENGUSAHAAN_MENU_GROUPS)[number];

export type PengusahaanMenu = {
    module: PengusahaanModuleKey;
    section: PengusahaanSectionKey;
    title: string;
    description: string;
    /** What must be typed and what fills itself (user, 2026-12-30); checked against the page's controller. */
    fill: MenuFill;
    icon: LucideIcon;
    /** Page URL; null while the page is still being built (shown disabled). */
    href: string | null;
    /** Shown only to users holding this permission, or one of these (Role & Akses). */
    permission: string | string[];
    /** A sub-heading inside the section's hub (Operasi Input); none = the section's main list. */
    group?: PengusahaanMenuGroup;
    /**
     * The Inertia page the menu opens; defaults to
     * `pengusahaan/{module}/{last URL segment}/index` (see .ai/rules/pengusahaan.md).
     */
    component?: string;
};

/** The Inertia page component a Pengusahaan menu opens (used by the phone shell). */
export function pengusahaanComponent(menu: PengusahaanMenu): string {
    return (
        menu.component ??
        `pengusahaan/${menu.module}/${(menu.href ?? '').split('?')[0].split('/').filter(Boolean).pop()}/index`
    );
}

const MENUS: PengusahaanMenu[] = [
    {
        module: 'operasi',
        section: 'input',
        group: 'Bahan Bakar',
        title: 'Stand Flow Meter BBM',
        description:
            'Stand meter BBM harian per mesin, pemakaian terkalibrasi, administrasi, dan selisih terhadap realisasi sounding.',
        fill: {
            kind: 'isi',
            isi: 'pemakaian real (sounding) tiap hari',
            otomatis: 'stand flow meter dari Opname BBM operator',
        },
        icon: Gauge,
        href: operasiPengusahaanStandMeter.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/stand-meter/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'Pelumas',
        title: 'Pemakaian Pelumas',
        description:
            'Pemakaian pelumas bulanan per jenis pelumas dan mesin pembangkit.',
        fill: {
            kind: 'isi',
            isi: 'pelumas tambah dan pelumas ganti per mesin tiap hari',
        },
        icon: Droplets,
        href: operasiPengusahaanPemakaianPelumas.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/pemakaian-pelumas/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'Pelumas',
        title: 'Pelumas Tambah & Ganti',
        description:
            'Rincian pelumas tambah dan pelumas ganti per mesin per hari.',
        fill: {
            kind: 'lihat',
            otomatis: 'dari Pemakaian Pelumas',
        },
        icon: Droplet,
        href: operasiPengusahaanPelumasTambahGanti.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/pelumas-tambah-ganti/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'Pelumas',
        title: 'Persediaan Pelumas',
        description:
            'Persediaan awal, penerimaan, pemakaian, TUG 8/10, over flow dan saldo akhir pelumas per hari, dengan rekap Periode I–III.',
        fill: {
            kind: 'isi',
            isi: 'penerimaan, TUG 8, TUG 10, dan over flow',
            otomatis:
                'persediaan awal dari bulan lalu, pemakaian dari Pemakaian Pelumas',
        },
        icon: Container,
        href: operasiPengusahaanPersediaanPelumas.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/persediaan-pelumas/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'Pelumas',
        title: 'Perincian Minyak Pelumas',
        description:
            'Persediaan awal, penerimaan, pemakaian mesin, pengiriman ke unit dan sisa pelumas per jenis dalam satu bulan.',
        fill: {
            kind: 'otomatis',
            isi: 'pengembalian, pemakaian non mesin, pengiriman ke unit, dan sisa fisik',
            otomatis: 'dari Persediaan Pelumas dan Pemakaian Pelumas',
        },
        icon: ClipboardList,
        href: operasiPengusahaanPerincianPelumas.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/perincian-pelumas/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'Pelumas',
        title: 'Rekap Pelumas',
        description:
            'Pemakaian pelumas & grease per mesin dan alat bantu, sisa persediaan kartu dan fisik.',
        fill: {
            kind: 'otomatis',
            isi: 'pemakaian alat bantu dan sisa fisik',
            otomatis: 'dari Persediaan Pelumas dan Pemakaian Pelumas',
        },
        icon: FileSpreadsheet,
        href: operasiPengusahaanRekapPelumas.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/rekap-pelumas/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'Bahan Bakar',
        title: 'Pemakaian Bahan Bakar',
        description: 'Pemakaian BBM harian (liter) per jenis BBM dan mesin.',
        fill: {
            kind: 'otomatis',
            otomatis: 'dari Stand Flow Meter BBM',
        },
        icon: Fuel,
        href: operasiPengusahaanPemakaianBbm.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/pemakaian-bbm/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'Bahan Bakar',
        title: 'Rekap Penerimaan BBM',
        description:
            'Penerimaan BBM via mobil transportir & kapal; koreksi di sini tidak mengubah data Fuel Facility.',
        fill: {
            kind: 'otomatis',
            isi: 'penerimaan yang belum dicatat Fuel Facility',
            otomatis: 'dari Penerimaan BBM Fuel Facility',
        },
        icon: Truck,
        href: operasiPengusahaanRekapPenerimaanBbm.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/rekap-penerimaan-bbm/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'Bahan Bakar',
        title: 'Persediaan Bahan Bakar',
        description:
            'Persediaan awal, penerimaan, pemakaian, pengiriman dan saldo akhir BBM per hari, dengan rekap Periode I–IV.',
        fill: {
            kind: 'otomatis',
            isi: 'pengiriman (TUG 8 / Kembali Sewa SMP) dan Pinjam THAS',
            otomatis:
                'persediaan awal dari bulan lalu, penerimaan dari Fuel Facility, pemakaian dari Pemakaian Bahan Bakar',
        },
        icon: Container,
        href: operasiPengusahaanPersediaanBbm.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/persediaan-bbm/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'Bahan Bakar',
        title: 'Perincian Bahan Bakar',
        description:
            'Kapasitas tangki, persediaan, penerimaan per periode, pemakaian, pengiriman dan sisa per jenis BBM dalam satu bulan.',
        fill: {
            kind: 'isi',
            isi: 'sisa fisik (sounding), pengembalian TUG 10, dan koreksi',
            otomatis: 'dari Persediaan Bahan Bakar dan Pemakaian Bahan Bakar',
        },
        icon: ClipboardList,
        href: operasiPengusahaanPerincianBbm.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/perincian-bbm/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'Bahan Bakar',
        title: 'Rekap Bahan Bakar',
        description:
            'Pemakaian bahan bakar per mesin: pemakaian mesin, on operasi / test, cuci HAR dan bocor per jenis BBM.',
        fill: {
            kind: 'otomatis',
            isi: 'pemakaian on operasi / test, cuci HAR, dan bocor',
            otomatis: 'dari Persediaan Bahan Bakar dan Pemakaian Bahan Bakar',
        },
        icon: FileSpreadsheet,
        href: operasiPengusahaanRekapBbm.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/rekap-bbm/index',
    },
    {
        module: 'operasi',
        section: 'input',
        title: 'Start Stop Mesin',
        description: 'Jam start, CBG on, CBG off dan stop tiap mesin.',
        fill: {
            kind: 'otomatis',
            isi: 'start stop yang belum dicatat operator',
            otomatis:
                'dari Start Stop Engine operator; perubahan di sini ikut mengubah data operator',
        },
        icon: Power,
        href: operasiPengusahaanStartStopMesin.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/start-stop-mesin/index',
    },
    {
        module: 'operasi',
        section: 'input',
        title: 'Jam Pembangkit',
        description:
            'Jam operasi, pemeliharaan (PO), MO, gangguan dan standby tiap mesin per hari dalam satu tabel.',
        fill: {
            kind: 'otomatis',
            isi: 'jam pada hari yang tidak ada logsheetnya',
            otomatis: 'dari status mesin di Logsheet Operator',
        },
        icon: Timer,
        href: operasiPengusahaanJamPembangkit.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/jam-pembangkit/index',
    },
    {
        module: 'operasi',
        section: 'input',
        title: 'FJK Mesin',
        description:
            'Realisasi jam kerja bulanan tiap mesin (JK, JSMO, JSI, JSB, TO/SO/MO).',
        fill: {
            kind: 'otomatis',
            isi: 'angka awal 1 Januari dan TO / SO / MO terakhir',
            otomatis: 'JK dari Jam Pembangkit; JSMO, JSI, dan JSB dihitung',
        },
        icon: Hourglass,
        href: operasiPengusahaanFjk.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/fjk/index',
    },
    {
        module: 'operasi',
        section: 'input',
        title: 'Beban Tertinggi',
        description:
            'Rekap beban harian tertinggi (kW) per mesin, dengan daya mampu tiap mesin.',
        fill: {
            kind: 'otomatis',
            otomatis:
                'dari beban (LOAD) tertinggi di Logsheet Operator, daya mampu dari Master Mesin',
        },
        icon: Activity,
        href: operasiPengusahaanBebanTinggi.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/beban-tinggi/index',
    },
    {
        module: 'operasi',
        section: 'input',
        title: 'Jumlah Kali Gangguan',
        description: 'Jumlah kejadian gangguan per mesin per hari.',
        fill: {
            kind: 'otomatis',
            otomatis:
                'dari stop karena gangguan di Start Stop dan Logsheet Operator',
        },
        icon: AlertTriangle,
        href: operasiPengusahaanKaliGangguan.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/kali-gangguan/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'kWh',
        title: 'Stand kWh Harian',
        description:
            'Stand kWh meter produksi & pemakaian sendiri per mesin per hari — sumber semua menu kWh.',
        fill: {
            kind: 'otomatis',
            isi: 'stand yang belum dicatat operator',
            otomatis: 'dari Opname kWh operator',
        },
        icon: Gauge,
        href: operasiPengusahaanStandKwh.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/stand-kwh/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'kWh',
        title: 'Stand kWh Meter untuk TP',
        description:
            'Stand awal & akhir kWh meter mesin dan pemakaian sendiri untuk perhitungan transfer pricing.',
        fill: {
            kind: 'lihat',
            otomatis: 'dari Stand kWh Harian',
        },
        icon: FileSpreadsheet,
        href: operasiPengusahaanKwhTp.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/kwh-tp/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'kWh',
        title: 'kWh Rekap',
        description:
            'kWh produksi, kWh pemakaian sendiri dan kWh netto per mesin per hari.',
        fill: {
            kind: 'lihat',
            otomatis: 'dari Stand kWh Harian',
        },
        icon: ClipboardList,
        href: operasiPengusahaanKwhRekap.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/kwh-rekap/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'kWh',
        title: 'Energi Dibangkit',
        description:
            'kWh nett per mesin per hari, dijumlah per merk dan total unit.',
        fill: {
            kind: 'lihat',
            otomatis: 'dari Stand kWh Harian',
        },
        icon: Zap,
        href: operasiPengusahaanEnergiDibangkit.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/energi-dibangkit/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'kWh',
        title: 'Energi Pemakaian Sendiri',
        description:
            'kWh pemakaian sendiri per mesin per hari, dijumlah per merk dan total unit.',
        fill: {
            kind: 'lihat',
            otomatis: 'dari Stand kWh Harian',
        },
        icon: Plug,
        href: operasiPengusahaanEnergiPemakaianSendiri.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/energi-pemakaian-sendiri/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'kWh',
        title: 'kWh / kCal',
        description:
            'Tara kalor (kCal/kWh) per mesin per hari, dengan rata-rata harian dan bulanan.',
        fill: {
            kind: 'otomatis',
            otomatis: 'dari pemakaian BBM, nilai kalor, dan kWh produksi',
        },
        icon: Flame,
        href: operasiPengusahaanTaraKalor.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/tara-kalor/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'Rekap',
        title: 'Ikhtisar Sentral',
        description:
            'Ikhtisar sentral produksi kWh, beban puncak, pemakaian BBM/pelumas per mesin, serta persediaan BBM dan pelumas.',
        fill: {
            kind: 'otomatis',
            otomatis:
                'dari Stand kWh Harian, Jam Pembangkit, Beban Tertinggi, serta pemakaian dan persediaan BBM & pelumas',
        },
        icon: Gauge,
        href: operasiPengusahaanDailyReport.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/daily-report/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'Rekap',
        title: 'SFC',
        description:
            'Spesifik fuel consumption (liter/kWh) per mesin per hari: pemakaian BBM ÷ kWh produksi.',
        fill: {
            kind: 'lihat',
            otomatis: 'dari Pemakaian Bahan Bakar dan Stand kWh Harian',
        },
        icon: Gauge,
        href: operasiPengusahaanSfc.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/sfc/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'Rekap',
        title: 'SFC Netto',
        description:
            'Spesifik fuel consumption netto (liter/kWh) per mesin per hari: pemakaian BBM ÷ kWh netto.',
        fill: {
            kind: 'lihat',
            otomatis: 'dari Pemakaian Bahan Bakar dan Stand kWh Harian',
        },
        icon: Gauge,
        href: operasiPengusahaanSfcNetto.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/sfc-netto/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'Rekap',
        title: 'Kinerja Unit Mesin',
        description:
            'Daya terpasang & mampu, kondisi, jam operasi/HAR/gangguan dan ratio daya tiap mesin.',
        fill: {
            kind: 'otomatis',
            isi: 'kode kondisi mesin',
            otomatis: 'dari Master Mesin, Beban Tertinggi, dan Jam Pembangkit',
        },
        icon: Gauge,
        href: operasiPengusahaanKinerja.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/kinerja/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'Rekap',
        title: 'Data Kinerja Pembangkit Termal',
        description:
            'CF, OF, SF, EAF, POF, FOF, FOR, SOF, EFOR, SdOF & EFF per mesin.',
        fill: {
            kind: 'otomatis',
            otomatis:
                'dari Kinerja Unit Mesin, Stand kWh Harian, Pemakaian Bahan Bakar, dan Jumlah Kali Gangguan',
        },
        icon: Activity,
        href: operasiPengusahaanKinerjaTermal.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/kinerja-termal/index',
    },
    {
        module: 'operasi',
        section: 'input',
        group: 'Rekap',
        title: 'Daftar Inventarisasi Mesin',
        description:
            'Data penggerak & generator tiap mesin dengan daya mampu dan beban tertinggi bulan ini.',
        fill: {
            kind: 'otomatis',
            otomatis: 'dari Master Mesin dan Beban Tertinggi',
        },
        icon: Cog,
        href: operasiPengusahaanInventarisMesin.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/inventaris-mesin/index',
    },
    {
        module: 'operasi',
        section: 'formulir',
        title: 'BA BBM HSD',
        description:
            'Berita Acara Pemeriksaan Bahan Bakar Minyak : HSD (B35) — buat, edit, pratinjau, dan cetak PDF resmi.',
        fill: {
            kind: 'isi',
            isi: 'persediaan awal, penerimaan, pengiriman, dan stock fisik tiap tangki',
            otomatis:
                'pemakaian per mesin dari Ikhtisar Sentral yang sudah disimpan',
        },
        icon: Fuel,
        href: operasiPengusahaanBeritaAcara.show('hsd').url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/berita-acara/editor',
    },
    {
        module: 'operasi',
        section: 'formulir',
        title: 'BA BBM MFO',
        description:
            'Berita Acara Pemeriksaan Bahan Bakar Minyak : MFO — buat, edit, pratinjau, dan cetak PDF resmi.',
        fill: {
            kind: 'isi',
            isi: 'persediaan awal, penerimaan, pengiriman, dan stock fisik tiap tangki',
            otomatis:
                'pemakaian per mesin dari Ikhtisar Sentral yang sudah disimpan',
        },
        icon: Fuel,
        href: operasiPengusahaanBeritaAcara.show('mfo').url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/berita-acara/editor',
    },
    {
        module: 'operasi',
        section: 'formulir',
        title: 'BA Opname Pelumas',
        description:
            'Berita Acara Inventarisasi Pemeriksaan Fisik Pelumas — buat, edit, pratinjau, dan cetak PDF resmi.',
        fill: {
            kind: 'isi',
            isi: 'persediaan, penerimaan, pemakaian, dan stock fisik tiap jenis',
            otomatis: 'daftar jenis pelumas dari Data Master',
        },
        icon: Droplet,
        href: operasiPengusahaanBeritaAcara.show('pelumas').url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/berita-acara/editor',
    },
    {
        module: 'operasi',
        section: 'formulir',
        title: 'BA kWh Feeder',
        description:
            'Berita Acara Pemeriksaan kWh Meter Tersalur Feeder — buat, edit, pratinjau, dan cetak PDF resmi.',
        fill: {
            kind: 'isi',
            isi: 'stand awal dan stand akhir tiap penyulang',
            otomatis: 'daftar penyulang dari Data Master',
        },
        icon: Zap,
        href: operasiPengusahaanBeritaAcara.show('feeder').url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/berita-acara/editor',
    },
    {
        module: 'operasi',
        section: 'formulir',
        title: 'BA Pemeriksaan Fisik Pelumas',
        description:
            'Berita acara pemeriksaan fisik pelumas: stock administrasi dibandingkan dengan stock fisik.',
        fill: {
            kind: 'isi',
            isi: 'stock fisik (drum, cm, liter), nomor, dan tanggal pemeriksaan',
            otomatis: 'stock administrasi dari Perincian Minyak Pelumas',
        },
        icon: ClipboardCheck,
        href: operasiPengusahaanBaFisikPelumas.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/ba-fisik-pelumas/index',
    },
    {
        module: 'operasi',
        section: 'formulir',
        title: 'TUG 9 Pelumas',
        description:
            'Rekap Bon Pemakaian Energi Primer (Pelumas) per mesin, siap dicetak.',
        fill: {
            kind: 'isi',
            isi: 'nomor TUG tiap mesin',
            otomatis: 'jumlah pelumas dari Pemakaian Pelumas',
        },
        icon: FileSpreadsheet,
        href: operasiPengusahaanTugPelumas.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/tug-pelumas/index',
    },
    {
        module: 'operasi',
        section: 'formulir',
        title: 'TUG 9 BBM',
        description:
            'Rekap Bon Pemakaian Energi Primer (HSD/MFO) per mesin, siap dicetak.',
        fill: {
            kind: 'isi',
            isi: 'nomor TUG tiap mesin',
            otomatis: 'jumlah BBM dari Pemakaian Bahan Bakar',
        },
        icon: FileSpreadsheet,
        href: operasiPengusahaanTugBbm.index().url,
        permission: 'operasi.pengusahaan.view',
        component: 'pengusahaan/operasi/tug-bbm/index',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Time Frame K3 & Keamanan',
        description:
            'Matriks rencana dan realisasi time frame kinerja K3 dan keamanan bulanan.',
        fill: {
            kind: 'isi',
            isi: 'tanggal rencana dan realisasi tiap kegiatan',
        },
        icon: CalendarClock,
        href: k3PengusahaanTimeFrame.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Daftar Sertifikasi Peralatan',
        description:
            'Monitoring sertifikasi dan perizinan peralatan K3 unit pembangkit.',
        fill: {
            kind: 'isi',
            isi: 'nomor sertifikat, tanggal uji, dan masa berlaku tiap peralatan',
        },
        icon: Award,
        href: k3PengusahaanCertificate.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Hari & Jam Kerja Karyawan',
        description:
            'Laporan dan perhitungan hari kerja, jam kerja reguler, lembur, dan absensi seluruh karyawan unit.',
        fill: {
            kind: 'isi',
            isi: 'jumlah karyawan, hari kerja, lembur, dan absensi (angka awal hanya contoh)',
            otomatis: 'total jam kerja dihitung',
        },
        icon: Clock,
        href: k3PengusahaanJamKerja.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Laporan Bulanan Jam Kerja Karyawan',
        description:
            'Ringkasan 14 uraian jam kerja standar, lembur, absensi, realisasi, dan kumulatif bulanan (FMZ-08.4.4.11).',
        fill: {
            kind: 'otomatis',
            otomatis:
                'dari Hari & Jam Kerja Karyawan (isi dan simpan dulu) dan kumulatif bulan lalu',
        },
        icon: CalendarRange,
        href: k3PengusahaanJamKerjaBulanan.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Pemeriksaan Emergency Facility',
        description:
            'Pemeriksaan kesiapan fasilitas darurat, proteksi kebakaran, dan tanggap darurat per periode (M1-M4 & Bulanan).',
        fill: {
            kind: 'isi',
            isi: 'kondisi tiap fasilitas darurat',
            tarik: 'dari Pemeriksaan Emergency Facility di Input Laporan Project K3',
        },
        icon: ShieldAlert,
        href: k3PengusahaanEmergencyFacility.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Laporan Kecelakaan Instalasi',
        description:
            'Laporan bulanan kejadian kecelakaan instalasi dan kerugian material (Kepdir 0251.P/DIR/2016).',
        fill: {
            kind: 'isi',
            isi: 'kejadian bulan ini, atau nihil',
            tarik: 'dari Kecelakaan & PAK/PAHK di Input Laporan Project K3',
        },
        icon: AlertTriangle,
        href: k3PengusahaanKecelakaanInstalasi.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Laporan Kecelakaan Masyarakat Umum',
        description:
            'Laporan bulanan kejadian kecelakaan masyarakat umum dan kerugian material (Kepdir 0252.P/DIR/2016).',
        fill: {
            kind: 'isi',
            isi: 'kejadian bulan ini, atau nihil',
            tarik: 'dari Kecelakaan & PAK/PAHK di Input Laporan Project K3',
        },
        icon: UserX,
        href: k3PengusahaanKecelakaanMasyarakat.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Daftar Alat Tanggap Darurat',
        description:
            'Daftar dan pemantauan kondisi kesiapan alat tanggap darurat (SMT-FM-AK3-03.03).',
        fill: {
            kind: 'isi',
            isi: 'jumlah dan kondisi tiap alat',
            otomatis: 'daftar alat dari bulan lalu',
        },
        icon: LifeBuoy,
        href: k3PengusahaanAlatTanggapDarurat.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Kondisi APAR dan APAB',
        description:
            'Pemeriksaan dan monitoring kondisi fisik, tekanan, pin segel, dan masa kadaluarsa APAR & APAB (SMT-FM-AK3-12.03).',
        fill: {
            kind: 'isi',
            isi: 'tanggal periksa dan kondisi tiap tabung',
            otomatis: 'daftar tabung dari bulan lalu',
            tarik: 'dari Inspeksi APAR di Input Laporan Project K3',
        },
        icon: Flame,
        href: k3PengusahaanAparApab.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Alat Pemadam Api Tradisional',
        description:
            'Pemeriksaan dan monitoring kondisi fisik serta kesiapan alat pemadam api tradisional / APAT (SMT-FM-AK3-12.04).',
        fill: {
            kind: 'isi',
            isi: 'kondisi tiap alat',
            otomatis: 'daftar alat dari bulan lalu',
        },
        icon: Boxes,
        href: k3PengusahaanApat.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Pemeriksaan Hydrant',
        description:
            'Pemeriksaan berkala kondisi hose, nozzle, box hydrant, dan tekanan air (SMT-FM-AK3-12.06).',
        fill: {
            kind: 'isi',
            isi: 'kondisi tiap hydrant',
            otomatis: 'daftar hydrant dari bulan lalu',
            tarik: 'dari Inspeksi Hydrant di Input Laporan Project K3',
        },
        icon: Droplets,
        href: k3PengusahaanHydrant.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Inventaris Alat Pelindung Diri',
        description:
            'Inventaris dan pemantauan kondisi kesiapan alat pelindung diri utama dan pelengkap (SMT-FM-AK3-01.01).',
        fill: {
            kind: 'isi',
            isi: 'jumlah dan kondisi tiap APD',
            otomatis: 'daftar APD dari bulan lalu',
        },
        icon: HardHat,
        href: k3PengusahaanInventarisApd.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Pemeriksaan Peralatan P3K',
        description:
            'Pemeriksaan dan monitoring kelengkapan isi kotak P3K di seluruh lokasi unit (SMT-FM-AK3-10.01).',
        fill: {
            kind: 'isi',
            isi: 'isi tiap kotak P3K',
            otomatis: 'daftar kotak dari bulan lalu',
            tarik: 'dari Pemeriksaan Isi P3K di Input Laporan Project K3',
        },
        icon: BriefcaseMedical,
        href: k3PengusahaanPemeriksaanP3k.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Pemeriksaan Fire Alarm',
        description:
            'Pemeriksaan berkala kondisi fisik panel dan detektor fire alarm unit pembangkit (SMT-FM-AK3-12.06).',
        fill: {
            kind: 'isi',
            isi: 'kondisi tiap panel dan detektor',
            otomatis: 'daftar alat dari bulan lalu',
            tarik: 'dari Inspeksi Fire Alarm di Input Laporan Project K3',
        },
        icon: BellRing,
        href: k3PengusahaanFireAlarm.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Laporan Apel Satuan Keamanan',
        description:
            'Laporan apel harian satuan pengamanan per shift dan pemantauan kelengkapan atribut (SMT-FM-AK3-13.13).',
        fill: {
            kind: 'isi',
            isi: 'petugas dan kelengkapan atribut tiap shift',
        },
        icon: UserCheck,
        href: k3PengusahaanApelKeamanan.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Inspeksi Rambu Rambu K3',
        description:
            'Pemeriksaan rutin kondisi fisik, lokasi, dan tingkat pelanggaran rambu-rambu K3 (SMT-FM-AK3-07.01).',
        fill: {
            kind: 'isi',
            isi: 'kondisi dan pelanggaran tiap rambu',
            tarik: 'dari Inspeksi Rambu K3 di Input Laporan Project K3',
        },
        icon: Signpost,
        href: k3PengusahaanInspeksiRambu.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Patrol Check Security',
        description:
            'Rekapitulasi dan pemantauan matriks scan patroli harian satuan pengamanan per checkpoint.',
        fill: {
            kind: 'isi',
            isi: 'hasil scan patroli tiap titik',
            tarik: 'dari Patrol Security di Input Laporan Project K3',
        },
        icon: ShieldCheck,
        href: k3PengusahaanPatrolSecurity.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Laporan Kondisi CCTV',
        description:
            'Laporan kondisi fisik, visual, dan pemantauan kamera pengawas CCTV di area unit pembangkit (SMT-FM-AK3-14.01).',
        fill: {
            kind: 'isi',
            isi: 'kondisi tiap kamera',
            tarik: 'dari Daftar CCTV di Input Laporan Project K3',
        },
        icon: Cctv,
        href: k3PengusahaanLaporanCctv.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'input',
        title: 'Laporan Mutasi Buku Tamu',
        description:
            'Rekapitulasi mutasi dan kehadiran tamu berkunjung ke unit pembangkit (SMT-FM-AK3-06.04).',
        fill: {
            kind: 'isi',
            isi: 'tamu yang berkunjung',
        },
        icon: BookUser,
        href: k3PengusahaanBukuTamu.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'formulir',
        title: 'Metode Pengujian Peralatan',
        description:
            'Formulir metode pemeriksaan, pengujian fisik, dan riwayat sertifikasi peralatan.',
        fill: {
            kind: 'isi',
            isi: 'metode dan hasil pengujian tiap peralatan',
            tarik: 'dari Metode Pengujian Peralatan di Input Laporan Project K3',
        },
        icon: ClipboardCheck,
        href: k3PengusahaanMetodePengujian.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'formulir',
        title: 'Evaluasi Hasil Pengujian Peralatan',
        description:
            'Formulir evaluasi temuan dalam sertifikat pengujian peralatan dan pemantauan progres tindak lanjut tahunan.',
        fill: {
            kind: 'isi',
            isi: 'temuan dan progres tindak lanjutnya',
        },
        icon: FileSpreadsheet,
        href: k3PengusahaanEvaluasiPengujian.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'k3',
        section: 'formulir',
        title: 'Inspeksi Tempat Kerja dan Fasilitas',
        description:
            'Formulir checklist inspeksi berkala kondisi tempat kerja, fasilitas kantor, keselamatan instalasi, dan lingkungan kerja (SMT-FM-AK3-12-01).',
        fill: {
            kind: 'isi',
            isi: 'hasil inspeksi tiap butir',
            tarik: 'dari Inspeksi Tempat Kerja di Input Laporan Project K3',
        },
        icon: Building2,
        href: k3PengusahaanInspeksiTempatKerja.index().url,
        permission: 'k3.pengusahaan.view',
    },
    {
        module: 'har',
        section: 'input',
        title: 'Work Order',
        description:
            'Work order pemeliharaan (PM, CM, rekomendasi engineering, waiting shutdown & material) — data yang sama dengan Koordinator Pemeliharaan.',
        fill: {
            kind: 'isi',
            isi: 'work order dan statusnya',
        },
        icon: Wrench,
        href: harWorkOrder.index().url,
        permission: 'har.pengusahaan.view',
        component: 'har/input/work-order/index',
    },
    {
        module: 'har',
        section: 'input',
        title: 'Service Request',
        description:
            'Permintaan perbaikan (service request) dari operasi — data yang sama dengan Koordinator Pemeliharaan.',
        fill: {
            kind: 'isi',
            isi: 'permintaan perbaikan dan statusnya',
        },
        icon: ClipboardList,
        href: harServiceRequest.index().url,
        permission: 'har.pengusahaan.view',
        component: 'har/input/service-request/index',
    },
    {
        module: 'har',
        section: 'input',
        title: 'Rencana & Realisasi',
        description:
            'Rencana & realisasi pemeliharaan rutin (P0–P5), pengukuran air dan monitoring pelumas per mesin.',
        fill: {
            kind: 'isi',
            isi: 'pengukuran air, monitoring pelumas, jam operasi, dan keterangan',
            otomatis: 'P0–P5 dari Jadwal P0 - P5',
        },
        icon: CalendarRange,
        href: harPengusahaanRencanaRealisasi.index().url,
        permission: ['har.pengusahaan.view', 'har.lapangan.schedule'],
    },
    {
        module: 'har',
        section: 'input',
        title: 'Laporan Kegiatan Pemeliharaan',
        description:
            'Kegiatan pemeliharaan mesin serta listrik & kontrol pembangkit per bulan: uraian per mesin, jenis HAR, material dan keterangan.',
        fill: {
            kind: 'isi',
            isi: 'kegiatan tiap mesin beserta foto eviden',
        },
        icon: NotebookPen,
        href: harPengusahaanLaporanKegiatan.index().url,
        permission: ['har.pengusahaan.view', 'har.lapangan.laporan_kegiatan'],
    },
    {
        module: 'har',
        section: 'input',
        title: 'Input Logistik',
        description:
            'Kondisi stok tools & material dengan dasar stok (Cashcard, SPPL, Internal, Kontrak) dan nomor surat / kontrak.',
        fill: {
            kind: 'isi',
            isi: 'stok tools dan material',
        },
        icon: PackageSearch,
        href: harPengusahaanInputLogistik.index().url,
        permission: ['har.pengusahaan.view', 'har.lapangan.input_logistik'],
    },
];

/**
 * Operasi Input pages that belong to TL & Staf Operasi only (Akses 2), never
 * to the operators — FJK Mesin (user, 2026-12-22). Their controller checks
 * operasi.pengusahaan.view/write directly as well.
 */
const OPERASI_INPUT_NOT_FOR_OPERATORS = new Set([
    'pengusahaan/operasi/fjk/index',
]);

/** Who opens an input page besides the holders of its own permission (TL & Staf). */
function inputPermissions(menu: PengusahaanMenu): string[] {
    if (menu.section !== 'input') {
        return [];
    }

    if (
        menu.module === 'operasi' &&
        menu.permission === 'operasi.pengusahaan.view'
    ) {
        return OPERASI_INPUT_NOT_FOR_OPERATORS.has(menu.component ?? '')
            ? [KOORDINATOR_OPERASI_INPUT]
            : [OPERATOR_PENGUSAHAAN_INPUT, KOORDINATOR_OPERASI_INPUT];
    }

    return menu.module === 'k3' ? [KOORDINATOR_K3_INPUT] : [];
}

/**
 * Every Akses 2 page. The Operasi Input pages are also open to the
 * operators (operasi.pengusahaan.input, except OPERASI_INPUT_NOT_FOR_OPERATORS)
 * and the Koordinator Operasi, the K3 ones to the Koordinator K3; the Berita
 * Acara and the Formulir stay with TL & Staf.
 */
export const PENGUSAHAAN_MENUS: PengusahaanMenu[] = MENUS.map((menu) => {
    const extra = inputPermissions(menu);

    return extra.length === 0
        ? menu
        : { ...menu, permission: [menu.permission, ...extra].flat() };
});

const MENU_BY_PATH = new Map(
    PENGUSAHAAN_MENUS.filter((menu) => menu.href !== null).map((menu) => [
        (menu.href as string).split('?')[0],
        menu,
    ]),
);

/** The menu that opens the page at a URL, if it is one of the pages above. */
export function pengusahaanMenuOfUrl(url: string): PengusahaanMenu | undefined {
    return MENU_BY_PATH.get(url.split(/[?#]/)[0]);
}
