import {
    Activity,
    AlertTriangle,
    CalendarRange,
    ClipboardCheck,
    ClipboardList,
    Droplets,
    FileText,
    Gauge,
    Image,
    MessageSquare,
    NotebookPen,
    Package,
    PackageSearch,
    Siren,
    Sparkles,
    Wrench,
} from 'lucide-react';
import type { MobileMenu } from '@/layouts/mobile/types';
import {
    HAR_FORMULIR_MENUS,
    PDM_FORMULIR_MENUS,
} from '@/lib/pdm-formulir-menus';
import { HAR_PENGUSAHAAN_INPUT_PERMISSIONS } from '@/lib/pengusahaan-menus';
import flmOperasi from '@/routes/har/flm-operasi';
import dailyMeeting from '@/routes/har/formulir/daily-meeting';
import formulirLaporanGangguan from '@/routes/har/formulir/laporan-gangguan';
import logbookMutasi from '@/routes/har/formulir/logbook-mutasi';
import abnormalGangguan from '@/routes/har/input/abnormal-gangguan';
import attachment from '@/routes/har/input/attachment';
import rekapGangguan from '@/routes/har/input/laporan-gangguan';
import harLembar from '@/routes/har/input/lembar';
import materialPeralatan from '@/routes/har/input/material-peralatan';
import inspeksiP0P5 from '@/routes/har/input/p0-p5';
import program5s5r from '@/routes/har/input/program-5s5r';
import serviceRequest from '@/routes/har/input/service-request';
import workOrder from '@/routes/har/input/work-order';
import inputLogistik from '@/routes/har/pengusahaan/input-logistik';
import laporanKegiatan from '@/routes/har/pengusahaan/laporan-kegiatan';
import rencanaRealisasi from '@/routes/har/pengusahaan/rencana-realisasi';
import operasiPtw from '@/routes/operasi/input/permit-to-work';
import pdmForms from '@/routes/pdm/input/forms';

type Entry = [
    key: string,
    title: string,
    short: string,
    description: string,
    icon: MobileMenu['icon'],
    tone: string,
    href: string,
    component: string,
];

const INPUT: Entry[] = [
    [
        'work_order',
        'Work Order',
        'Work Order',
        'WO pemeliharaan & progresnya',
        Wrench,
        'bg-sky-500/10 text-sky-600 dark:text-sky-400',
        workOrder.index().url,
        'har/input/work-order/index',
    ],
    [
        'service_request',
        'Service Request',
        'Service Request',
        'Permintaan perbaikan dari operasi',
        ClipboardList,
        'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400',
        serviceRequest.index().url,
        'har/input/service-request/index',
    ],
    [
        'attachment',
        'Lampiran Foto',
        'Foto',
        'Foto dokumentasi pemeliharaan',
        Image,
        'bg-pink-500/10 text-pink-600 dark:text-pink-400',
        attachment.index().url,
        'har/input/attachment/index',
    ],
    [
        'rekap_gangguan',
        'Rekap Laporan Gangguan',
        'Rekap Gangguan',
        'Rekap gangguan, tindakan & kWh loss',
        FileText,
        'bg-slate-500/10 text-slate-600 dark:text-slate-300',
        rekapGangguan.index().url,
        'har/input/laporan-gangguan/index',
    ],
    [
        'abnormal_gangguan',
        'Abnormal & Gangguan',
        'Abnormal',
        'Laporan kondisi abnormal & gangguan pembangkit',
        Siren,
        'bg-rose-500/10 text-rose-600 dark:text-rose-400',
        abnormalGangguan.index().url,
        'har/input/abnormal-gangguan/index',
    ],
    [
        'program_5s5r',
        'Program 5S 5R Pemeliharaan',
        '5S 5R',
        'Ringkas, Rapi, Resik, Rawat, Rajin per minggu',
        Sparkles,
        'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
        program5s5r.index().url,
        'har/input/program-5s5r/index',
    ],
    [
        'patrol_check_pemeliharaan',
        'Patrol Check Pemeliharaan',
        'Patrol Check',
        'Pemeriksaan harian peralatan: N / T',
        ClipboardCheck,
        'bg-blue-500/10 text-blue-600 dark:text-blue-400',
        harLembar.index('patrol-check-pemeliharaan').url,
        'har/input/patrol-check-pemeliharaan/index',
    ],
    // Patrol Check Parameter Mesin removed (user, 2026-11-24): in the Logsheet Operator.
    [
        'material_peralatan',
        'Material & Peralatan',
        'Material',
        'Cek kelengkapan peralatan & material',
        Package,
        'bg-amber-500/10 text-amber-600 dark:text-amber-400',
        materialPeralatan.index().url,
        'har/input/material-peralatan/index',
    ],
];

