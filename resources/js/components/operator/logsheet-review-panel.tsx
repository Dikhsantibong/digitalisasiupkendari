import { CheckCircle2, Clock, PowerOff } from 'lucide-react';
import { useMemo, useState } from 'react';
import { MachineStatusBadge } from '@/components/operator/machine-status-bar';
import type { MachineDayStatus } from '@/components/operator/machine-status-bar';
import { cn } from '@/lib/utils';

type FilterKey = 'all' | 'ops' | 'stopped' | 'unpicked';

type Props = {
    machines: MachineDayStatus[];
    selectedEngineId: number | null;
    dateLabel: string;
    unitName: string;
    compact?: boolean;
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

function MachineCard({
    machine,
    selected,
    onSelect,
}: {
    machine: MachineDayStatus;
    selected: boolean;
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

    const cardTint =
        machine.code === 'OPS'
            ? 'border-emerald-500/35 bg-emerald-500/[0.03] hover:border-emerald-500/60'
            : machine.code
              ? 'border-amber-500/35 bg-amber-500/[0.03] hover:border-amber-500/60'
              : 'border-dashed border-border bg-muted/20 hover:border-primary/50';

    return (
        <button
            type="button"
            onClick={onSelect}
            aria-pressed={selected}
            className={cn(
                'group flex w-full flex-col justify-between gap-1.5 rounded-md border p-2.5 text-left transition-all',
                selected
                    ? 'border-primary bg-primary/5 ring-2 ring-primary/30'
                    : cn(cardTint, 'hover:bg-accent/40'),
            )}
        >
            <div className="flex items-start justify-between gap-2">
                <div className="min-w-0 flex-1">
                    <div className="truncate text-xs leading-tight font-semibold text-foreground">
                        {machine.name}
                    </div>
                    <div className="truncate text-[11px] leading-tight text-muted-foreground">
                        {machine.label ?? 'Belum ada status'}
                    </div>
                </div>
                {machine.code ? (
                    <MachineStatusBadge code={machine.code} />
                ) : (
                    <span className="inline-flex shrink-0 items-center rounded border border-border bg-muted px-1.5 py-px text-[10px] font-semibold text-muted-foreground">
                        Belum
                    </span>
                )}
            </div>

            {machine.note && (
                <div
                    title={machine.note}
                    className="truncate rounded bg-amber-500/10 px-1.5 py-0.5 text-[11px] text-amber-800 dark:text-amber-300"
                >
                    {machine.note}
                </div>
            )}

            <div className="flex items-center gap-2 text-[11px] tabular-nums">
                <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-muted">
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
                <span className="shrink-0 font-medium text-foreground">
                    {filled}/{totalSlots}j
                </span>
                {machine.peak_load != null && (
                    <span className="shrink-0 font-semibold text-emerald-700 dark:text-emerald-300">
                        · {machine.peak_load} kW
                    </span>
                )}
            </div>

            <div className="flex items-center justify-between gap-2 border-t border-border/50 pt-1 text-[10px] text-muted-foreground">
                <span className="flex min-w-0 items-center gap-1.5 truncate">
                    {machine.shift ? (
                        <span className="font-medium text-foreground">
                            Shift {machine.shift}
                        </span>
                    ) : (
                        <span>Shift -</span>
                    )}
                    {slotCounts.slice(0, 3).map(([code, count]) => (
                        <span
                            key={code}
                            className="rounded border border-border/70 bg-background/70 px-1 py-0 text-[9px] font-medium text-foreground"
                        >
                            {code}:{count}j
                        </span>
                    ))}
                </span>
                {machine.input_by_name ? (
                    <span className="shrink-0 truncate">
                        {machine.input_by_name}
                        {machine.updated_at ? ` · ${machine.updated_at}` : ''}
                    </span>
                ) : (
                    <span className="shrink-0 italic">Belum ada input</span>
                )}
            </div>
        </button>
    );
}

export function LogsheetReviewPanel({
    machines,
    selectedEngineId,
    dateLabel,
    unitName,
    compact = false,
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
            const rankDiff = statusSortRank(a.code) - statusSortRank(b.code);

            if (rankDiff !== 0) {
                return rankDiff;
            }

            return a.name.localeCompare(b.name, 'id');
        });
    }, [machines, filter]);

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
                <div
                    className={cn(
                        'grid gap-2',
                        compact
                            ? 'grid-cols-1'
                            : 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-4',
                    )}
                >
                    {visibleMachines.map((machine) => (
                        <MachineCard
                            key={machine.id}
                            machine={machine}
                            selected={machine.id === selectedEngineId}
                            onSelect={() => onSelectMachine(machine.id)}
                        />
                    ))}
                </div>
            )}
        </section>
    );
}
