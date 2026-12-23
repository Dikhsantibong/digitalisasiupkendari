import { router } from '@inertiajs/react';
import {
    BadgeCheck,
    CheckCircle2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ChevronUp,
    Clock3,
    Eye,
    PowerOff,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

export type LogsheetReviewApprovalMark = {
    approved: boolean;
    name: string | null;
    at: string | null;
};

export type LogsheetReviewTableRow = {
    log_date: string;
    date_label: string;
    total_machines: number;
    reported_machines: number;
    ops_count: number;
    stopped_count: number;
    stopped_breakdown: Record<string, number>;
    filled_slots: number;
    approval_state:
        | 'approved'
        | 'waiting_tl'
        | 'waiting_koordinator'
        | 'today'
        | 'before_review'
        /** A day without any logsheet: its machines all left standby / out, or nothing entered. */
        | 'resting'
        | 'empty';
    can_review: boolean;
    approve_unit_ids?: number[];
    koordinator: LogsheetReviewApprovalMark;
    tl: LogsheetReviewApprovalMark;
};

export type LogsheetReviewTableData = {
    summary: {
        month: number;
        year: number;
        month_label: string;
        prev_month_date: string;
        next_month_date: string;
        total_days: number;
        pending_koordinator: number;
        pending_tl: number;
        approved: number;
        unapproved_total: number;
    };
    rows: LogsheetReviewTableRow[];
    /** The month's days up to today without a logsheet (desktop review list only). */
    empty_days?: LogsheetReviewTableRow[];
    review_url: string;
    stage: 'koordinator' | 'tl' | null;
    /** "TL Ophar" for a unit led by a TL Ophar (PLTD Langara), user 2026-12-22. */
    tl_label?: string;
};

type ApprovalFilter =
    'all' | 'unapproved' | 'waiting_koordinator' | 'waiting_tl' | 'approved';

const FILTER_OPTIONS: { key: ApprovalFilter; label: string }[] = [
    { key: 'all', label: 'Semua' },
    { key: 'unapproved', label: 'Belum Approve' },
    { key: 'waiting_koordinator', label: 'Belum Koordinator' },
    { key: 'waiting_tl', label: 'Belum TL' },
    { key: 'approved', label: 'Lengkap' },
];

function ApprovalCell({
    mark,
    state,
    pendingLabel,
}: {
    mark: LogsheetReviewApprovalMark;
    state: LogsheetReviewTableRow['approval_state'];
    pendingLabel: string;
}) {
    if (mark.approved) {
        return (
            <div className="inline-flex items-center gap-1.5 text-emerald-700 dark:text-emerald-300">
                <BadgeCheck className="size-3.5 shrink-0" />
                <div className="leading-tight">
                    <div className="font-semibold">
                        {mark.name ?? 'Disetujui'}
                    </div>
                    {mark.at && (
                        <div className="text-[10px] text-muted-foreground tabular-nums">
                            {mark.at}
                        </div>
                    )}
                </div>
            </div>
        );
    }

    if (state === 'today') {
        return (
            <span className="text-[11px] text-muted-foreground">
                Menunggu hari selesai
            </span>
        );
    }

    if (state === 'before_review') {
        return <span className="text-[11px] text-muted-foreground">—</span>;
    }

    return (
        <span className="inline-flex items-center gap-1 rounded border border-amber-500/35 bg-amber-500/10 px-1.5 py-0.5 text-[11px] font-medium text-amber-800 dark:text-amber-300">
            <Clock3 className="size-3 shrink-0" />
            {pendingLabel}
        </span>
    );
}

function StatusBadge({
    state,
    tlLabel,
}: {
    state: LogsheetReviewTableRow['approval_state'];
    tlLabel: string;
}) {
    if (state === 'approved') {
        return (
            <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300">
                <CheckCircle2 className="size-3" />
                Lengkap
            </span>
        );
    }

    if (state === 'waiting_tl') {
        return (
            <span className="inline-flex items-center gap-1 rounded-full bg-amber-500/15 px-2 py-0.5 text-[11px] font-semibold text-amber-800 dark:text-amber-300">
                <Clock3 className="size-3" />
                Belum {tlLabel}
            </span>
        );
    }

    if (state === 'waiting_koordinator') {
        return (
            <span className="inline-flex items-center gap-1 rounded-full bg-rose-500/15 px-2 py-0.5 text-[11px] font-semibold text-rose-700 dark:text-rose-300">
                <Clock3 className="size-3" />
                Belum Koordinator
            </span>
        );
    }

    if (state === 'today') {
        return (
            <span className="inline-flex items-center rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground">
                Hari Berjalan
            </span>
        );
    }

    return (
        <span className="inline-flex items-center rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground">
            Sebelum Review
        </span>
    );
}

/**
 * Tabular monthly overview of Operator Logsheets for reviewers (Koordinator Operasi,
 * TL Operasi, Super Admin, Project Leader), highlighting which dates are still
 * awaiting Koordinator or TL approval.
 */
export function LogsheetApprovalTable({
    table,
    unitId,
    unitName,
    selectedDate,
    onSelectDate,
}: {
    table: LogsheetReviewTableData;
    unitId: number;
    unitName: string;
    selectedDate: string;
    onSelectDate: (date: string) => void;
}) {
    const [filter, setFilter] = useState<ApprovalFilter>('all');
    const [collapsed, setCollapsed] = useState(false);
    const [approvingDate, setApprovingDate] = useState<string | null>(null);
    const tlLabel = table.tl_label ?? 'TL Operasi';

    const filterCounts: Record<ApprovalFilter, number> = useMemo(
        () => ({
            all: table.rows.length,
            unapproved: table.summary.unapproved_total,
            waiting_koordinator: table.summary.pending_koordinator,
            waiting_tl: table.summary.pending_tl,
            approved: table.summary.approved,
        }),
        [table],
    );

    const visibleRows = useMemo(
        () =>
            table.rows.filter((row) => {
                if (filter === 'unapproved') {
                    return (
                        row.approval_state === 'waiting_koordinator' ||
                        row.approval_state === 'waiting_tl'
                    );
                }

                if (filter === 'waiting_koordinator') {
                    return row.approval_state === 'waiting_koordinator';
                }

                if (filter === 'waiting_tl') {
                    return row.approval_state === 'waiting_tl';
                }

                if (filter === 'approved') {
                    return row.approval_state === 'approved';
                }

                return true;
            }),
        [table.rows, filter],
    );

    const handleApprove = (row: LogsheetReviewTableRow) => {
        setApprovingDate(row.log_date);
        const unitIds = row.approve_unit_ids;
        const payload =
            unitIds && unitIds.length > 1
                ? { unit_ids: unitIds, log_date: row.log_date }
                : {
                      unit_id: unitIds?.[0] ?? unitId,
                      log_date: row.log_date,
                  };

        router.post(table.review_url, payload, {
            preserveScroll: true,
            onFinish: () => setApprovingDate(null),
        });
    };

    return (
        <section className="flex flex-col gap-2 rounded-lg border border-border bg-card p-2.5 md:p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-2 text-xs">
                    <span className="font-semibold text-foreground">
                        Daftar Review &amp; Approval Logsheet · {unitName}
                    </span>
                    <div className="inline-flex items-center gap-1 rounded border border-border bg-background px-1 py-0.5">
                        <button
                            type="button"
                            onClick={() =>
                                onSelectDate(table.summary.prev_month_date)
                            }
                            title="Bulan sebelumnya"
                            className="rounded p-0.5 text-muted-foreground hover:bg-accent hover:text-foreground"
                        >
                            <ChevronLeft className="size-3.5" />
                        </button>
                        <span className="px-1.5 text-[11px] font-semibold text-foreground">
                            {table.summary.month_label}
                        </span>
                        <button
                            type="button"
                            onClick={() =>
                                onSelectDate(table.summary.next_month_date)
                            }
                            title="Bulan berikutnya"
                            className="rounded p-0.5 text-muted-foreground hover:bg-accent hover:text-foreground"
                        >
                            <ChevronRight className="size-3.5" />
                        </button>
                    </div>

                    <div className="flex flex-wrap items-center gap-1.5 text-[11px] font-medium">
                        <span
                            className={cn(
                                'inline-flex items-center gap-1 rounded px-1.5 py-0.5',
                                table.summary.pending_koordinator > 0
                                    ? 'bg-rose-500/15 text-rose-700 dark:text-rose-300'
                                    : 'bg-muted text-muted-foreground',
                            )}
                        >
                            <Clock3 className="size-3" />
                            {table.summary.pending_koordinator} Belum
                            Koordinator
                        </span>
                        <span
                            className={cn(
                                'inline-flex items-center gap-1 rounded px-1.5 py-0.5',
                                table.summary.pending_tl > 0
                                    ? 'bg-amber-500/15 text-amber-800 dark:text-amber-300'
                                    : 'bg-muted text-muted-foreground',
                            )}
                        >
                            <Clock3 className="size-3" />
                            {table.summary.pending_tl} Belum TL
                        </span>
                        <span className="inline-flex items-center gap-1 rounded bg-emerald-500/10 px-1.5 py-0.5 text-emerald-700 dark:text-emerald-300">
                            <CheckCircle2 className="size-3" />
                            {table.summary.approved} Lengkap
                        </span>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-1">
                    {!collapsed &&
                        FILTER_OPTIONS.map(({ key, label }) => {
                            const count = filterCounts[key];
                            const active = filter === key;

                            return (
                                <button
                                    key={key}
                                    type="button"
                                    onClick={() => setFilter(key)}
                                    className={cn(
                                        'inline-flex items-center gap-1 rounded border px-2 py-0.5 text-[11px] font-medium transition',
                                        active
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-background text-muted-foreground hover:bg-accent hover:text-foreground',
                                    )}
                                >
                                    <span>{label}</span>
                                    <span
                                        className={cn(
                                            'rounded px-1 text-[10px] tabular-nums',
                                            active
                                                ? 'bg-primary-foreground/20 text-primary-foreground'
                                                : 'bg-muted text-foreground',
                                        )}
                                    >
                                        {count}
                                    </span>
                                </button>
                            );
                        })}
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => setCollapsed((v) => !v)}
                        className="h-6 gap-1 px-2 text-[11px] text-muted-foreground"
                    >
                        {collapsed ? (
                            <>
                                <ChevronDown className="size-3.5" />
                                Tampilkan
                            </>
                        ) : (
                            <>
                                <ChevronUp className="size-3.5" />
                                Sembunyikan
                            </>
                        )}
                    </Button>
                </div>
            </div>

            {!collapsed &&
                (visibleRows.length === 0 ? (
                    <div className="rounded-md border border-dashed border-border py-4 text-center text-xs text-muted-foreground">
                        {table.rows.length === 0
                            ? `Belum ada data logsheet pada bulan ${table.summary.month_label}.`
                            : 'Tidak ada tanggal logsheet pada kategori filter ini.'}
                    </div>
                ) : (
                    <div className="max-h-72 overflow-auto rounded-md border border-border">
                        <table className="w-full border-collapse text-left text-xs">
                            <thead className="sticky top-0 z-10 border-b border-border bg-muted/95 text-[11px] font-semibold text-muted-foreground backdrop-blur">
                                <tr>
                                    <th className="px-3 py-2 whitespace-nowrap">
                                        Tanggal
                                    </th>
                                    <th className="px-3 py-2 whitespace-nowrap">
                                        Status Mesin
                                    </th>
                                    <th className="px-3 py-2 text-right whitespace-nowrap">
                                        Terisi
                                    </th>
                                    <th className="px-3 py-2 whitespace-nowrap">
                                        Koordinator Operasi
                                    </th>
                                    <th className="px-3 py-2 whitespace-nowrap">
                                        {tlLabel}
                                    </th>
                                    <th className="px-3 py-2 whitespace-nowrap">
                                        Status Approval
                                    </th>
                                    <th className="px-3 py-2 text-right whitespace-nowrap">
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border/70">
                                {visibleRows.map((row) => {
                                    const active =
                                        row.log_date === selectedDate;
                                    const isApproving =
                                        approvingDate === row.log_date;

                                    return (
                                        <tr
                                            key={row.log_date}
                                            onClick={() =>
                                                onSelectDate(row.log_date)
                                            }
                                            className={cn(
                                                'cursor-pointer transition-colors',
                                                active
                                                    ? 'bg-primary/5'
                                                    : 'hover:bg-muted/40',
                                            )}
                                        >
                                            <td className="px-3 py-2 font-medium whitespace-nowrap text-foreground">
                                                <div className="flex items-center gap-1.5">
                                                    <span
                                                        className={cn(
                                                            active &&
                                                                'font-bold text-primary',
                                                        )}
                                                    >
                                                        {row.date_label}
                                                    </span>
                                                    <span className="text-[10.5px] text-muted-foreground tabular-nums">
                                                        ({row.reported_machines}
                                                        /{row.total_machines}{' '}
                                                        mesin)
                                                    </span>
                                                </div>
                                            </td>
                                            <td className="px-3 py-2 whitespace-nowrap">
                                                <div className="flex flex-wrap items-center gap-1 text-[11px]">
                                                    {row.ops_count > 0 && (
                                                        <span className="inline-flex items-center gap-1 rounded bg-emerald-500/10 px-1.5 py-0.5 font-medium text-emerald-700 dark:text-emerald-300">
                                                            <CheckCircle2 className="size-3" />
                                                            {row.ops_count} OPS
                                                        </span>
                                                    )}
                                                    {Object.entries(
                                                        row.stopped_breakdown,
                                                    ).map(([code, count]) => (
                                                        <span
                                                            key={code}
                                                            className="inline-flex items-center gap-1 rounded bg-amber-500/10 px-1.5 py-0.5 font-medium text-amber-800 dark:text-amber-300"
                                                        >
                                                            <PowerOff className="size-3" />
                                                            {count} {code}
                                                        </span>
                                                    ))}
                                                    {row.ops_count === 0 &&
                                                        row.stopped_count ===
                                                            0 && (
                                                            <span className="text-muted-foreground">
                                                                —
                                                            </span>
                                                        )}
                                                </div>
                                            </td>
                                            <td className="px-3 py-2 text-right font-medium whitespace-nowrap tabular-nums">
                                                {row.filled_slots} jam
                                            </td>
                                            <td className="px-3 py-2 whitespace-nowrap">
                                                <ApprovalCell
                                                    mark={row.koordinator}
                                                    state={row.approval_state}
                                                    pendingLabel="Belum approve"
                                                />
                                            </td>
                                            <td className="px-3 py-2 whitespace-nowrap">
                                                <ApprovalCell
                                                    mark={row.tl}
                                                    state={row.approval_state}
                                                    pendingLabel={
                                                        row.koordinator.approved
                                                            ? 'Belum approve'
                                                            : 'Menunggu Koordinator'
                                                    }
                                                />
                                            </td>
                                            <td className="px-3 py-2 whitespace-nowrap">
                                                <StatusBadge
                                                    state={row.approval_state}
                                                    tlLabel={tlLabel}
                                                />
                                            </td>
                                            <td
                                                className="px-3 py-2 text-right whitespace-nowrap"
                                                onClick={(e) =>
                                                    e.stopPropagation()
                                                }
                                            >
                                                <div className="inline-flex items-center justify-end gap-1.5">
                                                    {active ? (
                                                        <span className="inline-flex items-center gap-1 rounded border border-primary/30 bg-primary/10 px-2 py-0.5 text-[11px] font-semibold text-primary">
                                                            Dibuka
                                                        </span>
                                                    ) : (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                onSelectDate(
                                                                    row.log_date,
                                                                )
                                                            }
                                                            className="h-7 gap-1 px-2 text-[11px]"
                                                        >
                                                            <Eye className="size-3" />
                                                            Review
                                                        </Button>
                                                    )}
                                                    {row.can_review && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            onClick={() =>
                                                                handleApprove(
                                                                    row,
                                                                )
                                                            }
                                                            disabled={
                                                                isApproving
                                                            }
                                                            className="h-7 gap-1 px-2 text-[11px]"
                                                        >
                                                            <BadgeCheck className="size-3" />
                                                            {isApproving
                                                                ? 'Menyimpan…'
                                                                : 'Approve'}
                                                        </Button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                ))}
        </section>
    );
}
