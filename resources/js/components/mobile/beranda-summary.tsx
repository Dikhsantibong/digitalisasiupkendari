import { Link, router, usePage } from '@inertiajs/react';
import { CalendarX2, ChevronRight } from 'lucide-react';
import { useEffect } from 'react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** The dashboard's optional `beranda` prop (App\Services\Dashboard\MobileHomeSummary). */
export type BerandaSummaryData = {
    missed: {
        count: number;
        items: {
            id: string;
            label: string;
            title: string;
            module_label: string;
            date: string;
            url: string | null;
            action_label: string | null;
        }[];
    };
    activity: { total: number; days: { date: string; count: number }[] };
    attendance: { month: string; present: number; late: number } | null;
};

type ScheduleTask = { requires_input: boolean; completed: boolean };

const WEEKDAY = new Intl.DateTimeFormat('id-ID', { weekday: 'short' });
const SHORT_DATE = new Intl.DateTimeFormat('id-ID', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
});

/** A `YYYY-MM-DD` date as a local calendar day (no UTC shift). */
function localDay(date: string): Date {
    const [year, month, day] = date.split('-').map(Number);

    return new Date(year, month - 1, day);
}

function Skeleton({ className }: { className?: string }) {
    return (
        <div className={cn('animate-pulse rounded-lg bg-muted', className)} />
    );
}

/** One figure of the summary strip: a number, its unit and a short caption. */
function Figure({
    label,
    value,
    unit,
    caption,
    tone = 'default',
    progress,
}: {
    label: string;
    value: string | number;
    unit?: string;
    caption: string;
    tone?: 'default' | 'alert' | 'good';
    progress?: number;
}) {
    return (
        <div className="flex min-w-0 flex-col gap-1 px-3 py-3 first:pl-3.5 last:pr-3.5">
            <span className="truncate text-[11.5px] font-medium text-muted-foreground">
                {label}
            </span>
            <span className="flex items-baseline gap-1">
                <span
                    className={cn(
                        'text-[22px] leading-none font-semibold tabular-nums',
                        tone === 'alert' && 'text-red-600',
                        tone === 'good' && 'text-emerald-700',
                        tone === 'default' && 'text-foreground',
                    )}
                >
                    {value}
                </span>
                {unit && (
                    <span className="text-[12px] text-muted-foreground">
                        {unit}
                    </span>
                )}
            </span>
            {progress !== undefined ? (
                <span
                    className="mt-0.5 h-1 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    aria-valuenow={Math.round(progress * 100)}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-label={label}
                >
                    <span
                        className="block h-full origin-left rounded-full bg-[#1584c6] transition-[width] duration-500 ease-out motion-safe:animate-bar-grow-x"
                        style={{
                            width: `${Math.round(progress * 100)}%`,
                            animationDelay: '120ms',
                        }}
                    />
                </span>
            ) : (
                <span className="truncate text-[11px] text-muted-foreground">
                    {caption}
                </span>
            )}
        </div>
    );
}

/**
 * The dense part of the phone Beranda (user, 2026-12-22): a strip of figures
 * (today's tasks, missed tasks, attendance this month), the account's own
 * activity over 7 days as small bars, and the scheduled inputs it missed;
 * `today` (the Tugas Jadwal Hari Ini card) goes right under the strip. The
 * data is an optional dashboard prop, fetched once the phone home opens.
 */
