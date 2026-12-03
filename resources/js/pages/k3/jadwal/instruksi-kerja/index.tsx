import { Head, router } from '@inertiajs/react';
import {
    Activity,
    ArrowLeft,
    CheckCheck,
    Download,
    Info,
    Plus,
    Printer,
    RotateCcw,
    Save,
    Trash2,
} from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import {
    K3MobileFilterCard,
    K3MobileHeader,
} from '@/components/k3/mobile-page-shell';
import { StickyActionBar } from '@/components/mobile/sticky-action-bar';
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
    useCompactLayout,
    useSimplifiedMobileInput,
} from '@/hooks/use-mobile-module';
import { rowsReadyToSave } from '@/lib/inline-rows';
import { dashboard } from '@/routes';
import jadwal from '@/routes/k3/jadwal';
import instruksiKerja from '@/routes/k3/jadwal/instruksi-kerja';
import type { IdName } from '@/types';

type DayInfo = {
    day: number;
    dow: string;
    is_red: boolean;
    holiday?: string | null;
};

type ServerRow = {
    id: number | null;
    no_urut: number | null;
    kegiatan: string;
    waktu: string;
    pic: string;
    peserta: string;
    rencana: number[];
    realisasi: number[];
    keterangan: string;
};

type Row = ServerRow & { _key: number };

type Props = {
    unit: {
        id: number;
        name: string;
        service_unit_id: number | null;
        service_unit_name: string | null;
    };
    filters: { unit_id: number; month: number; year: number };
    options: { units: IdName[]; years: number[] };
    days: DayInfo[];
    rows: ServerRow[];
    can_write: boolean;
};

type Category = 'rencana' | 'realisasi';
type TextField = 'kegiatan' | 'waktu' | 'pic' | 'peserta' | 'keterangan';

const PRINT_CSS = `
@media print {
    @page { size: A4 landscape; margin: 6mm; }
    body * { visibility: hidden !important; }
    .print-container, .print-container * { visibility: visible !important; }
    .print-container { position: absolute !important; left: 0 !important; top: 0 !important; width: 100% !important; background: #fff !important; color: #000 !important; padding: 0 !important; margin: 0 !important; }
    .no-print { display: none !important; }
    .print-table { width: 100% !important; border-collapse: collapse !important; font-size: 7px !important; }
    .print-table th, .print-table td { border: 1px solid #000 !important; padding: 1px !important; text-align: center !important; vertical-align: middle !important; }
    .print-thead th { background-color: #fff !important; color: #000 !important; font-weight: bold !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
    .print-red-text { color: #dc2626 !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
    .print-red-cell { background-color: #ff0000 !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
}
`;

const hydrate = (rows: ServerRow[]): Row[] =>
    rows.map((r, i) => ({ ...r, _key: i }));

