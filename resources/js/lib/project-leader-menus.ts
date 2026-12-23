import {
    CalendarRange,
    HandCoins,
    HeartHandshake,
    MessagesSquare,
    ShieldAlert,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import sheet from '@/routes/project-leader/input/sheet';
import tenagaKerja from '@/routes/project-leader/tenaga-kerja';

/** The Input Project Leader in menu order (App\Support\ProjectLeaderSheets::SHEETS, led by the Data Tenaga Kerja). */
export const PROJECT_LEADER_INPUTS: {
    key: string;
    title: string;
    short: string;
    description: string;
    icon: LucideIcon;
    tone: string;
    href: string;
}[] = [
    {
        key: 'tenaga-kerja',
        title: 'Data Tenaga Kerja',
        short: 'Tenaga Kerja',
        description:
            'Data pribadi, BPJS, dan DPLK pegawai. Tersimpan langsung di Master Pegawai.',
        icon: Users,
        tone: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
        href: tenagaKerja.edit().url,
    },
    {
        key: 'jadwal-meeting',
        title: 'Jadwal Meeting JPT',
        short: 'Meeting JPT',
        description:
            'Rencana dan realisasi meeting konsolidasi program & laporan JPT.',
        icon: MessagesSquare,
        tone: 'bg-orange-500/10 text-orange-600 dark:text-orange-400',
        href: sheet.show('jadwal-meeting').url,
    },
    {
        key: 'jadwal-administrasi',
        title: 'Jadwal Administrasi Program',
        short: 'Administrasi',
        description:
            'Rencana administrasi program / kegiatan KIT tiap bagian per minggu.',
        icon: CalendarRange,
        tone: 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400',
        href: sheet.show('jadwal-administrasi').url,
    },
    {
        key: 'hak-normatif',
        title: 'Pemenuhan Hak Normatif',
        short: 'Hak Normatif',
        description: 'Upah, THR, BPJS, DPLK, cuti, dan hak tenaga kerja lain.',
        icon: HandCoins,
        tone: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
        href: sheet.show('hak-normatif').url,
    },
    {
        key: 'gratifikasi',
        title: 'Gratifikasi & Konflik Kepentingan',
        short: 'Gratifikasi',
        description:
            'Diisi hanya bila ada kejadian. Bulan yang kosong tercetak NIHIL.',
        icon: ShieldAlert,
        tone: 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
        href: sheet.show('gratifikasi').url,
    },
    {
        key: 'respon-layanan',
        title: 'Respon Layanan Publik',
        short: 'Layanan Publik',
        description:
            'Pengaduan pelanggan dan penanganannya. Bulan yang kosong tercetak NIHIL.',
        icon: HeartHandshake,
        tone: 'bg-teal-500/10 text-teal-600 dark:text-teal-400',
        href: sheet.show('respon-layanan').url,
    },
];
