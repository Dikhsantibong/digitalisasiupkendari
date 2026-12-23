import {
    BarChart3,
    CalendarRange,
    ClipboardList,
    Droplets,
    FileBarChart,
} from 'lucide-react';
import type { MobileMenu } from '@/layouts/mobile/types';
import { UP_KENDARI_FORMULIR } from '@/lib/up-kendari-formulir-menus';
import { UP_KENDARI_PROJECT } from '@/lib/up-kendari-project-menus';
import upKendari from '@/routes/up-kendari';
import formulirSheet from '@/routes/up-kendari/formulir/sheet';
import jadwalSheet from '@/routes/up-kendari/jadwal/sheet';
import laporan from '@/routes/up-kendari/laporan';
import projectInput from '@/routes/up-kendari/project/input';

/** Phone menus of the unit UP Kendari (user, 2026-12-24): its dashboard, jadwal, input project, formulir and laporan. */
export const UP_KENDARI_MENUS: MobileMenu[] = [
    {
        key: 'upk-dashboard',
        group: 'upk-dashboard',
        title: 'Dashboard UP Kendari',
        short: 'Dashboard',
        description: 'Grafik jadwal & hasil ukur CBM/PDM',
        icon: BarChart3,
        tone: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
        href: upKendari.dashboard().url,
        component: 'up-kendari/dashboard/index',
        permission: ['up_kendari.jadwal.view', 'up_kendari.formulir.view'],
    },
    {
        key: 'upk-cbm-quarterly',
        group: 'upk-jadwal',
        title: 'Jadwal CBM Quarterly',
        short: 'CBM Quarterly',
        description: 'Condition Based Maintenance tiap triwulan',
        icon: CalendarRange,
        tone: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
        href: jadwalSheet.index('cbm-quarterly').url,
        component: 'up-kendari/jadwal/cbm-quarterly/index',
        permission: 'up_kendari.jadwal.view',
    },
    {
        key: 'upk-tim-cbm-pdm',
        group: 'upk-jadwal',
        title: 'Jadwal Tim CBM PDM & MATLEV',
        short: 'Tim CBM PDM',
        description: 'Kunjungan tim ke seluruh pembangkit',
        icon: ClipboardList,
        tone: 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400',
        href: jadwalSheet.index('tim-cbm-pdm').url,
        component: 'up-kendari/jadwal/tim-cbm-pdm/index',
        permission: 'up_kendari.jadwal.view',
    },
    {
        key: 'upk-air-pendingin',
        group: 'upk-jadwal',
        title: 'Jadwal Pengujian Air Pendingin',
        short: 'Air Pendingin',
        description: 'Pengujian kualitas air pendingin engine tiap bulan',
        icon: Droplets,
        tone: 'bg-teal-500/10 text-teal-600 dark:text-teal-400',
        href: jadwalSheet.index('air-pendingin').url,
        component: 'up-kendari/jadwal/air-pendingin/index',
        permission: 'up_kendari.jadwal.view',
    },
    ...UP_KENDARI_PROJECT.map((item): MobileMenu => ({
        key: `upk-project-${item.key}`,
        group: 'upk-project',
        title: item.title,
        short: item.title,
        description: item.description,
        icon: item.icon,
        tone: item.tone,
        href: projectInput.index(item.key).url,
        component: `up-kendari/project/${item.key}/index`,
        permission: 'up_kendari.project.view',
    })),
    ...UP_KENDARI_FORMULIR.map((form): MobileMenu => ({
        key: `upk-formulir-${form.key}`,
        group: 'upk-formulir',
        title: form.title.replace('Pengukuran', 'Formulir'),
        short: form.title.replace('Pengukuran ', ''),
        description: form.description,
        icon: form.icon,
        tone: form.tone,
        href: formulirSheet.index(form.key).url,
        component: `up-kendari/formulir/${form.key}/index`,
        permission: 'up_kendari.formulir.view',
    })),
    {
        key: 'upk-laporan',
        group: 'upk-laporan',
        title: 'Laporan CBM, PDM & Maturity Level',
        short: 'Laporan',
        description: 'Laporan tiap semester, siap cetak PDF & Excel',
        icon: FileBarChart,
        tone: 'bg-violet-500/10 text-violet-600 dark:text-violet-400',
        href: laporan.index().url,
        component: 'up-kendari/laporan/index',
        permission: 'up_kendari.laporan.view',
    },
];
