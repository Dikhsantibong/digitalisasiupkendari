import { Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    BarChart3,
    ClipboardCheck,
    ClipboardList,
    FileCheck2,
    LayoutDashboard,
    NotebookPen,
    ShieldAlert,
    UserRoundCheck,
    Wrench,
} from 'lucide-react';
import type { ReactNode } from 'react';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { useResumeTitle } from '@/hooks/use-resume-title';
import { cn } from '@/lib/utils';
import monitoring from '@/routes/monitoring';
import resumeOperator from '@/routes/operator/resume';

export type MonitoringFilters = {
    month: number;
    year: number;
    service_unit_id: number | null;
    unit_id?: number | null;
};

export type MonitoringOptions = {
    service_units: { id: number; name: string }[];
    units?: { id: number; name: string }[];
    years: number[];
};

export type MonitoringCapabilities = {
    kehadiran: boolean;
    logsheet: boolean;
    patrol_check: boolean;
    flm: boolean;
    abnormal: boolean;
    input: boolean;
    laporan: boolean;
    kepatuhan?: boolean;
    resume?: boolean;
};

const PAGES = [
    {
        key: 'ringkasan',
        title: 'Ringkasan',
        icon: LayoutDashboard,
        route: monitoring.index,
        cap: null,
    },
    {
        key: 'kepatuhan',
        title: 'Kepatuhan & Pengawasan',
        icon: ShieldAlert,
        route: monitoring.kepatuhan,
        cap: 'kepatuhan',
    },
    {
        key: 'kehadiran',
        title: 'Kehadiran & Tukar Shift',
        icon: UserRoundCheck,
        route: monitoring.kehadiran,
        cap: 'kehadiran',
    },
    {
        key: 'resume',
        title: 'Resume Statistik',
        icon: BarChart3,
        route: resumeOperator.index,
        cap: 'resume',
    },
    {
        key: 'logsheet',
        title: 'Logsheet',
        icon: NotebookPen,
        route: monitoring.logsheet,
        cap: 'logsheet',
    },
    {
        key: 'patrol',
        title: 'Patrol Check',
        icon: ClipboardList,
        route: monitoring.patrolCheck,
        cap: 'patrol_check',
    },
    {
        key: 'flm',
        title: 'FLM',
        icon: Wrench,
        route: monitoring.flm,
        cap: 'flm',
    },
    {
        key: 'abnormal',
        title: 'Abnormal & Gangguan',
        icon: AlertTriangle,
        route: monitoring.abnormal,
        cap: 'abnormal',
    },
    {
        key: 'input',
        title: 'Kelengkapan Input',
        icon: ClipboardCheck,
        route: monitoring.input,
        cap: 'input',
    },
    {
        key: 'laporan',
        title: 'Verifikasi Laporan',
        icon: FileCheck2,
        route: monitoring.laporan,
        cap: 'laporan',
    },
] as const;

/** Query of the current filters, carried between the monitoring pages. */
export function filterQuery(
    filters: MonitoringFilters,
): Record<string, number> {
    return {
        month: filters.month,
        year: filters.year,
        ...(filters.service_unit_id
            ? { service_unit_id: filters.service_unit_id }
            : {}),
        ...(filters.unit_id ? { unit_id: filters.unit_id } : {}),
    };
}

/** Tabs between the monitoring pages (keeping the period, Unit & Unit Layanan). */
export function MonitoringTabs({
    filters,
    capabilities,
}: {
    filters: MonitoringFilters;
    capabilities?: MonitoringCapabilities;
}) {
    const { isCurrentUrl } = useCurrentUrl();
    const resumeTitle = useResumeTitle();

    const visiblePages = PAGES.filter((page) => {
        if (page.cap === null) {
            return true;
        }

        if (!capabilities) {
            return (
                page.cap === 'input' ||
                page.cap === 'laporan' ||
                page.cap === 'kehadiran'
            );
        }

        return Boolean(capabilities[page.cap]);
    });

    return (
        <nav
            className="-mx-4 flex [scrollbar-width:none] gap-2 overflow-x-auto px-4 md:mx-0 md:px-0 [&::-webkit-scrollbar]:hidden"
            aria-label="Halaman monitoring"
        >
            {visiblePages.map((page) => {
                const href = page.route({ query: filterQuery(filters) });
                const active = isCurrentUrl(page.route());
                const Icon = page.icon;

                return (
                    <Link
                        key={page.key}
                        href={href}
                        preserveScroll
                        className={cn(
                            'flex h-9 shrink-0 items-center gap-1.5 rounded-md border px-3.5 text-[13px] font-medium whitespace-nowrap transition',
                            active
                                ? 'border-primary bg-primary/10 text-primary'
                                : 'border-border bg-card text-foreground hover:bg-muted',
                        )}
                    >
                        <Icon className="size-4" />
                        {page.key === 'resume' ? resumeTitle : page.title}
                    </Link>
                );
            })}
        </nav>
    );
}

