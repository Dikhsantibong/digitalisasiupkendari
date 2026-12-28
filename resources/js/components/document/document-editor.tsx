import { router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Download,
    ExternalLink,
    FileSpreadsheet,
    FileText,
    Loader2,
    PenLine,
    Printer,
    RotateCcw,
    Save,
} from 'lucide-react';
import { lazy, Suspense, useEffect, useRef, useState } from 'react';
import { DocumentReadView } from '@/components/document/document-read-view';
import { ReportWorkflowPanel } from '@/components/document/report-workflow-panel';
import type { ReportWorkflowState } from '@/components/document/report-workflow-panel';
import { ReportAttachmentsButton } from '@/components/laporan/report-attachments-button';
import { StickyActionBar } from '@/components/mobile/sticky-action-bar';
import { PageHeader } from '@/components/page-header';
import { PdfPreviewFrame } from '@/components/pdf-preview-frame';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { useIsMobile } from '@/hooks/use-mobile';
import { useInMobileShell } from '@/hooks/use-mobile-module';
import { confirmAction } from '@/lib/confirm-dialog';
import { reportBook } from '@/lib/report-book';
import type { DocumentGrid, GridCell } from '@/lib/spreadsheet';
import { cn } from '@/lib/utils';
import type { Auth } from '@/types';

// The editors are big (TinyMCE, x-data-spreadsheet): only downloaded when a mode needs them.
const RichTextEditor = lazy(() =>
    import('@/components/rich-text-editor').then((module) => ({
        default: module.RichTextEditor,
    })),
);
const SpreadsheetEditor = lazy(() =>
    import('@/components/spreadsheet-editor').then((module) => ({
        default: module.SpreadsheetEditor,
    })),
);

export type DocumentEditorMode = 'html' | 'grid';

/** The editor's active view: the two edit modes plus the true-to-print PDF preview. */
type ViewMode = DocumentEditorMode | 'pdf';

export type DocumentEditorProps = {
    title: string;
    description: string;
    backUrl: string;
    backLabel: string;
    numberLabel: string;
    /** The document props are deferred by the server: undefined until they have loaded. */
    documentNumber?: string;
    content?: string;
    contentStyles?: string;
    letterhead?: string;
    grid?: DocumentGrid;
    format: DocumentEditorMode;
    hasSaved: boolean;
    pdfUrl: string;
    canEdit: boolean;
    baseName: string;
    /** Organisation header lines prepended to the .xlsx (a sheet can't hold the logo). */
    xlsxHeaderLines: { text: string; bold?: boolean }[];
    saveUrl: string;
    saveExtra: Record<string, string | number>;
    /** Optional: POST endpoint that rebuilds the document from the latest data/template. */
    regenerateUrl?: string;
    /** Optional: the verification & pengesahan workflow of a Laporan Pembangkit (target = saveExtra). */
    workflow?: ReportWorkflowState;
    /**
     * Whether the Excel (spreadsheet) edit mode is offered. Laporan Project
     * pages turn it off (user, 2026-12-22): the Koordinator edits as text.
     */
    allowGrid?: boolean;
};

/** Scoped styling for the letterhead banner shown above the spreadsheet editor. */
const LETTERHEAD_STYLES = `
.doc-letterhead { background: #fff; color: #000; }
.doc-letterhead img { height: 52px; }
.doc-letterhead .har-org, .doc-letterhead .ba-org { text-align: center; font-weight: bold; line-height: 1.35; font-size: 12px; }
.doc-letterhead .har-org small, .doc-letterhead .ba-org small { font-weight: normal; }
.doc-letterhead .har-meta, .doc-letterhead .ba-meta { border: 1px solid #000; border-collapse: collapse; width: 100%; font-size: 11px; }
.doc-letterhead .har-meta td, .doc-letterhead .ba-meta td { border: 1px solid #000; padding: 3px 6px; }
.doc-letterhead .har-title { text-align: center; font-weight: bold; font-size: 12px; margin-top: 8px; }
.doc-letterhead .har-hr, .doc-letterhead .ba-hr { border: none; border-top: 1px solid #000; margin-top: 8px; }
`;

