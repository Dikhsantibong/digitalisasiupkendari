import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowDownRight,
    ArrowUpRight,
    ExternalLink,
    Minus,
    NotebookPen,
} from 'lucide-react';
import { useState } from 'react';
import {
    BarsChart,
    Donut,
    formatValue,
    LinesChart,
    Panel,
    SERIES,
} from '@/components/dashboard/charts';
import type {
    Datum,
    MultiSeries,
    ValueFormat,
} from '@/components/dashboard/charts';
import {
    filterQuery,
    MonitoringFilterBar,
    MonitoringTabs,
} from '@/components/monitoring/shared';
import type {
    MonitoringCapabilities,
    MonitoringFilters,
    MonitoringOptions,
} from '@/components/monitoring/shared';
import { OperasiSelect } from '@/components/operasi/filter-select';
import { MachineStatusBadge } from '@/components/operator/machine-status-bar';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import monitoring from '@/routes/monitoring';

type HourlyMeta = {
    date: string;
    label: string;
    shift: string | null;
    operator_name: string | null;
    status: string | null;
    /** Status mesin of that logsheet (OPS / RSH / FO / MO / PO / MB); null = no logsheet. */
    machine_status?: string | null;
    machine_status_label?: string | null;
    machine_status_note?: string | null;
    filled_slots: number;
    avg: number | null;
    peak: number | null;
};

type MachineRow = {
    engine_id: number;
    unit_id: number;
    unit_name: string;
    machine_name: string;
    template_name: string;
    days_filled: number;
    prev_days_filled: number;
    days_delta: number;
    slots_filled: number;
    prev_slots_filled: number;
    avg_load: number | null;
    prev_avg_load: number | null;
    avg_load_delta_percent: number | null;
    peak_load: number | null;
    prev_peak_load: number | null;
    peak_load_delta_percent: number | null;
    last_log_date: string | null;
    last_log_label: string | null;
    last_shift: string | null;
    last_status: string | null;
    machine_status?: string | null;
    machine_status_label?: string | null;
    machine_status_note?: string | null;
    /** Days per status mesin this month, e.g. { OPS: 12, FO: 2 }. */
    status_days?: Record<string, number>;
    url: string;
};

type Props = {
    filters: MonitoringFilters;
    options: MonitoringOptions;
    capabilities?: MonitoringCapabilities;
    /** False for Koordinator / TL Pemeliharaan: no links to the Logsheet Operator pages. */
    can_open_logsheet: boolean;
    period_label: string;
    selection: {
        unit_id: number | null;
        unit_name: string;
        engine_id: number | null;
        engine_name: string;
        lembar: string | null;
        lembar_name: string | null;
        parameter_id: number | null;
        parameter_label: string;
        parameter_unit: string;
        log_date: string;
        compare_date: string;
        current_period_label: string;
        prev_period_label: string;
        logsheet_url: string;
    };
    logsheet_options: {
        machines: {
            id: number;
            unit_id: number;
            unit_name: string;
            name: string;
            label: string;
        }[];
        sheets: { key: string; name: string; interval: string | null }[];
        parameters: {
            id: number;
            code: string;
            label: string;
            short_label: string;
            unit_of_measure: string;
        }[];
        available_dates: {
            date: string;
            label: string;
            shift: string | null;
            status: string;
        }[];
    };
    kpis: {
        sheets_filled: number;
        prev_sheets_filled: number;
        sheets_delta_percent: number | null;
        slots_filled: number;
        prev_slots_filled: number;
        slots_delta_percent: number | null;
        avg_param: number | null;
        prev_avg_param: number | null;
        avg_param_delta_percent: number | null;
        peak_param: number | null;
        prev_peak_param: number | null;
        peak_param_delta_percent: number | null;
    };
    hourly_comparison: {
        has_data: boolean;
        labels: string[];
        series: MultiSeries['series'];
        threshold: number | null;
        threshold_label: string | null;
        unit_of_measure: string;
        avg_delta_percent: number | null;
        peak_delta_percent: number | null;
        current_meta: HourlyMeta;
        compare_meta: HourlyMeta;
    };
    daily_comparison: {
        has_data: boolean;
        labels: string[];
        metrics: {
            avg: MultiSeries;
            peak: MultiSeries;
            slots: MultiSeries;
        };
    };
    machine_comparison: {
        has_data: boolean;
        labels: string[];
        metrics: {
            avg_load: MultiSeries;
            peak_load: MultiSeries;
            days_filled: MultiSeries;
        };
    };
    shift_distribution: Datum[];
    /** Logsheets per status mesin this month (machine × day). */
    machine_status_distribution?: Datum[];
    machine_rows: MachineRow[];
};

