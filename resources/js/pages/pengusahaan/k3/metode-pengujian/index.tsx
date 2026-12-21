import { Head, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    ClipboardCheck,
    Plus,
    RotateCcw,
    Save,
    Trash2,
    Wrench,
    XCircle,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { toast } from 'sonner';
import { ExportActions } from '@/components/export-actions';
import {
    K3MobileFilterCard,
    K3MobileHeader,
    K3MobileMetaAccordion,
} from '@/components/k3/mobile-page-shell';
import { MobileRowEditor } from '@/components/mobile/row-editor';
import { StickyActionBar } from '@/components/mobile/sticky-action-bar';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { ProjectPullButton } from '@/components/pengusahaan/project-pull-button';
import type { ProjectPull } from '@/components/pengusahaan/project-pull-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import {
    useCompactLayout,
    useSimplifiedMobileInput,
} from '@/hooks/use-mobile-module';
import { dashboard } from '@/routes';
import k3Pengusahaan from '@/routes/k3/pengusahaan';
import { pdf as k3PengusahaanPdf } from '@/routes/k3/pengusahaan';
import k3PengusahaanMetodePengujian from '@/routes/k3/pengusahaan/metode-pengujian';
import type { IdName } from '@/types';

export type RowData = {
    id?: number | null;
    no_urut: string | null;
    nama_peralatan: string;
    no_pengesahan: string | null;
    nama_kategori_alat: string | null;
    uji_visual: string | null;
    uji_fungsi: string | null;
    uji_beban: string | null;
    uji_hydro: string | null;
    ndt: string | null;
    uji_ultrasonic_thickness: string | null;
    uji_ketahanan: string | null;
    sertifikasi_terakhir: string | null;
    sertifikasi_ulang: string | null;
    keterangan: string | null;
    sort_order?: number;
};

type Row = RowData & { _key: number };

type MetaData = {
    nomor_dokumen: string;
    tanggal_terbit: string;
    revisi: string;
    halaman: string;
    catatan: string;
};

type HistoryItem = {
    year: number;
    month: number;
    items: number;
    updated_at: string | null;
};

type Props = {
    unit: { id: number; name: string };
    filters: { unit_id: number; month: number; year: number };
    options: {
        units: IdName[];
        years: number[];
        answers: string[];
    };
    rows: RowData[];
    meta: MetaData;
    has_saved: boolean;
    history: HistoryItem[];
    can_write: boolean;
};

const TEST_COLUMNS = [
    { field: 'uji_visual', label: 'Uji Visual' },
    { field: 'uji_fungsi', label: 'Uji Fungsi' },
    { field: 'uji_beban', label: 'Uji Beban' },
    { field: 'uji_hydro', label: 'Uji Hydro' },
    { field: 'ndt', label: 'NDT' },
    { field: 'uji_ultrasonic_thickness', label: 'Uji Ultrasonic Thickness' },
    { field: 'uji_ketahanan', label: 'Uji Ketahanan' },
] as const satisfies readonly { field: keyof RowData; label: string }[];

const PRINT_CSS = `
@media print {
    @page { size: A4 landscape; margin: 8mm; }
    body * { visibility: hidden !important; }
    .print-container, .print-container * { visibility: visible !important; }
    .print-container { position: absolute !important; left: 0 !important; top: 0 !important; width: 100% !important; background: #fff !important; color: #000 !important; padding: 0 !important; margin: 0 !important; }
    .no-print { display: none !important; }
    .metode-table { width: 100% !important; border-collapse: collapse !important; font-size: 8px !important; }
    .metode-table th, .metode-table td { border: 1px solid #000 !important; padding: 2px 4px !important; vertical-align: middle !important; }
    .metode-th { background-color: #f1f5f9 !important; color: #000 !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; font-weight: bold !important; text-align: center !important; }
    .metode-header-box { border: 1px solid #000 !important; }
}
`;

