import { router, useForm } from '@inertiajs/react';
import {
    AlarmClock,
    CheckCircle2,
    FileText,
    PenLine,
    RotateCcw,
    Send,
    Undo2,
    X,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import {
    DecisionDialog,
    dateLabel,
    firstError,
    SignerSteps,
} from '@/components/laporan/approval-inbox';
import { ChoiceChips } from '@/components/mobile/choice-chips';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { confirmAction } from '@/lib/confirm-dialog';
import { cn } from '@/lib/utils';
import lembur from '@/routes/operator/lembur';
import type { Tone } from '@/types';

/**
 * Form lembur (SPKL) of the Pengajuan Absensi page: the form, its cards and
 * the queue of the approval inbox. Rules, numbering and signers live in
 * App\Services\Operator\OvertimeOrderService.
 */

type DayType = 'hari_kerja' | 'hari_libur';

export type LemburRow = {
    id: number;
    number: string;
    unit: string;
    day_type: DayType;
    day_type_label: string;
    employees: { id: number | null; name: string; nip: string | null }[];
    description: string;
    target: string;
    reason: string;
    start_date: string;
    start_time: string;
    end_date: string;
    end_time: string;
    hours: number;
    result: string | null;
    status: string;
    status_label: string;
    status_tone: Tone;
    made_by: string | null;
    created_at: string | null;
    rejected_by: string | null;
    rejection_reason: string | null;
    steps: {
        caption: string;
        position: string;
        name: string | null;
        signed_at: string | null;
        current: boolean;
    }[];
    pdf_url: string;
    /** The button of the signer whose turn it is, null for everybody else. */
    sign_label: string | null;
    has_signature: boolean;
    can: {
        sign: boolean;
        fill_result: boolean;
        cancel: boolean;
        resubmit: boolean;
    };
};

type Signer = {
    id: number | null;
    name: string | null;
    jabatan: string;
    has_account: boolean;
};

export type LemburSigners = {
    /** Lowest first; whoever works the overtime does not order it, nor does a leader below them. */
    assigners: Signer[];
    checker: Signer;
    manager: Signer;
};

type Person = {
    id: number;
    name: string;
    regu: string | null;
    codes: Record<string, string>;
};

const DAY_TYPES: Record<DayType, string> = {
    hari_kerja: 'Lembur Hari Kerja',
    hari_libur: 'Lembur Hari Libur',
};

const MAX_EMPLOYEES = 15;

const nextDay = (date: string): string => {
    const [year, month, day] = date.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, day + 1))
        .toISOString()
        .slice(0, 10);
};

/** The day the work ends: an SPKL is at most 24 hours, so the jam says it. */
const endDateOf = (date: string, start: string, end: string): string =>
    date && start && end && end <= start ? nextDay(date) : date;

const hoursOf = (start: string, end: string): number => {
    const minutes = (time: string) =>
        Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
    const length = minutes(end) - minutes(start);

    return Math.round(((length <= 0 ? length + 1440 : length) / 60) * 10) / 10;
};

const hoursLabel = (hours: number) => `${String(hours).replace('.', ',')} jam`;

const clock = (time: string) => time.replace(':', '.');

const periodLabel = (row: LemburRow) =>
    `${dateLabel(row.start_date)} ${clock(row.start_time)} – ${
        row.end_date === row.start_date ? '' : `${dateLabel(row.end_date)} `
    }${clock(row.end_time)} (${hoursLabel(row.hours)})`;

/** OFF on the Jadwal Shift, or a weekend without a jadwal, is a hari libur. */
const suggestedDayType = (
    codes: Record<string, string> | undefined,
    date: string,
): DayType => {
    const code = codes?.[date];

    if (code) {
        return code === 'OFF' ? 'hari_libur' : 'hari_kerja';
    }

    const day = date ? new Date(`${date}T00:00:00`).getDay() : 1;

    return day === 0 || day === 6 ? 'hari_libur' : 'hari_kerja';
};