type ChartViewMode = 'lines' | 'bars';

/** Donut colour of each status mesin (same family as the logsheet badges). */
const STATUS_DONUT_COLOR: Record<string, string> = {
    OPS: 'text-emerald-500',
    RSH: 'text-sky-500',
    FO: 'text-rose-500',
    MO: 'text-amber-500',
    PO: 'text-orange-500',
    MB: 'text-slate-400',
};
type DailyMetricKey = 'avg' | 'peak' | 'slots';
type MachineMetricKey = 'avg_load' | 'peak_load' | 'days_filled';

const DAILY_METRICS: { key: DailyMetricKey; label: string }[] = [
    { key: 'avg', label: 'Rata-rata' },
    { key: 'peak', label: 'Puncak' },
    { key: 'slots', label: 'Jam Terisi' },
];

const MACHINE_METRICS: { key: MachineMetricKey; label: string }[] = [
    { key: 'avg_load', label: 'Rata-rata Beban (kW)' },
    { key: 'peak_load', label: 'Beban Puncak (kW)' },
    { key: 'days_filled', label: 'Hari Terisi' },
];

function DeltaBadge({ delta }: { delta: number | null }) {
    if (delta === null) {
        return null;
    }

    const positive = delta > 0;
    const neutral = delta === 0;
    const Icon = neutral ? Minus : positive ? ArrowUpRight : ArrowDownRight;

    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center gap-0.5 rounded-sm px-1.5 py-0.5 text-[11.5px] font-semibold tabular-nums',
                neutral
                    ? 'bg-muted text-muted-foreground'
                    : positive
                      ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400'
                      : 'bg-rose-500/10 text-rose-700 dark:text-rose-400',
            )}
        >
            <Icon className="size-3" />
            {Math.abs(delta).toLocaleString('id-ID', {
                maximumFractionDigits: 1,
            })}
            %
        </span>
    );
}

function KpiCard({
    label,
    value,
    previous,
    previousLabel,
    delta,
    unit,
    format = 'number',
}: {
    label: string;
    value: number | null;
    previous: number | null;
    previousLabel: string;
    delta: number | null;
    unit?: string;
    format?: ValueFormat;
}) {
    return (
        <div className="flex min-w-0 flex-col gap-1.5 rounded-md border border-border bg-card p-3.5">
            <p className="truncate text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                {label}
            </p>
            <div className="flex items-end justify-between gap-2">
                <p className="truncate text-[22px] leading-none font-semibold text-foreground tabular-nums">
                    {value === null ? '—' : formatValue(value, format)}
                    {unit && value !== null && (
                        <span className="ml-1 text-xs font-normal text-muted-foreground">
                            {unit}
                        </span>
                    )}
                </p>
                <DeltaBadge delta={delta} />
            </div>
            <p className="truncate text-xs text-muted-foreground">
                {previousLabel}:{' '}
                <span className="font-medium text-foreground tabular-nums">
                    {previous === null ? '—' : formatValue(previous, format)}
                    {unit && previous !== null ? ` ${unit}` : ''}
                </span>
            </p>
        </div>
    );
}

