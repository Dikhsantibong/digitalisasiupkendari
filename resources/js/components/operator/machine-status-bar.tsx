import { router } from '@inertiajs/react';
import { Power, PowerOff } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import logsheet from '@/routes/operator/logsheet';

export type MachineStatusOption = {
    code: string;
    label: string;
    description: string;
};

export type MachineStatusInfo = {
    code: string;
    label: string;
    note: string | null;
    options: MachineStatusOption[];
};

/** Colour of each status code (OPS green, outages amber / red, RSH & MB grey-blue). */
export const MACHINE_STATUS_TONE: Record<string, string> = {
    OPS: 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    RSH: 'border-sky-500/40 bg-sky-500/10 text-sky-700 dark:text-sky-300',
    FO: 'border-rose-500/40 bg-rose-500/10 text-rose-700 dark:text-rose-300',
    MO: 'border-amber-500/40 bg-amber-500/10 text-amber-700 dark:text-amber-300',
    PO: 'border-orange-500/40 bg-orange-500/10 text-orange-700 dark:text-orange-300',
    MB: 'border-slate-500/40 bg-slate-500/10 text-slate-700 dark:text-slate-300',
};

/** Small status label, e.g. on a lembar tab. */
export function MachineStatusBadge({
    code,
    className,
}: {
    code: string;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded border px-1.5 py-px text-[10.5px] font-bold tracking-wide',
                MACHINE_STATUS_TONE[code] ?? MACHINE_STATUS_TONE.OPS,
                className,
            )}
        >
            {code}
        </span>
    );
}

/**
 * Status mesin of the day's logsheet (user, 2026-12-02): OPS / RSH / FO / MO /
 * PO / MB, one status for every lembar of the machine on that date. The
 * logsheet is only filled while OPS; another status locks it (typed readings
 * stay). Operators & correctors switch it; viewers only see the label.
 */
