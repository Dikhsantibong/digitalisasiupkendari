import { Head, router } from '@inertiajs/react';
import {
    AlertTriangle,
    Check,
    CheckCircle2,
    Clock,
    Wrench,
} from 'lucide-react';
import { useState } from 'react';
import { ExportActions } from '@/components/export-actions';
import { OperasiSelect } from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import flmOperasi from '@/routes/har/flm-operasi';
import type { IdName } from '@/types';

type Status = 'open' | 'close' | 'semua';

type Row = {
    id: number;
    periode: string;
    tanggal: string | null;
    mesin: string | null;
    masalah: string | null;
    kondisi_awal: string[];
    kondisi_akhir: string | null;
    catatan: string | null;
    status: 'open' | 'close';
    kategori?: 'rutin' | 'non_rutin';
    from_patrol?: boolean;
    reporter_name: string | null;
    reporter_shift: string | null;
    closed_by_name: string | null;
    closed_at: string | null;
    open_days: number | null;
    foto_awal_url: string | null;
};

type Props = {
    filters: { unit_id: number; status: Status };
    /** `kondisi_awal`: the Tindakan labels (columns of the desktop sheet). */
    options: { units: IdName[]; kondisi_awal?: string[] };
    rows: Row[];
    counts: { open: number; overdue: number };
    remind_after_days: number;
    can_close: boolean;
};

/** Same spreadsheet look as Operasi → Monitoring FLM (user, 2026-12-05). */
const th = 'border border-slate-400 p-1';
const td = 'border border-border';

const STATUS_LABELS: Record<Status, string> = {
    open: 'FLM Open',
    close: 'FLM Close',
    semua: 'Semua FLM',
};

const formatDate = (date: string | null) => {
    if (!date) {
        return '—';
    }

    const [year, month, day] = date.split('-').map(Number);

    return new Date(year, month - 1, day).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
};

/**
 * FLM dari Operator (Pemeliharaan): the operators' Monitoring FLM findings with
 * who reported them (name & shift) and how long they stay open; Pemeliharaan
 * closes an open finding. Open findings past the limit are reminded daily.
 */
