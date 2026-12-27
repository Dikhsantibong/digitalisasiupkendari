import { Head } from '@inertiajs/react';
import { Plus, RotateCcw, Save } from 'lucide-react';
import type { ReactNode } from 'react';
import { ExportActions } from '@/components/export-actions';
import { InputPageHeader } from '@/components/input-page-header';
import {
    K3MobileFilterCard,
    K3MobileHeader,
    K3MobileMetaAccordion,
} from '@/components/k3/mobile-page-shell';
import { StickyActionBar } from '@/components/mobile/sticky-action-bar';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PRINT_FORM_CONTROLS } from '@/components/pengusahaan/k3-cells';
import { K3Kop } from '@/components/pengusahaan/k3-kop';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Textarea } from '@/components/ui/textarea';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';
import k3Pengusahaan, {
    pdf as k3PengusahaanPdf,
} from '@/routes/k3/pengusahaan';
import type { IdName } from '@/types';

export type SheetFilters = { unit_id: number; month: number; year: number };

export type SheetMeta = {
    no_dokumen: string;
    revisi: string;
    tanggal_dokumen: string;
};

export type SheetStat = {
    label: string;
    tone?: 'primary' | 'good' | 'info' | 'bad';
};

/**
 * The frame of an Akses 2 — K3 input sheet (APAR/APAB, APAT,
 * Hydrant …): header, unit & period filter with Reset / Simpan /
 * Excel / PDF (ExportActions), summary, the official kop with the document number, the sheet table and
 * Catatan. On a phone (or inside the mobile shell) the table is swapped for
 * the page's card editor, with the actions pinned to the bottom.
 */
