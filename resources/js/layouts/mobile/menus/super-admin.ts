import {
    BadgeCheck,
    BellRing,
    Building2,
    Camera,
    ClipboardList,
    History,
    MessageSquareText,
    Trophy,
} from 'lucide-react';
import { FUEL_FACILITY_MENUS } from '@/layouts/mobile/menus/fuel-facility';
import { HAR_PENGUSAHAAN_MENUS } from '@/layouts/mobile/menus/har-pengusahaan';
import { HAR_PROJECT_MENUS } from '@/layouts/mobile/menus/har-project';
import { K3_PENGUSAHAAN_MENUS } from '@/layouts/mobile/menus/k3-pengusahaan';
import { K3_PROJECT_MENUS } from '@/layouts/mobile/menus/k3-project';
import { LAPORAN_PROJECT_MENUS } from '@/layouts/mobile/menus/laporan-project';
import { LOGISTIK_MENUS } from '@/layouts/mobile/menus/logistik';
import { MONITORING_ALL_MENUS } from '@/layouts/mobile/menus/monitoring';
import { OPERASI_PENGUSAHAAN_MENUS } from '@/layouts/mobile/menus/operasi-pengusahaan';
import { OPERASI_PROJECT_MENUS } from '@/layouts/mobile/menus/operasi-project';
import { PDM_MENUS } from '@/layouts/mobile/menus/pdm';
import { PEMELIHARAAN_MENUS } from '@/layouts/mobile/menus/pemeliharaan';
import {
    PROJECT_LEADER_INPUT_MENUS,
    PROJECT_LEADER_LAPORAN_MENUS,
    uniqueMenus,
} from '@/layouts/mobile/menus/project-leader';
import { OPERATOR_LOGSHEET_MENUS } from '@/layouts/mobile/menus/umum';
import { UP_KENDARI_MENUS } from '@/layouts/mobile/menus/up-kendari';
import type { MobileMenu } from '@/layouts/mobile/types';
import activityLogs from '@/routes/admin/activity-logs';
import evidenceSettings from '@/routes/admin/evidence-settings';
import adminFeedback from '@/routes/admin/feedback';
import reminderSettings from '@/routes/admin/reminder-settings';
import adminReward from '@/routes/admin/reward';
import approvals from '@/routes/approvals';
import laporanUl from '@/routes/laporan-ul';

/**
 * Super Admin on the phone (user, 2026-12-11): a shell made for reviewing what
 * every user of every unit has filled in and the reports — review first, then
 * the laporan, then every module's jadwal & input pages (with their unit /
 * periode filters, see useSimplifiedMobileInput). Desktop is untouched: this
 * shell is left out of FIELD_MENUS.
 */

/** Review order: completeness first, then the report status, then the daily sheets. */
const REVIEW_ORDER = [
    'mon-input',
    'mon-laporan',
    'mon-ringkasan',
    'mon-logsheet',
    'mon-patrol',
    'mon-flm',
    'mon-abnormal',
    'mon-kehadiran',
];