/** A document that has not arrived yet (Teks and Excel are closed until it has). */
const EMPTY_GRID: DocumentGrid = { cols: 1, rows: [] };

function EditorLoading() {
    return (
        <div className="flex min-h-[320px] items-center justify-center gap-2 text-[13px] text-muted-foreground">
            <Loader2 className="size-4 animate-spin" />
            Memuat editor...
        </div>
    );
}

/**
 * Says that the document body is still on its way (Teks and Excel open after
 * it), or that it did not arrive, instead of waiting forever.
 */
function DocumentBodyLoading() {
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        const fail = () => setFailed(true);
        const stopHttp = router.on('httpException', fail);
        const stopNetwork = router.on('networkError', fail);

        return () => {
            stopHttp();
            stopNetwork();
        };
    }, []);

    if (failed) {
        return (
            <span role="alert" className="flex items-center gap-2">
                <span className="text-destructive">
                    Mode Teks &amp; Excel gagal dimuat.
                </span>
                <Button
                    size="sm"
                    variant="secondary"
                    onClick={() => window.location.reload()}
                >
                    <RotateCcw className="size-4" />
                    Muat Ulang
                </Button>
            </span>
        );
    }

    return (
        <span
            role="status"
            className="flex items-center gap-2 text-muted-foreground"
        >
            <Loader2 className="size-4 animate-spin" />
            Menyiapkan mode Teks &amp; Excel…
        </span>
    );
}

/**
 * The shared dual-mode document editor: edit as rich text (Word-like, exported
 * to PDF) or as a spreadsheet (Excel-like, exported to .xlsx and PDF). Owns the
 * mode toggle, save state, and export actions; each module supplies its content,
 * letterhead, routes, and labels.
 *
 * The page opens at once on the PDF preview. The document body (deferred on the
 * server, built from every input of the month) arrives meanwhile; only Teks,
 * Excel and Unduh Excel wait for it.
 */
