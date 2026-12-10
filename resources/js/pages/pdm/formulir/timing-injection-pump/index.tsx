import { CHECK_FIELD, PdmFormulirPage } from '@/components/pdm/formulir-page';
import type { PdmFormulirProps } from '@/components/pdm/formulir-page';
import { dashboard } from '@/routes';
import formulirPemeliharaan from '@/routes/har/formulir-pemeliharaan';
import timingInjectionPumpRoutes from '@/routes/har/formulir-pemeliharaan/timing-injection-pump';

export default function TimingInjectionPumpPage(props: PdmFormulirProps) {
    return (
        <PdmFormulirPage
            props={props}
            description="Checklist timing pembakaran injection pump per silinder, sebelum dan sesudah penyetelan."
            indexUrl={timingInjectionPumpRoutes.index().url}
            storeUrl={timingInjectionPumpRoutes.store().url}
            tables={[
                {
                    key: 'checklist_items',
                    title: 'Timing Pembakaran per Silinder',
                    rowHeader: 'Silinder',
                    rowLabel: (row) => `Silinder ${row.cylinder}`,
                    cylinders: { numberKey: 'cylinder', blank: { timing_before: 'v', timing_after: 'v', notes: '' } },
                    columns: [
                        { key: 'timing_before', label: 'Sebelum', ...CHECK_FIELD },
                        { key: 'timing_after', label: 'Sesudah', ...CHECK_FIELD },
                        { key: 'notes', label: 'Keterangan', wide: true },
                    ],
                },
            ]}
            notes={[
                { key: 'standard_allowed', label: 'Standar yang Diizinkan' },
                { key: 'notes', label: 'Catatan', type: 'textarea', wide: true },
            ]}
        />
    );
}

TimingInjectionPumpPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Formulir Pemeliharaan', href: formulirPemeliharaan.index() },
        { title: 'Timing Injection Pump', href: timingInjectionPumpRoutes.index() },
    ],
};
