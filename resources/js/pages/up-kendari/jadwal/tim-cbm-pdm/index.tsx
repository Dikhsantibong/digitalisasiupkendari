import { UpKendariJadwalSheetPage } from '@/components/up-kendari/jadwal-sheet-page';
import type { JadwalSheetPageProps } from '@/components/up-kendari/jadwal-sheet-page';
import { dashboard } from '@/routes';
import upKendariJadwal from '@/routes/up-kendari/jadwal';
import jadwalSheet from '@/routes/up-kendari/jadwal/sheet';

export default function UpKendariJadwalTimCbmPdm(props: JadwalSheetPageProps) {
    return <UpKendariJadwalSheetPage {...props} />;
}

UpKendariJadwalTimCbmPdm.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Jadwal UP Kendari', href: upKendariJadwal.index() },
        {
            title: 'Jadwal Tim CBM PDM dan MATLEV',
            href: jadwalSheet.index('tim-cbm-pdm'),
        },
    ],
};