export function K3Sheet({
    page,
    title,
    docTitle,
    unit,
    filters,
    units,
    years,
    onFilter,
    meta,
    onMeta,
    catatan,
    onCatatan,
    catatanLabel,
    catatanPlaceholder,
    stats,
    tools,
    table,
    mobile,
    addLabel,
    onAdd,
    hasSaved,
    canWrite,
    dirty,
    saving,
    onReset,
    onSave,
    printCss,
}: {
    /** The page slug (k3/pengusahaan/{page}), for its PDF & Excel. */
    page: string;
    title: string;
    /** The sheet title printed in the kop, e.g. "KONDISI ALAT PEMADAM API TRADISIONAL". */
    docTitle: string;
    unit: IdName;
    filters: SheetFilters;
    units: IdName[];
    years: number[];
    onFilter: (key: keyof SheetFilters, value: number) => void;
    meta: SheetMeta;
    onMeta: (key: keyof SheetMeta, value: string) => void;
    catatan: string;
    onCatatan: (value: string) => void;
    catatanLabel: string;
    catatanPlaceholder: string;
    stats: SheetStat[];
    /** Bulk tools (fill date, set all good …); shown to writers only. */
    tools?: ReactNode;
    /** The printable sheet table (desktop & print). */
    table: ReactNode;
    /** The phone editor (MobileRowEditor). */
    mobile: ReactNode;
    addLabel: string;
    onAdd: () => void;
    hasSaved: boolean;
    canWrite: boolean;
    dirty: boolean;
    saving: boolean;
    onReset: () => void;
    onSave: () => void;
    /** Page print rules (table class, paper). */
    printCss: string;
}) {
    const compact = useCompactLayout();
    const monthName =
        OPERASI_MONTHS[filters.month - 1] ?? `Bulan ${filters.month}`;
    const saveLabel = saving ? 'Menyimpan…' : 'Simpan';

    const filterFields = (width: string) => (
        <>
            <OperasiSelect
                className={width}
                label="Unit Layanan (UL)"
                value={String(filters.unit_id)}
                options={units.map((u) => ({
                    value: String(u.id),
                    label: u.name,
                }))}
                onChange={(v) => onFilter('unit_id', Number(v))}
            />
            <OperasiSelect
                className={width}
                label="Bulan"
                value={String(filters.month)}
                options={OPERASI_MONTHS.map((label, idx) => ({
                    value: String(idx + 1),
                    label,
                }))}
                onChange={(v) => onFilter('month', Number(v))}
            />
            <OperasiSelect
                className={width}
                label="Tahun"
                value={String(filters.year)}
                options={years.map((y) => ({
                    value: String(y),
                    label: String(y),
                }))}
                onChange={(v) => onFilter('year', Number(v))}
            />
        </>
    );

    const statChips = (
        <div className="flex flex-wrap items-center gap-2">
            {stats.map((stat) => (
                <span
                    key={stat.label}
                    className={cn(
                        'rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground',
                        stat.tone === 'bad' && 'text-red-700 dark:text-red-400',
                    )}
                >
                    {stat.label}
                </span>
            ))}
        </div>
    );

    const metaFields: [keyof SheetMeta, string][] = [
        ['no_dokumen', 'No. Dokumen'],
        ['revisi', 'Revisi'],
        ['tanggal_dokumen', 'Tanggal'],
    ];

    if (compact) {
        return (
            <>
                <Head title={`${title} — ${unit.name}`} />
                <div
                    className={cn(
                        'flex flex-1 flex-col gap-3 p-3',
                        canWrite && 'pb-28',
                    )}
                >
                    <K3MobileHeader
                        title={title}
                        backHref={k3Pengusahaan.index('input').url}
                        backLabel="Kembali ke Input K3"
                    />

                    <K3MobileFilterCard
                        unitId={filters.unit_id}
                        units={units}
                        unitLabel="Unit Layanan (UL)"
                        onUnitChange={(v) => onFilter('unit_id', v)}
                        month={filters.month}
                        onMonthChange={(v) => onFilter('month', v)}
                        year={filters.year}
                        years={years}
                        onYearChange={(v) => onFilter('year', v)}
                    />

                    {canWrite && tools && (
                        <div className="flex flex-col gap-2 rounded-xl border border-border bg-card p-3">
                            {tools}
                        </div>
                    )}

                    <K3MobileMetaAccordion
                        noDokumen={meta.no_dokumen}
                        revisi={meta.revisi}
                        tanggalDokumen={meta.tanggal_dokumen}
                        onNoDokumenChange={(v) => onMeta('no_dokumen', v)}
                        onRevisiChange={(v) => onMeta('revisi', v)}
                        onTanggalDokumenChange={(v) =>
                            onMeta('tanggal_dokumen', v)
                        }
                        canWrite={canWrite}
                    />

                    {mobile}

                    {canWrite && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={onAdd}
                            className="h-9 w-full justify-center gap-1.5 border-dashed text-xs"
                        >
                            <Plus className="size-4" />
                            {addLabel || 'Tambah'}
                        </Button>
                    )}

                    <div className="flex flex-col gap-1.5">
                        <span className="text-[13px] font-semibold text-foreground">
                            {catatanLabel}
                        </span>
                        <Textarea
                            value={catatan}
                            onChange={(e) => onCatatan(e.target.value)}
                            placeholder={catatanPlaceholder}
                            rows={3}
                            disabled={!canWrite}
                        />
                    </div>
                </div>

                {canWrite && (
                    <StickyActionBar>
                        {dirty ? (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={onReset}
                                disabled={saving}
                                className="gap-1.5"
                            >
                                <RotateCcw className="size-4" />
                                Reset
                            </Button>
                        ) : (
                            <div aria-hidden="true" />
                        )}
                        <Button
                            onClick={onSave}
                            disabled={saving}
                            className="gap-1.5"
                        >
                            <Save className="size-4" />
                            {saving ? 'Menyimpan…' : 'Simpan'}
                        </Button>
                    </StickyActionBar>
                )}
            </>
        );
    }

    return (
        <>
            <Head title={`${title} — ${unit.name}`} />
            <style>{printCss + PRINT_FORM_CONTROLS}</style>

            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <InputPageHeader
                    back={k3Pengusahaan.index('input')}
                    backLabel="Kembali ke Input K3"
                    title={title}
                    unit={unit.name}
                    period={`${monthName} ${filters.year}`}
                    saved={hasSaved}
                    dirty={dirty}
                />

                <Card className="no-print gap-0 p-3">
                    <div className="flex flex-wrap items-end gap-4">
                        <div className="flex flex-wrap items-end gap-3">
                            {filterFields('w-44')}
                        </div>
                        <ExportActions
                            pdfUrl={
                                k3PengusahaanPdf(page, {
                                    query: {
                                        unit_id: filters.unit_id,
                                        month: filters.month,
                                        year: filters.year,
                                    },
                                }).url
                            }
                            name={title}
                            dirty={dirty}
                        >
                            {dirty && (
                                <Button
                                    variant="outline"
                                    onClick={onReset}
                                    disabled={saving}
                                    className="gap-1.5 text-muted-foreground"
                                >
                                    <RotateCcw className="size-4" />
                                    Reset
                                </Button>
                            )}
                            {canWrite && (
                                <Button
                                    onClick={onSave}
                                    disabled={saving}
                                    className="gap-1.5"
                                >
                                    <Save className="size-4" />
                                    {saveLabel}
                                </Button>
                            )}
                        </ExportActions>
                        {canWrite && tools && (
                            <div className="flex w-full flex-wrap items-center gap-2">
                                {tools}
                            </div>
                        )}
                    </div>
                    <div className="mt-3 border-t border-border pt-3">
                        {statChips}
                    </div>
                </Card>

                <div className="print-container overflow-hidden rounded-md border border-border bg-card p-6 shadow-xs">
                    <K3Kop
                        className="sheet-header-box"
                        unitName={unit.name}
                        title={docTitle}
                        subtitle={`PERIODE BULAN ${monthName.toUpperCase()} TAHUN ${filters.year}`}
                        canWrite={canWrite}
                        document={metaFields.map(([key, label]) => [
                            label,
                            meta[key],
                            (value) => onMeta(key, value),
                        ])}
                    />

                    <div className="mt-4 overflow-x-auto">{table}</div>

                    {canWrite && (
                        <div className="no-print mt-3">
                            <Button
                                variant="outline"
                                onClick={onAdd}
                                className="gap-1.5 text-primary"
                            >
                                <Plus className="size-4" />
                                {addLabel}
                            </Button>
                        </div>
                    )}

                    <div className="mt-4">
                        <div className="text-sm font-semibold text-foreground">
                            {catatanLabel}
                        </div>
                        {canWrite ? (
                            <textarea
                                value={catatan}
                                onChange={(e) => onCatatan(e.target.value)}
                                placeholder={catatanPlaceholder}
                                rows={2}
                                className="mt-1 w-full rounded border border-border bg-background p-2 text-sm focus:ring-1 focus:ring-primary focus:outline-none"
                            />
                        ) : (
                            <p className="mt-1 text-sm text-muted-foreground italic">
                                {catatan || 'Tidak ada catatan.'}
                            </p>
                        )}
                    </div>
                </div>
            </div>
        </>
    );
}

/** Sheet print rules: A4 landscape, only the sheet, black borders. */
export function sheetPrintCss(tableClass: string, fontPx = 10): string {
    return `
@media print {
    @page { size: A4 landscape; margin: 8mm; }
    body * { visibility: hidden !important; }
    .print-container, .print-container * { visibility: visible !important; }
    .print-container { position: absolute !important; left: 0 !important; top: 0 !important; width: 100% !important; background: #fff !important; color: #000 !important; padding: 0 !important; margin: 0 !important; font-size: ${fontPx}px !important; border: none !important; }
    .print-container .text-sm, .print-container .text-base, .print-container .text-\\[13px\\] { font-size: ${fontPx + 1}px !important; }
    .no-print { display: none !important; }
    .${tableClass} th, .${tableClass} td { border: 1px solid #000 !important; padding: 4px 5px !important; }
    .sheet-header-box { border: 2px solid #000 !important; }
    input, textarea { border: none !important; background: transparent !important; }
}
`;
}