export default function K3InstruksiKerjaPage({
    unit,
    filters,
    options,
    days,
    rows: initialRows,
    can_write,
}: Props) {
    const [rows, setRows] = useState<Row[]>(() => hydrate(initialRows));
    const [nextKey, setNextKey] = useState(initialRows.length);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const compact = useCompactLayout();
    // Phone (user, 2026-12-03): no PDF in the bar inside the shell — print from desktop.
    const simplified = useSimplifiedMobileInput();
    // Phone: the schedule opens read-only; "Ubah Jadwal" switches to the input layout.
    const [mobileEditing, setMobileEditing] = useState(false);

    const [isAddOpen, setIsAddOpen] = useState(false);
    const [form, setForm] = useState({
        kegiatan: '',
        waktu: '08:00-08:30',
        pic: '',
        peserta: 'seluruh Personel',
    });

    const signature = `${filters.unit_id}-${filters.month}-${filters.year}`;
    const [lastSignature, setLastSignature] = useState(signature);

    if (signature !== lastSignature) {
        setLastSignature(signature);
        setRows(hydrate(initialRows));
        setNextKey(initialRows.length);
        setDirty(false);
    }

    const monthName = useMemo(
        () => OPERASI_MONTHS[filters.month - 1] ?? '',
        [filters.month],
    );
    const workingDaysList = useMemo(
        () => days.filter((d) => !d.is_red).map((d) => d.day),
        [days],
    );

    const visit = (patch: Partial<Props['filters']>) => {
        router.get(
            instruksiKerja.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const toggleCell = (key: number, category: Category, day: number) => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r) => {
                if (r._key !== key) {
                    return r;
                }

                const set = new Set(r[category] || []);

                if (set.has(day)) {
                    set.delete(day);
                } else {
                    set.add(day);
                }

                return {
                    ...r,
                    [category]: Array.from(set).sort((a, b) => a - b),
                };
            }),
        );
        setDirty(true);
    };

    const updateField = (key: number, field: TextField, value: string) => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r) => (r._key === key ? { ...r, [field]: value } : r)),
        );
        setDirty(true);
    };

    const handleMarkPlanWorkingDays = () => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r) => ({ ...r, rencana: [...workingDaysList] })),
        );
        setDirty(true);
    };

    const handleAdd = () => {
        if (!form.kegiatan.trim()) {
            return;
        }

        setRows((prev) => [
            ...prev,
            {
                _key: nextKey,
                id: null,
                no_urut: null,
                kegiatan: form.kegiatan.trim(),
                waktu: form.waktu,
                pic: form.pic,
                peserta: form.peserta,
                rencana: [],
                realisasi: [],
                keterangan: '',
            },
        ]);
        setNextKey((k) => k + 1);
        setDirty(true);
        setIsAddOpen(false);
        setForm({
            kegiatan: '',
            waktu: '08:00-08:30',
            pic: '',
            peserta: 'seluruh Personel',
        });
    };

    /** Desktop: Tambah adds an empty row typed in place, like Excel (user, 2026-12-04). */
    const addBlankRow = () => {
        setRows((prev) => [
            ...prev,
            {
                _key: nextKey,
                id: null,
                no_urut: null,
                kegiatan: '',
                waktu: '08:00-08:30',
                pic: '',
                peserta: 'seluruh Personel',
                rencana: [],
                realisasi: [],
                keterangan: '',
            },
        ]);
        setNextKey((k) => k + 1);
        setDirty(true);
    };

    const handleRemove = (key: number) => {
        if (!can_write) {
            return;
        }

        setRows((prev) => prev.filter((r) => r._key !== key));
        setDirty(true);
    };

    const handleReset = () => {
        setRows(hydrate(initialRows));
        setDirty(false);
    };

    const handleSave = () => {
        if (!can_write) {
            return;
        }

        const ready = rowsReadyToSave(
            rows,
            (r) => r.kegiatan,
            (r) =>
                r.rencana.length > 0 ||
                r.realisasi.length > 0 ||
                (r.keterangan ?? '').trim() !== '',
            'Kegiatan',
        );

        if (ready === null) {
            return;
        }

        setSaving(true);
        router.post(
            instruksiKerja.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                rows: ready.map((r, idx) => ({
                    id: r.id,
                    no_urut: idx + 1,
                    kegiatan: r.kegiatan,
                    waktu: r.waktu,
                    pic: r.pic,
                    peserta: r.peserta,
                    rencana: r.rencana,
                    realisasi: r.realisasi,
                    keterangan: r.keterangan,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => setDirty(false),
                onFinish: () => setSaving(false),
            },
        );
    };

    const textCell = (row: Row, field: TextField, extra = '') => (
        <AutoWrapCellInput
            value={row[field] || ''}
            onChange={(val) => updateField(row._key, field, val)}
            className={extra}
            emptyFallback="-"
            readOnly={!can_write}
        />
    );

    const dayCells = (row: Row, category: Category) =>
        days.map((d) => {
            if (d.is_red) {
                return (
                    <td
                        key={`${category}-${d.day}`}
                        className="print-red-cell border border-black bg-[#ff0000] select-none"
                        title={`${d.day} (${d.dow}): Libur / Akhir Pekan`}
                    />
                );
            }

            const isOn = row[category].includes(d.day);

            return (
                <td
                    key={`${category}-${d.day}`}
                    onClick={() => toggleCell(row._key, category, d.day)}
                    className={`border border-black text-center text-[11px] font-bold transition-colors select-none ${
                        isOn
                            ? 'bg-slate-200 text-foreground dark:bg-slate-700'
                            : 'hover:bg-muted/40'
                    } ${can_write ? 'cursor-pointer' : ''}`}
                    title={`Tanggal ${d.day} (${d.dow}) — ${category === 'rencana' ? 'Rencana' : 'Realisasi'}: klik untuk ${isOn ? 'batalkan' : 'tandai (1)'}`}
                >
                    {isOn ? '1' : ''}
                </td>
            );
        });

    return (
        <>
            <Head title={`Jadwal Instruksi Kerja K3L — ${unit.name}`} />
            <style>{PRINT_CSS}</style>

            {compact ? (
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 ${can_write ? 'pb-24' : 'pb-20'}`}
                >
                    <K3MobileHeader
                        title="Jadwal Instruksi Kerja K3L"
                        backHref={jadwal.index().url}
                    />

                    <K3MobileFilterCard
                        unitId={filters.unit_id}
                        units={options.units}
                        onUnitChange={(v) => visit({ unit_id: v })}
                        month={filters.month}
                        onMonthChange={(v) => visit({ month: v })}
                        year={filters.year}
                        years={options.years}
                        onYearChange={(v) => visit({ year: v })}
                    />

                    {can_write && mobileEditing && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={handleMarkPlanWorkingDays}
                            className="h-9 w-full justify-center gap-1.5 text-xs"
                        >
                            <CheckCheck className="size-4 text-primary" />
                            Tandai Rencana Hari Kerja
                        </Button>
                    )}

                    <MobileTimelineForm<Row>
                        days={days}
                        rows={rows}
                        rowKey={(row) => row._key}
                        title={(row) => row.kegiatan || 'Kegiatan baru'}
                        isOn={(row, category, day) =>
                            row[category as Category].includes(day)
                        }
                        onToggle={(row, category, day) =>
                            toggleCell(row._key, category as Category, day)
                        }
                        lockRedDays
                        details={(row) => (
                            <>
                                <TimelineField
                                    label="Kegiatan"
                                    value={row.kegiatan}
                                    onChange={(v) =>
                                        updateField(row._key, 'kegiatan', v)
                                    }
                                    readOnly={!can_write}
                                />
                                <div className="grid grid-cols-2 gap-2">
                                    <TimelineField
                                        label="Waktu"
                                        value={row.waktu || ''}
                                        onChange={(v) =>
                                            updateField(row._key, 'waktu', v)
                                        }
                                        readOnly={!can_write}
                                    />
                                    <TimelineField
                                        label="PIC"
                                        value={row.pic || ''}
                                        onChange={(v) =>
                                            updateField(row._key, 'pic', v)
                                        }
                                        readOnly={!can_write}
                                    />
                                </div>
                                <TimelineField
                                    label="Peserta"
                                    value={row.peserta || ''}
                                    onChange={(v) =>
                                        updateField(row._key, 'peserta', v)
                                    }
                                    readOnly={!can_write}
                                />
                                <TimelineField
                                    label="Keterangan"
                                    value={row.keterangan || ''}
                                    onChange={(v) =>
                                        updateField(row._key, 'keterangan', v)
                                    }
                                    readOnly={!can_write}
                                />
                            </>
                        )}
                        summary={(row) =>
                            `Target ${row.rencana.length} · Realisasi ${row.realisasi.length} · Kinerja ${row.rencana.length > 0 ? Math.round((row.realisasi.length / row.rencana.length) * 100) : 0}%`
                        }
                        onRemove={(row) => handleRemove(row._key)}
                        readOnly={!can_write}
                        editing={mobileEditing}
                        onEditingChange={setMobileEditing}
                    />

                    {can_write && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setIsAddOpen(true)}
                            className="h-9 w-full justify-center gap-1.5 border-dashed text-xs"
                        >
                            <Plus className="size-4" />
                            Tambah Instruksi Kerja
                        </Button>
                    )}

                    <StickyActionBar>
                        {!simplified && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    window.open(
                                        `${instruksiKerja.pdf().url}?unit_id=${filters.unit_id}&month=${filters.month}&year=${filters.year}`,
                                        '_blank',
                                    )
                                }
                                className="gap-1.5"
                            >
                                <Download className="size-4 text-rose-600" />
                                PDF
                            </Button>
                        )}
                        {can_write && (
                            <Button
                                type="button"
                                onClick={handleSave}
                                disabled={saving || !dirty}
                                className="gap-1.5"
                            >
                                <Save className="size-4" />
                                {saving ? 'Menyimpan…' : 'Simpan'}
                            </Button>
                        )}
                    </StickyActionBar>
                </div>
            ) : (
                <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                    {/* Header bar */}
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
                                        Jadwal Instruksi Kerja K3L
                                    </h1>
                                    <Badge
                                        variant="outline"
                                        className="border-primary/30 bg-primary/10 text-primary"
                                    >
                                        {unit.name}
                                    </Badge>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    Klik kotak tanggal pada baris RENC (rencana)
                                    atau REAL (realisasi). Target = jumlah
                                    rencana, kinerja = realisasi ÷ target.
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
                            {can_write &&
                                (!compact || mobileEditing || dirty) && (
                                    <>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={handleMarkPlanWorkingDays}
                                            className="gap-1.5 text-xs"
                                            title="Isi rencana untuk seluruh hari kerja"
                                        >
                                            <CheckCheck className="size-3.5 text-primary" />
                                            Tandai Rencana Hari Kerja
                                        </Button>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={
                                                compact
                                                    ? () => setIsAddOpen(true)
                                                    : addBlankRow
                                            }
                                            className="gap-1.5 text-xs"
                                        >
                                            <Plus className="size-3.5" />
                                            Tambah Kegiatan
                                        </Button>
                                        <Button
                                            size="sm"
                                            onClick={handleSave}
                                            disabled={saving || !dirty}
                                            className="gap-1.5 text-xs"
                                        >
                                            <Save className="size-3.5" />
                                            {saving
                                                ? 'Menyimpan…'
                                                : 'Simpan Jadwal'}
                                        </Button>
                                    </>
                                )}
                            <a
                                href={`${instruksiKerja.pdf().url}?unit_id=${filters.unit_id}&month=${filters.month}&year=${filters.year}`}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="gap-1.5 text-xs"
                                    title="Unduh format PDF resmi"
                                >
                                    <Download className="size-3.5 text-rose-600" />
                                    PDF
                                </Button>
                            </a>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => window.print()}
                                className="gap-1.5 text-xs"
                                title="Cetak Lanskap"
                            >
                                <Printer className="size-3.5" />
                                Cetak
                            </Button>
                        </div>
                    </div>

                    {/* Filters */}
                    <div className="no-print flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3 shadow-xs">
                        <OperasiSelect
                            label="Unit Pembangkit"
                            value={String(filters.unit_id)}
                            onChange={(value) =>
                                visit({ unit_id: Number(value) })
                            }
                            options={options.units.map((u) => ({
                                value: String(u.id),
                                label: u.name,
                            }))}
                        />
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

                    {/* Printable card */}
                    <div className="print-container overflow-hidden rounded-md border border-border bg-card shadow-xs">
                        <div className="border-b border-border p-4">
                            <div className="grid grid-cols-12 items-stretch border border-black dark:border-border">
                                <div className="col-span-3 flex items-center justify-center border-r border-black p-2 dark:border-border">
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
                                <div className="col-span-6 flex flex-col justify-center p-2 text-center">
                                    <div className="text-xs font-bold tracking-wide text-foreground uppercase">
                                        JASA PENDUKUNG TEKNIS UP KENDARI -{' '}
                                        {unit.name.toUpperCase()}
                                    </div>
                                    <div className="mt-0.5 text-[11px] font-semibold text-foreground uppercase">
                                        LAPORAN PROJECT
                                    </div>
                                    <div className="text-[11px] font-bold text-foreground uppercase">
                                        JADWAL INSTRUKSI KERJA K3 DAN LINGKUNGAN
                                        — {monthName.toUpperCase()}{' '}
                                        {filters.year}
                                    </div>
                                </div>
                                <div className="col-span-3 flex items-center justify-center border-l border-black p-2 dark:border-border">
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

                        {compact ? (
                            <div className="p-3">
                                <MobileTimelineForm<Row>
                                    days={days}
                                    rows={rows}
                                    rowKey={(row) => row._key}
                                    title={(row) =>
                                        row.kegiatan || 'Kegiatan baru'
                                    }
                                    isOn={(row, category, day) =>
                                        row[category as Category].includes(day)
                                    }
                                    onToggle={(row, category, day) =>
                                        toggleCell(
                                            row._key,
                                            category as Category,
                                            day,
                                        )
                                    }
                                    lockRedDays
                                    details={(row) => (
                                        <>
                                            <TimelineField
                                                label="Kegiatan"
                                                value={row.kegiatan}
                                                onChange={(v) =>
                                                    updateField(
                                                        row._key,
                                                        'kegiatan',
                                                        v,
                                                    )
                                                }
                                                readOnly={!can_write}
                                            />
                                            <div className="grid grid-cols-2 gap-2">
                                                <TimelineField
                                                    label="Waktu"
                                                    value={row.waktu || ''}
                                                    onChange={(v) =>
                                                        updateField(
                                                            row._key,
                                                            'waktu',
                                                            v,
                                                        )
                                                    }
                                                    readOnly={!can_write}
                                                />
                                                <TimelineField
                                                    label="PIC"
                                                    value={row.pic || ''}
                                                    onChange={(v) =>
                                                        updateField(
                                                            row._key,
                                                            'pic',
                                                            v,
                                                        )
                                                    }
                                                    readOnly={!can_write}
                                                />
                                            </div>
                                            <TimelineField
                                                label="Peserta"
                                                value={row.peserta || ''}
                                                onChange={(v) =>
                                                    updateField(
                                                        row._key,
                                                        'peserta',
                                                        v,
                                                    )
                                                }
                                                readOnly={!can_write}
                                            />
                                            <TimelineField
                                                label="Keterangan"
                                                value={row.keterangan || ''}
                                                onChange={(v) =>
                                                    updateField(
                                                        row._key,
                                                        'keterangan',
                                                        v,
                                                    )
                                                }
                                                readOnly={!can_write}
                                            />
                                        </>
                                    )}
                                    summary={(row) =>
                                        `Target ${row.rencana.length} · Realisasi ${row.realisasi.length} · Kinerja ${row.rencana.length > 0 ? Math.round((row.realisasi.length / row.rencana.length) * 100) : 0}%`
                                    }
                                    onRemove={(row) => handleRemove(row._key)}
                                    readOnly={!can_write}
                                    editing={mobileEditing}
                                    onEditingChange={setMobileEditing}
                                />
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="excel-sheet print-table w-full border-collapse text-xs">
                                    <thead className="print-thead bg-muted/60 dark:bg-muted/30">
                                        <tr>
                                            <th
                                                rowSpan={2}
                                                className="w-8 border border-black p-1 text-center font-bold text-foreground"
                                            >
                                                No
                                            </th>
                                            <th
                                                rowSpan={2}
                                                className="w-64 min-w-56 border border-black p-1 text-left font-bold whitespace-normal text-foreground"
                                            >
                                                Kegiatan
                                            </th>
                                            <th
                                                rowSpan={2}
                                                className="w-20 border border-black p-1 text-center font-bold text-foreground"
                                            >
                                                Waktu
                                            </th>
                                            <th
                                                rowSpan={2}
                                                className="w-16 border border-black p-1 text-center font-bold text-foreground"
                                            >
                                                PIC
                                            </th>
                                            <th
                                                rowSpan={2}
                                                className="w-20 border border-black p-1 text-center font-bold text-foreground"
                                            >
                                                Peserta
                                            </th>
                                            <th
                                                rowSpan={2}
                                                className="w-12 border border-black p-1 text-center font-bold text-foreground"
                                            >
                                                Status
                                            </th>
                                            <th
                                                colSpan={days.length}
                                                className="border border-black p-1 text-center font-bold tracking-wider text-foreground uppercase"
                                            >
                                                Timeline
                                            </th>
                                            <th
                                                rowSpan={2}
                                                className="w-12 border border-black p-1 text-center font-bold text-foreground"
                                            >
                                                TARGET
                                            </th>
                                            <th
                                                rowSpan={2}
                                                className="w-14 border border-black p-1 text-center font-bold text-foreground"
                                            >
                                                REALISASI
                                            </th>
                                            <th
                                                rowSpan={2}
                                                className="w-14 border border-black p-1 text-center font-bold text-foreground"
                                            >
                                                KINERJA
                                            </th>
                                            <th
                                                rowSpan={2}
                                                className="w-48 min-w-40 border border-black p-1 text-left font-bold whitespace-normal text-foreground"
                                            >
                                                KETERANGAN
                                            </th>
                                            {can_write && (
                                                <th
                                                    rowSpan={2}
                                                    className="no-print w-9 border border-black p-1 text-center font-bold text-foreground"
                                                >
                                                    Aksi
                                                </th>
                                            )}
                                        </tr>
                                        <tr>
                                            {days.map((d) => (
                                                <th
                                                    key={d.day}
                                                    className={`w-6 border border-black p-0.5 text-center text-[10px] font-bold ${d.is_red ? 'print-red-text text-red-600' : 'text-foreground'}`}
                                                    title={`${d.day} (${d.dow})${d.holiday ? ` - ${d.holiday}` : ''}`}
                                                >
                                                    {d.day}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {rows.map((row, idx) => {
                                            const target = row.rencana.length;
                                            const realisasi =
                                                row.realisasi.length;
                                            const kinerja =
                                                target > 0
                                                    ? Math.round(
                                                          (realisasi / target) *
                                                              100,
                                                      )
                                                    : 0;

                                            return (
                                                <Fragment key={row._key}>
                                                    {/* RENC row */}
                                                    <tr className="transition-colors hover:bg-muted/10">
                                                        <td
                                                            rowSpan={2}
                                                            className="border border-black p-1 text-center font-medium text-foreground"
                                                        >
                                                            {idx + 1}
                                                        </td>
                                                        <td
                                                            rowSpan={2}
                                                            className="border border-black p-1 text-left align-middle whitespace-normal text-foreground"
                                                        >
                                                            {textCell(
                                                                row,
                                                                'kegiatan',
                                                            )}
                                                        </td>
                                                        <td
                                                            rowSpan={2}
                                                            className="border border-black p-1 text-center align-middle whitespace-normal"
                                                        >
                                                            {textCell(
                                                                row,
                                                                'waktu',
                                                                'text-center',
                                                            )}
                                                        </td>
                                                        <td
                                                            rowSpan={2}
                                                            className="border border-black p-1 text-center align-middle whitespace-normal"
                                                        >
                                                            {textCell(
                                                                row,
                                                                'pic',
                                                                'text-center',
                                                            )}
                                                        </td>
                                                        <td
                                                            rowSpan={2}
                                                            className="border border-black p-1 text-center align-middle whitespace-normal"
                                                        >
                                                            {textCell(
                                                                row,
                                                                'peserta',
                                                                'text-center',
                                                            )}
                                                        </td>
                                                        <td className="border border-black bg-muted/20 p-0.5 text-center text-[10px] font-bold text-foreground">
                                                            RENC
                                                        </td>
                                                        {dayCells(
                                                            row,
                                                            'rencana',
                                                        )}
                                                        <td
                                                            rowSpan={2}
                                                            className="border border-black p-1 text-center align-middle font-bold text-foreground"
                                                        >
                                                            {target}
                                                        </td>
                                                        <td
                                                            rowSpan={2}
                                                            className="border border-black p-1 text-center align-middle font-extrabold text-foreground"
                                                        >
                                                            {realisasi}
                                                        </td>
                                                        <td
                                                            rowSpan={2}
                                                            className={`border border-black p-1 text-center align-middle font-extrabold ${kinerja >= 100 ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'}`}
                                                        >
                                                            {kinerja}%
                                                        </td>
                                                        <td
                                                            rowSpan={2}
                                                            className="border border-black p-1 text-left align-middle whitespace-normal"
                                                        >
                                                            {textCell(
                                                                row,
                                                                'keterangan',
                                                            )}
                                                        </td>
                                                        {can_write && (
                                                            <td
                                                                rowSpan={2}
                                                                className="no-print border border-black p-1 text-center align-middle"
                                                            >
                                                                <Button
                                                                    variant="ghost"
                                                                    size="icon"
                                                                    className="size-6 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                                    onClick={() =>
                                                                        handleRemove(
                                                                            row._key,
                                                                        )
                                                                    }
                                                                    title="Hapus Kegiatan"
                                                                >
                                                                    <Trash2 className="size-3.5" />
                                                                </Button>
                                                            </td>
                                                        )}
                                                    </tr>
                                                    {/* REAL row */}
                                                    <tr className="transition-colors hover:bg-muted/10">
                                                        <td className="border border-black bg-muted/20 p-0.5 text-center text-[10px] font-bold text-foreground">
                                                            REAL
                                                        </td>
                                                        {dayCells(
                                                            row,
                                                            'realisasi',
                                                        )}
                                                    </tr>
                                                </Fragment>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        <div className="border-t border-border bg-muted/20 p-4">
                            <div className="flex flex-col gap-2 text-xs text-muted-foreground sm:flex-row sm:items-center sm:justify-between">
                                <div className="flex flex-wrap items-center gap-4">
                                    <div className="flex items-center gap-1.5">
                                        <span className="size-3.5 rounded-xs border border-red-700 bg-[#ff0000]" />
                                        <span>Hari Libur / Akhir Pekan</span>
                                    </div>
                                    <div className="flex items-center gap-1.5">
                                        <span className="size-3.5 rounded-xs border border-border bg-slate-200 dark:bg-slate-700" />
                                        <span>Terisi (1)</span>
                                    </div>
                                    <div className="flex items-center gap-1.5">
                                        <span className="font-semibold text-foreground">
                                            RENC
                                        </span>
                                        <span>= Rencana ·</span>
                                        <span className="font-semibold text-foreground">
                                            REAL
                                        </span>
                                        <span>= Realisasi</span>
                                    </div>
                                </div>
                                <div className="flex items-center gap-1.5">
                                    <Info className="size-3.5 text-primary" />
                                    <span>
                                        Target otomatis dari jumlah rencana;
                                        kinerja = realisasi ÷ target.
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {/* Add dialog */}
            <Dialog open={isAddOpen} onOpenChange={setIsAddOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Activity className="size-5 text-primary" />
                            Tambah Instruksi Kerja K3L
                        </DialogTitle>
                        <DialogDescription>
                            Tambahkan kegiatan instruksi kerja baru untuk unit{' '}
                            {unit.name}.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-3 py-2 text-sm">
                        <div className="grid gap-1.5">
                            <Label htmlFor="ik-kegiatan">Nama Kegiatan</Label>
                            <Input
                                id="ik-kegiatan"
                                placeholder="Contoh: Safety Briefing"
                                value={form.kegiatan}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        kegiatan: e.target.value,
                                    }))
                                }
                                autoFocus
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="ik-waktu">Waktu</Label>
                            <Input
                                id="ik-waktu"
                                placeholder="08:00-08:30"
                                value={form.waktu}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        waktu: e.target.value,
                                    }))
                                }
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="ik-pic">PIC</Label>
                            <Input
                                id="ik-pic"
                                placeholder="(opsional)"
                                value={form.pic}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        pic: e.target.value,
                                    }))
                                }
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="ik-peserta">Peserta</Label>
                            <Input
                                id="ik-peserta"
                                placeholder="seluruh Personel / PIC K3L"
                                value={form.peserta}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        peserta: e.target.value,
                                    }))
                                }
                            />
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
                            onClick={handleAdd}
                            disabled={!form.kegiatan.trim()}
                        >
                            Tambahkan
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

K3InstruksiKerjaPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Jadwal K3 & Lingkungan', href: jadwal.index() },
        { title: 'Instruksi Kerja K3L', href: instruksiKerja.index() },
    ],
};
