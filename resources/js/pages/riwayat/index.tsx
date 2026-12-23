import { Head, Link } from '@inertiajs/react';
import {
    Download,
    History,
    PencilLine,
    Plus,
    RotateCcw,
    Trash2,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useMemo } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';

type RiwayatItem = {
    id: number;
    event: string;
    event_label: string;
    tone: 'success' | 'warning' | 'danger' | 'neutral';
    description: string;
    unit: string | null;
    created_at: string | null;
};

type Props = {
    items: RiwayatItem[];
    total: number;
    days: number;
    periods: number[];
    limit: number;
};

const RIWAYAT_URL = '/riwayat';

/** Icon & colour per audited event; colours follow the event's tone (status, not decoration). */
const EVENT_ICONS: Record<string, LucideIcon> = {
    created: Plus,
    updated: PencilLine,
    deleted: Trash2,
    restored: RotateCcw,
    exported: Download,
};

const TONE_CLASSES: Record<RiwayatItem['tone'], string> = {
    success: 'bg-emerald-500/10 text-emerald-700',
    warning: 'bg-sky-500/10 text-sky-700',
    danger: 'bg-red-500/10 text-red-700',
    neutral: 'bg-muted text-muted-foreground',
};

const DAY_FORMAT = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

const TIME_FORMAT = new Intl.DateTimeFormat('id-ID', {
    hour: '2-digit',
    minute: '2-digit',
});

function dayKey(date: Date): string {
    return `${date.getFullYear()}-${date.getMonth()}-${date.getDate()}`;
}

/** "Hari ini", "Kemarin", or the full date. */
function dayLabel(date: Date, now: Date): string {
    const yesterday = new Date(now);
    yesterday.setDate(now.getDate() - 1);

    if (dayKey(date) === dayKey(now)) {
        return 'Hari ini';
    }

    if (dayKey(date) === dayKey(yesterday)) {
        return 'Kemarin';
    }

    return DAY_FORMAT.format(date);
}

/**
 * Riwayat: the account's own saved inputs and changes, grouped per day. On a
 * phone it is a tab of the shell's footer; on desktop a plain list page.
 */
export default function RiwayatIndex({
    items,
    total,
    days,
    periods,
    limit,
}: Props) {
    const compact = useCompactLayout();
    const groups = useMemo(() => {
        const now = new Date();
        const byDay = new Map<
            string,
            { label: string; items: RiwayatItem[] }
        >();

        for (const item of items) {
            const date = item.created_at ? new Date(item.created_at) : null;
            const key = date ? dayKey(date) : 'unknown';

            if (!byDay.has(key)) {
                byDay.set(key, {
                    label: date ? dayLabel(date, now) : 'Tanpa tanggal',
                    items: [],
                });
            }

            byDay.get(key)?.items.push(item);
        }

        return [...byDay.entries()].map(([key, group]) => ({ key, ...group }));
    }, [items]);

    return (
        <>
            <Head title="Aktivitas Saya" />
            <div
                className={cn(
                    'flex flex-col',
                    compact ? 'gap-4 px-4 pt-4' : 'gap-5 p-4 md:p-6',
                )}
            >
                <PageHeader
                    title="Aktivitas Saya"
                    description={
                        compact
                            ? undefined
                            : 'Input & perubahan yang Anda simpan, terbaru di atas.'
                    }
                />

                <div className="flex flex-col gap-2">
                    {/* Period: one segmented control, the picked one filled. */}
                    <div
                        className={cn(
                            'grid grid-cols-3 gap-1 border border-border bg-card p-1',
                            compact
                                ? 'rounded-xl'
                                : 'w-full max-w-sm rounded-md',
                        )}
                        role="group"
                        aria-label="Periode"
                    >
                        {periods.map((period) => (
                            <Link
                                key={period}
                                href={`${RIWAYAT_URL}?hari=${period}`}
                                preserveScroll
                                replace
                                aria-current={
                                    period === days ? 'true' : undefined
                                }
                                className={cn(
                                    'flex h-9 items-center justify-center text-[13px] font-medium transition',
                                    compact ? 'rounded-lg' : 'rounded',
                                    period === days
                                        ? 'bg-primary text-primary-foreground'
                                        : 'text-muted-foreground active:bg-muted',
                                )}
                            >
                                {period} hari
                            </Link>
                        ))}
                    </div>
                    <p className="px-0.5 text-[12.5px] text-muted-foreground">
                        {total === 0
                            ? `Belum ada aktivitas dalam ${days} hari terakhir.`
                            : total > limit
                              ? `${total} aktivitas dalam ${days} hari terakhir · ${limit} terbaru ditampilkan`
                              : `${total} aktivitas dalam ${days} hari terakhir`}
                    </p>
                </div>

                {groups.length === 0 ? (
                    <div
                        className={cn(
                            'border border-border bg-card',
                            compact ? 'rounded-2xl' : 'rounded-md',
                        )}
                    >
                        <EmptyState
                            title="Belum ada riwayat"
                            description="Input yang Anda simpan, ubah, atau hapus akan muncul di sini."
                        />
                    </div>
                ) : (
                    groups.map((group) => (
                        <section
                            key={group.key}
                            className="flex flex-col gap-2"
                        >
                            <h2 className="px-0.5 text-[12px] font-semibold text-muted-foreground">
                                {group.label}
                            </h2>
                            <ul
                                className={cn(
                                    'divide-y divide-border/70 border border-border bg-card',
                                    compact ? 'rounded-2xl' : 'rounded-md',
                                )}
                            >
                                {group.items.map((item) => {
                                    const Icon =
                                        EVENT_ICONS[item.event] ?? History;

                                    return (
                                        <li
                                            key={item.id}
                                            className="list-rise flex gap-3 px-3.5 py-3"
                                        >
                                            <span
                                                className={cn(
                                                    'mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg',
                                                    TONE_CLASSES[item.tone],
                                                )}
                                                aria-hidden
                                            >
                                                <Icon
                                                    className="size-4"
                                                    strokeWidth={2}
                                                />
                                            </span>
                                            <span className="min-w-0 flex-1">
                                                <span className="block text-[13.5px] leading-snug [overflow-wrap:anywhere] text-foreground">
                                                    {item.description}
                                                </span>
                                                <span className="mt-1 block text-[12px] text-muted-foreground">
                                                    {item.created_at
                                                        ? TIME_FORMAT.format(
                                                              new Date(
                                                                  item.created_at,
                                                              ),
                                                          )
                                                        : '—'}
                                                    {' · '}
                                                    {item.event_label}
                                                    {item.unit
                                                        ? ` · ${item.unit}`
                                                        : ''}
                                                </span>
                                            </span>
                                        </li>
                                    );
                                })}
                            </ul>
                        </section>
                    ))
                )}
            </div>
        </>
    );
}

RiwayatIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Aktivitas Saya', href: RIWAYAT_URL },
    ],
};
