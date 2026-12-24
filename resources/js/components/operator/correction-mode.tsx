import { router } from '@inertiajs/react';
import { Lock, LockOpen } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import logsheet from '@/routes/operator/logsheet';

/** Mode koreksi of the logsheet, opened by the Super Admin for every unit at once (user, 2026-12-24). */
export type CorrectionMode = {
    open: boolean;
    opened_by: string | null;
    /** WITA, "24/12/2026 15:10". */
    opened_at: string | null;
    /** The Super Admin: opens and closes it. */
    can_toggle: boolean;
};

export const CORRECTION_CLOSED: CorrectionMode = {
    open: false,
    opened_by: null,
    opened_at: null,
    can_toggle: false,
};

/** Opens or closes mode koreksi for every unit; what is typed on the page stays. */
export function useCorrectionToggle(mode: CorrectionMode) {
    const [toggling, setToggling] = useState(false);

    const toggle = () =>
        router.put(
            logsheet.correction().url,
            { open: !mode.open },
            {
                preserveScroll: true,
                onStart: () => setToggling(true),
                onFinish: () => setToggling(false),
            },
        );

    return { toggle, toggling };
}

/** Says that mode koreksi is open, since when, and what it lets this account do. */
export function CorrectionNotice({
    mode,
    fills,
    withAction = false,
}: {
    mode: CorrectionMode;
    /** An operator: the account that types the hours itself. */
    fills: boolean;
    withAction?: boolean;
}) {
    const { toggle, toggling } = useCorrectionToggle(mode);

    if (!mode.open) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-[12.5px] text-amber-800 dark:text-amber-300">
            <span className="flex min-w-0 flex-1 items-center gap-2">
                <LockOpen className="size-4 shrink-0" />
                <span>
                    <b>Mode koreksi terbuka untuk semua unit</b>
                    {mode.opened_at && ` sejak ${mode.opened_at} WITA`}
                    {mode.opened_by && ` (${mode.opened_by})`}.{' '}
                    {fills
                        ? 'Jam yang sudah terkunci bisa Anda isi dan ubah.'
                        : 'Operator bisa mengisi dan mengubah jam yang sudah terkunci.'}
                </span>
            </span>
            {withAction && mode.can_toggle && (
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    className="gap-1.5"
                    disabled={toggling}
                    onClick={toggle}
                >
                    <Lock className="size-3.5" />
                    Tutup Mode Koreksi
                </Button>
            )}
        </div>
    );
}
