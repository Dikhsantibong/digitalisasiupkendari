import { Link, router } from '@inertiajs/react';
import {
    CalendarClock,
    CheckCircle2,
    Circle,
    CircleDot,
    Clock,
    Eye,
    FileText,
    Handshake,
    PenLine,
    ShieldCheck,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import {
    ApprovalProcess,
    approvalRungs,
    approvalStage,
} from '@/components/approval-steps';
import type { ApprovalStep } from '@/components/approval-steps';
import { formatStamp } from '@/components/monitoring/shared';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import pengajuan from '@/routes/operator/pengajuan';
import reportWorkflow from '@/routes/report-workflow';

/**
 * The approval inbox (App\Services\Reports\ApprovalInbox): reports at the
 * user's step of the workflow, the operators' pengajuan, the reports they
 * signed and the Laporan Project they sign "Mengetahui" in. Shared by the
 * Manager UL home, the dashboard (Team Leader, Koordinator, Project Leader)
 * and the Persetujuan page; every action posts to the existing routes.
 */

type Links = { view_url: string; download_url: string; document_url: string };

export type QueueItem = Links & {
    key: number | string;
    /** Laporan UL: its own approve/ratify & reject endpoints (a Laporan Pembangkit uses report-workflow). */
    action_url?: string;
    reject_url?: string;
    module: string;
    unit_id: number;
    month: number;
    year: number;
    unit: string;
    title: string;
    period: string;
    status: string;
    action: 'verify' | 'approve' | 'ratify';
    action_label: string;
    /** Laporan Project (2026-12-16): "Setujui" (Project Leader) / "Ketahui" (TL, Manager UL). */
    action_button?: string | null;
    submitted_by: string | null;
    submitted_position?: string | null;
    submitted_at: string | null;
    waiting_days: number;
    steps: ApprovalStep[];
};

export type HistoryItem = Links & {
    key: number;
    unit: string;
    title: string;
    period: string;
    caption: string;
    signed_at?: string | null;
    status: string;
    final: boolean;
};

export type RequestItem = {
    id: number;
    type_label: string;
    unit: string;
    employee: string;
    position?: string | null;
    regu: string | null;
    substitute: string | null;
    start_date: string;
    end_date: string;
    days: number;
    reason: string | null;
    created_at: string | null;
    url: string;
};

export type MutasiHandoverItem = {
    id: number;
    unit_id: number;
    unit: string;
    tanggal: string;
    shift: string;
    shift_label: string;
    shift_jam: string;
    regu_penyerah: string | null;
    penyerah_nama: string | null;
    /** "mewakili Leader Shift Regu D (Budi)" when not handed over by the Leader Shift. */
    penyerah_mewakili?: string | null;
    diserahkan_at: string | null;
    default_regu_penerima: string | null;
    default_penerima_nama: string;
    has_signature: boolean;
    regu_options: string[];
    url: string;
    terima_url: string;
};

const ACTION_TEXT: Record<
    QueueItem['action'],
    { button: string; title: string; done: string }
> = {
    verify: {
        button: 'Verifikasi',
        title: 'Verifikasi laporan',
        done: 'memverifikasi',
    },
    approve: {
        button: 'Setujui',
        title: 'Setujui laporan',
        done: 'menyetujui',
    },
    ratify: { button: 'Sahkan', title: 'Sahkan laporan', done: 'mengesahkan' },
};

/** The button / dialog texts of a queue item: its own step caption first. */
const actionText = (item: QueueItem) =>
    item.action_button
        ? {
              button: item.action_button,
              title: `${item.action_button} laporan`,
              done:
                  item.action_button === 'Ketahui'
                      ? 'mengetahui'
                      : 'menyetujui',
          }
        : ACTION_TEXT[item.action];

export const dateLabel = (iso: string) =>
    new Date(`${iso}T00:00:00`).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });

