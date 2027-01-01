import { Eye } from 'lucide-react';
import { useMemo, useState } from 'react';
import { MachineStatusBadge } from '@/components/operator/machine-status-bar';
import type { MachineDayStatus } from '@/components/operator/machine-status-bar';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type FilterKey = 'all' | 'ops' | 'stopped' | 'unpicked';

type Props = {
    machines: MachineDayStatus[];
    selectedEngineId: number | null;
    dateLabel: string;
    unitName: string;
    compact?: boolean;
    ulMode?: boolean;
    onSelectMachine: (engineId: number) => void;
};

function MachineRow({
    machine,
    selected,
    onSelect,
}: {
    machine: MachineDayStatus;
    selected: boolean;
    onSelect: () => void;
}) {
    const totalSlots = machine.total_slots ?? 0;
    const filled = Math.max(machine.filled_slots ?? 0, 0);
    const pct =
        totalSlots > 0
            ? Math.min(100, Math.round((filled / totalSlots) * 100))
            : 0;
    const otherStatuses = Object.entries(
        machine.slot_status_counts ?? {},
    ).filter(([code, count]) => count > 0 && code !== machine.code);

    return (
        <tr
            onClick={onSelect}
            aria-selected={selected}
            className={cn(
                'cursor-pointer transition-colors',
                selected ? 'bg-primary/10' : 'hover:bg-muted/40',
            )}
        >
            <td
                className={cn(
                    'px-2.5 py-1.5 font-semibold whitespace-nowrap',
                    selected ? 'text-primary' : 'text-foreground',
                )}
            >
                {machine.name}
            </td>
            <td className="px-2.5 py-1.5 whitespace-nowrap">
                <span className="inline-flex items-center gap-1.5">
                    {machine.code ? (
                        <MachineStatusBadge code={machine.code} />
                    ) : null}
                    <span
                        className={
                            machine.code
                                ? 'text-foreground'
                                : 'text-muted-foreground'
                        }
                    >
                        {machine.label ?? 'Belum ada status'}
                    </span>
                    {otherStatuses.length > 0 && (
                        <span
                            title="Status lain yang tercatat pada hari ini"
                            className="text-xs text-muted-foreground"
                        >
                            (
                            {otherStatuses
                                .map(([code, count]) => `${code} ${count} jam`)
                                .join(', ')}
                            )
                        </span>
                    )}
                </span>
            </td>
            <td className="px-2.5 py-1.5 whitespace-nowrap">
                <span className="flex items-center gap-2 tabular-nums">
                    <span className="h-1.5 w-16 overflow-hidden rounded-full bg-muted">
                        <span
                            className={cn(
                                'block h-full rounded-full',
                                machine.code === 'OPS'
                                    ? 'bg-emerald-500'
                                    : 'bg-amber-500',
                            )}
                            style={{ width: `${pct}%` }}
                        />
                    </span>
                    <span
                        className={
                            filled > 0
                                ? 'font-medium text-foreground'
                                : 'text-muted-foreground'
                        }
                    >
                        {filled}/{totalSlots} jam
                    </span>
                </span>
            </td>
            <td className="px-2.5 py-1.5 text-right whitespace-nowrap tabular-nums">
                {machine.peak_load != null ? (
                    <b className="font-semibold text-foreground">
                        {machine.peak_load} kW
                    </b>
                ) : (
                    <span className="text-muted-foreground">—</span>
                )}
            </td>
            <td className="px-2.5 py-1.5 text-center whitespace-nowrap">
                {machine.shift ?? (
                    <span className="text-muted-foreground">—</span>
                )}
            </td>
            <td className="px-2.5 py-1.5 whitespace-nowrap">
                {machine.input_by_name ? (
                    <>
                        <span className="text-foreground">
                            {machine.input_by_name}
                        </span>
                        {machine.updated_at && (
                            <span className="text-muted-foreground tabular-nums">
                                {' '}
                                · {machine.updated_at}
                            </span>
                        )}
                    </>
                ) : (
                    <span className="text-muted-foreground">
                        Belum ada input
                    </span>
                )}
            </td>
            <td className="min-w-32 px-2.5 py-1.5">
                {machine.note ? (
                    <span className="text-foreground">{machine.note}</span>
                ) : (
                    <span className="text-muted-foreground">—</span>
                )}
            </td>
            <td
                className="px-2.5 py-1.5 text-right whitespace-nowrap"
                onClick={(e) => e.stopPropagation()}
            >
                {selected ? (
                    <span className="text-xs font-semibold text-primary">
                        Dibuka
                    </span>
                ) : (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={onSelect}
                        className="h-7 gap-1 px-2 text-xs"
                    >
                        <Eye className="size-3.5" />
                        Lihat
                    </Button>
                )}
            </td>
        </tr>
    );
}

type MachineGroup = { title: string; machines: MachineDayStatus[] };

/** "4 RSH, 1 FO" — which statuses the stopped machines have. */
const statusBreakdown = (machines: MachineDayStatus[]): string => {
    const counts = new Map<string, number>();

    for (const { code } of machines) {
        if (code) {
            counts.set(code, (counts.get(code) ?? 0) + 1);
        }
    }

    return [...counts].map(([code, count]) => `${count} ${code}`).join(', ');
};

