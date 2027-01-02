import { Head, router } from '@inertiajs/react';
import {
    CheckCircle2,
    Clock,
    Download,
    FileCheck,
    FileSpreadsheet,
    Plus,
    Save,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ExportActions } from '@/components/export-actions';
import {
    EntryBadge,
    entryDate,
    MobileRowFlow,
} from '@/components/mobile/entry-flow';
import { EvidencePhotoField } from '@/components/operasi/evidence-photo-field';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { PdmInputToolbar } from '@/components/pdm/input-toolbar';
import { AutoWrapCellInput } from '@/components/ui/auto-wrap-input';
import { Button } from '@/components/ui/button';
import { useEvidenceRequired } from '@/hooks/use-evidence-required';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { REQUIRED_MARK } from '@/lib/required-mark';
import { cn } from '@/lib/utils';
import type { IdName } from '@/types';

export type PtwFilters = { unit_id: number; month: number; year: number };

export type PtwRow = {
    id?: number | null;
    no_urut: number;
    uraian: string;
    tanggal: string;
    status: 'open' | 'close';
    eviden?: string | null;
    eviden_url?: string | null;
    eviden_file?: File | null;
};

type Props = {
    filters: PtwFilters;
    rows: PtwRow[];
    options: {
        units: IdName[];
        years: number[];
    };
    can_write: boolean;
    description: string;
    indexUrl: string;
    /** Absent on the pages that only read (PdM and Logistik). */
    storeUrl?: string;
    /** The PDF of the unit & period shown. */
    pdfUrl: string;
    /**
     * PdM and Logistik read the permits of Operasi (user, 2027-01-02): Kembali,
     * a workbook of their own, and the unit & period bar on a phone.
     */
    division?: {
        name: string;
        backUrl: string;
        /** A month without PTW of Operasi that still shows what the bagian saved itself before. */
        ownRows: boolean;
        exportExcel: (rows: PtwRow[]) => Promise<void>;
    };
};

const toPayload = ({
    id,
    no_urut,
    uraian,
    tanggal,
    status,
    eviden,
    eviden_file,
}: PtwRow) => ({
    id: id ?? null,
    no_urut,
    uraian,
    tanggal,
    status,
    eviden: eviden ?? null,
    ...(eviden_file ? { eviden_file } : {}),
});

/** A row counts as a permit once it has an uraian, a tanggal or a photo. */
export const isPtwFilled = (row: PtwRow) =>
    row.uraian.trim() !== '' || row.tanggal !== '' || hasPhoto(row);

const hasPhoto = (row: PtwRow) =>
    Boolean(row.eviden || row.eviden_url || row.eviden_file);

/** Where the permits on the page of PdM / Logistik come from. */
export const ptwSource = (division: string, ownRows: boolean) =>
    ownRows
        ? `Operasi belum mengisi PTW bulan ini. Yang tampil adalah isian ${division} sebelumnya.`
        : 'Data diambil dari PTW yang diisi Operasi, jadi tidak perlu diisi lagi di sini.';

/** Spreadsheet grid of the desktop table (black lines, yellow headers like the other input sheets). */
const xlTh =
    'border border-black bg-yellow-200 px-1.5 py-1.5 text-center text-[11px] font-bold text-black uppercase dark:border-white dark:bg-yellow-800 dark:text-yellow-50';
const xlTd = 'h-8 border border-black p-0 dark:border-white/60';
const xlInput =
    'h-8 w-full bg-transparent px-2 text-xs outline-none focus:bg-yellow-50 focus:ring-0 dark:focus:bg-yellow-950/40';

/**
 * The Permit to Work (PTW) of a unit & month, desktop and phone: entered by
 * Operasi, read by PdM & Maturity Level and Logistik & Gudang on the same page
 * (user, 2026-12-31 and 2027-01-02). Each page passes its routes.
 */
