import { Head, router } from '@inertiajs/react';
import {
    Activity,
    ArrowLeft,
    CalendarCheck,
    ArrowRightLeft,
    CheckCheck,
    FileSpreadsheet,
    Pencil,
    Plus,
    Printer,
    RotateCcw,
    Save,
    ShieldCheck,
    Trash2,
    UserCheck,
    Users,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { toast } from 'sonner';
import { EmployeePicPicker } from '@/components/jadwal/employee-picker';
import { ChoiceChips } from '@/components/mobile/choice-chips';
import {
    MobileTimelineForm,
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useDragCells } from '@/hooks/use-drag-cells';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { normalizeJadwalRows, toDayList } from '@/lib/day-list';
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
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import type { IdName } from '@/types';

type EmployeeOption = {
    id: number;
    name: string;
    nip: string | null;
    position: string | null;
    has_signature: boolean;
};

type PersonnelOption = {
    id: number;
    name: string;
    position: string | null;
    group: string | null;
};

/** A month not saved yet has one category: the unit's PdM personnel (user, 2026-12-11). */
const PDM_CATEGORY = 'I. PERSONIL PDM';

/** Labels of the categories; months saved before 2026-12-11 keep HARMES / HARLIS. */
const CATEGORY_LABELS: Record<string, string> = {
    [PDM_CATEGORY]: 'PERSONIL PDM',
    'I. HARMES': 'HARMES (Pemeliharaan Mesin)',
    'II. HARLIS': 'HARLIS (Pemeliharaan Listrik)',
};

const categoryShort = (key: string): string => key.replace(/^[IVX]+\.\s*/, '');

/**
 * Moves a personil row to the end of another category and renumbers every
 * personil row 1..n in sheet order (user, 2026-12-03: roll Harmes / Harlis freely).
 */
const moveToCategory = (
    list: PatrolCheckRow[],
    rowIndex: number,
    kategori: string,
): PatrolCheckRow[] => {
    const row = list[rowIndex];

    if (!row || row.is_category_header) {
        return list;
    }

    const rest = list.filter((_, i) => i !== rowIndex);
    let insertAt = rest.length;

    for (let i = rest.length - 1; i >= 0; i--) {
        if (rest[i].kategori === kategori) {
            insertAt = i + 1;
            break;
        }
    }

    rest.splice(insertAt, 0, { ...row, kategori });
    let number = 1;

    return rest.map((r) =>
        r.is_category_header ? r : { ...r, no_urut: String(number++) },
    );
};

type DayInfo = {
    day: number;
    dow: string;
    is_sunday: boolean;
    is_weekend: boolean;
    is_holiday: boolean;
    is_red: boolean;
    holiday?: string | null;
};

type PatrolCheckRow = {
    id: number | null;
    kategori: string;
    is_category_header: boolean;
    no_urut: string | null;
    employee_id: number | null;
    nama: string;
    no_hp: string;
    target: number;
    realisasi: number;
    jadwal: number[];
    keterangan: string;
    sort_order: number;
};

type MetaState = {
    id: number | null;
    doc_number: string | null;
    revision: string | null;
    effective_date: string | null;
    page_number: string | null;
    mengetahui_employee_id: number | null;
    mengetahui_nama: string | null;
    mengetahui_jabatan: string | null;
    mengetahui_signature: string | null;
    disetujui_employee_id: number | null;
    disetujui_nama: string | null;
    disetujui_jabatan: string | null;
    disetujui_signature: string | null;
    dibuat_employee_id: number | null;
    dibuat_nama: string | null;
    dibuat_jabatan: string | null;
    dibuat_signature: string | null;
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
        employees: EmployeeOption[];
        /** The unit's PdM personnel (akun / pegawai PdM) for the piket names. */
        personnel?: PersonnelOption[];
        /** Who may be picked as a row's personil: PdM + Pemeliharaan (Harmes, Harlist, Koordinator, asisten). */
        pic_candidates?: Pick<PersonnelOption, 'id' | 'name' | 'position'>[];
    };
    days: DayInfo[];
    target_working_days: number;
    rows: PatrolCheckRow[];
    meta: MetaState;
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
    .print-day-red {
        background-color: #ff0000 !important;
        color: #ffffff !important;
    }
}
`;

export default function PdmJadwalPatrolCheckIndex({
    unit,
    filters,
    options,
    days,
    target_working_days,
    rows: initialRows,
    meta: initialMeta,
    can_write,
}: Props) {
    const [rows, setRows] = useState<PatrolCheckRow[]>(() =>
        normalizeJadwalRows(initialRows),
    );
    const [meta, setMeta] = useState<MetaState>(initialMeta);
    const [dirty, setDirty] = useState(false);
    const dragCell = useDragCells(can_write);
    const compact = useCompactLayout();
    const [mobileEditing, setMobileEditing] = useState(false);
    const [isSaving, setIsSaving] = useState(false);
    const [autoFilling, setAutoFilling] = useState(false);

    // Modal States
    const [addDialogOpen, setAddDialogOpen] = useState(false);
    const [editDialogOpen, setEditDialogOpen] = useState(false);
    const [editingRowIndex, setEditingRowIndex] = useState<number | null>(null);

    // Add Form State
    const [newCategory, setNewCategory] = useState(PDM_CATEGORY);
    const [newEmployeeId, setNewEmployeeId] = useState<string>('');
    const [newNama, setNewNama] = useState('');
    const [newNoHp, setNewNoHp] = useState('');
    const [newTarget, setNewTarget] = useState(target_working_days);

    // Edit Form State
    const [editForm, setEditForm] = useState({
        kategori: PDM_CATEGORY,
        no_urut: '',
        employee_id: null as number | null,
        nama: '',
        no_hp: '',
        target: target_working_days,
    });

    const month_name =
        OPERASI_MONTHS[filters.month - 1] ?? `Bulan ${filters.month}`;
    const daysInMonth = days.length;

    const visit = (patch: Partial<Props['filters']>) => {
        router.get(
            '/pdm/jadwal/patrol-check',
            { ...filters, ...patch },
            { preserveState: false, preserveScroll: true },
        );
    };

    // Toggle a day checklist for a row
    const handleToggleDay = (rowIndex: number, day: number) => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r, idx) => {
                if (idx !== rowIndex) {
                    return r;
                }

                const currentJadwal = r.jadwal || [];
                const isMarked = currentJadwal.includes(day);
                const nextJadwal = isMarked
                    ? currentJadwal.filter((d) => d !== day)
                    : [...currentJadwal, day].sort((a, b) => a - b);

                return {
                    ...r,
                    jadwal: nextJadwal,
                    realisasi: nextJadwal.length,
                };
            }),
        );
        setDirty(true);
    };

    // Check all workdays for a row
    const handleCheckAllWorkdays = (rowIndex: number) => {
        if (!can_write) {
            return;
        }

        const workdays = days.filter((d) => !d.is_red).map((d) => d.day);

        setRows((prev) =>
            prev.map((r, idx) => {
                if (idx !== rowIndex) {
                    return r;
                }

                return {
                    ...r,
                    jadwal: workdays,
                    realisasi: workdays.length,
                };
            }),
        );
        setDirty(true);
        toast.success('Semua hari kerja personil berhasil diceklis.');
    };

    // Clear all days for a row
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
                    jadwal: [],
                    realisasi: 0,
                };
            }),
        );
        setDirty(true);
        toast.info('Checklist personil berhasil dikosongkan.');
    };

    // Update inline target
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

    // Update inline No HP
    const handleUpdateNoHp = (rowIndex: number, noHp: string) => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r, idx) =>
                idx === rowIndex ? { ...r, no_hp: noHp } : r,
            ),
        );
        setDirty(true);
    };

    // Update inline Nama
    const handleUpdateNama = (rowIndex: number, nama: string) => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r, idx) => (idx === rowIndex ? { ...r, nama } : r)),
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
        toast.success(
            `Baris ${targetRow.nama || 'personil'} berhasil dihapus.`,
        );
    };

    // Open Edit Modal
    const openEditRowModal = (rowIndex: number) => {
        const row = rows[rowIndex];

        if (!row) {
            return;
        }

        setEditingRowIndex(rowIndex);
        setEditForm({
            kategori: row.kategori,
            no_urut: row.no_urut || '',
            employee_id: row.employee_id,
            nama: row.nama,
            no_hp: row.no_hp || '',
            target: row.target,
        });
        setEditDialogOpen(true);
    };

    // Save Edit Row
    const handleSaveEditRow = () => {
        if (editingRowIndex === null || !editForm.nama.trim()) {
            return;
        }

        const previousKategori = rows[editingRowIndex]?.kategori;
        setRows((prev) => {
            const edited = prev.map((r, idx) =>
                idx === editingRowIndex
                    ? {
                          ...r,
                          kategori: previousKategori ?? editForm.kategori,
                          no_urut: editForm.no_urut,
                          employee_id: editForm.employee_id,
                          nama: editForm.nama.trim(),
                          no_hp: editForm.no_hp.trim(),
                          target: Math.max(0, editForm.target),
                      }
                    : r,
            );

            return previousKategori !== undefined &&
                previousKategori !== editForm.kategori
                ? moveToCategory(edited, editingRowIndex, editForm.kategori)
                : edited;
        });

        setEditDialogOpen(false);
        setEditingRowIndex(null);
        setDirty(true);
        toast.success('Data personil berhasil diperbarui.');
    };

    // Handle adding a new row
    const handleAddRow = () => {
        if (!newNama.trim()) {
            return;
        }

        const nextNo =
            rows.filter(
                (r) => r.kategori === newCategory && !r.is_category_header,
            ).length + 1;

        const newRow: PatrolCheckRow = {
            id: null,
            kategori: newCategory,
            is_category_header: false,
            no_urut: String(nextNo),
            employee_id: newEmployeeId ? parseInt(newEmployeeId) : null,
            nama: newNama.trim(),
            no_hp: newNoHp.trim(),
            target: newTarget,
            realisasi: 0,
            jadwal: [],
            keterangan: '',
            sort_order: rows.length,
        };

        // Insert after the last item of this category
        let insertIndex = rows.length;

        for (let i = rows.length - 1; i >= 0; i--) {
            if (rows[i].kategori === newCategory) {
                insertIndex = i + 1;
                break;
            }
        }

        const nextRows = [...rows];
        nextRows.splice(insertIndex, 0, newRow);

        setRows(nextRows);
        setAddDialogOpen(false);
        setNewNama('');
        setNewNoHp('');
        setNewEmployeeId('');
        setNewTarget(target_working_days);
        setDirty(true);
        toast.success(
            `Personil ${newNama} berhasil ditambahkan ke ${newCategory}.`,
        );
    };

    /** Roll a personil to the other category (only when the sheet has two, e.g. HARMES ⇄ HARLIS). */
    const handleMoveCategory = (rowIndex: number, kategori: string) => {
        if (!can_write) {
            return;
        }

        const row = rows[rowIndex];
        setRows((prev) => moveToCategory(prev, rowIndex, kategori));
        setDirty(true);
        toast.success(
            `${row?.nama || 'Personil'} dipindahkan ke ${kategori.replace(/^[IV]+\. /, '')}.`,
        );
    };

    /** Pick the personil of a row from the PdM & Pemeliharaan staff (or keep the typed name). */
    const handlePickEmployee = (
        rowIndex: number,
        employeeId: number | null,
        name: string,
    ) => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r, idx) =>
                idx === rowIndex
                    ? {
                          ...r,
                          employee_id: employeeId,
                          nama: employeeId ? name : r.nama,
                      }
                    : r,
            ),
        );
        setDirty(true);
    };

    // PdM personnel + Pemeliharaan staff (user, 2026-12-22); a new month's rows stay PdM only.
    const personnelOptions = (
        options.pic_candidates ??
        options.personnel ??
        []
    ).map((p) => ({
        id: p.id,
        name: p.name,
        position: p.position,
    }));

    // The sheet's categories (header rows); a new month has only PERSONIL PDM.
    const categoryKeys = Array.from(
        new Set(
            rows.filter((r) => r.is_category_header).map((r) => r.kategori),
        ),
    );
    const categories = (
        categoryKeys.length ? categoryKeys : [PDM_CATEGORY]
    ).map((key) => ({
        key,
        short: categoryShort(key),
        label: `${key.match(/^[IVX]+\./)?.[0] ?? ''} ${CATEGORY_LABELS[key] ?? categoryShort(key)}`.trim(),
    }));
    const otherCategory = (kategori: string): string | undefined =>
        categories.find((c) => c.key !== kategori)?.key;

    // Select employee in Add modal
    const handleSelectEmployeeAdd = (empIdStr: string) => {
        setNewEmployeeId(empIdStr);

        if (!empIdStr) {
            return;
        }

        const emp = personnelOptions.find((e) => String(e.id) === empIdStr);

        if (emp) {
            setNewNama(emp.name);
        }
    };

    // Select employee in Edit modal
    const handleSelectEmployeeEdit = (empIdStr: string) => {
        const empId = empIdStr ? parseInt(empIdStr) : null;

        if (!empId) {
            setEditForm((prev) => ({ ...prev, employee_id: null }));

            return;
        }

        const emp = personnelOptions.find((e) => e.id === empId);

        if (emp) {
            setEditForm((prev) => ({
                ...prev,
                employee_id: emp.id,
                nama: emp.name,
            }));
        }
    };

    // Reset rows to initial state
    const handleReset = () => {
        setRows(normalizeJadwalRows(initialRows));
        setMeta(initialMeta);
        setDirty(false);
        toast.info('Perubahan dibatalkan ke data terakhir yang tersimpan.');
    };

    // Save rows and meta to server
    const handleSave = () => {
        setIsSaving(true);
        router.post(
            '/pdm/jadwal/patrol-check',
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                meta,
                rows: rows.map((r, idx) => ({
                    ...r,
                    sort_order: idx,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setDirty(false);
                    toast.success(
                        'Jadwal Piket Patrol Check PdM KIT berhasil disimpan.',
                    );
                },
                onError: () => {
                    toast.error('Gagal menyimpan jadwal ke server.');
                },
                onFinish: () => setIsSaving(false),
            },
        );
    };

    // Isi Jadwal Otomatis: 1x seminggu per personil, bergiliran Senin–Jumat (saved by the server).
    const handleAutoFill = () => {
        setAutoFilling(true);
        router.post(
            '/pdm/jadwal/patrol-check/auto-fill',
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                rows: rows.map((r, idx) => ({
                    ...r,
                    sort_order: idx,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    setRows(
                        normalizeJadwalRows(
                            (page.props as unknown as Props).rows,
                        ),
                    );
                    setDirty(false);
                },
                onError: () => {
                    toast.error(
                        'Gagal mengisi jadwal otomatis. Pastikan setiap baris memiliki nama.',
                    );
                },
                onFinish: () => setAutoFilling(false),
            },
        );
    };

    // Export to Excel matching reference layout
    const handleExportExcel = async () => {
        const headerRows: (string | number)[][] = [[], [], [], []];

        const monthTitle = `${month_name.toUpperCase()} ${filters.year}`;

        // Header Row 1 (0-based row 4)
        const rowH1: (string | number)[] = [
            'No.',
            'Nama',
            'No. Hp',
            ...Array(days.length).fill(monthTitle),
            'TARGET',
            'REALISASI',
            'A. KINERJA',
        ];
        headerRows.push(rowH1);

        // Header Row 2 (0-based row 5)
        const rowH2: (string | number)[] = [
            '',
            '',
            '',
            ...days.map((d) => d.day),
            '',
            '',
            '',
        ];
        headerRows.push(rowH2);

        // Data Rows (0-based row 6 onwards)
        rows.forEach((r) => {
            const jadwalList = r.jadwal || [];
            const realisasi = jadwalList.length;
            const target = r.target;
            const kinerja =
                target > 0
                    ? `${Math.round((realisasi / target) * 100)}%`
                    : '0%';

            if (r.is_category_header) {
                const rowCat: (string | number)[] = [
                    r.no_urut || '',
                    r.nama,
                    '',
                    ...Array(days.length).fill(''),
                    '',
                    '',
                    '',
                ];
                headerRows.push(rowCat);
            } else {
                const rowData: (string | number)[] = [
                    r.no_urut || '',
                    r.nama,
                    r.no_hp || '',
                    ...days.map((d) => (jadwalList.includes(d.day) ? 1 : '')),
                    target,
                    realisasi,
                    kinerja,
                ];
                headerRows.push(rowData);
            }
        });

        const { workbook, worksheet: ws } = createSheet(
            'Piket_Patrol_PdM_KIT',
            headerRows,
        );

        const dayStart = 3;
        const dayEnd = dayStart + days.length - 1;
        const colTarget = dayStart + days.length;
        const colRealisasi = colTarget + 1;
        const colKinerja = colTarget + 2;
        const totalCols = colKinerja + 1;
        const headerTop = 4;
        const headerBottom = 5;
        const dataStart = 6;

        paintSheet(ws, headerRows.length, totalCols, (r, c) => {
            if (r < 4) {
                return null;
            }

            if (r === headerTop || r === headerBottom) {
                if (r === headerBottom && c >= dayStart && c <= dayEnd) {
                    const day = days[c - dayStart];

                    return day?.is_red
                        ? {
                              ...SPECS.headerGrey,
                              fill: XLSX_COLORS.red,
                              color: XLSX_COLORS.white,
                              bold: true,
                          }
                        : SPECS.headerGrey;
                }

                return SPECS.headerGrey;
            }

            if (r >= dataStart) {
                const dataIndex = r - dataStart;
                const isCat = rows[dataIndex]?.is_category_header;
                const baseBg = isCat
                    ? XLSX_COLORS.categoryGrey
                    : XLSX_COLORS.white;

                if (c === 0) {
                    return { ...SPECS.cell, fill: baseBg, bold: isCat };
                }

                if (c === 1) {
                    return { ...SPECS.cellLeft, fill: baseBg, bold: true };
                }

                if (c === 2) {
                    return { ...SPECS.cell, fill: baseBg };
                }

                if (c >= dayStart && c <= dayEnd) {
                    const day = days[c - dayStart];
                    const val = headerRows[r]?.[c];

                    if (day?.is_red) {
                        return {
                            fill: XLSX_COLORS.red,
                            color: XLSX_COLORS.white,
                            bold: true,
                            align: 'center',
                            valign: 'center',
                            border: true,
                        };
                    }

                    if (val === 1) {
                        return {
                            fill: XLSX_COLORS.emerald,
                            bold: true,
                            align: 'center',
                            valign: 'center',
                            border: true,
                        };
                    }

                    return { ...SPECS.cell, fill: baseBg };
                }

                return { ...SPECS.cell, fill: baseBg, bold: isCat };
            }

            return null;
        });

        mergeCells(ws, headerTop, 0, headerBottom, 0); // No
        mergeCells(ws, headerTop, 1, headerBottom, 1); // Nama
        mergeCells(ws, headerTop, 2, headerBottom, 2); // No. Hp
        mergeCells(ws, headerTop, dayStart, headerTop, dayEnd); // Month
        mergeCells(ws, headerTop, colTarget, headerBottom, colTarget); // TARGET
        mergeCells(ws, headerTop, colRealisasi, headerBottom, colRealisasi); // REALISASI
        mergeCells(ws, headerTop, colKinerja, headerBottom, colKinerja); // A. KINERJA

        // Merge category rows horizontally across data columns
        rows.forEach((r, idx) => {
            if (r.is_category_header) {
                const rNum = dataStart + idx;
                mergeCells(ws, rNum, 1, rNum, totalCols - 1);
            }
        });

        const colWidths = [
            5,
            24,
            14,
            ...Array(days.length).fill(3.2),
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
                    'JASA PENDUKUNG TEKNIS 11 SITE',
                    `PLN NP UP KENDARI - ${unit.service_unit_name || unit.name.toUpperCase()}`,
                    'BAGIAN PdM & MATLEV',
                ],
                barTitle: `JADWAL PIKET PATROL CHEK PdM KIT - ${month_name.toUpperCase()} ${filters.year}`,
            },
        );

        await downloadWorkbook(
            workbook,
            `Jadwal_Piket_Patrol_Check_PdM_KIT_${unit.name.replace(/\s+/g, '_')}_${filters.month}_${filters.year}.xlsx`,
        );
    };

    // Overall KPI statistics
    const stats = useMemo(() => {
        const personnelRows = rows.filter((r) => !r.is_category_header);
        const totalPersonnel = personnelRows.length;
        const totalRealisasi = personnelRows.reduce(
            (acc, r) => acc + (r.jadwal || []).length,
            0,
        );
        const totalTarget = personnelRows.reduce((acc, r) => acc + r.target, 0);
        const avgKinerja =
            totalTarget > 0
                ? Math.round((totalRealisasi / totalTarget) * 100)
                : 0;

        return { totalPersonnel, totalRealisasi, totalTarget, avgKinerja };
    }, [rows]);

    return (
        <>
            <Head title={`Jadwal Piket Patrol Check PdM KIT - ${unit.name}`} />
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
                                Jadwal Piket Patrol Check PdM KIT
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
                            • Matriks Piket Patroli Predictive (Personil PdM)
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
                                    `/pdm/jadwal/patrol-check/pdf?unit_id=${filters.unit_id}&month=${filters.month}&year=${filters.year}`,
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
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={handleAutoFill}
                                disabled={isSaving || autoFilling}
                                className="h-8 gap-1.5 text-xs"
                                title="Isi jadwal otomatis 1 kali seminggu per personil, bergiliran Senin–Jumat (hari kerja)"
                            >
                                <CalendarCheck className="size-3.5 text-primary" />
                                {autoFilling
                                    ? 'Mengisi...'
                                    : 'Isi Jadwal Otomatis'}
                            </Button>
                        )}
                        {can_write && (
                            <Button
                                size="sm"
                                onClick={handleSave}
                                disabled={isSaving || autoFilling}
                                className="h-8 gap-1.5 text-xs font-semibold"
                            >
                                <Save className="size-3.5" />
                                {isSaving ? 'Menyimpan...' : 'Simpan Jadwal'}
                            </Button>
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
                {/* Phone: the summary tiles are left out (the schedule comes first). */}
                <div className={cn('no-print grid grid-cols-2 gap-3 md:grid-cols-4', compact && 'hidden')}>
                    <Card className="px-3 py-2.5">
                        <div className="flex items-center gap-2">
                            <Users className="size-4 text-primary" />
                            <span className="text-xs text-muted-foreground">
                                Total Personil
                            </span>
                        </div>
                        <div className="mt-1 text-lg font-bold">
                            {stats.totalPersonnel} Org
                        </div>
                    </Card>
                    <Card className="px-3 py-2.5">
                        <div className="flex items-center gap-2">
                            <ShieldCheck className="size-4 text-emerald-600" />
                            <span className="text-xs text-muted-foreground">
                                Total Piket Realisasi
                            </span>
                        </div>
                        <div className="mt-1 text-lg font-bold">
                            {stats.totalRealisasi} Kali
                        </div>
                    </Card>
                    <Card className="px-3 py-2.5">
                        <div className="flex items-center gap-2">
                            <Activity className="size-4 text-amber-600" />
                            <span className="text-xs text-muted-foreground">
                                Target Hari Kerja
                            </span>
                        </div>
                        <div className="mt-1 text-lg font-bold">
                            {target_working_days} Hari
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

                {/* Main Table Card */}
                <div className="overflow-hidden rounded-md border border-border bg-card shadow-xs">
                    {/* Official Document Header in View */}
                    <div className={cn('border-b border-border bg-muted/10 p-4 text-center', compact && 'hidden')}>
                        <div className="text-xs font-bold tracking-wider text-muted-foreground uppercase">
                            Jasa Pendukung Teknis 11 Site
                        </div>
                        <div className="text-sm font-semibold text-foreground uppercase">
                            PLN NP UP Kendari - ULPLTD/PLTG/PLTM {unit.name}
                        </div>
                        <div className="mt-0.5 text-base font-bold tracking-tight text-foreground uppercase">
                            Jadwal Piket Patrol Chek PdM KIT Bulan {month_name}{' '}
                            {filters.year}
                        </div>
                        <div className="text-xs text-muted-foreground uppercase">
                            ULPLTD/PLTG/PLTM {unit.name}
                        </div>
                    </div>

                    {compact ? (
                        <div className="p-3">
                            <MobileTimelineForm<PatrolCheckRow>
                                days={days}
                                rows={rows.filter(
                                    (row) => !row.is_category_header,
                                )}
                                rowKey={(row) =>
                                    row.id ?? `new-${rows.indexOf(row)}`
                                }
                                title={(row) => row.nama || 'Petugas baru'}
                                sectionOf={(row) => row.kategori}
                                categories={[
                                    {
                                        key: 'jadwal',
                                        label: 'Piket',
                                        onClass:
                                            'border-sky-600 bg-sky-500 text-white',
                                    },
                                ]}
                                isOn={(row, _category, day) =>
                                    toDayList(row.jadwal).includes(day)
                                }
                                onToggle={(row, _category, day) =>
                                    handleToggleDay(rows.indexOf(row), day)
                                }
                                details={(row) => (
                                    <>
                                        <TimelineField
                                            label="Nama"
                                            value={row.nama}
                                            onChange={(v) =>
                                                handleUpdateNama(
                                                    rows.indexOf(row),
                                                    v,
                                                )
                                            }
                                            readOnly={!can_write}
                                        />
                                        {can_write && (
                                            <EmployeePicPicker
                                                employees={personnelOptions}
                                                employeeId={row.employee_id}
                                                labelText={row.nama}
                                                onSelect={(id, name) =>
                                                    handlePickEmployee(
                                                        rows.indexOf(row),
                                                        id,
                                                        name,
                                                    )
                                                }
                                                variant="badge"
                                                placeholder="Pilih personil unit"
                                            />
                                        )}
                                        {categories.length > 1 && (
                                            <div className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                                                Kelompok
                                                <ChoiceChips
                                                    options={categories.map(
                                                        (c) => c.key,
                                                    )}
                                                    labels={Object.fromEntries(
                                                        categories.map((c) => [
                                                            c.key,
                                                            c.short,
                                                        ]),
                                                    )}
                                                    value={row.kategori}
                                                    onChange={(next) => {
                                                        if (
                                                            next &&
                                                            next !==
                                                                row.kategori
                                                        ) {
                                                            handleMoveCategory(
                                                                rows.indexOf(
                                                                    row,
                                                                ),
                                                                next,
                                                            );
                                                        }
                                                    }}
                                                    disabled={!can_write}
                                                />
                                            </div>
                                        )}
                                        <div className="grid grid-cols-2 gap-2">
                                            <TimelineField
                                                label="No. HP"
                                                value={row.no_hp || ''}
                                                onChange={(v) =>
                                                    handleUpdateNoHp(
                                                        rows.indexOf(row),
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
                                                    handleUpdateTarget(
                                                        rows.indexOf(row),
                                                        Number(v),
                                                    )
                                                }
                                                readOnly={!can_write}
                                            />
                                        </div>
                                    </>
                                )}
                                summary={(row) =>
                                    `${row.no_hp ? `HP ${row.no_hp} · ` : ''}Target ${row.target} · Piket ${toDayList(row.jadwal).length} hari`
                                }
                                onRemove={(row) =>
                                    handleDeleteRow(rows.indexOf(row))
                                }
                                readOnly={!can_write}
                                editing={mobileEditing}
                                onEditingChange={setMobileEditing}
                                empty="Belum ada petugas piket patrol check."
                            />
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="excel-sheet w-full min-w-[1360px] border-collapse text-xs">
                                <thead>
                                    <tr className="border-b border-border bg-muted/60 text-muted-foreground">
                                        <th
                                            rowSpan={2}
                                            className="w-10 min-w-10 border-r border-border px-2 py-2 text-center font-bold"
                                        >
                                            No.
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-[220px] min-w-[220px] border-r border-border px-3 py-2 text-left font-bold"
                                        >
                                            Nama Personil
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-[110px] min-w-[110px] border-r border-border px-2 py-2 text-center font-bold"
                                        >
                                            No. Hp
                                        </th>
                                        <th
                                            colSpan={daysInMonth}
                                            className="border-r border-border bg-muted/40 px-2 py-1 text-center font-bold tracking-wider uppercase"
                                        >
                                            {month_name} {filters.year}
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-14 min-w-14 border-r border-border px-1 py-2 text-center font-bold"
                                        >
                                            TARGET
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-16 min-w-16 border-r border-border px-1 py-2 text-center font-bold"
                                        >
                                            REALISASI
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-16 min-w-16 border-r border-border px-1 py-2 text-center font-bold"
                                        >
                                            A. KINERJA
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="no-print w-[128px] min-w-[128px] px-2 py-2 text-center font-bold"
                                        >
                                            Aksi
                                        </th>
                                    </tr>
                                    <tr className="border-b border-border bg-muted/30 text-[11px]">
                                        {days.map((d) => (
                                            <th
                                                key={d.day}
                                                title={
                                                    d.holiday ||
                                                    (d.is_weekend
                                                        ? 'Akhir Pekan'
                                                        : `Hari ke-${d.day}`)
                                                }
                                                className={`w-7 min-w-7 border-r border-border py-1 text-center font-medium ${
                                                    d.is_red
                                                        ? 'bg-[#ff0000] font-bold text-white'
                                                        : 'text-muted-foreground'
                                                }`}
                                            >
                                                {d.day}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((row, rIdx) => {
                                        const isCategory =
                                            row.is_category_header;
                                        const jadwalArr = toDayList(row.jadwal);
                                        const realisasi = jadwalArr.length;
                                        const target = row.target;
                                        const kinerja =
                                            target > 0
                                                ? Math.round(
                                                      (realisasi / target) *
                                                          100,
                                                  )
                                                : 0;

                                        if (isCategory) {
                                            return (
                                                <tr
                                                    key={`cat-${rIdx}`}
                                                    className="border-b border-border bg-muted/50 font-bold text-foreground"
                                                >
                                                    <td className="border-r border-border px-2 py-2 text-center">
                                                        {row.no_urut}
                                                    </td>
                                                    <td
                                                        colSpan={
                                                            2 + daysInMonth + 3
                                                        }
                                                        className="border-r border-border px-3 py-2 text-xs tracking-wide uppercase"
                                                    >
                                                        {row.nama}
                                                    </td>
                                                    <td className="no-print px-2 py-1 text-center">
                                                        {can_write && (
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                onClick={() => {
                                                                    setNewCategory(
                                                                        row.kategori,
                                                                    );
                                                                    setAddDialogOpen(
                                                                        true,
                                                                    );
                                                                }}
                                                                className="h-6 gap-1 px-2 text-[11px] text-primary"
                                                                title="Tambah personil di kategori ini"
                                                            >
                                                                <Plus className="size-3" />
                                                                Tambah
                                                            </Button>
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        }

                                        return (
                                            <tr
                                                key={`row-${rIdx}`}
                                                className="border-b border-border transition-colors hover:bg-muted/10"
                                            >
                                                {/* No Urut */}
                                                <td className="border-r border-border px-1 py-1.5 text-center font-medium text-muted-foreground">
                                                    {row.no_urut}
                                                </td>

                                                {/* Nama */}
                                                <td className="w-[220px] min-w-[220px] border-r border-border px-2 py-1 align-middle font-semibold whitespace-normal text-foreground">
                                                    <div className="flex items-center gap-1">
                                                        <AutoWrapCellInput
                                                            value={row.nama}
                                                            onChange={(val) =>
                                                                handleUpdateNama(
                                                                    rIdx,
                                                                    val,
                                                                )
                                                            }
                                                            placeholder="Nama Teknisi..."
                                                            emptyFallback="-"
                                                            wrapperClassName="min-w-0 flex-1"
                                                            className="font-semibold"
                                                            readOnly={
                                                                !can_write
                                                            }
                                                        />
                                                        {can_write && (
                                                            <EmployeePicPicker
                                                                employees={
                                                                    personnelOptions
                                                                }
                                                                employeeId={
                                                                    row.employee_id
                                                                }
                                                                labelText={
                                                                    row.nama
                                                                }
                                                                onSelect={(
                                                                    id,
                                                                    name,
                                                                ) =>
                                                                    handlePickEmployee(
                                                                        rIdx,
                                                                        id,
                                                                        name,
                                                                    )
                                                                }
                                                                variant="icon"
                                                                placeholder="Pilih personil unit"
                                                            />
                                                        )}
                                                    </div>
                                                </td>

                                                {/* No. Hp */}
                                                <td className="border-r border-border px-1 py-1 text-center">
                                                    {can_write ? (
                                                        <input
                                                            type="text"
                                                            value={
                                                                row.no_hp || ''
                                                            }
                                                            onChange={(e) =>
                                                                handleUpdateNoHp(
                                                                    rIdx,
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            placeholder="08xxxxxxxx"
                                                            className="h-6 w-full rounded border border-transparent bg-transparent px-1 text-center text-[11px] text-muted-foreground hover:border-border focus:border-primary focus:bg-background"
                                                        />
                                                    ) : (
                                                        <span className="text-[11px] text-muted-foreground">
                                                            {row.no_hp || '-'}
                                                        </span>
                                                    )}
                                                </td>

                                                {/* Days Checklist (1..31) */}
                                                {days.map((d) => {
                                                    const isMarked =
                                                        jadwalArr.includes(
                                                            d.day,
                                                        );
                                                    const isRed = d.is_red;

                                                    return (
                                                        <td
                                                            key={d.day}
                                                            {...dragCell({
                                                                value: isMarked,
                                                                next: !isMarked,
                                                                apply: () => handleToggleDay(rIdx, d.day),
                                                            })}
                                                            className={`w-7 min-w-7 border-r border-border p-0 text-center font-bold transition-colors ${
                                                                isRed
                                                                    ? 'bg-[#ff0000] text-white'
                                                                    : isMarked
                                                                      ? 'bg-primary/10 font-black text-primary'
                                                                      : 'text-muted-foreground/30 hover:bg-muted/40'
                                                            } ${can_write ? 'cursor-pointer select-none' : ''}`}
                                                            title={`Hari ${d.day} (${d.dow}): Klik untuk centang piket patrol`}
                                                        >
                                                            <div className="flex h-7 w-7 min-w-7 items-center justify-center">
                                                                {isMarked
                                                                    ? DONE_MARK
                                                                    : ''}
                                                            </div>
                                                        </td>
                                                    );
                                                })}

                                                {/* Target */}
                                                <td className="border-r border-border px-1 py-1 text-center font-medium">
                                                    {can_write ? (
                                                        <input
                                                            type="number"
                                                            min={0}
                                                            max={31}
                                                            value={row.target}
                                                            onChange={(e) =>
                                                                handleUpdateTarget(
                                                                    rIdx,
                                                                    parseInt(
                                                                        e.target
                                                                            .value,
                                                                    ) || 0,
                                                                )
                                                            }
                                                            className="h-6 w-11 rounded border border-transparent bg-transparent text-center text-xs font-semibold hover:border-border focus:border-primary focus:bg-background"
                                                        />
                                                    ) : (
                                                        row.target
                                                    )}
                                                </td>

                                                {/* Realisasi */}
                                                <td className="border-r border-border px-2 py-1.5 text-center font-bold text-foreground">
                                                    {realisasi}
                                                </td>

                                                {/* A. Kinerja */}
                                                <td className="border-r border-border px-2 py-1.5 text-center font-bold">
                                                    <span
                                                        className={
                                                            kinerja >= 80
                                                                ? 'text-emerald-600 dark:text-emerald-400'
                                                                : kinerja > 0
                                                                  ? 'text-amber-600 dark:text-amber-400'
                                                                  : 'text-muted-foreground'
                                                        }
                                                    >
                                                        {kinerja}%
                                                    </span>
                                                </td>

                                                {/* Quick Actions */}
                                                <td className="no-print px-1 py-1 text-center">
                                                    <div className="flex items-center justify-center gap-1">
                                                        {can_write && (
                                                            <>
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        handleCheckAllWorkdays(
                                                                            rIdx,
                                                                        )
                                                                    }
                                                                    className="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                                                                    title="Check semua hari kerja"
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
                                                                {otherCategory(
                                                                    row.kategori,
                                                                ) && (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() =>
                                                                            handleMoveCategory(
                                                                                rIdx,
                                                                                otherCategory(
                                                                                    row.kategori,
                                                                                ) as string,
                                                                            )
                                                                        }
                                                                        className="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                                                                        title={`Pindahkan ke ${categoryShort(otherCategory(row.kategori) as string)}`}
                                                                    >
                                                                        <ArrowRightLeft className="size-3.5" />
                                                                    </button>
                                                                )}
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        openEditRowModal(
                                                                            rIdx,
                                                                        )
                                                                    }
                                                                    className="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                                                                    title="Ubah personil"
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
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>

                {/* Table Bottom Action: Tambah Personil */}
                {can_write && (
                    <div className="no-print flex items-center justify-between">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => {
                                if (
                                    !categories.some(
                                        (c) => c.key === newCategory,
                                    )
                                ) {
                                    setNewCategory(categories[0].key);
                                }

                                setAddDialogOpen(true);
                            }}
                            className="gap-1.5 border-dashed text-xs"
                        >
                            <Plus className="size-3.5" />
                            Tambah Personil Piket
                        </Button>
                    </div>
                )}
            </div>

            {/* Modal Tambah Personil */}
            <Dialog open={addDialogOpen} onOpenChange={setAddDialogOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-base font-bold">
                            Tambah Personil Piket
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            Pilih teknisi dari daftar pegawai atau ketik nama
                            personil baru.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3 py-2 text-xs">
                        <div>
                            <Label className="text-xs">Kelompok Kategori</Label>
                            <Select
                                value={newCategory}
                                onValueChange={(value) => setNewCategory(value)}
                            >
                                <SelectTrigger className="mt-1 h-9 w-full text-xs">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {categories.map((c) => (
                                        <SelectItem
                                            key={c.key}
                                            value={c.key}
                                            className="text-xs"
                                        >
                                            {c.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div>
                            <Label className="text-xs">
                                Pilih dari Pegawai Unit (Opsional)
                            </Label>
                            <Select
                                value={
                                    newEmployeeId
                                        ? String(newEmployeeId)
                                        : '__none__'
                                }
                                onValueChange={(value) =>
                                    handleSelectEmployeeAdd(
                                        value === '__none__' ? '' : value,
                                    )
                                }
                            >
                                <SelectTrigger className="mt-1 h-9 w-full text-xs">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        value="__none__"
                                        className="text-xs text-muted-foreground"
                                    >
                                        -- Ketik Nama Manual / Pilih Pegawai --
                                    </SelectItem>
                                    {personnelOptions.map((emp) => (
                                        <SelectItem
                                            key={emp.id}
                                            value={String(emp.id)}
                                            className="text-xs"
                                        >
                                            {emp.name} (
                                            {emp.position || 'Pegawai'})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div>
                            <Label className="text-xs">Nama Personil</Label>
                            <Input
                                value={newNama}
                                onChange={(e) => setNewNama(e.target.value)}
                                placeholder="Nama lengkap personil..."
                                className="mt-1 h-8 text-xs"
                            />
                        </div>
                        <div>
                            <Label className="text-xs">
                                No. Handphone / WhatsApp
                            </Label>
                            <Input
                                value={newNoHp}
                                onChange={(e) => setNewNoHp(e.target.value)}
                                placeholder="Contoh: 081234567890"
                                className="mt-1 h-8 text-xs"
                            />
                        </div>
                        <div>
                            <Label className="text-xs">Target Hari Piket</Label>
                            <Input
                                type="number"
                                min={1}
                                max={31}
                                value={newTarget}
                                onChange={(e) =>
                                    setNewTarget(
                                        parseInt(e.target.value) ||
                                            target_working_days,
                                    )
                                }
                                className="mt-1 h-8 text-xs"
                            />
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
                            disabled={!newNama.trim()}
                        >
                            Tambahkan
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Modal Ubah Personil */}
            <Dialog open={editDialogOpen} onOpenChange={setEditDialogOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-base font-bold">
                            Ubah Data Personil
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            Perbarui detail kelompok kategori, nomor urut, nama
                            personil, atau kontak.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3 py-2 text-xs">
                        <div>
                            <Label className="text-xs">Kelompok Kategori</Label>
                            <Select
                                value={editForm.kategori}
                                onValueChange={(value) =>
                                    setEditForm((prev) => ({
                                        ...prev,
                                        kategori: value,
                                    }))
                                }
                            >
                                <SelectTrigger className="mt-1 h-9 w-full text-xs">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {categories.map((c) => (
                                        <SelectItem
                                            key={c.key}
                                            value={c.key}
                                            className="text-xs"
                                        >
                                            {c.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div>
                            <Label className="text-xs">
                                Pilih dari Pegawai Unit (Opsional)
                            </Label>
                            <Select
                                value={
                                    editForm.employee_id
                                        ? String(editForm.employee_id)
                                        : '__none__'
                                }
                                onValueChange={(value) =>
                                    handleSelectEmployeeEdit(
                                        value === '__none__' ? '' : value,
                                    )
                                }
                            >
                                <SelectTrigger className="mt-1 h-9 w-full text-xs">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        value="__none__"
                                        className="text-xs text-muted-foreground"
                                    >
                                        -- Ketik Nama Manual / Pilih Pegawai --
                                    </SelectItem>
                                    {personnelOptions.map((emp) => (
                                        <SelectItem
                                            key={emp.id}
                                            value={String(emp.id)}
                                            className="text-xs"
                                        >
                                            {emp.name} (
                                            {emp.position || 'Pegawai'})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid grid-cols-4 gap-2">
                            <div className="col-span-1">
                                <Label className="text-xs">No. Urut</Label>
                                <Input
                                    value={editForm.no_urut}
                                    onChange={(e) =>
                                        setEditForm((prev) => ({
                                            ...prev,
                                            no_urut: e.target.value,
                                        }))
                                    }
                                    placeholder="1"
                                    className="mt-1 h-8 text-center text-xs"
                                />
                            </div>
                            <div className="col-span-3">
                                <Label className="text-xs">Target Hari</Label>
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
                            <Label className="text-xs">Nama Personil</Label>
                            <Input
                                value={editForm.nama}
                                onChange={(e) =>
                                    setEditForm((prev) => ({
                                        ...prev,
                                        nama: e.target.value,
                                    }))
                                }
                                placeholder="Nama personil..."
                                className="mt-1 h-8 text-xs"
                            />
                        </div>
                        <div>
                            <Label className="text-xs">
                                No. Handphone / WhatsApp
                            </Label>
                            <Input
                                value={editForm.no_hp}
                                onChange={(e) =>
                                    setEditForm((prev) => ({
                                        ...prev,
                                        no_hp: e.target.value,
                                    }))
                                }
                                placeholder="08xxxxxxxx"
                                className="mt-1 h-8 text-xs"
                            />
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
                            disabled={!editForm.nama.trim()}
                        >
                            Simpan Perubahan
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

PdmJadwalPatrolCheckIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Jadwal PdM & Maturity Level', href: '/pdm/jadwal' },
        {
            title: 'Jadwal Piket Patrol Check PdM KIT',
            href: '/pdm/jadwal/patrol-check',
        },
    ],
};
