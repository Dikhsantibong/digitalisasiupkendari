import type { InertiaLinkProps } from '@inertiajs/react';
import { History, RefreshCw, RotateCcw, Save } from 'lucide-react';
import { useEffect, useEffectEvent } from 'react';
import type { ReactNode } from 'react';
import { ExportActions } from '@/components/export-actions';
import { InputDraftNotice } from '@/components/input-draft-notice';
import { InputPageHeader } from '@/components/input-page-header';
import type {
    FormulirDocumentProps,
    FormulirDocumentState,
    FormulirSigner,
} from '@/components/k3/formulir-document';
import { FormulirKeys } from '@/components/k3/formulir-tools';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PdfPreviewFrame } from '@/components/pdf-preview-frame';
import { K3Kop } from '@/components/pengusahaan/k3-kop';
import { RichTextEditor } from '@/components/rich-text-editor';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { InputDraft } from '@/hooks/use-input-draft';
import { cn } from '@/lib/utils';
import type { IdName } from '@/types';

const VIEWS = [
    ['form', 'Isi Formulir'],
    ['html', 'Editor Teks'],
    ['pdf', 'Pratinjau PDF'],
] as const;

const MARGINS = [
    ['page_margin_top', 'Margin atas (mm)'],
    ['page_margin_bottom', 'Margin bawah (mm)'],
    ['page_margin_left', 'Margin kiri (mm)'],
    ['page_margin_right', 'Margin kanan (mm)'],
] as const;

const LINE_SPACINGS = [
    { value: '1.0', label: '1,0 (Rapat)' },
    { value: '1.15', label: '1,15 (Standar)' },
    { value: '1.5', label: '1,5 (Lebar)' },
];

/** The unit & period dropdowns of the filter card, as on the Akses 2 sheets. */
export function FormulirPeriodFilters({
    filters,
    units,
    years,
    onChange,
}: {
    /** `week` only on a weekly form. */
    filters: { unit_id: number; month: number; year: number; week?: number };
    units: IdName[];
    years: number[];
    onChange: (
        patch: Partial<{
            unit_id: number;
            month: number;
            year: number;
            week: number;
        }>,
    ) => void;
}) {
    return (
        <>
            <OperasiSelect
                className="w-52"
                label="Unit Pembangkit"
                value={String(filters.unit_id)}
                onChange={(value) => onChange({ unit_id: Number(value) })}
                options={units.map((unit) => ({
                    value: String(unit.id),
                    label: unit.name,
                }))}
            />
            {filters.week !== undefined && (
                <OperasiSelect
                    className="w-28"
                    label="Minggu"
                    value={String(filters.week)}
                    onChange={(value) => onChange({ week: Number(value) })}
                    options={[1, 2, 3, 4, 5].map((week) => ({
                        value: String(week),
                        label: `Ke-${week}`,
                    }))}
                />
            )}
            <OperasiSelect
                className="w-40"
                label="Bulan"
                value={String(filters.month)}
                onChange={(value) => onChange({ month: Number(value) })}
                options={OPERASI_MONTHS.map((label, index) => ({
                    value: String(index + 1),
                    label,
                }))}
            />
            <OperasiSelect
                className="w-28"
                label="Tahun"
                value={String(filters.year)}
                onChange={(value) => onChange({ year: Number(value) })}
                options={years.map((year) => ({
                    value: String(year),
                    label: String(year),
                }))}
            />
        </>
    );
}

/** Catatan under the sheet table, as on the Akses 2 sheets. */
export function FormulirNotes({
    label,
    value,
    onChange,
    canWrite,
    placeholder,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    canWrite: boolean;
    placeholder: string;
}) {
    return (
        <div>
            <label
                htmlFor="catatan"
                className="text-sm font-semibold text-foreground"
            >
                {label}
            </label>
            {canWrite ? (
                <textarea
                    id="catatan"
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                    placeholder={placeholder}
                    rows={2}
                    className="mt-1 w-full rounded border border-border bg-background p-2 text-sm focus:ring-1 focus:ring-primary focus:outline-none"
                />
            ) : (
                <p className="mt-1 text-sm text-muted-foreground italic">
                    {value || 'Tidak ada catatan.'}
                </p>
            )}
        </div>
    );
}

/**
 * The desktop page of a Formulir Project K3, laid out like the Akses 2 K3
 * sheets: header with the actions, the filter card, then the printed sheet at
 * full width (kop, table, signatures). There is no metadata panel: the
 * document number is typed in the kop and the signers are fixed.
 * A phone has its own opening (see FormulirDocumentLayout).
 */
