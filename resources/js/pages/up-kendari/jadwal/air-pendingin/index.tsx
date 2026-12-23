import { UpKendariJadwalSheetPage } from '@/components/up-kendari/jadwal-sheet-page';
import type { JadwalSheetPageProps } from '@/components/up-kendari/jadwal-sheet-page';
import { dashboard } from '@/routes';
import upKendariJadwal from '@/routes/up-kendari/jadwal';
import jadwalSheet from '@/routes/up-kendari/jadwal/sheet';

export default function UpKendariJadwalAirPendingin(
    props: JadwalSheetPageProps,
) {
    return <UpKendariJadwalSheetPage {...props} />;
}

UpKendariJadwalAirPendingin.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Jadwal UP Kendari', href: upKendariJadwal.index() },
        {
            title: 'Jadwal Pengujian Air Pendingin',
            href: jadwalSheet.index('air-pendingin'),
        },
    ],
};
