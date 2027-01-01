import { LogistikJadwalSheetPage } from '@/components/logistik/jadwal-sheet-page';
import type {
    LogistikJadwalSheetPageProps,
    SheetRoutes,
} from '@/components/logistik/jadwal-sheet-page';
import { dashboard } from '@/routes';
import operasiInput from '@/routes/operasi/input';
import inputAplikasi from '@/routes/operasi/input/input-aplikasi';

const ROUTES: SheetRoutes = { ...inputAplikasi, menu: operasiInput.index };

/**
 * Laporan Input Data Aplikasi Pembangkit (user, 2027-01-02): the
 * grid of the same sheet of Logistik & Gudang, saved by Operasi\InputAplikasiController.
 */
export default function OperasiInputAplikasi(
    props: LogistikJadwalSheetPageProps,
) {
    return <LogistikJadwalSheetPage {...props} moduleRoutes={ROUTES} />;
}

OperasiInputAplikasi.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Laporan Project Operasi', href: operasiInput.index() },
        {
            title: 'Input Data Aplikasi Pembangkit',
            href: inputAplikasi.index(),
        },
    ],
};
