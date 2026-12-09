import { PetugasJadwalSheet } from '@/pages/har/jadwal/patrol-check/index';
import { dashboard } from '@/routes';
import jadwal from '@/routes/har/jadwal';
import inventaris from '@/routes/har/jadwal/inventaris';

type SheetProps = Omit<Parameters<typeof PetugasJadwalSheet>[0], 'meta'>;

/**
 * Jadwal Inventarisasi Tools & Material Pemeliharaan (user, 2026-12-10): per
 * Harmes / Harlist like the Jadwal Piket Patrol Check; a day's realisasi is
 * recorded when the petugas checks Input Material & Peralatan.
 */
export default function HarJadwalInventarisPage(props: SheetProps) {
    return (
        <PetugasJadwalSheet
            {...props}
            meta={{
                title: 'Jadwal Inventarisasi Tools & Material',
                description:
                    'Jadwal pengecekan inventaris tools & material oleh Harmes / Harlist. Realisasi terisi otomatis saat petugas menyimpan cek kelengkapan (Lengkap / Tidak Lengkap / Tidak Ada) di Input Material & Peralatan.',
                sheetName: 'Inventarisasi',
                filePrefix: 'Jadwal_Inventarisasi_Tools_Material',
                dayLabel: 'Hari Pengecekan',
                autoFillHint:
                    'Isi RENCANA sesuai Jadwal Shift Harmes / Harlist: tiap hari kerja 1 petugas yang masuk (bila Jadwal Shift kosong, bergiliran pada hari kerja)',
                syncHint: 'Otomatis dari cek Input Material & Peralatan',
                empty: 'Belum ada Harmes / Harlist di unit ini.',
                urls: {
                    index: inventaris.index().url,
                    store: inventaris.store().url,
                    autoFill: inventaris.autoFill().url,
                    pdf: inventaris.pdf().url,
                },
            }}
        />
    );
}

HarJadwalInventarisPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Jadwal Pemeliharaan', href: jadwal.index() },
        { title: 'Inventarisasi Tools & Material', href: inventaris.index() },
    ],
};
