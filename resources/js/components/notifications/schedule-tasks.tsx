import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    BellRing,
    CalendarCheck2,
    CheckCircle2,
    ChevronDown,
    Clock,
    ShieldAlert,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { cn } from '@/lib/utils';

export type ScheduleTaskItem = {
    id: string;
    table_key: string;
    module: string;
    module_label: string;
    label: string;
    title: string;
    unit_id: number;
    unit_name: string;
    date: string;
    assignment_type: 'personal' | 'regu';
    regu: string | null;
    leader_name: string | null;
    requires_input: boolean;
    completed: boolean;
    action_label: string | null;
    url: string | null;
    /** P0 - P5: the Formulir Pemeliharaan due with the day's P1–P5 (user, 2026-12-11). */
    forms?: {
        slug: string;
        label: string;
        done: boolean;
        url: string | null;
    }[];
};

/** Re-check live schedule completion every 5 minutes on an open tab. */
const REFRESH_MS = 5 * 60 * 1000;

/** Snooze duration (30 minutes) when dismissed, so reminders come back until input is completed. */
const SNOOZE_MS = 30 * 60 * 1000;

const SNOOZE_STORAGE_KEY = 'schedule-task-banner-snoozed-until';

function isSameUrlPath(urlA: string | null, currentPath: string): boolean {
    if (!urlA) {
        return false;
    }

    try {
        const parsed = new URL(urlA, window.location.origin);

        return (
            parsed.pathname.replace(/\/+$/, '') ===
            currentPath.replace(/\/+$/, '')
        );
    } catch {
        return false;
    }
}

/**
 * Periodic in-app reminder banner across application pages while the user still
 * has today's scheduled inputs pending completion. Snoozes for 30 minutes on
 * dismiss so it reappears periodically until submitted.
 */
export function ScheduleTaskBanner({ className }: { className?: string } = {}) {
    const { props, component } = usePage();
    const tasks = ((props.scheduleTasks ?? []) as ScheduleTaskItem[]).filter(
        (task) => task.requires_input && !task.completed,
    );
    const [snoozedUntil, setSnoozedUntil] = useState<number>(() => {
        try {
            const raw = window.sessionStorage.getItem(SNOOZE_STORAGE_KEY);

            return raw ? Number(raw) : 0;
        } catch {
            return 0;
        }
    });
    const [nowMs, setNowMs] = useState<number>(() => Date.now());

    useEffect(() => {
        const timer = window.setInterval(() => {
            setNowMs(Date.now());

            if (document.visibilityState === 'visible') {
                router.reload({ only: ['scheduleTasks'] });
            }
        }, REFRESH_MS);

        return () => window.clearInterval(timer);
    }, []);

    if (
        tasks.length === 0 ||
        component === 'dashboard' ||
        props.scheduleTaskReminder === false
    ) {
        return null;
    }

    const currentPath =
        typeof window !== 'undefined' ? window.location.pathname : '';
    const onTargetInputPage = tasks.some((t) =>
        isSameUrlPath(t.url, currentPath),
    );

    if (onTargetInputPage) {
        return null;
    }

    if (snoozedUntil > nowMs) {
        return null;
    }

    const primary = tasks[0];
    const labels = tasks
        .slice(0, 3)
        .map((t) => (t.regu ? `${t.label} (Regu ${t.regu})` : t.label))
        .join(', ');
    const extraCount = tasks.length > 3 ? ` +${tasks.length - 3} lainnya` : '';

    const dismiss = () => {
        const until = Date.now() + SNOOZE_MS;

        try {
            window.sessionStorage.setItem(SNOOZE_STORAGE_KEY, String(until));
        } catch {
            // Storage blocked: snoozed in memory only.
        }

        setSnoozedUntil(until);
    };

    return (
        <div
            role="status"
            className={cn(
                'mx-4 mt-3 flex flex-col gap-2.5 rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-3 text-[13px] text-amber-950 shadow-xs sm:flex-row sm:items-center sm:gap-3 sm:rounded-md sm:px-3 sm:py-2.5 md:mx-6 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100',
                className,
            )}
        >
            <div className="flex items-start gap-3 sm:min-w-0 sm:flex-1">
                <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-amber-500/15 text-amber-800 sm:mt-0.5 sm:size-auto sm:rounded-none sm:bg-transparent dark:text-amber-200">
                    <BellRing className="size-4 shrink-0" />
                </span>
                <div className="min-w-0 flex-1">
                    <p className="leading-snug font-semibold">
                        {tasks.length === 1
                            ? `Jadwal hari ini belum diinput: ${primary.label}`
                            : `${tasks.length} jadwal hari ini belum diinput`}
                    </p>
                    <p className="mt-0.5 leading-snug opacity-90">
                        {labels}
                        {extraCount} · {primary.unit_name}. Pemberitahuan akan
                        terus muncul hingga penginputan selesai.
                    </p>
                </div>
                <button
                    type="button"
                    onClick={dismiss}
                    className="-mt-0.5 -mr-1 shrink-0 rounded-md p-1 opacity-70 hover:opacity-100 sm:hidden"
                    aria-label="Ingatkan nanti"
                >
                    <X className="size-4" />
                </button>
            </div>
            <div className="flex items-center gap-2 sm:shrink-0">
                {primary.url && (
                    <Link
                        href={primary.url}
                        className="inline-flex w-full items-center justify-center gap-1.5 rounded-lg bg-primary px-3.5 py-2 text-[12.5px] font-semibold text-primary-foreground shadow-xs hover:bg-primary/90 active:scale-[0.99] sm:w-auto sm:rounded-md sm:px-3 sm:py-1.5 sm:text-[12px]"
                    >
                        {primary.action_label ?? 'Isi Sekarang'}
                        <ArrowRight className="size-3.5" />
                    </Link>
                )}
                <button
                    type="button"
                    onClick={dismiss}
                    className="hidden shrink-0 rounded-md p-1 opacity-70 hover:opacity-100 sm:inline-flex"
                    aria-label="Ingatkan lagi 30 menit"
                    title="Ingatkan lagi 30 menit"
                >
                    <X className="size-4" />
                </button>
            </div>
        </div>
    );
}

