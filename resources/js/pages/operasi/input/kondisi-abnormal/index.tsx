import { Head, router, useForm } from '@inertiajs/react';
import {
    AlertOctagon,
    AlertTriangle,
    Camera,
    ChevronLeft,
    ChevronRight,
    ClipboardList,
    Download,
    FileSpreadsheet,
    Plus,
    Save,
    Trash2,
    Wrench,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { ChoiceChips } from '@/components/mobile/choice-chips';
import {
    MobileEntryCard,
    MobileEntryList,
    MobileFormScreen,
} from '@/components/mobile/entry-flow';
import { EvidencePhotoField } from '@/components/operasi/evidence-photo-field';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { PdmCellSelect } from '@/components/pdm/cell-select';
import { AutoWrapCellInput } from '@/components/ui/auto-wrap-input';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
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
import { Textarea } from '@/components/ui/textarea';
import { useEvidenceRequired } from '@/hooks/use-evidence-required';
import type { EvidenceInput } from '@/hooks/use-evidence-required';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { confirmDelete } from '@/lib/confirm-dialog';
import { downloadKondisiAbnormalWorkbook } from '@/lib/kondisi-abnormal-excel';
import { REQUIRED_MARK } from '@/lib/required-mark';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import operasiInput from '@/routes/operasi/input';
import kondisiAbnormalRoutes from '@/routes/operasi/input/kondisi-abnormal';
import type { IdName } from '@/types';

type Jenis = 'abnormal' | 'gangguan';
type TindakKey = 'tl_pendek_sr' | 'tl_pendek_flm' | 'tl_pendek_lainnya';
type TextKey =
    | 'parameter_terkait'
    | 'tl_pendek_keterangan'
    | 'tl_panjang'
    | 'dampak_sistem'
    | 'dampak_pembangkit';

type Entry = {
    id: number;
    no: number;
    tanggal: string;
    jenis: Jenis;
    uraian_kondisi: string;
    is_abnormal: number;
    durasi_abnormal: number;
    is_gangguan: number;
    durasi_gangguan: number;
    durasi: number;
    jam_mulai: string;
    jam_selesai: string;
    shift: '' | 'pagi' | 'sore' | 'malam';
    jam_kejadian: string;
    machine_id: number | null;
    mesin: string;
    peralatan: string;
    /** Gangguan only. */
    kronologi: string;
    /** The saved photo's path (sent back to keep it) and URL. */
    eviden: string | null;
    eviden_url: string | null;
    from_patrol?: boolean;
    input_by: string | null;
    can_edit: boolean;
} & Record<TindakKey, number> &
    Record<TextKey, string>;

export type KondisiAbnormalProps = {
    unit: IdName;
    filters: { unit_id: number; month: number; year: number };
    entries: Entry[];
    summary: {
        total_abnormal_count: number;
        total_abnormal_durasi: number;
        total_gangguan_count: number;
        total_gangguan_durasi: number;
        tindak_pendek: Record<TindakKey, number>;
    };
    rekap_harian: {
        tanggal: string;
        abnormal: number;
        durasi_abnormal: number;
        gangguan: number;
        durasi_gangguan: number;
    }[];
    options: {
        units: IdName[];
        years: number[];
        tindak_pendek: Record<TindakKey, string>;
        jenis: Record<Jenis, string>;
        machines: IdName[];
    };
    can_write: boolean;
    today: string;
};

type Props = KondisiAbnormalProps;

export type KondisiAbnormalRouteMap = typeof kondisiAbnormalRoutes;

type FormData = {
    unit_id: number;
    tanggal: string;
    jenis: Jenis;
    durasi: string;
    uraian_kondisi: string;
    jam_mulai: string;
    jam_selesai: string;
    shift: '' | 'pagi' | 'sore' | 'malam';
    jam_kejadian: string;
    machine_id: string;
    peralatan: string;
    kronologi: string;
    eviden: string | null;
    eviden_file: File | null;
} & Record<TindakKey, boolean> &
    Record<TextKey, string>;

const KRONOLOGI_PLACEHOLDER =
    'Urutan kejadian: jam, kejadian, tindakan operator…';

/** The follow-up & impact fields of a report. */
const DETAIL_TEXTS: { key: TextKey; label: string; placeholder: string }[] = [
    {
        key: 'parameter_terkait',
        label: 'Parameter terkait',
        placeholder: 'Mis. temperatur exhaust 520 °C, tekanan LO 2,1 bar…',
    },
    {
        key: 'tl_pendek_keterangan',
        label: 'Keterangan tindak lanjut jangka pendek',
        placeholder: 'No. SR, tindakan FLM, atau tindakan lainnya…',
    },
    {
        key: 'tl_panjang',
        label: 'Tindak lanjut jangka panjang',
        placeholder: 'Rencana perbaikan permanen, penggantian part, overhaul…',
    },
    {
        key: 'dampak_sistem',
        label: 'Dampak terhadap sistem',
        placeholder: 'Mis. defisit daya, pemadaman, beban dialihkan…',
    },
    {
        key: 'dampak_pembangkit',
        label: 'Dampak terhadap pembangkit',
        placeholder: 'Mis. derating, mesin standby, unit trip…',
    },
];

const JENIS_TONE: Record<Jenis, string> = {
    abnormal: 'bg-amber-500/15 text-amber-700 dark:text-amber-400',
    gangguan: 'bg-rose-500/15 text-rose-700 dark:text-rose-400',
};

/** "12 Agu 2026". */
const formatDate = (date: string) => {
    const [year, month, day] = date.split('-').map(Number);

    return `${day} ${OPERASI_MONTHS[month - 1].slice(0, 3)} ${year}`;
};

/** Hours of a gangguan from its jam mulai to jam selesai (past midnight when it ends earlier). */
const gangguanHours = (start: string, end: string): number | null => {
    if (!/^\d{2}:\d{2}$/.test(start) || !/^\d{2}:\d{2}$/.test(end)) {
        return null;
    }

    const [sh, sm] = start.split(':').map(Number);
    const [eh, em] = end.split(':').map(Number);
    let minutes = eh * 60 + em - (sh * 60 + sm);

    if (minutes <= 0) {
        minutes += 24 * 60;
    }

    return Math.round((minutes / 60) * 100) / 100;
};

const hours = (value: number) =>
    value > 0 ? `${Number(value.toFixed(2))} jam` : '–';

/**
 * Laporan Kondisi Abnormal & Gangguan: one report per kejadian. The operator
 * adds it with its tanggal (several a day are fine); the page shows the
 * month's rekap — per tanggal and the list of reports — and the PDF.
 */
export function KondisiAbnormalInputView({
    unit,
    filters,
    entries,
    summary,
    rekap_harian,
    options,
    can_write,
    today,
    routeMap = kondisiAbnormalRoutes,
    pageTitle = 'Kondisi Abnormal & Gangguan',
    evidenceInput = 'operasi-abnormal',
}: Props & {
    routeMap?: KondisiAbnormalRouteMap;
    pageTitle?: string;
    evidenceInput?: EvidenceInput;
}) {
    const compact = useCompactLayout();
    const evidenceRequired = useEvidenceRequired(evidenceInput);
    const [editing, setEditing] = useState<Entry | 'new' | null>(null);
    const tindak = Object.entries(options.tindak_pendek) as [
        TindakKey,
        string,
    ][];
    const periodLabel = `${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`;

    const visit = (patch: Partial<Props['filters']>) =>
        router.get(
            routeMap.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const remove = async (entry: Entry) => {
        if (
            await confirmDelete(
                `Hapus laporan ${entry.jenis} tanggal ${formatDate(entry.tanggal)}?`,
            )
        ) {
            router.delete(routeMap.destroy(entry.id).url, {
                preserveScroll: true,
            });
        }
    };

    const pdfUrl = routeMap.pdf({ query: filters }).url;
    const [exporting, setExporting] = useState(false);
    const exportExcel = async () => {
        setExporting(true);

        try {
            await downloadKondisiAbnormalWorkbook(
                unit.name,
                periodLabel,
                entries,
                options.tindak_pendek,
                `Laporan_Kondisi_Abnormal_${unit.name.replace(/\s+/g, '_')}_${filters.month}_${filters.year}.xlsx`,
            );
        } catch {
            toast.error('Gagal membuat file Excel.');
        } finally {
            setExporting(false);
        }
    };
    // The sheet starts over from the saved reports after every save / visit.
    const sheetKey =
        entries
            .map(
                (entry) =>
                    `${entry.id}:${entry.tanggal}:${entry.uraian_kondisi.length}`,
            )
            .join('|') + `@${filters.unit_id}-${filters.month}-${filters.year}`;
    const [newFormKey, setNewFormKey] = useState(0);
    const tiles = (
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <Tile
                icon={<AlertTriangle className="size-5" />}
                tone="bg-amber-500/10 text-amber-600"
                label="Abnormal"
                value={`${summary.total_abnormal_count}×`}
                sub={hours(summary.total_abnormal_durasi)}
            />
            <Tile
                icon={<AlertOctagon className="size-5" />}
                tone="bg-rose-500/10 text-rose-600"
                label="Gangguan"
                value={`${summary.total_gangguan_count}×`}
                sub={hours(summary.total_gangguan_durasi)}
            />
            <Tile
                icon={<ClipboardList className="size-5" />}
                tone="bg-primary/10 text-primary"
                label="Total laporan"
                value={String(entries.length)}
                sub={periodLabel}
            />
            <Tile
                icon={<Wrench className="size-5" />}
                tone="bg-emerald-500/10 text-emerald-600"
                label="Tindak lanjut pendek"
                value={tindak
                    .map(
                        ([key, label]) =>
                            `${label} ${summary.tindak_pendek[key]}`,
                    )
                    .join(' · ')}
                small
            />
        </div>
    );

    const filtersCard = (
        <Card className="grid grid-cols-2 gap-3 p-3 py-3 sm:flex sm:flex-row sm:flex-wrap sm:items-end">
            <div className="col-span-2 sm:col-span-1">
                <OperasiSelect
                    label="Unit"
                    value={String(filters.unit_id)}
                    onChange={(v) => visit({ unit_id: Number(v) })}
                    options={options.units.map((u) => ({
                        value: String(u.id),
                        label: u.name,
                    }))}
                    className="w-full sm:w-56"
                />
            </div>
            <OperasiSelect
                label="Bulan"
                value={String(filters.month)}
                onChange={(v) => visit({ month: Number(v) })}
                options={OPERASI_MONTHS.map((label, index) => ({
                    value: String(index + 1),
                    label,
                }))}
                className="w-full sm:w-40"
            />
            <OperasiSelect
                label="Tahun"
                value={String(filters.year)}
                onChange={(v) => visit({ year: Number(v) })}
                options={options.years.map((y) => ({
                    value: String(y),
                    label: String(y),
                }))}
                className="w-full sm:w-28"
            />
        </Card>
    );

    if (compact) {
        // Phone (user, 2026-11-26): the list of reports first; Tambah or a card opens the form on its own screen.
        return (
            <>
                <Head title={pageTitle} />
                <MobileEntryList
                    heading={`Laporan ${periodLabel}`}
                    count={entries.length}
                    empty={`Belum ada laporan ${periodLabel}. Tekan Tambah untuk melaporkan kejadian abnormal / gangguan.`}
                    canWrite={can_write}
                    onAdd={() => setEditing('new')}
                    onSave={() => undefined}
                >
                    {entries.map((entry) => (
                        <MobileEntryCard
                            key={entry.id}
                            title={entry.uraian_kondisi}
                            subtitle={
                                entry.tl_panjang ||
                                entry.dampak_pembangkit ||
                                undefined
                            }
                            badge={
                                <span
                                    className={cn(
                                        'rounded-md px-1.5 py-0.5 text-[10.5px] font-bold uppercase',
                                        JENIS_TONE[entry.jenis],
                                    )}
                                >
                                    {options.jenis[entry.jenis]}
                                </span>
                            }
                            meta={[
                                ['Tanggal', formatDate(entry.tanggal)],
                                ['Durasi', hours(entry.durasi)],
                                [
                                    'Tindak lanjut',
                                    tindak
                                        .filter(([key]) => entry[key] === 1)
                                        .map(([, label]) => label)
                                        .join(', '),
                                ],
                                ['Oleh', entry.input_by ?? ''],
                            ]}
                            footer={
                                entry.eviden_url || entry.from_patrol ? (
                                    <div className="flex flex-wrap items-center gap-2 text-[11px] text-muted-foreground">
                                        {entry.from_patrol && (
                                            <span className="rounded bg-sky-500/10 px-1.5 py-0.5 text-[10.5px] font-semibold text-sky-700 dark:text-sky-300">
                                                Dari Patrol Check
                                            </span>
                                        )}
                                        {entry.eviden_url && (
                                            <span className="flex items-center gap-1">
                                                <Camera className="size-3" />
                                                Ada eviden foto
                                            </span>
                                        )}
                                    </div>
                                ) : undefined
                            }
                            onClick={
                                entry.can_edit
                                    ? () => setEditing(entry)
                                    : undefined
                            }
                        />
                    ))}
                </MobileEntryList>

                {editing !== null && (
                    <EntryDialog
                        key={
                            editing === 'new' ? `new-${newFormKey}` : editing.id
                        }
                        screen
                        entry={editing === 'new' ? null : editing}
                        unitId={filters.unit_id}
                        defaultDate={defaultDate(filters, today)}
                        options={options}
                        routeMap={routeMap}
                        evidenceRequired={evidenceRequired}
                        onClose={() => {
                            setEditing(null);
                            setNewFormKey((key) => key + 1);
                        }}
                        onDelete={
                            editing === 'new'
                                ? undefined
                                : () => remove(editing)
                        }
                    />
                )}
            </>
        );
    }

    return (
        <>
            <Head title={pageTitle} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={pageTitle}
                    description={`Laporkan setiap kejadian abnormal / gangguan dengan tanggalnya — satu hari boleh lebih dari satu laporan. ${unit.name} · ${periodLabel}.`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                onClick={exportExcel}
                                disabled={exporting}
                                className="gap-1.5"
                            >
                                <FileSpreadsheet className="size-4 text-emerald-600" />
                                {exporting ? 'Menyiapkan…' : 'Excel'}
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() => window.open(pdfUrl, '_blank')}
                                className="gap-1.5"
                            >
                                <Download className="size-4 text-rose-600" />
                                PDF Rekap
                            </Button>
                        </div>
                    }
                />

                {filtersCard}
                {tiles}

                <AbnormalSheet
                    key={sheetKey}
                    entries={entries}
                    filters={filters}
                    options={options}
                    canWrite={can_write}
                    defaultDate={defaultDate(filters, today)}
                    routeMap={routeMap}
                    evidenceRequired={evidenceRequired}
                />

                {rekap_harian.length > 0 && (
                    <Card className="gap-0 overflow-hidden p-0 py-0">
                        <div className="border-b border-border bg-muted/30 px-4 py-2 text-sm font-semibold">
                            Rekap per tanggal
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full border-collapse border-2 border-black text-xs dark:border-white">
                                <thead className="bg-yellow-200 text-left text-[11px] font-bold text-black uppercase dark:bg-yellow-800 dark:text-yellow-50">
                                    <tr>
                                        <th className="border border-black px-3 py-2 dark:border-white/60">
                                            Tanggal
                                        </th>
                                        <th className="border border-black px-3 py-2 text-center dark:border-white/60">
                                            Abnormal
                                        </th>
                                        <th className="border border-black px-3 py-2 text-center dark:border-white/60">
                                            Durasi abnormal
                                        </th>
                                        <th className="border border-black px-3 py-2 text-center dark:border-white/60">
                                            Gangguan
                                        </th>
                                        <th className="border border-black px-3 py-2 text-center dark:border-white/60">
                                            Durasi gangguan
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rekap_harian.map((day) => (
                                        <tr key={day.tanggal}>
                                            <td className="border border-black px-3 py-1.5 dark:border-white/60">
                                                {formatDate(day.tanggal)}
                                            </td>
                                            <td className="border border-black px-3 py-1.5 text-center tabular-nums dark:border-white/60">
                                                {day.abnormal || '–'}
                                            </td>
                                            <td className="border border-black px-3 py-1.5 text-center tabular-nums dark:border-white/60">
                                                {hours(day.durasi_abnormal)}
                                            </td>
                                            <td className="border border-black px-3 py-1.5 text-center tabular-nums dark:border-white/60">
                                                {day.gangguan || '–'}
                                            </td>
                                            <td className="border border-black px-3 py-1.5 text-center tabular-nums dark:border-white/60">
                                                {hours(day.durasi_gangguan)}
                                            </td>
                                        </tr>
                                    ))}
                                    <tr className="bg-yellow-200 font-bold text-black dark:bg-yellow-800 dark:text-yellow-50">
                                        <td className="border border-black px-3 py-1.5 dark:border-white/60">
                                            Total
                                        </td>
                                        <td className="border border-black px-3 py-1.5 text-center tabular-nums dark:border-white/60">
                                            {summary.total_abnormal_count}
                                        </td>
                                        <td className="border border-black px-3 py-1.5 text-center tabular-nums dark:border-white/60">
                                            {hours(
                                                summary.total_abnormal_durasi,
                                            )}
                                        </td>
                                        <td className="border border-black px-3 py-1.5 text-center tabular-nums dark:border-white/60">
                                            {summary.total_gangguan_count}
                                        </td>
                                        <td className="border border-black px-3 py-1.5 text-center tabular-nums dark:border-white/60">
                                            {hours(
                                                summary.total_gangguan_durasi,
                                            )}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </Card>
                )}
            </div>
        </>
    );
}