const FILTERS: {
    key: FilterKey;
    label: string;
    matches: (machine: MachineDayStatus) => boolean;
}[] = [
    { key: 'all', label: 'Semua', matches: () => true },
    { key: 'ops', label: 'Beroperasi', matches: (m) => m.code === 'OPS' },
    {
        key: 'stopped',
        label: 'Tidak beroperasi',
        matches: (m) => m.code !== null && m.code !== 'OPS',
    },
    {
        key: 'unpicked',
        label: 'Belum ada status',
        matches: (m) => m.code === null,
    },
];

const COLUMNS: { label: string; className?: string }[] = [
    { label: 'Mesin' },
    { label: 'Status' },
    { label: 'Jam terisi' },
    { label: 'Beban puncak', className: 'text-right' },
    { label: 'Shift', className: 'text-center' },
    { label: 'Diisi oleh · jam' },
    { label: 'Keterangan' },
    { label: 'Logsheet', className: 'text-right' },
];

/**
 * Every machine of the day for the reviewer: running ones first, then the
 * stopped ones and those without a status (per unit for a TL of a whole UL).
 * A row opens the machine's logsheet under the table.
 */
export function LogsheetReviewPanel({
    machines,
    selectedEngineId,
    dateLabel,
    unitName,
    ulMode = false,
    onSelectMachine,
}: Props) {
    const [filter, setFilter] = useState<FilterKey>('all');

    const groups = useMemo<MachineGroup[]>(() => {
        const visible = machines
            .filter(FILTERS.find((f) => f.key === filter)!.matches)
            .sort((a, b) => a.name.localeCompare(b.name, 'id'));

        if (ulMode) {
            return [...new Set(visible.map((m) => m.unit_name ?? ''))]
                .sort((a, b) => a.localeCompare(b, 'id'))
                .map((title) => ({
                    title,
                    machines: visible.filter(
                        (m) => (m.unit_name ?? '') === title,
                    ),
                }));
        }

        return FILTERS.filter((f) => f.key !== 'all')
            .map((f) => ({
                title: f.label,
                machines: visible.filter(f.matches),
            }))
            .filter((group) => group.machines.length > 0);
    }, [machines, filter, ulMode]);

    return (
        <section className="flex flex-col gap-2 rounded-md border border-border bg-card p-3">
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <div>
                    <h2 className="text-sm font-semibold text-foreground">
                        Kondisi Mesin · {unitName}
                    </h2>
                    <p className="text-xs text-muted-foreground">
                        {dateLabel}. Klik mesin untuk membuka logsheetnya di
                        bawah tabel ini.
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-1">
                    {FILTERS.map(({ key, label, matches }) => {
                        const active = filter === key;

                        return (
                            <button
                                key={key}
                                type="button"
                                aria-pressed={active}
                                onClick={() => setFilter(key)}
                                className={cn(
                                    'inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-medium transition',
                                    active
                                        ? 'border-primary bg-primary/10 text-primary'
                                        : 'border-border bg-card text-foreground hover:bg-muted',
                                )}
                            >
                                {label}
                                <span className="tabular-nums">
                                    {machines.filter(matches).length}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </div>

            {groups.length === 0 ? (
                <div className="rounded-md border border-dashed border-border py-4 text-center text-xs text-muted-foreground">
                    Tidak ada mesin pada kategori ini.
                </div>
            ) : (
                <div className="overflow-x-auto rounded-md border border-border">
                    <table className="w-full border-collapse text-left text-[13px]">
                        <thead className="border-b border-border text-xs font-semibold text-muted-foreground">
                            <tr>
                                {COLUMNS.map((column) => (
                                    <th
                                        key={column.label}
                                        className={cn(
                                            'px-2.5 py-2 whitespace-nowrap',
                                            column.className,
                                        )}
                                    >
                                        {column.label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        {groups.map((group) => {
                            const breakdown = statusBreakdown(
                                group.machines.filter((m) => m.code !== 'OPS'),
                            );

                            return (
                                <tbody
                                    key={group.title}
                                    className="divide-y divide-border/70 border-b border-border last:border-b-0"
                                >
                                    <tr className="bg-muted/60">
                                        <th
                                            colSpan={COLUMNS.length}
                                            scope="colgroup"
                                            className="px-2.5 py-1 text-xs font-semibold text-foreground"
                                        >
                                            {group.title}{' '}
                                            <span className="font-normal text-muted-foreground">
                                                · {group.machines.length} mesin
                                                {breakdown && ` (${breakdown})`}
                                            </span>
                                        </th>
                                    </tr>
                                    {group.machines.map((machine) => (
                                        <MachineRow
                                            key={machine.id}
                                            machine={machine}
                                            selected={
                                                machine.id === selectedEngineId
                                            }
                                            onSelect={() =>
                                                onSelectMachine(machine.id)
                                            }
                                        />
                                    ))}
                                </tbody>
                            );
                        })}
                    </table>
                </div>
            )}
        </section>
    );
}
