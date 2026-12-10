import {
    HarJadwalPengukuranPage,
    pengukuranBreadcrumbs,
} from '@/components/har/pengukuran-jadwal-page';
import type { PengukuranJadwalProps } from '@/components/har/pengukuran-jadwal-page';
import monitoringPelumas from '@/routes/har/jadwal/monitoring-pelumas';

/** Jadwal Monitoring Pelumas (Jadwal Pemeliharaan, user 2026-12-10). */
export default function HarJadwalMonitoringPelumasPage(
    props: PengukuranJadwalProps,
) {
    return <HarJadwalPengukuranPage {...props} />;
}

HarJadwalMonitoringPelumasPage.layout = {
    breadcrumbs: pengukuranBreadcrumbs(
        'Monitoring Pelumas',
        monitoringPelumas.index(),
    ),
};
