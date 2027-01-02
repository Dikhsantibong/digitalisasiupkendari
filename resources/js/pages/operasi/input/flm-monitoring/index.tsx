import { Head, router } from '@inertiajs/react';
import { Download, FileSpreadsheet, Plus, Save, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { ChoiceChips } from '@/components/mobile/choice-chips';
import {
    EntryBadge,
    MobileEntryCard,
    MobileEntryList,
    MobileFormScreen,
} from '@/components/mobile/entry-flow';
import { EvidencePhotoField } from '@/components/operasi/evidence-photo-field';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { PdmCellSelect } from '@/components/pdm/cell-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useEvidenceRequired } from '@/hooks/use-evidence-required';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { usePermissions } from '@/hooks/use-permissions';
import { confirmDelete, confirmDiscard } from '@/lib/confirm-dialog';
import {
    downloadFlmMonitoringWorkbook,
    FLM_PHOTOS,
} from '@/lib/operasi-flm-excel';
import type { FlmMonitoringRow } from '@/lib/operasi-flm-excel';
import { REQUIRED_MARK } from '@/lib/required-mark';
import { dashboard } from '@/routes';
import operasiInput from '@/routes/operasi/input';
import flmMonitoring from '@/routes/operasi/input/flm-monitoring';
import type { IdName } from '@/types';

type Filters = { unit_id: number; month: number; year: number };

type Props = {
    unit: IdName;
    filters: Filters;
    options: {
        units: IdName[];
        years: number[];
        kondisi_awal: Record<string, string>;
    };
    rows: FlmMonitoringRow[];
    has_saved: boolean;
    can_write: boolean;
    /** The day a to-do link opened (?tanggal), e.g. a missed FLM task on the Beranda. */
    focus_date?: string | null;
};

const cellInput =
    'h-8 rounded-none border-0 bg-transparent px-1 text-xs shadow-none focus-visible:border-0 focus-visible:ring-0 focus:bg-yellow-50 dark:focus:bg-yellow-950/40';
/** Sentences in a cell: a textarea that grows with its text. */
const cellText =
    'min-h-8 resize-none rounded-none border-0 bg-transparent px-1.5 py-1.5 text-xs leading-snug shadow-none [field-sizing:content] focus-visible:border-0 focus-visible:ring-0 focus:bg-yellow-50 md:text-xs dark:focus:bg-yellow-950/40';
const th = 'border border-slate-400 p-1';
const td = 'border border-border';

const blankRow = (no: number): FlmMonitoringRow => ({
    no_urut: no,
    mesin: '',
    tanggal: null,
    jam: null,
    masalah: '',
    kondisi_awal: [],
    kondisi_akhir: '',
    foto_awal: null,
    foto_awal_url: null,
    foto_akhir: null,
    foto_akhir_url: null,
    catatan: '',
    status: 'open',
});

type PhotoColumn = (typeof FLM_PHOTOS)[number][0];

/** No mesin, tanggal, masalah or photo: not a finding. */
const isBlankRow = (row: FlmMonitoringRow) =>
    row.mesin.trim() === '' &&
    !row.tanggal &&
    row.masalah.trim() === '' &&
    FLM_PHOTOS.every(
        ([column]) =>
            !row[column] && !row[`${column}_url`] && !row[`${column}_file`],
    );

/**
 * A to-do link's day (user, 2026-12-22): open that day's finding, or a new
 * finding already dated that day (marked `prefilled` until the user edits it,
 * so an untouched one is never saved).
 */
const openOnDate = (
    rows: FlmMonitoringRow[],
    date: string | null | undefined,
    canWrite: boolean,
): { rows: FlmMonitoringRow[]; open: number | null } => {
    if (!date) {
        return { rows, open: null };
    }

    const existing = rows.findIndex((r) => r.tanggal?.slice(0, 10) === date);

    if (existing >= 0 || !canWrite) {
        return { rows, open: existing >= 0 ? existing : null };
    }

    const blank = rows.findIndex((r) => isBlankRow(r) && !r.uid);

    if (blank >= 0) {
        return {
            rows: rows.map((r, i) =>
                i === blank ? { ...r, tanggal: date, prefilled: true } : r,
            ),
            open: blank,
        };
    }

    return {
        rows: [
            ...rows,
            { ...blankRow(rows.length + 1), tanggal: date, prefilled: true },
        ],
        open: rows.length,
    };
};

/** "20 Agustus 2026". */
const formatDate = (date: string) => {
    const [year, month, day] = date.split('-').map(Number);

    return `${day} ${OPERASI_MONTHS[month - 1]} ${year}`;
};

/**
 * Input Operasi "Monitoring FLM": first line maintenance findings per unit &
 * month with the kondisi awal actions, kondisi akhir, catatan, status and an
 * eviden photo of the kondisi awal and of the kondisi akhir.
 */
export default function OperasiFlmMonitoringInput({
    unit,
    filters,
    options,
    rows: initialRows,
    has_saved,
    can_write,
    focus_date,
}: Props) {
    const [opened] = useState(() =>
        openOnDate(initialRows, focus_date, can_write),
    );
    const [rows, setRows] = useState<FlmMonitoringRow[]>(opened.rows);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const [exporting, setExporting] = useState(false);
    const [openRow, setOpenRow] = useState<number | null>(
        opened.open ?? (has_saved ? null : 0),
    );
    const compact = useCompactLayout();
    const photoRequired: Record<PhotoColumn, boolean> = {
        foto_awal: useEvidenceRequired('operasi-flm-awal'),
        foto_akhir: useEvidenceRequired('operasi-flm-akhir'),
    };
    /** The kondisi awal photo always, the kondisi akhir one once closed (user, 2026-12-28). */
    const needsPhoto = (row: FlmMonitoringRow, column: PhotoColumn) =>
        photoRequired[column] &&
        (column === 'foto_awal' || row.status === 'close');
    const { can } = usePermissions();

    // Desktop: the row a to-do link opened is scrolled into view (the phone opens its form instead).
    useEffect(() => {
        if (compact || opened.open === null) {
            return;
        }

        document
            .querySelector(`[data-flm-row="${opened.open}"]`)
            ?.scrollIntoView({ block: 'center' });
    }, [compact, opened.open]);

    const kondisi = Object.entries(options.kondisi_awal);
    const periodLabel = `${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`;
    const query = {
        unit_id: filters.unit_id,
        month: filters.month,
        year: filters.year,
    };

    const visit = async (patch: Partial<Filters>) => {
        if (dirty && !(await confirmDiscard())) {
            return;
        }

        router.get(
            flmMonitoring.index().url,
            { ...filters, ...patch },
            { preserveScroll: true },
        );
    };

    const update = (index: number, patch: Partial<FlmMonitoringRow>) => {
        setRows((current) =>
            current.map((row, i) =>
                i === index ? { ...row, ...patch, prefilled: false } : row,
            ),
        );
        setDirty(true);
    };

    /** A new photo replaces the saved one; removing clears both. */
    const pickPhoto = (index: number, column: PhotoColumn, file: File) =>
        update(index, { [`${column}_file`]: file });
    const removePhoto = (index: number, column: PhotoColumn) =>
        update(index, {
            [column]: null,
            [`${column}_url`]: null,
            [`${column}_file`]: null,
        });

    const toggleKondisi = (index: number, key: string, checked: boolean) => {
        const list = rows[index].kondisi_awal;
        update(index, {
            kondisi_awal: checked
                ? [...list, key]
                : list.filter((k) => k !== key),
        });
    };

    const renumber = (list: FlmMonitoringRow[]) =>
        list.map((row, i) => ({ ...row, no_urut: i + 1 }));

    const save = (onSaved?: () => void) => {
        setSaving(true);
        router.post(
            flmMonitoring.store().url,
            {
                ...query,
                rows: rows
                    .filter((row) => !row.prefilled)
                    .map(
                        ({
                            uid,
                            mesin,
                            tanggal,
                            jam,
                            masalah,
                            kondisi_awal,
                            kondisi_akhir,
                            catatan,
                            status,
                            kategori,
                            foto_awal,
                            foto_akhir,
                            foto_awal_file,
                            foto_akhir_file,
                        }) => ({
                            uid: uid ?? null,
                            mesin,
                            tanggal,
                            jam: jam ?? null,
                            masalah,
                            kondisi_awal,
                            kondisi_akhir,
                            catatan,
                            status,
                            kategori: kategori ?? 'rutin',
                            // The saved photo path is kept; a chosen file is uploaded (the request becomes multipart).
                            foto_awal: foto_awal ?? null,
                            foto_akhir: foto_akhir ?? null,
                            ...(foto_awal_file ? { foto_awal_file } : {}),
                            ...(foto_akhir_file ? { foto_akhir_file } : {}),
                        }),
                    ),
            },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    // Take the saved rows (with the stored photo paths & URLs) back from the server.
                    setRows((page.props as unknown as Props).rows);
                    setDirty(false);
                    onSaved?.();
                },
                // A refused save (e.g. a photo the server cannot take) says why; the open form stays (user, 2026-12-10).
                onError: (errors) => {
                    const [key, message] = Object.entries(errors)[0] ?? [];
                    const row = key?.match(/^rows\.(\d+)\./);

                    toast.error(
                        // The foto eviden message already names its temuan.
                        row && !/\.foto_(awal|akhir)$/.test(key)
                            ? `Temuan #${Number(row[1]) + 1}: ${message}`
                            : (message ?? 'Gagal menyimpan Monitoring FLM.'),
                    );
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    const exportExcel = async () => {
        setExporting(true);

        try {
            await downloadFlmMonitoringWorkbook(
                unit.name,
                periodLabel,
                options.kondisi_awal,
                rows.filter((row) => !row.prefilled),
                formatDate,
                `Monitoring_FLM_${unit.name.replace(/\s+/g, '_')}_${filters.month}_${filters.year}.xlsx`,
            );
        } catch {
            toast.error('Gagal membuat file Excel.');
        } finally {
            setExporting(false);
        }
    };

    if (compact) {
        // Phone (user, 2026-11-26): the month's findings as cards; Tambah or a card opens its form on its own screen.
        // A finding with only a photo is kept too (the server keeps it), so its photo is never dropped.
        // A finding only dated by a to-do link and untouched counts as empty too.
        const isBlank = (row: FlmMonitoringRow) =>
            isBlankRow(row) || row.prefilled === true;
        const listed = rows
            .map((row, index) => ({ row, index }))
            .filter(({ row, index }) => !isBlank(row) || index === openRow);
        const index = openRow;
        const row = index === null ? null : rows[index];
        const closeForm = () => {
            // A new finding left empty is not kept.
            if (
                index !== null &&
                rows[index] &&
                isBlank(rows[index]) &&
                !rows[index].uid
            ) {
                setRows((current) =>
                    renumber(current.filter((_, i) => i !== index)),
                );
            }

            setOpenRow(null);
        };

        return (
            <>
                <Head title="Monitoring FLM" />
                <MobileEntryList
                    heading={`Temuan FLM ${periodLabel}`}
                    count={listed.filter(({ row }) => !isBlank(row)).length}
                    empty={`Belum ada temuan FLM ${periodLabel}. Tekan Tambah untuk mengisi.`}
                    canWrite={can_write}
                    onAdd={() => {
                        const blank = rows.findIndex(
                            (r) => isBlank(r) && !r.uid,
                        );

                        if (blank >= 0) {
                            setOpenRow(blank);
                        } else {
                            setRows((current) => [
                                ...current,
                                blankRow(current.length + 1),
                            ]);
                            setOpenRow(rows.length);
                        }
                    }}
                    onSave={() => save()}
                    saving={saving}
                    dirty={dirty}
                >
                    {listed
                        .filter(({ row }) => !isBlank(row))
                        .map(({ row, index }) => (
                            <MobileEntryCard
                                key={index}
                                leading={row.no_urut}
                                title={row.mesin || 'Temuan FLM'}
                                subtitle={row.masalah || undefined}
                                badge={
                                    <div className="flex items-center gap-1">
                                        {row.kategori === 'non_rutin' && (
                                            <EntryBadge tone="open">
                                                Non Rutin
                                            </EntryBadge>
                                        )}
                                        <EntryBadge
                                            tone={
                                                row.status === 'close'
                                                    ? 'done'
                                                    : 'open'
                                            }
                                        >
                                            {row.status}
                                        </EntryBadge>
                                    </div>
                                }
                                meta={[
                                    [
                                        'Tanggal',
                                        row.tanggal
                                            ? formatDate(row.tanggal)
                                            : '',
                                    ],
                                    ['Kondisi akhir', row.kondisi_akhir],
                                ]}
                                onClick={() => setOpenRow(index)}
                            />
                        ))}
                </MobileEntryList>

                {index !== null && row && (
                    <MobileFormScreen
                        title={
                            row.uid || !isBlank(row)
                                ? `Temuan #${row.no_urut}`
                                : 'Temuan FLM baru'
                        }
                        subtitle={`Monitoring FLM · ${periodLabel}`}
                        onBack={closeForm}
                        canWrite={can_write}
                        onSave={() => save(() => setOpenRow(null))}
                        saving={saving}
                        saveDisabled={isBlank(row)}
                        onDelete={async () => {
                            if (
                                !(await confirmDelete(
                                    'Hapus temuan ini?',
                                    'Tekan Simpan untuk menyimpan perubahan.',
                                ))
                            ) {
                                return;
                            }

                            setRows((current) =>
                                renumber(current.filter((_, i) => i !== index)),
                            );
                            setOpenRow(null);
                            setDirty(true);
                        }}
                        deleteLabel="Hapus temuan ini"
                    >
                        <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                            Mesin / Peralatan
                            <Input
                                value={row.mesin}
                                onChange={(e) =>
                                    update(index, { mesin: e.target.value })
                                }
                                placeholder="Fuel Transfer Pump"
                                disabled={!can_write}
                            />
                        </label>
                        <div className="grid grid-cols-2 gap-3">
                            <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                                Tanggal
                                <Input
                                    type="date"
                                    value={row.tanggal ?? ''}
                                    onChange={(e) =>
                                        update(index, {
                                            tanggal: e.target.value || null,
                                        })
                                    }
                                    disabled={!can_write}
                                />
                            </label>
                            <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                                Jam (WITA)
                                <Input
                                    type="time"
                                    value={row.jam ?? ''}
                                    onChange={(e) =>
                                        update(index, {
                                            jam: e.target.value || null,
                                        })
                                    }
                                    disabled={!can_write}
                                />
                            </label>
                        </div>
                        <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                            Masalah awal yang ditemukan
                            <Textarea
                                value={row.masalah}
                                onChange={(e) =>
                                    update(index, { masalah: e.target.value })
                                }
                                rows={2}
                                disabled={!can_write}
                            />
                        </label>
                        <div className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                            Tindakan
                            <div className="flex flex-wrap gap-1.5">
                                {kondisi.map(([key, label]) => {
                                    const active =
                                        row.kondisi_awal.includes(key);

                                    return (
                                        <button
                                            key={key}
                                            type="button"
                                            role="checkbox"
                                            aria-checked={active}
                                            onClick={() =>
                                                toggleKondisi(
                                                    index,
                                                    key,
                                                    !active,
                                                )
                                            }
                                            disabled={!can_write}
                                            className={`min-h-9 rounded-lg border px-3 text-[13px] font-medium transition active:scale-95 disabled:opacity-60 ${
                                                active
                                                    ? 'border-primary bg-primary text-primary-foreground'
                                                    : 'border-border bg-background text-foreground'
                                            }`}
                                        >
                                            {label}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                        <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                            Kondisi akhir
                            <Input
                                value={row.kondisi_akhir}
                                onChange={(e) =>
                                    update(index, {
                                        kondisi_akhir: e.target.value,
                                    })
                                }
                                placeholder="Ditadah / Backlog"
                                disabled={!can_write}
                            />
                        </label>
                        <div className="grid grid-cols-2 gap-3">
                            {FLM_PHOTOS.map(([column, label]) => (
                                <div
                                    key={column}
                                    className="flex flex-col gap-1 text-[12px] text-muted-foreground"
                                >
                                    <span
                                        className={
                                            needsPhoto(row, column)
                                                ? REQUIRED_MARK
                                                : undefined
                                        }
                                    >
                                        Foto {label.toLowerCase()}
                                    </span>
                                    <EvidencePhotoField
                                        label={label}
                                        url={row[`${column}_url`] ?? null}
                                        file={row[`${column}_file`] ?? null}
                                        onPick={(file) =>
                                            pickPhoto(index, column, file)
                                        }
                                        onRemove={() =>
                                            removePhoto(index, column)
                                        }
                                        disabled={!can_write}
                                        required={needsPhoto(row, column)}
                                    />
                                </div>
                            ))}
                        </div>
                        <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                            Catatan FLM
                            <Textarea
                                value={row.catatan}
                                onChange={(e) =>
                                    update(index, { catatan: e.target.value })
                                }
                                rows={2}
                                disabled={!can_write}
                            />
                        </label>
                        <div className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                            Status
                            <ChoiceChips
                                options={['OPEN', 'CLOSE']}
                                value={row.status.toUpperCase()}
                                onChange={(value) =>
                                    value &&
                                    update(index, {
                                        status:
                                            value === 'CLOSE'
                                                ? 'close'
                                                : 'open',
                                    })
                                }
                                disabled={!can_write}
                                tone={(value) =>
                                    value === 'CLOSE'
                                        ? 'border-emerald-600 bg-emerald-600 text-white'
                                        : 'border-amber-500 bg-amber-500 text-white'
                                }
                            />
                        </div>
                    </MobileFormScreen>
                )}
            </>
        );
    }

    return (
        <>
            <Head title="Monitoring FLM" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Monitoring FLM"
                    description={`Temuan first line maintenance mesin & peralatan, tindakan awal, kondisi akhir dan status — ${unit.name} · ${periodLabel}.`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {can('operasi.input.view') && (
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        router.get(operasiInput.index().url)
                                    }
                                >
                                    Kembali
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                onClick={exportExcel}
                                disabled={exporting}
                                className="gap-1.5"
                            >
                                <FileSpreadsheet className="size-4 text-emerald-600" />
                                {exporting ? 'Menyiapkan…' : 'Excel'}
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    window.open(
                                        flmMonitoring.pdf({ query }).url,
                                        '_blank',
                                    )
                                }
                                className="gap-1.5"
                            >
                                <Download className="size-4 text-rose-600" />
                                PDF
                            </Button>
                            {can_write && (
                                <Button
                                    onClick={() => save()}
                                    disabled={saving || !dirty}
                                    className="gap-1.5"
                                >
                                    <Save className="size-4" />
                                    {saving ? 'Menyimpan…' : 'Simpan'}
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                    <OperasiSelect
                        label="Unit"
                        value={String(filters.unit_id)}
                        onChange={(value) => visit({ unit_id: Number(value) })}
                        options={options.units.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))}
                        className="w-56"
                    />
                    <OperasiSelect
                        label="Bulan"
                        value={String(filters.month)}
                        onChange={(value) => visit({ month: Number(value) })}
                        options={OPERASI_MONTHS.map((label, index) => ({
                            value: String(index + 1),
                            label,
                        }))}
                    />
                    <OperasiSelect
                        label="Tahun"
                        value={String(filters.year)}
                        onChange={(value) => visit({ year: Number(value) })}
                        options={options.years.map((y) => ({
                            value: String(y),
                            label: String(y),
                        }))}
                        className="w-28"
                    />
                    {dirty && (
                        <span className="pb-2 text-[13px] text-amber-600">
                            Ada perubahan belum disimpan.
                        </span>
                    )}
                </div>

                {!has_saved && (
                    <p className="text-[13px] text-muted-foreground">
                        Belum ada temuan FLM tersimpan untuk periode ini. Baris
                        tanpa mesin, tanggal &amp; masalah tidak ikut disimpan.
                    </p>
                )}

                <div className="grid grid-cols-[64px_1fr_64px] items-center gap-3 rounded-md border border-border bg-muted/10 p-4 sm:grid-cols-[140px_1fr_140px]">
                    <img
                        src="/logo/sidebar-logo.png"
                        alt="PLN Nusantara Power"
                        className="h-8 w-auto rounded-sm bg-white object-contain p-0.5 sm:h-11"
                        onError={(e) => {
                            (e.target as HTMLElement).style.display = 'none';
                        }}
                    />
                    <div className="text-center">
                        <div className="text-xs font-semibold text-muted-foreground uppercase">
                            Jasa Pendukung Teknis 6 SITE
                        </div>
                        <div className="text-xs font-semibold text-muted-foreground uppercase">
                            Laporan Project {unit.name}
                        </div>
                        <div className="text-base font-bold text-foreground uppercase">
                            Monitoring FLM
                        </div>
                        <div className="mt-1 text-xs font-semibold text-primary uppercase">
                            Periode : {periodLabel}
                        </div>
                    </div>
                    <img
                        src="/logo/mkp.jpg"
                        alt="Mitra Karya Prima"
                        className="ml-auto h-8 w-auto rounded-sm bg-white object-contain p-0.5 sm:h-11"
                        onError={(e) => {
                            (e.target as HTMLElement).style.display = 'none';
                        }}
                    />
                </div>

                <div className="overflow-x-auto bg-card">
                    <table className="excel-sheet w-full min-w-[1400px] border-collapse text-xs">
                        <thead className="bg-[#9dd9f3] text-center text-[11px] font-semibold text-slate-900">
                            <tr>
                                <th rowSpan={2} className={`${th} w-10`}>
                                    No
                                </th>
                                <th rowSpan={2} className={`${th} min-w-40`}>
                                    Mesin / Peralatan
                                </th>
                                <th rowSpan={2} className={`${th} w-36`}>
                                    Tanggal
                                </th>
                                <th rowSpan={2} className={`${th} min-w-52`}>
                                    Masalah Awal yg ditemukan
                                </th>
                                <th colSpan={kondisi.length} className={th}>
                                    Tindakan
                                </th>
                                <th rowSpan={2} className={`${th} min-w-28`}>
                                    Kondisi Akhir
                                </th>
                                <th rowSpan={2} className={`${th} min-w-48`}>
                                    Catatan FLM
                                </th>
                                <th rowSpan={2} className={`${th} w-24`}>
                                    Status
                                </th>
                                <th colSpan={FLM_PHOTOS.length} className={th}>
                                    Eviden
                                </th>
                                {can_write && (
                                    <th rowSpan={2} className={`${th} w-9`} />
                                )}
                            </tr>
                            <tr>
                                {kondisi.map(([key, label]) => (
                                    <th
                                        key={key}
                                        className={`${th} w-20 text-[10px]`}
                                    >
                                        {label}
                                    </th>
                                ))}
                                {FLM_PHOTOS.map(([column, label]) => (
                                    <th
                                        key={column}
                                        className={`${th} w-24 text-[10px] ${column === 'foto_awal' && photoRequired.foto_awal ? REQUIRED_MARK : ''}`}
                                    >
                                        {label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row, index) => (
                                <tr
                                    key={index}
                                    data-flm-row={index}
                                    className={
                                        row.prefilled
                                            ? 'bg-yellow-50 hover:bg-yellow-50 dark:bg-yellow-950/30'
                                            : 'hover:bg-muted/30'
                                    }
                                >
                                    <td className={`${td} p-1 text-center`}>
                                        <div className="flex flex-col items-center gap-0.5">
                                            <span>{row.no_urut}</span>
                                            {row.kategori === 'non_rutin' && (
                                                <span className="rounded bg-sky-500/10 px-1 py-0.5 text-[9.5px] font-semibold text-sky-700 dark:text-sky-300">
                                                    Non Rutin
                                                </span>
                                            )}
                                        </div>
                                    </td>
                                    <td className={`${td} p-0`}>
                                        <Textarea
                                            value={row.mesin}
                                            onChange={(e) =>
                                                update(index, {
                                                    mesin: e.target.value,
                                                })
                                            }
                                            rows={1}
                                            className={cellText}
                                            placeholder="Fuel Transfer Pump"
                                            disabled={!can_write}
                                        />
                                    </td>
                                    <td className={`${td} p-0`}>
                                        <div className="flex flex-col">
                                            <Input
                                                type="date"
                                                value={row.tanggal ?? ''}
                                                onChange={(e) =>
                                                    update(index, {
                                                        tanggal:
                                                            e.target.value ||
                                                            null,
                                                    })
                                                }
                                                className={`${cellInput} text-center`}
                                                disabled={!can_write}
                                            />
                                            <Input
                                                type="time"
                                                value={row.jam ?? ''}
                                                onChange={(e) =>
                                                    update(index, {
                                                        jam:
                                                            e.target.value ||
                                                            null,
                                                    })
                                                }
                                                aria-label={`Jam baris ${row.no_urut}`}
                                                title="Jam temuan (WITA) untuk sinkronisasi shift Lembar Mutasi"
                                                className={`${cellInput} h-7 border-t border-border/60 text-center text-[11px] text-muted-foreground`}
                                                disabled={!can_write}
                                            />
                                        </div>
                                    </td>
                                    <td className={`${td} p-0`}>
                                        <Textarea
                                            value={row.masalah}
                                            onChange={(e) =>
                                                update(index, {
                                                    masalah: e.target.value,
                                                })
                                            }
                                            rows={1}
                                            className={cellText}
                                            placeholder="Masalah yang ditemukan…"
                                            disabled={!can_write}
                                        />
                                    </td>
                                    {kondisi.map(([key, label]) => (
                                        <td
                                            key={key}
                                            className={`${td} p-1 text-center`}
                                        >
                                            <Checkbox
                                                checked={row.kondisi_awal.includes(
                                                    key,
                                                )}
                                                onCheckedChange={(checked) =>
                                                    toggleKondisi(
                                                        index,
                                                        key,
                                                        checked === true,
                                                    )
                                                }
                                                disabled={!can_write}
                                                aria-label={`${label} baris ${row.no_urut}`}
                                            />
                                        </td>
                                    ))}
                                    <td className={`${td} p-0`}>
                                        <Textarea
                                            value={row.kondisi_akhir}
                                            onChange={(e) =>
                                                update(index, {
                                                    kondisi_akhir:
                                                        e.target.value,
                                                })
                                            }
                                            rows={1}
                                            className={cellText}
                                            placeholder="Ditadah / Backlog"
                                            disabled={!can_write}
                                        />
                                    </td>
                                    <td className={`${td} p-0`}>
                                        <Textarea
                                            value={row.catatan}
                                            onChange={(e) =>
                                                update(index, {
                                                    catatan: e.target.value,
                                                })
                                            }
                                            rows={1}
                                            className={cellText}
                                            placeholder="Catatan FLM…"
                                            disabled={!can_write}
                                        />
                                    </td>
                                    <td className={`${td} p-0`}>
                                        <PdmCellSelect
                                            value={row.status.toUpperCase()}
                                            onChange={(value) =>
                                                update(index, {
                                                    status:
                                                        value === 'CLOSE'
                                                            ? 'close'
                                                            : 'open',
                                                })
                                            }
                                            options={['OPEN', 'CLOSE']}
                                            className="h-8 justify-center font-semibold"
                                            disabled={!can_write}
                                        />
                                    </td>
                                    {FLM_PHOTOS.map(([column, label]) => (
                                        <td
                                            key={column}
                                            className={`${td} p-1`}
                                        >
                                            <div className="flex justify-center">
                                                <EvidencePhotoField
                                                    label={label}
                                                    url={
                                                        row[`${column}_url`] ??
                                                        null
                                                    }
                                                    file={
                                                        row[`${column}_file`] ??
                                                        null
                                                    }
                                                    onPick={(file) =>
                                                        pickPhoto(
                                                            index,
                                                            column,
                                                            file,
                                                        )
                                                    }
                                                    onRemove={() =>
                                                        removePhoto(
                                                            index,
                                                            column,
                                                        )
                                                    }
                                                    disabled={!can_write}
                                                    size="sm"
                                                    required={
                                                        !isBlankRow(row) &&
                                                        !row.prefilled &&
                                                        needsPhoto(row, column)
                                                    }
                                                />
                                            </div>
                                        </td>
                                    ))}
                                    {can_write && (
                                        <td className={`${td} p-0 text-center`}>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                className="size-7 text-muted-foreground hover:text-destructive"
                                                onClick={() => {
                                                    setRows((current) =>
                                                        renumber(
                                                            current.filter(
                                                                (_, i) =>
                                                                    i !== index,
                                                            ),
                                                        ),
                                                    );
                                                    setDirty(true);
                                                }}
                                                title="Hapus baris"
                                            >
                                                <Trash2 className="size-3.5" />
                                            </Button>
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {can_write && (
                    <div>
                        <Button
                            variant="outline"
                            size="sm"
                            className="gap-1.5"
                            onClick={() => {
                                setRows((current) => [
                                    ...current,
                                    blankRow(current.length + 1),
                                ]);
                                setDirty(true);
                            }}
                        >
                            <Plus className="size-4" />
                            Tambah Baris
                        </Button>
                    </div>
                )}
            </div>
        </>
    );
}

OperasiFlmMonitoringInput.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Laporan Project Operasi', href: operasiInput.index() },
        { title: 'Monitoring FLM', href: flmMonitoring.index() },
    ],
};