/** State of the form, kept by the page so the phone's Kirim bar can use it. */
export function useLemburForm(
    me: Person | null,
    today: string,
    onSent: () => void,
) {
    const form = useForm<{
        day_type: DayType | '';
        employee_ids: number[];
        description: string;
        target: string;
        reason: string;
        start_date: string;
        start_time: string;
        end_time: string;
        result: string;
    }>({
        day_type: '',
        employee_ids: me ? [me.id] : [],
        description: '',
        target: '',
        reason: '',
        start_date: today,
        start_time: '',
        end_time: '',
        result: '',
    });
    const { data } = form;
    const dayType =
        data.day_type || suggestedDayType(me?.codes, data.start_date);

    return {
        form,
        dayType,
        ready:
            data.employee_ids.length > 0 &&
            data.description.trim().length >= 3 &&
            data.target.trim() !== '' &&
            data.reason.trim().length >= 3 &&
            data.start_date !== '' &&
            data.start_time !== '' &&
            data.end_time !== '',
        submit: (event: FormEvent) => {
            event.preventDefault();
            form.transform((values) => ({
                ...values,
                day_type: dayType,
                end_date: endDateOf(
                    values.start_date,
                    values.start_time,
                    values.end_time,
                ),
            }));
            form.post(lembur.store().url, {
                preserveScroll: true,
                onSuccess: () => {
                    form.reset();
                    onSent();
                },
            });
        },
        /** "Ajukan ulang": a rejected form to correct and send again. */
        fillFrom: (row: LemburRow) => {
            form.clearErrors();
            form.setData({
                day_type: row.day_type,
                employee_ids: row.employees.flatMap((e) => e.id ?? []),
                description: row.description,
                target: row.target,
                reason: row.reason,
                start_date: row.start_date,
                start_time: row.start_time,
                end_time: row.end_time,
                result: row.result ?? '',
            });
        },
    };
}

