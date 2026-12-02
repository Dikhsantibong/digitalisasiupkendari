import { Head, router } from '@inertiajs/react';
import {
    Activity,
    ArrowLeft,
    CalendarCheck,
    Check,
    CheckCheck,
    FileSpreadsheet,
    Pencil,
    Plus,
    Printer,
    RotateCcw,
    Save,
    Sparkles,
    Trash2,
    UserCheck,
} from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import { toast } from 'sonner';
import { EmployeePicPicker } from '@/components/jadwal/employee-picker';
import type { EmployeeOption } from '@/components/jadwal/employee-picker';
import {
    MobileTimelineForm,
    RENC_REAL,
    TimelineField,
} from '@/components/mobile/timeline-form';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { AutoWrapCellInput } from '@/components/ui/auto-wrap-input';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { normalizeRencRealRows, toDayList } from '@/lib/day-list';
import {
    buildDocumentHeader,
    createSheet,
    downloadWorkbook,
    mergeCells,
    paintSheet,
    setColWidths,
    SPECS,
    XLSX_COLORS,
} from '@/lib/jadwal-excel';
import { dashboard } from '@/routes';
import type { IdName } from '@/types';

type DayInfo = {
    day: number;
    dow: string;
    is_sunday: boolean;
    is_weekend: boolean;
    is_holiday: boolean;
    is_red: boolean;
    holiday?: string | null;
};

type Program5s5rRow = {
    id: number | null;
    employee_id?: number | null;
    no_urut: number;
    uraian: string;
    rencana: number[];
    realisasi: number[];
    realisasi_manual?: number[];
    realisasi_input?: number[];
    target: number;
    keterangan?: string | null;
    sort_order?: number;
};

type Props = {
    unit: {
        id: number;
        name: string;
        service_unit_id: number | null;
        service_unit_name: string | null;
    };
    filters: {
        unit_id: number;
        month: number;
        year: number;
    };
    options: {
        units: IdName[];
        years: number[];
        employees?: EmployeeOption[];
    };
    days: DayInfo[];
    rows: Program5s5rRow[];
    can_write: boolean;
};

const PRINT_CSS = `
@media print {
    body {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .no-print {
        display: none !important;
    }
    .print-container {
        padding: 0 !important;
        margin: 0 !important;
    }
}
`;

