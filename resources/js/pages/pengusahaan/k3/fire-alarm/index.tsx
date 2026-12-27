import { Head, router } from '@inertiajs/react';
import {
    BellRing,
    Calendar,
    CheckCircle2,
    Plus,
    RotateCcw,
    Save,
    Sparkles,
    Trash2,
} from 'lucide-react';
import { useMemo, useState } from 'react';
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
import { PdmCellSelect } from '@/components/pdm/cell-select';
import { dmyToIso, isoToDmy } from '@/components/pengusahaan/k3-cells';
import { K3Kop } from '@/components/pengusahaan/k3-kop';
import { ProjectPullButton } from '@/components/pengusahaan/project-pull-button';
import type { ProjectPull } from '@/components/pengusahaan/project-pull-button';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { dashboard } from '@/routes';
import k3Pengusahaan from '@/routes/k3/pengusahaan';
import { pdf as k3PengusahaanPdf } from '@/routes/k3/pengusahaan';
import k3PengusahaanFireAlarm from '@/routes/k3/pengusahaan/fire-alarm';
import type { IdName } from '@/types';

export type FireAlarmItem = {
    _key: number;
    id?: number | null;
    no_urut: number;
    lokasi: string;
    tanggal_periksa: string;
    kondisi: string;
    panel_indikator: string;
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
        tanggal_periksa: string;
        catatan: string;
        items: Array<Omit<FireAlarmItem, '_key'>>;
    };
    has_saved: boolean;
    can_write: boolean;
};

const PRINT_CSS = `
@media print {
    @page { size: A4 landscape; margin: 10mm; }
    body * { visibility: hidden !important; }
    .print-container, .print-container * { visibility: visible !important; }
    .print-container { position: absolute !important; left: 0 !important; top: 0 !important; width: 100% !important; background: #fff !important; color: #000 !important; padding: 0 !important; margin: 0 !important; font-size: 11px !important; }
    .no-print { display: none !important; }
    .fa-table { width: 100% !important; border-collapse: collapse !important; }
    .fa-table th, .fa-table td { border: 1px solid #000 !important; padding: 6px 8px !important; }
    .fa-header-box { border: 2px solid #000 !important; }
    input, textarea, select { border: none !important; background: transparent !important; padding: 0 !important; font-size: inherit !important; appearance: none !important; }
}
`;

