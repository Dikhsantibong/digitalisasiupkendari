import { useEffect, useState, useSyncExternalStore } from 'react';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import {
    cancelPdfDownload,
    installPdfDownloadLinks,
    pdfDownloadState,
    subscribePdfDownload,
} from '@/lib/pdf-download';

/**
 * Shown while a PDF is being made for download (lib/pdf-download.ts): one
 * shimmering sheet with the time it takes. Mounted once in app.tsx.
 */
export function PdfDownloadOverlay() {
    const download = useSyncExternalStore(
        subscribePdfDownload,
        pdfDownloadState,
        () => null,
    );

    useEffect(() => installPdfDownloadLinks(), []);

    return download ? <Waiting startedAt={download.startedAt} /> : null;
}

function Waiting({ startedAt }: { startedAt: number }) {
    const [seconds, setSeconds] = useState(0);

    useEffect(() => {
        const timer = window.setInterval(
            () => setSeconds(Math.floor((Date.now() - startedAt) / 1000)),
            1000,
        );

        return () => window.clearInterval(timer);
    }, [startedAt]);

    return (
        <div className="fixed inset-0 z-[70] flex animate-in items-center justify-center bg-black/40 p-6 duration-200 fade-in print:hidden">
            <div
                role="status"
                aria-live="polite"
                className="flex w-full max-w-[280px] animate-in flex-col gap-4 rounded-md border border-border bg-card p-5 duration-300 zoom-in-95"
            >
                <div
                    aria-hidden
                    className="shimmer-group flex flex-col gap-2.5"
                >
                    <div className="flex items-center gap-3 border-b border-border pb-3">
                        <Skeleton className="size-9 shrink-0" />
                        <div className="flex flex-1 flex-col gap-1.5">
                            <Skeleton className="h-2.5 w-4/5" />
                            <Skeleton className="h-2.5 w-3/5" />
                        </div>
                    </div>
                    <Skeleton className="mx-auto h-3 w-1/2" />
                    <Skeleton className="h-2.5 w-full" />
                    <div className="grid grid-cols-4 gap-1.5">
                        {Array.from({ length: 20 }, (_, cell) => (
                            <Skeleton key={cell} className="h-4 rounded-sm" />
                        ))}
                    </div>
                </div>
                <div className="text-center">
                    <p className="text-sm font-semibold text-foreground">
                        Menyiapkan PDF…
                    </p>
                    <p className="text-xs text-muted-foreground tabular-nums">
                        {seconds < 3
                            ? 'Berkas terunduh otomatis begitu siap.'
                            : `Menyusun halaman dokumen (${seconds} detik)`}
                    </p>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    onClick={cancelPdfDownload}
                >
                    Batal
                </Button>
            </div>
        </div>
    );
}