export default function FlmOperasiPage({
    filters,
    options,
    rows,
    counts,
    remind_after_days,
    can_close,
}: Props) {
    const [closing, setClosing] = useState<Row | null>(null);
    const [kondisiAkhir, setKondisiAkhir] = useState('');
    const [catatan, setCatatan] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    const visit = (patch: Partial<Props['filters']>) =>
        router.get(
            flmOperasi.index().url,
            { ...filters, ...patch },
            { preserveScroll: true, replace: true },
        );

    const openClose = (row: Row) => {
        setClosing(row);
        setKondisiAkhir(row.kondisi_akhir ?? '');
        setCatatan('');
        setErrors({});
    };

    const submitClose = () => {
        if (!closing) {
            return;
        }

        setSaving(true);
        router.post(
            flmOperasi.close(closing.id).url,
            { kondisi_akhir: kondisiAkhir, catatan },
            {
                preserveScroll: true,
                onSuccess: () => setClosing(null),
                onError: (errs) => setErrors(errs),
                onFinish: () => setSaving(false),
            },
        );
    };

    const overdue = (row: Row) =>
        row.status === 'open' && (row.open_days ?? 0) >= remind_after_days;

    const unitName =
        options.units.find((u) => u.id === filters.unit_id)?.name ?? '';
    // Tindakan columns: the known labels plus any other stored value.
    const tindakan = [
        ...(options.kondisi_awal ?? []),
        ...rows
            .flatMap((row) => row.kondisi_awal)
            .filter(
                (label, i, all) =>
                    !(options.kondisi_awal ?? []).includes(label) &&
                    all.indexOf(label) === i,
            ),
    ];

    return (
        <>
            <Head title="FLM dari Operator" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="FLM dari Operator"
                    description={`Temuan Monitoring FLM yang diinput operator (nama & shift pelapor). Tutup FLM yang masih open setelah ditangani; FLM yang open ${remind_after_days} hari atau lebih diingatkan setiap hari.`}
                />

                <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                    {options.units.length > 1 && (
                        <OperasiSelect
                            label="Unit"
                            value={String(filters.unit_id)}
                            onChange={(value) =>
                                visit({ unit_id: Number(value) })
                            }
                            options={options.units.map((u) => ({
                                value: String(u.id),
                                label: u.name,
                            }))}
                        />
                    )}
                    <div
                        className="flex gap-1.5"
                        role="tablist"
                        aria-label="Status FLM"
                    >
                        {(['open', 'close', 'semua'] as const).map((status) => (
                            <Button
                                key={status}
                                size="sm"
                                variant={
                                    filters.status === status
                                        ? 'default'
                                        : 'outline'
                                }
                                onClick={() => visit({ status })}
                                role="tab"
                                aria-selected={filters.status === status}
                            >
                                {status === 'open'
                                    ? `Open (${counts.open})`
                                    : status === 'close'
                                      ? 'Close'
                                      : 'Semua'}
                            </Button>
                        ))}
                    </div>
                    {counts.overdue > 0 && (
                        <span className="flex items-center gap-1.5 rounded-md bg-amber-500/10 px-2.5 py-1.5 text-[12.5px] font-medium text-amber-700 dark:text-amber-300">
                            <AlertTriangle className="size-4" />
                            {counts.overdue} FLM open ≥ {remind_after_days} hari
                        </span>
                    )}
                    <ExportActions
                        pdfUrl={flmOperasi.pdf({ query: filters }).url}
                        name="FLM dari Operator"
                    />
                </div>

                {rows.length === 0 ? (
                    <div className="rounded-md border border-dashed border-border p-8 text-center text-sm text-muted-foreground">
                        {filters.status === 'open'
                            ? 'Tidak ada FLM yang masih open.'
                            : 'Belum ada data FLM.'}
                    </div>
                ) : (
                    <>
                        {/* Phone: cards */}
                        <div className="flex flex-col gap-2 md:hidden">
                            {rows.map((row) => (
                                <div
                                    key={row.id}
                                    className={cn(
                                        'flex flex-col gap-2 rounded-lg border p-3',
                                        overdue(row)
                                            ? 'border-amber-500/50 bg-amber-500/5'
                                            : 'border-border bg-card',
                                    )}
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <p className="font-semibold">
                                                {row.mesin || '—'}
                                                {row.kategori ===
                                                    'non_rutin' && (
                                                    <span className="ml-1.5 rounded bg-sky-500/10 px-1.5 py-0.5 text-[10px] font-semibold text-sky-700 dark:text-sky-300">
                                                        Non Rutin
                                                    </span>
                                                )}
                                            </p>
                                            <p className="text-[13px]">
                                                {row.masalah || '—'}
                                            </p>
                                        </div>
                                        <StatusBadge
                                            row={row}
                                            late={overdue(row)}
                                        />
                                    </div>
                                    <p className="text-[12px] text-muted-foreground">
                                        {formatDate(row.tanggal)} · Dilaporkan{' '}
                                        {row.reporter_name ?? '—'}
                                        {row.reporter_shift
                                            ? ` (${row.reporter_shift})`
                                            : ''}
                                    </p>
                                    {row.status === 'close' && (
                                        <p className="text-[12px] text-emerald-700 dark:text-emerald-400">
                                            Ditutup {row.closed_by_name ?? '—'}{' '}
                                            · {row.closed_at ?? ''} —{' '}
                                            {row.kondisi_akhir}
                                        </p>
                                    )}
                                    {can_close && row.status === 'open' && (
                                        <Button
                                            size="sm"
                                            onClick={() => openClose(row)}
                                        >
                                            <CheckCircle2 className="size-4" />{' '}
                                            Close FLM
                                        </Button>
                                    )}
                                </div>
                            ))}
                        </div>

                        {/* Desktop: kop & sheet, styled like Operasi → Monitoring FLM */}
                        <div className="hidden grid-cols-[140px_1fr_140px] items-center gap-3 rounded-md border border-border bg-muted/10 p-4 md:grid">
                            <img
                                src="/logo/sidebar-logo.png"
                                alt="PLN Nusantara Power"
                                className="h-11 w-auto rounded-sm bg-white object-contain p-0.5"
                                onError={(e) => {
                                    (e.target as HTMLElement).style.display =
                                        'none';
                                }}
                            />
                            <div className="text-center">
                                <div className="text-xs font-semibold text-muted-foreground uppercase">
                                    Jasa Pendukung Teknis 6 SITE
                                </div>
                                <div className="text-xs font-semibold text-muted-foreground uppercase">
                                    Laporan Project {unitName}
                                </div>
                                <div className="text-base font-bold text-foreground uppercase">
                                    FLM dari Operator
                                </div>
                                <div className="mt-1 text-xs font-semibold text-primary uppercase">
                                    {STATUS_LABELS[filters.status]} ·{' '}
                                    {rows.length} temuan
                                </div>
                            </div>
                            <img
                                src="/logo/mkp.jpg"
                                alt="Mitra Karya Prima"
                                className="ml-auto h-11 w-auto rounded-sm bg-white object-contain p-0.5"
                                onError={(e) => {
                                    (e.target as HTMLElement).style.display =
                                        'none';
                                }}
                            />
                        </div>

                        <div className="hidden overflow-x-auto bg-card md:block">
                            <table className="excel-sheet w-full min-w-[1300px] border-collapse text-xs">
                                <thead className="bg-[#9dd9f3] text-center text-[11px] font-semibold text-slate-900">
                                    <tr>
                                        <th
                                            rowSpan={2}
                                            className={`${th} w-10`}
                                        >
                                            No
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={`${th} min-w-40`}
                                        >
                                            Mesin / Peralatan
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={`${th} w-28`}
                                        >
                                            Tanggal
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={`${th} min-w-52`}
                                        >
                                            Masalah Awal yg ditemukan
                                        </th>
                                        {tindakan.length > 0 && (
                                            <th
                                                colSpan={tindakan.length}
                                                className={th}
                                            >
                                                Tindakan
                                            </th>
                                        )}
                                        <th colSpan={2} className={th}>
                                            Dilaporkan
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={`${th} w-32`}
                                        >
                                            Status
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={`${th} min-w-44`}
                                        >
                                            Kondisi Akhir / Ditutup
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={`${th} w-16`}
                                        >
                                            Eviden
                                        </th>
                                        {can_close && (
                                            <th
                                                rowSpan={2}
                                                className={`${th} w-24`}
                                            >
                                                Aksi
                                            </th>
                                        )}
                                    </tr>
                                    <tr>
                                        {tindakan.map((label) => (
                                            <th
                                                key={label}
                                                className={`${th} w-20 text-[10px]`}
                                            >
                                                {label}
                                            </th>
                                        ))}
                                        <th
                                            className={`${th} min-w-28 text-[10px]`}
                                        >
                                            Nama
                                        </th>
                                        <th
                                            className={`${th} w-20 text-[10px]`}
                                        >
                                            Shift
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((row, index) => (
                                        <tr
                                            key={row.id}
                                            className={cn(
                                                'align-top hover:bg-muted/30',
                                                overdue(row) &&
                                                    'bg-amber-500/5',
                                            )}
                                        >
                                            <td
                                                className={`${td} p-1 text-center`}
                                            >
                                                <div className="flex flex-col items-center gap-0.5">
                                                    <span>{index + 1}</span>
                                                    {row.kategori ===
                                                        'non_rutin' && (
                                                        <span className="rounded bg-sky-500/10 px-1 py-0.5 text-[9.5px] font-semibold text-sky-700 dark:text-sky-300">
                                                            Non Rutin
                                                        </span>
                                                    )}
                                                </div>
                                            </td>
                                            <td
                                                className={`${td} px-1.5 py-1.5 font-medium`}
                                            >
                                                {row.mesin || '—'}
                                            </td>
                                            <td
                                                className={`${td} px-1.5 py-1.5 text-center whitespace-nowrap`}
                                            >
                                                {formatDate(row.tanggal)}
                                            </td>
                                            <td
                                                className={`${td} px-1.5 py-1.5 leading-snug`}
                                            >
                                                {row.masalah || '—'}
                                            </td>
                                            {tindakan.map((label) => (
                                                <td
                                                    key={label}
                                                    className={`${td} p-1 text-center`}
                                                >
                                                    {row.kondisi_awal.includes(
                                                        label,
                                                    ) && (
                                                        <Check
                                                            className="mx-auto size-4 text-emerald-600"
                                                            aria-label={label}
                                                        />
                                                    )}
                                                </td>
                                            ))}
                                            <td
                                                className={`${td} px-1.5 py-1.5`}
                                            >
                                                {row.reporter_name ?? '—'}
                                            </td>
                                            <td
                                                className={`${td} px-1.5 py-1.5 text-center whitespace-nowrap`}
                                            >
                                                {row.reporter_shift ?? '—'}
                                            </td>
                                            <td
                                                className={`${td} p-1 text-center`}
                                            >
                                                <StatusBadge
                                                    row={row}
                                                    late={overdue(row)}
                                                />
                                            </td>
                                            <td
                                                className={`${td} px-1.5 py-1.5 leading-snug`}
                                            >
                                                {row.status === 'close' ? (
                                                    <>
                                                        {row.kondisi_akhir ||
                                                            '—'}
                                                        <span className="block text-[11px] text-muted-foreground">
                                                            {row.closed_by_name ??
                                                                '—'}{' '}
                                                            ·{' '}
                                                            {row.closed_at ??
                                                                ''}
                                                        </span>
                                                    </>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        —
                                                    </span>
                                                )}
                                            </td>
                                            <td
                                                className={`${td} p-1 text-center`}
                                            >
                                                {row.foto_awal_url ? (
                                                    <a
                                                        href={row.foto_awal_url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        title="Foto awal"
                                                        className="inline-block"
                                                    >
                                                        <img
                                                            src={
                                                                row.foto_awal_url
                                                            }
                                                            alt={`Foto awal ${row.mesin ?? ''}`}
                                                            className="size-10 rounded border border-border object-cover"
                                                        />
                                                    </a>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        —
                                                    </span>
                                                )}
                                            </td>
                                            {can_close && (
                                                <td
                                                    className={`${td} p-1 text-center`}
                                                >
                                                    {row.status === 'open' && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            className="h-7 gap-1 px-2 text-xs"
                                                            onClick={() =>
                                                                openClose(row)
                                                            }
                                                        >
                                                            <CheckCircle2 className="size-3.5" />
                                                            Close
                                                        </Button>
                                                    )}
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </>
                )}
            </div>

            <Dialog
                open={closing !== null}
                onOpenChange={(open) => !open && setClosing(null)}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogTitle>Close FLM</DialogTitle>
                    {closing && (
                        <div className="flex flex-col gap-3">
                            <p className="text-[13px] text-muted-foreground">
                                <span className="font-medium text-foreground">
                                    {closing.mesin}
                                </span>{' '}
                                — {closing.masalah}
                                <br />
                                Dilaporkan {closing.reporter_name ?? '—'}
                                {closing.reporter_shift
                                    ? ` (${closing.reporter_shift})`
                                    : ''}{' '}
                                · {formatDate(closing.tanggal)}
                            </p>
                            <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                                Kondisi akhir (hasil penanganan)
                                <Input
                                    value={kondisiAkhir}
                                    onChange={(e) =>
                                        setKondisiAkhir(e.target.value)
                                    }
                                    placeholder="mis. Sudah dikencangkan, normal"
                                />
                                {errors.kondisi_akhir && (
                                    <span className="text-destructive">
                                        {errors.kondisi_akhir}
                                    </span>
                                )}
                            </label>
                            <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                                Catatan (opsional)
                                <Textarea
                                    value={catatan}
                                    onChange={(e) => setCatatan(e.target.value)}
                                    rows={2}
                                />
                            </label>
                            <div className="flex justify-end gap-2">
                                <Button
                                    variant="secondary"
                                    onClick={() => setClosing(null)}
                                >
                                    Batal
                                </Button>
                                <Button
                                    onClick={submitClose}
                                    disabled={
                                        saving || kondisiAkhir.trim() === ''
                                    }
                                >
                                    <Wrench className="size-4" />{' '}
                                    {saving ? 'Menyimpan…' : 'Close FLM'}
                                </Button>
                            </div>
                        </div>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}

function StatusBadge({ row, late }: { row: Row; late: boolean }) {
    if (row.status === 'close') {
        return (
            <span className="rounded-full bg-emerald-600/10 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-400">
                CLOSE
            </span>
        );
    }

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold whitespace-nowrap',
                late
                    ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300'
                    : 'bg-rose-500/10 text-rose-700 dark:text-rose-300',
            )}
        >
            <Clock className="size-3" />
            OPEN{row.open_days !== null ? ` · ${row.open_days} hari` : ''}
        </span>
    );
}

FlmOperasiPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'FLM dari Operator', href: flmOperasi.index() },
    ],
};