export default function PengusahaanFireAlarmPage(props: Props) {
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
    const [batchDate, setBatchDate] = useState(
        initialRecord.tanggal_periksa || '12/08/2026',
    );
    const [catatan, setCatatan] = useState(initialRecord.catatan);

    const [items, setItems] = useState<FireAlarmItem[]>(() =>
        initialRecord.items.map((it, idx) => ({
            ...it,
            _key: idx + 1,
            tanggal_periksa:
                it.tanggal_periksa ||
                initialRecord.tanggal_periksa ||
                '12/08/2026',
            kondisi: it.kondisi || 'Baik',
            panel_indikator: it.panel_indikator || 'Baik',
            keterangan: it.keterangan || '',
        })),
    );

    const [saving, setSaving] = useState(false);
    const [dirty, setDirty] = useState(false);
    const [nextKey, setNextKey] = useState(initialRecord.items.length + 10);
    const compact = useCompactLayout();

    const monthName =
        OPERASI_MONTHS[filters.month - 1] ?? `Bulan ${filters.month}`;

    /** Tarik dari Input K3 (user, 2026-12-11): replace the sheet with the matching Input Project K3 rows (not saved yet). */
    const applyPull = (pull: ProjectPull<Props['record']['items'][number]>) => {
        const date = String(pull.header.tanggal_periksa || '') || batchDate;
        setBatchDate(date);
        setItems(
            pull.items.map((it, idx) => ({
                ...it,
                _key: idx + 1,
                tanggal_periksa: it.tanggal_periksa || date,
            })),
        );
        setNextKey(pull.items.length + 10);
        setDirty(true);
    };

    const handleFilterChange = (
        key: 'unit_id' | 'month' | 'year',
        value: string | number,
    ) => {
        const nextFilters = { ...filters, [key]: Number(value) };
        router.get(k3PengusahaanFireAlarm.index().url, nextFilters, {
            preserveState: false,
            preserveScroll: true,
        });
    };

    const updateItem = (
        key: number,
        field: keyof FireAlarmItem,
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

    const addItem = () => {
        const newItem: FireAlarmItem = {
            _key: nextKey,
            no_urut: items.length + 1,
            lokasi: '',
            tanggal_periksa: batchDate || '',
            kondisi: 'Baik',
            panel_indikator: 'Baik',
            keterangan: '',
            sort_order: items.length,
        };

        setItems((prev) => [...prev, newItem]);
        setNextKey((k) => k + 1);
        setDirty(true);
    };

    const removeItem = (key: number) => {
        setItems((prev) => prev.filter((it) => it._key !== key));
        setDirty(true);
    };

    const applyBatchDate = () => {
        if (!batchDate) {
            return;
        }

        setItems((prev) =>
            prev.map((it) => ({
                ...it,
                tanggal_periksa: batchDate,
            })),
        );
        setDirty(true);
    };

    const setAllBaik = () => {
        setItems((prev) =>
            prev.map((it) => ({
                ...it,
                kondisi: 'Baik',
                panel_indikator: 'Baik',
            })),
        );
        setDirty(true);
    };

    const resetChanges = () => {
        setNoDokumen(initialRecord.no_dokumen);
        setRevisi(initialRecord.revisi);
        setTanggalDokumen(initialRecord.tanggal_dokumen);
        setBatchDate(initialRecord.tanggal_periksa || '12/08/2026');
        setCatatan(initialRecord.catatan);
        setItems(
            initialRecord.items.map((it, idx) => ({
                ...it,
                _key: idx + 1,
                tanggal_periksa:
                    it.tanggal_periksa ||
                    initialRecord.tanggal_periksa ||
                    '12/08/2026',
                kondisi: it.kondisi || 'Baik',
                panel_indikator: it.panel_indikator || 'Baik',
                keterangan: it.keterangan || '',
            })),
        );
        setDirty(false);
    };

    const handleSubmit = (e?: React.FormEvent) => {
        e?.preventDefault();
        setSaving(true);

        router.post(
            k3PengusahaanFireAlarm.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                no_dokumen: noDokumen,
                revisi,
                tanggal_dokumen: tanggalDokumen,
                tanggal_periksa: batchDate,
                catatan,
                items: items.map((it, idx) => ({
                    no_urut: idx + 1,
                    lokasi: it.lokasi,
                    tanggal_periksa: it.tanggal_periksa,
                    kondisi: it.kondisi,
                    panel_indikator: it.panel_indikator,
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

    // Calculate condition stats
    const stats = useMemo(() => {
        let countBaik = 0;
        let countRusak = 0;

        for (const item of items) {
            if (
                item.kondisi.toLowerCase().includes('rusak') ||
                item.panel_indikator.toLowerCase().includes('rusak') ||
                item.panel_indikator.toLowerCase().includes('trouble')
            ) {
                countRusak++;
            } else {
                countBaik++;
            }
        }

        return {
            total: items.length,
            countBaik,
            countRusak,
        };
    }, [items]);

    if (compact) {
        return (
            <>
                <Head title={`Pemeriksaan Fire Alarm — ${unit.name}`} />
                <style>{PRINT_CSS}</style>
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 print:hidden ${can_write ? 'pb-24' : 'pb-16'}`}
                >
                    <K3MobileHeader
                        title="Inspeksi Fire Alarm"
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
                    {can_write && (
                        <ProjectPullButton
                            onPull={applyPull}
                            dirty={dirty || has_saved}
                            className="w-full justify-center"
                        />
                    )}

                    {can_write && (
                        <div className="flex flex-col gap-2 rounded-xl border border-border bg-card p-3">
                            <div className="flex items-end gap-2">
                                <label className="flex min-w-0 flex-1 flex-col gap-1 text-[12px] text-muted-foreground">
                                    Tanggal Periksa Massal
                                    <Input
                                        type="date"
                                        value={dmyToIso(batchDate)}
                                        onChange={(e) => {
                                            setBatchDate(
                                                isoToDmy(e.target.value),
                                            );
                                            setDirty(true);
                                        }}
                                        className="h-9 text-xs"
                                    />
                                </label>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={applyBatchDate}
                                    className="h-9 shrink-0 text-xs"
                                >
                                    Terapkan Tgl
                                </Button>
                            </div>
                            <K3MobileActionRow>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={setAllBaik}
                                    className="gap-1.5 text-emerald-700 dark:text-emerald-400"
                                >
                                    <CheckCircle2 className="size-3.5" />
                                    Tandai Semua Baik
                                </Button>
                            </K3MobileActionRow>
                        </div>
                    )}

                    <MobileRowEditor<FireAlarmItem>
                        rows={items.map((it) => ({
                            ...it,
                            tanggal_periksa: dmyToIso(it.tanggal_periksa),
                        }))}
                        rowKey={(it) => it._key}
                        title={(it) => it.lokasi || 'Lokasi belum diisi'}
                        subtitle={(it) =>
                            `${isoToDmy(it.tanggal_periksa) || '-'} · Kondisi ${it.kondisi || '-'} · Panel ${it.panel_indikator || '-'}`
                        }
                        canWrite={can_write}
                        removeLabel="Hapus titik"
                        fields={[
                            {
                                key: 'lokasi',
                                label: 'Lokasi Panel / Detektor',
                                placeholder: 'Mis. Ruang Kontrol',
                                span: 1,
                            },
                            {
                                key: 'tanggal_periksa',
                                label: 'Tanggal Periksa',
                                type: 'date',
                                span: 1,
                                parse: (v) => isoToDmy(String(v)),
                            },
                            {
                                key: 'kondisi',
                                label: 'Kondisi',
                                type: 'dropdown',
                                options: ['Baik', 'Tidak Baik', 'Rusak'],
                                span: 1,
                            },
                            {
                                key: 'panel_indikator',
                                label: 'Panel Indikator',
                                type: 'dropdown',
                                options: [
                                    'Baik',
                                    'Normal',
                                    'Tidak Baik',
                                    'Trouble',
                                ],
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
                            updateItem(
                                items[idx]._key,
                                key,
                                value as string | number,
                            )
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
                            Tambah Titik Fire Alarm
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
                                placeholder="Catatan pemeriksaan fire alarm…"
                                className="text-xs"
                            />
                        </label>
                    </div>

                    {can_write && (
                        <StickyActionBar>
                            <div aria-hidden="true" />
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
        <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
            <style>{PRINT_CSS}</style>

            <Head title={`Pemeriksaan Fire Alarm — ${unit.name}`} />

            {/* Back Button & Header Bar */}
            <InputPageHeader
                back={k3Pengusahaan.index('input')}
                backLabel="Kembali ke Input K3"
                title="Pemeriksaan Fire Alarm"
                unit={unit.name}
                period={`${monthName} ${filters.year}`}
                saved={has_saved}
                dirty={dirty}
            />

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
                            k3PengusahaanPdf('fire-alarm', {
                                query: {
                                    unit_id: filters.unit_id,
                                    month: filters.month,
                                    year: filters.year,
                                },
                            }).url
                        }
                        name="Pemeriksaan Fire Alarm"
                        dirty={dirty}
                    >
                        {can_write && (
                            <ProjectPullButton
                                size="default"
                                onPull={applyPull}
                                dirty={dirty || has_saved}
                            />
                        )}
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
                            <BellRing className="size-3.5 text-muted-foreground" />
                            <span>{stats.total} Titik Fire Alarm</span>
                        </div>
                        <div className="flex items-center gap-1.5 rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground">
                            <CheckCircle2 className="size-3.5 text-muted-foreground" />
                            <span>Kondisi Baik: {stats.countBaik}</span>
                        </div>
                        {stats.countRusak > 0 && (
                            <div className="flex items-center gap-1.5 rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-red-700 dark:text-red-400">
                                <span>Perlu Perbaikan: {stats.countRusak}</span>
                            </div>
                        )}
                    </div>
                </div>

                {/* Quick actions bar */}
                {can_write && (
                    <div className="flex flex-wrap items-center gap-3 border-t pt-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="text-xs font-semibold whitespace-nowrap text-muted-foreground">
                                Tanggal Periksa:
                            </label>
                            <input
                                type="text"
                                value={batchDate}
                                onChange={(e) => setBatchDate(e.target.value)}
                                placeholder="DD/MM/YYYY"
                                className="h-8 w-32 rounded border px-2 text-xs"
                            />
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                onClick={applyBatchDate}
                                className="h-8 gap-1 text-xs"
                                title="Terapkan tanggal ini ke seluruh baris lokasi"
                            >
                                <Calendar className="size-3.5" />
                                <span>Terapkan Tgl</span>
                            </Button>
                        </div>

                        <Button
                            type="button"
                            variant="secondary"
                            size="sm"
                            onClick={setAllBaik}
                            className="h-8 gap-1.5 text-xs"
                        >
                            <Sparkles className="size-3.5 text-amber-500" />
                            <span>Setel Semua Baik / Normal</span>
                        </Button>

                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={addItem}
                            className="h-8 gap-1.5 text-xs"
                        >
                            <Plus className="size-3.5" />
                            <span>Tambah Baris</span>
                        </Button>
                    </div>
                )}
            </Card>

            {/* Printable container (A4 Landscape) */}
            <div className="print-container overflow-hidden rounded-md border border-border bg-card p-6 shadow-xs">
                {/* KOP Dokumen Resmi Kembar Logo PLN & Lambang K3 */}
                <K3Kop
                    className="fa-header-box"
                    unitName={unit.name}
                    title="PEMERIKSAAN FIRE ALARM"
                    subtitle={`PERIODE BULAN ${monthName.toUpperCase()} TAHUN ${filters.year}`}
                    canWrite={can_write}
                    onEdit={() => setDirty(true)}
                    document={[
                        ['No Dokumen', noDokumen, setNoDokumen],
                        ['Revisi', revisi, setRevisi],
                        ['Tanggal', tanggalDokumen, setTanggalDokumen],
                    ]}
                />

                {/* Table Content */}
                <div className="mt-4 overflow-x-auto">
                    <table className="excel-sheet fa-table w-full border-collapse border border-black text-[11px] dark:border-border">
                        <thead>
                            <tr className="bg-muted/40 font-bold text-foreground uppercase">
                                <th className="w-12 border border-black px-2 py-2 text-center dark:border-border">
                                    NO
                                </th>
                                <th className="min-w-[180px] border border-black px-3 py-2 text-left dark:border-border">
                                    LOKASI
                                </th>
                                <th className="w-36 border border-black px-2 py-2 text-center dark:border-border">
                                    TANGGAL PERIKSA
                                </th>
                                <th className="w-32 border border-black px-2 py-2 text-center dark:border-border">
                                    KONDISI
                                </th>
                                <th className="w-36 border border-black px-2 py-2 text-center dark:border-border">
                                    PANEL INDIKATOR
                                </th>
                                <th className="border border-black px-3 py-2 text-left dark:border-border">
                                    Keterangan
                                </th>
                                {can_write && (
                                    <th className="no-print w-12 border border-black px-1 py-2 text-center dark:border-border">
                                        Aksi
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody>
                            {items.map((item) => (
                                <tr
                                    key={item._key}
                                    className="hover:bg-muted/10"
                                >
                                    <td className="border border-black px-2 py-2 text-center font-medium dark:border-border">
                                        {item.no_urut}
                                    </td>

                                    {/* Lokasi */}
                                    <td className="border border-black px-3 py-2 font-semibold uppercase dark:border-border">
                                        {can_write ? (
                                            <input
                                                type="text"
                                                value={item.lokasi}
                                                onChange={(e) =>
                                                    updateItem(
                                                        item._key,
                                                        'lokasi',
                                                        e.target.value,
                                                    )
                                                }
                                                className="w-full bg-transparent font-semibold uppercase focus:outline-none"
                                            />
                                        ) : (
                                            <span>{item.lokasi}</span>
                                        )}
                                    </td>

                                    {/* Tanggal Periksa */}
                                    <td className="border border-black px-2 py-2 text-center dark:border-border">
                                        {can_write ? (
                                            <input
                                                type="text"
                                                value={item.tanggal_periksa}
                                                onChange={(e) =>
                                                    updateItem(
                                                        item._key,
                                                        'tanggal_periksa',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="DD/MM/YYYY"
                                                className="w-full bg-transparent text-center focus:outline-none"
                                            />
                                        ) : (
                                            <span>
                                                {item.tanggal_periksa || '-'}
                                            </span>
                                        )}
                                    </td>

                                    {/* Kondisi */}
                                    <td className="border border-black px-2 py-2 text-center dark:border-border">
                                        {can_write ? (
                                            <PdmCellSelect
                                                value={item.kondisi}
                                                onChange={(value) =>
                                                    updateItem(
                                                        item._key,
                                                        'kondisi',
                                                        value,
                                                    )
                                                }
                                                options={[
                                                    'Baik',
                                                    'Rusak',
                                                    'Perlu Perbaikan',
                                                ]}
                                                className="h-8 justify-center font-medium"
                                            />
                                        ) : (
                                            <span>{item.kondisi}</span>
                                        )}
                                    </td>

                                    {/* Panel Indikator */}
                                    <td className="border border-black px-2 py-2 text-center dark:border-border">
                                        {can_write ? (
                                            <PdmCellSelect
                                                value={item.panel_indikator}
                                                onChange={(value) =>
                                                    updateItem(
                                                        item._key,
                                                        'panel_indikator',
                                                        value,
                                                    )
                                                }
                                                options={[
                                                    'Baik',
                                                    'Normal',
                                                    'Alarm',
                                                    'Trouble',
                                                    'Rusak',
                                                ]}
                                                className="h-8 justify-center font-medium"
                                            />
                                        ) : (
                                            <span>{item.panel_indikator}</span>
                                        )}
                                    </td>

                                    {/* Keterangan */}
                                    <td className="border border-black px-3 py-2 dark:border-border">
                                        {can_write ? (
                                            <input
                                                type="text"
                                                value={item.keterangan}
                                                onChange={(e) =>
                                                    updateItem(
                                                        item._key,
                                                        'keterangan',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="Keterangan kondisi..."
                                                className="w-full bg-transparent focus:outline-none"
                                            />
                                        ) : (
                                            <span>
                                                {item.keterangan || '-'}
                                            </span>
                                        )}
                                    </td>

                                    {/* Delete Action */}
                                    {can_write && (
                                        <td className="no-print border border-black px-1 py-2 text-center dark:border-border">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="size-6 text-rose-500 hover:bg-rose-50 hover:text-rose-700 dark:hover:bg-rose-950"
                                                onClick={() =>
                                                    removeItem(item._key)
                                                }
                                                title="Hapus Baris"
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

                {/* Catatan / Tindak Lanjut */}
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
                            placeholder="Tuliskan catatan pemeriksaan panel fire alarm atau perbaikan di sini..."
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

PengusahaanFireAlarmPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input K3 & Keamanan', href: k3Pengusahaan.index('input') },
        {
            title: 'Pemeriksaan Fire Alarm',
            href: k3PengusahaanFireAlarm.index(),
        },
    ],
};
