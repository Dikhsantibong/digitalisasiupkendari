import { Head, router } from '@inertiajs/react';
import {
    CheckCircle2,
    Filter,
    RotateCcw,
    Save,
    Shield,
    Sparkles,
    UserCheck,
    Users,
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
import { dmyToIso, isoToDmy } from '@/components/pengusahaan/k3-cells';
import { K3Kop } from '@/components/pengusahaan/k3-kop';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { dashboard } from '@/routes';
import k3Pengusahaan from '@/routes/k3/pengusahaan';
import { pdf as k3PengusahaanPdf } from '@/routes/k3/pengusahaan';
import k3PengusahaanApelKeamanan from '@/routes/k3/pengusahaan/apel-keamanan';
import type { IdName } from '@/types';

export type ApelKeamananItem = {
    _key: number;
    id?: number | null;
    tanggal: string;
    hari_ke: number;
    tim_regu: string;
    shift: string;
    waktu_apel: string;
    jumlah_personil: number;
    kelengkapan_atribut: string;
    paraf_komandan_regu: string;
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
        items: Array<Omit<ApelKeamananItem, '_key'>>;
    };
    has_saved: boolean;
    can_write: boolean;
};

const PRINT_CSS = `
@media print {
    @page { size: A4 portrait; margin: 8mm; }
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
        font-size: 10px !important; 
    }
    .no-print { display: none !important; }
    .apel-table { width: 100% !important; border-collapse: collapse !important; }
    .apel-table th, .apel-table td { border: 1px solid #000 !important; padding: 3px 5px !important; }
    .apel-header-box { border: 2px solid #000 !important; }
    tr.day-group { page-break-inside: avoid !important; break-inside: avoid !important; }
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

export default function PengusahaanApelKeamananPage(props: Props) {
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

    const [items, setItems] = useState<ApelKeamananItem[]>(() =>
        initialRecord.items.map((it, idx) => ({
            ...it,
            _key: idx + 1,
            kelengkapan_atribut: it.kelengkapan_atribut || 'Lengkap',
            paraf_komandan_regu: it.paraf_komandan_regu || '',
            keterangan: it.keterangan || '',
        })),
    );

    const [saving, setSaving] = useState(false);
    const [dirty, setDirty] = useState(false);
    const [dayRangeFilter, setDayRangeFilter] = useState<
        'all' | '1-10' | '11-20' | '21-end'
    >('all');
    const compact = useCompactLayout();

    const monthName =
        OPERASI_MONTHS[filters.month - 1] ?? `Bulan ${filters.month}`;

    const handleFilterChange = (
        key: 'unit_id' | 'month' | 'year',
        val: string,
    ) => {
        router.get(
            k3PengusahaanApelKeamanan.index().url,
            {
                ...filters,
                [key]: Number(val),
            },
            {
                preserveState: false,
                preserveScroll: true,
            },
        );
    };

    const updateItem = (
        key: number,
        field: keyof ApelKeamananItem,
        value: unknown,
    ) => {
        setItems((prev) =>
            prev.map((it) =>
                it._key === key ? { ...it, [field]: value } : it,
            ),
        );
        setDirty(true);
    };

    const clearItem = (key: number) => {
        if (!can_write) {
            return;
        }

        setItems((prev) =>
            prev.map((it) =>
                it._key === key
                    ? {
                          ...it,
                          tim_regu: '',
                          waktu_apel: '',
                          jumlah_personil: 0,
                          kelengkapan_atribut: '',
                          paraf_komandan_regu: '',
                          keterangan: '',
                      }
                    : it,
            ),
        );
        setDirty(true);
    };

    // Quick fill all personil to 2 and atribut to Lengkap
    const setAllStandard = () => {
        setItems((prev) =>
            prev.map((it) => ({
                ...it,
                jumlah_personil: 2,
                kelengkapan_atribut: 'Lengkap',
            })),
        );
        setDirty(true);
    };

    // Quick fill standard shift rotation (A: Pagi, B: Sore, C: Malam)
    const setStandardRegu = () => {
        setItems((prev) =>
            prev.map((it) => {
                let regu = it.tim_regu;

                if (it.shift.toLowerCase().includes('pagi')) {
                    regu = 'A';
                } else if (
                    it.shift.toLowerCase().includes('sore') ||
                    it.shift.toLowerCase().includes('siang')
                ) {
                    regu = 'B';
                } else if (it.shift.toLowerCase().includes('malam')) {
                    regu = 'C';
                }

                return { ...it, tim_regu: regu };
            }),
        );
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
                kelengkapan_atribut: it.kelengkapan_atribut || 'Lengkap',
                paraf_komandan_regu: it.paraf_komandan_regu || '',
                keterangan: it.keterangan || '',
            })),
        );
        setDirty(false);
    };

    const handleSubmit = (e?: React.FormEvent) => {
        e?.preventDefault();
        setSaving(true);

        router.post(
            k3PengusahaanApelKeamanan.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                no_dokumen: noDokumen,
                revisi,
                tanggal_dokumen: tanggalDokumen,
                catatan,
                items: items.map((it, idx) => ({
                    id: it.id,
                    tanggal: it.tanggal,
                    hari_ke: it.hari_ke,
                    tim_regu: it.tim_regu,
                    shift: it.shift,
                    waktu_apel: it.waktu_apel,
                    jumlah_personil: Number(it.jumlah_personil) || 0,
                    kelengkapan_atribut: it.kelengkapan_atribut,
                    paraf_komandan_regu: it.paraf_komandan_regu,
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

    // Calculate security attendance stats
    const stats = useMemo(() => {
        const totalItems = items.length;

        if (totalItems === 0) {
            return {
                totalDays: 0,
                totalApel: 0,
                totalPersonil: 0,
                avgPersonil: '0.0',
                lengkapCount: 0,
                lengkapPercent: 100,
            };
        }

        const distinctDays = new Set(items.map((it) => it.hari_ke)).size;
        let sumPersonil = 0;
        let lengkapCount = 0;

        for (const item of items) {
            sumPersonil += Number(item.jumlah_personil) || 0;

            if (item.kelengkapan_atribut.trim().toLowerCase() === 'lengkap') {
                lengkapCount++;
            }
        }

        const avgPersonil = (sumPersonil / totalItems).toFixed(1);
        const lengkapPercent = Math.round((lengkapCount / totalItems) * 100);

        return {
            totalDays: distinctDays,
            totalApel: totalItems,
            totalPersonil: sumPersonil,
            avgPersonil,
            lengkapCount,
            lengkapPercent,
        };
    }, [items]);

    // Screen view filter (print view always prints all items)
    const filteredItems = useMemo(() => {
        return items.filter((it) => {
            if (
                dayRangeFilter === '1-10' &&
                (it.hari_ke < 1 || it.hari_ke > 10)
            ) {
                return false;
            }

            if (
                dayRangeFilter === '11-20' &&
                (it.hari_ke < 11 || it.hari_ke > 20)
            ) {
                return false;
            }

            if (dayRangeFilter === '21-end' && it.hari_ke < 21) {
                return false;
            }

            return true;
        });
    }, [items, dayRangeFilter]);

    if (compact) {
        return (
            <>
                <Head title={`Checklist Apel Keamanan — ${unit.name}`} />
                <style>{PRINT_CSS}</style>
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 print:hidden ${can_write ? 'pb-24' : 'pb-16'}`}
                >
                    <K3MobileHeader
                        title="Apel Keamanan"
                        backHref={k3Pengusahaan.index({ section: 'input' }).url}
                    />

                    <K3MobileFilterCard
                        unitLabel="Unit Layanan (UL)"
                        unitId={filters.unit_id}
                        units={options.units}
                        onUnitChange={(v) =>
                            handleFilterChange('unit_id', String(v))
                        }
                        month={filters.month}
                        onMonthChange={(v) =>
                            handleFilterChange('month', String(v))
                        }
                        year={filters.year}
                        years={options.years}
                        onYearChange={(v) =>
                            handleFilterChange('year', String(v))
                        }
                        extra={
                            <OperasiSelect
                                label="Rentang Tanggal"
                                value={dayRangeFilter}
                                onChange={(v) =>
                                    setDayRangeFilter(
                                        v as typeof dayRangeFilter,
                                    )
                                }
                                options={[
                                    { value: 'all', label: 'Semua Hari' },
                                    { value: '1-10', label: 'Tgl 1 – 10' },
                                    { value: '11-20', label: 'Tgl 11 – 20' },
                                    {
                                        value: '21-end',
                                        label: 'Tgl 21 – Akhir',
                                    },
                                ]}
                                className="w-full"
                            />
                        }
                    />

                    {can_write && (
                        <K3MobileActionRow>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={setStandardRegu}
                                className="gap-1.5"
                            >
                                <Sparkles className="size-3.5 text-amber-500" />
                                Rotasi Regu
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={setAllStandard}
                                className="gap-1.5 text-emerald-700 dark:text-emerald-400"
                            >
                                <CheckCircle2 className="size-3.5" />2 Pers.
                                &amp; Lengkap
                            </Button>
                        </K3MobileActionRow>
                    )}

                    <MobileRowEditor<ApelKeamananItem>
                        rows={filteredItems.map((it) => ({
                            ...it,
                            tanggal: dmyToIso(it.tanggal) || it.tanggal,
                        }))}
                        rowKey={(it) => it._key}
                        title={(it) => `Hari #${it.hari_ke} · ${it.shift}`}
                        subtitle={(it) =>
                            `Regu ${it.tim_regu || '-'} · ${it.jumlah_personil} pers · ${it.kelengkapan_atribut}`
                        }
                        canWrite={can_write}
                        fields={[
                            {
                                key: 'tanggal',
                                label: 'Hari / Tanggal',
                                type: 'display',
                                span: 2,
                                display: (it) =>
                                    `Hari #${it.hari_ke}${it.tanggal ? ` · ${isoToDmy(it.tanggal)}` : ''}`,
                            },
                            {
                                key: 'tim_regu',
                                label: 'Tim / Regu',
                                type: 'dropdown',
                                options: ['A', 'B', 'C', 'D', '-'],
                                span: 1,
                            },
                            {
                                key: 'shift',
                                label: 'Shift',
                                type: 'dropdown',
                                options: ['Pagi', 'Siang', 'Sore', 'Malam'],
                                span: 1,
                            },
                            { key: 'waktu_apel', label: 'Waktu Apel', span: 1 },
                            {
                                key: 'jumlah_personil',
                                label: 'Jumlah Personil',
                                type: 'number',
                                span: 1,
                                parse: (v) => (v === '' ? 0 : Number(v)),
                            },
                            {
                                key: 'kelengkapan_atribut',
                                label: 'Kelengkapan Atribut',
                                type: 'dropdown',
                                options: ['Lengkap', 'Tidak Lengkap'],
                                span: 1,
                            },
                            {
                                key: 'paraf_komandan_regu',
                                label: 'Paraf Komandan Regu',
                                span: 1,
                            },
                            {
                                key: 'keterangan',
                                label: 'Keterangan',
                                type: 'textarea',
                                span: 2,
                            },
                        ]}
                        onChange={(idx, key, value) => {
                            const val =
                                key === 'tanggal'
                                    ? isoToDmy(String(value))
                                    : value;
                            updateItem(filteredItems[idx]._key, key, val);
                        }}
                    />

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
                                placeholder="Catatan apel keamanan…"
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
        <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
            <style>{PRINT_CSS}</style>

            <Head title={`Laporan Apel Satuan Keamanan — ${unit.name}`} />

            {/* Back Button & Header Bar */}
            <InputPageHeader
                back={k3Pengusahaan.index('input')}
                backLabel="Kembali ke Input K3"
                title="Laporan Apel Satuan Keamanan"
                unit={unit.name}
                period={`${monthName} ${filters.year}`}
                saved={has_saved}
                dirty={dirty}
            />

            {/* Filter Card & Summary Stats */}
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
                            k3PengusahaanPdf('apel-keamanan', {
                                query: {
                                    unit_id: filters.unit_id,
                                    month: filters.month,
                                    year: filters.year,
                                },
                            }).url
                        }
                        name="Laporan Apel Satuan Keamanan"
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
                            <Shield className="size-3.5 text-muted-foreground" />
                            <span>
                                {stats.totalDays} Hari ({stats.totalApel} Sesi
                                Apel)
                            </span>
                        </div>
                        <div className="flex items-center gap-1.5 rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground">
                            <CheckCircle2 className="size-3.5 text-muted-foreground" />
                            <span>
                                Atribut: {stats.lengkapPercent}% Lengkap
                            </span>
                        </div>
                        <div className="flex items-center gap-1.5 rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground">
                            <Users className="size-3.5 text-muted-foreground" />
                            <span>
                                Rerata: {stats.avgPersonil} Personil/Shift
                            </span>
                        </div>
                    </div>
                </div>

                {/* Quick actions for Security Commander / Safety Officer */}
                {can_write && (
                    <div className="flex flex-wrap items-center gap-2 border-t pt-3">
                        <Button
                            type="button"
                            variant="secondary"
                            size="sm"
                            onClick={setAllStandard}
                            className="gap-1.5 text-xs"
                            title="Setel personil 2 dan atribut lengkap untuk seluruh shift dalam satu klik"
                        >
                            <Sparkles className="size-3.5 text-amber-500" />
                            <span>Setel 2 Personil & Lengkap</span>
                        </Button>

                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={setStandardRegu}
                            className="gap-1.5 text-xs"
                            title="Setel tim regu standar (Pagi: A, Sore: B, Malam: C)"
                        >
                            <UserCheck className="size-3.5 text-sky-600" />
                            <span>Setel Regu Standar (A-B-C)</span>
                        </Button>

                        {/* Page / Range Navigation Tabs for Screen View */}
                        <div className="ml-auto flex items-center gap-1.5 text-xs">
                            <span className="flex items-center gap-1 text-muted-foreground">
                                <Filter className="size-3" /> Tampilkan:
                            </span>
                            <div className="inline-flex rounded-md border bg-muted/30 p-0.5">
                                <button
                                    type="button"
                                    onClick={() => setDayRangeFilter('all')}
                                    className={`rounded px-2 py-0.5 text-xs transition-colors ${
                                        dayRangeFilter === 'all'
                                            ? 'bg-background font-bold text-foreground shadow-xs'
                                            : 'text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    Semua ({stats.totalDays} Tgl)
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setDayRangeFilter('1-10')}
                                    className={`rounded px-2 py-0.5 text-xs transition-colors ${
                                        dayRangeFilter === '1-10'
                                            ? 'bg-background font-bold text-foreground shadow-xs'
                                            : 'text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    Tgl 1–10
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setDayRangeFilter('11-20')}
                                    className={`rounded px-2 py-0.5 text-xs transition-colors ${
                                        dayRangeFilter === '11-20'
                                            ? 'bg-background font-bold text-foreground shadow-xs'
                                            : 'text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    Tgl 11–20
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setDayRangeFilter('21-end')}
                                    className={`rounded px-2 py-0.5 text-xs transition-colors ${
                                        dayRangeFilter === '21-end'
                                            ? 'bg-background font-bold text-foreground shadow-xs'
                                            : 'text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    Tgl 21–{stats.totalDays}
                                </button>
                            </div>
                        </div>
                    </div>
                )}
            </Card>

            {/* Printable Container (A4 Portrait matches original scan) */}
            <div className="print-container overflow-hidden rounded-md border border-border bg-card p-6 shadow-xs">
                {/* Header KOP Dokumen Resmi Kembar Logo PLN & Lambang K3 */}
                <K3Kop
                    className="apel-header-box"
                    unitName={unit.name}
                    title="LAPORAN APEL SATUAN KEAMANAN"
                    subtitle={`PERIODE BULAN ${monthName.toUpperCase()} TAHUN ${filters.year}`}
                    canWrite={can_write}
                    onEdit={() => setDirty(true)}
                    document={[
                        ['No. dokumen', noDokumen, setNoDokumen],
                        ['No. revisi', revisi, setRevisi],
                        ['Tanggal', tanggalDokumen, setTanggalDokumen],
                    ]}
                />

                {/* Security Apel Table */}
                <div className="mt-4 overflow-x-auto">
                    <table className="excel-sheet apel-table w-full border-collapse border border-black text-[10px] sm:text-[11px] dark:border-border">
                        <thead>
                            <tr className="bg-muted/40 font-bold text-foreground uppercase">
                                <th className="w-10 border border-black px-1.5 py-1.5 text-center dark:border-border">
                                    NO
                                </th>
                                <th className="w-28 min-w-[110px] border border-black px-2 py-1.5 text-center dark:border-border">
                                    TANGGAL
                                </th>
                                <th className="w-16 border border-black px-1.5 py-1.5 text-center dark:border-border">
                                    TIM REGU
                                </th>
                                <th className="w-16 border border-black px-1.5 py-1.5 text-center dark:border-border">
                                    SHIFT
                                </th>
                                <th className="w-20 border border-black px-1.5 py-1.5 text-center dark:border-border">
                                    WAKTU APEL
                                </th>
                                <th className="w-20 border border-black px-1.5 py-1.5 text-center dark:border-border">
                                    JUMLAH PERSONIL
                                </th>
                                <th className="w-28 border border-black px-2 py-1.5 text-center dark:border-border">
                                    KELENGKAPAN ATRIBUT
                                </th>
                                <th className="min-w-[100px] border border-black px-2 py-1.5 text-center dark:border-border">
                                    KET.
                                </th>
                                {can_write && (
                                    <th className="no-print w-10 border border-black px-1 py-1.5 text-center dark:border-border">
                                        AKSI
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody>
                            {/* In screen view, show filteredItems. In print, print all items */}
                            {items.map((it, idx) => {
                                const isVisibleOnScreen = filteredItems.some(
                                    (f) => f._key === it._key,
                                );

                                // Check if this item is the first row for this hari_ke
                                const isFirstOfHari =
                                    idx === 0 ||
                                    items[idx - 1].hari_ke !== it.hari_ke;
                                const hariRows = items.filter(
                                    (x) => x.hari_ke === it.hari_ke,
                                );
                                const rowSpan = hariRows.length;

                                // Date label formatted e.g. "1 Agustus 2026"
                                const dateLabel = `${it.hari_ke} ${monthName} ${filters.year}`;

                                return (
                                    <tr
                                        key={it._key}
                                        className={`day-group transition-colors hover:bg-muted/15 ${
                                            !isVisibleOnScreen
                                                ? 'no-screen hidden print:table-row'
                                                : ''
                                        }`}
                                    >
                                        {/* NO & TANGGAL with rowSpan */}
                                        {isFirstOfHari && (
                                            <>
                                                <td
                                                    rowSpan={rowSpan}
                                                    className="border border-black bg-card px-1.5 py-1 text-center align-middle font-bold dark:border-border"
                                                >
                                                    {it.hari_ke}
                                                </td>
                                                <td
                                                    rowSpan={rowSpan}
                                                    className="border border-black bg-card px-2 py-1 text-center align-middle font-medium whitespace-nowrap dark:border-border"
                                                >
                                                    {dateLabel}
                                                </td>
                                            </>
                                        )}

                                        {/* TIM REGU */}
                                        <td className="border border-black px-1 py-0.5 text-center align-middle dark:border-border">
                                            {can_write ? (
                                                <input
                                                    type="text"
                                                    value={it.tim_regu}
                                                    onChange={(e) =>
                                                        updateItem(
                                                            it._key,
                                                            'tim_regu',
                                                            e.target.value,
                                                        )
                                                    }
                                                    className="w-full bg-transparent text-center focus:bg-background focus:outline-none"
                                                    placeholder="A/B/C"
                                                />
                                            ) : (
                                                <span className="font-bold">
                                                    {it.tim_regu}
                                                </span>
                                            )}
                                        </td>

                                        {/* SHIFT */}
                                        <td className="border border-black px-1 py-0.5 text-center align-middle dark:border-border">
                                            {can_write ? (
                                                <input
                                                    type="text"
                                                    value={it.shift}
                                                    onChange={(e) =>
                                                        updateItem(
                                                            it._key,
                                                            'shift',
                                                            e.target.value,
                                                        )
                                                    }
                                                    className="w-full bg-transparent text-center focus:bg-background focus:outline-none"
                                                    placeholder="Pagi/Sore/Malam"
                                                />
                                            ) : (
                                                it.shift
                                            )}
                                        </td>

                                        {/* WAKTU APEL */}
                                        <td className="border border-black px-1 py-0.5 text-center align-middle font-mono dark:border-border">
                                            {can_write ? (
                                                <input
                                                    type="text"
                                                    value={it.waktu_apel}
                                                    onChange={(e) =>
                                                        updateItem(
                                                            it._key,
                                                            'waktu_apel',
                                                            e.target.value,
                                                        )
                                                    }
                                                    className="w-full bg-transparent text-center font-mono focus:bg-background focus:outline-none"
                                                    placeholder="08:00"
                                                />
                                            ) : (
                                                it.waktu_apel
                                            )}
                                        </td>

                                        {/* JUMLAH PERSONIL */}
                                        <td className="border border-black px-1 py-0.5 text-center align-middle dark:border-border">
                                            {can_write ? (
                                                <input
                                                    type="number"
                                                    min="0"
                                                    max="50"
                                                    value={it.jumlah_personil}
                                                    onChange={(e) =>
                                                        updateItem(
                                                            it._key,
                                                            'jumlah_personil',
                                                            Number(
                                                                e.target.value,
                                                            ),
                                                        )
                                                    }
                                                    className="w-full bg-transparent text-center font-semibold focus:bg-background focus:outline-none"
                                                />
                                            ) : (
                                                <span className="font-semibold">
                                                    {it.jumlah_personil}
                                                </span>
                                            )}
                                        </td>

                                        {/* KELENGKAPAN ATRIBUT */}
                                        <td className="border border-black px-1 py-0.5 text-center align-middle dark:border-border">
                                            {can_write ? (
                                                <>
                                                    <div className="no-print flex justify-center">
                                                        <Select
                                                            value={
                                                                it.kelengkapan_atribut ||
                                                                'Lengkap'
                                                            }
                                                            onValueChange={(
                                                                val,
                                                            ) =>
                                                                updateItem(
                                                                    it._key,
                                                                    'kelengkapan_atribut',
                                                                    val,
                                                                )
                                                            }
                                                        >
                                                            <SelectTrigger
                                                                size="sm"
                                                                className="h-7 w-full min-w-[95px] justify-between bg-transparent text-xs font-medium"
                                                            >
                                                                <SelectValue placeholder="Pilih...">
                                                                    <span
                                                                        className={
                                                                            it.kelengkapan_atribut ===
                                                                            'Lengkap'
                                                                                ? 'font-medium text-emerald-700 dark:text-emerald-400'
                                                                                : 'font-semibold text-amber-700 dark:text-amber-400'
                                                                        }
                                                                    >
                                                                        {
                                                                            it.kelengkapan_atribut
                                                                        }
                                                                    </span>
                                                                </SelectValue>
                                                            </SelectTrigger>
                                                            <SelectContent>
                                                                <SelectItem
                                                                    value="Lengkap"
                                                                    className="text-xs"
                                                                >
                                                                    <span className="font-medium text-emerald-700 dark:text-emerald-400">
                                                                        Lengkap
                                                                    </span>
                                                                </SelectItem>
                                                                <SelectItem
                                                                    value="Tidak Lengkap"
                                                                    className="text-xs"
                                                                >
                                                                    <span className="font-semibold text-amber-700 dark:text-amber-400">
                                                                        Tidak
                                                                        Lengkap
                                                                    </span>
                                                                </SelectItem>
                                                            </SelectContent>
                                                        </Select>
                                                    </div>
                                                    <span className="hidden print:inline-block">
                                                        <span
                                                            className={
                                                                it.kelengkapan_atribut ===
                                                                'Lengkap'
                                                                    ? 'font-medium text-emerald-700'
                                                                    : 'font-semibold text-amber-700'
                                                            }
                                                        >
                                                            {
                                                                it.kelengkapan_atribut
                                                            }
                                                        </span>
                                                    </span>
                                                </>
                                            ) : (
                                                <span
                                                    className={
                                                        it.kelengkapan_atribut ===
                                                        'Lengkap'
                                                            ? 'font-medium text-emerald-700 dark:text-emerald-400'
                                                            : 'font-semibold text-amber-700 dark:text-amber-400'
                                                    }
                                                >
                                                    {it.kelengkapan_atribut}
                                                </span>
                                            )}
                                        </td>

                                        {/* KETERANGAN */}
                                        <td className="border border-black px-1.5 py-0.5 text-left align-middle dark:border-border">
                                            {can_write ? (
                                                <input
                                                    type="text"
                                                    value={it.keterangan}
                                                    onChange={(e) =>
                                                        updateItem(
                                                            it._key,
                                                            'keterangan',
                                                            e.target.value,
                                                        )
                                                    }
                                                    className="w-full bg-transparent focus:bg-background focus:outline-none"
                                                    placeholder="Keterangan / Catatan..."
                                                />
                                            ) : (
                                                <span>
                                                    {it.keterangan || '—'}
                                                </span>
                                            )}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>

                {/* Additional Notes Box */}
                <div className="mt-4 border border-black p-3 text-[10px] sm:text-[11px] dark:border-border">
                    <div className="mb-1 font-bold text-foreground uppercase">
                        Catatan Khusus / Informasi Keamanan:
                    </div>
                    {can_write ? (
                        <textarea
                            rows={2}
                            value={catatan}
                            onChange={(e) => {
                                setCatatan(e.target.value);
                                setDirty(true);
                            }}
                            placeholder="Catatan koordinasi tim keamanan, kejadian menonjol, atau arahan khusus komandan regu..."
                            className="w-full rounded border border-input bg-transparent p-2 text-xs focus:ring-1 focus:ring-ring focus:outline-none"
                        />
                    ) : (
                        <div className="whitespace-pre-wrap text-muted-foreground">
                            {catatan || 'Tidak ada catatan khusus.'}
                        </div>
                    )}
                </div>

                {/* Footer Signatures */}
                <div className="mt-6 grid grid-cols-2 gap-8 text-center text-[10px] sm:text-xs">
                    <div>
                        <div className="text-muted-foreground">Mengetahui,</div>
                        <div className="font-bold text-foreground">
                            Team Leader K3 & Keamanan
                        </div>
                        <div className="h-14" />
                        <div className="font-bold text-foreground underline">
                            ( ........................................ )
                        </div>
                    </div>
                    <div>
                        <div className="text-muted-foreground">
                            Kendari, {monthName} {filters.year}
                        </div>
                        <div className="font-bold text-foreground">
                            Komandan Regu Satuan Pengamanan
                        </div>
                        <div className="h-14" />
                        <div className="font-bold text-foreground underline">
                            ( ........................................ )
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}

PengusahaanApelKeamananPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input K3 & Keamanan', href: k3Pengusahaan.index('input') },
        {
            title: 'Laporan Apel Satuan Keamanan',
            href: k3PengusahaanApelKeamanan.index(),
        },
    ],
};
