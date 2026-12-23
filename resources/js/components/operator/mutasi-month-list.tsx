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
import { TableCell, TableHead } from '@/components/ui/table';
import { monthLabel } from '@/lib/month-list';
import mutasiRoutes from '@/routes/operator/mutasi';
import type { IdName, Tone } from '@/types';

type RowStatus = 'baru' | 'draft' | 'diserahkan' | 'diterima';
type Signer = { regu: string | null; nama: string | null; at: string | null };

export type MutasiMonthListData = {
    bulan: string;
    rows: {
        tanggal: string;
        label: string;
        shift: string;
        jam: string;
        status: RowStatus;
        penyerah: Signer;
        penerima: Signer;
        gangguan: string | null;
        catatan: string | null;
    }[];
};

const STATUS: Record<RowStatus, { label: string; tone: Tone }> = {
    diterima: { label: 'Diterima', tone: 'success' },
    diserahkan: { label: 'Menunggu diterima', tone: 'info' },
    draft: { label: 'Draft', tone: 'warning' },
    baru: { label: 'Belum diisi', tone: 'neutral' },
};

/** Who signed the handover / receipt; a dash until it is signed. */
function SignerCell({ signer }: { signer: Signer }) {
    return (
        <TableCell className="whitespace-nowrap">
            {signer.at === null ? (
                '–'
            ) : (
                <>
                    {signer.regu && (
                        <span className="font-medium">Regu {signer.regu}</span>
                    )}
                    {signer.regu && signer.nama && ' · '}
                    {signer.nama}
                    <span className="block text-xs text-muted-foreground tabular-nums">
                        {signer.at}
                    </span>
                </>
            )}
        </TableCell>
    );
}

function NoteCell({ text }: { text: string | null }) {
    return (
        <TableCell>
            <span className="line-clamp-2 max-w-72" title={text ?? undefined}>
                {text ?? '–'}
            </span>
        </TableCell>
    );
}

/**
 * Lembar Mutasi on the desktop (user, 2026-12-23): every shift of the
 * month with who handed over, who received and what was noted.
 */
export function MutasiMonthList({
    unit,
    units,
    list,
    canWrite,
    currentSlot,
}: {
    unit: IdName;
    units: IdName[];
    list: MutasiMonthListData;
    canWrite: boolean;
    /** The shift running now, for the button of whoever fills the sheet. */
    currentSlot?: { tanggal: string; shift: string };
}) {
    const [status, setStatus] = useState<RowStatus | 'semua'>('semua');
    const rows = list.rows.filter(
        (row) => status === 'semua' || row.status === status,
    );
    const sheetUrl = (slot: { tanggal: string; shift: string }) =>
        `${mutasiRoutes.index().url}?unit_id=${unit.id}&tanggal=${slot.tanggal}&shift=${slot.shift}`;
    const open = (query: { unit_id?: number; bulan?: string }) =>
        router.get(mutasiRoutes.index().url, {
            unit_id: unit.id,
            bulan: list.bulan,
            ...query,
        });

    return (
        <>
            <Head title={`Lembar Mutasi ${monthLabel(list.bulan)}`} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Lembar Mutasi Operator"
                    description={`Serah terima tiap shift ${unit.name}, ${monthLabel(list.bulan)}. Klik satu shift untuk membuka lembarnya.`}
                    actions={
                        canWrite && currentSlot ? (
                            <Button asChild>
                                <Link href={sheetUrl(currentSlot)}>
                                    <PencilLine className="size-4" />
                                    Isi shift sekarang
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
                        ...(
                            ['diterima', 'diserahkan', 'draft', 'baru'] as const
                        ).map((value) => ({
                            value,
                            label: STATUS[value].label,
                            count: list.rows.filter(
                                (row) => row.status === value,
                            ).length,
                        })),
                    ]}
                />
                <MonthListTable
                    empty={
                        rows.length > 0
                            ? null
                            : `Tidak ada lembar mutasi untuk ditampilkan di ${monthLabel(list.bulan)}.`
                    }
                    head={
                        <>
                            <TableHead>Tanggal</TableHead>
                            <TableHead>Shift</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Diserahkan oleh</TableHead>
                            <TableHead>Diterima oleh</TableHead>
                            <TableHead>Gangguan mesin</TableHead>
                            <TableHead>Catatan</TableHead>
                            <ActionHead />
                        </>
                    }
                >
                    {rows.map((row, index) => {
                        const href = sheetUrl(row);
                        const empty = row.status === 'baru';

                        return (
                            <MonthListRow
                                key={`${row.tanggal}-${row.shift}`}
                                href={href}
                                muted={empty}
                            >
                                <TableCell className="font-medium whitespace-nowrap">
                                    {rows[index - 1]?.tanggal === row.tanggal
                                        ? ''
                                        : row.label}
                                </TableCell>
                                <TableCell className="whitespace-nowrap">
                                    <span className="font-medium capitalize">
                                        {row.shift}
                                    </span>
                                    <span className="ml-1.5 text-xs text-muted-foreground tabular-nums">
                                        {row.jam
                                            .replace(' s/d ', '–')
                                            .replace(' WITA', '')}
                                    </span>
                                </TableCell>
                                <TableCell className="whitespace-nowrap">
                                    <StatusBadge tone={STATUS[row.status].tone}>
                                        {STATUS[row.status].label}
                                    </StatusBadge>
                                </TableCell>
                                <SignerCell signer={row.penyerah} />
                                <SignerCell signer={row.penerima} />
                                <NoteCell text={row.gangguan} />
                                <NoteCell text={row.catatan} />
                                <ActionCell>
                                    <OpenSheetButton
                                        href={href}
                                        label={
                                            empty && canWrite ? 'Isi' : 'Detail'
                                        }
                                    />
                                </ActionCell>
                            </MonthListRow>
                        );
                    })}
                </MonthListTable>
            </div>
        </>
    );
}
