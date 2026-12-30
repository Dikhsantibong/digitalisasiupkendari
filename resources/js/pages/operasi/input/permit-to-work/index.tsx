import { PermitToWorkPage } from '@/components/operasi/permit-to-work-page';
import type {
    PtwFilters,
    PtwRow,
} from '@/components/operasi/permit-to-work-page';
import { dashboard } from '@/routes';
import operasiInput from '@/routes/operasi/input';
import permitToWorkRoutes from '@/routes/operasi/input/permit-to-work';
import type { IdName } from '@/types';

type Props = {
    filters: PtwFilters;
    rows: PtwRow[];
    options: {
        units: IdName[];
        years: number[];
    };
    can_write: boolean;
};

export default function PermitToWorkInput({
    filters,
    rows,
    options,
    can_write,
}: Props) {
    return (
        <PermitToWorkPage
            filters={filters}
            rows={rows}
            options={options}
            can_write={can_write}
            description="Pencatatan dan pemantauan status izin kerja (Permit to Work) untuk kegiatan pemeliharaan dan operasional pembangkit."
            indexUrl={permitToWorkRoutes.index().url}
            storeUrl={permitToWorkRoutes.store().url}
            pdfUrl={
                permitToWorkRoutes.pdf({
                    query: {
                        unit_id: filters.unit_id,
                        month: filters.month,
                        year: filters.year,
                    },
                }).url
            }
        />
    );
}

PermitToWorkInput.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Laporan Project Operasi', href: operasiInput.index() },
        { title: 'Permit to Work', href: permitToWorkRoutes.index() },
    ],
};
