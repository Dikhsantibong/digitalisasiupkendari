import {
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    FileDown,
    FileText,
    Loader2,
    Plus,
    RotateCcw,
    Save,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { StickyActionBar } from '@/components/mobile/sticky-action-bar';
import { OPERASI_MONTHS } from '@/components/operasi/filter-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';

/**
 * Phone layout of the monthly documents (Berita Acara Operasi, BA Pemeriksaan
 * Fisik Pelumas, TUG 9 — user, 2026-12-22 "efisien, layout konsisten dengan
 * halaman inputan lain"): the page opens on the figures. One month stepper on
 * top (a document is made for a past month too, so the period stays), the
 * figures in cards of label → value rows, the rarely changed document data
 * (nomor, judul, tanggal …) folded at the end, and Simpan / PDF pinned to the
 * bottom (PDF on the right). Desktop pages do not render these pieces.
 */

/** "‹ Desember 2026 ›": the period of a monthly document; the middle opens Bulan / Tahun. */
export function MonthStepper({
    month,
    year,
    years = [],
    onChange,
    status,
    onRecalculate,
}: {
    month: number;
    year: number;
    years?: number[];
    onChange: (month: number, year: number) => void;
    /** "Tersimpan" / "Belum pernah disimpan". */
    status?: ReactNode;
    /** Hitung ulang: reloads the figures from the system data. */
    onRecalculate?: () => void;
}) {
    const [open, setOpen] = useState(false);
    const label = `${OPERASI_MONTHS[month - 1] ?? month} ${year}`;
    const yearOptions = [...years, year]
        .filter((value, index, list) => list.indexOf(value) === index)
        .sort((a, b) => a - b);

    const step = (delta: number) => {
        const index = year * 12 + (month - 1) + delta;
        onChange((index % 12) + 1, Math.floor(index / 12));
    };

    return (
        <div className="rounded-xl border border-border bg-card p-1.5">
            <div className="flex items-center gap-1">
                <button
                    type="button"
                    onClick={() => step(-1)}
                    aria-label="Bulan sebelumnya"
                    className="flex size-10 shrink-0 items-center justify-center rounded-lg text-muted-foreground active:bg-muted"
                >
                    <ChevronLeft className="size-5" />
                </button>
                <button
                    type="button"
                    onClick={() => setOpen((value) => !value)}
                    aria-expanded={open}
                    className="flex h-10 min-w-0 flex-1 items-center justify-center gap-1.5 rounded-lg text-[15px] font-semibold text-foreground active:bg-muted"
                >
                    <span className="truncate">{label}</span>
                    <ChevronDown
                        className={cn(
                            'size-4 shrink-0 text-muted-foreground transition-transform',
                            open && 'rotate-180',
                        )}
                    />
                </button>
                <button
                    type="button"
                    onClick={() => step(1)}
                    aria-label="Bulan berikutnya"
                    className="flex size-10 shrink-0 items-center justify-center rounded-lg text-muted-foreground active:bg-muted"
                >
                    <ChevronRight className="size-5" />
                </button>
            </div>

            {open && (
                <div className="grid grid-cols-2 gap-2 border-t border-border px-1.5 pt-2 pb-1">
                    <Select
                        value={String(month)}
                        onValueChange={(value) => {
                            setOpen(false);
                            onChange(Number(value), year);
                        }}
                    >
                        <SelectTrigger
                            className="h-10 w-full"
                            aria-label="Bulan"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent position="popper">
                            {OPERASI_MONTHS.map((name, index) => (
                                <SelectItem
                                    key={name}
                                    value={String(index + 1)}
                                >
                                    {name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select
                        value={String(year)}
                        onValueChange={(value) => {
                            setOpen(false);
                            onChange(month, Number(value));
                        }}
                    >
                        <SelectTrigger
                            className="h-10 w-full"
                            aria-label="Tahun"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent position="popper">
                            {yearOptions.map((value) => (
                                <SelectItem key={value} value={String(value)}>
                                    {value}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            )}

            {(status || onRecalculate) && (
                <div className="flex items-center justify-center gap-2 px-2 pt-0.5 pb-1 text-[11.5px] text-muted-foreground">
                    {status && <span>{status}</span>}
                    {status && onRecalculate && <span aria-hidden>·</span>}
                    {onRecalculate && (
                        <button
                            type="button"
                            onClick={onRecalculate}
                            className="inline-flex items-center gap-1 font-medium text-primary"
                        >
                            <RotateCcw className="size-3" />
                            Hitung ulang
                        </button>
                    )}
                </div>
            )}
        </div>
    );
}

/** One part of the document: a titled card whose rows are divided by a hairline. */
export function DocCard({
    title,
    hint,
    action,
    children,
    className,
}: {
    title: ReactNode;
    hint?: ReactNode;
    /** e.g. "+ Mesin" — sits right of the title. */
    action?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={cn(
                'flex flex-col rounded-xl border border-border bg-card',
                className,
            )}
        >
            <header className="flex items-start justify-between gap-2 px-3 pt-3 pb-1">
                <div className="min-w-0">
                    <h2 className="text-[14px] leading-snug font-semibold text-foreground">
                        {title}
                    </h2>
                    {hint && (
                        <p className="text-[11.5px] leading-snug text-muted-foreground">
                            {hint}
                        </p>
                    )}
                </div>
                {action}
            </header>
            <div className="flex flex-col divide-y divide-border px-3 pb-1">
                {children}
            </div>
        </section>
    );
}

/** The small "+ Tambah" button of a DocCard. */
export function DocAddButton({
    label,
    onClick,
}: {
    label: string;
    onClick: () => void;
}) {
    return (
        <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={onClick}
            className="h-9 shrink-0 gap-1 px-2.5 text-[12.5px]"
        >
            <Plus className="size-3.5" />
            {label}
        </Button>
    );
}

/** A number field written straight into the document (selects its text on focus). */
export function DocNumberInput({
    value,
    onChange,
    label,
    placeholder = '0',
    className,
}: {
    value: number | string | null | undefined;
    onChange: (value: string) => void;
    label: string;
    placeholder?: string;
    className?: string;
}) {
    return (
        <Input
            type="number"
            inputMode="decimal"
            step="any"
            aria-label={label}
            value={value ?? ''}
            placeholder={placeholder}
            onFocus={(event) => event.target.select()}
            onChange={(event) => onChange(event.target.value)}
            className={cn(
                'h-10 w-32 shrink-0 text-right font-mono text-[14px]',
                className,
            )}
        />
    );
}

/**
 * One line of a DocCard: the label (and its hint) on the left, on the right a
 * number input when `onChange` is given, else the computed value.
 */
export function DocRow({
    label,
    hint,
    value,
    onChange,
    display,
    strong = false,
    tone,
}: {
    label: ReactNode;
    hint?: ReactNode;
    value?: number | string | null;
    onChange?: (value: string) => void;
    /** The computed value as printed (formatted number, badge …). */
    display?: ReactNode;
    strong?: boolean;
    /** Text colour classes of the computed value. */
    tone?: string;
}) {
    return (
        <div className="flex min-h-12 items-center gap-3 py-2">
            <div className="min-w-0 flex-1">
                <p
                    className={cn(
                        'text-[13px] leading-snug text-foreground',
                        strong ? 'font-semibold' : 'font-medium',
                    )}
                >
                    {label}
                </p>
                {hint && (
                    <p className="text-[11.5px] leading-snug text-muted-foreground">
                        {hint}
                    </p>
                )}
            </div>
            {onChange ? (
                <DocNumberInput
                    value={value}
                    onChange={onChange}
                    label={typeof label === 'string' ? label : 'Nilai'}
                />
            ) : (
                <span
                    className={cn(
                        'shrink-0 text-right font-mono text-[14px]',
                        strong ? 'font-bold' : 'font-medium',
                        tone ?? 'text-foreground',
                    )}
                >
                    {display ?? value}
                </span>
            )}
        </div>
    );
}

/** A list item of a DocCard (mesin / tangki …): name and number on one line, removable. */
export function DocItemRow({
    name,
    onNameChange,
    namePlaceholder,
    value,
    onValueChange,
    valueLabel,
    onRemove,
}: {
    name: string;
    onNameChange: (value: string) => void;
    namePlaceholder: string;
    value: number | string | null | undefined;
    onValueChange: (value: string) => void;
    valueLabel: string;
    onRemove: () => void;
}) {
    return (
        <div className="flex items-center gap-2 py-2">
            <Input
                value={name}
                onChange={(event) => onNameChange(event.target.value)}
                placeholder={namePlaceholder}
                aria-label={namePlaceholder}
                className="h-10 min-w-0 flex-1 text-[13.5px]"
            />
            <DocNumberInput
                value={value}
                onChange={onValueChange}
                label={valueLabel}
                className="w-28"
            />
            <button
                type="button"
                onClick={onRemove}
                aria-label="Hapus baris"
                className="flex size-10 shrink-0 items-center justify-center rounded-lg text-muted-foreground active:bg-destructive/10 active:text-destructive"
            >
                <Trash2 className="size-4" />
            </button>
        </div>
    );
}

/** A labelled text field of a phone document form (stacked label). */
export function DocField({
    label,
    children,
    className,
}: {
    label: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <label
            className={cn(
                'flex flex-col gap-1.5 text-[12.5px] font-medium text-muted-foreground',
                className,
            )}
        >
            {label}
            {children}
        </label>
    );
}

/** The document's Catatan as its own card. */
export function DocNotes({
    value,
    onChange,
    placeholder,
    title = 'Catatan',
    readOnly = false,
}: {
    value: string;
    onChange: (value: string) => void;
    placeholder?: string;
    title?: string;
    readOnly?: boolean;
}) {
    return (
        <section className="flex flex-col gap-2 rounded-xl border border-border bg-card p-3">
            <h2 className="text-[14px] font-semibold text-foreground">
                {title}
            </h2>
            <Textarea
                value={value}
                onChange={(event) => onChange(event.target.value)}
                readOnly={readOnly}
                placeholder={placeholder ?? 'Opsional · ikut tercetak di PDF'}
                aria-label={title}
                className="[field-sizing:content] min-h-16 text-[14px]"
            />
        </section>
    );
}

/**
 * The document's extra data (nomor, judul, tanggal …): unchanged on desktop;
 * on a phone one folded panel, opened when `filled`.
 */
export function MobileDocumentFold({
    children,
    title = 'Data dokumen & catatan',
    hint = 'Opsional · ikut tercetak di PDF',
    filled = false,
}: {
    children: ReactNode;
    title?: string;
    hint?: ReactNode;
    filled?: boolean;
}) {
    const compact = useCompactLayout();

    if (!compact) {
        return <>{children}</>;
    }

    return (
        <details
            open={filled}
            className="group rounded-xl border border-border bg-card [&_.pdm-fold-plain]:border-0 [&_.pdm-fold-plain]:p-0"
        >
            <summary className="flex min-h-12 cursor-pointer list-none items-center gap-3 px-3 py-2 [&::-webkit-details-marker]:hidden">
                <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                    <FileText className="size-4" />
                </span>
                <span className="flex min-w-0 flex-1 flex-col">
                    <span className="text-[13.5px] font-medium">{title}</span>
                    <span className="truncate text-[11.5px] text-muted-foreground">
                        {hint}
                    </span>
                </span>
                <ChevronDown className="size-4 shrink-0 text-muted-foreground transition-transform group-open:rotate-180" />
            </summary>
            <div className="flex flex-col gap-3 border-t border-border p-3">
                {children}
            </div>
        </details>
    );
}

/** `url` with `download=1`: the PDF endpoints then send the file as an attachment. */
export function pdfDownloadUrl(url: string): string {
    return `${url}${url.includes('?') ? '&' : '?'}download=1`;
}

/**
 * The bottom bar of a phone document: Simpan on the left, the PDF on the
 * right. `onPdf` (e.g. save first, then download) replaces the plain link.
 */
export function DocumentActionBar({
    pdfUrl,
    onPdf,
    onSave,
    saving = false,
    saveLabel = 'Simpan',
    saveDisabled = false,
    secondary,
}: {
    pdfUrl: string;
    onPdf?: () => void;
    /** Left out for read-only users: only the PDF button then. */
    onSave?: () => void;
    saving?: boolean;
    saveLabel?: string;
    saveDisabled?: boolean;
    /** A left button of its own (e.g. TUG 9 "Semua mesin") for pages without Simpan in the bar. */
    secondary?: ReactNode;
}) {
    return (
        <StickyActionBar>
            {secondary}
            {onSave && (
                <Button
                    type="button"
                    onClick={onSave}
                    disabled={saving || saveDisabled}
                    className="h-11"
                >
                    {saving ? (
                        <Loader2 className="size-4 animate-spin" />
                    ) : (
                        <Save className="size-4" />
                    )}
                    {saveLabel}
                </Button>
            )}
            <Button variant="outline" asChild className="h-11">
                <a
                    href={pdfDownloadUrl(pdfUrl)}
                    onClick={(event) => {
                        if (onPdf) {
                            event.preventDefault();
                            onPdf();
                        }
                    }}
                >
                    <FileDown className="size-4 text-rose-600" />
                    Unduh PDF
                </a>
            </Button>
        </StickyActionBar>
    );
}