type SheetRow = {
    key: string;
    id: number | null;
    canEdit: boolean;
    input_by: string | null;
    tanggal: string;
    jenis: Jenis;
    durasi: string;
    uraian_kondisi: string;
    jam_mulai: string;
    jam_selesai: string;
    shift: '' | 'pagi' | 'sore' | 'malam';
    jam_kejadian: string;
    machine_id: string;
    peralatan: string;
    kronologi: string;
    eviden: string | null;
    eviden_url: string | null;
    from_patrol?: boolean;
    /** A newly chosen photo, uploaded on Simpan. */
    eviden_file: File | null;
} & Record<TindakKey, boolean> &
    Record<TextKey, string>;

let nextRowKey = 0;

const toSheetRow = (entry: Entry): SheetRow => ({
    key: `saved-${entry.id}`,
    id: entry.id,
    canEdit: entry.can_edit,
    input_by: entry.input_by,
    tanggal: entry.tanggal,
    jenis: entry.jenis,
    durasi: entry.durasi > 0 ? String(entry.durasi) : '',
    uraian_kondisi: entry.uraian_kondisi,
    jam_mulai: entry.jam_mulai,
    jam_selesai: entry.jam_selesai,
    shift: entry.shift ?? '',
    jam_kejadian: entry.jam_kejadian ?? '',
    machine_id: entry.machine_id ? String(entry.machine_id) : '',
    peralatan: entry.peralatan,
    kronologi: entry.kronologi,
    eviden: entry.eviden,
    eviden_url: entry.eviden_url,
    from_patrol: entry.from_patrol,
    eviden_file: null,
    tl_pendek_sr: entry.tl_pendek_sr === 1,
    tl_pendek_flm: entry.tl_pendek_flm === 1,
    tl_pendek_lainnya: entry.tl_pendek_lainnya === 1,
    parameter_terkait: entry.parameter_terkait,
    tl_pendek_keterangan: entry.tl_pendek_keterangan,
    tl_panjang: entry.tl_panjang,
    dampak_sistem: entry.dampak_sistem,
    dampak_pembangkit: entry.dampak_pembangkit,
});

