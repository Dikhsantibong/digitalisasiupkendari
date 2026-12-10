import { PdmFormulirPage } from '@/components/pdm/formulir-page';
import type { PdmFormulirProps } from '@/components/pdm/formulir-page';
import { dashboard } from '@/routes';
import formulirPemeliharaan from '@/routes/har/formulir-pemeliharaan';
import motorCurrentRoutes from '@/routes/har/formulir-pemeliharaan/motor-current';

export default function MotorCurrentPage(props: PdmFormulirProps) {
    return (
        <PdmFormulirPage
            props={props}
            description="Pencatatan arus kerja elektro motor auxiliary mesin per fasa (R, S, T)."
            indexUrl={motorCurrentRoutes.index().url}
            storeUrl={motorCurrentRoutes.store().url}
            tables={[
                {
                    key: 'items',
                    title: 'Arus per Phasa (Ampere)',
                    rowHeader: 'No',
                    rowLabel: (row, index) => `${index + 1}. ${row.motor_name || 'Motor'}`,
                    addable: { label: 'Tambah Elektro Motor', blank: (rows) => ({ no: rows.length + 1, motor_name: '', current_r: '', current_s: '', current_t: '', notes: '' }) },
                    columns: [
                        { key: 'motor_name', label: 'Nama Elektro Motor', wide: true },
                        { key: 'current_r', label: 'R (A)', type: 'number' },
                        { key: 'current_s', label: 'S (A)', type: 'number' },
                        { key: 'current_t', label: 'T (A)', type: 'number' },
                        { key: 'notes', label: 'Keterangan', wide: true },
                    ],
                },
            ]}
            notes={[
                { key: 'notes', label: 'Catatan', type: 'textarea', wide: true },
            ]}
        />
    );
}

MotorCurrentPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Formulir Pemeliharaan', href: formulirPemeliharaan.index() },
        { title: 'Arus Elektro Motor', href: motorCurrentRoutes.index() },
    ],
};
