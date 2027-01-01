import { Download, Eye, FileDown, FileSpreadsheet } from 'lucide-react';
import { useMemo, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { downloadMergedLogsheetWorkbook } from '@/lib/operator-logsheet-excel';
import type { LogsheetExportPayload } from '@/lib/operator-logsheet-excel';
import { cn } from '@/lib/utils';
import logsheet from '@/routes/operator/logsheet';
import type { IdName } from '@/types';

export type ExportFormat = 'pdf' | 'excel';
type EngineScope = 'single' | 'all' | 'selected';
type SheetScope = 'single' | 'all';
type PeriodMode = 'single_day' | 'date_range' | 'monthly';

const MONTHS_ID = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
];

const MAX_PERIOD_DAYS = 31;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    initialFormat: ExportFormat;
    unitId: number;
    unitName: string;
    machines: IdName[];
    /** Set while the sheet for all mesin of the unit is open: only that sheet is exported. */
    unitSheetName?: string | null;
    activeEngineId: number | null;
    activeDate: string;
    activeSheetKey: string | null;
    activeSheetName: string | null;
    multiSheet: boolean;
    onQuickExcelActive: () => Promise<void>;
};

const addDaysIso = (isoDate: string, deltaDays: number): string => {
    const base = new Date(`${isoDate}T00:00:00`);
    base.setDate(base.getDate() + deltaDays);

    const y = base.getFullYear();
    const m = String(base.getMonth() + 1).padStart(2, '0');
    const d = String(base.getDate()).padStart(2, '0');

    return `${y}-${m}-${d}`;
};

const inclusiveDaysBetween = (fromIso: string, toIso: string): number => {
    const start = new Date(`${fromIso}T00:00:00`).getTime();
    const end = new Date(`${toIso}T00:00:00`).getTime();

    if (Number.isNaN(start) || Number.isNaN(end)) {
        return 0;
    }

    return Math.floor((end - start) / 86_400_000) + 1;
};