export function DocumentEditor({
    title,
    description,
    backUrl,
    backLabel,
    numberLabel,
    documentNumber,
    content,
    contentStyles = '',
    letterhead = '',
    grid: loadedGrid,
    format,
    hasSaved,
    pdfUrl,
    baseName,
    xlsxHeaderLines,
    saveUrl,
    saveExtra,
    regenerateUrl,
    workflow,
    canEdit: canEditProp,
    allowGrid = true,
}: DocumentEditorProps) {
    const loaded = content !== undefined && loadedGrid !== undefined;
    const grid = loadedGrid ?? EMPTY_GRID;
    const inMobileShell = useInMobileShell();
    const isMobile = useIsMobile();
    // A view-only account (kantor induk UP Kendari) never gets editing controls; the server refuses changes anyway.
    const readOnly =
        (usePage().props.auth as Auth | undefined)?.readOnly ?? false;
    // Laporan Project approvers (PL, TL, Manager UL) only review the PDF (user, 2026-12-22).
    const reviewOnly = workflow?.review_only === true;
    const canEdit = canEditProp && !readOnly && !reviewOnly;
    // Opens on the PDF preview (user, 2026-12-08): the heavy read view / editors
    // render only once Teks or Excel is chosen.
    const [mode, setModeState] = useState<ViewMode>('pdf');
    // null = as the server sent it.
    const [editedHtml, setHtml] = useState<string | null>(null);
    const html = editedHtml ?? content ?? '';
    // Text mode opens as a light read view; TinyMCE is only loaded to edit.
    const [editingText, setEditingText] = useState(false);
    const readEditorHtml = useRef<(() => string) | null>(null);
    // Excel mode: built lazily on first switch to Excel tab so opening long reports
    // in Text mode never blocks on parsing the whole HTML into spreadsheet sheets.
    const [openedGrid, setGridState] = useState<DocumentGrid | null>(null);
    const [savedAsGrid] = useState(hasSaved && format === 'grid');
    const gridState = openedGrid ?? (savedAsGrid && loaded ? grid : null);
    const gridEditedRef = useRef(false);
    const [saving, setSaving] = useState(false);
    const [regenerating, setRegenerating] = useState(false);
    const [savedFormat, setSavedFormat] = useState<DocumentEditorMode | null>(
        hasSaved ? format : null,
    );
    // Bumped whenever the preview should refetch (on open, and after each save).
    const [previewKey, setPreviewKey] = useState(0);

    const editMode: DocumentEditorMode = mode === 'grid' ? 'grid' : 'html';

    /** The text as edited: read from TinyMCE (uncontrolled, see RichTextEditor `contentRef`). */
    const currentHtml = (): string => readEditorHtml.current?.() ?? html;

    const ensureGrid = (): DocumentGrid => {
        if (gridState !== null) {
            return gridState;
        }

        const built =
            typeof DOMParser === 'undefined' ? grid : reportBook(currentHtml());
        setGridState(built);

        return built;
    };

    /** Leaving the text editor keeps what was typed. */
    const finishEditingText = () => {
        setHtml(currentHtml());
        readEditorHtml.current = null;
        setEditingText(false);
    };

    const setMode = (next: ViewMode) => {
        if (mode === 'html' && editingText && next !== 'html') {
            finishEditingText();
        }

        if (next === 'grid') {
            ensureGrid();
        }

        setModeState(next);
    };

    const openPreview = () => {
        setPreviewKey((k) => k + 1);
        setMode('pdf');
    };

    const save = () => {
        setSaving(true);
        const savedHtml = editMode === 'html' ? currentHtml() : undefined;
        const savedGrid = editMode === 'grid' ? ensureGrid() : undefined;
        router.post(
            saveUrl,
            {
                ...saveExtra,
                format: editMode,
                content_html: savedHtml,
                content_grid: savedGrid,
            },
            {
                preserveScroll: true,
                // Keep the open editor; the (deferred) document is not rebuilt after a save.
                preserveState: true,
                only: ['workflow', 'has_saved', 'format', 'can_write'],
                onSuccess: () => {
                    if (savedHtml !== undefined) {
                        setHtml(savedHtml);
                    }

                    setSavedFormat(editMode);
                    setPreviewKey((k) => k + 1);
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    const regenerate = async () => {
        if (!regenerateUrl) {
            return;
        }

        if (
            !(await confirmAction({
                title: 'Muat ulang dokumen dari data & template terbaru?',
                description: 'Perubahan manual yang tersimpan akan ditimpa.',
                confirmLabel: 'Muat ulang',
                destructive: true,
            }))
        ) {
            return;
        }

        setRegenerating(true);
        router.post(regenerateUrl, saveExtra, {
            preserveScroll: true,
            onFinish: () => setRegenerating(false),
        });
    };

    const downloadPdf = () => {
        const separator = pdfUrl.includes('?') ? '&' : '?';
        window.open(`${pdfUrl}${separator}download=1`, '_blank');
    };

    // Phone browsers (Android Chrome) cannot show a PDF inside the page: open it in the browser's own viewer.
    const openPdf = () => {
        const separator = pdfUrl.includes('?') ? '&' : '?';
        window.open(`${pdfUrl}${separator}v=${previewKey}`, '_blank');
    };

    // Ekspor Excel: one workbook, Sampul + one sheet per lembar of the report. The text (PDF) document is laid
    // out on the sheets exactly as it prints (report-layout-workbook); an edited / saved Excel version is
    // written as it is in the sheet editor (report-workbook).
    const [exporting, setExporting] = useState(false);
    const downloadWorkbookXlsx = async () => {
        setExporting(true);

        try {
            const useSheets =
                mode === 'grid' &&
                (savedFormat === 'grid' || gridEditedRef.current);

            if (useSheets) {
                const activeGrid = ensureGrid();
                const { downloadReportWorkbook } =
                    await import('@/lib/report-workbook');
                await downloadReportWorkbook(
                    activeGrid.sheets
                        ? activeGrid
                        : withExportHeader(activeGrid),
                    `${baseName}.xlsx`,
                );
            } else {
                const { downloadReportLayoutWorkbook } =
                    await import('@/lib/report-layout-workbook');
                await downloadReportLayoutWorkbook(
                    mode === 'html' ? currentHtml() : html,
                    contentStyles,
                    `${baseName}.xlsx`,
                );
            }
        } finally {
            setExporting(false);
        }
    };

    /** A single (older) saved grid gets the organisation lines on top, as before. */
    const withExportHeader = (sourceGrid: DocumentGrid): DocumentGrid => {
        const cols = sourceGrid.cols;
        const header: GridCell[][] = [
            ...xlsxHeaderLines.map((line): GridCell[] => [
                { t: line.text, b: line.bold, a: 'c', noborder: true },
            ]),
            [{ t: `${numberLabel}: ${documentNumber}`, noborder: true }],
        ];
        const offset = header.length;
        const shifted = (sourceGrid.merges ?? []).map(
            ([r1, c1, r2, c2]): [number, number, number, number] => [
                r1 + offset,
                c1,
                r2 + offset,
                c2,
            ],
        );
        const headerMerges = header.map(
            (_, i): [number, number, number, number] => [i, 0, i, cols - 1],
        );

        return {
            ...sourceGrid,
            rows: [...header, ...sourceGrid.rows],
            merges: [...headerMerges, ...shifted],
        };
    };

    const pdfMismatch = savedFormat !== null && savedFormat !== mode;
    const showSave = canEdit && mode !== 'pdf';
    // Phones: Simpan stays at hand in a bar pinned to the bottom of the screen.
    const saveButton = showSave && (
        <Button onClick={save} disabled={saving}>
            <Save className="size-4" />
            {saving ? 'Menyimpan…' : 'Simpan'}
        </Button>
    );

    return (
        <div
            className={cn(
                'flex flex-1 flex-col gap-4 p-4 md:p-6',
                isMobile && showSave && 'pb-28',
            )}
        >
            <PageHeader
                title={title}
                description={description}
                actions={
                    <div className="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
                        {/* In the phone shell the top bar's back arrow does this. */}
                        {!inMobileShell && (
                            <Button
                                variant="secondary"
                                onClick={() => router.get(backUrl)}
                            >
                                <ArrowLeft className="size-4" />
                                {backLabel}
                            </Button>
                        )}
                        <Button
                            variant="secondary"
                            onClick={downloadWorkbookXlsx}
                            disabled={exporting || !loaded}
                        >
                            <FileSpreadsheet className="size-4" />
                            {exporting ? 'Menyiapkan…' : 'Unduh Excel'}
                        </Button>
                        <Button variant="secondary" onClick={downloadPdf}>
                            <Download className="size-4" />
                            Unduh PDF
                        </Button>
                        {workflow &&
                            Number(saveExtra.month) > 0 &&
                            Number(saveExtra.year) > 0 &&
                            (saveExtra.unit_id != null ||
                                saveExtra.service_unit_id != null) && (
                                <ReportAttachmentsButton
                                    module={workflow.module}
                                    target={{
                                        unit_id:
                                            saveExtra.unit_id != null
                                                ? Number(saveExtra.unit_id)
                                                : null,
                                        service_unit_id:
                                            saveExtra.service_unit_id != null
                                                ? Number(
                                                      saveExtra.service_unit_id,
                                                  )
                                                : null,
                                        month: Number(saveExtra.month),
                                        year: Number(saveExtra.year),
                                    }}
                                    reportTitle={title}
                                    variant="secondary"
                                    onChanged={() =>
                                        setPreviewKey((k) => k + 1)
                                    }
                                />
                            )}
                        {canEdit && regenerateUrl && (
                            <Button
                                variant="secondary"
                                onClick={regenerate}
                                disabled={regenerating}
                            >
                                <RotateCcw className="size-4" />
                                {regenerating
                                    ? 'Memuat…'
                                    : 'Muat Ulang dari Data'}
                            </Button>
                        )}
                        {!isMobile && saveButton}
                    </div>
                }
            />

            {isMobile && saveButton && (
                <StickyActionBar>{saveButton}</StickyActionBar>
            )}

            {workflow && (
                <ReportWorkflowPanel workflow={workflow} target={saveExtra} />
            )}

            <div className="flex flex-wrap items-center gap-3 rounded-md border border-border bg-card p-3 text-[13px]">
                {!reviewOnly && (
                    <div
                        className={cn(
                            'grid w-full overflow-hidden rounded-md border border-border sm:flex sm:w-auto',
                            allowGrid ? 'grid-cols-3' : 'grid-cols-2',
                        )}
                    >
                        <button
                            type="button"
                            onClick={() => setMode('html')}
                            disabled={!loaded}
                            className={`flex items-center justify-center gap-1 px-1.5 py-1.5 text-[12px] whitespace-nowrap disabled:opacity-50 sm:px-3 sm:text-[13px] ${mode === 'html' ? 'bg-primary text-primary-foreground' : 'bg-secondary'}`}
                        >
                            <FileText className="size-4" /> Teks (PDF)
                        </button>
                        {allowGrid && (
                            <button
                                type="button"
                                onClick={() => setMode('grid')}
                                disabled={!loaded}
                                className={`flex items-center justify-center gap-1 px-1.5 py-1.5 text-[12px] whitespace-nowrap disabled:opacity-50 sm:px-3 sm:text-[13px] ${mode === 'grid' ? 'bg-primary text-primary-foreground' : 'bg-secondary'}`}
                            >
                                <FileSpreadsheet className="size-4" /> Excel
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={openPreview}
                            className={`flex items-center justify-center gap-1 px-1.5 py-1.5 text-[12px] whitespace-nowrap sm:px-3 sm:text-[13px] ${mode === 'pdf' ? 'bg-primary text-primary-foreground' : 'bg-secondary'}`}
                        >
                            <Printer className="size-4" /> Pratinjau PDF
                        </button>
                    </div>
                )}
                {loaded ? (
                    <>
                        <span className="text-muted-foreground">
                            {numberLabel}:
                        </span>
                        <span className="font-medium">{documentNumber}</span>
                    </>
                ) : (
                    <DocumentBodyLoading />
                )}
                {savedFormat !== null ? (
                    <StatusBadge tone="success">
                        Tersimpan ({savedFormat === 'grid' ? 'Excel' : 'Teks'})
                    </StatusBadge>
                ) : (
                    <StatusBadge tone="neutral">Belum disimpan</StatusBadge>
                )}
                {pdfMismatch && mode !== 'pdf' && (
                    <span className="text-amber-600">
                        PDF mengikuti versi tersimpan (
                        {savedFormat === 'grid' ? 'Excel' : 'Teks'}). Simpan
                        mode ini agar PDF ikut berubah.
                    </span>
                )}
                {mode === 'pdf' && (
                    <span className="text-muted-foreground">
                        Pratinjau ini identik dengan hasil cetak/unduh PDF.
                        Menampilkan versi terakhir yang disimpan
                        {savedFormat === null
                            ? ' (belum ada — menampilkan hasil bawaan)'
                            : ''}
                        {reviewOnly
                            ? '. Tinjau dokumen, lalu gunakan tombol persetujuan di panel Jenjang Approval.'
                            : canEditProp
                              ? '; simpan dulu agar perubahan ikut tampil.'
                              : '.'}
                    </span>
                )}
            </div>

            {mode === 'grid' && (
                <div className="overflow-x-auto rounded-md border border-border bg-white p-4">
                    <style>{LETTERHEAD_STYLES}</style>
                    <div
                        className="doc-letterhead mx-auto max-w-[1000px]"
                        dangerouslySetInnerHTML={{ __html: letterhead }}
                    />
                    <p className="mx-auto max-w-[1000px] pt-1 text-[12px] text-muted-foreground">
                        Kop surat (logo + header) di atas ikut tercetak di PDF &
                        Excel. Isi tabel diedit di bawah.
                    </p>
                </div>
            )}

            {mode === 'pdf' && isMobile ? (
                <div className="flex flex-col items-center gap-3 rounded-md border border-border bg-card px-4 py-8 text-center">
                    <span className="flex size-12 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                        <FileText className="size-6" />
                    </span>
                    <div>
                        <p className="text-sm font-semibold text-foreground">
                            Pratinjau PDF di HP
                        </p>
                        <p className="mt-1 text-[13px] text-muted-foreground">
                            Browser HP tidak dapat menampilkan PDF di dalam
                            halaman. Buka PDF di penampil browser, atau unduh
                            dokumennya.
                        </p>
                    </div>
                    <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
                        <Button onClick={openPdf}>
                            <ExternalLink className="size-4" />
                            Buka Pratinjau PDF
                        </Button>
                        <Button variant="secondary" onClick={downloadPdf}>
                            <Download className="size-4" />
                            Unduh PDF
                        </Button>
                    </div>
                </div>
            ) : mode === 'pdf' ? (
                <PdfPreviewFrame
                    key={previewKey}
                    title="Pratinjau PDF"
                    src={`${pdfUrl}${pdfUrl.includes('?') ? '&' : '?'}v=${previewKey}`}
                    className="h-[80vh] w-full rounded-md border border-border bg-white"
                />
            ) : (
                <div className="rounded-md border border-border bg-card p-1 md:p-2">
                    {mode === 'html' && canEdit && editingText ? (
                        <>
                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border px-2 pt-1 pb-2 text-[12px] text-muted-foreground">
                                <span>
                                    Mode edit teks aktif.
                                    {html.length >= 80_000
                                        ? ' Dokumen besar menggunakan area gulir internal agar pengeditan tetap ringan.'
                                        : ''}
                                </span>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={finishEditingText}
                                >
                                    <FileText className="size-4" />
                                    Selesai Edit (Mode Baca)
                                </Button>
                            </div>
                            <Suspense fallback={<EditorLoading />}>
                                <RichTextEditor
                                    value={html}
                                    extraContentStyle={contentStyles}
                                    onChange={setHtml}
                                    contentRef={readEditorHtml}
                                    autoGrow={html.length < 80_000}
                                    fitPage
                                />
                            </Suspense>
                        </>
                    ) : mode === 'html' ? (
                        <>
                            {canEdit && (
                                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border px-2 pt-1 pb-2 text-[12px] text-muted-foreground">
                                    <span>
                                        Tampilan baca ringan per bagian. Klik
                                        Edit Teks untuk mengubah isi dokumen.
                                    </span>
                                    <Button
                                        size="sm"
                                        onClick={() => setEditingText(true)}
                                    >
                                        <PenLine className="size-4" />
                                        Edit Teks
                                    </Button>
                                </div>
                            )}
                            {/* DRAFT watermark on every sheet until the Manager UL ratifies (FINAL) — user, 2026-12-11. */}
                            <div
                                data-report-draft={
                                    workflow && workflow.status !== 'final'
                                        ? ''
                                        : undefined
                                }
                            >
                                <DocumentReadView
                                    html={html}
                                    contentStyles={contentStyles}
                                />
                            </div>
                        </>
                    ) : (
                        <Suspense fallback={<EditorLoading />}>
                            <SpreadsheetEditor
                                grid={gridState ?? grid}
                                onChange={(nextGrid) => {
                                    gridEditedRef.current = true;
                                    setGridState(nextGrid);
                                }}
                            />
                        </Suspense>
                    )}
                </div>
            )}
        </div>
    );
}
