import { Head, Link, router } from '@inertiajs/react';
import {
    Check,
    ChevronRight,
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
import {
    ApprovalProcess,
    approvalRungs,
    approvalStage,
} from '@/components/approval-steps';
import type { ApprovalStep } from '@/components/approval-steps';
import { EmptyState } from '@/components/empty-state';
import { FilterSelect } from '@/components/filter-bar';
import { formatStamp } from '@/components/monitoring/shared';
import { OPERASI_MONTHS } from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import approvals from '@/routes/approvals';
import type { Tone } from '@/types';

type PendingItem = {
    key: string;
    unit: string;
    title: string;
    period?: string;
    detail?: string;
    /** Form lembur: "SPKL 001/…". */
    number?: string;
    reason?: string | null;
    status: string;
    waiting_for?: string | null;
    /** Logsheet review: the day under review. */
    log_date?: string;
    submitted_by?: string | null;
    submitted_position?: string | null;
    submitted_at?: string | null;
    waiting_days: number;
    steps?: ApprovalStep[];
    url?: string;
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
        title: 'Persetujuan Laporan',
        short: 'Laporan',
        icon: <FileText className="size-5" />,
    },
    {
        key: 'absensi',
        title: 'Pengajuan Absensi & Form Lembur',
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

/** How long it waits at the current step; red from three days on. */
function WaitingDays({ days }: { days: number }) {
    return (
        <span
            className={cn(
                'tabular-nums',
                days >= 3
                    ? 'font-semibold text-destructive'
                    : 'text-muted-foreground',
            )}
        >
            {days <= 0 ? 'Masuk hari ini' : `Menunggu ${days} hari`}
        </span>
    );
}

/** What waits on the left, its whole approval process beside it. */
function ProcessRow({
    item,
    steps,
}: {
    item: PendingItem;
    steps: ApprovalStep[];
}) {
    const href = item.document_url ?? item.url;
    const rungs = approvalRungs({ ...item, steps });

    return (
        <li className="grid gap-4 px-4 py-4 xl:grid-cols-[15rem_minmax(0,1fr)] xl:gap-6">
            <div className="flex min-w-0 items-start justify-between gap-3 xl:flex-col xl:justify-start">
                <div className="flex min-w-0 flex-col gap-0.5 text-[13px]">
                    <p className="text-sm font-semibold text-foreground">
                        {item.title}
                    </p>
                    <p className="text-muted-foreground">
                        {[item.unit, item.number, item.period]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                    <p className="flex flex-wrap gap-x-2">
                        <span className="text-foreground">
                            {approvalStage(rungs)}
                        </span>
                        <WaitingDays days={item.waiting_days} />
                    </p>
                    {item.reason && (
                        <p className="text-muted-foreground">
                            Alasan: {item.reason}
                        </p>
                    )}
                </div>
                {href && (
                    <Button
                        asChild
                        size="sm"
                        variant="outline"
                        className="shrink-0"
                    >
                        <Link href={href}>Buka</Link>
                    </Button>
                )}
            </div>
            <ApprovalProcess rungs={rungs} />
        </li>
    );
}

/** One decision, without a chain: who may take it is said in words. */
function DecisionRow({ item }: { item: PendingItem }) {
    return (
        <li className="flex items-start justify-between gap-3 px-4 py-3">
            <div className="flex min-w-0 flex-col gap-0.5 text-[13px]">
                <p className="text-sm font-semibold text-foreground">
                    {item.title}
                </p>
                <p className="text-muted-foreground">
                    {[item.unit, item.period, item.detail]
                        .filter(Boolean)
                        .join(' · ')}
                </p>
                <p>
                    <span className="font-medium text-primary">
                        {item.waiting_for
                            ? `Menunggu keputusan ${item.waiting_for}`
                            : item.status}
                    </span>
                </p>
                {item.reason && (
                    <p className="text-muted-foreground">
                        Alasan: {item.reason}
                    </p>
                )}
                <p className="flex flex-wrap gap-x-2">
                    <WaitingDays days={item.waiting_days} />
                    {item.submitted_at && item.waiting_days > 0 && (
                        <span className="text-muted-foreground">
                            sejak {formatStamp(item.submitted_at)}
                        </span>
                    )}
                </p>
            </div>
            {item.url && (
                <Button
                    asChild
                    size="sm"
                    variant="outline"
                    className="shrink-0"
                >
                    <Link href={item.url}>Buka</Link>
                </Button>
            )}
        </li>
    );
}

/** How many days of a unit are listed before "Tampilkan semua". */
const LOGSHEET_ROWS = 7;

const LOG_DATE = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

/** Where one reviewer stands on a day: the time of the review, or whose turn it is. */
function ReviewState({ step, holder }: { step: ApprovalStep; holder: string }) {
    if (step.signed_at) {
        return (
            <span className="flex flex-wrap items-center gap-x-1 font-medium text-emerald-700 dark:text-emerald-400">
                <Check className="size-4" />
                Selesai · {formatStamp(step.signed_at)}
                {step.name && step.name !== holder && (
                    <span className="font-normal text-muted-foreground">
                        oleh {step.name}
                    </span>
                )}
            </span>
        );
    }

    return step.current ? (
        <span className="font-medium text-primary">Giliran sekarang</span>
    ) : (
        <span className="text-muted-foreground">Berikutnya</span>
    );
}

/**
 * The logsheet days of one unit still to review: the same two reviewers every
 * day, so their names stand in the header and a day takes one line.
 */
function LogsheetUnit({ unit, items }: { unit: string; items: PendingItem[] }) {
    const [all, setAll] = useState(false);
    const shown = all ? items : items.slice(0, LOGSHEET_ROWS);
    const reviewers = (items[0].steps ?? []).map((step, index) => ({
        position: step.position,
        // A day already reviewed carries who did it, a waiting day the holder of the jabatan.
        name:
            items
                .map((item) => item.steps?.[index])
                .find((other) => other && !other.signed_at)?.name ?? step.name,
    }));
    const dateOf = (item: PendingItem) =>
        item.log_date
            ? LOG_DATE.format(new Date(`${item.log_date}T00:00:00`))
            : item.title;

    return (
        <div>
            <h3 className="px-4 pt-3 pb-1 text-sm font-semibold text-foreground">
                {unit}
                <span className="ml-2 text-[13px] font-normal text-muted-foreground">
                    {items.length} hari belum selesai direview
                </span>
            </h3>

            <table className="hidden w-full table-fixed text-[13px] md:table">
                <thead>
                    <tr className="border-b border-border text-left align-bottom text-xs text-muted-foreground">
                        <th className="w-[28%] px-4 py-2 font-medium">
                            Tanggal
                        </th>
                        {reviewers.map((reviewer, index) => (
                            <th
                                key={reviewer.position}
                                className="px-4 py-2 font-medium"
                            >
                                {index + 1}. {reviewer.position}
                                <span className="block font-normal text-foreground">
                                    {reviewer.name ?? 'Belum ada pegawai'}
                                </span>
                            </th>
                        ))}
                        <th className="w-36 px-4 py-2 font-medium">Lama</th>
                        <th className="w-20 px-4 py-2">
                            <span className="sr-only">Aksi</span>
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-border">
                    {shown.map((item) => (
                        <tr key={item.key}>
                            <td className="px-4 py-2 font-medium text-foreground">
                                {dateOf(item)}
                                <span className="ml-2 font-normal text-muted-foreground">
                                    {item.detail}
                                </span>
                            </td>
                            {item.steps?.map((step, index) => (
                                <td key={step.sequence} className="px-4 py-2">
                                    <ReviewState
                                        step={step}
                                        holder={reviewers[index]?.name ?? ''}
                                    />
                                </td>
                            ))}
                            <td className="px-4 py-2 whitespace-nowrap">
                                <WaitingDays days={item.waiting_days} />
                            </td>
                            <td className="px-4 py-2 text-right">
                                {item.url && (
                                    <Link
                                        href={item.url}
                                        aria-label={`Buka logsheet ${unit} ${dateOf(item)}`}
                                        className="font-medium text-primary hover:underline"
                                    >
                                        Buka
                                    </Link>
                                )}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>

            <div className="md:hidden">
                <ol className="border-b border-border px-4 pb-3 text-[13px]">
                    {reviewers.map((reviewer, index) => (
                        <li key={reviewer.position}>
                            <span className="text-muted-foreground">
                                {index + 1}. {reviewer.position}:
                            </span>{' '}
                            {reviewer.name ?? 'Belum ada pegawai'}
                        </li>
                    ))}
                </ol>
                <ul className="divide-y divide-border">
                    {shown.map((item) => (
                        <li key={item.key}>
                            <Link
                                href={item.url ?? '#'}
                                className="flex items-center gap-2 px-4 py-2.5 text-[13px]"
                            >
                                <span className="min-w-0 flex-1">
                                    <span className="flex flex-wrap justify-between gap-x-2">
                                        <span className="font-medium text-foreground">
                                            {dateOf(item)}
                                        </span>
                                        <WaitingDays days={item.waiting_days} />
                                    </span>
                                    <span className="block text-primary">
                                        Giliran{' '}
                                        {
                                            item.steps?.find(
                                                (step) => step.current,
                                            )?.position
                                        }
                                    </span>
                                </span>
                                <ChevronRight className="size-4 shrink-0 text-muted-foreground" />
                            </Link>
                        </li>
                    ))}
                </ul>
            </div>

            {items.length > LOGSHEET_ROWS && (
                <button
                    type="button"
                    aria-expanded={all}
                    onClick={() => setAll(!all)}
                    className="min-h-11 w-full border-t border-border px-4 text-left text-[13px] font-medium text-primary hover:bg-muted"
                >
                    {all
                        ? `Tampilkan ${LOGSHEET_ROWS} hari terlama saja`
                        : `Tampilkan semua ${items.length} hari`}
                </button>
            )}
        </div>
    );
}

function LogsheetPending({ items }: { items: PendingItem[] }) {
    const units = [...new Set(items.map((item) => item.unit))];

    return (
        <div className="divide-y divide-border">
            {units.map((unit) => (
                <LogsheetUnit
                    key={unit}
                    unit={unit}
                    items={items.filter((item) => item.unit === unit)}
                />
            ))}
        </div>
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

    const quiet = KINDS.filter((kind) => pending[kind.key].length === 0).map(
        (kind) => kind.title,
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
                    KINDS.filter((kind) => pending[kind.key].length > 0).map(
                        (kind) => (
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
                                {kind.key === 'logsheet' ? (
                                    <LogsheetPending items={pending.logsheet} />
                                ) : (
                                    <ul className="divide-y divide-border">
                                        {pending[kind.key].map((item) =>
                                            item.steps?.length ? (
                                                <ProcessRow
                                                    key={item.key}
                                                    item={item}
                                                    steps={item.steps}
                                                />
                                            ) : (
                                                <DecisionRow
                                                    key={item.key}
                                                    item={item}
                                                />
                                            ),
                                        )}
                                    </ul>
                                )}
                            </section>
                        ),
                    )}

                {tab === 'pending' && quiet.length > 0 && (
                    <p className="text-[13px] text-muted-foreground">
                        Tidak ada yang menunggu untuk {quiet.join(', ')}.
                    </p>
                )}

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
