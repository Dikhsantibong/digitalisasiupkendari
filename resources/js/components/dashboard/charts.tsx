/**
 * Dependency-free SVG charts for the dashboard and the monitoring pages.
 * Colours come from Tailwind text utilities driven through `currentColor`, so
 * every chart follows the corporate palette (--chart-*) and stays theme-aware.
 *
 * Flat by design (user, 2026-12-22): no 3D extrusion, bevels or shadows, and
 * every plot is drawn at its real pixel size (measured with a ResizeObserver)
 * so axis text is never stretched and stays readable at a glance.
 */
import { useEffect, useState } from 'react';
import type { MouseEvent, ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** Axis / label text size in px (the SVG is never scaled, so this is what the user sees). */
const AXIS_FONT = 11;

/** Approximate rendered width of a label, used to thin out axis labels before they collide. */
function textWidth(text: string, size = AXIS_FONT): number {
    return text.length * size * 0.58;
}

/** Measures a box so its SVG is drawn 1:1 with the screen. */
function useBoxSize(): [
    (node: HTMLDivElement | null) => void,
    { width: number; height: number },
] {
    const [node, setNode] = useState<HTMLDivElement | null>(null);
    const [size, setSize] = useState({ width: 0, height: 0 });

    useEffect(() => {
        if (node === null || typeof ResizeObserver === 'undefined') {
            return;
        }

        // The observer also fires once right after observe(): that is the first measure.
        const observer = new ResizeObserver(() => {
            const width = Math.round(node.clientWidth);
            const height = Math.round(node.clientHeight);
            setSize((prev) =>
                prev.width === width && prev.height === height
                    ? prev
                    : { width, height },
            );
        });
        observer.observe(node);

        return () => observer.disconnect();
    }, [node]);

    return [setNode, size];
}

/** Index of the slot under the pointer, or null outside the plot. */
function slotAt(
    event: MouseEvent<SVGSVGElement>,
    left: number,
    step: number,
    count: number,
    centred: boolean,
): number | null {
    const box = event.currentTarget.getBoundingClientRect();
    const x = event.clientX - box.left - left;
    const index = centred ? Math.round(x / step) : Math.floor(x / step);

    return index >= 0 && index < count ? index : null;
}

/** Path of a bar with rounded top corners, anchored flat on the baseline. */
function roundedTopBar(
    x: number,
    y: number,
    width: number,
    height: number,
    radius = 3,
): string {
    const r = Math.max(0, Math.min(radius, width / 2, height));

    return `M${x} ${y + height} V${y + r} Q${x} ${y} ${x + r} ${y} H${x + width - r} Q${x + width} ${y} ${x + width} ${y + r} V${y + height} Z`;
}

export const SERIES = [
    'text-chart-1',
    'text-chart-4',
    'text-emerald-500',
    'text-chart-5',
    'text-rose-500',
    'text-chart-3',
];

export type Datum = { label: string; value: number };
export type MultiSeries = {
    labels: string[];
    series: { name: string; values: number[] }[];
};
export type ValueFormat =
    'number' | 'decimal' | 'decimal3' | 'rupiah' | 'percent';

export function formatValue(
    value: number,
    format: ValueFormat = 'number',
): string {
    switch (format) {
        case 'rupiah':
            return formatRupiahShort(value);
        case 'decimal':
            return value.toLocaleString('id-ID', {
                minimumFractionDigits: 1,
                maximumFractionDigits: 1,
            });
        case 'decimal3':
            return value.toLocaleString('id-ID', {
                minimumFractionDigits: 3,
                maximumFractionDigits: 3,
            });
        case 'percent':
            return `${value.toLocaleString('id-ID', { maximumFractionDigits: 1 })}%`;
        default:
            return Math.round(value).toLocaleString('id-ID');
    }
}

/** Compact rupiah, e.g. "Rp 486,8 Jt" / "Rp 3,85 M". */
export function formatRupiahShort(value: number): string {
    if (Math.abs(value) >= 1e9) {
        return `Rp ${(value / 1e9).toLocaleString('id-ID', { maximumFractionDigits: 2 })} M`;
    }

    if (Math.abs(value) >= 1e6) {
        return `Rp ${(value / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 })} Jt`;
    }

    return `Rp ${Math.round(value).toLocaleString('id-ID')}`;
}

/** Rounds an axis maximum up to a tidy number. */
function niceMax(value: number): number {
    if (value <= 0) {
        return 1;
    }

    const magnitude = 10 ** Math.floor(Math.log10(value));
    const step = [1, 2, 2.5, 5, 10].find((s) => s * magnitude >= value) ?? 10;

    return step * magnitude;
}

/** Axis tick text: whole numbers once the scale is large, compact rupiah without the prefix. */
function tickText(value: number, format: ValueFormat, max: number): string {
    if (format === 'rupiah') {
        return formatRupiahShort(value).replace('Rp ', '');
    }

    if ((format === 'decimal' || format === 'decimal3') && max >= 100) {
        return formatValue(value, 'number');
    }

    return formatValue(value, format);
}

const GRID = [0, 0.25, 0.5, 0.75, 1];

/** A value that is really there (series may carry null for an empty slot). */
function isValue(value: unknown): value is number {
    return typeof value === 'number' && Number.isFinite(value);
}

export function Panel({
    title,
    subtitle,
    action,
    className,
    children,
}: {
    title: string;
    subtitle?: string;
    action?: ReactNode;
    className?: string;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'flex min-w-0 flex-col gap-3 rounded-md border border-border bg-card p-4',
                className,
            )}
        >
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <h3 className="truncate text-[13px] font-semibold text-foreground">
                        {title}
                    </h3>
                    {subtitle && (
                        <p className="truncate text-[11.5px] text-muted-foreground">
                            {subtitle}
                        </p>
                    )}
                </div>
                {action}
            </div>
            {children}
        </div>
    );
}