/** Input pemeliharaan — Akses 2 (pages/pengusahaan/har). */
const INPUT_PENGUSAHAAN: Entry[] = [
    [
        'schedule',
        'Rencana & Realisasi',
        'Rencana',
        'Jadwal pemeliharaan & realisasinya',
        CalendarRange,
        'bg-cyan-500/10 text-cyan-600 dark:text-cyan-400',
        rencanaRealisasi.index().url,
        'pengusahaan/har/rencana-realisasi/index',
    ],
    [
        'laporan_kegiatan',
        'Laporan Kegiatan Pemeliharaan',
        'Laporan Kegiatan',
        'Kegiatan pemeliharaan mesin & listrik/kontrol',
        NotebookPen,
        'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
        laporanKegiatan.index().url,
        'pengusahaan/har/laporan-kegiatan/index',
    ],
    [
        'input_logistik',
        'Input Logistik',
        'Logistik',
        'Kondisi stok tools & material pemeliharaan',
        PackageSearch,
        'bg-amber-500/10 text-amber-600 dark:text-amber-400',
        inputLogistik.index().url,
        'pengusahaan/har/input-logistik/index',
    ],
];

const FORMULIR: Entry[] = [
    [
        'laporan_gangguan',
        'Laporan Gangguan (LH-05)',
        'LH-05',
        'Formulir laporan gangguan',
        AlertTriangle,
        'bg-red-500/10 text-red-600 dark:text-red-400',
        formulirLaporanGangguan.index().url,
        'har/formulir/laporan-gangguan/index',
    ],
    [
        'daily_meeting',
        'Daily Meeting',
        'Daily Meeting',
        'Buat meeting & QR absensi peserta',
        MessageSquare,
        'bg-blue-500/10 text-blue-600 dark:text-blue-400',
        dailyMeeting.index().url,
        'har/formulir/daily-meeting/index',
    ],
    [
        'logbook_mutasi',
        'Logbook Mutasi Harian',
        'Logbook Mutasi',
        'Absensi, APD, job harian & kondisi K3',
        NotebookPen,
        'bg-purple-500/10 text-purple-600 dark:text-purple-400',
        logbookMutasi.index().url,
        'har/formulir/logbook-mutasi/index',
    ],
];

const toMenus = (
    entries: Entry[],
    group: MobileMenu['group'],
    coveredBy: string | string[] = 'har.input.view',
): MobileMenu[] =>
    entries.map(
        ([key, title, short, description, icon, tone, href, component]) => ({
            key: `har-${key}`,
            group,
            title,
            short,
            description,
            icon,
            tone,
            href,
            component,
            permission: `har.lapangan.${key}`,
            coveredBy,
        }),
    );

/**
 * The Formulir Pemeliharaan (Prelube Test … Tegangan Baterai, user
 * 2026-12-11): /har/formulir-pemeliharaan pages (pdm/formulir components),
 * saved to the same records. Field staff open each by har.lapangan.{formulir}; pass `permission`
 * to open them by one module permission instead (Akses 2 TL & Staf).
 */
export const harPdmFormulirMenus = (
    permission?: string,
    keyPrefix = 'har-pdm',
): MobileMenu[] =>
    HAR_FORMULIR_MENUS.map((menu) => ({
        key: `${keyPrefix}-${menu.slug}`,
        group: 'har-formulir',
        title: menu.title,
        short: menu.short,
        description: 'Formulir Pemeliharaan — per mesin & tanggal uji',
        icon: menu.icon,
        tone: menu.tone,
        href: menu.href,
        component: `pdm/formulir/${menu.slug}/index`,
        permission:
            permission ?? `har.lapangan.${menu.slug.replace(/-/g, '_')}`,
        ...(permission ? {} : { coveredBy: 'har.input.view' }),
    }));

/**
 * Formulir PdM & seluruh pengukuran PdM/MATLEV (Tekanan Pembakaran, Vibrasi,
 * Kualitas Pelumas, Kualitas Air Pendingin, serta rekap bulanan Pelumas &
 * Vibrasi) yang dibuka juga untuk personel Pemeliharaan (user, 2026-12-30).
 */
