import { StartStopSheet } from '@/components/operator/start-stop-sheet';
import type { StartStopSheetData } from '@/components/operator/start-stop-sheet';
import { dashboard } from '@/routes';
import startStop from '@/routes/operator/start-stop';

/**
 * Start Stop Engine (modul Operator): the month sheet of one unit — see
 * {@link StartStopSheet}, shared with Akses 2 Start Stop Mesin.
 */
export default function StartStopIndex(props: StartStopSheetData) {
    return (
        <StartStopSheet
            {...props}
            indexUrl={startStop.index().url}
            syncUrl={startStop.sync().url}
            pdfUrl={startStop.pdf({ query: props.filters }).url}
        />
    );
}

StartStopIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Start Stop Engine', href: startStop.index() },
    ],
};
