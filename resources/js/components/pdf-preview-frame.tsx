import { Loader2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { CSSProperties } from 'react';
import { Skeleton } from '@/components/ui/skeleton';

/**
 * Iframe pratinjau PDF dengan animasi pemuatan: dokumen dibuat di server
 * (dompdf) sehingga butuh beberapa detik — overlay tampil sampai iframe
 * selesai memuat, dan muncul lagi setiap kali `src` berubah (segarkan / simpan).
 */
export function PdfPreviewFrame({
    src,
    title,
    className = 'h-[750px] w-full rounded-md border border-border bg-white',
    style,
}: {
    src: string;
    title: string;
    className?: string;
    style?: CSSProperties;
}) {
    const [loadedSrc, setLoadedSrc] = useState<string | null>(null);
    const [elapsed, setElapsed] = useState<number>(0);
    const loading = loadedSrc !== src;

    useEffect(() => {
        if (!loading) {
            return;
        }

        const startedAt = Date.now();
        const timer = window.setInterval(
            () => setElapsed(Math.floor((Date.now() - startedAt) / 1000)),
            1000,
        );

        return () => {
            window.clearInterval(timer);
            setElapsed(0);
        };
    }, [loading, src]);

    return (
        <div className="relative w-full" aria-busy={loading}>
            <iframe
                key={src}
                title={title}
                src={src}
                className={className}
                style={style}
                onLoad={() => setLoadedSrc(src)}
            />

            {loading && (
                <div className="absolute inset-0 z-10 flex flex-col overflow-hidden rounded-md border border-border bg-muted">
                    <div
                        role="status"
                        aria-live="polite"
                        className="relative flex flex-wrap items-center gap-x-2 gap-y-0.5 border-b border-border bg-card px-4 py-3 text-[13px]"
                    >
                        <Loader2 className="size-4 shrink-0 animate-spin text-primary" />
                        <span className="font-medium text-foreground">
                            Menyiapkan pratinjau PDF…
                        </span>
                        <span className="text-xs text-muted-foreground">
                            {elapsed < 4
                                ? 'Mohon tunggu sebentar.'
                                : `Menyusun halaman dokumen (${elapsed} detik)`}
                        </span>
                        <span className="absolute inset-x-0 bottom-0 h-0.5 overflow-hidden bg-primary/15">
                            <span className="block h-full w-1/4 animate-pdf-progress rounded-full bg-primary" />
                        </span>
                    </div>
                    <SheetSkeletons />
                </div>
            )}
        </div>
    );
}

/**
 * Report sheets that fill whatever room the preview has (as many side by side as
 * fit, one on a phone), so waiting never looks like an empty page. The server's
 * waiting pages (reports/partials/pdf-waiting-sheets.blade.php) draw the same.
 */
export function SheetSkeletons() {
    return (
        <div
            aria-hidden
            className="shimmer-group grid flex-1 auto-rows-max grid-cols-[repeat(auto-fit,minmax(min(100%,300px),1fr))] gap-4 overflow-hidden p-4"
        >
            {Array.from({ length: 8 }, (_, sheet) => (
                <div
                    key={sheet}
                    className="flex flex-col gap-3 rounded-sm border border-border bg-card p-5"
                >
                    <div className="flex items-center gap-3 border-b border-border pb-3">
                        <Skeleton className="size-9 shrink-0" />
                        <div className="flex flex-1 flex-col gap-1.5">
                            <Skeleton className="h-2.5 w-4/5" />
                            <Skeleton className="h-2.5 w-3/5" />
                        </div>
                    </div>
                    <Skeleton className="mx-auto h-3.5 w-1/2" />
                    <Skeleton className="h-2.5 w-full" />
                    <Skeleton className="h-2.5 w-11/12" />
                    <div className="mt-1 grid grid-cols-4 gap-1.5">
                        {Array.from({ length: 28 }, (_, cell) => (
                            <Skeleton key={cell} className="h-4 rounded-sm" />
                        ))}
                    </div>
                </div>
            ))}
        </div>
    );
}
