import { Head, router } from '@inertiajs/react';
import {
    BookUser,
    Plus,
    RotateCcw,
    Save,
    Sparkles,
    Trash2,
    Users,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { toast } from 'sonner';
import { ExportActions } from '@/components/export-actions';
import { InputPageHeader } from '@/components/input-page-header';
import {
    K3MobileActionRow,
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
import { dmyToIso, isoToDmy } from '@/components/pengusahaan/k3-cells';
import { K3Kop } from '@/components/pengusahaan/k3-kop';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Textarea } from '@/components/ui/textarea';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { confirmAction, confirmDiscard } from '@/lib/confirm-dialog';
import { dashboard } from '@/routes';
import k3Pengusahaan from '@/routes/k3/pengusahaan';
import { pdf as k3PengusahaanPdf } from '@/routes/k3/pengusahaan';
import k3PengusahaanBukuTamu from '@/routes/k3/pengusahaan/buku-tamu';
import type { IdName } from '@/types';

export type BukuTamuItem = {
    _key: number;
    id?: number | null;
    no_urut: number;
    tanggal: string;
    jumlah_kehadiran_tamu: number;
    tamu_pln: number;
    instansi: number;
    kontraktor: number;
    lainnya: number;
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
        items: Array<Omit<BukuTamuItem, '_key'>>;
    };
    sample_items?: Array<Omit<BukuTamuItem, '_key'>>;
    has_saved: boolean;
    can_write: boolean;
};

const PRINT_CSS = `
@media print {
    @page { size: A4 portrait; margin: 10mm; }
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
        font-size: 10.5px !important; 
    }
    .no-print { display: none !important; }
    .buku-tamu-table { width: 100% !important; border-collapse: collapse !important; }
    .buku-tamu-table th, .buku-tamu-table td { border: 1px solid #000 !important; padding: 5px 6px !important; }
    .buku-tamu-header-box { border: 2px solid #000 !important; }
    tr { page-break-inside: avoid !important; break-inside: avoid !important; }
    input, textarea, select { 
        border: none !important; 
        background: transparent !important; 
        padding: 0 !important; 
        font-size: inherit !important; 
        appearance: none !important; 
        -webkit-appearance: none !important; 
    }
}
`;

