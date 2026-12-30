import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarCheck,
    Copy,
    Download,
    ExternalLink,
    FileSpreadsheet,
    Info,
    Plus,
    Printer,
    RotateCcw,
    Save,
    Trash2,
} from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import { EmployeePicPicker } from '@/components/jadwal/employee-picker';
import type { EmployeeOption } from '@/components/jadwal/employee-picker';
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
import jadwal from '@/routes/har/jadwal';
import program5s5r from '@/routes/har/jadwal/program-5s-5r';
import type { IdName } from '@/types';

type DayInfo = {
    day: number;
    dow: string;
    is_weekend: boolean;
    is_holiday: boolean;
    is_red: boolean;
    holiday?: string | null;
};

type Program5s5rRow = {
    id: number | null;
    employee_id?: number | null;
    uraian: string;
    target: number;
    rencana: Record<string, string | number>;
    realisasi: Record<string, string | number>;
    realisasi_manual?: Record<string, string | number>;
    realisasi_input?: number[];
    keterangan?: string;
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
    /** Input Program 5S 5R Pemeliharaan of the same unit & period. */
    links: { input: string };
    can_write: boolean;
};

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
    .print-orange-header {
        background-color: #ed7d31 !important;
        color: #000000 !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .print-red-text {
        color: #dc2626 !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
}
`;

export default function HarJadwalProgram5s5rPage({
    unit,
    filters,
    options,
    days,
    rows: initialRows,
    links,
    can_write,
}: Props) {
    const [rows, setRows] = useState<Program5s5rRow[]>(initialRows);
    const [dirty, setDirty] = useState(false);
    const dragCell = useDragCells(can_write);
    const [saving, setSaving] = useState(false);
    const compact = useCompactLayout();
    // Phone: the schedule opens read-only; "Ubah Jadwal" switches to the input layout.
    const [mobileEditing, setMobileEditing] = useState(false);

    const signature = `${filters.unit_id}-${filters.month}-${filters.year}`;
    const [lastSignature, setLastSignature] = useState(signature);
    const [lastInitialRows, setLastInitialRows] = useState(initialRows);

    if (signature !== lastSignature || initialRows !== lastInitialRows) {
        setLastSignature(signature);
        setLastInitialRows(initialRows);
        setRows(initialRows);
        setDirty(false);
    }

    const monthName = useMemo(() => {
        return OPERASI_MONTHS[filters.month - 1] ?? '';
    }, [filters.month]);

    const visit = (patch: Partial<Props['filters']>) => {
        router.get(
            program5s5r.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    // Toggle day value (0 <-> 1)
    const toggleCell = (
        rowIndex: number,
        category: 'rencana' | 'realisasi',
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

                if (category === 'realisasi') {
                    const synced = r.realisasi_input ?? [];

                    if (synced.includes(day)) {
                        return r;
                    }

                    const manual = { ...(r.realisasi_manual ?? r.realisasi) };
                    const dayKey = String(day);
                    const currentVal = Number(manual[dayKey] ?? 0);

                    if (currentVal > 0) {
                        delete manual[dayKey];
                    } else {
                        manual[dayKey] = 1;
                    }

                    const merged = { ...manual };
                    synced.forEach((d) => {
                        merged[String(d)] = merged[String(d)] || 1;
                    });

                    return {
                        ...r,
                        realisasi_manual: manual,
                        realisasi: merged,
                    };
                }

                const nextMap = { ...r[category] };
                const dayKey = String(day);
                const currentVal = Number(nextMap[dayKey] ?? 0);

                if (currentVal > 0) {
                    delete nextMap[dayKey];
                } else {
                    nextMap[dayKey] = 1;
                }

                return {
                    ...r,
                    [category]: nextMap,
                };
            }),
        );
        setDirty(true);
    };

    // Update target
    const handleTargetChange = (rowIndex: number, newTarget: number) => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r, idx) =>
                idx === rowIndex ? { ...r, target: Math.max(0, newTarget) } : r,
            ),
        );
        setDirty(true);
    };

    // Update uraian
    const handleUraianChange = (rowIndex: number, newUraian: string) => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r, idx) =>
                idx === rowIndex ? { ...r, uraian: newUraian } : r,
            ),
        );
        setDirty(true);
    };

    const handleEmployeeChange = (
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

    // Add row
    const handleAddRow = () => {
        if (!can_write) {
            return;
        }

        setRows((prev) => [
            ...prev,
            {
                id: null,
                employee_id: null,
                uraian: 'Pelaksanaan 5S 5R Tambahan',
                target: 4,
                rencana: {},
                realisasi: {},
                realisasi_manual: {},
                realisasi_input: [],
            },
        ]);
        setDirty(true);
    };

    // Remove row
    const handleRemoveRow = (rowIndex: number) => {
        if (!can_write || rows.length <= 1) {
            return;
        }

        setRows((prev) => prev.filter((_, idx) => idx !== rowIndex));
        setDirty(true);
    };

    // Copy entire Rencana to Realisasi
    const handleCopyRencanaToRealisasi = () => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r) => {
                const manual: Record<string, string | number> = {
                    ...r.rencana,
                };
                const merged: Record<string, string | number> = { ...manual };

                for (const d of r.realisasi_input ?? []) {
                    if (!merged[String(d)]) {
                        merged[String(d)] = '1';
                    }
                }

                return {
                    ...r,
                    realisasi_manual: manual,
                    realisasi: merged,
                };
            }),
        );
        setDirty(true);
    };

    // Reset
    const handleReset = () => {
        setRows(initialRows);
        setDirty(false);
    };

    // Save changes
    const handleSave = () => {
        if (!can_write) {
            return;
        }

        setSaving(true);

        router.post(
            program5s5r.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                rows: rows.map((r) => ({
                    id: r.id,
                    employee_id: r.employee_id ?? null,
                    uraian: r.uraian,
                    target: r.target,
                    rencana: r.rencana,
                    realisasi: r.realisasi_manual ?? r.realisasi,
                    keterangan: r.keterangan,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setDirty(false);
                    setSaving(false);
                },
                onError: () => {
                    setSaving(false);
                },
            },
        );
    };

    // Calculations per row
    const calculatedRows = useMemo(() => {
        return rows.map((r) => {
            const renValues = Object.values(r.rencana ?? {})
                .map(Number)
                .filter((v) => v > 0);
            const reaValues = Object.values(r.realisasi ?? {})
                .map(Number)
                .filter((v) => v > 0);
            const totalRencana = renValues.reduce((a, b) => a + b, 0);
            const totalRealisasi = reaValues.reduce((a, b) => a + b, 0);
            const target = Number(r.target) || 1;
            const performance =
                target > 0 ? Math.round((totalRealisasi / target) * 100) : 0;

            return {
                ...r,
                totalRencana,
                totalRealisasi,
                performance,
            };
        });
    }, [rows]);

    // Export Excel
    const handleExportExcel = async () => {
        const safeUnit = unit.name.replace(/\s+/g, '_');
        const fileName = `Jadwal_5S5R_Pemeliharaan_${safeUnit}_${filters.month}_${filters.year}.xlsx`;

        const headerRow1 = [
            'URAIAN',
            monthName.toUpperCase(),
            ...days.map((d) => d.dow),
            'RENCANA',
            'TARGET',
            'REALISASI',
            'ANALISA KINERJA',
        ];

        const headerRow2 = [
            '',
            String(filters.year),
            ...days.map((d) => d.day),
            '',
            '',
            '',
            '',
        ];

        const dataRows: (string | number)[][] = [];

        calculatedRows.forEach((r) => {
            const rencanaCols = days.map((d) =>
                Number(r.rencana[String(d.day)] ?? 0),
            );
            const realisasiCols = days.map((d) =>
                Number(r.realisasi[String(d.day)] ?? 0),
            );

            dataRows.push([
                r.uraian,
                'RENCANA',
                ...rencanaCols,
                r.totalRencana,
                r.target,
                r.totalRealisasi,
                `${r.performance}%`,
            ]);

            dataRows.push(['', 'REALISASI', ...realisasiCols, '', '', '', '']);
        });

        const sheetData: (string | number)[][] = [
            [],
            [],
            [],
            [],
            headerRow1,
            headerRow2,
            ...dataRows,
        ];

        const { workbook, worksheet: ws } = createSheet(
            '5S 5R Pemeliharaan',
            sheetData,
        );

        const dayStart = 2;
        const dayEnd = dayStart + days.length - 1;
        const colRencana = dayStart + days.length;
        const totalCols = colRencana + 4;
        const headerTop = 4;
        const headerBottom = 5;
        const dataStart = 6;

        const amberCell: StyleSpec = {
            fill: XLSX_COLORS.amber,
            bold: true,
            align: 'center',
            valign: 'center',
            border: true,
        };
        const emeraldCell: StyleSpec = {
            fill: XLSX_COLORS.emerald,
            bold: true,
            align: 'center',
            valign: 'center',
            border: true,
        };

        paintSheet(ws, sheetData.length, totalCols, (r, c) => {
            if (r < 4) {
                return null; // document header is drawn separately
            }

            if (r === headerTop || r === headerBottom) {
                return SPECS.headerOrange;
            }

            if (r >= dataStart) {
                const sub = (r - dataStart) % 2; // 0 rencana, 1 realisasi

                if (c === 0) {
                    return SPECS.cellLeft;
                }

                if (c === 1) {
                    return SPECS.labelCenter;
                }

                if (c >= dayStart && c <= dayEnd) {
                    const value = Number(sheetData[r]?.[c] ?? 0);

                    if (value > 0) {
                        return sub === 0 ? amberCell : emeraldCell;
                    }

                    return SPECS.cell;
                }

                return { ...SPECS.cell, bold: true };
            }

            return null;
        });

        mergeCells(ws, headerTop, 0, headerBottom, 0); // URAIAN
        mergeCells(ws, headerTop, 1, headerBottom, 1); // month / year

        for (let c = colRencana; c < totalCols; c++) {
            mergeCells(ws, headerTop, c, headerBottom, c);
        }

        for (let u = 0; u < calculatedRows.length; u++) {
            const top = dataStart + u * 2;
            mergeCells(ws, top, 0, top + 1, 0); // URAIAN spans rencana + realisasi
        }

        const colWidths = [
            28,
            12,
            ...Array(days.length).fill(3.2),
            9,
            8,
            9,
            11,
        ];
        setColWidths(ws, colWidths);

        await buildDocumentHeader(
            { workbook, worksheet: ws },
            {
                totalCols,
                colWidths,
                titleLines: [
                    'JASA PENDUKUNG TEKNIS 6 SITE -KIT UP KENDARI',
                    `LAPORAN PROJECT ${unit.name.toUpperCase()}`,
                    'LAPORAN 5S 5R PEMELIHARAAN PEMBANGKIT',
                ],
                barTitle: 'JADWAL PELAKSANAAN 5S 5R PEMELIHARAAN PEMBANGKIT',
            },
        );
        await downloadWorkbook(workbook, fileName);
    };

    return (
        <>
            <Head title={`Jadwal 5S 5R Pemeliharaan - ${unit.name}`} />
            <style>{PRINT_CSS}</style>

            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                {/* Back link & Title */}
                <div className="no-print flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                router.get(jadwal.index().url, {
                                    unit_id: filters.unit_id,
                                    month: filters.month,
                                    year: filters.year,
                                })
                            }
                            className="gap-1.5 text-xs"
                        >
                            <ArrowLeft className="size-3.5" />
                            Kembali ke Menu Jadwal
                        </Button>
                        <div>
                            <div className="flex items-center gap-2">
                                <h1 className="text-lg font-bold tracking-tight text-foreground md:text-xl">
                                    Jadwal Pelaksanaan 5S 5R Pemeliharaan
                                </h1>
                                <Badge
                                    variant="outline"
                                    className="border-amber-500/30 bg-amber-500/10 text-[11px] font-medium text-amber-600 dark:text-amber-400"
                                >
                                    Pemeliharaan
                                </Badge>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Unit:{' '}
                                <span className="font-semibold text-foreground">
                                    {unit.name}
                                </span>{' '}
                                | Periode:{' '}
                                <span className="font-semibold text-foreground">
                                    {monthName} {filters.year}
                                </span>
                            </p>
                        </div>
                    </div>

                    {/* Top Actions */}
                    <div className="flex flex-wrap items-center gap-2">
                        {can_write && (!compact || mobileEditing || dirty) && (
                            <>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={handleAddRow}
                                    title="Tambah baris pelaksana 5S 5R"
                                    className="gap-1.5 text-xs"
                                >
                                    <Plus className="size-3.5 text-primary" />
                                    Tambah Baris
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={handleCopyRencanaToRealisasi}
                                    title="Salin jadwal Rencana ke Realisasi"
                                    className="gap-1.5 text-xs text-muted-foreground hover:text-foreground"
                                >
                                    <Copy className="size-3.5 text-emerald-500" />
                                    Salin Rencana ke Realisasi
                                </Button>
                                {dirty && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={handleReset}
                                        className="gap-1.5 text-xs text-muted-foreground hover:text-foreground"
                                    >
                                        <RotateCcw className="size-3.5" />
                                        Reset
                                    </Button>
                                )}
                            </>
                        )}

                        <Button
                            variant="outline"
                            size="sm"
                            onClick={handleExportExcel}
                            className="gap-1.5 text-xs"
                        >
                            <FileSpreadsheet className="size-3.5 text-emerald-600" />
                            Excel
                        </Button>

                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => window.print()}
                            className="gap-1.5 text-xs"
                        >
                            <Printer className="size-3.5" />
                            Cetak
                        </Button>

                        <a
                            href={`${program5s5r.pdf().url}?unit_id=${filters.unit_id}&month=${filters.month}&year=${filters.year}`}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <Button
                                variant="outline"
                                size="sm"
                                className="gap-1.5 text-xs"
                            >
                                <Download className="size-3.5 text-rose-500" />
                                Unduh PDF
                            </Button>
                        </a>

                        {can_write && (!compact || mobileEditing || dirty) && (
                            <Button
                                size="sm"
                                onClick={handleSave}
                                disabled={saving || !dirty}
                                className={`gap-1.5 text-xs ${
                                    dirty
                                        ? 'animate-pulse bg-primary text-primary-foreground shadow-sm'
                                        : ''
                                }`}
                            >
                                <Save className="size-3.5" />
                                {saving ? 'Menyimpan...' : 'Simpan Perubahan'}
                            </Button>
                        )}
                    </div>
                </div>

                {/* Filters */}
                <div className="no-print flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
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
                        <div className="flex items-center gap-1.5 rounded-md bg-amber-500/10 px-2.5 py-1.5 text-xs text-amber-600 dark:text-amber-400">
                            <Info className="size-3.5" />
                            Ada perubahan yang belum disimpan.
                        </div>
                    )}
                </div>

                {/* Printable Document Container */}
                <div className="print-container flex flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-xs">
                    {/* Header Banner matching user's official report */}
                    <div className="overflow-hidden rounded-md border border-border bg-background">
                        <div className="grid grid-cols-12 items-center divide-x divide-border">
                            {/* Left Logo: PLN Nusantara Power */}
                            <div className="col-span-3 flex h-24 items-center justify-center bg-white p-3">
                                <img
                                    src="/logo/sidebar-logo.png"
                                    alt="PLN Nusantara Power Logo"
                                    className="max-h-16 max-w-full object-contain"
                                />
                            </div>

                            {/* Center Title Banner */}
                            <div className="col-span-6 flex flex-col items-center justify-center p-3 text-center">
                                <h2 className="text-xs font-bold tracking-wider text-muted-foreground uppercase md:text-sm">
                                    JASA PENDUKUNG TEKNIS 6 SITE -KIT UP KENDARI
                                </h2>
                                <h1 className="text-sm font-extrabold tracking-wide text-foreground uppercase md:text-base">
                                    LAPORAN PROJECT {unit.name}
                                </h1>
                                <p className="text-xs font-extrabold tracking-wider text-[#ed7d31] uppercase md:text-sm">
                                    JADWAL PELAKSANAAN 5S 5R PEMELIHARAAN
                                    PEMBANGKIT
                                </p>
                            </div>

                            {/* Right Logo: Mitra Karya Prima */}
                            <div className="col-span-3 flex h-24 items-center justify-center bg-white p-3">
                                <img
                                    src="/logo/mkp.jpg"
                                    alt="MKP Logo"
                                    className="max-h-16 max-w-full object-contain"
                                />
                            </div>
                        </div>
                    </div>

                    {/* Linked to Input Program 5S 5R: realisasi + reminders */}
                    <div className="no-print flex flex-wrap items-center justify-between gap-2 rounded-md border border-emerald-500/30 bg-emerald-500/5 px-3 py-2 text-xs text-muted-foreground">
                        <div className="flex items-center gap-2">
                            <Info className="size-4 shrink-0 text-emerald-600" />
                            <span>
                                Realisasi terisi otomatis (tanda hijau) dari{' '}
                                <strong>
                                    Input Program 5S 5R Pemeliharaan
                                </strong>{' '}
                                pada tanggal yang diisi. Tanggal rencana menjadi
                                pengingat bagi PIC, atau bagi Harmes / Harlist
                                unit ini bila PIC kosong, sampai inputnya diisi.
                            </span>
                        </div>
                        <Button
                            asChild
                            variant="outline"
                            size="sm"
                            className="gap-1.5 text-xs"
                        >
                            <Link href={links.input}>
                                <ExternalLink className="size-3.5 text-emerald-600" />
                                Buka Input 5S 5R
                            </Link>
                        </Button>
                    </div>

                    {/* Instruction hint (desktop grid only; the phone form explains itself) */}
                    {can_write && !compact && (
                        <div className="no-print flex items-center justify-between rounded-md bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
                            <div className="flex items-center gap-2">
                                <Info className="size-4 text-[#ed7d31]" />
                                <span>
                                    <strong>Petunjuk:</strong> Klik sel tanggal
                                    untuk menandai jadwal 5S 5R, atau tekan lalu
                                    geser untuk beberapa tanggal sekaligus.
                                    Target bulanan dapat diubah langsung pada
                                    kolom Target.
                                </span>
                            </div>
                        </div>
                    )}

                    {/* 5S 5R Schedule Table */}
                    {compact ? (
                        <div className="p-3">
                            <MobileTimelineForm<Program5s5rRow>
                                days={days}
                                rows={rows}
                                rowKey={(row, index) =>
                                    row.id ?? `new-${index}`
                                }
                                title={(row) =>
                                    row.uraian || 'Pelaksanaan 5S 5R'
                                }
                                isOn={(row, category, day) =>
                                    Number(
                                        row[
                                            category as 'rencana' | 'realisasi'
                                        ][String(day)] ?? 0,
                                    ) > 0
                                }
                                onToggle={(row, category, day) =>
                                    toggleCell(
                                        rows.indexOf(row),
                                        category as 'rencana' | 'realisasi',
                                        day,
                                    )
                                }
                                details={(row, index) => (
                                    <>
                                        <TimelineField
                                            label="Uraian / Pelaksana"
                                            value={row.uraian}
                                            onChange={(v) =>
                                                handleUraianChange(index, v)
                                            }
                                            readOnly={!can_write}
                                        />
                                        <TimelineField
                                            label="Target (kali / bulan)"
                                            type="number"
                                            value={row.target}
                                            onChange={(v) =>
                                                handleTargetChange(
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
                                                    employeeId={row.employee_id}
                                                    onSelect={(id) =>
                                                        handleEmployeeChange(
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
                                summary={(row) => {
                                    const count = (
                                        map: Record<string, string | number>,
                                    ) =>
                                        Object.values(map).filter(
                                            (v) => Number(v) > 0,
                                        ).length;

                                    return `Target ${row.target} · Rencana ${count(row.rencana)} · Realisasi ${count(row.realisasi)}`;
                                }}
                                onRemove={(_row, index) =>
                                    handleRemoveRow(index)
                                }
                                readOnly={!can_write}
                                editing={mobileEditing}
                                onEditingChange={setMobileEditing}
                                empty="Belum ada jadwal 5S 5R."
                            />
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="excel-sheet print-table w-full border-collapse text-center text-xs">
                                <thead>
                                    {/* Top Header Row (Orange Background) */}
                                    <tr className="print-orange-header border-b border-border bg-[#ed7d31] font-bold text-black">
                                        <th
                                            rowSpan={2}
                                            style={{ minWidth: '240px' }}
                                            className="border-r border-border p-2 text-left align-middle"
                                        >
                                            <div className="flex items-center gap-1.5">
                                                <CalendarCheck className="size-3.5" />
                                                URAIAN
                                            </div>
                                        </th>
                                        <th
                                            style={{ minWidth: '85px' }}
                                            className="border-r border-border p-1 text-center font-bold"
                                        >
                                            {monthName.toUpperCase()}
                                        </th>
                                        {days.map((day) => (
                                            <th
                                                key={day.day}
                                                style={{
                                                    minWidth: '26px',
                                                    width: '26px',
                                                }}
                                                className={`border-r border-border p-0.5 text-center font-bold ${
                                                    day.is_red
                                                        ? 'print-red-text text-red-600'
                                                        : 'text-black'
                                                }`}
                                                title={
                                                    day.holiday ??
                                                    (day.is_weekend
                                                        ? 'Akhir Pekan'
                                                        : undefined)
                                                }
                                            >
                                                {day.dow}
                                            </th>
                                        ))}
                                        <th
                                            rowSpan={2}
                                            style={{ minWidth: '65px' }}
                                            className="border-r border-border p-2 text-center align-middle font-bold"
                                        >
                                            RENCANA
                                        </th>
                                        <th
                                            rowSpan={2}
                                            style={{ minWidth: '65px' }}
                                            className="border-r border-border p-2 text-center align-middle font-bold"
                                        >
                                            TARGET
                                        </th>
                                        <th
                                            rowSpan={2}
                                            style={{ minWidth: '65px' }}
                                            className="border-r border-border p-2 text-center align-middle font-bold"
                                        >
                                            REALISASI
                                        </th>
                                        <th
                                            rowSpan={2}
                                            style={{ minWidth: '95px' }}
                                            className="p-2 text-center align-middle font-bold"
                                        >
                                            ANALISA KINERJA
                                        </th>
                                    </tr>

                                    {/* Bottom Header Row (Year and Day Numbers) */}
                                    <tr className="print-orange-header border-b border-border bg-[#ed7d31] font-bold text-black">
                                        <th className="border-r border-border p-1 text-center font-bold">
                                            {filters.year}
                                        </th>
                                        {days.map((day) => (
                                            <th
                                                key={day.day}
                                                className={`border-r border-border p-0.5 text-center font-bold ${
                                                    day.is_red
                                                        ? 'print-red-text text-red-600'
                                                        : 'text-black'
                                                }`}
                                            >
                                                {day.day}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {calculatedRows.map((row, rIndex) => (
                                        <Fragment key={row.id ?? rIndex}>
                                            {/* Subrow 1: Rencana */}
                                            <tr className="border-b border-border transition-colors hover:bg-muted/10">
                                                <td
                                                    rowSpan={2}
                                                    className="min-w-60 border-r border-border bg-background p-2 text-left align-middle whitespace-normal"
                                                >
                                                    <div className="space-y-1">
                                                        {can_write &&
                                                        calculatedRows.length >
                                                            1 ? (
                                                            <div className="flex items-center gap-1.5">
                                                                <AutoWrapCellInput
                                                                    value={
                                                                        row.uraian
                                                                    }
                                                                    onChange={(
                                                                        val,
                                                                    ) =>
                                                                        handleUraianChange(
                                                                            rIndex,
                                                                            val,
                                                                        )
                                                                    }
                                                                    wrapperClassName="flex-1"
                                                                    className="rounded border border-border px-2 py-1 font-semibold"
                                                                />
                                                                <Button
                                                                    variant="ghost"
                                                                    size="icon"
                                                                    onClick={() =>
                                                                        handleRemoveRow(
                                                                            rIndex,
                                                                        )
                                                                    }
                                                                    className="no-print size-7 shrink-0 text-muted-foreground hover:text-destructive"
                                                                    title="Hapus baris"
                                                                >
                                                                    <Trash2 className="size-3.5" />
                                                                </Button>
                                                            </div>
                                                        ) : (
                                                            <AutoWrapCellInput
                                                                value={
                                                                    row.uraian
                                                                }
                                                                readOnly
                                                                className="font-semibold"
                                                            />
                                                        )}
                                                        <div className="no-print">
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
                                                                    handleEmployeeChange(
                                                                        rIndex,
                                                                        id,
                                                                    )
                                                                }
                                                                disabled={
                                                                    !can_write
                                                                }
                                                                variant="badge"
                                                            />
                                                        </div>
                                                    </div>
                                                </td>
                                                <td className="border-r border-border bg-muted/10 p-1.5 text-center font-semibold text-muted-foreground">
                                                    RENCANA
                                                </td>

                                                {/* Days for Rencana */}
                                                {days.map((day) => {
                                                    const dKey = String(
                                                        day.day,
                                                    );
                                                    const val = Number(
                                                        row.rencana[dKey] ?? 0,
                                                    );
                                                    const isFilled = val > 0;

                                                    return (
                                                        <td
                                                            key={day.day}
                                                            {...dragCell({
                                                                value: isFilled,
                                                                next: !isFilled,
                                                                group: 'rencana',
                                                                apply: () =>
                                                                    toggleCell(
                                                                        rIndex,
                                                                        'rencana',
                                                                        day.day,
                                                                    ),
                                                            })}
                                                            className={`border-r border-border p-1 text-center font-semibold transition-colors select-none ${
                                                                isFilled
                                                                    ? 'bg-amber-100 font-bold text-amber-900 dark:bg-amber-950/40 dark:text-amber-300'
                                                                    : 'bg-background text-foreground'
                                                            } ${can_write ? 'cursor-pointer hover:bg-amber-50 dark:hover:bg-amber-950/20' : 'cursor-default'}`}
                                                            title={
                                                                can_write
                                                                    ? isFilled
                                                                        ? 'Klik untuk membatalkan'
                                                                        : 'Klik untuk menjadwalkan 5S 5R'
                                                                    : undefined
                                                            }
                                                        >
                                                            {isFilled
                                                                ? DONE_MARK
                                                                : ''}
                                                        </td>
                                                    );
                                                })}

                                                {/* Summary with rowSpan=2 */}
                                                <td
                                                    rowSpan={2}
                                                    className="border-r border-border bg-background p-2 text-center align-middle text-sm font-extrabold text-foreground"
                                                >
                                                    {row.totalRencana}
                                                </td>
                                                <td
                                                    rowSpan={2}
                                                    className="border-r border-border bg-background p-2 text-center align-middle"
                                                >
                                                    {can_write ? (
                                                        <input
                                                            type="number"
                                                            min={0}
                                                            value={row.target}
                                                            onChange={(e) =>
                                                                handleTargetChange(
                                                                    rIndex,
                                                                    parseInt(
                                                                        e.target
                                                                            .value,
                                                                        10,
                                                                    ) || 0,
                                                                )
                                                            }
                                                            className="w-14 rounded border border-border bg-transparent p-1 text-center text-sm font-extrabold text-foreground focus:border-primary focus:outline-hidden"
                                                        />
                                                    ) : (
                                                        <span className="text-sm font-extrabold text-foreground">
                                                            {row.target}
                                                        </span>
                                                    )}
                                                </td>
                                                <td
                                                    rowSpan={2}
                                                    className="border-r border-border bg-background p-2 text-center align-middle text-sm font-extrabold text-foreground"
                                                >
                                                    {row.totalRealisasi}
                                                </td>
                                                <td
                                                    rowSpan={2}
                                                    className="bg-background p-2 text-center align-middle text-base font-black"
                                                >
                                                    <span
                                                        className={
                                                            row.performance >=
                                                            100
                                                                ? 'text-emerald-600 dark:text-emerald-400'
                                                                : row.performance >=
                                                                    80
                                                                  ? 'text-sky-600 dark:text-sky-400'
                                                                  : 'text-amber-600 dark:text-amber-400'
                                                        }
                                                    >
                                                        {row.performance}%
                                                    </span>
                                                </td>
                                            </tr>

                                            {/* Subrow 2: Realisasi */}
                                            <tr className="border-b-2 border-border transition-colors hover:bg-muted/10">
                                                <td className="border-r border-border bg-muted/10 p-1.5 text-center font-semibold text-muted-foreground">
                                                    REALISASI
                                                </td>

                                                {/* Days for Realisasi */}
                                                {days.map((day) => {
                                                    const dKey = String(
                                                        day.day,
                                                    );
                                                    const fromInput = (
                                                        row.realisasi_input ??
                                                        []
                                                    ).includes(day.day);
                                                    const val = Number(
                                                        row.realisasi[dKey] ??
                                                            0,
                                                    );
                                                    const isFilled = val > 0;

                                                    return (
                                                        <td
                                                            key={day.day}
                                                            {...dragCell({
                                                                value: isFilled,
                                                                next: !isFilled,
                                                                group: 'realisasi',
                                                                locked: fromInput,
                                                                apply: () =>
                                                                    toggleCell(
                                                                        rIndex,
                                                                        'realisasi',
                                                                        day.day,
                                                                    ),
                                                            })}
                                                            className={`border-r border-border p-1 text-center font-semibold transition-colors select-none ${
                                                                fromInput
                                                                    ? 'bg-emerald-500/20 font-bold text-emerald-800 dark:bg-emerald-500/30 dark:text-emerald-200'
                                                                    : isFilled
                                                                      ? 'bg-emerald-100 font-bold text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300'
                                                                      : 'bg-background text-foreground'
                                                            } ${can_write && !fromInput ? 'cursor-pointer hover:bg-emerald-50 dark:hover:bg-emerald-950/20' : 'cursor-default'}`}
                                                            title={
                                                                fromInput
                                                                    ? 'Otomatis dari Input Program 5S 5R Pemeliharaan'
                                                                    : can_write
                                                                      ? isFilled
                                                                          ? 'Klik untuk membatalkan'
                                                                          : 'Klik untuk menetapkan realisasi 5S 5R'
                                                                      : undefined
                                                            }
                                                        >
                                                            {isFilled
                                                                ? DONE_MARK
                                                                : ''}
                                                        </td>
                                                    );
                                                })}
                                            </tr>
                                        </Fragment>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

HarJadwalProgram5s5rPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Jadwal Pemeliharaan', href: jadwal.index() },
        { title: '5S 5R Pemeliharaan', href: program5s5r.index() },
    ],
};
