import { Head, router } from '@inertiajs/react';
import { Fragment, useRef, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { ExportActions, PhoneExportActions } from '@/components/export-actions';
import {
    MobileDaySheet,
    MobileMonthSummary,
} from '@/components/mobile/day-sheet';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { SummaryCard } from '@/components/summary-card';
import { Button } from '@/components/ui/button';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';
import tambahGanti from '@/routes/operasi/pengusahaan/pelumas-tambah-ganti';
import pemakaianPelumas from '@/routes/operasi/pengusahaan/pemakaian-pelumas';

type Machine = {
    id: number;
    name: string;
    type: string | null;
    serial_number: string | null;
};

type MachineGroup = { merk: string; machines: Machine[] };

type LubricantBlock = {
    id: number;
    name: string;
    code: string | null;
    unit_label: string;
    groups: MachineGroup[];
};

type Filters = { unit_id: number; month: number; year: number };

/** "{lubricantId}_{machineId}" → day → amount. */
type Readings = Record<string, Record<string, number>>;

type Props = {
    unit: { id: number; name: string };
    units: { id: number; name: string }[];
    filters: Filters;
    period_label: string;
    days_in_month: number;
    groups: MachineGroup[];
    lubricants: {
        id: number;
        name: string;
        code: string | null;
        unit_label: string;
    }[];
    blocks: LubricantBlock[];
    tambah: Readings;
    ganti: Readings;
};

type Jenis = 'tambah' | 'ganti';

const NUMBER = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
const format = (value: number) => NUMBER.format(value);
const YEARS = Array.from(
    { length: 7 },
    (_, i) => new Date().getFullYear() - 4 + i,
);

const blockMachines = (block: LubricantBlock) =>
    block.groups.flatMap((group) => group.machines);

/**
 * Pelumas Tambah & Ganti: per jenis pelumas × mesin per tanggal the pelumas
 * tambah (top-up) or the pelumas ganti (oil change), read-only from Pemakaian
 * Pelumas where the two are filled apart. All lubricant types are displayed
 * together in distinct column blocks (no lubricant filter dropdown).
 */
export default function PelumasTambahGantiIndex({
    unit,
    units,
    filters,
    period_label,
    days_in_month,
    blocks,
    tambah,
    ganti,
}: Props) {
    const [jenis, setJenis] = useState<Jenis>('tambah');
    const blockRefs = useRef<Record<number, HTMLTableCellElement | null>>({});
    const compact = useCompactLayout();
    const visit = (patch: Partial<Filters>) =>
        router.get(
            tambahGanti.index().url,
            { ...filters, ...patch },
            { preserveScroll: true },
        );

    const days = Array.from({ length: days_in_month }, (_, i) => i + 1);
    const multiBlock = blocks.length > 1;
    const source = jenis === 'tambah' ? tambah : ganti;

    const cellValue = (
        lubricantId: number,
        machineId: number,
        day: number,
        from: Readings = source,
    ) => from[`${lubricantId}_${machineId}`]?.[day] ?? 0;

    const machineTotal = (
        lubricantId: number,
        machineId: number,
        from: Readings = source,
    ) =>
        days.reduce(
            (total, day) => total + cellValue(lubricantId, machineId, day, from),
            0,
        );

    const blockDayTotal = (
        block: LubricantBlock,
        day: number,
        from: Readings = source,
    ) =>
        blockMachines(block).reduce(
            (total, machine) =>
                total + cellValue(block.id, machine.id, day, from),
            0,
        );

    const blockTotal = (block: LubricantBlock, from: Readings = source) =>
        blockMachines(block).reduce(
            (total, machine) => total + machineTotal(block.id, machine.id, from),
            0,
        );

    const dayTotal = (day: number, from: Readings = source) =>
        blocks.reduce((total, block) => total + blockDayTotal(block, day, from), 0);

    const grandOf = (from: Readings) =>
        blocks.reduce((total, block) => total + blockTotal(block, from), 0);

    const query = {
        unit_id: filters.unit_id,
        month: filters.month,
        year: filters.year,
        jenis,
    };

    const exportProps = {
        pdfUrl: tambahGanti.pdf({ query }).url,
        name: 'Pelumas Tambah & Ganti',
    };

    const scrollToBlock = (blockId: number) => {
        blockRefs.current[blockId]?.scrollIntoView({
            behavior: 'smooth',
            inline: 'start',
            block: 'nearest',
        });
    };

    return (
        <>
            <Head title="Pelumas Tambah & Ganti" />
            <div className="flex min-w-0 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Pelumas Tambah & Ganti"
                    description={`Rincian pemakaian pelumas tambah dan pelumas ganti per jenis pelumas dan mesin per hari — ${unit.name}, ${period_label}. Diisi di menu Pemakaian Pelumas.`}
                    actions={<PhoneExportActions {...exportProps} />}
                />

                <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-secondary p-3">
                    <OperasiSelect
                        label="Unit Layanan (UL)"
                        className="w-52"
                        value={String(filters.unit_id)}
                        onChange={(v) => visit({ unit_id: Number(v) })}
                        options={units.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))}
                    />
                    <OperasiSelect
                        label="Bulan"
                        className="w-36"
                        value={String(filters.month)}
                        onChange={(v) => visit({ month: Number(v) })}
                        options={OPERASI_MONTHS.map((label, index) => ({
                            value: String(index + 1),
                            label,
                        }))}
                    />
                    <OperasiSelect
                        label="Tahun"
                        className="w-28"
                        value={String(filters.year)}
                        onChange={(v) => visit({ year: Number(v) })}
                        options={YEARS.map((y) => ({
                            value: String(y),
                            label: String(y),
                        }))}
                    />
                    <OperasiSelect
                        label="Pemakaian"
                        className="w-40"
                        value={jenis}
                        onChange={(v) => setJenis(v as Jenis)}
                        options={[
                            { value: 'tambah', label: 'Pelumas Tambah' },
                            { value: 'ganti', label: 'Pelumas Ganti' },
                        ]}
                    />
                    <Button variant="link" className="ml-auto" asChild>
                        <a
                            href={
                                pemakaianPelumas.index({
                                    query: {
                                        unit_id: filters.unit_id,
                                        month: filters.month,
                                        year: filters.year,
                                    },
                                }).url
                            }
                        >
                            Ubah di Pemakaian Pelumas
                        </a>
                    </Button>
                    <ExportActions {...exportProps} />
                </div>

                {blocks.length === 0 ? (
                    <section className="rounded-md border border-border bg-card">
                        <EmptyState
                            title="Belum ada mesin atau jenis pelumas"
                            description="Tambahkan mesin di Master Mesin dan jenis pelumas di Data Master Operasi."
                        />
                    </section>
                ) : (
                    <>
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <SummaryCard
                                label="Pelumas tambah"
                                value={format(grandOf(tambah))}
                                unit="Liter"
                                hint={period_label}
                            />
                            <SummaryCard
                                label="Pelumas ganti"
                                value={format(grandOf(ganti))}
                                unit="Liter"
                                hint={period_label}
                            />
                            <SummaryCard
                                label="Total pemakaian"
                                value={format(grandOf(tambah) + grandOf(ganti))}
                                unit="Liter"
                                hint="Tambah + ganti"
                            />
                        </div>

                        {compact ? (
                            <MobileDaySheet
                                days={days}
                                done={(day) => dayTotal(day) > 0}
                                sections={blocks.flatMap((block) =>
                                    block.groups.map((group) => ({
                                        key: `${block.id}_${group.merk}`,
                                        title: `${block.name} · ${group.merk}`,
                                        rows: group.machines.map((machine) => ({
                                            key: `${block.id}_${machine.id}`,
                                            label: machine.name,
                                            sub: [
                                                machine.type,
                                                machine.serial_number,
                                            ]
                                                .filter(Boolean)
                                                .join(' · '),
                                            value: (day: number) =>
                                                format(
                                                    cellValue(
                                                        block.id,
                                                        machine.id,
                                                        day,
                                                    ),
                                                ),
                                        })),
                                        total: (day: number) =>
                                            format(
                                                group.machines.reduce(
                                                    (sum, m) =>
                                                        sum +
                                                        cellValue(
                                                            block.id,
                                                            m.id,
                                                            day,
                                                        ),
                                                    0,
                                                ),
                                            ),
                                    })),
                                )}
                                monthSummary={
                                    <MobileMonthSummary
                                        rows={[
                                            ...(multiBlock
                                                ? blocks.map((block) => ({
                                                      key: block.id,
                                                      label: block.name,
                                                      value: `${format(blockTotal(block))} L`,
                                                  }))
                                                : blockMachines(blocks[0]).map(
                                                      (machine) => ({
                                                          key: machine.id,
                                                          label: machine.name,
                                                          value: format(
                                                              machineTotal(
                                                                  blocks[0].id,
                                                                  machine.id,
                                                              ),
                                                          ),
                                                      }),
                                                  )),
                                            {
                                                key: 'total',
                                                label: `Total pelumas ${jenis}`,
                                                value: `${format(grandOf(source))} L`,
                                                strong: true,
                                            },
                                        ]}
                                    />
                                }
                            />
                        ) : (
                            <section className="overflow-hidden rounded-md border border-border bg-card">
                                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border px-4 py-2 text-sm font-semibold">
                                    <span>
                                        PEMAKAIAN PELUMAS {jenis.toUpperCase()}{' '}
                                        (LTR)
                                    </span>
                                    <span className="text-xs font-normal text-muted-foreground">
                                        {multiBlock
                                            ? `${blocks.length} jenis pelumas · geser tabel ke kanan untuk melihat seluruh jenis pelumas`
                                            : blocks[0].name}
                                    </span>
                                </div>

                                {multiBlock && (
                                    <div className="flex flex-wrap items-center gap-1.5 border-b border-border bg-muted/30 px-4 py-2">
                                        <span className="mr-1 text-xs font-medium text-muted-foreground">
                                            Lompat ke:
                                        </span>
                                        {blocks.map((block) => {
                                            const total = blockTotal(block);
                                            return (
                                                <button
                                                    key={block.id}
                                                    type="button"
                                                    onClick={() =>
                                                        scrollToBlock(block.id)
                                                    }
                                                    className={cn(
                                                        'inline-flex items-center gap-1.5 rounded border px-2 py-1 text-xs transition-colors',
                                                        total > 0
                                                            ? 'border-primary/40 bg-primary/10 font-medium text-primary hover:bg-primary/15'
                                                            : 'border-border bg-background text-muted-foreground hover:text-foreground',
                                                    )}
                                                >
                                                    <span>{block.name}</span>
                                                    <span className="tabular-nums opacity-80">
                                                        {format(total)} L
                                                    </span>
                                                </button>
                                            );
                                        })}
                                    </div>
                                )}

                                <div className="overflow-x-auto">
                                    <table
                                        className="excel-sheet w-full border-collapse text-[13px]"
                                        data-keep-table
                                    >
                                        <thead className="text-[12px]">
                                            <tr className="bg-secondary">
                                                <th className="sticky left-0 z-20 w-24 border-r border-b border-border bg-secondary px-2 py-1.5 text-left font-semibold whitespace-nowrap">
                                                    JENIS PELUMAS
                                                </th>
                                                {blocks.map(
                                                    (block, blockIndex) => {
                                                        const bMachines =
                                                            blockMachines(
                                                                block,
                                                            );
                                                        return (
                                                            <th
                                                                key={block.id}
                                                                ref={(el) => {
                                                                    blockRefs.current[
                                                                        block.id
                                                                    ] = el;
                                                                }}
                                                                colSpan={
                                                                    bMachines.length +
                                                                    (multiBlock
                                                                        ? 1
                                                                        : 0)
                                                                }
                                                                className={cn(
                                                                    'lub-sep scroll-ml-24 px-2 py-1.5 text-center font-bold whitespace-nowrap',
                                                                    blockIndex %
                                                                        2 ===
                                                                        0
                                                                        ? 'bg-sky-100 text-slate-900 dark:bg-sky-950 dark:text-sky-100'
                                                                        : 'bg-emerald-100 text-slate-900 dark:bg-emerald-950 dark:text-emerald-100',
                                                                )}
                                                            >
                                                                {block.name.toUpperCase()}{' '}
                                                                <span className="font-normal opacity-75">
                                                                    (
                                                                    {block.unit_label.toUpperCase()}
                                                                    )
                                                                </span>
                                                            </th>
                                                        );
                                                    },
                                                )}
                                                <th
                                                    rowSpan={5}
                                                    className="lub-sep min-w-24 bg-secondary px-2 py-1.5 font-semibold"
                                                >
                                                    TOTAL
                                                </th>
                                            </tr>
                                            <tr className="bg-secondary">
                                                <th className="sticky left-0 z-20 w-24 border-r border-b border-border bg-secondary px-2 py-1.5 text-left font-semibold">
                                                    MERK
                                                </th>
                                                {blocks.map((block) => (
                                                    <Fragment key={block.id}>
                                                        {block.groups.map(
                                                            (
                                                                group,
                                                                groupIdx,
                                                            ) => (
                                                                <th
                                                                    key={`${block.id}_${group.merk}`}
                                                                    colSpan={
                                                                        group
                                                                            .machines
                                                                            .length
                                                                    }
                                                                    className={cn(
                                                                        'px-2 py-1.5 font-semibold whitespace-nowrap',
                                                                        groupIdx ===
                                                                            0 &&
                                                                            'lub-sep',
                                                                    )}
                                                                >
                                                                    {group.merk}
                                                                </th>
                                                            ),
                                                        )}
                                                        {multiBlock && (
                                                            <th
                                                                rowSpan={4}
                                                                className="min-w-22 bg-secondary px-2 py-1.5 font-semibold whitespace-nowrap"
                                                            >
                                                                SUBTOTAL
                                                            </th>
                                                        )}
                                                    </Fragment>
                                                ))}
                                            </tr>
                                            {(
                                                [
                                                    [
                                                        'TYPE',
                                                        (m: Machine) =>
                                                            m.type ?? '-',
                                                    ],
                                                    [
                                                        'NO. SERI',
                                                        (m: Machine) =>
                                                            m.serial_number ??
                                                            '-',
                                                    ],
                                                    [
                                                        'UNIT',
                                                        (m: Machine) => m.name,
                                                    ],
                                                ] as const
                                            ).map(([label, text]) => (
                                                <tr
                                                    key={label}
                                                    className={
                                                        label === 'UNIT'
                                                            ? 'text-foreground'
                                                            : 'text-muted-foreground'
                                                    }
                                                >
                                                    <th className="sticky left-0 z-20 border-r border-b border-border bg-card px-2 py-1 text-left font-semibold">
                                                        {label}
                                                    </th>
                                                    {blocks.map((block) =>
                                                        blockMachines(
                                                            block,
                                                        ).map(
                                                            (
                                                                machine,
                                                                machineIdx,
                                                            ) => (
                                                                <th
                                                                    key={`${block.id}_${machine.id}`}
                                                                    className={cn(
                                                                        'min-w-24 px-2 py-1 font-normal whitespace-nowrap',
                                                                        machineIdx ===
                                                                            0 &&
                                                                            'lub-sep',
                                                                    )}
                                                                >
                                                                    {text(
                                                                        machine,
                                                                    )}
                                                                </th>
                                                            ),
                                                        ),
                                                    )}
                                                </tr>
                                            ))}
                                        </thead>
                                        <tbody>
                                            {days.map((day) => {
                                                const rowSum = dayTotal(day);
                                                return (
                                                    <tr
                                                        key={day}
                                                        className="hover:bg-muted/30"
                                                    >
                                                        <td className="sticky left-0 z-10 border-r border-b border-border bg-card px-2 text-center text-[12px] font-medium text-muted-foreground tabular-nums">
                                                            {day}
                                                        </td>
                                                        {blocks.map((block) => {
                                                            const bSum =
                                                                blockDayTotal(
                                                                    block,
                                                                    day,
                                                                );
                                                            return (
                                                                <Fragment
                                                                    key={
                                                                        block.id
                                                                    }
                                                                >
                                                                    {blockMachines(
                                                                        block,
                                                                    ).map(
                                                                        (
                                                                            machine,
                                                                            machineIdx,
                                                                        ) => {
                                                                            const val =
                                                                                cellValue(
                                                                                    block.id,
                                                                                    machine.id,
                                                                                    day,
                                                                                );
                                                                            return (
                                                                                <td
                                                                                    key={`${block.id}_${machine.id}`}
                                                                                    className={cn(
                                                                                        'px-2 py-1 text-right tabular-nums',
                                                                                        machineIdx ===
                                                                                            0 &&
                                                                                            'lub-sep',
                                                                                        val ===
                                                                                            0
                                                                                            ? 'text-muted-foreground/50'
                                                                                            : 'font-medium text-foreground',
                                                                                    )}
                                                                                >
                                                                                    {format(
                                                                                        val,
                                                                                    )}
                                                                                </td>
                                                                            );
                                                                        },
                                                                    )}
                                                                    {multiBlock && (
                                                                        <td
                                                                            className={cn(
                                                                                'bg-secondary/60 px-2 py-1 text-right font-medium tabular-nums',
                                                                                bSum ===
                                                                                    0 &&
                                                                                    'text-muted-foreground/50',
                                                                            )}
                                                                        >
                                                                            {format(
                                                                                bSum,
                                                                            )}
                                                                        </td>
                                                                    )}
                                                                </Fragment>
                                                            );
                                                        })}
                                                        <td
                                                            className={cn(
                                                                'lub-sep bg-secondary/80 px-2 py-1 text-right font-semibold tabular-nums',
                                                                rowSum === 0 &&
                                                                    'text-muted-foreground/60',
                                                            )}
                                                        >
                                                            {format(rowSum)}
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                            <tr className="bg-secondary font-semibold">
                                                <td className="sticky left-0 z-10 border-r border-border bg-secondary px-2 py-1.5 text-center text-[12px]">
                                                    JMH
                                                </td>
                                                {blocks.map((block) => (
                                                    <Fragment key={block.id}>
                                                        {blockMachines(
                                                            block,
                                                        ).map(
                                                            (
                                                                machine,
                                                                machineIdx,
                                                            ) => (
                                                                <td
                                                                    key={`${block.id}_${machine.id}`}
                                                                    className={cn(
                                                                        'px-2 py-1.5 text-right tabular-nums',
                                                                        machineIdx ===
                                                                            0 &&
                                                                            'lub-sep',
                                                                    )}
                                                                >
                                                                    {format(
                                                                        machineTotal(
                                                                            block.id,
                                                                            machine.id,
                                                                        ),
                                                                    )}
                                                                </td>
                                                            ),
                                                        )}
                                                        {multiBlock && (
                                                            <td className="bg-secondary px-2 py-1.5 text-right font-semibold text-primary tabular-nums">
                                                                {format(
                                                                    blockTotal(
                                                                        block,
                                                                    ),
                                                                )}
                                                            </td>
                                                        )}
                                                    </Fragment>
                                                ))}
                                                <td className="lub-sep px-2 py-1.5 text-right font-bold text-primary tabular-nums">
                                                    {format(grandOf(source))}
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </section>
                        )}
                    </>
                )}
            </div>
        </>
    );
}
