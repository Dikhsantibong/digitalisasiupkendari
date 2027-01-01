import { LogistikJadwalSheetPage } from '@/components/logistik/jadwal-sheet-page';
import type {
    LogistikJadwalSheetPageProps,
    SheetRoutes,
} from '@/components/logistik/jadwal-sheet-page';
import { dashboard } from '@/routes';
import harInput from '@/routes/har/input';
import inputAplikasi from '@/routes/har/input/input-aplikasi';

const ROUTES: SheetRoutes = { ...inputAplikasi, menu: harInput.index };

/**
 * Laporan Input Data Aplikasi Online Pemeliharaan (user, 2027-01-02): the
 * grid of the same sheet of Logistik & Gudang, saved by Har\InputAplikasiController.
 */
export default function HarInputAplikasi(props: LogistikJadwalSheetPageProps) {
    return <LogistikJadwalSheetPage {...props} moduleRoutes={ROUTES} />;
}

HarInputAplikasi.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Laporan Project Pemeliharaan', href: harInput.index() },
        {
            title: 'Input Data Aplikasi Online Pemeliharaan',
            href: inputAplikasi.index(),
        },
    ],
};
