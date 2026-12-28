import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, ChevronRight, UserRoundPen } from 'lucide-react';
import { useInMobileShell } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';

export type ProfileAlert = {
    filled: number;
    total: number;
    missing: string[];
    url: string;
};

const SHOWN_LABELS = 4;

/**
 * Panel "Lengkapi profil" on every page for whoever still has empty data in
 * Master Pegawai. It cannot be closed (user, 2026-12-28: "wajib"): it leaves
 * once the server finds nothing missing.
 */
export function ProfileCompletionBanner({
    className,
    full = false,
}: {
    className?: string;
    /** The whole card even in the phone shell (Beranda); other shell pages get one slim line. */
    full?: boolean;
} = {}) {
    const { props, component } = usePage();
    const inMobileShell = useInMobileShell();
    const alert = (props.profileAlert ?? null) as ProfileAlert | null;

    // The profile page says it in its own card.
    if (!alert || component === 'settings/profile') {
        return null;
    }

    const left = alert.missing.length;

    if (inMobileShell && !full) {
        return (
            <Link
                href={alert.url}
                className="mx-4 mt-3 flex min-h-11 items-center gap-2.5 rounded-xl border border-amber-300 bg-amber-50 px-3 text-[12.5px] font-medium text-amber-950 active:bg-amber-100 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100"
            >
                <UserRoundPen className="size-4 shrink-0 text-amber-700 dark:text-amber-300" />
                <span className="min-w-0 flex-1 truncate">
                    Lengkapi profil Anda: {left} data belum diisi
                </span>
                <ChevronRight className="size-4 shrink-0 opacity-70" />
            </Link>
        );
    }

    const labels = alert.missing.slice(0, SHOWN_LABELS).join(', ');
    const more =
        left > SHOWN_LABELS ? `, dan ${left - SHOWN_LABELS} lainnya` : '';

    return (
        <div
            role="status"
            className={cn(
                'mx-4 mt-3 flex flex-col gap-2.5 rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-3 text-[13px] text-amber-950 shadow-xs sm:flex-row sm:items-center sm:gap-3 sm:rounded-md sm:px-3 sm:py-2.5 md:mx-6 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100',
                className,
            )}
        >
            <div className="flex items-start gap-3 sm:min-w-0 sm:flex-1">
                <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-amber-500/15 text-amber-800 sm:mt-0.5 sm:size-auto sm:rounded-none sm:bg-transparent dark:text-amber-200">
                    <UserRoundPen className="size-4 shrink-0" />
                </span>
                <div className="min-w-0 flex-1">
                    <p className="leading-snug font-semibold">
                        Wajib: lengkapi profil Anda ({alert.filled} dari{' '}
                        {alert.total} data terisi)
                    </p>
                    <p className="mt-0.5 leading-snug opacity-90">
                        Belum diisi: {labels}
                        {more}. Pemberitahuan ini hilang setelah semua data
                        terisi.
                    </p>
                </div>
            </div>
            <Link
                href={alert.url}
                className="inline-flex w-full items-center justify-center gap-1.5 rounded-lg bg-primary px-3.5 py-2 text-[12.5px] font-semibold text-primary-foreground shadow-xs hover:bg-primary/90 active:scale-[0.99] sm:w-auto sm:shrink-0 sm:rounded-md sm:px-3 sm:py-1.5 sm:text-[12px]"
            >
                Lengkapi Profil
                <ArrowRight className="size-3.5" />
            </Link>
        </div>
    );
}
