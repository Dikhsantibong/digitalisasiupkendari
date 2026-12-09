import {
    AlertTriangle,
    CheckCircle2,
    Clock,
    Cpu,
    Gauge,
    Power,
    PowerOff,
    User,
} from 'lucide-react';
import { useState } from 'react';
import { MachineStatusBadge } from '@/components/operator/machine-status-bar';
import type { MachineDayStatus } from '@/components/operator/machine-status-bar';
import { cn } from '@/lib/utils';

type FilterTab = 'all' | 'ops' | 'stopped' | 'unpicked';

function MachineCard({
    machine,
    selected,
    onSelect,
}: {
    machine: MachineDayStatus;
    selected: boolean;
    onSelect: () => void;
}) {
    const filled = machine.filled_slots ?? 0;
    const total = machine.total_slots ?? 0;
    const pct = total > 0 ? Math.min(100, Math.round((filled / total) * 100)) : 0;
    const isOps = machine.code === 'OPS';
    const isStopped = machine.code !== null && machine.code !== 'OPS';
    const slotCounts = Object.entries(machine.slot_status_counts ?? {});

    return (
        <button
            type="button"
            onClick={onSelect}
            className={cn(
                'flex flex-col justify-between gap-2.5 rounded-lg border p-3 text-left transition hover:border-primary/50',
                selected
                    ? 'border-primary bg-primary/5 ring-1 ring-primary/30'
                    : isStopped
                      ? 'border-amber-500/35 bg-amber-500/[0.03] hover:bg-amber-500/[0.06]'
                      : isOps
                        ? 'border-border bg-card hover:bg-muted/30'
                        : 'border-dashed border-border bg-muted/20 hover:bg-muted/40',
            )}
        >
            <div className="flex items-start justify-between gap-2">
                <div className="min-w-0">
                    <div className="flex items-center gap-1.5">
                        <span className="truncate text-[13.5px] font-semibold text-foreground">
                            {machine.name}
                        </span>
                    </div>
                    <p className="mt-0.5 text-[11.5px] text-muted-foreground">
                        {machine.code === null
                            ? 'Belum ada status atau inputan'
                            : machine.label}
                    </p>
                </div>
                {machine.code ? (
                    <MachineStatusBadge
                        code={machine.code}
                        className="shrink-0"
                    />
                ) : (
                    <span className="inline-flex shrink-0 items-center rounded border border-border bg-muted px-1.5 py-px text-[10.5px] font-semibold text-muted-foreground">
                        Belum diisi
                    </span>
                )}
            </div>

            {machine.note && (
                <div className="rounded border border-amber-500/30 bg-amber-500/10 px-2 py-1 text-[11.5px] leading-snug text-amber-900 dark:text-amber-200">
                    {machine.note}
                </div>
            )}

            <div className="space-y-1.5">
                <div className="flex items-center justify-between text-[11px] tabular-nums">
                    <span className="flex items-center gap-1 text-muted-foreground">
                        <Clock className="size-3" />
                        Inputan jam
                    </span>
                    <span
                        className={cn(
                            'font-semibold',
                            filled > 0
                                ? 'text-emerald-700 dark:text-emerald-400'
                                : 'text-muted-foreground',
                        )}
                    >
                        {filled}/{total} jam
                    </span>
                </div>
                <div className="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                    <div
                        className={cn(
                            'h-full rounded-full transition-all',
                            filled > 0
                                ? isOps
                                    ? 'bg-emerald-500'
                                    : 'bg-amber-500'
                                : 'bg-transparent',
                        )}
                        style={{ width: `${pct}%` }}
                    />
                </div>
            </div>

            {slotCounts.length > 1 && (
                <div className="flex flex-wrap gap-1">
                    {slotCounts.map(([code, count]) => (
                        <span
                            key={code}
                            className="inline-flex items-center gap-1 rounded bg-muted/70 px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground"
                        >
                            {code}: {count}j
                        </span>
                    ))}
                </div>
            )}

            <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 border-t border-border/60 pt-2 text-[11px] text-muted-foreground">
                <div className="flex flex-wrap items-center gap-2">
                    {machine.shift && (
                        <span className="font-medium text-foreground">
                            Shift {machine.shift}
                        </span>
                    )}
                    {machine.peak_load && (
                        <span className="flex items-center gap-1 tabular-nums">
                            <Gauge className="size-3" />
                            {machine.peak_load} kW
                        </span>
                    )}
                </div>
                {machine.input_by_name ? (
                    <span className="flex min-w-0 items-center gap-1 truncate">
                        <User className="size-3 shrink-0" />
                        <span className="truncate">{machine.input_by_name}</span>
                        {machine.updated_at && `· ${machine.updated_at}`}
                    </span>
                ) : (
                    <span>Klik untuk detail</span>
                )}
            </div>
        </button>
    );
}

