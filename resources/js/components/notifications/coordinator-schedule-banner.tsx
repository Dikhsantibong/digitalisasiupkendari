import { Link, router, usePage } from '@inertiajs/react';
import { CalendarX2, ChevronDown, ExternalLink, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useInMobileShell } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';

export type CoordinatorScheduleAlert = {
    period_key: string;
    period_label: string;
    total_missing: number;
    title: string;
    message: string;
    groups: {
        unit_id: number;
        unit_name: string;
        module: string;
        module_label: string;
        missing_count: number;
        total_schedules: number;
        missing_schedules: {
            key: string;
            label: string;
            url: string | null;
        }[];
    }[];
};

const REFRESH_MS = 5 * 60 * 1000;
const INLINE_LINK_LIMIT = 6;

/**
 * Banner pengingat di seluruh halaman untuk akun Koordinator yang masih
 * memiliki jadwal bulanan kosong pada periode berjalan.
 */
export function CoordinatorScheduleBanner({
    className,
    full = false,
}: {
    className?: string;
    /** The whole card even in the phone shell (Beranda); other shell pages get one slim line. */
    full?: boolean;
} = {}) {
    const { props } = usePage();
    const inMobileShell = useInMobileShell();
    const alert = (props.coordinatorScheduleAlert ??
        null) as CoordinatorScheduleAlert | null;
    const [dismissedKey, setDismissedKey] = useState<string | null>(null);
    const [expanded, setExpanded] = useState(false);

    useEffect(() => {
        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                router.reload({ only: ['coordinatorScheduleAlert'] });
            }
        }, REFRESH_MS);

        return () => window.clearInterval(timer);
    }, []);

    if (!alert || alert.groups.length === 0) {
        return null;
    }

    const storageKey = `coordinator-schedule-alert:${alert.period_key}:${alert.total_missing}`;
    let hidden = dismissedKey === storageKey;

    try {
        hidden ||= window.sessionStorage.getItem(storageKey) === '1';
    } catch {
        // Storage blocked: tetap tampilkan banner.
    }

    if (hidden) {
        return null;
    }

    const dismiss = () => {
        try {
            window.sessionStorage.setItem(storageKey, '1');
        } catch {
            // Storage blocked: sembunyikan di memori sesi ini saja.
        }

        setDismissedKey(storageKey);
    };

    const allLinks = alert.groups.flatMap((group) =>
        group.missing_schedules.map((sched) => ({
            id: `${group.unit_id}:${group.module}:${sched.key}`,
            label:
                alert.groups.length > 1
                    ? `${sched.label} · ${group.unit_name}`
                    : sched.label,
            url: sched.url,
        })),
    );
    const shownLinks = expanded
        ? allLinks
        : allLinks.slice(0, INLINE_LINK_LIMIT);
    const remainingCount = allLinks.length - shownLinks.length;

    const chip = (item: (typeof allLinks)[number]) =>
        item.url ? (
            <Link
                key={item.id}
                href={item.url}
                className="inline-flex items-center gap-1 rounded border border-amber-300 bg-white/80 px-2 py-1 text-[11.5px] font-medium text-amber-950 transition hover:bg-white dark:border-amber-700 dark:bg-amber-900/40 dark:text-amber-100 dark:hover:bg-amber-900/70"
            >
                {item.label}
                <ExternalLink className="size-2.5 opacity-70" />
            </Link>
        ) : (
            <span
                key={item.id}
                className="inline-flex items-center rounded border border-amber-300/70 bg-white/60 px-2 py-1 text-[11.5px] text-amber-900"
            >
                {item.label}
            </span>
        );

    // Phone shell page (user, 2026-12-22 "boros tempat"): one line; a tap lists the schedules.
    if (inMobileShell && !full) {
        return (
            <div
                role="alert"
                className="mx-4 mt-3 rounded-xl border border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100"
            >
                <div className="flex min-h-11 items-center gap-1 pr-1 pl-3">
                    <CalendarX2 className="size-4 shrink-0 text-amber-700 dark:text-amber-300" />
                    <button
                        type="button"
                        onClick={() => setExpanded((value) => !value)}
                        aria-expanded={expanded}
                        className="flex min-h-11 min-w-0 flex-1 items-center gap-1.5 px-1.5 text-left text-[12.5px] font-medium"
                    >
                        <span className="truncate">
                            {alert.total_missing} jadwal {alert.period_label}{' '}
                            belum diinput
                        </span>
                        <ChevronDown
                            className={cn(
                                'size-4 shrink-0 opacity-70 transition-transform',
                                expanded && 'rotate-180',
                            )}
                        />
                    </button>
                    <button
                        type="button"
                        onClick={dismiss}
                        aria-label="Tutup pengingat jadwal koordinator"
                        className="flex size-9 shrink-0 items-center justify-center rounded-lg text-amber-800/70 active:bg-amber-200/60 dark:text-amber-200/70"
                    >
                        <X className="size-4" />
                    </button>
                </div>
                {expanded && (
                    <div className="flex flex-wrap gap-1.5 px-3 pb-3">
                        {allLinks.map(chip)}
                    </div>
                )}
            </div>
        );
    }

    return (
        <div
            role="alert"
            className={cn(
                'mx-4 mt-3 flex flex-col gap-2.5 rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-3 text-[13px] text-amber-950 shadow-xs sm:rounded-md sm:px-3.5 sm:py-2.5 md:mx-6 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100',
                className,
            )}
        >
            <div className="flex items-start gap-3">
                <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-amber-200/80 text-amber-800 dark:bg-amber-900/60 dark:text-amber-200">
                    <CalendarX2 className="size-4" />
                </span>
                <div className="min-w-0 flex-1">
                    <div className="flex items-start justify-between gap-2">
                        <p className="leading-snug font-semibold">
                            {alert.title}
                        </p>
                        <button
                            type="button"
                            onClick={dismiss}
                            aria-label="Tutup pengingat jadwal koordinator"
                            className="shrink-0 cursor-pointer rounded p-1 text-amber-800/70 transition hover:bg-amber-200/60 hover:text-amber-950 dark:text-amber-200/70 dark:hover:bg-amber-900/60"
                        >
                            <X className="size-3.5" />
                        </button>
                    </div>
                    <p className="mt-0.5 text-[12px] text-amber-900/90 dark:text-amber-100/80">
                        {alert.message}
                    </p>
                    <div className="mt-2 flex flex-wrap items-center gap-1.5">
                        {shownLinks.map((item) =>
                            item.url ? (
                                <Link
                                    key={item.id}
                                    href={item.url}
                                    className="inline-flex items-center gap-1 rounded border border-amber-300 bg-white/80 px-2 py-0.5 text-[11px] font-medium text-amber-950 transition hover:bg-white dark:border-amber-700 dark:bg-amber-900/40 dark:text-amber-100 dark:hover:bg-amber-900/70"
                                >
                                    {item.label}
                                    <ExternalLink className="size-2.5 opacity-70" />
                                </Link>
                            ) : (
                                <span
                                    key={item.id}
                                    className="inline-flex items-center rounded border border-amber-300/70 bg-white/60 px-2 py-0.5 text-[11px] text-amber-900"
                                >
                                    {item.label}
                                </span>
                            ),
                        )}
                        {remainingCount > 0 && (
                            <button
                                type="button"
                                onClick={() => setExpanded(true)}
                                className="cursor-pointer rounded border border-dashed border-amber-400 px-2 py-0.5 text-[11px] font-medium text-amber-900 hover:bg-amber-100/70 dark:border-amber-700 dark:text-amber-200"
                            >
                                +{remainingCount} jadwal lainnya
                            </button>
                        )}
                        {expanded && allLinks.length > INLINE_LINK_LIMIT && (
                            <button
                                type="button"
                                onClick={() => setExpanded(false)}
                                className="cursor-pointer rounded px-2 py-0.5 text-[11px] font-medium text-amber-800 underline dark:text-amber-200"
                            >
                                Ringkas
                            </button>
                        )}
                    </div>
                </div>
            </div>
        </div>
    );
}