/** One decision dialog: a note (optional) to approve, a reason (required) to reject. */
export function DecisionDialog({
    open,
    title,
    description,
    reject,
    confirmLabel,
    minLength,
    onClose,
    onSubmit,
}: {
    open: boolean;
    title: string;
    description: string;
    reject: boolean;
    confirmLabel: string;
    minLength: number;
    onClose: () => void;
    onSubmit: (
        text: string,
        done: () => void,
        fail: (message: string) => void,
    ) => void;
}) {
    const [text, setText] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);

    const close = () => {
        setText('');
        setError(null);
        onClose();
    };

    return (
        <Dialog open={open} onOpenChange={(value) => !value && close()}>
            <DialogContent>
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>{description}</DialogDescription>
                <Textarea
                    value={text}
                    onChange={(e) => setText(e.target.value)}
                    placeholder={
                        reject
                            ? `Alasan penolakan (wajib, min. ${minLength} karakter)`
                            : 'Catatan (opsional)'
                    }
                    rows={4}
                />
                {error && <p className="text-[13px] text-red-700">{error}</p>}
                <DialogFooter className="gap-2">
                    <Button
                        variant="outline"
                        onClick={close}
                        disabled={processing}
                    >
                        Batal
                    </Button>
                    <Button
                        variant={reject ? 'destructive' : 'default'}
                        disabled={
                            processing ||
                            (reject && text.trim().length < minLength)
                        }
                        onClick={() => {
                            setProcessing(true);
                            onSubmit(
                                text,
                                () => {
                                    setProcessing(false);
                                    close();
                                },
                                (message) => {
                                    setProcessing(false);
                                    setError(message);
                                },
                            );
                        }}
                    >
                        {confirmLabel}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export const firstError = (errors: Record<string, string>) =>
    Object.values(errors)[0] ?? 'Gagal menyimpan.';

/** The signers so far: ✓ signed, ● your turn, ○ still to come. */
export function SignerSteps({
    steps,
}: {
    steps: Omit<ApprovalStep, 'sequence'>[];
}) {
    return (
        <ol className="flex flex-wrap items-center gap-x-3 gap-y-1 text-[12px]">
            {steps.map((step) => (
                <li
                    key={step.caption + step.position}
                    className="flex items-center gap-1"
                >
                    {step.signed_at ? (
                        <CheckCircle2 className="size-3.5 text-emerald-600" />
                    ) : step.current ? (
                        <CircleDot className="size-3.5 text-primary" />
                    ) : (
                        <Circle className="size-3.5 text-muted-foreground" />
                    )}
                    <span
                        className={cn(
                            step.current
                                ? 'font-semibold text-foreground'
                                : 'text-muted-foreground',
                        )}
                    >
                        {step.caption} · {step.name ?? step.position}
                    </span>
                </li>
            ))}
        </ol>
    );
}

/** Reports at the user's step: Review, PDF, Tolak and Verifikasi / Setujui / Sahkan. */
export function ReportQueue({
    items,
    emptyText = 'Tidak ada laporan yang menunggu Anda.',
    emptyHint,
}: {
    items: QueueItem[];
    emptyText?: string;
    emptyHint?: string;
}) {
    const [dialog, setDialog] = useState<{
        item: QueueItem;
        reject: boolean;
    } | null>(null);

    if (items.length === 0) {
        return (
            <div className="flex flex-col items-center gap-2 px-4 py-8 text-center">
                <ShieldCheck className="size-8 text-emerald-600" />
                <p className="text-sm font-medium text-foreground">
                    {emptyText}
                </p>
                {emptyHint && (
                    <p className="text-[13px] text-muted-foreground">
                        {emptyHint}
                    </p>
                )}
            </div>
        );
    }

    return (
        <>
            <ul className="divide-y divide-border">
                {items.map((item) => {
                    const rungs = approvalRungs(item, 'Giliran Anda');

                    return (
                        <li
                            key={item.key}
                            className="grid gap-3 px-4 py-4 lg:grid-cols-[minmax(0,1fr)_auto]"
                        >
                            <div className="flex min-w-0 flex-col gap-1">
                                <p className="text-sm font-semibold text-foreground">
                                    {item.title}
                                </p>
                                <p className="text-[13px] text-muted-foreground">
                                    {item.unit} · {item.period}
                                </p>
                                <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] text-foreground">
                                    {approvalStage(rungs)}
                                    {item.waiting_days >= 3 && (
                                        <StatusBadge tone="warning">
                                            <Clock className="size-3" />{' '}
                                            {item.waiting_days} hari menunggu
                                        </StatusBadge>
                                    )}
                                </p>
                            </div>
                            <div className="min-w-0 lg:order-last lg:col-span-2">
                                <ApprovalProcess rungs={rungs} />
                            </div>
                            <div className="flex flex-wrap items-start gap-2">
                                <Button size="sm" variant="outline" asChild>
                                    <Link href={item.document_url}>
                                        <Eye className="size-4" /> Review
                                    </Link>
                                </Button>
                                <Button size="sm" variant="outline" asChild>
                                    <a
                                        href={item.view_url}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <FileText className="size-4" /> PDF
                                    </a>
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    className="text-red-700 hover:text-red-800"
                                    onClick={() =>
                                        setDialog({ item, reject: true })
                                    }
                                >
                                    <XCircle className="size-4" /> Tolak
                                </Button>
                                <Button
                                    size="sm"
                                    onClick={() =>
                                        setDialog({ item, reject: false })
                                    }
                                >
                                    <PenLine className="size-4" />{' '}
                                    {actionText(item).button}
                                </Button>
                            </div>
                        </li>
                    );
                })}
            </ul>

            {dialog && (
                <DecisionDialog
                    open
                    reject={dialog.reject}
                    minLength={5}
                    title={
                        dialog.reject
                            ? 'Tolak laporan'
                            : actionText(dialog.item).title
                    }
                    confirmLabel={
                        dialog.reject
                            ? 'Tolak laporan'
                            : actionText(dialog.item).button
                    }
                    description={`${dialog.item.title} · ${dialog.item.unit} · ${dialog.item.period}. ${
                        dialog.reject
                            ? 'Laporan dikembalikan ke pembuat untuk diperbaiki. Tulis alasannya.'
                            : `Dengan ini Anda ${actionText(dialog.item).done} laporan${dialog.item.action === 'ratify' ? ' dan statusnya menjadi FINAL' : ''}. Pastikan sudah direview.`
                    }`}
                    onClose={() => setDialog(null)}
                    onSubmit={(text, done, fail) => {
                        const { item, reject } = dialog;
                        const url = reject
                            ? (item.reject_url ??
                              reportWorkflow.reject(item.module).url)
                            : (item.action_url ??
                              reportWorkflow[item.action](item.module).url);
                        router.post(
                            url,
                            {
                                unit_id: item.unit_id,
                                month: item.month,
                                year: item.year,
                                [reject ? 'reason' : 'note']: text || null,
                            },
                            {
                                preserveScroll: true,
                                onSuccess: () => done(),
                                onError: (errors) => fail(firstError(errors)),
                            },
                        );
                    }}
                />
            )}
        </>
    );
}

