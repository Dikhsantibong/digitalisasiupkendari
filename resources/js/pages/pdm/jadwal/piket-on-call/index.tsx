import { Head, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Download,
    FileSpreadsheet,
    Info,
    Plus,
    Printer,
    RotateCcw,
    Save,
    Trash2,
    UserPlus,
    Users,
} from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import {
    MobileTimelineForm,
    TimelineField,
} from '@/components/mobile/timeline-form';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { AutoWrapCellInput } from '@/components/ui/auto-wrap-input';
import { Badge } from '@/components/ui/badge';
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
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useDragCells } from '@/hooks/use-drag-cells';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import type { StyleSpec } from '@/lib/jadwal-excel';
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
import { DONE_MARK } from '@/lib/jadwal-mark';
import { dashboard } from '@/routes';
import jadwal from '@/routes/pdm/jadwal';
import piketOnCall from '@/routes/pdm/jadwal/piket-on-call';
import type { IdName } from '@/types';

type DayInfo = {
    day: number;
    dow: string;
    is_weekend: boolean;
    is_holiday: boolean;
    is_red: boolean;
    holiday?: string | null;
};

type PersonnelOption = {
    id: number | null;
    employee_id: number | null;
    user_id: number | null;
    name: string;
    position: string | null;
    phone?: string;
};

type PiketRow = {
    id: number | null;
    employee_id: number | null;
    user_id?: number | null;
    nama: string;
    no_hp: string;
    kategori: string;
    target: number;
    rencana: number[];
    realisasi: number[];
    piket?: number[];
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
        /** The unit's PdM personnel (akun / pegawai PdM) — pulled from unit PdM users. */
        personnel: PersonnelOption[];
        /** PIC choices of "Tambah Personil": PdM + Pemeliharaan (Harmes, Harlist, Koordinator, asisten) + Logistik + Project Leader. */
        pic_candidates?: PersonnelOption[];
    };
    days: DayInfo[];
    rows: PiketRow[];
    can_write: boolean;
};

/** The one category of the PdM on-call sheet (App\Http\Controllers\Pdm\JadwalPiketOnCallController::KATEGORI). */
const PDM_KATEGORI = 'PDM';

const PRINT_CSS = `
@media print {
    @page {
        size: A4 landscape;
        margin: 8mm;
    }
    body * {
        visibility: hidden !important;
    }
    .print-container, .print-container * {
        visibility: visible !important;
    }
    .print-container {
        position: absolute !important;
        left: 0 !important;
        top: 0 !important;
        width: 100% !important;
        background: #fff !important;
        color: #000 !important;
        padding: 0 !important;
        margin: 0 !important;
    }
    .no-print {
        display: none !important;
    }
    .print-table {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 8px !important;
    }
    .print-table th, .print-table td {
        border: 1px solid #000 !important;
        padding: 2.5px 1px !important;
        text-align: center !important;
        vertical-align: middle !important;
    }
    .print-thead th {
        background-color: #d1d5db !important;
        color: #000000 !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .print-category-row td {
        background-color: #f3f4f6 !important;
        color: #000000 !important;
        font-weight: bold !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .print-red-text {
        color: #dc2626 !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .print-red-cell {
        background-color: #dc2626 !important;
        color: #ffffff !important;
        font-weight: bold !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .print-rencana-cell {
        background-color: #fef3c7 !important;
        color: #000000 !important;
        font-weight: bold !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .print-realisasi-cell {
        background-color: #d1fae5 !important;
        color: #000000 !important;
        font-weight: bold !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
}
`;

const normalizeRows = (list: PiketRow[]): PiketRow[] =>
    list.map((r) => ({
        ...r,
        rencana: r.rencana ?? r.piket ?? [],
        realisasi: r.realisasi ?? [],
    }));

const personnelKey = (p: PersonnelOption): string =>
    p.employee_id !== null ? `e:${p.employee_id}` : `u:${p.user_id ?? p.name}`;

const isMemberInRows = (person: PersonnelOption, rows: PiketRow[]): boolean =>
    rows.some(
        (r) =>
            (person.employee_id !== null &&
                r.employee_id === person.employee_id) ||
            (person.user_id !== null &&
                r.user_id !== undefined &&
                r.user_id !== null &&
                r.user_id === person.user_id) ||
            r.nama.trim().toUpperCase() === person.name.trim().toUpperCase(),
    );

