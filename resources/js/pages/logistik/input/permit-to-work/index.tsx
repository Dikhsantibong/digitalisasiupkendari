import { useMemo } from 'react';
import { logistikFormBreadcrumbs } from '@/components/logistik/form-input-page';
import type { LogistikFormInputPageProps } from '@/components/logistik/form-input-page';
import { OPERASI_MONTHS } from '@/components/operasi/filter-select';
import {
    isPtwFilled,
    PermitToWorkPage,
} from '@/components/operasi/permit-to-work-page';
import type { PtwRow } from '@/components/operasi/permit-to-work-page';
import { downloadLogistikFormWorkbook } from '@/lib/logistik-form-excel';
import type { FormRow } from '@/lib/logistik-form-excel';
import logistikInput from '@/routes/logistik/input';
import formRoutes from '@/routes/logistik/input/form';

const FORM = 'permit-to-work';
const SECTION = 'ptw';

const fromFormRow = (row: FormRow, index: number): PtwRow => ({
    id: row.id ?? null,
    no_urut: index + 1,
    uraian: String(row.data.uraian ?? ''),
    tanggal: String(row.data.tanggal ?? ''),
    status: String(row.data.close ?? '') === '1' ? 'close' : 'open',
    eviden: row.data.eviden ? String(row.data.eviden) : null,
    eviden_url: row.image_urls.eviden ?? null,
});

/** The ticks only on a filled row: a tick alone would save a blank one. */
const toFormData = (row: PtwRow) => ({
    uraian: row.uraian || null,
    tanggal: row.tanggal || null,
    open: isPtwFilled(row) && row.status === 'open' ? 1 : null,
    close: isPtwFilled(row) && row.status === 'close' ? 1 : null,
    eviden: row.eviden ?? null,
});

const toPayload = (row: PtwRow) => ({
    id: row.id ?? null,
    section: SECTION,
    data: toFormData(row),
    ...(row.eviden_file ? { files: { eviden: row.eviden_file } } : {}),
});

const toFormRow = (row: PtwRow): FormRow => ({
    section: SECTION,
    data: toFormData(row),
    image_urls: row.eviden_url ? { eviden: row.eviden_url } : {},
    files: row.eviden_file ? { eviden: row.eviden_file } : {},
});

/**
 * Laporan Permit To Work Pembangkit — definisi form: App\Support\LogistikForms
 * (key `permit-to-work`), shown in the page of Permit to Work Operasi.
 */
export default function PermitToWorkInput({
    form,
    unit,
    filters,
    options,
    rows: formRows,
    summary,
    can_write,
}: LogistikFormInputPageProps) {
    const rows = useMemo(() => formRows.map(fromFormRow), [formRows]);
    const periodLabel = `${OPERASI_MONTHS[filters.month - 1]} Tahun ${filters.year}`;

    return (
        <PermitToWorkPage
            filters={filters}
            rows={rows}
            options={options}
            can_write={can_write}
            description={`${form.description} — ${unit.name} · ${periodLabel}.`}
            indexUrl={formRoutes.index(FORM).url}
            storeUrl={formRoutes.store(FORM).url}
            pdfUrl={
                formRoutes.pdf(FORM, {
                    query: {
                        unit_id: filters.unit_id,
                        month: filters.month,
                        year: filters.year,
                    },
                }).url
            }
            toPayload={toPayload}
            division={{
                backUrl: logistikInput.index().url,
                exportExcel: (current) =>
                    downloadLogistikFormWorkbook(
                        form,
                        unit.name,
                        periodLabel,
                        current.map(toFormRow),
                        summary,
                        `${form.title.replace(/[^A-Za-z0-9]+/g, '_')}_${unit.name.replace(/\s+/g, '_')}_${filters.month}_${filters.year}.xlsx`,
                    ),
            }}
        />
    );
}

PermitToWorkInput.layout = {
    breadcrumbs: logistikFormBreadcrumbs(
        'permit-to-work',
        'Laporan Permit To Work Pembangkit',
    ),
};
