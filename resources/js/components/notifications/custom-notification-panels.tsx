import { Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, ChevronDown, Megaphone, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useInMobileShell } from '@/hooks/use-mobile-module';
import type { Tone } from '@/lib/notification-settings';
import { cn } from '@/lib/utils';

export type CustomNotificationPanel = {
    id: number;
    /** Another one each time it goes out: a panel closed today is back with the next. */
    key: string;
    title: string;
    message: string;
    url: string | null;
    tone: Tone;
    closable: boolean;
};

const REFRESH_MS = 5 * 60 * 1000;
const STORAGE = 'custom-notification-closed';

const TONES: Record<Tone, string> = {
    info: 'border-sky-300 bg-sky-50 text-sky-950 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-100',
    penting:
        'border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100',
    darurat:
        'border-red-300 bg-red-50 text-red-950 dark:border-red-800 dark:bg-red-950/40 dark:text-red-100',
};

function closedKeys(): string[] {
    try {
        const stored: unknown = JSON.parse(
            window.localStorage.getItem(STORAGE) ?? '[]',
        );

        return Array.isArray(stored) ? stored.map(String) : [];
    } catch {
        return [];
    }
}

/**
 * The panels the Super Admin wrote himself on Pengaturan Notifikasi (user,
 * 2026-12-29), on every page of its recipients for as long as he chose.
 */
export function CustomNotificationPanels({
    className,
    full = false,
}: {
    className?: string;
    /** The whole card even in the phone shell (Beranda); other shell pages get one slim line. */
    full?: boolean;
} = {}) {
    const { props } = usePage();
    const inMobileShell = useInMobileShell();
    const panels = (props.customNotifications ??
        []) as CustomNotificationPanel[];
    const [closed, setClosed] = useState<string[]>(closedKeys);
    const [expanded, setExpanded] = useState<string | null>(null);

    useEffect(() => {
        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                router.reload({ only: ['customNotifications'] });
            }
        }, REFRESH_MS);

        return () => window.clearInterval(timer);
    }, []);

    const close = (key: string) => {
        // The newest are enough: an old panel does not come back.
        const next = [...closedKeys(), key].slice(-50);

        try {
            window.localStorage.setItem(STORAGE, JSON.stringify(next));
        } catch {
            // Storage blocked: closed until the next page load only.
        }

        setClosed(next);
    };

    return panels
        .filter((panel) => !panel.closable || !closed.includes(panel.key))
        .map((panel) => {
            const slim = inMobileShell && !full;
            const open = !slim || expanded === panel.key;
            const link = panel.url && <PanelLink url={panel.url} />;
            const closeButton = panel.closable && (
                <button
                    type="button"
                    onClick={() => close(panel.key)}
                    aria-label={`Tutup: ${panel.title}`}
                    className="-mr-1 flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-lg opacity-70 hover:opacity-100 sm:size-6 sm:rounded"
                >
                    <X className="size-4" />
                </button>
            );

            // Phone shell page: one line; a tap shows the rest.
            if (slim) {
                return (
                    <div
                        key={panel.id}
                        role="alert"
                        className={cn(
                            'mx-4 mt-3 rounded-xl border px-3 text-[12.5px]',
                            TONES[panel.tone],
                        )}
                    >
                        <div className="flex min-h-11 items-center gap-1">
                            <Megaphone className="size-4 shrink-0 opacity-80" />
                            <button
                                type="button"
                                onClick={() =>
                                    setExpanded(open ? null : panel.key)
                                }
                                aria-expanded={open}
                                className="flex min-h-11 min-w-0 flex-1 items-center gap-1.5 px-1.5 text-left font-medium"
                            >
                                <span className={cn(!open && 'truncate')}>
                                    {panel.title}
                                </span>
                                <ChevronDown
                                    className={cn(
                                        'size-4 shrink-0 opacity-70 transition-transform',
                                        open && 'rotate-180',
                                    )}
                                />
                            </button>
                            {closeButton}
                        </div>
                        {open && (
                            <div className="pb-3">
                                <p className="leading-snug break-words whitespace-pre-line opacity-90">
                                    {panel.message}
                                </p>
                                {link}
                            </div>
                        )}
                    </div>
                );
            }

            return (
                <div
                    key={panel.id}
                    role="alert"
                    className={cn(
                        'mx-4 mt-3 flex items-start gap-3 rounded-xl border px-3.5 py-3 text-[13px] sm:rounded-md sm:px-3 sm:py-2.5 md:mx-6',
                        TONES[panel.tone],
                        className,
                    )}
                >
                    <Megaphone className="mt-0.5 size-4 shrink-0 opacity-80" />
                    <div className="min-w-0 flex-1">
                        <p className="leading-snug font-semibold break-words">
                            {panel.title}
                        </p>
                        <p className="mt-0.5 leading-snug break-words whitespace-pre-line opacity-90">
                            {panel.message}
                        </p>
                        {link}
                    </div>
                    {closeButton}
                </div>
            );
        });
}

function PanelLink({ url }: { url: string }) {
    const className =
        'mt-1 inline-flex min-h-9 items-center gap-1 font-semibold hover:underline sm:min-h-0';
    const content = (
        <>
            Buka
            <ArrowRight className="size-3.5" />
        </>
    );

    // Another site opens beside the application, a page of it inside.
    return url.startsWith('/') ? (
        <Link href={url} className={className}>
            {content}
        </Link>
    ) : (
        <a
            href={url}
            target="_blank"
            rel="noopener noreferrer"
            className={className}
        >
            {content}
        </a>
    );
}