export default function PdmJadwalPiketOnCallPage({
    unit,
    filters,
    options,
    days,
    rows: initialRows,
    can_write,
}: Props) {
    const [rows, setRows] = useState<PiketRow[]>(() =>
        normalizeRows(initialRows),
    );
    const [syncedRows, setSyncedRows] = useState<PiketRow[]>(initialRows);
    const [dirty, setDirty] = useState(false);
    const dragCell = useDragCells(can_write);
    const [saving, setSaving] = useState(false);
    const compact = useCompactLayout();
    // Phone: the schedule opens read-only; "Ubah Jadwal" switches to the input layout.
    const [mobileEditing, setMobileEditing] = useState(false);

    // Dialog state for adding new personnel
    const [isAddOpen, setIsAddOpen] = useState(false);
    const [selectedMemberKey, setSelectedMemberKey] = useState('');
    const [newNama, setNewNama] = useState('');
    const [newEmployeeId, setNewEmployeeId] = useState<number | null>(null);
    const [newUserId, setNewUserId] = useState<number | null>(null);
    const [newNoHp, setNewNoHp] = useState('');
    const [newKategori, setNewKategori] = useState(PDM_KATEGORI);
    const [newTarget, setNewTarget] = useState(15);

    if (syncedRows !== initialRows) {
        setSyncedRows(initialRows);
        setRows(normalizeRows(initialRows));
        setDirty(false);
    }

    const monthName = useMemo(() => {
        return OPERASI_MONTHS[filters.month - 1] ?? '';
    }, [filters.month]);

    const missingPersonnel = useMemo(
        () => options.personnel.filter((p) => !isMemberInRows(p, rows)),
        [options.personnel, rows],
    );

    const picCandidates = options.pic_candidates ?? options.personnel;
    const missingCandidates = useMemo(
        () => picCandidates.filter((p) => !isMemberInRows(p, rows)),
        [picCandidates, rows],
    );

    const visit = (patch: Partial<Props['filters']>) => {
        router.get(
            piketOnCall.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const toggleDay = (
        rowIndex: number,
        field: 'rencana' | 'realisasi',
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

                const set = new Set(r[field] || []);

                if (set.has(day)) {
                    set.delete(day);
                } else {
                    set.add(day);
                }

                const next = Array.from(set).sort((a, b) => a - b);

                return {
                    ...r,
                    [field]: next,
                    ...(field === 'rencana' ? { piket: next } : {}),
                };
            }),
        );
        setDirty(true);
    };

    const updateField = (
        rowIndex: number,
        field: keyof PiketRow,
        value: string | number,
    ) => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r, idx) =>
                idx === rowIndex ? { ...r, [field]: value } : r,
            ),
        );
        setDirty(true);
    };

    const handlePullUnitPersonnel = () => {
        if (!can_write || missingPersonnel.length === 0) {
            return;
        }

        setRows((prev) => [
            ...prev,
            ...missingPersonnel.map((p) => ({
                id: null,
                employee_id: p.employee_id,
                user_id: p.user_id,
                nama: p.name.trim().toUpperCase(),
                no_hp: p.phone ?? '',
                kategori: PDM_KATEGORI,
                target: 15,
                rencana: [],
                realisasi: [],
                piket: [],
            })),
        ]);
        setDirty(true);
    };

    const handleAddPersonnel = () => {
        if (!newNama.trim()) {
            return;
        }

        setRows((prev) => [
            ...prev,
            {
                id: null,
                employee_id: newEmployeeId,
                user_id: newUserId,
                nama: newNama.trim().toUpperCase(),
                no_hp: newNoHp.trim(),
                kategori: newKategori.trim().toUpperCase() || PDM_KATEGORI,
                target: Number(newTarget) || 15,
                rencana: [],
                realisasi: [],
                piket: [],
            },
        ]);
        setDirty(true);
        setIsAddOpen(false);
        setSelectedMemberKey('');
        setNewNama('');
        setNewEmployeeId(null);
        setNewUserId(null);
        setNewNoHp('');
    };

    const handleRemoveRow = (rowIndex: number) => {
        if (!can_write) {
            return;
        }

        setRows((prev) => prev.filter((_, idx) => idx !== rowIndex));
        setDirty(true);
    };

    const handleReset = () => {
        setRows(normalizeRows(initialRows));
        setDirty(false);
    };

    const handleSave = () => {
        if (!can_write) {
            return;
        }

        setSaving(true);

        router.post(
            piketOnCall.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                rows: rows.map((r) => ({
                    id: r.id,
                    employee_id: r.employee_id,
                    nama: r.nama,
                    no_hp: r.no_hp,
                    kategori: r.kategori,
                    target: r.target,
                    rencana: r.rencana,
                    realisasi: r.realisasi,
                    piket: r.rencana,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => setDirty(false),
                onFinish: () => setSaving(false),
            },
        );
    };

    const handlePrint = () => {
        window.print();
    };

    const groupedRows = useMemo(() => {
        const groups: {
            roman: string;
            kategori: string;
            items: {
                row: PiketRow;
                originalIndex: number;
                runningNo: number;
            }[];
        }[] = [];
        const romanNumerals = [
            'I',
            'II',
            'III',
            'IV',
            'V',
            'VI',
            'VII',
            'VIII',
        ];

        const catMap = new Map<
            string,
            { row: PiketRow; originalIndex: number; runningNo: number }[]
        >();
        let runningNo = 1;

        rows.forEach((r, originalIndex) => {
            const cat = r.kategori
                ? r.kategori.trim().toUpperCase()
                : PDM_KATEGORI;

            if (!catMap.has(cat)) {
                catMap.set(cat, []);
            }

            catMap.get(cat)!.push({
                row: r,
                originalIndex,
                runningNo: runningNo++,
            });
        });

        let catIdx = 0;

        for (const [kategori, items] of catMap.entries()) {
            groups.push({
                roman: romanNumerals[catIdx] ?? String(catIdx + 1),
                kategori,
                items,
            });
            catIdx++;
        }

        return groups;
    }, [rows]);

    const handleExportExcel = async () => {
        const headerRows: (string | number)[][] = [[], [], [], []];

        const rowH1: (string | number)[] = [
            'No.',
            'Nama',
            'No. Hp',
            'RENCANA / REALISASI',
            ...Array(days.length).fill(
                `${monthName.toUpperCase()} ${filters.year}`,
            ),
            'RENCANA',
            'TARGET',
            'REALISASI',
            'A. KINERJA',
        ];
        headerRows.push(rowH1);

        const rowH2: (string | number)[] = [
            '',
            '',
            '',
            '',
            ...days.map((d) => d.day),
            '',
            '',
            '',
            '',
        ];
        headerRows.push(rowH2);

        const categoryRowIdx = new Set<number>();
        const mergePairs: { top: number; bottom: number }[] = [];

        groupedRows.forEach((group) => {
            categoryRowIdx.add(headerRows.length);
            headerRows.push([
                group.roman,
                group.kategori,
                '',
                '',
                ...days.map(() => ''),
                '',
                '',
                '',
                '',
            ]);

            group.items.forEach(({ row, runningNo }) => {
                const rencanaList = row.rencana || [];
                const realisasiList = row.realisasi || [];
                const totalRencana = rencanaList.length;
                const totalRealisasi = realisasiList.length;
                const target = row.target || 15;
                const kinerja =
                    target > 0
                        ? `${Math.round((totalRealisasi / target) * 100)}%`
                        : '0%';

                const top = headerRows.length;
                mergePairs.push({ top, bottom: top + 1 });

                headerRows.push([
                    runningNo,
                    row.nama,
                    row.no_hp || '',
                    'RENCANA',
                    ...days.map((d) => (rencanaList.includes(d.day) ? 1 : '')),
                    totalRencana,
                    target,
                    totalRealisasi,
                    kinerja,
                ]);

                headerRows.push([
                    '',
                    '',
                    '',
                    'REALISASI',
                    ...days.map((d) =>
                        realisasiList.includes(d.day) ? 1 : '',
                    ),
                    '',
                    '',
                    '',
                    '',
                ]);
            });
        });

        const { workbook, worksheet: ws } = createSheet(
            'Piket_OnCall',
            headerRows,
        );

        const dayStart = 4;
        const dayEnd = dayStart + days.length - 1;
        const colRencana = dayStart + days.length;
        const totalCols = colRencana + 4;
        const headerTop = 4;
        const headerBottom = 5;
        const dataStart = 6;

        const piketRed: StyleSpec = {
            fill: XLSX_COLORS.red600,
            bold: true,
            color: XLSX_COLORS.white,
            align: 'center',
            valign: 'center',
            border: true,
        };
        const rencanaCell: StyleSpec = {
            fill: XLSX_COLORS.amberLight,
            bold: true,
            align: 'center',
            valign: 'center',
            border: true,
        };
        const realisasiCell: StyleSpec = {
            fill: XLSX_COLORS.emeraldLight,
            bold: true,
            align: 'center',
            valign: 'center',
            border: true,
        };
        const redSoftCell: StyleSpec = {
            fill: XLSX_COLORS.redLight,
            align: 'center',
            valign: 'center',
            border: true,
        };

        paintSheet(ws, headerRows.length, totalCols, (r, c) => {
            if (r < 4) {
                return null;
            }

            if (r === headerTop || r === headerBottom) {
                if (r === headerBottom && c >= dayStart && c <= dayEnd) {
                    const day = days[c - dayStart];

                    return day?.is_red
                        ? { ...SPECS.headerGrey, color: XLSX_COLORS.red600 }
                        : SPECS.headerGrey;
                }

                return SPECS.headerGrey;
            }

            if (categoryRowIdx.has(r)) {
                return SPECS.category;
            }

            if (r >= dataStart) {
                if (c === 0) {
                    return SPECS.cell;
                }

                if (c === 1) {
                    return SPECS.cellLeft;
                }

                if (c === 2) {
                    return SPECS.cell;
                }

                if (c === 3) {
                    const isRealisasiRow =
                        String(headerRows[r]?.[3] ?? '') === 'REALISASI';

                    return {
                        ...(isRealisasiRow ? SPECS.subReal : SPECS.subPlan),
                        bold: true,
                        size: 8,
                    };
                }

                if (c >= dayStart && c <= dayEnd) {
                    const day = days[c - dayStart];
                    const isMarked = String(headerRows[r]?.[c] ?? '') === '1';
                    const isRealisasiRow =
                        String(headerRows[r]?.[3] ?? '') === 'REALISASI';

                    if (isMarked) {
                        if (isRealisasiRow) {
                            return realisasiCell;
                        }

                        return day?.is_red ? piketRed : rencanaCell;
                    }

                    return day?.is_red ? redSoftCell : SPECS.cell;
                }

                return { ...SPECS.cell, bold: true };
            }

            return null;
        });

        mergeCells(ws, headerTop, 0, headerBottom, 0); // No.
        mergeCells(ws, headerTop, 1, headerBottom, 1); // Nama
        mergeCells(ws, headerTop, 2, headerBottom, 2); // No. Hp
        mergeCells(ws, headerTop, 3, headerBottom, 3); // RENCANA / REALISASI
        mergeCells(ws, headerTop, dayStart, headerTop, dayEnd); // Month label

        for (let c = colRencana; c < totalCols; c++) {
            mergeCells(ws, headerTop, c, headerBottom, c);
        }

        categoryRowIdx.forEach((r) => mergeCells(ws, r, 1, r, totalCols - 1));

        mergePairs.forEach(({ top, bottom }) => {
            mergeCells(ws, top, 0, bottom, 0); // No.
            mergeCells(ws, top, 1, bottom, 1); // Nama
            mergeCells(ws, top, 2, bottom, 2); // No. Hp

            for (let c = colRencana; c < totalCols; c++) {
                mergeCells(ws, top, c, bottom, c);
            }
        });

        const colWidths = [
            5,
            22,
            14,
            14,
            ...Array(days.length).fill(3.2),
            9,
            8,
            9,
            10,
        ];
        setColWidths(ws, colWidths);

        await buildDocumentHeader(
            { workbook, worksheet: ws },
            {
                totalCols,
                colWidths,
                titleLines: [
                    'JASA PENDUKUNG TEKNIS 6 SITE UP KENDARI',
                    `LAPORAN PROJECT ${unit.name.toUpperCase()}`,
                    'LAPORAN PIKET ONCALL PDM & MATLEV',
                ],
                barTitle: `JADWAL PIKET ONCALL - ${monthName.toUpperCase()} ${filters.year}`,
            },
        );
        await downloadWorkbook(
            workbook,
            `Jadwal_Piket_OnCall_${unit.name.replace(/\s+/g, '_')}_${filters.month}_${filters.year}.xlsx`,
        );
    };

    return (
        <>
            <Head title={`Jadwal Piket On Call PdM — ${unit.name}`} />
            <style>{PRINT_CSS}</style>

            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                {/* Screen Header Bar */}
                <div className="no-print flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex items-center gap-3">
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() => router.get(jadwal.index().url)}
                            title="Kembali ke Daftar Jadwal"
                        >
                            <ArrowLeft className="size-4" />
                        </Button>
                        <div>
                            <div className="flex items-center gap-2">
                                <h1 className="text-xl font-bold text-foreground">
                                    Jadwal Piket On Call PdM
                                </h1>
                                <Badge
                                    variant="outline"
                                    className="border-primary/30 bg-primary/10 text-primary"
                                >
                                    {unit.name}
                                </Badge>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Penetapan rencana & realisasi piket siaga (On
                                Call) personil PdM unit {unit.name}.
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {dirty && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={handleReset}
                                disabled={saving}
                                className="gap-1.5 text-xs text-muted-foreground"
                            >
                                <RotateCcw className="size-3.5" />
                                Reset
                            </Button>
                        )}
                        {can_write && (!compact || mobileEditing || dirty) && (
                            <>
                                {missingPersonnel.length > 0 && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={handlePullUnitPersonnel}
                                        className="gap-1.5"
                                        title="Tambahkan semua user PdM unit ini yang belum ada di tabel"
                                    >
                                        <Users className="size-3.5 text-primary" />
                                        Tarik User PdM (
                                        {missingPersonnel.length})
                                    </Button>
                                )}
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setIsAddOpen(true)}
                                    className="gap-1.5"
                                >
                                    <UserPlus className="size-3.5" />
                                    Tambah Personil
                                </Button>
                                <Button
                                    size="sm"
                                    onClick={handleSave}
                                    disabled={saving || !dirty}
                                    className="gap-1.5"
                                >
                                    <Save className="size-3.5" />
                                    {saving ? 'Menyimpan…' : 'Simpan Jadwal'}
                                </Button>
                            </>
                        )}
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={handleExportExcel}
                            className="gap-1.5"
                            title="Unduh format Excel (.xlsx)"
                        >
                            <FileSpreadsheet className="size-3.5 text-emerald-600" />
                            Excel
                        </Button>
                        <a
                            href={`${piketOnCall.pdf().url}?unit_id=${filters.unit_id}&month=${filters.month}&year=${filters.year}`}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <Button
                                variant="outline"
                                size="sm"
                                className="gap-1.5"
                                title="Unduh format PDF resmi"
                            >
                                <Download className="size-3.5 text-rose-600" />
                                PDF
                            </Button>
                        </a>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={handlePrint}
                            className="gap-1.5"
                            title="Cetak Lanskap"
                        >
                            <Printer className="size-3.5" />
                            Cetak
                        </Button>
                    </div>
                </div>

                {/* Filters Row */}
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

                    {dirty && (
                        <div className="flex items-center gap-1.5 pb-1 text-xs font-medium text-amber-600 dark:text-amber-400">
                            <span className="size-2 animate-pulse rounded-full bg-amber-500" />
                            Ada perubahan belum disimpan
                        </div>
                    )}
                </div>

                {/* Main Printable Card */}
                <div className="print-container overflow-hidden rounded-md border border-border bg-card shadow-xs">
                    <div className="border-b border-border p-4">
                        <div className="flex flex-col items-center justify-between gap-3 sm:flex-row">
                            <div className="flex w-36 items-center justify-center sm:justify-start">
                                <img
                                    src="/logo/sidebar-logo.png"
                                    alt="PLN Nusantara Power"
                                    className="max-h-12 object-contain"
                                    onError={(e) => {
                                        (
                                            e.target as HTMLElement
                                        ).style.display = 'none';
                                    }}
                                />
                            </div>

                            <div className="text-center">
                                <div className="text-xs font-bold tracking-wide text-foreground uppercase md:text-sm">
                                    JASA PENDUKUNG TEKNIS 6 SITE UP KENDARI
                                </div>
                                <div className="text-xs font-bold text-foreground uppercase md:text-sm">
                                    JADWAL PIKET ONCALL PDM &amp; MATLEV BULAN{' '}
                                    {monthName.toUpperCase()} {filters.year}
                                </div>
                                <div className="mt-0.5 text-xs font-bold text-foreground uppercase md:text-sm">
                                    {unit.name.toUpperCase()}
                                </div>
                            </div>

                            <div className="flex w-36 items-center justify-center sm:justify-end">
                                <img
                                    src="/logo/mkp.jpg"
                                    alt="Mitra Karya Prima"
                                    className="max-h-12 object-contain"
                                    onError={(e) => {
                                        (
                                            e.target as HTMLElement
                                        ).style.display = 'none';
                                    }}
                                />
                            </div>
                        </div>
                    </div>

                    {/* Table Container */}
                    {compact ? (
                        <div className="p-3">
                            <MobileTimelineForm<PiketRow>
                                days={days}
                                rows={rows}
                                rowKey={(row, index) =>
                                    row.id ?? `new-${index}`
                                }
                                title={(row) =>
                                    `${row.nama || 'Personil'} · ${row.kategori}`
                                }
                                categories={[
                                    {
                                        key: 'rencana',
                                        label: 'Rencana',
                                        onClass:
                                            'border-amber-600 bg-amber-500 text-white',
                                    },
                                    {
                                        key: 'realisasi',
                                        label: 'Realisasi',
                                        onClass:
                                            'border-emerald-600 bg-emerald-600 text-white',
                                    },
                                ]}
                                isOn={(row, category, day) =>
                                    (category === 'realisasi'
                                        ? row.realisasi
                                        : row.rencana
                                    ).includes(day)
                                }
                                onToggle={(row, category, day) =>
                                    toggleDay(
                                        rows.indexOf(row),
                                        category === 'realisasi'
                                            ? 'realisasi'
                                            : 'rencana',
                                        day,
                                    )
                                }
                                details={(row, index) => (
                                    <>
                                        <TimelineField
                                            label="Nama"
                                            value={row.nama}
                                            onChange={(v) =>
                                                updateField(index, 'nama', v)
                                            }
                                            readOnly={!can_write}
                                        />
                                        <div className="grid grid-cols-2 gap-2">
                                            <TimelineField
                                                label="No. HP"
                                                value={row.no_hp || ''}
                                                onChange={(v) =>
                                                    updateField(
                                                        index,
                                                        'no_hp',
                                                        v,
                                                    )
                                                }
                                                readOnly={!can_write}
                                            />
                                            <TimelineField
                                                label="Target"
                                                type="number"
                                                value={row.target}
                                                onChange={(v) =>
                                                    updateField(
                                                        index,
                                                        'target',
                                                        Number(v),
                                                    )
                                                }
                                                readOnly={!can_write}
                                            />
                                        </div>
                                    </>
                                )}
                                summary={(row) =>
                                    `${row.no_hp ? `HP ${row.no_hp} · ` : ''}Rencana ${(row.rencana || []).length} · Realisasi ${(row.realisasi || []).length} / Target ${row.target}`
                                }
                                onRemove={(_row, index) =>
                                    handleRemoveRow(index)
                                }
                                readOnly={!can_write}
                                editing={mobileEditing}
                                onEditingChange={setMobileEditing}
                                empty="Belum ada personil piket."
                            />
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="excel-sheet print-table w-full border-collapse text-xs">
                                <thead className="print-thead bg-muted/60 dark:bg-muted/30">
                                    <tr>
                                        <th
                                            rowSpan={2}
                                            className="w-10 border border-border p-2 text-center font-bold text-foreground"
                                        >
                                            No.
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-44 min-w-40 border border-border p-2 text-left font-bold text-foreground"
                                        >
                                            Nama
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-28 min-w-24 border border-border p-2 text-left font-bold text-foreground"
                                        >
                                            No. Hp
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-24 min-w-24 border border-border p-1.5 text-center text-[11px] font-bold text-foreground"
                                        >
                                            RENCANA / REALISASI
                                        </th>
                                        <th
                                            colSpan={days.length}
                                            className="border border-border p-2 text-center font-bold text-foreground uppercase"
                                        >
                                            {monthName} {filters.year}
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-16 border border-border p-1.5 text-center font-bold text-foreground"
                                        >
                                            RENCANA
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-14 border border-border p-1.5 text-center font-bold text-foreground"
                                        >
                                            TARGET
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-16 border border-border p-1.5 text-center font-bold text-foreground"
                                        >
                                            REALISASI
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-20 border border-border p-1.5 text-center font-bold text-foreground"
                                        >
                                            A. KINERJA
                                        </th>
                                        {can_write && (
                                            <th
                                                rowSpan={2}
                                                className="no-print w-10 border border-border p-2 text-center font-bold text-foreground"
                                            >
                                                Aksi
                                            </th>
                                        )}
                                    </tr>
                                    <tr>
                                        {days.map((d) => (
                                            <th
                                                key={d.day}
                                                className={`w-7 border border-border p-1 text-center font-bold ${
                                                    d.is_red
                                                        ? 'print-red-text text-red-600'
                                                        : 'text-foreground'
                                                }`}
                                                title={`${d.day} (${d.dow})${
                                                    d.holiday
                                                        ? ` - ${d.holiday}`
                                                        : ''
                                                }`}
                                            >
                                                {d.day}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {groupedRows.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={
                                                    days.length +
                                                    (can_write ? 9 : 8)
                                                }
                                                className="p-8 text-center text-muted-foreground"
                                            >
                                                Belum ada personil PdM yang
                                                terdaftar untuk unit ini. Klik
                                                &quot;Tarik User PdM&quot; atau
                                                &quot;Tambah Personil&quot;
                                                untuk menambahkan data.
                                            </td>
                                        </tr>
                                    ) : (
                                        groupedRows.map((group) => (
                                            <Fragment key={group.kategori}>
                                                <tr className="print-category-row bg-muted/40 font-bold dark:bg-muted/20">
                                                    <td className="border border-border p-1.5 text-center font-extrabold text-foreground">
                                                        {group.roman}
                                                    </td>
                                                    <td
                                                        colSpan={3}
                                                        className="border border-border p-1.5 text-left font-extrabold tracking-wider text-foreground uppercase"
                                                    >
                                                        {group.kategori}
                                                    </td>
                                                    <td
                                                        colSpan={days.length}
                                                        className="border border-border p-1.5"
                                                    />
                                                    <td className="border border-border p-1.5" />
                                                    <td className="border border-border p-1.5" />
                                                    <td className="border border-border p-1.5" />
                                                    <td className="border border-border p-1.5" />
                                                    {can_write && (
                                                        <td className="no-print border border-border p-1.5 text-center">
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                                className="size-6 text-primary hover:bg-primary/10"
                                                                title={`Tambah Personil ke ${group.kategori}`}
                                                                onClick={() => {
                                                                    setNewKategori(
                                                                        group.kategori,
                                                                    );
                                                                    setIsAddOpen(
                                                                        true,
                                                                    );
                                                                }}
                                                            >
                                                                <Plus className="size-3.5" />
                                                            </Button>
                                                        </td>
                                                    )}
                                                </tr>

                                                {group.items.map(
                                                    ({
                                                        row,
                                                        originalIndex,
                                                        runningNo,
                                                    }) => {
                                                        const rencanaList =
                                                            row.rencana || [];
                                                        const realisasiList =
                                                            row.realisasi || [];
                                                        const totalRencana =
                                                            rencanaList.length;
                                                        const totalRealisasi =
                                                            realisasiList.length;
                                                        const target =
                                                            row.target || 15;
                                                        const kinerja =
                                                            target > 0
                                                                ? Math.round(
                                                                      (totalRealisasi /
                                                                          target) *
                                                                          100,
                                                                  )
                                                                : 0;

                                                        return (
                                                            <Fragment
                                                                key={
                                                                    originalIndex
                                                                }
                                                            >
                                                                {/* Sub-row 1: RENCANA */}
                                                                <tr className="transition-colors hover:bg-muted/10">
                                                                    <td
                                                                        rowSpan={
                                                                            2
                                                                        }
                                                                        className="border border-border p-1.5 text-center font-medium text-foreground"
                                                                    >
                                                                        {
                                                                            runningNo
                                                                        }
                                                                    </td>

                                                                    <td
                                                                        rowSpan={
                                                                            2
                                                                        }
                                                                        className="min-w-40 border border-border p-1 align-middle font-bold whitespace-normal text-foreground"
                                                                    >
                                                                        <AutoWrapCellInput
                                                                            value={
                                                                                row.nama
                                                                            }
                                                                            onChange={(
                                                                                val,
                                                                            ) =>
                                                                                updateField(
                                                                                    originalIndex,
                                                                                    'nama',
                                                                                    val,
                                                                                )
                                                                            }
                                                                            placeholder="Nama Personil"
                                                                            className="font-bold uppercase"
                                                                            readOnly={
                                                                                !can_write
                                                                            }
                                                                        />
                                                                    </td>

                                                                    <td
                                                                        rowSpan={
                                                                            2
                                                                        }
                                                                        className="border border-border p-1 align-middle text-foreground"
                                                                    >
                                                                        {can_write ? (
                                                                            <input
                                                                                type="text"
                                                                                value={
                                                                                    row.no_hp
                                                                                }
                                                                                onChange={(
                                                                                    e,
                                                                                ) =>
                                                                                    updateField(
                                                                                        originalIndex,
                                                                                        'no_hp',
                                                                                        e
                                                                                            .target
                                                                                            .value,
                                                                                    )
                                                                                }
                                                                                className="w-full bg-transparent px-1.5 py-0.5 text-xs focus:rounded focus:bg-background focus:ring-1 focus:ring-primary focus:outline-none"
                                                                                placeholder="08..."
                                                                            />
                                                                        ) : (
                                                                            <span className="px-1.5 text-xs">
                                                                                {row.no_hp ||
                                                                                    '-'}
                                                                            </span>
                                                                        )}
                                                                    </td>

                                                                    <td className="border border-border bg-amber-50/60 px-2 py-1 text-center text-[10.5px] font-bold text-amber-800 dark:bg-amber-950/25 dark:text-amber-300">
                                                                        RENCANA
                                                                    </td>

                                                                    {days.map(
                                                                        (d) => {
                                                                            const isMarked =
                                                                                rencanaList.includes(
                                                                                    d.day,
                                                                                );

                                                                            let cellClass =
                                                                                'border border-border text-center select-none h-7 ';

                                                                            if (
                                                                                isMarked
                                                                            ) {
                                                                                cellClass +=
                                                                                    d.is_red
                                                                                        ? 'bg-[#dc2626] text-white font-extrabold print-red-cell '
                                                                                        : 'bg-amber-100 text-amber-900 font-extrabold print-rencana-cell dark:bg-amber-900/50 dark:text-amber-200 ';
                                                                            } else if (
                                                                                d.is_red
                                                                            ) {
                                                                                cellClass +=
                                                                                    'bg-red-50/40 dark:bg-red-950/10 ';
                                                                            }

                                                                            if (
                                                                                can_write
                                                                            ) {
                                                                                cellClass +=
                                                                                    'cursor-pointer hover:opacity-80 transition-opacity';
                                                                            }

                                                                            return (
                                                                                <td
                                                                                    key={
                                                                                        d.day
                                                                                    }
                                                                                    className={
                                                                                        cellClass
                                                                                    }
                                                                                    {...dragCell(
                                                                                        {
                                                                                            value: isMarked,
                                                                                            next: !isMarked,
                                                                                            group: 'rencana',
                                                                                            apply: () =>
                                                                                                toggleDay(
                                                                                                    originalIndex,
                                                                                                    'rencana',
                                                                                                    d.day,
                                                                                                ),
                                                                                        },
                                                                                    )}
                                                                                    title={`Rencana Tanggal ${d.day} (${d.dow})${
                                                                                        d.holiday
                                                                                            ? ` - ${d.holiday}`
                                                                                            : ''
                                                                                    }: ${
                                                                                        isMarked
                                                                                            ? 'Terjadwal (Klik untuk batalkan)'
                                                                                            : 'Kosong (Klik untuk jadwalkan)'
                                                                                    }`}
                                                                                >
                                                                                    {isMarked
                                                                                        ? DONE_MARK
                                                                                        : ''}
                                                                                </td>
                                                                            );
                                                                        },
                                                                    )}

                                                                    <td
                                                                        rowSpan={
                                                                            2
                                                                        }
                                                                        className="border border-border p-1.5 text-center font-bold text-amber-700 dark:text-amber-400"
                                                                    >
                                                                        {
                                                                            totalRencana
                                                                        }
                                                                    </td>

                                                                    <td
                                                                        rowSpan={
                                                                            2
                                                                        }
                                                                        className="border border-border p-1 text-center font-bold text-foreground"
                                                                    >
                                                                        {can_write ? (
                                                                            <input
                                                                                type="number"
                                                                                min="0"
                                                                                value={
                                                                                    row.target
                                                                                }
                                                                                onChange={(
                                                                                    e,
                                                                                ) =>
                                                                                    updateField(
                                                                                        originalIndex,
                                                                                        'target',
                                                                                        Number(
                                                                                            e
                                                                                                .target
                                                                                                .value,
                                                                                        ),
                                                                                    )
                                                                                }
                                                                                className="w-12 bg-transparent text-center font-bold focus:rounded focus:bg-background focus:ring-1 focus:ring-primary focus:outline-none"
                                                                            />
                                                                        ) : (
                                                                            row.target
                                                                        )}
                                                                    </td>

                                                                    <td
                                                                        rowSpan={
                                                                            2
                                                                        }
                                                                        className="border border-border p-1.5 text-center font-bold text-emerald-700 dark:text-emerald-400"
                                                                    >
                                                                        {
                                                                            totalRealisasi
                                                                        }
                                                                    </td>

                                                                    <td
                                                                        rowSpan={
                                                                            2
                                                                        }
                                                                        className={`border border-border p-1.5 text-center font-bold ${
                                                                            kinerja >=
                                                                            100
                                                                                ? 'text-emerald-600 dark:text-emerald-400'
                                                                                : 'text-amber-600 dark:text-amber-400'
                                                                        }`}
                                                                    >
                                                                        {
                                                                            kinerja
                                                                        }
                                                                        %
                                                                    </td>

                                                                    {can_write && (
                                                                        <td
                                                                            rowSpan={
                                                                                2
                                                                            }
                                                                            className="no-print border border-border p-1 text-center"
                                                                        >
                                                                            <Button
                                                                                variant="ghost"
                                                                                size="icon"
                                                                                className="size-7 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                                                onClick={() =>
                                                                                    handleRemoveRow(
                                                                                        originalIndex,
                                                                                    )
                                                                                }
                                                                                title="Hapus Personil"
                                                                            >
                                                                                <Trash2 className="size-3.5" />
                                                                            </Button>
                                                                        </td>
                                                                    )}
                                                                </tr>

                                                                {/* Sub-row 2: REALISASI */}
                                                                <tr className="transition-colors hover:bg-muted/10">
                                                                    <td className="border border-border bg-emerald-50/60 px-2 py-1 text-center text-[10.5px] font-bold text-emerald-800 dark:bg-emerald-950/25 dark:text-emerald-300">
                                                                        REALISASI
                                                                    </td>

                                                                    {days.map(
                                                                        (d) => {
                                                                            const isReal =
                                                                                realisasiList.includes(
                                                                                    d.day,
                                                                                );

                                                                            let cellClass =
                                                                                'border border-border text-center select-none h-7 ';

                                                                            if (
                                                                                isReal
                                                                            ) {
                                                                                cellClass +=
                                                                                    'bg-emerald-100 text-emerald-900 font-extrabold print-realisasi-cell dark:bg-emerald-900/50 dark:text-emerald-200 ';
                                                                            } else if (
                                                                                d.is_red
                                                                            ) {
                                                                                cellClass +=
                                                                                    'bg-red-50/40 dark:bg-red-950/10 ';
                                                                            }

                                                                            if (
                                                                                can_write
                                                                            ) {
                                                                                cellClass +=
                                                                                    'cursor-pointer hover:opacity-80 transition-opacity';
                                                                            }

                                                                            return (
                                                                                <td
                                                                                    key={
                                                                                        d.day
                                                                                    }
                                                                                    className={
                                                                                        cellClass
                                                                                    }
                                                                                    {...dragCell(
                                                                                        {
                                                                                            value: isReal,
                                                                                            next: !isReal,
                                                                                            group: 'realisasi',
                                                                                            apply: () =>
                                                                                                toggleDay(
                                                                                                    originalIndex,
                                                                                                    'realisasi',
                                                                                                    d.day,
                                                                                                ),
                                                                                        },
                                                                                    )}
                                                                                    title={`Realisasi Tanggal ${d.day} (${d.dow}): ${
                                                                                        isReal
                                                                                            ? 'Terealisasi (Klik untuk batalkan)'
                                                                                            : 'Kosong (Klik untuk tandai)'
                                                                                    }`}
                                                                                >
                                                                                    {isReal
                                                                                        ? DONE_MARK
                                                                                        : ''}
                                                                                </td>
                                                                            );
                                                                        },
                                                                    )}
                                                                </tr>
                                                            </Fragment>
                                                        );
                                                    },
                                                )}
                                            </Fragment>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {/* Bottom Legend & Notes */}
                    <div className="border-t border-border bg-muted/20 p-4">
                        <div className="flex flex-col gap-2 text-xs text-muted-foreground sm:flex-row sm:items-center sm:justify-between">
                            <div className="flex flex-wrap items-center gap-4">
                                <div className="flex items-center gap-1.5">
                                    <span className="size-3.5 rounded-xs border border-red-700 bg-[#dc2626]" />
                                    <span>Rencana Hari Libur / Weekend</span>
                                </div>
                                <div className="flex items-center gap-1.5">
                                    <span className="size-3.5 rounded-xs border border-amber-400 bg-amber-100 dark:bg-amber-900/50" />
                                    <span>{DONE_MARK} Rencana</span>
                                </div>
                                <div className="flex items-center gap-1.5">
                                    <span className="size-3.5 rounded-xs border border-emerald-400 bg-emerald-100 dark:bg-emerald-900/50" />
                                    <span>{DONE_MARK} Realisasi</span>
                                </div>
                                <div className="flex items-center gap-1.5">
                                    <span className="font-semibold text-foreground">
                                        Target Standar:
                                    </span>
                                    <span>15 Hari Siaga / Personil</span>
                                </div>
                            </div>
                            <div className="flex items-center gap-1.5">
                                <Info className="size-3.5 text-primary" />
                                <span>
                                    Jumlah Rencana, Realisasi &amp; A. Kinerja
                                    dihitung otomatis dari baris masing-masing.
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {/* Modal Tambah Personil */}
            <Dialog open={isAddOpen} onOpenChange={setIsAddOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <UserPlus className="size-5 text-primary" />
                            Tambah Personil Piket On Call
                        </DialogTitle>
                        <DialogDescription>
                            Pilih personil PdM, Pemeliharaan, Logistik, atau
                            Project Leader untuk daftar jadwal siaga on call
                            unit {unit.name}.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-3 py-2 text-sm">
                        <div className="grid gap-1.5">
                            <Label htmlFor="nama">Personil / PIC</Label>
                            <Select
                                value={selectedMemberKey}
                                onValueChange={(value) => {
                                    setSelectedMemberKey(value);
                                    const person = picCandidates.find(
                                        (p) => personnelKey(p) === value,
                                    );
                                    setNewEmployeeId(
                                        person?.employee_id ?? null,
                                    );
                                    setNewUserId(person?.user_id ?? null);
                                    setNewNama(person?.name ?? '');

                                    if (person?.phone && !newNoHp) {
                                        setNewNoHp(person.phone);
                                    }
                                }}
                            >
                                <SelectTrigger
                                    id="nama"
                                    className="h-9 w-full text-sm"
                                >
                                    <SelectValue placeholder="Pilih personil unit" />
                                </SelectTrigger>
                                <SelectContent>
                                    {missingCandidates.map((p) => {
                                        const key = personnelKey(p);

                                        return (
                                            <SelectItem key={key} value={key}>
                                                {p.name}
                                                {p.position
                                                    ? ` — ${p.position}`
                                                    : ''}
                                            </SelectItem>
                                        );
                                    })}
                                </SelectContent>
                            </Select>
                            {picCandidates.length === 0 ? (
                                <p className="text-xs text-muted-foreground">
                                    Belum ada pegawai PdM, Pemeliharaan, atau
                                    Logistik aktif di unit ini.
                                </p>
                            ) : missingCandidates.length === 0 ? (
                                <p className="text-xs text-muted-foreground">
                                    Semua personil unit ini sudah masuk ke tabel
                                    jadwal.
                                </p>
                            ) : null}
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="no_hp">No. Handphone / WA</Label>
                            <Input
                                id="no_hp"
                                placeholder="Contoh: 085242411248"
                                value={newNoHp}
                                onChange={(e) => setNewNoHp(e.target.value)}
                            />
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="grid gap-1.5">
                                <Label>Kategori</Label>
                                <div className="flex h-9 items-center rounded-md border border-border bg-muted px-3 text-sm">
                                    {newKategori}
                                </div>
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="target">Target (Hari)</Label>
                                <Input
                                    id="target"
                                    type="number"
                                    min="0"
                                    value={newTarget}
                                    onChange={(e) =>
                                        setNewTarget(Number(e.target.value))
                                    }
                                />
                            </div>
                        </div>
                    </div>

                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setIsAddOpen(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            onClick={handleAddPersonnel}
                            disabled={!newNama.trim()}
                        >
                            Tambahkan
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

PdmJadwalPiketOnCallPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Jadwal PdM & Maturity Level', href: '/pdm/jadwal' },
        {
            title: 'Jadwal Piket On Call PdM',
            href: '/pdm/jadwal/piket-on-call',
        },
    ],
};
