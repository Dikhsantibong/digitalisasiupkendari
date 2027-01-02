import { OPERASI_MONTHS } from '@/components/operasi/filter-select';
import {
    isPtwFilled,
    PermitToWorkPage,
    ptwSource,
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
    own_rows: boolean;
};

export default function PdmPermitToWorkInput({
    unit,
    filters,
    options,
    rows,
    own_rows,
}: Props) {
    const periodLabel = `${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`;

    return (
        <PermitToWorkPage
            filters={filters}
            rows={rows}
            options={options}
            can_write={false}
            description={`${ptwSource('PdM', own_rows)} ${unit.name} · ${periodLabel}.`}
            indexUrl={permitToWork.index().url}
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
                name: 'PdM',
                ownRows: own_rows,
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