export function Legend({
    items,
}: {
    items: { label: string; colorClass: string; dashed?: boolean }[];
}) {
    return (
        <div className="flex flex-wrap gap-x-4 gap-y-1">
            {items.map((item) => (
                <span
                    key={item.label}
                    className="inline-flex items-center gap-1.5 text-[12px] text-muted-foreground"
                >
                    <span
                        className={cn(
                            'inline-block h-2.5 w-3.5 rounded-[2px]',
                            item.colorClass,
                        )}
                        style={
                            item.dashed
                                ? {
                                      borderTop: '2px dashed currentColor',
                                      height: 0,
                                  }
                                : { backgroundColor: 'currentColor' }
                        }
                    />
                    {item.label}
                </span>
            ))}
        </div>
    );
}

function Tooltip({
    x,
    y,
    width,
    children,
}: {
    x: number;
    y: number;
    width: number;
    children: ReactNode;
}) {
    const pct = width > 0 ? (x / width) * 100 : 50;
    const alignX =
        pct < 15
            ? '-translate-x-2'
            : pct > 85
              ? '-translate-x-[calc(100%-0.5rem)]'
              : '-translate-x-1/2';

    return (
        <div
            className={cn(
                'pointer-events-none absolute z-10 -translate-y-full rounded-md border border-border bg-popover px-2.5 py-1.5 text-[12px] whitespace-nowrap text-popover-foreground shadow-md',
                alignX,
            )}
            style={{ left: `${pct}%`, top: y }}
        >
            {children}
        </div>
    );
}

/** One "• Seri: nilai" line of a tooltip. */
function TooltipRow({
    name,
    colorClass,
    value,
}: {
    name: string;
    colorClass: string;
    value: string;
}) {
    return (
        <p className="flex items-center gap-1.5">
            <span
                className={cn('size-2 rounded-sm', colorClass)}
                style={{ backgroundColor: 'currentColor' }}
            />
            {name}: <span className="font-semibold tabular-nums">{value}</span>
        </p>
    );
}

/** Horizontal grid lines with their value labels on the left (and right for a line axis). */
function YAxis({
    left,
    right,
    y,
    max,
    format,
    rightAxis,
}: {
    left: number;
    right: number;
    y: (v: number) => number;
    max: number;
    format: ValueFormat;
    rightAxis?: { y: (v: number) => number; max: number; format: ValueFormat };
}) {
    return (
        <g>
            {GRID.map((f) => {
                const gy = y(max * f);

                return (
                    <g key={f}>
                        <line
                            x1={left}
                            x2={right}
                            y1={gy}
                            y2={gy}
                            className="text-border"
                            stroke="currentColor"
                            strokeDasharray={f === 0 ? undefined : '3 4'}
                            strokeOpacity={f === 0 ? 1 : 0.8}
                        />
                        <text
                            x={left - 8}
                            y={gy + 4}
                            textAnchor="end"
                            className="fill-muted-foreground"
                            fontSize={AXIS_FONT}
                        >
                            {tickText(max * f, format, max)}
                        </text>
                        {rightAxis && (
                            <text
                                x={right + 8}
                                y={rightAxis.y(rightAxis.max * f) + 4}
                                className="fill-muted-foreground"
                                fontSize={AXIS_FONT}
                            >
                                {tickText(
                                    rightAxis.max * f,
                                    rightAxis.format,
                                    rightAxis.max,
                                )}
                            </text>
                        )}
                    </g>
                );
            })}
        </g>
    );
}

/** A small trend line for KPI tiles. */
export function Sparkline({
    values,
    className,
}: {
    values: number[];
    className?: string;
}) {
    const W = 100;
    const H = 28;

    if (values.length === 0) {
        return <div className={cn('h-7 w-full', className)} aria-hidden />;
    }

    const min = Math.min(...values);
    const max = Math.max(...values);
    const range = max - min || 1;
    const x = (i: number) => (i / Math.max(1, values.length - 1)) * W;
    const y = (v: number) => H - 3 - ((v - min) / range) * (H - 6);
    const path = values
        .map(
            (v, i) =>
                `${i === 0 ? 'M' : 'L'}${x(i).toFixed(1)} ${y(v).toFixed(1)}`,
        )
        .join(' ');

    return (
        <svg
            viewBox={`0 0 ${W} ${H}`}
            className={cn('h-7 w-full', className)}
            preserveAspectRatio="none"
            aria-hidden
        >
            <path
                d={`${path} L${W} ${H} L0 ${H} Z`}
                fill="currentColor"
                fillOpacity={0.1}
            />
            <path
                d={path}
                fill="none"
                stroke="currentColor"
                strokeWidth={1.75}
                strokeLinejoin="round"
                vectorEffect="non-scaling-stroke"
            />
        </svg>
    );
}