/** Pengajuan absensi waiting for a decision: Setujui / Tolak. */
export function RequestQueue({ items }: { items: RequestItem[] }) {
    const [dialog, setDialog] = useState<{
        item: RequestItem;
        reject: boolean;
    } | null>(null);

    if (items.length === 0) {
        return (
            <p className="px-4 py-6 text-center text-[13px] text-muted-foreground">
                Tidak ada pengajuan absensi yang menunggu keputusan.
            </p>
        );
    }

    return (
        <>
            <ul className="divide-y divide-border">
                {items.map((item) => (
                    <li
                        key={item.id}
                        className="flex flex-col gap-2 px-4 py-3 lg:flex-row lg:items-center"
                    >
                        <div className="min-w-0 flex-1">
                            <p className="text-sm font-semibold text-foreground">
                                {item.type_label} · {item.employee}
                                {item.regu
                                    ? ` (Regu ${item.regu})`
                                    : item.position
                                      ? ` (${item.position})`
                                      : ''}
                            </p>
                            <p className="flex flex-wrap items-center gap-1 text-[13px] text-muted-foreground">
                                <CalendarClock className="size-3.5" />
                                {dateLabel(item.start_date)}
                                {item.end_date !== item.start_date
                                    ? ` – ${dateLabel(item.end_date)}`
                                    : ''}{' '}
                                ({item.days} hari) · {item.unit}
                                {item.substitute
                                    ? ` · pengganti ${item.substitute}`
                                    : ''}
                            </p>
                            {item.reason && (
                                <p className="text-[12px] text-muted-foreground italic">
                                    "{item.reason}"
                                </p>
                            )}
                        </div>
                        <div className="flex shrink-0 flex-wrap gap-2">
                            <Button size="sm" variant="outline" asChild>
                                <Link href={item.url}>
                                    <Eye className="size-4" /> Detail
                                </Link>
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                className="text-red-700 hover:text-red-800"
                                onClick={() =>
                                    setDialog({ item, reject: true })
                                }
                            >
                                <XCircle className="size-4" /> Tolak
                            </Button>
                            <Button
                                size="sm"
                                onClick={() =>
                                    setDialog({ item, reject: false })
                                }
                            >
                                <CheckCircle2 className="size-4" /> Setujui
                            </Button>
                        </div>
                    </li>
                ))}
            </ul>

            {dialog && (
                <DecisionDialog
                    open
                    reject={dialog.reject}
                    minLength={3}
                    title={
                        dialog.reject ? 'Tolak pengajuan' : 'Setujui pengajuan'
                    }
                    confirmLabel={dialog.reject ? 'Tolak' : 'Setujui'}
                    description={`${dialog.item.type_label} ${dialog.item.employee}, ${dateLabel(dialog.item.start_date)}${
                        dialog.reject
                            ? '. Tulis alasan penolakan.'
                            : '. Jadwal Shift diperbarui otomatis setelah disetujui.'
                    }`}
                    onClose={() => setDialog(null)}
                    onSubmit={(text, done, fail) => {
                        const { item, reject } = dialog;
                        router.post(
                            (reject
                                ? pengajuan.reject(item.id)
                                : pengajuan.approve(item.id)
                            ).url,
                            { note: text || null },
                            {
                                preserveScroll: true,
                                onSuccess: () => done(),
                                onError: (errors) => fail(firstError(errors)),
                            },
                        );
                    }}
                />
            )}
        </>
    );
}

