import { Link, router, usePage } from '@inertiajs/react';
import { Handshake, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { cn } from '@/lib/utils';

type MutasiAlert = {
    unit_id: number;
    tanggal: string;
    shift: string;
    shift_label: string;
    ends_at: string;
    late: boolean;
    saved: boolean;
    title: string;
    message: string;
    url: string;
};

/** Re-check every 5 minutes so the panel appears an hour before the shift ends on a page left open. */
const REFRESH_MS = 5 * 60 * 1000;

/**
 * Handover reminder for every operator on the shift (user, 2026-12-11 / 2026-12-21): from one hour before the Jadwal
 * Shift ends, hand over the Lembar Mutasi of that shift — until "Serahkan" is
 * done. Computed by the server (MutasiHandoverReminders::pendingFor → prop
 * `mutasiAlert`); hidden on the Lembar Mutasi page itself. "Tutup" hides it
 * for this browser session only.
 */
export function MutasiAlertBanner({ className }: { className?: string } = {}) {
    const { props, component } = usePage();
    const alert = (props.mutasiAlert ?? null) as MutasiAlert | null;
    const [dismissed, setDismissed] = useState<string | null>(null);

    useEffect(() => {
        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                router.reload({ only: ['mutasiAlert'] });
            }
        }, REFRESH_MS);

        return () => window.clearInterval(timer);
    }, []);

    if (!alert || component === 'operator/mutasi/index') {
        return null;
    }

    const key = `mutasi-alert:${alert.unit_id}:${alert.tanggal}:${alert.shift}:${alert.late ? 'late' : 'soon'}`;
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

    return (
        <div
            role="alert"
            className={cn(
                'mx-4 mt-3 flex flex-col gap-2.5 rounded-xl border px-3.5 py-3 text-[13px] shadow-xs sm:flex-row sm:items-center sm:gap-3 sm:rounded-md sm:px-3 sm:py-2.5 md:mx-6',
                alert.late
                    ? 'border-red-300 bg-red-50 text-red-950 dark:border-red-800 dark:bg-red-950/40 dark:text-red-100'
                    : 'border-violet-300 bg-violet-50 text-violet-950 dark:border-violet-800 dark:bg-violet-950/40 dark:text-violet-100',
                className,
            )}
        >
            <div className="flex items-start gap-3 sm:min-w-0 sm:flex-1">
                <span
                    className={cn(
                        'flex size-8 shrink-0 items-center justify-center rounded-lg',
                        alert.late
                            ? 'bg-red-500/15 text-red-700 dark:text-red-200'
                            : 'bg-violet-500/15 text-violet-700 dark:text-violet-200',
                    )}
                >
                    <Handshake className="size-4" />
                </span>
                <div className="min-w-0 flex-1">
                    <p className="leading-snug font-semibold">{alert.title}</p>
                    <p className="mt-0.5 leading-snug opacity-90">
                        {alert.message}
                    </p>
                </div>
                <button
                    type="button"
                    onClick={dismiss}
                    className="-mt-0.5 -mr-1 shrink-0 rounded-md p-1 opacity-70 hover:opacity-100 sm:hidden"
                    aria-label="Tutup pengingat lembar mutasi"
                >
                    <X className="size-4" />
                </button>
            </div>
            <div className="flex items-center gap-2 sm:shrink-0">
                <Link
                    href={alert.url}
                    className="inline-flex w-full items-center justify-center gap-1.5 rounded-lg bg-primary px-3.5 py-2 text-[12.5px] font-semibold text-primary-foreground shadow-xs hover:bg-primary/90 active:scale-[0.99] sm:w-auto sm:rounded-md sm:px-3 sm:py-1.5 sm:text-[12px]"
                >
                    <Handshake className="size-3.5 sm:hidden" />
                    {alert.saved
                        ? 'Serahkan Lembar Mutasi'
                        : 'Isi Lembar Mutasi'}
                </Link>
                <button
                    type="button"
                    onClick={dismiss}
                    className="hidden shrink-0 rounded-md p-1 opacity-70 hover:opacity-100 sm:inline-flex"
                    aria-label="Tutup pengingat lembar mutasi"
                >
                    <X className="size-4" />
                </button>
            </div>
        </div>
    );
}
