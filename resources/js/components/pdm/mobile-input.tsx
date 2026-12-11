import { ChevronDown, FileText } from 'lucide-react';
import type { ReactNode } from 'react';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';

/**
 * Phone layout of the PdM input pages (user, 2026-12-11 — "tiru layout
 * operator, fokus pada penginputan"): on a phone the page opens straight on the
 * input. The kop, the Kembali / Excel / PDF / Simpan row, the info notes and
 * the unit / periode filters are left out (the top bar has the back arrow, the
 * bottom bar Simpan); the document's extra data (Catatan, No. Dokumen, Lokasi,
 * PIC …) folds into one closed panel. Desktop renders exactly as before.
 */

/** Renders its children on desktop only (kop, toolbar buttons, info notes). */
export function PdmDesktopOnly({ children }: { children: ReactNode }) {
    const compact = useCompactLayout();

    return compact ? null : <>{children}</>;
}

/**
 * The page's document data (Catatan, No. Dokumen, header fields): unchanged on
 * desktop; on a phone one folded panel at the end, opened when `filled`.
 */
export function PdmMobileFold({
    children,
    title = 'Data dokumen & catatan',
    hint = 'Opsional · ikut tercetak di PDF',
    filled = false,
}: {
    children: ReactNode;
    title?: string;
    hint?: string;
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
                    <span className="text-[11.5px] text-muted-foreground">{hint}</span>
                </span>
                <ChevronDown className="size-4 shrink-0 text-muted-foreground transition-transform group-open:rotate-180" />
            </summary>
            <div className={cn('flex flex-col gap-3 border-t border-border p-3')}>{children}</div>
        </details>
    );
}
