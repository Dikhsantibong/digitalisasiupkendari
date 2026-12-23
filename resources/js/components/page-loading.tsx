import type { VisitOptions } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { CSSProperties } from 'react';
import { Skeleton } from '@/components/ui/skeleton';

/** A page that is there within this time appears at once, without a flash of skeleton. */
const PATIENCE = 250;

type Visit = Required<
    Pick<
        VisitOptions,
        | 'method'
        | 'async'
        | 'prefetch'
        | 'only'
        | 'except'
        | 'preserveState'
        | 'showProgress'
    >
> & { url: URL };

/** Opens another page: not a save, a background refresh or a filter that keeps the page. */
function opensPage(visit: Visit): boolean {
    return (
        visit.method === 'get' &&
        !visit.async &&
        !visit.prefetch &&
        visit.showProgress !== false &&
        visit.only.length === 0 &&
        visit.except.length === 0 &&
        (visit.url.pathname !== window.location.pathname ||
            visit.preserveState !== true)
    );
}

/** The content area: right of the sidebar and under the header; a phone gives the whole screen. */
function contentArea(): { phone: boolean; style: CSSProperties } {
    if (window.matchMedia('(max-width: 767px)').matches) {
        return { phone: true, style: { inset: 0 } };
    }

    const inset = document.querySelector('[data-slot="sidebar-inset"]');
    const header = (inset ?? document).querySelector('header');
    const rect = inset?.getBoundingClientRect();

    return {
        phone: false,
        style: {
            top: Math.max(0, header?.getBoundingClientRect().bottom ?? 0),
            left: rect?.left ?? 0,
            width: rect?.width ?? '100%',
            bottom: 0,
        },
    };
}

/**
 * While another page is being fetched the old one stays on screen, which looks
 * as if the click did nothing. After a moment its content makes room for a
 * shimmering outline of the next page (user, 2026-12-23). Mounted once in
 * AppLayout; the sidebar, the header and the phone's footer stay usable.
 */
export function PageLoading() {
    const [area, setArea] = useState<ReturnType<typeof contentArea> | null>(
        null,
    );

    useEffect(() => {
        let timer = 0;
        let pending: string | null = null;

        const stopStart = router.on('start', ({ detail: { visit } }) => {
            if (!opensPage(visit as Visit)) {
                return;
            }

            pending = visit.url.href;
            window.clearTimeout(timer);
            timer = window.setTimeout(() => setArea(contentArea()), PATIENCE);
        });
        const stopFinish = router.on('finish', ({ detail: { visit } }) => {
            // A newer visit cancelled this one: its own finish takes the outline away.
            if (visit.url.href !== pending) {
                return;
            }

            pending = null;
            window.clearTimeout(timer);
            setArea(null);
        });

        return () => {
            window.clearTimeout(timer);
            stopStart();
            stopFinish();
        };
    }, []);

    if (!area) {
        return null;
    }

    return (
        <div
            role="status"
            style={area.style}
            className="fixed z-[25] animate-in overflow-hidden bg-background duration-200 fade-in print:hidden"
        >
            <span className="sr-only">Memuat halaman…</span>
            {area.phone ? <PhoneOutline /> : <DesktopOutline />}
        </div>
    );
}

function DesktopOutline() {
    return (
        <div aria-hidden className="shimmer-group flex flex-col gap-5 p-6">
            <div className="flex flex-col gap-2">
                <Skeleton className="h-6 w-56" />
                <Skeleton className="h-3.5 w-96 max-w-full" />
            </div>
            <div className="flex gap-3 rounded-md border border-border bg-card p-3">
                <Skeleton className="h-9 w-44" />
                <Skeleton className="h-9 w-32" />
                <Skeleton className="h-9 w-24" />
                <Skeleton className="ml-auto h-9 w-28" />
            </div>
            <div className="overflow-hidden rounded-md border border-border bg-card">
                <Skeleton className="h-10 rounded-none" />
                {Array.from({ length: 12 }, (_, row) => (
                    <div
                        key={row}
                        className="grid grid-cols-[1.4fr_1fr_1fr_2fr_0.6fr] gap-6 border-t border-border px-4 py-3.5"
                    >
                        <Skeleton className="h-3.5" />
                        <Skeleton className="h-3.5 w-4/5" />
                        <Skeleton className="h-3.5 w-3/5" />
                        <Skeleton className="h-3.5 w-11/12" />
                        <Skeleton className="h-3.5" />
                    </div>
                ))}
            </div>
        </div>
    );
}

function PhoneOutline() {
    return (
        <div aria-hidden className="shimmer-group flex flex-col">
            <div className="flex h-14 items-center gap-3 border-b border-border px-3">
                <Skeleton className="size-9 rounded-full" />
                <div className="flex flex-1 flex-col gap-1.5">
                    <Skeleton className="h-3.5 w-2/5" />
                    <Skeleton className="h-2.5 w-1/5" />
                </div>
                <Skeleton className="size-9 rounded-xl" />
            </div>
            <div className="flex flex-col gap-2.5 p-4">
                <Skeleton className="mb-1 h-10 rounded-xl" />
                {Array.from({ length: 7 }, (_, card) => (
                    <div
                        key={card}
                        className="flex flex-col gap-3 rounded-xl border border-border bg-card p-3.5"
                    >
                        <div className="flex items-center gap-3">
                            <Skeleton className="size-9 shrink-0 rounded-lg" />
                            <div className="flex flex-1 flex-col gap-2">
                                <Skeleton className="h-3.5 w-3/5" />
                                <Skeleton className="h-2.5 w-2/5" />
                            </div>
                            <Skeleton className="h-5 w-16" />
                        </div>
                    </div>
                ))}
            </div>
        </div>
    );
}
