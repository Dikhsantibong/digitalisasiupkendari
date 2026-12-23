import {
    BadgeCheck,
    BookOpenText,
    Images,
    ScanSearch,
    ShieldCheck,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

/** The Input Project of UP Kendari in menu order (App\Support\UpKendariProject::INPUTS). */
export const UP_KENDARI_PROJECT: {
    key: string;
    title: string;
    description: string;
    icon: LucideIcon;
    tone: string;
}[] = [
    {
        key: 'tim-maturity-level',
        title: 'Tim Maturity Level',
        description: 'Nama anggota tim di sampul laporan',
        icon: Users,
        tone: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
    },
    {
        key: 'data-teknis',
        title: 'Data Teknis & Peralatan',
        description: 'Alat ukur CBM/PDM, spesifikasi dan foto alat',
        icon: ScanSearch,
        tone: 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400',
    },
    {
        key: 'daftar-ik',
        title: 'Daftar IK',
        description: 'Instruksi kerja beserta dokumennya',
        icon: BookOpenText,
        tone: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
    },
    {
        key: 'sertifikat-kompetensi',
        title: 'Sertifikat Kompetensi',
        description: 'Sertifikat pegawai dan masa berlakunya',
        icon: BadgeCheck,
        tone: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
    },
    {
        key: 'sertifikat-peralatan',
        title: 'Sertifikat Peralatan',
        description: 'Kalibrasi alat ukur dan masa berlakunya',
        icon: ShieldCheck,
        tone: 'bg-teal-500/10 text-teal-600 dark:text-teal-400',
    },
    {
        key: 'lampiran',
        title: 'Dokumentasi & Lampiran',
        description: 'Foto kegiatan dan berkas hasil pengukuran',
        icon: Images,
        tone: 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
    },
];
