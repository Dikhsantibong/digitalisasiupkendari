import type { InertiaLinkProps } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { InputDraftNotice } from '@/components/input-draft-notice';
import { FormulirSheetPage } from '@/components/k3/formulir-sheet';
import { FormulirKeys } from '@/components/k3/formulir-tools';
import {
    MobileEntryCard,
    MobileEntryList,
    MobileFrame,
} from '@/components/mobile/entry-flow';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { InputDraft } from '@/hooks/use-input-draft';
import {
    useCompactLayout,
    useSimplifiedMobileInput,
} from '@/hooks/use-mobile-module';

export type DocumentFormat = 'form' | 'html';

export type DocumentSettings = {
    format: DocumentFormat;
    document_number: string;
    revision: string;
    effective_date: string;
    sign_place_date: string;
    page_margin_top: number;
    page_margin_bottom: number;
    page_margin_left: number;
    page_margin_right: number;
    line_spacing: string;
};

/** Pemegang jabatan di Data Pegawai; tidak dipilih atau diketik pada formulir. */
export type FormulirSigner = {
    key: string;
    label: string;
    title: string;
    name: string;
    has_signature: boolean;
};

/** Props bersama yang dikirim K3FormulirDocumentBuilder::pageProps(). */
export type FormulirDocumentProps = {
    document: DocumentSettings;
    rendered_html: string;
    generated_html: string;
    document_styles: string;
    signers: FormulirSigner[];
    pdf_url: string;
};

/** What a draft on the device keeps of the document (see useInputDraft). */
export type FormulirDocumentDraft = {
    settings: DocumentSettings;
    format: DocumentFormat;
    /** Only when the text itself is the document. */
    html: string | null;
};

/** The same from the saved props. */
export const savedDocumentDraft = (
    props: FormulirDocumentProps,
): FormulirDocumentDraft => ({
    settings: props.document,
    format: props.document.format,
    html: props.document.format === 'html' ? props.rendered_html : null,
});

export type ViewTab = 'form' | 'html' | 'pdf';

const PAGE_PARAMS = [
    'page_margin_top',
    'page_margin_bottom',
    'page_margin_left',
    'page_margin_right',
    'line_spacing',
] as const;

export type PageMargin =
    | 'page_margin_top'
    | 'page_margin_bottom'
    | 'page_margin_left'
    | 'page_margin_right';

/**
 * State dokumen resmi (kop, layout, editor teks, pratinjau PDF)
 * yang dipakai bersama oleh semua halaman Formulir K3.
 */
export function useFormulirDocument(
    props: FormulirDocumentProps,
    markDirty: () => void,
) {
    const [settings, setSettings] = useState<DocumentSettings>(props.document);
    const [htmlContent, setHtmlContent] = useState<string>(props.rendered_html);
    const [format, setFormat] = useState<DocumentFormat>(props.document.format);
    const [viewTab, setViewTab] = useState<ViewTab>(
        props.document.format === 'html' ? 'html' : 'form',
    );
    const [previewKey, setPreviewKey] = useState<number>(0);
    const compact = useCompactLayout();

    const update = (patch: Partial<DocumentSettings>) => {
        setSettings((prev) => ({ ...prev, ...patch }));
        markDirty();
    };

    const changeTab = (tab: ViewTab) => {
        setViewTab(tab);

        if (tab !== 'pdf' && tab !== format) {
            setFormat(tab);
            markDirty();
        }
    };

    const updateHtml = (html: string) => {
        setHtmlContent(html);
        markDirty();
    };

    const restore = (draft: FormulirDocumentDraft) => {
        setSettings(draft.settings);
        setHtmlContent(draft.html ?? props.rendered_html);
        setFormat(draft.format);
        setViewTab(draft.format);
    };

    const pdfUrlWith = (extra: Record<string, string>) => {
        const params = new URLSearchParams(extra);
        PAGE_PARAMS.forEach((key) => params.set(key, String(settings[key])));
        const separator = props.pdf_url.includes('?') ? '&' : '?';

        return `${props.pdf_url}${separator}${params.toString()}`;
    };

    const previewUrl = useMemo(
        () => pdfUrlWith({ v: String(previewKey) }),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [
            props.pdf_url,
            previewKey,
            settings.page_margin_top,
            settings.page_margin_bottom,
            settings.page_margin_left,
            settings.page_margin_right,
            settings.line_spacing,
        ],
    );

    return {
        settings,
        update,
        htmlContent,
        updateHtml,
        resetHtmlToForm: () => updateHtml(props.generated_html),
        format,
        viewTab,
        changeTab,
        setViewTab,
        previewKey,
        refreshPreview: () => setPreviewKey((key) => key + 1),
        previewUrl,
        /** The PDF with the margins set on the page. */
        pdfUrl: pdfUrlWith({}),
        setMargin: (key: PageMargin, value: number) =>
            update({ [key]: Math.max(0, Math.min(50, value)) }),
        downloadPdf: () => window.open(pdfUrlWith({ download: '1' }), '_blank'),
        draft: {
            settings,
            format,
            html: format === 'html' ? htmlContent : null,
        } satisfies FormulirDocumentDraft,
        restore,
        /** Kolom dokumen untuk payload simpan (dibaca K3FormulirDocumentBuilder::documentRules). */
        payload: () => ({
            ...settings,
            format: compact ? ('form' as const) : format,
            content_html: !compact && format === 'html' ? htmlContent : null,
        }),
    };
}

