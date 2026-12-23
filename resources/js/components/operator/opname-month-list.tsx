import { Head, Link, router } from '@inertiajs/react';
import { PencilLine } from 'lucide-react';
import { useState } from 'react';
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
import {
    TableCell,
    TableFooter,
    TableHead,
    TableRow,
} from '@/components/ui/table';
import { monthLabel, todayWita } from '@/lib/month-list';
import type { IdName, Tone } from '@/types';

type RowStatus = 'lengkap' | 'sebagian' | 'kosong';

export type OpnameMonthListData = {
    bulan: string;
    columns: {
        key: string;
        label: string;
        unit: string | null;
        digits: number;
        /** Whether the month's sum means something (pemakaian, kWh — not a tank level). */
        total: boolean;
    }[];
    rows: {
        tanggal: string;
        label: string;
        status: RowStatus;
        filled: number;
        items: number;
        figures: Record<string, number | null>;
        catatan: string | null;
        by: string | null;
        at: string | null;
    }[];
};

const STATUS: Record<RowStatus, { label: string; tone: Tone }> = {
    lengkap: { label: 'Lengkap', tone: 'success' },
    sebagian: { label: 'Sebagian', tone: 'warning' },
    kosong: { label: 'Belum diisi', tone: 'neutral' },
};

const format = (value: number | null | undefined, digits: number) =>
    value === null || value === undefined
        ? '–'
        : value.toLocaleString('id-ID', { maximumFractionDigits: digits });

/**
 * An opname on the desktop (user, 2026-12-23): the month's days with their main
 * figures, so the month is read at once and only the day that needs a look is
 * opened; whoever fills it goes straight to today's sheet.
 */
export function OpnameMonthList({
    title,
    indexUrl,
    unit,
    units,
    list,
    canWrite,
}: {
    title: string;
    indexUrl: string;
    unit: IdName;
    units: IdName[];
    list: OpnameMonthListData;
    canWrite: boolean;
}) {
    const [status, setStatus] = useState<RowStatus | 'semua'>('semua');
    const count = (value: RowStatus) =>
        list.rows.filter((row) => row.status === value).length;
    const rows = list.rows.filter(
        (row) => status === 'semua' || row.status === status,
    );
    const open = (query: { unit_id?: number; bulan?: string }) =>
        router.get(indexUrl, {
            unit_id: unit.id,
            bulan: list.bulan,
            ...query,
        });
    const sheetUrl = (tanggal: string) =>
        `${indexUrl}?unit_id=${unit.id}&tanggal=${tanggal}`;
    // Most months have no note at all: the column only takes room when one is written.
    const hasNotes = list.rows.some((row) => row.catatan !== null);
    const totals = list.columns.map((column) => {
        const values = list.rows
            .map((row) => row.figures[column.key])
            .filter((value): value is number => typeof value === 'number');

        return column.total && values.length > 0
            ? values.reduce((sum, value) => sum + value, 0)
            : null;
    });

    return (
        <>
            <Head title={`${title} ${monthLabel(list.bulan)}`} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={`Opname harian ${unit.name}, ${monthLabel(list.bulan)}. Klik satu hari untuk membuka lembarnya.`}
                    actions={
                        canWrite ? (
                            <Button asChild>
                                <Link href={sheetUrl(todayWita())}>
                                    <PencilLine className="size-4" />
                                    Isi hari ini
                                </Link>
                            </Button>
                        ) : undefined
                    }
                />
                <MonthListFilter
                    units={units}
                    unitId={unit.id}
                    bulan={list.bulan}
                    onUnit={(unit_id) => open({ unit_id })}
                    onBulan={(bulan) => open({ bulan })}
                    status={status}
                    onStatus={setStatus}
                    statuses={[
                        {
                            value: 'semua',
                            label: 'Semua',
                            count: list.rows.length,
                        },
                        ...(['lengkap', 'sebagian', 'kosong'] as const).map(
                            (value) => ({
                                value,
                                label: STATUS[value].label,
                                count: count(value),
                            }),
                        ),
                    ]}
                />
                <MonthListTable
                    empty={
                        rows.length > 0
                            ? null
                            : `Tidak ada data opname untuk ditampilkan di ${monthLabel(list.bulan)}.`
                    }
                    head={
                        <>
                            <TableHead>Tanggal</TableHead>
                            <TableHead>Status</TableHead>
                            {list.columns.map((column) => (
                                <TableHead
                                    key={column.key}
                                    className="text-right whitespace-normal"
                                >
                                    {column.label}
                                    {column.unit && (
                                        <span className="font-normal whitespace-nowrap normal-case">
                                            {' '}
                                            ({column.unit})
                                        </span>
                                    )}
                                </TableHead>
                            ))}
                            {hasNotes && <TableHead>Catatan</TableHead>}
                            <TableHead>Diisi oleh</TableHead>
                            <ActionHead />
                        </>
                    }
                    foot={
                        status === 'semua' &&
                        totals.some((total) => total !== null) ? (
                            <TableFooter>
                                <TableRow>
                                    <TableCell colSpan={2}>
                                        Total sebulan
                                    </TableCell>
                                    {list.columns.map((column, index) => (
                                        <TableCell
                                            key={column.key}
                                            className="text-right tabular-nums"
                                        >
                                            {column.total
                                                ? format(
                                                      totals[index],
                                                      column.digits,
                                                  )
                                                : ''}
                                        </TableCell>
                                    ))}
                                    <TableCell colSpan={hasNotes ? 3 : 2} />
                                </TableRow>
                            </TableFooter>
                        ) : undefined
                    }
                >
                    {rows.map((row) => {
                        const empty = row.status === 'kosong';
                        const href =
                            empty && !canWrite ? null : sheetUrl(row.tanggal);

                        return (
                            <MonthListRow
                                key={row.tanggal}
                                href={href}
                                muted={empty}
                            >
                                <TableCell className="font-medium whitespace-nowrap">
                                    {row.label}
                                </TableCell>
                                <TableCell className="whitespace-nowrap">
                                    <StatusBadge tone={STATUS[row.status].tone}>
                                        {STATUS[row.status].label}
                                    </StatusBadge>
                                    {row.status === 'sebagian' && (
                                        <span className="mt-0.5 block text-xs text-muted-foreground tabular-nums">
                                            {row.filled} dari {row.items} baris
                                        </span>
                                    )}
                                </TableCell>
                                {list.columns.map((column) => (
                                    <TableCell
                                        key={column.key}
                                        className="text-right whitespace-nowrap tabular-nums"
                                    >
                                        {format(
                                            row.figures[column.key],
                                            column.digits,
                                        )}
                                    </TableCell>
                                ))}
                                {hasNotes && (
                                    <TableCell>
                                        <span
                                            className="line-clamp-2 max-w-64"
                                            title={row.catatan ?? undefined}
                                        >
                                            {row.catatan ?? '–'}
                                        </span>
                                    </TableCell>
                                )}
                                <TableCell className="whitespace-nowrap">
                                    {empty ? '–' : (row.by ?? '–')}
                                    {row.at && (
                                        <span className="block text-xs text-muted-foreground tabular-nums">
                                            {row.at}
                                        </span>
                                    )}
                                </TableCell>
                                <ActionCell>
                                    {href !== null && (
                                        <OpenSheetButton
                                            href={href}
                                            label={empty ? 'Isi' : 'Detail'}
                                        />
                                    )}
                                </ActionCell>
                            </MonthListRow>
                        );
                    })}
                </MonthListTable>
            </div>
        </>
    );
}
