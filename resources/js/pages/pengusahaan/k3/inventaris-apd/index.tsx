import { Head, router } from '@inertiajs/react';
import {
    ArrowLeft,
    HardHat,
    Plus,
    RotateCcw,
    Save,
    Shield,
    Trash2,
} from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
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
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Textarea } from '@/components/ui/textarea';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import k3Pengusahaan from '@/routes/k3/pengusahaan';
import { pdf as k3PengusahaanPdf } from '@/routes/k3/pengusahaan';
import k3PengusahaanInventarisApd from '@/routes/k3/pengusahaan/inventaris-apd';
import type { IdName } from '@/types';

export type ApdInventoryItem = {
    _key: number;
    id?: number | null;
    kategori: string;
    no_grup: number;
    nama_grup: string | null;
    nama_alat: string;
    jumlah: number | string;
    lokasi: string;
    keterangan: string;
    sort_order?: number;
};

type Props = {
    unit: { id: number; name: string };
    filters: { unit_id: number; month: number; year: number };
    options: {
        units: IdName[];
        years: number[];
    };
    record: {
        no_dokumen: string;
        revisi: string;
        tanggal_dokumen: string;
        catatan: string;
        items: Array<Omit<ApdInventoryItem, '_key'>>;
    };
    has_saved: boolean;
    can_write: boolean;
};

const PRINT_CSS = `
@media print {
    @page { size: A4 portrait; margin: 8mm; }
    body * { visibility: hidden !important; }
    .print-container, .print-container * { visibility: visible !important; }
    .print-container { position: absolute !important; left: 0 !important; top: 0 !important; width: 100% !important; background: #fff !important; color: #000 !important; padding: 0 !important; margin: 0 !important; font-size: 10px !important; }
    .no-print { display: none !important; }
    .apd-table { width: 100% !important; border-collapse: collapse !important; }
    .apd-table th, .apd-table td { border: 1px solid #000 !important; padding: 3px 6px !important; }
    .apd-header-box { border: 2px solid #000 !important; }
    input, textarea { border: none !important; background: transparent !important; padding: 0 !important; font-size: inherit !important; }
    .page-break { page-break-before: always; }
}
`;