export function LemburForm({
    state,
    me,
    colleagues,
    signers,
    chips,
    compact,
}: {
    state: ReturnType<typeof useLemburForm>;
    me: Person;
    colleagues: Person[];
    signers: LemburSigners | null;
    /** The jenis pengajuan chips of the page, first in the form. */
    chips: ReactNode;
    /** Phone: the Kirim button is in the screen's own bar. */
    compact: boolean;
}) {
    const { form, dayType } = state;
    const { data } = form;
    // Also errors of values the form itself does not hold (jam selesai, penanda tangan).
    const errors = form.errors as Record<string, string | undefined>;
    const people = [me, ...colleagues];
    const chosen = data.employee_ids.flatMap(
        (id) => people.find((p) => p.id === id) ?? [],
    );
    const free = people.filter((p) => !data.employee_ids.includes(p.id));

    return (
        <form
            id="lembur-form"
            onSubmit={state.submit}
            className="flex flex-col gap-3 p-4 max-md:p-0"
        >
            {chips}
            <ChoiceChips
                options={Object.keys(DAY_TYPES)}
                labels={DAY_TYPES}
                value={dayType}
                onChange={(value) =>
                    value && form.setData('day_type', value as DayType)
                }
            />
            <InputError message={errors.day_type} />

            <div className="flex flex-col gap-1.5 text-[12px] text-muted-foreground">
                Karyawan yang ditugaskan
                {/* Chosen people and "Tambah" on one line where it fits. */}
                <div className="flex flex-wrap items-center gap-1.5">
                    {chosen.map((person) => (
                        <span
                            key={person.id}
                            className="flex min-h-10 min-w-0 items-center gap-1 rounded-md border border-border bg-muted/50 pr-1 pl-2.5 text-[13px] text-foreground"
                        >
                            <span className="min-w-0 break-words">
                                {person.name}
                            </span>
                            <button
                                type="button"
                                aria-label={`Hapus ${person.name}`}
                                className="flex size-8 shrink-0 items-center justify-center rounded text-muted-foreground hover:text-foreground"
                                onClick={() =>
                                    form.setData(
                                        'employee_ids',
                                        data.employee_ids.filter(
                                            (id) => id !== person.id,
                                        ),
                                    )
                                }
                            >
                                <X className="size-3.5" />
                            </button>
                        </span>
                    ))}
                    {free.length > 0 && chosen.length < MAX_EMPLOYEES && (
                        // Keyed on the choice so the trigger shows its placeholder again.
                        <Select
                            key={chosen.length}
                            onValueChange={(value) =>
                                form.setData('employee_ids', [
                                    ...data.employee_ids,
                                    Number(value),
                                ])
                            }
                        >
                            <SelectTrigger
                                className="h-10 w-full min-w-0 text-sm text-foreground md:w-60"
                                aria-label="Tambah karyawan"
                            >
                                <SelectValue placeholder="Tambah karyawan…" />
                            </SelectTrigger>
                            <SelectContent position="popper">
                                {free.map((person) => (
                                    <SelectItem
                                        key={person.id}
                                        value={String(person.id)}
                                    >
                                        {person.name}
                                        {person.regu
                                            ? ` · Regu ${person.regu}`
                                            : ''}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                </div>
                <InputError message={errors.employee_ids} />
            </div>

            <div className="grid grid-cols-1 gap-3 md:grid-cols-[1.6fr_1fr_1fr] [&>*]:min-w-0">
                <LemburText
                    label="Uraian pekerjaan yang dikerjakan"
                    value={data.description}
                    onChange={(value) => form.setData('description', value)}
                    error={errors.description}
                    maxLength={600}
                />
                <LemburText
                    label="Sasaran"
                    value={data.target}
                    onChange={(value) => form.setData('target', value)}
                    error={errors.target}
                    maxLength={150}
                    placeholder="Mis. Unit 3 / semua unit"
                />
                <LemburText
                    label="Alasan"
                    value={data.reason}
                    onChange={(value) => form.setData('reason', value)}
                    error={errors.reason}
                    maxLength={400}
                />
            </div>

            <div className="grid grid-cols-2 gap-3 md:max-w-xl md:grid-cols-3 [&>*]:min-w-0">
                <label className="flex flex-col gap-1 text-[12px] text-muted-foreground max-md:col-span-2">
                    Mulai tanggal
                    <Input
                        type="date"
                        value={data.start_date}
                        onChange={(e) =>
                            form.setData('start_date', e.target.value)
                        }
                    />
                    <InputError message={errors.start_date} />
                </label>
                <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                    Jam mulai
                    <Input
                        type="time"
                        value={data.start_time}
                        onChange={(e) =>
                            form.setData('start_time', e.target.value)
                        }
                    />
                    <InputError message={errors.start_time} />
                </label>
                <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                    Jam selesai
                    <Input
                        type="time"
                        value={data.end_time}
                        onChange={(e) =>
                            form.setData('end_time', e.target.value)
                        }
                    />
                    <InputError message={errors.end_time} />
                </label>
            </div>
            {data.start_date && data.start_time && data.end_time && (
                <p className="-mt-1 text-[12px] text-muted-foreground">
                    Selesai{' '}
                    <b className="font-semibold text-foreground">
                        {dateLabel(
                            endDateOf(
                                data.start_date,
                                data.start_time,
                                data.end_time,
                            ),
                        )}{' '}
                        jam {clock(data.end_time)}
                    </b>{' '}
                    ({hoursLabel(hoursOf(data.start_time, data.end_time))})
                </p>
            )}
            <InputError message={errors.ends_at ?? errors.end_date} />

            <LemburText
                label="Hasil pekerjaan (boleh diisi setelah lembur selesai)"
                value={data.result}
                onChange={(value) => form.setData('result', value)}
                error={errors.result}
                maxLength={400}
            />

            {signers && (
                <SignerPreview
                    signers={signers}
                    me={me}
                    assigned={data.employee_ids}
                />
            )}
            <InputError message={errors.signers} />

            {!compact && (
                <div className="flex justify-end">
                    <Button
                        type="submit"
                        disabled={form.processing || !state.ready}
                    >
                        <Send className="size-4" />
                        {form.processing ? 'Mengirim…' : 'Kirim Form Lembur'}
                    </Button>
                </div>
            )}
        </form>
    );
}

function LemburText({
    label,
    value,
    onChange,
    error,
    maxLength,
    placeholder,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    maxLength: number;
    placeholder?: string;
}) {
    return (
        <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
            {label}
            <Textarea
                value={value}
                onChange={(e) => onChange(e.target.value)}
                rows={2}
                maxLength={maxLength}
                placeholder={placeholder}
            />
            <InputError message={error} />
        </label>
    );
}

/** Who will sign, in order, and what is still missing in Data Pegawai. */
function SignerPreview({
    signers,
    me,
    assigned,
}: {
    signers: LemburSigners;
    me: Person;
    assigned: number[];
}) {
    const highest = signers.assigners.findLastIndex(
        (s) => s.id !== null && assigned.includes(s.id),
    );
    const candidates = signers.assigners
        .slice(highest + 1)
        .filter((s) => s.id !== null);
    const chain = [
        candidates.find((s) => s.id === me.id) ??
            candidates[0] ?? {
                ...signers.assigners[
                    highest < 0 ? 0 : signers.assigners.length - 1
                ],
                id: null,
                name: null,
            },
        signers.checker,
        signers.manager,
    ];
    const missing = [
        ...new Set(chain.filter((s) => s.id === null).map((s) => s.jabatan)),
    ];
    const noAccount = [
        ...new Set(
            chain.flatMap((s) =>
                s.id !== null && !s.has_account && s.name ? [s.name] : [],
            ),
        ),
    ];

    return (
        <div className="flex flex-col gap-1 border-t border-border pt-3 text-[12px] text-muted-foreground">
            <span>Ditandatangani berurutan</span>
            <ol className="flex flex-col gap-0.5 md:flex-row md:flex-wrap md:gap-x-5">
                {chain.map((signer, index) => (
                    <li key={index} className="text-foreground">
                        {index + 1}. {signer.name ?? '—'}{' '}
                        <span className="text-muted-foreground">
                            ({signer.jabatan})
                        </span>
                    </li>
                ))}
            </ol>
            {missing.length > 0 && (
                <p className="text-amber-700 dark:text-amber-300">
                    {missing.join(', ')} belum ada di Data Pegawai unit ini.
                    Form belum bisa dikirim sebelum dilengkapi pengelola.
                </p>
            )}
            {noAccount.length > 0 && (
                <p className="text-amber-700 dark:text-amber-300">
                    {noAccount.join(', ')} belum punya akun, jadi belum bisa
                    menandatangani.
                </p>
            )}
        </div>
    );
}

/** One SPKL on the Pengajuan Absensi page. */
export function LemburCard({
    row,
    onResubmit,
}: {
    row: LemburRow;
    onResubmit: (row: LemburRow) => void;
}) {
    return (
        <Card className="gap-2 p-3 py-3">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="flex min-w-0 items-start gap-2">
                    <span className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                        <AlarmClock className="size-4" />
                    </span>
                    <LemburTitle row={row} />
                </div>
                <StatusBadge tone={row.status_tone} wrap>
                    {row.status_label}
                </StatusBadge>
            </div>
            <LemburDetails row={row} />
            <SignerSteps steps={row.steps} />
            {row.rejection_reason && (
                <p className="rounded-md bg-muted/50 p-2 text-[12px] break-words text-muted-foreground">
                    Ditolak {row.rejected_by} — {row.rejection_reason}
                </p>
            )}
            <LemburActions row={row} onResubmit={onResubmit} />
        </Card>
    );
}

function LemburTitle({ row }: { row: LemburRow }) {
    return (
        <div className="min-w-0">
            <p className="text-[14px] font-semibold break-words text-foreground">
                Lembur · {row.employees.map((e) => e.name).join(', ')}
            </p>
            <p className="text-[12px] text-muted-foreground">
                {periodLabel(row)}
            </p>
            <p className="text-[12px] text-muted-foreground">
                SPKL {row.number} · {row.day_type_label}
            </p>
        </div>
    );
}

function LemburDetails({ row }: { row: LemburRow }) {
    const facts: [string, string | null][] = [
        ['Uraian', row.description],
        ['Sasaran', row.target],
        ['Alasan', row.reason],
        ['Hasil', row.result],
    ];

    return (
        <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-0.5 text-[13px]">
            {facts.map(
                ([label, value]) =>
                    value && (
                        <div key={label} className="contents">
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd className="min-w-0 break-words whitespace-pre-line text-foreground">
                                {value}
                            </dd>
                        </div>
                    ),
            )}
        </dl>
    );
}

/** The buttons of an SPKL with their dialogs, on the page and in the inbox. */
function LemburActions({
    row,
    onResubmit,
    className,
}: {
    row: LemburRow;
    onResubmit?: (row: LemburRow) => void;
    className?: string;
}) {
    const [decision, setDecision] = useState<'sign' | 'reject' | null>(null);
    const [result, setResult] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const cancel = async () => {
        if (
            await confirmAction({
                title: 'Batalkan form lembur?',
                description: `SPKL ${row.number} tidak diteruskan ke penanda tangan.`,
                confirmLabel: 'Batalkan form',
                cancelLabel: 'Kembali',
                destructive: true,
            })
        ) {
            router.post(
                lembur.cancel(row.id).url,
                {},
                { preserveScroll: true },
            );
        }
    };

    const saveResult = () =>
        router.post(
            lembur.result(row.id).url,
            { result },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onSuccess: () => setResult(null),
                onError: (errors) => setError(firstError(errors)),
                onFinish: () => setProcessing(false),
            },
        );

    return (
        <>
            <div
                className={cn(
                    'flex flex-wrap items-center justify-end gap-2 pt-1',
                    className,
                )}
            >
                <Button size="sm" variant="outline" asChild>
                    <a href={row.pdf_url} target="_blank" rel="noreferrer">
                        <FileText className="size-4" /> Lihat Form
                    </a>
                </Button>
                {row.can.cancel && (
                    <Button size="sm" variant="ghost" onClick={cancel}>
                        <Undo2 className="size-4" /> Batalkan
                    </Button>
                )}
                {row.can.resubmit && onResubmit && (
                    <Button size="sm" onClick={() => onResubmit(row)}>
                        <RotateCcw className="size-4" /> Ajukan ulang
                    </Button>
                )}
                {row.can.fill_result && (
                    <Button
                        size="sm"
                        variant={
                            row.status === 'menunggu_hasil'
                                ? 'default'
                                : 'outline'
                        }
                        onClick={() => {
                            setError(null);
                            setResult(row.result ?? '');
                        }}
                    >
                        <PenLine className="size-4" />
                        {row.result ? 'Ubah Hasil' : 'Isi Hasil'}
                    </Button>
                )}
                {row.can.sign && (
                    <>
                        <Button
                            size="sm"
                            variant="outline"
                            className="text-red-700 hover:text-red-800"
                            onClick={() => setDecision('reject')}
                        >
                            <XCircle className="size-4" /> Tolak
                        </Button>
                        <Button size="sm" onClick={() => setDecision('sign')}>
                            <CheckCircle2 className="size-4" /> {row.sign_label}
                        </Button>
                    </>
                )}
            </div>

            {decision && (
                <DecisionDialog
                    open
                    reject={decision === 'reject'}
                    minLength={3}
                    title={
                        decision === 'reject'
                            ? 'Tolak form lembur'
                            : 'Tanda tangani form lembur'
                    }
                    confirmLabel={
                        decision === 'reject'
                            ? 'Tolak'
                            : (row.sign_label ?? 'Setujui')
                    }
                    description={`SPKL ${row.number}, ${row.employees.map((e) => e.name).join(', ')}, ${periodLabel(row)}. ${
                        decision === 'reject'
                            ? 'Tulis alasan penolakan.'
                            : row.has_signature
                              ? 'Tanda tangan digital Anda dari Data Pegawai dicetak di form.'
                              : 'Tanda tangan digital Anda belum ada. Tambahkan di Profil & Pengaturan agar gambarnya tercetak; sebelum itu tertulis "Disetujui secara digital".'
                    }`}
                    onClose={() => setDecision(null)}
                    onSubmit={(note, done, fail) =>
                        router.post(
                            (decision === 'reject'
                                ? lembur.reject(row.id)
                                : lembur.approve(row.id)
                            ).url,
                            { note: note || null },
                            {
                                preserveScroll: true,
                                onSuccess: () => done(),
                                onError: (errors) => fail(firstError(errors)),
                            },
                        )
                    }
                />
            )}

            <Dialog
                open={result !== null}
                onOpenChange={(open) => !open && setResult(null)}
            >
                <DialogContent>
                    <DialogTitle>Hasil pekerjaan</DialogTitle>
                    <DialogDescription>
                        SPKL {row.number}. Team Leader memeriksa hasil ini
                        sebelum menandatangani form.
                    </DialogDescription>
                    <Textarea
                        value={result ?? ''}
                        onChange={(e) => setResult(e.target.value)}
                        rows={4}
                        maxLength={400}
                        aria-label="Hasil pekerjaan"
                    />
                    <InputError message={error ?? undefined} />
                    <DialogFooter className="gap-2">
                        <Button
                            variant="outline"
                            onClick={() => setResult(null)}
                        >
                            Batal
                        </Button>
                        <Button
                            onClick={saveResult}
                            disabled={
                                processing || (result ?? '').trim().length < 3
                            }
                        >
                            Simpan
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

/** The SPKL waiting for the user's signature (Persetujuan, dashboard, beranda Manager UL). */
export function OvertimeQueue({ items }: { items: LemburRow[] }) {
    if (items.length === 0) {
        return (
            <p className="px-4 py-6 text-center text-[13px] text-muted-foreground">
                Tidak ada form lembur yang menunggu tanda tangan Anda.
            </p>
        );
    }

    return (
        <ul className="divide-y divide-border">
            {items.map((row) => (
                <li key={row.id} className="flex flex-col gap-2 px-4 py-3">
                    <LemburTitle row={row} />
                    <p className="text-[12px] text-muted-foreground">
                        {row.unit}
                        {row.made_by && ` · dibuat ${row.made_by}`}
                    </p>
                    <LemburDetails row={row} />
                    <div className="flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between">
                        <SignerSteps steps={row.steps} />
                        <LemburActions row={row} className="shrink-0 pt-0" />
                    </div>
                </li>
            ))}
        </ul>
    );
}
