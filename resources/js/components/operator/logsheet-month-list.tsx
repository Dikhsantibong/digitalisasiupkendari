import { Head, Link, router } from '@inertiajs/react';
import { BadgeCheck, PencilLine } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import type {
    LogsheetReviewApprovalMark,
    LogsheetReviewTableData,
    LogsheetReviewTableRow,
} from '@/components/operator/logsheet-approval-table';
import {
    ActionCell,
    ActionHead,
    OpenSheetButton,
    MonthListFilter,
    MonthListRow,
    MonthListTable,
} from '@/components/operator/month-list';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { TableCell, TableHead } from '@/components/ui/table';
import { monthLabel, todayWita } from '@/lib/month-list';
import logsheet from '@/routes/operator/logsheet';
import type { IdName, Tone } from '@/types';

type State = LogsheetReviewTableRow['approval_state'];
type Filter =
    'semua' | 'waiting_koordinator' | 'waiting_tl' | 'approved' | 'empty';

function MarkCell({ mark }: { mark: LogsheetReviewApprovalMark }) {
    return (
        <TableCell>
            {mark.name ?? '–'}
            {mark.at && (
                <span className="block text-xs text-muted-foreground tabular-nums">
                    {mark.at}
                </span>
            )}
        </TableCell>
    );
}

/**
 * The Logsheet Operator on the desktop (user, 2026-12-23): the month's
 * days, whose review they still wait for, and one click to the day's sheets.
 */
