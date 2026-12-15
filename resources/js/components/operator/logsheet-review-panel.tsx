import { CheckCircle2, Clock, Eye, PowerOff } from 'lucide-react';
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

const FILTER_LABELS: { key: FilterKey; label: string }[] = [
    { key: 'all', label: 'Semua' },
    { key: 'ops', label: 'OPS' },
    { key: 'stopped', label: 'Tidak Operasi' },
    { key: 'unpicked', label: 'Belum Diisi' },
];

function statusSortRank(code: string | null): number {
    if (code === 'OPS') {
        return 0;
    }

    if (code !== null) {
        return 1;
    }

    return 2;
}

function MachineRow({
    machine,
    selected,
    ulMode = false,
    onSelect,
}: {
    machine: MachineDayStatus;
    selected: boolean;
    ulMode?: boolean;
    onSelect: () => void;
}) {
    const totalSlots = machine.total_slots ?? 0;
    const total = Math.max(totalSlots, 1);
    const filled = Math.max(machine.filled_slots ?? 0, 0);
    const pct =
        totalSlots > 0 ? Math.min(100, Math.round((filled / total) * 100)) : 0;
    const slotCounts = Object.entries(machine.slot_status_counts ?? {}).filter(
        ([code, count]) => count > 0 && code !== machine.code,
    );

    return (
        <tr
            onClick={onSelect}
            aria-selected={selected}
            className={cn(
                'cursor-pointer transition-colors',
                selected ? 'bg-primary/5' : 'hover:bg-muted/40',
            )}
        >
            <td className="px-3 py-2 whitespace-nowrap">
                <div
                    className={cn(
                        'font-semibold text-foreground',
                        selected && 'text-primary',
                    )}
                >
                    {machine.name}
                </div>
                <div className="text-[11px] text-muted-foreground">
                    {ulMode && machine.unit_name ? (
                        <>
                            <span className="font-medium text-foreground/80">
                                {machine.unit_name}
                            </span>
                            {' · '}
                        </>
                    ) : null}
                    {machine.label ?? 'Belum ada status'}
                </div>
            </td>
            <td className="px-3 py-2 whitespace-nowrap">
                <div className="flex flex-wrap items-center gap-1">
                    {machine.code ? (
                        <MachineStatusBadge code={machine.code} />
                    ) : (
                        <span className="inline-flex shrink-0 items-center rounded border border-border bg-muted px-1.5 py-px text-[10px] font-semibold text-muted-foreground">
                            Belum
                        </span>
                    )}
                    {slotCounts.slice(0, 3).map(([code, count]) => (
                        <span
                            key={code}
                            className="rounded border border-border/70 bg-background px-1 py-0 text-[10px] font-medium text-foreground"
                        >
                            {code}:{count}j
                        </span>
                    ))}
                </div>
            </td>
            <td className="max-w-60 px-3 py-2">
                {machine.note ? (
                    <span
                        title={machine.note}
                        className="line-clamp-2 rounded bg-amber-500/10 px-1.5 py-0.5 text-[11px] text-amber-800 dark:text-amber-300"
                    >
                        {machine.note}
                    </span>
                ) : (
                    <span className="text-muted-foreground">—</span>
                )}
            </td>
            <td className="px-3 py-2 whitespace-nowrap">
                <div className="flex items-center gap-2 tabular-nums">
                    <div className="h-1.5 w-20 overflow-hidden rounded-full bg-muted">
                        <div
                            className={cn(
                                'h-full rounded-full transition-all',
                                machine.code === 'OPS'
                                    ? 'bg-emerald-500'
                                    : machine.code
                                      ? 'bg-amber-500'
                                      : 'bg-slate-400',
                            )}
                            style={{ width: `${pct}%` }}
                        />
                    </div>
                    <span className="font-medium text-foreground">
                        {filled}/{totalSlots} jam
                    </span>
                </div>
            </td>
            <td className="px-3 py-2 text-right font-semibold whitespace-nowrap tabular-nums">
                {machine.peak_load != null ? (
                    <span className="text-emerald-700 dark:text-emerald-300">
                        {machine.peak_load} kW
                    </span>
                ) : (
                    <span className="font-normal text-muted-foreground">—</span>
                )}
            </td>
            <td className="px-3 py-2 whitespace-nowrap">
                {machine.shift ? (
                    <span className="font-medium text-foreground">
                        Shift {machine.shift}
                    </span>
                ) : (
                    <span className="text-muted-foreground">—</span>
                )}
            </td>
            <td className="px-3 py-2 whitespace-nowrap">
                {machine.input_by_name ? (
                    <div>
                        <div className="font-medium text-foreground">
                            {machine.input_by_name}
                        </div>
                        {machine.updated_at && (
                            <div className="text-[10.5px] text-muted-foreground">
                                {machine.updated_at}
                            </div>
                        )}
                    </div>
                ) : (
                    <span className="text-muted-foreground italic">
                        Belum ada input
                    </span>
                )}
            </td>
            <td
                className="px-3 py-2 text-right whitespace-nowrap"
                onClick={(e) => e.stopPropagation()}
            >
                {selected ? (
                    <span className="inline-flex items-center rounded border border-primary/30 bg-primary/10 px-2 py-0.5 text-[11px] font-semibold text-primary">
                        Ditinjau
                    </span>
                ) : (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={onSelect}
                        className="h-7 gap-1 px-2 text-[11px]"
                    >
                        <Eye className="size-3" />
                        Lihat
                    </Button>
                )}
            </td>
        </tr>
    );
}

