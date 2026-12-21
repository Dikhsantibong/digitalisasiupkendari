import { StartStopSheet } from '@/components/operator/start-stop-sheet';
import type { StartStopSheetData } from '@/components/operator/start-stop-sheet';
import { dashboard } from '@/routes';
import operasiPengusahaan from '@/routes/operasi/pengusahaan';
import startStopMesin from '@/routes/operasi/pengusahaan/start-stop-mesin';

/**
 * Start Stop Mesin — Akses 2 Input Operasi (user, 2026-12-22): the same runs
 * the operators fill in Start Stop Engine (operator_start_stops), for every
 * unit of the UL / lingkup TL. Saved through the same rules as the Operator
 * page (App\Services\Operator\StartStopSheet).
 */
export default function StartStopMesinIndex(props: StartStopSheetData) {
    const { unit, filters, period_label } = props;

    return (
        <StartStopSheet
            {...props}
            title="Start Stop Mesin"
            description={`Jam start, CBG on, CBG off dan stop setiap mesin dari inputan operator (Start Stop Engine) — ${unit.name} · ${period_label}. Perubahan di sini juga tampil di halaman operator; stop karena gangguan dihitung ke Jumlah Kali Gangguan.`}
            unitLabel="Unit Layanan (UL)"
            indexUrl={startStopMesin.index().url}
            syncUrl={startStopMesin.sync().url}
            pdfUrl={startStopMesin.pdf({ query: filters }).url}
        />
    );
}

StartStopMesinIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Operasi', href: operasiPengusahaan.index('input') },
        { title: 'Start Stop Mesin', href: startStopMesin.index() },
    ],
};
