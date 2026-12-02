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
}: {
    status: MachineStatusInfo;
    canChange: boolean;
    target: { unit_id: number; engine_id: number | null; log_date: string };
    multiSheet: boolean;
    compact?: boolean;
}) {
    const [pending, setPending] = useState<MachineStatusOption | null>(null);
    const [note, setNote] = useState('');
    const [saving, setSaving] = useState(false);
    const operating = status.code === 'OPS';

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
                <p className="text-[12.5px] text-amber-800 dark:text-amber-300">
                    Logsheet hanya dapat diisi saat status <b>OPS</b>
                    {multiSheet
                        ? '; status ini berlaku untuk semua lembar mesin pada tanggal ini'
                        : ''}
                    . Data yang sudah terisi tetap tersimpan.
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
