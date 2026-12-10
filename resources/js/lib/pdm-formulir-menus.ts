import {
    BatteryCharging,
    Cog,
    Droplet,
    Droplets,
    Flame,
    Gauge,
    Ruler,
    Timer,
    Vibrate,
    Waves,
    Wrench,
    Zap,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import axialConrod from '@/routes/har/formulir-pemeliharaan/axial-conrod';
import batteryVoltage from '@/routes/har/formulir-pemeliharaan/battery-voltage';
import clearanceValve from '@/routes/har/formulir-pemeliharaan/clearance-valve';
import counterWeight from '@/routes/har/formulir-pemeliharaan/counter-weight';
import crankshaftDeflection from '@/routes/har/formulir-pemeliharaan/crankshaft-deflection';
import hydrotest from '@/routes/har/formulir-pemeliharaan/hydrotest';
import injectorPressure from '@/routes/har/formulir-pemeliharaan/injector-pressure';
import motorCurrent from '@/routes/har/formulir-pemeliharaan/motor-current';
import prelubeTest from '@/routes/har/formulir-pemeliharaan/prelube-test';
import timingInjectionPump from '@/routes/har/formulir-pemeliharaan/timing-injection-pump';
import combustionPressure from '@/routes/pdm/formulir/combustion-pressure';
import lubeQuality from '@/routes/pdm/formulir/lube-quality';
import vibration from '@/routes/pdm/formulir/vibration';

export type PdmFormulirMenu = {
    /** URL slug (har/formulir-pemeliharaan/{slug} or pdm/formulir/{slug}); the page is pdm/formulir/{slug}/index. */
    slug: string;
    title: string;
    short: string;
    description: string;
    icon: LucideIcon;
    tone: string;
    href: string;
};

/**
 * Formulir PdM (user, 2026-12-03 — fase 1): the technical formulir per mesin &
 * tanggal uji moved from Akses 2 — Pengusahaan HAR. Opened with
 * pdm.input.view, saved with pdm.input.write. Read by the Formulir PdM hub,
 * the sidebar, and the phone menu.
 */
const FORMULIR_MENUS: PdmFormulirMenu[] = [
    {
        slug: 'prelube-test',
        title: 'Checklist Prelube Test',
        short: 'Prelube',
        description:
            'Checklist pelumasan awal per silinder: camshaft, conrod, piston & rocker arm.',
        icon: Droplet,
        tone: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
        href: prelubeTest.index().url,
    },
    {
        slug: 'hydrotest',
        title: 'Checklist Hydrotest',
        short: 'Hydrotest',
        description: 'Checklist kebocoran O-ring liner & liner per silinder.',
        icon: Waves,
        tone: 'bg-cyan-500/10 text-cyan-600 dark:text-cyan-400',
        href: hydrotest.index().url,
    },
    {
        slug: 'timing-injection-pump',
        title: 'Timing Injection Pump',
        short: 'Timing Pump',
        description:
            'Checklist timing pembakaran injection pump sebelum & sesudah penyetelan.',
        icon: Timer,
        tone: 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400',
        href: timingInjectionPump.index().url,
    },
    {
        slug: 'crankshaft-deflection',
        title: 'Defleksi Crankshaft',
        short: 'Crankshaft',
        description:
            'Pengukuran defleksi crankshaft per silinder (posisi A–E).',
        icon: Ruler,
        tone: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
        href: crankshaftDeflection.index().url,
    },
    {
        slug: 'counter-weight',
        title: 'Baut Counter Weight',
        short: 'Counter Weight',
        description:
            'Pemeriksaan kekencangan baut counter weight per silinder.',
        icon: Cog,
        tone: 'bg-slate-500/10 text-slate-600 dark:text-slate-300',
        href: counterWeight.index().url,
    },
    {
        slug: 'axial-conrod',
        title: 'Axial Conrod & Baut Conrod',
        short: 'Axial Conrod',
        description:
            'Pemeriksaan axial connecting rod & pengencangan baut conrod.',
        icon: Wrench,
        tone: 'bg-violet-500/10 text-violet-600 dark:text-violet-400',
        href: axialConrod.index().url,
    },
    {
        slug: 'clearance-valve',
        title: 'Clearance Valve',
        short: 'Clearance',
        description:
            'Pengukuran clearance katup exhaust & inlet sebelum dan sesudah penyetelan.',
        icon: Ruler,
        tone: 'bg-teal-500/10 text-teal-600 dark:text-teal-400',
        href: clearanceValve.index().url,
    },
    {
        slug: 'combustion-pressure',
        title: 'Tekanan Pembakaran',
        short: 'Pembakaran',
        description:
            'Tekanan pembakaran, temperatur gas buang & rack injection pump per silinder.',
        icon: Flame,
        tone: 'bg-orange-500/10 text-orange-600 dark:text-orange-400',
        href: combustionPressure.index().url,
    },
    {
        slug: 'injector-pressure',
        title: 'Tekanan Pengabutan Injektor',
        short: 'Injektor',
        description: 'Tekanan pengabutan injektor sebelum & sesudah kalibrasi.',
        icon: Gauge,
        tone: 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
        href: injectorPressure.index().url,
    },
    {
        slug: 'motor-current',
        title: 'Arus Kerja Elektro Motor',
        short: 'Arus Motor',
        description: 'Arus kerja elektro motor auxiliary per fasa (R, S, T).',
        icon: Zap,
        tone: 'bg-yellow-500/10 text-yellow-700 dark:text-yellow-400',
        href: motorCurrent.index().url,
    },
    {
        slug: 'vibration',
        title: 'Tekanan Vibrasi',
        short: 'Vibrasi',
        description: 'Vibrasi vertikal & horizontal per titik pengukuran.',
        icon: Vibrate,
        tone: 'bg-fuchsia-500/10 text-fuchsia-600 dark:text-fuchsia-400',
        href: vibration.index().url,
    },
    {
        slug: 'lube-quality',
        title: 'Kualitas Pelumas',
        short: 'Pelumas',
        description:
            'Hasil uji laboratorium oli pelumas, analisa & rekomendasi.',
        icon: Droplets,
        tone: 'bg-lime-500/10 text-lime-700 dark:text-lime-400',
        href: lubeQuality.index().url,
    },
    {
        slug: 'battery-voltage',
        title: 'Tegangan Baterai',
        short: 'Baterai',
        description: 'Tegangan sel baterai 24 V & 110 V dan kondisi charging.',
        icon: BatteryCharging,
        tone: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
        href: batteryVoltage.index().url,
    },
];

/**
 * Formulir Pemeliharaan (user, 2026-12-11): the formulir of a P1–P5
 * pemeliharaan, under /har/formulir-pemeliharaan in the Pemeliharaan menu.
 */
export const HAR_FORMULIR_SLUGS = [
    'prelube-test',
    'hydrotest',
    'timing-injection-pump',
    'crankshaft-deflection',
    'counter-weight',
    'axial-conrod',
    'clearance-valve',
    'injector-pressure',
    'motor-current',
    'battery-voltage',
];

export const HAR_FORMULIR_MENUS: PdmFormulirMenu[] = FORMULIR_MENUS.filter(
    (menu) => HAR_FORMULIR_SLUGS.includes(menu.slug),
);

/** Formulir PdM (user, 2026-12-11): Kualitas Pelumas, Vibrasi & Tekanan Pembakaran. */
export const PDM_FORMULIR_MENUS: PdmFormulirMenu[] = FORMULIR_MENUS.filter(
    (menu) => !HAR_FORMULIR_SLUGS.includes(menu.slug),
);