export const harPdmMeasurementMenus = (
    permission?: string,
    keyPrefix = 'har-pdm-ukur',
): MobileMenu[] => {
    const coveredBy = permission
        ? {}
        : {
              coveredBy: [
                  'pdm.input.view',
                  'har.input.view',
                  'har.pengusahaan.view',
              ],
          };

    return [
        ...PDM_FORMULIR_MENUS.map((menu) => ({
            key: `${keyPrefix}-${menu.slug}`,
            group: 'pdm-formulir' as const,
            title: menu.title,
            short: menu.short,
            description: 'Formulir PdM — per mesin & tanggal uji',
            icon: menu.icon,
            tone: menu.tone,
            href: menu.href,
            component: `pdm/formulir/${menu.slug}/index`,
            permission:
                permission ?? `har.lapangan.${menu.slug.replace(/-/g, '_')}`,
            ...coveredBy,
        })),
        {
            key: `${keyPrefix}-air-pendingin`,
            group: 'pdm-formulir',
            title: 'Pengukuran Kualitas Air Pendingin',
            short: 'Air Pendingin',
            description: 'Parameter kualitas air pendingin mesin',
            icon: Droplets,
            tone: 'bg-cyan-500/10 text-cyan-600 dark:text-cyan-400',
            href: pdmForms.index('air-pendingin').url,
            component: 'pdm/input/air-pendingin/index',
            permission: permission ?? 'har.lapangan.air_pendingin',
            ...coveredBy,
        },
        {
            key: `${keyPrefix}-pelumas`,
            group: 'pdm-formulir',
            title: 'Rekap Pengukuran Kualitas Pelumas',
            short: 'Rekap Pelumas',
            description: 'Rekap bulanan Kualitas Pelumas per mesin',
            icon: Gauge,
            tone: 'bg-lime-500/10 text-lime-700 dark:text-lime-400',
            href: pdmForms.index('pelumas').url,
            component: 'pdm/input/pelumas/index',
            permission: permission ?? 'har.lapangan.lube_quality',
            ...coveredBy,
        },
        {
            key: `${keyPrefix}-vibrasi`,
            group: 'pdm-formulir',
            title: 'Rekap Pengukuran Vibrasi',
            short: 'Rekap Vibrasi',
            description: 'Rekap bulanan Vibrasi mesin & generator',
            icon: Activity,
            tone: 'bg-fuchsia-500/10 text-fuchsia-600 dark:text-fuchsia-400',
            href: pdmForms.index('vibrasi').url,
            component: 'pdm/input/vibrasi/index',
            permission: permission ?? 'har.lapangan.vibration',
            ...coveredBy,
        },
    ];
};

/** HAR Pengusahaan inputs also opened to Harmes, Harlist & Koordinator Pemeliharaan. */
export const HAR_PENGUSAHAAN_INPUT_MENUS: MobileMenu[] = toMenus(
    INPUT_PENGUSAHAAN,
    'har-input',
    ['har.pengusahaan.view', ...HAR_PENGUSAHAAN_INPUT_PERMISSIONS],
);

/** Input Pemeliharaan & Formulir Pemeliharaan pages with their per-page permission har.lapangan.{key}. */
export const PEMELIHARAAN_MENUS: MobileMenu[] = [
    ...toMenus(INPUT, 'harp-input'),
    ...toMenus(FORMULIR, 'har-formulir'),
    ...harPdmFormulirMenus(),
    ...harPdmMeasurementMenus(),
    ...HAR_PENGUSAHAAN_INPUT_MENUS,
    // Laporan P0 - P5 (user 2026-12-02): N / T on the dates of the Jadwal P0 - P5.
    {
        key: 'har-laporan-p0-p5',
        group: 'harp-input',
        title: 'Laporan P0 - P5',
        short: 'Laporan P0-P5',
        description: 'Pemeriksaan N / T sesuai Jadwal P0 - P5',
        icon: Gauge,
        tone: 'bg-orange-500/10 text-orange-600 dark:text-orange-400',
        href: inspeksiP0P5.index().url,
        component: 'har/input/p0-p5/index',
        permission: [
            'har.input.view',
            'har.lapangan.patrol_check_pemeliharaan',
        ],
    },
    // Cross-division (user, 2026-11-24): the operators' FLM findings to close, and the Operasi PTW (read-only).
    {
        key: 'har-flm-operasi',
        group: 'harp-input',
        title: 'FLM dari Operator',
        short: 'FLM Operator',
        description: 'Temuan FLM operator — close yang masih open',
        icon: Wrench,
        tone: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
        href: flmOperasi.index().url,
        component: 'har/flm-operasi/index',
        permission: [
            'har.input.view',
            'har.pengusahaan.view',
            'har.laporan.view',
        ],
    },
    {
        key: 'har-ptw-operasi',
        group: 'harp-input',
        title: 'Permit to Work (Operasi)',
        short: 'PTW Operasi',
        description: 'PTW yang diinput operator / operasi',
        icon: ClipboardCheck,
        tone: 'bg-teal-500/10 text-teal-600 dark:text-teal-400',
        href: operasiPtw.index().url,
        component: 'operasi/input/permit-to-work/index',
        permission: [
            'har.input.view',
            'har.pengusahaan.view',
            'har.laporan.view',
        ],
    },
];
