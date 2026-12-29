import { router } from '@inertiajs/react';
import {
    BadgeCheck,
    Check,
    CheckCircle2,
    ChevronDown,
    History,
    Send,
    ShieldCheck,
    Stamp,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import reportWorkflow from '@/routes/report-workflow';
import type { Tone } from '@/types';

export type ReportWorkflowStep = {
    stage: 'pengesahan' | 'tanda_tangan';
    sequence: number;
    caption: string;
    position: string;
    name: string | null;
    signed: boolean;
    signed_at: string | null;
    signed_by: string | null;
    current: boolean;
};

export type ReportWorkflowState = {
    module: string;
    status: string;
    status_label: string;
    status_tone: Tone;
    editable: boolean;
    submitted: { by: string | null; at: string } | null;
    /** The non project reports: who submits it (Koordinator bidang), or who did. */
    submitter?: { position: string; name: string | null } | null;
    verification: { by: string | null; at: string; note: string | null } | null;
    rejection: {
        by: string | null;
        at: string;
        reason: string | null;
        active: boolean;
    } | null;
    steps: ReportWorkflowStep[];
    /**
     * Laporan Project: the user is the Project Leader / Team Leader / Manager UL
     * of the chain — they review on the PDF preview only (no Teks / Excel).
     */
    review_only?: boolean;
    logs: {
        id: number;
        user: string | null;
        jabatan: string | null;
        action: string;
        from: string | null;
        to: string;
        note: string | null;
        at: string | null;
    }[];
    /** What the backend will accept from the current user — the only source for the buttons. */
    can: {
        submit: boolean;
        verify: boolean;
        approve: boolean;
        ratify: boolean;
        reject: boolean;
    };
    /**
     * Optional own action endpoints (Laporan UL); a Laporan Pembangkit posts to
     * the report-workflow routes of its module.
     */
    action_urls?: Partial<Record<Action, string>>;
    /** Button / dialog texts of the acting steps (Laporan Project: Setujui · Ketahui · Ketahui). */
    action_labels?: Partial<
        Record<
            'verify' | 'approve' | 'ratify',
            { button: string; title: string; description: string }
        >
    >;
};

type Action = 'submit' | 'verify' | 'approve' | 'ratify' | 'reject';

const ACTION_LABELS: Record<string, string> = {
    ajukan: 'Ajukan',
    ajukan_kembali: 'Ajukan Kembali',
    verifikasi: 'Verifikasi',
    tolak: 'Tolak',
    setujui: 'Setujui',
    sahkan: 'Sahkan',
    final: 'Final',
    tanda_tangan: 'Tanda Tangani',
};

const formatDateTime = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleString('id-ID', {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
              hour: '2-digit',
              minute: '2-digit',
          })
        : '-';

/**
 * Status and approval chain of a report (a Laporan Pengusahaan is submitted by
 * the Koordinator: Koordinator → Team Leader → Manager UL) — Koordinator divisi
 * memeriksa → Team Leader sesuai modul menyetujui → Manager UL mengesahkan —
 * with the actions the current user may take. The buttons come from the backend
 * (`can`), which validates every action again.
 */
export function ReportWorkflowPanel({
    workflow,
    target,
}: {
    workflow: ReportWorkflowState;
    target: Record<string, string | number>;
}) {
    const [action, setAction] = useState<Action | null>(null);
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const { can } = workflow;
    const resubmit = workflow.status === 'ditolak';

    const chain = workflow.steps.filter((step) => step.stage === 'pengesahan');
    const documentSigners = workflow.steps.filter(
        (step) => step.stage === 'tanda_tangan',
    );
    const tlPosition =
        chain.find((s) => s.sequence === 2)?.position ?? 'Team Leader';
    /** A Laporan Pengusahaan has no step 1: it goes from the Koordinator who submits it straight to the Team Leader. */
    const hasKoordinator = chain.some((s) => s.sequence === 1);
    /** Laporan Project (2026-12-16): disusun Koordinator (step 0) → disetujui Project Leader → diketahui TL & Manager UL. */
    const projectChain = chain.some((s) => s.sequence === 0);
    const firstSigner = chain.find((s) => s.sequence === 1);
    const labels = workflow.action_labels ?? {};

    const dialogs: Record<
        Action,
        {
            title: string;
            description: string;
            confirm: string;
            field: 'note' | 'reason';
            required: boolean;
        }
    > = {
        submit: {
            title: resubmit ? 'Ajukan Kembali Laporan' : 'Ajukan Laporan',
            description: `Laporan versi tersimpan akan dikirim ${projectChain ? `ke ${firstSigner?.position ?? 'Project Leader'} untuk disetujui (Anda tercatat sebagai penyusun)` : hasKoordinator ? 'untuk diverifikasi Koordinator' : `ke ${tlPosition} untuk disetujui`} dan tidak dapat diubah selama proses berlangsung. Pastikan dokumen sudah disimpan.`,
            confirm: resubmit ? 'Ajukan Kembali' : 'Ajukan',
            field: 'note',
            required: false,
        },
        verify: {
            title: labels.verify?.title ?? 'Verifikasi Laporan',
            description:
                labels.verify?.description ??
                `Sebagai Koordinator, Anda menyatakan isi laporan telah diperiksa. Laporan diteruskan ke ${tlPosition} untuk disetujui.`,
            confirm: labels.verify?.button ?? 'Verifikasi',
            field: 'note',
            required: false,
        },
        approve: {
            title: labels.approve?.title ?? 'Setujui Laporan',
            description: workflow.action_urls
                ? 'Anda menyetujui laporan ini. Laporan diteruskan ke tahap berikutnya (Team Leader berikutnya atau Manager UL untuk disahkan).'
                : (labels.approve?.description ??
                  `Sebagai ${tlPosition}, Anda menyetujui laporan ${hasKoordinator ? 'yang telah diperiksa Koordinator' : 'yang diajukan Koordinator'}. Laporan diteruskan ke Manager UL untuk disahkan.`),
            confirm: labels.approve?.button ?? 'Setujui',
            field: 'note',
            required: false,
        },
        ratify: {
            title: labels.ratify?.title ?? 'Sahkan Laporan',
            description:
                labels.ratify?.description ??
                'Sebagai Manager UL, Anda memberikan pengesahan terakhir. Laporan menjadi FINAL dan tidak dapat diubah lagi.',
            confirm: labels.ratify?.button ?? 'Sahkan',
            field: 'note',
            required: false,
        },
        reject: {
            title: 'Tolak Laporan',
            description:
                'Laporan dikembalikan ke pembuat untuk diperbaiki. Tuliskan alasan penolakan.',
            confirm: 'Tolak',
            field: 'reason',
            required: true,
        },
    };

    const open = (next: Action) => {
        setAction(next);
        setNote('');
        setErrors({});
    };

    const submit = () => {
        if (!action) {
            return;
        }

        const dialog = dialogs[action];
        setProcessing(true);
        router.post(
            workflow.action_urls?.[action] ??
                reportWorkflow[action](workflow.module).url,
            { ...target, [dialog.field]: note || null },
            {
                preserveScroll: true,
                onSuccess: () => setAction(null),
                onError: (errs) => setErrors(errs),
                onFinish: () => setProcessing(false),
            },
        );
    };

    const dialog = action ? dialogs[action] : null;
    const errorText =
        errors.workflow ?? errors.reason ?? errors.note ?? errors.unit_id;

    return (
        <section className="flex flex-col gap-3 rounded-md border border-border bg-card p-3 text-[13px]">
            <div className="flex flex-wrap items-center gap-2">
                <ShieldCheck className="size-4 text-primary" />
                <span className="font-medium">Status Laporan:</span>
                <StatusBadge tone={workflow.status_tone} wrap>
                    {workflow.status_label}
                </StatusBadge>
                {!workflow.editable && (
                    <span className="text-muted-foreground">
                        Dokumen dikunci selama proses verifikasi & pengesahan.
                    </span>
                )}
                <div className="ml-auto flex flex-wrap gap-2">
                    {can.submit && (
                        <Button size="sm" onClick={() => open('submit')}>
                            <Send className="size-4" />
                            {resubmit ? 'Ajukan Kembali' : 'Ajukan'}
                        </Button>
                    )}
                    {can.verify && (
                        <Button size="sm" onClick={() => open('verify')}>
                            <CheckCircle2 className="size-4" />
                            {labels.verify?.button ?? 'Verifikasi'}
                        </Button>
                    )}
                    {can.approve && (
                        <Button size="sm" onClick={() => open('approve')}>
                            <BadgeCheck className="size-4" />
                            {labels.approve?.button ?? 'Setujui'}
                        </Button>
                    )}
                    {can.ratify && (
                        <Button size="sm" onClick={() => open('ratify')}>
                            <Stamp className="size-4" />
                            {labels.ratify?.button ?? 'Sahkan'}
                        </Button>
                    )}
                    {can.reject && (
                        <Button
                            size="sm"
                            variant="destructive"
                            onClick={() => open('reject')}
                        >
                            <XCircle className="size-4" />
                            Tolak
                        </Button>
                    )}
                </div>
            </div>

            {workflow.rejection?.active && (
                <div className="rounded-md border border-destructive/40 bg-destructive/5 p-2.5">
                    <div className="font-medium text-destructive">
                        Laporan ditolak — perlu perbaikan
                    </div>
                    <div className="mt-0.5">{workflow.rejection.reason}</div>
                    <div className="mt-1 text-xs text-muted-foreground">
                        Oleh {workflow.rejection.by ?? '-'} ·{' '}
                        {formatDateTime(workflow.rejection.at)}. Perbaiki
                        dokumen, simpan, lalu ajukan kembali.
                    </div>
                </div>
            )}

            <ApprovalLadder workflow={workflow} />

            {documentSigners.length > 0 && (
                <div className="rounded-md border border-border px-3 py-2 text-xs">
                    <span className="font-medium">Tanda Tangan Dokumen</span>
                    <span className="text-muted-foreground">
                        {' '}
                        · tercetak setelah laporan FINAL
                    </span>
                    <ul className="mt-1 flex flex-col gap-x-6 gap-y-1 md:flex-row md:flex-wrap">
                        {documentSigners.map((step) => (
                            <li key={`${step.stage}-${step.sequence}`}>
                                <span className="font-medium">
                                    {step.caption}
                                </span>{' '}
                                — {step.position} ·{' '}
                                <HolderName name={step.name} />
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {workflow.logs.length > 0 && (
                <Collapsible>
                    <CollapsibleTrigger className="group flex items-center gap-1 text-xs font-medium text-muted-foreground hover:text-foreground">
                        <History className="size-3.5" />
                        Riwayat proses ({workflow.logs.length})
                        <ChevronDown className="size-3.5 transition-transform group-data-[state=open]:rotate-180" />
                    </CollapsibleTrigger>
                    <CollapsibleContent>
                        <div className="mt-2 overflow-x-auto">
                            <table className="w-full min-w-[640px] border-collapse text-xs">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="border border-border px-2 py-1">
                                            Waktu
                                        </th>
                                        <th className="border border-border px-2 py-1">
                                            Pengguna
                                        </th>
                                        <th className="border border-border px-2 py-1">
                                            Jabatan
                                        </th>
                                        <th className="border border-border px-2 py-1">
                                            Tindakan
                                        </th>
                                        <th className="border border-border px-2 py-1">
                                            Status
                                        </th>
                                        <th className="border border-border px-2 py-1">
                                            Catatan
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {workflow.logs.map((log) => (
                                        <tr key={log.id}>
                                            <td className="border border-border px-2 py-1 whitespace-nowrap">
                                                {formatDateTime(log.at)}
                                            </td>
                                            <td className="border border-border px-2 py-1">
                                                {log.user ?? '-'}
                                            </td>
                                            <td className="border border-border px-2 py-1">
                                                {log.jabatan ?? '-'}
                                            </td>
                                            <td className="border border-border px-2 py-1">
                                                {ACTION_LABELS[log.action] ??
                                                    log.action}
                                            </td>
                                            <td className="border border-border px-2 py-1">
                                                {log.from ?? '-'} → {log.to}
                                            </td>
                                            <td className="border border-border px-2 py-1">
                                                {log.note ?? '-'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </CollapsibleContent>
                </Collapsible>
            )}

            <Dialog
                open={action !== null}
                onOpenChange={(value) => !value && setAction(null)}
            >
                <DialogContent>
                    {dialog && (
                        <>
                            <DialogTitle>{dialog.title}</DialogTitle>
                            <DialogDescription>
                                {dialog.description}
                            </DialogDescription>
                            <label className="flex flex-col gap-1 text-[13px]">
                                <span className="font-medium">
                                    {dialog.field === 'reason'
                                        ? 'Alasan penolakan'
                                        : 'Catatan'}
                                    {!dialog.required && (
                                        <span className="font-normal text-muted-foreground">
                                            {' '}
                                            (opsional)
                                        </span>
                                    )}
                                </span>
                                <textarea
                                    value={note}
                                    onChange={(e) => setNote(e.target.value)}
                                    rows={4}
                                    className="min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                />
                            </label>
                            {errorText && (
                                <p className="text-[13px] text-destructive">
                                    {errorText}
                                </p>
                            )}
                            <DialogFooter className="gap-2">
                                <Button
                                    variant="secondary"
                                    type="button"
                                    onClick={() => setAction(null)}
                                >
                                    Batal
                                </Button>
                                <Button
                                    variant={
                                        action === 'reject'
                                            ? 'destructive'
                                            : 'default'
                                    }
                                    onClick={submit}
                                    disabled={
                                        processing ||
                                        (dialog.required &&
                                            note.trim().length < 5)
                                    }
                                >
                                    {processing ? 'Memproses…' : dialog.confirm}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </DialogContent>
            </Dialog>
        </section>
    );
}

type Rung = {
    key: string;
    caption: string;
    position: string;
    /** undefined = nobody is named at this rung yet (the one who submits). */
    name: string | null | undefined;
    state: 'done' | 'current' | 'rejected' | 'waiting';
    status: string;
    note: string | null;
};

function HolderName({ name }: { name: string | null }) {
    return (
        name ?? (
            <span className="text-destructive">
                Belum ada pegawai dengan jabatan ini
            </span>
        )
    );
}

/**
 * The rungs of any report, the submission first: a Laporan Project starts with
 * its own step 0 (Koordinator), the other chains (Pengusahaan, Laporan UL, the
 * project reports of before 2026-12-16) get a "Diajukan" rung in front.
 */
function ladderRungs(workflow: ReportWorkflowState): Rung[] {
    const rejected = workflow.rejection?.active ?? false;
    const waitingToSubmit = workflow.submitted === null || rejected;
    const steps = workflow.steps
        .filter((step) => step.stage === 'pengesahan')
        .sort((a, b) => a.sequence - b.sequence);

    const submission = (): Pick<Rung, 'state' | 'status'> =>
        rejected
            ? { state: 'rejected', status: 'Perlu diperbaiki' }
            : waitingToSubmit
              ? { state: 'current', status: 'Belum diajukan' }
              : {
                    state: 'done',
                    status: `Diajukan · ${formatDateTime(workflow.submitted?.at ?? null)}`,
                };

    const rungs = steps.map((step): Rung => {
        const base = {
            key: String(step.sequence),
            caption: step.caption,
            position: step.position,
            name: step.name,
            note:
                step.sequence === 1 && step.signed && !rejected
                    ? (workflow.verification?.note ?? null)
                    : null,
        };

        if (step.sequence === 0) {
            return { ...base, ...submission() };
        }

        if (step.signed && !rejected) {
            return {
                ...base,
                state: 'done',
                status: `Selesai · ${formatDateTime(step.signed_at)}`,
            };
        }

        return step.current && !rejected
            ? { ...base, state: 'current', status: 'Sedang menunggu' }
            : { ...base, state: 'waiting', status: 'Belum' };
    });

    if (!steps.some((step) => step.sequence === 0)) {
        rungs.unshift({
            key: 'submission',
            caption: 'Diajukan Oleh',
            position:
                workflow.submitter?.position ??
                (workflow.action_urls ? 'Admin UL' : 'Pembuat laporan'),
            name: workflow.submitter
                ? workflow.submitter.name
                : (workflow.submitted?.by ?? undefined),
            note: null,
            ...submission(),
        });
    }

    return rungs;
}

/** Tailwind only builds classes it can read, hence the full names. */
const LADDER_COLUMNS: Record<number, string> = {
    2: 'lg:grid-cols-2',
    3: 'lg:grid-cols-3',
    4: 'lg:grid-cols-4',
    5: 'lg:grid-cols-5',
};

/**
 * The approval ladder, the one place that shows who holds each step and where
 * the report is: a line from left to right that fills the panel on a desktop,
 * from top to bottom on a phone.
 */
function ApprovalLadder({ workflow }: { workflow: ReportWorkflowState }) {
    const rungs = ladderRungs(workflow);
    const done = rungs.filter((rung) => rung.state === 'done').length;

    return (
        <div className="rounded-md border border-border p-3">
            <div className="mb-3 flex flex-wrap items-baseline justify-between gap-x-3 text-xs">
                <span className="font-medium">Jenjang Approval</span>
                <span className="text-muted-foreground">
                    {done === rungs.length
                        ? 'Semua tahap selesai'
                        : `${done} dari ${rungs.length} tahap selesai`}
                </span>
            </div>
            <ol
                className={cn(
                    'grid grid-cols-1',
                    LADDER_COLUMNS[rungs.length] ?? 'lg:grid-cols-4',
                )}
            >
                {rungs.map((rung, index) => {
                    const last = index === rungs.length - 1;

                    return (
                        <li
                            key={rung.key}
                            aria-current={
                                rung.state === 'current' ? 'step' : undefined
                            }
                            className={cn(
                                'relative flex min-w-0 gap-3 text-xs lg:flex-col lg:gap-2 lg:pr-4',
                                !last && 'pb-4 lg:pb-0',
                            )}
                        >
                            {!last && (
                                <span
                                    aria-hidden
                                    className={cn(
                                        'absolute top-7 bottom-0 left-3.5 w-0.5 -translate-x-1/2 lg:top-3.5 lg:right-0 lg:bottom-auto lg:left-7 lg:h-0.5 lg:w-auto lg:translate-x-0 lg:-translate-y-1/2',
                                        rung.state === 'done'
                                            ? 'bg-emerald-600'
                                            : 'bg-border',
                                    )}
                                />
                            )}
                            <span
                                className={cn(
                                    'relative flex size-7 shrink-0 items-center justify-center rounded-full border-2 text-xs font-semibold',
                                    rung.state === 'done' &&
                                        'border-emerald-600 bg-emerald-600 text-white',
                                    rung.state === 'current' &&
                                        'border-primary bg-primary text-primary-foreground',
                                    rung.state === 'rejected' &&
                                        'border-destructive bg-destructive text-white',
                                    rung.state === 'waiting' &&
                                        'border-border bg-card text-muted-foreground',
                                )}
                            >
                                {rung.state === 'done' ? (
                                    <Check className="size-4" />
                                ) : (
                                    index + 1
                                )}
                            </span>
                            <div className="min-w-0 flex-1 break-words">
                                <div className="text-muted-foreground">
                                    {rung.caption}
                                </div>
                                <div className="text-[13px] font-semibold">
                                    {rung.position}
                                </div>
                                {rung.name !== undefined && (
                                    <div>
                                        <HolderName name={rung.name} />
                                    </div>
                                )}
                                <div
                                    className={cn(
                                        'mt-0.5 font-medium',
                                        rung.state === 'done' &&
                                            'text-emerald-700 dark:text-emerald-400',
                                        rung.state === 'current' &&
                                            'text-primary',
                                        rung.state === 'rejected' &&
                                            'text-destructive',
                                        rung.state === 'waiting' &&
                                            'text-muted-foreground',
                                    )}
                                >
                                    {rung.status}
                                </div>
                                {rung.note && (
                                    <div className="mt-0.5 text-muted-foreground">
                                        Catatan: {rung.note}
                                    </div>
                                )}
                            </div>
                        </li>
                    );
                })}
            </ol>
        </div>
    );
}
