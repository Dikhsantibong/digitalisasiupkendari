import { Head, router } from '@inertiajs/react';
import { CalendarCheck, ImagePlus, Plus, Save, Trash2, X } from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { ExportActions } from '@/components/export-actions';
import { InputDraftNotice } from '@/components/input-draft-notice';
import { EmployeePicPicker } from '@/components/jadwal/employee-picker';
import type { EmployeeOption } from '@/components/jadwal/employee-picker';
import { LogistikChecklist5s5rMobile } from '@/components/logistik/checklist-5s5r-mobile';
import { LogistikSheetMobile } from '@/components/logistik/jadwal-sheet-mobile';
import { LogistikPatrolCheckMobile } from '@/components/logistik/patrol-check-mobile';
import { DaySelect } from '@/components/operasi/day-select';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { AutoWrapCellInput } from '@/components/ui/auto-wrap-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { FilePreviewThumb } from '@/components/ui/file-preview-thumb';
import { Input } from '@/components/ui/input';
import { useDragCells } from '@/hooks/use-drag-cells';
import { useEvidenceRequired } from '@/hooks/use-evidence-required';
import { useInputDraft } from '@/hooks/use-input-draft';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { confirmLeaveDraft } from '@/lib/confirm-dialog';
import { showValidationErrors } from '@/lib/form-errors';
import { prepareImageFiles } from '@/lib/image-upload';
import {
    DONE_MARK,
    DRAG_HINT,
    PATROL_NEXT,
    patrolTone,
} from '@/lib/jadwal-mark';
import {
    dailyProgress,
    dayLabel,
    downloadLogistikJadwalWorkbook,
    jadwalProgress,
    maturityLevel,
    patrolSummary,
    rekapAbsensi,
} from '@/lib/logistik-jadwal-excel';
import type {
    JadwalColumn,
    JadwalRow,
    JadwalSection,
    JadwalSheetDef,
} from '@/lib/logistik-jadwal-excel';
import { REQUIRED_BOX, needsEvidence } from '@/lib/required-mark';
import { dashboard } from '@/routes';
import logistikInput from '@/routes/logistik/input';
import inputSheet from '@/routes/logistik/input/sheet';
import logistikJadwal from '@/routes/logistik/jadwal';
import jadwalSheet from '@/routes/logistik/jadwal/sheet';
import type { IdName } from '@/types';
import type { RouteQueryOptions } from '@/wayfinder';

/** `day`: the date the Inspeksi 5S5R opens on. */
type Filters = { unit_id: number; month: number; year: number; day: number };

export type LogistikJadwalSheetPageProps = {
    sheet: JadwalSheetDef;
    sections: JadwalSection[];
    codes: Record<string, string>;
    unit: IdName;
    filters: Filters;
    options: { units: IdName[]; years: number[]; employees?: EmployeeOption[] };
    columns: JadwalColumn[];
    rows: JadwalRow[];
    has_saved: boolean;
    can_write: boolean;
};

/** The pages of a sheet another module keeps in its own table (Input Data Aplikasi of Operasi, Pemeliharaan, PdM). */
export type SheetRoutes = {
    index: () => { url: string };
    store: () => { url: string };
    pdf: (options?: RouteQueryOptions) => { url: string };
    /** The input hub the Kembali button returns to. */
    menu: () => { url: string };
};

const cellInput =
    'h-7 rounded-none border-0 bg-transparent px-1 text-xs shadow-none focus:bg-yellow-50 focus-visible:border-0 focus-visible:ring-0 dark:focus:bg-yellow-950/40';
const th = 'border border-black p-1 dark:border-white/60';
const td = 'border border-black dark:border-white/60';

/** Kegiatan & IK cells cycle empty → rencana → realisasi; patrol cells cycle empty → N → T. */
const NEXT_CODE: Record<string, Record<string, string>> = {
    rd: { '': 'R', R: 'D', D: '' },
    patrol: PATROL_NEXT,
};

/** PHP sends an empty `days` map as a JSON array. */
const normalize = (list: JadwalRow[]): JadwalRow[] =>
    list.map((row) => ({
        ...row,
        days: Array.isArray(row.days) ? {} : row.days,
        days_manual: Array.isArray(row.days_manual)
            ? {}
            : (row.days_manual ?? (Array.isArray(row.days) ? {} : row.days)),
        synced_days: row.synced_days ?? [],
        jadwal_off: row.jadwal_off ?? [],
        day_notes:
            !row.day_notes || Array.isArray(row.day_notes) ? {} : row.day_notes,
    }));

const blankRow = (section: string | null = null): JadwalRow => ({
    section,
    employee_id: null,
    nama: '',
    pic: '',
    days: {},
    days_manual: {},
    synced_days: [],
    jadwal_off: [],
    target: null,
    keterangan: '',
    evidence: [],
    evidence_urls: [],
});

/** One cell set by hand, with the realisasi of the inputs kept next to it. */
const withCode = (row: JadwalRow, col: number, nextCode: string): JadwalRow => {
    let synced = row.synced_days ?? [];
    let off = row.jadwal_off ?? [];
    const manual = { ...(row.days_manual ?? row.days) };

    if (off.includes(col) && nextCode === 'D') {
        // The input counts again; a rencana typed there stays.
        synced = [...synced, col];
        off = off.filter((d) => d !== col);
    } else {
        if (synced.includes(col)) {
            // Jadwal Kegiatan: a realisasi from the input can be taken off by hand.
            synced = synced.filter((d) => d !== col);
            off = [...off, col];
        }

        if (nextCode === '') {
            delete manual[String(col)];
        } else {
            manual[String(col)] = nextCode;
        }
    }

    const days = { ...manual };
    synced.forEach((d) => {
        days[String(d)] = 'D';
    });

    return {
        ...row,
        days_manual: manual,
        days,
        synced_days: synced,
        jadwal_off: off,
    };
};

/** Sheets with the Isi Otomatis (Senin & Jumat) button — JadwalSheetController::AUTO_FILL_SHEETS. */
const AUTO_FILL_SHEETS = ['5s5r', 'piket-patrol-check', 'piket'];

/** Cell / palette colours of the Jadwal Shift codes (OF keeps the sheet's yellow). */
const SHIFT_TONE: Record<string, string> = {
    P: 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-200',
    OF: 'bg-[#ffc000]/70 text-slate-900',
    S: 'bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-200',
    I: 'bg-violet-100 text-violet-800 dark:bg-violet-900/40 dark:text-violet-200',
    C: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200',
    M: 'bg-slate-300 text-slate-900 dark:bg-slate-700 dark:text-slate-100',
};

/**
 * One Logistik & Gudang grid sheet (App\Support\LogistikJadwal) — the jadwal
 * (Kegiatan, Shift Operator, Piket Patrol Check, 5S5R, Meeting, Inventarisasi,
 * Pembuatan IK) and the grid inputs (Patrol Checklist, Inspeksi 5S5R with
 * eviden photos, Input Data Aplikasi, Maturity Level) — with Simpan, PDF and Excel.
 */
