import {
    Download,
    Eye,
    FileSpreadsheet,
    Loader2,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';

type PdfLayout = {
    html: string;
    styles: string;
    orientation: string;
    filename: string;
};

export type ExportActionsProps = {
    /** The PDF route with the page's filters. */
    pdfUrl: string;
    /** The menu name, used for the Excel sheet. */
    name: string;
    /** Unsaved edits are not in the files (they print what is saved). */
    dirty?: boolean;
    /** Nothing to print yet (e.g. no machine picked). */
    disabled?: boolean;
    /** Runs before the Excel is taken (e.g. save first), then calls `run`. */
    beforeExcel?: (run: () => void) => void;
    /** Opens the PDF in the page's own way (e.g. save first). */
    onPdf?: () => void;
    /** Button size; defaults to 'sm' when `inline` is true, else 'default'. */
    size?: 'sm' | 'default';
    /** Render inline inside InputPageHeader actions without ml-auto margin. */
    inline?: boolean;
    /** The page's own buttons (Simpan, Tarik Data, …), left of Excel & PDF. */
    children?: ReactNode;
};

/**
 * The action bar of an Akses 2 (Pengusahaan) page: the page's own buttons, then
 * always "Excel" and "PDF" — either at the right end of the filter card or
 * inline inside InputPageHeader actions (`inline`).
 *
 * The Excel is laid out from the page the PDF route prints (`?layout=1`, see
 * App\Http\Middleware\ExportPdfLayout), so both always hold the same sheet.
 * Desktop only: the phone keeps its own buttons ({@link PhoneExportActions}).
 */
export function ExportActions({
    pdfUrl,
    name,
    dirty = false,
    disabled = false,
    beforeExcel,
    onPdf,
    size,
    inline = false,
    children,
}: ExportActionsProps) {
    const compact = useCompactLayout();
    const [exporting, setExporting] = useState(false);
    const effectiveSize = size ?? (inline ? 'sm' : 'default');

    const warnUnsaved = () => {
        if (dirty) {
            toast.info(
                'Perubahan yang belum disimpan tidak ikut di file. Simpan dulu agar ikut tercetak.',
            );
        }
    };

    const exportExcel = async () => {
        setExporting(true);
        warnUnsaved();

        try {
            const url = new URL(pdfUrl, window.location.origin);
            url.searchParams.set('layout', '1');
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            const page = (await response.json()) as PdfLayout;
            const { downloadPageLayoutWorkbook } =
                await import('@/lib/report-layout-workbook');
            await downloadPageLayoutWorkbook(
                page,
                name,
                `${page.filename}.xlsx`,
            );
        } catch {
            toast.error('Gagal membuat file Excel. Coba lagi.');
        } finally {
            setExporting(false);
        }
    };

    if (compact) {
        return null;
    }

    return (
        <div
            data-export-actions
            className={cn(
                'no-print flex flex-wrap items-center justify-end gap-2 print:hidden',
                !inline && 'ml-auto',
            )}
        >
            {children}
            <Button
                type="button"
                variant="outline"
                size={effectiveSize}
                onClick={() =>
                    beforeExcel ? beforeExcel(exportExcel) : exportExcel()
                }
                disabled={exporting || disabled}
                className="gap-1.5"
                title="Unduh Excel dengan tampilan yang sama seperti PDF"
            >
                {exporting ? (
                    <Loader2 className="size-4 animate-spin" />
                ) : (
                    <FileSpreadsheet className="size-4 text-emerald-600" />
                )}
                {exporting ? 'Menyiapkan…' : 'Excel'}
            </Button>
            <Button
                variant="outline"
                size={effectiveSize}
                asChild
                className={cn(
                    'gap-1.5',
                    disabled && 'pointer-events-none opacity-50',
                )}
            >
                <a
                    href={pdfUrl}
                    aria-disabled={disabled}
                    target="_blank"
                    rel="noreferrer"
                    onClick={(event) => {
                        if (onPdf) {
                            event.preventDefault();
                            onPdf();
                        } else {
                            warnUnsaved();
                        }
                    }}
                    title="Buka PDF di tab baru"
                >
                    <Download className="size-4 text-rose-600" />
                    PDF
                </a>
            </Button>
        </div>
    );
}

/**
 * The phone's buttons of the same page, where they always were (PageHeader):
 * Pratinjau PDF and Unduh side by side, any extra (Salin WhatsApp) on a full
 * row below (user, 2026-12-22: three stacked rows took the first screen).
 */
export function PhoneExportActions({ pdfUrl, children }: ExportActionsProps) {
    const compact = useCompactLayout();

    if (!compact) {
        return null;
    }

    const download = `${pdfUrl}${pdfUrl.includes('?') ? '&' : '?'}download=1`;

    return (
        <div className="grid grid-cols-2 gap-2 [&>*:nth-child(n+3)]:col-span-2">
            <Button variant="outline" asChild>
                <a href={pdfUrl} target="_blank" rel="noreferrer">
                    <Eye className="size-4" /> Pratinjau PDF
                </a>
            </Button>
            <Button variant="outline" asChild>
                <a href={download}>
                    <Download className="size-4" /> Unduh
                </a>
            </Button>
            {children}
        </div>
    );
}
