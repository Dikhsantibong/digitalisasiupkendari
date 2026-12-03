import { Head, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Droplets,
    Plus,
    Printer,
    RotateCcw,
    Save,
    Trash2,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { toast } from 'sonner';
import {
    K3InputExportButtons,
    K3MobilePdfButton,
} from '@/components/k3/input-export-buttons';
import {
    K3MobileFilterCard,
    K3MobileHeader,
} from '@/components/k3/mobile-page-shell';
import {
    MobileEntryCard,
    MobileFormScreen,
} from '@/components/mobile/entry-flow';
import { StickyActionBar } from '@/components/mobile/sticky-action-bar';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { dashboard } from '@/routes';
import k3Input from '@/routes/k3/input';
import airLimbah from '@/routes/k3/input/air-limbah';
import type { IdName } from '@/types';

type ServerRow = {
    id: number | null;
    no_urut: number | null;
    area_penyiraman: string;
    tanggal: string | null;
    waktu_penyiraman: string;
    metode_pemanfaatan: string;
    debit_awal: number;
    debit_akhir: number;
    debit_jumlah: number;
    frekuensi: string;
    pic: string;
    keterangan: string;
    sort_order: number;
};

type Row = ServerRow & { _key: number };

type Props = {
    unit: {
        id: number;
        name: string;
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
    };
    rows: ServerRow[];
    defaultAreas: string[];
    can_write: boolean;
};

const PRINT_CSS = `
@media print {
    @page { size: A4 landscape; margin: 8mm 10mm; }
    body * { visibility: hidden !important; }
    .print-container, .print-container * { visibility: visible !important; }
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
    .no-print { display: none !important; }
    .print-table {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 8px !important;
    }
    .print-table th, .print-table td {
        border: 1px solid #000 !important;
        padding: 5px 3px !important;
        text-align: center !important;
        vertical-align: middle !important;
    }
    .print-thead th {
        background-color: #85b5e1 !important;
        color: #000 !important;
        font-weight: bold !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
}
`;

const hydrate = (rows: ServerRow[]): Row[] =>
    rows.map((r, i) => ({ ...r, _key: i }));

function formatIndoDate(dateStr: string | null): string {
    if (!dateStr) {
        return '-';
    }

    try {
        const parts = dateStr.split('-');

        if (parts.length !== 3) {
            return dateStr;
        }

        const year = parts[0];
        const monthIndex = parseInt(parts[1], 10) - 1;
        const day = parseInt(parts[2], 10);
        const months = [
            'Januari',
            'Februari',
            'Maret',
            'April',
            'Mei',
            'Juni',
            'Juli',
            'Agustus',
            'September',
            'Oktober',
            'November',
            'Desember',
        ];

        return `${day} ${months[monthIndex] ?? parts[1]} ${year}`;
    } catch {
        return dateStr;
    }
}

export default function AirLimbahPage({
    unit,
    filters,
    options,
    rows: initialRows,
    defaultAreas,
    can_write,
}: Props) {
    const [rows, setRows] = useState<Row[]>(() => hydrate(initialRows));
    const compact = useCompactLayout();
    const [nextKey, setNextKey] = useState(initialRows.length);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);

    // Modal state for Create and Edit
    const [modalOpen, setModalOpen] = useState(false);
    const [editingKey, setEditingKey] = useState<number | null>(null);
    const [form, setForm] = useState({
        area_penyiraman: '',
        tanggal: '',
        waktu_penyiraman: '16.00 WITA',
        metode_pemanfaatan: 'Penyiraman Tanaman',
        debit_awal: '0',
        debit_akhir: '1',
        debit_jumlah: '1',
        frekuensi: '1',
        pic: 'K3L',
        keterangan: '',
    });

    const signature = `${filters.unit_id}-${filters.month}-${filters.year}`;
    const [lastSignature, setLastSignature] = useState(signature);

    if (signature !== lastSignature) {
        setLastSignature(signature);
        setRows(hydrate(initialRows));
        setNextKey(initialRows.length);
        setDirty(false);
    }

    const monthLabel = useMemo(
        () => OPERASI_MONTHS[filters.month - 1] ?? `Bulan ${filters.month}`,
        [filters.month],
    );

    const monthOptions = useMemo(
        () =>
            OPERASI_MONTHS.map((label, idx) => ({
                value: String(idx + 1),
                label,
            })),
        [],
    );

    const totalDebitJumlah = useMemo(
        () => rows.reduce((sum, r) => sum + (Number(r.debit_jumlah) || 0), 0),
        [rows],
    );

    const handleFilterChange = (
        key: 'unit_id' | 'month' | 'year',
        val: number,
    ) => {
        router.get(
            airLimbah.index().url,
            { ...filters, [key]: val },
            { preserveState: false, preserveScroll: true },
        );
    };

    const handleSave = (onSaved?: () => void, rowsToSave: Row[] = rows) => {
        if (!can_write) {
            return;
        }

        const blankIndex = rowsToSave.findIndex(
            (r) => !r.area_penyiraman.trim(),
        );

        if (blankIndex !== -1) {
            toast.error(
                `Area penyiraman pada baris #${blankIndex + 1} wajib diisi.`,
            );

            return;
        }

        setSaving(true);
        router.post(
            airLimbah.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                rows: rowsToSave.map((r, i) => ({
                    id: r.id,
                    area_penyiraman: r.area_penyiraman,
                    tanggal: r.tanggal || null,
                    waktu_penyiraman: r.waktu_penyiraman || null,
                    metode_pemanfaatan: r.metode_pemanfaatan || null,
                    debit_awal: Number(r.debit_awal) || 0,
                    debit_akhir: Number(r.debit_akhir) || 0,
                    debit_jumlah: Number(r.debit_jumlah) || 0,
                    frekuensi: r.frekuensi || null,
                    pic: r.pic || null,
                    keterangan: r.keterangan || null,
                    sort_order: i,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setDirty(false);
                    toast.success(
                        'Logbook pemantauan air limbah berhasil disimpan.',
                    );
                    onSaved?.();
                },
                onError: (errs) => {
                    const firstMsg = Object.values(errs)[0];
                    toast.error(
                        typeof firstMsg === 'string'
                            ? firstMsg
                            : 'Gagal menyimpan data.',
                    );
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    const handleReset = () => {
        setRows(hydrate(initialRows));
        setDirty(false);
        toast.info('Perubahan dibatalkan ke data terakhir yang tersimpan.');
    };

    const openCreateModal = () => {
        setEditingKey(null);
        // Default tanggal to 1st of month/year or current
        const padMonth = String(filters.month).padStart(2, '0');
        const defaultDate = `${filters.year}-${padMonth}-01`;

        setForm({
            area_penyiraman: defaultAreas[0] || '',
            tanggal: defaultDate,
            waktu_penyiraman: '16.00 WITA',
            metode_pemanfaatan: 'Penyiraman Tanaman',
            debit_awal: '0',
            debit_akhir: '1',
            debit_jumlah: '1',
            frekuensi: '1',
            pic: 'K3L',
            keterangan: '',
        });
        setModalOpen(true);
    };

    const openEditModal = (row: Row) => {
        setEditingKey(row._key);
        setForm({
            area_penyiraman: row.area_penyiraman,
            tanggal: row.tanggal || '',
            waktu_penyiraman: row.waktu_penyiraman || '16.00 WITA',
            metode_pemanfaatan: row.metode_pemanfaatan || 'Penyiraman Tanaman',
            debit_awal: String(row.debit_awal ?? 0),
            debit_akhir: String(row.debit_akhir ?? 0),
            debit_jumlah: String(row.debit_jumlah ?? 0),
            frekuensi: row.frekuensi || '1',
            pic: row.pic || 'K3L',
            keterangan: row.keterangan || '',
        });
        setModalOpen(true);
    };

    const handleDebitChange = (
        field: 'debit_awal' | 'debit_akhir',
        value: string,
    ) => {
        const nextForm = { ...form, [field]: value };
        const awal =
            parseFloat(field === 'debit_awal' ? value : form.debit_awal) || 0;
        const akhir =
            parseFloat(field === 'debit_akhir' ? value : form.debit_akhir) || 0;
        const jumlah = Math.max(0, akhir - awal);
        nextForm.debit_jumlah = String(Math.round(jumlah * 100) / 100);
        setForm(nextForm);
    };

    const handleFormSubmit = (): Row[] | null => {
        if (!form.area_penyiraman.trim()) {
            toast.error('Area penyiraman wajib diisi.');

            return null;
        }

        let nextRows: Row[];

        const debitAwal = parseFloat(form.debit_awal) || 0;
        const debitAkhir = parseFloat(form.debit_akhir) || 0;
        const debitJumlah = Math.max(0, debitAkhir - debitAwal);

        if (editingKey === null) {
            // Create new
            const newRow: Row = {
                _key: nextKey,
                id: null,
                no_urut: rows.length + 1,
                area_penyiraman: form.area_penyiraman.trim(),
                tanggal: form.tanggal || null,
                waktu_penyiraman: form.waktu_penyiraman.trim() || '16.00 WITA',
                metode_pemanfaatan:
                    form.metode_pemanfaatan.trim() || 'Penyiraman Tanaman',
                debit_awal: debitAwal,
                debit_akhir: debitAkhir,
                debit_jumlah: debitJumlah,
                frekuensi: form.frekuensi.trim() || '1',
                pic: form.pic.trim() || 'K3L',
                keterangan: form.keterangan.trim(),
                sort_order: rows.length,
            };
            nextRows = [...rows, newRow];
            setRows(nextRows);
            setNextKey((k) => k + 1);
        } else {
            // Update existing
            nextRows = rows.map((r) =>
                    r._key === editingKey
                        ? {
                              ...r,
                              area_penyiraman: form.area_penyiraman.trim(),
                              tanggal: form.tanggal || null,
                              waktu_penyiraman:
                                  form.waktu_penyiraman.trim() || '16.00 WITA',
                              metode_pemanfaatan:
                                  form.metode_pemanfaatan.trim() ||
                                  'Penyiraman Tanaman',
                              debit_awal: debitAwal,
                              debit_akhir: debitAkhir,
                              debit_jumlah: debitJumlah,
                              frekuensi: form.frekuensi.trim() || '1',
                              pic: form.pic.trim() || 'K3L',
                              keterangan: form.keterangan.trim(),
                          }
                        : r,
                );
            setRows(nextRows);
        }

        setDirty(true);
        setModalOpen(false);
        toast.success(
            editingKey === null
                ? 'Baris baru ditambahkan ke tabel.'
                : 'Data baris berhasil diperbarui.',
        );

        return nextRows;
    };

    const handleDeleteRow = (key: number) => {
        setRows(
            rows
                .filter((r) => r._key !== key)
                .map((r, idx) => ({ ...r, no_urut: idx + 1 })),
        );
        setDirty(true);
        toast.info('Baris dihapus dari daftar sementara.');
    };

    const addInlineRow = () => {
        const padMonth = String(filters.month).padStart(2, '0');
        const defaultDate = `${filters.year}-${padMonth}-01`;

        setRows((current) => [
            ...current,
            {
                _key: nextKey,
                id: null,
                no_urut: current.length + 1,
                area_penyiraman: '',
                tanggal: defaultDate,
                waktu_penyiraman: '16.00 WITA',
                metode_pemanfaatan: 'Penyiraman Tanaman',
                debit_awal: 0,
                debit_akhir: 1,
                debit_jumlah: 1,
                frekuensi: '1',
                pic: 'K3L',
                keterangan: '',
                sort_order: current.length,
            },
        ]);
        setNextKey((k) => k + 1);
        setDirty(true);
    };

    const updateInlineRow = (
        key: number,
        field: keyof ServerRow,
        value: string | number | null,
    ) => {
        setRows((current) =>
            current.map((r) => {
                if (r._key !== key) {
                    return r;
                }

                const next = { ...r, [field]: value };

                if (field === 'debit_awal' || field === 'debit_akhir') {
                    const awal = Number(next.debit_awal) || 0;
                    const akhir = Number(next.debit_akhir) || 0;
                    next.debit_jumlah =
                        Math.round(Math.max(0, akhir - awal) * 100) / 100;
                }

                return next;
            }),
        );
        setDirty(true);
    };

    const handlePrint = () => {
        window.print();
    };

    const pdfUrl = `${airLimbah.pdf().url}?unit_id=${filters.unit_id}&month=${filters.month}&year=${filters.year}`;

    const modalBody = (
                    <div className="grid gap-4 py-3">
                        {/* Area Penyiraman */}
                        <div className="space-y-1.5">
                            <Label htmlFor="area_penyiraman">
                                Area Penyiraman
                            </Label>
                            <Input
                                id="area_penyiraman"
                                value={form.area_penyiraman}
                                onChange={(e) =>
                                    setForm({
                                        ...form,
                                        area_penyiraman: e.target.value,
                                    })
                                }
                                placeholder="Contoh: Taman Area Kantor"
                                list="default-areas-list"
                            />
                            <datalist id="default-areas-list">
                                {defaultAreas.map((area) => (
                                    <option key={area} value={area} />
                                ))}
                            </datalist>
                            <div className="flex flex-wrap gap-1 pt-1">
                                {defaultAreas.map((area) => (
                                    <button
                                        key={area}
                                        type="button"
                                        onClick={() =>
                                            setForm({
                                                ...form,
                                                area_penyiraman: area,
                                            })
                                        }
                                        className="rounded bg-muted px-2 py-0.5 text-[11px] text-muted-foreground transition-colors hover:bg-primary/10 hover:text-primary"
                                    >
                                        + {area}
                                    </button>
                                ))}
                            </div>
                        </div>

                        {/* Tanggal & Waktu */}
                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="tanggal">Tanggal</Label>
                                <Input
                                    id="tanggal"
                                    type="date"
                                    value={form.tanggal}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            tanggal: e.target.value,
                                        })
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="waktu_penyiraman">
                                    Waktu Penyiraman
                                </Label>
                                <Input
                                    id="waktu_penyiraman"
                                    value={form.waktu_penyiraman}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            waktu_penyiraman: e.target.value,
                                        })
                                    }
                                    placeholder="Contoh: 16.00 WITA"
                                />
                            </div>
                        </div>

                        {/* Metode Pemanfaatan */}
                        <div className="space-y-1.5">
                            <Label htmlFor="metode_pemanfaatan">
                                Metode Pemanfaatan
                            </Label>
                            <Input
                                id="metode_pemanfaatan"
                                value={form.metode_pemanfaatan}
                                onChange={(e) =>
                                    setForm({
                                        ...form,
                                        metode_pemanfaatan: e.target.value,
                                    })
                                }
                                placeholder="Contoh: Penyiraman Tanaman"
                            />
                        </div>

                        {/* Debit Flow Meter */}
                        <div className="space-y-2 rounded-lg border border-border bg-muted/30 p-3">
                            <Label className="text-xs font-semibold text-foreground">
                                Debit Air (Flow Meter)
                            </Label>
                            <div className="grid grid-cols-3 gap-2">
                                <div className="space-y-1">
                                    <span className="text-[11px] text-muted-foreground">
                                        Awal
                                    </span>
                                    <Input
                                        type="number"
                                        step="any"
                                        value={form.debit_awal}
                                        onChange={(e) =>
                                            handleDebitChange(
                                                'debit_awal',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="0"
                                    />
                                </div>
                                <div className="space-y-1">
                                    <span className="text-[11px] text-muted-foreground">
                                        Akhir
                                    </span>
                                    <Input
                                        type="number"
                                        step="any"
                                        value={form.debit_akhir}
                                        onChange={(e) =>
                                            handleDebitChange(
                                                'debit_akhir',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="0"
                                    />
                                </div>
                                <div className="space-y-1">
                                    <span className="text-[11px] font-semibold text-primary">
                                        Jumlah (Selisih)
                                    </span>
                                    <Input
                                        type="number"
                                        step="any"
                                        value={form.debit_jumlah}
                                        readOnly
                                        className="bg-primary/10 font-bold text-primary"
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Frekuensi & PIC */}
                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="frekuensi">
                                    Rotasi & Frekuensi (kali/bulan)
                                </Label>
                                <Input
                                    id="frekuensi"
                                    value={form.frekuensi}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            frekuensi: e.target.value,
                                        })
                                    }
                                    placeholder="Contoh: 1"
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="pic">PIC Pelaksana</Label>
                                <Input
                                    id="pic"
                                    value={form.pic}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            pic: e.target.value,
                                        })
                                    }
                                    placeholder="Contoh: K3L"
                                />
                            </div>
                        </div>
                    </div>
    );

    return (
        <>
            <Head
                title={`Logbook Pemantauan Air Limbah - ${unit.name} - ${monthLabel} ${filters.year}`}
            />
            <style>{PRINT_CSS}</style>

            {compact ? (
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 print:hidden ${can_write ? 'pb-24' : 'pb-20'}`}
                >
                    <K3MobileHeader
                        title="Logbook Air Limbah"
                        backHref={k3Input.index().url}
                    />

                    <K3MobileFilterCard
                        unitId={filters.unit_id}
                        units={options.units}
                        onUnitChange={(v) => handleFilterChange('unit_id', v)}
                        month={filters.month}
                        onMonthChange={(v) => handleFilterChange('month', v)}
                        year={filters.year}
                        years={options.years}
                        onYearChange={(v) => handleFilterChange('year', v)}
                    />

                    <div className="flex justify-end">
                        <K3MobilePdfButton
                            input="air-limbah"
                            query={{
                                unit_id: filters.unit_id,
                                month: filters.month,
                                year: filters.year,
                            }}
                            pdfUrl={pdfUrl}
                        />
                    </div>

                    {rows.length === 0 ? (
                        <div className="rounded-xl border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
                            Belum ada catatan logbook air limbah pada periode
                            ini.
                        </div>
                    ) : (
                        <div className="flex flex-col gap-2.5">
                            {rows.map((row, index) => (
                                <MobileEntryCard
                                    key={row._key}
                                    leading={index + 1}
                                    title={
                                        row.area_penyiraman ||
                                        'Area belum diisi'
                                    }
                                    subtitle={[
                                        row.tanggal
                                            ? formatIndoDate(row.tanggal)
                                            : null,
                                        row.waktu_penyiraman,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                    badge={
                                        <Badge
                                            variant="secondary"
                                            className="font-mono text-xs font-bold text-primary"
                                        >
                                            {row.debit_jumlah}
                                        </Badge>
                                    }
                                    onClick={
                                        can_write
                                            ? () => openEditModal(row)
                                            : undefined
                                    }
                                />
                            ))}
                        </div>
                    )}


                    {can_write && (
                        <StickyActionBar>
                            <Button size="lg" variant="outline" onClick={openCreateModal}>
                                <Plus className="size-4" />
                                Tambah
                            </Button>
                            <Button size="lg" onClick={() => handleSave()} disabled={!dirty || saving}>
                                <Save className="size-4" />
                                {saving ? 'Menyimpan…' : dirty ? 'Simpan' : 'Tersimpan'}
                            </Button>
                        </StickyActionBar>
                    )}
                </div>
            ) : (
                <div className="flex flex-1 flex-col gap-4 p-4 md:p-6 print:hidden">
                    <PageHeader
                        title="Logbook Pemantauan Pemanfaatan Air Limbah"
                        description={`Pencatatan volume dan debit pemanfaatan air limbah untuk penyiraman taman & penghijauan - ${unit.name} (${monthLabel} ${filters.year}).`}
                        actions={
                            <div className="flex flex-wrap items-center gap-2">
                                {dirty && (
                                    <Badge
                                        variant="outline"
                                        className="border-amber-500 bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300"
                                    >
                                        Ada perubahan belum disimpan
                                    </Badge>
                                )}
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        router.get(k3Input.index().url)
                                    }
                                >
                                    <ArrowLeft className="mr-1.5 size-4" />
                                    Kembali ke Input K3
                                </Button>
                            </div>
                        }
                    />

                    {/* Filter & Action Toolbar */}
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card p-4">
                        <div className="flex flex-wrap items-center gap-3">
                            <OperasiSelect
                                label="Unit Pembangkit"
                                value={String(filters.unit_id)}
                                options={options.units.map((u) => ({
                                    value: String(u.id),
                                    label: u.name,
                                }))}
                                onChange={(val) =>
                                    handleFilterChange('unit_id', Number(val))
                                }
                            />
                            <OperasiSelect
                                label="Bulan"
                                value={String(filters.month)}
                                options={monthOptions}
                                onChange={(val) =>
                                    handleFilterChange('month', Number(val))
                                }
                            />
                            <OperasiSelect
                                label="Tahun"
                                value={String(filters.year)}
                                options={options.years.map((y) => ({
                                    value: String(y),
                                    label: String(y),
                                }))}
                                onChange={(val) =>
                                    handleFilterChange('year', Number(val))
                                }
                            />
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            {can_write && (
                                <>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={addInlineRow}
                                        className="gap-1.5"
                                    >
                                        <Plus className="size-4" />
                                        Tambah Baris
                                    </Button>
                                    <Button
                                        size="sm"
                                        onClick={() => handleSave()}
                                        disabled={!dirty || saving}
                                        className="gap-1.5"
                                    >
                                        <Save className="size-4" />
                                        {saving
                                            ? 'Menyimpan...'
                                            : 'Simpan Perubahan'}
                                    </Button>
                                    {dirty && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={handleReset}
                                            className="gap-1 text-muted-foreground"
                                        >
                                            <RotateCcw className="size-3.5" />
                                            Batal
                                        </Button>
                                    )}
                                </>
                            )}
                            <K3InputExportButtons
                                input="air-limbah"
                                query={{
                                    unit_id: filters.unit_id,
                                    month: filters.month,
                                    year: filters.year,
                                }}
                                pdfUrl={pdfUrl}
                            />
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={handlePrint}
                                className="gap-1.5"
                            >
                                <Printer className="size-4" />
                                Print
                            </Button>
                        </div>
                    </div>

                    {/* Official Header Preview Container */}
                    <div className="overflow-hidden rounded-lg border border-border bg-card shadow-sm">
                        {/* Official PLN & MKP Kop Header */}
                        <div className="grid grid-cols-[56px_1fr_56px] items-center border-b border-border bg-muted/40 p-2 text-center sm:grid-cols-[140px_1fr_140px] sm:p-4">
                            <div className="flex items-center justify-center p-1">
                                <img
                                    src="/logo/sidebar-logo.png"
                                    alt="PLN Nusantara Power"
                                    className="max-h-8 max-w-full object-contain sm:max-h-12 sm:max-w-[130px]"
                                    onError={(e) => {
                                        (
                                            e.target as HTMLElement
                                        ).style.display = 'none';
                                    }}
                                />
                            </div>
                            <div className="space-y-0.5 px-2">
                                <h2 className="text-xs font-bold tracking-wider text-muted-foreground uppercase md:text-sm">
                                    Jasa Pendukung Teknis UP Kendari {unit.name}
                                </h2>
                                <h3 className="text-xs font-semibold tracking-wide text-foreground uppercase md:text-sm">
                                    Laporan Project Sentral {unit.name}
                                </h3>
                                <h1 className="text-sm font-extrabold tracking-wide text-primary uppercase md:text-base">
                                    Logbook Pemantauan Pemanfaatan Air Limbah
                                </h1>
                                <p className="text-[11px] text-muted-foreground">
                                    Periode:{' '}
                                    <span className="font-semibold text-foreground">
                                        {monthLabel} {filters.year}
                                    </span>
                                </p>
                            </div>
                            <div className="flex items-center justify-center p-1">
                                <img
                                    src="/logo/mkp.jpg"
                                    alt="MKP Mitra Karya Prima"
                                    className="max-h-8 max-w-full object-contain sm:max-h-12 sm:max-w-[130px]"
                                    onError={(e) => {
                                        (
                                            e.target as HTMLElement
                                        ).style.display = 'none';
                                    }}
                                />
                            </div>
                        </div>

                        {/* Table View */}
                        {can_write && (
                            <datalist id="default-areas-list">
                                {defaultAreas.map((area) => (
                                    <option key={area} value={area} />
                                ))}
                            </datalist>
                        )}
                        <div className="overflow-x-auto">
                            <table className="excel-sheet w-full border-collapse text-left text-xs">
                                <thead>
                                    <tr className="border-b border-slate-300 bg-[#85b5e1]/30 text-center font-semibold text-slate-800 dark:border-slate-700 dark:bg-slate-800/80 dark:text-slate-200">
                                        <th
                                            rowSpan={2}
                                            className="w-12 border-r border-slate-300 px-3 py-2.5 dark:border-slate-700"
                                        >
                                            No
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="min-w-[200px] border-r border-slate-300 px-3 py-2.5 text-left dark:border-slate-700"
                                        >
                                            Area Penyiraman
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="min-w-[130px] border-r border-slate-300 px-3 py-2.5 dark:border-slate-700"
                                        >
                                            Tanggal
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="min-w-[115px] border-r border-slate-300 px-3 py-2.5 dark:border-slate-700"
                                        >
                                            Waktu Penyiraman
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="min-w-[165px] border-r border-slate-300 px-3 py-2.5 dark:border-slate-700"
                                        >
                                            Metode Pemanfaatan
                                        </th>
                                        <th
                                            colSpan={3}
                                            className="border-r border-b border-slate-300 px-3 py-1.5 dark:border-slate-700"
                                        >
                                            Debit Air (Flow Meter)
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="min-w-[140px] border-r border-slate-300 px-3 py-2.5 dark:border-slate-700"
                                        >
                                            Rotasi dan Frekuensi penyiraman
                                            (kali/bulan)
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="w-24 border-r border-slate-300 px-3 py-2.5 dark:border-slate-700"
                                        >
                                            PIC
                                        </th>
                                        {can_write && (
                                            <th
                                                rowSpan={2}
                                                className="w-12 px-2 py-2.5 text-center"
                                            >
                                                Aksi
                                            </th>
                                        )}
                                    </tr>
                                    <tr className="border-b border-slate-300 bg-[#85b5e1]/40 text-center font-semibold text-slate-800 dark:border-slate-700 dark:bg-slate-800/90 dark:text-slate-200">
                                        <th className="w-20 border-r border-slate-300 px-2 py-1.5 dark:border-slate-700">
                                            Awal
                                        </th>
                                        <th className="w-20 border-r border-slate-300 px-2 py-1.5 dark:border-slate-700">
                                            Akhir
                                        </th>
                                        <th className="w-20 border-r border-slate-300 px-2 py-1.5 dark:border-slate-700">
                                            Jumlah
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {rows.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={can_write ? 11 : 10}
                                                className="py-8 text-center text-muted-foreground"
                                            >
                                                Belum ada catatan logbook untuk
                                                periode ini.
                                            </td>
                                        </tr>
                                    ) : (
                                        rows.map((row, index) => {
                                            const cellInput =
                                                'h-8 w-full rounded-none border-0 bg-transparent px-2 text-xs shadow-none focus:bg-yellow-50/70 focus-visible:ring-1 dark:focus:bg-yellow-950/30';

                                            return (
                                                <tr
                                                    key={row._key}
                                                    className="transition-colors hover:bg-muted/40"
                                                >
                                                    <td className="border-r border-border px-3 py-2 text-center font-medium text-muted-foreground">
                                                        {index + 1}
                                                    </td>
                                                    <td className="border-r border-border p-0.5 font-medium text-foreground">
                                                        {can_write ? (
                                                            <Input
                                                                type="text"
                                                                list="default-areas-list"
                                                                value={
                                                                    row.area_penyiraman
                                                                }
                                                                onChange={(e) =>
                                                                    updateInlineRow(
                                                                        row._key,
                                                                        'area_penyiraman',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                placeholder="Nama area penyiraman…"
                                                                className={`${cellInput} font-medium`}
                                                            />
                                                        ) : (
                                                            <span className="block px-2.5 py-2">
                                                                {
                                                                    row.area_penyiraman
                                                                }
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="border-r border-border p-0.5 text-center text-muted-foreground">
                                                        {can_write ? (
                                                            <Input
                                                                type="date"
                                                                value={
                                                                    row.tanggal ??
                                                                    ''
                                                                }
                                                                onChange={(e) =>
                                                                    updateInlineRow(
                                                                        row._key,
                                                                        'tanggal',
                                                                        e.target
                                                                            .value ||
                                                                            null,
                                                                    )
                                                                }
                                                                className={`${cellInput} text-center`}
                                                            />
                                                        ) : (
                                                            <span className="block px-2.5 py-2">
                                                                {formatIndoDate(
                                                                    row.tanggal,
                                                                )}
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="border-r border-border p-0.5 text-center">
                                                        {can_write ? (
                                                            <Input
                                                                type="text"
                                                                value={
                                                                    row.waktu_penyiraman
                                                                }
                                                                onChange={(e) =>
                                                                    updateInlineRow(
                                                                        row._key,
                                                                        'waktu_penyiraman',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                placeholder="16.00 WITA"
                                                                className={`${cellInput} text-center font-mono`}
                                                            />
                                                        ) : (
                                                            <Badge
                                                                variant="secondary"
                                                                className="font-mono text-[11px]"
                                                            >
                                                                {row.waktu_penyiraman ||
                                                                    '-'}
                                                            </Badge>
                                                        )}
                                                    </td>
                                                    <td className="border-r border-border p-0.5">
                                                        {can_write ? (
                                                            <Input
                                                                type="text"
                                                                value={
                                                                    row.metode_pemanfaatan
                                                                }
                                                                onChange={(e) =>
                                                                    updateInlineRow(
                                                                        row._key,
                                                                        'metode_pemanfaatan',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                placeholder="Penyiraman Tanaman"
                                                                className={
                                                                    cellInput
                                                                }
                                                            />
                                                        ) : (
                                                            <span className="inline-flex items-center gap-1.5 px-2.5 py-2 text-muted-foreground">
                                                                <Droplets className="size-3.5 text-blue-500" />
                                                                {
                                                                    row.metode_pemanfaatan
                                                                }
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="border-r border-border p-0.5 text-center font-mono">
                                                        {can_write ? (
                                                            <Input
                                                                type="number"
                                                                step="0.01"
                                                                min="0"
                                                                value={
                                                                    row.debit_awal
                                                                }
                                                                onChange={(e) =>
                                                                    updateInlineRow(
                                                                        row._key,
                                                                        'debit_awal',
                                                                        e.target
                                                                            .value ===
                                                                            ''
                                                                            ? 0
                                                                            : parseFloat(
                                                                                  e
                                                                                      .target
                                                                                      .value,
                                                                              ) ||
                                                                              0,
                                                                    )
                                                                }
                                                                className={`${cellInput} text-center font-mono`}
                                                            />
                                                        ) : (
                                                            <span className="block px-2 py-2">
                                                                {row.debit_awal}
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="border-r border-border p-0.5 text-center font-mono">
                                                        {can_write ? (
                                                            <Input
                                                                type="number"
                                                                step="0.01"
                                                                min="0"
                                                                value={
                                                                    row.debit_akhir
                                                                }
                                                                onChange={(e) =>
                                                                    updateInlineRow(
                                                                        row._key,
                                                                        'debit_akhir',
                                                                        e.target
                                                                            .value ===
                                                                            ''
                                                                            ? 0
                                                                            : parseFloat(
                                                                                  e
                                                                                      .target
                                                                                      .value,
                                                                              ) ||
                                                                              0,
                                                                    )
                                                                }
                                                                className={`${cellInput} text-center font-mono`}
                                                            />
                                                        ) : (
                                                            <span className="block px-2 py-2">
                                                                {
                                                                    row.debit_akhir
                                                                }
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="border-r border-border bg-primary/5 px-2 py-2 text-center font-mono font-bold text-primary">
                                                        {row.debit_jumlah}
                                                    </td>
                                                    <td className="border-r border-border p-0.5 text-center font-medium">
                                                        {can_write ? (
                                                            <Input
                                                                type="text"
                                                                value={
                                                                    row.frekuensi
                                                                }
                                                                onChange={(e) =>
                                                                    updateInlineRow(
                                                                        row._key,
                                                                        'frekuensi',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                placeholder="1"
                                                                className={`${cellInput} text-center font-medium`}
                                                            />
                                                        ) : (
                                                            <span className="block px-2 py-2">
                                                                {row.frekuensi}
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="border-r border-border p-0.5 text-center">
                                                        {can_write ? (
                                                            <Input
                                                                type="text"
                                                                value={row.pic}
                                                                onChange={(e) =>
                                                                    updateInlineRow(
                                                                        row._key,
                                                                        'pic',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                placeholder="K3L"
                                                                className={`${cellInput} text-center font-semibold text-emerald-700 dark:text-emerald-400`}
                                                            />
                                                        ) : (
                                                            <Badge
                                                                variant="outline"
                                                                className="font-semibold text-emerald-600 dark:text-emerald-400"
                                                            >
                                                                {row.pic ||
                                                                    'K3L'}
                                                            </Badge>
                                                        )}
                                                    </td>
                                                    {can_write && (
                                                        <td className="px-2 py-1 text-center">
                                                            <Button
                                                                type="button"
                                                                variant="ghost"
                                                                size="icon"
                                                                className="size-7 text-destructive hover:bg-destructive/10"
                                                                onClick={() =>
                                                                    handleDeleteRow(
                                                                        row._key,
                                                                    )
                                                                }
                                                                title="Hapus baris"
                                                            >
                                                                <Trash2 className="size-3.5" />
                                                            </Button>
                                                        </td>
                                                    )}
                                                </tr>
                                            );
                                        })
                                    )}
                                </tbody>
                                {rows.length > 0 && (
                                    <tfoot>
                                        <tr className="border-t-2 border-border bg-muted/60 font-semibold">
                                            <td
                                                colSpan={5}
                                                className="border-r border-border px-4 py-2.5 text-right tracking-wider text-muted-foreground uppercase"
                                            >
                                                Total Debit Pemanfaatan Air
                                                Limbah:
                                            </td>
                                            <td
                                                colSpan={3}
                                                className="border-r border-border bg-primary/10 px-3 py-2.5 text-center font-mono text-sm font-bold text-primary"
                                            >
                                                {Math.round(
                                                    totalDebitJumlah * 100,
                                                ) / 100}
                                            </td>
                                            <td
                                                colSpan={can_write ? 3 : 2}
                                                className="px-3 py-2.5 text-xs text-muted-foreground"
                                            >
                                                ({rows.length} area terdata)
                                            </td>
                                        </tr>
                                    </tfoot>
                                )}
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* Phones: the entry form is its own screen; desktop edits inline like Excel (user, 2026-12-04). */}
            {compact ? (
                modalOpen && (
                    <MobileFormScreen
                        title={editingKey === null ? 'Catatan air limbah baru' : 'Ubah catatan air limbah'}
                        subtitle="Pemanfaatan Air Limbah"
                        onBack={() => setModalOpen(false)}
                        onDelete={
                            editingKey === null
                                ? undefined
                                : () => {
                                      handleDeleteRow(editingKey);
                                      setModalOpen(false);
                                  }
                        }
                        deleteLabel="Hapus catatan"
                        onSave={() => {
                            const next = handleFormSubmit();

                            if (next) {
                                handleSave(undefined, next);
                            }
                        }}
                        saving={saving}
                    >
                        {modalBody}
                    </MobileFormScreen>
                )
            ) : null}

            {/* Print View Container */}
            <div className="print-container hidden print:block">
                <table
                    style={{
                        width: '100%',
                        borderCollapse: 'collapse',
                        border: '1.5px solid #000',
                        marginBottom: '8px',
                    }}
                >
                    <tbody>
                        <tr>
                            <td
                                style={{
                                    width: '130px',
                                    textAlign: 'center',
                                    padding: '4px',
                                    border: '1px solid #000',
                                }}
                            >
                                <img
                                    src="/logo/sidebar-logo.png"
                                    alt="PLN"
                                    style={{
                                        maxHeight: '42px',
                                        maxWidth: '120px',
                                    }}
                                />
                            </td>
                            <td
                                style={{
                                    textAlign: 'center',
                                    padding: '4px 8px',
                                    border: '1px solid #000',
                                }}
                            >
                                <div
                                    style={{
                                        fontSize: '10px',
                                        fontWeight: 'bold',
                                        textTransform: 'uppercase',
                                    }}
                                >
                                    JASA PENDUKUNG TEKNIS UP KENDARI{' '}
                                    {unit.name.toUpperCase()}
                                </div>
                                <div
                                    style={{
                                        fontSize: '9px',
                                        fontWeight: 'bold',
                                        textTransform: 'uppercase',
                                        marginTop: '2px',
                                    }}
                                >
                                    LAPORAN PROJECT SENTRAL{' '}
                                    {unit.name.toUpperCase()}
                                </div>
                                <div
                                    style={{
                                        fontSize: '9.5px',
                                        fontWeight: 'bold',
                                        textTransform: 'uppercase',
                                        textDecoration: 'underline',
                                        marginTop: '2px',
                                    }}
                                >
                                    LOGBOOK PEMANTAUAN PEMANFAATAN AIR LIMBAH
                                </div>
                                <div
                                    style={{
                                        fontSize: '7.5px',
                                        marginTop: '2px',
                                    }}
                                >
                                    Bulan: {monthLabel} {filters.year}
                                </div>
                            </td>
                            <td
                                style={{
                                    width: '130px',
                                    textAlign: 'center',
                                    padding: '4px',
                                    border: '1px solid #000',
                                }}
                            >
                                <img
                                    src="/logo/mkp.jpg"
                                    alt="MKP"
                                    style={{
                                        maxHeight: '42px',
                                        maxWidth: '120px',
                                    }}
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>

                <table className="print-table">
                    <thead className="print-thead">
                        <tr>
                            <th rowSpan={2} style={{ width: '25px' }}>
                                No
                            </th>
                            <th
                                rowSpan={2}
                                style={{
                                    width: '180px',
                                    textAlign: 'left',
                                    paddingLeft: '8px',
                                }}
                            >
                                Area Penyiraman
                            </th>
                            <th rowSpan={2} style={{ width: '90px' }}>
                                Tanggal
                            </th>
                            <th rowSpan={2} style={{ width: '90px' }}>
                                Waktu Penyiraman
                            </th>
                            <th
                                rowSpan={2}
                                style={{
                                    width: '120px',
                                    textAlign: 'left',
                                    paddingLeft: '8px',
                                }}
                            >
                                Metode Pemanfaatan
                            </th>
                            <th colSpan={3}>Debit Air (Flow Meter)</th>
                            <th rowSpan={2} style={{ width: '120px' }}>
                                Rotasi dan Frekuensi penyiraman (kali/bulan)
                            </th>
                            <th rowSpan={2} style={{ width: '55px' }}>
                                PIC
                            </th>
                        </tr>
                        <tr>
                            <th style={{ width: '45px' }}>Awal</th>
                            <th style={{ width: '45px' }}>Akhir</th>
                            <th style={{ width: '45px' }}>Jumlah</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((r, i) => (
                            <tr key={r._key}>
                                <td style={{ fontWeight: 'bold' }}>{i + 1}</td>
                                <td
                                    style={{
                                        textAlign: 'left',
                                        paddingLeft: '8px',
                                    }}
                                >
                                    {r.area_penyiraman}
                                </td>
                                <td>{formatIndoDate(r.tanggal)}</td>
                                <td>{r.waktu_penyiraman}</td>
                                <td
                                    style={{
                                        textAlign: 'left',
                                        paddingLeft: '8px',
                                    }}
                                >
                                    {r.metode_pemanfaatan}
                                </td>
                                <td>{r.debit_awal}</td>
                                <td>{r.debit_akhir}</td>
                                <td style={{ fontWeight: 'bold' }}>
                                    {r.debit_jumlah}
                                </td>
                                <td>{r.frekuensi}</td>
                                <td>{r.pic}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </>
    );
}

AirLimbahPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input K3 & Keamanan', href: k3Input.index() },
        { title: 'Logbook Pemantauan Air Limbah', href: airLimbah.index() },
    ],
};