export function LogistikJadwalSheetPage({
    sheet,
    sections,
    codes,
    unit,
    filters,
    options,
    columns,
    rows: initialRows,
    has_saved,
    can_write,
    moduleRoutes,
}: LogistikJadwalSheetPageProps & { moduleRoutes?: SheetRoutes }) {
    const [rows, setRows] = useState<JadwalRow[]>(() => normalize(initialRows));
    // New eviden photos per row index, uploaded on Simpan.
    const [uploads, setUploads] = useState<Record<number, File[]>>({});
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const [autoFilling, setAutoFilling] = useState(false);
    const [exporting, setExporting] = useState(false);
    // Inspeksi 5S5R: the date being filled in (user, 2026-12-31).
    const [selectedDay, setSelectedDay] = useState(filters.day);
    const compact = useCompactLayout();
    const evidenceRequired = useEvidenceRequired(`logistik-${sheet.layout}`);
    const isAutoShift = sheet.layout === 'shift';
    const editable = can_write && !isAutoShift;
    const dragCell = useDragCells(can_write);
    const hasAutoFill = AUTO_FILL_SHEETS.includes(sheet.key);

    const sheetRoutes = sheet.menu === 'input' ? inputSheet : jadwalSheet;
    const routes: SheetRoutes = moduleRoutes ?? {
        index: () => sheetRoutes.index(sheet.key),
        store: () => sheetRoutes.store(sheet.key),
        pdf: (options) => sheetRoutes.pdf(sheet.key, options),
        menu:
            sheet.menu === 'input' ? logistikInput.index : logistikJadwal.index,
    };
    const periodLabel = sheet.yearly
        ? `Tahun ${filters.year}`
        : `${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`;
    const query = {
        unit_id: filters.unit_id,
        month: filters.month,
        year: filters.year,
    };

    // Unsaved input, eviden photos included, stays a draft on this device (user, 2026-12-16).
    const savedDraft = useMemo(
        () => ({
            rows: normalize(initialRows),
            uploads: {} as Record<number, File[]>,
        }),
        [initialRows],
    );
    const draft = useInputDraft({
        key: `logistik-sheet:${sheet.menu}:${sheet.key}:${filters.unit_id}:${filters.year}-${sheet.yearly ? '' : filters.month}`,
        value: { rows, uploads },
        pristine: savedDraft,
        onRestore: (value) => {
            setRows(value.rows);
            setUploads(value.uploads ?? {});
            setDirty(value !== savedDraft);
        },
        enabled: editable,
        dirty,
    });

    const visit = async (patch: Partial<Filters>) => {
        if (dirty && !(await confirmLeaveDraft())) {
            return;
        }

        router.get(
            routes.index().url,
            { ...query, ...patch },
            { preserveScroll: true },
        );
    };

    const updateRow = (index: number, patch: Partial<JadwalRow>) => {
        // `days_manual` is what gets saved: a patch of only `days` (the maturity
        // level) must fill it too, or the choice is lost on save.
        const next =
            patch.days && !patch.days_manual
                ? { ...patch, days_manual: patch.days }
                : patch;
        setRows((current) =>
            current.map((row, i) => (i === index ? { ...row, ...next } : row)),
        );
        setDirty(true);
    };

    const canAdjustInput = sheet.key === 'kegiatan';

    // Works on the current rows: a drag sets several cells between two renders.
    const setCode = (index: number, col: number, nextCode: string) => {
        if (
            (rows[index].synced_days ?? []).includes(col) &&
            (!canAdjustInput || nextCode === 'D')
        ) {
            return;
        }

        setRows((current) =>
            current.map((row, i) =>
                i === index ? withCode(row, col, nextCode) : row,
            ),
        );
        setDirty(true);
    };

    const code = (row: JadwalRow, col: number) => row.days[String(col)] ?? '';

    const addRow = (section: string | null = null) => {
        setRows((current) => {
            if (section === null) {
                return [...current, blankRow()];
            }

            const last = current.map((row) => row.section).lastIndexOf(section);
            const next = [...current];
            next.splice(
                last === -1 ? next.length : last + 1,
                0,
                blankRow(section),
            );

            return next;
        });
        setDirty(true);
    };

    const removeRow = (index: number) => {
        setRows((current) => current.filter((_, i) => i !== index));
        setUploads((current) =>
            Object.fromEntries(
                Object.entries(current)
                    .filter(([key]) => Number(key) !== index)
                    .map(([key, files]) => [
                        Number(key) > index ? Number(key) - 1 : Number(key),
                        files,
                    ]),
            ),
        );
        setDirty(true);
    };

    const addPhotos = async (
        index: number,
        files: FileList | File[] | null,
    ) => {
        const room =
            sheet.evidence -
            rows[index].evidence.length -
            (uploads[index]?.length ?? 0);

        if (room <= 0) {
            return;
        }

        const picked = await prepareImageFiles(files, room);

        if (picked.length > 0) {
            setUploads((current) => ({
                ...current,
                [index]: [...(current[index] ?? []), ...picked].slice(
                    0,
                    sheet.evidence,
                ),
            }));
            setDirty(true);
        }
    };

    const removeKeptPhoto = (index: number, photo: number) =>
        updateRow(index, {
            evidence: rows[index].evidence.filter((_, i) => i !== photo),
            evidence_urls: rows[index].evidence_urls.filter(
                (_, i) => i !== photo,
            ),
        });

    const removeNewPhoto = (index: number, photo: number) => {
        setUploads((current) => ({
            ...current,
            [index]: (current[index] ?? []).filter((_, i) => i !== photo),
        }));
        setDirty(true);
    };

    const save = (onSaved?: () => void) => {
        // Patrol: every Tidak Normal (T) needs its keterangan (user, 2026-12-03).
        if (sheet.layout === 'patrol') {
            const missing = rows.flatMap((row) =>
                row.nama.trim() === ''
                    ? []
                    : Object.entries(row.days)
                          .filter(
                              ([col, value]) =>
                                  value === 'T' &&
                                  !(row.day_notes?.[col] ?? '').trim(),
                          )
                          .map(([col]) => `${row.nama} (tgl ${col})`),
            );

            if (missing.length > 0) {
                toast.error(
                    `Isi keterangan Tidak Normal: ${missing.slice(0, 3).join(', ')}${missing.length > 3 ? ` dan ${missing.length - 3} lainnya` : ''}.`,
                );

                return;
            }
        }

        const hasFiles = Object.values(uploads).some(
            (files) => files.length > 0,
        );
        const cleanRows = rows.map(
            ({
                section,
                employee_id,
                nama,
                pic,
                days,
                days_manual,
                jadwal_off,
                day_notes,
                target,
                keterangan,
                evidence,
            }) => ({
                section,
                employee_id: employee_id ?? null,
                nama,
                pic,
                days: days_manual ?? days,
                jadwal_off: jadwal_off ?? [],
                day_notes: day_notes ?? {},
                target,
                keterangan,
                evidence,
            }),
        );

        const payload = hasFiles
            ? {
                  ...query,
                  rows_json: JSON.stringify(cleanRows),
                  evidence_files: uploads,
              }
            : {
                  ...query,
                  rows: cleanRows,
              };

        setSaving(true);
        router.post(routes.store().url, payload, {
            forceFormData: hasFiles,
            preserveScroll: true,
            onSuccess: (page) => {
                // Pick up the stored photo paths of the new uploads.
                setRows(
                    normalize(
                        (page.props as unknown as LogistikJadwalSheetPageProps)
                            .rows,
                    ),
                );
                setDirty(false);
                setUploads({});
                draft.clear();
                onSaved?.();
            },
            onError: (errors) => showValidationErrors(errors),
            onFinish: () => setSaving(false),
        });
    };

    const autoFill = () => {
        if (!can_write || !hasAutoFill) {
            return;
        }

        const cleanRows = rows
            .filter((r) => r.nama.trim() !== '')
            .map(
                ({
                    section,
                    employee_id,
                    nama,
                    pic,
                    days,
                    target,
                    keterangan,
                    evidence,
                }) => ({
                    section,
                    employee_id: employee_id ?? null,
                    nama,
                    pic,
                    days,
                    target,
                    keterangan,
                    evidence,
                }),
            );

        setAutoFilling(true);
        router.post(
            jadwalSheet.autoFill(sheet.key, { query }).url,
            {
                rows: cleanRows,
            },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    setRows(
                        normalize(
                            (
                                page.props as unknown as LogistikJadwalSheetPageProps
                            ).rows,
                        ),
                    );
                    setDirty(false);
                    draft.clear();
                },
                onError: (errors) => showValidationErrors(errors),
                onFinish: () => setAutoFilling(false),
            },
        );
    };

    const exportExcel = async () => {
        setExporting(true);

        try {
            await downloadLogistikJadwalWorkbook(
                sheet,
                unit.name,
                periodLabel,
                columns,
                rows,
                sections,
                `${sheet.title.replace(/[^A-Za-z0-9]+/g, '_')}_${unit.name.replace(/\s+/g, '_')}_${sheet.yearly ? filters.year : `${filters.month}_${filters.year}`}.xlsx`,
            );
        } catch {
            toast.error('Gagal membuat file Excel.');
        } finally {
            setExporting(false);
        }
    };

    const dayHeaders = (withDow: boolean) => (
        <>
            {withDow && (
                <tr>
                    {columns.map((column) => (
                        <th
                            key={column.col}
                            className={`${th} w-7 text-[10px] ${column.is_red ? 'text-red-600' : ''}`}
                        >
                            {column.dow}
                        </th>
                    ))}
                </tr>
            )}
            <tr>
                {columns.map((column) => (
                    <th
                        key={column.col}
                        className={`${th} w-7 text-[10px] ${column.is_red ? 'text-red-600' : ''}`}
                    >
                        {sheet.yearly ? column.label : column.col}
                    </th>
                ))}
            </tr>
        </>
    );

    const toggleCell = (
        index: number,
        column: JadwalColumn,
        cycle: 'rd' | 'patrol',
        content: ReactNode,
        className: string,
        fromInput = false,
    ) => (
        <td
            key={column.col}
            {...dragCell<string>({
                value: code(rows[index], column.col),
                next: NEXT_CODE[cycle][code(rows[index], column.col)] ?? '',
                locked: fromInput && !canAdjustInput,
                apply: (next) => {
                    // The first mark of the cycle (rencana, normal) only fills
                    // empty cells: dragging it never undoes a realisasi or a T.
                    if (
                        next !== NEXT_CODE[cycle][''] ||
                        code(rows[index], column.col) === ''
                    ) {
                        setCode(index, column.col, next);
                    }
                },
            })}
            className={`${td} h-7 w-7 text-center text-[11px] font-semibold select-none ${can_write && (!fromInput || canAdjustInput) ? 'cursor-pointer' : ''} ${className}`}
            title={
                fromInput
                    ? `Tanggal ${column.col} — Otomatis terealisasi dari input${canAdjustInput && can_write ? ', klik untuk mengubah' : ''}`
                    : `Tanggal ${column.col}`
            }
        >
            {content}
        </td>
    );

    /** Kegiatan & IK: one line per row; blue = rencana, ✓ = realisasi. */
    const rdCell = (index: number, column: JadwalColumn) => {
        const value = code(rows[index], column.col);
        const fromInput = (rows[index].synced_days ?? []).includes(column.col);
        const tone = fromInput
            ? 'bg-emerald-500/25 text-emerald-900 dark:bg-emerald-500/30 dark:text-emerald-100 font-bold'
            : value === 'D'
              ? 'bg-emerald-200 dark:bg-emerald-900'
              : value === 'R'
                ? 'bg-sky-100 dark:bg-sky-950'
                : column.is_red
                  ? 'bg-red-500/80 text-white'
                  : 'hover:bg-muted';

        return toggleCell(
            index,
            column,
            'rd',
            value === 'D' ? DONE_MARK : '',
            tone,
            fromInput,
        );
    };

    const removeButton = (index: number) =>
        can_write && (
            <td className={`${td} p-0 text-center`}>
                <Button
                    variant="ghost"
                    size="icon"
                    className="size-7 text-muted-foreground hover:text-destructive"
                    onClick={() => removeRow(index)}
                    title="Hapus baris"
                >
                    <Trash2 className="size-3.5" />
                </Button>
            </td>
        );

    const namaInput = (
        index: number,
        placeholder = '',
        withEmployeePicker = false,
    ) => {
        const input = (
            <AutoWrapCellInput
                value={rows[index].nama}
                onChange={(value) =>
                    updateRow(index, {
                        nama: value,
                        ...(withEmployeePicker ? { employee_id: null } : {}),
                    })
                }
                wrapperClassName={
                    withEmployeePicker ? 'min-w-0 flex-1' : undefined
                }
                className="px-1.5 py-1 text-xs focus:bg-yellow-50 dark:focus:bg-yellow-950/40"
                placeholder={placeholder}
                disabled={!can_write}
            />
        );

        if (!withEmployeePicker) {
            return input;
        }

        return (
            <div className="flex items-center gap-0.5 pr-1">
                {input}
                {can_write && (
                    <EmployeePicPicker
                        employees={options.employees}
                        employeeId={rows[index].employee_id}
                        labelText={rows[index].nama}
                        onSelect={(id, name) =>
                            updateRow(index, {
                                employee_id: id,
                                nama: id ? name : rows[index].nama,
                            })
                        }
                        variant="icon"
                    />
                )}
            </div>
        );
    };

    const targetInput = (index: number, fallback: number) => (
        <Input
            type="number"
            min={0}
            value={rows[index].target ?? ''}
            placeholder={String(fallback)}
            onChange={(e) =>
                updateRow(index, {
                    target:
                        e.target.value === '' ? null : Number(e.target.value),
                })
            }
            className={`${cellInput} [appearance:textfield] text-center font-semibold md:text-xs [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none`}
            disabled={!can_write}
        />
    );

    const renderKegiatan = () => (
        <table className="excel-sheet w-full min-w-[1400px] border-collapse text-xs">
            <thead className="bg-yellow-200 text-center text-[11px] font-semibold text-slate-900">
                <tr>
                    <th rowSpan={2} className={`${th} w-10`}>
                        No
                    </th>
                    <th rowSpan={2} className={`${th} min-w-52`}>
                        {sheet.row_label}
                    </th>
                    <th colSpan={columns.length} className={th}>
                        {periodLabel.toUpperCase()}
                    </th>
                    <th rowSpan={2} className={`${th} w-16`}>
                        TARGET
                    </th>
                    <th rowSpan={2} className={`${th} w-16`}>
                        RENCANA
                    </th>
                    <th rowSpan={2} className={`${th} w-16`}>
                        REALISASI
                    </th>
                    <th rowSpan={2} className={`${th} w-16`}>
                        A. KINERJA
                    </th>
                    <th rowSpan={2} className={`${th} min-w-36`}>
                        Keterangan
                    </th>
                    {can_write && <th rowSpan={2} className={`${th} w-9`} />}
                </tr>
                {dayHeaders(false)}
            </thead>
            <tbody>
                {sections.map((section) => (
                    <Fragment key={section.key}>
                        <tr className="bg-[#70ad47] font-semibold text-slate-900 italic">
                            <td className={`${td} p-1 text-center`}>
                                {section.number}
                            </td>
                            <td
                                colSpan={columns.length + 6}
                                className={`${td} p-1`}
                            >
                                <div className="flex items-center justify-between">
                                    {section.title}
                                    {can_write && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            className="h-6 gap-1 text-xs not-italic"
                                            onClick={() => addRow(section.key)}
                                        >
                                            <Plus className="size-3.5" />
                                            Tambah Kegiatan
                                        </Button>
                                    )}
                                </div>
                            </td>
                            {can_write && <td className={td} />}
                        </tr>
                        {rows.map((row, index) => {
                            if ((row.section ?? 'non-rutin') !== section.key) {
                                return null;
                            }

                            const number = rows
                                .slice(0, index + 1)
                                .filter(
                                    (r) =>
                                        (r.section ?? 'non-rutin') ===
                                        section.key,
                                ).length;
                            const p = jadwalProgress(row);

                            return (
                                <tr key={index}>
                                    <td className={`${td} p-1 text-center`}>
                                        {number}
                                    </td>
                                    <td className={`${td} p-0`}>
                                        {namaInput(index)}
                                    </td>
                                    {columns.map((column) =>
                                        rdCell(index, column),
                                    )}
                                    <td className={`${td} p-0`}>
                                        {targetInput(index, p.rencana)}
                                    </td>
                                    <td
                                        className={`${td} p-1 text-center font-semibold`}
                                    >
                                        {p.rencana}
                                    </td>
                                    <td
                                        className={`${td} p-1 text-center font-semibold`}
                                    >
                                        {p.realisasi}
                                    </td>
                                    <td
                                        className={`${td} p-1 text-center font-semibold`}
                                    >
                                        {p.kinerja}
                                    </td>
                                    <td
                                        className={`${td} p-0 align-middle whitespace-normal`}
                                    >
                                        <AutoWrapCellInput
                                            value={row.keterangan}
                                            onChange={(value) =>
                                                updateRow(index, {
                                                    keterangan: value,
                                                })
                                            }
                                            className="px-1.5 py-1 text-xs focus:bg-yellow-50 dark:focus:bg-yellow-950/40"
                                            disabled={!can_write}
                                        />
                                    </td>
                                    {removeButton(index)}
                                </tr>
                            );
                        })}
                    </Fragment>
                ))}
            </tbody>
        </table>
    );

    const renderPelaksana = () => (
        <table className="excel-sheet w-full min-w-[1400px] border-collapse text-xs">
            <thead className="bg-yellow-200 text-center text-[11px] font-semibold text-slate-900">
                <tr>
                    <th rowSpan={3} className={`${th} min-w-48`}>
                        {sheet.row_label}
                    </th>
                    <th rowSpan={3} className={`${th} w-24`}>
                        RENCANA / REALISASI
                    </th>
                    <th colSpan={columns.length} className={th}>
                        BULAN {periodLabel.toUpperCase()}
                    </th>
                    <th rowSpan={3} className={`${th} w-16`}>
                        RENCANA
                    </th>
                    <th rowSpan={3} className={`${th} w-16`}>
                        TARGET
                    </th>
                    <th rowSpan={3} className={`${th} w-16`}>
                        REALISASI
                    </th>
                    <th rowSpan={3} className={`${th} w-16`}>
                        A. KINERJA
                    </th>
                    {can_write && <th rowSpan={3} className={`${th} w-9`} />}
                </tr>
                {dayHeaders(true)}
            </thead>
            <tbody>
                {rows.map((row, index) => {
                    const p = jadwalProgress(row);

                    return (
                        <Fragment key={index}>
                            <tr>
                                <td rowSpan={2} className={`${td} p-0`}>
                                    {namaInput(index, '', true)}
                                </td>
                                <td
                                    className={`${td} bg-sky-500 p-1 text-center text-[10px] font-bold text-white`}
                                >
                                    RENCANA
                                </td>
                                {columns.map((column) => {
                                    const value = code(row, column.col);
                                    const planned =
                                        value === 'R' || value === 'D';

                                    return (
                                        <td
                                            key={column.col}
                                            {...dragCell({
                                                value: planned,
                                                next: !planned,
                                                group: 'rencana',
                                                apply: (on) =>
                                                    setCode(
                                                        index,
                                                        column.col,
                                                        on ? 'R' : '',
                                                    ),
                                            })}
                                            className={`${td} h-7 w-7 cursor-pointer text-center text-[11px] font-semibold select-none ${planned ? 'bg-sky-100 dark:bg-sky-950' : column.is_red ? 'bg-red-50 dark:bg-red-950/40' : 'hover:bg-muted'}`}
                                            title={`Rencana tanggal ${column.col}`}
                                        >
                                            {planned ? DONE_MARK : ''}
                                        </td>
                                    );
                                })}
                                <td
                                    rowSpan={2}
                                    className={`${td} p-1 text-center font-semibold`}
                                >
                                    {p.rencana}
                                </td>
                                <td rowSpan={2} className={`${td} p-0`}>
                                    {targetInput(index, p.rencana)}
                                </td>
                                <td
                                    rowSpan={2}
                                    className={`${td} p-1 text-center font-semibold`}
                                >
                                    {p.realisasi}
                                </td>
                                <td
                                    rowSpan={2}
                                    className={`${td} p-1 text-center font-semibold`}
                                >
                                    {p.kinerja}
                                </td>
                                {can_write && (
                                    <td
                                        rowSpan={2}
                                        className={`${td} p-0 text-center`}
                                    >
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="size-7 text-muted-foreground hover:text-destructive"
                                            onClick={() => removeRow(index)}
                                            title="Hapus baris"
                                        >
                                            <Trash2 className="size-3.5" />
                                        </Button>
                                    </td>
                                )}
                            </tr>
                            <tr>
                                <td
                                    className={`${td} bg-lime-500 p-1 text-center text-[10px] font-bold text-white`}
                                >
                                    REALISASI
                                </td>
                                {columns.map((column) => {
                                    const done = code(row, column.col) === 'D';
                                    const fromInput = (
                                        row.synced_days ?? []
                                    ).includes(column.col);

                                    return (
                                        <td
                                            key={column.col}
                                            {...dragCell({
                                                value: done,
                                                next: !done,
                                                group: 'realisasi',
                                                locked: fromInput,
                                                apply: (on) =>
                                                    setCode(
                                                        index,
                                                        column.col,
                                                        on ? 'D' : 'R',
                                                    ),
                                            })}
                                            className={`${td} h-7 w-7 text-center text-[11px] font-semibold select-none ${can_write && !fromInput ? 'cursor-pointer' : ''} ${
                                                fromInput
                                                    ? 'bg-emerald-500/25 font-bold text-emerald-900 dark:bg-emerald-500/30 dark:text-emerald-100'
                                                    : done
                                                      ? 'bg-emerald-200 dark:bg-emerald-900'
                                                      : column.is_red
                                                        ? 'bg-red-50 dark:bg-red-950/40'
                                                        : 'hover:bg-muted'
                                            }`}
                                            title={
                                                fromInput
                                                    ? `Realisasi tanggal ${column.col} — Otomatis terealisasi dari input`
                                                    : `Realisasi tanggal ${column.col}`
                                            }
                                        >
                                            {done ? DONE_MARK : ''}
                                        </td>
                                    );
                                })}
                            </tr>
                        </Fragment>
                    );
                })}
            </tbody>
        </table>
    );

    const renderShift = () => (
        <table className="excel-sheet w-full min-w-[1500px] border-collapse text-xs">
            <thead className="bg-yellow-200 text-center text-[11px] font-semibold text-slate-900">
                <tr>
                    <th rowSpan={3} className={`${th} w-10`}>
                        NO
                    </th>
                    <th rowSpan={3} className={`${th} min-w-40`}>
                        PIC
                    </th>
                    <th rowSpan={3} className={`${th} min-w-40`}>
                        NAMA
                    </th>
                    <th colSpan={columns.length} className={th}>
                        BULAN {periodLabel.toUpperCase()}
                    </th>
                    <th colSpan={5} className={th}>
                        REKAP ABSENSI
                    </th>
                    <th rowSpan={3} className={`${th} w-20`}>
                        PERSENTASE KEHADIRAN
                    </th>
                </tr>
                <tr>
                    {columns.map((column) => (
                        <th
                            key={column.col}
                            className={`${th} w-12 text-[10px] ${column.is_holiday ? 'bg-red-600 text-white' : column.is_weekend ? 'bg-[#ffc000] text-red-700' : ''}`}
                        >
                            {column.dow}
                        </th>
                    ))}
                    {['PAGI', 'SAKIT', 'IZIN', 'CUTI', 'MANKIR'].map(
                        (label) => (
                            <th
                                key={label}
                                rowSpan={2}
                                className={`${th} w-12 text-[10px]`}
                            >
                                {label}
                            </th>
                        ),
                    )}
                </tr>
                <tr>
                    {columns.map((column) => (
                        <th
                            key={column.col}
                            className={`${th} text-[10px] ${column.is_holiday ? 'bg-red-600 text-white' : column.is_weekend ? 'bg-[#ffc000] text-red-700' : ''}`}
                        >
                            {column.label}
                        </th>
                    ))}
                </tr>
            </thead>
            <tbody>
                {rows.length === 0 ? (
                    <tr>
                        <td
                            colSpan={9 + columns.length}
                            className={`${td} p-4 text-center text-muted-foreground`}
                        >
                            Belum ada pegawai / user Logistik aktif pada unit
                            ini.
                        </td>
                    </tr>
                ) : (
                    rows.map((row, index) => {
                        const rekap = rekapAbsensi(row);

                        return (
                            <tr key={row.employee_id ?? index}>
                                <td
                                    className={`${td} p-1 text-center font-semibold`}
                                >
                                    {index + 1}
                                </td>
                                <td
                                    className={`${td} px-2 py-1 align-middle font-medium whitespace-normal`}
                                >
                                    {row.pic}
                                </td>
                                <td
                                    className={`${td} px-2 py-1 align-middle font-medium whitespace-normal`}
                                >
                                    {row.nama}
                                </td>
                                {columns.map((column) => {
                                    const value = code(row, column.col);
                                    const note =
                                        row.day_notes?.[String(column.col)];

                                    return (
                                        <td
                                            key={column.col}
                                            title={note || undefined}
                                            className={`${td} h-7 min-w-7 p-0 text-center font-semibold select-none ${column.is_holiday ? 'bg-red-500/80 text-white' : value === 'OF' ? 'bg-[#ffc000]/70 text-slate-900' : (SHIFT_TONE[value] ?? '')}`}
                                        >
                                            {value}
                                        </td>
                                    );
                                })}
                                {(['P', 'S', 'I', 'C', 'M'] as const).map(
                                    (key) => (
                                        <td
                                            key={key}
                                            className={`${td} p-1 text-center font-semibold`}
                                        >
                                            {rekap[key]}
                                        </td>
                                    ),
                                )}
                                <td
                                    className={`${td} bg-lime-500/80 p-1 text-center font-bold`}
                                >
                                    {rekap.kehadiran}
                                </td>
                            </tr>
                        );
                    })
                )}
            </tbody>
        </table>
    );

    const renderIk = () => {
        const planned = rows.filter(
            (row) => jadwalProgress(row).rencana > 0,
        ).length;
        const done = rows.filter(
            (row) => jadwalProgress(row).realisasi > 0,
        ).length;

        return (
            <div className="flex flex-col gap-3">
                <table className="excel-sheet w-full min-w-[1100px] border-collapse text-xs">
                    <thead className="bg-yellow-200 text-center text-[11px] font-semibold text-slate-900">
                        <tr>
                            <th rowSpan={2} className={`${th} w-10`}>
                                NO
                            </th>
                            <th rowSpan={2} className={`${th} min-w-64`}>
                                INSTRUKSI KERJA
                            </th>
                            <th rowSpan={2} className={`${th} min-w-40`}>
                                PIC PEMBUAT
                            </th>
                            <th colSpan={columns.length} className={th}>
                                BULAN — {periodLabel.toUpperCase()}
                            </th>
                            <th rowSpan={2} className={`${th} w-16`}>
                                JUMLAH
                            </th>
                            {can_write && (
                                <th rowSpan={2} className={`${th} w-9`} />
                            )}
                        </tr>
                        {dayHeaders(false)}
                    </thead>
                    <tbody>
                        <tr className="bg-[#70ad47] font-semibold text-slate-900">
                            <td className={`${td} p-1 text-center`}>A.</td>
                            <td
                                colSpan={
                                    columns.length + 3 + (can_write ? 1 : 0)
                                }
                                className={`${td} p-1`}
                            >
                                PEMBUATAN INSTRUKSI KERJA
                            </td>
                        </tr>
                        {rows.map((row, index) => (
                            <tr key={index}>
                                <td className={`${td} p-1 text-center`}>
                                    {index + 1}
                                </td>
                                <td className={`${td} p-0`}>
                                    {namaInput(index, 'IK ....')}
                                </td>
                                <td
                                    className={`${td} p-0 align-middle whitespace-normal`}
                                >
                                    <AutoWrapCellInput
                                        value={row.pic}
                                        onChange={(value) =>
                                            updateRow(index, { pic: value })
                                        }
                                        className="px-1.5 py-1 text-xs focus:bg-yellow-50 dark:focus:bg-yellow-950/40"
                                        disabled={!can_write}
                                    />
                                </td>
                                {columns.map((column) => rdCell(index, column))}
                                <td
                                    className={`${td} p-1 text-center font-semibold`}
                                >
                                    {jadwalProgress(row).rencana}
                                </td>
                                {removeButton(index)}
                            </tr>
                        ))}
                        <tr className="bg-muted/50 font-semibold">
                            <td
                                colSpan={columns.length + 3}
                                className={`${td} p-1 text-center`}
                            >
                                TOTAL IK
                            </td>
                            <td className={`${td} p-1 text-center`}>
                                {rows.reduce(
                                    (sum, row) =>
                                        sum + jadwalProgress(row).rencana,
                                    0,
                                )}
                            </td>
                            {can_write && <td className={td} />}
                        </tr>
                    </tbody>
                </table>
                <table className="excel-sheet w-80 border-collapse text-xs">
                    <thead className="bg-yellow-200 text-[11px] font-semibold text-slate-900">
                        <tr>
                            <th className={th}>IK</th>
                            <th className={`${th} w-16`}>NILAI</th>
                            <th className={`${th} w-20`}>A. DATA</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td className={`${td} p-1`}>RENCANA</td>
                            <td className={`${td} p-1 text-center`}>
                                {planned}
                            </td>
                            <td
                                rowSpan={2}
                                className={`${td} p-1 text-center font-bold`}
                            >
                                {planned > 0
                                    ? `${Math.round((done / planned) * 100)}%`
                                    : '0%'}
                            </td>
                        </tr>
                        <tr>
                            <td className={`${td} p-1`}>REALISASI</td>
                            <td className={`${td} p-1 text-center`}>{done}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        );
    };

    /** Keterangan of every Tidak Normal (T) day of a patrol row, one input per date. */
    const troubleNotes = (index: number) => {
        const row = rows[index];
        const troubleCols = columns
            .filter((column) => code(row, column.col) === 'T')
            .map((column) => String(column.col));

        if (troubleCols.length === 0) {
            return <span className="text-muted-foreground">—</span>;
        }

        return (
            <div className="flex flex-col gap-1">
                {troubleCols.map((col) => {
                    const note = row.day_notes?.[col] ?? '';

                    return (
                        <label key={col} className="flex items-center gap-1">
                            <span className="w-10 shrink-0 text-[10px] font-semibold text-rose-700 dark:text-rose-300">
                                Tgl {col}
                            </span>
                            <input
                                value={note}
                                onChange={(e) =>
                                    updateRow(index, {
                                        day_notes: {
                                            ...(row.day_notes ?? {}),
                                            [col]: e.target.value,
                                        },
                                    })
                                }
                                disabled={!can_write}
                                placeholder="Kenapa tidak normal? (wajib)"
                                maxLength={500}
                                className={`h-6 min-w-0 flex-1 rounded border bg-background px-1.5 text-[11px] focus:ring-1 focus:ring-primary focus:outline-none ${note.trim() === '' ? 'border-rose-400' : 'border-input'}`}
                            />
                        </label>
                    );
                })}
            </div>
        );
    };

    const renderPatrol = () => {
        const summaries = rows.map((row) => patrolSummary(row, columns.length));
        const sum = (
            key: 'normal' | 'tidak_normal' | 'rencana' | 'realisasi',
        ) => summaries.reduce((total, s) => total + s[key], 0);

        return (
            <table className="excel-sheet w-full min-w-[1650px] border-collapse text-xs">
                <thead className="bg-yellow-200 text-center text-[11px] font-semibold text-slate-900">
                    <tr>
                        <th rowSpan={2} className={`${th} w-10`}>
                            NO
                        </th>
                        <th rowSpan={2} className={`${th} min-w-56`}>
                            {sheet.row_label}
                        </th>
                        <th colSpan={columns.length} className={th}>
                            PATROL CHECKLIST LOGISTIK &amp; GUDANG —{' '}
                            {periodLabel.toUpperCase()}
                        </th>
                        <th colSpan={2} className={th}>
                            HASIL TEMUAN
                        </th>
                        <th colSpan={3} className={th}>
                            PELAKSANAAN
                        </th>
                        <th rowSpan={2} className={`${th} min-w-64`}>
                            KETERANGAN TIDAK NORMAL
                        </th>
                        <th rowSpan={2} className={`${th} min-w-44`}>
                            EVIDEN (maks. {sheet.evidence} foto)
                        </th>
                        {can_write && (
                            <th rowSpan={2} className={`${th} w-9`} />
                        )}
                    </tr>
                    <tr>
                        {columns.map((column) => (
                            <th
                                key={column.col}
                                className={`${th} w-7 text-[10px]`}
                            >
                                {column.col}
                            </th>
                        ))}
                        <th className={`${th} w-16 text-[10px]`}>NORMAL</th>
                        <th className={`${th} w-16 text-[10px]`}>T. NORMAL</th>
                        <th className={`${th} w-14 text-[10px]`}>RNC</th>
                        <th className={`${th} w-14 text-[10px]`}>REAL</th>
                        <th className={`${th} w-14 text-[10px]`}>HASIL</th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row, index) => (
                        <tr key={index}>
                            <td className={`${td} p-1 text-center`}>
                                {index + 1}
                            </td>
                            <td className={`${td} p-0`}>{namaInput(index)}</td>
                            {columns.map((column) => {
                                const value = code(row, column.col);

                                return toggleCell(
                                    index,
                                    column,
                                    'patrol',
                                    value,
                                    patrolTone(value),
                                );
                            })}
                            <td
                                className={`${td} p-1 text-center font-semibold`}
                            >
                                {summaries[index].normal}
                            </td>
                            <td
                                className={`${td} p-1 text-center font-semibold`}
                            >
                                {summaries[index].tidak_normal}
                            </td>
                            <td className={`${td} p-0`}>
                                {targetInput(index, columns.length)}
                            </td>
                            <td
                                className={`${td} p-1 text-center font-semibold`}
                            >
                                {summaries[index].realisasi}
                            </td>
                            <td
                                className={`${td} p-1 text-center font-semibold`}
                            >
                                {summaries[index].hasil}
                            </td>
                            <td className={`${td} p-1 align-top`}>
                                {troubleNotes(index)}
                            </td>
                            {evidenceCell(index)}
                            {removeButton(index)}
                        </tr>
                    ))}
                    <tr className="bg-muted/50 font-semibold">
                        <td
                            colSpan={columns.length + 2}
                            className={`${td} p-1 text-right`}
                        >
                            TOTAL
                        </td>
                        <td className={`${td} p-1 text-center`}>
                            {sum('normal')}
                        </td>
                        <td className={`${td} p-1 text-center`}>
                            {sum('tidak_normal')}
                        </td>
                        <td className={`${td} p-1 text-center`}>
                            {sum('rencana')}
                        </td>
                        <td className={`${td} p-1 text-center`}>
                            {sum('realisasi')}
                        </td>
                        <td className={`${td} p-1 text-center`}>
                            {sum('rencana') > 0
                                ? `${Math.round((sum('realisasi') / sum('rencana')) * 100)}%`
                                : '-'}
                        </td>
                        <td className={td} />
                        <td className={td} />
                        {can_write && <td className={td} />}
                    </tr>
                </tbody>
            </table>
        );
    };

    // Fixed widths: the whole month fits a 1366 px laptop without scrolling.
    const renderAplikasi = () => (
        <table className="excel-sheet w-full min-w-[1040px] table-fixed border-collapse text-xs">
            <colgroup>
                <col className="w-8" />
                <col className="w-[136px]" />
                {columns.map((column) => (
                    <col key={column.col} className="w-[22px]" />
                ))}
                <col className="w-[50px]" />
                <col className="w-[60px]" />
                <col className="w-[52px]" />
                {can_write && <col className="w-7" />}
            </colgroup>
            <thead className="text-center text-[11px] font-semibold [&_th]:bg-[#ed7d31] [&_th]:text-black">
                <tr>
                    <th rowSpan={2} className={th}>
                        No
                    </th>
                    <th rowSpan={2} className={th}>
                        {sheet.row_label}
                    </th>
                    <th colSpan={columns.length} className={th}>
                        {periodLabel.toUpperCase()}
                    </th>
                    <th rowSpan={2} className={`${th} px-0 text-[10px]`}>
                        TARGET
                    </th>
                    <th rowSpan={2} className={`${th} px-0 text-[10px]`}>
                        REALISASI
                    </th>
                    <th rowSpan={2} className={`${th} px-0 text-[10px]`}>
                        A. KINERJA
                    </th>
                    {can_write && <th rowSpan={2} className={th} />}
                </tr>
                {dayHeaders(false)}
            </thead>
            <tbody>
                {rows.map((row, index) => {
                    const p = dailyProgress(row, sheet.default_target);

                    return (
                        <tr key={index}>
                            <td className={`${td} p-1 text-center`}>
                                {index + 1}
                            </td>
                            <td className={`${td} p-0`}>
                                {namaInput(index, 'Nama aplikasi')}
                            </td>
                            {columns.map((column) => doneCell(index, column))}
                            <td className={`${td} p-0`}>
                                {targetInput(index, columns.length)}
                            </td>
                            <td
                                className={`${td} p-1 text-center font-semibold`}
                            >
                                {p.realisasi}
                            </td>
                            <td
                                className={`${td} p-1 text-center font-semibold`}
                            >
                                {p.kinerja}
                            </td>
                            {removeButton(index)}
                        </tr>
                    );
                })}
            </tbody>
        </table>
    );

    /** A ✓/empty toggle cell (aplikasi). */
    const doneCell = (index: number, column: JadwalColumn) => {
        const done = code(rows[index], column.col) === 'D';

        return (
            <td
                key={column.col}
                {...dragCell({
                    value: done,
                    next: !done,
                    apply: (on) => setCode(index, column.col, on ? 'D' : ''),
                })}
                className={`${td} h-7 w-7 cursor-pointer text-center text-[11px] font-semibold select-none ${done ? 'bg-emerald-200 dark:bg-emerald-900' : column.is_red ? 'bg-red-50 dark:bg-red-950/40' : 'hover:bg-muted'}`}
                title={`Kolom ${column.label}`}
            >
                {done ? DONE_MARK : ''}
            </td>
        );
    };

    const evidenceCell = (index: number) => {
        const row = rows[index];
        const pending = uploads[index] ?? [];
        const room = sheet.evidence - row.evidence.length - pending.length;
        const missing =
            evidenceRequired &&
            row.evidence.length + pending.length === 0 &&
            needsEvidence(sheet.layout, row.days);

        return (
            <td className={`${td} p-1`}>
                <div className="flex flex-wrap items-center gap-1">
                    {row.evidence_urls.map((url, photo) => (
                        <span key={url} className="relative">
                            <a
                                href={url}
                                target="_blank"
                                rel="noreferrer"
                                title="Lihat foto"
                            >
                                <img
                                    src={url}
                                    alt="Eviden"
                                    className="size-12 rounded object-cover"
                                />
                            </a>
                            {can_write && (
                                <button
                                    type="button"
                                    onClick={() =>
                                        removeKeptPhoto(index, photo)
                                    }
                                    className="absolute -top-1 -right-1 rounded-full bg-destructive p-0.5 text-white"
                                    aria-label="Hapus foto"
                                >
                                    <X className="size-3" />
                                </button>
                            )}
                        </span>
                    ))}
                    {pending.map((file, photo) => (
                        <span
                            key={`${file.name}-${photo}`}
                            className="relative"
                        >
                            <FilePreviewThumb
                                file={file}
                                alt={file.name}
                                className="size-12 rounded object-cover opacity-80 ring-2 ring-amber-400"
                            />
                            <button
                                type="button"
                                onClick={() => removeNewPhoto(index, photo)}
                                className="absolute -top-1 -right-1 rounded-full bg-destructive p-0.5 text-white"
                                aria-label="Batalkan foto"
                            >
                                <X className="size-3" />
                            </button>
                        </span>
                    ))}
                    {can_write && room > 0 && (
                        <label
                            className={`flex size-12 cursor-pointer items-center justify-center rounded border border-dashed hover:bg-muted ${missing ? REQUIRED_BOX : 'border-border text-muted-foreground'}`}
                            title={
                                missing
                                    ? 'Foto eviden wajib diunggah'
                                    : 'Tambah foto eviden'
                            }
                        >
                            <ImagePlus className="size-4" />
                            <input
                                type="file"
                                accept="image/*"
                                multiple
                                className="hidden"
                                onChange={(e) => {
                                    const picked = Array.from(
                                        e.target.files ?? [],
                                    );
                                    e.target.value = '';
                                    void addPhotos(index, picked);
                                }}
                            />
                        </label>
                    )}
                </div>
            </td>
        );
    };

    const renderChecklist = () => {
        const totals = sections.map((section) => {
            const list = rows
                .filter((row) => row.section === section.key)
                .map((row) => dailyProgress(row, sheet.default_target));

            return {
                section,
                rencana: Math.max(0, ...list.map((p) => p.target)),
                realisasi: list.reduce((sum, p) => sum + p.realisasi, 0),
            };
        });
        const pct = (done: number, of: number) =>
            of > 0 ? `${Math.round((done / of) * 100)}%` : '0%';
        const column = columns.find((c) => c.col === selectedDay) ?? columns[0];
        const items = rows.filter((row) => row.nama.trim() !== '');
        const doneOn = (list: JadwalRow[], col: number) =>
            list.filter((row) => code(row, col) === 'D').length;
        const filledDays = columns.filter((c) => doneOn(rows, c.col) > 0);

        return (
            <div className="flex flex-col gap-4 p-3">
                <table className="excel-sheet w-96 border-collapse text-xs">
                    <thead className="bg-yellow-200 text-[11px] font-semibold text-slate-900">
                        <tr>
                            <th className={`${th} w-10`}>NO</th>
                            <th className={th}>A. IDENTITAS</th>
                            <th className={th}>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td className={`${td} p-1 text-center`}>1</td>
                            <td className={`${td} p-1`}>Nama Pembangkit</td>
                            <td className={`${td} p-1 text-center`}>
                                {unit.name.toUpperCase()}
                            </td>
                        </tr>
                        <tr>
                            <td className={`${td} p-1 text-center`}>2</td>
                            <td className={`${td} p-1`}>Bulan</td>
                            <td className={`${td} p-1 text-center`}>
                                {OPERASI_MONTHS[
                                    filters.month - 1
                                ].toUpperCase()}
                            </td>
                        </tr>
                    </tbody>
                </table>

                {sections.map((section) => (
                    <div key={section.key} className="flex flex-col gap-1">
                        <div className="flex items-center justify-between">
                            <div>
                                <p className="text-sm font-semibold">
                                    {section.number}. {section.title}
                                </p>
                                <p className="text-[12px] text-muted-foreground">
                                    Tujuan: {section.note}
                                </p>
                            </div>
                            {can_write && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="h-7 gap-1 text-xs"
                                    onClick={() => addRow(section.key)}
                                >
                                    <Plus className="size-3.5" />
                                    Tambah Item
                                </Button>
                            )}
                        </div>
                        <table className="excel-sheet w-full min-w-[860px] border-collapse text-xs">
                            <thead className="bg-yellow-200 text-center text-[11px] font-semibold text-slate-900">
                                <tr>
                                    <th rowSpan={2} className={`${th} w-10`}>
                                        No
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className={`${th} min-w-56`}
                                    >
                                        {sheet.row_label}
                                    </th>
                                    <th className={`${th} w-44`}>
                                        TANGGAL PELAKSANAAN
                                    </th>
                                    <th rowSpan={2} className={`${th} w-16`}>
                                        RENCANA
                                    </th>
                                    <th rowSpan={2} className={`${th} w-16`}>
                                        REALISASI
                                    </th>
                                    <th rowSpan={2} className={`${th} w-16`}>
                                        A. DATA
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className={`${th} min-w-52`}
                                    >
                                        EVIDEN BULAN INI (maks. {sheet.evidence}{' '}
                                        foto)
                                    </th>
                                    {can_write && (
                                        <th
                                            rowSpan={2}
                                            className={`${th} w-9`}
                                        />
                                    )}
                                </tr>
                                <tr>
                                    <th
                                        className={`${th} ${column.is_red ? 'text-red-600' : ''}`}
                                    >
                                        {dayLabel(column)} {periodLabel}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row, index) => {
                                    if (row.section !== section.key) {
                                        return null;
                                    }

                                    const done = code(row, column.col) === 'D';
                                    const p = dailyProgress(
                                        row,
                                        sheet.default_target,
                                    );
                                    const number = rows
                                        .slice(0, index + 1)
                                        .filter(
                                            (r) => r.section === section.key,
                                        ).length;

                                    return (
                                        <tr key={index}>
                                            <td
                                                className={`${td} p-1 text-center`}
                                            >
                                                {number}
                                            </td>
                                            <td className={`${td} p-0`}>
                                                {namaInput(index)}
                                            </td>
                                            <td
                                                className={`${td} p-0 ${done ? 'bg-emerald-200 dark:bg-emerald-900' : ''}`}
                                            >
                                                <label className="flex h-8 cursor-pointer items-center justify-center gap-2 has-disabled:cursor-default">
                                                    <Checkbox
                                                        checked={done}
                                                        disabled={!can_write}
                                                        onCheckedChange={(
                                                            checked,
                                                        ) =>
                                                            setCode(
                                                                index,
                                                                column.col,
                                                                checked === true
                                                                    ? 'D'
                                                                    : '',
                                                            )
                                                        }
                                                    />
                                                    Dilaksanakan
                                                </label>
                                            </td>
                                            <td className={`${td} p-0`}>
                                                {targetInput(
                                                    index,
                                                    sheet.default_target,
                                                )}
                                            </td>
                                            <td
                                                className={`${td} p-1 text-center font-semibold`}
                                            >
                                                {p.realisasi}
                                            </td>
                                            <td
                                                className={`${td} p-1 text-center font-semibold`}
                                            >
                                                {p.kinerja}
                                            </td>
                                            {evidenceCell(index)}
                                            {removeButton(index)}
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                ))}

                <div className="flex flex-wrap items-start gap-4">
                    <table className="excel-sheet w-[28rem] border-collapse text-xs">
                        <thead className="bg-yellow-200 text-[11px] font-semibold text-slate-900">
                            <tr>
                                <th className={th}>AKUMULATIF</th>
                                <th className={`${th} w-20`}>RENCANA</th>
                                <th className={`${th} w-20`}>REALISASI</th>
                                <th className={`${th} w-20`}>A. KINERJA</th>
                            </tr>
                        </thead>
                        <tbody>
                            {totals.map(({ section, rencana, realisasi }) => (
                                <tr key={section.key}>
                                    <td className={`${td} p-1`}>
                                        {section.title.split(' ')[0]}
                                    </td>
                                    <td className={`${td} p-1 text-center`}>
                                        {rencana}
                                    </td>
                                    <td className={`${td} p-1 text-center`}>
                                        {realisasi}
                                    </td>
                                    <td className={`${td} p-1 text-center`}>
                                        {pct(realisasi, rencana)}
                                    </td>
                                </tr>
                            ))}
                            <tr className="font-semibold">
                                <td className={`${td} p-1`}>TOTAL</td>
                                <td className={`${td} p-1 text-center`}>
                                    {totals.reduce(
                                        (sum, t) => sum + t.rencana,
                                        0,
                                    )}
                                </td>
                                <td className={`${td} p-1 text-center`}>
                                    {totals.reduce(
                                        (sum, t) => sum + t.realisasi,
                                        0,
                                    )}
                                </td>
                                <td className={`${td} p-1 text-center`}>
                                    {pct(
                                        totals.reduce(
                                            (sum, t) => sum + t.realisasi,
                                            0,
                                        ),
                                        totals.reduce(
                                            (sum, t) => sum + t.rencana,
                                            0,
                                        ),
                                    )}
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <table className="excel-sheet min-w-[34rem] flex-1 border-collapse text-xs">
                        <thead className="bg-yellow-200 text-[11px] font-semibold text-slate-900">
                            <tr>
                                <th className={th}>
                                    REKAP PELAKSANAAN BULAN INI
                                </th>
                                {sections.map((section) => (
                                    <th
                                        key={section.key}
                                        className={`${th} w-16`}
                                    >
                                        {section.title.split(' ')[0]}
                                    </th>
                                ))}
                                <th className={`${th} w-20`}>JUMLAH ITEM</th>
                                <th className={`${th} w-24`} />
                            </tr>
                        </thead>
                        <tbody>
                            {filledDays.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={sections.length + 3}
                                        className={`${td} p-3 text-center text-muted-foreground`}
                                    >
                                        Belum ada tanggal yang diisi pada bulan
                                        ini.
                                    </td>
                                </tr>
                            )}
                            {filledDays.map((c) => (
                                <tr
                                    key={c.col}
                                    className={
                                        c.col === column.col
                                            ? 'bg-primary/5'
                                            : ''
                                    }
                                >
                                    <td
                                        className={`${td} p-1 ${c.is_red ? 'text-red-600' : ''}`}
                                    >
                                        {dayLabel(c)} {periodLabel}
                                    </td>
                                    {sections.map((section) => (
                                        <td
                                            key={section.key}
                                            className={`${td} p-1 text-center`}
                                        >
                                            {doneOn(
                                                items.filter(
                                                    (row) =>
                                                        row.section ===
                                                        section.key,
                                                ),
                                                c.col,
                                            )}
                                        </td>
                                    ))}
                                    <td
                                        className={`${td} p-1 text-center font-semibold`}
                                    >
                                        {doneOn(items, c.col)}/{items.length}
                                    </td>
                                    <td className={`${td} p-1 text-center`}>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            className="h-7 text-xs"
                                            disabled={c.col === column.col}
                                            onClick={() =>
                                                setSelectedDay(c.col)
                                            }
                                        >
                                            {c.col === column.col
                                                ? 'Dibuka'
                                                : 'Buka'}
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        );
    };

    const renderMaturity = () => (
        <table className="excel-sheet w-full min-w-[760px] border-collapse text-sm">
            <thead className="bg-yellow-200 text-center text-[12px] font-semibold text-slate-900">
                <tr>
                    <th className={`${th} w-16`}>NO</th>
                    <th className={th}>{sheet.row_label}</th>
                    <th className={`${th} w-64`}>LEVEL</th>
                    {can_write && <th className={`${th} w-9`} />}
                </tr>
            </thead>
            <tbody>
                <tr className="font-semibold italic">
                    <td className={`${td} p-1 text-center`}>D</td>
                    <td
                        colSpan={2 + (can_write ? 1 : 0)}
                        className={`${td} p-1`}
                    >
                        LOGISTIK
                    </td>
                </tr>
                {sections.map((section) => (
                    <Fragment key={section.key}>
                        <tr className="bg-muted/50 font-semibold italic">
                            <td className={`${td} p-1 text-center`}>
                                {section.number}
                            </td>
                            <td
                                colSpan={2 + (can_write ? 1 : 0)}
                                className={`${td} p-1`}
                            >
                                <div className="flex items-center justify-between">
                                    {section.title}
                                    {can_write && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            className="h-6 gap-1 text-xs not-italic"
                                            onClick={() => addRow(section.key)}
                                        >
                                            <Plus className="size-3.5" />
                                            Tambah Item
                                        </Button>
                                    )}
                                </div>
                            </td>
                        </tr>
                        {rows.map((row, index) => {
                            if (row.section !== section.key) {
                                return null;
                            }

                            const level = maturityLevel(row);
                            const number = rows
                                .slice(0, index + 1)
                                .filter(
                                    (r) => r.section === section.key,
                                ).length;

                            return (
                                <tr key={index}>
                                    <td className={`${td} p-1 text-center`}>
                                        {number}
                                    </td>
                                    <td className={`${td} p-0`}>
                                        {namaInput(index)}
                                    </td>
                                    <td className={`${td} p-1`}>
                                        <div className="flex justify-center">
                                            {columns.map((column) => (
                                                <button
                                                    key={column.col}
                                                    type="button"
                                                    disabled={!can_write}
                                                    onClick={() =>
                                                        updateRow(index, {
                                                            days:
                                                                level ===
                                                                column.col
                                                                    ? {}
                                                                    : {
                                                                          [String(
                                                                              column.col,
                                                                          )]:
                                                                              'L',
                                                                      },
                                                        })
                                                    }
                                                    className={`size-8 border border-slate-500 text-sm font-semibold first:rounded-l last:rounded-r ${level === column.col ? 'bg-[#ffd966] text-slate-900' : 'hover:bg-muted'}`}
                                                    aria-label={`Level ${column.col}`}
                                                >
                                                    {column.col}
                                                </button>
                                            ))}
                                        </div>
                                    </td>
                                    {removeButton(index)}
                                </tr>
                            );
                        })}
                    </Fragment>
                ))}
            </tbody>
        </table>
    );

    // Phones get a per-date card layout of the same sheet (same state & save).
    if (compact) {
        // Patrol Checklist: the operator Patrol Check entry flow (user, 2026-12-03).
        // Inspeksi 5S5R: the operator Program 5S 5R entry flow (user, 2026-12-03).
        const MobileSheet =
            sheet.layout === 'patrol'
                ? LogistikPatrolCheckMobile
                : sheet.layout === 'checklist'
                  ? LogistikChecklist5s5rMobile
                  : LogistikSheetMobile;

        return (
            <>
                <Head title={sheet.title} />
                <InputDraftNotice draft={draft} className="mx-3 mt-3" />
                <MobileSheet
                    sheet={sheet}
                    sections={sections}
                    codes={codes}
                    columns={columns}
                    rows={rows}
                    unit={unit}
                    filters={filters}
                    options={options}
                    periodLabel={periodLabel}
                    hasSaved={has_saved}
                    canWrite={editable}
                    dirty={dirty}
                    saving={saving}
                    exporting={exporting}
                    uploads={uploads}
                    onVisit={visit}
                    onSetCode={setCode}
                    onUpdateRow={updateRow}
                    onAddRow={addRow}
                    onRemoveRow={removeRow}
                    onAddPhotos={addPhotos}
                    onRemoveKeptPhoto={removeKeptPhoto}
                    onRemoveNewPhoto={removeNewPhoto}
                    onSave={save}
                    onExportExcel={exportExcel}
                    pdfUrl={routes.pdf({ query }).url}
                />
            </>
        );
    }

    const legend: Record<JadwalSheetDef['layout'], string> = {
        kegiatan: `Klik sel tanggal: kosong → biru (rencana) → ${DONE_MARK} (realisasi). ${DRAG_HINT} Target kosong = jumlah rencana.`,
        pelaksana: `Klik sel baris RENCANA untuk menandai rencana, baris REALISASI untuk menandai terlaksana. ${DRAG_HINT} Target kosong = jumlah rencana.`,
        shift: `Data ditarik otomatis dari absensi & jadwal kerja personil Logistik pada unit ini (tidak diinput manual). ${Object.entries(
            codes,
        )
            .map(([key, label]) => `${key} = ${label}`)
            .join(' · ')}.`,
        ik: `Klik sel bulan: kosong → biru (rencana) → ${DONE_MARK} (realisasi). ${DRAG_HINT} Rencana = IK yang dijadwalkan, Realisasi = IK yang selesai dibuat.`,
        patrol: `Klik sel tanggal: kosong → N (${codes.N ?? 'normal'}) → T (${codes.T ?? 'tidak normal'}). ${DRAG_HINT} RNC kosong = jumlah hari dalam bulan.`,
        aplikasi: `Klik sel tanggal untuk menandai data sudah diinput (${DONE_MARK}). ${DRAG_HINT} Target kosong = jumlah hari dalam bulan.`,
        checklist: `Pilih tanggal, lalu centang item yang dilaksanakan pada tanggal itu dan lampirkan hingga ${sheet.evidence} foto eviden per item untuk sebulan. Rencana kosong = ${sheet.default_target}. PDF dan Excel memuat semua tanggal.`,
        maturity:
            'Pilih level 0–5 untuk setiap item (klik lagi untuk mengosongkan).',
    };

    return (
        <>
            <Head title={sheet.title} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={sheet.title}
                    description={`${sheet.description} — ${unit.name} · ${periodLabel}.`}
                />
                <InputDraftNotice draft={draft} />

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
                    {!sheet.yearly && (
                        <OperasiSelect
                            label="Bulan"
                            value={String(filters.month)}
                            onChange={(value) =>
                                visit({ month: Number(value) })
                            }
                            options={OPERASI_MONTHS.map((label, index) => ({
                                value: String(index + 1),
                                label,
                            }))}
                        />
                    )}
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
                    {sheet.layout === 'checklist' && (
                        <DaySelect
                            days={columns.map((column) => ({
                                day: column.col,
                                label: dayLabel(column),
                                filled: rows.some(
                                    (row) => code(row, column.col) === 'D',
                                ),
                            }))}
                            value={selectedDay}
                            onChange={setSelectedDay}
                        />
                    )}
                    {dirty && (
                        <span className="pb-2 text-[13px] text-amber-600">
                            Ada perubahan belum disimpan.
                        </span>
                    )}
                    <ExportActions
                        pdfUrl={routes.pdf({ query }).url}
                        name={sheet.title}
                        dirty={dirty}
                    >
                        <Button
                            variant="outline"
                            onClick={() => router.get(routes.menu().url, query)}
                        >
                            Kembali
                        </Button>
                        {editable && hasAutoFill && (
                            <Button
                                variant="outline"
                                onClick={autoFill}
                                disabled={saving || autoFilling}
                                className="gap-1.5"
                                title="Isi otomatis RENCANA (R) setiap Senin & Jumat yang masuk Shift Pagi di Jadwal Shift"
                            >
                                <CalendarCheck className="size-4 text-primary" />
                                {autoFilling
                                    ? 'Mengisi…'
                                    : 'Isi Otomatis (Senin & Jumat)'}
                            </Button>
                        )}
                        {editable && (
                            <Button
                                onClick={() => save()}
                                disabled={saving || autoFilling || !dirty}
                                className="gap-1.5"
                            >
                                <Save className="size-4" />
                                {saving ? 'Menyimpan…' : 'Simpan'}
                            </Button>
                        )}
                    </ExportActions>
                </div>

                <p className="text-[13px] text-muted-foreground">
                    {!has_saved &&
                        !isAutoShift &&
                        'Belum ada data tersimpan untuk periode ini — isian bawaan sudah disiapkan. '}
                    {legend[sheet.layout]}
                    {isAutoShift &&
                        !has_saved &&
                        rows.length > 0 &&
                        ' Belum ada catatan absensi atau jadwal kerja pada periode ini.'}
                </p>

                <div className="overflow-x-auto rounded-md border border-border bg-card">
                    {sheet.layout === 'kegiatan' && renderKegiatan()}
                    {sheet.layout === 'pelaksana' && renderPelaksana()}
                    {sheet.layout === 'shift' && renderShift()}
                    {sheet.layout === 'ik' && renderIk()}
                    {sheet.layout === 'patrol' && renderPatrol()}
                    {sheet.layout === 'aplikasi' && renderAplikasi()}
                    {sheet.layout === 'checklist' && renderChecklist()}
                    {sheet.layout === 'maturity' && renderMaturity()}
                </div>

                {editable &&
                    !['kegiatan', 'checklist', 'maturity'].includes(
                        sheet.layout,
                    ) && (
                        <div>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => addRow()}
                                className="gap-1.5"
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

/**
 * Breadcrumbs of a Logistik sheet page: jadwal sheets live in
 * pages/logistik/jadwal/{sheet}/index.tsx, input sheets in
 * pages/logistik/input/{sheet}/index.tsx.
 */
export function logistikSheetBreadcrumbs(
    menu: 'jadwal' | 'input',
    sheetKey: string,
    title: string,
) {
    return [
        { title: 'Dashboard', href: dashboard() },
        menu === 'input'
            ? { title: 'Input Logistik & Gudang', href: logistikInput.index() }
            : {
                  title: 'Jadwal Logistik & Gudang',
                  href: logistikJadwal.index(),
              },
        {
            title,
            href:
                menu === 'input'
                    ? inputSheet.index(sheetKey)
                    : jadwalSheet.index(sheetKey),
        },
    ];
}