export default function PengusahaanMetodePengujianPage(props: Props) {
    const {
        unit,
        filters,
        options,
        rows: initialRows,
        meta: initialMeta,
        can_write,
    } = props;

    const [keyCounter, setKeyCounter] = useState<number>(
        () => initialRows.length + 10,
    );
    const [rows, setRows] = useState<Row[]>(() =>
        initialRows.map((r, i) => ({ ...r, _key: i + 1 })),
    );
    const [meta, setMeta] = useState<MetaData>(() => initialMeta);
    const [dirty, setDirty] = useState<boolean>(false);
    const [saving, setSaving] = useState<boolean>(false);
    const compact = useCompactLayout();

    const monthName =
        OPERASI_MONTHS[filters.month - 1] ?? `Bulan ${filters.month}`;
    const testOptions = options.answers?.length
        ? options.answers
        : ['-', 'Memenuhi', 'Belum Memenuhi', 'Tidak Memenuhi', 'N/A'];

    /** Tarik dari Input K3 (user, 2026-12-11): replace the sheet with the matching Input Project K3 rows (not saved yet). */
    const applyPull = (pull: ProjectPull<RowData>) => {
        setRows(pull.items.map((r, i) => ({ ...r, _key: i + 1 })));
        setKeyCounter(pull.items.length + 10);
        setDirty(true);
    };

    const navigatePeriod = (patch: Partial<Props['filters']>) => {
        if (
            dirty &&
            !window.confirm(
                'Ada perubahan belum disimpan. Yakin ingin berpindah halaman?',
            )
        ) {
            return;
        }

        router.get(
            k3PengusahaanMetodePengujian.index().url,
            { ...filters, ...patch },
            { preserveState: false, preserveScroll: true },
        );
    };

    const updateRow = <K extends keyof RowData>(
        key: number,
        field: K,
        val: RowData[K],
    ) => {
        setRows((prev) =>
            prev.map((r) => (r._key === key ? { ...r, [field]: val } : r)),
        );
        setDirty(true);
    };

    const updateMeta = <K extends keyof MetaData>(
        field: K,
        val: MetaData[K],
    ) => {
        setMeta((prev) => ({ ...prev, [field]: val }));
        setDirty(true);
    };

    const addRow = () => {
        const nextKey = keyCounter + 1;

        setKeyCounter(nextKey);
        const lastRow = rows[rows.length - 1];
        const newRow: Row = {
            id: null,
            _key: nextKey,
            no_urut: lastRow ? String(Number(lastRow.no_urut || '0') + 1) : '1',
            nama_peralatan: '',
            no_pengesahan: '-',
            nama_kategori_alat: '-',
            uji_visual: '-',
            uji_fungsi: '-',
            uji_beban: '-',
            uji_hydro: '-',
            ndt: '-',
            uji_ultrasonic_thickness: '-',
            uji_ketahanan: '-',
            sertifikasi_terakhir: '-',
            sertifikasi_ulang: '-',
            keterangan: '',
            sort_order: rows.length,
        };

        setRows((prev) => [...prev, newRow]);
        setDirty(true);
        toast.info('Baris peralatan baru ditambahkan.');
    };

    const deleteRow = (key: number) => {
        if (rows.length <= 1) {
            toast.error('Minimal harus ada satu baris data.');

            return;
        }

        setRows((prev) => prev.filter((r) => r._key !== key));
        setDirty(true);
        toast.success('Baris berhasil dihapus.');
    };

    const resetChanges = () => {
        if (
            window.confirm(
                'Batalkan seluruh perubahan dan kembalikan ke data tersimpan?',
            )
        ) {
            setRows(initialRows.map((r, i) => ({ ...r, _key: i + 1 })));
            setMeta(initialMeta);
            setDirty(false);
            toast.info('Perubahan dibatalkan.');
        }
    };

    const save = () => {
        if (!can_write) {
            return;
        }

        setSaving(true);

        router.post(
            k3PengusahaanMetodePengujian.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                rows: rows.map((r, idx) => ({
                    no_urut: r.no_urut || String(idx + 1),
                    nama_peralatan:
                        r.nama_peralatan.trim() || `Peralatan ${idx + 1}`,
                    no_pengesahan: r.no_pengesahan || '-',
                    nama_kategori_alat: r.nama_kategori_alat || '-',
                    uji_visual: r.uji_visual || '-',
                    uji_fungsi: r.uji_fungsi || '-',
                    uji_beban: r.uji_beban || '-',
                    uji_hydro: r.uji_hydro || '-',
                    ndt: r.ndt || '-',
                    uji_ultrasonic_thickness: r.uji_ultrasonic_thickness || '-',
                    uji_ketahanan: r.uji_ketahanan || '-',
                    sertifikasi_terakhir: r.sertifikasi_terakhir || '-',
                    sertifikasi_ulang: r.sertifikasi_ulang || '-',
                    keterangan: r.keterangan || null,
                    sort_order: idx,
                })),
                meta,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => setDirty(false),
                onFinish: () => setSaving(false),
            },
        );
    };

    const stats = useMemo(() => {
        let totalMemenuhi = 0;
        let totalBelumMemenuhi = 0;
        let totalTidakMemenuhi = 0;

        rows.forEach((r) => {
            TEST_COLUMNS.forEach(({ field }) => {
                const val = r[field];

                if (val === 'Memenuhi') {
                    totalMemenuhi++;
                } else if (val === 'Belum Memenuhi') {
                    totalBelumMemenuhi++;
                } else if (val === 'Tidak Memenuhi') {
                    totalTidakMemenuhi++;
                }
            });
        });

        return {
            totalPeralatan: rows.length,
            totalMemenuhi,
            totalBelumMemenuhi,
            totalTidakMemenuhi,
        };
    }, [rows]);

    if (compact) {
        return (
            <>
                <Head
                    title={`Formulir Metode Pengujian Peralatan — ${unit.name}`}
                />
                <style>{PRINT_CSS}</style>
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 print:hidden ${can_write ? 'pb-24' : 'pb-16'}`}
                >
                    <K3MobileHeader
                        title="Metode Pengujian"
                        backHref={k3Pengusahaan.index('formulir').url}
                    />

                    <K3MobileFilterCard
                        unitId={filters.unit_id}
                        units={options.units}
                        unitLabel="Unit Layanan (UL)"
                        onUnitChange={(v) => navigatePeriod({ unit_id: v })}
                        month={filters.month}
                        onMonthChange={(v) => navigatePeriod({ month: v })}
                        year={filters.year}
                        years={options.years}
                        onYearChange={(v) => navigatePeriod({ year: v })}
                    />
                    {can_write && (
                        <ProjectPullButton
                            onPull={applyPull}
                            dirty={dirty || props.has_saved}
                            className="w-full justify-center"
                        />
                    )}

                    <MobileRowEditor<Row>
                        rows={rows}
                        rowKey={(r) => r._key}
                        title={(r) =>
                            r.nama_peralatan || `Peralatan #${r.no_urut}`
                        }
                        subtitle={(r) =>
                            `${r.nama_kategori_alat || '-'} · ${r.uji_visual || '-'} · ${r.uji_fungsi || '-'}`
                        }
                        canWrite={can_write}
                        removeLabel="Hapus baris"
                        fields={[
                            {
                                key: 'nama_peralatan',
                                label: 'Nama Peralatan',
                                placeholder: 'Mis. Crane / Tangki',
                                span: 2,
                            },
                            {
                                key: 'no_pengesahan',
                                label: 'No. Pengesahan',
                                span: 1,
                            },
                            {
                                key: 'nama_kategori_alat',
                                label: 'Kategori Alat',
                                span: 1,
                            },
                            ...TEST_COLUMNS.map(({ field, label }, i) => ({
                                key: field,
                                label,
                                type: 'dropdown' as const,
                                options: testOptions,
                                span: (i === TEST_COLUMNS.length - 1 &&
                                TEST_COLUMNS.length % 2 === 1
                                    ? 2
                                    : 1) as 1 | 2,
                                group: i === 0 ? 'Metode Pengujian' : undefined,
                            })),
                            {
                                key: 'sertifikasi_terakhir',
                                label: 'Sertifikasi Terakhir',
                                group: 'Sertifikasi',
                                span: 1,
                            },
                            {
                                key: 'sertifikasi_ulang',
                                label: 'Sertifikasi Ulang',
                                span: 1,
                            },
                            {
                                key: 'keterangan',
                                label: 'Keterangan',
                                type: 'textarea',
                                span: 2,
                            },
                        ]}
                        onChange={(idx, key, value) =>
                            updateRow(
                                rows[idx]._key,
                                key as keyof RowData,
                                String(value ?? ''),
                            )
                        }
                        onRemove={(idx) => deleteRow(rows[idx]._key)}
                    />

                    {can_write && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={addRow}
                            className="h-9 w-full justify-center gap-1.5 border-dashed text-xs"
                        >
                            <Plus className="size-4" />
                            Tambah Peralatan
                        </Button>
                    )}

                    <K3MobileMetaAccordion
                        noDokumen={meta.nomor_dokumen}
                        revisi={meta.revisi}
                        tanggalDokumen={meta.tanggal_terbit}
                        onNoDokumenChange={(v) =>
                            updateMeta('nomor_dokumen', v)
                        }
                        onRevisiChange={(v) => updateMeta('revisi', v)}
                        onTanggalDokumenChange={(v) =>
                            updateMeta('tanggal_terbit', v)
                        }
                        canWrite={can_write}
                    />

                    <div className="rounded-xl border border-border bg-card p-3">
                        <label className="flex flex-col gap-1.5 text-[12px] font-medium text-muted-foreground">
                            Catatan
                            <Textarea
                                value={meta.catatan}
                                onChange={(e) =>
                                    updateMeta('catatan', e.target.value)
                                }
                                rows={2}
                                disabled={!can_write}
                                placeholder="Catatan metode pengujian…"
                                className="text-xs"
                            />
                        </label>
                    </div>

                    {can_write && (
                        <StickyActionBar>
                            <div aria-hidden="true" />
                            <Button
                                onClick={save}
                                disabled={saving || !dirty}
                                className="gap-1.5"
                            >
                                <Save className="size-4" />
                                {saving ? 'Menyimpan…' : 'Simpan'}
                            </Button>
                        </StickyActionBar>
                    )}
                </div>
            </>
        );
    }

    return (
        <>
            <Head
                title={`Formulir Metode Pengujian Peralatan — ${unit.name}`}
            />
            <style>{PRINT_CSS}</style>

            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                {/* Header bar */}
                <div className="no-print flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex items-center gap-3">
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() =>
                                router.get(k3Pengusahaan.index('formulir').url)
                            }
                            title="Kembali ke Formulir K3"
                        >
                            <ArrowLeft className="size-4" />
                        </Button>
                        <div>
                            <div className="flex items-center gap-2">
                                <h1 className="text-xl font-bold text-foreground">
                                    Formulir Metode Pengujian Peralatan
                                </h1>
                                <Badge
                                    variant="outline"
                                    className="border-primary/30 bg-primary/10 text-primary"
                                >
                                    {unit.name}
                                </Badge>
                                <Badge variant="secondary" className="text-xs">
                                    {monthName} {filters.year}
                                </Badge>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Akses 2 — Metode pemeriksaan, pengujian berkala,
                                dan verifikasi sertifikasi peralatan keselamatan
                                kerja.
                            </p>
                        </div>
                    </div>
                </div>

                {/* Filters */}
                <div className="no-print flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3 shadow-xs">
                    <OperasiSelect
                        label="Unit Layanan (UL)"
                        value={String(filters.unit_id)}
                        onChange={(value) =>
                            navigatePeriod({ unit_id: Number(value) })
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
                            navigatePeriod({ month: Number(value) })
                        }
                        options={OPERASI_MONTHS.map((label, idx) => ({
                            value: String(idx + 1),
                            label,
                        }))}
                    />
                    <OperasiSelect
                        label="Tahun"
                        value={String(filters.year)}
                        onChange={(value) =>
                            navigatePeriod({ year: Number(value) })
                        }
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
                    <ExportActions
                        pdfUrl={
                            k3PengusahaanPdf('metode-pengujian', {
                                query: {
                                    unit_id: filters.unit_id,
                                    month: filters.month,
                                    year: filters.year,
                                },
                            }).url
                        }
                        name="Formulir Metode Pengujian Peralatan"
                        dirty={dirty}
                    >
                        {can_write && (
                            <ProjectPullButton
                                size="default"
                                onPull={applyPull}
                                dirty={dirty || props.has_saved}
                            />
                        )}
                        {dirty && (
                            <Button
                                variant="outline"
                                onClick={resetChanges}
                                disabled={saving}
                                className="gap-1.5 text-muted-foreground"
                            >
                                <RotateCcw className="size-4" />
                                Reset
                            </Button>
                        )}
                        {can_write && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={addRow}
                                    className="gap-1.5"
                                >
                                    <Plus className="size-4" />
                                    Tambah Peralatan
                                </Button>
                                <Button
                                    onClick={save}
                                    disabled={saving || !dirty}
                                    className="gap-1.5"
                                >
                                    <Save className="size-4" />
                                    {saving ? 'Menyimpan…' : 'Simpan'}
                                </Button>
                            </>
                        )}
                    </ExportActions>
                </div>

                {/* KPI Summary Tiles */}
                <div className="no-print grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <StatTile
                        icon={<Wrench className="size-4" />}
                        tone="bg-primary/10 text-primary"
                        label="Total Peralatan"
                        value={`${stats.totalPeralatan} Baris`}
                    />
                    <StatTile
                        icon={<CheckCircle2 className="size-4" />}
                        tone="bg-emerald-500/10 text-emerald-600"
                        label="Memenuhi"
                        value={`${stats.totalMemenuhi} Uji`}
                    />
                    <StatTile
                        icon={<XCircle className="size-4" />}
                        tone="bg-amber-500/10 text-amber-600"
                        label="Belum Memenuhi"
                        value={`${stats.totalBelumMemenuhi} Uji`}
                    />
                    <StatTile
                        icon={<ClipboardCheck className="size-4" />}
                        tone="bg-rose-500/10 text-rose-600"
                        label="Tidak Memenuhi"
                        value={`${stats.totalTidakMemenuhi} Uji`}
                    />
                </div>

                {/* Printable container */}
                <div className="print-container overflow-hidden rounded-md border border-border bg-card shadow-xs">
                    {/* KOP Dokumen K3 */}
                    <div className="border-b border-border p-3">
                        <table className="metode-header-box w-full border-collapse border border-black dark:border-border">
                            <tbody>
                                <tr>
                                    {/* Logo Kiri PLN */}
                                    <td className="w-52 border-r border-black p-2 text-center align-middle dark:border-border">
                                        <img
                                            src="/logo/sidebar-logo.png"
                                            alt="PLN Nusantara Power"
                                            className="mx-auto max-h-12 object-contain"
                                            onError={(e) => {
                                                (
                                                    e.target as HTMLElement
                                                ).style.display = 'none';
                                            }}
                                        />
                                    </td>

                                    {/* Judul Dokumen Tengah */}
                                    <td className="p-2 text-center align-middle">
                                        <div className="text-xs font-bold tracking-wide text-foreground uppercase">
                                            PT PLN NUSANTARA POWER
                                        </div>
                                        <div className="text-xs font-bold text-foreground uppercase">
                                            UNIT LAYANAN PUSAT LISTRIK TENAGA
                                            DIESEL {unit.name.toUpperCase()}
                                        </div>
                                        <div className="mt-1 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                            FORMULIR
                                        </div>
                                        <div className="text-sm font-extrabold text-foreground uppercase">
                                            METODE PENGUJIAN PERALATAN
                                        </div>
                                    </td>

                                    {/* Metadata Dokumen Kanan */}
                                    <td className="w-64 border-l border-black p-1.5 text-left align-middle text-[11px] dark:border-border">
                                        <table className="w-full text-xs">
                                            <tbody>
                                                <tr>
                                                    <td className="w-28 py-0.5 font-semibold text-muted-foreground">
                                                        Nomor Dokumen
                                                    </td>
                                                    <td className="py-0.5">
                                                        :
                                                    </td>
                                                    <td className="py-0.5 pl-1 font-mono">
                                                        {can_write ? (
                                                            <input
                                                                type="text"
                                                                value={
                                                                    meta.nomor_dokumen
                                                                }
                                                                onChange={(e) =>
                                                                    updateMeta(
                                                                        'nomor_dokumen',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                placeholder="SMT-FM-AK3-..."
                                                                className="w-full bg-transparent text-xs focus:outline-none"
                                                            />
                                                        ) : (
                                                            meta.nomor_dokumen ||
                                                            '-'
                                                        )}
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td className="py-0.5 font-semibold text-muted-foreground">
                                                        Tanggal Terbit
                                                    </td>
                                                    <td className="py-0.5">
                                                        :
                                                    </td>
                                                    <td className="py-0.5 pl-1 font-mono">
                                                        {can_write ? (
                                                            <input
                                                                type="text"
                                                                value={
                                                                    meta.tanggal_terbit
                                                                }
                                                                onChange={(e) =>
                                                                    updateMeta(
                                                                        'tanggal_terbit',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                placeholder="DD/MM/YYYY"
                                                                className="w-full bg-transparent text-xs focus:outline-none"
                                                            />
                                                        ) : (
                                                            meta.tanggal_terbit ||
                                                            '-'
                                                        )}
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td className="py-0.5 font-semibold text-muted-foreground">
                                                        Revisi
                                                    </td>
                                                    <td className="py-0.5">
                                                        :
                                                    </td>
                                                    <td className="py-0.5 pl-1 font-mono">
                                                        {can_write ? (
                                                            <input
                                                                type="text"
                                                                value={
                                                                    meta.revisi
                                                                }
                                                                onChange={(e) =>
                                                                    updateMeta(
                                                                        'revisi',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                placeholder="00"
                                                                className="w-full bg-transparent text-xs focus:outline-none"
                                                            />
                                                        ) : (
                                                            meta.revisi || '-'
                                                        )}
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td className="py-0.5 font-semibold text-muted-foreground">
                                                        Halaman
                                                    </td>
                                                    <td className="py-0.5">
                                                        :
                                                    </td>
                                                    <td className="py-0.5 pl-1 font-mono">
                                                        {can_write ? (
                                                            <input
                                                                type="text"
                                                                value={
                                                                    meta.halaman
                                                                }
                                                                onChange={(e) =>
                                                                    updateMeta(
                                                                        'halaman',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                placeholder="1 dari 1"
                                                                className="w-full bg-transparent text-xs focus:outline-none"
                                                            />
                                                        ) : (
                                                            meta.halaman || '-'
                                                        )}
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    {/* Matrix Table */}
                    <div className="overflow-x-auto">
                        <table className="excel-sheet metode-table w-full min-w-[1450px] border-collapse text-xs">
                            <thead>
                                <tr className="metode-th bg-slate-100 text-slate-800 dark:bg-slate-900 dark:text-slate-200 [&>th]:border [&>th]:border-border [&>th]:p-2 [&>th]:text-center [&>th]:font-bold">
                                    <th rowSpan={2} className="w-10">
                                        No.
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className="min-w-[180px] text-left"
                                    >
                                        Nama Peralatan
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className="min-w-[140px] text-left"
                                    >
                                        No. Pengesahan
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className="min-w-[200px] text-left"
                                    >
                                        NAMA KATEGORI ALAT
                                    </th>
                                    <th
                                        colSpan={TEST_COLUMNS.length}
                                        className="bg-blue-50/70 text-blue-900 dark:bg-blue-950/40 dark:text-blue-200"
                                    >
                                        Metode Pemeriksaan
                                    </th>
                                    <th
                                        colSpan={2}
                                        className="bg-emerald-50/70 text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200"
                                    >
                                        Sertifikasi Terakhir
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className="min-w-[180px] text-left"
                                    >
                                        Keterangan
                                    </th>
                                    {can_write && (
                                        <th
                                            rowSpan={2}
                                            className="no-print w-12 text-center"
                                        >
                                            Aksi
                                        </th>
                                    )}
                                </tr>
                                <tr className="metode-th bg-slate-100 text-slate-800 dark:bg-slate-900 dark:text-slate-200 [&>th]:border [&>th]:border-border [&>th]:p-1.5 [&>th]:text-center [&>th]:text-[11px] [&>th]:font-semibold">
                                    {TEST_COLUMNS.map(({ field, label }) => (
                                        <th
                                            key={field}
                                            className="min-w-[105px] bg-blue-50/40 text-center dark:bg-blue-950/20"
                                        >
                                            {label}
                                        </th>
                                    ))}
                                    <th className="min-w-[105px] bg-emerald-50/40 text-center dark:bg-emerald-950/20">
                                        Terakhir
                                    </th>
                                    <th className="min-w-[105px] bg-emerald-50/40 text-center dark:bg-emerald-950/20">
                                        Ulang
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row, idx) => (
                                    <tr
                                        key={row._key}
                                        className="transition-colors hover:bg-muted/40 [&>td]:border [&>td]:border-border [&>td]:p-1.5 [&>td]:align-middle"
                                    >
                                        <td className="text-center font-medium text-muted-foreground">
                                            {can_write ? (
                                                <input
                                                    type="text"
                                                    value={
                                                        row.no_urut ??
                                                        String(idx + 1)
                                                    }
                                                    onChange={(e) =>
                                                        updateRow(
                                                            row._key,
                                                            'no_urut',
                                                            e.target.value,
                                                        )
                                                    }
                                                    className="w-10 text-center text-xs focus:outline-none"
                                                />
                                            ) : (
                                                (row.no_urut ?? idx + 1)
                                            )}
                                        </td>
                                        <td>
                                            <CellInput
                                                value={row.nama_peralatan}
                                                onChange={(v) =>
                                                    updateRow(
                                                        row._key,
                                                        'nama_peralatan',
                                                        v,
                                                    )
                                                }
                                                placeholder="Nama peralatan..."
                                                canWrite={can_write}
                                                className="font-semibold"
                                            />
                                        </td>
                                        <td>
                                            <CellInput
                                                value={row.no_pengesahan ?? '-'}
                                                onChange={(v) =>
                                                    updateRow(
                                                        row._key,
                                                        'no_pengesahan',
                                                        v,
                                                    )
                                                }
                                                placeholder="No. pengesahan..."
                                                canWrite={can_write}
                                            />
                                        </td>
                                        <td>
                                            <CellInput
                                                value={
                                                    row.nama_kategori_alat ??
                                                    '-'
                                                }
                                                onChange={(v) =>
                                                    updateRow(
                                                        row._key,
                                                        'nama_kategori_alat',
                                                        v,
                                                    )
                                                }
                                                placeholder="Kategori alat..."
                                                canWrite={can_write}
                                            />
                                        </td>
                                        {TEST_COLUMNS.map(({ field }) => (
                                            <td
                                                key={field}
                                                className="text-center"
                                            >
                                                <TestCellSelect
                                                    value={row[field]}
                                                    onChange={(val) =>
                                                        updateRow(
                                                            row._key,
                                                            field,
                                                            val,
                                                        )
                                                    }
                                                    options={testOptions}
                                                    disabled={!can_write}
                                                />
                                            </td>
                                        ))}
                                        <td>
                                            <CellInput
                                                value={
                                                    row.sertifikasi_terakhir ??
                                                    '-'
                                                }
                                                onChange={(v) =>
                                                    updateRow(
                                                        row._key,
                                                        'sertifikasi_terakhir',
                                                        v,
                                                    )
                                                }
                                                placeholder="-"
                                                canWrite={can_write}
                                                className="text-center"
                                            />
                                        </td>
                                        <td>
                                            <CellInput
                                                value={
                                                    row.sertifikasi_ulang ?? '-'
                                                }
                                                onChange={(v) =>
                                                    updateRow(
                                                        row._key,
                                                        'sertifikasi_ulang',
                                                        v,
                                                    )
                                                }
                                                placeholder="-"
                                                canWrite={can_write}
                                                className="text-center"
                                            />
                                        </td>
                                        <td>
                                            <CellInput
                                                value={row.keterangan ?? ''}
                                                onChange={(v) =>
                                                    updateRow(
                                                        row._key,
                                                        'keterangan',
                                                        v,
                                                    )
                                                }
                                                placeholder="Catatan..."
                                                canWrite={can_write}
                                            />
                                        </td>
                                        {can_write && (
                                            <td className="no-print text-center">
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    onClick={() =>
                                                        deleteRow(row._key)
                                                    }
                                                    className="size-7 text-muted-foreground hover:text-destructive"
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

                    {/* Catatan & Legenda Dokumen */}
                    <div className="grid gap-3 border-t border-border p-3 md:grid-cols-2">
                        <div className="space-y-1.5 rounded-md border border-border bg-muted/20 p-3 text-xs">
                            <span className="font-semibold text-foreground">
                                Legenda Metode Pemeriksaan:
                            </span>
                            <div className="flex flex-wrap gap-2 text-muted-foreground">
                                <span className="rounded border border-emerald-300 bg-emerald-50 px-2 py-0.5 font-medium text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                                    Memenuhi
                                </span>
                                <span className="rounded border border-amber-300 bg-amber-50 px-2 py-0.5 font-medium text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300">
                                    Belum Memenuhi
                                </span>
                                <span className="rounded border border-rose-300 bg-rose-50 px-2 py-0.5 font-medium text-rose-800 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300">
                                    Tidak Memenuhi
                                </span>
                                <span className="rounded border border-sky-300 bg-sky-50 px-2 py-0.5 font-medium text-sky-800 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-300">
                                    N/A
                                </span>
                                <span className="rounded border border-input px-2 py-0.5">
                                    - = Tidak Diuji
                                </span>
                            </div>
                        </div>

                        <div className="space-y-1.5 text-xs">
                            <Label htmlFor="catatan" className="font-semibold">
                                Catatan Tambahan &amp; Rekomendasi:
                            </Label>
                            {can_write ? (
                                <Textarea
                                    id="catatan"
                                    value={meta.catatan}
                                    onChange={(e) =>
                                        updateMeta('catatan', e.target.value)
                                    }
                                    placeholder="Tuliskan catatan khusus atau rekomendasi pengujian/sertifikasi..."
                                    rows={3}
                                    className="text-xs"
                                />
                            ) : (
                                <p className="text-muted-foreground italic">
                                    {meta.catatan ||
                                        'Tidak ada catatan tambahan.'}
                                </p>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}

function StatTile({
    icon,
    tone,
    label,
    value,
}: {
    icon: React.ReactNode;
    tone: string;
    label: string;
    value: string;
}) {
    // Phone input pages go without summary tiles (a grid left empty is hidden by app.css).
    if (useSimplifiedMobileInput()) {
        return <span data-mobile-hidden hidden />;
    }

    return (
        <Card className="flex flex-row items-center gap-3 p-3 py-3 shadow-none">
            <div
                className={`flex size-8 items-center justify-center rounded-lg ${tone}`}
            >
                {icon}
            </div>
            <div className="min-w-0">
                <div className="text-[10px] font-medium text-muted-foreground uppercase">
                    {label}
                </div>
                <div className="truncate text-sm font-bold text-foreground">
                    {value}
                </div>
            </div>
        </Card>
    );
}

function CellInput({
    value,
    onChange,
    placeholder,
    canWrite,
    className = '',
}: {
    value: string;
    onChange: (value: string) => void;
    placeholder: string;
    canWrite: boolean;
    className?: string;
}) {
    if (!canWrite) {
        return (
            <div className={`px-1 py-0.5 text-xs ${className}`}>
                {value || '-'}
            </div>
        );
    }

    return (
        <Input
            value={value}
            onChange={(e) => onChange(e.target.value)}
            placeholder={placeholder}
            className={`h-7 text-xs ${className}`}
        />
    );
}

function TestCellSelect({
    value,
    onChange,
    options,
    disabled = false,
}: {
    value: string | null | undefined;
    onChange: (val: string) => void;
    options: string[];
    disabled?: boolean;
}) {
    const val = value && value.trim() !== '' ? value : '-';
    const choices = options.includes(val) ? options : [val, ...options];

    const getTriggerStyle = (v: string) => {
        const base =
            'h-7 w-full min-w-[95px] text-xs font-medium justify-center text-center transition-colors disabled:opacity-60';

        if (v === 'Memenuhi') {
            return `${base} border-emerald-300 bg-emerald-50/80 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300`;
        }

        if (v === 'Belum Memenuhi') {
            return `${base} border-amber-300 bg-amber-50/80 text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300`;
        }

        if (v === 'Tidak Memenuhi') {
            return `${base} border-rose-300 bg-rose-50/80 text-rose-800 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300`;
        }

        if (v === 'N/A') {
            return `${base} border-sky-300 bg-sky-50/80 text-sky-800 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-300`;
        }

        return `${base} border-input bg-background text-muted-foreground`;
    };

    return (
        <Select value={val} onValueChange={onChange} disabled={disabled}>
            <SelectTrigger size="sm" className={getTriggerStyle(val)}>
                <SelectValue placeholder="-" />
            </SelectTrigger>
            <SelectContent>
                {choices.map((opt) => (
                    <SelectItem key={opt} value={opt} className="text-xs">
                        {opt}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

PengusahaanMetodePengujianPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Formulir K3', href: k3Pengusahaan.index('formulir') },
        {
            title: 'Metode Pengujian Peralatan',
            href: k3PengusahaanMetodePengujian.index(),
        },
    ],
};
