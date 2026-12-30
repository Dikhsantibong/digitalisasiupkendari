import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    FileDown,
    FileSpreadsheet,
    List,
    Plus,
    QrCode,
    RotateCcw,
    Save,
    Ship,
    Table2,
    Truck,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import PenerimaanBbmController from '@/actions/App/Http/Controllers/FuelFacility/PenerimaanBbmController';
import { ConfirmDeleteDialog } from '@/components/confirm-delete-dialog';
import { EmptyState } from '@/components/empty-state';
import {
    createBlankReceipt,
    PenerimaanBbmForm,
} from '@/components/fuel-facility/penerimaan-bbm-form';
import type {
    PenerimaanBbmRecord,
    TransportMode,
} from '@/components/fuel-facility/penerimaan-bbm-form';
import { RekapPenerimaanBbmSheet } from '@/components/fuel-facility/rekap-penerimaan-bbm-sheet';
import type { RekapPenerimaanData } from '@/components/fuel-facility/rekap-penerimaan-bbm-sheet';
import { MobileRecordList } from '@/components/mobile/record-list';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    useCompactLayout,
    useSimplifiedMobileInput,
} from '@/hooks/use-mobile-module';
import { usePermissions } from '@/hooks/use-permissions';
import { downloadPenerimaanBbmExcel } from '@/lib/fuel-facility-penerimaan-excel';
import { downloadRekapPenerimaanBbmExcel } from '@/lib/fuel-facility-rekap-excel';
import { dashboard } from '@/routes';
import fuelFacilityInput from '@/routes/fuel-facility/input';
import fuelFacilityPenerimaanBbm from '@/routes/fuel-facility/input/penerimaan-bbm';
import type { IdName } from '@/types';

type ModeOption = {
    value: TransportMode;
    label: string;
    short_label: string;
    form_title: string;
    default_doc_no: string;
};

type Props = {
    filters: {
        unit_id: number;
        month: number;
        year: number;
        mode: 'all' | TransportMode;
        date_from: string | null;
        date_to: string | null;
        sort: 'asc' | 'desc';
        tab: 'daftar' | 'rekap';
        edit: number | null;
    };
    receipts: PenerimaanBbmRecord[];
    rekap: RekapPenerimaanData;
    summary: {
        total: number;
        mobil: number;
        kapal: number;
    };
    options: {
        units: IdName[];
        years: number[];
        tanks: string[];
        modes: ModeOption[];
    };
    defaults: {
        petugas_penerima: string;
        lokasi_ttd: string;
    };
    can_write: boolean;
};