/**
 * Unit Layanan, Unit, Bulan & Tahun of a monitoring page. On a phone (user,
 * 2026-12-22: the Super Admin's filters filled the screen) the fields sit in
 * two full-width columns, a search box across both.
 */
export function MonitoringFilterBar({
    url,
    filters,
    options,
    children,
}: {
    url: string;
    filters: MonitoringFilters;
    options: MonitoringOptions;
    children?: ReactNode;
}) {
    const compact = useCompactLayout();
    const visit = (patch: Partial<MonitoringFilters>) => {
        const next = { ...filters, ...patch };
        router.get(url, filterQuery(next), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    return (
        <div
            className={cn(
                'rounded-md border border-border bg-secondary',
                compact
                    ? 'grid grid-cols-2 items-end gap-x-2 gap-y-2.5 p-2.5 [&_[data-slot=select-trigger]]:w-full [&_input]:w-full [&>*]:min-w-0 [&>div:has(button)]:col-span-2 [&>label:has(.lucide-search)]:col-span-2'
                    : 'flex flex-wrap items-end gap-3 p-3',
            )}
        >
            {options.service_units.length > 1 && (
                <OperasiSelect
                    label="Unit Layanan"
                    className="w-52"
                    value={
                        filters.service_unit_id
                            ? String(filters.service_unit_id)
                            : 'all'
                    }
                    onChange={(value) =>
                        visit({
                            service_unit_id:
                                value === 'all' ? null : Number(value),
                            unit_id: null,
                        })
                    }
                    options={[
                        { value: 'all', label: 'Semua Unit Layanan' },
                        ...options.service_units.map((s) => ({
                            value: String(s.id),
                            label: s.name,
                        })),
                    ]}
                />
            )}
            {(options.units?.length ?? 0) > 1 && (
                <OperasiSelect
                    label="Unit"
                    className="w-52"
                    value={filters.unit_id ? String(filters.unit_id) : 'all'}
                    onChange={(value) =>
                        visit({
                            unit_id: value === 'all' ? null : Number(value),
                        })
                    }
                    options={[
                        { value: 'all', label: 'Semua Unit' },
                        ...(options.units ?? []).map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        })),
                    ]}
                />
            )}
            <OperasiSelect
                label="Bulan"
                className="w-36"
                value={String(filters.month)}
                onChange={(value) => visit({ month: Number(value) })}
                options={OPERASI_MONTHS.map((label, index) => ({
                    value: String(index + 1),
                    label,
                }))}
            />
            <OperasiSelect
                label="Tahun"
                className="w-28"
                value={String(filters.year)}
                onChange={(value) => visit({ year: Number(value) })}
                options={options.years.map((year) => ({
                    value: String(year),
                    label: String(year),
                }))}
            />
            {children}
        </div>
    );
}

/**
 * Colour of a completeness percentage. In the current month an empty input is
 * "belum" (amber), not yet late; null means nothing is due.
 */
export function percentTone(percent: number | null, current = false): string {
    if (percent === null) {
        return 'bg-muted text-muted-foreground';
    }

    if (percent >= 90) {
        return 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300';
    }

    if (percent >= 50) {
        return 'bg-amber-500/15 text-amber-700 dark:text-amber-300';
    }

    if (percent === 0 && current) {
        return 'bg-amber-500/10 text-amber-700 dark:text-amber-300';
    }

    return 'bg-red-500/15 text-red-700 dark:text-red-300';
}

export function PercentPill({
    percent,
    current = false,
    className,
}: {
    percent: number | null;
    current?: boolean;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex min-w-12 items-center justify-center rounded-md px-1.5 py-0.5 text-[12px] font-semibold tabular-nums',
                percentTone(percent, current),
                className,
            )}
        >
            {percent === null ? '—' : `${percent}%`}
        </span>
    );
}

/** A thin progress bar for a percentage. */
export function PercentBar({ percent }: { percent: number | null }) {
    const value = percent ?? 0;
    const color =
        percent === null
            ? 'bg-muted-foreground/30'
            : value >= 90
              ? 'bg-emerald-500'
              : value >= 50
                ? 'bg-amber-500'
                : 'bg-red-500';

    return (
        <div className="h-1.5 w-full overflow-hidden rounded-full bg-muted">
            <div
                className={cn('h-full rounded-full transition-all', color)}
                style={{ width: `${value}%` }}
            />
        </div>
    );
}

const DATE_TIME = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
});

/** "3 Okt, 14.05" in the viewer's own time zone, or "—". */
export function formatStamp(iso: string | null): string {
    return iso ? DATE_TIME.format(new Date(iso)) : '—';
}