export function LogsheetReviewPanel({
    machines,
    selectedEngineId,
    dateLabel,
    unitName,
    ulMode = false,
    onSelectMachine,
}: Props) {
    const [filter, setFilter] = useState<FilterKey>('all');

    const opsCount = useMemo(
        () => machines.filter((m) => m.code === 'OPS').length,
        [machines],
    );
    const stoppedMachines = useMemo(
        () => machines.filter((m) => m.code !== null && m.code !== 'OPS'),
        [machines],
    );
    const unpickedCount = useMemo(
        () => machines.filter((m) => m.code === null).length,
        [machines],
    );

    const stoppedBreakdown = useMemo(() => {
        const counts = new Map<string, number>();

        for (const m of stoppedMachines) {
            if (m.code) {
                counts.set(m.code, (counts.get(m.code) ?? 0) + 1);
            }
        }

        return Array.from(counts.entries()).map(([code, count]) => ({
            code,
            count,
        }));
    }, [stoppedMachines]);

    const visibleMachines = useMemo(() => {
        const filtered = machines.filter((m) => {
            if (filter === 'ops') {
                return m.code === 'OPS';
            }

            if (filter === 'stopped') {
                return m.code !== null && m.code !== 'OPS';
            }

            if (filter === 'unpicked') {
                return m.code === null;
            }

            return true;
        });

        return [...filtered].sort((a, b) => {
            if (ulMode) {
                const unitDiff = (a.unit_name ?? '').localeCompare(
                    b.unit_name ?? '',
                    'id',
                );

                if (unitDiff !== 0) {
                    return unitDiff;
                }

                return a.name.localeCompare(b.name, 'id');
            }

            const rankDiff = statusSortRank(a.code) - statusSortRank(b.code);

            if (rankDiff !== 0) {
                return rankDiff;
            }

            return a.name.localeCompare(b.name, 'id');
        });
    }, [machines, filter, ulMode]);

    const filterCounts: Record<FilterKey, number> = {
        all: machines.length,
        ops: opsCount,
        stopped: stoppedMachines.length,
        unpicked: unpickedCount,
    };

    return (
        <section className="flex flex-col gap-2 rounded-lg border border-border bg-card p-2.5 md:p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-xs">
                    <span className="font-semibold text-foreground">
                        Kondisi Mesin · {unitName}
                    </span>
                    <span className="text-muted-foreground">{dateLabel}</span>
                    <span className="hidden text-muted-foreground sm:inline">
                        ·
                    </span>
                    <div className="flex flex-wrap items-center gap-1.5 text-[11px] font-medium">
                        <span className="inline-flex items-center gap-1 rounded bg-emerald-500/10 px-1.5 py-0.5 text-emerald-700 dark:text-emerald-300">
                            <CheckCircle2 className="size-3" />
                            {opsCount} OPS
                        </span>
                        {stoppedBreakdown.map(({ code, count }) => (
                            <span
                                key={code}
                                className="inline-flex items-center gap-1 rounded bg-amber-500/10 px-1.5 py-0.5 text-amber-700 dark:text-amber-300"
                            >
                                <PowerOff className="size-3" />
                                {count} {code}
                            </span>
                        ))}
                        {unpickedCount > 0 && (
                            <span className="inline-flex items-center gap-1 rounded bg-muted px-1.5 py-0.5 text-muted-foreground">
                                <Clock className="size-3" />
                                {unpickedCount} Belum
                            </span>
                        )}
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-1">
                    {FILTER_LABELS.map(({ key, label }) => {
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
                </div>
            </div>

            {visibleMachines.length === 0 ? (
                <div className="rounded-md border border-dashed border-border py-4 text-center text-xs text-muted-foreground">
                    Tidak ada mesin pada kategori ini.
                </div>
            ) : (
                <div className="overflow-x-auto rounded-md border border-border">
                    <table className="w-full border-collapse text-left text-xs">
                        <thead className="border-b border-border bg-muted/60 text-[11px] font-semibold text-muted-foreground">
                            <tr>
                                <th className="px-3 py-2 whitespace-nowrap">
                                    Mesin
                                </th>
                                <th className="px-3 py-2 whitespace-nowrap">
                                    Status
                                </th>
                                <th className="px-3 py-2 whitespace-nowrap">
                                    Keterangan
                                </th>
                                <th className="px-3 py-2 whitespace-nowrap">
                                    Progres Input
                                </th>
                                <th className="px-3 py-2 text-right whitespace-nowrap">
                                    Beban Puncak
                                </th>
                                <th className="px-3 py-2 whitespace-nowrap">
                                    Shift
                                </th>
                                <th className="px-3 py-2 whitespace-nowrap">
                                    Penginput &amp; Update
                                </th>
                                <th className="px-3 py-2 text-right whitespace-nowrap">
                                    Aksi
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border/70">
                            {visibleMachines.map((machine) => (
                                <MachineRow
                                    key={machine.id}
                                    machine={machine}
                                    selected={machine.id === selectedEngineId}
                                    ulMode={ulMode}
                                    onSelect={() => onSelectMachine(machine.id)}
                                />
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}
