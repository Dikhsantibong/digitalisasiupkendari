import { RencanaRealisasiPage } from '@/components/har/rencana-realisasi-page';
import type { RencanaRealisasiPageProps } from '@/components/har/rencana-realisasi-page';
import { dashboard } from '@/routes';
import jadwal from '@/routes/har/jadwal';
import monitoringPelumas from '@/routes/har/jadwal/monitoring-pelumas';
import pengukuranAir from '@/routes/har/jadwal/pengukuran-air';

export type PengukuranJadwalProps = RencanaRealisasiPageProps & {
    jadwal: { scope: 'air' | 'pelumas'; title: string; description: string };
};

/**
 * Jadwal Pengukuran Kualitas Air / Jadwal Monitoring Pelumas (Jadwal
 * Pemeliharaan, user 2026-12-10): the same air / pelumas rencana & realisasi
 * sheets as Input Pemeliharaan (Pengusahaan), so both always agree. Not part
 * of the Laporan Project Pemeliharaan.
 */
export function HarJadwalPengukuranPage(props: PengukuranJadwalProps) {
    const routes =
        props.jadwal.scope === 'air' ? pengukuranAir : monitoringPelumas;

    return (
        <RencanaRealisasiPage
            {...props}
            urls={{
                index: routes.index().url,
                store: routes.store().url,
                back: jadwal.index().url,
                backLabel: 'Kembali ke Jadwal Pemeliharaan',
            }}
        />
    );
}

/** Breadcrumbs of one of the two jadwal pages. */
export const pengukuranBreadcrumbs = (
    title: string,
    href: ReturnType<typeof pengukuranAir.index>,
) => [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Jadwal Pemeliharaan', href: jadwal.index() },
    { title, href },
];