export function FormulirSheetPage({
    title,
    unitName,
    periodLabel,
    backHref,
    onBack,
    badges,
    hasSaved,
    canWrite,
    dirty,
    saving,
    doc,
    documentProps,
    showSignPlace,
    periodControls,
    tools,
    draft,
    historyCount,
    onOpenHistory,
    onSave,
    onReset,
    children,
}: {
    title: string;
    unitName: string;
    periodLabel: string;
    backHref: InertiaLinkProps['href'];
    /** Leaves the page after asking about the unsaved changes. */
    onBack: () => void;
    badges?: ReactNode;
    hasSaved: boolean;
    canWrite: boolean;
    dirty: boolean;
    saving: boolean;
    doc: FormulirDocumentState;
    documentProps: FormulirDocumentProps;
    showSignPlace: boolean;
    periodControls: ReactNode;
    tools?: ReactNode;
    draft: InputDraft;
    historyCount: number;
    onOpenHistory: () => void;
    onSave: (onSuccess?: () => void) => void;
    onReset: () => void;
    children: ReactNode;
}) {
    const unsaved = canWrite && dirty;

    // Ctrl+S saves from anywhere on the sheet.
    const onShortcut = useEffectEvent((event: KeyboardEvent) => {
        if (
            (event.ctrlKey || event.metaKey) &&
            !event.shiftKey &&
            !event.altKey &&
            event.key.toLowerCase() === 's' &&
            canWrite
        ) {
            event.preventDefault();

            if (dirty && !saving) {
                onSave();
            }
        }
    });

    useEffect(() => {
        const listener = (event: KeyboardEvent) => onShortcut(event);
        window.addEventListener('keydown', listener);

        return () => window.removeEventListener('keydown', listener);
    }, []);

    // The preview prints what is stored, so unsaved changes are saved first.
    const openPreview = () => {
        const show = () => {
            doc.setViewTab('pdf');
            doc.refreshPreview();
        };

        if (unsaved) {
            onSave(show);
        } else {
            show();
        }
    };

    return (
        <div
            className={cn(
                'flex flex-1 flex-col gap-4 p-4 md:p-6',
                unsaved && 'pb-20 md:pb-20',
            )}
        >
            <InputPageHeader
                back={backHref}
                onBack={unsaved ? onBack : undefined}
                backLabel="Kembali ke Formulir Laporan Project"
                title={title}
                unit={unitName}
                period={periodLabel}
                dirty={unsaved}
                saved={hasSaved}
                hint={
                    canWrite &&
                    'Isi langsung di tabel seperti Excel: Enter pindah ke bawah, Ctrl+V menempel dari Excel, Ctrl+S menyimpan.'
                }
                actions={
                    <ExportActions
                        inline
                        pdfUrl={doc.pdfUrl}
                        name={title}
                        dirty={unsaved}
                    >
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={onOpenHistory}
                            className="gap-1.5"
                        >
                            <History className="size-4" />
                            Riwayat ({historyCount})
                        </Button>
                        {canWrite && (
                            <Button
                                size="sm"
                                onClick={() => onSave()}
                                disabled={saving || !dirty}
                                className="gap-1.5"
                            >
                                <Save className="size-4" />
                                {saving ? 'Menyimpan…' : 'Simpan'}
                            </Button>
                        )}
                    </ExportActions>
                }
            >
                {badges}
            </InputPageHeader>

            <div className="no-print flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                {periodControls}
                <div
                    role="tablist"
                    aria-label="Tampilan formulir"
                    className="ml-auto flex gap-1 rounded-md bg-muted p-1"
                >
                    {VIEWS.map(([view, label]) => (
                        <button
                            key={view}
                            type="button"
                            role="tab"
                            aria-selected={doc.viewTab === view}
                            onClick={() =>
                                view === 'pdf'
                                    ? openPreview()
                                    : doc.changeTab(view)
                            }
                            className={cn(
                                'rounded px-3 py-1 text-[13px] font-medium transition',
                                doc.viewTab === view
                                    ? 'bg-background text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {label}
                        </button>
                    ))}
                </div>
                {canWrite && doc.viewTab === 'form' && (
                    <div className="hidden basis-full flex-wrap items-center gap-2 border-t border-border pt-3 has-[button]:flex">
                        {tools}
                    </div>
                )}
            </div>

            <div className="rounded-md border border-border bg-card p-4 shadow-xs">
                {doc.viewTab === 'form' && (
                    <>
                        <K3Kop
                            unitName={unitName}
                            lines={[
                                'JASA PENDUKUNG TEKNIK 11 & 6 SITE - KIT',
                                unitName,
                                'LAPORAN PROJECT',
                            ]}
                            emblem={{
                                src: '/logo/mkp.jpg',
                                alt: 'Mitra Karya Prima',
                            }}
                            title={title}
                            subtitle={`Periode ${periodLabel}`}
                            canWrite={canWrite}
                            document={[
                                [
                                    'No. Dokumen',
                                    doc.settings.document_number,
                                    (value) =>
                                        doc.update({ document_number: value }),
                                ],
                                [
                                    'Revisi',
                                    doc.settings.revision,
                                    (value) => doc.update({ revision: value }),
                                ],
                                [
                                    'Tgl. Efektif',
                                    doc.settings.effective_date,
                                    (value) =>
                                        doc.update({ effective_date: value }),
                                ],
                            ]}
                        />
                        <div className="mt-4 flex flex-col gap-4">
                            <FormulirKeys>{children}</FormulirKeys>
                        </div>
                        <SheetSignatures
                            signers={documentProps.signers}
                            signPlaceDate={
                                showSignPlace
                                    ? doc.settings.sign_place_date
                                    : ''
                            }
                        />
                    </>
                )}

                {doc.viewTab === 'html' && (
                    <div data-sheet-clipboard="off">
                        <div className="mb-3 flex flex-wrap items-center justify-between gap-3 text-[13px] text-muted-foreground">
                            <p className="min-w-0 flex-1">
                                Bila disimpan dari sini, PDF mengikuti teks ini
                                dan bukan Isi Formulir. Untuk kembali, buka Isi
                                Formulir lalu simpan.
                            </p>
                            {canWrite && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={doc.resetHtmlToForm}
                                    className="gap-1.5"
                                >
                                    <RotateCcw className="size-4" />
                                    Muat Ulang dari Data Tersimpan
                                </Button>
                            )}
                        </div>
                        <RichTextEditor
                            value={doc.htmlContent}
                            onChange={doc.updateHtml}
                            disabled={!canWrite}
                            extraContentStyle={documentProps.document_styles}
                            autoGrow
                        />
                    </div>
                )}

                {doc.viewTab === 'pdf' && (
                    <>
                        <div className="mb-3 flex flex-wrap items-end gap-3">
                            {MARGINS.map(([key, label]) => (
                                <label
                                    key={key}
                                    className="flex flex-col gap-1 text-[13px]"
                                >
                                    <span className="text-muted-foreground">
                                        {label}
                                    </span>
                                    <Input
                                        type="number"
                                        min={0}
                                        max={50}
                                        value={doc.settings[key]}
                                        onChange={(e) =>
                                            doc.setMargin(
                                                key,
                                                Number(e.target.value),
                                            )
                                        }
                                        disabled={!canWrite}
                                        className="h-9 w-32"
                                    />
                                </label>
                            ))}
                            {canWrite && (
                                <OperasiSelect
                                    className="w-36"
                                    label="Spasi baris"
                                    value={doc.settings.line_spacing}
                                    onChange={(value) =>
                                        doc.update({ line_spacing: value })
                                    }
                                    options={LINE_SPACINGS}
                                />
                            )}
                            <Button
                                variant="outline"
                                onClick={doc.refreshPreview}
                                className="ml-auto gap-1.5"
                            >
                                <RefreshCw className="size-4" />
                                Segarkan
                            </Button>
                        </div>
                        <PdfPreviewFrame
                            key={doc.previewKey}
                            title={`Pratinjau PDF ${title}`}
                            src={doc.previewUrl}
                            className="h-[750px] w-full border border-border bg-white"
                        />
                    </>
                )}
            </div>

            {/* The form is long: Simpan stays in reach while there is something to save. Fixed, since <main> clips a sticky bar. */}
            <div className="no-print pointer-events-none fixed inset-x-0 bottom-3 z-20 flex justify-center">
                <InputDraftNotice
                    draft={{ ...draft, discard: onReset }}
                    className="pointer-events-auto max-w-xl shadow-md dark:bg-amber-950"
                >
                    <Button
                        type="button"
                        size="sm"
                        onClick={() => onSave()}
                        disabled={saving}
                        className="h-7 gap-1.5 text-xs"
                    >
                        <Save className="size-3.5" />
                        {saving ? 'Menyimpan…' : 'Simpan'}
                    </Button>
                </InputDraftNotice>
            </div>
        </div>
    );
}

/**
 * The signature columns under the sheet, in the places they print: two signers
 * stand left and right, three fill the row. Text only (user, 2026-12-28): the
 * names are the holders of the jabatan in Data Pegawai.
 */
function SheetSignatures({
    signers,
    signPlaceDate,
}: {
    signers: FormulirSigner[];
    signPlaceDate: string;
}) {
    const slots =
        signers.length < 3 ? [signers[0], undefined, signers[1]] : signers;

    return (
        <div className="mt-6 grid grid-cols-3 gap-8 text-center text-xs text-foreground">
            {slots.map((signer, index) =>
                signer ? (
                    <div key={signer.key}>
                        {signPlaceDate !== '' && (
                            <div className="h-5">
                                {index === slots.length - 1 && signPlaceDate}
                            </div>
                        )}
                        <div className="text-muted-foreground">
                            {signer.label}
                        </div>
                        <div className="font-bold">{signer.title}</div>
                        <div className="flex h-14 items-center justify-center text-[11px] text-muted-foreground">
                            {signer.has_signature &&
                                'Tanda tangan digital tercetak di PDF'}
                        </div>
                        <div className="inline-block min-w-[180px] border-b border-dashed border-black pb-1 font-bold dark:border-border">
                            {signer.name || '\u00A0'}
                        </div>
                        {!signer.name && (
                            <div className="mt-1 text-[11px] text-muted-foreground">
                                Belum terdaftar di Data Pegawai
                            </div>
                        )}
                    </div>
                ) : (
                    <div key="kosong" />
                ),
            )}
        </div>
    );
}