const sheetCell =
    'min-h-8 w-full rounded-none border-0 bg-transparent px-1.5 py-1.5 text-xs shadow-none focus-visible:border-0 focus-visible:ring-0 focus:bg-yellow-50 md:text-xs dark:focus:bg-yellow-950/40';
const sheetTd = 'border border-black p-0 align-top dark:border-white/60';

/**
 * Desktop input like a spreadsheet: every report is a row typed straight into
 * the table, "Tambah Baris" adds one and one Simpan saves the month. Rows of
 * other operators are read-only for an operator.
 */
/** Rows per page of the desktop sheet (user, 2026-12-05: a long month no longer renders at once). */
const SHEET_PAGE_SIZES = [10, 25, 50, 100];
const SHEET_DEFAULT_PAGE_SIZE = 25;

function AbnormalSheet({
    entries,
    filters,
    options,
    canWrite,
    defaultDate: initialDate,
    routeMap,
    evidenceRequired,
}: {
    entries: Entry[];
    filters: Props['filters'];
    options: Props['options'];
    canWrite: boolean;
    defaultDate: string;
    routeMap: KondisiAbnormalRouteMap;
    evidenceRequired: boolean;
}) {
    const [rows, setRows] = useState<SheetRow[]>(() => entries.map(toSheetRow));
    const [deletedIds, setDeletedIds] = useState<number[]>([]);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [pageSize, setPageSize] = useState(SHEET_DEFAULT_PAGE_SIZE);
    const [page, setPage] = useState(1);
    const pageCount = Math.max(1, Math.ceil(rows.length / pageSize));
    const currentPage = Math.min(page, pageCount);
    const pageStart = (currentPage - 1) * pageSize;
    const pageRows = rows.slice(pageStart, pageStart + pageSize);
    const tindak = Object.entries(options.tindak_pendek) as [
        TindakKey,
        string,
    ][];
    const prefix = `${filters.year}-${String(filters.month).padStart(2, '0')}`;
    const lastDay = new Date(filters.year, filters.month, 0).getDate();

    const update = (index: number, patch: Partial<SheetRow>) => {
        setRows((current) =>
            current.map((row, i) => (i === index ? { ...row, ...patch } : row)),
        );
        setDirty(true);
    };

    const addRow = () => {
        const previous = rows[rows.length - 1];
        setRows((current) => [
            ...current,
            {
                key: `new-${++nextRowKey}`,
                id: null,
                canEdit: true,
                input_by: null,
                // A new row starts on the last row's date (several kejadian a day are common).
                tanggal: previous?.tanggal.startsWith(prefix)
                    ? previous.tanggal
                    : initialDate,
                jenis: 'gangguan',
                durasi: '',
                uraian_kondisi: '',
                jam_mulai: '',
                jam_selesai: '',
                shift: '',
                jam_kejadian: '',
                machine_id: '',
                peralatan: '',
                kronologi: '',
                eviden: null,
                eviden_url: null,
                from_patrol: false,
                eviden_file: null,
                tl_pendek_sr: false,
                tl_pendek_flm: false,
                tl_pendek_lainnya: false,
                parameter_terkait: '',
                tl_pendek_keterangan: '',
                tl_panjang: '',
                dampak_sistem: '',
                dampak_pembangkit: '',
            },
        ]);
        setPage(Math.ceil((rows.length + 1) / pageSize));
        setDirty(true);
    };

    const removeRow = async (index: number) => {
        const row = rows[index];

        if (
            row.id !== null &&
            !(await confirmDelete(
                `Hapus laporan "${row.uraian_kondisi || `baris ${index + 1}`}"?`,
                'Terhapus saat Simpan ditekan.',
            ))
        ) {
            return;
        }

        if (row.id !== null) {
            setDeletedIds((current) => [...current, row.id as number]);
        }

        setRows((current) => current.filter((_, i) => i !== index));
        setErrors({});
        setDirty(true);
    };

    const save = () => {
        setSaving(true);
        setErrors({});
        router.post(
            routeMap.sync().url,
            {
                ...filters,
                deleted_ids: deletedIds,
                // Only the rows this user may change are sent.
                rows: rows
                    .filter((row) => row.canEdit)
                    .map((row) => ({
                        id: row.id,
                        tanggal: row.tanggal,
                        jenis: row.jenis,
                        durasi: row.durasi,
                        uraian_kondisi: row.uraian_kondisi,
                        jam_mulai: row.jam_mulai,
                        jam_selesai: row.jam_selesai,
                        shift: row.shift,
                        jam_kejadian: row.jam_kejadian,
                        machine_id: row.machine_id,
                        peralatan: row.peralatan,
                        kronologi: row.kronologi,
                        tl_pendek_sr: row.tl_pendek_sr,
                        tl_pendek_flm: row.tl_pendek_flm,
                        tl_pendek_lainnya: row.tl_pendek_lainnya,
                        parameter_terkait: row.parameter_terkait,
                        tl_pendek_keterangan: row.tl_pendek_keterangan,
                        tl_panjang: row.tl_panjang,
                        dampak_sistem: row.dampak_sistem,
                        dampak_pembangkit: row.dampak_pembangkit,
                        // The saved photo's path keeps it; a chosen file is uploaded (the request becomes multipart).
                        eviden: row.eviden,
                        ...(row.eviden_file
                            ? { eviden_file: row.eviden_file }
                            : {}),
                    })),
            },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    // Take the saved rows (with the stored photos) back from the server.
                    setRows(
                        (page.props as unknown as Props).entries.map(
                            toSheetRow,
                        ),
                    );
                    setDeletedIds([]);
                    setDirty(false);
                },
                onError: (errs) => {
                    setErrors(errs);
                    const firstEditable = Object.keys(errs)
                        .map((key) => /^rows\.(\d+)\./.exec(key)?.[1])
                        .filter((n): n is string => n !== undefined)
                        .map(Number)
                        .sort((a, b) => a - b)[0];

                    if (firstEditable !== undefined) {
                        let seen = -1;
                        const rowIndex = rows.findIndex(
                            (row) => row.canEdit && ++seen === firstEditable,
                        );

                        if (rowIndex >= 0) {
                            setPage(Math.floor(rowIndex / pageSize) + 1);
                        }
                    }

                    toast.error(
                        Object.values(errs)[0] ??
                            'Periksa kembali isian tabel.',
                    );
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    /** Errors come back indexed by the editable rows sent. */
    const editableIndex = (index: number) =>
        rows.slice(0, index).filter((row) => row.canEdit).length;
    const errorOf = (index: number, field: string) =>
        errors[`rows.${editableIndex(index)}.${field}`];

    const text = (
        index: number,
        row: SheetRow,
        key: TextKey | 'uraian_kondisi' | 'kronologi',
        placeholder?: string,
    ) => {
        const error = errorOf(index, key);

        return (
            <td
                className={cn(
                    sheetTd,
                    'p-1 align-middle whitespace-normal',
                    error &&
                        'bg-destructive/5 ring-1 ring-destructive ring-inset',
                )}
                title={error}
            >
                <AutoWrapCellInput
                    value={row[key]}
                    onChange={(val) => update(index, { [key]: val })}
                    placeholder={placeholder}
                    emptyFallback="–"
                    allowNewlines
                    className="min-h-7 px-1 py-1 focus:bg-yellow-50 dark:focus:bg-yellow-950/40"
                    readOnly={!(row.canEdit && canWrite)}
                />
            </td>
        );
    };

    const pager =
        rows.length > SHEET_PAGE_SIZES[0] ? (
            <div className="flex flex-wrap items-center justify-between gap-2 border-border px-4 py-2 text-[12.5px] text-muted-foreground">
                <div className="flex items-center gap-2">
                    <span>
                        Menampilkan {pageStart + 1}–
                        {Math.min(pageStart + pageSize, rows.length)} dari{' '}
                        {rows.length} laporan
                    </span>
                    <label className="flex items-center gap-1.5">
                        · Baris per halaman
                        <select
                            value={pageSize}
                            onChange={(e) => {
                                const size = Number(e.target.value);
                                // Keep the first row in view when the size changes.
                                setPage(Math.floor(pageStart / size) + 1);
                                setPageSize(size);
                            }}
                            className="h-7 rounded-md border border-border bg-background px-1.5 text-[12.5px] text-foreground"
                            aria-label="Baris per halaman"
                        >
                            {SHEET_PAGE_SIZES.map((size) => (
                                <option key={size} value={size}>
                                    {size}
                                </option>
                            ))}
                        </select>
                    </label>
                </div>
                <div className="flex items-center gap-1">
                    <Button
                        variant="outline"
                        size="sm"
                        className="h-7 gap-1 px-2"
                        onClick={() => setPage(currentPage - 1)}
                        disabled={currentPage <= 1}
                        aria-label="Halaman sebelumnya"
                    >
                        <ChevronLeft className="size-4" />
                        Sebelumnya
                    </Button>
                    {Array.from({ length: pageCount }, (_, i) => i + 1)
                        .filter(
                            (n) =>
                                n === 1 ||
                                n === pageCount ||
                                Math.abs(n - currentPage) <= 1,
                        )
                        .map((n, i, shown) => (
                            <span key={n} className="flex items-center gap-1">
                                {i > 0 && n - shown[i - 1] > 1 && (
                                    <span className="px-0.5">…</span>
                                )}
                                <Button
                                    variant={
                                        n === currentPage
                                            ? 'default'
                                            : 'outline'
                                    }
                                    size="sm"
                                    className="h-7 min-w-7 px-2"
                                    onClick={() => setPage(n)}
                                    aria-current={
                                        n === currentPage ? 'page' : undefined
                                    }
                                >
                                    {n}
                                </Button>
                            </span>
                        ))}
                    <Button
                        variant="outline"
                        size="sm"
                        className="h-7 gap-1 px-2"
                        onClick={() => setPage(currentPage + 1)}
                        disabled={currentPage >= pageCount}
                        aria-label="Halaman berikutnya"
                    >
                        Berikutnya
                        <ChevronRight className="size-4" />
                    </Button>
                </div>
            </div>
        ) : null;

    return (
        <Card className="gap-0 overflow-hidden p-0 py-0">
            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border bg-muted/30 px-4 py-2">
                <span className="text-sm font-semibold">Daftar laporan</span>
                <div className="flex items-center gap-3">
                    {dirty && (
                        <span className="text-[13px] text-amber-600">
                            Ada perubahan belum disimpan.
                        </span>
                    )}
                    {canWrite && (
                        <Button
                            size="sm"
                            onClick={save}
                            disabled={saving || !dirty}
                            className="gap-1.5"
                        >
                            <Save className="size-4" />
                            {saving ? 'Menyimpan…' : 'Simpan'}
                        </Button>
                    )}
                </div>
            </div>
            {pager && <div className="border-b border-border">{pager}</div>}
            <div className="overflow-x-auto">
                <table className="w-full min-w-[2200px] border-collapse border-2 border-black text-xs dark:border-white">
                    <thead className="bg-yellow-200 text-left text-[11px] font-bold text-black uppercase dark:bg-yellow-800 dark:text-yellow-50">
                        <tr>
                            <th
                                rowSpan={2}
                                className="w-10 border border-black px-2 py-2 text-center dark:border-white"
                            >
                                No
                            </th>
                            <th
                                rowSpan={2}
                                className="w-36 border border-black px-2 py-2 dark:border-white"
                            >
                                Tanggal
                            </th>
                            <th
                                rowSpan={2}
                                className="w-28 border border-black px-2 py-2 dark:border-white"
                            >
                                Jenis
                            </th>
                            <th
                                colSpan={4}
                                className="border border-black bg-rose-200 px-2 py-1 text-center dark:border-white dark:bg-rose-900"
                            >
                                Gangguan
                            </th>
                            <th
                                rowSpan={2}
                                className="w-20 border border-black px-2 py-2 dark:border-white"
                            >
                                Durasi (jam)
                            </th>
                            <th
                                rowSpan={2}
                                className="min-w-52 border border-black px-2 py-2 dark:border-white"
                            >
                                Indikasi / uraian
                            </th>
                            <th
                                rowSpan={2}
                                className="min-w-40 border border-black px-2 py-2 dark:border-white"
                            >
                                Parameter terkait
                            </th>
                            <th
                                rowSpan={2}
                                className="min-w-56 border border-black bg-rose-200 px-2 py-2 dark:border-white dark:bg-rose-900"
                            >
                                Kronologi (gangguan)
                            </th>
                            <th
                                colSpan={tindak.length + 1}
                                className="border border-black px-2 py-1 text-center dark:border-white"
                            >
                                TL jangka pendek
                            </th>
                            <th
                                rowSpan={2}
                                className="min-w-40 border border-black px-2 py-2 dark:border-white"
                            >
                                TL jangka panjang
                            </th>
                            <th
                                rowSpan={2}
                                className="min-w-36 border border-black px-2 py-2 dark:border-white"
                            >
                                Dampak sistem
                            </th>
                            <th
                                rowSpan={2}
                                className="min-w-36 border border-black px-2 py-2 dark:border-white"
                            >
                                Dampak pembangkit
                            </th>
                            <th
                                rowSpan={2}
                                className={`w-20 border border-black px-2 py-2 text-center dark:border-white ${evidenceRequired ? REQUIRED_MARK : ''}`}
                            >
                                Eviden
                            </th>
                            <th
                                rowSpan={2}
                                className="w-28 border border-black px-2 py-2 dark:border-white"
                            >
                                Pelapor
                            </th>
                            {canWrite && (
                                <th
                                    rowSpan={2}
                                    className="w-9 border border-black dark:border-white"
                                />
                            )}
                        </tr>
                        <tr>
                            <th className="w-24 border border-black bg-rose-200 px-1 py-1 text-center dark:border-white dark:bg-rose-900">
                                Jam mulai
                            </th>
                            <th className="w-24 border border-black bg-rose-200 px-1 py-1 text-center dark:border-white dark:bg-rose-900">
                                Jam selesai
                            </th>
                            <th className="min-w-32 border border-black bg-rose-200 px-2 py-1 dark:border-white dark:bg-rose-900">
                                Mesin
                            </th>
                            <th className="min-w-36 border border-black bg-rose-200 px-2 py-1 dark:border-white dark:bg-rose-900">
                                Peralatan
                            </th>
                            {tindak.map(([key, label]) => (
                                <th
                                    key={key}
                                    className="w-12 border border-black px-1 py-1 text-center dark:border-white"
                                >
                                    {label}
                                </th>
                            ))}
                            <th className="min-w-36 border border-black px-2 py-1 dark:border-white">
                                Keterangan
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.length === 0 && (
                            <tr>
                                <td
                                    colSpan={19 + tindak.length}
                                    className="border border-black p-6 text-center text-[13px] text-muted-foreground dark:border-white/60"
                                >
                                    Belum ada laporan pada bulan ini.
                                    {canWrite &&
                                        ' Tekan Tambah Baris untuk mengisi.'}
                                </td>
                            </tr>
                        )}
                        {pageRows.map((row, offset) => {
                            const index = pageStart + offset;
                            const editable = row.canEdit && canWrite;
                            const dateError = errorOf(index, 'tanggal');
                            const durasiError = errorOf(index, 'durasi');
                            const evidenError =
                                errorOf(index, 'eviden_file') ??
                                errorOf(index, 'eviden');
                            const gangguanRow = row.jenis === 'gangguan';
                            const computed = gangguanRow
                                ? gangguanHours(row.jam_mulai, row.jam_selesai)
                                : null;
                            const muted = (
                                <div className="px-1.5 py-1.5 text-center text-muted-foreground">
                                    –
                                </div>
                            );
                            const gangguanCell = (
                                field:
                                    | 'jam_mulai'
                                    | 'jam_selesai'
                                    | 'machine_id'
                                    | 'peralatan',
                            ) => {
                                const error = errorOf(index, field);

                                return (
                                    <td
                                        className={cn(
                                            sheetTd,
                                            error &&
                                                'bg-destructive/5 ring-1 ring-destructive ring-inset',
                                        )}
                                        title={error}
                                    >
                                        {!gangguanRow ? (
                                            muted
                                        ) : !editable ? (
                                            <div className="px-1.5 py-1.5">
                                                {field === 'machine_id'
                                                    ? options.machines.find(
                                                          (m) =>
                                                              String(m.id) ===
                                                              row.machine_id,
                                                      )?.name || '–'
                                                    : row[field] || '–'}
                                            </div>
                                        ) : field === 'machine_id' ? (
                                            <PdmCellSelect
                                                value={
                                                    options.machines.find(
                                                        (m) =>
                                                            String(m.id) ===
                                                            row.machine_id,
                                                    )?.name ?? ''
                                                }
                                                onChange={(name) =>
                                                    update(index, {
                                                        machine_id: String(
                                                            options.machines.find(
                                                                (m) =>
                                                                    m.name ===
                                                                    name,
                                                            )?.id ?? '',
                                                        ),
                                                    })
                                                }
                                                options={options.machines.map(
                                                    (m) => m.name,
                                                )}
                                                placeholder="Pilih…"
                                                className="h-8"
                                            />
                                        ) : field === 'peralatan' ? (
                                            <div className="p-1">
                                                <AutoWrapCellInput
                                                    value={row[field]}
                                                    onChange={(val) =>
                                                        update(index, {
                                                            [field]: val,
                                                        })
                                                    }
                                                    placeholder="Mis. cylinder head"
                                                    className="min-h-7 px-1 py-1 focus:bg-yellow-50 dark:focus:bg-yellow-950/40"
                                                />
                                            </div>
                                        ) : (
                                            <Input
                                                type="time"
                                                value={row[field]}
                                                onChange={(e) =>
                                                    update(index, {
                                                        [field]: e.target.value,
                                                    })
                                                }
                                                className={cn(
                                                    sheetCell,
                                                    'h-8 text-center',
                                                )}
                                            />
                                        )}
                                    </td>
                                );
                            };

                            return (
                                <tr key={row.key} className="hover:bg-muted/30">
                                    <td
                                        className={cn(
                                            sheetTd,
                                            'px-1 py-1.5 text-center',
                                        )}
                                    >
                                        {index + 1}
                                    </td>
                                    <td
                                        className={cn(
                                            sheetTd,
                                            dateError &&
                                                'bg-destructive/5 ring-1 ring-destructive ring-inset',
                                        )}
                                        title={dateError}
                                    >
                                        {editable ? (
                                            <div className="flex flex-col">
                                                <Input
                                                    type="date"
                                                    min={`${prefix}-01`}
                                                    max={`${prefix}-${String(lastDay).padStart(2, '0')}`}
                                                    value={row.tanggal}
                                                    onChange={(e) =>
                                                        update(index, {
                                                            tanggal:
                                                                e.target.value,
                                                        })
                                                    }
                                                    className={cn(
                                                        sheetCell,
                                                        'h-8',
                                                    )}
                                                />
                                                {row.jenis === 'abnormal' && (
                                                    <Input
                                                        type="time"
                                                        value={row.jam_kejadian}
                                                        onChange={(e) =>
                                                            update(index, {
                                                                jam_kejadian:
                                                                    e.target
                                                                        .value,
                                                            })
                                                        }
                                                        aria-label={`Jam kejadian baris ${index + 1}`}
                                                        title="Jam kejadian (WITA) untuk sinkronisasi shift Lembar Mutasi"
                                                        className={cn(
                                                            sheetCell,
                                                            'h-7 border-t border-black/20 text-[11px] text-muted-foreground dark:border-white/20',
                                                        )}
                                                    />
                                                )}
                                            </div>
                                        ) : (
                                            <div className="px-1.5 py-1.5 whitespace-nowrap">
                                                <div>
                                                    {row.tanggal
                                                        ? formatDate(
                                                              row.tanggal,
                                                          )
                                                        : '–'}
                                                </div>
                                                {(row.jam_kejadian ||
                                                    row.shift) && (
                                                    <div className="text-[10.5px] text-muted-foreground capitalize">
                                                        {[
                                                            row.jam_kejadian,
                                                            row.shift
                                                                ? `Shift ${row.shift}`
                                                                : '',
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' · ')}
                                                    </div>
                                                )}
                                            </div>
                                        )}
                                    </td>
                                    <td className={sheetTd}>
                                        {editable ? (
                                            <PdmCellSelect
                                                value={options.jenis[row.jenis]}
                                                onChange={(label) =>
                                                    update(index, {
                                                        jenis:
                                                            label ===
                                                            options.jenis
                                                                .abnormal
                                                                ? 'abnormal'
                                                                : 'gangguan',
                                                    })
                                                }
                                                options={Object.values(
                                                    options.jenis,
                                                )}
                                                className={cn(
                                                    'h-8 font-semibold',
                                                    row.jenis === 'gangguan'
                                                        ? 'text-rose-600'
                                                        : 'text-amber-600',
                                                )}
                                            />
                                        ) : (
                                            <div className="px-1.5 py-1.5">
                                                <span
                                                    className={cn(
                                                        'rounded px-1.5 py-0.5 text-[10.5px] font-bold uppercase',
                                                        JENIS_TONE[row.jenis],
                                                    )}
                                                >
                                                    {options.jenis[row.jenis]}
                                                </span>
                                            </div>
                                        )}
                                    </td>
                                    {gangguanCell('jam_mulai')}
                                    {gangguanCell('jam_selesai')}
                                    {gangguanCell('machine_id')}
                                    {gangguanCell('peralatan')}
                                    <td
                                        className={cn(
                                            sheetTd,
                                            durasiError &&
                                                'bg-destructive/5 ring-1 ring-destructive ring-inset',
                                        )}
                                        title={durasiError}
                                    >
                                        {computed !== null ? (
                                            <div
                                                className="px-1.5 py-1.5 text-right font-semibold tabular-nums"
                                                title="Akumulasi dari jam mulai – jam selesai"
                                            >
                                                {computed}
                                            </div>
                                        ) : editable ? (
                                            <Input
                                                type="number"
                                                min="0"
                                                step="0.1"
                                                value={row.durasi}
                                                onChange={(e) =>
                                                    update(index, {
                                                        durasi: e.target.value,
                                                    })
                                                }
                                                placeholder="0"
                                                className={cn(
                                                    sheetCell,
                                                    'h-8 text-right tabular-nums',
                                                )}
                                            />
                                        ) : (
                                            <div className="px-1.5 py-1.5 text-right tabular-nums">
                                                {row.durasi || '–'}
                                            </div>
                                        )}
                                    </td>
                                    {text(
                                        index,
                                        row,
                                        'uraian_kondisi',
                                        'Mis. mesin #2 trip…',
                                    )}
                                    {text(
                                        index,
                                        row,
                                        'parameter_terkait',
                                        'Mis. exhaust 520 °C…',
                                    )}
                                    {gangguanRow ? (
                                        text(
                                            index,
                                            row,
                                            'kronologi',
                                            KRONOLOGI_PLACEHOLDER,
                                        )
                                    ) : (
                                        <td className={sheetTd}>{muted}</td>
                                    )}
                                    {tindak.map(([key, label]) => (
                                        <td
                                            key={key}
                                            className={cn(
                                                sheetTd,
                                                'text-center align-middle',
                                            )}
                                        >
                                            <Checkbox
                                                checked={row[key]}
                                                onCheckedChange={(checked) =>
                                                    update(index, {
                                                        [key]: checked === true,
                                                    })
                                                }
                                                disabled={!editable}
                                                aria-label={`${label} baris ${index + 1}`}
                                            />
                                        </td>
                                    ))}
                                    {text(
                                        index,
                                        row,
                                        'tl_pendek_keterangan',
                                        'No. SR / tindakan…',
                                    )}
                                    {text(index, row, 'tl_panjang')}
                                    {text(index, row, 'dampak_sistem')}
                                    {text(index, row, 'dampak_pembangkit')}
                                    <td
                                        className={cn(
                                            sheetTd,
                                            'p-1 align-middle',
                                            evidenError &&
                                                'bg-destructive/5 ring-1 ring-destructive ring-inset',
                                        )}
                                        title={evidenError}
                                    >
                                        {editable ? (
                                            <EvidencePhotoField
                                                label="Eviden"
                                                url={row.eviden_url}
                                                file={row.eviden_file}
                                                onPick={(file) =>
                                                    update(index, {
                                                        eviden_file: file,
                                                    })
                                                }
                                                onRemove={() =>
                                                    update(index, {
                                                        eviden: null,
                                                        eviden_url: null,
                                                        eviden_file: null,
                                                    })
                                                }
                                                size="sm"
                                                required={evidenceRequired}
                                            />
                                        ) : row.eviden_url ? (
                                            <EvidencePhotoField
                                                label="Eviden"
                                                url={row.eviden_url}
                                                file={null}
                                                onPick={() => {}}
                                                onRemove={() => {}}
                                                disabled
                                                size="sm"
                                            />
                                        ) : (
                                            muted
                                        )}
                                    </td>
                                    <td
                                        className={cn(
                                            sheetTd,
                                            'px-1.5 py-1.5 text-muted-foreground',
                                        )}
                                    >
                                        <div>
                                            {row.input_by ??
                                                (row.id === null
                                                    ? 'Baru'
                                                    : '–')}
                                        </div>
                                        {row.from_patrol && (
                                            <span className="mt-0.5 inline-block rounded bg-sky-500/10 px-1 py-0.5 text-[10px] font-semibold text-sky-700 dark:text-sky-300">
                                                Patrol Check
                                            </span>
                                        )}
                                    </td>
                                    {canWrite && (
                                        <td
                                            className={cn(
                                                sheetTd,
                                                'text-center align-middle',
                                            )}
                                        >
                                            {row.canEdit && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-7 text-muted-foreground hover:text-destructive"
                                                    onClick={() =>
                                                        removeRow(index)
                                                    }
                                                    title="Hapus baris"
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </Button>
                                            )}
                                        </td>
                                    )}
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
            {pager && <div className="border-t border-border">{pager}</div>}
            {canWrite && (
                <div className="flex flex-wrap items-center gap-3 border-t border-border px-4 py-2">
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={addRow}
                        className="gap-1.5"
                    >
                        <Plus className="size-4" />
                        Tambah Baris
                    </Button>
                    <span className="text-[12px] text-muted-foreground">
                        Satu baris = satu kejadian; satu hari boleh lebih dari
                        satu baris. Baris baru tanpa uraian tidak ikut disimpan.
                    </span>
                </div>
            )}
        </Card>
    );
}

/** Today when it falls in the period shown, else the first day of that month. */
function defaultDate(filters: Props['filters'], today: string): string {
    const prefix = `${filters.year}-${String(filters.month).padStart(2, '0')}`;

    return today.startsWith(prefix) ? today : `${prefix}-01`;
}

function EntryDialog({
    entry,
    unitId,
    defaultDate: initialDate,
    options,
    routeMap,
    evidenceRequired,
    onClose,
    onDelete,
    inline = false,
    screen = false,
}: {
    entry: Entry | null;
    unitId: number;
    defaultDate: string;
    options: Props['options'];
    routeMap: KondisiAbnormalRouteMap;
    evidenceRequired: boolean;
    onClose: () => void;
    onDelete?: () => void;
    /** The form right on the page (phones) instead of a dialog. */
    inline?: boolean;
    /** Phones: the form on its own screen, Simpan in the bottom bar (MobileFormScreen). */
    screen?: boolean;
}) {
    const tindak = Object.entries(options.tindak_pendek) as [
        TindakKey,
        string,
    ][];
    const form = useForm<FormData>({
        unit_id: unitId,
        tanggal: entry?.tanggal ?? initialDate,
        jenis: entry?.jenis ?? 'gangguan',
        durasi: entry && entry.durasi > 0 ? String(entry.durasi) : '',
        uraian_kondisi: entry?.uraian_kondisi ?? '',
        tl_pendek_sr: entry?.tl_pendek_sr === 1,
        tl_pendek_flm: entry?.tl_pendek_flm === 1,
        tl_pendek_lainnya: entry?.tl_pendek_lainnya === 1,
        parameter_terkait: entry?.parameter_terkait ?? '',
        tl_pendek_keterangan: entry?.tl_pendek_keterangan ?? '',
        tl_panjang: entry?.tl_panjang ?? '',
        dampak_sistem: entry?.dampak_sistem ?? '',
        dampak_pembangkit: entry?.dampak_pembangkit ?? '',
        jam_mulai: entry?.jam_mulai ?? '',
        jam_selesai: entry?.jam_selesai ?? '',
        shift: entry?.shift ?? '',
        jam_kejadian: entry?.jam_kejadian ?? '',
        machine_id: entry?.machine_id ? String(entry.machine_id) : '',
        peralatan: entry?.peralatan ?? '',
        kronologi: entry?.kronologi ?? '',
        eviden: entry?.eviden ?? null,
        eviden_file: null,
    });
    // The saved photo shows until it is removed or replaced.
    const [evidenUrl, setEvidenUrl] = useState(entry?.eviden_url ?? null);
    const gangguan = form.data.jenis === 'gangguan';
    const computed = gangguan
        ? gangguanHours(form.data.jam_mulai, form.data.jam_selesai)
        : null;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (entry) {
            // A photo only travels in a multipart POST, so the PUT is spoofed.
            form.transform((data) => ({ ...data, _method: 'put' }));
            form.post(routeMap.update(entry.id).url, {
                ...options,
                forceFormData: true,
            });
        } else {
            form.post(routeMap.store().url, options);
        }
    };

    const formId = `kondisi-abnormal-${entry?.id ?? 'new'}`;
    const body = (
        <form
            id={formId}
            onSubmit={submit}
            className="flex min-w-0 flex-col gap-3"
        >
            <div className="grid grid-cols-2 gap-3">
                <Field label="Tanggal" error={form.errors.tanggal}>
                    <Input
                        type="date"
                        value={form.data.tanggal}
                        onChange={(e) =>
                            form.setData('tanggal', e.target.value)
                        }
                        required
                    />
                </Field>
                <Field label="Durasi (jam)" error={form.errors.durasi}>
                    <Input
                        type="number"
                        min="0"
                        step="0.1"
                        inputMode="decimal"
                        value={
                            computed !== null
                                ? String(computed)
                                : form.data.durasi
                        }
                        onChange={(e) => form.setData('durasi', e.target.value)}
                        placeholder="0"
                        readOnly={computed !== null}
                        className={cn(
                            computed !== null && 'bg-muted font-semibold',
                        )}
                    />
                </Field>
            </div>

            <Field label="Jenis" error={form.errors.jenis}>
                <ChoiceChips
                    options={Object.keys(options.jenis)}
                    labels={options.jenis}
                    value={form.data.jenis}
                    onChange={(value) =>
                        value && form.setData('jenis', value as Jenis)
                    }
                    tone={(value) =>
                        value === 'gangguan'
                            ? 'border-rose-600 bg-rose-600 text-white'
                            : 'border-amber-500 bg-amber-500 text-white'
                    }
                />
            </Field>

            {!gangguan && (
                <div className="grid grid-cols-2 gap-3 rounded-lg border border-amber-500/30 bg-amber-500/5 p-3">
                    <Field label="Shift (opsional)" error={form.errors.shift}>
                        <ChoiceChips
                            options={['pagi', 'sore', 'malam']}
                            labels={{
                                pagi: 'Pagi',
                                sore: 'Sore',
                                malam: 'Malam',
                            }}
                            value={form.data.shift}
                            onChange={(value) =>
                                form.setData(
                                    'shift',
                                    value as FormData['shift'],
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Jam kejadian (WITA)"
                        error={form.errors.jam_kejadian}
                    >
                        <Input
                            type="time"
                            value={form.data.jam_kejadian}
                            onChange={(e) =>
                                form.setData('jam_kejadian', e.target.value)
                            }
                        />
                    </Field>
                </div>
            )}

            {gangguan && (
                <div className="grid grid-cols-2 gap-3 rounded-lg border border-rose-500/30 bg-rose-500/5 p-3">
                    <Field label="Jam mulai" error={form.errors.jam_mulai}>
                        <Input
                            type="time"
                            value={form.data.jam_mulai}
                            onChange={(e) =>
                                form.setData('jam_mulai', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Jam selesai" error={form.errors.jam_selesai}>
                        <Input
                            type="time"
                            value={form.data.jam_selesai}
                            onChange={(e) =>
                                form.setData('jam_selesai', e.target.value)
                            }
                        />
                    </Field>
                    <p className="col-span-2 -mt-1 text-[12px] text-muted-foreground">
                        Akumulasi:{' '}
                        <span className="font-semibold text-foreground">
                            {computed !== null ? `${computed} jam` : '–'}
                        </span>
                        {computed !== null &&
                            form.data.jam_selesai <= form.data.jam_mulai &&
                            ' (melewati tengah malam)'}
                    </p>
                    <div className="col-span-2">
                        <Field label="Mesin" error={form.errors.machine_id}>
                            <Select
                                value={form.data.machine_id || undefined}
                                onValueChange={(value) =>
                                    form.setData('machine_id', value)
                                }
                            >
                                <SelectTrigger
                                    className="h-10 w-full text-[13px] text-foreground"
                                    aria-label="Mesin"
                                >
                                    <SelectValue placeholder="Pilih mesin…" />
                                </SelectTrigger>
                                <SelectContent>
                                    {options.machines.map((machine) => (
                                        <SelectItem
                                            key={machine.id}
                                            value={String(machine.id)}
                                        >
                                            {machine.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>
                    </div>
                    <div className="col-span-2">
                        <Field
                            label="Peralatan yang gangguan"
                            error={form.errors.peralatan}
                        >
                            <Input
                                value={form.data.peralatan}
                                onChange={(e) =>
                                    form.setData('peralatan', e.target.value)
                                }
                                placeholder="Mis. cylinder head, turbocharger…"
                            />
                        </Field>
                    </div>
                </div>
            )}

            <Field
                label="Indikasi / uraian kondisi"
                error={form.errors.uraian_kondisi}
            >
                <Textarea
                    value={form.data.uraian_kondisi}
                    onChange={(e) =>
                        form.setData('uraian_kondisi', e.target.value)
                    }
                    rows={2}
                    placeholder="Mis. mesin #2 trip, temperatur exhaust tinggi…"
                    required
                />
            </Field>

            <Field
                label={DETAIL_TEXTS[0].label}
                error={form.errors.parameter_terkait}
            >
                <Textarea
                    value={form.data.parameter_terkait}
                    onChange={(e) =>
                        form.setData('parameter_terkait', e.target.value)
                    }
                    rows={2}
                    placeholder={DETAIL_TEXTS[0].placeholder}
                />
            </Field>

            {gangguan && (
                <Field label="Kronologi gangguan" error={form.errors.kronologi}>
                    <Textarea
                        value={form.data.kronologi}
                        onChange={(e) =>
                            form.setData('kronologi', e.target.value)
                        }
                        rows={3}
                        placeholder={KRONOLOGI_PLACEHOLDER}
                    />
                </Field>
            )}

            <Field label="Tindak lanjut jangka pendek">
                <div className="flex flex-wrap gap-4">
                    {tindak.map(([key, label]) => (
                        <label
                            key={key}
                            className="flex items-center gap-1.5 text-[13px] text-foreground"
                        >
                            <Checkbox
                                checked={form.data[key]}
                                onCheckedChange={(checked) =>
                                    form.setData(key, checked === true)
                                }
                            />
                            {label}
                        </label>
                    ))}
                </div>
            </Field>

            {DETAIL_TEXTS.slice(1).map(({ key, label, placeholder }) => (
                <Field key={key} label={label} error={form.errors[key]}>
                    <Textarea
                        value={form.data[key]}
                        onChange={(e) => form.setData(key, e.target.value)}
                        rows={2}
                        placeholder={placeholder}
                    />
                </Field>
            ))}

            <Field
                label="Eviden (foto)"
                error={form.errors.eviden_file ?? form.errors.eviden}
                required={evidenceRequired}
            >
                <EvidencePhotoField
                    label="Eviden"
                    url={evidenUrl}
                    file={form.data.eviden_file}
                    onPick={(file) => form.setData('eviden_file', file)}
                    onRemove={() => {
                        form.setData((data) => ({
                            ...data,
                            eviden: null,
                            eviden_file: null,
                        }));
                        setEvidenUrl(null);
                    }}
                    required={evidenceRequired}
                />
            </Field>

            {!screen && (
                <DialogFooter className="gap-2 sm:justify-between">
                    {onDelete ? (
                        <Button
                            type="button"
                            variant="ghost"
                            className="text-destructive"
                            onClick={onDelete}
                        >
                            <Trash2 className="size-4" />
                            Hapus
                        </Button>
                    ) : (
                        <span />
                    )}
                    <div className={cn('flex gap-2', inline && 'w-full')}>
                        {!inline && (
                            <Button
                                type="button"
                                variant="secondary"
                                onClick={onClose}
                            >
                                Batal
                            </Button>
                        )}
                        <Button
                            type="submit"
                            size={inline ? 'lg' : 'default'}
                            className={cn(inline && 'w-full')}
                            disabled={
                                form.processing ||
                                form.data.uraian_kondisi.trim() === ''
                            }
                        >
                            {form.processing ? 'Menyimpan…' : 'Simpan'}
                        </Button>
                    </div>
                </DialogFooter>
            )}
        </form>
    );

    if (screen) {
        return (
            <MobileFormScreen
                title={entry ? 'Ubah laporan' : 'Laporan baru'}
                subtitle="Kondisi abnormal / gangguan"
                onBack={onClose}
                formId={formId}
                saving={form.processing}
                saveDisabled={form.data.uraian_kondisi.trim() === ''}
                onDelete={onDelete}
                deleteLabel="Hapus laporan"
            >
                {body}
            </MobileFormScreen>
        );
    }

    if (inline) {
        return body;
    }

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90dvh] max-w-xl overflow-y-auto">
                <DialogTitle>
                    {entry
                        ? 'Ubah laporan'
                        : 'Laporan kondisi abnormal / gangguan'}
                </DialogTitle>
                <DialogDescription>
                    Isi satu laporan untuk setiap kejadian. Satu hari boleh
                    lebih dari satu laporan.
                </DialogDescription>
                {body}
            </DialogContent>
        </Dialog>
    );
}

function Field({
    label,
    error,
    required = false,
    children,
}: {
    label: string;
    error?: string;
    required?: boolean;
    children: ReactNode;
}) {
    return (
        <div className="flex min-w-0 flex-col gap-1 text-[12px] text-muted-foreground">
            <span className={cn('font-medium', required && REQUIRED_MARK)}>
                {label}
            </span>
            {children}
            <InputError message={error} />
        </div>
    );
}

function Tile({
    icon,
    tone,
    label,
    value,
    sub,
    small = false,
}: {
    icon: ReactNode;
    tone: string;
    label: string;
    value: string;
    sub?: string;
    small?: boolean;
}) {
    return (
        <Card className="flex flex-row items-center gap-3 p-3 py-3">
            <span
                className={cn(
                    'flex size-9 shrink-0 items-center justify-center rounded-lg',
                    tone,
                )}
            >
                {icon}
            </span>
            <div className="min-w-0">
                <div className="text-[11px] font-medium text-muted-foreground uppercase">
                    {label}
                </div>
                <div
                    className={cn(
                        'font-bold text-foreground',
                        small ? 'text-[12px]' : 'text-base',
                    )}
                >
                    {value}
                </div>
                {sub && (
                    <div className="text-[11px] text-muted-foreground">
                        {sub}
                    </div>
                )}
            </div>
        </Card>
    );
}

export default function KondisiAbnormalInput(props: Props) {
    return <KondisiAbnormalInputView {...props} />;
}

KondisiAbnormalInput.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Laporan Project Operasi', href: operasiInput.index() },
        {
            title: 'Kondisi Abnormal & Gangguan',
            href: kondisiAbnormalRoutes.index(),
        },
    ],
};