export default function PdmJadwalProgram5s5rIndex({
    unit,
    filters,
    options,
    days,
    rows: initialRows,
    can_write,
}: Props) {
    const [rows, setRows] = useState<Program5s5rRow[]>(() =>
        normalizeRencRealRows(initialRows),
    );
    const [dirty, setDirty] = useState(false);
    const compact = useCompactLayout();
    const [mobileEditing, setMobileEditing] = useState(false);
    const [isSaving, setIsSaving] = useState(false);
    const [autoFilling, setAutoFilling] = useState(false);

    // Modal States
    const [addDialogOpen, setAddDialogOpen] = useState(false);
    const [editDialogOpen, setEditDialogOpen] = useState(false);
    const [editingRowIndex, setEditingRowIndex] = useState<number | null>(null);

    // Add Form State
    const [newUraian, setNewUraian] = useState('');
    const [newTarget, setNewTarget] = useState(4);
    const [newEmployeeId, setNewEmployeeId] = useState<number | null>(null);

    // Edit Form State
    const [editForm, setEditForm] = useState<{
        no_urut: number;
        uraian: string;
        target: number;
        employee_id: number | null;
    }>({
        no_urut: 1,
        uraian: '',
        target: 4,
        employee_id: null,
    });

    const month_name =
        OPERASI_MONTHS[filters.month - 1] ?? `Bulan ${filters.month}`;

    const visit = (patch: Partial<Props['filters']>) => {
        router.get(
            '/pdm/jadwal/program-5s-5r',
            { ...filters, ...patch },
            { preserveState: false, preserveScroll: true },
        );
    };

    // Toggle a day in Rencana or Realisasi
    const handleToggleDay = (
        rowIndex: number,
        type: 'rencana' | 'realisasi',
        day: number,
    ) => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r, idx) => {
                if (idx !== rowIndex) {
                    return r;
                }

                if (type === 'realisasi') {
                    const synced = r.realisasi_input ?? [];

                    if (synced.includes(day)) {
                        return r;
                    }

                    const manualList = toDayList(
                        r.realisasi_manual ?? r.realisasi,
                    );
                    const isMarked = manualList.includes(day);
                    const nextManual = isMarked
                        ? manualList.filter((d) => d !== day)
                        : [...manualList, day].sort((a, b) => a - b);
                    const nextReal = Array.from(
                        new Set([...nextManual, ...synced]),
                    ).sort((a, b) => a - b);

                    return {
                        ...r,
                        realisasi_manual: nextManual,
                        realisasi: nextReal,
                    };
                }

                const currentList = toDayList(r[type]);
                const isMarked = currentList.includes(day);
                const nextList = isMarked
                    ? currentList.filter((d) => d !== day)
                    : [...currentList, day].sort((a, b) => a - b);

                return {
                    ...r,
                    [type]: nextList,
                };
            }),
        );
        setDirty(true);
    };

    // Quick Action: Toggle all workdays for Rencana or Realisasi
    const handleCheckAllWorkdays = (
        rowIndex: number,
        type: 'rencana' | 'realisasi',
    ) => {
        if (!can_write) {
            return;
        }

        const workdays = days.filter((d) => !d.is_red).map((d) => d.day);

        setRows((prev) =>
            prev.map((r, idx) => {
                if (idx !== rowIndex) {
                    return r;
                }

                if (type === 'realisasi') {
                    const synced = r.realisasi_input ?? [];
                    const merged = Array.from(
                        new Set([...workdays, ...synced]),
                    ).sort((a, b) => a - b);

                    return {
                        ...r,
                        realisasi_manual: workdays,
                        realisasi: merged,
                    };
                }

                return {
                    ...r,
                    rencana: workdays,
                };
            }),
        );
        setDirty(true);
        toast.success(
            `Semua hari kerja ${type.toUpperCase()} berhasil diceklis.`,
        );
    };

    // Clear all days for an item
    const handleClearAllDays = (rowIndex: number) => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r, idx) => {
                if (idx !== rowIndex) {
                    return r;
                }

                return {
                    ...r,
                    rencana: [],
                    realisasi_manual: [],
                    realisasi: [...(r.realisasi_input ?? [])],
                };
            }),
        );
        setDirty(true);
        toast.info('Checklist rencana & realisasi berhasil dikosongkan.');
    };

    // Update target inline
    const handleUpdateTarget = (rowIndex: number, target: number) => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r, idx) =>
                idx === rowIndex ? { ...r, target: Math.max(0, target) } : r,
            ),
        );
        setDirty(true);
    };

    // Update uraian inline
    const handleUpdateUraian = (rowIndex: number, uraian: string) => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r, idx) => (idx === rowIndex ? { ...r, uraian } : r)),
        );
        setDirty(true);
    };

    // Delete a row
    const handleDeleteRow = (rowIndex: number) => {
        if (!can_write) {
            return;
        }

        const targetRow = rows[rowIndex];

        if (!targetRow) {
            return;
        }

        setRows((prev) => prev.filter((_, idx) => idx !== rowIndex));
        setDirty(true);
        toast.success(`Kegiatan ${targetRow.uraian} berhasil dihapus.`);
    };

    // Update employee PIC inline
    const handleUpdateEmployeeId = (
        rowIndex: number,
        employeeId: number | null,
    ) => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r, idx) =>
                idx === rowIndex ? { ...r, employee_id: employeeId } : r,
            ),
        );
        setDirty(true);
    };

    // Open Edit Modal
    const openEditRowModal = (rowIndex: number) => {
        const row = rows[rowIndex];

        if (!row) {
            return;
        }

        setEditingRowIndex(rowIndex);
        setEditForm({
            no_urut: row.no_urut,
            uraian: row.uraian,
            target: row.target,
            employee_id: row.employee_id ?? null,
        });
        setEditDialogOpen(true);
    };

    // Save Edit Row
    const handleSaveEditRow = () => {
        if (editingRowIndex === null || !editForm.uraian.trim()) {
            return;
        }

        setRows((prev) =>
            prev.map((r, idx) =>
                idx === editingRowIndex
                    ? {
                          ...r,
                          no_urut: editForm.no_urut,
                          uraian: editForm.uraian.trim(),
                          target: Math.max(0, editForm.target),
                          employee_id: editForm.employee_id,
                      }
                    : r,
            ),
        );

        setEditDialogOpen(false);
        setEditingRowIndex(null);
        setDirty(true);
        toast.success('Detail kegiatan berhasil diperbarui.');
    };

    // Handle adding a new row
    const handleAddRow = () => {
        if (!newUraian.trim()) {
            return;
        }

        const newRow: Program5s5rRow = {
            id: null,
            employee_id: newEmployeeId,
            no_urut: rows.length + 1,
            uraian: newUraian.trim(),
            rencana: [],
            realisasi: [],
            realisasi_manual: [],
            realisasi_input: [],
            target: newTarget,
            sort_order: rows.length,
        };

        setRows([...rows, newRow]);
        setAddDialogOpen(false);
        setNewUraian('');
        setNewTarget(4);
        setNewEmployeeId(null);
        setDirty(true);
        toast.success(`Kegiatan 5S5R "${newUraian}" berhasil ditambahkan.`);
    };

    // Reset rows to initial state
    const handleReset = () => {
        setRows(normalizeRencRealRows(initialRows));
        setDirty(false);
        toast.info('Perubahan dibatalkan ke data terakhir yang tersimpan.');
    };

    // Save rows to server
    const handleSave = () => {
        setIsSaving(true);
        router.post(
            '/pdm/jadwal/program-5s-5r',
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                rows: rows.map((r, idx) => ({
                    ...r,
                    realisasi: r.realisasi_manual ?? r.realisasi,
                    sort_order: idx,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setDirty(false);
                    toast.success(
                        'Jadwal Pelaksanaan 5S5R PdM Pembangkit berhasil disimpan.',
                    );
                },
                onError: () => {
                    toast.error('Gagal menyimpan jadwal ke server.');
                },
                onFinish: () => setIsSaving(false),
            },
        );
    };

    const handleAutoFill = () => {
        if (!can_write) {
            return;
        }

        setAutoFilling(true);
        router.post(
            '/pdm/jadwal/program-5s-5r/auto-fill',
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                rows: rows
                    .filter((r) => r.uraian.trim() !== '')
                    .map((r, idx) => ({
                        ...r,
                        realisasi: r.realisasi_manual ?? r.realisasi,
                        sort_order: idx,
                    })),
            },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    const next = (page.props as unknown as Props).rows;
                    setRows(normalizeRencRealRows(next));
                    setDirty(false);
                },
                onFinish: () => setAutoFilling(false),
            },
        );
    };

    // Export to Excel matching reference layout
    const handleExportExcel = async () => {
        const headerRows: (string | number)[][] = [[], [], [], []];

        // Header Row 1 (row 4): Day abbreviations
        const rowH1: (string | number)[] = [
            'URAIAN',
            'RENCANA / REALISASI',
            ...days.map((d) => d.dow),
            'RENCANA',
            'TARGET',
            'REALISASI',
            'A. KINERJA',
        ];
        headerRows.push(rowH1);

        // Header Row 2 (row 5): Day numbers
        const rowH2: (string | number)[] = [
            '',
            '',
            ...days.map((d) => d.day),
            '',
            '',
            '',
            '',
        ];
        headerRows.push(rowH2);

        // Data Rows: 2 sub-rows per item
        rows.forEach((r) => {
            const rencList = r.rencana || [];
            const realList = r.realisasi || [];
            const target = r.target;
            const realisasi = realList.length;
            const kinerja =
                target > 0
                    ? `${Math.round((realisasi / target) * 100)}%`
                    : '0%';

            // Row 1: RENCANA
            const rowRencana: (string | number)[] = [
                r.uraian,
                'RENCANA',
                ...days.map((d) => (rencList.includes(d.day) ? 1 : '')),
                rencList.length,
                target,
                realisasi,
                kinerja,
            ];
            headerRows.push(rowRencana);

            // Row 2: REALISASI
            const rowRealisasi: (string | number)[] = [
                '',
                'REALISASI',
                ...days.map((d) => (realList.includes(d.day) ? 1 : '')),
                '',
                '',
                '',
                '',
            ];
            headerRows.push(rowRealisasi);
        });

        const { workbook, worksheet: ws } = createSheet(
            'Jadwal_5S5R_PdM',
            headerRows,
        );

        const dayStart = 2;
        const dayEnd = dayStart + days.length - 1;
        const colRencana = dayStart + days.length;
        const colTarget = colRencana + 1;
        const colRealisasi = colRencana + 2;
        const colKinerja = colRencana + 3;
        const totalCols = colKinerja + 1;
        const headerTop = 4;
        const headerBottom = 5;
        const dataStart = 6;

        paintSheet(ws, headerRows.length, totalCols, (r, c) => {
            if (r < 4) {
                return null;
            }

            // Orange headers
            if (r === headerTop || r === headerBottom) {
                return {
                    fill: XLSX_COLORS.orange,
                    color: XLSX_COLORS.white,
                    bold: true,
                    align: 'center',
                    valign: 'center',
                    border: true,
                };
            }

            if (r >= dataStart) {
                const subRowIdx = r - dataStart;
                const isRencanaRow = subRowIdx % 2 === 0;

                // Uraian column
                if (c === 0) {
                    return { ...SPECS.cellLeft, bold: true };
                }

                // Sub-label column (RENCANA / REALISASI)
                if (c === 1) {
                    return { ...SPECS.cell, bold: true, size: 8 };
                }

                // Days
                if (c >= dayStart && c <= dayEnd) {
                    const day = days[c - dayStart];
                    const val = headerRows[r]?.[c];
                    const bg = day?.is_red
                        ? XLSX_COLORS.redLight
                        : XLSX_COLORS.white;

                    if (val === 1) {
                        return isRencanaRow
                            ? {
                                  fill: XLSX_COLORS.amber,
                                  bold: true,
                                  align: 'center',
                                  valign: 'center',
                                  border: true,
                              }
                            : {
                                  fill: XLSX_COLORS.emerald,
                                  bold: true,
                                  align: 'center',
                                  valign: 'center',
                                  border: true,
                              };
                    }

                    return { ...SPECS.cell, fill: bg };
                }

                // TARGET (red text)
                if (c === colTarget) {
                    return {
                        fill: XLSX_COLORS.white,
                        color: XLSX_COLORS.red600,
                        bold: true,
                        align: 'center',
                        valign: 'center',
                        border: true,
                    };
                }

                // Summary columns
                return { ...SPECS.cell, bold: true };
            }

            return null;
        });

        // Merges for header
        mergeCells(ws, headerTop, 0, headerBottom, 0); // URAIAN
        mergeCells(ws, headerTop, 1, headerBottom, 1); // RENCANA / REALISASI
        mergeCells(ws, headerTop, colRencana, headerBottom, colRencana); // RENCANA
        mergeCells(ws, headerTop, colTarget, headerBottom, colTarget); // TARGET
        mergeCells(ws, headerTop, colRealisasi, headerBottom, colRealisasi); // REALISASI
        mergeCells(ws, headerTop, colKinerja, headerBottom, colKinerja); // A. KINERJA

        // Merges for data rows (each item spans 2 rows)
        rows.forEach((_, idx) => {
            const rowTop = dataStart + idx * 2;
            const rowBottom = rowTop + 1;
            mergeCells(ws, rowTop, 0, rowBottom, 0); // URAIAN
            mergeCells(ws, rowTop, colRencana, rowBottom, colRencana); // RENCANA
            mergeCells(ws, rowTop, colTarget, rowBottom, colTarget); // TARGET
            mergeCells(ws, rowTop, colRealisasi, rowBottom, colRealisasi); // REALISASI
            mergeCells(ws, rowTop, colKinerja, rowBottom, colKinerja); // A. KINERJA
        });

        const colWidths = [
            26,
            15,
            ...Array(days.length).fill(3.2),
            9,
            9,
            10,
            11,
        ];
        setColWidths(ws, colWidths);

        await buildDocumentHeader(
            { workbook, worksheet: ws },
            {
                totalCols,
                colWidths,
                titleLines: [
                    'JASA PENDUKUNG TEKNIS UP KENDARI 11 SITE & 6 SITE -KIT',
                    `LAPORAN PROJECT SENTRAL PLTD/PLTG/PLTM ${unit.name.toUpperCase()}`,
                    'BAGIAN PdM & MATLEV',
                ],
                barTitle: `JADWAL PELAKSANAAN 5S5R PdM PEMBANGKIT - ${month_name.toUpperCase()} ${filters.year}`,
            },
        );

        await downloadWorkbook(
            workbook,
            `Jadwal_Pelaksanaan_5S5R_PdM_${unit.name.replace(/\s+/g, '_')}_${filters.month}_${filters.year}.xlsx`,
        );
    };

    // Overall KPI statistics
    const stats = useMemo(() => {
        const totalItems = rows.length;
        const totalRencana = rows.reduce(
            (acc, r) => acc + (r.rencana || []).length,
            0,
        );
        const totalRealisasi = rows.reduce(
            (acc, r) => acc + (r.realisasi || []).length,
            0,
        );
        const totalTarget = rows.reduce((acc, r) => acc + r.target, 0);
        const avgKinerja =
            totalTarget > 0
                ? Math.round((totalRealisasi / totalTarget) * 100)
                : 0;

        return {
            totalItems,
            totalRencana,
            totalRealisasi,
            totalTarget,
            avgKinerja,
        };
    }, [rows]);

    return (
        <>
            <Head title={`Jadwal Pelaksanaan 5S5R PdM - ${unit.name}`} />
            <style>{PRINT_CSS}</style>

            <div className="print-container flex flex-1 flex-col gap-4 p-4 md:p-6">
                {/* Header & Actions */}
                <div className="no-print flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div className="flex items-center gap-2">
                            <Button
                                variant="ghost"
                                size="icon"
                                onClick={() => router.get('/pdm/jadwal')}
                                className="size-8"
                                title="Kembali ke Menu Jadwal"
                            >
                                <ArrowLeft className="size-4" />
                            </Button>
                            <h1 className="text-xl font-bold tracking-tight text-foreground">
                                Jadwal Pelaksanaan 5S5R PdM Pembangkit
                            </h1>
                        </div>
                        <p className="mt-0.5 pl-10 text-xs text-muted-foreground">
                            Unit:{' '}
                            <strong className="text-foreground">
                                {unit.name}
                            </strong>{' '}
                            • Periode:{' '}
                            <strong className="text-foreground">
                                {month_name} {filters.year}
                            </strong>{' '}
                            • Ringkas, Rapi, Resik, Rawat, Rajin di Lingkungan
                            PdM
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {dirty && (
                            <span className="rounded-full border border-amber-300 bg-amber-100 px-2.5 py-0.5 text-[11px] font-medium text-amber-800 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-300">
                                Ada perubahan belum disimpan
                            </span>
                        )}
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={handleExportExcel}
                            className="h-8 gap-1.5 border-emerald-600/30 text-xs text-emerald-700 hover:bg-emerald-50 dark:text-emerald-400 dark:hover:bg-emerald-950/30"
                        >
                            <FileSpreadsheet className="size-3.5" />
                            Unduh Excel
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                window.open(
                                    `/pdm/jadwal/program-5s-5r/pdf?unit_id=${filters.unit_id}&month=${filters.month}&year=${filters.year}`,
                                    '_blank',
                                )
                            }
                            className="h-8 gap-1.5 text-xs"
                        >
                            <Printer className="size-3.5" />
                            Cetak / PDF
                        </Button>
                        {can_write && dirty && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={handleReset}
                                disabled={isSaving}
                                className="h-8 gap-1.5 text-xs text-muted-foreground hover:text-foreground"
                            >
                                Batal
                            </Button>
                        )}
                        {can_write && (
                            <>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={handleAutoFill}
                                    disabled={isSaving || autoFilling}
                                    className="h-8 gap-1.5 text-xs"
                                    title="Isi otomatis RENCANA sesuai Jadwal Shift Pagi (1 kali 1 hari)"
                                >
                                    <CalendarCheck className="size-3.5 text-primary" />
                                    {autoFilling
                                        ? 'Mengisi...'
                                        : 'Isi Otomatis (Shift Pagi)'}
                                </Button>
                                <Button
                                    size="sm"
                                    onClick={handleSave}
                                    disabled={isSaving || autoFilling}
                                    className="h-8 gap-1.5 text-xs font-semibold"
                                >
                                    <Save className="size-3.5" />
                                    {isSaving
                                        ? 'Menyimpan...'
                                        : 'Simpan Jadwal'}
                                </Button>
                            </>
                        )}
                    </div>
                </div>

                {/* Filter Bar */}
                <div className="no-print flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3 shadow-xs">
                    <OperasiSelect
                        label="Unit Pembangkit"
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
                </div>

                {/* KPI Overview Cards */}
                <div className="no-print grid grid-cols-2 gap-3 md:grid-cols-4">
                    <Card className="px-3 py-2.5">
                        <div className="flex items-center gap-2">
                            <Sparkles className="size-4 text-primary" />
                            <span className="text-xs text-muted-foreground">
                                Total Kegiatan 5S5R
                            </span>
                        </div>
                        <div className="mt-1 text-lg font-bold">
                            {stats.totalItems} Uraian
                        </div>
                    </Card>
                    <Card className="px-3 py-2.5">
                        <div className="flex items-center gap-2">
                            <Activity className="size-4 text-amber-600" />
                            <span className="text-xs text-muted-foreground">
                                Total Checklist Rencana
                            </span>
                        </div>
                        <div className="mt-1 text-lg font-bold">
                            {stats.totalRencana} Hari
                        </div>
                    </Card>
                    <Card className="px-3 py-2.5">
                        <div className="flex items-center gap-2">
                            <Check className="size-4 text-emerald-600" />
                            <span className="text-xs text-muted-foreground">
                                Total Realisasi Terlaksana
                            </span>
                        </div>
                        <div className="mt-1 text-lg font-bold text-emerald-600 dark:text-emerald-400">
                            {stats.totalRealisasi} Hari
                        </div>
                    </Card>
                    <Card className="px-3 py-2.5">
                        <div className="flex items-center gap-2">
                            <UserCheck className="size-4 text-blue-600" />
                            <span className="text-xs text-muted-foreground">
                                Rata-rata Kinerja
                            </span>
                        </div>
                        <div className="mt-1 text-lg font-bold text-emerald-600 dark:text-emerald-400">
                            {stats.avgKinerja}%
                        </div>
                    </Card>
                </div>

                {/* Main Table Wrapper */}
                <div className="overflow-hidden rounded-md border border-border bg-card shadow-xs">
                    {/* Header in View */}
                    <div className="border-b border-border bg-muted/10 p-4 text-center">
                        <div className="text-xs font-bold tracking-wider text-muted-foreground uppercase">
                            Jasa Pendukung Teknis UP Kendari 11 Site &amp; 6
                            Site -KIT
                        </div>
                        <div className="text-sm font-semibold text-foreground uppercase">
                            Laporan Project Sentral PLTD/PLTG/PLTM {unit.name}
                        </div>
                        <div className="mt-0.5 text-base font-bold tracking-tight text-foreground uppercase">
                            Jadwal Pelaksanaan 5S5R PdM Pembangkit -{' '}
                            {month_name} {filters.year}
                        </div>
                    </div>

                    <div className="overflow-x-auto">
                        {compact ? (
                            <div className="p-3">
                                <MobileTimelineForm<Program5s5rRow>
                                    days={days}
                                    rows={rows}
                                    rowKey={(row, index) =>
                                        row.id ?? `new-${index}`
                                    }
                                    title={(row) =>
                                        row.uraian || 'Program baru'
                                    }
                                    categories={RENC_REAL}
                                    isOn={(row, category, day) =>
                                        toDayList(
                                            category === 'rencana'
                                                ? row.rencana
                                                : row.realisasi,
                                        ).includes(day)
                                    }
                                    onToggle={(row, category, day) =>
                                        handleToggleDay(
                                            rows.indexOf(row),
                                            category as 'rencana' | 'realisasi',
                                            day,
                                        )
                                    }
                                    details={(row, index) => (
                                        <>
                                            <TimelineField
                                                label="Uraian"
                                                value={row.uraian}
                                                onChange={(v) =>
                                                    handleUpdateUraian(index, v)
                                                }
                                                readOnly={!can_write}
                                            />
                                            <TimelineField
                                                label="Target"
                                                type="number"
                                                value={row.target}
                                                onChange={(v) =>
                                                    handleUpdateTarget(
                                                        index,
                                                        Number(v),
                                                    )
                                                }
                                                readOnly={!can_write}
                                            />
                                            <div className="space-y-1">
                                                <span className="text-[11px] font-medium text-muted-foreground">
                                                    PIC Pegawai
                                                </span>
                                                <div>
                                                    <EmployeePicPicker
                                                        employees={
                                                            options.employees
                                                        }
                                                        employeeId={
                                                            row.employee_id
                                                        }
                                                        onSelect={(id) =>
                                                            handleUpdateEmployeeId(
                                                                index,
                                                                id,
                                                            )
                                                        }
                                                        disabled={!can_write}
                                                        variant="badge"
                                                    />
                                                </div>
                                            </div>
                                        </>
                                    )}
                                    summary={(row) =>
                                        `Target ${row.target} · Rencana ${toDayList(row.rencana).length} · Realisasi ${toDayList(row.realisasi).length}`
                                    }
                                    onRemove={(_row, index) =>
                                        handleDeleteRow(index)
                                    }
                                    readOnly={!can_write}
                                    editing={mobileEditing}
                                    onEditingChange={setMobileEditing}
                                    empty="Belum ada program 5S 5R."
                                />
                            </div>
                        ) : (
                            <table className="excel-sheet w-full min-w-[1550px] border-collapse text-xs">
                                <thead>
                                    <tr className="border-b border-border bg-[#ed7d31] text-white">
                                        <th
                                            rowSpan={2}
                                            className="w-10 min-w-10 border-r border-[#d96a20] px-2 py-2 text-center font-bold"
                                        >
                                            No.
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-[280px] min-w-[280px] border-r border-[#d96a20] px-3 py-2 text-left font-bold whitespace-normal"
                                        >
                                            URAIAN
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-24 min-w-24 border-r border-[#d96a20] px-2 py-2 text-center font-bold"
                                        >
                                            RENCANA / REALISASI
                                        </th>
                                        {days.map((d) => (
                                            <th
                                                key={`dow-${d.day}`}
                                                className="w-8 min-w-8 border-r border-[#d96a20] py-1 text-center text-[10px] font-bold"
                                            >
                                                {d.dow}
                                            </th>
                                        ))}
                                        <th
                                            rowSpan={2}
                                            className="w-16 min-w-16 border-r border-[#d96a20] px-1 py-2 text-center font-bold"
                                        >
                                            RENCANA
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-14 min-w-14 border-r border-[#d96a20] px-1 py-2 text-center font-bold"
                                        >
                                            TARGET
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-16 min-w-16 border-r border-[#d96a20] px-1 py-2 text-center font-bold"
                                        >
                                            REALISASI
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-16 min-w-16 border-r border-[#d96a20] px-1 py-2 text-center font-bold"
                                        >
                                            A. KINERJA
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="no-print w-20 min-w-20 px-2 py-2 text-center font-bold"
                                        >
                                            Aksi
                                        </th>
                                    </tr>
                                    <tr className="border-b border-border bg-[#ed7d31] text-[11px] text-white">
                                        {days.map((d) => (
                                            <th
                                                key={`num-${d.day}`}
                                                title={
                                                    d.holiday ||
                                                    (d.is_weekend
                                                        ? 'Akhir Pekan'
                                                        : `Hari ke-${d.day}`)
                                                }
                                                className="w-8 min-w-8 border-r border-[#d96a20] py-0.5 text-center font-bold"
                                            >
                                                {d.day}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((row, rIdx) => {
                                        const rencList = toDayList(row.rencana);
                                        const realList = toDayList(
                                            row.realisasi,
                                        );
                                        const target = row.target;
                                        const realisasi = realList.length;
                                        const kinerja =
                                            target > 0
                                                ? Math.round(
                                                      (realisasi / target) *
                                                          100,
                                                  )
                                                : 0;

                                        return (
                                            <Fragment key={`item-${rIdx}`}>
                                                {/* Sub-row 1: RENCANA */}
                                                <tr className="border-b border-border/40 transition-colors hover:bg-muted/10">
                                                    {/* No Urut (rowSpan 2) */}
                                                    <td
                                                        rowSpan={2}
                                                        className="w-10 min-w-10 border-r border-border px-1 py-1.5 text-center font-medium text-muted-foreground"
                                                    >
                                                        {row.no_urut}
                                                    </td>

                                                    {/* Uraian (rowSpan 2) */}
                                                    <td
                                                        rowSpan={2}
                                                        className="w-[280px] min-w-[280px] border-r border-border px-2 py-1 align-middle font-semibold whitespace-normal text-foreground"
                                                    >
                                                        <AutoWrapCellInput
                                                            value={row.uraian}
                                                            onChange={(val) =>
                                                                handleUpdateUraian(
                                                                    rIdx,
                                                                    val,
                                                                )
                                                            }
                                                            placeholder="Uraian kegiatan 5S5R..."
                                                            className="font-semibold"
                                                            readOnly={
                                                                !can_write
                                                            }
                                                        />
                                                        <div className="no-print mt-1">
                                                            <EmployeePicPicker
                                                                employees={
                                                                    options.employees
                                                                }
                                                                employeeId={
                                                                    row.employee_id
                                                                }
                                                                onSelect={(
                                                                    id,
                                                                ) =>
                                                                    handleUpdateEmployeeId(
                                                                        rIdx,
                                                                        id,
                                                                    )
                                                                }
                                                                disabled={
                                                                    !can_write
                                                                }
                                                                variant="badge"
                                                            />
                                                        </div>
                                                    </td>

                                                    {/* Label RENCANA */}
                                                    <td className="w-24 min-w-24 border-r border-border bg-amber-50/50 px-2 py-1 text-center text-[11px] font-bold text-amber-700 dark:bg-amber-950/20 dark:text-amber-400">
                                                        RENCANA
                                                    </td>

                                                    {/* Days for RENCANA */}
                                                    {days.map((d) => {
                                                        const isMarked =
                                                            rencList.includes(
                                                                d.day,
                                                            );
                                                        const isRed = d.is_red;

                                                        return (
                                                            <td
                                                                key={`renc-${d.day}`}
                                                                onClick={() =>
                                                                    handleToggleDay(
                                                                        rIdx,
                                                                        'rencana',
                                                                        d.day,
                                                                    )
                                                                }
                                                                className={`w-8 min-w-8 border-r border-border p-0 text-center font-bold transition-colors ${
                                                                    isRed
                                                                        ? isMarked
                                                                            ? 'bg-amber-400 font-black text-black'
                                                                            : 'bg-red-50 text-muted-foreground/40 dark:bg-red-950/30'
                                                                        : isMarked
                                                                          ? 'bg-amber-200 font-black text-amber-950 dark:bg-amber-800 dark:text-amber-100'
                                                                          : 'text-muted-foreground/30 hover:bg-muted/40'
                                                                } ${can_write ? 'cursor-pointer select-none' : ''}`}
                                                                title={`Rencana Hari ${d.day} (${d.dow}): Klik untuk centang`}
                                                            >
                                                                <div className="flex h-6 w-full items-center justify-center">
                                                                    {isMarked
                                                                        ? '1'
                                                                        : ''}
                                                                </div>
                                                            </td>
                                                        );
                                                    })}

                                                    {/* Total Rencana (rowSpan 2) */}
                                                    <td
                                                        rowSpan={2}
                                                        className="w-16 min-w-16 border-r border-border px-1 py-1 text-center font-bold text-foreground"
                                                    >
                                                        {rencList.length}
                                                    </td>

                                                    {/* Target (rowSpan 2, Red Number) */}
                                                    <td
                                                        rowSpan={2}
                                                        className="w-14 min-w-14 border-r border-border px-1 py-1 text-center font-bold text-red-600 dark:text-red-400"
                                                    >
                                                        {can_write ? (
                                                            <input
                                                                type="number"
                                                                min={0}
                                                                max={31}
                                                                value={
                                                                    row.target
                                                                }
                                                                onChange={(e) =>
                                                                    handleUpdateTarget(
                                                                        rIdx,
                                                                        parseInt(
                                                                            e
                                                                                .target
                                                                                .value,
                                                                        ) || 0,
                                                                    )
                                                                }
                                                                className="h-6 w-11 rounded border border-input/60 bg-background text-center text-xs font-bold text-red-600 hover:border-border focus:border-primary focus:outline-none dark:text-red-400"
                                                            />
                                                        ) : (
                                                            row.target
                                                        )}
                                                    </td>

                                                    {/* Total Realisasi (rowSpan 2) */}
                                                    <td
                                                        rowSpan={2}
                                                        className="w-16 min-w-16 border-r border-border px-1 py-1 text-center font-bold text-foreground"
                                                    >
                                                        {realisasi}
                                                    </td>

                                                    {/* A. Kinerja (rowSpan 2) */}
                                                    <td
                                                        rowSpan={2}
                                                        className="w-16 min-w-16 border-r border-border px-1 py-1 text-center font-bold"
                                                    >
                                                        <span
                                                            className={
                                                                kinerja >= 80
                                                                    ? 'font-bold text-emerald-600 dark:text-emerald-400'
                                                                    : kinerja >
                                                                        0
                                                                      ? 'font-bold text-amber-600 dark:text-amber-400'
                                                                      : 'font-medium text-muted-foreground'
                                                            }
                                                        >
                                                            {kinerja}%
                                                        </span>
                                                    </td>

                                                    {/* Quick Actions (rowSpan 2) */}
                                                    <td
                                                        rowSpan={2}
                                                        className="no-print w-20 min-w-20 px-1 py-1 text-center"
                                                    >
                                                        <div className="flex items-center justify-center gap-1">
                                                            {can_write && (
                                                                <>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() =>
                                                                            handleCheckAllWorkdays(
                                                                                rIdx,
                                                                                'rencana',
                                                                            )
                                                                        }
                                                                        className="rounded p-1 text-amber-600 hover:bg-amber-100 dark:hover:bg-amber-950/40"
                                                                        title="Check semua hari kerja (Rencana)"
                                                                    >
                                                                        <CheckCheck className="size-3.5" />
                                                                    </button>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() =>
                                                                            handleClearAllDays(
                                                                                rIdx,
                                                                            )
                                                                        }
                                                                        className="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                                                                        title="Hapus semua checklist"
                                                                    >
                                                                        <RotateCcw className="size-3.5" />
                                                                    </button>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() =>
                                                                            openEditRowModal(
                                                                                rIdx,
                                                                            )
                                                                        }
                                                                        className="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                                                                        title="Ubah uraian"
                                                                    >
                                                                        <Pencil className="size-3.5" />
                                                                    </button>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() =>
                                                                            handleDeleteRow(
                                                                                rIdx,
                                                                            )
                                                                        }
                                                                        className="rounded p-1 text-destructive/70 hover:bg-destructive/10 hover:text-destructive"
                                                                        title="Hapus baris"
                                                                    >
                                                                        <Trash2 className="size-3.5" />
                                                                    </button>
                                                                </>
                                                            )}
                                                        </div>
                                                    </td>
                                                </tr>

                                                {/* Sub-row 2: REALISASI */}
                                                <tr className="border-b border-border transition-colors hover:bg-muted/10">
                                                    {/* Label REALISASI */}
                                                    <td className="w-24 min-w-24 border-r border-border bg-emerald-50/50 px-2 py-1 text-center text-[11px] font-bold text-emerald-700 dark:bg-emerald-950/20 dark:text-emerald-400">
                                                        REALISASI
                                                    </td>

                                                    {/* Days for REALISASI */}
                                                    {days.map((d) => {
                                                        const isMarked =
                                                            realList.includes(
                                                                d.day,
                                                            );
                                                        const fromInput = (
                                                            row.realisasi_input ??
                                                            []
                                                        ).includes(d.day);
                                                        const isRed = d.is_red;

                                                        return (
                                                            <td
                                                                key={`real-${d.day}`}
                                                                onClick={() =>
                                                                    handleToggleDay(
                                                                        rIdx,
                                                                        'realisasi',
                                                                        d.day,
                                                                    )
                                                                }
                                                                className={`w-8 min-w-8 border-r border-border p-0 text-center font-bold transition-colors ${
                                                                    fromInput
                                                                        ? 'bg-emerald-500/30 font-black text-emerald-900 dark:text-emerald-100'
                                                                        : isRed
                                                                          ? isMarked
                                                                              ? 'bg-emerald-500 font-black text-white'
                                                                              : 'bg-red-50 text-muted-foreground/40 dark:bg-red-950/30'
                                                                          : isMarked
                                                                            ? 'bg-emerald-200 font-black text-emerald-950 dark:bg-emerald-800 dark:text-emerald-100'
                                                                            : 'text-muted-foreground/30 hover:bg-muted/40'
                                                                } ${can_write && !fromInput ? 'cursor-pointer select-none' : 'select-none'}`}
                                                                title={
                                                                    fromInput
                                                                        ? `Realisasi Hari ${d.day} (${d.dow}): Otomatis dari Inspeksi 5S5R PdM`
                                                                        : `Realisasi Hari ${d.day} (${d.dow}): Klik untuk centang`
                                                                }
                                                            >
                                                                <div className="flex h-6 w-full items-center justify-center">
                                                                    {fromInput
                                                                        ? '✓'
                                                                        : isMarked
                                                                          ? '1'
                                                                          : ''}
                                                                </div>
                                                            </td>
                                                        );
                                                    })}
                                                </tr>
                                            </Fragment>
                                        );
                                    })}
                                </tbody>
                            </table>
                        )}
                    </div>
                </div>

                {/* Table Bottom Action: Tambah Kegiatan */}
                {can_write && (
                    <div className="no-print flex items-center justify-between">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setAddDialogOpen(true)}
                            className="gap-1.5 border-dashed text-xs"
                        >
                            <Plus className="size-3.5" />
                            Tambah Kegiatan 5S5R
                        </Button>
                    </div>
                )}
            </div>

            {/* Modal Tambah Kegiatan */}
            <Dialog open={addDialogOpen} onOpenChange={setAddDialogOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-base font-bold">
                            Tambah Kegiatan 5S5R
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            Masukkan uraian kegiatan 5S5R dan target pelaksanaan
                            dalam satu bulan.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3 py-2 text-xs">
                        <div>
                            <Label className="text-xs">Uraian Kegiatan</Label>
                            <Input
                                value={newUraian}
                                onChange={(e) => setNewUraian(e.target.value)}
                                placeholder="Contoh: RINGKAS (SEIRI)..."
                                className="mt-1 h-8 text-xs"
                            />
                        </div>
                        <div>
                            <Label className="text-xs">
                                Target Pelaksanaan (Kali)
                            </Label>
                            <Input
                                type="number"
                                min={1}
                                max={31}
                                value={newTarget}
                                onChange={(e) =>
                                    setNewTarget(parseInt(e.target.value) || 4)
                                }
                                className="mt-1 h-8 text-xs"
                            />
                        </div>
                        <div>
                            <Label className="text-xs">
                                PIC Pegawai (Opsional)
                            </Label>
                            <div className="mt-1">
                                <EmployeePicPicker
                                    employees={options.employees}
                                    employeeId={newEmployeeId}
                                    onSelect={(id) => setNewEmployeeId(id)}
                                    variant="badge"
                                />
                            </div>
                        </div>
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setAddDialogOpen(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            size="sm"
                            onClick={handleAddRow}
                            disabled={!newUraian.trim()}
                        >
                            Tambahkan
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Modal Ubah Kegiatan */}
            <Dialog open={editDialogOpen} onOpenChange={setEditDialogOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-base font-bold">
                            Ubah Detail Kegiatan
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            Perbarui nomor urut, uraian kegiatan, atau target
                            pelaksanaan.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3 py-2 text-xs">
                        <div className="grid grid-cols-4 gap-2">
                            <div className="col-span-1">
                                <Label className="text-xs">No. Urut</Label>
                                <Input
                                    type="number"
                                    min={1}
                                    value={editForm.no_urut}
                                    onChange={(e) =>
                                        setEditForm((prev) => ({
                                            ...prev,
                                            no_urut:
                                                parseInt(e.target.value) || 1,
                                        }))
                                    }
                                    className="mt-1 h-8 text-center text-xs"
                                />
                            </div>
                            <div className="col-span-3">
                                <Label className="text-xs">
                                    Target Pelaksanaan (Kali)
                                </Label>
                                <Input
                                    type="number"
                                    min={0}
                                    max={31}
                                    value={editForm.target}
                                    onChange={(e) =>
                                        setEditForm((prev) => ({
                                            ...prev,
                                            target:
                                                parseInt(e.target.value) || 0,
                                        }))
                                    }
                                    className="mt-1 h-8 text-xs"
                                />
                            </div>
                        </div>
                        <div>
                            <Label className="text-xs">Uraian Kegiatan</Label>
                            <Input
                                value={editForm.uraian}
                                onChange={(e) =>
                                    setEditForm((prev) => ({
                                        ...prev,
                                        uraian: e.target.value,
                                    }))
                                }
                                placeholder="Uraian kegiatan..."
                                className="mt-1 h-8 text-xs"
                            />
                        </div>
                        <div>
                            <Label className="text-xs">
                                PIC Pegawai (Opsional)
                            </Label>
                            <div className="mt-1">
                                <EmployeePicPicker
                                    employees={options.employees}
                                    employeeId={editForm.employee_id}
                                    onSelect={(id) =>
                                        setEditForm((prev) => ({
                                            ...prev,
                                            employee_id: id,
                                        }))
                                    }
                                    variant="badge"
                                />
                            </div>
                        </div>
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setEditDialogOpen(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            size="sm"
                            onClick={handleSaveEditRow}
                            disabled={!editForm.uraian.trim()}
                        >
                            Simpan Perubahan
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

PdmJadwalProgram5s5rIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Jadwal PdM & Maturity Level', href: '/pdm/jadwal' },
        {
            title: 'Jadwal Pelaksanaan 5S5R PdM Pembangkit',
            href: '/pdm/jadwal/program-5s-5r',
        },
    ],
};
