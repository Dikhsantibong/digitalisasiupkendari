import { router, usePage } from '@inertiajs/react';
import { OPERASI_MONTHS } from '@/components/operasi/filter-select';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';

/** Query keys that belong to one unit (a mesin, a day of its sheet, a pegawai …): dropped when the unit changes. */
const UNIT_SCOPED_KEYS = [
    'machine_id',
    'engine_id',
    'day',
    'lembar',
    'form',
    'employee_id',
];

type Filters = {
    unit_id?: number | string;
    month?: number | string;
    year?: number | string;
};

function numberOrNull(value: unknown): number | null {
    const parsed = Number(value);

    return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
}

/**
 * Super Admin phone shell (user, 2026-12-11): one Unit · Bulan · Tahun bar
 * above every input / jadwal / formulir page, so any unit and period can be
 * reviewed even though the page drops its own filters on a phone. It only
 * rewrites `unit_id`, `month` and `year` in the page URL.
 *
 * `periodWhenMonthly` (operator pages): Bulan / Tahun only when the page's
 * filters carry a month or year; date-based pages (Logsheet, Mutasi, Opname)
 * keep their own date picker and get the unit alone. A page without a
 * `unit_id` filter (Template Logsheet) gets no bar.
 */
export function ReviewPeriodBar({
    periodWhenMonthly = false,
}: { periodWhenMonthly?: boolean } = {}) {
    const page = usePage();
    const units = page.props.reviewUnits ?? [];
    const filters = ((page.props as { filters?: Filters }).filters ??
        {}) as Filters;
    const query = new URLSearchParams(
        typeof window === 'undefined' ? '' : window.location.search,
    );
    const now = new Date();
    const withPeriod =
        !periodWhenMonthly ||
        filters.month !== undefined ||
        filters.year !== undefined;

    const unitId =
        numberOrNull(query.get('unit_id')) ?? numberOrNull(filters.unit_id);
    const month =
        numberOrNull(query.get('month')) ??
        numberOrNull(filters.month) ??
        now.getMonth() + 1;
    const year =
        numberOrNull(query.get('year')) ??
        numberOrNull(filters.year) ??
        now.getFullYear();
    const years = Array.from({ length: 5 }, (_, i) => now.getFullYear() - 3 + i)
        .concat(year)
        .filter((value, index, list) => list.indexOf(value) === index)
        .sort((a, b) => a - b);

    if (
        units.length === 0 ||
        (periodWhenMonthly && filters.unit_id === undefined)
    ) {
        return null;
    }

    const visit = (changes: Record<string, number>, unitChanged: boolean) => {
        const next: Record<string, string> = {};
        query.forEach((value, key) => {
            if (unitChanged && UNIT_SCOPED_KEYS.includes(key)) {
                return;
            }

            if (!unitChanged && key === 'day') {
                return;
            }

            next[key] = value;
        });

        for (const [key, value] of Object.entries(changes)) {
            next[key] = String(value);
        }

        if (withPeriod) {
            next.month ??= String(month);
            next.year ??= String(year);
        }

        if (unitId !== null) {
            next.unit_id ??= String(unitId);
        }

        router.get(window.location.pathname, next, { preserveScroll: true });
    };

    return (
        <div
            className={cn(
                'sticky top-[calc(var(--impersonation-h,0px)+3.5rem)] z-20 grid gap-1.5 border-b border-border bg-background/95 px-3 py-2 backdrop-blur',
                withPeriod
                    ? 'grid-cols-[minmax(0,1fr)_auto_auto]'
                    : 'grid-cols-1',
            )}
            aria-label={withPeriod ? 'Unit & periode review' : 'Unit review'}
        >
            <Select
                value={unitId !== null ? String(unitId) : undefined}
                onValueChange={(value) =>
                    visit({ unit_id: Number(value) }, true)
                }
            >
                <SelectTrigger className="h-9 w-full min-w-0 text-[12.5px]">
                    <SelectValue placeholder="Pilih unit" />
                </SelectTrigger>
                <SelectContent position="popper">
                    {units.map((unit) => (
                        <SelectItem key={unit.id} value={String(unit.id)}>
                            {unit.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {withPeriod && (
                <>
                    <Select
                        value={String(month)}
                        onValueChange={(value) =>
                            visit({ month: Number(value) }, false)
                        }
                    >
                        <SelectTrigger className="h-9 w-[6.5rem] text-[12.5px]">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent position="popper">
                            {OPERASI_MONTHS.map((label, index) => (
                                <SelectItem
                                    key={label}
                                    value={String(index + 1)}
                                >
                                    {label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select
                        value={String(year)}
                        onValueChange={(value) =>
                            visit({ year: Number(value) }, false)
                        }
                    >
                        <SelectTrigger className="h-9 w-[4.75rem] text-[12.5px]">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent position="popper">
                            {years.map((value) => (
                                <SelectItem key={value} value={String(value)}>
                                    {value}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </>
            )}
        </div>
    );
}
