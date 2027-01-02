import { Deferred, Head, Link } from '@inertiajs/react';
import {
    Activity,
    ArrowDownRight,
    ArrowUpRight,
    Factory,
    Package,
    ShieldCheck,
    Wrench,
    Zap,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    BarList,
    BarsChart,
    Donut,
    formatValue,
    Gauge,
    Heatmap,
    LevelBars,
    LinesChart,
    Panel,
    SCurve,
    Sparkline,
} from '@/components/dashboard/charts';
import type {
    Datum,
    MultiSeries,
    ValueFormat,
} from '@/components/dashboard/charts';
import { PeriodFilter } from '@/components/dashboard/period-filter';
import type { DashboardPeriod } from '@/components/dashboard/period-filter';
import { EmptyState } from '@/components/empty-state';
import {
    MutasiQueue,
    ReportQueue,
    RequestQueue,
    SignedList,
} from '@/components/laporan/approval-inbox';
import type {
    HistoryItem,
    MutasiHandoverItem,
    QueueItem,
    RequestItem,
} from '@/components/laporan/approval-inbox';
import { TodayScheduleCard } from '@/components/notifications/schedule-tasks';
import { OvertimeQueue } from '@/components/operator/lembur-spkl';
import type { LemburRow } from '@/components/operator/lembur-spkl';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    UpKendariDashboardSection,
    UpKendariDashboardSkeleton,
} from '@/components/up-kendari/dashboard-section';
import type { UpKendariDashboardData } from '@/components/up-kendari/dashboard-section';
import { usePermissions } from '@/hooks/use-permissions';
import { formatDate, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import activityLogs from '@/routes/admin/activity-logs';
import units from '@/routes/admin/units';
import approvalRoutes from '@/routes/approvals';
import type { Tone } from '@/types';

type ModuleKey = 'operasi' | 'har' | 'k3' | 'logistik' | 'pdm';

type Kpi = {
    key: string;
    label: string;
    /** Null when the figure has no source yet (e.g. no accident ever recorded). */
    value: number | null;
    unit: string | null;
    format: ValueFormat;
    /** Change in percent against the period before; null when that has no figure. */
    delta: number | null;
    good: 'up' | 'down';
    spark: number[];
};

type Status = { status: string; status_tone: Tone };

/** Module sections are deferred props: undefined until loaded, null when out of scope. */
type Props = {
    scope: Record<ModuleKey | 'up_kendari' | 'units', boolean>;
    /** "Januari 2027" or "Tahun 2026". */
    periodLabel: string;
    period: DashboardPeriod;
    /** Unit UP Kendari: its own Jadwal & Formulir (deferred). */
    up_kendari?: UpKendariDashboardData | null;
    moduleHealth: {
        key: ModuleKey;
        label: string;
        value: number;
        caption: string;
    }[];
    moduleActivity: Datum[];
    operasi?: {
        kpis: Kpi[];
        /** kWh netto & PS (MWh) per day (of a year per month), beban tertinggi (MW) as the line. */
        daily: MultiSeries;
        /** Jam operasi / siap ops / pemeliharaan / gangguan of every machine. */
        jam_mesin: Datum[];
        gauges: {
            label: string;
            value: number;
            target: number;
            good: 'up' | 'down';
        }[];
        /** Persediaan per jenis BBM of the master (liter). */
        fuels: {
            code: string;
            name: string;
            awal: number;
            penerimaan: number;
            pemakaian: number;
            pengiriman: number;
            sisa: number;
        }[];
        /** Pemakaian per jenis BBM per month (kL). */
        fuel_monthly: MultiSeries;
        /** Stand flow meter typed wrong, left out of the BBM figures. */
        left_out: {
            unit: string;
            machine: string;
            date: string;
            liter: number;
        }[];
        /** Pemakaian per jenis pelumas of the master, tambah / ganti (liter). */
        pelumas: { label: string; tambah: number; ganti: number }[];
        units: ({
            unit: string;
            daya_mampu: number;
            beban_puncak: number;
            produksi: number;
            sfc: number;
            tara_kalor: number;
            /** Null when the unit has no jam operasi in the period. */
            eaf: number | null;
        } & Status)[];
        /** Real: completeness of each Operasi menu in the (last) month of the period. */
        completeness_label: string;
        completeness: { label: string; percent: number | null; url: string }[];
    } | null;
    har?: {
        kpis: Kpi[];
        trend: MultiSeries;
        cost: MultiSeries;
        by_type: Datum[];
        by_status: Datum[];
        backlog: {
            code: string;
            unit: string;
            asset: string;
            task: string;
            priority: string;
            priority_tone: Tone;
            status: string;
            age: number;
        }[];
    } | null;
    k3?: {
        kpis: Kpi[];
        s_curve: {
            month_label: string;
            points: { day: number; plan: number; real: number | null }[];
            /** The months, when the curve is that of a year. */
            labels?: string[];
        };
        cert_status: Datum[];
        apar_status: Datum[];
        patrol_top: Datum[];
        compliance: {
            columns: string[];
            rows: { label: string; values: (number | null)[] }[];
        };
    } | null;
    logistik?: {
        kpis: Kpi[];
        tanks: (Datum & { capacity: number })[];
        fuel_flow: MultiSeries;
        category: Datum[];
        critical: {
            code: string;
            name: string;
            unit: string;
            stock: number;
            min: number;
            uom: string;
        }[];
    } | null;
    pdm?: {
        kpis: Kpi[];
        realisasi: MultiSeries;
        condition: Datum[];
        vibration: MultiSeries & { threshold: number };
        assets: ({
            asset: string;
            /** Highest V/H reading of the latest vibration test (mm/s). */
            vibration: number | null;
            oil: string;
        } & Status)[];
    } | null;
    statusBreakdown: {
        status: string;
        label: string;
        tone: Tone;
        total: number;
    }[];
    units: {
        id: number;
        name: string;
        code: string;
        type: string;
        status_label: string;
        status_tone: Tone;
        service_unit: string | null;
        installed_capacity_mw: string | null;
    }[];
    /** Team Leader / Koordinator / Project Leader / Leader Shift: their approval inbox (null = approves nothing). */
    approvals: {
        queue: QueueItem[];
        requests: RequestItem[];
        /** Form lembur (SPKL) at the user's signature. */
        overtimes?: LemburRow[];
        mutasi_handovers?: MutasiHandoverItem[];
        acknowledgements: HistoryItem[];
    } | null;
    /** Input menus of the viewer's modules still incomplete this month. */
    inputTodo: { label: string; group: string; percent: number; url: string }[];
    recentActivity: {
        id: number;
        event?: string;
        event_label: string;
        tone: Tone;
        category?: 'input' | 'approval' | 'system';
        description: string;
        user: string | null;
        unit?: string | null;
        created_at: string | null;
    }[];
};

const MODULES: Record<
    ModuleKey,
    {
        title: string;
        subtitle: string;
        icon: LucideIcon;
        accent: string;
    }
> = {
    operasi: {
        title: 'Operasi Pembangkit',
        subtitle: 'Produksi, beban & kesiapan mesin',
        icon: Zap,
        accent: 'text-chart-1',
    },
    har: {
        title: 'Pemeliharaan (HAR)',
        subtitle: 'Work order, service request & biaya',
        icon: Wrench,
        accent: 'text-chart-1',
    },
    k3: {
        title: 'K3 & Keamanan',
        subtitle: 'Kegiatan, inspeksi, sertifikat & patroli',
        icon: ShieldCheck,
        accent: 'text-chart-1',
    },
    logistik: {
        title: 'Logistik',
        subtitle: 'Persediaan material, BBM & pelumas',
        icon: Package,
        accent: 'text-chart-1',
    },
    pdm: {
        title: 'Predictive Maintenance',
        subtitle: 'Kondisi aset & monitoring prediktif',
        icon: Activity,
        accent: 'text-chart-1',
    },
};

const STATUS_COLORS = [
    'text-emerald-500',
    'text-amber-500',
    'text-rose-500',
    'text-slate-400',
];

const MODULE_ORDER: ModuleKey[] = ['operasi', 'har', 'k3', 'logistik', 'pdm'];

/** KPIs of today, whichever period is shown: no month keeps their status. */
const CURRENT_KPIS = ['backlog', 'cert', 'apar'];

function NoData({ text = 'Belum ada data.' }: { text?: string }) {
    return (
        <p className="py-6 text-center text-[13px] text-muted-foreground">
            {text}
        </p>
    );
}

/**
 * Says why a year does not add up: a saldo awal typed in a later month that
 * differs from the sisa of the month before.
 */
function OpeningDifferences({
    fuels,
}: {
    fuels: NonNullable<Props['operasi']>['fuels'];
}) {
    const shown = fuels
        .map((fuel) => ({
            code: fuel.code,
            liter:
                fuel.sisa -
                (fuel.awal +
                    fuel.penerimaan -
                    fuel.pemakaian -
                    fuel.pengiriman),
        }))
        .filter(({ liter }) => Math.abs(liter) >= 1)
        .map(
            ({ code, liter }) =>
                `${code} ${liter > 0 ? '+' : ''}${formatValue(liter)} liter`,
        );

    return shown.length === 0 ? null : (
        <p className="mt-2 text-xs text-muted-foreground">
            Sebagian saldo awal bulan tidak sama dengan sisa bulan sebelumnya,
            selisihnya: {shown.join('; ')}.
        </p>
    );
}

/** Names the stands that were not counted, so someone can correct them. */
function LeftOutStands({
    rows,
}: {
    rows: NonNullable<Props['operasi']>['left_out'];
}) {
    if (rows.length === 0) {
        return null;
    }

    const shown = rows
        .slice(0, 3)
        .map(
            (row) =>
                `${row.unit} · ${row.machine}, ${formatDate(row.date)} (${formatValue(row.liter)} liter)`,
        );

    return (
        <p className="mt-2 text-xs text-amber-700 dark:text-amber-400">
            Tidak dihitung karena stand flow meter tidak wajar:{' '}
            {shown.join('; ')}
            {rows.length > shown.length &&
                `; dan ${rows.length - shown.length} hari lain`}
            . Perbaiki di Opname BBM atau Ikhtisar Sentral.
        </p>
    );
}

/** Placeholder of a module section while its deferred data loads. */
function ModuleSkeleton({ moduleKey }: { moduleKey: ModuleKey }) {
    const meta = MODULES[moduleKey];
    const Icon = meta.icon;

    return (
        <section
            id={`modul-${moduleKey}`}
            className="flex scroll-mt-20 flex-col gap-3"
        >
            <div className="flex items-center gap-3 border-b border-border pb-2">
                <Icon className="size-5 shrink-0 text-primary" />
                <div className="min-w-0">
                    <h2 className="text-base leading-tight font-semibold text-foreground">
                        {meta.title}
                    </h2>
                    <p className="text-[13px] text-muted-foreground">
                        Memuat data…
                    </p>
                </div>
            </div>
            <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
                {Array.from({ length: 5 }, (_, i) => (
                    <div
                        key={i}
                        className="shimmer h-[118px] rounded-md border border-border bg-primary/10"
                    />
                ))}
            </div>
            <div className="grid grid-cols-1 gap-3 lg:grid-cols-12">
                <div className="shimmer h-64 rounded-md border border-border bg-primary/10 lg:col-span-8" />
                <div className="shimmer h-64 rounded-md border border-border bg-primary/10 lg:col-span-4" />
            </div>
        </section>
    );
}

function KpiTile({
    kpi,
    accent,
    period,
    periodLabel,
}: {
    kpi: Kpi;
    accent: string;
    period: DashboardPeriod;
    periodLabel: string;
}) {
    const delta = kpi.delta;
    const running = period.yearly ? 'Tahun berjalan' : 'Bulan berjalan';
    const span = CURRENT_KPIS.includes(kpi.key)
        ? 'Saat ini'
        : period.closed
          ? periodLabel
          : running;
    const improving =
        delta !== null && (kpi.good === 'up' ? delta >= 0 : delta <= 0);
    const Arrow = (delta ?? 0) >= 0 ? ArrowUpRight : ArrowDownRight;

    return (
        <div className="flex min-w-0 flex-col gap-1.5 rounded-md border border-border bg-card p-3.5">
            <p className="truncate text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                {kpi.label}
            </p>
            <p className="truncate text-[22px] leading-none font-semibold text-foreground tabular-nums">
                {kpi.value === null ? '—' : formatValue(kpi.value, kpi.format)}
                {kpi.unit && kpi.value !== null && (
                    <span className="ml-1 text-xs font-normal text-muted-foreground">
                        {kpi.unit}
                    </span>
                )}
            </p>
            {kpi.spark.length > 1 ? (
                <Sparkline values={kpi.spark} className={accent} />
            ) : (
                <div className="h-7" />
            )}
            <div className="flex min-h-5 flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-muted-foreground">
                {delta !== null && (
                    <span
                        className={cn(
                            'inline-flex shrink-0 items-center gap-0.5 rounded-sm px-1.5 py-0.5 text-[12px] font-semibold tabular-nums',
                            improving
                                ? 'bg-emerald-500/10 text-emerald-700'
                                : 'bg-red-500/10 text-red-700',
                        )}
                    >
                        <Arrow className="size-3" />
                        {Math.abs(delta).toLocaleString('id-ID', {
                            maximumFractionDigits: 1,
                        })}
                        %
                    </span>
                )}
                {delta !== null ? period.compare : span}
            </div>
        </div>
    );
}

function ModuleSection({
    moduleKey,
    kpis,
    period,
    periodLabel,
    children,
}: {
    moduleKey: ModuleKey;
    kpis: Kpi[];
    period: DashboardPeriod;
    periodLabel: string;
    children: ReactNode;
}) {
    const meta = MODULES[moduleKey];
    const Icon = meta.icon;

    return (
        <section
            id={`modul-${moduleKey}`}
            className="flex scroll-mt-20 flex-col gap-3"
        >
            <div className="flex flex-wrap items-center gap-3 border-b border-border pb-2">
                <Icon className="size-5 shrink-0 text-primary" />
                <div className="min-w-0">
                    <h2 className="text-base leading-tight font-semibold text-foreground">
                        {meta.title}
                    </h2>
                    <p className="text-[13px] text-muted-foreground">
                        {meta.subtitle}
                    </p>
                </div>
                <p className="ml-auto text-[13px] font-medium text-foreground">
                    {periodLabel}
                </p>
            </div>
            <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
                {kpis.map((kpi) => (
                    <KpiTile
                        key={kpi.key}
                        kpi={kpi}
                        accent={meta.accent}
                        period={period}
                        periodLabel={periodLabel}
                    />
                ))}
            </div>
            <div className="grid grid-cols-1 gap-3 lg:grid-cols-12">
                {children}
            </div>
        </section>
    );
}

function CompactTable({
    head,
    empty = false,
    children,
}: {
    head: { label: string; align?: 'right' }[];
    /** Show a "Belum ada data" row instead of the children. */
    empty?: boolean;
    children: ReactNode;
}) {
    return (
        <div className="-mx-4 -mb-4 overflow-x-auto border-t border-border">
            <Table>
                <TableHeader>
                    <TableRow className="bg-secondary hover:bg-secondary">
                        {head.map((h) => (
                            <TableHead
                                key={h.label}
                                className={cn(
                                    'h-9 text-xs font-semibold tracking-wide uppercase',
                                    h.align === 'right' && 'text-right',
                                )}
                            >
                                {h.label}
                            </TableHead>
                        ))}
                    </TableRow>
                </TableHeader>
                <TableBody className="text-[13px]">
                    {empty ? (
                        <TableRow>
                            <TableCell
                                colSpan={head.length}
                                className="py-6 text-center text-muted-foreground"
                            >
                                Belum ada data.
                            </TableCell>
                        </TableRow>
                    ) : (
                        children
                    )}
                </TableBody>
            </Table>
        </div>
    );
}

type UnitPerfRow = NonNullable<Props['operasi']>['units'][number];
type UnitMetricKey = 'mw' | 'produksi' | 'eaf' | 'efisiensi';

const UNIT_METRICS: { key: UnitMetricKey; label: string }[] = [
    { key: 'mw', label: 'Daya & Beban' },
    { key: 'produksi', label: 'kWh Netto' },
    { key: 'eaf', label: 'EAF (%)' },
    { key: 'efisiensi', label: 'SFC & Tara Kalor' },
];

function UnitPerformancePanel({
    units,
    periodLabel,
}: {
    units: UnitPerfRow[];
    periodLabel: string;
}) {
    const [metric, setMetric] = useState<UnitMetricKey>('mw');

    const chart = (() => {
        const labels = units.map((u) => u.unit);

        switch (metric) {
            case 'produksi':
                return {
                    data: {
                        labels,
                        series: [
                            {
                                name: 'kWh Netto (MWh)',
                                values: units.map((u) => u.produksi),
                            },
                        ],
                    },
                    format: 'number' as ValueFormat,
                    lineLast: false,
                    lineFormat: 'number' as ValueFormat,
                    colors: ['text-emerald-500'],
                };
            case 'eaf':
                return {
                    data: {
                        labels,
                        series: [
                            {
                                name: 'EAF (%)',
                                values: units.map((u) => u.eaf ?? 0),
                            },
                        ],
                    },
                    format: 'percent' as ValueFormat,
                    lineLast: false,
                    lineFormat: 'number' as ValueFormat,
                    colors: ['text-chart-3'],
                };
            case 'efisiensi':
                return {
                    data: {
                        labels,
                        series: [
                            {
                                name: 'SFC Netto (L/kWh)',
                                values: units.map((u) => u.sfc),
                            },
                            {
                                name: 'Tara Kalor (kCal/kWh)',
                                values: units.map((u) => u.tara_kalor),
                            },
                        ],
                    },
                    format: 'decimal3' as ValueFormat,
                    lineLast: true,
                    lineFormat: 'number' as ValueFormat,
                    colors: ['text-chart-1', 'text-chart-5'],
                };
            default:
                return {
                    data: {
                        labels,
                        series: [
                            {
                                name: 'Daya Mampu (MW)',
                                values: units.map((u) => u.daya_mampu),
                            },
                            {
                                name: 'Beban Tertinggi (MW)',
                                values: units.map((u) => u.beban_puncak),
                            },
                        ],
                    },
                    format: 'decimal' as ValueFormat,
                    lineLast: false,
                    lineFormat: 'number' as ValueFormat,
                    colors: ['text-chart-1', 'text-chart-4'],
                };
        }
    })();

    return (
        <Panel
            title="Kinerja per Unit"
            subtitle={`Ringkasan ${periodLabel}`}
            className="lg:col-span-12"
            action={
                units.length > 0 ? (
                    <div
                        className="inline-flex flex-wrap gap-1 rounded-md border border-border bg-muted/60 p-0.5"
                        role="tablist"
                        aria-label="Metrik grafik kinerja per unit"
                    >
                        {UNIT_METRICS.map((item) => (
                            <button
                                key={item.key}
                                type="button"
                                role="tab"
                                aria-selected={metric === item.key}
                                onClick={() => setMetric(item.key)}
                                className={cn(
                                    'cursor-pointer rounded-[4px] px-2 py-1 text-[11px] font-medium transition-colors',
                                    metric === item.key
                                        ? 'bg-background text-foreground shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {item.label}
                            </button>
                        ))}
                    </div>
                ) : undefined
            }
        >
            {units.length > 0 && (
                <div className="overflow-x-auto pb-1 lg:overflow-visible">
                    <div className="min-w-[680px] lg:min-w-0">
                        <BarsChart
                            data={chart.data}
                            mode="grouped"
                            lineLast={chart.lineLast}
                            format={chart.format}
                            lineFormat={chart.lineFormat}
                            colors={chart.colors}
                            height="h-64"
                            viewWidth={900}
                            rotateLabels={units.length > 6}
                        />
                    </div>
                </div>
            )}
            <CompactTable
                empty={units.length === 0}
                head={[
                    { label: 'Unit' },
                    { label: 'Daya Mampu (MW)', align: 'right' },
                    { label: 'Beban Tertinggi (MW)', align: 'right' },
                    { label: 'kWh Netto (MWh)', align: 'right' },
                    { label: 'SFC Netto (L/kWh)', align: 'right' },
                    { label: 'Tara Kalor', align: 'right' },
                    { label: 'EAF' },
                    { label: 'Status' },
                ]}
            >
                {units.map((u) => (
                    <TableRow key={u.unit}>
                        <TableCell className="font-medium">{u.unit}</TableCell>
                        <TableCell className="text-right tabular-nums">
                            {formatValue(u.daya_mampu, 'decimal')}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                            {formatValue(u.beban_puncak, 'decimal')}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                            {formatValue(u.produksi)}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                            {formatValue(u.sfc, 'decimal3')}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                            {formatValue(u.tara_kalor)}
                        </TableCell>
                        <TableCell>
                            {u.eaf === null ? (
                                <span className="text-muted-foreground">—</span>
                            ) : (
                                <div className="flex items-center gap-2">
                                    <div
                                        className="h-1.5 w-20 overflow-hidden rounded-full bg-muted"
                                        style={{
                                            boxShadow:
                                                'inset 0 1px 2px rgba(0,0,0,0.16)',
                                        }}
                                    >
                                        <div
                                            className={cn(
                                                'h-full rounded-full',
                                                u.eaf >= 90
                                                    ? 'bg-emerald-500'
                                                    : 'bg-amber-500',
                                            )}
                                            style={{
                                                width: `${u.eaf}%`,
                                                backgroundImage:
                                                    'linear-gradient(180deg, rgba(255,255,255,0.42), rgba(0,0,0,0.22))',
                                            }}
                                        />
                                    </div>
                                    <span className="tabular-nums">
                                        {formatValue(u.eaf, 'decimal')}%
                                    </span>
                                </div>
                            )}
                        </TableCell>
                        <TableCell>
                            <StatusBadge tone={u.status_tone}>
                                {u.status}
                            </StatusBadge>
                        </TableCell>
                    </TableRow>
                ))}
            </CompactTable>
        </Panel>
    );
}

type ActivityItem = Props['recentActivity'][number];
type ActivityFilter = 'all' | 'input' | 'approval';

function UserActivityPanel({
    items,
    canViewAll,
    pastLabel,
}: {
    items: ActivityItem[];
    canViewAll: boolean;
    /** Name of a past period: its activity, not the latest. */
    pastLabel?: string;
}) {
    const [filter, setFilter] = useState<ActivityFilter>('all');

    const inputCount = items.filter((a) => a.category !== 'approval').length;
    const approvalCount = items.filter((a) => a.category === 'approval').length;

    const visible = items.filter((a) => {
        if (filter === 'approval') {
            return a.category === 'approval';
        }

        if (filter === 'input') {
            return a.category !== 'approval';
        }

        return true;
    });

    const tabs: { key: ActivityFilter; label: string; count: number }[] = [
        { key: 'all', label: 'Semua', count: items.length },
        { key: 'input', label: 'Input & Data', count: inputCount },
        { key: 'approval', label: 'Approval', count: approvalCount },
    ];

    return (
        <Panel
            title="Riwayat Aktivitas User"
            subtitle={`Pantauan aktivitas pengguna mulai dari input data hingga verifikasi & approval${pastLabel ? ` · ${pastLabel}` : ''}`}
            action={
                <div className="flex flex-wrap items-center gap-2">
                    {items.length > 0 && (
                        <div
                            className="inline-flex flex-wrap gap-1 rounded-md border border-border bg-muted/60 p-0.5"
                            role="tablist"
                            aria-label="Filter riwayat aktivitas user"
                        >
                            {tabs.map((tab) => (
                                <button
                                    key={tab.key}
                                    type="button"
                                    role="tab"
                                    aria-selected={filter === tab.key}
                                    onClick={() => setFilter(tab.key)}
                                    className={cn(
                                        'cursor-pointer rounded-[4px] px-2 py-1 text-[11px] font-medium transition-colors',
                                        filter === tab.key
                                            ? 'bg-background text-foreground shadow-xs'
                                            : 'text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    {tab.label}{' '}
                                    <span className="text-muted-foreground tabular-nums">
                                        ({tab.count})
                                    </span>
                                </button>
                            ))}
                        </div>
                    )}
                    {canViewAll && (
                        <Link
                            href={activityLogs.index()}
                            className="shrink-0 text-[12px] font-medium text-primary hover:underline"
                        >
                            Log lengkap
                        </Link>
                    )}
                </div>
            }
        >
            <div className="-mx-4 -mb-4 max-h-72 overflow-auto border-t border-border">
                <table className="w-full caption-bottom text-left text-[13px]">
                    <thead className="sticky top-0 z-10 border-b border-border bg-secondary">
                        <tr>
                            <th className="h-9 px-4 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                Waktu
                            </th>
                            <th className="h-9 px-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                User
                            </th>
                            <th className="h-9 px-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                Unit
                            </th>
                            <th className="h-9 px-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                Tahap
                            </th>
                            <th className="h-9 px-4 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                Aktivitas
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {visible.length === 0 ? (
                            <tr>
                                <td
                                    colSpan={5}
                                    className="px-4 py-6 text-center text-muted-foreground"
                                >
                                    Belum ada riwayat aktivitas pada kategori
                                    ini.
                                </td>
                            </tr>
                        ) : (
                            visible.map((activity) => (
                                <tr
                                    key={activity.id}
                                    className="transition-colors hover:bg-muted/40"
                                >
                                    <td className="px-4 py-2.5 text-[12px] whitespace-nowrap text-muted-foreground tabular-nums">
                                        {formatDateTime(activity.created_at)}
                                    </td>
                                    <td className="px-3 py-2.5 font-medium whitespace-nowrap text-foreground">
                                        {activity.user ?? 'Sistem'}
                                    </td>
                                    <td className="px-3 py-2.5 text-[12px] whitespace-nowrap text-muted-foreground">
                                        {activity.unit ?? 'Global'}
                                    </td>
                                    <td className="px-3 py-2.5 whitespace-nowrap">
                                        <StatusBadge tone={activity.tone}>
                                            {activity.event_label}
                                        </StatusBadge>
                                    </td>
                                    <td className="px-4 py-2.5 text-foreground">
                                        {activity.description}
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>
        </Panel>
    );
}

export default function Dashboard(props: Props) {
    const {
        scope,
        periodLabel,
        period,
        operasi,
        har,
        k3,
        logistik,
        pdm,
        up_kendari: upKendari,
        statusBreakdown,
        recentActivity,
        approvals,
        inputTodo,
    } = props;
    const unitRows = props.units;
    // The months of the charts that run per month.
    const trendLabel = period.yearly
        ? `Per bulan, ${period.year}`
        : period.closed
          ? `6 bulan sampai ${periodLabel}`
          : '6 bulan terakhir';
    const { can, hasGlobalAccess, roles } = usePermissions();

    const visibleModules = MODULE_ORDER.filter((key) => scope[key]);
    const isExecutive = visibleModules.length > 1;
    const roleLabel = roles.map((r) => r.display_name).join(', ');
    const anyModule = visibleModules.length > 0 || scope.up_kendari;
    const anyData =
        visibleModules.length > 0 || unitRows.length > 0 || scope.up_kendari;

    return (
        <>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <PageHeader
                    title={
                        isExecutive
                            ? 'Dashboard Eksekutif'
                            : `Dashboard ${visibleModules[0] ? MODULES[visibleModules[0]].title : scope.up_kendari ? 'UP Kendari' : 'Unit'}`
                    }
                    description={`${hasGlobalAccess ? 'Ringkasan kinerja seluruh unit pembangkit' : 'Ringkasan sesuai penugasan Anda'}${roleLabel ? ` · ${roleLabel}` : ''} · Periode ${periodLabel}`}
                    actions={anyModule && <PeriodFilter period={period} />}
                />

                {/* Today's scheduled duties for the signed-in user (personal or regu). */}
                <TodayScheduleCard variant="desktop" />

                {/* Team Leader / Koordinator / Project Leader: approve and input. */}
                {approvals && (
                    <div className="grid grid-cols-1 gap-3 lg:grid-cols-12">
                        <Panel
                            title="Perlu Persetujuan Anda"
                            subtitle="Laporan di giliran Anda & pengajuan absensi — review, lalu setujui atau tolak"
                            className="lg:col-span-8"
                            action={
                                <Link
                                    href={approvalRoutes.index()}
                                    className="shrink-0 text-[12px] font-medium text-primary hover:underline"
                                >
                                    Buka Persetujuan
                                </Link>
                            }
                        >
                            <div className="-mx-4 -mb-4 border-t border-border">
                                <ReportQueue
                                    items={approvals.queue}
                                    emptyText="Tidak ada laporan yang menunggu persetujuan Anda."
                                />
                                {approvals.mutasi_handovers &&
                                    approvals.mutasi_handovers.length > 0 && (
                                        <div className="border-t border-border">
                                            <p className="px-4 pt-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                                Serah terima lembar mutasi
                                            </p>
                                            <MutasiQueue
                                                items={
                                                    approvals.mutasi_handovers
                                                }
                                            />
                                        </div>
                                    )}
                                {approvals.requests.length > 0 && (
                                    <div className="border-t border-border">
                                        <p className="px-4 pt-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            Pengajuan absensi
                                        </p>
                                        <RequestQueue
                                            items={approvals.requests}
                                        />
                                    </div>
                                )}
                                {approvals.overtimes &&
                                    approvals.overtimes.length > 0 && (
                                        <div className="border-t border-border">
                                            <p className="px-4 pt-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                                Form lembur (SPKL)
                                            </p>
                                            <OvertimeQueue
                                                items={approvals.overtimes}
                                            />
                                        </div>
                                    )}
                                {approvals.acknowledgements.length > 0 && (
                                    <div className="border-t border-border">
                                        <p className="px-4 pt-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            Laporan project yang Anda ketahui
                                        </p>
                                        <SignedList
                                            items={approvals.acknowledgements}
                                            emptyText=""
                                        />
                                    </div>
                                )}
                            </div>
                        </Panel>
                        <Panel
                            title="Lanjutkan Input"
                            subtitle="Menu input modul Anda yang belum lengkap bulan ini"
                            className="lg:col-span-4"
                        >
                            {inputTodo.length === 0 ? (
                                <p className="py-6 text-center text-[13px] text-muted-foreground">
                                    Semua input yang jatuh tempo sudah lengkap.
                                </p>
                            ) : (
                                <ul className="flex flex-col gap-1.5">
                                    {inputTodo.map((item) => (
                                        <li key={item.group + item.label}>
                                            <Link
                                                href={item.url}
                                                className="grid grid-cols-[1fr_4rem_2.75rem] items-center gap-2 rounded px-1 py-1 text-[12px] hover:bg-muted/60"
                                            >
                                                <span className="min-w-0">
                                                    <span className="block truncate font-medium text-foreground">
                                                        {item.label}
                                                    </span>
                                                    <span className="block truncate text-[11px] text-muted-foreground">
                                                        {item.group}
                                                    </span>
                                                </span>
                                                <span className="h-1.5 overflow-hidden rounded-full bg-muted">
                                                    <span
                                                        className={cn(
                                                            'block h-full rounded-full',
                                                            item.percent >= 50
                                                                ? 'bg-amber-500'
                                                                : 'bg-rose-500',
                                                        )}
                                                        style={{
                                                            width: `${item.percent}%`,
                                                        }}
                                                    />
                                                </span>
                                                <span className="text-right text-muted-foreground tabular-nums">
                                                    {item.percent}%
                                                </span>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Panel>
                    </div>
                )}

                {(can('activity_log.view_any') ||
                    recentActivity.length > 0) && (
                    <UserActivityPanel
                        items={recentActivity}
                        canViewAll={can('activity_log.view_any')}
                        pastLabel={period.closed ? periodLabel : undefined}
                    />
                )}

                {isExecutive && (
                    <nav className="sticky top-2 z-20 -my-1 flex gap-1.5 overflow-x-auto rounded-md border border-border bg-card p-1.5">
                        {visibleModules.map((key) => {
                            const meta = MODULES[key];
                            const Icon = meta.icon;

                            return (
                                <a
                                    key={key}
                                    href={`#modul-${key}`}
                                    className="inline-flex shrink-0 items-center gap-1.5 rounded-md px-2.5 py-1.5 text-[12px] font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                                >
                                    <Icon className="size-3.5 text-primary" />
                                    {meta.title}
                                </a>
                            );
                        })}
                        {scope.units && unitRows.length > 0 && (
                            <a
                                href="#modul-unit"
                                className="inline-flex shrink-0 items-center gap-1.5 rounded-md px-2.5 py-1.5 text-[12px] font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                            >
                                <Factory className="size-3.5 text-primary" />
                                Unit Pembangkit
                            </a>
                        )}
                    </nav>
                )}

                {scope.operasi && (
                    <Deferred
                        data="operasi"
                        fallback={<ModuleSkeleton moduleKey="operasi" />}
                    >
                        {() =>
                            operasi && (
                                <ModuleSection
                                    moduleKey="operasi"
                                    kpis={operasi.kpis}
                                    period={period}
                                    periodLabel={periodLabel}
                                >
                                    <Panel
                                        title="kWh Netto, Pemakaian Sendiri & Beban Tertinggi"
                                        subtitle={`${period.yearly ? 'Per bulan' : 'Harian'} · ${periodLabel} · dari Stand kWh Harian & Beban Tertinggi`}
                                        className={
                                            period.yearly
                                                ? 'lg:col-span-7'
                                                : 'lg:col-span-8'
                                        }
                                    >
                                        <BarsChart
                                            data={operasi.daily}
                                            mode="stacked"
                                            lineLast
                                            format="number"
                                            lineFormat="decimal"
                                            colors={[
                                                'text-chart-1',
                                                'text-chart-3',
                                                'text-chart-4',
                                            ]}
                                        />
                                    </Panel>
                                    <Panel
                                        title="Komposisi Jam Mesin"
                                        subtitle={`Jam Pembangkit seluruh mesin · ${periodLabel}`}
                                        className={
                                            period.yearly
                                                ? 'lg:col-span-5'
                                                : 'lg:col-span-4'
                                        }
                                    >
                                        <Donut
                                            data={operasi.jam_mesin}
                                            centerLabel="Jam"
                                            colors={[
                                                'text-emerald-500',
                                                'text-chart-1',
                                                'text-amber-500',
                                                'text-chart-5',
                                                'text-rose-500',
                                            ]}
                                        />
                                    </Panel>
                                    <Panel
                                        title="Persediaan Bahan Bakar"
                                        subtitle="Per jenis BBM (Data Master) · liter"
                                        className="lg:col-span-7"
                                    >
                                        <CompactTable
                                            empty={operasi.fuels.length === 0}
                                            head={[
                                                { label: 'Jenis BBM' },
                                                {
                                                    label: 'Awal',
                                                    align: 'right',
                                                },
                                                {
                                                    label: 'Penerimaan',
                                                    align: 'right',
                                                },
                                                {
                                                    label: 'Pemakaian',
                                                    align: 'right',
                                                },
                                                {
                                                    label: 'Pengiriman',
                                                    align: 'right',
                                                },
                                                {
                                                    label: 'Sisa',
                                                    align: 'right',
                                                },
                                            ]}
                                        >
                                            {operasi.fuels.map((fuel) => (
                                                <TableRow key={fuel.code}>
                                                    <TableCell className="font-medium">
                                                        {fuel.name}{' '}
                                                        <span className="text-muted-foreground">
                                                            ({fuel.code})
                                                        </span>
                                                    </TableCell>
                                                    {(
                                                        [
                                                            'awal',
                                                            'penerimaan',
                                                            'pemakaian',
                                                            'pengiriman',
                                                            'sisa',
                                                        ] as const
                                                    ).map((field) => (
                                                        <TableCell
                                                            key={field}
                                                            className="text-right tabular-nums"
                                                        >
                                                            {formatValue(
                                                                fuel[field],
                                                            )}
                                                        </TableCell>
                                                    ))}
                                                </TableRow>
                                            ))}
                                        </CompactTable>
                                        {period.yearly && (
                                            <OpeningDifferences
                                                fuels={operasi.fuels}
                                            />
                                        )}
                                        <LeftOutStands
                                            rows={operasi.left_out}
                                        />
                                    </Panel>
                                    <Panel
                                        title="Pemakaian BBM per Jenis"
                                        subtitle={`${trendLabel} (kL)`}
                                        className="lg:col-span-5"
                                    >
                                        <BarsChart
                                            data={operasi.fuel_monthly}
                                            mode="stacked"
                                            format="decimal"
                                            height="h-44"
                                        />
                                    </Panel>
                                    <Panel
                                        title="Pelumas Tambah & Ganti"
                                        subtitle="Per jenis pelumas (Data Master) · liter"
                                        className="lg:col-span-5"
                                    >
                                        <BarsChart
                                            data={{
                                                labels: operasi.pelumas.map(
                                                    (p) => p.label,
                                                ),
                                                series: [
                                                    {
                                                        name: 'Tambah',
                                                        values: operasi.pelumas.map(
                                                            (p) => p.tambah,
                                                        ),
                                                    },
                                                    {
                                                        name: 'Ganti',
                                                        values: operasi.pelumas.map(
                                                            (p) => p.ganti,
                                                        ),
                                                    },
                                                ],
                                            }}
                                            mode="stacked"
                                            colors={[
                                                'text-chart-2',
                                                'text-chart-5',
                                            ]}
                                            height="h-44"
                                        />
                                    </Panel>
                                    <Panel
                                        title="Indikator Kinerja"
                                        subtitle="Data Kinerja Pembangkit Termal · terhadap target"
                                        className="lg:col-span-3"
                                    >
                                        <div className="grid grid-cols-3 gap-2 lg:grid-cols-1">
                                            {operasi.gauges.map((g) => (
                                                <Gauge key={g.label} {...g} />
                                            ))}
                                        </div>
                                    </Panel>
                                    <Panel
                                        title="Kelengkapan Input Laporan Operasi"
                                        subtitle={`${period.yearly ? 'Bulan terakhir: ' : ''}${operasi.completeness_label}`}
                                        className="lg:col-span-4"
                                    >
                                        {operasi.completeness.length === 0 ? (
                                            <p className="py-6 text-center text-[13px] text-muted-foreground">
                                                Belum ada input yang jatuh
                                                tempo.
                                            </p>
                                        ) : (
                                            <ul className="flex flex-col gap-1.5">
                                                {operasi.completeness.map(
                                                    (item) => (
                                                        <li key={item.label}>
                                                            <Link
                                                                href={item.url}
                                                                className="grid grid-cols-[1fr_5rem_2.75rem] items-center gap-2 rounded px-1 py-0.5 text-[12px] hover:bg-muted/60"
                                                            >
                                                                <span className="truncate text-foreground">
                                                                    {item.label}
                                                                </span>
                                                                <span className="h-1.5 overflow-hidden rounded-full bg-muted">
                                                                    <span
                                                                        className={cn(
                                                                            'block h-full rounded-full',
                                                                            (item.percent ??
                                                                                0) >=
                                                                                90
                                                                                ? 'bg-emerald-500'
                                                                                : (item.percent ??
                                                                                        0) >=
                                                                                    50
                                                                                  ? 'bg-amber-500'
                                                                                  : 'bg-rose-500',
                                                                        )}
                                                                        style={{
                                                                            width: `${item.percent ?? 0}%`,
                                                                        }}
                                                                    />
                                                                </span>
                                                                <span className="text-right text-muted-foreground tabular-nums">
                                                                    {item.percent ===
                                                                    null
                                                                        ? '—'
                                                                        : `${item.percent}%`}
                                                                </span>
                                                            </Link>
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        )}
                                    </Panel>
                                    <UnitPerformancePanel
                                        units={operasi.units}
                                        periodLabel={periodLabel}
                                    />
                                </ModuleSection>
                            )
                        }
                    </Deferred>
                )}

                {scope.har && (
                    <Deferred
                        data="har"
                        fallback={<ModuleSkeleton moduleKey="har" />}
                    >
                        {() =>
                            har && (
                                <ModuleSection
                                    moduleKey="har"
                                    kpis={har.kpis}
                                    period={period}
                                    periodLabel={periodLabel}
                                >
                                    <Panel
                                        title="Tren Work Order & Service Request"
                                        subtitle={trendLabel}
                                        className="lg:col-span-7"
                                    >
                                        <BarsChart
                                            data={har.trend}
                                            colors={[
                                                'text-chart-1',
                                                'text-amber-500',
                                            ]}
                                        />
                                    </Panel>
                                    <Panel
                                        title="Komposisi WO — Jenis"
                                        subtitle="Berdasarkan jenis pemeliharaan"
                                        className="lg:col-span-5"
                                    >
                                        <Donut
                                            data={har.by_type}
                                            centerLabel="WO"
                                            colors={[
                                                'text-chart-1',
                                                'text-rose-500',
                                                'text-chart-2',
                                                'text-amber-500',
                                            ]}
                                        />
                                    </Panel>
                                    <Panel
                                        title="Biaya Pemeliharaan"
                                        subtitle={`Jasa vs material · ${trendLabel}`}
                                        className="lg:col-span-7"
                                    >
                                        {har.cost.series.every((s) =>
                                            s.values.every((v) => !v),
                                        ) ? (
                                            <NoData text="Belum ada biaya jasa atau material pada Work Order." />
                                        ) : (
                                            <BarsChart
                                                data={har.cost}
                                                mode="stacked"
                                                format="rupiah"
                                                colors={[
                                                    'text-chart-5',
                                                    'text-chart-3',
                                                ]}
                                            />
                                        )}
                                    </Panel>
                                    <Panel
                                        title="Komposisi WO — Status"
                                        subtitle="Progres penyelesaian"
                                        className="lg:col-span-5"
                                    >
                                        <Donut
                                            data={har.by_status}
                                            centerLabel="WO"
                                            colors={[
                                                'text-emerald-500',
                                                'text-chart-1',
                                                'text-amber-500',
                                                'text-slate-400',
                                            ]}
                                        />
                                    </Panel>
                                    <Panel
                                        title="Backlog Work Order Prioritas"
                                        subtitle="WO belum selesai saat ini, terlama di atas"
                                        className="lg:col-span-12"
                                    >
                                        <CompactTable
                                            empty={har.backlog.length === 0}
                                            head={[
                                                { label: 'No. WO' },
                                                { label: 'Unit' },
                                                { label: 'Aset' },
                                                { label: 'Uraian Pekerjaan' },
                                                { label: 'Prioritas' },
                                                { label: 'Status' },
                                                {
                                                    label: 'Umur',
                                                    align: 'right',
                                                },
                                            ]}
                                        >
                                            {har.backlog.map((w) => (
                                                <TableRow key={w.code}>
                                                    <TableCell className="font-mono text-[13px] font-medium">
                                                        {w.code}
                                                    </TableCell>
                                                    <TableCell>
                                                        {w.unit}
                                                    </TableCell>
                                                    <TableCell className="text-muted-foreground">
                                                        {w.asset}
                                                    </TableCell>
                                                    <TableCell className="max-w-72 truncate">
                                                        {w.task}
                                                    </TableCell>
                                                    <TableCell>
                                                        <StatusBadge
                                                            tone={
                                                                w.priority_tone
                                                            }
                                                        >
                                                            {w.priority}
                                                        </StatusBadge>
                                                    </TableCell>
                                                    <TableCell className="text-muted-foreground">
                                                        {w.status}
                                                    </TableCell>
                                                    <TableCell
                                                        className={cn(
                                                            'text-right tabular-nums',
                                                            w.age > 7 &&
                                                                'font-semibold text-rose-600',
                                                        )}
                                                    >
                                                        {w.age} hari
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </CompactTable>
                                    </Panel>
                                </ModuleSection>
                            )
                        }
                    </Deferred>
                )}

                {scope.k3 && (
                    <Deferred
                        data="k3"
                        fallback={<ModuleSkeleton moduleKey="k3" />}
                    >
                        {() =>
                            k3 && (
                                <ModuleSection
                                    moduleKey="k3"
                                    kpis={k3.kpis}
                                    period={period}
                                    periodLabel={periodLabel}
                                >
                                    <Panel
                                        title="Kurva S — Rencana vs Realisasi Kegiatan K3"
                                        subtitle={`Kumulatif ${k3.s_curve.month_label}`}
                                        className="lg:col-span-8"
                                    >
                                        <SCurve
                                            points={k3.s_curve.points}
                                            labels={k3.s_curve.labels}
                                        />
                                    </Panel>
                                    <Panel
                                        title="Status Sertifikat Alat"
                                        subtitle="Masa berlaku uji ulang saat ini"
                                        className="lg:col-span-4"
                                    >
                                        <Donut
                                            data={k3.cert_status}
                                            centerLabel="Sertifikat"
                                            colors={STATUS_COLORS}
                                        />
                                    </Panel>
                                    <Panel
                                        title="Kepatuhan Kegiatan K3 per Unit"
                                        subtitle={`Realisasi ÷ rencana Time Frame K3 per ${period.yearly ? 'bulan' : 'minggu'} (%)`}
                                        className={
                                            period.yearly
                                                ? 'lg:col-span-12'
                                                : 'lg:col-span-4'
                                        }
                                    >
                                        {k3.compliance.rows.length === 0 ? (
                                            <NoData />
                                        ) : (
                                            <Heatmap
                                                columns={k3.compliance.columns}
                                                rows={k3.compliance.rows}
                                            />
                                        )}
                                    </Panel>
                                    <Panel
                                        title="Patroli per Lokasi"
                                        subtitle={`Kumulatif scan ${periodLabel}`}
                                        className={
                                            period.yearly
                                                ? 'lg:col-span-6'
                                                : 'lg:col-span-4'
                                        }
                                    >
                                        {k3.patrol_top.length === 0 ? (
                                            <NoData />
                                        ) : (
                                            <BarList
                                                data={k3.patrol_top}
                                                colorClass="text-emerald-500"
                                            />
                                        )}
                                    </Panel>
                                    <Panel
                                        title="Status APAR/APAB"
                                        subtitle="Masa berlaku tabung saat ini"
                                        className={
                                            period.yearly
                                                ? 'lg:col-span-6'
                                                : 'lg:col-span-4'
                                        }
                                    >
                                        <Donut
                                            data={k3.apar_status}
                                            centerLabel="Tabung"
                                            colors={STATUS_COLORS}
                                        />
                                    </Panel>
                                </ModuleSection>
                            )
                        }
                    </Deferred>
                )}

                {scope.logistik && (
                    <Deferred
                        data="logistik"
                        fallback={<ModuleSkeleton moduleKey="logistik" />}
                    >
                        {() =>
                            logistik && (
                                <ModuleSection
                                    moduleKey="logistik"
                                    kpis={logistik.kpis}
                                    period={period}
                                    periodLabel={periodLabel}
                                >
                                    <Panel
                                        title="Penerimaan vs Pemakaian BBM"
                                        subtitle={`${trendLabel} (kL)`}
                                        className="lg:col-span-7"
                                    >
                                        <BarsChart
                                            data={logistik.fuel_flow}
                                            colors={[
                                                'text-chart-2',
                                                'text-chart-4',
                                            ]}
                                        />
                                    </Panel>
                                    <Panel
                                        title="Level Tangki Timbun BBM"
                                        subtitle="Persentase isi terhadap kapasitas"
                                        className="lg:col-span-5"
                                    >
                                        {logistik.tanks.length === 0 ? (
                                            <NoData />
                                        ) : (
                                            <LevelBars
                                                data={logistik.tanks}
                                                suffix={(d) =>
                                                    `${(d.capacity ?? 0).toLocaleString('id-ID')} kL`
                                                }
                                            />
                                        )}
                                    </Panel>
                                    <Panel
                                        title="Status Stok Tools & Material"
                                        subtitle="Laporan Kondisi Stok terakhir tiap unit"
                                        className="lg:col-span-4"
                                    >
                                        <Donut
                                            data={logistik.category}
                                            centerLabel="Item"
                                            colors={[
                                                'text-chart-2',
                                                'text-chart-1',
                                                'text-chart-4',
                                                'text-emerald-500',
                                                'text-slate-400',
                                            ]}
                                        />
                                    </Panel>
                                    <Panel
                                        title="Material Stok Kritis"
                                        subtitle="Stok akhir ≤ ROP (Kondisi Stok Tools & Material)"
                                        className="lg:col-span-8"
                                    >
                                        <CompactTable
                                            empty={
                                                logistik.critical.length === 0
                                            }
                                            head={[
                                                { label: 'Kode' },
                                                { label: 'Material' },
                                                { label: 'Unit' },
                                                { label: 'Stok / Min' },
                                                {
                                                    label: 'Kekurangan',
                                                    align: 'right',
                                                },
                                            ]}
                                        >
                                            {logistik.critical.map((m) => (
                                                <TableRow key={m.code}>
                                                    <TableCell className="font-mono text-[13px]">
                                                        {m.code}
                                                    </TableCell>
                                                    <TableCell className="font-medium">
                                                        {m.name}
                                                    </TableCell>
                                                    <TableCell className="text-muted-foreground">
                                                        {m.unit}
                                                    </TableCell>
                                                    <TableCell>
                                                        <div className="flex items-center gap-2">
                                                            <div className="h-1.5 w-16 overflow-hidden rounded-full bg-muted">
                                                                <div
                                                                    className="h-full rounded-full bg-rose-500"
                                                                    style={{
                                                                        width: `${Math.min(100, (m.stock / m.min) * 100)}%`,
                                                                    }}
                                                                />
                                                            </div>
                                                            <span className="tabular-nums">
                                                                {m.stock} /{' '}
                                                                {m.min} {m.uom}
                                                            </span>
                                                        </div>
                                                    </TableCell>
                                                    <TableCell className="text-right font-semibold text-rose-600 tabular-nums">
                                                        {m.min - m.stock}{' '}
                                                        {m.uom}
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </CompactTable>
                                    </Panel>
                                </ModuleSection>
                            )
                        }
                    </Deferred>
                )}

                {scope.pdm && (
                    <Deferred
                        data="pdm"
                        fallback={<ModuleSkeleton moduleKey="pdm" />}
                    >
                        {() =>
                            pdm && (
                                <ModuleSection
                                    moduleKey="pdm"
                                    kpis={pdm.kpis}
                                    period={period}
                                    periodLabel={periodLabel}
                                >
                                    <Panel
                                        title="Tren Vibrasi Mesin"
                                        subtitle={`${trendLabel} · nilai tertinggi uji vibrasi (mm/s, ISO 10816)`}
                                        className="lg:col-span-8"
                                    >
                                        {pdm.vibration.series.length === 0 ? (
                                            <NoData />
                                        ) : (
                                            <LinesChart
                                                data={pdm.vibration}
                                                threshold={
                                                    pdm.vibration.threshold
                                                }
                                                thresholdLabel="Batas alarm"
                                                colors={[
                                                    'text-chart-1',
                                                    'text-emerald-500',
                                                    'text-rose-500',
                                                ]}
                                            />
                                        )}
                                    </Panel>
                                    <Panel
                                        title="Kondisi Aset"
                                        subtitle="Hasil pengukuran terakhir"
                                        className="lg:col-span-4"
                                    >
                                        <Donut
                                            data={pdm.condition}
                                            centerLabel="Aset"
                                            colors={STATUS_COLORS}
                                        />
                                    </Panel>
                                    <Panel
                                        title="Rencana vs Realisasi Pengukuran"
                                        subtitle={trendLabel}
                                        className="lg:col-span-5"
                                    >
                                        <BarsChart
                                            data={pdm.realisasi}
                                            colors={[
                                                'text-slate-400',
                                                'text-rose-500',
                                            ]}
                                        />
                                    </Panel>
                                    <Panel
                                        title="Kesehatan Aset"
                                        subtitle="Uji vibrasi & kualitas pelumas terakhir per mesin"
                                        className="lg:col-span-7"
                                    >
                                        <CompactTable
                                            empty={pdm.assets.length === 0}
                                            head={[
                                                { label: 'Aset' },
                                                {
                                                    label: 'Vibrasi (mm/s)',
                                                    align: 'right',
                                                },
                                                { label: 'Kualitas Oli' },
                                                { label: 'Status' },
                                            ]}
                                        >
                                            {pdm.assets.map((a) => (
                                                <TableRow key={a.asset}>
                                                    <TableCell className="font-medium">
                                                        {a.asset}
                                                    </TableCell>
                                                    <TableCell
                                                        className={cn(
                                                            'text-right tabular-nums',
                                                            (a.vibration ?? 0) >
                                                                7.1 &&
                                                                'font-semibold text-rose-600',
                                                        )}
                                                    >
                                                        {a.vibration === null
                                                            ? '—'
                                                            : formatValue(
                                                                  a.vibration,
                                                                  'decimal',
                                                              )}
                                                    </TableCell>
                                                    <TableCell className="text-muted-foreground">
                                                        {a.oil}
                                                    </TableCell>
                                                    <TableCell>
                                                        <StatusBadge
                                                            tone={a.status_tone}
                                                        >
                                                            {a.status}
                                                        </StatusBadge>
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </CompactTable>
                                    </Panel>
                                </ModuleSection>
                            )
                        }
                    </Deferred>
                )}

                {scope.up_kendari && (
                    <Deferred
                        data="up_kendari"
                        fallback={<UpKendariDashboardSkeleton />}
                    >
                        {() =>
                            upKendari && (
                                <UpKendariDashboardSection
                                    data={upKendari}
                                    trend={trendLabel}
                                    past={
                                        period.closed ? periodLabel : undefined
                                    }
                                />
                            )
                        }
                    </Deferred>
                )}

                {unitRows.length > 0 && (
                    <section
                        id="modul-unit"
                        className="flex scroll-mt-20 flex-col gap-3"
                    >
                        <div className="flex flex-wrap items-center gap-3 border-b border-border pb-2">
                            <span className="flex size-5 items-center justify-center text-primary">
                                <Factory className="size-4" />
                            </span>
                            <div>
                                <h2 className="text-base leading-tight font-semibold text-foreground">
                                    Unit Pembangkit
                                </h2>
                                <p className="text-[13px] text-muted-foreground">
                                    Data aktual status dan kapasitas master unit
                                </p>
                            </div>
                        </div>
                        <div className="grid grid-cols-1 gap-3 lg:grid-cols-12">
                            <Panel
                                title="Daftar Unit Pembangkit"
                                subtitle={`${unitRows.length} unit dalam cakupan Anda`}
                                className="lg:col-span-12"
                                action={
                                    can('unit.view_any') ? (
                                        <Link
                                            href={units.index()}
                                            className="shrink-0 text-[12px] font-medium text-primary hover:underline"
                                        >
                                            Lihat semua
                                        </Link>
                                    ) : undefined
                                }
                            >
                                {statusBreakdown.length > 0 && (
                                    <div className="flex flex-wrap gap-2">
                                        {statusBreakdown.map((s) => (
                                            <span
                                                key={s.status}
                                                className="inline-flex items-center gap-1.5 rounded-md border border-border px-2 py-1 text-[13px]"
                                            >
                                                <StatusBadge tone={s.tone}>
                                                    {s.label}
                                                </StatusBadge>
                                                <span className="font-semibold tabular-nums">
                                                    {s.total}
                                                </span>
                                            </span>
                                        ))}
                                    </div>
                                )}
                                <CompactTable
                                    head={[
                                        { label: 'Unit' },
                                        { label: 'Unit Layanan' },
                                        { label: 'Tipe' },
                                        { label: 'Status' },
                                        {
                                            label: 'Kapasitas (MW)',
                                            align: 'right',
                                        },
                                    ]}
                                >
                                    {unitRows.slice(0, 8).map((unit) => (
                                        <TableRow key={unit.id}>
                                            <TableCell>
                                                <span className="font-medium">
                                                    {unit.name}
                                                </span>
                                                <span className="block text-[11px] text-muted-foreground">
                                                    {unit.code}
                                                </span>
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {unit.service_unit ??
                                                    'UP Kendari'}
                                            </TableCell>
                                            <TableCell>{unit.type}</TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    tone={unit.status_tone}
                                                >
                                                    {unit.status_label}
                                                </StatusBadge>
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {unit.installed_capacity_mw ??
                                                    '—'}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </CompactTable>
                            </Panel>
                        </div>
                    </section>
                )}

                {!anyData && (
                    <EmptyState
                        title="Belum ada data"
                        description="Belum ada data dalam cakupan akses Anda untuk ditampilkan."
                    />
                )}
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
