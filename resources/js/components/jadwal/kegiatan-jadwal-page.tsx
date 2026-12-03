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
import { toast } from 'sonner';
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
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    useCompactLayout,
    useSimplifiedMobileInput,
} from '@/hooks/use-mobile-module';
import { KEGIATAN_GROUPS } from '@/lib/jadwal-kegiatan';
import type { KegiatanGrup } from '@/lib/jadwal-kegiatan';
import type { IdName } from '@/types';

type Grup = KegiatanGrup;

/** What differs per divisi: titles and the page's routes. */
export type KegiatanJadwalConfig = {
    /** Short title (phone header, browser tab). */
    title: string;
    /** Full title on the desktop header. */
    longTitle: string;
    /** Last kop line, e.g. "JADWAL KEGIATAN K3L". */
    kopTitle: string;
    /** Name in the add dialog, e.g. "K3L" → "Tambah Kegiatan K3L". */
    subject: string;
    placeholder: string;
    routes: { index: string; store: string; pdf: string; back: string };
    /** PDF in the phone bar inside the shell (default on; K3 turns it off, user 2026-12-03). */
    phonePdf?: boolean;
};

type DayInfo = {
    day: number;
    dow: string;
    is_weekend: boolean;
    is_holiday: boolean;
    is_red: boolean;
    holiday?: string | null;
};

type ServerRow = {
    id: number | null;
    grup: Grup;
    no_urut: number | null;
    kegiatan: string;
    target: number;
    realisasi_count: number;
    jadwal: number[];
    jadwal_manual?: number[];
    jadwal_input?: number[];
    keterangan?: string;
    sort_order: number;
};

type Row = ServerRow & {
    _key: number;
    jadwal_manual: number[];
    jadwal_input: number[];
};

export type KegiatanJadwalProps = {
    unit: {
        id: number;
        name: string;
        service_unit_id: number | null;
        service_unit_name: string | null;
    };
    filters: { unit_id: number; month: number; year: number };
    options: { units: IdName[]; years: number[] };
    days: DayInfo[];
    target_working_days: number;
    rows: ServerRow[];
    can_write: boolean;
};

type Props = KegiatanJadwalProps & { config: KegiatanJadwalConfig };

const GROUPS = KEGIATAN_GROUPS;

const PRINT_CSS = `
@media print {
    @page { size: A4 landscape; margin: 6mm; }
    body * { visibility: hidden !important; }
    .print-container, .print-container * { visibility: visible !important; }
    .print-container { position: absolute !important; left: 0 !important; top: 0 !important; width: 100% !important; background: #fff !important; color: #000 !important; padding: 0 !important; margin: 0 !important; }
    .no-print { display: none !important; }
    .print-table { width: 100% !important; border-collapse: collapse !important; font-size: 7.5px !important; }
    .print-table th, .print-table td { border: 1px solid #000 !important; padding: 2px 1px !important; text-align: center !important; vertical-align: middle !important; }
    .print-thead th { background-color: #ffffff !important; color: #000 !important; font-weight: bold !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
    .print-red-text { color: #dc2626 !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
    .print-red-cell { background-color: #ff0000 !important; color: #fff !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
    .print-group-row { background-color: #e5e7eb !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
}
`;

const hydrate = (rows: ServerRow[]): Row[] =>
    rows.map((r, i) => ({
        ...r,
        jadwal_manual: r.jadwal_manual ?? r.jadwal ?? [],
        jadwal_input: r.jadwal_input ?? [],
        _key: i,
    }));

/**
 * Jadwal Kegiatan per divisi (user, 2026-11-25): one monthly sheet of the
 * divisi's activities grouped I. Harian, II. Mingguan, III. Bulanan and
 * IV. Non Rutin; click a date to mark it done (realisasi / kinerja).
 * Shared by K3 (Kegiatan Rutin K3L), Operasi and Pemeliharaan.
 */
