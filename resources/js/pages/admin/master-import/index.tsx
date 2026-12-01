import { Head } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    Database,
    Download,
    FileSpreadsheet,
    Fuel,
    Gauge,
    Info,
    ShieldAlert,
    Upload,
    Users,
    XCircle,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    downloadMasterImportTemplate,
    parseMasterImportWorkbook,
} from '@/lib/master-import-excel';
import type {
    MasterImportReferences,
    MasterSheetKey,
    ParsedMasterWorkbook,
    UnitSnapshot,
} from '@/lib/master-import-excel';
import { jsonRequest, RequestError } from '@/lib/notifications';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import masterImport from '@/routes/admin/master-import';

type UnitOption = {
    id: number;
    code: string | null;
    name: string;
    service_unit: string | null;
    is_active: boolean;
};

type Props = {
    units: UnitOption[];
    references: MasterImportReferences;
};

type PreviewSheetSummary = {
    key: MasterSheetKey;
    label: string;
    incoming_count: number;
    existing_count: number;
    has_existing: boolean;
    is_filled: boolean;
    error_count: number;
    cascade_warning_count: number;
};

type PreviewError = {
    sheet: MasterSheetKey;
    sheet_label: string;
    row: number;
    column: string;
    message: string;
};

type PreviewResponse = {
    can_import: boolean;
    total_incoming: number;
    has_existing_conflicts: boolean;
    sheets: PreviewSheetSummary[];
    errors: PreviewError[];
    preview: {
        pegawai: Array<{
            row_number: number;
            nama: string;
            nip: string;
            jabatan: string;
            regu: string;
            leader_shift: string;
            aktif: string;
        }>;
        tangki_bbm: Array<{
            row_number: number;
            kode: string;
            nama: string;
            jenis_tangki: string;
            jenis_bbm: string;
            kelompok_bbm: string;
            kapasitas_liter: string;
            tangki_harian: string;
            urutan: string;
            aktif: string;
        }>;
        pelumas: Array<{
            row_number: number;
            kode: string;
            nama: string;
            satuan: string;
            urutan: string;
            aktif: string;
        }>;
        kwh_meter: Array<{
            row_number: number;
            nama: string;
            kategori: string;
            nama_mesin: string;
            urutan: string;
            aktif: string;
        }>;
    };
};

type ExecuteResult = {
    message: string;
    mode: 'merge' | 'replace';
    results: Record<
        MasterSheetKey,
        {
            deleted: number;
            created: number;
            updated: number;
            skipped: boolean;
        }
    >;
    snapshot: UnitSnapshot;
};

const SHEET_LABELS: Record<MasterSheetKey, string> = {
    pegawai: 'Master Pegawai',
    tangki_bbm: 'Tangki BBM',
    pelumas: 'Jenis Pelumas',
    kwh_meter: 'kWh Meter',
};

const SHEET_TABS: Array<{ key: MasterSheetKey; label: string }> = [
    { key: 'pegawai', label: 'Pegawai' },
    { key: 'tangki_bbm', label: 'Tangki BBM' },
    { key: 'pelumas', label: 'Jenis Pelumas' },
    { key: 'kwh_meter', label: 'kWh Meter' },
];

