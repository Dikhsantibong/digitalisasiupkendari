import { Head, Link, router } from '@inertiajs/react';
import {
    ClipboardCheck,
    ExternalLink,
    FileText,
    Handshake,
    History,
    Inbox,
    UserCheck,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { EmptyState } from '@/components/empty-state';
import { FilterSelect } from '@/components/filter-bar';
import { OPERASI_MONTHS } from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import approvals from '@/routes/approvals';
import type { Tone } from '@/types';

type Step = {
    caption: string;
    name: string | null;
    signed_at: string | null;
    current: boolean;
};

type PendingItem = {
    key: string;
    unit: string;
    title: string;
    period?: string;
    detail?: string;
    reason?: string | null;
    status: string;
    waiting_for?: string | null;
    reviewed?: string | null;
    submitted_by?: string | null;
    submitted_at?: string | null;
    waiting_days: number;
    steps?: Step[];
    url?: string;
    view_url?: string;
    document_url?: string;
};

type HistoryRow = {
    key: string;
    type: Kind;
    at: string | null;
    unit: string;
    title: string;
    action: string;
    tone: Tone;
    by: string;
    note: string | null;
    url: string;
};

type Kind = 'laporan' | 'absensi' | 'logsheet' | 'mutasi';

type Props = {
    pending: Record<Kind, PendingItem[]>;
    history: HistoryRow[];
    filters: {
        month: number;
        year: number;
        type: Kind | null;
        unit_id: number | null;
    };
    options: { units: { id: number; name: string }[]; years: number[] };
};

const KINDS: { key: Kind; title: string; short: string; icon: ReactNode }[] = [
    {
        key: 'laporan',
        title: 'Laporan (Verifikasi / Setujui / Sahkan)',
        short: 'Laporan',
        icon: <FileText className="size-5" />,
    },
    {
        key: 'absensi',
        title: 'Pengajuan Absensi (Izin / Cuti / Tukar Shift / Lembur)',
        short: 'Absensi',
        icon: <UserCheck className="size-5" />,
    },
    {
        key: 'logsheet',
        title: 'Review Logsheet Harian',
        short: 'Logsheet',
        icon: <ClipboardCheck className="size-5" />,
    },
    {
        key: 'mutasi',
        title: 'Serah Terima Lembar Mutasi',
        short: 'Mutasi',
        icon: <Handshake className="size-5" />,
    },
];

function waitingLabel(days: number): string {
    return days <= 0 ? 'hari ini' : `${days} hari`;
}

function PendingRow({ item }: { item: PendingItem }) {
    const href = item.document_url ?? item.url;

    return (
        <li className="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-start">
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span className="text-sm font-semibold text-foreground">
                        {item.title}
                    </span>
                    <StatusBadge tone="warning" wrap>
                        {item.status}
                    </StatusBadge>
                </div>
                <p className="mt-0.5 text-[13px] text-muted-foreground">
                    {[item.unit, item.period, item.detail]
                        .filter(Boolean)
                        .join(' · ')}
                </p>
                {item.waiting_for && (
                    <p className="mt-1 text-[13px] text-foreground">
                        Menunggu: {item.waiting_for}
                    </p>
                )}
                {item.reviewed && (
                    <p className="mt-1 text-[13px] text-muted-foreground">
                        Sudah: {item.reviewed}
                    </p>
                )}
                {item.reason && (
                    <p className="mt-1 text-[13px] text-muted-foreground">
                        Alasan: {item.reason}
                    </p>
                )}
                {item.steps && item.steps.length > 0 && (
                    <ol className="mt-2 flex flex-wrap gap-1.5">
                        {item.steps.map((step) => (
                            <li
                                key={step.caption}
                                className={cn(
                                    'rounded-sm border px-1.5 py-0.5 text-[12px]',
                                    step.signed_at
                                        ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400'
                                        : step.current
                                          ? 'border-amber-500/40 bg-amber-500/10 text-amber-700 dark:text-amber-400'
                                          : 'border-border text-muted-foreground',
                                )}
                            >
                                {step.caption}
                                {step.name ? ` · ${step.name}` : ''}
                            </li>
                        ))}
                    </ol>
                )}
                {item.submitted_at && (
                    <p className="mt-1 text-[12px] text-muted-foreground">
                        {item.submitted_by
                            ? `Diajukan ${item.submitted_by} · `
                            : ''}
                        {formatDateTime(item.submitted_at)}
                    </p>
                )}
            </div>
            <div className="flex shrink-0 items-center gap-3 sm:flex-col sm:items-end">
                <span
                    className={cn(
                        'text-[12px] tabular-nums',
                        item.waiting_days >= 3
                            ? 'font-semibold text-destructive'
                            : 'text-muted-foreground',
                    )}
                >
                    Menunggu {waitingLabel(item.waiting_days)}
                </span>
                {href && (
                    <Link
                        href={href}
                        className="inline-flex items-center gap-1 text-[13px] font-medium text-primary hover:underline"
                    >
                        Buka <ExternalLink className="size-3.5" />
                    </Link>
                )}
            </div>
        </li>
    );
}

/**
 * Persetujuan (Super Admin, user 2026-12-11): a read-only monitor of every
 * approval in the units — what waits and for whom, and the history of the
 * decisions per month. Approving stays with the signers (Koordinator, TL,
 * Manager UL, Leader Shift); each row opens the page where it is decided.
 */
export default function SuperAdminPersetujuan({
    pending,
    history,
    filters,
    options,
}: Props) {
    const [tab, setTab] = useState<'pending' | 'history'>(
        typeof window !== 'undefined' &&
            new URLSearchParams(window.location.search).has('month')
            ? 'history'
            : 'pending',
    );
    const total = KINDS.reduce(
        (sum, kind) => sum + pending[kind.key].length,
        0,
    );

    const visit = (next: Partial<Props['filters']>) => {
        const query = Object.fromEntries(
            Object.entries({ ...filters, ...next }).filter(
                ([, value]) => value !== null && value !== undefined,
            ),
        );

        router.get(approvals.index().url, query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    return (
        <>
            <Head title="Persetujuan" />
            <div className="flex min-w-0 flex-col gap-5 p-4 md:p-6">
                <PageHeader
                    title="Persetujuan"
                    description={
                        total > 0
                            ? `${total} persetujuan sedang menunggu di seluruh unit. Persetujuan tetap dilakukan oleh penanda tangan masing-masing.`
                            : 'Tidak ada persetujuan yang menunggu di seluruh unit.'
                    }
                />

                <div
                    role="tablist"
                    className="inline-flex w-full max-w-md rounded-md border border-border bg-muted p-1 text-sm"
                >
                    {(
                        [
                            ['pending', 'Menunggu', total, Inbox],
                            ['history', 'Riwayat', null, History],
                        ] as const
                    ).map(([key, label, count, Icon]) => (
                        <button
                            key={key}
                            type="button"
                            role="tab"
                            aria-selected={tab === key}
                            onClick={() => setTab(key)}
                            className={cn(
                                'flex flex-1 items-center justify-center gap-1.5 rounded-sm px-3 py-1.5 font-medium',
                                tab === key
                                    ? 'bg-card text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <Icon className="size-4" />
                            {label}
                            {count !== null && (
                                <span className="rounded-sm bg-primary/10 px-1.5 text-[12px] text-primary tabular-nums">
                                    {count}
                                </span>
                            )}
                        </button>
                    ))}
                </div>

                {tab === 'pending' &&
                    KINDS.map((kind) => (
                        <section
                            key={kind.key}
                            className="flex flex-col rounded-md border border-border bg-card"
                        >
                            <div className="flex items-center gap-2 border-b border-border px-4 py-3">
                                <span className="text-primary">
                                    {kind.icon}
                                </span>
                                <h2 className="flex-1 text-base font-semibold text-foreground">
                                    {kind.title}
                                    <span className="ml-2 rounded-sm bg-muted px-1.5 text-[12px] font-medium text-muted-foreground tabular-nums">
                                        {pending[kind.key].length}
                                    </span>
                                </h2>
                            </div>
                            {pending[kind.key].length === 0 ? (
                                <p className="px-4 py-4 text-[13px] text-muted-foreground">
                                    Tidak ada yang menunggu.
                                </p>
                            ) : (
                                <ul className="divide-y divide-border">
                                    {pending[kind.key].map((item) => (
                                        <PendingRow
                                            key={item.key}
                                            item={item}
                                        />
                                    ))}
                                </ul>
                            )}
                        </section>
                    ))}

                {tab === 'history' && (
                    <section className="flex flex-col overflow-hidden rounded-md border border-border bg-card">
                        <div className="flex flex-wrap items-center gap-2 border-b border-border px-4 py-3">
                            <FilterSelect
                                value={String(filters.month)}
                                onChange={(value) =>
                                    visit({
                                        month: Number(value ?? filters.month),
                                    })
                                }
                                placeholder="Bulan"
                                allLabel="Bulan ini"
                                options={OPERASI_MONTHS.map((name, index) => ({
                                    value: String(index + 1),
                                    label: name,
                                }))}
                            />
                            <FilterSelect
                                value={String(filters.year)}
                                onChange={(value) =>
                                    visit({
                                        year: Number(value ?? filters.year),
                                    })
                                }
                                placeholder="Tahun"
                                allLabel="Tahun ini"
                                options={options.years.map((year) => ({
                                    value: String(year),
                                    label: String(year),
                                }))}
                            />
                            <FilterSelect
                                value={filters.type ?? undefined}
                                onChange={(value) =>
                                    visit({ type: (value as Kind) ?? null })
                                }
                                placeholder="Jenis"
                                allLabel="Semua Jenis"
                                options={KINDS.map((kind) => ({
                                    value: kind.key,
                                    label: kind.short,
                                }))}
                            />
                            <FilterSelect
                                value={
                                    filters.unit_id === null
                                        ? undefined
                                        : String(filters.unit_id)
                                }
                                onChange={(value) =>
                                    visit({
                                        unit_id:
                                            value === undefined
                                                ? null
                                                : Number(value),
                                    })
                                }
                                placeholder="Unit"
                                allLabel="Semua Unit"
                                options={options.units.map((unit) => ({
                                    value: String(unit.id),
                                    label: unit.name,
                                }))}
                            />
                            <span className="ml-auto text-[12px] text-muted-foreground tabular-nums">
                                {history.length} keputusan
                            </span>
                        </div>
                        {history.length === 0 ? (
                            <EmptyState
                                title="Belum ada keputusan pada periode ini"
                                description="Riwayat memuat pengajuan, verifikasi, persetujuan, pengesahan dan penolakan laporan, keputusan pengajuan absensi, review logsheet serta penerimaan Lembar Mutasi."
                            />
                        ) : (
                            <ul className="divide-y divide-border">
                                {history.map((row) => (
                                    <li
                                        key={row.key}
                                        className="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-start sm:gap-4"
                                    >
                                        <span className="w-36 shrink-0 text-[12px] text-muted-foreground tabular-nums">
                                            {formatDateTime(row.at)}
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                                                <StatusBadge tone={row.tone}>
                                                    {row.action}
                                                </StatusBadge>
                                                <span className="text-sm font-medium text-foreground">
                                                    {row.title}
                                                </span>
                                            </div>
                                            <p className="mt-0.5 text-[13px] text-muted-foreground">
                                                {row.unit} · oleh {row.by}
                                            </p>
                                            {row.note && (
                                                <p className="mt-0.5 text-[13px] text-foreground">
                                                    Catatan: {row.note}
                                                </p>
                                            )}
                                        </div>
                                        <Link
                                            href={row.url}
                                            className="inline-flex shrink-0 items-center gap-1 text-[13px] font-medium text-primary hover:underline"
                                        >
                                            Buka{' '}
                                            <ExternalLink className="size-3.5" />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                )}
            </div>
        </>
    );
}

SuperAdminPersetujuan.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Persetujuan', href: approvals.index() },
    ],
};