export function KegiatanJadwalPage({
    config,
    unit,
    filters,
    options,
    days,
    target_working_days,
    rows: initialRows,
    can_write,
}: Props) {
    const [rows, setRows] = useState<Row[]>(() => hydrate(initialRows));
    const [nextKey, setNextKey] = useState(initialRows.length);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const compact = useCompactLayout();
    const simplified = useSimplifiedMobileInput();
    const showPhonePdf = !simplified || config.phonePdf !== false;
    // Phone: the schedule opens read-only; "Ubah Jadwal" switches to the input layout.
    const [mobileEditing, setMobileEditing] = useState(false);

    const [isAddOpen, setIsAddOpen] = useState(false);
    const [newGrup, setNewGrup] = useState<Grup>('harian');
    const [newKegiatan, setNewKegiatan] = useState('');
    const [newTarget, setNewTarget] = useState(target_working_days);

    const signature = `${filters.unit_id}-${filters.month}-${filters.year}`;
    const [lastSignature, setLastSignature] = useState(signature);
    const [lastInitialRows, setLastInitialRows] = useState(initialRows);

    if (signature !== lastSignature || initialRows !== lastInitialRows) {
        setLastSignature(signature);
        setLastInitialRows(initialRows);
        setRows(hydrate(initialRows));
        setNextKey(initialRows.length);
        setDirty(false);
    }

    const workingDaysList = useMemo(
        () => days.filter((d) => !d.is_red).map((d) => d.day),
        [days],
    );

    const visit = (patch: Partial<Props['filters']>) => {
        router.get(
            config.routes.index,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const toggleDay = (key: number, day: number) => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r) => {
                if (r._key !== key || r.jadwal_input.includes(day)) {
                    return r;
                }

                const set = new Set(r.jadwal_manual || []);

                if (set.has(day)) {
                    set.delete(day);
                } else {
                    set.add(day);
                }

                const manual = Array.from(set).sort((a, b) => a - b);
                const jadwal = Array.from(
                    new Set([...manual, ...r.jadwal_input]),
                ).sort((a, b) => a - b);

                return {
                    ...r,
                    jadwal_manual: manual,
                    jadwal,
                    realisasi_count: jadwal.length,
                };
            }),
        );
        setDirty(true);
    };

    const updateField = (
        key: number,
        field: 'kegiatan' | 'target' | 'keterangan',
        value: string | number,
    ) => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r) => (r._key === key ? { ...r, [field]: value } : r)),
        );
        setDirty(true);
    };

    const handleMarkAllWorkingDays = () => {
        if (!can_write) {
            return;
        }

        setRows((prev) =>
            prev.map((r) => {
                const manual = [...workingDaysList];
                const merged = Array.from(
                    new Set([...manual, ...r.jadwal_input]),
                ).sort((a, b) => a - b);

                return {
                    ...r,
                    jadwal_manual: manual,
                    jadwal: merged,
                    realisasi_count: merged.length,
                };
            }),
        );
        setDirty(true);
    };

    const defaultTargetFor = (grup: Grup): number => {
        if (grup === 'mingguan') {
            return 4;
        }

        if (grup === 'bulanan') {
            return 1;
        }

        if (grup === 'non_rutin') {
            return 0;
        }

        return target_working_days;
    };

    const handleAddInlineRow = (grup: Grup) => {
        if (!can_write) {
            return;
        }

        setRows((prev) => [
            ...prev,
            {
                _key: nextKey,
                id: null,
                grup,
                no_urut: null,
                kegiatan: '',
                target: defaultTargetFor(grup),
                realisasi_count: 0,
                jadwal: [],
                jadwal_manual: [],
                jadwal_input: [],
                keterangan: '',
                sort_order: prev.length,
            },
        ]);
        setNextKey((k) => k + 1);
        setDirty(true);
    };

    const handleAddActivity = () => {
        if (!newKegiatan.trim()) {
            return;
        }

        setRows((prev) => [
            ...prev,
            {
                _key: nextKey,
                id: null,
                grup: newGrup,
                no_urut: null,
                kegiatan: newKegiatan.trim(),
                target: Number(newTarget) || target_working_days,
                realisasi_count: 0,
                jadwal: [],
                jadwal_manual: [],
                jadwal_input: [],
                keterangan: '',
                sort_order: prev.length,
            },
        ]);
        setNextKey((k) => k + 1);
        setDirty(true);
        setIsAddOpen(false);
        setNewKegiatan('');
    };

    const handleRemoveRow = (key: number) => {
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

        const cleaned = rows.filter(
            (r) =>
                !(
                    r.kegiatan.trim() === '' &&
                    (r.jadwal || []).length === 0 &&
                    !(r.keterangan || '').trim()
                ),
        );

        if (cleaned.some((r) => r.kegiatan.trim() === '')) {
            toast.error(
                'Nama kegiatan tidak boleh kosong. Isi nama kegiatan atau hapus baris kosong.',
            );

            return;
        }

        setSaving(true);

        // Persist grouped and in display order so the stored sequence is stable.
        const ordered = GROUPS.flatMap((g) =>
            cleaned.filter((r) => r.grup === g.key),
        );

        router.post(
            config.routes.store,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                rows: ordered.map((r, idx) => ({
                    id: r.id,
                    grup: r.grup,
                    no_urut: idx + 1,
                    kegiatan: r.kegiatan.trim(),
                    target: r.target,
                    jadwal: r.jadwal_manual,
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

    return (
        <>
            <Head title={`${config.title} — ${unit.name}`} />
            <style>{PRINT_CSS}</style>

            {compact ? (
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 ${can_write ? 'pb-24' : 'pb-20'}`}
                >
                    <K3MobileHeader
                        title={config.title}
                        backHref={config.routes.back}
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
                            onClick={handleMarkAllWorkingDays}
                            className="h-9 w-full justify-center gap-1.5 text-xs"
                        >
                            <CheckCheck className="size-4 text-primary" />
                            Tandai Semua Hari Kerja
                        </Button>
                    )}

                    <MobileTimelineForm<Row>
                        days={days}
                        rows={GROUPS.flatMap((group) =>
                            rows.filter((r) => r.grup === group.key),
                        )}
                        rowKey={(row) => row._key}
                        title={(row) => row.kegiatan || 'Kegiatan baru'}
                        sectionOf={(row) => {
                            const group = GROUPS.find(
                                (g) => g.key === row.grup,
                            );

                            return group
                                ? `${group.roman}. ${group.label}`
                                : '';
                        }}
                        categories={[
                            {
                                key: 'jadwal',
                                label: 'Terlaksana',
                                onClass:
                                    'border-emerald-600 bg-emerald-500 text-black',
                            },
                        ]}
                        isOn={(row, _category, day) =>
                            (row.jadwal || []).includes(day)
                        }
                        onToggle={(row, _category, day) =>
                            toggleDay(row._key, day)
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
                                        label="Target"
                                        type="number"
                                        value={row.target}
                                        onChange={(v) =>
                                            updateField(
                                                row._key,
                                                'target',
                                                Number(v),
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
                                        placeholder="Catatan…"
                                    />
                                </div>
                            </>
                        )}
                        summary={(row) => {
                            const target = row.target ?? target_working_days;
                            const realisasi = (row.jadwal || []).length;

                            return `Target ${target} · Realisasi ${realisasi} · Kinerja ${target > 0 ? Math.round((realisasi / target) * 100) : 0}%`;
                        }}
                        onRemove={(row) => handleRemoveRow(row._key)}
                        readOnly={!can_write}
                        editing={mobileEditing}
                        onEditingChange={setMobileEditing}
                        empty="Belum ada kegiatan."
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
                            Tambah Kegiatan
                        </Button>
                    )}

                    <StickyActionBar>
                        {showPhonePdf && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    window.open(
                                        `${config.routes.pdf}?unit_id=${filters.unit_id}&month=${filters.month}&year=${filters.year}`,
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
                                onClick={() => router.get(config.routes.back)}
                                title="Kembali ke Daftar Jadwal"
                            >
                                <ArrowLeft className="size-4" />
                            </Button>
                            <div>
                                <div className="flex items-center gap-2">
                                    <h1 className="text-xl font-bold text-foreground">
                                        {config.longTitle}
                                    </h1>
                                    <Badge
                                        variant="outline"
                                        className="border-primary/30 bg-primary/10 text-primary"
                                    >
                                        {unit.name}
                                    </Badge>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    Klik kotak tanggal untuk menandai
                                    pelaksanaan (otomatis terisi 1 &amp;
                                    terakumulasi ke realisasi/kinerja).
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
                                            onClick={handleMarkAllWorkingDays}
                                            className="gap-1.5 text-xs"
                                            title="Tandai seluruh hari kerja non-libur"
                                        >
                                            <CheckCheck className="size-3.5 text-primary" />
                                            Tandai Semua Hari Kerja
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
                                href={`${config.routes.pdf}?unit_id=${filters.unit_id}&month=${filters.month}&year=${filters.year}`}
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
                        {/* Document header */}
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
                                        JASA PENDUKUNG TEKNIS 11 &amp; 6 SITE -
                                        KIT
                                    </div>
                                    <div className="text-xs font-bold text-foreground uppercase">
                                        PLN NP UP KENDARI -{' '}
                                        {unit.name.toUpperCase()}
                                    </div>
                                    <div className="mt-0.5 text-[11px] font-semibold text-foreground uppercase">
                                        LAPORAN PROJECT
                                    </div>
                                    <div className="text-[11px] font-bold text-foreground uppercase">
                                        {config.kopTitle}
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

                        {/* Table */}
                        {compact ? (
                            <div className="p-3">
                                <MobileTimelineForm<Row>
                                    days={days}
                                    rows={GROUPS.flatMap((group) =>
                                        rows.filter(
                                            (r) => r.grup === group.key,
                                        ),
                                    )}
                                    rowKey={(row) => row._key}
                                    title={(row) =>
                                        row.kegiatan || 'Kegiatan baru'
                                    }
                                    sectionOf={(row) => {
                                        const group = GROUPS.find(
                                            (g) => g.key === row.grup,
                                        );

                                        return group
                                            ? `${group.roman}. ${group.label}`
                                            : '';
                                    }}
                                    categories={[
                                        {
                                            key: 'jadwal',
                                            label: 'Terlaksana',
                                            onClass:
                                                'border-emerald-600 bg-emerald-500 text-black',
                                        },
                                    ]}
                                    isOn={(row, _category, day) =>
                                        (row.jadwal || []).includes(day)
                                    }
                                    onToggle={(row, _category, day) =>
                                        toggleDay(row._key, day)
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
                                                    label="Target"
                                                    type="number"
                                                    value={row.target}
                                                    onChange={(v) =>
                                                        updateField(
                                                            row._key,
                                                            'target',
                                                            Number(v),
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
                                                    placeholder="Catatan…"
                                                />
                                            </div>
                                        </>
                                    )}
                                    summary={(row) => {
                                        const target =
                                            row.target ?? target_working_days;
                                        const realisasi = (row.jadwal || [])
                                            .length;

                                        return `Target ${target} · Realisasi ${realisasi} · Kinerja ${target > 0 ? Math.round((realisasi / target) * 100) : 0}%`;
                                    }}
                                    onRemove={(row) =>
                                        handleRemoveRow(row._key)
                                    }
                                    readOnly={!can_write}
                                    editing={mobileEditing}
                                    onEditingChange={setMobileEditing}
                                    empty="Belum ada kegiatan."
                                />
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="excel-sheet print-table w-full border-collapse text-xs">
                                    <thead className="print-thead bg-muted/60 dark:bg-muted/30">
                                        <tr>
                                            <th
                                                rowSpan={2}
                                                className="w-10 border border-black p-2 text-center font-bold text-foreground"
                                            >
                                                No
                                            </th>
                                            <th
                                                rowSpan={2}
                                                className="w-72 min-w-64 border border-black p-2 text-left font-bold whitespace-normal text-foreground"
                                            >
                                                Nama Peralatan / Kegiatan
                                            </th>
                                            <th
                                                colSpan={days.length}
                                                className="border border-black p-1.5 text-center font-bold tracking-wider text-foreground uppercase"
                                            >
                                                Tanggal
                                            </th>
                                            <th
                                                rowSpan={2}
                                                className="w-14 border border-black p-2 text-center font-bold text-foreground"
                                            >
                                                TARGET
                                            </th>
                                            <th
                                                rowSpan={2}
                                                className="w-16 border border-black p-2 text-center font-bold text-foreground"
                                            >
                                                REALISASI
                                            </th>
                                            <th
                                                rowSpan={2}
                                                className="w-16 border border-black p-2 text-center font-bold text-foreground"
                                            >
                                                KINERJA
                                            </th>
                                            <th
                                                rowSpan={2}
                                                className="w-56 min-w-44 border border-black p-2 text-left font-bold whitespace-normal text-foreground"
                                            >
                                                Keterangan
                                            </th>
                                            {can_write && (
                                                <th
                                                    rowSpan={2}
                                                    className="no-print w-10 border border-black p-2 text-center font-bold text-foreground"
                                                >
                                                    Aksi
                                                </th>
                                            )}
                                        </tr>
                                        <tr>
                                            {days.map((d) => (
                                                <th
                                                    key={d.day}
                                                    className={`w-7 border border-black p-1 text-center font-bold ${d.is_red ? 'print-red-text text-red-600' : 'text-foreground'}`}
                                                    title={`${d.day} (${d.dow})${d.holiday ? ` - ${d.holiday}` : ''}`}
                                                >
                                                    {d.day}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {GROUPS.map((group) => {
                                            const groupRows = rows.filter(
                                                (r) => r.grup === group.key,
                                            );

                                            return (
                                                <Fragment key={group.key}>
                                                    <tr className="print-group-row bg-muted/70 dark:bg-muted/40">
                                                        <td className="border border-black p-1 text-center text-sm font-bold text-foreground">
                                                            {group.roman}
                                                        </td>
                                                        <td
                                                            colSpan={
                                                                1 +
                                                                days.length +
                                                                4
                                                            }
                                                            className="border border-black p-1 text-left text-sm font-bold text-foreground italic"
                                                        >
                                                            <div className="flex items-center justify-between gap-2">
                                                                <span>
                                                                    {
                                                                        group.label
                                                                    }
                                                                </span>
                                                                {can_write && (
                                                                    <Button
                                                                        type="button"
                                                                        variant="ghost"
                                                                        size="sm"
                                                                        className="no-print h-6 gap-1 text-xs font-medium text-foreground not-italic hover:bg-black/10 dark:hover:bg-white/10"
                                                                        onClick={() =>
                                                                            handleAddInlineRow(
                                                                                group.key,
                                                                            )
                                                                        }
                                                                    >
                                                                        <Plus className="size-3.5" />
                                                                        Tambah
                                                                        Kegiatan
                                                                    </Button>
                                                                )}
                                                            </div>
                                                        </td>
                                                        {can_write && (
                                                            <td className="no-print border border-black" />
                                                        )}
                                                    </tr>

                                                    {groupRows.map(
                                                        (row, li) => {
                                                            const realisasi = (
                                                                row.jadwal || []
                                                            ).length;
                                                            const target =
                                                                row.target ??
                                                                target_working_days;
                                                            const kinerja =
                                                                target > 0
                                                                    ? Math.round(
                                                                          (realisasi /
                                                                              target) *
                                                                              100,
                                                                      )
                                                                    : 0;

                                                            return (
                                                                <tr
                                                                    key={
                                                                        row._key
                                                                    }
                                                                    className="transition-colors hover:bg-muted/10"
                                                                >
                                                                    <td className="border border-black p-1 text-center font-medium text-foreground">
                                                                        {li + 1}
                                                                    </td>
                                                                    <td className="min-w-64 border border-black p-1 align-middle whitespace-normal text-foreground">
                                                                        <AutoWrapCellInput
                                                                            value={
                                                                                row.kegiatan
                                                                            }
                                                                            onChange={(
                                                                                val,
                                                                            ) =>
                                                                                updateField(
                                                                                    row._key,
                                                                                    'kegiatan',
                                                                                    val,
                                                                                )
                                                                            }
                                                                            placeholder={
                                                                                config.placeholder
                                                                            }
                                                                            readOnly={
                                                                                !can_write
                                                                            }
                                                                        />
                                                                    </td>
                                                                    {days.map(
                                                                        (d) => {
                                                                            if (
                                                                                d.is_red
                                                                            ) {
                                                                                return (
                                                                                    <td
                                                                                        key={
                                                                                            d.day
                                                                                        }
                                                                                        className="print-red-cell border border-black bg-[#ff0000] select-none"
                                                                                        title={`${d.day} (${d.dow}): Libur / Akhir Pekan`}
                                                                                    />
                                                                                );
                                                                            }

                                                                            const isDone =
                                                                                row.jadwal.includes(
                                                                                    d.day,
                                                                                );
                                                                            const fromInput =
                                                                                row.jadwal_input.includes(
                                                                                    d.day,
                                                                                );

                                                                            return (
                                                                                <td
                                                                                    key={
                                                                                        d.day
                                                                                    }
                                                                                    onClick={() =>
                                                                                        toggleDay(
                                                                                            row._key,
                                                                                            d.day,
                                                                                        )
                                                                                    }
                                                                                    className={`border border-black text-center font-bold transition-colors select-none ${
                                                                                        fromInput
                                                                                            ? 'bg-emerald-500/20 text-emerald-800 dark:bg-emerald-500/30 dark:text-emerald-200'
                                                                                            : isDone
                                                                                              ? 'bg-slate-200 text-foreground dark:bg-slate-700'
                                                                                              : 'hover:bg-muted/40'
                                                                                    } ${can_write && !fromInput ? 'cursor-pointer' : ''}`}
                                                                                    title={
                                                                                        fromInput
                                                                                            ? `Tanggal ${d.day} (${d.dow}): Otomatis terealisasi dari input`
                                                                                            : `Tanggal ${d.day} (${d.dow}): ${isDone ? 'Terlaksana (1) - klik untuk batalkan' : 'Belum - klik untuk tandai (1)'}`
                                                                                    }
                                                                                >
                                                                                    {fromInput
                                                                                        ? '✓'
                                                                                        : isDone
                                                                                          ? '1'
                                                                                          : ''}
                                                                                </td>
                                                                            );
                                                                        },
                                                                    )}
                                                                    <td className="border border-black p-1 text-center font-bold text-foreground">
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
                                                                                        row._key,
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
                                                                    <td className="border border-black p-1 text-center font-extrabold text-foreground">
                                                                        {
                                                                            realisasi
                                                                        }
                                                                    </td>
                                                                    <td
                                                                        className={`border border-black p-1 text-center font-extrabold ${kinerja >= 100 ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'}`}
                                                                    >
                                                                        {
                                                                            kinerja
                                                                        }
                                                                        %
                                                                    </td>
                                                                    <td className="min-w-44 border border-black p-1 align-middle whitespace-normal text-foreground">
                                                                        <AutoWrapCellInput
                                                                            value={
                                                                                row.keterangan ||
                                                                                ''
                                                                            }
                                                                            onChange={(
                                                                                val,
                                                                            ) =>
                                                                                updateField(
                                                                                    row._key,
                                                                                    'keterangan',
                                                                                    val,
                                                                                )
                                                                            }
                                                                            placeholder="Catatan…"
                                                                            emptyFallback="-"
                                                                            readOnly={
                                                                                !can_write
                                                                            }
                                                                        />
                                                                    </td>
                                                                    {can_write && (
                                                                        <td className="no-print border border-black p-1 text-center">
                                                                            <Button
                                                                                variant="ghost"
                                                                                size="icon"
                                                                                className="size-6 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                                                onClick={() =>
                                                                                    handleRemoveRow(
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
                                                            );
                                                        },
                                                    )}
                                                </Fragment>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        {/* Legend */}
                        <div className="border-t border-border bg-muted/20 p-4">
                            <div className="flex flex-col gap-2 text-xs text-muted-foreground sm:flex-row sm:items-center sm:justify-between">
                                <div className="flex flex-wrap items-center gap-4">
                                    <div className="flex items-center gap-1.5">
                                        <span className="size-3.5 rounded-xs border border-red-700 bg-[#ff0000]" />
                                        <span>Hari Libur / Akhir Pekan</span>
                                    </div>
                                    <div className="flex items-center gap-1.5">
                                        <span className="size-3.5 rounded-xs border border-border bg-slate-200 dark:bg-slate-700" />
                                        <span>Terlaksana (1)</span>
                                    </div>
                                    <div className="flex items-center gap-1.5">
                                        <span className="font-semibold text-foreground">
                                            Target Hari Kerja Bulan Ini:
                                        </span>
                                        <span>{target_working_days} Hari</span>
                                    </div>
                                </div>
                                <div className="flex items-center gap-1.5">
                                    <Info className="size-3.5 text-primary" />
                                    <span>
                                        Gunakan &quot;Tandai Semua Hari
                                        Kerja&quot; untuk mengisi otomatis.
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {/* Add activity dialog */}
            <Dialog open={isAddOpen} onOpenChange={setIsAddOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Activity className="size-5 text-primary" />
                            Tambah Kegiatan {config.subject}
                        </DialogTitle>
                        <DialogDescription>
                            Tambahkan kegiatan baru ke salah satu grup jadwal
                            unit {unit.name}.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-3 py-2 text-sm">
                        <div className="grid gap-1.5">
                            <Label>Grup</Label>
                            <Select
                                value={newGrup}
                                onValueChange={(v) => setNewGrup(v as Grup)}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {GROUPS.map((g) => (
                                        <SelectItem key={g.key} value={g.key}>
                                            {g.roman}. {g.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="kegiatan-name">Nama Kegiatan</Label>
                            <Input
                                id="kegiatan-name"
                                placeholder={config.placeholder}
                                value={newKegiatan}
                                onChange={(e) => setNewKegiatan(e.target.value)}
                                autoFocus
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="kegiatan-target">Target</Label>
                            <Input
                                id="kegiatan-target"
                                type="number"
                                min="0"
                                value={newTarget}
                                onChange={(e) =>
                                    setNewTarget(Number(e.target.value))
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
                            onClick={handleAddActivity}
                            disabled={!newKegiatan.trim()}
                        >
                            Tambahkan
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
