import {
    AlertTriangle,
    BellRing,
    Boxes,
    CalendarCheck,
    CalendarDays,
    Cctv,
    ClipboardCheck,
    ClipboardList,
    Droplets,
    FileBarChart,
    FileCheck2,
    FilePen,
    FileText,
    Flame,
    HardHat,
    Image,
    ScrollText,
    ShieldCheck,
    SignpostBig,
    Siren,
    Sparkles,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { MobileMenu, MobileMenuGroup } from '@/layouts/mobile/types';
import k3Accident from '@/routes/k3/input/accident';
import k3AirLimbah from '@/routes/k3/input/air-limbah';
import k3AparCheck from '@/routes/k3/input/apar-check';
import k3Attachment from '@/routes/k3/input/attachment';
import k3Cctv from '@/routes/k3/input/cctv';
import k3Certificate from '@/routes/k3/input/certificate';
import k3DokumenIk from '@/routes/k3/input/dokumen-ik';
import k3Emergency from '@/routes/k3/input/emergency';
import k3EmergencyFacility from '@/routes/k3/input/emergency-facility';
import k3FireAlarm from '@/routes/k3/input/fire-alarm';
import k3Hydrant from '@/routes/k3/input/hydrant';
import k3Inspection from '@/routes/k3/input/inspection';
import k3KesiapanApd from '@/routes/k3/input/kesiapan-apd';
import k3KondisiK3 from '@/routes/k3/input/kondisi-k3';
import k3Patrol from '@/routes/k3/input/patrol';
import k3Program5s5r from '@/routes/k3/input/program-5s5r';
import k3Rambu from '@/routes/k3/input/rambu';
import k3Rekap5s5r from '@/routes/k3/input/rekap-5s5r';
import k3Laporan from '@/routes/k3/laporan';

const TONES = [
    'bg-sky-500/10 text-sky-600 dark:text-sky-400',
    'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
    'bg-amber-500/10 text-amber-600 dark:text-amber-400',
    'bg-rose-500/10 text-rose-600 dark:text-rose-400',
    'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400',
    'bg-teal-500/10 text-teal-600 dark:text-teal-400',
    'bg-orange-500/10 text-orange-600 dark:text-orange-400',
    'bg-violet-500/10 text-violet-600 dark:text-violet-400',
];

type Entry = [key: string, title: string, short: string, icon: LucideIcon, href: string, component: string];

const section = (group: MobileMenuGroup, permission: string, description: string, entries: Entry[]): MobileMenu[] =>
    entries.map(([key, title, short, icon, href, component], index) => ({
        key: `k3p-${key}`,
        group,
        title,
        short,
        description,
        icon,
        tone: TONES[index % TONES.length],
        href,
        component,
        permission,
    }));

/**
 * Phone menus of Akses 1 — Laporan Project K3 (Koordinator & Office K3):
 * Jadwal, Input, Formulir, Monitoring and Laporan — the same pages as the
 * desktop hubs, each behind its Akses 1 permission (never a Pengusahaan one).
 */
// Time Frame, On Call, Jadwal IK K3L, Pekerjaan Rutin 11 KIT, Inventaris APD & Monitoring K3 removed (user, 2026-12-05); Kegiatan Rutin restored.
export const K3_PROJECT_MENUS: MobileMenu[] = [
    ...section('k3p-jadwal', 'k3.input.view', 'Jadwal K3 & Lingkungan', [
        ['kegiatan-rutin', 'Jadwal Kegiatan Harian, Mingguan, Bulanan & Non Rutin K3L KIT', 'Harian, Mingguan, Bulanan', CalendarDays, '/k3/jadwal/kegiatan-rutin', 'k3/jadwal/kegiatan-rutin/index'],
        ['jadwal-patrol', 'Jadwal Patrol Check Harian K3L', 'Patrol Check', ShieldCheck, '/k3/jadwal/patrol-check', 'k3/jadwal/patrol-check/index'],
        ['pembuatan-ik', 'Jadwal Pembuatan IK K3', 'Pembuatan IK', FilePen, '/k3/jadwal/pembuatan-ik', 'k3/jadwal/pembuatan-ik/index'],
    ]),
    ...section('k3p-input', 'k3.input.view', 'Input Laporan Project K3', [
        ['accidents', 'Laporan Kecelakaan', 'Kecelakaan', ClipboardCheck, k3Accident.index().url, 'k3/input/accident/index'],
        ['inspections', 'Inspeksi Checklist', 'Inspeksi', ClipboardList, k3Inspection.index().url, 'k3/input/inspection/index'],
        ['apar-checks', 'Inspeksi APAR/APAB', 'APAR/APAB', Flame, k3AparCheck.index().url, 'k3/input/apar-check/index'],
        ['hydrant', 'Inspeksi Hydrant', 'Hydrant', Droplets, k3Hydrant.index().url, 'k3/input/hydrant/index'],
        ['cctv', 'Daftar CCTV', 'CCTV', Cctv, k3Cctv.index().url, 'k3/input/cctv/index'],
        ['fire-alarm', 'Inspeksi Fire Alarm', 'Fire Alarm', BellRing, k3FireAlarm.index().url, 'k3/input/fire-alarm/index'],
        ['rambu', 'Inspeksi Rambu-Rambu K3 & B3', 'Rambu', SignpostBig, k3Rambu.index().url, 'k3/input/rambu/index'],
        ['emergency-facility', 'Pemeriksaan Emergency Facility', 'Emergency Facility', Siren, k3EmergencyFacility.index().url, 'k3/input/emergency-facility/index'],
        ['kesiapan-apd', 'Kesiapan APD', 'Kesiapan APD', HardHat, k3KesiapanApd.index().url, 'k3/input/kesiapan-apd/index'],
        ['air-limbah', 'Logbook Pemantauan Air Limbah', 'Air Limbah', Droplets, k3AirLimbah.index().url, 'k3/input/air-limbah/index'],
        ['dokumen-ik', 'Dokumen IK K3', 'Dokumen IK', FileText, k3DokumenIk.index().url, 'k3/input/dokumen-ik/index'],
        ['emergency', 'Fasilitas Darurat', 'Fasilitas Darurat', Siren, k3Emergency.index().url, 'k3/input/emergency/index'],
        ['patrols', 'Patroli Keamanan', 'Patroli', ShieldCheck, k3Patrol.index().url, 'k3/input/patrol/index'],
        ['certificates', 'Sertifikasi Peralatan', 'Sertifikasi', ScrollText, k3Certificate.index().url, 'k3/input/certificate/index'],
        ['attachments', 'Lampiran K3', 'Lampiran', Image, k3Attachment.index().url, 'k3/input/attachment/index'],
        ['kondisi-k3', 'Kondisi K3 (Unsafe Action & Condition)', 'Kondisi K3', AlertTriangle, k3KondisiK3.index().url, 'k3/input/kondisi-k3/index'],
        ['program-5s5r', 'Program 5S 5R K3 & Keamanan', 'Program 5S 5R', Sparkles, k3Program5s5r.index().url, 'k3/input/program-5s5r/index'],
        ['rekap-5s5r', 'Rekap 5S5R Seluruh Divisi', 'Rekap 5S5R', Sparkles, k3Rekap5s5r.index().url, 'k3/input/rekap-5s5r/index'],
    ]),
    ...section('k3p-formulir', 'k3.input.view', 'Formulir Laporan Project K3', [
        ['sarana-prasarana', 'Formulir Atribut, Peralatan, Administrasi & Sarana Prasarana', 'Sarana Prasarana', ShieldCheck, '/k3/formulir/sarana-prasarana', 'k3/formulir/sarana-prasarana/index'],
        ['kontrol-mingguan', 'Form Kontrol K3 Mingguan', 'Kontrol Mingguan', CalendarCheck, '/k3/formulir/kontrol-mingguan', 'k3/formulir/kontrol-mingguan/index'],
        ['metode-pengujian', 'Formulir Metode Pengujian Peralatan', 'Metode Pengujian', FileCheck2, '/k3/formulir/metode-pengujian', 'k3/formulir/metode-pengujian/index'],
        ['tps-lb3', 'Formulir Pemeliharaan TPS LB3', 'TPS LB3', Boxes, '/k3/formulir/pemeliharaan-tps-lb3', 'k3/formulir/pemeliharaan-tps-lb3/index'],
        ['oil-trap', 'Formulir Pemeliharaan Oil Trap', 'Oil Trap', Droplets, '/k3/formulir/pemeliharaan-oil-trap', 'k3/formulir/pemeliharaan-oil-trap/index'],
    ]),
    ...section('k3p-laporan', 'k3.laporan.view', 'Laporan Pembangkit K3 (Akses 1)', [['laporan', 'Laporan K3 & Keamanan', 'Laporan', FileBarChart, k3Laporan.index().url, 'k3/laporan/index']]),
];
