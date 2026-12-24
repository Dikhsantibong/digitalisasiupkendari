import { Link, router } from '@inertiajs/react';
import { ArrowLeft, ChevronLeft, ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { EmptyState } from '@/components/empty-state';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { monthLabel } from '@/lib/month-list';
import { cn } from '@/lib/utils';
import type { IdName } from '@/types';

/** Years to pick from: the last five, next year, and the one opened. */
const yearsFor = (selected: number) => {
    const now = new Date().getFullYear();

    return [
        ...new Set([
            ...Array.from({ length: 6 }, (_, i) => now - 4 + i),
            selected,
        ]),
    ].sort((a, b) => a - b);
};

export type MonthListStatus<T extends string> = {
    value: T;
    label: string;
    count: number;
};

/**
 * The filter card of a desktop month list (user, 2026-12-23): unit, month,
 * year, and the status buttons that narrow the rows.
 */
export function MonthListFilter<T extends string>({
    unitLabel = 'Unit',
    units,
    unitId,
    bulan,
    onUnit,
    onBulan,
    statuses,
    status,
    onStatus,
}: {
    unitLabel?: string;
    units: IdName[];
    unitId: number;
    bulan: string;
    onUnit: (id: number) => void;
    onBulan: (bulan: string) => void;
    statuses: MonthListStatus<T>[];
    status: T;
    onStatus: (status: T) => void;
}) {
    const [year, month] = bulan.split('-');

    return (
        <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
            <OperasiSelect
                label={unitLabel}
                value={String(unitId)}
                onChange={(value) => onUnit(Number(value))}
                options={units.map((u) => ({
                    value: String(u.id),
                    label: u.name,
                }))}
                className="w-56"
            />
            <OperasiSelect
                label="Bulan"
                value={String(Number(month))}
                onChange={(value) =>
                    onBulan(`${year}-${value.padStart(2, '0')}`)
                }
                options={OPERASI_MONTHS.map((label, index) => ({
                    value: String(index + 1),
                    label,
                }))}
                className="w-36"
            />
            <OperasiSelect
                label="Tahun"
                value={year}
                onChange={(value) => onBulan(`${value}-${month}`)}
                options={yearsFor(Number(year)).map((y) => ({
                    value: String(y),
                    label: String(y),
                }))}
                className="w-24"
            />
            <div
                role="group"
                aria-label="Saring status"
                className="ml-auto flex flex-wrap gap-1.5"
            >
                {statuses.map((option) => (
                    <Button
                        key={option.value}
                        type="button"
                        size="sm"
                        variant={
                            option.value === status ? 'default' : 'outline'
                        }
                        aria-pressed={option.value === status}
                        onClick={() => onStatus(option.value)}
                    >
                        {option.label}
                        <span className="tabular-nums opacity-70">
                            {option.count}
                        </span>
                    </Button>
                ))}
            </div>
        </div>
    );
}

/** The bordered table of a month list, or what to say when no row is left. */
export function MonthListTable({
    head,
    foot,
    empty,
    children,
}: {
    head: ReactNode;
    foot?: ReactNode;
    /** Shown instead of the table when there is no row. */
    empty: string | null;
    children: ReactNode;
}) {
    return (
        <div className="overflow-hidden rounded-md border border-border bg-card">
            {empty !== null ? (
                <EmptyState title={empty} />
            ) : (
                <Table>
                    <TableHeader>
                        <TableRow>{head}</TableRow>
                    </TableHeader>
                    <TableBody>{children}</TableBody>
                    {foot}
                </Table>
            )}
        </div>
    );
}

/** One row: a click anywhere opens its sheet, like its Detail button. */
export function MonthListRow({
    href,
    muted = false,
    children,
}: {
    /** The row's sheet; null = nothing to open. */
    href: string | null;
    muted?: boolean;
    children: ReactNode;
}) {
    return (
        <TableRow
            onClick={(event) => {
                if (
                    href !== null &&
                    !(event.target as HTMLElement).closest('a, button')
                ) {
                    router.visit(href);
                }
            }}
            className={cn(
                href !== null && 'cursor-pointer',
                muted && '[&_td]:text-muted-foreground',
            )}
        >
            {children}
        </TableRow>
    );
}

/** The Aksi column, kept in view while a wide table scrolls sideways. */
export function ActionHead() {
    return (
        <TableHead className="sticky right-0 bg-secondary text-right">
            Aksi
        </TableHead>
    );
}

export function ActionCell({ children }: { children?: ReactNode }) {
    return (
        <TableCell className="sticky right-0 bg-card">
            <div className="flex justify-end gap-1.5">{children}</div>
        </TableCell>
    );
}

export function OpenSheetButton({
    href,
    label = 'Detail',
}: {
    href: string;
    label?: string;
}) {
    return (
        <Button asChild size="sm" variant="outline">
            <Link href={href}>{label}</Link>
        </Button>
    );
}

/**
 * On one sheet opened from the list: back to the month's list, and straight to
 * the sheet before / after it.
 */
export function SheetNav({
    bulan,
    onBack,
    onPrevious,
    onNext,
    stepLabel = 'Hari',
}: {
    bulan: string;
    onBack: () => void;
    /** Null = there is nothing before it. */
    onPrevious: (() => void) | null;
    /** Null = the sheet is the latest one. */
    onNext: (() => void) | null;
    stepLabel?: string;
}) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-2">
            <Button variant="outline" size="sm" onClick={onBack}>
                <ArrowLeft className="size-4" />
                Daftar {monthLabel(bulan)}
            </Button>
            <div className="flex items-center gap-1.5">
                <Button
                    variant="outline"
                    size="sm"
                    onClick={onPrevious ?? undefined}
                    disabled={onPrevious === null}
                >
                    <ChevronLeft className="size-4" />
                    {stepLabel} sebelumnya
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    onClick={onNext ?? undefined}
                    disabled={onNext === null}
                >
                    {stepLabel} berikutnya
                    <ChevronRight className="size-4" />
                </Button>
            </div>
        </div>
    );
}