function LogsheetExportBody({
    onClose,
    initialFormat,
    unitId,
    unitName,
    machines,
    unitSheetName = null,
    activeEngineId,
    activeDate,
    activeSheetKey,
    activeSheetName,
    multiSheet,
    onQuickExcelActive,
}: Omit<Props, 'open' | 'onOpenChange'> & { onClose: () => void }) {
    const parsedActiveDate = useMemo(() => {
        const [yStr, mStr] = activeDate.split('-');

        return {
            year: Number(yStr) || new Date().getFullYear(),
            month: Number(mStr) || new Date().getMonth() + 1,
        };
    }, [activeDate]);

    const [format, setFormat] = useState<ExportFormat>(initialFormat);
    const [engineScope, setEngineScope] = useState<EngineScope>(
        machines.length > 1 && !unitSheetName ? 'all' : 'single',
    );
    const [selectedEngineIds, setSelectedEngineIds] = useState<number[]>(
        activeEngineId ? [activeEngineId] : machines.map((m) => m.id),
    );
    const [sheetScope, setSheetScope] = useState<SheetScope>('all');
    const [periodMode, setPeriodMode] = useState<PeriodMode>('single_day');
    const [singleDate, setSingleDate] = useState(activeDate);
    const [dateFrom, setDateFrom] = useState(addDaysIso(activeDate, -6));
    const [dateTo, setDateTo] = useState(activeDate);
    const [month, setMonth] = useState(parsedActiveDate.month);
    const [year, setYear] = useState(parsedActiveDate.year);
    const [onlyFilled, setOnlyFilled] = useState(false);
    const [includeSummary, setIncludeSummary] = useState(true);
    const [submitting, setSubmitting] = useState(false);

    const activeEngineName =
        machines.find((m) => m.id === activeEngineId)?.name ?? 'Mesin Aktif';

    const yearOptions = useMemo(() => {
        const currentYear = new Date().getFullYear();
        const base = new Set<number>([
            currentYear - 2,
            currentYear - 1,
            currentYear,
            currentYear + 1,
            parsedActiveDate.year,
        ]);

        return Array.from(base).sort((a, b) => a - b);
    }, [parsedActiveDate.year]);

    const validationError = useMemo(() => {
        if (engineScope === 'selected' && selectedEngineIds.length === 0) {
            return 'Pilih minimal 1 mesin untuk diunduh.';
        }

        if (periodMode === 'date_range') {
            if (!dateFrom || !dateTo) {
                return 'Tanggal awal dan tanggal akhir wajib diisi.';
            }

            const days = inclusiveDaysBetween(dateFrom, dateTo);

            if (days < 1) {
                return 'Tanggal akhir tidak boleh sebelum tanggal awal.';
            }

            if (days > MAX_PERIOD_DAYS) {
                return `Rentang periode maksimal ${MAX_PERIOD_DAYS} hari (saat ini ${days} hari).`;
            }
        }

        return null;
    }, [engineScope, selectedEngineIds, periodMode, dateFrom, dateTo]);

    const isExactActiveSingleSheet =
        engineScope === 'single' &&
        (activeEngineId !== null ||
            machines.length === 1 ||
            unitSheetName !== null) &&
        periodMode === 'single_day' &&
        singleDate === activeDate &&
        sheetScope === 'single' &&
        !onlyFilled &&
        !includeSummary;

    const applyPreset = (
        preset: 'active' | 'day_all' | 'range_7' | 'monthly',
    ) => {
        if (preset === 'active') {
            setEngineScope('single');
            setSheetScope('single');
            setPeriodMode('single_day');
            setSingleDate(activeDate);
            setOnlyFilled(false);
            setIncludeSummary(false);

            return;
        }

        if (preset === 'day_all') {
            setEngineScope('all');
            setSheetScope('all');
            setPeriodMode('single_day');
            setSingleDate(activeDate);
            setOnlyFilled(false);
            setIncludeSummary(true);

            return;
        }

        if (preset === 'range_7') {
            setEngineScope('all');
            setSheetScope('all');
            setPeriodMode('date_range');
            setDateFrom(addDaysIso(activeDate, -6));
            setDateTo(activeDate);
            setOnlyFilled(true);
            setIncludeSummary(true);

            return;
        }

        setEngineScope('all');
        setSheetScope('all');
        setPeriodMode('monthly');
        setMonth(parsedActiveDate.month);
        setYear(parsedActiveDate.year);
        setOnlyFilled(true);
        setIncludeSummary(true);
    };

    const toggleMachine = (id: number) => {
        setSelectedEngineIds((prev) =>
            prev.includes(id)
                ? prev.filter((item) => item !== id)
                : [...prev, id],
        );
    };

    const buildQuery = (extra?: Record<string, string | number>) => {
        const query: Record<string, string | number> = {
            unit_id: unitId,
            engine_scope: engineScope,
            sheet_scope: sheetScope,
            only_filled: onlyFilled ? 1 : 0,
            include_summary: includeSummary ? 1 : 0,
            ...(unitSheetName ? { gabungan: 1 } : {}),
        };

        if (engineScope === 'single' && activeEngineId !== null) {
            query.engine_id = activeEngineId;
        } else if (engineScope === 'selected') {
            query.engine_ids = selectedEngineIds.join(',');
        }

        if (sheetScope === 'single' && activeSheetKey) {
            query.lembar = activeSheetKey;
        }

        if (periodMode === 'single_day') {
            query.log_date = singleDate;
        } else if (periodMode === 'date_range') {
            query.date_from = dateFrom;
            query.date_to = dateTo;
        } else {
            query.month = month;
            query.year = year;
        }

        return { ...query, ...extra };
    };

    const handlePdf = (download: boolean) => {
        if (validationError) {
            toast.error(validationError);

            return;
        }

        const url = logsheet.pdf({
            query: buildQuery({ download: download ? 1 : 0 }),
        }).url;

        if (download) {
            const link = document.createElement('a');
            link.href = url;
            link.target = '_blank';
            link.rel = 'noreferrer';
            document.body.appendChild(link);
            link.click();
            link.remove();
        } else {
            window.open(url, '_blank', 'noopener,noreferrer');
        }

        onClose();
    };

    const handleExcel = async () => {
        if (validationError) {
            toast.error(validationError);

            return;
        }

        if (isExactActiveSingleSheet) {
            setSubmitting(true);

            try {
                await onQuickExcelActive();
                onClose();
            } finally {
                setSubmitting(false);
            }

            return;
        }

        setSubmitting(true);

        try {
            const response = await fetch(
                logsheet.exportData({ query: buildQuery() }).url,
                {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                },
            );

            if (!response.ok) {
                const body = (await response.json().catch(() => null)) as {
                    message?: string;
                    errors?: Record<string, string[]>;
                } | null;
                const firstErr = body?.errors
                    ? Object.values(body.errors).flat()[0]
                    : null;
                toast.error(
                    firstErr ||
                        body?.message ||
                        'Gagal menyiapkan data export Excel logsheet.',
                );

                return;
            }

            const payload = (await response.json()) as LogsheetExportPayload;

            if (payload.meta.empty || payload.entries.length === 0) {
                toast.info(
                    'Tidak ada data logsheet terisi maupun status non-OPS pada periode yang dipilih.',
                );

                return;
            }

            await downloadMergedLogsheetWorkbook(payload);
            toast.success(
                `Berhasil mengunduh Excel (${payload.entries.length} lembar${payload.meta.include_summary && payload.entries.length > 1 ? ' + Rekapitulasi' : ''}).`,
            );
            onClose();
        } catch {
            toast.error('Terjadi kendala saat membuat file Excel logsheet.');
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <>
            <DialogHeader>
                <DialogTitle>
                    Download &amp; Gabung Logsheet Operator
                </DialogTitle>
                <DialogDescription>
                    Unit {unitName} —{' '}
                    {unitSheetName
                        ? `${unitSheetName}: 1 hari atau gabungan per periode (PDF / Excel).`
                        : 'ekspor 1 lembar aktif, gabungan semua mesin dalam 1 hari, atau gabungan per periode (PDF / Excel).'}
                </DialogDescription>
            </DialogHeader>

            <div className="flex max-h-[70vh] flex-col gap-4 overflow-y-auto pr-1">
                {/* Preset Cepat */}
                <div className="flex flex-col gap-1.5">
                    <span className="text-xs font-medium text-muted-foreground">
                        Preset Cepat
                    </span>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => applyPreset('active')}
                            className="h-auto min-h-8 px-3 py-1.5 text-left text-xs leading-tight whitespace-normal"
                        >
                            Lembar Aktif
                        </Button>
                        {!unitSheetName && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => applyPreset('day_all')}
                                className="h-auto min-h-8 px-3 py-1.5 text-left text-xs leading-tight whitespace-normal"
                            >
                                1 Hari · Semua Mesin
                            </Button>
                        )}
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => applyPreset('range_7')}
                            className="h-auto min-h-8 px-3 py-1.5 text-left text-xs leading-tight whitespace-normal"
                        >
                            Periode 7 Hari
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => applyPreset('monthly')}
                            className="h-auto min-h-8 px-3 py-1.5 text-left text-xs leading-tight whitespace-normal"
                        >
                            1 Bulan Penuh
                        </Button>
                    </div>
                </div>

                {/* Format Output */}
                <div className="flex flex-col gap-1.5">
                    <span className="text-xs font-medium text-muted-foreground">
                        Format Berkas
                    </span>
                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <button
                            type="button"
                            onClick={() => setFormat('pdf')}
                            className={cn(
                                'flex items-center gap-2 rounded-md border px-3 py-2 text-left text-xs font-medium transition-colors',
                                format === 'pdf'
                                    ? 'border-primary bg-primary/10 text-primary'
                                    : 'border-border hover:bg-muted/60',
                            )}
                        >
                            <FileDown className="size-4 shrink-0 text-rose-600" />
                            PDF Gabungan (A4 Landscape)
                        </button>
                        <button
                            type="button"
                            onClick={() => setFormat('excel')}
                            className={cn(
                                'flex items-center gap-2 rounded-md border px-3 py-2 text-left text-xs font-medium transition-colors',
                                format === 'excel'
                                    ? 'border-primary bg-primary/10 text-primary'
                                    : 'border-border hover:bg-muted/60',
                            )}
                        >
                            <FileSpreadsheet className="size-4 shrink-0 text-emerald-600" />
                            Excel Multi-Sheet (.xlsx)
                        </button>
                    </div>
                </div>

                {/* Cakupan Mesin */}
                <div
                    className={cn(
                        'flex flex-col gap-2',
                        unitSheetName && 'hidden',
                    )}
                >
                    <span className="text-xs font-medium text-muted-foreground">
                        Cakupan Mesin
                    </span>
                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-3">
                        <Button
                            type="button"
                            variant={
                                engineScope === 'all' ? 'default' : 'outline'
                            }
                            size="sm"
                            onClick={() => setEngineScope('all')}
                            className="h-8 text-xs"
                        >
                            Semua Mesin ({machines.length})
                        </Button>
                        <Button
                            type="button"
                            variant={
                                engineScope === 'single' ? 'default' : 'outline'
                            }
                            size="sm"
                            onClick={() => setEngineScope('single')}
                            title={activeEngineName}
                            className="h-8 min-w-0 text-xs"
                        >
                            <span className="truncate">{activeEngineName}</span>
                        </Button>
                        <Button
                            type="button"
                            variant={
                                engineScope === 'selected'
                                    ? 'default'
                                    : 'outline'
                            }
                            size="sm"
                            onClick={() => setEngineScope('selected')}
                            className="h-8 text-xs"
                        >
                            Pilih Mesin ({selectedEngineIds.length})
                        </Button>
                    </div>

                    {engineScope === 'selected' && (
                        <div className="flex flex-col gap-2 rounded-md border border-border bg-muted/30 p-2.5">
                            <div className="flex items-center justify-between text-[11px] text-muted-foreground">
                                <span>
                                    Terpilih {selectedEngineIds.length} dari{' '}
                                    {machines.length} mesin
                                </span>
                                <div className="flex gap-2">
                                    <button
                                        type="button"
                                        className="font-medium text-primary hover:underline"
                                        onClick={() =>
                                            setSelectedEngineIds(
                                                machines.map((m) => m.id),
                                            )
                                        }
                                    >
                                        Pilih Semua
                                    </button>
                                    <button
                                        type="button"
                                        className="text-muted-foreground hover:underline"
                                        onClick={() => setSelectedEngineIds([])}
                                    >
                                        Kosongkan
                                    </button>
                                </div>
                            </div>
                            <div className="grid max-h-32 grid-cols-1 gap-1.5 overflow-y-auto sm:grid-cols-2">
                                {machines.map((m) => {
                                    const checked = selectedEngineIds.includes(
                                        m.id,
                                    );

                                    return (
                                        <label
                                            key={m.id}
                                            className="flex cursor-pointer items-center gap-2 rounded px-1.5 py-1 text-xs hover:bg-background"
                                        >
                                            <Checkbox
                                                checked={checked}
                                                onCheckedChange={() =>
                                                    toggleMachine(m.id)
                                                }
                                            />
                                            <span className="truncate">
                                                {m.name}
                                            </span>
                                        </label>
                                    );
                                })}
                            </div>
                        </div>
                    )}
                </div>

                {/* Cakupan Lembar */}
                {(multiSheet ||
                    (engineScope !== 'single' && !unitSheetName)) && (
                    <div className="flex flex-col gap-1.5">
                        <span className="text-xs font-medium text-muted-foreground">
                            Cakupan Lembar Form Mesin
                        </span>
                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <Button
                                type="button"
                                variant={
                                    sheetScope === 'all' ? 'default' : 'outline'
                                }
                                size="sm"
                                onClick={() => setSheetScope('all')}
                                className="h-8 text-xs"
                            >
                                Semua Lembar (Gabung)
                            </Button>
                            <Button
                                type="button"
                                variant={
                                    sheetScope === 'single'
                                        ? 'default'
                                        : 'outline'
                                }
                                size="sm"
                                onClick={() => setSheetScope('single')}
                                title={
                                    activeSheetName || 'Lembar Utama / Aktif'
                                }
                                className="h-8 min-w-0 text-xs"
                            >
                                <span className="truncate">
                                    {activeSheetName || 'Lembar Utama / Aktif'}
                                </span>
                            </Button>
                        </div>
                    </div>
                )}

                {/* Periode Tanggal */}
                <div className="flex flex-col gap-2">
                    <span className="text-xs font-medium text-muted-foreground">
                        Periode Tanggal
                    </span>
                    <div className="grid grid-cols-3 gap-2">
                        <Button
                            type="button"
                            variant={
                                periodMode === 'single_day'
                                    ? 'default'
                                    : 'outline'
                            }
                            size="sm"
                            onClick={() => setPeriodMode('single_day')}
                            className="h-auto min-h-8 px-2 py-1.5 text-xs leading-tight whitespace-normal"
                        >
                            1 Hari
                        </Button>
                        <Button
                            type="button"
                            variant={
                                periodMode === 'date_range'
                                    ? 'default'
                                    : 'outline'
                            }
                            size="sm"
                            onClick={() => setPeriodMode('date_range')}
                            className="h-auto min-h-8 px-2 py-1.5 text-xs leading-tight whitespace-normal"
                        >
                            Rentang Tanggal
                        </Button>
                        <Button
                            type="button"
                            variant={
                                periodMode === 'monthly' ? 'default' : 'outline'
                            }
                            size="sm"
                            onClick={() => setPeriodMode('monthly')}
                            className="h-auto min-h-8 px-2 py-1.5 text-xs leading-tight whitespace-normal"
                        >
                            Bulanan
                        </Button>
                    </div>

                    {periodMode === 'single_day' && (
                        <label className="flex flex-col gap-1 text-xs">
                            <span className="text-muted-foreground">
                                Tanggal Logsheet
                            </span>
                            <Input
                                type="date"
                                value={singleDate}
                                onChange={(e) => setSingleDate(e.target.value)}
                            />
                        </label>
                    )}

                    {periodMode === 'date_range' && (
                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <label className="flex flex-col gap-1 text-xs">
                                <span className="text-muted-foreground">
                                    Dari Tanggal
                                </span>
                                <Input
                                    type="date"
                                    value={dateFrom}
                                    onChange={(e) =>
                                        setDateFrom(e.target.value)
                                    }
                                />
                            </label>
                            <label className="flex flex-col gap-1 text-xs">
                                <span className="text-muted-foreground">
                                    Sampai Tanggal (maks. 31 hari)
                                </span>
                                <Input
                                    type="date"
                                    value={dateTo}
                                    onChange={(e) => setDateTo(e.target.value)}
                                />
                            </label>
                        </div>
                    )}

                    {periodMode === 'monthly' && (
                        <div className="grid grid-cols-2 gap-2">
                            <label className="flex flex-col gap-1 text-xs">
                                <span className="text-muted-foreground">
                                    Bulan
                                </span>
                                <Select
                                    value={String(month)}
                                    onValueChange={(v) => setMonth(Number(v))}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {MONTHS_ID.map((label, idx) => (
                                            <SelectItem
                                                key={label}
                                                value={String(idx + 1)}
                                            >
                                                {label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </label>
                            <label className="flex flex-col gap-1 text-xs">
                                <span className="text-muted-foreground">
                                    Tahun
                                </span>
                                <Select
                                    value={String(year)}
                                    onValueChange={(v) => setYear(Number(v))}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {yearOptions.map((yr) => (
                                            <SelectItem
                                                key={yr}
                                                value={String(yr)}
                                            >
                                                {yr}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </label>
                        </div>
                    )}
                </div>

                {/* Opsi Tambahan */}
                <div className="flex flex-col gap-2 rounded-md border border-border bg-muted/20 p-2.5">
                    <label className="flex cursor-pointer items-center gap-2 text-xs">
                        <Checkbox
                            checked={onlyFilled}
                            onCheckedChange={(v) => setOnlyFilled(Boolean(v))}
                        />
                        <span>
                            Hanya sertakan lembar yang sudah terisi atau
                            memiliki status mesin (RSH/FO/MO/PO/MB)
                        </span>
                    </label>
                    <label className="flex cursor-pointer items-center gap-2 text-xs">
                        <Checkbox
                            checked={includeSummary}
                            onCheckedChange={(v) =>
                                setIncludeSummary(Boolean(v))
                            }
                        />
                        <span>
                            Sertakan halaman / sheet Rekapitulasi di bagian awal
                            (saat lebih dari 1 lembar)
                        </span>
                    </label>
                </div>

                {validationError && (
                    <p className="text-xs font-medium text-destructive">
                        {validationError}
                    </p>
                )}
            </div>

            <DialogFooter className="gap-2 sm:justify-between">
                <Button
                    type="button"
                    variant="outline"
                    onClick={onClose}
                    disabled={submitting}
                >
                    Batal
                </Button>

                <div className="flex flex-wrap items-center gap-2">
                    {format === 'pdf' ? (
                        <>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => handlePdf(false)}
                                disabled={Boolean(validationError)}
                                className="gap-1.5"
                            >
                                <Eye className="size-4" />
                                Pratinjau PDF
                            </Button>
                            <Button
                                type="button"
                                onClick={() => handlePdf(true)}
                                disabled={Boolean(validationError)}
                                className="gap-1.5"
                            >
                                <Download className="size-4" />
                                Unduh PDF
                            </Button>
                        </>
                    ) : (
                        <Button
                            type="button"
                            onClick={handleExcel}
                            disabled={submitting || Boolean(validationError)}
                            className="gap-1.5"
                        >
                            <FileSpreadsheet className="size-4" />
                            {submitting
                                ? 'Menyiapkan Excel…'
                                : 'Unduh Excel (.xlsx)'}
                        </Button>
                    )}
                </div>
            </DialogFooter>
        </>
    );
}

export function LogsheetExportDialog({ open, onOpenChange, ...rest }: Props) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-xl">
                {open && (
                    <LogsheetExportBody
                        {...rest}
                        onClose={() => onOpenChange(false)}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
