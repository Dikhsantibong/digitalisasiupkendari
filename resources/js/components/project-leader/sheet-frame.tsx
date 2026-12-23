import { Head, router } from '@inertiajs/react';
import { Loader2, Save } from 'lucide-react';
import type { ReactNode } from 'react';
import { ExportActions, PhoneExportActions } from '@/components/export-actions';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { Button } from '@/components/ui/button';
import {
    SheetPageHeader,
    UnsavedMark,
} from '@/components/up-kendari/sheet-page-header';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import input from '@/routes/project-leader/input';
import type { IdName } from '@/types';

export type ProjectFilters = { unit_id: number; month: number; year: number };

export const periodLabel = (period: { month: number; year: number }): string =>
    `${OPERASI_MONTHS[period.month - 1]} ${period.year}`;

/**
 * Around every Input Project Leader page: the header, the unit & period card
 * with Simpan, Excel and PDF at its right end (desktop), or the filters and the
 * PDF buttons above the list (phone).
 */
export function ProjectSheetFrame({
    title,
    description,
    pageUrl,
    pdfUrl,
    filters,
    options,
    saved,
    dirty,
    saving,
    canSave,
    onSave,
    confirmLeave = false,
    children,
}: {
    title: string;
    description: string;
    /** The page's own address, opened again for another unit or month. */
    pageUrl: string;
    pdfUrl: string;
    filters: ProjectFilters;
    options: { units: IdName[]; years: number[] };
    /** Whether this month is stored; absent = the page has no month of its own. */
    saved?: boolean;
    dirty: boolean;
    saving: boolean;
    /** Simpan on the desktop; the phone saves from its own bottom bar. */
    canSave: boolean;
    onSave: () => void;
    /** Ask before leaving unsaved changes (no draft is kept). */
    confirmLeave?: boolean;
    children: ReactNode;
}) {
    const compact = useCompactLayout();
    const unit = options.units.find((item) => item.id === filters.unit_id);
    const visit = (patch: Partial<ProjectFilters>) => {
        if (
            confirmLeave &&
            dirty &&
            !window.confirm('Perubahan belum disimpan akan hilang. Lanjutkan?')
        ) {
            return;
        }

        router.get(
            pageUrl,
            { ...filters, ...patch },
            { preserveScroll: true, replace: true },
        );
    };

    const width = compact ? 'w-full min-w-0' : undefined;
    const selects = (
        <>
            <OperasiSelect
                label="Unit"
                className={width}
                labelClassName={compact ? 'col-span-2' : ''}
                value={String(filters.unit_id)}
                onChange={(value) => visit({ unit_id: Number(value) })}
                options={options.units.map((item) => ({
                    value: String(item.id),
                    label: item.name,
                }))}
            />
            <OperasiSelect
                label="Bulan"
                className={width ?? 'w-36'}
                value={String(filters.month)}
                onChange={(value) => visit({ month: Number(value) })}
                options={OPERASI_MONTHS.map((label, index) => ({
                    value: String(index + 1),
                    label,
                }))}
            />
            <OperasiSelect
                label="Tahun"
                className={width ?? 'w-28'}
                value={String(filters.year)}
                onChange={(value) => visit({ year: Number(value) })}
                options={options.years.map((year) => ({
                    value: String(year),
                    label: String(year),
                }))}
            />
        </>
    );

    if (compact) {
        return (
            <>
                <Head title={title} />
                <div className="flex flex-col gap-3 p-4 pb-0">
                    <div className="grid grid-cols-2 gap-2">{selects}</div>
                    <PhoneExportActions pdfUrl={pdfUrl} name={title} />
                </div>
                {children}
            </>
        );
    }

    return (
        <>
            <Head title={title} />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <SheetPageHeader
                    back={input.index()}
                    title={title}
                    badges={[unit?.name ?? '', periodLabel(filters)]}
                    saved={saved}
                    description={description}
                />
                <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                    {selects}
                    {dirty && <UnsavedMark />}
                    <ExportActions pdfUrl={pdfUrl} name={title} dirty={dirty}>
                        {canSave && (
                            <Button
                                type="button"
                                onClick={onSave}
                                disabled={saving || !(dirty || saved === false)}
                            >
                                {saving ? (
                                    <Loader2 className="size-4 animate-spin" />
                                ) : (
                                    <Save className="size-4" />
                                )}
                                {saving ? 'Menyimpan…' : 'Simpan'}
                            </Button>
                        )}
                    </ExportActions>
                </div>
                {children}
            </div>
        </>
    );
}

/** Said when a month opens on the rows of an earlier month. */
export function TakenFrom({
    period,
    canWrite,
}: {
    period: { month: number; year: number } | null;
    canWrite: boolean;
}) {
    if (!period) {
        return null;
    }

    return (
        <p
            role="status"
            className="rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-xs text-sky-900 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-200"
        >
            Susunan diambil dari {periodLabel(period)}.
            {canWrite && ' Sesuaikan bila perlu, lalu tekan Simpan.'}
        </p>
    );
}
