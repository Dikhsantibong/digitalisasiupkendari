import { ChevronDown, Search } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { Input } from '@/components/ui/input';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';
import type { IdName } from '@/types';

/** The filter card of the menu Koordinator Project; two columns on a phone. */
export function KoordinatorFilterCard({ children }: { children: ReactNode }) {
    const compact = useCompactLayout();

    return (
        <div
            className={cn(
                'rounded-md border border-border bg-secondary',
                compact
                    ? 'grid grid-cols-2 items-end gap-x-2 gap-y-2.5 p-2.5 [&_[data-slot=select-trigger]]:w-full'
                    : 'flex flex-wrap items-end gap-3 p-3',
            )}
        >
            {children}
        </div>
    );
}

export function UnitFilter({
    units,
    value,
    onChange,
}: {
    units: IdName[];
    value: number | 'all';
    onChange: (unit: number | 'all') => void;
}) {
    return (
        <OperasiSelect
            label="Unit"
            className="w-60"
            labelClassName="col-span-2"
            value={String(value)}
            onChange={(unit) => onChange(unit === 'all' ? 'all' : Number(unit))}
            options={[
                { value: 'all', label: `Semua unit (${units.length})` },
                ...units.map((unit) => ({
                    value: String(unit.id),
                    label: unit.name,
                })),
            ]}
        />
    );
}

export function PeriodFilter({
    month,
    year,
    years,
    onChange,
}: {
    month: number;
    year: number;
    years: number[];
    onChange: (patch: { month?: number; year?: number }) => void;
}) {
    return (
        <>
            <OperasiSelect
                label="Bulan"
                className="w-36"
                value={String(month)}
                onChange={(value) => onChange({ month: Number(value) })}
                options={OPERASI_MONTHS.map((label, index) => ({
                    value: String(index + 1),
                    label,
                }))}
            />
            <OperasiSelect
                label="Tahun"
                className="w-28"
                value={String(year)}
                onChange={(value) => onChange({ year: Number(value) })}
                options={years.map((item) => ({
                    value: String(item),
                    label: String(item),
                }))}
            />
        </>
    );
}

export function SearchFilter({
    value,
    onChange,
}: {
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <label className="col-span-2 flex flex-col gap-1 text-[13px]">
            <span className="text-muted-foreground">Cari pegawai</span>
            <span className="relative">
                <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                <Input
                    type="search"
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    placeholder="Nama, NID, atau jabatan"
                    className="h-9 w-full bg-card pl-8 md:w-60"
                />
            </span>
        </label>
    );
}

/** Whether a pegawai answers the search box. */
export function matchesSearch(
    search: string,
    employee: { name: string; nip: string | null; position: string | null },
): boolean {
    const query = search.trim().toLowerCase();

    return (
        query === '' ||
        [employee.name, employee.nip, employee.position].some((value) =>
            (value ?? '').toLowerCase().includes(query),
        )
    );
}

/** A unit on the phone: its figures in one line, its pegawai below when opened. */
export function PhoneUnitSection({
    name,
    detail,
    badge,
    forceOpen,
    children,
}: {
    name: string;
    detail: string;
    badge?: ReactNode;
    /** A single unit, or a search: nothing to choose first. */
    forceOpen: boolean;
    children: ReactNode;
}) {
    const [opened, setOpened] = useState(false);
    const open = forceOpen || opened;

    return (
        <section className="flex flex-col gap-2">
            <button
                type="button"
                aria-expanded={open}
                disabled={forceOpen}
                onClick={() => setOpened(!opened)}
                className="flex items-center gap-2 rounded-xl border border-border bg-card p-3 text-left"
            >
                <span className="min-w-0 flex-1">
                    <span className="block text-[14px] font-semibold text-foreground">
                        {name}
                    </span>
                    <span className="block text-[12px] text-muted-foreground">
                        {detail}
                    </span>
                </span>
                {badge}
                {!forceOpen && (
                    <ChevronDown
                        className={cn(
                            'size-4 shrink-0 text-muted-foreground transition-transform',
                            open && 'rotate-180',
                        )}
                    />
                )}
            </button>
            {open && children}
        </section>
    );
}