/**
 * Live card showing today's scheduled duties assigned directly to the signed-in user
 * (personally or via their regu) on Mobile Home and Desktop Dashboard.
 *
 * Full task cards are shown only for duties not yet inputted (and standby/on-call
 * entries); duties already inputted are collapsed into a compact emerald panel.
 */
export function TodayScheduleCard({
    variant = 'desktop',
    className,
}: {
    variant?: 'mobile' | 'desktop';
    className?: string;
}) {
    const { props } = usePage();
    const [showCompleted, setShowCompleted] = useState(false);
    const tasks = (props.scheduleTasks ?? []) as ScheduleTaskItem[];

    if (tasks.length === 0) {
        return null;
    }

    const pendingTasks = tasks.filter((t) => t.requires_input && !t.completed);
    const standbyTasks = tasks.filter((t) => !t.requires_input);
    const completedTasks = tasks.filter((t) => t.requires_input && t.completed);
    const activeTasks = [...pendingTasks, ...standbyTasks];
    const pendingCount = pendingTasks.length;

    if (activeTasks.length === 0) {
        return (
            <section
                aria-label="Tugas Jadwal Hari Ini"
                className={cn(
                    'flex flex-col border border-emerald-200/90 bg-emerald-50/70 text-card-foreground dark:border-emerald-800/70 dark:bg-emerald-950/25',
                    variant === 'mobile'
                        ? 'rounded-2xl px-3.5 py-2.5 shadow-sm'
                        : 'rounded-lg px-3.5 py-2.5 shadow-xs',
                    className,
                )}
            >
                <div className="flex items-center justify-between gap-2.5">
                    <div className="flex min-w-0 items-center gap-2.5">
                        <span className="flex size-8 shrink-0 items-center justify-center rounded-xl bg-emerald-500/15 text-emerald-700 dark:text-emerald-300">
                            <CheckCircle2 className="size-4" />
                        </span>
                        <div className="min-w-0">
                            <p className="text-[13px] leading-tight font-semibold text-emerald-950 dark:text-emerald-100">
                                Tugas jadwal hari ini sudah diinputkan
                            </p>
                            <p className="truncate text-[11.5px] leading-tight text-emerald-800/80 dark:text-emerald-200/80">
                                {completedTasks.map((t) => t.label).join(' · ')}
                            </p>
                        </div>
                    </div>

                    <div className="flex shrink-0 items-center gap-1.5">
                        <span className="rounded-full bg-emerald-500/15 px-2 py-0.5 text-[11px] font-semibold text-emerald-800 tabular-nums dark:text-emerald-200">
                            {completedTasks.length} selesai
                        </span>
                        <button
                            type="button"
                            onClick={() => setShowCompleted((v) => !v)}
                            aria-expanded={showCompleted}
                            aria-label="Lihat detail tugas sudah diinput"
                            className="inline-flex size-7 items-center justify-center rounded-lg text-emerald-800 transition hover:bg-emerald-500/15 dark:text-emerald-200"
                        >
                            <ChevronDown
                                className={cn(
                                    'size-4 transition-transform',
                                    showCompleted && 'rotate-180',
                                )}
                            />
                        </button>
                    </div>
                </div>

                {showCompleted && (
                    <div className="mt-2 divide-y divide-emerald-200/50 border-t border-emerald-200/70 pt-2 dark:divide-emerald-800/40 dark:border-emerald-800/60">
                        {completedTasks.map((task) => (
                            <div
                                key={task.id}
                                className="flex items-center justify-between gap-2 py-0.5 text-[12px]"
                            >
                                <div className="flex min-w-0 items-center gap-1.5">
                                    <span className="truncate font-medium text-emerald-950 dark:text-emerald-100">
                                        {task.label}
                                    </span>
                                    {task.regu && (
                                        <span className="shrink-0 rounded bg-emerald-500/15 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-800 dark:text-emerald-200">
                                            Regu {task.regu}
                                        </span>
                                    )}
                                </div>
                                {task.url && (
                                    <Link
                                        href={task.url}
                                        className="shrink-0 font-semibold text-emerald-800 underline-offset-2 hover:underline dark:text-emerald-200"
                                    >
                                        Buka
                                    </Link>
                                )}
                            </div>
                        ))}
                    </div>
                )}
            </section>
        );
    }

    return (
        <section
            aria-label="Tugas Jadwal Hari Ini"
            className={cn(
                'flex flex-col border bg-card text-card-foreground',
                variant === 'mobile'
                    ? 'gap-2.5 rounded-2xl border-border/60 p-3.5 shadow-sm'
                    : 'gap-3 rounded-lg border-border p-4 shadow-xs',
                pendingCount > 0 &&
                    'border-amber-300/80 dark:border-amber-700/70',
                className,
            )}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-2.5">
                    <span
                        className={cn(
                            'flex size-8 shrink-0 items-center justify-center rounded-xl',
                            pendingCount > 0
                                ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300'
                                : 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
                        )}
                    >
                        <CalendarCheck2 className="size-4" />
                    </span>
                    <div className="min-w-0">
                        <h2
                            className={cn(
                                'font-semibold text-foreground',
                                variant === 'mobile'
                                    ? 'text-[14.5px] leading-tight'
                                    : 'text-sm leading-tight',
                            )}
                        >
                            Tugas Jadwal Hari Ini
                        </h2>
                        <p className="text-[12px] text-muted-foreground">
                            Penugasan sesuai jadwal hari ini pada akun &amp;
                            regu Anda
                        </p>
                    </div>
                </div>

                <span
                    className={cn(
                        'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold tabular-nums',
                        pendingCount > 0
                            ? 'bg-amber-500/15 text-amber-800 dark:text-amber-200'
                            : 'bg-sky-500/15 text-sky-800 dark:text-sky-200',
                    )}
                >
                    {pendingCount > 0
                        ? `${pendingCount} belum diinput`
                        : `${standbyTasks.length} siaga hari ini`}
                </span>
            </div>

            <div
                className={cn(
                    'flex flex-col gap-2',
                    variant === 'desktop' &&
                        activeTasks.length > 1 &&
                        'grid grid-cols-1 gap-2.5 md:grid-cols-2',
                )}
            >
                {activeTasks.map((task) => {
                    const isPending = task.requires_input && !task.completed;

                    return (
                        <div
                            key={task.id}
                            className={cn(
                                'flex flex-col justify-between gap-2.5 rounded-xl border p-3 sm:flex-row sm:items-center',
                                isPending
                                    ? 'border-amber-300/80 bg-amber-50/60 dark:border-amber-800 dark:bg-amber-950/20'
                                    : 'border-sky-200 bg-sky-50/40 dark:border-sky-900 dark:bg-sky-950/20',
                            )}
                        >
                            <div className="min-w-0 flex-1 space-y-1">
                                <div className="flex flex-wrap items-center gap-1.5">
                                    <span className="rounded bg-background/90 px-1.5 py-0.5 text-[10.5px] font-semibold tracking-wide text-muted-foreground uppercase ring-1 ring-border">
                                        {task.module_label}
                                    </span>
                                    {task.regu && (
                                        <span className="rounded bg-primary/10 px-1.5 py-0.5 text-[10.5px] font-semibold text-primary">
                                            Regu {task.regu}
                                        </span>
                                    )}
                                    {isPending && (
                                        <span className="inline-flex items-center gap-1 rounded bg-amber-500/20 px-1.5 py-0.5 text-[10.5px] font-semibold text-amber-900 dark:text-amber-200">
                                            <Clock className="size-3" />
                                            Belum Dikerjakan
                                        </span>
                                    )}
                                    {!task.requires_input && (
                                        <span className="inline-flex items-center gap-1 rounded bg-sky-500/20 px-1.5 py-0.5 text-[10.5px] font-semibold text-sky-900 dark:text-sky-200">
                                            <ShieldAlert className="size-3" />
                                            Siaga / On Call
                                        </span>
                                    )}
                                </div>
                                <p className="text-[13.5px] leading-snug font-semibold text-foreground">
                                    {task.label}
                                </p>
                                <p className="text-[12px] leading-snug text-muted-foreground">
                                    {task.title} · {task.unit_name}
                                    {task.leader_name
                                        ? ` · Leader Shift: ${task.leader_name}`
                                        : ''}
                                </p>
                                {(task.forms ?? []).length > 0 && (
                                    <div className="flex flex-wrap items-center gap-1 pt-0.5">
                                        <span className="text-[11px] font-medium text-muted-foreground">
                                            Formulir:
                                        </span>
                                        {(task.forms ?? []).map((form) => {
                                            const chip = cn(
                                                'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium',
                                                form.done
                                                    ? 'bg-emerald-500/15 text-emerald-800 dark:text-emerald-200'
                                                    : 'bg-amber-500/20 text-amber-900 hover:bg-amber-500/30 dark:text-amber-200',
                                            );
                                            const content = (
                                                <>
                                                    {form.done ? (
                                                        <CheckCircle2 className="size-3" />
                                                    ) : (
                                                        <Clock className="size-3" />
                                                    )}
                                                    {form.label}
                                                </>
                                            );

                                            return form.url ? (
                                                <Link
                                                    key={form.slug}
                                                    href={form.url}
                                                    className={chip}
                                                    title={
                                                        form.done
                                                            ? `${form.label} sudah diisi`
                                                            : `Isi formulir ${form.label}`
                                                    }
                                                >
                                                    {content}
                                                </Link>
                                            ) : (
                                                <span
                                                    key={form.slug}
                                                    className={chip}
                                                >
                                                    {content}
                                                </span>
                                            );
                                        })}
                                    </div>
                                )}
                            </div>

                            {task.url && (
                                <Link
                                    href={task.url}
                                    className={cn(
                                        'inline-flex shrink-0 items-center justify-center gap-1.5 rounded-lg px-3 py-1.5 text-[12px] font-semibold transition active:scale-[0.98]',
                                        isPending
                                            ? 'bg-primary text-primary-foreground shadow-xs hover:bg-primary/90'
                                            : 'border border-border bg-background text-foreground hover:bg-muted',
                                    )}
                                >
                                    {isPending
                                        ? (task.action_label ?? 'Kerjakan')
                                        : 'Buka'}
                                    <ArrowRight className="size-3.5" />
                                </Link>
                            )}
                        </div>
                    );
                })}
            </div>

            {completedTasks.length > 0 && (
                <div className="flex flex-wrap items-center gap-1.5 rounded-xl border border-emerald-200/80 bg-emerald-50/60 px-2.5 py-1.5 text-[11.5px] text-emerald-900 dark:border-emerald-800/70 dark:bg-emerald-950/20 dark:text-emerald-200">
                    <CheckCircle2 className="size-3.5 shrink-0 text-emerald-600 dark:text-emerald-400" />
                    <span className="font-semibold">
                        Sudah diinput ({completedTasks.length}):
                    </span>
                    {completedTasks.map((task) =>
                        task.url ? (
                            <Link
                                key={task.id}
                                href={task.url}
                                className="rounded-full bg-emerald-500/15 px-2 py-0.5 text-[11px] font-medium hover:bg-emerald-500/25"
                            >
                                {task.label}
                            </Link>
                        ) : (
                            <span
                                key={task.id}
                                className="rounded-full bg-emerald-500/15 px-2 py-0.5 text-[11px] font-medium"
                            >
                                {task.label}
                            </span>
                        ),
                    )}
                </div>
            )}
        </section>
    );
}
