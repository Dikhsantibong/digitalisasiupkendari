import { RencanaRealisasiPage } from '@/components/har/rencana-realisasi-page';
import type { RencanaRealisasiPageProps } from '@/components/har/rencana-realisasi-page';
import { dashboard } from '@/routes';
import harPengusahaan from '@/routes/har/pengusahaan';
import rencanaRealisasi from '@/routes/har/pengusahaan/rencana-realisasi';

/** Akses 2 — Rencana & Realisasi (Input Pemeliharaan). */
export default function RencanaRealisasiIndex(
    props: RencanaRealisasiPageProps,
) {
    return <RencanaRealisasiPage {...props} />;
}

RencanaRealisasiIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        {
            title: 'Input Laporan Pemeliharaan',
            href: harPengusahaan.index('input'),
        },
        { title: 'Rencana & Realisasi', href: rencanaRealisasi.index() },
    ],
};