export function PermitToWorkPage({
    filters,
    rows: initialRows,
    options,
    can_write,
    description,
    indexUrl,
    storeUrl,
    pdfUrl,
    division,
}: Props) {
    const [rows, setRows] = useState<PtwRow[]>(initialRows);
    const [saving, setSaving] = useState(false);
    const [exporting, setExporting] = useState(false);
    const [isDirty, setIsDirty] = useState(false);
    const compact = useCompactLayout();
    const evidenceRequired = useEvidenceRequired('operasi-ptw');

    // Take the saved rows again whenever the server sends new ones (save / other period).
    const [syncedRows, setSyncedRows] = useState(initialRows);

    if (syncedRows !== initialRows) {
        setSyncedRows(initialRows);
        setRows(initialRows);
        setIsDirty(false);
    }

    const visit = (patch: Partial<PtwFilters>) => {
        router.get(
            indexUrl,
            { ...filters, ...patch },
            division
                ? { preserveScroll: true }
                : { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const exportExcel = async () => {
        setExporting(true);

        try {
            await division?.exportExcel(rows);
        } catch {
            toast.error('Gagal membuat file Excel.');
        } finally {
            setExporting(false);
        }
    };

    const handleRowChange = <K extends keyof PtwRow>(
        index: number,
        field: K,
        value: PtwRow[K],
    ) => {
        const updated = [...rows];
        updated[index] = {
            ...updated[index],
            [field]: value,
        };
        setRows(updated);
        setIsDirty(true);
    };

    const handleAddRow = () => {
        const nextNo = rows.length + 1;
        setRows([
            ...rows,
            {
                no_urut: nextNo,
                uraian: '',
                tanggal: '',
                status: 'open',
                eviden: null,
                eviden_url: null,
                eviden_file: null,
            },
        ]);
        setIsDirty(true);
    };

    const handlePickPhoto = (index: number, file: File) => {
        const updated = [...rows];
        updated[index] = {
            ...updated[index],
            eviden_file: file,
        };
        setRows(updated);
        setIsDirty(true);
    };

    const handleRemovePhoto = (index: number) => {
        const updated = [...rows];
        updated[index] = {
            ...updated[index],
            eviden: null,
            eviden_url: null,
            eviden_file: null,
        };
        setRows(updated);
        setIsDirty(true);
    };

    const handleClearRow = (index: number) => {
        const updated = [...rows];
        updated[index] = {
            ...updated[index],
            uraian: '',
            tanggal: '',
            status: 'open',
            eviden: null,
            eviden_url: null,
            eviden_file: null,
        };
        setRows(updated);
        setIsDirty(true);
    };

    const handleSave = (onSaved?: () => void) => {
        if (!storeUrl) {
            return;
        }

        setSaving(true);
        router.post(
            storeUrl,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                rows: rows.map(toPayload),
            },
            {
                preserveScroll: true,
                // The saved rows arrive as new props (syncedRows above).
                onSuccess: () => onSaved?.(),
                onError: (errors) => {
                    const [key, message] = Object.entries(errors)[0] ?? [];
                    const match = key?.match(/^rows\.(\d+)\./);

                    toast.error(
                        // The foto eviden message already names its baris.
                        match && !key.endsWith('.eviden')
                            ? `Baris #${Number(match[1]) + 1}: ${message}`
                            : (message ?? 'Gagal menyimpan Permit to Work.'),
                    );
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    const activeRows = rows.filter(isPtwFilled);
    const totalOpen = activeRows.filter((r) => r.status === 'open').length;
    const totalClose = activeRows.filter((r) => r.status === 'close').length;
    const totalEviden = activeRows.filter(hasPhoto).length;
    const totalPtw = activeRows.length;
    const completionRate =
        totalPtw > 0 ? Math.round((totalClose / totalPtw) * 100) : 0;

    if (compact) {
        // Phone (user, 2026-11-26): the filled PTW as cards; Tambah / a card opens its form, Simpan saves & returns.
        return (
            <>
                <Head title="Input Laporan Permit to Work (PTW)" />
                <MobileRowFlow
                    rows={rows}
                    canWrite={can_write}
                    isFilled={isPtwFilled}
                    rowKey={(row) => row.no_urut}
                    above={
                        division && (
                            <PdmInputToolbar
                                filters={filters}
                                options={options}
                                onChange={visit}
                            />
                        )
                    }
                    heading={
                        division
                            ? division.ownRows
                                ? `PTW isian ${division.name} sebelumnya`
                                : 'PTW dari Operasi'
                            : 'Permit to Work'
                    }
                    empty={
                        can_write
                            ? 'Belum ada izin kerja (PTW) periode ini. Tekan Tambah untuk mengisi.'
                            : 'Operasi belum mengisi PTW periode ini.'
                    }
                    title={(row) => row.uraian || 'Izin kerja'}
                    badge={(row) => (
                        <EntryBadge
                            tone={row.status === 'close' ? 'done' : 'open'}
                        >
                            {row.status}
                        </EntryBadge>
                    )}
                    meta={(row) => {
                        const items: [string, string][] = [
                            ['Tanggal', entryDate(row.tanggal)],
                        ];

                        if (hasPhoto(row)) {
                            items.push(['Eviden', 'Ada foto']);
                        }

                        return items;
                    }}
                    formTitle={(row, index, isNew) =>
                        isNew ? 'Izin kerja baru' : `PTW #${index + 1}`
                    }
                    formSubtitle="Permit to Work"
                    onChange={(index, key, value) =>
                        handleRowChange(index, key, value)
                    }
                    onRemove={(index) => handleClearRow(index)}
                    removeLabel="Hapus izin kerja ini"
                    onAdd={() => {
                        const blank = rows.findIndex(
                            (row) => !isPtwFilled(row),
                        );

                        if (blank >= 0) {
                            return blank;
                        }

                        handleAddRow();

                        return rows.length;
                    }}
                    onSave={(done) => handleSave(done)}
                    saving={saving}
                    dirty={isDirty}
                    fields={[
                        {
                            key: 'uraian',
                            label: 'Uraian pekerjaan',
                            type: 'textarea',
                        },
                        { key: 'tanggal', label: 'Tanggal', type: 'date' },
                        {
                            key: 'status',
                            label: 'Status',
                            type: 'select',
                            options: ['OPEN', 'CLOSE'],
                            parse: (value) =>
                                value === 'CLOSE' ? 'close' : 'open',
                            display: (row) => row.status.toUpperCase(),
                        },
                        {
                            key: 'eviden',
                            label: 'Eviden Foto',
                            type: 'custom',
                            required: evidenceRequired,
                            render: (row) => {
                                const rowIndex = rows.findIndex(
                                    (item) => item.no_urut === row.no_urut,
                                );

                                return (
                                    <EvidencePhotoField
                                        label={`Eviden PTW #${row.no_urut}`}
                                        url={row.eviden_url ?? null}
                                        file={row.eviden_file ?? null}
                                        onPick={(file) => {
                                            if (rowIndex >= 0) {
                                                handlePickPhoto(rowIndex, file);
                                            }
                                        }}
                                        onRemove={() => {
                                            if (rowIndex >= 0) {
                                                handleRemovePhoto(rowIndex);
                                            }
                                        }}
                                        disabled={!can_write}
                                        size="md"
                                        required={
                                            evidenceRequired && isPtwFilled(row)
                                        }
                                    />
                                );
                            },
                        },
                    ]}
                />
            </>
        );
    }

    return (
        <>
            <Head title="Input Laporan Permit to Work (PTW)" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <PageHeader
                    title="Laporan Permit to Work (PTW) Pembangkit"
                    description={description}
                    actions={
                        (can_write || division) && (
                            <div className="flex flex-wrap items-center gap-2">
                                {division && (
                                    <>
                                        <Button
                                            variant="outline"
                                            onClick={() =>
                                                router.get(division.backUrl)
                                            }
                                        >
                                            Kembali
                                        </Button>
                                        <Button
                                            variant="outline"
                                            onClick={exportExcel}
                                            disabled={exporting}
                                            className="gap-1.5"
                                        >
                                            <FileSpreadsheet className="size-4 text-emerald-600" />
                                            {exporting
                                                ? 'Menyiapkan…'
                                                : 'Excel'}
                                        </Button>
                                    </>
                                )}
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        window.open(pdfUrl, '_blank')
                                    }
                                >
                                    <Download className="size-4" />
                                    Cetak PDF
                                </Button>
                                {can_write && (
                                    <>
                                        <Button
                                            variant="outline"
                                            onClick={handleAddRow}
                                            className="gap-1.5"
                                        >
                                            <Plus className="size-4" />
                                            Tambah Baris
                                        </Button>
                                        <Button
                                            onClick={() => handleSave()}
                                            disabled={saving || !isDirty}
                                            className="gap-2"
                                        >
                                            <Save className="size-4" />
                                            {saving
                                                ? 'Menyimpan...'
                                                : 'Simpan Data'}
                                        </Button>
                                    </>
                                )}
                            </div>
                        )
                    }
                />

                {/* Filters */}
                <div className="flex flex-wrap items-end gap-3 rounded-lg border border-border bg-card p-3 shadow-xs">
                    <OperasiSelect
                        label="Unit"
                        value={String(filters.unit_id)}
                        onChange={(value) => visit({ unit_id: Number(value) })}
                        options={options.units.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))}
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
                    />
                    {/* Readers come from Akses 2 — Pemeliharaan (menu PTW Operasi): Excel & PDF sit here as on its other menus. */}
                    {!can_write && !division && (
                        <ExportActions pdfUrl={pdfUrl} name="PTW Operasi" />
                    )}
                </div>

                {/* KPI Cards */}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div className="rounded-lg border border-border bg-card p-4 shadow-xs">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-medium text-muted-foreground">
                                Total PTW Terbit
                            </span>
                            <FileCheck className="size-4 text-primary" />
                        </div>
                        <div className="mt-2 text-2xl font-bold text-foreground">
                            {totalPtw}
                        </div>
                        <p className="mt-1 text-[11px] text-muted-foreground">
                            Dokumen izin kerja aktif
                        </p>
                    </div>

                    <div className="rounded-lg border border-border bg-card p-4 shadow-xs">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-medium text-muted-foreground">
                                Status Open
                            </span>
                            <Clock className="size-4 text-amber-500" />
                        </div>
                        <div className="mt-2 text-2xl font-bold text-amber-600 dark:text-amber-400">
                            {totalOpen}
                        </div>
                        <p className="mt-1 text-[11px] text-muted-foreground">
                            Pekerjaan masih berjalan
                        </p>
                    </div>

                    <div className="rounded-lg border border-border bg-card p-4 shadow-xs">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-medium text-muted-foreground">
                                Status Close
                            </span>
                            <CheckCircle2 className="size-4 text-emerald-500" />
                        </div>
                        <div className="mt-2 text-2xl font-bold text-emerald-600 dark:text-emerald-400">
                            {totalClose}
                        </div>
                        <p className="mt-1 text-[11px] text-muted-foreground">
                            Pekerjaan telah selesai
                        </p>
                    </div>

                    <div className="rounded-lg border border-border bg-card p-4 shadow-xs">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-medium text-muted-foreground">
                                Tingkat Penyelesaian
                            </span>
                            <CheckCircle2 className="size-4 text-primary" />
                        </div>
                        <div className="mt-2 text-2xl font-bold text-primary">
                            {completionRate}%
                        </div>
                        <p className="mt-1 text-[11px] text-muted-foreground">
                            Rasio PTW close
                        </p>
                    </div>
                </div>

                {/* Table matching Excel template */}
                <div className="overflow-hidden rounded-lg border border-border bg-card shadow-xs">
                    <div className="flex items-center justify-between border-b border-border bg-[#ea7315]/10 px-4 py-2.5">
                        <div className="flex items-center gap-2">
                            <FileCheck className="size-4 text-[#ea7315]" />
                            <span className="text-xs font-bold tracking-wider text-foreground uppercase">
                                Laporan PTW Pembangkit
                            </span>
                        </div>
                        {isDirty && (
                            <span className="animate-pulse text-xs font-medium text-amber-600 dark:text-amber-400">
                                ● Terdapat perubahan belum disimpan
                            </span>
                        )}
                    </div>

                    <div className="overflow-x-auto">
                        <table className="w-full border-collapse border-2 border-black text-xs dark:border-white">
                            <thead>
                                <tr>
                                    <th
                                        rowSpan={2}
                                        className={cn(xlTh, 'w-14')}
                                    >
                                        NO
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className={cn(
                                            xlTh,
                                            'min-w-[300px] text-left',
                                        )}
                                    >
                                        URAIAN
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className={cn(xlTh, 'w-36')}
                                    >
                                        TANGGAL
                                    </th>
                                    <th colSpan={2} className={xlTh}>
                                        STATUS
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className={cn(
                                            xlTh,
                                            'w-24',
                                            can_write &&
                                                evidenceRequired &&
                                                REQUIRED_MARK,
                                        )}
                                    >
                                        EVIDEN FOTO
                                    </th>
                                    {can_write && (
                                        <th
                                            rowSpan={2}
                                            className={cn(xlTh, 'w-12')}
                                        />
                                    )}
                                </tr>
                                <tr>
                                    <th
                                        className={cn(
                                            xlTh,
                                            'w-24 bg-yellow-100 dark:bg-yellow-900',
                                        )}
                                    >
                                        OPEN
                                    </th>
                                    <th
                                        className={cn(
                                            xlTh,
                                            'w-24 bg-yellow-100 dark:bg-yellow-900',
                                        )}
                                    >
                                        CLOSE
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row, index) => {
                                    const hasData = isPtwFilled(row);

                                    return (
                                        <tr
                                            key={row.no_urut}
                                            className="hover:bg-muted/30"
                                        >
                                            <td
                                                className={cn(
                                                    xlTd,
                                                    'text-center font-bold text-muted-foreground',
                                                )}
                                            >
                                                {row.no_urut}
                                            </td>
                                            <td
                                                className={cn(
                                                    xlTd,
                                                    'p-1 align-middle whitespace-normal',
                                                )}
                                            >
                                                <AutoWrapCellInput
                                                    value={row.uraian}
                                                    onChange={(val) =>
                                                        handleRowChange(
                                                            index,
                                                            'uraian',
                                                            val,
                                                        )
                                                    }
                                                    className="min-h-6 px-1.5 py-1 focus:bg-yellow-50 dark:focus:bg-yellow-950/40"
                                                    placeholder="Uraian pekerjaan PTW..."
                                                    emptyFallback="-"
                                                    readOnly={!can_write}
                                                />
                                            </td>
                                            <td className={xlTd}>
                                                {can_write ? (
                                                    <input
                                                        type="date"
                                                        value={row.tanggal}
                                                        onChange={(e) =>
                                                            handleRowChange(
                                                                index,
                                                                'tanggal',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className={cn(
                                                            xlInput,
                                                            'text-center',
                                                        )}
                                                        aria-label={`Tanggal baris ${row.no_urut}`}
                                                    />
                                                ) : (
                                                    <span className="block px-2 text-center">
                                                        {row.tanggal || '-'}
                                                    </span>
                                                )}
                                            </td>
                                            {(['open', 'close'] as const).map(
                                                (status) => {
                                                    const ticked =
                                                        hasData &&
                                                        row.status === status;

                                                    return (
                                                        <td
                                                            key={status}
                                                            onClick={
                                                                can_write
                                                                    ? () =>
                                                                          handleRowChange(
                                                                              index,
                                                                              'status',
                                                                              status,
                                                                          )
                                                                    : undefined
                                                            }
                                                            className={cn(
                                                                xlTd,
                                                                'text-center text-base font-bold',
                                                                can_write &&
                                                                    'cursor-pointer hover:bg-yellow-50 dark:hover:bg-yellow-950/40',
                                                                ticked &&
                                                                    (status ===
                                                                    'open'
                                                                        ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/50 dark:text-amber-300'
                                                                        : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-300'),
                                                            )}
                                                            title={
                                                                can_write
                                                                    ? `Klik untuk tandai ${status.toUpperCase()}`
                                                                    : undefined
                                                            }
                                                            role={
                                                                can_write
                                                                    ? 'checkbox'
                                                                    : undefined
                                                            }
                                                            aria-checked={
                                                                can_write
                                                                    ? ticked
                                                                    : undefined
                                                            }
                                                            aria-label={`${status.toUpperCase()} baris ${row.no_urut}`}
                                                        >
                                                            {ticked ? '✓' : ''}
                                                        </td>
                                                    );
                                                },
                                            )}
                                            <td
                                                className={cn(
                                                    xlTd,
                                                    'h-auto p-1 text-center align-middle',
                                                )}
                                            >
                                                <div className="flex justify-center">
                                                    {!can_write &&
                                                    !hasPhoto(row) ? (
                                                        <span className="text-xs text-muted-foreground">
                                                            -
                                                        </span>
                                                    ) : (
                                                        <EvidencePhotoField
                                                            label={`Eviden PTW #${row.no_urut}`}
                                                            url={
                                                                row.eviden_url ??
                                                                null
                                                            }
                                                            file={
                                                                row.eviden_file ??
                                                                null
                                                            }
                                                            onPick={(file) =>
                                                                handlePickPhoto(
                                                                    index,
                                                                    file,
                                                                )
                                                            }
                                                            onRemove={() =>
                                                                handleRemovePhoto(
                                                                    index,
                                                                )
                                                            }
                                                            disabled={
                                                                !can_write
                                                            }
                                                            size="sm"
                                                            required={
                                                                evidenceRequired &&
                                                                isPtwFilled(row)
                                                            }
                                                        />
                                                    )}
                                                </div>
                                            </td>
                                            {can_write && (
                                                <td
                                                    className={cn(
                                                        xlTd,
                                                        'text-center',
                                                    )}
                                                >
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        className="size-7 text-muted-foreground hover:text-destructive"
                                                        onClick={() =>
                                                            handleClearRow(
                                                                index,
                                                            )
                                                        }
                                                        title="Kosongkan Baris"
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                    </Button>
                                                </td>
                                            )}
                                        </tr>
                                    );
                                })}
                                <tr className="bg-yellow-200 font-bold text-black dark:bg-yellow-800 dark:text-yellow-50">
                                    <td
                                        colSpan={3}
                                        className={cn(xlTd, 'text-center')}
                                    >
                                        TOTAL
                                    </td>
                                    <td
                                        className={cn(
                                            xlTd,
                                            'text-center text-amber-700 dark:text-amber-200',
                                        )}
                                    >
                                        {totalOpen}
                                    </td>
                                    <td
                                        className={cn(
                                            xlTd,
                                            'text-center text-emerald-700 dark:text-emerald-200',
                                        )}
                                    >
                                        {totalClose}
                                    </td>
                                    <td
                                        className={cn(
                                            xlTd,
                                            'text-center text-xs',
                                        )}
                                    >
                                        {totalEviden > 0
                                            ? `${totalEviden} foto`
                                            : ''}
                                    </td>
                                    {can_write && <td className={xlTd} />}
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    {can_write && (
                        <div className="flex items-center justify-between border-t border-border bg-card p-3">
                            <span className="text-xs text-muted-foreground">
                                * Pilih status OPEN untuk pekerjaan berjalan
                                atau CLOSE untuk pekerjaan selesai
                            </span>
                            <div className="flex items-center gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={handleAddRow}
                                    className="gap-1.5"
                                >
                                    <Plus className="size-4" />
                                    Tambah Baris
                                </Button>
                                <Button
                                    onClick={() => handleSave()}
                                    disabled={saving || !isDirty}
                                    size="sm"
                                    className="gap-2"
                                >
                                    <Save className="size-4" />
                                    {saving ? 'Menyimpan...' : 'Simpan Data'}
                                </Button>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}
