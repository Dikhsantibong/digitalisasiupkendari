import { ChevronDown, ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { cn } from '@/lib/utils';

export type StripItem = {
    key: string;
    /** Big text, e.g. the date number or "M1". */
    label: string;
    /** Small text above, e.g. the day name. */
    sub?: string | null;
    /** Weekend / holiday. */
    isRed?: boolean;
    /** Shows a dot when the item already has data. */
    done?: boolean;
};

/**
 * Date (or week / column) picker of the phone input layouts.
 *
 * User (2026-12-22): the input is the focus, the date is rarely changed — so
 * this is one slim row "‹ Sel, 22 ›" (step to the previous / next item); a
 * tap on the date unfolds the full scrolling strip to jump further, and
 * folds it again once one is picked.
 */
export function DayStrip({
    items,
    value,
    onChange,
}: {
    items: StripItem[];
    value: string;
    onChange: (key: string) => void;
}) {
    const [open, setOpen] = useState(false);
    const selectedRef = useRef<HTMLButtonElement>(null);
    const index = items.findIndex((item) => item.key === value);
    const current = index >= 0 ? items[index] : undefined;
    const previous = index > 0 ? items[index - 1] : undefined;
    const next =
        index >= 0 && index < items.length - 1 ? items[index + 1] : undefined;

    useEffect(() => {
        if (open) {
            selectedRef.current?.scrollIntoView({
                inline: 'center',
                block: 'nearest',
            });
        }
    }, [open, value]);

    const step =
        'flex size-9 shrink-0 items-center justify-center rounded-lg text-muted-foreground transition active:bg-muted disabled:opacity-30';

    return (
        <div className="flex flex-col gap-2">
            <div className="flex items-center gap-1 rounded-xl border border-border bg-card p-1">
                <button
                    type="button"
                    className={step}
                    disabled={!previous}
                    onClick={() => previous && onChange(previous.key)}
                    aria-label={
                        previous
                            ? `Sebelumnya: ${previous.sub ? `${previous.sub}, ` : ''}${previous.label}`
                            : 'Sebelumnya'
                    }
                >
                    <ChevronLeft className="size-5" />
                </button>
                <button
                    type="button"
                    onClick={() => setOpen((shown) => !shown)}
                    aria-expanded={open}
                    className="flex min-w-0 flex-1 items-center justify-center gap-1.5 rounded-lg py-1.5 transition active:bg-muted"
                >
                    <span
                        className={cn(
                            'truncate text-[14px] font-semibold tabular-nums',
                            current?.isRed
                                ? 'text-red-600 dark:text-red-400'
                                : 'text-foreground',
                        )}
                    >
                        {current
                            ? `${current.sub ? `${current.sub}, ` : ''}${current.label}`
                            : 'Pilih'}
                    </span>
                    {current?.done && (
                        <span
                            className="size-1.5 shrink-0 rounded-full bg-emerald-500"
                            title="Sudah terisi"
                        />
                    )}
                    <ChevronDown
                        className={cn(
                            'size-4 shrink-0 text-muted-foreground transition-transform',
                            open && 'rotate-180',
                        )}
                    />
                </button>
                <button
                    type="button"
                    className={step}
                    disabled={!next}
                    onClick={() => next && onChange(next.key)}
                    aria-label={
                        next
                            ? `Berikutnya: ${next.sub ? `${next.sub}, ` : ''}${next.label}`
                            : 'Berikutnya'
                    }
                >
                    <ChevronRight className="size-5" />
                </button>
            </div>

            {open && (
                <div className="flex snap-x gap-1.5 overflow-x-auto pb-1">
                    {items.map((item) => {
                        const selected = item.key === value;

                        return (
                            <button
                                key={item.key}
                                ref={selected ? selectedRef : undefined}
                                type="button"
                                onClick={() => {
                                    onChange(item.key);
                                    setOpen(false);
                                }}
                                className={cn(
                                    'flex min-w-11 shrink-0 snap-center flex-col items-center gap-0.5 rounded-lg border px-1.5 py-1.5 transition',
                                    selected
                                        ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                                        : item.isRed
                                          ? 'border-red-200 bg-red-50 text-red-700 dark:border-red-500/40 dark:bg-red-500/10 dark:text-red-300'
                                          : 'border-border bg-card text-foreground',
                                )}
                            >
                                {item.sub && (
                                    <span className="text-[10px] font-medium opacity-80">
                                        {item.sub}
                                    </span>
                                )}
                                <span className="text-[14px] leading-none font-bold tabular-nums">
                                    {item.label}
                                </span>
                                <span
                                    className={cn(
                                        'size-1.5 rounded-full',
                                        item.done
                                            ? selected
                                                ? 'bg-white'
                                                : 'bg-emerald-500'
                                            : 'bg-transparent',
                                    )}
                                />
                            </button>
                        );
                    })}
                </div>
            )}
        </div>
    );
}
