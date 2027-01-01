import { LogistikJadwalSheetPage } from '@/components/logistik/jadwal-sheet-page';
import type {
    LogistikJadwalSheetPageProps,
    SheetRoutes,
} from '@/components/logistik/jadwal-sheet-page';
import { dashboard } from '@/routes';
import pdmInput from '@/routes/pdm/input';
import inputAplikasi from '@/routes/pdm/input/input-aplikasi';

const ROUTES: SheetRoutes = { ...inputAplikasi, menu: pdmInput.index };

/**
 * Laporan Input Data Aplikasi PdM Pembangkit (user, 2027-01-02): the
 * grid of the same sheet of Logistik & Gudang, saved by Pdm\InputAplikasiController.
 */
export default function PdmInputAplikasi(props: LogistikJadwalSheetPageProps) {
    return <LogistikJadwalSheetPage {...props} moduleRoutes={ROUTES} />;
}

PdmInputAplikasi.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input PdM & Maturity Level', href: pdmInput.index() },
        {
            title: 'Input Data Aplikasi PdM Pembangkit',
            href: inputAplikasi.index(),
        },
    ],
};
