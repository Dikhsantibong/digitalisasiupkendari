import {
    HarJadwalPengukuranPage,
    pengukuranBreadcrumbs,
} from '@/components/har/pengukuran-jadwal-page';
import type { PengukuranJadwalProps } from '@/components/har/pengukuran-jadwal-page';
import pengukuranAir from '@/routes/har/jadwal/pengukuran-air';

/** Jadwal Pengukuran Kualitas Air (Jadwal Pemeliharaan, user 2026-12-10). */
export default function HarJadwalPengukuranAirPage(
    props: PengukuranJadwalProps,
) {
    return <HarJadwalPengukuranPage {...props} />;
}

HarJadwalPengukuranAirPage.layout = {
    breadcrumbs: pengukuranBreadcrumbs(
        'Pengukuran Kualitas Air',
        pengukuranAir.index(),
    ),
};