export default function MasterImportPage({ units, references }: Props) {
    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const unitRequestSeq = useRef(0);

    const [selectedUnitId, setSelectedUnitId] = useState<string>('');
    const [snapshot, setSnapshot] = useState<UnitSnapshot | null>(null);
    const [loadingUnit, setLoadingUnit] = useState(false);
    const [downloadingKind, setDownloadingKind] = useState<
        'blank' | 'existing' | null
    >(null);

    const [selectedFileName, setSelectedFileName] = useState<string | null>(
        null,
    );
    const [parsedWorkbook, setParsedWorkbook] =
        useState<ParsedMasterWorkbook | null>(null);
    const [parseError, setParseError] = useState<string | null>(null);
    const [previewing, setPreviewing] = useState(false);
    const [preview, setPreview] = useState<PreviewResponse | null>(null);
    const [activeTab, setActiveTab] = useState<MasterSheetKey>('pegawai');

    const [confirmOpen, setConfirmOpen] = useState(false);
    const [importMode, setImportMode] = useState<'merge' | 'replace'>('merge');
    const [executing, setExecuting] = useState(false);
    const [importResult, setImportResult] = useState<ExecuteResult | null>(
        null,
    );

    const handleUnitChange = async (nextUnitId: string) => {
        const seq = ++unitRequestSeq.current;
        setSelectedUnitId(nextUnitId);
        setSelectedFileName(null);
        setParsedWorkbook(null);
        setParseError(null);
        setPreview(null);
        setImportResult(null);

        if (nextUnitId === '') {
            setSnapshot(null);
            setLoadingUnit(false);

            return;
        }

        setLoadingUnit(true);

        try {
            const data = await jsonRequest<UnitSnapshot>(
                'GET',
                masterImport.unitData.url(Number(nextUnitId)),
            );

            if (unitRequestSeq.current === seq) {
                setSnapshot(data);
            }
        } catch {
            if (unitRequestSeq.current === seq) {
                setSnapshot(null);
                toast.error('Gagal memuat data master unit.');
            }
        } finally {
            if (unitRequestSeq.current === seq) {
                setLoadingUnit(false);
            }
        }
    };

    const handleDownload = async (includeExisting: boolean) => {
        if (!snapshot) {
            return;
        }

        setDownloadingKind(includeExisting ? 'existing' : 'blank');

        try {
            await downloadMasterImportTemplate(
                snapshot,
                references,
                includeExisting,
            );
            toast.success(
                includeExisting
                    ? `Template dengan data existing ${snapshot.unit.name} berhasil diunduh.`
                    : `Template kosong ${snapshot.unit.name} berhasil diunduh.`,
            );
        } catch {
            toast.error('Gagal membuat file template Excel.');
        } finally {
            setDownloadingKind(null);
        }
    };

    const handleFileChange = async (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        e.target.value = '';

        if (!file || !snapshot) {
            return;
        }

        setSelectedFileName(file.name);
        setParseError(null);
        setParsedWorkbook(null);
        setPreview(null);
        setImportResult(null);
        setPreviewing(true);

        try {
            const parsed = await parseMasterImportWorkbook(file);
            setParsedWorkbook(parsed);

            const res = await jsonRequest<PreviewResponse>(
                'POST',
                masterImport.preview.url(),
                {
                    unit_id: snapshot.unit.id,
                    sheets: parsed.sheets,
                },
            );

            setPreview(res);
            const firstFilled =
                res.sheets.find((s) => s.is_filled)?.key ?? 'pegawai';
            setActiveTab(firstFilled);
        } catch (err) {
            if (err instanceof RequestError) {
                setParseError(
                    `Server gagal memvalidasi file (HTTP ${err.status}). Periksa kembali format file Excel Anda.`,
                );
            } else if (err instanceof Error) {
                setParseError(err.message);
            } else {
                setParseError('File Excel tidak dapat dibaca.');
            }
        } finally {
            setPreviewing(false);
        }
    };

    const openConfirmDialog = () => {
        if (!preview || !preview.can_import) {
            return;
        }

        setImportMode('merge');
        setConfirmOpen(true);
    };

    const handleExecuteImport = async () => {
        if (!snapshot || !parsedWorkbook || !preview?.can_import) {
            return;
        }

        setExecuting(true);

        try {
            const res = await jsonRequest<ExecuteResult>(
                'POST',
                masterImport.execute.url(),
                {
                    unit_id: snapshot.unit.id,
                    mode: importMode,
                    sheets: parsedWorkbook.sheets,
                },
            );

            setConfirmOpen(false);
            setImportResult(res);
            setSnapshot(res.snapshot);
            setPreview(null);
            setParsedWorkbook(null);
            setSelectedFileName(null);
            toast.success(res.message);
        } catch (err) {
            const statusText =
                err instanceof RequestError ? ` (HTTP ${err.status})` : '';
            toast.error(`Gagal menyimpan data import${statusText}.`);
        } finally {
            setExecuting(false);
        }
    };

    const unitMismatch =
        parsedWorkbook !== null &&
        snapshot !== null &&
        parsedWorkbook.templateUnitId !== null &&
        parsedWorkbook.templateUnitId !== snapshot.unit.id;

    const conflictedSheets =
        preview?.sheets.filter((s) => s.is_filled && s.has_existing) ?? [];
    const totalCascadeWarnings = conflictedSheets.reduce(
        (sum, s) => sum + s.cascade_warning_count,
        0,
    );

    return (
        <>
            <Head title="Import Master Data Excel" />

            <div className="flex flex-col gap-5">
                <PageHeader
                    title="Import Master Data Excel (Per Unit)"
                    description="Unduh template Excel resmi untuk dibagikan ke admin pembangkit (Pegawai, Tangki BBM, Jenis Pelumas, dan kWh Meter), lalu unggah kembali untuk dimasukkan otomatis ke unit tertentu."
                />

                {/* Step 1: Select Unit & Download Template */}
                <Card className="border-border bg-card">
                    <CardHeader className="border-b border-border pb-4">
                        <div className="flex items-center gap-2">
                            <Badge variant="secondary">Langkah 1</Badge>
                            <CardTitle className="text-base">
                                Pilih Unit Pembangkit &amp; Unduh Template Excel
                            </CardTitle>
                        </div>
                        <CardDescription>
                            Template bersifat khusus untuk unit yang dipilih
                            (termasuk daftar mesin unit pada sheet kWh Meter).
                        </CardDescription>
                    </CardHeader>

                    <CardContent className="flex flex-col gap-4 pt-2">
                        <div className="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
                            <div className="flex w-full flex-col gap-1.5 md:max-w-md">
                                <span className="text-xs font-medium text-muted-foreground">
                                    Unit Pembangkit Tujuan
                                </span>
                                <Select
                                    value={selectedUnitId}
                                    onValueChange={handleUnitChange}
                                >
                                    <SelectTrigger className="w-full">
                                        <SelectValue placeholder="Pilih unit pembangkit..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {units.map((unit) => (
                                            <SelectItem
                                                key={unit.id}
                                                value={String(unit.id)}
                                            >
                                                {unit.name}
                                                {unit.code
                                                    ? ` (${unit.code})`
                                                    : ''}
                                                {unit.service_unit
                                                    ? ` — ${unit.service_unit}`
                                                    : ''}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <Button
                                    type="button"
                                    disabled={
                                        !snapshot ||
                                        loadingUnit ||
                                        downloadingKind !== null
                                    }
                                    onClick={() => handleDownload(false)}
                                >
                                    {downloadingKind === 'blank' ? (
                                        <Spinner />
                                    ) : (
                                        <Download className="size-4" />
                                    )}
                                    Unduh Template Kosong (.xlsx)
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={
                                        !snapshot ||
                                        loadingUnit ||
                                        downloadingKind !== null
                                    }
                                    onClick={() => handleDownload(true)}
                                >
                                    {downloadingKind === 'existing' ? (
                                        <Spinner />
                                    ) : (
                                        <FileSpreadsheet className="size-4" />
                                    )}
                                    Unduh Template + Data Existing (.xlsx)
                                </Button>
                            </div>
                        </div>

                        {loadingUnit && (
                            <div className="flex items-center gap-2 rounded-md border border-border bg-secondary px-3 py-2.5 text-[13px] text-secondary-foreground">
                                <Spinner />
                                Memuat ringkasan master data unit…
                            </div>
                        )}

                        {snapshot && !loadingUnit && (
                            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                <div className="flex items-center gap-3 rounded-md border border-border bg-secondary p-3">
                                    <div className="flex size-9 shrink-0 items-center justify-center rounded-md bg-card text-primary">
                                        <Users className="size-4" />
                                    </div>
                                    <div className="min-w-0">
                                        <p className="text-xs text-muted-foreground">
                                            Master Pegawai
                                        </p>
                                        <p className="text-lg font-semibold text-foreground">
                                            {snapshot.counts.pegawai} data
                                        </p>
                                    </div>
                                </div>

                                <div className="flex items-center gap-3 rounded-md border border-border bg-secondary p-3">
                                    <div className="flex size-9 shrink-0 items-center justify-center rounded-md bg-card text-primary">
                                        <Fuel className="size-4" />
                                    </div>
                                    <div className="min-w-0">
                                        <p className="text-xs text-muted-foreground">
                                            Tangki BBM
                                        </p>
                                        <p className="text-lg font-semibold text-foreground">
                                            {snapshot.counts.tangki_bbm} data
                                        </p>
                                    </div>
                                </div>

                                <div className="flex items-center gap-3 rounded-md border border-border bg-secondary p-3">
                                    <div className="flex size-9 shrink-0 items-center justify-center rounded-md bg-card text-primary">
                                        <Database className="size-4" />
                                    </div>
                                    <div className="min-w-0">
                                        <p className="text-xs text-muted-foreground">
                                            Jenis Pelumas
                                        </p>
                                        <p className="text-lg font-semibold text-foreground">
                                            {snapshot.counts.pelumas} data
                                        </p>
                                    </div>
                                </div>

                                <div className="flex items-center gap-3 rounded-md border border-border bg-secondary p-3">
                                    <div className="flex size-9 shrink-0 items-center justify-center rounded-md bg-card text-primary">
                                        <Gauge className="size-4" />
                                    </div>
                                    <div className="min-w-0">
                                        <p className="text-xs text-muted-foreground">
                                            kWh Meter
                                        </p>
                                        <p className="text-lg font-semibold text-foreground">
                                            {snapshot.counts.kwh_meter} data
                                        </p>
                                    </div>
                                </div>
                            </div>
                        )}

                        <div className="flex items-start gap-2.5 rounded-md border border-border bg-muted/60 px-3.5 py-2.5 text-xs leading-relaxed text-muted-foreground">
                            <Info className="mt-0.5 size-4 shrink-0 text-primary" />
                            <span>
                                File template mencakup 4 sheet data:{' '}
                                <strong className="text-foreground">
                                    PEGAWAI
                                </strong>
                                ,{' '}
                                <strong className="text-foreground">
                                    TANGKI_BBM
                                </strong>
                                ,{' '}
                                <strong className="text-foreground">
                                    PELUMAS
                                </strong>
                                , dan{' '}
                                <strong className="text-foreground">
                                    KWH_METER
                                </strong>{' '}
                                serta sheet{' '}
                                <strong className="text-foreground">
                                    PETUNJUK
                                </strong>{' '}
                                berisi peringatan keras agar admin unit tidak
                                mengubah struktur sheet atau header kolom.
                            </span>
                        </div>
                    </CardContent>
                </Card>

                {/* Step 2: Upload Workbook */}
                <Card className="border-border bg-card">
                    <CardHeader className="border-b border-border pb-4">
                        <div className="flex items-center gap-2">
                            <Badge variant="secondary">Langkah 2</Badge>
                            <CardTitle className="text-base">
                                Unggah File Excel yang Sudah Diisi
                            </CardTitle>
                        </div>
                        <CardDescription>
                            Sistem akan membaca, memvalidasi setiap baris, dan
                            mengecek apakah unit tujuan sudah memiliki data
                            sebelum menyimpan.
                        </CardDescription>
                    </CardHeader>

                    <CardContent className="flex flex-col gap-4 pt-2">
                        <input
                            ref={fileInputRef}
                            type="file"
                            accept=".xlsx"
                            className="hidden"
                            onChange={handleFileChange}
                        />

                        <div className="flex flex-col gap-3 rounded-md border border-dashed border-border bg-secondary/40 p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div className="flex items-center gap-3">
                                <div className="flex size-10 shrink-0 items-center justify-center rounded-md border border-border bg-card text-primary">
                                    <FileSpreadsheet className="size-5" />
                                </div>
                                <div className="min-w-0">
                                    <p className="truncate text-[13px] font-medium text-foreground">
                                        {selectedFileName ??
                                            'Belum ada file Excel (.xlsx) yang dipilih'}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {snapshot
                                            ? `Akan divalidasi untuk unit: ${snapshot.unit.name}`
                                            : 'Pilih Unit Pembangkit pada Langkah 1 terlebih dahulu.'}
                                    </p>
                                </div>
                            </div>

                            <Button
                                type="button"
                                variant="outline"
                                disabled={
                                    !snapshot || loadingUnit || previewing
                                }
                                onClick={() => fileInputRef.current?.click()}
                            >
                                {previewing ? (
                                    <Spinner />
                                ) : (
                                    <Upload className="size-4" />
                                )}
                                {selectedFileName
                                    ? 'Ganti File Excel'
                                    : 'Pilih File Excel (.xlsx)'}
                            </Button>
                        </div>

                        {parseError && (
                            <div
                                role="alert"
                                className="flex items-start gap-2.5 rounded-md border border-destructive/40 bg-destructive/10 px-3.5 py-3 text-[13px] text-destructive"
                            >
                                <XCircle className="mt-0.5 size-4 shrink-0" />
                                <span>{parseError}</span>
                            </div>
                        )}

                        {unitMismatch && (
                            <div
                                role="alert"
                                className="flex items-start gap-2.5 rounded-md border border-amber-300 bg-amber-50 px-3.5 py-3 text-[13px] text-amber-900"
                            >
                                <AlertTriangle className="mt-0.5 size-4 shrink-0 text-amber-700" />
                                <span>
                                    Perhatian: Template ini awalnya dibuat untuk
                                    unit{' '}
                                    <strong>
                                        {parsedWorkbook.templateUnitName ??
                                            parsedWorkbook.templateUnitCode}
                                    </strong>
                                    , namun unit tujuan yang sedang Anda pilih
                                    adalah <strong>{snapshot.unit.name}</strong>
                                    . Pastikan unit tujuan sudah benar sebelum
                                    melanjutkan import.
                                </span>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Post-import Result Summary */}
                {importResult && (
                    <Card className="border-emerald-300 bg-emerald-50/60">
                        <CardHeader className="pb-2">
                            <div className="flex items-center gap-2 text-emerald-800">
                                <CheckCircle2 className="size-5 shrink-0" />
                                <CardTitle className="text-base">
                                    {importResult.message}
                                </CardTitle>
                            </div>
                            <CardDescription className="text-emerald-800/80">
                                Mode:{' '}
                                {importResult.mode === 'replace'
                                    ? 'Hapus Data Lama & Ganti (khusus sheet terisi)'
                                    : 'Tambah & Perbarui Data'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                {(
                                    Object.keys(
                                        importResult.results,
                                    ) as MasterSheetKey[]
                                ).map((key) => {
                                    const res = importResult.results[key];

                                    return (
                                        <div
                                            key={key}
                                            className="rounded-md border border-emerald-200 bg-card p-3 text-xs"
                                        >
                                            <p className="font-semibold text-foreground">
                                                {SHEET_LABELS[key]}
                                            </p>
                                            {res.skipped ? (
                                                <p className="mt-1 text-muted-foreground">
                                                    Kosong — dilewati
                                                </p>
                                            ) : (
                                                <p className="mt-1 text-muted-foreground">
                                                    +{res.created} baru ·{' '}
                                                    {res.updated} diperbarui
                                                    {res.deleted > 0
                                                        ? ` · ${res.deleted} lama dihapus`
                                                        : ''}
                                                </p>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Step 3: Preview & Execute */}
                {preview && snapshot && (
                    <Card className="border-border bg-card">
                        <CardHeader className="border-b border-border pb-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="flex flex-col gap-1">
                                    <div className="flex items-center gap-2">
                                        <Badge variant="secondary">
                                            Langkah 3
                                        </Badge>
                                        <CardTitle className="text-base">
                                            Pratinjau &amp; Validasi Data —{' '}
                                            {snapshot.unit.name}
                                        </CardTitle>
                                    </div>
                                    <CardDescription>
                                        Total {preview.total_incoming} baris
                                        terbaca dari file Excel. Sheet kosong
                                        tidak akan mengubah data lama.
                                    </CardDescription>
                                </div>

                                <Button
                                    type="button"
                                    disabled={!preview.can_import || executing}
                                    onClick={openConfirmDialog}
                                    data-test="import-submit-button"
                                >
                                    <Database className="size-4" />
                                    Import Data ke {snapshot.unit.name}
                                </Button>
                            </div>
                        </CardHeader>

                        <CardContent className="flex flex-col gap-5 pt-2">
                            {/* Per-sheet status table */}
                            <div className="rounded-md border border-border">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>
                                                Kategori / Sheet
                                            </TableHead>
                                            <TableHead className="text-right">
                                                Baris di Excel
                                            </TableHead>
                                            <TableHead className="text-right">
                                                Data Lama di Unit
                                            </TableHead>
                                            <TableHead>Status</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {preview.sheets.map((sheet) => (
                                            <TableRow key={sheet.key}>
                                                <TableCell className="font-medium">
                                                    {sheet.label}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {sheet.incoming_count}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {sheet.existing_count}
                                                </TableCell>
                                                <TableCell>
                                                    {!sheet.is_filled ? (
                                                        <Badge variant="status-draft">
                                                            Kosong — Dilewati
                                                        </Badge>
                                                    ) : sheet.error_count >
                                                      0 ? (
                                                        <Badge variant="status-rejected">
                                                            {sheet.error_count}{' '}
                                                            Error Validasi
                                                        </Badge>
                                                    ) : sheet.has_existing ? (
                                                        <Badge variant="status-pending">
                                                            Siap Diimpor (Ada{' '}
                                                            {
                                                                sheet.existing_count
                                                            }{' '}
                                                            Data Lama)
                                                        </Badge>
                                                    ) : (
                                                        <Badge variant="status-completed">
                                                            Siap Diimpor
                                                        </Badge>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>

                            {/* Validation errors */}
                            {preview.errors.length > 0 && (
                                <div className="rounded-md border border-destructive/40 bg-destructive/5 p-4">
                                    <div className="mb-2 flex items-center gap-2 text-sm font-semibold text-destructive">
                                        <XCircle className="size-4 shrink-0" />
                                        <span>
                                            Ditemukan {preview.errors.length}{' '}
                                            kesalahan validasi (perbaiki file
                                            Excel lalu unggah ulang):
                                        </span>
                                    </div>
                                    <div className="max-h-60 overflow-y-auto rounded-md border border-destructive/20 bg-card">
                                        <Table>
                                            <TableHeader>
                                                <TableRow>
                                                    <TableHead>Sheet</TableHead>
                                                    <TableHead>
                                                        Baris Excel
                                                    </TableHead>
                                                    <TableHead>Kolom</TableHead>
                                                    <TableHead>
                                                        Keterangan Error
                                                    </TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {preview.errors.map(
                                                    (err, idx) => (
                                                        <TableRow
                                                            key={`${err.sheet}-${err.row}-${idx}`}
                                                        >
                                                            <TableCell className="font-medium">
                                                                {
                                                                    err.sheet_label
                                                                }
                                                            </TableCell>
                                                            <TableCell>
                                                                Baris {err.row}
                                                            </TableCell>
                                                            <TableCell>
                                                                {err.column}
                                                            </TableCell>
                                                            <TableCell className="text-destructive">
                                                                {err.message}
                                                            </TableCell>
                                                        </TableRow>
                                                    ),
                                                )}
                                            </TableBody>
                                        </Table>
                                    </div>
                                </div>
                            )}

                            {/* Tabbed row preview */}
                            <div className="flex flex-col gap-3">
                                <div className="flex flex-wrap gap-1.5 border-b border-border pb-2">
                                    {SHEET_TABS.map((tab) => {
                                        const count =
                                            preview.preview[tab.key].length;

                                        return (
                                            <Button
                                                key={tab.key}
                                                type="button"
                                                size="sm"
                                                variant={
                                                    activeTab === tab.key
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                onClick={() =>
                                                    setActiveTab(tab.key)
                                                }
                                            >
                                                {tab.label} ({count})
                                            </Button>
                                        );
                                    })}
                                </div>

                                <PreviewSheetTable
                                    activeTab={activeTab}
                                    preview={preview.preview}
                                />
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>

            {/* Existing Data Confirmation Dialog */}
            <Dialog open={confirmOpen} onOpenChange={setConfirmOpen}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            {preview?.has_existing_conflicts ? (
                                <ShieldAlert className="size-5 text-amber-600" />
                            ) : (
                                <Database className="size-5 text-primary" />
                            )}
                            {preview?.has_existing_conflicts
                                ? 'Konfirmasi Data Master Unit Sudah Ada'
                                : 'Konfirmasi Import Master Data'}
                        </DialogTitle>
                        <DialogDescription>
                            Unit tujuan:{' '}
                            <strong className="text-foreground">
                                {snapshot?.unit.name}
                            </strong>
                            . Hanya sheet yang berisi data di Excel yang akan
                            diproses.
                        </DialogDescription>
                    </DialogHeader>

                    {preview?.has_existing_conflicts ? (
                        <div className="flex flex-col gap-3 text-[13px]">
                            <div className="rounded-md border border-border bg-secondary p-3">
                                <p className="mb-1.5 text-xs font-semibold text-foreground">
                                    Sheet terisi yang sudah memiliki data di
                                    unit ini:
                                </p>
                                <ul className="space-y-1 text-xs text-muted-foreground">
                                    {conflictedSheets.map((s) => (
                                        <li key={s.key}>
                                            •{' '}
                                            <strong className="text-foreground">
                                                {s.label}
                                            </strong>
                                            : {s.existing_count} data lama →{' '}
                                            {s.incoming_count} data dari Excel
                                        </li>
                                    ))}
                                </ul>
                            </div>

                            <div className="grid gap-2.5">
                                <button
                                    type="button"
                                    onClick={() => setImportMode('merge')}
                                    className={cn(
                                        'flex flex-col gap-1 rounded-md border p-3 text-left transition-colors',
                                        importMode === 'merge'
                                            ? 'border-primary bg-secondary'
                                            : 'border-border bg-card hover:bg-muted/40',
                                    )}
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="font-semibold text-foreground">
                                            Tambah &amp; Perbarui Data Lama
                                        </span>
                                        <Badge variant="status-completed">
                                            Aman
                                        </Badge>
                                    </div>
                                    <p className="text-xs leading-relaxed text-muted-foreground">
                                        Data lama dipertahankan. Baris dengan
                                        NIP/Jabatan/Kode/Nama yang cocok
                                        diperbarui, baris baru ditambahkan, dan
                                        riwayat transaksi tetap utuh.
                                    </p>
                                </button>

                                <button
                                    type="button"
                                    onClick={() => setImportMode('replace')}
                                    className={cn(
                                        'flex flex-col gap-1 rounded-md border p-3 text-left transition-colors',
                                        importMode === 'replace'
                                            ? 'border-destructive bg-destructive/5'
                                            : 'border-border bg-card hover:bg-muted/40',
                                    )}
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="font-semibold text-foreground">
                                            Hapus Data Lama &amp; Ganti dengan
                                            Excel
                                        </span>
                                        <Badge variant="status-rejected">
                                            Hapus &amp; Ganti
                                        </Badge>
                                    </div>
                                    <p className="text-xs leading-relaxed text-muted-foreground">
                                        Menghapus seluruh data lama unit ini
                                        pada <strong>sheet yang terisi</strong>{' '}
                                        lalu menggantinya dengan isi Excel.
                                        Tautan akun login &amp; tanda tangan
                                        pegawai yang cocok NIP/jabatannya tetap
                                        dijaga.
                                    </p>
                                </button>
                            </div>

                            {importMode === 'replace' &&
                                totalCascadeWarnings > 0 && (
                                    <div className="flex items-start gap-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2.5 text-xs text-amber-900">
                                        <AlertTriangle className="mt-0.5 size-4 shrink-0 text-amber-700" />
                                        <span>
                                            Peringatan: Terdapat{' '}
                                            <strong>
                                                {totalCascadeWarnings}
                                            </strong>{' '}
                                            catatan Opname Fisik BBM/Pelumas
                                            yang terhubung ke tangki/pelumas
                                            lama unit ini dan akan ikut terhapus
                                            jika memilih mode Hapus &amp; Ganti.
                                        </span>
                                    </div>
                                )}
                        </div>
                    ) : (
                        <div className="rounded-md border border-border bg-secondary p-3 text-xs leading-relaxed text-muted-foreground">
                            Sebanyak{' '}
                            <strong className="text-foreground">
                                {preview?.total_incoming ?? 0}
                            </strong>{' '}
                            baris data baru akan dimasukkan ke unit{' '}
                            <strong className="text-foreground">
                                {snapshot?.unit.name}
                            </strong>
                            .
                        </div>
                    )}

                    <DialogFooter className="gap-2 sm:gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={executing}
                            onClick={() => setConfirmOpen(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant={
                                preview?.has_existing_conflicts &&
                                importMode === 'replace'
                                    ? 'destructive'
                                    : 'default'
                            }
                            disabled={executing}
                            onClick={handleExecuteImport}
                            data-test="confirm-import-button"
                        >
                            {executing && <Spinner />}
                            {preview?.has_existing_conflicts
                                ? importMode === 'replace'
                                    ? 'Hapus Data Lama & Import'
                                    : 'Tambahkan & Perbarui Data'
                                : 'Konfirmasi & Import Data'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function PreviewSheetTable({
    activeTab,
    preview,
}: {
    activeTab: MasterSheetKey;
    preview: PreviewResponse['preview'];
}) {
    if (preview[activeTab].length === 0) {
        return (
            <div className="rounded-md border border-border bg-muted/40 px-4 py-6 text-center text-[13px] text-muted-foreground">
                Sheet {SHEET_LABELS[activeTab]} kosong pada file Excel — data
                lama kategori ini tidak akan diubah.
            </div>
        );
    }

    if (activeTab === 'pegawai') {
        return (
            <div className="max-h-96 overflow-auto rounded-md border border-border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Baris</TableHead>
                            <TableHead>Nama Lengkap</TableHead>
                            <TableHead>NIP / NID</TableHead>
                            <TableHead>Jabatan</TableHead>
                            <TableHead>Regu</TableHead>
                            <TableHead>Leader Shift</TableHead>
                            <TableHead>Aktif</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {preview.pegawai.map((row) => (
                            <TableRow key={row.row_number}>
                                <TableCell>{row.row_number}</TableCell>
                                <TableCell className="font-medium">
                                    {row.nama}
                                </TableCell>
                                <TableCell>{row.nip}</TableCell>
                                <TableCell>{row.jabatan}</TableCell>
                                <TableCell>{row.regu}</TableCell>
                                <TableCell>{row.leader_shift}</TableCell>
                                <TableCell>{row.aktif}</TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
        );
    }

    if (activeTab === 'tangki_bbm') {
        return (
            <div className="max-h-96 overflow-auto rounded-md border border-border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Baris</TableHead>
                            <TableHead>Kode</TableHead>
                            <TableHead>Nama Tangki</TableHead>
                            <TableHead>Jenis Tangki</TableHead>
                            <TableHead>Jenis BBM</TableHead>
                            <TableHead>Kelompok</TableHead>
                            <TableHead className="text-right">
                                Kapasitas (L)
                            </TableHead>
                            <TableHead>Harian</TableHead>
                            <TableHead>Urutan</TableHead>
                            <TableHead>Aktif</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {preview.tangki_bbm.map((row) => (
                            <TableRow key={row.row_number}>
                                <TableCell>{row.row_number}</TableCell>
                                <TableCell>{row.kode}</TableCell>
                                <TableCell className="font-medium">
                                    {row.nama}
                                </TableCell>
                                <TableCell>{row.jenis_tangki}</TableCell>
                                <TableCell>{row.jenis_bbm}</TableCell>
                                <TableCell>{row.kelompok_bbm}</TableCell>
                                <TableCell className="text-right">
                                    {row.kapasitas_liter}
                                </TableCell>
                                <TableCell>{row.tangki_harian}</TableCell>
                                <TableCell>{row.urutan}</TableCell>
                                <TableCell>{row.aktif}</TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
        );
    }

    if (activeTab === 'pelumas') {
        return (
            <div className="max-h-96 overflow-auto rounded-md border border-border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Baris</TableHead>
                            <TableHead>Kode</TableHead>
                            <TableHead>Nama Pelumas</TableHead>
                            <TableHead>Satuan</TableHead>
                            <TableHead>Urutan</TableHead>
                            <TableHead>Aktif</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {preview.pelumas.map((row) => (
                            <TableRow key={row.row_number}>
                                <TableCell>{row.row_number}</TableCell>
                                <TableCell>{row.kode}</TableCell>
                                <TableCell className="font-medium">
                                    {row.nama}
                                </TableCell>
                                <TableCell>{row.satuan}</TableCell>
                                <TableCell>{row.urutan}</TableCell>
                                <TableCell>{row.aktif}</TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
        );
    }

    return (
        <div className="max-h-96 overflow-auto rounded-md border border-border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Baris</TableHead>
                        <TableHead>Nama kWh Meter</TableHead>
                        <TableHead>Kategori</TableHead>
                        <TableHead>Nama Mesin</TableHead>
                        <TableHead>Urutan</TableHead>
                        <TableHead>Aktif</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {preview.kwh_meter.map((row) => (
                        <TableRow key={row.row_number}>
                            <TableCell>{row.row_number}</TableCell>
                            <TableCell className="font-medium">
                                {row.nama}
                            </TableCell>
                            <TableCell>{row.kategori}</TableCell>
                            <TableCell>{row.nama_mesin}</TableCell>
                            <TableCell>{row.urutan}</TableCell>
                            <TableCell>{row.aktif}</TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}

MasterImportPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Import Master Excel', href: masterImport.index() },
    ],
};
