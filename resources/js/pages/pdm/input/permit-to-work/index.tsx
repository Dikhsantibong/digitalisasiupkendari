import { OPERASI_MONTHS } from '@/components/operasi/filter-select';
import {
    isPtwFilled,
    PermitToWorkPage,
} from '@/components/operasi/permit-to-work-page';
import type {
    PtwFilters,
    PtwRow,
} from '@/components/operasi/permit-to-work-page';
import { downloadPermitToWorkWorkbook } from '@/lib/pdm-input-excel';
import { dashboard } from '@/routes';
import pdmInput from '@/routes/pdm/input';
import permitToWork from '@/routes/pdm/input/permit-to-work';
import type { IdName } from '@/types';

type Props = {
    unit: IdName;
    filters: PtwFilters;
    options: { units: IdName[]; years: number[] };
    rows: PtwRow[];
    can_write: boolean;
};

export default function PdmPermitToWorkInput({
    unit,
    filters,
    options,
    rows,
    can_write,
}: Props) {
    const periodLabel = `${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`;

    return (
        <PermitToWorkPage
            filters={filters}
            rows={rows}
            options={options}
            can_write={can_write}
            description={`Pencatatan izin kerja tim PdM dan status Open/Close — ${unit.name} · ${periodLabel}.`}
            indexUrl={permitToWork.index().url}
            storeUrl={permitToWork.store().url}
            pdfUrl={
                permitToWork.pdf({
                    query: {
                        unit_id: filters.unit_id,
                        month: filters.month,
                        year: filters.year,
                    },
                }).url
            }
            division={{
                backUrl: pdmInput.index().url,
                exportExcel: (current) =>
                    downloadPermitToWorkWorkbook(
                        unit.name,
                        periodLabel,
                        current.map((row) => ({
                            ...row,
                            filled: isPtwFilled(row),
                        })),
                        `Laporan_PTW_PdM_${unit.name.replace(/\s+/g, '_')}_${filters.month}_${filters.year}.xlsx`,
                    ),
            }}
        />
    );
}

PdmPermitToWorkInput.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input PdM & Maturity Level', href: pdmInput.index() },
        { title: 'Laporan PTW', href: permitToWork.index() },
    ],
};