/** Flat donut with the total in the centre and a value + percentage legend. */
export function Donut({
    data,
    centerLabel = 'Total',
    colors = SERIES,
}: {
    data: Datum[];
    centerLabel?: string;
    colors?: string[];
}) {
    const [active, setActive] = useState<number | null>(null);
    const total = data.reduce((s, d) => s + d.value, 0);

    if (total === 0) {
        return (
            <p className="py-8 text-center text-[13px] text-muted-foreground">
                Belum ada data.
            </p>
        );
    }

    const focus = active !== null ? data[active] : null;
    const size = 120;
    const r = 46;
    const stroke = 18;
    const circumference = 2 * Math.PI * r;
    const shown = data.filter((d) => d.value > 0).length;
    // A 2px gap between slices (none when one slice fills the ring).
    const gap = shown > 1 ? 2 : 0;
    const valueText = (focus?.value ?? total).toLocaleString('id-ID');
    const labelText = focus?.label ?? centerLabel;
    // Where each slice starts along the ring (sum of the slices before it).
    const starts = data.map(
        (_, i) =>
            (data
                .slice(0, i)
                .reduce((sum, d) => sum + Math.max(0, d.value), 0) /
                total) *
            circumference,
    );

    return (
        <div className="flex items-center gap-4">
            <svg
                viewBox={`0 0 ${size} ${size}`}
                className="size-32 shrink-0"
                role="img"
                onMouseLeave={() => setActive(null)}
            >
                <circle
                    cx={size / 2}
                    cy={size / 2}
                    r={r}
                    fill="none"
                    className="text-muted"
                    stroke="currentColor"
                    strokeWidth={stroke}
                />
                {data.map((d, i) => {
                    if (d.value <= 0) {
                        return null;
                    }

                    const length = (d.value / total) * circumference;
                    const dash = Math.max(0.5, length - gap);
                    const start = starts[i];

                    return (
                        <circle
                            key={d.label}
                            cx={size / 2}
                            cy={size / 2}
                            r={r}
                            fill="none"
                            className={cn(
                                colors[i % colors.length],
                                'cursor-pointer transition-opacity',
                            )}
                            stroke="currentColor"
                            strokeWidth={active === i ? stroke + 4 : stroke}
                            strokeDasharray={`${dash} ${circumference - dash}`}
                            strokeDashoffset={-start}
                            transform={`rotate(-90 ${size / 2} ${size / 2})`}
                            opacity={active === null || active === i ? 1 : 0.35}
                            onMouseEnter={() => setActive(i)}
                        />
                    );
                })}
                <text
                    x={size / 2}
                    y={size / 2 + 3}
                    textAnchor="middle"
                    className="fill-foreground"
                    fontSize={valueText.length > 6 ? 15 : 19}
                    fontWeight={700}
                >
                    {valueText}
                </text>
                <text
                    x={size / 2}
                    y={size / 2 + 17}
                    textAnchor="middle"
                    className="fill-muted-foreground"
                    fontSize={labelText.length > 14 ? 8 : 9.5}
                >
                    {labelText.length > 18
                        ? `${labelText.slice(0, 17)}…`
                        : labelText}
                </text>
            </svg>
            <ul className="flex min-w-0 flex-1 flex-col gap-1.5">
                {data.map((d, i) => (
                    <li
                        key={d.label}
                        className={cn(
                            'flex items-center gap-2 rounded-sm px-1 text-[12px]',
                            active === i && 'bg-muted',
                        )}
                        onMouseEnter={() => setActive(i)}
                        onMouseLeave={() => setActive(null)}
                    >
                        <span
                            className={cn(
                                'size-2.5 shrink-0 rounded-sm',
                                colors[i % colors.length],
                            )}
                            style={{ backgroundColor: 'currentColor' }}
                        />
                        <span className="truncate text-foreground">
                            {d.label}
                        </span>
                        <span className="ml-auto font-semibold text-foreground tabular-nums">
                            {d.value.toLocaleString('id-ID')}
                        </span>
                        <span className="w-9 text-right text-muted-foreground tabular-nums">
                            {Math.round((d.value / total) * 100)}%
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

type BarMode = 'grouped' | 'stacked';

/**
 * Vertical bars for one or more series (grouped or stacked), optionally with
 * the last series drawn as a line on a secondary axis. Labels that do not fit
 * are thinned out (or tilted when `rotateLabels`); few bars carry their value.
 */
export function BarsChart({
    data,
    mode = 'grouped',
    lineLast = false,
    format = 'number',
    lineFormat = 'number',
    colors = SERIES,
    height = 'h-52',
    rotateLabels = false,
}: {
    data: MultiSeries;
    mode?: BarMode;
    lineLast?: boolean;
    format?: ValueFormat;
    lineFormat?: ValueFormat;
    colors?: string[];
    height?: string;
    /** Kept for callers: the chart now always draws at its real width. */
    viewWidth?: number;
    rotateLabels?: boolean;
}) {
    const [boxRef, { width: W, height: H }] = useBoxSize();
    const [hover, setHover] = useState<number | null>(null);
    const barSeries = lineLast ? data.series.slice(0, -1) : data.series;
    const lineSeries = lineLast ? data.series[data.series.length - 1] : null;
    const n = data.labels.length || 1;

    const barTotals = data.labels.map((_, i) =>
        mode === 'stacked'
            ? barSeries.reduce((s, se) => s + (se.values[i] ?? 0), 0)
            : Math.max(0, ...barSeries.map((se) => se.values[i] ?? 0)),
    );
    const max = niceMax(Math.max(0, ...barTotals));
    const lineMax = lineSeries
        ? niceMax(Math.max(0, ...lineSeries.values.filter(isValue)))
        : 1;
    const tickWidth = Math.max(
        ...GRID.map((f) => textWidth(tickText(max * f, format, max))),
    );
    const lineTickWidth = lineSeries
        ? Math.max(
              ...GRID.map((f) =>
                  textWidth(tickText(lineMax * f, lineFormat, lineMax)),
              ),
          )
        : 0;
    const longestLabel = Math.max(0, ...data.labels.map((l) => textWidth(l)));
    const padL = Math.ceil(tickWidth) + 14;
    const padR = lineSeries ? Math.ceil(lineTickWidth) + 14 : 8;
    const padT = 18;
    const innerW = Math.max(10, W - padL - padR);
    const slot = innerW / n;
    const tilt = rotateLabels && longestLabel + 8 > slot;
    const maxChars = 18;
    const tiltHeight = Math.min(longestLabel, textWidth('x'.repeat(maxChars)));
    const padB = tilt ? Math.ceil(tiltHeight * 0.6) + 18 : 24;
    const innerH = Math.max(10, H - padT - padB);
    const labelEvery = tilt
        ? Math.max(1, Math.ceil((AXIS_FONT + 4) / slot))
        : Math.max(1, Math.ceil((longestLabel + 12) / slot));

    const y = (v: number) => padT + innerH - (v / max) * innerH;
    const yLine = (v: number) => padT + innerH - (v / lineMax) * innerH;
    const cx = (i: number) => padL + slot * i + slot / 2;
    const gap = 2;
    const groupW = Math.min(
        slot * 0.78,
        mode === 'stacked' ? 40 : 30 * barSeries.length,
    );
    const barW =
        mode === 'stacked'
            ? groupW
            : Math.max(
                  1.5,
                  (groupW - gap * (barSeries.length - 1)) / barSeries.length,
              );
    // Values on the bars only while they stay readable (few, wide bars).
    const showValues =
        barW >= 22 &&
        (mode === 'stacked' ? n : n * barSeries.length) <= 16 &&
        lineSeries === null;
    const linePts = lineSeries
        ? lineSeries.values.map((v, i) =>
              isValue(v) ? ([cx(i), yLine(v)] as const) : null,
          )
        : [];

    return (
        <div className="flex flex-col gap-2">
            <div
                ref={boxRef}
                className={cn('relative w-full', height)}
                onMouseLeave={() => setHover(null)}
            >
                {W > 0 && H > 0 && (
                    <svg
                        width={W}
                        height={H}
                        viewBox={`0 0 ${W} ${H}`}
                        className="block"
                        role="img"
                        onMouseMove={(e) =>
                            setHover(slotAt(e, padL, slot, n, false))
                        }
                    >
                        {hover !== null && (
                            <rect
                                x={padL + slot * hover}
                                y={padT}
                                width={slot}
                                height={innerH}
                                className="text-muted"
                                fill="currentColor"
                                opacity={0.7}
                            />
                        )}
                        <YAxis
                            left={padL}
                            right={W - padR}
                            y={y}
                            max={max}
                            format={format}
                            rightAxis={
                                lineSeries
                                    ? {
                                          y: yLine,
                                          max: lineMax,
                                          format: lineFormat,
                                      }
                                    : undefined
                            }
                        />
                        {data.labels.map((label, i) => {
                            let stackBase = 0;
                            const topSeries =
                                mode === 'stacked'
                                    ? barSeries.reduce(
                                          (last, se, s) =>
                                              (se.values[i] ?? 0) > 0
                                                  ? s
                                                  : last,
                                          -1,
                                      )
                                    : -1;

                            return (
                                <g key={`${label}-${i}`}>
                                    {barSeries.map((se, s) => {
                                        const v = se.values[i] ?? 0;
                                        const x =
                                            mode === 'stacked'
                                                ? cx(i) - barW / 2
                                                : cx(i) -
                                                  groupW / 2 +
                                                  s * (barW + gap);
                                        const top =
                                            mode === 'stacked'
                                                ? y(stackBase + v)
                                                : y(v);
                                        const bottom =
                                            mode === 'stacked'
                                                ? y(stackBase)
                                                : y(0);
                                        stackBase += v;

                                        if (v <= 0) {
                                            return null;
                                        }

                                        const h = Math.max(1, bottom - top);
                                        const rounded =
                                            mode === 'grouped' ||
                                            s === topSeries;

                                        return (
                                            <g
                                                key={se.name}
                                                className={
                                                    colors[s % colors.length]
                                                }
                                            >
                                                {rounded ? (
                                                    <path
                                                        d={roundedTopBar(
                                                            x,
                                                            top,
                                                            barW,
                                                            h,
                                                        )}
                                                        fill="currentColor"
                                                    />
                                                ) : (
                                                    <rect
                                                        x={x}
                                                        y={top}
                                                        width={barW}
                                                        height={h}
                                                        fill="currentColor"
                                                    />
                                                )}
                                                {mode === 'stacked' && (
                                                    <line
                                                        x1={x}
                                                        x2={x + barW}
                                                        y1={bottom}
                                                        y2={bottom}
                                                        stroke="var(--card)"
                                                        strokeWidth={1.5}
                                                    />
                                                )}
                                                {showValues &&
                                                    mode === 'grouped' && (
                                                        <text
                                                            x={x + barW / 2}
                                                            y={top - 5}
                                                            textAnchor="middle"
                                                            className="fill-foreground"
                                                            fontSize={10.5}
                                                            fontWeight={600}
                                                        >
                                                            {tickText(
                                                                v,
                                                                format,
                                                                max,
                                                            )}
                                                        </text>
                                                    )}
                                            </g>
                                        );
                                    })}
                                    {showValues &&
                                        mode === 'stacked' &&
                                        barTotals[i] > 0 && (
                                            <text
                                                x={cx(i)}
                                                y={y(barTotals[i]) - 5}
                                                textAnchor="middle"
                                                className="fill-foreground"
                                                fontSize={10.5}
                                                fontWeight={600}
                                            >
                                                {tickText(
                                                    barTotals[i],
                                                    format,
                                                    max,
                                                )}
                                            </text>
                                        )}
                                    {i % labelEvery === 0 &&
                                        (tilt ? (
                                            <text
                                                x={cx(i)}
                                                y={padT + innerH + 14}
                                                textAnchor="end"
                                                transform={`rotate(-35 ${cx(i)} ${padT + innerH + 14})`}
                                                className="fill-muted-foreground"
                                                fontSize={AXIS_FONT}
                                            >
                                                {label.length > maxChars
                                                    ? `${label.slice(0, maxChars - 1)}…`
                                                    : label}
                                            </text>
                                        ) : (
                                            <text
                                                x={cx(i)}
                                                y={padT + innerH + 16}
                                                textAnchor="middle"
                                                className="fill-muted-foreground"
                                                fontSize={AXIS_FONT}
                                            >
                                                {label}
                                            </text>
                                        ))}
                                </g>
                            );
                        })}
                        {lineSeries && (
                            <g
                                className={
                                    colors[barSeries.length % colors.length]
                                }
                                pointerEvents="none"
                            >
                                <path
                                    d={linePath(linePts)}
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth={2}
                                    strokeLinejoin="round"
                                    strokeLinecap="round"
                                />
                                {linePts.map((pt, i) =>
                                    pt && (n <= 31 || hover === i) ? (
                                        <circle
                                            key={i}
                                            cx={pt[0]}
                                            cy={pt[1]}
                                            r={hover === i ? 4.5 : 3}
                                            fill="currentColor"
                                            stroke="var(--card)"
                                            strokeWidth={1.5}
                                        />
                                    ) : null,
                                )}
                            </g>
                        )}
                    </svg>
                )}
                {hover !== null && (
                    <Tooltip x={cx(hover)} y={6} width={W}>
                        <p className="mb-0.5 font-semibold">
                            {data.labels[hover]}
                        </p>
                        {data.series.map((se, s) => {
                            const v = se.values[hover];

                            return (
                                <TooltipRow
                                    key={se.name}
                                    name={se.name}
                                    colorClass={colors[s % colors.length]}
                                    value={
                                        isValue(v)
                                            ? formatValue(
                                                  v,
                                                  lineSeries &&
                                                      s ===
                                                          data.series.length - 1
                                                      ? lineFormat
                                                      : format,
                                              )
                                            : '—'
                                    }
                                />
                            );
                        })}
                    </Tooltip>
                )}
            </div>
            <Legend
                items={data.series.map((se, s) => ({
                    label: se.name,
                    colorClass: colors[s % colors.length],
                }))}
            />
        </div>
    );
}

/** SVG path through the points; an empty slot (null) breaks the line. */
function linePath(points: (readonly [number, number] | null)[]): string {
    let path = '';
    let drawing = false;

    for (const pt of points) {
        if (pt === null) {
            drawing = false;

            continue;
        }

        path += `${drawing ? 'L' : 'M'}${pt[0].toFixed(1)} ${pt[1].toFixed(1)} `;
        drawing = true;
    }

    return path.trim();
}

/**
 * Multi-series line chart with an optional alarm threshold. Empty slots break
 * the line instead of dropping to zero; points are marked while they fit.
 */
export function LinesChart({
    data,
    threshold,
    thresholdLabel,
    colors = SERIES,
}: {
    data: MultiSeries;
    threshold?: number;
    thresholdLabel?: string;
    colors?: string[];
}) {
    const [boxRef, { width: W, height: H }] = useBoxSize();
    const [hover, setHover] = useState<number | null>(null);
    const n = data.labels.length;
    const values = data.series.flatMap((s) => s.values.filter(isValue));
    const max = niceMax(Math.max(threshold ?? 0, 0, ...values) * 1.05);
    const format: ValueFormat = max >= 100 ? 'number' : 'decimal';
    const tickWidth = Math.max(
        ...GRID.map((f) => textWidth(tickText(max * f, format, max))),
    );
    // The first and last x labels sit on the plot edges: leave room for half of each.
    const padL = Math.ceil(
        Math.max(tickWidth + 14, textWidth(data.labels[0] ?? '') / 2 + 4),
    );
    const padR = Math.ceil(
        Math.max(12, textWidth(data.labels[n - 1] ?? '') / 2 + 4),
    );
    const padT = 18;
    const padB = 24;
    const innerW = Math.max(10, W - padL - padR);
    const innerH = Math.max(10, H - padT - padB);
    const step = innerW / Math.max(1, n - 1);
    const x = (i: number) => padL + (n <= 1 ? innerW / 2 : step * i);
    const y = (v: number) => padT + innerH - (v / max) * innerH;
    const longestLabel = Math.max(0, ...data.labels.map((l) => textWidth(l)));
    const labelEvery = Math.max(1, Math.ceil((longestLabel + 12) / step));
    const showPoints = n <= 40;

    return (
        <div className="flex flex-col gap-2">
            <div
                ref={boxRef}
                className="relative h-56 w-full"
                onMouseLeave={() => setHover(null)}
            >
                {W > 0 && H > 0 && (
                    <svg
                        width={W}
                        height={H}
                        viewBox={`0 0 ${W} ${H}`}
                        className="block"
                        role="img"
                        onMouseMove={(e) =>
                            setHover(slotAt(e, padL, step, n, true))
                        }
                    >
                        <YAxis
                            left={padL}
                            right={W - padR}
                            y={y}
                            max={max}
                            format={format}
                        />
                        {threshold !== undefined && (
                            <g className="text-rose-500" pointerEvents="none">
                                <line
                                    x1={padL}
                                    x2={W - padR}
                                    y1={y(threshold)}
                                    y2={y(threshold)}
                                    stroke="currentColor"
                                    strokeWidth={1.5}
                                    strokeDasharray="6 4"
                                />
                                <text
                                    x={W - padR - 4}
                                    y={y(threshold) - 5}
                                    textAnchor="end"
                                    fill="currentColor"
                                    fontSize={AXIS_FONT}
                                    fontWeight={600}
                                >
                                    {thresholdLabel ?? 'Batas'}{' '}
                                    {formatValue(threshold, format)}
                                </text>
                            </g>
                        )}
                        {hover !== null && (
                            <line
                                x1={x(hover)}
                                x2={x(hover)}
                                y1={padT}
                                y2={padT + innerH}
                                className="text-muted-foreground"
                                stroke="currentColor"
                                strokeDasharray="3 3"
                            />
                        )}
                        {data.series.map((se, s) => {
                            const pts = se.values.map((v, i) =>
                                isValue(v) ? ([x(i), y(v)] as const) : null,
                            );

                            return (
                                <g
                                    key={se.name}
                                    className={colors[s % colors.length]}
                                    pointerEvents="none"
                                >
                                    <path
                                        d={linePath(pts)}
                                        fill="none"
                                        stroke="currentColor"
                                        strokeWidth={2}
                                        strokeLinejoin="round"
                                        strokeLinecap="round"
                                    />
                                    {pts.map((pt, i) =>
                                        pt && (showPoints || hover === i) ? (
                                            <circle
                                                key={i}
                                                cx={pt[0]}
                                                cy={pt[1]}
                                                r={hover === i ? 4.5 : 3}
                                                fill="currentColor"
                                                stroke="var(--card)"
                                                strokeWidth={1.5}
                                            />
                                        ) : null,
                                    )}
                                </g>
                            );
                        })}
                        {data.labels.map((label, i) =>
                            i % labelEvery === 0 ? (
                                <text
                                    key={`${label}-${i}`}
                                    x={x(i)}
                                    y={padT + innerH + 16}
                                    textAnchor="middle"
                                    className="fill-muted-foreground"
                                    fontSize={AXIS_FONT}
                                >
                                    {label}
                                </text>
                            ) : null,
                        )}
                    </svg>
                )}
                {hover !== null && (
                    <Tooltip x={x(hover)} y={6} width={W}>
                        <p className="mb-0.5 font-semibold">
                            {data.labels[hover]}
                        </p>
                        {data.series.map((se, s) => {
                            const v = se.values[hover];

                            return (
                                <TooltipRow
                                    key={se.name}
                                    name={se.name}
                                    colorClass={colors[s % colors.length]}
                                    value={
                                        isValue(v)
                                            ? formatValue(v, 'decimal')
                                            : '—'
                                    }
                                />
                            );
                        })}
                    </Tooltip>
                )}
            </div>
            <Legend
                items={[
                    ...data.series.map((se, s) => ({
                        label: se.name,
                        colorClass: colors[s % colors.length],
                    })),
                    ...(threshold !== undefined
                        ? [
                              {
                                  label: thresholdLabel ?? 'Batas',
                                  colorClass: 'text-rose-500',
                                  dashed: true,
                              },
                          ]
                        : []),
                ]}
            />
        </div>
    );
}

/**
 * Horizontal grouped bars: one row per category (e.g. per mesin) with its
 * name on the left and every value written at the end of its bar, so the
 * comparison reads at a glance however many categories there are. Rows are
 * sorted by the first series, largest first.
 */
export function HBarsChart({
    data,
    format = 'number',
    colors = SERIES,
    sort = true,
}: {
    data: MultiSeries;
    format?: ValueFormat;
    colors?: string[];
    sort?: boolean;
}) {
    const rows = data.labels.map((label, i) => ({
        key: `${label}-${i}`,
        label,
        values: data.series.map((se) => se.values[i]),
    }));
    const primary = (row: (typeof rows)[number]) =>
        isValue(row.values[0]) ? row.values[0] : -1;
    const ordered = sort
        ? [...rows].sort((a, b) => primary(b) - primary(a))
        : rows;
    const max = Math.max(
        0,
        ...rows.flatMap((row) => row.values.filter(isValue)),
    );

    return (
        <div className="flex flex-col gap-3">
            <Legend
                items={data.series.map((se, s) => ({
                    label: se.name,
                    colorClass: colors[s % colors.length],
                }))}
            />
            <ul className="flex max-h-[28rem] flex-col overflow-y-auto pr-1">
                {ordered.map((row) => (
                    <li
                        key={row.key}
                        className="grid grid-cols-[minmax(6.5rem,11rem)_1fr] items-center gap-3 border-b border-border/60 py-1.5 last:border-b-0 hover:bg-muted/50"
                    >
                        <span
                            className="truncate text-[12px] font-medium text-foreground"
                            title={row.label}
                        >
                            {row.label}
                        </span>
                        <div className="flex min-w-0 flex-col gap-1">
                            {row.values.map((v, s) => {
                                const pct =
                                    isValue(v) && max > 0 ? (v / max) * 100 : 0;

                                return (
                                    <div
                                        key={data.series[s]?.name ?? s}
                                        className="flex items-center gap-2"
                                    >
                                        <div className="h-2.5 min-w-0 flex-1">
                                            <div
                                                className={cn(
                                                    'h-full rounded-r-[3px]',
                                                    colors[s % colors.length],
                                                )}
                                                style={{
                                                    width: `${pct}%`,
                                                    minWidth:
                                                        isValue(v) && v > 0
                                                            ? 2
                                                            : 0,
                                                    backgroundColor:
                                                        'currentColor',
                                                }}
                                            />
                                        </div>
                                        <span
                                            className={cn(
                                                'w-16 shrink-0 text-right text-[11.5px] tabular-nums',
                                                s === 0
                                                    ? 'font-semibold text-foreground'
                                                    : 'text-muted-foreground',
                                            )}
                                        >
                                            {isValue(v)
                                                ? formatValue(v, format)
                                                : '—'}
                                        </span>
                                    </div>
                                );
                            })}
                        </div>
                    </li>
                ))}
            </ul>
        </div>
    );
}

type SCurvePoint = { day: number; plan: number; real: number | null };

/** Cumulative plan-vs-realisation S-curve; realisation stops at today. */
export function SCurve({
    points,
    labels,
}: {
    points: SCurvePoint[];
    /** Name of each point when it is not a day of the month (Jan … Des). */
    labels?: string[];
}) {
    const [boxRef, { width: W, height: H }] = useBoxSize();
    const days = points.length || 1;
    const max = niceMax(
        Math.max(1, ...points.map((p) => Math.max(p.plan, p.real ?? 0))),
    );
    const padL = Math.ceil(textWidth(String(max))) + 14;
    const padR = labels ? 16 : 12;
    const padT = 18;
    const padB = 24;
    const innerW = Math.max(10, W - padL - padR);
    const innerH = Math.max(10, H - padT - padB);
    const x = (day: number) =>
        padL + ((day - 1) / Math.max(1, days - 1)) * innerW;
    const y = (v: number) => padT + innerH - (v / max) * innerH;
    const real = points.filter(
        (p): p is { day: number; plan: number; real: number } =>
            p.real !== null,
    );
    const planPath = linePath(points.map((p) => [x(p.day), y(p.plan)]));
    const realPath = linePath(real.map((p) => [x(p.day), y(p.real)]));
    const last = real[real.length - 1];
    const pct = last
        ? Math.round((last.real / Math.max(1, last.plan)) * 100)
        : 0;

    return (
        <div className="flex flex-col gap-2">
            <div ref={boxRef} className="relative h-52 w-full">
                {W > 0 && H > 0 && (
                    <svg
                        width={W}
                        height={H}
                        viewBox={`0 0 ${W} ${H}`}
                        className="block"
                        role="img"
                    >
                        <YAxis
                            left={padL}
                            right={W - padR}
                            y={y}
                            max={max}
                            format="number"
                        />
                        {(labels
                            ? points.map((p) => p.day)
                            : [...new Set([1, 8, 15, 22, days])]
                        ).map((d) => (
                            <text
                                key={d}
                                x={x(d)}
                                y={padT + innerH + 16}
                                textAnchor="middle"
                                className="fill-muted-foreground"
                                fontSize={AXIS_FONT}
                            >
                                {labels?.[d - 1] ?? d}
                            </text>
                        ))}
                        <path
                            d={planPath}
                            className="text-chart-5"
                            fill="none"
                            stroke="currentColor"
                            strokeWidth={2}
                            strokeDasharray="6 4"
                        />
                        {last && (
                            <g className="text-emerald-500">
                                <path
                                    d={`${realPath} L${x(last.day)} ${y(0)} L${x(real[0].day)} ${y(0)} Z`}
                                    fill="currentColor"
                                    fillOpacity={0.12}
                                />
                                <path
                                    d={realPath}
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth={2.5}
                                    strokeLinejoin="round"
                                />
                                <line
                                    x1={x(last.day)}
                                    x2={x(last.day)}
                                    y1={padT}
                                    y2={padT + innerH}
                                    className="text-muted-foreground"
                                    stroke="currentColor"
                                    strokeDasharray="3 3"
                                />
                                <circle
                                    cx={x(last.day)}
                                    cy={y(last.real)}
                                    r={4.5}
                                    fill="currentColor"
                                    stroke="var(--card)"
                                    strokeWidth={1.5}
                                />
                            </g>
                        )}
                    </svg>
                )}
            </div>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <Legend
                    items={[
                        {
                            label: 'Rencana kumulatif',
                            colorClass: 'text-chart-5',
                            dashed: true,
                        },
                        {
                            label: 'Realisasi kumulatif',
                            colorClass: 'text-emerald-500',
                        },
                    ]}
                />
                {last && (
                    <span className="text-[12px] text-muted-foreground">
                        {labels
                            ? `Sampai ${labels[last.day - 1]}`
                            : `Hari ke-${last.day}`}
                        :{' '}
                        <span className="font-semibold text-foreground">
                            {last.real}
                        </span>{' '}
                        / {last.plan} kegiatan ·{' '}
                        <span
                            className={cn(
                                'font-semibold',
                                pct >= 95
                                    ? 'text-emerald-600'
                                    : pct >= 80
                                      ? 'text-amber-600'
                                      : 'text-rose-600',
                            )}
                        >
                            {pct}%
                        </span>
                    </span>
                )}
            </div>
        </div>
    );
}

/** Semicircle gauge against a target; `good` says which direction is healthy. */
export function Gauge({
    label,
    value,
    target,
    good = 'up',
    max = 100,
}: {
    label: string;
    value: number;
    target: number;
    good?: 'up' | 'down';
    max?: number;
}) {
    const ok = good === 'up' ? value >= target : value <= target;
    const r = 42;
    const half = Math.PI * r;
    const fill = Math.min(1, Math.max(0, value / max)) * half;
    const tAngle = Math.PI * (1 - Math.min(1, target / max));
    const arcD = `M ${50 - r} 52 A ${r} ${r} 0 0 1 ${50 + r} 52`;
    const inner = r - 7;
    const outer = r + 7;

    return (
        <div className="flex flex-col items-center">
            <svg
                viewBox="0 0 100 60"
                className="h-20 w-full max-w-36"
                role="img"
            >
                <path
                    d={arcD}
                    fill="none"
                    className="text-muted"
                    stroke="currentColor"
                    strokeWidth={9}
                    strokeLinecap="round"
                />
                {fill > 0.1 && (
                    <path
                        d={arcD}
                        fill="none"
                        className={ok ? 'text-emerald-500' : 'text-amber-500'}
                        stroke="currentColor"
                        strokeWidth={9}
                        strokeLinecap="round"
                        strokeDasharray={`${fill} ${half}`}
                    />
                )}
                <line
                    x1={50 + Math.cos(tAngle) * inner}
                    y1={52 - Math.sin(tAngle) * inner}
                    x2={50 + Math.cos(tAngle) * outer}
                    y2={52 - Math.sin(tAngle) * outer}
                    className="text-foreground"
                    stroke="currentColor"
                    strokeWidth={2}
                    strokeLinecap="round"
                />
                <text
                    x={50}
                    y={48}
                    textAnchor="middle"
                    className="fill-foreground"
                    fontSize={15}
                    fontWeight={700}
                >
                    {formatValue(value, 'decimal')}%
                </text>
            </svg>
            <p className="text-[12px] font-medium text-foreground">{label}</p>
            <p className="text-[11px] text-muted-foreground">
                Target {good === 'up' ? '≥' : '≤'} {target}% ·{' '}
                <span className={ok ? 'text-emerald-600' : 'text-amber-600'}>
                    {ok ? 'Tercapai' : 'Belum'}
                </span>
            </p>
        </div>
    );
}

/** Circular progress ring, for per-module health scores. */
export function Ring({
    value,
    colorClass,
    size = 64,
}: {
    value: number;
    colorClass: string;
    size?: number;
}) {
    const r = 26;
    const c = 2 * Math.PI * r;
    const len = (Math.min(100, Math.max(0, value)) / 100) * c;

    return (
        <svg
            viewBox="0 0 64 64"
            style={{ width: size, height: size }}
            className="shrink-0"
            role="img"
        >
            <circle
                cx={32}
                cy={32}
                r={r}
                fill="none"
                className="text-muted"
                stroke="currentColor"
                strokeWidth={6}
            />
            {len > 0.1 && (
                <circle
                    cx={32}
                    cy={32}
                    r={r}
                    fill="none"
                    className={colorClass}
                    stroke="currentColor"
                    strokeWidth={6}
                    strokeLinecap="round"
                    strokeDasharray={`${len} ${c}`}
                    transform="rotate(-90 32 32)"
                />
            )}
            <text
                x={32}
                y={36}
                textAnchor="middle"
                className="fill-foreground"
                fontSize={13}
                fontWeight={700}
            >
                {Math.round(value)}
            </text>
        </svg>
    );
}

/** Horizontal ranked bars. */
export function BarList({
    data,
    colorClass = 'text-chart-1',
    format = 'number',
}: {
    data: Datum[];
    colorClass?: string;
    format?: ValueFormat;
}) {
    const max = Math.max(1, ...data.map((d) => d.value));

    return (
        <ul className="flex flex-col gap-2">
            {data.map((d, i) => (
                <li
                    key={d.label}
                    className="grid grid-cols-[1.25rem_1fr_auto] items-center gap-2 text-[12px]"
                >
                    <span className="text-[11px] text-muted-foreground tabular-nums">
                        {i + 1}
                    </span>
                    <div className="min-w-0">
                        <div className="mb-1 flex justify-between gap-2">
                            <span className="truncate text-foreground">
                                {d.label}
                            </span>
                        </div>
                        <div className="h-2 overflow-hidden rounded-full bg-muted">
                            <div
                                className={cn(
                                    'h-full rounded-full',
                                    colorClass,
                                )}
                                style={{
                                    width: `${(d.value / max) * 100}%`,
                                    backgroundColor: 'currentColor',
                                }}
                            />
                        </div>
                    </div>
                    <span className="self-end font-semibold text-foreground tabular-nums">
                        {formatValue(d.value, format)}
                    </span>
                </li>
            ))}
        </ul>
    );
}

/** Level bars (e.g. tank fill %), coloured by threshold. */
export function LevelBars({
    data,
    suffix,
}: {
    data: (Datum & { capacity?: number })[];
    suffix?: (d: Datum & { capacity?: number }) => string;
}) {
    return (
        <ul className="flex flex-col gap-3">
            {data.map((d) => {
                const tone =
                    d.value < 35
                        ? 'bg-rose-500'
                        : d.value < 55
                          ? 'bg-amber-500'
                          : 'bg-emerald-500';

                return (
                    <li key={d.label} className="text-[12px]">
                        <div className="mb-1 flex items-baseline justify-between gap-2">
                            <span className="truncate text-foreground">
                                {d.label}
                            </span>
                            <span className="shrink-0 text-muted-foreground">
                                <span className="font-semibold text-foreground tabular-nums">
                                    {d.value}%
                                </span>
                                {suffix && <> · {suffix(d)}</>}
                            </span>
                        </div>
                        <div className="relative h-2.5 overflow-hidden rounded-full bg-muted">
                            <div
                                className={cn('h-full rounded-full', tone)}
                                style={{ width: `${d.value}%` }}
                            />
                            <span className="absolute inset-y-0 left-[35%] w-px bg-background" />
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}

/** Row × column heatmap of percentages. */
export function Heatmap({
    columns,
    rows,
}: {
    columns: string[];
    rows: { label: string; values: (number | null)[] }[];
}) {
    const shade = (v: number | null) =>
        v === null
            ? 'bg-muted text-muted-foreground'
            : v >= 90
              ? 'bg-emerald-500 text-white'
              : v >= 80
                ? 'bg-emerald-400/70 text-emerald-950'
                : v >= 70
                  ? 'bg-amber-300/80 text-amber-950'
                  : 'bg-rose-400/80 text-rose-950';

    return (
        <div className="flex flex-col gap-2">
            <div
                className="grid gap-1"
                style={{
                    gridTemplateColumns: `minmax(6rem, 1.4fr) repeat(${columns.length}, minmax(0, 1fr))`,
                }}
            >
                <span />
                {columns.map((c) => (
                    <span
                        key={c}
                        className="text-center text-[11px] font-medium text-muted-foreground"
                    >
                        {c}
                    </span>
                ))}
                {rows.map((row) => (
                    <div key={row.label} className="contents">
                        <span className="self-center truncate text-[12px] text-foreground">
                            {row.label}
                        </span>
                        {row.values.map((v, i) => (
                            <span
                                key={i}
                                className={cn(
                                    'rounded-[4px] py-1.5 text-center text-[11.5px] font-semibold tabular-nums',
                                    shade(v),
                                )}
                                title={`${row.label} · ${columns[i]}: ${v === null ? 'tidak ada rencana' : `${v}%`}`}
                            >
                                {v ?? '—'}
                            </span>
                        ))}
                    </div>
                ))}
            </div>
            <div className="flex flex-wrap gap-3 text-[11px] text-muted-foreground">
                <span className="inline-flex items-center gap-1">
                    <span className="size-2 rounded-sm bg-emerald-500" />≥ 90%
                </span>
                <span className="inline-flex items-center gap-1">
                    <span className="size-2 rounded-sm bg-emerald-400/70" />
                    80–89%
                </span>
                <span className="inline-flex items-center gap-1">
                    <span className="size-2 rounded-sm bg-amber-300/80" />
                    70–79%
                </span>
                <span className="inline-flex items-center gap-1">
                    <span className="size-2 rounded-sm bg-rose-400/80" />
                    &lt; 70%
                </span>
            </div>
        </div>
    );
}