export default function PengusahaanBukuTamuPage(props: Props) {
    const {
        unit,
        filters,
        options,
        record: initialRecord,
        sample_items = [],
        has_saved,
        can_write,
    } = props;

    const [saving, setSaving] = useState(false);
    const [dirty, setDirty] = useState(false);
    const compact = useCompactLayout();

    const [noDokumen, setNoDokumen] = useState(
        initialRecord.no_dokumen || 'SMT-FM-AK3-06.04',
    );
    const [revisi, setRevisi] = useState(initialRecord.revisi || '01');
    const [tanggalDokumen, setTanggalDokumen] = useState(
        initialRecord.tanggal_dokumen || '23 SEPTEMBER 2019',
    );
    const [catatan, setCatatan] = useState(initialRecord.catatan || '');

    const [items, setItems] = useState<BukuTamuItem[]>(() => {
        let counter = 1;

        return (initialRecord.items || []).map((it) => ({
            ...it,
            _key: counter++,
        }));
    });

    const monthName = useMemo(() => {
        return OPERASI_MONTHS[filters.month - 1] ?? `Bulan ${filters.month}`;
    }, [filters.month]);

    const totals = useMemo(() => {
        return items.reduce(
            (acc, it) => {
                acc.jumlah += Number(it.jumlah_kehadiran_tamu) || 0;
                acc.pln += Number(it.tamu_pln) || 0;
                acc.instansi += Number(it.instansi) || 0;
                acc.kontraktor += Number(it.kontraktor) || 0;
                acc.lainnya += Number(it.lainnya) || 0;

                return acc;
            },
            { jumlah: 0, pln: 0, instansi: 0, kontraktor: 0, lainnya: 0 },
        );
    }, [items]);

    const handleFilterChange = async (
        key: 'unit_id' | 'month' | 'year',
        val: number,
    ) => {
        if (dirty && !(await confirmDiscard())) {
            return;
        }

        router.get(
            k3PengusahaanBukuTamu.index().url,
            {
                unit_id: key === 'unit_id' ? val : filters.unit_id,
                month: key === 'month' ? val : filters.month,
                year: key === 'year' ? val : filters.year,
            },
            { preserveState: false },
        );
    };

    const updateItem = <K extends keyof BukuTamuItem>(
        key: number,
        field: K,
        value: BukuTamuItem[K],
    ) => {
        setItems((prev) =>
            prev.map((it) => {
                if (it._key !== key) {
                    return it;
                }

                const updated = { ...it, [field]: value };

                // Auto-calculate jumlah_kehadiran_tamu if one of the 4 visitor types was updated
                if (
                    field === 'tamu_pln' ||
                    field === 'instansi' ||
                    field === 'kontraktor' ||
                    field === 'lainnya'
                ) {
                    const pln =
                        Number(field === 'tamu_pln' ? value : it.tamu_pln) || 0;
                    const instansi =
                        Number(field === 'instansi' ? value : it.instansi) || 0;
                    const kontraktor =
                        Number(
                            field === 'kontraktor' ? value : it.kontraktor,
                        ) || 0;
                    const lainnya =
                        Number(field === 'lainnya' ? value : it.lainnya) || 0;
                    updated.jumlah_kehadiran_tamu =
                        pln + instansi + kontraktor + lainnya;
                }

                return updated;
            }),
        );
        setDirty(true);
    };

    const addItem = () => {
        const nextNo =
            items.length > 0 ? Math.max(...items.map((i) => i.no_urut)) + 1 : 1;
        const newKey = Date.now() + Math.random();
        const defaultDate = `${Math.min(nextNo, 28)}/${filters.month}/${filters.year}`;

        setItems((prev) => [
            ...prev,
            {
                _key: newKey,
                id: null,
                no_urut: nextNo,
                tanggal: defaultDate,
                jumlah_kehadiran_tamu: 0,
                tamu_pln: 0,
                instansi: 0,
                kontraktor: 0,
                lainnya: 0,
                keterangan: '',
                sort_order: prev.length,
            },
        ]);
        setDirty(true);
    };

    const removeItem = (key: number) => {
        if (items.length <= 1) {
            toast.error('Minimal harus ada 1 baris entri.');

            return;
        }

        setItems((prev) => {
            const next = prev.filter((i) => i._key !== key);

            return next.map((it, idx) => ({
                ...it,
                no_urut: idx + 1,
                sort_order: idx,
            }));
        });
        setDirty(true);
    };

    const loadSampleRows = async () => {
        if (
            !(await confirmAction({
                title: 'Muat contoh data mutasi buku tamu?',
                description:
                    'Contoh sesuai dokumen resmi SMT-FM-AK3-06.04. Baris yang belum disimpan akan digantikan.',
                confirmLabel: 'Muat',
                destructive: true,
            }))
        ) {
            return;
        }

        let counter = 1;
        setItems(
            sample_items.map((it) => ({
                ...it,
                _key: counter++,
            })),
        );
        setDirty(true);
    };

    const recalculateAllTotals = () => {
        setItems((prev) =>
            prev.map((it) => {
                const pln = Number(it.tamu_pln) || 0;
                const instansi = Number(it.instansi) || 0;
                const kontraktor = Number(it.kontraktor) || 0;
                const lainnya = Number(it.lainnya) || 0;

                return {
                    ...it,
                    jumlah_kehadiran_tamu:
                        pln + instansi + kontraktor + lainnya,
                };
            }),
        );
        setDirty(true);
    };

    const handleSave = () => {
        if (!can_write) {
            return;
        }

        setSaving(true);
        router.post(
            k3PengusahaanBukuTamu.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                no_dokumen: noDokumen,
                revisi,
                tanggal_dokumen: tanggalDokumen,
                catatan,
                items: items.map((it, idx) => ({
                    no_urut: it.no_urut || idx + 1,
                    tanggal:
                        it.tanggal ||
                        `${idx + 1}/${filters.month}/${filters.year}`,
                    jumlah_kehadiran_tamu:
                        Number(it.jumlah_kehadiran_tamu) || 0,
                    tamu_pln: Number(it.tamu_pln) || 0,
                    instansi: Number(it.instansi) || 0,
                    kontraktor: Number(it.kontraktor) || 0,
                    lainnya: Number(it.lainnya) || 0,
                    keterangan: it.keterangan || '',
                    sort_order: idx,
                })),
            },
            {
                onSuccess: () => {
                    setSaving(false);
                    setDirty(false);
                },
                onError: (err) => {
                    setSaving(false);
                    const msg =
                        Object.values(err)[0] ||
                        'Gagal menyimpan data laporan mutasi buku tamu.';
                    toast.error(msg);
                },
            },
        );
    };

    if (compact) {
        return (
            <>
                <Head
                    title={`Laporan Mutasi Buku Tamu - ${unit.name} (${monthName} ${filters.year})`}
                />
                <style>{PRINT_CSS}</style>
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 print:hidden ${can_write ? 'pb-24' : 'pb-16'}`}
                >
                    <K3MobileHeader
                        title="Mutasi Buku Tamu"
                        backHref={k3Pengusahaan.index('input').url}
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

                    {can_write && sample_items.length > 0 && (
                        <K3MobileActionRow>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={loadSampleRows}
                                className="gap-1.5"
                            >
                                <Sparkles className="size-3.5 text-amber-500" />
                                Muat Contoh Data
                            </Button>
                        </K3MobileActionRow>
                    )}

                    <MobileRowEditor<BukuTamuItem>
                        rows={items.map((it) => ({
                            ...it,
                            tanggal: dmyToIso(it.tanggal),
                        }))}
                        rowKey={(it) => it._key}
                        title={(it) =>
                            isoToDmy(it.tanggal) || `Hari #${it.no_urut}`
                        }
                        subtitle={(it) =>
                            `Total ${it.jumlah_kehadiran_tamu} · PLN ${it.tamu_pln} · Inst ${it.instansi} · Kont ${it.kontraktor}`
                        }
                        canWrite={can_write}
                        removeLabel="Hapus baris"
                        fields={[
                            {
                                key: 'tanggal',
                                label: 'Tanggal',
                                type: 'date',
                                span: 1,
                                parse: (v) => isoToDmy(String(v)),
                            },
                            {
                                key: 'jumlah_kehadiran_tamu',
                                label: 'Total Kehadiran',
                                type: 'display',
                                span: 1,
                                display: (r) => String(r.jumlah_kehadiran_tamu),
                            },
                            {
                                key: 'tamu_pln',
                                label: 'Tamu PLN',
                                type: 'number',
                                group: 'Rincian Kehadiran',
                                span: 1,
                            },
                            {
                                key: 'instansi',
                                label: 'Instansi',
                                type: 'number',
                                span: 1,
                            },
                            {
                                key: 'kontraktor',
                                label: 'Kontraktor / Vendor',
                                type: 'number',
                                span: 1,
                            },
                            {
                                key: 'lainnya',
                                label: 'Lainnya',
                                type: 'number',
                                span: 1,
                            },
                            {
                                key: 'keterangan',
                                label: 'Keterangan',
                                type: 'textarea',
                                group: 'Lainnya',
                                span: 2,
                            },
                        ]}
                        onChange={(idx, key, value) =>
                            updateItem(items[idx]._key, key, value as never)
                        }
                        onRemove={(idx) => removeItem(items[idx]._key)}
                    />

                    {can_write && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={addItem}
                            className="h-9 w-full justify-center gap-1.5 border-dashed text-xs"
                        >
                            <Plus className="size-4" />
                            Tambah Baris Buku Tamu
                        </Button>
                    )}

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
                                placeholder="Catatan mutasi buku tamu…"
                                className="text-xs"
                            />
                        </label>
                    </div>

                    {can_write && (
                        <StickyActionBar>
                            <div aria-hidden="true" />
                            <Button
                                onClick={handleSave}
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
        <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
            <style>{PRINT_CSS}</style>
            <Head
                title={`Laporan Mutasi Buku Tamu - ${unit.name} (${monthName} ${filters.year})`}
            />

            {/* TOP BAR / NAVIGATION (NO PRINT) */}
            <InputPageHeader
                back={k3Pengusahaan.index('input')}
                backLabel="Kembali ke Input K3"
                title="Laporan Mutasi Buku Tamu"
                unit={unit.name}
                period={`${monthName} ${filters.year}`}
                saved={has_saved}
                dirty={dirty}
            />

            {/* FILTER BAR (NO PRINT) */}
            <Card className="no-print border border-border p-3 shadow-xs">
                <div className="space-y-4">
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
                                    handleFilterChange('unit_id', Number(val))
                                }
                            />
                            <OperasiSelect
                                label="Bulan"
                                value={String(filters.month)}
                                options={OPERASI_MONTHS.map((label, idx) => ({
                                    value: String(idx + 1),
                                    label,
                                }))}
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
                        <ExportActions
                            pdfUrl={
                                k3PengusahaanPdf('buku-tamu', {
                                    query: {
                                        unit_id: filters.unit_id,
                                        month: filters.month,
                                        year: filters.year,
                                    },
                                }).url
                            }
                            name="Laporan Mutasi Buku Tamu"
                            dirty={dirty}
                        >
                            {can_write && (
                                <Button
                                    onClick={handleSave}
                                    disabled={saving}
                                    className="gap-1.5 font-semibold"
                                >
                                    <Save className="size-4" />
                                    {saving ? 'Menyimpan...' : 'Simpan'}
                                </Button>
                            )}
                        </ExportActions>
                    </div>

                    {/* Quick summary badges */}
                    <div className="flex flex-wrap items-center gap-2.5">
                        <div className="flex items-center gap-1.5 rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground">
                            <Users className="size-3.5 text-muted-foreground" />
                            <span>Total Tamu: {totals.jumlah} Orang</span>
                        </div>
                        <div className="flex items-center gap-1.5 rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground">
                            <BookUser className="size-3.5 text-muted-foreground" />
                            <span>
                                PLN: {totals.pln} | Kontraktor:{' '}
                                {totals.kontraktor} | Instansi:{' '}
                                {totals.instansi}
                            </span>
                        </div>
                        <div className="flex items-center gap-1.5 rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground">
                            <span>Lainnya / Umum: {totals.lainnya} Orang</span>
                        </div>
                    </div>

                    {can_write && (
                        <div className="flex flex-wrap items-center gap-2 border-t pt-3">
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={addItem}
                                className="gap-1.5 text-xs font-medium"
                            >
                                <Plus className="size-3.5" />
                                Tambah Baris Tamu
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={recalculateAllTotals}
                                className="gap-1.5 text-xs font-medium"
                                title="Hitung ulang jumlah total tamu per baris"
                            >
                                <RotateCcw className="size-3.5" />
                                Hitung Total
                            </Button>
                            {sample_items.length > 0 && (
                                <Button
                                    variant="secondary"
                                    size="sm"
                                    onClick={loadSampleRows}
                                    className="gap-1.5 text-xs font-medium"
                                    title="Muat contoh baris sesuai scan fisik dokumen SMT-FM-AK3-06.04"
                                >
                                    <Sparkles className="size-3.5 text-amber-500" />
                                    Muat Contoh Dokumen
                                </Button>
                            )}
                        </div>
                    )}
                </div>
            </Card>

            {/* PRINT CONTAINER / REPORT SHEET */}
            <div className="print-container rounded-lg border border-border bg-card p-4 text-card-foreground shadow-xs sm:p-6">
                {/* KOP RESMI PLN NUSANTARA POWER & LAMBANG K3 */}
                <K3Kop
                    className="buku-tamu-header-box"
                    unitName={unit.name}
                    unitLine={`UNIT LAYANAN ${unit.name}`}
                    title="LAPORAN MUTASI BUKU TAMU"
                    subtitle={`PERIODE BULAN ${monthName.toUpperCase()} TAHUN ${filters.year}`}
                    canWrite={can_write}
                    onEdit={() => setDirty(true)}
                    document={[
                        ['No.Formulir', noDokumen, setNoDokumen],
                        ['Revisi', revisi, setRevisi],
                        ['Tanggal', tanggalDokumen, setTanggalDokumen],
                    ]}
                />

                {/* VISITOR LOG TABLE */}
                <div className="mt-3 overflow-x-auto">
                    <table className="excel-sheet buku-tamu-table w-full border-collapse border-2 border-black text-[10px] sm:text-[11px] dark:border-border">
                        <thead>
                            <tr className="bg-muted/40 font-bold text-foreground uppercase">
                                <th
                                    rowSpan={2}
                                    className="w-10 border border-black px-1.5 py-2 text-center dark:border-border"
                                >
                                    NO
                                </th>
                                <th
                                    rowSpan={2}
                                    className="w-24 border border-black px-2 py-2 text-center dark:border-border"
                                >
                                    TANGGAL
                                </th>
                                <th
                                    rowSpan={2}
                                    className="w-24 border border-black px-2 py-2 text-center dark:border-border"
                                >
                                    JUMLAH
                                    <br />
                                    KEHADIRAN
                                    <br />
                                    TAMU
                                </th>
                                <th
                                    colSpan={4}
                                    className="border border-black px-2 py-1.5 text-center dark:border-border"
                                >
                                    JENIS TAMU
                                </th>
                                <th
                                    rowSpan={2}
                                    className="border border-black px-3 py-2 text-center dark:border-border"
                                >
                                    KETERANGAN
                                </th>
                                {can_write && (
                                    <th
                                        rowSpan={2}
                                        className="no-print w-10 border border-black px-1 py-1.5 text-center dark:border-border"
                                    >
                                        #
                                    </th>
                                )}
                            </tr>
                            <tr className="bg-muted/30 font-bold text-foreground uppercase">
                                <th className="w-20 border border-black px-1.5 py-1 text-center dark:border-border">
                                    TAMU PLN
                                </th>
                                <th className="w-20 border border-black px-1.5 py-1 text-center dark:border-border">
                                    INSTANSI
                                </th>
                                <th className="w-20 border border-black px-1.5 py-1 text-center dark:border-border">
                                    KONTRAKTOR
                                </th>
                                <th className="w-20 border border-black px-1.5 py-1 text-center dark:border-border">
                                    LAINNYA
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {items.map((it) => (
                                <tr
                                    key={it._key}
                                    className="transition-colors hover:bg-muted/15"
                                >
                                    {/* NO */}
                                    <td className="border border-black px-1.5 py-2 text-center align-middle font-bold dark:border-border">
                                        {can_write ? (
                                            <input
                                                type="number"
                                                value={it.no_urut}
                                                onChange={(e) =>
                                                    updateItem(
                                                        it._key,
                                                        'no_urut',
                                                        Number(e.target.value),
                                                    )
                                                }
                                                className="w-full bg-transparent text-center font-bold focus:bg-background focus:outline-none"
                                            />
                                        ) : (
                                            it.no_urut
                                        )}
                                    </td>

                                    {/* TANGGAL */}
                                    <td className="border border-black px-2 py-2 text-center align-middle font-medium dark:border-border">
                                        {can_write ? (
                                            <input
                                                type="text"
                                                value={it.tanggal}
                                                onChange={(e) =>
                                                    updateItem(
                                                        it._key,
                                                        'tanggal',
                                                        e.target.value,
                                                    )
                                                }
                                                className="w-full bg-transparent text-center focus:bg-background focus:outline-none"
                                                placeholder={`${it.no_urut}/${filters.month}/${filters.year}`}
                                            />
                                        ) : (
                                            it.tanggal
                                        )}
                                    </td>

                                    {/* JUMLAH KEHADIRAN TAMU */}
                                    <td className="border border-black bg-muted/10 px-2 py-2 text-center align-middle font-bold dark:border-border">
                                        {can_write ? (
                                            <input
                                                type="number"
                                                min={0}
                                                value={it.jumlah_kehadiran_tamu}
                                                onChange={(e) =>
                                                    updateItem(
                                                        it._key,
                                                        'jumlah_kehadiran_tamu',
                                                        Number(e.target.value),
                                                    )
                                                }
                                                className="w-full bg-transparent text-center font-bold focus:bg-background focus:outline-none"
                                            />
                                        ) : (
                                            it.jumlah_kehadiran_tamu || '—'
                                        )}
                                    </td>

                                    {/* TAMU PLN */}
                                    <td className="border border-black px-1.5 py-2 text-center align-middle dark:border-border">
                                        {can_write ? (
                                            <input
                                                type="number"
                                                min={0}
                                                value={
                                                    it.tamu_pln === 0
                                                        ? ''
                                                        : it.tamu_pln
                                                }
                                                placeholder="-"
                                                onChange={(e) =>
                                                    updateItem(
                                                        it._key,
                                                        'tamu_pln',
                                                        e.target.value === ''
                                                            ? 0
                                                            : Number(
                                                                  e.target
                                                                      .value,
                                                              ),
                                                    )
                                                }
                                                className="w-full bg-transparent text-center focus:bg-background focus:outline-none"
                                            />
                                        ) : it.tamu_pln > 0 ? (
                                            it.tamu_pln
                                        ) : (
                                            '-'
                                        )}
                                    </td>

                                    {/* INSTANSI */}
                                    <td className="border border-black px-1.5 py-2 text-center align-middle dark:border-border">
                                        {can_write ? (
                                            <input
                                                type="number"
                                                min={0}
                                                value={
                                                    it.instansi === 0
                                                        ? ''
                                                        : it.instansi
                                                }
                                                placeholder="-"
                                                onChange={(e) =>
                                                    updateItem(
                                                        it._key,
                                                        'instansi',
                                                        e.target.value === ''
                                                            ? 0
                                                            : Number(
                                                                  e.target
                                                                      .value,
                                                              ),
                                                    )
                                                }
                                                className="w-full bg-transparent text-center focus:bg-background focus:outline-none"
                                            />
                                        ) : it.instansi > 0 ? (
                                            it.instansi
                                        ) : (
                                            '-'
                                        )}
                                    </td>

                                    {/* KONTRAKTOR */}
                                    <td className="border border-black px-1.5 py-2 text-center align-middle dark:border-border">
                                        {can_write ? (
                                            <input
                                                type="number"
                                                min={0}
                                                value={
                                                    it.kontraktor === 0
                                                        ? ''
                                                        : it.kontraktor
                                                }
                                                placeholder="-"
                                                onChange={(e) =>
                                                    updateItem(
                                                        it._key,
                                                        'kontraktor',
                                                        e.target.value === ''
                                                            ? 0
                                                            : Number(
                                                                  e.target
                                                                      .value,
                                                              ),
                                                    )
                                                }
                                                className="w-full bg-transparent text-center focus:bg-background focus:outline-none"
                                            />
                                        ) : it.kontraktor > 0 ? (
                                            it.kontraktor
                                        ) : (
                                            '-'
                                        )}
                                    </td>

                                    {/* LAINNYA */}
                                    <td className="border border-black px-1.5 py-2 text-center align-middle dark:border-border">
                                        {can_write ? (
                                            <input
                                                type="number"
                                                min={0}
                                                value={
                                                    it.lainnya === 0
                                                        ? ''
                                                        : it.lainnya
                                                }
                                                placeholder="-"
                                                onChange={(e) =>
                                                    updateItem(
                                                        it._key,
                                                        'lainnya',
                                                        e.target.value === ''
                                                            ? 0
                                                            : Number(
                                                                  e.target
                                                                      .value,
                                                              ),
                                                    )
                                                }
                                                className="w-full bg-transparent text-center focus:bg-background focus:outline-none"
                                            />
                                        ) : it.lainnya > 0 ? (
                                            it.lainnya
                                        ) : (
                                            '-'
                                        )}
                                    </td>

                                    {/* KETERANGAN */}
                                    <td className="border border-black px-2.5 py-2 text-left align-middle dark:border-border">
                                        {can_write ? (
                                            <textarea
                                                rows={
                                                    it.keterangan &&
                                                    it.keterangan.includes('\n')
                                                        ? 2
                                                        : 1
                                                }
                                                value={it.keterangan}
                                                onChange={(e) =>
                                                    updateItem(
                                                        it._key,
                                                        'keterangan',
                                                        e.target.value,
                                                    )
                                                }
                                                className="w-full bg-transparent text-[10px] leading-snug focus:bg-background focus:outline-none sm:text-[11px]"
                                                placeholder="Instansi / Perusahaan Tamu..."
                                            />
                                        ) : (
                                            <div className="leading-snug whitespace-pre-wrap">
                                                {it.keterangan || '—'}
                                            </div>
                                        )}
                                    </td>

                                    {/* Action */}
                                    {can_write && (
                                        <td className="no-print border border-black px-1 py-1 text-center align-middle dark:border-border">
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    removeItem(it._key)
                                                }
                                                className="text-muted-foreground transition-colors hover:text-red-600"
                                                title="Hapus baris ini"
                                            >
                                                <Trash2 className="mx-auto size-3.5" />
                                            </button>
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="bg-muted/40 font-black text-foreground">
                                <td
                                    colSpan={2}
                                    className="border border-black px-2 py-2 text-center tracking-wider uppercase dark:border-border"
                                >
                                    TOTAL KEHADIRAN TAMU
                                </td>
                                <td className="border border-black bg-muted/20 px-2 py-2 text-center font-black dark:border-border">
                                    {totals.jumlah}
                                </td>
                                <td className="border border-black px-1.5 py-2 text-center dark:border-border">
                                    {totals.pln > 0 ? totals.pln : '-'}
                                </td>
                                <td className="border border-black px-1.5 py-2 text-center dark:border-border">
                                    {totals.instansi > 0
                                        ? totals.instansi
                                        : '-'}
                                </td>
                                <td className="border border-black px-1.5 py-2 text-center dark:border-border">
                                    {totals.kontraktor > 0
                                        ? totals.kontraktor
                                        : '-'}
                                </td>
                                <td className="border border-black px-1.5 py-2 text-center dark:border-border">
                                    {totals.lainnya > 0 ? totals.lainnya : '-'}
                                </td>
                                <td className="border border-black px-2 py-2 text-center text-muted-foreground dark:border-border">
                                    -
                                </td>
                                {can_write && (
                                    <td className="no-print border border-black px-1 py-1 text-center dark:border-border">
                                        -
                                    </td>
                                )}
                            </tr>
                        </tfoot>
                    </table>
                </div>

                {/* Additional Notes Box */}
                <div className="mt-4 border border-black p-3 text-[10px] sm:text-[11px] dark:border-border">
                    <div className="mb-1 font-bold text-foreground uppercase">
                        Catatan Khusus Mutasi Buku Tamu:
                    </div>
                    {can_write ? (
                        <textarea
                            rows={2}
                            value={catatan}
                            onChange={(e) => {
                                setCatatan(e.target.value);
                                setDirty(true);
                            }}
                            placeholder="Catatan rombongan dinas, tamu VIP, surat izin khusus, atau kendala keamanan selama kunjungan tamu..."
                            className="w-full rounded border border-input bg-transparent p-2 text-xs focus:ring-1 focus:ring-ring focus:outline-none"
                        />
                    ) : (
                        <div className="whitespace-pre-wrap text-muted-foreground">
                            {catatan || 'Tidak ada catatan khusus.'}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}

PengusahaanBukuTamuPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input K3 & Keamanan', href: k3Pengusahaan.index('input') },
        {
            title: 'Laporan Mutasi Buku Tamu',
            href: k3PengusahaanBukuTamu.index(),
        },
    ],
};