export function LogsheetMonthList({
    table,
    bulan,
    scope,
    canFill,
    notice,
}: {
    table: LogsheetReviewTableData;
    bulan: string;
    /** An operator: gets the button to today's sheet. */
    canFill: boolean;
    /** Shown above the filters, e.g. that mode koreksi is open. */
    notice?: ReactNode;
    /** The unit — or, for a TL of a whole UL, the UL — whose days are listed. */
    scope: {
        label: string;
        name: string;
        param: 'unit_id' | 'service_unit_id';
        id: number;
        /** The unit a mark without its own units goes to. */
        unitId: number;
        options: IdName[];
    };
}) {
    const [filter, setFilter] = useState<Filter>('semua');
    const [approving, setApproving] = useState<string | null>(null);
    const tlLabel = table.tl_label ?? 'TL Operasi';
    const states: Record<State, { label: string; tone: Tone }> = {
        approved: { label: 'Lengkap', tone: 'success' },
        waiting_tl: { label: `Menunggu ${tlLabel}`, tone: 'warning' },
        waiting_koordinator: { label: 'Menunggu Koordinator', tone: 'warning' },
        today: { label: 'Hari berjalan', tone: 'info' },
        before_review: { label: 'Tanpa review', tone: 'neutral' },
        resting: { label: 'Tidak beroperasi', tone: 'neutral' },
        empty: { label: 'Belum diisi', tone: 'neutral' },
    };
    const all = [...table.rows, ...(table.empty_days ?? [])].sort((a, b) =>
        b.log_date.localeCompare(a.log_date),
    );
    const rows = all.filter(
        (row) => filter === 'semua' || row.approval_state === filter,
    );
    const count = (state: State) =>
        all.filter((row) => row.approval_state === state).length;
    const open = (query: Record<string, string | number>) =>
        router.get(logsheet.index().url, {
            [scope.param]: scope.id,
            bulan,
            ...query,
        });

    const sheetUrl = (date: string) =>
        `${logsheet.index().url}?${scope.param}=${scope.id}&log_date=${date}`;

    const approve = (row: LogsheetReviewTableRow) => {
        const unitIds = row.approve_unit_ids ?? [];
        setApproving(row.log_date);
        router.post(
            table.review_url,
            {
                log_date: row.log_date,
                ...(unitIds.length > 1
                    ? { unit_ids: unitIds }
                    : { unit_id: unitIds[0] ?? scope.unitId }),
            },
            { preserveScroll: true, onFinish: () => setApproving(null) },
        );
    };

    return (
        <>
            <Head title={`Logsheet Operator ${monthLabel(bulan)}`} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Logsheet Operator"
                    description={`Logsheet harian ${scope.name}, ${monthLabel(bulan)}. Klik satu hari untuk membuka lembar mesinnya.`}
                    actions={
                        canFill ? (
                            <Button asChild>
                                <Link href={sheetUrl(todayWita())}>
                                    <PencilLine className="size-4" />
                                    Isi hari ini
                                </Link>
                            </Button>
                        ) : undefined
                    }
                />
                {notice}
                <MonthListFilter
                    unitLabel={scope.label}
                    units={scope.options}
                    unitId={scope.id}
                    bulan={bulan}
                    onUnit={(id) => open({ [scope.param]: id })}
                    onBulan={(value) => open({ bulan: value })}
                    status={filter}
                    onStatus={setFilter}
                    statuses={[
                        { value: 'semua', label: 'Semua', count: all.length },
                        {
                            value: 'waiting_koordinator',
                            label: states.waiting_koordinator.label,
                            count: count('waiting_koordinator'),
                        },
                        {
                            value: 'waiting_tl',
                            label: states.waiting_tl.label,
                            count: count('waiting_tl'),
                        },
                        {
                            value: 'approved',
                            label: states.approved.label,
                            count: count('approved'),
                        },
                        {
                            value: 'empty',
                            label: states.empty.label,
                            count: count('empty'),
                        },
                    ]}
                />
                <MonthListTable
                    empty={
                        rows.length > 0
                            ? null
                            : `Tidak ada logsheet untuk ditampilkan di ${monthLabel(bulan)}.`
                    }
                    head={
                        <>
                            <TableHead>Tanggal</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Mesin</TableHead>
                            <TableHead className="text-right">
                                Jam terisi
                            </TableHead>
                            <TableHead>Koordinator Operasi</TableHead>
                            <TableHead>{tlLabel}</TableHead>
                            <ActionHead />
                        </>
                    }
                >
                    {rows.map((row) => {
                        const state = states[row.approval_state];
                        const machines = [
                            ...(row.ops_count > 0
                                ? [`${row.ops_count} OPS`]
                                : []),
                            ...Object.entries(row.stopped_breakdown).map(
                                ([code, total]) => `${total} ${code}`,
                            ),
                        ].join(' · ');
                        const href = sheetUrl(row.log_date);

                        return (
                            <MonthListRow
                                key={row.log_date}
                                href={href}
                                muted={row.approval_state === 'empty'}
                            >
                                <TableCell className="font-medium whitespace-nowrap">
                                    {row.date_label}
                                </TableCell>
                                <TableCell className="whitespace-nowrap">
                                    <StatusBadge tone={state.tone}>
                                        {state.label}
                                    </StatusBadge>
                                </TableCell>
                                <TableCell className="whitespace-nowrap tabular-nums">
                                    {machines || '–'}
                                    <span className="block text-xs text-muted-foreground">
                                        {row.reported_machines} dari{' '}
                                        {row.total_machines} mesin
                                    </span>
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {row.filled_slots || '–'}
                                </TableCell>
                                <MarkCell mark={row.koordinator} />
                                <MarkCell mark={row.tl} />
                                <ActionCell>
                                    {row.can_review && (
                                        <Button
                                            size="sm"
                                            onClick={() => approve(row)}
                                            disabled={approving !== null}
                                        >
                                            <BadgeCheck className="size-4" />
                                            {approving === row.log_date
                                                ? 'Menyimpan…'
                                                : 'Approve'}
                                        </Button>
                                    )}
                                    <OpenSheetButton href={href} />
                                </ActionCell>
                            </MonthListRow>
                        );
                    })}
                </MonthListTable>
            </div>
        </>
    );
}