export type FormulirDocumentState = ReturnType<typeof useFormulirDocument>;

export type HistoryEntry = {
    key: string;
    label: string;
    description: string;
    onOpen: () => void;
};

export function HistoryDialog({
    open,
    onOpenChange,
    title,
    entries,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    entries: HistoryEntry[];
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>
                        Daftar periode formulir yang pernah disimpan untuk unit
                        ini.
                    </DialogDescription>
                </DialogHeader>
                <div className="max-h-[380px] divide-y divide-border overflow-y-auto">
                    {entries.length === 0 ? (
                        <div className="py-8 text-center text-xs text-muted-foreground">
                            Belum ada riwayat formulir untuk unit ini.
                        </div>
                    ) : (
                        entries.map((entry) => (
                            <div
                                key={entry.key}
                                className="flex items-center justify-between rounded px-2 py-2.5 text-xs hover:bg-muted/30"
                            >
                                <div>
                                    <div className="font-semibold text-foreground">
                                        {entry.label}
                                    </div>
                                    <div className="text-[11px] text-muted-foreground">
                                        {entry.description}
                                    </div>
                                </div>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => {
                                        onOpenChange(false);
                                        entry.onOpen();
                                    }}
                                    className="h-7 text-xs"
                                >
                                    Buka Dokumen
                                </Button>
                            </div>
                        ))
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}

/** Label + kontrol kecil di kartu periode HP (unit / bulan / tahun / minggu). */
export function MetaField({
    label,
    children,
    className = '',
}: {
    label: string;
    children: ReactNode;
    className?: string;
}) {
    // A phone input page uses the account's unit and the current period (app.css hides a row left empty).
    if (
        useSimplifiedMobileInput() &&
        ['Unit Pembangkit', 'Bulan', 'Tahun'].includes(label)
    ) {
        return <span data-mobile-hidden hidden />;
    }

    return (
        <div className={`space-y-1 ${className}`}>
            <Label className="text-xs">{label}</Label>
            {children}
        </div>
    );
}

export function CompactSelect({
    value,
    onChange,
    options,
    disabled = false,
    placeholder,
}: {
    value: string;
    onChange: (value: string) => void;
    options: { value: string; label: string }[];
    disabled?: boolean;
    placeholder?: string;
}) {
    return (
        <Select value={value} onValueChange={onChange} disabled={disabled}>
            <SelectTrigger className="h-8 text-xs">
                <SelectValue placeholder={placeholder} />
            </SelectTrigger>
            <SelectContent>
                {options.map((option) => (
                    <SelectItem
                        key={option.value}
                        value={option.value}
                        className="text-xs"
                    >
                        {option.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

const FORM_OPEN_KEY = 'k3-formulir-form-open';

/**
 * Kerangka halaman Formulir K3: di desktop lembar penuh ({@link FormulirSheetPage}),
 * di HP daftar periode tersimpan lalu formulirnya di layar sendiri.
 */
export function FormulirDocumentLayout({
    title,
    unitName,
    periodLabel,
    backHref,
    badges,
    hasSaved,
    canWrite,
    dirty,
    saving,
    doc,
    documentProps,
    showSignPlace = false,
    periodControls,
    tools,
    draft,
    history,
    onSave,
    onReset,
    onBack,
    children,
}: {
    title: string;
    unitName: string;
    periodLabel: string;
    /** The hub, on the unit and month of this page. */
    backHref: InertiaLinkProps['href'];
    /** Extra marks next to the desktop title. */
    badges?: ReactNode;
    hasSaved: boolean;
    canWrite: boolean;
    dirty: boolean;
    saving: boolean;
    doc: FormulirDocumentState;
    documentProps: FormulirDocumentProps;
    /** Cetak "Kendari, 1 September 2026" di atas tanda tangan. */
    showSignPlace?: boolean;
    periodControls: ReactNode;
    /** Shortcuts to fill the form ({@link FormulirTools}); shown to writers only. */
    tools?: ReactNode;
    draft: InputDraft;
    history: HistoryEntry[];
    onSave: (onSuccess?: () => void) => void;
    onReset: () => void;
    onBack: () => void;
    children: ReactNode;
}) {
    const [showHistory, setShowHistory] = useState<boolean>(false);
    const compact = useCompactLayout();
    // Phone (user, 2026-11-27): the saved periods as cards; a period opens its form on its own screen.
    // Opening another period reloads the page, so the wish to see its form survives in sessionStorage.
    const [formOpen, setFormOpen] = useState<boolean>(() => {
        try {
            const wanted = window.sessionStorage.getItem(FORM_OPEN_KEY) === '1';
            window.sessionStorage.removeItem(FORM_OPEN_KEY);

            return wanted;
        } catch {
            return false;
        }
    });

    if (!compact) {
        return (
            <>
                <FormulirSheetPage
                    title={title}
                    unitName={unitName}
                    periodLabel={periodLabel}
                    backHref={backHref}
                    onBack={onBack}
                    badges={badges}
                    hasSaved={hasSaved}
                    canWrite={canWrite}
                    dirty={dirty}
                    saving={saving}
                    doc={doc}
                    documentProps={documentProps}
                    showSignPlace={showSignPlace}
                    periodControls={periodControls}
                    tools={tools}
                    draft={draft}
                    historyCount={history.length}
                    onOpenHistory={() => setShowHistory(true)}
                    onSave={onSave}
                    onReset={onReset}
                >
                    {children}
                </FormulirSheetPage>
                <HistoryDialog
                    open={showHistory}
                    onOpenChange={setShowHistory}
                    title={`Riwayat ${title} - ${unitName}`}
                    entries={history}
                />
            </>
        );
    }

    if (!formOpen) {
        return (
            <MobileEntryList
                heading={title}
                count={history.length}
                empty={`Belum ada ${title} tersimpan. Tekan Tambah untuk mengisi periode ${periodLabel}.`}
                canWrite={canWrite}
                onAdd={() => setFormOpen(true)}
                onSave={() => undefined}
            >
                {draft.restoredAt !== null && (
                    <InputDraftNotice draft={{ ...draft, discard: onReset }} />
                )}
                {history.map((entry) => (
                    <MobileEntryCard
                        key={entry.key}
                        title={entry.label}
                        subtitle={entry.description}
                        onClick={() => {
                            try {
                                window.sessionStorage.setItem(
                                    FORM_OPEN_KEY,
                                    '1',
                                );
                            } catch {
                                // Storage blocked: the period opens on its list.
                            }

                            entry.onOpen();
                        }}
                    />
                ))}
            </MobileEntryList>
        );
    }

    const status = dirty ? 'Belum disimpan' : hasSaved ? 'Tersimpan' : null;

    return (
        <MobileFrame
            phone
            className="flex flex-1 flex-col gap-3 p-3 pb-28"
            screen={{
                title: periodLabel,
                subtitle: status ? `${status} · ${title}` : title,
                onBack: () => setFormOpen(false),
                canWrite,
                onSave: () => onSave(() => setFormOpen(false)),
                saving,
                saveDisabled: !dirty,
                extraAction: (
                    <Button
                        size="lg"
                        variant="outline"
                        onClick={doc.downloadPdf}
                        className="gap-1.5"
                    >
                        <Download className="size-4 text-rose-600" />
                        PDF
                    </Button>
                ),
            }}
        >
            {/* A phone input page drops unit, bulan & tahun: the card only shows with a control left (minggu). */}
            <div className="hidden space-y-2 rounded-xl border border-border bg-card p-3 has-[[data-slot=select-trigger]]:block">
                {periodControls}
            </div>

            <InputDraftNotice draft={{ ...draft, discard: onReset }} />

            {canWrite && (
                <div className="hidden flex-col gap-2 rounded-xl border border-border bg-card p-3 has-[button]:flex">
                    {tools}
                </div>
            )}

            <div className="space-y-3 rounded-lg border border-border bg-card p-3 shadow-sm">
                <FormulirKeys>{children}</FormulirKeys>
            </div>

            <dl className="divide-y divide-border rounded-xl border border-border bg-card px-3 text-[13px]">
                {documentProps.signers.map((signer) => (
                    <div key={signer.key} className="py-2.5">
                        <dt className="text-[11.5px] text-muted-foreground">
                            {signer.label.replace(/,$/, '')} · {signer.title}
                        </dt>
                        <dd className="font-medium text-foreground">
                            {signer.name || 'Belum terdaftar di Data Pegawai'}
                        </dd>
                    </div>
                ))}
            </dl>
        </MobileFrame>
    );
}
