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
    onEdit,
    summary,
}: {
    status: MachineStatusInfo;
    canChange: boolean;
    target: { unit_id: number; engine_id: number | null; log_date: string };
    multiSheet: boolean;
    compact?: boolean;
    fillableSheetNames?: string[];
    activeSheetFillable?: boolean;
    /** Phone (user, 2026-12-25): one line that goes back to Langkah 1, instead of a second set of buttons. */
    onEdit?: () => void;
    /** Shown in that line, e.g. "1 dari 4 mesin OPS". */
    summary?: string;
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

    const title = (
        <>
            {operating ? (
                <Power className="size-4 text-emerald-600" />
            ) : (
                <PowerOff className="size-4 text-amber-600" />
            )}
            Status Mesin
        </>
    );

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
            {onEdit ? (
                <div className="flex items-center justify-between gap-3">
                    <div className="min-w-0">
                        <span className="flex items-center gap-1.5 text-[13px] font-semibold text-foreground">
                            {title}
                            <MachineStatusBadge code={status.code} />
                        </span>
                        <span className="mt-0.5 block text-[12px] break-words text-muted-foreground">
                            {[status.label, status.note, summary]
                                .filter(Boolean)
                                .join(' · ')}
                        </span>
                    </div>
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={onEdit}
                        className="shrink-0"
                    >
                        Ubah status
                    </Button>
                </div>
            ) : (
                <div className="flex flex-wrap items-center gap-2">
                    <span className="flex items-center gap-1.5 text-[13px] font-semibold text-foreground">
                        {title}
                    </span>
                    <MachineStatusBadge code={status.code} />
                    <span className="text-[12.5px] text-muted-foreground">
                        {status.label}
                        {status.note ? ` — ${status.note}` : ''}
                    </span>
                </div>
            )}

            {canChange && !onEdit && (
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
                    {canChange && !onEdit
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

/** One machine on the Status Mesin list; `code` is the last status entered, null while never marked. */
export type MachineDayStatus = {
    id: number;
    unit_id?: number;
    unit_name?: string | null;
    name: string;
    code: string | null;
    label: string | null;
    note: string | null;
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
 * the date with its last status entered; one never marked is "Belum dipilih"
 * (user, 2026-12-23). The operator sets every machine (nothing is sent yet),
 * confirms the summary, and all of them are saved in one request (user,
 * 2026-12-22); then the page opens the readings of the OPS machines (Langkah 2).
 * The phone opens here every time with the last statuses picked (user,
 * 2026-12-25): unchanged goes on with one tap; otherwise only the changed
 * machines are confirmed and sent, a stop with an optional note.
 */
export function MachineStatusStep({
    machines,
    options,
    unitId,
    logDate,
    dateLabel,
    compact = false,
    onSaved,
    onClose,
}: {
    machines: MachineDayStatus[];
    options: MachineStatusOption[];
    unitId: number;
    logDate: string;
    dateLabel: string;
    compact?: boolean;
    /** Called once the confirmed statuses are saved, with the fresh list of the server. */
    onSaved: (fresh: MachineDayStatus[]) => void;
    /** Goes on to the logsheet without saving; absent while a machine was never marked. */
    onClose?: () => void;
}) {
    // Starts from the last status of each machine.
    const [draft, setDraft] = useState<Record<number, string>>(() =>
        Object.fromEntries(
            machines
                .filter((m) => m.code !== null)
                .map((m) => [m.id, m.code as string]),
        ),
    );
    const [notes, setNotes] = useState<Record<number, string>>({});
    const [confirming, setConfirming] = useState(false);
    const [saving, setSaving] = useState(false);

    const picked = machines.filter((m) => draft[m.id] !== undefined).length;
    const done = picked === machines.length;
    const changedMachines = machines.filter(
        (m) => draft[m.id] !== (m.code ?? undefined),
    );
    const changed = changedMachines.length > 0;
    const toSend = compact ? changedMachines : machines;
    const neverMarked = machines.some((m) => m.code === null);
    const optionOf = (code: string | undefined) =>
        options.find((o) => o.code === code);
    const running = machines.filter((m) => draft[m.id] === 'OPS').length;
    // Nothing runs, yet a lembar stays due in that status (e.g. CCR 2 while RSH).
    const standbyDue =
        running === 0 && machines.some((m) => (m.fill_sheets?.length ?? 0) > 0);

    const choose = (machine: MachineDayStatus, code: string) =>
        setDraft((current) => ({ ...current, [machine.id]: code }));

    const submit = () => {
        setSaving(true);
        router.post(
            logsheet.statuses().url,
            {
                log_date: logDate,
                machines: toSend.map((m) => ({
                    unit_id: m.unit_id ?? unitId,
                    engine_id: m.id,
                    machine_status: draft[m.id],
                    ...(notes[m.id]?.trim() && draft[m.id] !== 'OPS'
                        ? { machine_status_note: notes[m.id].trim() }
                        : {}),
                })),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) => {
                    setConfirming(false);
                    onSaved(
                        (
                            page.props as {
                                machine_statuses?: MachineDayStatus[];
                            }
                        ).machine_statuses ?? [],
                    );
                },
                onFinish: () => setSaving(false),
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
                            {compact ? 'Status Mesin' : 'Status Mesin Hari Ini'}
                        </p>
                        {compact && !neverMarked ? (
                            <p className="text-[12.5px] text-muted-foreground">
                                Yang terpilih adalah status terakhir setiap
                                mesin. Ubah bila sudah berbeda, lalu lanjut isi
                                logsheet.
                            </p>
                        ) : (
                            <p className="text-[12.5px] text-muted-foreground">
                                {dateLabel}. Pilih status setiap mesin, lalu
                                tekan{' '}
                                <b className="text-foreground">Simpan Status</b>{' '}
                                untuk konfirmasi. Logsheet mesin yang{' '}
                                <b className="text-emerald-700 dark:text-emerald-400">
                                    OPS
                                </b>{' '}
                                dibuka setelah tersimpan.
                            </p>
                        )}
                    </div>
                    {(!compact || neverMarked) && (
                        <span
                            className={cn(
                                'shrink-0 rounded-full px-2.5 py-1 text-[12px] font-semibold tabular-nums',
                                done
                                    ? 'bg-emerald-600/10 text-emerald-700 dark:text-emerald-400'
                                    : 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
                            )}
                        >
                            {picked}/{machines.length} dipilih
                        </span>
                    )}
                </div>
                {(!compact || neverMarked) && (
                    <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-muted">
                        <div
                            className="h-full rounded-full bg-emerald-500 transition-all"
                            style={{
                                width: `${machines.length > 0 ? (picked / machines.length) * 100 : 0}%`,
                            }}
                        />
                    </div>
                )}
            </div>

            <div
                className={cn(
                    'grid gap-3',
                    !compact && machines.length > 1 && 'lg:grid-cols-2',
                )}
            >
                {machines.map((machine) => {
                    const code = draft[machine.id];
                    // Phone: what the last status was once another is picked, else its reason.
                    const hint = !compact
                        ? null
                        : machine.code !== null && code !== machine.code
                          ? `Status terakhir: ${machine.code}`
                          : machine.note;

                    return (
                        <div
                            key={machine.id}
                            className={cn(
                                'flex flex-col gap-2.5 rounded-xl border bg-card p-3',
                                code === undefined
                                    ? 'border-amber-500/50'
                                    : 'border-border',
                            )}
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="min-w-0 font-semibold text-foreground">
                                    {machine.name}
                                    {hint && (
                                        <span className="block text-[11.5px] font-normal break-words text-muted-foreground">
                                            {hint}
                                        </span>
                                    )}
                                </span>
                                {code === undefined ? (
                                    <span className="flex items-center gap-1.5">
                                        <span className="rounded-full bg-amber-500/15 px-2 py-0.5 text-[11px] font-semibold text-amber-800 dark:text-amber-300">
                                            Belum dipilih
                                        </span>
                                    </span>
                                ) : (
                                    <span className="flex items-center gap-1.5 text-[11.5px] text-muted-foreground">
                                        {optionOf(code)?.label}
                                        <MachineStatusBadge code={code} />
                                    </span>
                                )}
                            </div>
                            <div
                                className="grid grid-cols-6 gap-1.5"
                                role="radiogroup"
                                aria-label={`Status ${machine.name}`}
                            >
                                {options.map((option) => {
                                    const active = code === option.code;

                                    return (
                                        <button
                                            key={option.code}
                                            type="button"
                                            role="radio"
                                            aria-checked={active}
                                            title={`${option.label} — ${option.description}`}
                                            disabled={saving}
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

            <div className="sticky bottom-3 z-10 flex flex-col items-stretch gap-2 rounded-xl border border-border bg-card/95 p-3 shadow-sm backdrop-blur sm:flex-row sm:items-center sm:justify-between">
                <span className="text-[13px] text-foreground">
                    {!done
                        ? `${machines.length - picked} mesin belum dipilih statusnya.`
                        : compact && changed
                          ? `${changedMachines.length} status mesin diubah. Simpan sebelum mengisi logsheet.`
                          : compact && running > 0
                            ? `${running} dari ${machines.length} mesin OPS. Tidak ada perubahan status.`
                            : compact && standbyDue
                              ? 'Tidak ada mesin OPS, tetapi ada lembar yang tetap diisi saat standby.'
                              : running > 0
                                ? `${running} dari ${machines.length} mesin OPS — logsheetnya dibuka setelah disimpan.`
                                : 'Tidak ada mesin OPS — logsheet tidak perlu diisi.'}
                </span>
                {onClose && !changed ? (
                    <Button onClick={() => onClose()}>
                        {compact && running === 0 && !standbyDue
                            ? 'Lanjut'
                            : 'Lanjut isi logsheet'}
                    </Button>
                ) : (
                    <Button
                        onClick={() => setConfirming(true)}
                        disabled={!done || saving}
                    >
                        Simpan Status
                    </Button>
                )}
            </div>

            <Dialog
                open={confirming}
                onOpenChange={(open) => !saving && setConfirming(open)}
            >
                <DialogContent
                    className="sm:max-w-md"
                    onOpenAutoFocus={(event) => {
                        // Phone: focusing the note would open the keyboard over the summary.
                        if (compact) {
                            event.preventDefault();
                            (
                                event.currentTarget as HTMLElement | null
                            )?.focus();
                        }
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>Konfirmasi status mesin</DialogTitle>
                        <DialogDescription>
                            {dateLabel}. Periksa kembali sebelum dikirim.
                            {toSend.length < machines.length &&
                                ' Mesin lain tetap memakai status terakhirnya.'}
                        </DialogDescription>
                    </DialogHeader>
                    <ul className="flex max-h-[50vh] flex-col divide-y divide-border overflow-y-auto rounded-lg border border-border">
                        {toSend.map((machine) => {
                            const code = draft[machine.id];
                            const before = machine.code;

                            return (
                                <li
                                    key={machine.id}
                                    className="flex flex-col gap-2 px-3 py-2 text-[13px]"
                                >
                                    <div className="flex items-center justify-between gap-3">
                                        <span className="min-w-0 truncate font-medium text-foreground">
                                            {machine.name}
                                        </span>
                                        <span className="flex shrink-0 items-center gap-1.5 text-[12px] text-muted-foreground">
                                            {before && before !== code && (
                                                <span className="tabular-nums">
                                                    {before} →
                                                </span>
                                            )}
                                            {optionOf(code)?.label}
                                            <MachineStatusBadge
                                                code={code ?? ''}
                                            />
                                        </span>
                                    </div>
                                    {compact && code !== 'OPS' && (
                                        <Input
                                            value={notes[machine.id] ?? ''}
                                            maxLength={255}
                                            disabled={saving}
                                            aria-label={`Keterangan ${machine.name}`}
                                            placeholder="Keterangan (opsional)"
                                            onChange={(e) =>
                                                setNotes((current) => ({
                                                    ...current,
                                                    [machine.id]:
                                                        e.target.value,
                                                }))
                                            }
                                        />
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                    <DialogFooter className="gap-2">
                        <Button
                            variant="outline"
                            onClick={() => setConfirming(false)}
                            disabled={saving}
                        >
                            Ubah
                        </Button>
                        <Button onClick={submit} disabled={saving}>
                            {saving ? 'Mengirim…' : 'Konfirmasi & Kirim'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
