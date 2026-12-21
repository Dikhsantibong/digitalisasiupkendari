import { Link, router, usePage } from '@inertiajs/react';
import { ChevronRight, AlarmClock, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { cn } from '@/lib/utils';

type LogsheetAlertItem = {
    engine_id: number;
    machine: string;
    sheet_key: string;
    sheet: string;
    interval: string | null;
    slot: string;
    log_date: string;
    due_at: string;
    deadline: string;
    late: boolean;
    /** Within the last 30 minutes before the hour locks. */
    closing?: boolean;
    url: string;
};

type LogsheetAlert = {
    title: string;
    message: string;
    url: string;
    late: boolean;
    key: string;
    /** The hour about to lock: fill it or update the status mesin (user, 2026-12-22). */
    closing?: {
        title: string;
        message: string;
        url: string;
        slot: string;
        due_at: string;
        deadline: string;
    } | null;
    items: LogsheetAlertItem[];
};

/** Re-check every minute so a new reading hour shows on a page left open. */
const REFRESH_MS = 60 * 1000;

/** How many lembar the panel lists before "+N lainnya". */
const MAX_ITEMS = 6;

/**
 * Hourly Logsheet Operator reminder (user, 2026-12-11): the reading hours the
 * on-duty operator still has to fill — each lembar at its own interval (every
 * hour, every 2 hours, …) from its time until it locks. Computed by the server
 * (LogsheetReminders::pendingFor → prop `logsheetAlert`), so it shows without
 * the reminder cron. "Tutup" hides that hour for this browser session only.
 */
export function LogsheetAlertBanner({
    className,
}: { className?: string } = {}) {
    const { props } = usePage();
    const alert = (props.logsheetAlert ?? null) as LogsheetAlert | null;
    const [dismissed, setDismissed] = useState<string | null>(null);

    useEffect(() => {
        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                router.reload({ only: ['logsheetAlert'] });
            }
        }, REFRESH_MS);

        return () => window.clearInterval(timer);
    }, []);

    if (!alert || alert.items.length === 0) {
        return null;
    }

    // A closing warning gets its own key, so it shows again after the hourly panel was closed.
    const closing = alert.closing ?? null;
    const key = `logsheet-alert:${alert.key}:${alert.items.length}${closing ? `:closing:${closing.due_at}` : ''}`;
    const title = closing?.title ?? alert.title;
    const message = closing?.message ?? alert.message;
    let hidden = dismissed === key;

    try {
        hidden ||= window.sessionStorage.getItem(key) === '1';
    } catch {
        // Storage blocked: the panel just stays.
    }

    if (hidden) {
        return null;
    }

    const dismiss = () => {
        try {
            window.sessionStorage.setItem(key, '1');
        } catch {
            // Storage blocked: hidden until the next visit only.
        }

        setDismissed(key);
    };

    const shown = alert.items.slice(0, MAX_ITEMS);
    const more = alert.items.length - shown.length;

    return (
        <div
            role="alert"
            className={cn(
                'mx-4 mt-3 rounded-xl border px-3.5 py-3 text-[13px] shadow-xs sm:rounded-md sm:px-3 sm:py-2.5 md:mx-6',
                alert.late || closing
                    ? 'border-red-300 bg-red-50 text-red-950 dark:border-red-800 dark:bg-red-950/40 dark:text-red-100'
                    : 'border-sky-300 bg-sky-50 text-sky-950 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-100',
                className,
            )}
        >
            <div className="flex items-start gap-3">
                <span
                    className={cn(
                        'flex size-8 shrink-0 items-center justify-center rounded-lg',
                        alert.late || closing
                            ? 'bg-red-500/15 text-red-700 dark:text-red-200'
                            : 'bg-sky-500/15 text-sky-700 dark:text-sky-200',
                    )}
                >
                    <AlarmClock className="size-4" />
                </span>
                <div className="min-w-0 flex-1">
                    <p className="leading-snug font-semibold break-words">
                        {title}
                    </p>
                    <p className="mt-0.5 leading-snug break-words opacity-90">
                        {message}
                    </p>
                </div>
                <button
                    type="button"
                    onClick={dismiss}
                    className="-mt-0.5 -mr-1 shrink-0 rounded-md p-1 opacity-70 hover:opacity-100"
                    aria-label="Tutup pengingat logsheet"
                >
                    <X className="size-4" />
                </button>
            </div>
            <ul className="mt-2.5 grid grid-cols-1 gap-1.5 sm:grid-cols-2 xl:grid-cols-3">
                {shown.map((item) => (
                    <li
                        key={`${item.engine_id}-${item.sheet_key}-${item.due_at}`}
                        className="min-w-0"
                    >
                        <Link
                            href={item.url}
                            className="flex items-center gap-2 rounded-lg border border-current/15 bg-background/70 px-2.5 py-2 text-foreground hover:bg-background active:scale-[0.99]"
                        >
                            <span
                                className={cn(
                                    'shrink-0 rounded-md px-1.5 py-0.5 text-[11px] font-bold tabular-nums',
                                    item.late
                                        ? 'bg-red-600 text-white'
                                        : 'bg-sky-600 text-white',
                                )}
                            >
                                {item.slot}
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="block truncate text-[12.5px] font-semibold">
                                    {item.machine}
                                </span>
                                <span className="block text-[11.5px] break-words text-muted-foreground sm:truncate">
                                    {item.sheet}
                                    {item.interval ? ` · ${item.interval}` : ''}
                                    {item.closing ? (
                                        <span className="font-semibold text-red-700 dark:text-red-300">
                                            {` · terkunci ${item.deadline}`}
                                        </span>
                                    ) : (
                                        ` · batas ${item.deadline}`
                                    )}
                                </span>
                            </span>
                            <ChevronRight className="size-4 shrink-0 text-muted-foreground" />
                        </Link>
                    </li>
                ))}
            </ul>
            {more > 0 && (
                <p className="mt-1.5 text-[12px] opacity-80">
                    +{more} lembar lainnya —{' '}
                    <Link href={alert.url} className="font-semibold underline">
                        buka logsheet
                    </Link>
                </p>
            )}
        </div>
    );
}