/**
 * Daily logsheet overview for reviewers (Super Admin, TL Operasi, Koordinator
 * Operasi, Manager): groups both operating (OPS) and non-operating / unpicked
 * machines so leaders can inspect status, notes and reading progress in one glance.
 */
export function LogsheetReviewPanel({
    machines,
    selectedEngineId,
    dateLabel,
    unitName,
    compact = false,
    onSelectMachine,
}: {
    machines: MachineDayStatus[];
    selectedEngineId: number | null;
    dateLabel: string;
    unitName: string;
    compact?: boolean;
    onSelectMachine: (engineId: number) => void;
}) {
    const [filter, setFilter] = useState<FilterTab>('all');

    const opsMachines = machines.filter((m) => m.code === 'OPS');
    const stoppedMachines = machines.filter(
        (m) => m.code !== null && m.code !== 'OPS',
    );
    const unpickedMachines = machines.filter((m) => m.code === null);
    const opsWithReadings = opsMachines.filter(
        (m) => (m.filled_slots ?? 0) > 0,
    ).length;

    const stoppedBreakdown = (() => {
        const counts = new Map<string, number>();

        for (const m of stoppedMachines) {
            if (m.code) {
                counts.set(m.code, (counts.get(m.code) ?? 0) + 1);
            }
        }

        if (counts.size === 0) {
            return 'Tidak ada';
        }

        return Array.from(counts.entries())
            .map(([code, count]) => `${count} ${code}`)
            .join(' · ');
    })();

    const tabs: { key: FilterTab; label: string; count: number }[] = [
        { key: 'all', label: 'Semua', count: machines.length },
        { key: 'ops', label: 'Beroperasi (OPS)', count: opsMachines.length },
        {
            key: 'stopped',
            label: 'Tidak Beroperasi',
            count: stoppedMachines.length,
        },
        {
            key: 'unpicked',
            label: 'Belum Diisi',
            count: unpickedMachines.length,
        },
    ];

    const filteredMachines =
        filter === 'ops'
            ? opsMachines
            : filter === 'stopped'
              ? stoppedMachines
              : filter === 'unpicked'
                ? unpickedMachines
                : machines;

    const renderGroup = (
        title: string,
        toneDot: string,
        list: MachineDayStatus[],
    ) => {
        if (list.length === 0) {
            return null;
        }

        return (
            <div className="flex flex-col gap-2">
                <div className="flex items-center gap-2 text-[12px] font-semibold text-foreground">
                    <span className={cn('size-2 rounded-full', toneDot)} />
                    <span>{title}</span>
                    <span className="rounded-full bg-muted px-1.5 py-px text-[11px] font-medium text-muted-foreground tabular-nums">
                        {list.length}
                    </span>
                </div>
                <div
                    className={cn(
                        'grid gap-2.5',
                        compact
                            ? 'grid-cols-1'
                            : 'sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4',
                    )}
                >
                    {list.map((m) => (
                        <MachineCard
                            key={m.id}
                            machine={m}
                            selected={m.id === selectedEngineId}
                            onSelect={() => onSelectMachine(m.id)}
                        />
                    ))}
                </div>
            </div>
        );
    };

    return (
        <div className="flex flex-col gap-3 rounded-lg border border-border bg-card p-3 md:p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 className="text-sm font-semibold text-foreground">
                        Ringkasan Kondisi &amp; Inputan Mesin — {unitName}
                    </h2>
                    <p className="text-[12px] text-muted-foreground">
                        {dateLabel} · Klik kartu mesin untuk meninjau rincian
                        logsheet maupun alasan tidak beroperasi.
                    </p>
                </div>
                <div className="flex flex-wrap gap-1.5">
                    {tabs.map((tab) => {
                        const active = filter === tab.key;

                        return (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => setFilter(tab.key)}
                                className={cn(
                                    'inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-[11.5px] font-medium transition',
                                    active
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-background text-muted-foreground hover:bg-muted hover:text-foreground',
                                )}
                            >
                                <span>{tab.label}</span>
                                <span
                                    className={cn(
                                        'rounded px-1 text-[10.5px] tabular-nums',
                                        active
                                            ? 'bg-primary-foreground/20 text-primary-foreground'
                                            : 'bg-muted text-foreground',
                                    )}
                                >
                                    {tab.count}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </div>

            <div
                className={cn(
                    'grid gap-2.5',
                    compact ? 'grid-cols-2' : 'grid-cols-2 lg:grid-cols-4',
                )}
            >
                <div className="rounded-md border border-border bg-background p-2.5">
                    <div className="flex items-center gap-1.5 text-[11.5px] text-muted-foreground">
                        <Cpu className="size-3.5" />
                        Total Mesin
                    </div>
                    <div className="mt-1 text-lg font-bold text-foreground tabular-nums">
                        {machines.length}
                    </div>
                    <div className="text-[11px] text-muted-foreground">
                        Unit aktif
                    </div>
                </div>
                <div className="rounded-md border border-emerald-500/30 bg-emerald-500/5 p-2.5">
                    <div className="flex items-center gap-1.5 text-[11.5px] text-emerald-700 dark:text-emerald-400">
                        <Power className="size-3.5" />
                        Beroperasi (OPS)
                    </div>
                    <div className="mt-1 text-lg font-bold text-emerald-700 tabular-nums dark:text-emerald-300">
                        {opsMachines.length}
                    </div>
                    <div className="text-[11px] text-muted-foreground">
                        {opsWithReadings} mesin ada inputan
                    </div>
                </div>
                <div className="rounded-md border border-amber-500/30 bg-amber-500/5 p-2.5">
                    <div className="flex items-center gap-1.5 text-[11.5px] text-amber-700 dark:text-amber-400">
                        <PowerOff className="size-3.5" />
                        Tidak Beroperasi
                    </div>
                    <div className="mt-1 text-lg font-bold text-amber-700 tabular-nums dark:text-amber-300">
                        {stoppedMachines.length}
                    </div>
                    <div className="text-[11px] text-muted-foreground">
                        {stoppedBreakdown}
                    </div>
                </div>
                <div className="rounded-md border border-border bg-muted/30 p-2.5">
                    <div className="flex items-center gap-1.5 text-[11.5px] text-muted-foreground">
                        {unpickedMachines.length > 0 ? (
                            <AlertTriangle className="size-3.5 text-amber-600" />
                        ) : (
                            <CheckCircle2 className="size-3.5 text-emerald-600" />
                        )}
                        Belum Diisi
                    </div>
                    <div className="mt-1 text-lg font-bold text-foreground tabular-nums">
                        {unpickedMachines.length}
                    </div>
                    <div className="text-[11px] text-muted-foreground">
                        {unpickedMachines.length > 0
                            ? 'Menunggu status operator'
                            : 'Semua mesin terlaporkan'}
                    </div>
                </div>
            </div>

            {filter === 'all' ? (
                <div className="flex flex-col gap-3">
                    {renderGroup(
                        'Mesin Beroperasi (OPS)',
                        'bg-emerald-500',
                        opsMachines,
                    )}
                    {renderGroup(
                        'Mesin Tidak Beroperasi (RSH / FO / MO / PO / MB)',
                        'bg-amber-500',
                        stoppedMachines,
                    )}
                    {renderGroup(
                        'Belum Ada Status / Inputan',
                        'bg-slate-400',
                        unpickedMachines,
                    )}
                </div>
            ) : filteredMachines.length > 0 ? (
                <div
                    className={cn(
                        'grid gap-2.5',
                        compact
                            ? 'grid-cols-1'
                            : 'sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4',
                    )}
                >
                    {filteredMachines.map((m) => (
                        <MachineCard
                            key={m.id}
                            machine={m}
                            selected={m.id === selectedEngineId}
                            onSelect={() => onSelectMachine(m.id)}
                        />
                    ))}
                </div>
            ) : (
                <div className="rounded-md border border-dashed border-border p-4 text-center text-[12.5px] text-muted-foreground">
                    Tidak ada mesin pada kategori ini untuk tanggal yang dipilih.
                </div>
            )}
        </div>
    );
}
