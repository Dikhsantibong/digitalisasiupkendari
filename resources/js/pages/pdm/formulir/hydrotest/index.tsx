import { CHECK_FIELD, PdmFormulirPage } from '@/components/pdm/formulir-page';
import type { PdmFormulirProps } from '@/components/pdm/formulir-page';
import { dashboard } from '@/routes';
import formulirPemeliharaan from '@/routes/har/formulir-pemeliharaan';
import hydrotestRoutes from '@/routes/har/formulir-pemeliharaan/hydrotest';

export default function HydrotestPage(props: PdmFormulirProps) {
    return (
        <PdmFormulirPage
            props={props}
            description="Checklist kebocoran hydrotest per silinder: O-ring liner (OL) dan liner (L)."
            indexUrl={hydrotestRoutes.index().url}
            storeUrl={hydrotestRoutes.store().url}
            tables={[
                {
                    key: 'checklist_items',
                    title: 'Kebocoran per Silinder',
                    rowHeader: 'Silinder',
                    rowLabel: (row) => `Silinder ${row.cylinder}`,
                    cylinders: { numberKey: 'cylinder', blank: { oring_liner: 'v', liner: 'v', notes: '' } },
                    columns: [
                        { key: 'oring_liner', label: 'O-Ring Liner (OL)', ...CHECK_FIELD },
                        { key: 'liner', label: 'Liner (L)', ...CHECK_FIELD },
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

HydrotestPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Formulir Pemeliharaan', href: formulirPemeliharaan.index() },
        { title: 'Hydrotest', href: hydrotestRoutes.index() },
    ],
};
