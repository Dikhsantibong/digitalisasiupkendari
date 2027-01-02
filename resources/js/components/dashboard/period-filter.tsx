import { router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';

/** The period of the dashboard figures: one month, or a year per month (user, 2027-01-02). */
export type DashboardPeriod = {
    yearly: boolean;
    month: number;
    year: number;
    /** A month or year that is over; false for the running one. */
    closed: boolean;
    /** What the change of a KPI is measured against ("vs bulan lalu"). */
    compare: string;
    months: { value: number; label: string }[];
    years: number[];
    /** The running month: nothing later can be picked. */
    current: { month: number; year: number };
};

type Choice = Pick<DashboardPeriod, 'yearly' | 'month' | 'year'>;

const MODES = [
    { yearly: false, label: 'Per Bulan' },
    { yearly: true, label: 'Per Tahun' },
];

/** The running month is the dashboard without a query, so a saved link stays on "now". */
function queryOf(
    { yearly, month, year }: Choice,
    current: DashboardPeriod['current'],
) {
    if (yearly) {
        return { periode: 'tahun', year };
    }

    return month === current.month && year === current.year
        ? undefined
        : { month, year };
}

export function PeriodFilter({ period }: { period: DashboardPeriod }) {
    // Shown at once: the page answers only after it has read the inputs.
    const [picked, setPicked] = useState<Choice | null>(null);
    const shown = picked ?? period;
    const { current } = period;

    const pick = (patch: Partial<Choice>) => {
        const next = {
            yearly: shown.yearly,
            month: shown.month,
            year: shown.year,
            ...patch,
        };

        if (next.year === current.year && next.month > current.month) {
            next.month = current.month;
        }

        setPicked(next);
        router.get(
            dashboard({ query: queryOf(next, current) }).url,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => setPicked(null),
            },
        );
    };

    return (
        <div
            role="group"
            aria-label="Periode dashboard"
            className="flex flex-wrap items-center gap-2"
        >
            <div className="inline-flex h-9 items-center gap-1 rounded-md border border-border bg-muted/60 p-0.5">
                {MODES.map((mode) => (
                    <button
                        key={mode.label}
                        type="button"
                        aria-pressed={shown.yearly === mode.yearly}
                        onClick={() =>
                            shown.yearly !== mode.yearly &&
                            pick({ yearly: mode.yearly })
                        }
                        className={cn(
                            'h-full cursor-pointer rounded-[4px] px-3 text-[13px] font-medium whitespace-nowrap transition-colors',
                            shown.yearly === mode.yearly
                                ? 'bg-background text-foreground shadow-xs'
                                : 'text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {mode.label}
                    </button>
                ))}
            </div>
            {!shown.yearly && (
                <Select
                    value={String(shown.month)}
                    onValueChange={(value) => pick({ month: Number(value) })}
                >
                    <SelectTrigger aria-label="Bulan" className="h-9 w-36">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {period.months
                            .filter(
                                (month) =>
                                    shown.year < current.year ||
                                    month.value <= current.month,
                            )
                            .map((month) => (
                                <SelectItem
                                    key={month.value}
                                    value={String(month.value)}
                                >
                                    {month.label}
                                </SelectItem>
                            ))}
                    </SelectContent>
                </Select>
            )}
            <Select
                value={String(shown.year)}
                onValueChange={(value) => pick({ year: Number(value) })}
            >
                <SelectTrigger aria-label="Tahun" className="h-9 w-24">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {period.years.map((year) => (
                        <SelectItem key={year} value={String(year)}>
                            {year}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}
