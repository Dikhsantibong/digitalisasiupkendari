import { Activity, Droplets, FlaskConical, Gauge, Volume2 } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

/** The formulir of UP Kendari in menu order (App\Support\UpKendariFormulir::FORMS). */
export const UP_KENDARI_FORMULIR: {
    key: string;
    title: string;
    description: string;
    icon: LucideIcon;
    tone: string;
}[] = [
    {
        key: 'kualitas-oli',
        title: 'Pengukuran Kualitas Oli',
        description: 'Viskositas, TBN, water content, soot dan parameter lain',
        icon: FlaskConical,
        tone: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
    },
    {
        key: 'kualitas-air',
        title: 'Pengukuran Kualitas Air',
        description: 'Conductivity, TDS, pH, CaCO3 dan temperatur',
        icon: Droplets,
        tone: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
    },
    {
        key: 'tekanan-pembakaran',
        title: 'Pengukuran Tekanan Pembakaran',
        description: 'Tekanan tiap cylinder head dalam bar',
        icon: Gauge,
        tone: 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
    },
    {
        key: 'vibrasi-rotation',
        title: 'Pengukuran Vibrasi Rotation',
        description: 'RMS mesin dan generator dalam mm/s',
        icon: Activity,
        tone: 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400',
    },
    {
        key: 'kebisingan',
        title: 'Pengukuran Kebisingan',
        description: 'Tingkat bising tiap area terhadap nilai ambang batas',
        icon: Volume2,
        tone: 'bg-teal-500/10 text-teal-600 dark:text-teal-400',
    },
];
