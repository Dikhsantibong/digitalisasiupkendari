import { PdmFormulirPage } from '@/components/pdm/formulir-page';
import type { PdmFormulirProps } from '@/components/pdm/formulir-page';
import { dashboard } from '@/routes';
import pdmFormulir from '@/routes/pdm/formulir';
import combustionPressureRoutes from '@/routes/pdm/formulir/combustion-pressure';

export default function CombustionPressurePage(props: PdmFormulirProps) {
    return (
        <PdmFormulirPage
            props={props}
            description="Pengukuran tekanan pembakaran, temperatur gas buang dan rack injection pump per silinder."
            indexUrl={combustionPressureRoutes.index().url}
            storeUrl={combustionPressureRoutes.store().url}
            tables={[
                {
                    key: 'measurements',
                    title: 'Pengukuran per Silinder',
                    rowHeader: 'Silinder',
                    rowLabel: (row) => `Silinder ${row.cylinder}`,
                    cylinders: { numberKey: 'cylinder', blank: { combustion_pressure: '', exhaust_temp: '', rack_position: '' } },
                    columns: [
                        { key: 'combustion_pressure', label: 'Tekanan Pembakaran (kg/cm²)', type: 'number' },
                        { key: 'exhaust_temp', label: 'Temperatur Gas Buang (°C)', type: 'number' },
                        { key: 'rack_position', label: 'Rack Injection Pump', type: 'number' },
                    ],
                },
            ]}
            notes={[
                { key: 'standard_allowed', label: 'Standar yang Diizinkan' },
                { key: 'cylinder_notes', label: 'Keterangan Silinder', type: 'textarea', wide: true },
                { key: 'visual_inspection', label: 'Hasil Pemeriksaan Visual', type: 'textarea', wide: true },
            ]}
        />
    );
}

CombustionPressurePage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Formulir PdM', href: pdmFormulir.index() },
        { title: 'Tekanan Pembakaran', href: combustionPressureRoutes.index() },
    ],
};