export default function FuelFacilityPenerimaanBbmPage({
    filters,
    receipts,
    rekap,
    summary,
    options,
    defaults,
    can_write,
}: Props) {
    const compact = useCompactLayout();
    const simplifiedMobile = useSimplifiedMobileInput();
    const { permissions, isSuperAdmin } = usePermissions();
    const isReadOnly = !isSuperAdmin && permissions.includes('portal.readonly');
    const canEdit = can_write && !isReadOnly;

    const initialEditing =
        filters.edit !== null
            ? (receipts.find((r) => r.id === filters.edit) ?? null)
            : null;

    const [activeTab, setActiveTab] = useState<'daftar' | 'rekap'>(filters.tab);
    const [draft, setDraft] = useState<PenerimaanBbmRecord | null>(
        initialEditing,
    );
    const [syncedEditId, setSyncedEditId] = useState<number | null>(
        filters.edit,
    );
    const [syncedTab, setSyncedTab] = useState<'daftar' | 'rekap'>(filters.tab);
    const [syncedReceipts, setSyncedReceipts] =
        useState<PenerimaanBbmRecord[]>(receipts);
    const [saving, setSaving] = useState(false);
    const [exporting, setExporting] = useState<
        number | 'draft' | 'rekap' | null
    >(null);
    const [errors, setErrors] = useState<Record<string, string>>({});

    if (
        syncedEditId !== filters.edit ||
        syncedTab !== filters.tab ||
        syncedReceipts !== receipts
    ) {
        setSyncedEditId(filters.edit);
        setSyncedTab(filters.tab);
        setSyncedReceipts(receipts);
        setActiveTab(filters.tab);

        if (filters.edit !== null) {
            setDraft(receipts.find((r) => r.id === filters.edit) ?? null);
        } else if (draft?.id) {
            const refreshed = receipts.find((r) => r.id === draft.id) ?? null;

            if (refreshed) {
                setDraft(refreshed);
            }
        }
    }

    const activeUnit =
        options.units.find((u) => u.id === filters.unit_id) ?? options.units[0];

    const visit = (
        patch: Partial<Omit<Props['filters'], 'edit'>> & {
            edit?: number | null;
        },
    ) => {
        const nextTab = patch.tab ?? activeTab;
        const changingMonthOrYear =
            (patch.month !== undefined && patch.month !== filters.month) ||
            (patch.year !== undefined && patch.year !== filters.year);
        const nextDateFrom =
            'date_from' in patch
                ? patch.date_from
                : changingMonthOrYear
                  ? null
                  : filters.date_from;
        const nextDateTo =
            'date_to' in patch
                ? patch.date_to
                : changingMonthOrYear
                  ? null
                  : filters.date_to;
        const nextSort = patch.sort ?? filters.sort;
        const next: Record<string, string | number> = {
            unit_id: patch.unit_id ?? filters.unit_id,
            month: patch.month ?? filters.month,
            year: patch.year ?? filters.year,
            mode: patch.mode ?? filters.mode,
            sort: nextSort,
            ...(nextDateFrom ? { date_from: nextDateFrom } : {}),
            ...(nextDateTo ? { date_to: nextDateTo } : {}),
            ...(nextTab === 'rekap' ? { tab: 'rekap' } : {}),
            ...(patch.edit ? { edit: patch.edit } : {}),
        };
        router.get(fuelFacilityPenerimaanBbm.index().url, next, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const hasDateRange = Boolean(filters.date_from || filters.date_to);
    const hasCustomFilter =
        hasDateRange || filters.mode !== 'all' || filters.sort !== 'asc';

    const rekapPdfUrl = fuelFacilityPenerimaanBbm.rekapPdf.url({
        query: {
            unit_id: filters.unit_id,
            month: filters.month,
            year: filters.year,
            mode: filters.mode,
            sort: filters.sort,
            ...(filters.date_from ? { date_from: filters.date_from } : {}),
            ...(filters.date_to ? { date_to: filters.date_to } : {}),
        },
    });

    const todayIso = new Date().toISOString().slice(0, 10);

    const openNew = (mode: TransportMode) => {
        setErrors({});
        setDraft(
            createBlankReceipt(mode, filters.unit_id, defaults, todayIso),
        );
    };

    const openExisting = (record: PenerimaanBbmRecord) => {
        setErrors({});
        setDraft(record);
    };

    const closeEditor = () => {
        setErrors({});
        setDraft(null);

        if (filters.edit !== null) {
            visit({ edit: null });
        }
    };

    const handleSave = () => {
        if (!draft || !canEdit) {
            return;
        }

        setSaving(true);
        setErrors({});

        const payload = {
            unit_id: draft.unit_id,
            transport_mode: draft.transport_mode,
            tanggal: draft.tanggal,
            no_dokumen: draft.no_dokumen,
            revisi: draft.revisi,
            tanggal_dokumen: draft.tanggal_dokumen,
            halaman: draft.halaman,
            no_delivery_order: draft.no_delivery_order,
            kode_gudang: draft.kode_gudang,
            transportir: draft.transportir,
            volume_angkut: draft.volume_angkut,
            tanki_storage: draft.tanki_storage,
            keterlambatan: draft.keterlambatan,
            temperatur: draft.temperatur,
            density: draft.density,
            lokasi_ttd: draft.lokasi_ttd,
            tanggal_ttd: draft.tanggal_ttd,
            nama_transportir: draft.nama_transportir,
            nama_petugas_penerima: draft.nama_petugas_penerima,
            catatan: draft.catatan,
            details: draft.details,
        };

        const callbacks = {
            preserveScroll: true,
            onError: (err: Record<string, string>) => setErrors(err),
            onFinish: () => setSaving(false),
        };

        if (draft.id) {
            router.put(
                PenerimaanBbmController.update.url(draft.id),
                payload,
                callbacks,
            );
        } else {
            router.post(
                PenerimaanBbmController.store.url(),
                payload,
                callbacks,
            );
        }
    };

    const handleExcel = async (record: PenerimaanBbmRecord) => {
        const key = record.id ?? 'draft';
        setExporting(key);

        try {
            await downloadPenerimaanBbmExcel(
                record,
                activeUnit?.name ?? 'Unit',
            );
        } catch {
            toast.error('Gagal membuat file Excel.');
        } finally {
            setExporting(null);
        }
    };

    const handleRekapExcel = async () => {
        setExporting('rekap');

        try {
            const filterSuffix = hasDateRange
                ? `${filters.date_from ?? 'awal'}_sd_${filters.date_to ?? 'akhir'}`
                : undefined;
            await downloadRekapPenerimaanBbmExcel(
                rekap,
                activeUnit?.name ?? 'Unit',
                filters.month,
                filters.year,
                filterSuffix,
            );
        } catch {
            toast.error('Gagal membuat file Excel Rekap BBM.');
        } finally {
            setExporting(null);
        }
    };

    if (draft !== null) {
        const isMobil = draft.transport_mode === 'mobil';

        return (
            <>
                <Head
                    title={
                        isMobil
                            ? 'Formulir Penerimaan BBM Via Mobil Transportir'
                            : 'Formulir Penerimaan BBM Via Kapal Pengangkut BBM'
                    }
                />
                <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border bg-card p-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={closeEditor}
                                className="gap-1.5"
                            >
                                <ArrowLeft className="size-4" />
                                Kembali ke Daftar
                            </Button>
                            <StatusBadge tone={isMobil ? 'info' : 'warning'}>
                                {isMobil
                                    ? 'Via Mobil Transportir'
                                    : 'Via Kapal Pengangkut BBM'}
                            </StatusBadge>
                            {draft.id && (
                                <StatusBadge tone="success">
                                    <QrCode className="mr-1 size-3" />
                                    TTD Barcode Aktif
                                </StatusBadge>
                            )}
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            {draft.id && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    asChild
                                >
                                    <a
                                        href={fuelFacilityPenerimaanBbm.pdf.url(
                                            draft.id,
                                        )}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="gap-1.5"
                                    >
                                        <FileDown className="size-4" />
                                        PDF
                                    </a>
                                </Button>
                            )}
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={exporting !== null}
                                onClick={() => handleExcel(draft)}
                                className="gap-1.5"
                            >
                                <FileSpreadsheet className="size-4" />
                                {exporting !== null ? 'Menyiapkan…' : 'Excel'}
                            </Button>
                            {canEdit && (
                                <Button
                                    type="button"
                                    size="sm"
                                    disabled={saving}
                                    onClick={handleSave}
                                    className="gap-1.5"
                                >
                                    <Save className="size-4" />
                                    {saving ? 'Menyimpan…' : 'Simpan Formulir'}
                                </Button>
                            )}
                        </div>
                    </div>

                    <PenerimaanBbmForm
                        value={draft}
                        onChange={setDraft}
                        onSubmit={handleSave}
                        saving={saving}
                        canWrite={canEdit}
                        tanks={options.tanks}
                        errors={errors}
                    />
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Fuel Facility — Input Penerimaan BBM" />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Input Penerimaan BBM"
                    description="Formulir penerimaan bahan bakar minyak Via Mobil Transportir dan Via Kapal Pengangkut BBM dilengkapi TTD Barcode Petugas Penerima."
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            {!compact && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={fuelFacilityInput.index().url}>
                                        <ArrowLeft className="size-4" />
                                        Input Project
                                    </Link>
                                </Button>
                            )}
                            {canEdit && (
                                <>
                                    <Button
                                        type="button"
                                        size="sm"
                                        onClick={() => openNew('mobil')}
                                        className="gap-1.5"
                                    >
                                        <Truck className="size-4" />
                                        <Plus className="size-3.5" />
                                        Via Mobil
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        onClick={() => openNew('kapal')}
                                        className="gap-1.5"
                                    >
                                        <Ship className="size-4" />
                                        <Plus className="size-3.5" />
                                        Via Kapal
                                    </Button>
                                </>
                            )}
                        </div>
                    }
                />

                <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                    <OperasiSelect
                        label="Unit"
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
                    <div className="flex flex-col gap-1">
                        <span className="text-[11px] font-medium text-muted-foreground">
                            Moda Transportasi
                        </span>
                        <div className="flex flex-wrap gap-1.5">
                            {(
                                [
                                    ['all', 'Semua'],
                                    ['mobil', 'Via Mobil'],
                                    ['kapal', 'Via Kapal'],
                                ] as const
                            ).map(([key, label]) => (
                                <Button
                                    key={key}
                                    type="button"
                                    size="sm"
                                    variant={
                                        filters.mode === key
                                            ? 'default'
                                            : 'outline'
                                    }
                                    onClick={() => visit({ mode: key })}
                                >
                                    {label}
                                </Button>
                            ))}
                        </div>
                    </div>
                    <OperasiSelect
                        label="Urutan Waktu"
                        value={filters.sort}
                        onChange={(value) =>
                            visit({ sort: value === 'desc' ? 'desc' : 'asc' })
                        }
                        options={[
                            { value: 'asc', label: 'Terlama → Terbaru' },
                            { value: 'desc', label: 'Terbaru → Terlama' },
                        ]}
                    />
                    <div className="flex flex-col gap-1">
                        <label
                            htmlFor="ff-date-from"
                            className="text-[11px] font-medium text-muted-foreground"
                        >
                            Dari Tanggal
                        </label>
                        <Input
                            id="ff-date-from"
                            type="date"
                            value={filters.date_from ?? ''}
                            onChange={(event) =>
                                visit({
                                    date_from: event.target.value || null,
                                })
                            }
                            className="h-9 w-[150px] bg-background text-xs"
                        />
                    </div>
                    <div className="flex flex-col gap-1">
                        <label
                            htmlFor="ff-date-to"
                            className="text-[11px] font-medium text-muted-foreground"
                        >
                            Sampai Tanggal
                        </label>
                        <Input
                            id="ff-date-to"
                            type="date"
                            value={filters.date_to ?? ''}
                            onChange={(event) =>
                                visit({
                                    date_to: event.target.value || null,
                                })
                            }
                            className="h-9 w-[150px] bg-background text-xs"
                        />
                    </div>
                    {hasCustomFilter && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() =>
                                visit({
                                    mode: 'all',
                                    sort: 'asc',
                                    date_from: null,
                                    date_to: null,
                                })
                            }
                            className="h-9 gap-1.5 text-muted-foreground hover:text-foreground"
                        >
                            <RotateCcw className="size-3.5" />
                            Reset
                        </Button>
                    )}
                </div>

                {!simplifiedMobile && (
                    <div className="grid gap-3 sm:grid-cols-3">
                        <div className="rounded-md border border-border bg-card p-3">
                            <p className="text-xs text-muted-foreground">
                                {hasDateRange
                                    ? 'Total Formulir Periode Ini'
                                    : 'Total Formulir Bulan Ini'}
                            </p>
                            <p className="mt-1 text-xl font-semibold tabular-nums">
                                {summary.total}
                            </p>
                        </div>
                        <div className="rounded-md border border-border bg-card p-3">
                            <p className="text-xs text-muted-foreground">
                                Via Mobil Transportir
                            </p>
                            <p className="mt-1 text-xl font-semibold tabular-nums">
                                {summary.mobil}
                            </p>
                        </div>
                        <div className="rounded-md border border-border bg-card p-3">
                            <p className="text-xs text-muted-foreground">
                                Via Kapal Pengangkut BBM
                            </p>
                            <p className="mt-1 text-xl font-semibold tabular-nums">
                                {summary.kapal}
                            </p>
                        </div>
                    </div>
                )}

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant={
                                activeTab === 'daftar' ? 'default' : 'secondary'
                            }
                            onClick={() => setActiveTab('daftar')}
                            className="gap-1.5"
                        >
                            <List className="size-4" />
                            Daftar Formulir ({receipts.length})
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant={
                                activeTab === 'rekap' ? 'default' : 'secondary'
                            }
                            onClick={() => setActiveTab('rekap')}
                            className="gap-1.5"
                        >
                            <Table2 className="size-4" />
                            Rekap Penerimaan BBM ({rekap.rows.length})
                        </Button>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            asChild
                        >
                            <a
                                href={rekapPdfUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="gap-1.5"
                            >
                                <FileDown className="size-4" />
                                Unduh PDF
                            </a>
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={exporting === 'rekap'}
                            onClick={handleRekapExcel}
                            className="gap-1.5"
                        >
                            <FileSpreadsheet className="size-4" />
                            {exporting === 'rekap'
                                ? 'Menyiapkan…'
                                : 'Unduh Excel'}
                        </Button>
                    </div>
                </div>

                {activeTab === 'rekap' ? (
                    <div className="flex flex-col gap-3">
                        <div className="rounded-md border border-border bg-card px-3 py-2">
                            <p className="text-xs text-muted-foreground">
                                Terisi otomatis mengikuti filter &amp; urutan
                                waktu yang dipilih. Klik baris untuk membuka
                                formulir asalnya.
                            </p>
                        </div>

                        <RekapPenerimaanBbmSheet
                            rekap={rekap}
                            onSelectReceipt={(id) => {
                                const found = receipts.find((r) => r.id === id);

                                if (found) {
                                    openExisting(found);
                                }
                            }}
                        />
                    </div>
                ) : (
                    <div className="overflow-hidden rounded-md border border-border bg-card">
                    {receipts.length === 0 ? (
                        <EmptyState
                            title="Belum ada penerimaan BBM"
                            description="Tambahkan formulir penerimaan BBM Via Mobil Transportir atau Via Kapal Pengangkut BBM untuk periode terpilih."
                        />
                    ) : compact ? (
                        <div className="bg-muted/30 p-2">
                            <MobileRecordList
                                records={receipts.map((receipt) => ({
                                    key: receipt.id ?? receipt.tanggal,
                                    title:
                                        receipt.tanggal_display ??
                                        receipt.tanggal,
                                    badge: (
                                        <StatusBadge
                                            tone={
                                                receipt.transport_mode ===
                                                'mobil'
                                                    ? 'info'
                                                    : 'warning'
                                            }
                                        >
                                            {receipt.transport_mode === 'mobil'
                                                ? 'Via Mobil'
                                                : 'Via Kapal'}
                                        </StatusBadge>
                                    ),
                                    meta: [
                                        ['No. DO', receipt.no_delivery_order],
                                        [
                                            receipt.transport_mode === 'mobil'
                                                ? 'No. Pol / Transportir'
                                                : 'No. BL',
                                            receipt.transport_mode === 'mobil'
                                                ? receipt.details
                                                      .no_pol_transportir ||
                                                  receipt.transportir
                                                : receipt.details.no_bl,
                                        ],
                                        [
                                            receipt.transport_mode === 'mobil'
                                                ? 'Volume Angkut'
                                                : 'Isi Muatan',
                                            receipt.volume_angkut,
                                        ],
                                        [
                                            'Petugas Penerima',
                                            receipt.nama_petugas_penerima,
                                        ],
                                    ],
                                    onEdit: () => openExisting(receipt),
                                    editLabel: canEdit ? 'Buka' : 'Lihat',
                                    actions: canEdit && receipt.id && (
                                        <ConfirmDeleteDialog
                                            action={PenerimaanBbmController.destroy.form(
                                                receipt.id,
                                            )}
                                            title="Hapus formulir?"
                                            description="Data penerimaan BBM ini akan dihapus permanen."
                                        />
                                    ),
                                }))}
                            />
                        </div>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Tanggal</TableHead>
                                    <TableHead>Moda</TableHead>
                                    <TableHead>No. DO / No. BL</TableHead>
                                    <TableHead>
                                        Transportir / No. Pol
                                    </TableHead>
                                    <TableHead>Volume / Muatan</TableHead>
                                    <TableHead>Tangki / Gudang</TableHead>
                                    <TableHead>Petugas Penerima</TableHead>
                                    <TableHead className="text-right">
                                        Aksi
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {receipts.map((receipt) => {
                                    const isMobil =
                                        receipt.transport_mode === 'mobil';

                                    return (
                                        <TableRow key={receipt.id}>
                                            <TableCell className="whitespace-nowrap font-medium">
                                                {receipt.tanggal_display ??
                                                    receipt.tanggal}
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    tone={
                                                        isMobil
                                                            ? 'info'
                                                            : 'warning'
                                                    }
                                                >
                                                    {isMobil
                                                        ? 'Via Mobil'
                                                        : 'Via Kapal'}
                                                </StatusBadge>
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-col text-xs">
                                                    <span>
                                                        {receipt.no_delivery_order ||
                                                            '—'}
                                                    </span>
                                                    {!isMobil &&
                                                        receipt.details.no_bl && (
                                                            <span className="text-muted-foreground">
                                                                BL:{' '}
                                                                {
                                                                    receipt
                                                                        .details
                                                                        .no_bl
                                                                }
                                                            </span>
                                                        )}
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground">
                                                {isMobil
                                                    ? [
                                                          receipt.transportir,
                                                          receipt.details
                                                              .no_pol_transportir,
                                                      ]
                                                          .filter(Boolean)
                                                          .join(' · ') || '—'
                                                    : receipt.kode_gudang || '—'}
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                {receipt.volume_angkut || '—'}
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground">
                                                {receipt.tanki_storage ||
                                                    receipt.kode_gudang ||
                                                    '—'}
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                <div className="flex items-center gap-1.5">
                                                    <span>
                                                        {receipt.nama_petugas_penerima ||
                                                            '—'}
                                                    </span>
                                                    {receipt.petugas_verify_url && (
                                                        <a
                                                            href={
                                                                receipt.petugas_verify_url
                                                            }
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            title="TTD Barcode Petugas Penerima"
                                                            className="text-primary hover:opacity-80"
                                                        >
                                                            <QrCode className="size-3.5" />
                                                        </a>
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <div className="flex items-center justify-end gap-1.5">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            openExisting(
                                                                receipt,
                                                            )
                                                        }
                                                    >
                                                        {canEdit
                                                            ? 'Buka / Ubah'
                                                            : 'Lihat'}
                                                    </Button>
                                                    {receipt.id && (
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            asChild
                                                        >
                                                            <a
                                                                href={fuelFacilityPenerimaanBbm.pdf.url(
                                                                    receipt.id,
                                                                )}
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                aria-label="PDF"
                                                            >
                                                                <FileDown className="size-4" />
                                                            </a>
                                                        </Button>
                                                    )}
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        disabled={
                                                            exporting ===
                                                            receipt.id
                                                        }
                                                        onClick={() =>
                                                            handleExcel(receipt)
                                                        }
                                                        aria-label="Excel"
                                                    >
                                                        <FileSpreadsheet className="size-4" />
                                                    </Button>
                                                    {canEdit && receipt.id && (
                                                        <ConfirmDeleteDialog
                                                            action={PenerimaanBbmController.destroy.form(
                                                                receipt.id,
                                                            )}
                                                            title="Hapus formulir?"
                                                            description="Data penerimaan BBM ini akan dihapus permanen."
                                                        />
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    )}
                    </div>
                )}
            </div>
        </>
    );
}

FuelFacilityPenerimaanBbmPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        {
            title: 'Input Project Fuel Facility',
            href: fuelFacilityInput.index(),
        },
        {
            title: 'Input Penerimaan BBM',
            href: fuelFacilityPenerimaanBbm.index(),
        },
    ],
};
