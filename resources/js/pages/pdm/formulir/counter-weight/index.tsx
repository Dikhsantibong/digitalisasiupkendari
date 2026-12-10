import { CONDITION_FIELD, PdmFormulirPage } from '@/components/pdm/formulir-page';
import type { PdmFormulirProps } from '@/components/pdm/formulir-page';
import { dashboard } from '@/routes';
import formulirPemeliharaan from '@/routes/har/formulir-pemeliharaan';
import counterWeightRoutes from '@/routes/har/formulir-pemeliharaan/counter-weight';

export default function CounterWeightPage(props: PdmFormulirProps) {
    return (
        <PdmFormulirPage
            props={props}
            description="Pemeriksaan kondisi kekencangan baut counter weight per silinder."
            indexUrl={counterWeightRoutes.index().url}
            storeUrl={counterWeightRoutes.store().url}
            tables={[
                {
                    key: 'measurements',
                    title: 'Kondisi Baut per Silinder',
                    rowHeader: 'Silinder',
                    rowLabel: (row) => `Silinder ${row.cylinder}`,
                    cylinders: { numberKey: 'cylinder', blank: { condition: 'baik', notes: '' } },
                    columns: [
                        { key: 'condition', label: 'Kondisi Baut Counter Weight', ...CONDITION_FIELD },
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

CounterWeightPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Formulir Pemeliharaan', href: formulirPemeliharaan.index() },
        { title: 'Baut Counter Weight', href: counterWeightRoutes.index() },
    ],
};
