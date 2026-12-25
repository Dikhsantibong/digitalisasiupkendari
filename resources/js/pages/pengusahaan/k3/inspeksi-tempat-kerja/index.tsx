import { Head, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    CheckCircle2,
    RotateCcw,
    Save,
    Sparkles,
    Trash2,
    XCircle,
} from 'lucide-react';
import React, { useMemo, useState } from 'react';
import { toast } from 'sonner';
import { ExportActions } from '@/components/export-actions';
import {
    K3MobileActionRow,
    K3MobileFilterCard,
    K3MobileHeader,
    K3MobileMetaAccordion,
} from '@/components/k3/mobile-page-shell';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { confirmAction, confirmDiscard } from '@/lib/confirm-dialog';
import k3Pengusahaan from '@/routes/k3/pengusahaan';
import { pdf as k3PengusahaanPdf } from '@/routes/k3/pengusahaan';
import k3PengusahaanInspeksiTempatKerja from '@/routes/k3/pengusahaan/inspeksi-tempat-kerja';
import type { IdName } from '@/types';

export type InspeksiItem = {
    _key: number;
    id?: number | null;
    category: string;
    no_urut: number;
    item: string;
    status: string | null;
    comment: string;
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
        tanggal_inspeksi: string;
        departemen: string;
        lokasi: string;
        tim_inspektur: string;
        ketua_tim: string;
        inspektur: string;
        catatan: string;
        items: Array<Omit<InspeksiItem, '_key'>>;
    };
    sample_items?: Array<Omit<InspeksiItem, '_key'>>;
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
        font-size: 11px !important; 
    }
    .no-print { display: none !important; }
    .inspeksi-table { width: 100% !important; border-collapse: collapse !important; }
    .inspeksi-table th, .inspeksi-table td { border: 1px solid #000 !important; padding: 6px 8px !important; }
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

export default function PengusahaanInspeksiTempatKerjaPage(props: Props) {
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
        initialRecord.no_dokumen || 'SMT-FM-AK3-12-01',
    );
    const [revisi, setRevisi] = useState(initialRecord.revisi || '01');
    const [tanggalDokumen, setTanggalDokumen] = useState(
        initialRecord.tanggal_dokumen || '23 September 2019',
    );

    const [tanggalInspeksi, setTanggalInspeksi] = useState(
        initialRecord.tanggal_inspeksi || '',
    );
    const [departemen, setDepartemen] = useState(
        initialRecord.departemen || '',
    );
    const [lokasi, setLokasi] = useState(initialRecord.lokasi || '');
    const [timInspektur, setTimInspektur] = useState(
        initialRecord.tim_inspektur || '',
    );
    const [ketuaTim, setKetuaTim] = useState(initialRecord.ketua_tim || '');
    const [inspektur, setInspektur] = useState(initialRecord.inspektur || '');
    const [catatan, setCatatan] = useState(initialRecord.catatan || '');

    const [items, setItems] = useState<InspeksiItem[]>(() => {
        let counter = 1;

        return (initialRecord.items || []).map((it) => ({
            ...it,
            _key: counter++,
        }));
    });

    const monthName = useMemo(() => {
        return OPERASI_MONTHS[filters.month - 1] ?? `Bulan ${filters.month}`;
    }, [filters.month]);

    const stats = useMemo(() => {
        let yCount = 0;
        let nCount = 0;
        let naCount = 0;
        let unsetCount = 0;

        items.forEach((it) => {
            if (it.status === 'Y') {
                yCount++;
            } else if (it.status === 'N') {
                nCount++;
            } else if (it.status === 'NA') {
                naCount++;
            } else {
                unsetCount++;
            }
        });

        return { yCount, nCount, naCount, unsetCount, total: items.length };
    }, [items]);

    const groupedItems = useMemo(() => {
        const groups: Record<string, InspeksiItem[]> = {};
        items.forEach((it) => {
            if (!groups[it.category]) {
                groups[it.category] = [];
            }

            groups[it.category].push(it);
        });

        return groups;
    }, [items]);

    /** Tarik dari Input K3 (user, 2026-12-11): replace the sheet with the matching Input Project K3 rows (not saved yet). */
    const applyPull = (pull: ProjectPull<Props['record']['items'][number]>) => {
        const header = pull.header as Record<string, string | undefined>;
        setItems(pull.items.map((it, idx) => ({ ...it, _key: idx + 1 })));
        setTanggalInspeksi(header.tanggal_inspeksi || tanggalInspeksi);
        setTimInspektur(header.tim_inspektur || timInspektur);
        setKetuaTim(header.ketua_tim || ketuaTim);
        setInspektur(header.inspektur || inspektur);

        if (header.catatan) {
            setCatatan(header.catatan);
        }

        setDirty(true);
    };

    const handleFilterChange = async (
        key: 'unit_id' | 'month' | 'year',
        val: number,
    ) => {
        if (dirty && !(await confirmDiscard())) {
            return;
        }

        router.get(
            k3PengusahaanInspeksiTempatKerja.index().url,
            {
                unit_id: key === 'unit_id' ? val : filters.unit_id,
                month: key === 'month' ? val : filters.month,
                year: key === 'year' ? val : filters.year,
            },
            { preserveState: false },
        );
    };

    const updateItemStatus = (key: number, status: 'Y' | 'N' | 'NA') => {
        if (!can_write) {
            return;
        }

        setItems((prev) =>
            prev.map((it) => (it._key === key ? { ...it, status } : it)),
        );
        setDirty(true);
    };

    const updateItemComment = (key: number, comment: string) => {
        if (!can_write) {
            return;
        }

        setItems((prev) =>
            prev.map((it) => (it._key === key ? { ...it, comment } : it)),
        );
        setDirty(true);
    };

    const clearItem = (key: number) => {
        if (!can_write) {
            return;
        }

        setItems((prev) =>
            prev.map((it) =>
                it._key === key ? { ...it, status: null, comment: '' } : it,
            ),
        );
        setDirty(true);
    };

    const setAllStatus = (status: 'Y' | null) => {
        setItems((prev) => prev.map((it) => ({ ...it, status })));
        setDirty(true);
    };

    const loadSampleItems = async () => {
        if (
            !(await confirmAction({
                title: 'Muat contoh formulir checklist?',
                description: 'Baris saat ini akan ditimpa.',
                confirmLabel: 'Muat',
                destructive: true,
            }))
        ) {
            return;
        }

        let counter = 1;
        setItems(sample_items.map((it) => ({ ...it, _key: counter++ })));
        setDirty(true);
    };

    const handleSave = () => {
        if (!can_write) {
            return;
        }

        setSaving(true);
        router.post(
            k3PengusahaanInspeksiTempatKerja.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                no_dokumen: noDokumen,
                revisi,
                tanggal_dokumen: tanggalDokumen,
                tanggal_inspeksi: tanggalInspeksi,
                departemen,
                lokasi,
                tim_inspektur: timInspektur,
                ketua_tim: ketuaTim,
                inspektur,
                catatan,
                items: items.map((it, idx) => ({
                    id: it.id,
                    category: it.category,
                    no_urut: it.no_urut,
                    item: it.item,
                    status: it.status,
                    comment: it.comment,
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
                        Object.values(err)[0] || 'Gagal menyimpan data.';
                    toast.error(msg);
                },
            },
        );
    };

    if (compact) {
        return (
            <>
                <Head title={`Inspeksi Tempat Kerja - ${unit.name}`} />
                <style>{PRINT_CSS}</style>
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 print:hidden ${can_write ? 'pb-24' : 'pb-16'}`}
                >
                    <K3MobileHeader
                        title="Inspeksi Tempat Kerja"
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
                    {can_write && (
                        <ProjectPullButton
                            onPull={applyPull}
                            dirty={dirty || has_saved}
                            className="w-full justify-center"
                        />
                    )}

                    {can_write && (
                        <K3MobileActionRow>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setAllStatus('Y')}
                                className="gap-1.5 text-emerald-700 dark:text-emerald-400"
                            >
                                <CheckCircle2 className="size-3.5" />
                                Semua Y (Baik)
                            </Button>
                            {sample_items.length > 0 && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={loadSampleItems}
                                    className="gap-1.5"
                                >
                                    <Sparkles className="size-3.5 text-amber-500" />
                                    Muat Contoh
                                </Button>
                            )}
                        </K3MobileActionRow>
                    )}

                    <div className="flex flex-col gap-4">
                        {Object.entries(groupedItems).map(
                            ([category, catItems]) => (
                                <div
                                    key={category}
                                    className="flex flex-col gap-2"
                                >
                                    <p className="text-[12px] font-semibold tracking-wide text-muted-foreground uppercase">
                                        {category}
                                    </p>
                                    <div className="flex flex-col gap-2">
                                        {catItems.map((it) => (
                                            <div
                                                key={it._key}
                                                className="list-rise flex flex-col gap-2.5 rounded-xl border border-border bg-card p-3"
                                            >
                                                <div className="text-[13px] leading-snug font-medium text-foreground">
                                                    {it.no_urut}. {it.item}
                                                </div>
                                                <div className="grid grid-cols-2 gap-2">
                                                    <Select
                                                        value={
                                                            it.status ?? 'unset'
                                                        }
                                                        onValueChange={(v) => {
                                                            if (v === 'unset') {
                                                                setItems(
                                                                    (prev) =>
                                                                        prev.map(
                                                                            (
                                                                                row,
                                                                            ) =>
                                                                                row._key ===
                                                                                it._key
                                                                                    ? {
                                                                                          ...row,
                                                                                          status: null,
                                                                                      }
                                                                                    : row,
                                                                        ),
                                                                );
                                                                setDirty(true);
                                                            } else {
                                                                updateItemStatus(
                                                                    it._key,
                                                                    v as
                                                                        | 'Y'
                                                                        | 'N'
                                                                        | 'NA',
                                                                );
                                                            }
                                                        }}
                                                        disabled={!can_write}
                                                    >
                                                        <SelectTrigger className="h-9 text-xs">
                                                            <SelectValue placeholder="Pilih Status" />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="unset">
                                                                — Pilih —
                                                            </SelectItem>
                                                            <SelectItem value="Y">
                                                                Y — Baik /
                                                                Sesuai
                                                            </SelectItem>
                                                            <SelectItem value="N">
                                                                N — Tidak Baik
                                                            </SelectItem>
                                                            <SelectItem value="NA">
                                                                NA — Tidak
                                                                Relevan
                                                            </SelectItem>
                                                        </SelectContent>
                                                    </Select>
                                                    <Input
                                                        value={it.comment ?? ''}
                                                        onChange={(e) =>
                                                            updateItemComment(
                                                                it._key,
                                                                e.target.value,
                                                            )
                                                        }
                                                        placeholder="Komentar / Tindak lanjut…"
                                                        disabled={!can_write}
                                                        className="h-9 text-xs"
                                                    />
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ),
                        )}
                    </div>

                    <K3MobileMetaAccordion
                        title="Info Dokumen & Tim Inspeksi"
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
                        extra={
                            <>
                                <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                                    Tgl Inspeksi
                                    <Input
                                        value={tanggalInspeksi}
                                        onChange={(e) => {
                                            setTanggalInspeksi(e.target.value);
                                            setDirty(true);
                                        }}
                                        disabled={!can_write}
                                        className="h-9 text-xs"
                                    />
                                </label>
                                <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                                    Departemen
                                    <Input
                                        value={departemen}
                                        onChange={(e) => {
                                            setDepartemen(e.target.value);
                                            setDirty(true);
                                        }}
                                        disabled={!can_write}
                                        className="h-9 text-xs"
                                    />
                                </label>
                                <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                                    Lokasi
                                    <Input
                                        value={lokasi}
                                        onChange={(e) => {
                                            setLokasi(e.target.value);
                                            setDirty(true);
                                        }}
                                        disabled={!can_write}
                                        className="h-9 text-xs"
                                    />
                                </label>
                                <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                                    Tim Inspektur
                                    <Input
                                        value={timInspektur}
                                        onChange={(e) => {
                                            setTimInspektur(e.target.value);
                                            setDirty(true);
                                        }}
                                        disabled={!can_write}
                                        className="h-9 text-xs"
                                    />
                                </label>
                                <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                                    Ketua Tim
                                    <Input
                                        value={ketuaTim}
                                        onChange={(e) => {
                                            setKetuaTim(e.target.value);
                                            setDirty(true);
                                        }}
                                        disabled={!can_write}
                                        className="h-9 text-xs"
                                    />
                                </label>
                                <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                                    Inspektur
                                    <Input
                                        value={inspektur}
                                        onChange={(e) => {
                                            setInspektur(e.target.value);
                                            setDirty(true);
                                        }}
                                        disabled={!can_write}
                                        className="h-9 text-xs"
                                    />
                                </label>
                            </>
                        }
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
                                placeholder="Catatan inspeksi tempat kerja…"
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
        <div className="space-y-6 p-4 sm:p-6 lg:p-8">
            <style>{PRINT_CSS}</style>
            <Head title={`Inspeksi Tempat Kerja - ${unit.name}`} />

            {/* TOP BAR */}
            <div className="no-print flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex items-center gap-3">
                    <Button
                        variant="outline"
                        size="icon"
                        className="size-9 shrink-0"
                        onClick={() =>
                            router.get(k3Pengusahaan.index('input').url)
                        }
                    >
                        <ArrowLeft className="size-4" />
                    </Button>
                    <div>
                        <div className="flex items-center gap-2">
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Inspeksi Tempat Kerja
                            </h1>
                            <Badge
                                variant={has_saved ? 'default' : 'outline'}
                                className={
                                    has_saved
                                        ? 'bg-emerald-600'
                                        : 'border-amber-500 text-amber-600'
                                }
                            >
                                {has_saved ? 'Tersimpan' : 'Draft'}
                            </Badge>
                            {dirty && (
                                <Badge variant="secondary">
                                    Belum Disimpan
                                </Badge>
                            )}
                        </div>
                        <p className="text-xs text-muted-foreground sm:text-sm">
                            Formulir Checklist Inspeksi Tempat Kerja dan
                            Fasilitas (SMT-FM-AK3-12-01).
                        </p>
                    </div>
                </div>
            </div>

            {/* FILTER BAR */}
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
                                k3PengusahaanPdf('inspeksi-tempat-kerja', {
                                    query: {
                                        unit_id: filters.unit_id,
                                        month: filters.month,
                                        year: filters.year,
                                    },
                                }).url
                            }
                            name="Inspeksi Tempat Kerja"
                            dirty={dirty}
                        >
                            {can_write && (
                                <ProjectPullButton
                                    size="default"
                                    onPull={applyPull}
                                    dirty={dirty || has_saved}
                                />
                            )}
                            {can_write && (
                                <Button
                                    onClick={handleSave}
                                    disabled={saving}
                                    className="gap-1.5 font-semibold"
                                >
                                    <Save className="size-4" />{' '}
                                    {saving ? 'Menyimpan...' : 'Simpan'}
                                </Button>
                            )}
                        </ExportActions>
                    </div>

                    <div className="flex flex-wrap items-center gap-2.5">
                        <div className="flex items-center gap-1.5 rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground">
                            <Building2 className="size-3.5 text-muted-foreground" />
                            <span>Total Item: {stats.total}</span>
                        </div>
                        <div className="flex items-center gap-1.5 rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground">
                            <CheckCircle2 className="size-3.5 text-muted-foreground" />
                            <span>Y (Sesuai): {stats.yCount}</span>
                        </div>
                        <div className="flex items-center gap-1.5 rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-red-700 dark:text-red-400">
                            <XCircle className="size-3.5 text-muted-foreground" />
                            <span>N (Tidak Sesuai): {stats.nCount}</span>
                        </div>
                        <div className="flex items-center gap-1.5 rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground">
                            <RotateCcw className="size-3.5 text-muted-foreground" />
                            <span>
                                NA: {stats.naCount} / Belum Diisi:{' '}
                                {stats.unsetCount}
                            </span>
                        </div>
                    </div>

                    {can_write && (
                        <div className="flex flex-wrap items-center gap-2 border-t pt-3">
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => setAllStatus('Y')}
                                className="gap-1.5 text-xs font-medium"
                            >
                                <Sparkles className="size-3.5 text-emerald-500" />{' '}
                                Setel Semua Ya (Y)
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => setAllStatus(null)}
                                className="gap-1.5 text-xs font-medium"
                            >
                                <RotateCcw className="size-3.5" /> Reset Pilihan
                            </Button>
                            {sample_items.length > 0 && (
                                <Button
                                    variant="secondary"
                                    size="sm"
                                    onClick={loadSampleItems}
                                    className="gap-1.5 text-xs font-medium"
                                >
                                    <Sparkles className="size-3.5 text-amber-500" />{' '}
                                    Muat Contoh Dokumen
                                </Button>
                            )}
                        </div>
                    )}
                </div>
            </Card>

            {/* PRINT CONTAINER */}
            <div className="print-container rounded-lg border border-border bg-card p-4 text-card-foreground shadow-xs sm:p-6">
                <div className="relative rounded border-2 border-black p-3 dark:border-border">
                    <div className="absolute top-3 left-3 flex items-center">
                        <img
                            src="/logo/sidebar-logo.png"
                            alt="PLN"
                            className="max-h-12 object-contain"
                            onError={(e) => {
                                (e.target as HTMLElement).style.display =
                                    'none';
                            }}
                        />
                    </div>
                    <div className="absolute top-3 right-3 flex items-center">
                        <img
                            src="/logo/k3.png"
                            alt="K3"
                            className="max-h-12 object-contain"
                            onError={(e) => {
                                (e.target as HTMLElement).style.display =
                                    'none';
                            }}
                        />
                    </div>
                    <div className="px-16 text-center">
                        <div className="text-xs font-black tracking-wide text-foreground sm:text-sm">
                            PT. PLN NUSANTARA POWER
                        </div>
                        <div className="text-[11px] font-bold tracking-wider text-foreground sm:text-xs">
                            UNIT PEMBANGKITAN KENDARI
                        </div>
                        <div className="text-[10px] font-semibold text-foreground uppercase sm:text-[11px]">
                            UNIT LAYANAN {unit.name}
                        </div>
                    </div>
                </div>

                <div className="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-[1fr_260px] sm:items-stretch">
                    <div className="flex items-center justify-center border-2 border-black p-2.5 text-center dark:border-border">
                        <h2 className="text-xs font-black tracking-wide text-foreground uppercase sm:text-sm">
                            FORMULIR CHECKLIST INSPEKSI TEMPAT KERJA DAN
                            FASILITAS
                        </h2>
                    </div>
                    <div className="border-2 border-black text-[10px] sm:text-[11px] dark:border-border">
                        <div className="grid grid-cols-[85px_1fr] border-b border-black dark:border-border">
                            <div className="border-r border-black p-1 font-bold dark:border-border">
                                No. Dokumen
                            </div>
                            <div className="p-1 font-semibold">
                                {can_write ? (
                                    <input
                                        type="text"
                                        value={noDokumen}
                                        onChange={(e) => {
                                            setNoDokumen(e.target.value);
                                            setDirty(true);
                                        }}
                                        className="w-full bg-transparent font-semibold focus:outline-none"
                                    />
                                ) : (
                                    noDokumen
                                )}
                            </div>
                        </div>
                        <div className="grid grid-cols-[85px_1fr] border-b border-black dark:border-border">
                            <div className="border-r border-black p-1 font-bold dark:border-border">
                                Revisi
                            </div>
                            <div className="p-1 font-semibold">
                                {can_write ? (
                                    <input
                                        type="text"
                                        value={revisi}
                                        onChange={(e) => {
                                            setRevisi(e.target.value);
                                            setDirty(true);
                                        }}
                                        className="w-full bg-transparent font-semibold focus:outline-none"
                                    />
                                ) : (
                                    revisi
                                )}
                            </div>
                        </div>
                        <div className="grid grid-cols-[85px_1fr]">
                            <div className="border-r border-black p-1 font-bold dark:border-border">
                                Tanggal
                            </div>
                            <div className="p-1 font-semibold">
                                {can_write ? (
                                    <input
                                        type="text"
                                        value={tanggalDokumen}
                                        onChange={(e) => {
                                            setTanggalDokumen(e.target.value);
                                            setDirty(true);
                                        }}
                                        className="w-full bg-transparent font-semibold focus:outline-none"
                                    />
                                ) : (
                                    tanggalDokumen
                                )}
                            </div>
                        </div>
                    </div>
                </div>

                {/* Inspection Info section */}
                <div className="mt-3 mb-3 grid grid-cols-1 gap-4 border border-black p-2 text-[10px] font-semibold sm:grid-cols-2 sm:text-[11px] dark:border-border">
                    <div className="space-y-1">
                        <div className="flex">
                            <div className="w-24">TANGGAL</div>
                            <div className="flex min-w-0 flex-1 gap-1">
                                :{' '}
                                {can_write ? (
                                    <input
                                        type="text"
                                        value={tanggalInspeksi}
                                        onChange={(e) => {
                                            setTanggalInspeksi(e.target.value);
                                            setDirty(true);
                                        }}
                                        className="bg-transparent focus:outline-none"
                                        placeholder="..."
                                    />
                                ) : (
                                    tanggalInspeksi
                                )}
                            </div>
                        </div>
                        <div className="flex">
                            <div className="w-24">DEPARTEMEN</div>
                            <div className="flex min-w-0 flex-1 gap-1">
                                :{' '}
                                {can_write ? (
                                    <input
                                        type="text"
                                        value={departemen}
                                        onChange={(e) => {
                                            setDepartemen(e.target.value);
                                            setDirty(true);
                                        }}
                                        className="w-full min-w-0 bg-transparent focus:outline-none sm:w-48"
                                        placeholder="..."
                                    />
                                ) : (
                                    departemen
                                )}
                            </div>
                        </div>
                        <div className="flex">
                            <div className="w-24">LOKASI</div>
                            <div className="flex min-w-0 flex-1 gap-1">
                                :{' '}
                                {can_write ? (
                                    <input
                                        type="text"
                                        value={lokasi}
                                        onChange={(e) => {
                                            setLokasi(e.target.value);
                                            setDirty(true);
                                        }}
                                        className="w-full min-w-0 bg-transparent focus:outline-none sm:w-48"
                                        placeholder="..."
                                    />
                                ) : (
                                    lokasi
                                )}
                            </div>
                        </div>
                    </div>
                    <div className="space-y-1">
                        <div className="flex">
                            <div className="w-32">TIM INSPEKTUR</div>
                            <div className="flex min-w-0 flex-1 gap-1">
                                :{' '}
                                {can_write ? (
                                    <input
                                        type="text"
                                        value={timInspektur}
                                        onChange={(e) => {
                                            setTimInspektur(e.target.value);
                                            setDirty(true);
                                        }}
                                        className="w-full min-w-0 bg-transparent focus:outline-none sm:w-48"
                                        placeholder="..."
                                    />
                                ) : (
                                    timInspektur
                                )}
                            </div>
                        </div>
                        <div className="flex">
                            <div className="w-32">KETUA TIM</div>
                            <div className="flex min-w-0 flex-1 gap-1">
                                :{' '}
                                {can_write ? (
                                    <input
                                        type="text"
                                        value={ketuaTim}
                                        onChange={(e) => {
                                            setKetuaTim(e.target.value);
                                            setDirty(true);
                                        }}
                                        className="w-full min-w-0 bg-transparent focus:outline-none sm:w-48"
                                        placeholder="..."
                                    />
                                ) : (
                                    ketuaTim
                                )}
                            </div>
                        </div>
                        <div className="flex">
                            <div className="w-32">INSPEKTUR</div>
                            <div className="flex min-w-0 flex-1 gap-1">
                                :{' '}
                                {can_write ? (
                                    <input
                                        type="text"
                                        value={inspektur}
                                        onChange={(e) => {
                                            setInspektur(e.target.value);
                                            setDirty(true);
                                        }}
                                        className="w-full min-w-0 bg-transparent focus:outline-none sm:w-48"
                                        placeholder="..."
                                    />
                                ) : (
                                    inspektur
                                )}
                            </div>
                        </div>
                    </div>
                </div>

                <div className="overflow-x-auto">
                    <table className="excel-sheet inspeksi-table w-full border-collapse border-2 border-black text-[10px] sm:text-[11px] dark:border-border">
                        <thead>
                            <tr className="bg-muted/40 font-bold text-foreground uppercase">
                                <th className="w-10 border border-black px-1.5 py-1 text-center dark:border-border">
                                    NO
                                </th>
                                <th className="border border-black px-2 py-1 text-left dark:border-border">
                                    ITEM
                                </th>
                                <th className="w-8 border border-black px-1 py-1 text-center dark:border-border">
                                    Y
                                </th>
                                <th className="w-8 border border-black px-1 py-1 text-center dark:border-border">
                                    N
                                </th>
                                <th className="w-8 border border-black px-1 py-1 text-center dark:border-border">
                                    NA
                                </th>
                                <th className="w-48 border border-black px-2 py-1 text-center dark:border-border">
                                    COMMENT
                                </th>
                                {can_write && (
                                    <th className="no-print w-10 border border-black px-1 py-1 text-center dark:border-border">
                                        AKSI
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody>
                            {Object.entries(groupedItems).map(
                                ([category, catItems]) => (
                                    <React.Fragment key={category}>
                                        <tr className="bg-muted/20 font-bold">
                                            <td
                                                colSpan={can_write ? 7 : 6}
                                                className="border border-black px-2 py-1.5 dark:border-border"
                                            >
                                                {category}
                                            </td>
                                        </tr>
                                        {catItems.map((it, idx) => (
                                            <tr key={it._key}>
                                                <td className="border border-black px-1.5 py-1 text-center align-top dark:border-border">
                                                    {idx + 1}
                                                </td>
                                                <td className="border border-black px-2 py-1 align-top dark:border-border">
                                                    {it.item}
                                                </td>
                                                {['Y', 'N', 'NA'].map(
                                                    (status) => (
                                                        <td
                                                            key={status}
                                                            className={`border border-black px-1 py-1 text-center align-middle dark:border-border ${can_write ? 'cursor-pointer hover:bg-muted/30' : ''}`}
                                                            onClick={() =>
                                                                updateItemStatus(
                                                                    it._key,
                                                                    status as
                                                                        | 'Y'
                                                                        | 'N'
                                                                        | 'NA',
                                                                )
                                                            }
                                                        >
                                                            {it.status ===
                                                            status
                                                                ? can_write
                                                                    ? '●'
                                                                    : 'x'
                                                                : can_write
                                                                  ? '○'
                                                                  : ''}
                                                        </td>
                                                    ),
                                                )}
                                                <td className="border border-black px-1.5 py-1 align-top dark:border-border">
                                                    {can_write ? (
                                                        <textarea
                                                            rows={1}
                                                            value={
                                                                it.comment || ''
                                                            }
                                                            onChange={(e) =>
                                                                updateItemComment(
                                                                    it._key,
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="w-full resize-none bg-transparent focus:bg-background focus:outline-none"
                                                        />
                                                    ) : (
                                                        it.comment
                                                    )}
                                                </td>
                                                {can_write && (
                                                    <td className="no-print border border-black px-1 py-1 text-center align-middle dark:border-border">
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            onClick={() =>
                                                                clearItem(
                                                                    it._key,
                                                                )
                                                            }
                                                            className="size-6 text-muted-foreground hover:text-destructive"
                                                            title="Hapus isian baris"
                                                        >
                                                            <Trash2 className="size-3.5" />
                                                        </Button>
                                                    </td>
                                                )}
                                            </tr>
                                        ))}
                                    </React.Fragment>
                                ),
                            )}
                        </tbody>
                    </table>
                </div>

                <div className="mt-4 border border-black p-3 text-[10px] sm:text-[11px] dark:border-border">
                    <div className="mb-1 font-bold text-foreground uppercase">
                        Catatan :
                    </div>
                    {can_write ? (
                        <textarea
                            rows={3}
                            value={catatan}
                            onChange={(e) => {
                                setCatatan(e.target.value);
                                setDirty(true);
                            }}
                            className="w-full resize-none bg-transparent focus:outline-none"
                        />
                    ) : (
                        <div className="whitespace-pre-wrap">
                            {catatan || '-'}
                        </div>
                    )}
                </div>

                <div className="mt-6 grid grid-cols-2 gap-8 text-center text-[10px] sm:text-[11px]">
                    <div>
                        <div className="text-muted-foreground">Mengetahui,</div>
                        <div className="font-bold text-foreground">
                            Ketua Tim
                        </div>
                        <div className="h-16" />
                        <div className="inline-block min-w-[150px] border-b border-dashed border-black pb-1 font-bold text-foreground">
                            {ketuaTim ||
                                '( ........................................ )'}
                        </div>
                    </div>
                    <div>
                        <div className="text-muted-foreground">
                            Kendari, {monthName} {filters.year}
                        </div>
                        <div className="font-bold text-foreground">
                            Inspektur
                        </div>
                        <div className="h-16" />
                        <div className="inline-block min-w-[150px] border-b border-dashed border-black pb-1 font-bold text-foreground">
                            {inspektur ||
                                '( ........................................ )'}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