export default function PengusahaanInventarisApdPage(props: Props) {
    const {
        unit,
        filters,
        options,
        record: initialRecord,
        has_saved,
        can_write,
    } = props;

    const [noDokumen, setNoDokumen] = useState(initialRecord.no_dokumen);
    const [revisi, setRevisi] = useState(initialRecord.revisi);
    const [tanggalDokumen, setTanggalDokumen] = useState(
        initialRecord.tanggal_dokumen,
    );
    const [catatan, setCatatan] = useState(initialRecord.catatan);
    const [items, setItems] = useState<ApdInventoryItem[]>(() =>
        initialRecord.items.map((it, idx) => ({
            ...it,
            _key: idx + 1,
            jumlah: it.jumlah ?? '',
            lokasi: it.lokasi ?? '',
            keterangan: it.keterangan ?? '',
        })),
    );
    const [saving, setSaving] = useState(false);
    const [dirty, setDirty] = useState(false);
    const [nextKey, setNextKey] = useState(initialRecord.items.length + 10);
    const compact = useCompactLayout();

    const monthName =
        OPERASI_MONTHS[filters.month - 1] ?? `Bulan ${filters.month}`;

    const handleFilterChange = (
        key: 'unit_id' | 'month' | 'year',
        value: string | number,
    ) => {
        const nextFilters = { ...filters, [key]: Number(value) };
        router.get(k3PengusahaanInventarisApd.index().url, nextFilters, {
            preserveState: false,
            preserveScroll: true,
        });
    };

    const addItem = (kategori: 'I' | 'II') => {
        const catItems = items.filter((it) => it.kategori === kategori);
        const lastNoGrup =
            catItems.length > 0
                ? Math.max(...catItems.map((it) => it.no_grup))
                : 0;

        const newItem: ApdInventoryItem = {
            _key: nextKey,
            kategori,
            no_grup: lastNoGrup + 1,
            nama_grup: null,
            nama_alat: '',
            jumlah: '',
            lokasi: '',
            keterangan: '',
            sort_order: items.length,
        };

        setItems((prev) => [...prev, newItem]);
        setNextKey((k) => k + 1);
        setDirty(true);
    };

    const updateItem = (
        key: number,
        field: keyof ApdInventoryItem,
        value: string | number,
    ) => {
        setItems((prev) =>
            prev.map((item) => {
                if (item._key !== key) {
                    return item;
                }

                return { ...item, [field]: value };
            }),
        );
        setDirty(true);
    };

    const removeItem = (key: number) => {
        setItems((prev) => prev.filter((it) => it._key !== key));
        setDirty(true);
    };

    const resetChanges = () => {
        setNoDokumen(initialRecord.no_dokumen);
        setRevisi(initialRecord.revisi);
        setTanggalDokumen(initialRecord.tanggal_dokumen);
        setCatatan(initialRecord.catatan);
        setItems(
            initialRecord.items.map((it, idx) => ({
                ...it,
                _key: idx + 1,
                jumlah: it.jumlah ?? '',
                lokasi: it.lokasi ?? '',
                keterangan: it.keterangan ?? '',
            })),
        );
        setDirty(false);
    };

    const handleSubmit = (e?: React.FormEvent) => {
        e?.preventDefault();
        setSaving(true);

        router.post(
            k3PengusahaanInventarisApd.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                no_dokumen: noDokumen,
                revisi,
                tanggal_dokumen: tanggalDokumen,
                catatan,
                items: items.map((it, idx) => ({
                    kategori: it.kategori,
                    no_grup: it.no_grup,
                    nama_grup: it.nama_grup,
                    nama_alat: it.nama_alat,
                    jumlah: it.jumlah === '' ? null : Number(it.jumlah),
                    lokasi: it.lokasi,
                    keterangan: it.keterangan,
                    sort_order: idx,
                })),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => setDirty(false),
                onFinish: () => setSaving(false),
            },
        );
    };

    // Summary calculations
    const summary = useMemo(() => {
        let totalUtama = 0;
        let totalPelengkap = 0;
        let countUtama = 0;
        let countPelengkap = 0;

        for (const item of items) {
            const qty =
                item.jumlah !== '' && !isNaN(Number(item.jumlah))
                    ? Number(item.jumlah)
                    : 0;

            if (item.kategori === 'I') {
                totalUtama += qty;
                countUtama++;
            } else {
                totalPelengkap += qty;
                countPelengkap++;
            }
        }

        return {
            totalUtama,
            totalPelengkap,
            totalAll: totalUtama + totalPelengkap,
            countUtama,
            countPelengkap,
        };
    }, [items]);

    if (compact) {
        const utamaItems = items.filter((it) => it.kategori === 'I');
        const pelengkapItems = items.filter((it) => it.kategori !== 'I');
        const groups: Array<{
            kat: 'I' | 'II';
            label: string;
            rows: ApdInventoryItem[];
        }> = [
            {
                kat: 'I',
                label: 'I. Alat Pelindung Diri Utama',
                rows: utamaItems,
            },
            {
                kat: 'II',
                label: 'II. Alat Pelindung Diri Pelengkap',
                rows: pelengkapItems,
            },
        ];

        return (
            <>
                <Head title={`Inventaris APD — ${unit.name}`} />
                <style>{PRINT_CSS}</style>
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 print:hidden ${can_write ? 'pb-24' : 'pb-16'}`}
                >
                    <K3MobileHeader
                        title="Inventaris APD"
                        backHref={k3Pengusahaan.index({ section: 'input' }).url}
                    />

                    <K3MobileFilterCard
                        unitLabel="Unit Layanan (UL)"
                        unitId={filters.unit_id}
                        units={options.units}
                        onUnitChange={(v) => handleFilterChange('unit_id', v)}
                        month={filters.month}
                        onMonthChange={(v) => handleFilterChange('month', v)}
                        year={filters.year}
                        years={options.years}
                        onYearChange={(v) => handleFilterChange('year', v)}
                    />

                    <div className="flex flex-col gap-4">
                        {groups.map((grp) => (
                            <div key={grp.kat} className="flex flex-col gap-2">
                                <p className="text-[12px] font-semibold tracking-wide text-muted-foreground uppercase">
                                    {grp.label}
                                </p>
                                <MobileRowEditor<ApdInventoryItem>
                                    rows={grp.rows}
                                    rowKey={(it) => it._key}
                                    title={(it) =>
                                        it.nama_alat || 'Nama APD belum diisi'
                                    }
                                    subtitle={(it) =>
                                        `${it.jumlah || 0} unit · ${it.lokasi || '-'} · ${it.keterangan || '-'}`
                                    }
                                    canWrite={can_write}
                                    removeLabel="Hapus APD"
                                    fields={[
                                        {
                                            key: 'nama_alat',
                                            label: 'Nama Alat Pelindung Diri',
                                            placeholder: 'Mis. Safety Helmet',
                                            span: 2,
                                        },
                                        {
                                            key: 'jumlah',
                                            label: 'Jumlah',
                                            type: 'number',
                                            span: 1,
                                            parse: (v) =>
                                                v === '' ? '' : Number(v),
                                        },
                                        {
                                            key: 'lokasi',
                                            label: 'Lokasi Penempatan',
                                            span: 1,
                                        },
                                        {
                                            key: 'keterangan',
                                            label: 'Kondisi / Keterangan',
                                            type: 'dropdown',
                                            options: [
                                                'Baik',
                                                'Tidak Baik',
                                                'Layak',
                                                'Rusak',
                                            ],
                                            span: 2,
                                        },
                                    ]}
                                    onChange={(idx, key, value) =>
                                        updateItem(
                                            grp.rows[idx]._key,
                                            key,
                                            value as string | number,
                                        )
                                    }
                                    onRemove={(idx) =>
                                        removeItem(grp.rows[idx]._key)
                                    }
                                />
                                {can_write && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => addItem(grp.kat)}
                                        className="h-9 w-full justify-center gap-1.5 border-dashed text-xs"
                                    >
                                        <Plus className="size-4" />
                                        Tambah —{' '}
                                        {grp.kat === 'I'
                                            ? 'APD Utama'
                                            : 'APD Pelengkap'}
                                    </Button>
                                )}
                            </div>
                        ))}
                    </div>

                    <K3MobileMetaAccordion
                        noDokumen={noDokumen}
                        revisi={revisi}
                        tanggalDokumen={tanggalDokumen}
                        onNoDokumenChange={(v) => {
                            setNoDokumen(v);
                            setDirty(true);
                        }}
                        onRevisiChange={(v) => {
                            setRevisi(v);
                            setDirty(true);
                        }}
                        onTanggalDokumenChange={(v) => {
                            setTanggalDokumen(v);
                            setDirty(true);
                        }}
                        canWrite={can_write}
                    />

                    <div className="rounded-xl border border-border bg-card p-3">
                        <label className="flex flex-col gap-1.5 text-[12px] font-medium text-muted-foreground">
                            Catatan
                            <Textarea
                                value={catatan}
                                onChange={(e) => {
                                    setCatatan(e.target.value);
                                    setDirty(true);
                                }}
                                rows={2}
                                disabled={!can_write}
                                placeholder="Catatan inventaris APD…"
                                className="text-xs"
                            />
                        </label>
                    </div>

                    {can_write && (
                        <StickyActionBar>
                            {dirty ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={resetChanges}
                                    disabled={saving}
                                    className="gap-1.5"
                                >
                                    <RotateCcw className="size-4" />
                                    Reset
                                </Button>
                            ) : (
                                <div aria-hidden="true" />
                            )}
                            <Button
                                onClick={() => handleSubmit()}
                                disabled={saving}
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
        <div className="space-y-6 p-6">
            <style>{PRINT_CSS}</style>

            <Head title={`Inventaris APD — ${unit.name}`} />

            {/* Back Button & Header Bar */}
            <div className="no-print flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex items-center gap-3">
                    <Button
                        variant="outline"
                        size="icon"
                        onClick={() =>
                            router.get(
                                k3Pengusahaan.index({ section: 'input' }).url,
                            )
                        }
                        title="Kembali ke Menu Input K3"
                    >
                        <ArrowLeft className="size-4" />
                    </Button>
                    <div>
                        <div className="flex items-center gap-2">
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Inventaris Alat Pelindung Diri
                            </h1>
                            {has_saved ? (
                                <Badge
                                    variant="secondary"
                                    className="border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                                >
                                    Tersimpan
                                </Badge>
                            ) : (
                                <Badge
                                    variant="outline"
                                    className="border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-300"
                                >
                                    Draft
                                </Badge>
                            )}
                        </div>
                        <p className="text-sm text-muted-foreground">
                            Inventaris dan pemantauan kondisi kesiapan alat
                            pelindung diri utama dan pelengkap
                            (SMT-FM-AK3-01.01).
                        </p>
                    </div>
                </div>
            </div>

            {/* Filter Card & Badges */}
            <Card className="no-print p-3">
                <div className="flex flex-wrap items-end gap-4">
                    <div className="flex flex-wrap items-end gap-3">
                        <OperasiSelect
                            label="Unit Layanan (UL)"
                            value={String(filters.unit_id)}
                            options={options.units.map((u) => ({
                                value: String(u.id),
                                label: u.name,
                            }))}
                            onChange={(val) =>
                                handleFilterChange('unit_id', val)
                            }
                        />

                        <OperasiSelect
                            label="Bulan"
                            value={String(filters.month)}
                            options={OPERASI_MONTHS.map((label, idx) => ({
                                value: String(idx + 1),
                                label,
                            }))}
                            onChange={(val) => handleFilterChange('month', val)}
                        />

                        <OperasiSelect
                            label="Tahun"
                            value={String(filters.year)}
                            options={options.years.map((y) => ({
                                value: String(y),
                                label: String(y),
                            }))}
                            onChange={(val) => handleFilterChange('year', val)}
                        />
                    </div>
                    <ExportActions
                        pdfUrl={
                            k3PengusahaanPdf('inventaris-apd', {
                                query: {
                                    unit_id: filters.unit_id,
                                    month: filters.month,
                                    year: filters.year,
                                },
                            }).url
                        }
                        name="Inventaris Alat Pelindung Diri"
                        dirty={dirty}
                    >
                        {dirty && can_write && (
                            <Button
                                variant="ghost"
                                onClick={resetChanges}
                                className="gap-1.5 text-muted-foreground"
                            >
                                <RotateCcw className="size-4" />
                                <span>Reset</span>
                            </Button>
                        )}

                        {can_write && (
                            <Button
                                onClick={handleSubmit}
                                disabled={saving}
                                className="gap-1.5"
                            >
                                <Save className="size-4" />
                                <span>
                                    {saving ? 'Menyimpan...' : 'Simpan'}
                                </span>
                            </Button>
                        )}
                    </ExportActions>

                    {/* Quick summary badges */}
                    <div className="flex w-full flex-wrap items-center gap-2.5">
                        <div className="flex items-center gap-1.5 rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground">
                            <HardHat className="size-3.5 text-muted-foreground" />
                            <span>
                                APD Utama: {summary.totalUtama} Item (
                                {summary.countUtama} Baris)
                            </span>
                        </div>
                        <div className="flex items-center gap-1.5 rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground">
                            <Shield className="size-3.5 text-muted-foreground" />
                            <span>
                                APD Pelengkap: {summary.totalPelengkap} Item (
                                {summary.countPelengkap} Baris)
                            </span>
                        </div>
                        <div className="flex items-center gap-1.5 rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground">
                            <span>Total APD: {summary.totalAll} Unit</span>
                        </div>
                    </div>
                </div>
            </Card>

            {/* Printable container (A4 Portrait) */}
            <div className="print-container overflow-hidden rounded-md border border-border bg-card p-6 shadow-xs">
                {/* KOP Dokumen Resmi Kembar Logo PLN & Lambang K3 */}
                <div className="apd-header-box relative rounded border-2 border-black p-4 dark:border-border">
                    {/* Logo PLN Kiri */}
                    <div className="absolute top-4 left-4 flex items-center">
                        <img
                            src="/logo/sidebar-logo.png"
                            alt="PLN Nusantara Power"
                            className="max-h-12 object-contain"
                            onError={(e) => {
                                (e.target as HTMLElement).style.display =
                                    'none';
                            }}
                        />
                    </div>

                    {/* Lambang K3 Kanan */}
                    <div className="absolute top-4 right-4 flex items-center">
                        <img
                            src="/logo/k3.png"
                            alt="Logo K3"
                            className="max-h-12 object-contain"
                            onError={(e) => {
                                (e.target as HTMLElement).style.display =
                                    'none';
                            }}
                        />
                    </div>

                    {/* Teks Instansi Tengah */}
                    <div className="px-20 text-center">
                        <div className="text-xs font-extrabold tracking-wide text-foreground uppercase sm:text-sm">
                            PT. PLN NUSANTARA POWER
                        </div>
                        <div className="text-[11px] font-bold text-foreground uppercase sm:text-xs">
                            UNIT PEMBANGKITAN KENDARI
                        </div>
                        <div className="text-[11px] font-bold text-foreground uppercase sm:text-xs">
                            UNIT LAYANAN{' '}
                            {unit.name.toUpperCase().startsWith('ULPLTD') ||
                            unit.name.toUpperCase().startsWith('UP')
                                ? unit.name.toUpperCase()
                                : `PUSAT LISTRIK TENAGA DIESEL ${unit.name.toUpperCase()}`}
                        </div>
                    </div>

                    {/* Garis Pemisah */}
                    <div className="my-2.5 border-b-2 border-black dark:border-border" />

                    {/* Judul Dokumen & Kotak Metadata Formulir */}
                    <div className="flex flex-col items-center justify-between gap-4 sm:flex-row">
                        <div className="flex-1 text-center sm:pl-24">
                            <h2 className="text-sm font-black tracking-wider text-foreground uppercase sm:text-base">
                                INVENTARIS ALAT PELINDUNG DIRI
                            </h2>
                            <div className="text-[10px] font-bold text-muted-foreground uppercase sm:text-[11px]">
                                PERIODE: BULAN {monthName.toUpperCase()}{' '}
                                {filters.year}
                            </div>
                        </div>

                        {/* Kotak Metadata SMT-FM-AK3-01.01 */}
                        <div className="w-52 border border-black text-[9px] sm:w-56 sm:text-[10px] dark:border-border">
                            <div className="flex border-b border-black dark:border-border">
                                <div className="w-24 border-r border-black bg-muted/30 px-2 py-0.5 font-semibold dark:border-border">
                                    No. Dokumen
                                </div>
                                <div className="flex-1 px-2 py-0.5 font-mono">
                                    {can_write ? (
                                        <input
                                            type="text"
                                            value={noDokumen}
                                            onChange={(e) => {
                                                setNoDokumen(e.target.value);
                                                setDirty(true);
                                            }}
                                            className="w-full bg-transparent focus:outline-none"
                                        />
                                    ) : (
                                        noDokumen
                                    )}
                                </div>
                            </div>
                            <div className="flex border-b border-black dark:border-border">
                                <div className="w-24 border-r border-black bg-muted/30 px-2 py-0.5 font-semibold dark:border-border">
                                    Revisi
                                </div>
                                <div className="flex-1 px-2 py-0.5 font-mono">
                                    {can_write ? (
                                        <input
                                            type="text"
                                            value={revisi}
                                            onChange={(e) => {
                                                setRevisi(e.target.value);
                                                setDirty(true);
                                            }}
                                            className="w-full bg-transparent focus:outline-none"
                                        />
                                    ) : (
                                        revisi
                                    )}
                                </div>
                            </div>
                            <div className="flex">
                                <div className="w-24 border-r border-black bg-muted/30 px-2 py-0.5 font-semibold dark:border-border">
                                    Tanggal
                                </div>
                                <div className="flex-1 px-2 py-0.5 font-mono">
                                    {can_write ? (
                                        <input
                                            type="text"
                                            value={tanggalDokumen}
                                            onChange={(e) => {
                                                setTanggalDokumen(
                                                    e.target.value,
                                                );
                                                setDirty(true);
                                            }}
                                            className="w-full bg-transparent focus:outline-none"
                                        />
                                    ) : (
                                        tanggalDokumen
                                    )}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Table Content */}
                <div className="mt-4 overflow-x-auto">
                    <table className="excel-sheet apd-table w-full border-collapse border border-black text-[11px] dark:border-border">
                        <thead>
                            <tr className="bg-muted/40 font-bold text-foreground uppercase">
                                <th className="w-12 border border-black px-2 py-1.5 text-center dark:border-border">
                                    No
                                </th>
                                <th className="border border-black px-3 py-1.5 text-left dark:border-border">
                                    Alat Pelindung Diri
                                </th>
                                <th className="w-20 border border-black px-2 py-1.5 text-center dark:border-border">
                                    Jumlah
                                </th>
                                <th className="w-40 border border-black px-3 py-1.5 text-left dark:border-border">
                                    Lokasi
                                </th>
                                <th className="w-60 border border-black px-3 py-1.5 text-left dark:border-border">
                                    Keterangan
                                </th>
                                {can_write && (
                                    <th className="no-print w-12 border border-black px-1 py-1.5 text-center dark:border-border">
                                        Aksi
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody>
                            {/* Render rows grouped by Kategori I and II */}
                            {(['I', 'II'] as const).map((kategoriKey) => {
                                const catItems = items.filter(
                                    (it) => it.kategori === kategoriKey,
                                );
                                const isUtama = kategoriKey === 'I';
                                const catTitle = isUtama
                                    ? 'Peralatan Keselamatan Kerja Utama'
                                    : 'Peralatan Keselamatan Kerja Pelengkap';

                                return (
                                    <Fragment key={kategoriKey}>
                                        {/* Category Header Row */}
                                        <tr className="bg-muted/60 font-extrabold text-foreground">
                                            <td className="border border-black px-2 py-1.5 text-center dark:border-border">
                                                {kategoriKey}
                                            </td>
                                            <td
                                                colSpan={can_write ? 4 : 4}
                                                className="border border-black px-3 py-1.5 tracking-wide uppercase dark:border-border"
                                            >
                                                {catTitle}
                                            </td>
                                            {can_write && (
                                                <td className="no-print border border-black px-1 py-1.5 text-center dark:border-border">
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        className="size-6 text-primary hover:bg-primary/20"
                                                        onClick={() =>
                                                            addItem(kategoriKey)
                                                        }
                                                        title={`Tambah Baris ${catTitle}`}
                                                    >
                                                        <Plus className="size-3.5" />
                                                    </Button>
                                                </td>
                                            )}
                                        </tr>

                                        {/* Category Items */}
                                        {catItems.map((item, idx) => {
                                            const hasGroup = !!item.nama_grup;
                                            // Check if this is the first occurrence of this group
                                            const isFirstInGroup =
                                                hasGroup &&
                                                (idx === 0 ||
                                                    catItems[idx - 1]
                                                        .nama_grup !==
                                                        item.nama_grup);

                                            return (
                                                <Fragment key={item._key}>
                                                    {/* Group sub-header row if applicable */}
                                                    {isFirstInGroup && (
                                                        <tr className="bg-muted/20 font-bold text-foreground">
                                                            <td className="border border-black px-2 py-1 text-center font-bold dark:border-border">
                                                                {item.no_grup}
                                                            </td>
                                                            <td
                                                                colSpan={
                                                                    can_write
                                                                        ? 4
                                                                        : 4
                                                                }
                                                                className="border border-black px-3 py-1 font-semibold dark:border-border"
                                                            >
                                                                {item.nama_grup}
                                                            </td>
                                                            {can_write && (
                                                                <td className="no-print border border-black px-1 py-1 text-center dark:border-border" />
                                                            )}
                                                        </tr>
                                                    )}

                                                    <tr className="hover:bg-muted/10">
                                                        {/* Number cell: only shown if no group */}
                                                        <td className="border border-black px-2 py-1 text-center font-medium dark:border-border">
                                                            {!hasGroup
                                                                ? item.no_grup
                                                                : ''}
                                                        </td>

                                                        {/* Nama Alat Pelindung Diri */}
                                                        <td
                                                            className={`border border-black px-3 py-1 dark:border-border ${
                                                                hasGroup
                                                                    ? 'pl-6'
                                                                    : ''
                                                            }`}
                                                        >
                                                            {can_write ? (
                                                                <input
                                                                    type="text"
                                                                    value={
                                                                        item.nama_alat
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        updateItem(
                                                                            item._key,
                                                                            'nama_alat',
                                                                            e
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    placeholder="Nama peralatan..."
                                                                    className="w-full bg-transparent focus:outline-none"
                                                                />
                                                            ) : (
                                                                <span>
                                                                    {
                                                                        item.nama_alat
                                                                    }
                                                                </span>
                                                            )}
                                                        </td>

                                                        {/* Jumlah */}
                                                        <td className="border border-black px-2 py-1 text-center dark:border-border">
                                                            {can_write ? (
                                                                <input
                                                                    type="number"
                                                                    min="0"
                                                                    value={
                                                                        item.jumlah
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        updateItem(
                                                                            item._key,
                                                                            'jumlah',
                                                                            e
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    placeholder="0"
                                                                    className="w-full bg-transparent text-center focus:outline-none"
                                                                />
                                                            ) : (
                                                                <span>
                                                                    {item.jumlah !==
                                                                    ''
                                                                        ? item.jumlah
                                                                        : '-'}
                                                                </span>
                                                            )}
                                                        </td>

                                                        {/* Lokasi */}
                                                        <td className="border border-black px-2 py-1 dark:border-border">
                                                            {can_write ? (
                                                                <input
                                                                    type="text"
                                                                    value={
                                                                        item.lokasi
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        updateItem(
                                                                            item._key,
                                                                            'lokasi',
                                                                            e
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    placeholder="Lokasi..."
                                                                    className="w-full bg-transparent focus:outline-none"
                                                                />
                                                            ) : (
                                                                <span>
                                                                    {item.lokasi ||
                                                                        '-'}
                                                                </span>
                                                            )}
                                                        </td>

                                                        {/* Keterangan */}
                                                        <td className="border border-black px-2 py-1 dark:border-border">
                                                            {can_write ? (
                                                                <input
                                                                    type="text"
                                                                    value={
                                                                        item.keterangan
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        updateItem(
                                                                            item._key,
                                                                            'keterangan',
                                                                            e
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    placeholder="Keterangan..."
                                                                    className="w-full bg-transparent focus:outline-none"
                                                                />
                                                            ) : (
                                                                <span>
                                                                    {item.keterangan ||
                                                                        '-'}
                                                                </span>
                                                            )}
                                                        </td>

                                                        {/* Delete Row button */}
                                                        {can_write && (
                                                            <td className="no-print border border-black px-1 py-1 text-center dark:border-border">
                                                                <Button
                                                                    type="button"
                                                                    variant="ghost"
                                                                    size="icon"
                                                                    className="size-6 text-rose-500 hover:bg-rose-50 hover:text-rose-700 dark:hover:bg-rose-950"
                                                                    onClick={() =>
                                                                        removeItem(
                                                                            item._key,
                                                                        )
                                                                    }
                                                                    title="Hapus Baris"
                                                                >
                                                                    <Trash2 className="size-3.5" />
                                                                </Button>
                                                            </td>
                                                        )}
                                                    </tr>
                                                </Fragment>
                                            );
                                        })}
                                    </Fragment>
                                );
                            })}
                        </tbody>
                    </table>
                </div>

                {/* Catatan / Keterangan Tambahan */}
                <div className="mt-4">
                    <label className="text-[11px] font-bold text-foreground">
                        Catatan / Tindak Lanjut:
                    </label>
                    {can_write ? (
                        <textarea
                            rows={2}
                            value={catatan}
                            onChange={(e) => {
                                setCatatan(e.target.value);
                                setDirty(true);
                            }}
                            placeholder="Tuliskan catatan kondisi atau pengadaan APD di sini..."
                            className="mt-1 w-full rounded border border-black p-2 text-[11px] dark:border-border"
                        />
                    ) : (
                        <p className="mt-1 text-[11px] whitespace-pre-wrap text-muted-foreground">
                            {catatan || '-'}
                        </p>
                    )}
                </div>
            </div>
        </div>
    );
}
