import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, ChevronDown, FileClock, X } from 'lucide-react';
import { useState } from 'react';
import { useInMobileShell } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';

export type ReportSubmissionAlert = {
    /** The day (Y-m-d): a panel closed today is back tomorrow. */
    key: string;
    period_label: string;
    last_day: boolean;
    /** The words of Pengaturan Notifikasi; {jumlah} is filled in here. */
    title: string;
    message: string;
    mobile_title: string;
    reports: {
        module: string;
        label: string;
        unit_id: number;
        unit_name: string;
        status: 'belum' | 'draft' | 'ditolak';
        status_label: string;
        url: string;
    }[];
};

/** Whether the open page is that very report: it has the Ajukan button itself. */
function isOpen(
    report: ReportSubmissionAlert['reports'][number],
    pageUrl: string,
): boolean {
    const [path, query] = pageUrl.split('?');
    const unitId = new URLSearchParams(query).get('unit_id');

    return (
        report.url.split('?')[0] === path &&
        (unitId === null || unitId === String(report.unit_id))
    );
}

/**
 * From the last date of the month: the reports the Koordinator (Laporan
 * Project) or Staf still has to submit (user, 2026-12-29). A report leaves the
 * panel once it is submitted.
 */
export function ReportSubmissionBanner({
    className,
    full = false,
}: {
    className?: string;
    /** The whole card even in the phone shell (Beranda); other shell pages get one slim line. */
    full?: boolean;
} = {}) {
    const { props, url } = usePage();
    const inMobileShell = useInMobileShell();
    const alert = (props.reportSubmissionAlert ??
        null) as ReportSubmissionAlert | null;
    const [dismissedKey, setDismissedKey] = useState<string | null>(null);
    const [expanded, setExpanded] = useState(false);

    const reports = (alert?.reports ?? []).filter(
        (report) => !isOpen(report, url),
    );

    if (!alert || reports.length === 0) {
        return null;
    }

    // The list is part of the key: another account in the same tab, or a report
    // that is rejected later, shows the panel again.
    const storageKey = `report-submission-alert:${alert.key}:${alert.reports
        .map((r) => `${r.module}-${r.unit_id}-${r.status}`)
        .join()}`;
    let hidden = dismissedKey === storageKey;

    try {
        hidden ||= window.sessionStorage.getItem(storageKey) === '1';
    } catch {
        // Storage blocked: keep showing the panel.
    }

    if (hidden) {
        return null;
    }

    const dismiss = () => {
        try {
            window.sessionStorage.setItem(storageKey, '1');
        } catch {
            // Storage blocked: hidden until the next page load only.
        }

        setDismissedKey(storageKey);
    };

    const counted = (text: string) =>
        text.replaceAll('{jumlah}', String(reports.length));

    const list = (
        <ul className="divide-y divide-amber-300/60 dark:divide-amber-800">
            {reports.map((report) => (
                <li key={`${report.module}:${report.unit_id}`}>
                    <Link
                        href={report.url}
                        className="group flex min-h-11 items-center gap-2 py-1.5 sm:min-h-0"
                    >
                        <span className="min-w-0 flex-1 leading-snug">
                            <span className="font-medium group-hover:underline">
                                {report.label} · {report.unit_name}
                            </span>{' '}
                            <span className="opacity-80">
                                ({report.status_label})
                            </span>
                        </span>
                        <span className="inline-flex shrink-0 items-center gap-1 font-semibold">
                            Buka
                            <ArrowRight className="size-3.5" />
                        </span>
                    </Link>
                </li>
            ))}
        </ul>
    );

    const close = (
        <button
            type="button"
            onClick={dismiss}
            aria-label="Tutup pengingat pengajuan laporan"
            className="-mr-1 flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-lg opacity-70 hover:bg-amber-200/60 active:bg-amber-200/60 sm:size-6 sm:rounded dark:hover:bg-amber-900/60"
        >
            <X className="size-4" />
        </button>
    );

    // Phone shell page (user, 2026-12-22 "boros tempat"): one line; a tap lists the reports.
    if (inMobileShell && !full) {
        return (
            <div
                role="alert"
                className="mx-4 mt-3 rounded-xl border border-amber-300 bg-amber-50 px-3 text-[12.5px] text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100"
            >
                <div className="flex min-h-11 items-center gap-1">
                    <FileClock className="size-4 shrink-0 text-amber-700 dark:text-amber-300" />
                    <button
                        type="button"
                        onClick={() => setExpanded((value) => !value)}
                        aria-expanded={expanded}
                        className="flex min-h-11 min-w-0 flex-1 items-center gap-1.5 px-1.5 text-left font-medium"
                    >
                        <span className="truncate">
                            {counted(alert.mobile_title)}
                        </span>
                        <ChevronDown
                            className={cn(
                                'size-4 shrink-0 opacity-70 transition-transform',
                                expanded && 'rotate-180',
                            )}
                        />
                    </button>
                    {close}
                </div>
                {expanded && <div className="pb-1.5">{list}</div>}
            </div>
        );
    }

    return (
        <div
            role="alert"
            className={cn(
                'mx-4 mt-3 flex items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-3 text-[13px] text-amber-950 sm:rounded-md sm:px-3 sm:py-2.5 md:mx-6 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100',
                className,
            )}
        >
            <FileClock className="mt-0.5 size-4 shrink-0 text-amber-700 dark:text-amber-300" />
            <div className="min-w-0 flex-1">
                <div className="flex items-start gap-2">
                    <div className="min-w-0 flex-1">
                        <p className="leading-snug font-semibold">
                            {counted(alert.title)}
                        </p>
                        <p className="mt-0.5 leading-snug whitespace-pre-line opacity-90">
                            {counted(alert.message)}
                        </p>
                    </div>
                    {close}
                </div>
                <div className="mt-1">{list}</div>
            </div>
        </div>
    );
}