export function MachineStatusBar({
    status,
    canChange,
    target,
    multiSheet,
    compact = false,
    fillableSheetNames = [],
    activeSheetFillable = false,
}: {
    status: MachineStatusInfo;
    canChange: boolean;
    target: { unit_id: number; engine_id: number | null; log_date: string };
    multiSheet: boolean;
    compact?: boolean;
    fillableSheetNames?: string[];
    activeSheetFillable?: boolean;
}) {
    const [pending, setPending] = useState<MachineStatusOption | null>(null);
    const [note, setNote] = useState('');
    const [saving, setSaving] = useState(false);
    const operating = status.code === 'OPS';
    const hasFillableSheets = !operating && fillableSheetNames.length > 0;

    const submit = (code: string, reason: string | null) => {
        setSaving(true);
        router.post(
            logsheet.status().url,
            {
                ...target,
                machine_status: code,
                machine_status_note: reason,
            },
            {
                preserveScroll: true,
                onSuccess: () => setPending(null),
                onFinish: () => setSaving(false),
            },
        );
    };

    const choose = (option: MachineStatusOption) => {
        if (option.code === status.code) {
            return;
        }

        if (option.code === 'OPS') {
            submit('OPS', null);

            return;
        }

        setNote('');
        setPending(option);
    };

    return (
        <div
            className={cn(
                'flex flex-col gap-2 rounded-md border p-3',
                operating
                    ? 'border-border bg-card'
                    : hasFillableSheets && activeSheetFillable
                      ? 'border-sky-500/40 bg-sky-500/10'
                      : 'border-amber-500/40 bg-amber-500/10',
            )}
        >
            <div className="flex flex-wrap items-center gap-2">
                <span className="flex items-center gap-1.5 text-[13px] font-semibold text-foreground">
                    {operating ? (
                        <Power className="size-4 text-emerald-600" />
                    ) : (
                        <PowerOff className="size-4 text-amber-600" />
                    )}
                    Status Mesin
                </span>
                <MachineStatusBadge code={status.code} />
                <span className="text-[12.5px] text-muted-foreground">
                    {status.label}
                    {status.note ? ` — ${status.note}` : ''}
                </span>
            </div>

            {canChange && (
                <div
                    className={cn(
                        'gap-1.5',
                        compact ? 'grid grid-cols-3' : 'flex flex-wrap',
                    )}
                    role="radiogroup"
                    aria-label="Status mesin"
                >
                    {status.options.map((option) => {
                        const active = option.code === status.code;

                        return (
                            <button
                                key={option.code}
                                type="button"
                                role="radio"
                                aria-checked={active}
                                disabled={saving}
                                title={`${option.label} — ${option.description}`}
                                onClick={() => choose(option)}
                                className={cn(
                                    'flex flex-col items-center rounded-md border px-2.5 py-1.5 text-center transition disabled:opacity-60',
                                    compact ? 'min-h-11' : 'min-w-20',
                                    active
                                        ? cn(
                                              MACHINE_STATUS_TONE[option.code],
                                              'ring-1 ring-current',
                                          )
                                        : 'border-border bg-background text-foreground hover:bg-muted',
                                )}
                            >
                                <span className="text-[13px] leading-tight font-bold">
                                    {option.code}
                                </span>
                                <span className="text-[10.5px] leading-tight text-muted-foreground">
                                    {option.label}
                                </span>
                            </button>
                        );
                    })}
                </div>
            )}

            {!operating && (
                <p
                    className={cn(
                        'text-[12.5px]',
                        hasFillableSheets && activeSheetFillable
                            ? 'text-sky-800 dark:text-sky-300'
                            : 'text-amber-800 dark:text-amber-300',
                    )}
                >
                    {hasFillableSheets ? (
                        <>
                            Status <b>{status.code}</b>: hanya{' '}
                            <b>{fillableSheetNames.join(', ')}</b> yang tetap
                            dapat diisi; lembar lain terkunci. Data yang sudah
                            terisi tetap tersimpan.
                        </>
                    ) : (
                        <>
                            Logsheet hanya dapat diisi saat status <b>OPS</b>
                            {multiSheet
                                ? '; status ini berlaku untuk semua lembar mesin pada tanggal ini'
                                : ''}
                            . Data yang sudah terisi tetap tersimpan.
                        </>
                    )}
                    {canChange
                        ? ' Pilih OPS bila mesin beroperasi kembali.'
                        : ''}
                </p>
            )}

            <Dialog
                open={pending !== null}
                onOpenChange={(open) => !open && setPending(null)}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            Tandai {pending?.code} — {pending?.label}?
                        </DialogTitle>
                        <DialogDescription>
                            {pending?.description} Logsheet mesin ini pada
                            tanggal tersebut dikunci
                            {multiSheet ? ' untuk semua lembar' : ''} sampai
                            status kembali OPS. Data yang sudah terisi tetap
                            tersimpan.
                        </DialogDescription>
                    </DialogHeader>
                    <label className="flex flex-col gap-1 text-[13px]">
                        <span className="text-muted-foreground">
                            Keterangan (opsional)
                        </span>
                        <Input
                            value={note}
                            maxLength={255}
                            onChange={(e) => setNote(e.target.value)}
                            placeholder="mis. Trip jam 14:00, menunggu perbaikan"
                        />
                    </label>
                    <DialogFooter className="gap-2">
                        <Button
                            variant="outline"
                            onClick={() => setPending(null)}
                            disabled={saving}
                        >
                            Batal
                        </Button>
                        <Button
                            onClick={() =>
                                pending &&
                                submit(pending.code, note.trim() || null)
                            }
                            disabled={saving}
                        >
                            {saving ? 'Menyimpan…' : `Tandai ${pending?.code}`}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}

/** One machine on the Status Mesin list; `code` is null while not picked that day. */
export type MachineDayStatus = {
    id: number;
    unit_id?: number;
    unit_name?: string | null;
    name: string;
    code: string | null;
    label: string | null;
    note: string | null;
    /** The status saved before this visit — shown as a hint only, never pre-picked. */
    last?: string | null;
    shift?: string | null;
    input_by_name?: string | null;
    updated_at?: string | null;
    filled_slots?: number;
    total_slots?: number;
    /** Lembar still filled in this non-OPS status (e.g. CCR 2 while RSH — user, 2026-12-11). */
    fill_sheets?: string[];
    peak_load?: string | null;
    slot_status_counts?: Record<string, number>;
};

/**
 * Langkah 1 of the logsheet (user, 2026-12-09): every machine of the unit on
 * the date, each starting "Belum diisi"; one tap saves its status. When all
 * are filled the page opens the readings of the OPS machines (Langkah 2).
 */
export function MachineStatusStep({
    machines,
    options,
    unitId,
    logDate,
    dateLabel,
    compact = false,
    onPicked,
    onClose,
}: {
    machines: MachineDayStatus[];
    options: MachineStatusOption[];
    unitId: number;
    logDate: string;
    dateLabel: string;
    compact?: boolean;
    /** Called after each saved tap with the machine and the fresh list of the server. */
    onPicked: (machineId: number, fresh: MachineDayStatus[]) => void;
    /** Present when the list was reopened from the logsheet (all filled already). */
    onClose?: () => void;
}) {
    const [savingId, setSavingId] = useState<number | null>(null);
    const filled = machines.filter((m) => m.code !== null).length;
    const running = machines.filter((m) => m.code === 'OPS').length;
    const fillable = machines.filter(
        (m) => m.code === 'OPS' || (m.fill_sheets?.length ?? 0) > 0,
    ).length;
    const done = filled === machines.length;

    const choose = (machine: MachineDayStatus, code: string) => {
        if (machine.code === code) {
            return;
        }

        setSavingId(machine.id);
        router.post(
            logsheet.status().url,
            {
                unit_id: unitId,
                engine_id: machine.id,
                log_date: logDate,
                machine_status: code,
                silent: true,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) =>
                    onPicked(
                        machine.id,
                        (
                            page.props as {
                                machine_statuses?: MachineDayStatus[];
                            }
                        ).machine_statuses ?? [],
                    ),
                onFinish: () => setSavingId(null),
            },
        );
    };

    return (
        <div className="flex flex-col gap-3">
            <div className="rounded-xl border border-border bg-card p-4">
                <div className="flex items-start justify-between gap-3">
                    <div>
                        <p className="text-[11px] font-semibold tracking-wide text-primary uppercase">
                            Langkah 1 dari 2
                        </p>
                        <p className="text-[16px] font-semibold text-foreground">
                            Status Mesin Hari Ini
                        </p>
                        <p className="text-[12.5px] text-muted-foreground">
                            {dateLabel}. Pilih status setiap mesin — setelah
                            semua terisi, logsheet mesin yang{' '}
                            <b className="text-emerald-700 dark:text-emerald-400">
                                OPS
                            </b>{' '}
                            langsung dibuka.
                        </p>
                    </div>
                    <span
                        className={cn(
                            'shrink-0 rounded-full px-2.5 py-1 text-[12px] font-semibold tabular-nums',
                            done
                                ? 'bg-emerald-600/10 text-emerald-700 dark:text-emerald-400'
                                : 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
                        )}
                    >
                        {filled}/{machines.length} terisi
                    </span>
                </div>
                <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-muted">
                    <div
                        className="h-full rounded-full bg-emerald-500 transition-all"
                        style={{
                            width: `${machines.length > 0 ? (filled / machines.length) * 100 : 0}%`,
                        }}
                    />
                </div>
            </div>

            <div
                className={cn(
                    'grid gap-3',
                    !compact && machines.length > 1 && 'lg:grid-cols-2',
                )}
            >
                {machines.map((machine) => {
                    const saving = savingId === machine.id;

                    return (
                        <div
                            key={machine.id}
                            className={cn(
                                'flex flex-col gap-2.5 rounded-xl border bg-card p-3',
                                machine.code === null
                                    ? 'border-amber-500/50'
                                    : 'border-border',
                            )}
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="font-semibold text-foreground">
                                    {machine.name}
                                </span>
                                {machine.code === null ? (
                                    <span className="flex items-center gap-1.5">
                                        {saving ? (
                                            <span className="text-[11.5px] text-muted-foreground">
                                                Menyimpan…
                                            </span>
                                        ) : (
                                            machine.last && (
                                                <span className="text-[11px] text-muted-foreground">
                                                    terakhir {machine.last}
                                                </span>
                                            )
                                        )}
                                        <span className="rounded-full bg-amber-500/15 px-2 py-0.5 text-[11px] font-semibold text-amber-800 dark:text-amber-300">
                                            Belum diisi
                                        </span>
                                    </span>
                                ) : (
                                    <span className="flex items-center gap-1.5 text-[11.5px] text-muted-foreground">
                                        {saving ? 'Menyimpan…' : machine.label}
                                        <MachineStatusBadge
                                            code={machine.code}
                                        />
                                    </span>
                                )}
                            </div>
                            <div
                                className="grid grid-cols-6 gap-1.5"
                                role="radiogroup"
                                aria-label={`Status ${machine.name}`}
                            >
                                {options.map((option) => {
                                    const active = machine.code === option.code;

                                    return (
                                        <button
                                            key={option.code}
                                            type="button"
                                            role="radio"
                                            aria-checked={active}
                                            title={`${option.label} — ${option.description}`}
                                            disabled={savingId !== null}
                                            onClick={() =>
                                                choose(machine, option.code)
                                            }
                                            className={cn(
                                                'flex h-11 flex-col items-center justify-center rounded-lg border text-[13px] font-bold transition active:scale-[0.97] disabled:opacity-60',
                                                active
                                                    ? cn(
                                                          MACHINE_STATUS_TONE[
                                                              option.code
                                                          ],
                                                          'ring-2 ring-current',
                                                      )
                                                    : 'border-border bg-background text-foreground hover:bg-muted',
                                            )}
                                        >
                                            {option.code}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    );
                })}
            </div>

            <p className="px-0.5 text-[11.5px] leading-relaxed text-muted-foreground">
                {options
                    .map((option) => `${option.code} = ${option.label}`)
                    .join(' · ')}
                . Mesin selain OPS tidak perlu diisi logsheetnya.
            </p>

            {onClose && (
                <div
                    className={cn(
                        'flex flex-col items-stretch gap-2 rounded-xl border p-3 sm:flex-row sm:items-center sm:justify-between',
                        running > 0
                            ? 'border-emerald-500/40 bg-emerald-500/5'
                            : fillable > 0
                              ? 'border-sky-500/40 bg-sky-500/5'
                              : 'border-amber-500/40 bg-amber-500/5',
                    )}
                >
                    <span className="text-[13px] text-foreground">
                        {running > 0
                            ? `${running} mesin beroperasi (OPS) — siap diisi logsheetnya.`
                            : fillable > 0
                              ? `${fillable} mesin tetap mengisi lembar logsheet pada status saat ini (mis. CCR 2 saat RSH).`
                              : 'Tidak ada mesin yang beroperasi — logsheet tidak perlu diisi hari ini.'}
                    </span>
                    {fillable > 0 && (
                        <Button
                            onClick={() => onClose?.()}
                            disabled={!done || savingId !== null}
                        >
                            Lanjut isi logsheet
                        </Button>
                    )}
                </div>
            )}
        </div>
    );
}