/** Handed-over Lembar Mutasi Operator waiting to be accepted: one-click Terima Tugas. */
export function MutasiQueue({
    items,
    emptyText = 'Tidak ada lembar mutasi yang menunggu penerimaan.',
}: {
    items: MutasiHandoverItem[];
    emptyText?: string;
}) {
    const [busyId, setBusyId] = useState<number | null>(null);
    const [pickDialog, setPickDialog] = useState<{
        item: MutasiHandoverItem;
        regu: string;
    } | null>(null);
    const [error, setError] = useState<string | null>(null);

    const submitAccept = (
        item: MutasiHandoverItem,
        regu: string,
        done?: () => void,
    ) => {
        setError(null);
        setBusyId(item.id);
        router.post(
            item.terima_url,
            {
                regu_penerima: regu,
                penerima_nama: item.default_penerima_nama,
                from_inbox: 1,
            },
            {
                preserveScroll: true,
                onSuccess: () => done?.(),
                onError: (errors) => setError(firstError(errors)),
                onFinish: () => setBusyId(null),
            },
        );
    };

    if (items.length === 0) {
        return (
            <p className="px-4 py-6 text-center text-[13px] text-muted-foreground">
                {emptyText}
            </p>
        );
    }

    return (
        <>
            {error && (
                <p className="border-b border-border bg-destructive/10 px-4 py-2 text-xs text-destructive">
                    {error}
                </p>
            )}
            <ul className="divide-y divide-border">
                {items.map((item) => (
                    <li
                        key={item.id}
                        className="flex flex-col gap-3 px-4 py-3.5 lg:flex-row lg:items-center"
                    >
                        <div className="min-w-0 flex-1 space-y-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <p className="flex items-center gap-1.5 text-sm font-semibold text-foreground">
                                    <Handshake className="size-4 text-primary" />
                                    Lembar Mutasi · Shift {item.shift_label}
                                </p>
                                <StatusBadge tone="info">
                                    Menunggu Penerimaan
                                </StatusBadge>
                            </div>
                            <p className="text-[13px] text-muted-foreground">
                                {item.unit} · {dateLabel(item.tanggal)} ·
                                diserahkan Regu {item.regu_penyerah ?? '-'}
                                {item.penyerah_nama
                                    ? ` (${item.penyerah_nama})`
                                    : ''}
                                {item.penyerah_mewakili
                                    ? `, ${item.penyerah_mewakili}`
                                    : ''}
                                {item.diserahkan_at
                                    ? ` · ${formatStamp(item.diserahkan_at)}`
                                    : ''}
                            </p>
                            <p className="text-[12px] text-muted-foreground">
                                {item.has_signature
                                    ? 'Tanda tangan otomatis diambil dari data profil Anda.'
                                    : 'Tanda tangan profil belum diatur (dapat ditambahkan di Profil & Pengaturan).'}
                            </p>
                        </div>
                        <div className="flex shrink-0 flex-wrap gap-2">
                            <Button size="sm" variant="outline" asChild>
                                <Link href={item.url}>
                                    <Eye className="size-4" /> Lihat Lembar
                                </Link>
                            </Button>
                            <Button
                                size="sm"
                                disabled={busyId === item.id}
                                onClick={() => {
                                    if (item.default_regu_penerima) {
                                        submitAccept(
                                            item,
                                            item.default_regu_penerima,
                                        );
                                    } else {
                                        setPickDialog({
                                            item,
                                            regu: item.regu_options[0] ?? '',
                                        });
                                    }
                                }}
                            >
                                <CheckCircle2 className="size-4" />
                                {busyId === item.id
                                    ? 'Menerima…'
                                    : 'Terima Tugas'}
                            </Button>
                        </div>
                    </li>
                ))}
            </ul>

            {pickDialog && (
                <Dialog
                    open
                    onOpenChange={(open) => !open && setPickDialog(null)}
                >
                    <DialogContent>
                        <DialogTitle>Terima Serah Terima Mutasi</DialogTitle>
                        <DialogDescription>
                            Lembar Mutasi {pickDialog.item.unit} ·{' '}
                            {dateLabel(pickDialog.item.tanggal)} Shift{' '}
                            {pickDialog.item.shift_label} dari Regu{' '}
                            {pickDialog.item.regu_penyerah ?? '-'}. Pilih regu
                            penerima untuk mengonfirmasi penerimaan tugas.
                        </DialogDescription>
                        <div className="flex flex-wrap gap-2 py-2">
                            {pickDialog.item.regu_options.map((regu) => (
                                <button
                                    key={regu}
                                    type="button"
                                    onClick={() =>
                                        setPickDialog((prev) =>
                                            prev ? { ...prev, regu } : null,
                                        )
                                    }
                                    className={cn(
                                        'rounded-md border px-3 py-1.5 text-sm font-medium transition',
                                        pickDialog.regu === regu
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-card text-foreground hover:bg-muted',
                                    )}
                                >
                                    Regu {regu}
                                </button>
                            ))}
                        </div>
                        <DialogFooter className="gap-2">
                            <Button
                                variant="outline"
                                onClick={() => setPickDialog(null)}
                                disabled={busyId === pickDialog.item.id}
                            >
                                Batal
                            </Button>
                            <Button
                                disabled={
                                    busyId === pickDialog.item.id ||
                                    !pickDialog.regu
                                }
                                onClick={() =>
                                    submitAccept(
                                        pickDialog.item,
                                        pickDialog.regu,
                                        () => setPickDialog(null),
                                    )
                                }
                            >
                                <CheckCircle2 className="size-4" />
                                Terima Tugas
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}

/** Reports the user signed, or signs "Mengetahui" in: status and PDF. */
export function SignedList({
    items,
    emptyText,
}: {
    items: HistoryItem[];
    emptyText: string;
}) {
    if (items.length === 0) {
        return (
            <p className="px-4 py-6 text-center text-[13px] text-muted-foreground">
                {emptyText}
            </p>
        );
    }

    return (
        <ul className="divide-y divide-border">
            {items.map((item) => (
                <li
                    key={item.key}
                    className={cn(
                        'flex items-center gap-3 px-4 py-3',
                        !item.final && 'max-md:flex-wrap max-md:gap-y-1.5',
                    )}
                >
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-sm font-medium text-foreground">
                            {item.title}
                        </p>
                        <p className="text-[12px] text-muted-foreground">
                            {item.unit} · {item.period} · {item.caption}{' '}
                            {item.signed_at ? formatStamp(item.signed_at) : ''}
                        </p>
                    </div>
                    {/* A phone has no room for a waiting status beside the title: it goes below. */}
                    <div
                        className={cn(
                            'contents',
                            !item.final &&
                                'max-md:order-last max-md:flex max-md:basis-full',
                        )}
                    >
                        <StatusBadge
                            tone={item.final ? 'success' : 'info'}
                            wrap
                        >
                            {item.status}
                        </StatusBadge>
                    </div>
                    <Button size="sm" variant="ghost" asChild>
                        <a
                            href={item.view_url}
                            target="_blank"
                            rel="noreferrer"
                            aria-label="Lihat PDF"
                        >
                            <FileText className="size-4" />
                        </a>
                    </Button>
                </li>
            ))}
        </ul>
    );
}

export type LogsheetReviewItem = {
    unit_id: number;
    unit: string;
    log_date: string;
    machines: number;
    stage: 'koordinator' | 'tl';
    /** "TL Ophar" on a unit led by a TL Ophar (PLTD Langara), user 2026-12-22. */
    tl_label?: string;
    koordinator_name: string | null;
    koordinator_reviewed_at: string | null;
    url: string;
    review_url: string;
};

/**
 * Daily Logsheet Operator review (user, 2026-12-11): each finished unit-day,
 * asked of the Koordinator Operasi first and then the TL Operasi. "Buka
 * Logsheet" opens the day to review / correct; "Tandai Sudah Direview" marks it.
 */
export function LogsheetReviewQueue({
    items,
    emptyText = 'Tidak ada logsheet harian yang menunggu review Anda.',
}: {
    items: LogsheetReviewItem[];
    emptyText?: string;
}) {
    const [busyKey, setBusyKey] = useState<string | null>(null);

    if (items.length === 0) {
        return (
            <p className="px-4 py-6 text-center text-[13px] text-muted-foreground">
                {emptyText}
            </p>
        );
    }

    const review = (item: LogsheetReviewItem) => {
        const key = `${item.unit_id}-${item.log_date}`;
        setBusyKey(key);
        router.post(
            item.review_url,
            { unit_id: item.unit_id, log_date: item.log_date },
            { preserveScroll: true, onFinish: () => setBusyKey(null) },
        );
    };

    return (
        <ul className="divide-y divide-border">
            {items.map((item) => {
                const key = `${item.unit_id}-${item.log_date}`;
                const day = new Date(
                    `${item.log_date}T00:00:00`,
                ).toLocaleDateString('id-ID', {
                    weekday: 'long',
                    day: 'numeric',
                    month: 'long',
                    year: 'numeric',
                });

                return (
                    <li
                        key={key}
                        className="flex flex-col gap-3 px-4 py-3.5 lg:flex-row lg:items-center"
                    >
                        <div className="min-w-0 flex-1 space-y-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <p className="flex items-center gap-1.5 text-sm font-semibold text-foreground">
                                    <FileText className="size-4 text-primary" />
                                    Logsheet Operator · {day}
                                </p>
                                <StatusBadge tone="info">
                                    {item.stage === 'koordinator'
                                        ? 'Review Koordinator Operasi'
                                        : `Review ${item.tl_label ?? 'TL Operasi'}`}
                                </StatusBadge>
                            </div>
                            <p className="text-[13px] text-muted-foreground">
                                {item.unit} · {item.machines} mesin
                                {item.koordinator_name
                                    ? ` · direview Koordinator: ${item.koordinator_name}`
                                    : ''}
                            </p>
                        </div>
                        <div className="flex shrink-0 flex-wrap gap-2">
                            <Button asChild variant="outline" size="sm">
                                <Link href={item.url}>
                                    <Eye className="size-4" />
                                    Buka Logsheet
                                </Link>
                            </Button>
                            <Button
                                size="sm"
                                onClick={() => review(item)}
                                disabled={busyKey === key}
                            >
                                <CheckCircle2 className="size-4" />
                                {busyKey === key
                                    ? 'Menyimpan…'
                                    : 'Tandai Sudah Direview'}
                            </Button>
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}
