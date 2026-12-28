import { ChevronLeft, ChevronRight } from 'lucide-react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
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
 * Date (or week / column) picker of the phone input layouts: one slim row
 * "‹ Sel, 22 ›" that steps to the previous / next item; a tap on the date
 * opens the plain dropdown list to jump further.
 *
 * User (2026-12-22, 2026-12-28): the input is the focus and the date is rarely
 * changed, so no panel of day tiles, not even unfolded.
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
    const index = items.findIndex((item) => item.key === value);
    const current = index >= 0 ? items[index] : undefined;
    const previous = index > 0 ? items[index - 1] : undefined;
    const next =
        index >= 0 && index < items.length - 1 ? items[index + 1] : undefined;

    const step =
        'flex size-9 shrink-0 items-center justify-center rounded-lg text-muted-foreground transition active:bg-muted disabled:opacity-30';

    return (
        <div className="flex items-center gap-1 rounded-xl border border-border bg-card p-1">
            <button
                type="button"
                className={step}
                disabled={!previous}
                onClick={() => previous && onChange(previous.key)}
                aria-label={
                    previous
                        ? `Sebelumnya: ${stripText(previous)}`
                        : 'Sebelumnya'
                }
            >
                <ChevronLeft className="size-5" />
            </button>
            <Select
                value={current?.key ?? ''}
                onValueChange={(key) => key && onChange(key)}
            >
                <SelectTrigger
                    aria-label="Pilih tanggal"
                    className="h-9 min-w-0 flex-1 justify-center gap-1.5 rounded-lg border-0 px-2 text-[14px] font-semibold shadow-none active:bg-muted dark:bg-transparent"
                >
                    <SelectValue placeholder="Pilih" />
                </SelectTrigger>
                <SelectContent>
                    {items.map((item) => (
                        <SelectItem
                            key={item.key}
                            value={item.key}
                            className="py-2.5"
                        >
                            <span
                                className={cn(
                                    'truncate tabular-nums',
                                    item.isRed &&
                                        'text-red-600 dark:text-red-400',
                                )}
                            >
                                {stripText(item)}
                            </span>
                            {item.done && (
                                <span
                                    className="size-1.5 shrink-0 rounded-full bg-emerald-500"
                                    title="Sudah terisi"
                                />
                            )}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <button
                type="button"
                className={step}
                disabled={!next}
                onClick={() => next && onChange(next.key)}
                aria-label={
                    next ? `Berikutnya: ${stripText(next)}` : 'Berikutnya'
                }
            >
                <ChevronRight className="size-5" />
            </button>
        </div>
    );
}

const stripText = (item: StripItem) =>
    item.sub ? `${item.sub}, ${item.label}` : item.label;
