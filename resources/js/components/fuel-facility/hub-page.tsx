import { Head, router } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { IdName } from '@/types';

export type FuelFacilityHubProps = {
    filters: { unit_id: number; month: number; year: number };
    options: { units: IdName[]; years: number[] };
    can_write: boolean;
};

/** A card of a Fuel Facility hub; `href` stays empty until its page is built. */
export type FuelFacilityHubItem = {
    title: string;
    description: string;
    icon: LucideIcon;
    href?: string;
};

/**
 * Shared hub of the bagian Fuel Facility (user, 2026-12-02): unit & period
 * filters and the cards of the Jadwal / Input Project pages. The menus are
 * ready; until a page is built its card shows "Sementara Disusun", and an
 * empty list says the pages are being prepared.
 */
export function FuelFacilityHubPage({
    title,
    description,
    indexUrl,
    items,
    emptyIcon: EmptyIcon,
    emptyText,
    actionLabel,
    filters,
    options,
}: FuelFacilityHubProps & {
    title: string;
    description: string;
    indexUrl: string;
    items: FuelFacilityHubItem[];
    emptyIcon: LucideIcon;
    emptyText: string;
    /** Label of each card's button, e.g. "Buka Jadwal". */
    actionLabel: string;
}) {
    const visit = (patch: Partial<FuelFacilityHubProps['filters']>) =>
        router.get(
            indexUrl,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    return (
        <>
            <Head title={title} />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader title={title} description={description} />

                <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                    <OperasiSelect
                        label="Unit"
                        value={String(filters.unit_id)}
                        onChange={(value) => visit({ unit_id: Number(value) })}
                        options={options.units.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))}
                    />
                    <OperasiSelect
                        label="Bulan"
                        value={String(filters.month)}
                        onChange={(value) => visit({ month: Number(value) })}
                        options={OPERASI_MONTHS.map((label, index) => ({
                            value: String(index + 1),
                            label,
                        }))}
                    />
                    <OperasiSelect
                        label="Tahun"
                        value={String(filters.year)}
                        onChange={(value) => visit({ year: Number(value) })}
                        options={options.years.map((y) => ({
                            value: String(y),
                            label: String(y),
                        }))}
                    />
                </div>

                {items.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-md border border-dashed border-border bg-card px-6 py-12 text-center">
                        <span className="flex size-12 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <EmptyIcon className="size-6" />
                        </span>
                        <div className="max-w-md">
                            <p className="text-sm font-semibold text-foreground">
                                Sementara Disusun
                            </p>
                            <p className="mt-1 text-[13px] text-muted-foreground">
                                {emptyText}
                            </p>
                        </div>
                    </div>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                        {items.map((item) => {
                            const Icon = item.icon;
                            const ready = Boolean(item.href);

                            return (
                                <div
                                    key={item.title}
                                    className={cn(
                                        'flex flex-col justify-between gap-4 rounded-md border bg-card p-4',
                                        ready
                                            ? 'border-primary/40 shadow-xs hover:border-primary'
                                            : 'border-border',
                                    )}
                                >
                                    <div className="flex flex-col gap-2">
                                        <div className="flex items-center justify-between gap-2">
                                            <span
                                                className={cn(
                                                    'flex size-9 items-center justify-center rounded-lg',
                                                    ready
                                                        ? 'bg-primary text-primary-foreground'
                                                        : 'bg-primary/10 text-primary',
                                                )}
                                            >
                                                <Icon className="size-5" />
                                            </span>
                                            <Badge
                                                variant="outline"
                                                className={cn(
                                                    'text-[11px]',
                                                    ready
                                                        ? 'border-emerald-500/30 bg-emerald-500/10 font-medium text-emerald-600 dark:text-emerald-400'
                                                        : 'font-normal text-muted-foreground',
                                                )}
                                            >
                                                {ready
                                                    ? 'Tersedia'
                                                    : 'Sementara Disusun'}
                                            </Badge>
                                        </div>
                                        <h2 className="text-base font-semibold text-foreground">
                                            {item.title}
                                        </h2>
                                        <p className="text-[13px] text-muted-foreground">
                                            {item.description}
                                        </p>
                                    </div>
                                    <div className="flex flex-col gap-1.5">
                                        <Button
                                            variant={
                                                ready ? 'default' : 'outline'
                                            }
                                            disabled={!ready}
                                            onClick={() =>
                                                item.href &&
                                                router.get(item.href, filters)
                                            }
                                            className="w-full justify-center gap-2"
                                        >
                                            <Icon className="size-4" />
                                            {actionLabel}
                                        </Button>
                                        {!ready && (
                                            <p className="text-center text-[11px] text-muted-foreground italic">
                                                * Layout tabel menyusul
                                            </p>
                                        )}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}
            </div>
        </>
    );
}
