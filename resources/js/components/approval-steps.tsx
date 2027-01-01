import { Check, ChevronDown } from 'lucide-react';
import { useState } from 'react';
import { formatStamp } from '@/components/monitoring/shared';
import { cn } from '@/lib/utils';

/** One step of an approval as drawn: who holds it and where it stands. */
export type ApprovalRung = {
    key: string;
    caption: string;
    position: string;
    /** undefined = nobody is named at this rung (yet). */
    name: string | null | undefined;
    state: 'done' | 'current' | 'rejected' | 'waiting';
    status: string;
    note?: string | null;
};

/** A step as the approval inboxes send it. */
export type ApprovalStep = {
    /** 0 = signed by submitting the report itself (Laporan Project: the Koordinator). */
    sequence: number;
    caption: string;
    position: string;
    name: string | null;
    signed_at: string | null;
    current: boolean;
};

export function HolderName({ name }: { name: string | null }) {
    return (
        name ?? (
            <span className="text-destructive">
                Belum ada pegawai dengan jabatan ini
            </span>
        )
    );
}

/**
 * The rungs of an item waiting in an approval inbox. A chain that does not
 * start with its own submission step gets a "Diajukan Oleh" rung in front, as
 * on the document page.
 */
export function approvalRungs(
    item: {
        steps: ApprovalStep[];
        submitted_by?: string | null;
        submitted_position?: string | null;
        submitted_at?: string | null;
    },
    currentLabel = 'Giliran sekarang',
): ApprovalRung[] {
    const currentAt = item.steps.findIndex((step) => step.current);
    const rungs = item.steps.map((step, index): ApprovalRung => {
        const submission = step.sequence === 0;
        const base = {
            key: String(step.sequence),
            caption: step.caption,
            position: step.position,
        };

        if (step.signed_at) {
            return {
                ...base,
                name:
                    step.name ??
                    (submission ? item.submitted_by : null) ??
                    undefined,
                state: 'done',
                status: `${submission ? 'Diajukan' : 'Selesai'} · ${formatStamp(step.signed_at)}`,
            };
        }

        return {
            ...base,
            name: step.name,
            state: step.current ? 'current' : 'waiting',
            status: step.current
                ? currentLabel
                : index === currentAt + 1
                  ? 'Berikutnya'
                  : 'Menunggu giliran',
        };
    });

    if (
        item.submitted_by !== undefined &&
        !item.steps.some((step) => step.sequence === 0)
    ) {
        rungs.unshift({
            key: 'submission',
            caption: 'Diajukan Oleh',
            position: item.submitted_position ?? 'Pembuat laporan',
            name: item.submitted_by ?? undefined,
            state: 'done',
            status: `Diajukan · ${formatStamp(item.submitted_at ?? null)}`,
        });
    }

    return rungs;
}

/** "Tahap 2 dari 4": the rung whose turn it is. */
export function approvalStage(rungs: ApprovalRung[]): string {
    const at = rungs.findIndex((rung) => rung.state === 'current');

    return at === -1
        ? 'Semua tahap selesai'
        : `Tahap ${at + 1} dari ${rungs.length}`;
}

/** Tailwind only builds classes it can read, hence the full names. */
const LADDER_COLUMNS: Record<number, string> = {
    2: 'lg:grid-cols-2',
    3: 'lg:grid-cols-3',
    4: 'lg:grid-cols-4',
    5: 'lg:grid-cols-5',
};

/**
 * The steps of an approval, each with its jabatan, holder and state: a line
 * from left to right that fills the width on a desktop, from top to bottom on
 * a phone.
 */
