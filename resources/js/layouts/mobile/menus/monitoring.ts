import {
    AlertTriangle,
    BarChart3,
    ClipboardCheck,
    ClipboardList,
    FileCheck2,
    Gauge,
    NotebookPen,
    UserRoundCheck,
    Wrench,
} from 'lucide-react';
import type { MobileMenu } from '@/layouts/mobile/types';
import monitoring from '@/routes/monitoring';
import resume from '@/routes/operator/resume';

const RINGKASAN: MobileMenu = {
    key: 'mon-ringkasan',
    group: 'monitoring',
    title: 'Ringkasan Monitoring',
    short: 'Ringkasan',
    description:
        'Ringkasan kehadiran, operasional, kelengkapan input & laporan',
    icon: Gauge,
    tone: 'bg-primary/10 text-primary',
    href: monitoring.index().url,
    component: 'monitoring/index',
    permission: 'monitoring.view',
};

const KEHADIRAN: MobileMenu = {
    key: 'mon-kehadiran',
    group: 'monitoring',
    title: 'Kehadiran, Sakit & Tukar Shift',
    short: 'Kehadiran & Shift',
    description: 'Rekap presensi GPS, sakit, izin, cuti & tukar shift pegawai',
    icon: UserRoundCheck,
    tone: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
    href: monitoring.kehadiran().url,
    component: 'monitoring/kehadiran',
    permission: 'monitoring.view',
};

const RESUME: MobileMenu = {
    key: 'mon-resume',
    group: 'monitoring',
    title: 'Resume Statistik',
    short: 'Resume Statistik',
    description:
        'Detail aktivitas input, kepatuhan jadwal & logsheet, serta unduh PDF per pegawai',
    icon: BarChart3,
    tone: 'bg-teal-500/10 text-teal-600 dark:text-teal-400',
    href: resume.index().url,
    component: 'operator/resume/index',
    permission: ['operator.presensi', 'operator.absensi.view'],
};

const LOGSHEET: MobileMenu = {
    key: 'mon-logsheet',
    group: 'monitoring',
    title: 'Monitoring Logsheet',
    short: 'Logsheet',
    description: 'Grafik 3D & perbandingan logsheet operator antar periode',
    icon: NotebookPen,
    tone: 'bg-cyan-500/10 text-cyan-600 dark:text-cyan-400',
    href: monitoring.logsheet().url,
    component: 'monitoring/logsheet',
    // Bidang Operasi & Pemeliharaan (Koordinator / TL Pemeliharaan too), user 2026-12-02.
    permission: [
        'operator.logsheet.view',
        'har.input.view',
        'har.laporan.view',
        'har.pengusahaan.view',
    ],
};

const PATROL_CHECK: MobileMenu = {
    key: 'mon-patrol',
    group: 'monitoring',
    title: 'Monitoring Patrol Check',
    short: 'Patrol Check',
    description: 'Realisasi jadwal & temuan tidak normal Patrol Check',
    icon: ClipboardList,
    tone: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
    href: monitoring.patrolCheck().url,
    component: 'monitoring/patrol-check',
    permission: 'monitoring.view',
};

const FLM: MobileMenu = {
    key: 'mon-flm',
    group: 'monitoring',
    title: 'Monitoring FLM',
    short: 'FLM',
    description: 'Temuan FLM rutin & non rutin serta penyelesaian Open/Close',
    icon: Wrench,
    tone: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
    href: monitoring.flm().url,
    component: 'monitoring/flm',
    permission: 'monitoring.view',
};

const ABNORMAL: MobileMenu = {
    key: 'mon-abnormal',
    group: 'monitoring',
    title: 'Monitoring Abnormal & Gangguan',
    short: 'Abnormal',
    description: 'Kondisi abnormal, gangguan pembangkit, durasi & LH-05',
    icon: AlertTriangle,
    tone: 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
    href: monitoring.abnormal().url,
    component: 'monitoring/abnormal',
    permission: 'monitoring.view',
};

const KELENGKAPAN: MobileMenu = {
    key: 'mon-input',
    group: 'monitoring',
    title: 'Kelengkapan Input',
    short: 'Kelengkapan Input',
    description: 'Keterisian input harian, bulanan & tahunan unit',
    icon: ClipboardCheck,
    tone: 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400',
    href: monitoring.input().url,
    component: 'monitoring/input',
    permission: 'monitoring.view',
};

const LAPORAN: MobileMenu = {
    key: 'mon-laporan',
    group: 'monitoring',
    title: 'Verifikasi Laporan',
    short: 'Verifikasi Laporan',
    description: 'Status verifikasi, persetujuan & pengesahan laporan',
    icon: FileCheck2,
    tone: 'bg-violet-500/10 text-violet-600 dark:text-violet-400',
    href: monitoring.laporan().url,
    component: 'monitoring/laporan',
    permission: 'monitoring.view',
};

export const MONITORING_ALL_MENUS: MobileMenu[] = [
    RINGKASAN,
    KEHADIRAN,
    RESUME,
    LOGSHEET,
    PATROL_CHECK,
    FLM,
    ABNORMAL,
    KELENGKAPAN,
    LAPORAN,
];

export const MONITORING_OPERASI_MENUS: MobileMenu[] = MONITORING_ALL_MENUS;
export const MONITORING_HAR_MENUS: MobileMenu[] = [
    RINGKASAN,
    KEHADIRAN,
    RESUME,
    LOGSHEET,
    PATROL_CHECK,
    FLM,
    ABNORMAL,
    KELENGKAPAN,
    LAPORAN,
];
export const MONITORING_OPHAR_MENUS: MobileMenu[] = MONITORING_ALL_MENUS;

export const MONITORING_K3_MENUS: MobileMenu[] = [
    RINGKASAN,
    KEHADIRAN,
    RESUME,
    PATROL_CHECK,
    KELENGKAPAN,
    LAPORAN,
];

export const MONITORING_PDM_MENUS: MobileMenu[] = [
    RINGKASAN,
    KEHADIRAN,
    RESUME,
    PATROL_CHECK,
    KELENGKAPAN,
    LAPORAN,
];

export const MONITORING_LOGISTIK_MENUS: MobileMenu[] = [
    RINGKASAN,
    KEHADIRAN,
    RESUME,
    KELENGKAPAN,
    LAPORAN,
];

export const MONITORING_FUEL_FACILITY_MENUS: MobileMenu[] = [
    RINGKASAN,
    KEHADIRAN,
    RESUME,
    KELENGKAPAN,
];
