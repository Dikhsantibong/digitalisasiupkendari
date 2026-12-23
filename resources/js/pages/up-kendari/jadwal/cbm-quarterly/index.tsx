import { UpKendariJadwalSheetPage } from '@/components/up-kendari/jadwal-sheet-page';
import type { JadwalSheetPageProps } from '@/components/up-kendari/jadwal-sheet-page';
import { dashboard } from '@/routes';
import upKendariJadwal from '@/routes/up-kendari/jadwal';
import jadwalSheet from '@/routes/up-kendari/jadwal/sheet';

export default function UpKendariJadwalCbmQuarterly(
    props: JadwalSheetPageProps,
) {
    return <UpKendariJadwalSheetPage {...props} />;
}

UpKendariJadwalCbmQuarterly.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Jadwal UP Kendari', href: upKendariJadwal.index() },
        {
            title: 'Jadwal CBM Quarterly',
            href: jadwalSheet.index('cbm-quarterly'),
        },
    ],
};