const REVIEW_MENUS: MobileMenu[] = [
    ...[...MONITORING_ALL_MENUS]
        .sort(
            (a, b) => REVIEW_ORDER.indexOf(a.key) - REVIEW_ORDER.indexOf(b.key),
        )
        .map((menu): MobileMenu => ({
            ...menu,
            // Resume Statistik is Monitoring User here (user, 2026-12-24).
            ...(menu.key === 'mon-resume'
                ? {
                      title: 'Monitoring User',
                      short: 'Monitoring User',
                      description:
                          'Jam datang & pulang, kehadiran, dan inputan tiap pegawai; jam kerja bisa diubah',
                  }
                : {}),
            key: `sa-${menu.key}`,
            group: 'sa-review',
        })),
    ...OPERATOR_LOGSHEET_MENUS.map((menu): MobileMenu => ({
        ...menu,
        key: 'sa-logsheet',
        group: 'sa-review',
        title: 'Review Logsheet Operator',
        short: 'Isi Logsheet',
        description: 'Hasil logsheet per mesin & jam — salin ke Excel, koreksi',
        icon: ClipboardList,
    })),
    {
        key: 'sa-persetujuan',
        group: 'sa-review',
        title: 'Persetujuan',
        short: 'Persetujuan',
        description: 'Yang menunggu persetujuan di semua unit & riwayatnya',
        icon: BadgeCheck,
        tone: 'bg-primary/10 text-primary',
        href: approvals.index().url,
        component: 'admin/persetujuan/index',
        permission: [],
    },
    {
        key: 'sa-activity-logs',
        group: 'sa-review',
        title: 'Log Aktivitas User',
        short: 'Log Aktivitas',
        description: 'Siapa mengisi / mengubah apa, kapan & di unit mana',
        icon: History,
        tone: 'bg-slate-500/10 text-slate-600 dark:text-slate-300',
        href: activityLogs.index().url,
        component: 'admin/activity-logs/index',
        permission: [],
    },
    {
        key: 'sa-feedback',
        group: 'sa-review',
        title: 'Kelola Feedback & Tanggapan',
        short: 'Feedback User',
        description: 'Tanggapi pertanyaan, saran & kendala (Open / Close)',
        icon: MessageSquareText,
        tone: 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400',
        href: adminFeedback.index().url,
        component: 'admin/feedback/index',
        permission: [],
        roles: ['super_admin'],
    },
    {
        key: 'sa-reward',
        group: 'sa-review',
        title: 'Reward & Ranking Pegawai',
        short: 'Reward',
        description:
            'Peringkat kinerja adil: absen, input, logsheet & kepatuhan',
        icon: Trophy,
        tone: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
        href: adminReward.index().url,
        component: 'admin/reward/index',
        permission: [],
        roles: ['super_admin'],
    },
    {
        key: 'sa-pengaturan-notifikasi',
        group: 'sa-review',
        title: 'Pengaturan Notifikasi',
        short: 'Atur Notifikasi',
        description: 'Nyalakan, matikan & atur waktu pengingat otomatis',
        icon: BellRing,
        tone: 'bg-primary/10 text-primary',
        href: reminderSettings.index().url,
        component: 'admin/reminder-settings/index',
        permission: 'setting.manage',
    },
    {
        key: 'sa-pengaturan-eviden',
        group: 'sa-review',
        title: 'Pengaturan Eviden',
        short: 'Atur Eviden',
        description: 'Tentukan foto eviden yang wajib dan tidak wajib',
        icon: Camera,
        tone: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
        href: evidenceSettings.index().url,
        component: 'admin/evidence-settings/index',
        permission: 'setting.manage',
    },
];

const LAPORAN_MENUS: MobileMenu[] = [
    ...PROJECT_LEADER_LAPORAN_MENUS.map((menu): MobileMenu => ({
        ...menu,
        key: `sa-${menu.key}`,
        group: 'sa-laporan',
    })),
    {
        key: 'sa-laporan-ul',
        group: 'sa-laporan',
        title: 'Laporan Unit Layanan (UL)',
        short: 'Laporan UL',
        description: 'Laporan pengusahaan, logistik & K3L per UL',
        icon: Building2,
        tone: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
        href: laporanUl.index().url,
        component: 'laporan/ul/index',
        permission: 'laporan_ul.view',
    },
    ...LAPORAN_PROJECT_MENUS.map((menu): MobileMenu => ({
        ...menu,
        group: 'sa-laporan',
    })),
];

/** K3 Pengusahaan pages share the K3 Project section names: own sections here. */
const K3_PENGUSAHAAN_REVIEW_MENUS: MobileMenu[] = K3_PENGUSAHAAN_MENUS.map(
    (menu): MobileMenu =>
        menu.group === 'k3-input'
            ? { ...menu, group: 'sa-k3u-input' }
            : menu.group === 'k3-formulir'
              ? { ...menu, group: 'sa-k3u-formulir' }
              : menu,
);

export const SUPER_ADMIN_MENUS: MobileMenu[] = uniqueMenus([
    ...REVIEW_MENUS,
    ...LAPORAN_MENUS,
    ...PROJECT_LEADER_INPUT_MENUS,
    ...OPERASI_PROJECT_MENUS,
    ...OPERASI_PENGUSAHAAN_MENUS,
    ...HAR_PROJECT_MENUS,
    ...PEMELIHARAAN_MENUS,
    ...HAR_PENGUSAHAAN_MENUS,
    ...K3_PROJECT_MENUS,
    ...K3_PENGUSAHAAN_REVIEW_MENUS,
    ...LOGISTIK_MENUS,
    ...PDM_MENUS,
    ...FUEL_FACILITY_MENUS,
    ...UP_KENDARI_MENUS,
]);

/** Shown as large cards on top of the Super Admin phone home. */
export const SUPER_ADMIN_FEATURED = [
    'sa-mon-input',
    'sa-mon-laporan',
    'sa-logsheet',
    'sa-pl-laporan-hub',
];