function ChartModeToggle({
    mode,
    onChange,
    label,
}: {
    mode: ChartViewMode;
    onChange: (next: ChartViewMode) => void;
    label: string;
}) {
    return (
        <div
            className="inline-flex gap-1 rounded-md border border-border bg-muted/60 p-0.5"
            role="tablist"
            aria-label={label}
        >
            {(
                [
                    ['lines', 'Garis 3D'],
                    ['bars', 'Batang 3D'],
                ] as const
            ).map(([key, title]) => (
                <button
                    key={key}
                    type="button"
                    role="tab"
                    aria-selected={mode === key}
                    onClick={() => onChange(key)}
                    className={cn(
                        'cursor-pointer rounded-[4px] px-2 py-1 text-[11px] font-medium transition-colors',
                        mode === key
                            ? 'bg-background text-foreground shadow-xs'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {title}
                </button>
            ))}
        </div>
    );
}

function MetaStrip({
    title,
    meta,
    unit,
    accentClass,
}: {
    title: string;
    meta: HourlyMeta;
    unit: string;
    accentClass: string;
}) {
    return (
        <div className="flex flex-col gap-1 rounded-md border border-border bg-muted/40 px-3 py-2 text-[12px]">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="flex items-center gap-1.5 font-semibold text-foreground">
                    <span
                        className={cn(
                            'size-2 rounded-full bg-current',
                            accentClass,
                        )}
                    />
                    {title}: {meta.label}
                </span>
                <span className="flex flex-wrap items-center gap-1.5">
                    {meta.machine_status && (
                        <MachineStatusBadge
                            code={meta.machine_status}
                            className="py-0.5"
                        />
                    )}
                    {meta.status && (
                        <span className="rounded bg-background px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground">
                            {meta.status}
                            {meta.shift ? ` · Shift ${meta.shift}` : ''}
                        </span>
                    )}
                </span>
            </div>
            {meta.machine_status && meta.machine_status !== 'OPS' && (
                <p className="text-[11.5px] text-amber-700 dark:text-amber-300">
                    Mesin {meta.machine_status_label}
                    {meta.machine_status_note
                        ? ` — ${meta.machine_status_note}`
                        : ''}
                    : logsheet tidak diisi saat mesin tidak OPS.
                </p>
            )}
            <div className="flex flex-wrap gap-x-3 gap-y-0.5 text-muted-foreground tabular-nums">
                <span>
                    Slot terisi:{' '}
                    <b className="text-foreground">{meta.filled_slots}</b>
                </span>
                <span>
                    Rata-rata:{' '}
                    <b className="text-foreground">
                        {meta.avg === null
                            ? '—'
                            : `${formatValue(meta.avg, 'decimal')}${unit ? ` ${unit}` : ''}`}
                    </b>
                </span>
                <span>
                    Puncak:{' '}
                    <b className="text-foreground">
                        {meta.peak === null
                            ? '—'
                            : `${formatValue(meta.peak, 'decimal')}${unit ? ` ${unit}` : ''}`}
                    </b>
                </span>
                {meta.operator_name && (
                    <span>
                        Operator:{' '}
                        <b className="text-foreground">{meta.operator_name}</b>
                    </span>
                )}
            </div>
        </div>
    );
}

/**
 * Monitoring Logsheet (Koordinator Operasi, TL Operasi, TL Ophar, Project
 * Leader, Koordinator & TL Pemeliharaan, Super Admin): grafik 3D perbandingan logsheet per jam vs logsheet
 * sebelumnya, tren harian bulan ini vs bulan lalu, perbandingan antar mesin,
 * dan distribusi shift pengisian.
 */
export default function MonitoringLogsheet({
    filters,
    options,
    capabilities,
    can_open_logsheet,
    period_label,
    selection,
    logsheet_options,
    kpis,
    hourly_comparison,
    daily_comparison,
    machine_comparison,
    shift_distribution,
    machine_status_distribution = [],
    machine_rows,
}: Props) {
    const [hourlyView, setHourlyView] = useState<ChartViewMode>('lines');
    const [dailyView, setDailyView] = useState<ChartViewMode>('bars');
    const [dailyMetric, setDailyMetric] = useState<DailyMetricKey>('avg');
    const [machineMetric, setMachineMetric] =
        useState<MachineMetricKey>('avg_load');

    const navigate = (
        patch: Partial<{
            engine_id: number | null;
            lembar: string | null;
            parameter_id: number | null;
            log_date: string | null;
            compare_date: string | null;
        }>,
    ) => {
        const next = {
            engine_id: selection.engine_id,
            lembar: selection.lembar,
            parameter_id: selection.parameter_id,
            log_date: selection.log_date,
            compare_date: selection.compare_date,
            ...patch,
        };

        const query: Record<string, string | number> = {
            ...filterQuery(filters),
        };

        if (next.engine_id) {
            query.engine_id = next.engine_id;
        }

        if (next.lembar) {
            query.lembar = next.lembar;
        }

        if (next.parameter_id) {
            query.parameter_id = next.parameter_id;
        }

        if (next.log_date) {
            query.log_date = next.log_date;
        }

        if (next.compare_date) {
            query.compare_date = next.compare_date;
        }

        router.get(monitoring.logsheet().url, query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const unitSuffix = selection.parameter_unit
        ? ` ${selection.parameter_unit}`
        : '';
    const activeDailyData = daily_comparison.metrics[dailyMetric];
    const activeMachineData = machine_comparison.metrics[machineMetric];

    return (
        <>
            <Head title="Monitoring — Logsheet" />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Monitoring Logsheet"
                    description={`Grafik 3D kinerja logsheet operator & perbandingan terhadap logsheet sebelumnya — ${period_label}.`}
                    actions={
                        can_open_logsheet ? (
                            <Button asChild size="sm" variant="outline">
                                <Link href={selection.logsheet_url}>
                                    <NotebookPen className="size-4" />
                                    Buka Logsheet Operator
                                </Link>
                            </Button>
                        ) : undefined
                    }
                />

                <MonitoringTabs filters={filters} capabilities={capabilities} />

                <MonitoringFilterBar
                    url={monitoring.logsheet().url}
                    filters={filters}
                    options={options}
                >
                    {logsheet_options.machines.length > 0 && (
                        <OperasiSelect
                            label="Mesin"
                            className="w-52"
                            value={
                                selection.engine_id
                                    ? String(selection.engine_id)
                                    : ''
                            }
                            onChange={(value) =>
                                navigate({
                                    engine_id: Number(value),
                                    lembar: null,
                                    parameter_id: null,
                                    log_date: null,
                                    compare_date: null,
                                })
                            }
                            options={logsheet_options.machines.map((m) => ({
                                value: String(m.id),
                                label: m.label,
                            }))}
                        />
                    )}
                    {logsheet_options.sheets.length > 1 && (
                        <OperasiSelect
                            label="Lembar"
                            className="w-48"
                            value={selection.lembar ?? ''}
                            onChange={(value) =>
                                navigate({
                                    lembar: value,
                                    parameter_id: null,
                                })
                            }
                            options={logsheet_options.sheets.map((s) => ({
                                value: s.key,
                                label: s.interval
                                    ? `${s.name} (${s.interval})`
                                    : s.name,
                            }))}
                        />
                    )}
                    {logsheet_options.parameters.length > 0 && (
                        <OperasiSelect
                            label="Parameter"
                            className="w-56"
                            value={
                                selection.parameter_id
                                    ? String(selection.parameter_id)
                                    : ''
                            }
                            onChange={(value) =>
                                navigate({ parameter_id: Number(value) })
                            }
                            options={logsheet_options.parameters.map((p) => ({
                                value: String(p.id),
                                label: p.unit_of_measure
                                    ? `${p.label} (${p.unit_of_measure})`
                                    : p.label,
                            }))}
                        />
                    )}
                    <label className="flex flex-col gap-1 text-[13px]">
                        <span className="text-muted-foreground">
                            Tanggal Logsheet
                        </span>
                        <input
                            type="date"
                            value={selection.log_date}
                            onChange={(e) =>
                                navigate({
                                    log_date: e.target.value || null,
                                    compare_date: null,
                                })
                            }
                            className="h-9 rounded-md border border-input bg-background px-2.5 text-[13px] text-foreground shadow-xs"
                        />
                    </label>
                    <label className="flex flex-col gap-1 text-[13px]">
                        <span className="text-muted-foreground">
                            Pembanding Sebelumnya
                        </span>
                        <input
                            type="date"
                            value={selection.compare_date}
                            onChange={(e) =>
                                navigate({
                                    compare_date: e.target.value || null,
                                })
                            }
                            className="h-9 rounded-md border border-input bg-background px-2.5 text-[13px] text-foreground shadow-xs"
                        />
                    </label>
                </MonitoringFilterBar>

                {logsheet_options.available_dates.length > 0 && (
                    <div className="flex flex-wrap items-center gap-1.5 text-xs">
                        <span className="font-medium text-muted-foreground">
                            Tanggal logsheet tersimpan ({selection.engine_name}
                            ):
                        </span>
                        {logsheet_options.available_dates
                            .slice(0, 8)
                            .map((item) => {
                                const isCurrent =
                                    item.date === selection.log_date;
                                const isCompare =
                                    item.date === selection.compare_date;

                                return (
                                    <button
                                        key={item.date}
                                        type="button"
                                        onClick={() =>
                                            navigate({
                                                log_date: item.date,
                                                compare_date: null,
                                            })
                                        }
                                        className={cn(
                                            'cursor-pointer rounded-md border px-2 py-1 text-[11.5px] font-medium transition',
                                            isCurrent
                                                ? 'border-primary bg-primary/10 text-primary'
                                                : isCompare
                                                  ? 'border-chart-4/60 bg-chart-4/10 text-foreground'
                                                  : 'border-border bg-card text-muted-foreground hover:bg-muted hover:text-foreground',
                                        )}
                                    >
                                        {item.label}
                                        {isCurrent
                                            ? ' · Utama'
                                            : isCompare
                                              ? ' · Pembanding'
                                              : ''}
                                    </button>
                                );
                            })}
                    </div>
                )}

                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <KpiCard
                        label="Lembar Logsheet Terisi"
                        value={kpis.sheets_filled}
                        previous={kpis.prev_sheets_filled}
                        previousLabel={selection.prev_period_label}
                        delta={kpis.sheets_delta_percent}
                        unit="lembar"
                    />
                    <KpiCard
                        label="Total Slot Jam Terisi"
                        value={kpis.slots_filled}
                        previous={kpis.prev_slots_filled}
                        previousLabel={selection.prev_period_label}
                        delta={kpis.slots_delta_percent}
                        unit="jam"
                    />
                    <KpiCard
                        label={`Rata-rata ${selection.parameter_label}`}
                        value={kpis.avg_param}
                        previous={kpis.prev_avg_param}
                        previousLabel={selection.prev_period_label}
                        delta={kpis.avg_param_delta_percent}
                        unit={selection.parameter_unit}
                        format="decimal"
                    />
                    <KpiCard
                        label={`Puncak ${selection.parameter_label}`}
                        value={kpis.peak_param}
                        previous={kpis.prev_peak_param}
                        previousLabel={selection.prev_period_label}
                        delta={kpis.peak_param_delta_percent}
                        unit={selection.parameter_unit}
                        format="decimal"
                    />
                </div>

                <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
                    <Panel
                        title={`Perbandingan Logsheet Per Jam — ${selection.parameter_label}${unitSuffix}`}
                        subtitle={`${selection.engine_name} · ${hourly_comparison.current_meta.label} vs ${hourly_comparison.compare_meta.label}`}
                        className="lg:col-span-12"
                        action={
                            <div className="flex flex-wrap items-center gap-2">
                                <DeltaBadge
                                    delta={hourly_comparison.avg_delta_percent}
                                />
                                <ChartModeToggle
                                    mode={hourlyView}
                                    onChange={setHourlyView}
                                    label="Tipe grafik perbandingan per jam"
                                />
                            </div>
                        }
                    >
                        {!hourly_comparison.has_data ||
                        hourly_comparison.labels.length === 0 ? (
                            <p className="py-8 text-center text-[13px] text-muted-foreground">
                                Belum ada pembacaan {selection.parameter_label}{' '}
                                pada tanggal{' '}
                                {hourly_comparison.current_meta.label} maupun{' '}
                                {hourly_comparison.compare_meta.label}.
                            </p>
                        ) : hourlyView === 'lines' ? (
                            <LinesChart
                                data={{
                                    labels: hourly_comparison.labels,
                                    series: hourly_comparison.series,
                                }}
                                threshold={
                                    hourly_comparison.threshold ?? undefined
                                }
                                thresholdLabel={
                                    hourly_comparison.threshold_label ??
                                    undefined
                                }
                                colors={[SERIES[0], SERIES[1]]}
                            />
                        ) : (
                            <div className="overflow-x-auto pb-1 lg:overflow-visible">
                                <div className="min-w-[680px] lg:min-w-0">
                                    <BarsChart
                                        data={{
                                            labels: hourly_comparison.labels,
                                            series: hourly_comparison.series,
                                        }}
                                        mode="grouped"
                                        format="decimal"
                                        colors={[SERIES[0], SERIES[1]]}
                                        height="h-60"
                                        viewWidth={900}
                                        rotateLabels={
                                            hourly_comparison.labels.length > 16
                                        }
                                    />
                                </div>
                            </div>
                        )}
                        <div className="grid gap-2.5 pt-1 md:grid-cols-2">
                            <MetaStrip
                                title="Logsheet Utama"
                                meta={hourly_comparison.current_meta}
                                unit={selection.parameter_unit}
                                accentClass={SERIES[0]}
                            />
                            <MetaStrip
                                title="Logsheet Sebelumnya"
                                meta={hourly_comparison.compare_meta}
                                unit={selection.parameter_unit}
                                accentClass={SERIES[1]}
                            />
                        </div>
                    </Panel>

                    <Panel
                        title={`Perbandingan Harian (${selection.current_period_label} vs ${selection.prev_period_label})`}
                        subtitle={`${selection.engine_name} · Parameter ${selection.parameter_label}${unitSuffix}`}
                        className="lg:col-span-8"
                        action={
                            <div className="flex flex-wrap items-center gap-2">
                                <div
                                    className="inline-flex flex-wrap gap-1 rounded-md border border-border bg-muted/60 p-0.5"
                                    role="tablist"
                                    aria-label="Metrik grafik harian"
                                >
                                    {DAILY_METRICS.map((item) => (
                                        <button
                                            key={item.key}
                                            type="button"
                                            role="tab"
                                            aria-selected={
                                                dailyMetric === item.key
                                            }
                                            onClick={() =>
                                                setDailyMetric(item.key)
                                            }
                                            className={cn(
                                                'cursor-pointer rounded-[4px] px-2 py-1 text-[11px] font-medium transition-colors',
                                                dailyMetric === item.key
                                                    ? 'bg-background text-foreground shadow-xs'
                                                    : 'text-muted-foreground hover:text-foreground',
                                            )}
                                        >
                                            {item.label}
                                        </button>
                                    ))}
                                </div>
                                <ChartModeToggle
                                    mode={dailyView}
                                    onChange={setDailyView}
                                    label="Tipe grafik perbandingan harian"
                                />
                            </div>
                        }
                    >
                        {!daily_comparison.has_data ||
                        activeDailyData.labels.length === 0 ? (
                            <p className="py-8 text-center text-[13px] text-muted-foreground">
                                Belum ada data harian untuk{' '}
                                {selection.engine_name} pada{' '}
                                {selection.current_period_label} maupun{' '}
                                {selection.prev_period_label}.
                            </p>
                        ) : dailyView === 'bars' ? (
                            <div className="overflow-x-auto pb-1 lg:overflow-visible">
                                <div className="min-w-[640px] lg:min-w-0">
                                    <BarsChart
                                        data={activeDailyData}
                                        mode="grouped"
                                        format={
                                            dailyMetric === 'slots'
                                                ? 'number'
                                                : 'decimal'
                                        }
                                        colors={[SERIES[0], SERIES[1]]}
                                        height="h-60"
                                        viewWidth={760}
                                    />
                                </div>
                            </div>
                        ) : (
                            <LinesChart
                                data={activeDailyData}
                                colors={[SERIES[0], SERIES[1]]}
                            />
                        )}
                    </Panel>

                    <Panel
                        title="Distribusi Shift Pengisian"
                        subtitle={`${selection.current_period_label} · Lembar per shift`}
                        className="lg:col-span-4"
                    >
                        <Donut
                            data={shift_distribution}
                            centerLabel="Lembar"
                            colors={[
                                SERIES[0],
                                SERIES[2],
                                SERIES[1],
                                SERIES[3],
                                SERIES[5],
                            ]}
                        />
                    </Panel>

                    <Panel
                        title="Status Mesin"
                        subtitle={`${selection.current_period_label} · hari per status (semua mesin)`}
                        className="lg:col-span-4"
                    >
                        <Donut
                            data={machine_status_distribution}
                            centerLabel="Hari"
                            colors={machine_status_distribution.map(
                                (d) =>
                                    STATUS_DONUT_COLOR[d.label.split(' ')[0]] ??
                                    'text-slate-400',
                            )}
                        />
                    </Panel>

                    <Panel
                        title="Perbandingan Antar Mesin"
                        subtitle={`${selection.current_period_label} vs ${selection.prev_period_label}`}
                        className="lg:col-span-8"
                        action={
                            machine_comparison.labels.length > 0 ? (
                                <div
                                    className="inline-flex flex-wrap gap-1 rounded-md border border-border bg-muted/60 p-0.5"
                                    role="tablist"
                                    aria-label="Metrik grafik perbandingan mesin"
                                >
                                    {MACHINE_METRICS.map((item) => (
                                        <button
                                            key={item.key}
                                            type="button"
                                            role="tab"
                                            aria-selected={
                                                machineMetric === item.key
                                            }
                                            onClick={() =>
                                                setMachineMetric(item.key)
                                            }
                                            className={cn(
                                                'cursor-pointer rounded-[4px] px-2 py-1 text-[11px] font-medium transition-colors',
                                                machineMetric === item.key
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
                        {machine_comparison.labels.length === 0 ||
                        !machine_comparison.has_data ? (
                            <p className="py-8 text-center text-[13px] text-muted-foreground">
                                Belum ada data perbandingan logsheet antar mesin
                                pada periode ini.
                            </p>
                        ) : (
                            <div className="overflow-x-auto pb-1 lg:overflow-visible">
                                <div
                                    className={cn(
                                        machine_comparison.labels.length > 5 &&
                                            'min-w-[680px] lg:min-w-0',
                                    )}
                                >
                                    <BarsChart
                                        data={activeMachineData}
                                        mode="grouped"
                                        format={
                                            machineMetric === 'days_filled'
                                                ? 'number'
                                                : 'decimal'
                                        }
                                        colors={[SERIES[0], SERIES[1]]}
                                        height="h-60"
                                        viewWidth={Math.max(
                                            600,
                                            machine_comparison.labels.length *
                                                96,
                                        )}
                                        rotateLabels={
                                            machine_comparison.labels.length > 5
                                        }
                                    />
                                </div>
                            </div>
                        )}
                    </Panel>

                    <Panel
                        title="Rekap & Perbandingan Logsheet per Mesin"
                        subtitle={`${selection.current_period_label} dibandingkan dengan ${selection.prev_period_label}`}
                        className="lg:col-span-12"
                    >
                        <div className="-mx-4 -mb-4 overflow-x-auto border-t border-border">
                            <table className="w-full text-left text-[13px]">
                                <thead className="bg-secondary">
                                    <tr>
                                        {(options.units?.length ?? 0) > 1 && (
                                            <th className="h-9 px-3 text-xs font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase">
                                                Unit
                                            </th>
                                        )}
                                        <th className="h-9 px-3 text-xs font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase">
                                            Mesin
                                        </th>
                                        <th className="h-9 px-3 text-xs font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase">
                                            Status Mesin
                                        </th>
                                        <th className="h-9 px-3 text-xs font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase">
                                            Hari Terisi
                                        </th>
                                        <th className="h-9 px-3 text-xs font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase">
                                            Slot Jam
                                        </th>
                                        <th className="h-9 px-3 text-xs font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase">
                                            Rata-rata Beban (kW)
                                        </th>
                                        <th className="h-9 px-3 text-xs font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase">
                                            Beban Puncak (kW)
                                        </th>
                                        <th className="h-9 px-3 text-xs font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase">
                                            Logsheet Terakhir
                                        </th>
                                        {can_open_logsheet && (
                                            <th className="h-9 px-3 text-right text-xs font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase">
                                                Aksi
                                            </th>
                                        )}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {machine_rows.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={
                                                    7 +
                                                    ((options.units?.length ??
                                                        0) > 1
                                                        ? 1
                                                        : 0) +
                                                    (can_open_logsheet ? 1 : 0)
                                                }
                                                className="px-4 py-6 text-center text-muted-foreground"
                                            >
                                                Belum ada mesin aktif pada unit
                                                ini.
                                            </td>
                                        </tr>
                                    ) : (
                                        machine_rows.map((row) => (
                                            <tr
                                                key={row.engine_id}
                                                className={cn(
                                                    row.engine_id ===
                                                        selection.engine_id &&
                                                        'bg-primary/5',
                                                )}
                                            >
                                                {(options.units?.length ?? 0) >
                                                    1 && (
                                                    <td className="px-3 py-2 text-muted-foreground">
                                                        {row.unit_name}
                                                    </td>
                                                )}
                                                <td className="px-3 py-2 font-medium text-foreground">
                                                    <div>
                                                        {row.machine_name}
                                                    </div>
                                                    <div className="text-[11px] font-normal text-muted-foreground">
                                                        {row.template_name}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2">
                                                    {row.machine_status ? (
                                                        <div className="flex flex-col gap-1">
                                                            <span
                                                                className="flex items-center gap-1.5"
                                                                title={
                                                                    row.machine_status_note ??
                                                                    undefined
                                                                }
                                                            >
                                                                <MachineStatusBadge
                                                                    code={
                                                                        row.machine_status
                                                                    }
                                                                />
                                                                <span className="text-[11.5px] text-muted-foreground">
                                                                    {
                                                                        row.machine_status_label
                                                                    }
                                                                </span>
                                                            </span>
                                                            {row.status_days &&
                                                                Object.keys(
                                                                    row.status_days,
                                                                ).length >
                                                                    1 && (
                                                                    <span className="text-[11px] text-muted-foreground tabular-nums">
                                                                        {Object.entries(
                                                                            row.status_days,
                                                                        )
                                                                            .map(
                                                                                ([
                                                                                    code,
                                                                                    days,
                                                                                ]) =>
                                                                                    `${code} ${days}`,
                                                                            )
                                                                            .join(
                                                                                ' · ',
                                                                            )}{' '}
                                                                        hari
                                                                    </span>
                                                                )}
                                                        </div>
                                                    ) : (
                                                        <span className="text-xs text-muted-foreground">
                                                            —
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2 tabular-nums">
                                                    <span className="font-semibold text-foreground">
                                                        {row.days_filled}
                                                    </span>{' '}
                                                    <span className="text-xs text-muted-foreground">
                                                        (lalu{' '}
                                                        {row.prev_days_filled})
                                                    </span>
                                                </td>
                                                <td className="px-3 py-2 tabular-nums">
                                                    <span className="font-semibold text-foreground">
                                                        {row.slots_filled}
                                                    </span>{' '}
                                                    <span className="text-xs text-muted-foreground">
                                                        (lalu{' '}
                                                        {row.prev_slots_filled})
                                                    </span>
                                                </td>
                                                <td className="px-3 py-2 tabular-nums">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <span className="font-medium text-foreground">
                                                            {row.avg_load ===
                                                            null
                                                                ? '—'
                                                                : formatValue(
                                                                      row.avg_load,
                                                                      'decimal',
                                                                  )}
                                                        </span>
                                                        <DeltaBadge
                                                            delta={
                                                                row.avg_load_delta_percent
                                                            }
                                                        />
                                                    </div>
                                                    {row.prev_avg_load !==
                                                        null && (
                                                        <div className="text-[11px] text-muted-foreground">
                                                            Lalu:{' '}
                                                            {formatValue(
                                                                row.prev_avg_load,
                                                                'decimal',
                                                            )}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2 tabular-nums">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <span className="font-medium text-foreground">
                                                            {row.peak_load ===
                                                            null
                                                                ? '—'
                                                                : formatValue(
                                                                      row.peak_load,
                                                                      'decimal',
                                                                  )}
                                                        </span>
                                                        <DeltaBadge
                                                            delta={
                                                                row.peak_load_delta_percent
                                                            }
                                                        />
                                                    </div>
                                                    {row.prev_peak_load !==
                                                        null && (
                                                        <div className="text-[11px] text-muted-foreground">
                                                            Lalu:{' '}
                                                            {formatValue(
                                                                row.prev_peak_load,
                                                                'decimal',
                                                            )}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2 text-xs text-muted-foreground">
                                                    {row.last_log_label ? (
                                                        <div>
                                                            <div className="font-medium text-foreground">
                                                                {
                                                                    row.last_log_label
                                                                }
                                                            </div>
                                                            <div>
                                                                {row.last_status ??
                                                                    '—'}
                                                                {row.last_shift
                                                                    ? ` · Shift ${row.last_shift}`
                                                                    : ''}
                                                            </div>
                                                        </div>
                                                    ) : (
                                                        'Belum ada'
                                                    )}
                                                </td>
                                                {can_open_logsheet && (
                                                    <td className="px-3 py-2 text-right">
                                                        <Link
                                                            href={row.url}
                                                            className="inline-flex items-center gap-1 text-[12px] font-medium text-primary hover:underline"
                                                        >
                                                            Lihat Logsheet
                                                            <ExternalLink className="size-3" />
                                                        </Link>
                                                    </td>
                                                )}
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </Panel>
                </div>
            </div>
        </>
    );
}

MonitoringLogsheet.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Monitoring', href: monitoring.index() },
        { title: 'Logsheet', href: monitoring.logsheet() },
    ],
};