export function BerandaSummary({ today }: { today?: ReactNode }) {
    const { props } = usePage();
    const summary = props.beranda as BerandaSummaryData | undefined;
    const tasks = ((props.scheduleTasks ?? []) as ScheduleTask[]).filter(
        (task) => task.requires_input,
    );
    const tasksDone = tasks.filter((task) => task.completed).length;

    useEffect(() => {
        // preserveUrl: the answer may land after the user has opened Semua Menu;
        // with its own URL (/dashboard) it would throw them back to Beranda.
        router.reload({ only: ['beranda'], preserveUrl: true });
    }, []);

    if (summary === undefined) {
        return (
            <div className="flex flex-col gap-3" aria-busy="true">
                <Skeleton className="h-[84px] rounded-2xl" />
                {today}
                <Skeleton className="h-[132px] rounded-2xl" />
            </div>
        );
    }

    const { missed, activity, attendance } = summary;
    const peak = Math.max(1, ...activity.days.map((day) => day.count));
    const todayIndex = activity.days.length - 1;

    return (
        <>
            <section
                aria-label="Ringkasan"
                className="grid grid-cols-3 divide-x divide-border/70 rounded-2xl border border-border/60 bg-card"
            >
                <Figure
                    label="Tugas hari ini"
                    value={tasks.length === 0 ? '—' : tasksDone}
                    unit={tasks.length === 0 ? undefined : `/ ${tasks.length}`}
                    caption="Tak terjadwal"
                    tone={
                        tasks.length > 0 && tasksDone === tasks.length
                            ? 'good'
                            : 'default'
                    }
                    progress={
                        tasks.length === 0
                            ? undefined
                            : tasksDone / tasks.length
                    }
                />
                <Figure
                    label="Terlewat"
                    value={missed.count}
                    unit="tugas"
                    caption="7 hari terakhir"
                    tone={missed.count > 0 ? 'alert' : 'default'}
                />
                {attendance ? (
                    <Figure
                        label="Hadir bulan ini"
                        value={attendance.present}
                        unit="hari"
                        caption={
                            attendance.late > 0
                                ? `${attendance.late}× terlambat`
                                : 'Tepat waktu'
                        }
                    />
                ) : (
                    <Figure
                        label="Aktivitas"
                        value={activity.total}
                        unit="input"
                        caption="7 hari terakhir"
                    />
                )}
            </section>

            {today}

            {/* Own activity per day: one series, so no legend; the count sits on today's bar and every bar is labelled for screen readers. */}
            <section className="flex flex-col gap-3 rounded-2xl border border-border/60 bg-card px-3.5 pt-3 pb-3">
                <div className="flex items-baseline justify-between gap-2">
                    <h2 className="text-[13px] font-semibold text-foreground">
                        Aktivitas input Anda
                    </h2>
                    <span className="text-[12px] text-muted-foreground tabular-nums">
                        {activity.total} dalam 7 hari
                    </span>
                </div>
                <div className="grid h-[76px] grid-cols-7 items-end gap-2">
                    {activity.days.map((day, index) => {
                        const isToday = index === todayIndex;

                        return (
                            <div
                                key={day.date}
                                className="flex h-full flex-col items-center justify-end gap-1"
                                aria-label={`${SHORT_DATE.format(localDay(day.date))}: ${day.count} input`}
                                role="img"
                            >
                                {isToday && (
                                    <span
                                        className="text-[11px] leading-none font-semibold text-foreground tabular-nums motion-safe:animate-tile-fade"
                                        style={{
                                            animationDelay: `${120 + index * 70 + 380}ms`,
                                        }}
                                    >
                                        {day.count}
                                    </span>
                                )}
                                {/* Bars grow from the baseline one after another; a new count eases to its height (user, 2026-12-22). */}
                                <span
                                    className={cn(
                                        'w-full max-w-7 origin-bottom rounded-t-[4px] transition-[height] duration-500 ease-out motion-safe:animate-bar-grow',
                                        day.count === 0
                                            ? 'h-[3px] bg-border'
                                            : isToday
                                              ? 'bg-[#1584c6]'
                                              : 'bg-[#1584c6]/35',
                                    )}
                                    style={{
                                        animationDelay: `${120 + index * 70}ms`,
                                        ...(day.count === 0
                                            ? {}
                                            : {
                                                  height: `${Math.max(8, (day.count / peak) * 56)}px`,
                                              }),
                                    }}
                                />
                            </div>
                        );
                    })}
                </div>
                <div className="-mt-1 grid grid-cols-7 gap-2">
                    {activity.days.map((day, index) => (
                        <span
                            key={day.date}
                            className={cn(
                                'text-center text-[10.5px] leading-none',
                                index === todayIndex
                                    ? 'font-semibold text-foreground'
                                    : 'text-muted-foreground',
                            )}
                        >
                            {index === todayIndex
                                ? 'Hari ini'
                                : WEEKDAY.format(localDay(day.date))}
                        </span>
                    ))}
                </div>
            </section>

            {missed.count > 0 && (
                <section className="flex flex-col rounded-2xl border border-red-200/80 bg-card">
                    <div className="flex items-center gap-2.5 px-3.5 pt-3 pb-2">
                        <span className="flex size-8 shrink-0 items-center justify-center rounded-xl bg-red-500/10 text-red-600">
                            <CalendarX2 className="size-4" />
                        </span>
                        <div className="min-w-0 flex-1">
                            <h2 className="text-[13px] font-semibold text-foreground">
                                Tugas terlewat
                            </h2>
                            <p className="text-[11.5px] text-muted-foreground">
                                Jadwal 7 hari terakhir yang belum diinput
                            </p>
                        </div>
                        <span className="rounded-full bg-red-600 px-2 py-0.5 text-[12px] font-semibold text-white tabular-nums">
                            {missed.count}
                        </span>
                    </div>
                    <ul className="divide-y divide-border/70 border-t border-border/70">
                        {missed.items.map((task) => {
                            const body = (
                                <>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-[13px] font-medium text-foreground">
                                            {task.label}
                                        </span>
                                        <span className="block truncate text-[11.5px] text-muted-foreground">
                                            {SHORT_DATE.format(
                                                localDay(task.date),
                                            )}{' '}
                                            · {task.title}
                                        </span>
                                    </span>
                                    {task.url && (
                                        <span className="flex shrink-0 items-center gap-0.5 text-[12px] font-semibold text-[#1584c6]">
                                            Isi
                                            <ChevronRight className="size-3.5" />
                                        </span>
                                    )}
                                </>
                            );

                            return (
                                <li key={task.id}>
                                    {task.url ? (
                                        <Link
                                            href={task.url}
                                            className="flex items-center gap-3 px-3.5 py-2.5 active:bg-muted"
                                        >
                                            {body}
                                        </Link>
                                    ) : (
                                        <div className="flex items-center gap-3 px-3.5 py-2.5">
                                            {body}
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                    {missed.count > missed.items.length && (
                        <p className="border-t border-border/70 px-3.5 py-2 text-[11.5px] text-muted-foreground">
                            +{missed.count - missed.items.length} tugas lain
                        </p>
                    )}
                </section>
            )}
        </>
    );
}
