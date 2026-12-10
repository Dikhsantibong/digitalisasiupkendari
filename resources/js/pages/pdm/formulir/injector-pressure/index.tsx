import { PdmFormulirPage } from '@/components/pdm/formulir-page';
import type { PdmFormulirProps } from '@/components/pdm/formulir-page';
import { dashboard } from '@/routes';
import formulirPemeliharaan from '@/routes/har/formulir-pemeliharaan';
import injectorPressureRoutes from '@/routes/har/formulir-pemeliharaan/injector-pressure';

export default function InjectorPressurePage(props: PdmFormulirProps) {
    return (
        <PdmFormulirPage
            props={props}
            description="Pengukuran tekanan pengabutan injektor per silinder, sebelum dan sesudah kalibrasi."
            indexUrl={injectorPressureRoutes.index().url}
            storeUrl={injectorPressureRoutes.store().url}
            tables={[
                {
                    key: 'measurements',
                    title: 'Tekanan Pengabutan per Silinder',
                    rowHeader: 'Silinder',
                    rowLabel: (row) => `Silinder ${row.cylinder}`,
                    cylinders: { numberKey: 'cylinder', blank: { pressure_before: '', pressure_after: '', nozzle_holes: '', notes: '' } },
                    columns: [
                        { key: 'pressure_before', label: 'Tekanan Sebelum (kg/cm²)', type: 'number' },
                        { key: 'pressure_after', label: 'Tekanan Sesudah (kg/cm²)', type: 'number' },
                        { key: 'nozzle_holes', label: 'Lubang Nozzle (BH)' },
                        { key: 'notes', label: 'Keterangan', wide: true },
                    ],
                },
            ]}
            notes={[
                { key: 'standard_allowed', label: 'Standar yang Diizinkan' },
                { key: 'visual_inspection', label: 'Hasil Pemeriksaan Visual', type: 'textarea', wide: true },
            ]}
        />
    );
}

InjectorPressurePage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Formulir Pemeliharaan', href: formulirPemeliharaan.index() },
        { title: 'Tekanan Pengabutan Injektor', href: injectorPressureRoutes.index() },
    ],
};