export function ApprovalSteps({ rungs }: { rungs: ApprovalRung[] }) {
    return (
        <ol
            className={cn(
                'grid grid-cols-1',
                LADDER_COLUMNS[rungs.length] ?? 'lg:grid-cols-4',
            )}
        >
            {rungs.map((rung, index) => {
                const last = index === rungs.length - 1;

                return (
                    <li
                        key={rung.key}
                        aria-current={
                            rung.state === 'current' ? 'step' : undefined
                        }
                        className={cn(
                            'relative flex min-w-0 gap-3 text-xs lg:flex-col lg:gap-2 lg:pr-4',
                            !last && 'pb-4 lg:pb-0',
                        )}
                    >
                        {!last && (
                            <span
                                aria-hidden
                                className={cn(
                                    'absolute top-7 bottom-0 left-3.5 w-0.5 -translate-x-1/2 lg:top-3.5 lg:right-0 lg:bottom-auto lg:left-7 lg:h-0.5 lg:w-auto lg:translate-x-0 lg:-translate-y-1/2',
                                    rung.state === 'done'
                                        ? 'bg-emerald-600'
                                        : 'bg-border',
                                )}
                            />
                        )}
                        <span
                            className={cn(
                                'relative flex size-7 shrink-0 items-center justify-center rounded-full border-2 text-xs font-semibold',
                                rung.state === 'done' &&
                                    'border-emerald-600 bg-emerald-600 text-white',
                                rung.state === 'current' &&
                                    'border-primary bg-primary text-primary-foreground',
                                rung.state === 'rejected' &&
                                    'border-destructive bg-destructive text-white',
                                rung.state === 'waiting' &&
                                    'border-border bg-card text-muted-foreground',
                            )}
                        >
                            {rung.state === 'done' ? (
                                <Check className="size-4" />
                            ) : (
                                index + 1
                            )}
                        </span>
                        <div className="min-w-0 flex-1 break-words">
                            <div className="text-muted-foreground">
                                {rung.caption}
                            </div>
                            <div className="text-[13px] font-semibold">
                                {rung.position}
                            </div>
                            {rung.name !== undefined && (
                                <div>
                                    <HolderName name={rung.name} />
                                </div>
                            )}
                            <div
                                className={cn(
                                    'mt-0.5 font-medium',
                                    rung.state === 'done' &&
                                        'text-emerald-700 dark:text-emerald-400',
                                    rung.state === 'current' &&
                                        'mt-1 w-fit rounded-sm bg-primary/10 px-1.5 py-0.5 font-semibold text-primary',
                                    rung.state === 'rejected' &&
                                        'text-destructive',
                                    rung.state === 'waiting' &&
                                        'text-muted-foreground',
                                )}
                            >
                                {rung.status}
                            </div>
                            {rung.note && (
                                <div className="mt-0.5 text-muted-foreground">
                                    Catatan: {rung.note}
                                </div>
                            )}
                        </div>
                    </li>
                );
            })}
        </ol>
    );
}

/**
 * The steps inside a list of approvals. A phone shows whose turn it is and who
 * follows, so a long list stays short; every step opens on tap.
 */
export function ApprovalProcess({ rungs }: { rungs: ApprovalRung[] }) {
    const [open, setOpen] = useState(false);
    const at = rungs.findIndex((rung) => rung.state === 'current');
    const shown = at === -1 ? [] : rungs.slice(at, at + 2);

    return (
        <>
            <div className="hidden lg:block">
                <ApprovalSteps rungs={rungs} />
            </div>
            <div className="flex flex-col gap-3 lg:hidden">
                <div aria-hidden className="flex gap-1">
                    {rungs.map((rung) => (
                        <span
                            key={rung.key}
                            className={cn(
                                'h-1.5 flex-1 rounded-full',
                                rung.state === 'done'
                                    ? 'bg-emerald-600'
                                    : rung.state === 'current'
                                      ? 'bg-primary'
                                      : 'bg-border',
                            )}
                        />
                    ))}
                </div>
                {open ? (
                    <ApprovalSteps rungs={rungs} />
                ) : (
                    <dl className="grid grid-cols-2 gap-3 text-xs">
                        {shown.map((rung) => (
                            <div key={rung.key} className="min-w-0 break-words">
                                <dt
                                    className={cn(
                                        'font-medium',
                                        rung.state === 'current'
                                            ? 'text-primary'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {rung.status}
                                </dt>
                                <dd className="mt-0.5 text-[13px] font-semibold text-foreground">
                                    {rung.position}
                                </dd>
                                <dd>
                                    <HolderName name={rung.name ?? null} />
                                </dd>
                            </div>
                        ))}
                    </dl>
                )}
                <button
                    type="button"
                    aria-expanded={open}
                    onClick={() => setOpen(!open)}
                    className="-my-2 flex min-h-11 items-center gap-1 self-start text-[13px] font-medium text-primary"
                >
                    {open ? 'Ringkas tahap' : 'Lihat semua tahap'}
                    <ChevronDown
                        className={cn('size-4', open && 'rotate-180')}
                    />
                </button>
            </div>
        </>
    );
}
