import { router } from '@inertiajs/react';
import { BadgeCheck, Clock3 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

export type LogsheetDailyReviewStatus = {
    applies: boolean;
    koordinator: { name: string; at: string } | null;
    tl: { name: string; at: string } | null;
    can_review: boolean;
    stage: 'koordinator' | 'tl' | null;
    /** "TL Ophar" on a unit led by a TL Ophar (PLTD Langara), user 2026-12-22. */
    tl_label?: string;
    review_url: string;
};

function Mark({
    label,
    mark,
}: {
    label: string;
    mark: { name: string; at: string } | null;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-md border px-2 py-1 text-[12px]',
                mark
                    ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-800 dark:text-emerald-200'
                    : 'border-border bg-muted/40 text-muted-foreground',
            )}
        >
            {mark ? (
                <BadgeCheck className="size-3.5 shrink-0" />
            ) : (
                <Clock3 className="size-3.5 shrink-0" />
            )}
            <span>
                <b>{label}</b>
                {mark ? ` — ${mark.name} · ${mark.at}` : ' — belum direview'}
            </span>
        </span>
    );
}

/**
 * Daily Logsheet Operator review (user, 2026-12-11): the marks of the
 * Koordinator Operasi and the TL Operasi for the unit-day on the sheet, and the
 * "Tandai Sudah Direview" button for the reviewer whose turn it is.
 */
export function LogsheetDailyReview({
    review,
    unitId,
    logDate,
    unitName,
}: {
    review: LogsheetDailyReviewStatus | null | undefined;
    unitId: number;
    logDate: string;
    /** Names the unit being reviewed, when the page lists several. */
    unitName?: string | null;
}) {
    const [busy, setBusy] = useState(false);

    if (!review || !review.applies) {
        return null;
    }

    const tlLabel = review.tl_label ?? 'TL Operasi';
    const stageLabel =
        review.stage === 'koordinator' ? 'Koordinator Operasi' : tlLabel;

    const submit = () => {
        setBusy(true);
        router.post(
            review.review_url,
            { unit_id: unitId, log_date: logDate },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    };

    return (
        <div className="flex flex-col gap-2 rounded-md border border-border bg-card px-3 py-2 sm:flex-row sm:items-center">
            <div className="flex min-w-0 flex-1 flex-wrap items-center gap-1.5">
                <span className="mr-1 text-[12px] font-semibold text-foreground">
                    Review harian{unitName ? ` ${unitName}` : ''}:
                </span>
                <Mark label="Koordinator Operasi" mark={review.koordinator} />
                <Mark label={tlLabel} mark={review.tl} />
            </div>
            {review.can_review && review.stage && (
                <Button
                    size="sm"
                    onClick={submit}
                    disabled={busy}
                    className="h-8 gap-1.5 text-xs"
                >
                    <BadgeCheck className="size-3.5" />
                    {busy
                        ? 'Menyimpan…'
                        : `Tandai Sudah Direview (${stageLabel})`}
                </Button>
            )}
        </div>
    );
}
