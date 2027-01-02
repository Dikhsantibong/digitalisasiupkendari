import { Head, router } from '@inertiajs/react';
import {
    CheckCheck,
    ChevronDown,
    Download,
    ImagePlus,
    Plus,
    Save,
    Trash2,
    X,
} from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import { toast } from 'sonner';
import { InputDraftNotice } from '@/components/input-draft-notice';
import { ChoiceChips } from '@/components/mobile/choice-chips';
import { DayStrip } from '@/components/mobile/day-strip';
import {
    EntryBadge,
    MobileEntryCard,
    MobileEntryList,
    MobileFormScreen,
} from '@/components/mobile/entry-flow';
import { MobileModeBar } from '@/components/mobile/mode-bar';
import { StickyActionBar } from '@/components/mobile/sticky-action-bar';
import { EvidencePhotoField } from '@/components/operasi/evidence-photo-field';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { PdmCellSelect } from '@/components/pdm/cell-select';
import { StatusBadge } from '@/components/status-badge';
import { AutoWrapCellInput } from '@/components/ui/auto-wrap-input';
import { Button } from '@/components/ui/button';
import { FilePreviewThumb } from '@/components/ui/file-preview-thumb';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useDragCells } from '@/hooks/use-drag-cells';
import { useEvidenceRequired } from '@/hooks/use-evidence-required';
import { useInputDraft } from '@/hooks/use-input-draft';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { usePermissions } from '@/hooks/use-permissions';
import { confirmLeaveDraft } from '@/lib/confirm-dialog';
import { showValidationErrors } from '@/lib/form-errors';
import { prepareImageFiles } from '@/lib/image-upload';
import { DONE_MARK, DRAG_HINT } from '@/lib/jadwal-mark';
import { REQUIRED_MARK } from '@/lib/required-mark';
import { dashboard } from '@/routes';
import harInput from '@/routes/har/input';
import inputLembar from '@/routes/har/input/lembar';
import harJadwal from '@/routes/har/jadwal';
import jadwalLembar from '@/routes/har/jadwal/lembar';
import type { IdName } from '@/types';

type Field = {
    key: string;
    label: string;
    type: 'text' | 'number';
    position: 'before' | 'after';
    width: number;
    align: 'l' | 'c';
};
type GridColumn = {
    key: string;
    label: string;
    group: string | null;
    sub: string | null;
    is_red: boolean;
};
type Cells = Record<string, Record<string, string>>;
/** The temuan of one "T" cell (Patrol Check Pemeliharaan), as in the Operasi patrol check. */
type Finding = {
    catatan: string;
    tindak_lanjut: '' | 'flm' | 'cm';
    eviden: string | null;
    eviden_url: string | null;
    eviden_file?: File | null;
};
type Row = {
    section: string | null;
    fields: Record<string, string | number | null>;
    cells: Cells;
    findings?: Record<string, Finding>;
};
type Summary = {
    title: string;
    columns: string[];
    rows: (string | number)[][];
} | null;

export type HarLembarPageProps = {
    lembar: {
        key: string;
        title: string;
        description: string;
        menu: 'jadwal' | 'input';
        yearly: boolean;
        per_machine: boolean;
        has_findings?: boolean;
        fixed_items?: boolean;
        fields: Field[];
        grid: GridColumn[];
        cell_type: 'code' | 'pair' | 'mark';
        codes: { code: string; label: string }[];
        lines: { key: string; label: string }[];
        sections: { key: string; title: string | null }[];
        show_count: boolean;
        note_label: string | null;
        legend_title: string;
    };
    kop_lines: string[];
    unit: IdName;
    filters: {
        unit_id: number;
        month: number;
        year: number;
        machine_id: number | null;
    };
    options: { units: IdName[]; years: number[]; machines: IdName[] };
    rows: Row[];
    catatan: string;
    evidence?: { path: string; url: string }[];
    supports_evidence?: boolean;
    summary: Summary;
    has_saved: boolean;
    can_write: boolean;
    can_manage_items?: boolean;
};

const MAX_EVIDENCE_PHOTOS = 6;

const th = 'border border-black px-0.5 py-1 dark:border-white/60';
const td = 'h-8 border border-black dark:border-white/60';
const cellInput =
    'h-8 rounded-none border-0 bg-transparent px-1 text-xs shadow-none focus:bg-yellow-50 focus-visible:border-0 focus-visible:ring-0 dark:focus:bg-yellow-950/40';

const EMPTY_FINDING: Finding = {
    catatan: '',
    tindak_lanjut: '',
    eviden: null,
    eviden_url: null,
    eviden_file: null,
};

/** PHP sends an empty cell map as a JSON array. */
const normalize = (rows: Row[], lines: { key: string }[]): Row[] =>
    rows.map((row) => ({
        ...row,
        fields: Array.isArray(row.fields) ? {} : row.fields,
        findings:
            !row.findings || Array.isArray(row.findings) ? {} : row.findings,
        cells: Object.fromEntries(
            lines.map((line) => [
                line.key,
                Array.isArray(row.cells?.[line.key]) || !row.cells?.[line.key]
                    ? {}
                    : row.cells[line.key],
            ]),
        ),
    }));

/**
 * Shared page of the HAR matrix sheets (App\Support\HarLembar) — Jadwal
 * Inventarisasi Tools & Material, Jadwal Pemeriksaan Instalasi Blackstart,
 * Laporan Patrol Check Pemeliharaan. Each has its own thin page at
 * resources/js/pages/har/{menu}/{key}/index.tsx rendering this component.
 */
export function HarLembarPage({
    lembar,
    kop_lines,
    unit,
    filters,
    options,
    rows: initialRows,
    catatan: initialCatatan,
    evidence: initialEvidence = [],
    supports_evidence = false,
    summary,
    has_saved,
    can_write,
    can_manage_items,
}: HarLembarPageProps) {
    const [rows, setRows] = useState<Row[]>(() =>
        normalize(initialRows, lembar.lines),
    );
    const [catatan, setCatatan] = useState(initialCatatan);
    const [keptEvidence, setKeptEvidence] =
        useState<{ path: string; url: string }[]>(initialEvidence);
    const [uploads, setUploads] = useState<File[]>([]);
    const [preparingPhotos, setPreparingPhotos] = useState(false);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const compact = useCompactLayout();
    const findingPhotoRequired = useEvidenceRequired('har-patrol-temuan');
    const patrolPhotoRequired = useEvidenceRequired('har-patrol-bulanan');
    // Phone: a jadwal sheet opens read-only; "Ubah Jadwal" switches to the input layout.
    const [mobileEditing, setMobileEditing] = useState(false);
    // Phone: one section open at a time; a row's detail fields open on demand.
    const [openSection, setOpenSection] = useState<string | null>(null);
    const [detailRow, setDetailRow] = useState<number | null>(null);
    // Phone (fixed-item sheets, e.g. Patrol Check): the checked dates as cards, or one date's form.
    const [checkFormOpen, setCheckFormOpen] = useState(false);
    const { can } = usePermissions();
    // Phone layout edits one grid column (a date / week) at a time; start on today's date when shown.
    const [selectedColumn, setSelectedColumn] = useState<string>(() => {
        const now = new Date();
        const sameYear = now.getFullYear() === filters.year;
        const today =
            sameYear && now.getMonth() + 1 === filters.month
                ? String(now.getDate())
                : null;
        // Yearly sheets (m{bulan}w{minggu} columns, e.g. Pemeriksaan Blackstart): this week, not January's first.
        const thisWeek = sameYear
            ? `m${now.getMonth() + 1}w${Math.min(4, Math.ceil(now.getDate() / 7))}`
            : null;

        return (
            (
                lembar.grid.find((c) => c.key === thisWeek) ??
                lembar.grid.find((c) => c.label === today) ??
                lembar.grid[0]
            )?.key ?? ''
        );
    });

    const fixedItems = Boolean(lembar.fixed_items);
    const canManageItems = Boolean(
        can_write && !fixedItems && (can_manage_items ?? false),
    );
    const routes = lembar.menu === 'input' ? inputLembar : jadwalLembar;
    const before = lembar.fields.filter((f) => f.position === 'before');
    const after = lembar.fields.filter((f) => f.position === 'after');
    const multiLine = lembar.lines.length > 1;
    const pair = lembar.cell_type === 'pair';
    const codes = lembar.codes.map((c) => c.code);
    /** The code as the cells show it: a mark is stored as 1 and shown as a tick. */
    const shownCode = (code: string) =>
        lembar.cell_type === 'mark' ? DONE_MARK : code;
    const hasGroups = lembar.grid.some((c) => c.group);
    const hasSub = lembar.grid.some((c) => c.sub);
    const headRows =
        1 + (hasGroups ? 1 : 0) + (hasSub ? 1 : 0) + (pair ? 1 : 0);
    const perColumn = pair ? codes.length : 1;
    const totalCols =
        1 +
        before.length +
        (multiLine ? 1 : 0) +
        lembar.grid.length * perColumn +
        (lembar.show_count ? 1 : 0) +
        after.length +
        (canManageItems ? 1 : 0);
    const groups = lembar.grid.reduce<{ label: string; span: number }[]>(
        (list, column) => {
            const last = list[list.length - 1];

            if (last && last.label === column.group) {
                last.span++;
            } else {
                list.push({ label: column.group ?? '', span: 1 });
            }

            return list;
        },
        [],
    );
    const periodLabel = lembar.yearly
        ? `Tahun ${filters.year}`
        : `${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`;
    const machineName = options.machines.find(
        (m) => m.id === filters.machine_id,
    )?.name;
    const grandTotal = rows.reduce(
        (sum, row) =>
            sum +
            lembar.lines.reduce(
                (s, line) => s + Object.keys(row.cells[line.key] ?? {}).length,
                0,
            ),
        0,
    );
    const query = {
        unit_id: filters.unit_id,
        month: filters.month,
        year: filters.year,
        ...(lembar.per_machine && filters.machine_id
            ? { machine_id: filters.machine_id }
            : {}),
    };

    const touch = () => setDirty(true);

    // Unsaved input, eviden photos included, stays a draft on this device (user, 2026-12-16).
    const savedDraft = useMemo(
        () => ({
            rows: normalize(initialRows, lembar.lines),
            catatan: initialCatatan,
            evidence: initialEvidence,
            uploads: [] as File[],
        }),
        [initialRows, lembar.lines, initialCatatan, initialEvidence],
    );
    const draft = useInputDraft({
        key: `har-lembar:${lembar.key}:${JSON.stringify(filters)}`,
        value: { rows, catatan, evidence: keptEvidence, uploads },
        pristine: savedDraft,
        onRestore: (value) => {
            setRows(value.rows);
            setCatatan(value.catatan);
            setKeptEvidence(value.evidence);
            setUploads(value.uploads ?? []);
            setDirty(value !== savedDraft);
        },
        enabled: can_write,
        dirty,
    });

    const visit = async (patch: Partial<HarLembarPageProps['filters']>) => {
        if (dirty && !(await confirmLeaveDraft())) {
            return;
        }

        router.get(
            routes.index(lembar.key).url,
            { ...query, ...patch },
            { preserveScroll: true },
        );
    };

    const setField = (index: number, key: string, value: string) => {
        setRows((current) =>
            current.map((row, i) =>
                i === index
                    ? {
                          ...row,
                          fields: {
                              ...row.fields,
                              [key]: value === '' ? null : value,
                          },
                      }
                    : row,
            ),
        );
        touch();
    };

    const dragCell = useDragCells(can_write);

    const setCell = (
        index: number,
        line: string,
        column: string,
        value: string,
    ) => {
        setRows((current) =>
            current.map((row, i) => {
                if (i !== index) {
                    return row;
                }

                const next = { ...row.cells[line] };

                if (value === '') {
                    delete next[column];
                } else {
                    next[column] = value;
                }

                return { ...row, cells: { ...row.cells, [line]: next } };
            }),
        );
        touch();
    };

    const hasFindings = Boolean(lembar.has_findings);
    const troubleCode = codes[1] ?? 'T';

    const setFinding = (
        index: number,
        column: string,
        patch: Partial<Finding>,
    ) => {
        setRows((current) =>
            current.map((row, i) =>
                i === index
                    ? {
                          ...row,
                          findings: {
                              ...row.findings,
                              [column]: {
                                  ...EMPTY_FINDING,
                                  ...row.findings?.[column],
                                  ...patch,
                              },
                          },
                      }
                    : row,
            ),
        );
        touch();
    };

    /** Tindak lanjut, alasan and eviden photo of one "T" cell. */
    const findingPanel = (
        index: number,
        column: GridColumn,
        title?: string,
    ) => {
        const row = rows[index];
        const finding = { ...EMPTY_FINDING, ...row?.findings?.[column.key] };
        const name = String(row?.fields[before[0]?.key ?? 'peralatan'] ?? '');
        const followUp = (value: 'flm' | 'cm', label: string, on: string) => (
            <button
                type="button"
                disabled={!can_write}
                onClick={() =>
                    setFinding(index, column.key, { tindak_lanjut: value })
                }
                aria-pressed={finding.tindak_lanjut === value}
                className={`min-h-8 flex-1 rounded-md border px-2 text-xs font-semibold transition ${
                    finding.tindak_lanjut === value
                        ? on
                        : 'border-border bg-background text-foreground'
                }`}
            >
                {label}
            </button>
        );

        return (
            <div className="flex flex-col gap-2 rounded-lg border border-rose-300 bg-rose-50/70 p-2.5 dark:border-rose-700/60 dark:bg-rose-950/30">
                {title && (
                    <p className="text-[12px] font-semibold text-rose-900 dark:text-rose-200">
                        {title}
                    </p>
                )}
                <div className="flex items-center gap-1.5">
                    {followUp(
                        'flm',
                        'FLM (Non Rutin)',
                        'border-sky-700 bg-sky-700 text-white',
                    )}
                    {followUp(
                        'cm',
                        'CM (Abnormal/Gangguan)',
                        'border-amber-600 bg-amber-600 text-white',
                    )}
                </div>
                <Input
                    value={finding.catatan}
                    disabled={!can_write}
                    maxLength={500}
                    aria-label={`Alasan tidak normal ${name} tanggal ${column.label}`}
                    placeholder="Uraian alasan tidak normal / tindakan awal..."
                    onChange={(e) =>
                        setFinding(index, column.key, {
                            catatan: e.target.value,
                        })
                    }
                    className="h-8 bg-background text-[12.5px]"
                />
                <div className="flex items-center justify-between gap-2">
                    <span
                        className={`text-[11.5px] font-semibold text-rose-900 dark:text-rose-200 ${findingPhotoRequired ? REQUIRED_MARK : ''}`}
                    >
                        Eviden Foto
                    </span>
                    <EvidencePhotoField
                        label={`Eviden ${name} tanggal ${column.label}`}
                        url={finding.eviden_file ? null : finding.eviden_url}
                        file={finding.eviden_file ?? null}
                        onPick={(file) =>
                            setFinding(index, column.key, {
                                eviden_file: file,
                            })
                        }
                        onRemove={() =>
                            setFinding(index, column.key, {
                                eviden: null,
                                eviden_url: null,
                                eviden_file: null,
                            })
                        }
                        disabled={!can_write}
                        size="sm"
                        required={findingPhotoRequired}
                    />
                </div>
            </div>
        );
    };

    const addRow = (section: string | null) => {
        setRows((current) => {
            const last = current.map((row) => row.section).lastIndexOf(section);
            const next = [...current];
            next.splice(last + 1, 0, {
                section,
                fields: {},
                cells: Object.fromEntries(
                    lembar.lines.map((line) => [line.key, {}]),
                ),
            });

            return next;
        });
        touch();
    };

    const removeRow = (index: number) => {
        setRows((current) => current.filter((_, i) => i !== index));
        touch();
    };

    const markColumnNormal = (colKey: string) => {
        if (!can_write || !codes[0]) {
            return;
        }

        const normalCode = codes[0];
        const lineKey = lembar.lines[0]?.key ?? 'main';
        setRows((current) =>
            current.map((row) => ({
                ...row,
                cells: {
                    ...row.cells,
                    [lineKey]: {
                        ...(row.cells[lineKey] ?? {}),
                        [colKey]: normalCode,
                    },
                },
            })),
        );
        touch();
    };

    const markTodayNormal = () => {
        if (!can_write || !codes[0]) {
            return;
        }

        const now = new Date();
        const currentYear = now.getFullYear();
        const currentMonth = now.getMonth() + 1;
        const currentDay = String(now.getDate());
        const todayCol = lembar.grid.find((c) => c.label === currentDay);

        if (
            filters.year !== currentYear ||
            filters.month !== currentMonth ||
            !todayCol
        ) {
            toast.info(
                `Aksi cepat hanya berlaku untuk periode bulan berjalan (${OPERASI_MONTHS[currentMonth - 1]} ${currentYear}).`,
            );

            return;
        }

        markColumnNormal(todayCol.key);
        toast.success(
            `Semua peralatan berhasil ditandai Normal (${codes[0]}) untuk tanggal ${currentDay}.`,
        );
    };

    const addEvidencePhotos = async (files: FileList | File[] | null) => {
        const list = Array.from(files ?? []);

        if (list.length === 0) {
            return;
        }

        const room = MAX_EVIDENCE_PHOTOS - keptEvidence.length - uploads.length;

        if (room <= 0) {
            return;
        }

        setPreparingPhotos(true);

        try {
            const ready = await prepareImageFiles(list, room);

            if (ready.length > 0) {
                setUploads((current) =>
                    [...current, ...ready].slice(0, MAX_EVIDENCE_PHOTOS),
                );
                touch();
            }
        } finally {
            setPreparingPhotos(false);
        }
    };

    // Desktop: every "T" cell of the month, by date then item, with its temuan.
    const desktopFindings = hasFindings
        ? lembar.grid.flatMap((column) =>
              rows.flatMap((row, index) =>
                  row.cells.main?.[column.key] === troubleCode
                      ? [
                            {
                                index,
                                column,
                                name: String(
                                    row.fields[before[0]?.key ?? 'peralatan'] ??
                                        '',
                                ),
                            },
                        ]
                      : [],
              ),
          )
        : [];

    const evidenceBlock = () => {
        if (!supports_evidence) {
            return null;
        }

        const room = MAX_EVIDENCE_PHOTOS - keptEvidence.length - uploads.length;

        return (
            <div className="flex flex-col gap-2 rounded-lg border border-border bg-card p-3">
                <div className="flex items-center justify-between gap-2">
                    <span className="text-xs font-semibold text-foreground">
                        Eviden Foto Patrol Check (
                        {patrolPhotoRequired ? 'wajib, ' : ''}maks.{' '}
                        {MAX_EVIDENCE_PHOTOS} foto)
                    </span>
                    <div className="flex items-center gap-2 text-[11px] text-muted-foreground">
                        {preparingPhotos && (
                            <span className="font-medium text-primary">
                                Memproses foto…
                            </span>
                        )}
                        {!preparingPhotos && uploads.length > 0 && (
                            <span className="font-medium text-amber-600 dark:text-amber-400">
                                Belum disimpan
                            </span>
                        )}
                        <span>
                            {keptEvidence.length + uploads.length} /{' '}
                            {MAX_EVIDENCE_PHOTOS}
                        </span>
                    </div>
                </div>
                <div className="flex flex-wrap gap-2">
                    {keptEvidence.map((item, idx) => (
                        <div key={item.path} className="relative">
                            <a
                                href={item.url}
                                target="_blank"
                                rel="noreferrer"
                                title="Lihat foto eviden"
                            >
                                <img
                                    src={item.url}
                                    alt={`Eviden ${idx + 1}`}
                                    className="size-20 rounded-md border border-border object-cover"
                                />
                            </a>
                            {can_write && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        setKeptEvidence((current) =>
                                            current.filter((_, i) => i !== idx),
                                        );
                                        touch();
                                    }}
                                    className="absolute -top-1.5 -right-1.5 rounded-full bg-destructive p-0.5 text-white"
                                    aria-label="Hapus foto eviden"
                                >
                                    <X className="size-3" />
                                </button>
                            )}
                        </div>
                    ))}
                    {uploads.map((file, idx) => (
                        <div key={`${file.name}-${idx}`} className="relative">
                            <FilePreviewThumb
                                file={file}
                                alt={file.name}
                                className="size-20 rounded-md border object-cover ring-2 ring-amber-400"
                            />
                            <button
                                type="button"
                                onClick={() => {
                                    setUploads((current) =>
                                        current.filter((_, i) => i !== idx),
                                    );
                                    touch();
                                }}
                                className="absolute -top-1.5 -right-1.5 rounded-full bg-destructive p-0.5 text-white"
                                aria-label="Batalkan foto eviden"
                            >
                                <X className="size-3" />
                            </button>
                        </div>
                    ))}
                    {can_write && room > 0 && (
                        <label
                            className={`flex size-20 flex-col items-center justify-center gap-1 rounded-md border border-dashed border-input text-[11px] text-muted-foreground ${preparingPhotos ? 'cursor-wait opacity-60' : 'cursor-pointer hover:bg-muted'}`}
                        >
                            <ImagePlus className="size-4" />
                            {preparingPhotos ? 'Proses…' : `Foto (${room})`}
                            <input
                                type="file"
                                accept="image/*"
                                multiple
                                disabled={preparingPhotos}
                                className="sr-only"
                                onChange={(e) => {
                                    const picked = Array.from(
                                        e.target.files ?? [],
                                    );
                                    e.target.value = '';
                                    void addEvidencePhotos(picked);
                                }}
                            />
                        </label>
                    )}
                </div>
            </div>
        );
    };

    const save = (onSaved?: () => void) => {
        // A cell newly set to "T" needs its tindak lanjut (FLM / CM), as in the Operasi patrol check.
        // A "T" saved before temuan existed is left as it was.
        if (hasFindings) {
            const saved = normalize(initialRows, lembar.lines);
            const missing = rows.flatMap((row, index) =>
                Object.entries(row.cells.main ?? {})
                    .filter(
                        ([column, code]) =>
                            code === troubleCode &&
                            !row.findings?.[column]?.tindak_lanjut &&
                            saved[index]?.cells.main?.[column] !== troubleCode,
                    )
                    .map(
                        ([column]) =>
                            `${String(row.fields[before[0]?.key ?? 'peralatan'] ?? '')} (tgl ${lembar.grid.find((c) => c.key === column)?.label ?? column})`,
                    ),
            );

            if (missing.length > 0) {
                toast.error(
                    `Pilih tindak lanjut (FLM atau CM) untuk temuan tidak normal: ${missing.slice(0, 3).join(', ')}${missing.length > 3 ? ` dan ${missing.length - 3} lainnya` : ''}.`,
                );

                return;
            }
        }

        // Temuan photos go as finding_files[row][column]; only cells still "T" keep one.
        const findingFiles: Record<number, Record<string, File>> = {};
        const sentRows = rows.map((row, index) => {
            if (!hasFindings || !row.findings) {
                return row;
            }

            const findings: Record<string, Finding> = {};

            Object.entries(row.findings).forEach(([column, finding]) => {
                const { eviden_file: file, ...rest } = finding;
                findings[column] = rest;

                if (file && row.cells.main?.[column] === troubleCode) {
                    findingFiles[index] = {
                        ...findingFiles[index],
                        [column]: file,
                    };
                }
            });

            return { ...row, findings };
        });
        const hasFindingFiles = Object.keys(findingFiles).length > 0;
        const hasFiles = uploads.length > 0 || hasFindingFiles;
        const payload = hasFiles
            ? {
                  ...query,
                  rows_json: JSON.stringify(sentRows),
                  ...(hasFindingFiles ? { finding_files: findingFiles } : {}),
                  catatan,
                  ...(supports_evidence
                      ? {
                            keep_evidence: keptEvidence.map((e) => e.path),
                            evidence_files: uploads,
                        }
                      : {}),
              }
            : {
                  ...query,
                  rows: sentRows,
                  catatan,
                  ...(supports_evidence
                      ? { keep_evidence: keptEvidence.map((e) => e.path) }
                      : {}),
              };

        setSaving(true);
        router.post(routes.store(lembar.key).url, payload, {
            forceFormData: hasFiles,
            preserveScroll: true,
            onSuccess: (page) => {
                const props = page.props as unknown as HarLembarPageProps;
                setRows(normalize(props.rows, lembar.lines));
                setKeptEvidence(props.evidence ?? []);
                setUploads([]);
                setDirty(false);
                draft.clear();
                onSaved?.();
            },
            onError: (errors) => showValidationErrors(errors),
            onFinish: () => setSaving(false),
        });
    };

    const cellEditor = (
        index: number,
        line: string,
        column: GridColumn,
        value: string,
    ) => {
        if (lembar.cell_type === 'code') {
            return (
                <PdmCellSelect
                    value={value}
                    onChange={(v) => setCell(index, line, column.key, v)}
                    options={codes}
                    className="justify-center"
                    disabled={!can_write}
                />
            );
        }

        if (pair) {
            return codes.map((code) => (
                <td
                    key={code}
                    {...dragCell({
                        value: value === code,
                        next: value !== code,
                        group: `${line}-${code}`,
                        // Dragging N never undoes a T, which has its temuan; a click does.
                        locked: code !== troubleCode && value === troubleCode,
                        apply: (on) =>
                            setCell(index, line, column.key, on ? code : ''),
                    })}
                    className={`${td} p-0 text-center select-none ${column.is_red ? 'bg-red-500/25' : ''}`}
                >
                    <button
                        type="button"
                        disabled={!can_write}
                        aria-pressed={value === code}
                        aria-label={`${code} tanggal ${column.label}`}
                        className={`h-6 w-full text-[10px] font-bold transition-colors disabled:cursor-not-allowed ${
                            value === code
                                ? code === codes[0]
                                    ? 'bg-emerald-600 text-white'
                                    : 'bg-rose-600 text-white'
                                : 'text-transparent hover:bg-muted hover:text-muted-foreground'
                        }`}
                    >
                        {code}
                    </button>
                </td>
            ));
        }

        return (
            <button
                type="button"
                {...dragCell({
                    value,
                    next: value === '1' ? '' : '1',
                    apply: (status) => setCell(index, line, column.key, status),
                    group: line,
                })}
                disabled={!can_write}
                aria-pressed={value === '1'}
                aria-label={`Minggu ${column.label} ${column.group ?? ''}`}
                className={`h-7 w-full text-xs font-bold transition-colors disabled:cursor-not-allowed ${value === '1' ? 'bg-primary/15 text-primary' : 'text-transparent hover:bg-muted hover:text-muted-foreground'}`}
            >
                {value === '1' ? DONE_MARK : ''}
            </button>
        );
    };

    const fieldCell = (field: Field, index: number, row: Row) => {
        if (!canManageItems) {
            return (
                <td
                    key={field.key}
                    className={`${td} px-2 py-1 align-middle text-xs whitespace-normal ${field.align === 'c' ? 'text-center' : ''}`}
                    rowSpan={lembar.lines.length}
                    style={{ minWidth: field.width }}
                >
                    {row.fields[field.key] ?? ''}
                </td>
            );
        }

        return (
            <td
                key={field.key}
                className={`${td} p-0 align-middle whitespace-normal`}
                rowSpan={lembar.lines.length}
                style={{ minWidth: field.width }}
            >
                {field.type === 'number' ? (
                    <Input
                        type="number"
                        value={row.fields[field.key] ?? ''}
                        onChange={(e) =>
                            setField(index, field.key, e.target.value)
                        }
                        className={`${cellInput} ${field.align === 'c' ? 'text-center' : ''}`}
                        disabled={!canManageItems}
                        aria-label={`${field.label} baris ${index + 1}`}
                    />
                ) : (
                    <AutoWrapCellInput
                        value={String(row.fields[field.key] ?? '')}
                        onChange={(value) => setField(index, field.key, value)}
                        className={`px-1.5 py-1 text-xs focus:bg-yellow-50 dark:focus:bg-yellow-950/40 ${field.align === 'c' ? 'text-center' : ''}`}
                        disabled={!canManageItems}
                        ariaLabel={`${field.label} baris ${index + 1}`}
                    />
                )}
            </td>
        );
    };

    if (compact && fixedItems) {
        const column =
            lembar.grid.find((c) => c.key === selectedColumn) ?? lembar.grid[0];
        const lineKey = lembar.lines[0]?.key ?? 'main';
        const labelFieldKey = before[0]?.key ?? 'peralatan';
        const checkedColumns = lembar.grid.filter((c) =>
            rows.some((row) =>
                lembar.lines.some((line) => row.cells[line.key]?.[c.key]),
            ),
        );

        return (
            <>
                <Head title={`${lembar.title} - ${unit.name}`} />
                <InputDraftNotice draft={draft} className="mx-3 mt-3" />
                {!checkFormOpen ? (
                    <MobileEntryList
                        heading={`${lembar.title} ${periodLabel}`}
                        count={checkedColumns.length}
                        empty={`Belum ada ${lembar.title.toLowerCase()} ${periodLabel}. Tekan Tambah untuk mengisi.`}
                        canWrite={
                            can_write &&
                            !(lembar.per_machine && !filters.machine_id)
                        }
                        onAdd={() => {
                            const now = new Date();
                            const today =
                                now.getFullYear() === filters.year &&
                                now.getMonth() + 1 === filters.month
                                    ? lembar.grid.find(
                                          (c) =>
                                              c.label === String(now.getDate()),
                                      )
                                    : undefined;

                            if (today) {
                                setSelectedColumn(today.key);
                            }

                            setCheckFormOpen(true);
                        }}
                        onSave={() => save()}
                        saving={saving}
                        dirty={dirty && !preparingPhotos}
                        above={
                            <>
                                {lembar.per_machine && (
                                    <OperasiSelect
                                        label="Mesin"
                                        value={String(filters.machine_id ?? '')}
                                        onChange={(v) =>
                                            visit({ machine_id: Number(v) })
                                        }
                                        options={options.machines.map((m) => ({
                                            value: String(m.id),
                                            label: m.name,
                                        }))}
                                        className="w-full"
                                    />
                                )}

                                {lembar.per_machine &&
                                    options.machines.length === 0 && (
                                        <p className="text-[13px] text-amber-600">
                                            Unit ini belum punya data mesin —
                                            tambahkan di Master Mesin.
                                        </p>
                                    )}
                            </>
                        }
                    >
                        {checkedColumns.map((c) => {
                            const marks = rows
                                .map((row) => row.cells[lineKey]?.[c.key])
                                .filter(Boolean);
                            const trouble = marks.filter(
                                (code) => code !== codes[0],
                            ).length;

                            return (
                                <MobileEntryCard
                                    key={c.key}
                                    title={`${c.sub ? `${c.sub}, ` : ''}${c.label} ${periodLabel}`}
                                    badge={
                                        <EntryBadge
                                            tone={
                                                trouble > 0 ? 'danger' : 'done'
                                            }
                                        >
                                            {trouble > 0
                                                ? `${trouble} ${codes[1] ?? 'T'}`
                                                : 'Normal'}
                                        </EntryBadge>
                                    }
                                    meta={[
                                        [
                                            'Diperiksa',
                                            `${marks.length} / ${rows.length} item`,
                                        ],
                                    ]}
                                    onClick={() => {
                                        setSelectedColumn(c.key);
                                        setCheckFormOpen(true);
                                    }}
                                />
                            );
                        })}
                    </MobileEntryList>
                ) : (
                    <MobileFormScreen
                        title={
                            column
                                ? `${column.sub ? `${column.sub}, ` : ''}${column.label} ${periodLabel}`
                                : lembar.title
                        }
                        subtitle={`${lembar.title}${machineName ? ` · ${machineName}` : ''}`}
                        onBack={() => setCheckFormOpen(false)}
                        canWrite={can_write}
                        onSave={() => save(() => setCheckFormOpen(false))}
                        saving={saving}
                        saveDisabled={
                            !dirty ||
                            preparingPhotos ||
                            (lembar.per_machine && !filters.machine_id)
                        }
                    >
                        {/* A daily sheet has no date strip (user, 2026-12-22): Tambah opens today, a card its own
                            day and the title names it. Weekly / other columns keep the strip to pick one. */}
                        {!lembar.grid.every((c) => /^\d+$/.test(c.label)) && (
                            <DayStrip
                                items={lembar.grid.map((c) => ({
                                    key: c.key,
                                    label: c.label,
                                    sub: c.sub ?? c.group,
                                    isRed: c.is_red,
                                    done: rows.some((row) =>
                                        lembar.lines.some(
                                            (line) =>
                                                row.cells[line.key]?.[c.key],
                                        ),
                                    ),
                                }))}
                                value={column?.key ?? ''}
                                onChange={setSelectedColumn}
                            />
                        )}

                        {column && (
                            <>
                                <div className="flex items-center justify-between gap-2 px-0.5">
                                    <p className="text-[12.5px] text-muted-foreground">
                                        Tandai setiap item yang diperiksa
                                    </p>
                                    {can_write && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                markColumnNormal(column.key)
                                            }
                                            className="border-emerald-600/40 text-emerald-700 dark:text-emerald-400"
                                        >
                                            <CheckCheck className="size-4" />
                                            Semua Normal
                                        </Button>
                                    )}
                                </div>

                                {lembar.sections.map((section) => {
                                    const sectionEntries = rows
                                        .map((row, index) => ({ row, index }))
                                        .filter(
                                            ({ row }) =>
                                                row.section === section.key,
                                        );

                                    return (
                                        <div
                                            key={section.key}
                                            className="list-rise flex flex-col gap-2 rounded-xl border border-border bg-card p-3"
                                        >
                                            {section.title && (
                                                <p className="text-[12px] font-semibold tracking-wide text-muted-foreground uppercase">
                                                    {section.title}
                                                </p>
                                            )}
                                            {sectionEntries.map(
                                                ({ row, index }) => (
                                                    <div
                                                        key={`${section.key}-${index}`}
                                                        className="flex flex-col gap-2 border-t border-border pt-2 first-of-type:border-t-0 first-of-type:pt-0"
                                                    >
                                                        <div className="flex items-center justify-between gap-3">
                                                            <span className="min-w-0 flex-1 text-[13.5px] text-foreground">
                                                                {String(
                                                                    row.fields[
                                                                        labelFieldKey
                                                                    ] ?? '',
                                                                )}
                                                            </span>
                                                            <ChoiceChips
                                                                options={codes}
                                                                value={
                                                                    row.cells[
                                                                        lineKey
                                                                    ]?.[
                                                                        column
                                                                            .key
                                                                    ] ?? ''
                                                                }
                                                                onChange={(v) =>
                                                                    setCell(
                                                                        index,
                                                                        lineKey,
                                                                        column.key,
                                                                        v,
                                                                    )
                                                                }
                                                                disabled={
                                                                    !can_write
                                                                }
                                                                tone={(code) =>
                                                                    code ===
                                                                    codes[0]
                                                                        ? 'border-emerald-600 bg-emerald-600 text-white'
                                                                        : 'border-rose-600 bg-rose-600 text-white'
                                                                }
                                                            />
                                                        </div>
                                                        {hasFindings &&
                                                            row.cells[
                                                                lineKey
                                                            ]?.[column.key] ===
                                                                troubleCode &&
                                                            findingPanel(
                                                                index,
                                                                column,
                                                            )}
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                    );
                                })}
                            </>
                        )}

                        {lembar.note_label && (
                            <label className="flex flex-col gap-1.5 text-[12px] text-muted-foreground">
                                Catatan bulan ini
                                <Textarea
                                    id="catatan"
                                    value={catatan}
                                    onChange={(e) => {
                                        setCatatan(e.target.value);
                                        touch();
                                    }}
                                    disabled={!can_write}
                                    rows={3}
                                    placeholder="Catatan teknis atau temuan selama patrol check…"
                                />
                            </label>
                        )}

                        {evidenceBlock()}
                    </MobileFormScreen>
                )}
            </>
        );
    }

    if (compact) {
        const column =
            lembar.grid.find((c) => c.key === selectedColumn) ?? lembar.grid[0];
        const viewing = lembar.menu === 'jadwal' && !mobileEditing;
        const codeLabel = (code: string) =>
            lembar.codes.find((c) => c.code === code)?.label;
        const mobileField = (field: Field, index: number, row: Row) =>
            viewing || !canManageItems ? (
                <div
                    key={field.key}
                    className="flex flex-col gap-0.5 text-[12px] text-muted-foreground"
                >
                    {field.label}
                    <span className="text-[14px] text-foreground">
                        {row.fields[field.key] || '—'}
                    </span>
                </div>
            ) : (
                <label
                    key={field.key}
                    className="flex flex-col gap-1 text-[12px] text-muted-foreground"
                >
                    {field.label}
                    <Input
                        type={field.type === 'number' ? 'number' : 'text'}
                        inputMode={
                            field.type === 'number' ? 'decimal' : undefined
                        }
                        value={row.fields[field.key] ?? ''}
                        onChange={(e) =>
                            setField(index, field.key, e.target.value)
                        }
                        disabled={!canManageItems}
                    />
                </label>
            );
        const mobileCell = (index: number, line: string, value: string) => {
            if (!column) {
                return null;
            }

            if (viewing) {
                const done =
                    lembar.cell_type === 'mark' ? value === '1' : value !== '';

                return (
                    <span
                        className={`w-fit rounded-md border px-2 py-0.5 text-[12px] font-semibold ${done ? 'border-emerald-600 bg-emerald-500 text-black' : 'border-dashed border-border text-muted-foreground'}`}
                    >
                        {lembar.cell_type === 'mark'
                            ? done
                                ? '✓ Dilaksanakan'
                                : 'Belum dilaksanakan'
                            : value
                              ? `${value}${codeLabel(value) ? ` — ${codeLabel(value)}` : ''}`
                              : '—'}
                    </span>
                );
            }

            if (lembar.cell_type === 'mark') {
                return (
                    <button
                        type="button"
                        onClick={() =>
                            setCell(
                                index,
                                line,
                                column.key,
                                value === '1' ? '' : '1',
                            )
                        }
                        disabled={!can_write}
                        aria-pressed={value === '1'}
                        className={`min-h-10 rounded-lg border px-4 text-[13px] font-semibold transition active:scale-95 ${value === '1' ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-background'}`}
                    >
                        {value === '1'
                            ? '✓ Dilaksanakan'
                            : 'Tandai dilaksanakan'}
                    </button>
                );
            }

            return (
                <ChoiceChips
                    options={codes}
                    value={value}
                    onChange={(v) => setCell(index, line, column.key, v)}
                    disabled={!can_write}
                    tone={(code) =>
                        pair
                            ? code === codes[0]
                                ? 'border-emerald-600 bg-emerald-600 text-white'
                                : 'border-rose-600 bg-rose-600 text-white'
                            : 'border-primary bg-primary text-primary-foreground'
                    }
                />
            );
        };

        return (
            <>
                <Head title={`${lembar.title} - ${unit.name}`} />
                <InputDraftNotice draft={draft} className="mx-3 mt-3" />
                <div
                    className={`flex flex-col gap-3 p-4 ${can_write && (!viewing || dirty) ? 'pb-28' : ''}`}
                >
                    <PageHeader
                        title={lembar.title}
                        description={`${unit.name} · ${periodLabel}${machineName ? ` · ${machineName}` : ''}`}
                    />
                    {lembar.menu === 'jadwal' && can_write && (
                        <MobileModeBar
                            editing={mobileEditing}
                            onChange={setMobileEditing}
                        />
                    )}

                    <div className="grid grid-cols-2 gap-3 rounded-xl border border-border bg-card p-3">
                        <OperasiSelect
                            label="Unit"
                            value={String(filters.unit_id)}
                            onChange={(v) => visit({ unit_id: Number(v) })}
                            options={options.units.map((u) => ({
                                value: String(u.id),
                                label: u.name,
                            }))}
                            className="w-full"
                            labelClassName="col-span-2"
                        />
                        {lembar.per_machine && (
                            <div className="col-span-2">
                                <OperasiSelect
                                    label="Mesin"
                                    value={String(filters.machine_id ?? '')}
                                    onChange={(v) =>
                                        visit({ machine_id: Number(v) })
                                    }
                                    options={options.machines.map((m) => ({
                                        value: String(m.id),
                                        label: m.name,
                                    }))}
                                    className="w-full"
                                />
                            </div>
                        )}
                        <OperasiSelect
                            label={lembar.yearly ? 'Bulan (rekap)' : 'Bulan'}
                            value={String(filters.month)}
                            onChange={(v) => visit({ month: Number(v) })}
                            options={OPERASI_MONTHS.map((label, index) => ({
                                value: String(index + 1),
                                label,
                            }))}
                            className="w-full"
                        />
                        <OperasiSelect
                            label="Tahun"
                            value={String(filters.year)}
                            onChange={(v) => visit({ year: Number(v) })}
                            options={options.years.map((y) => ({
                                value: String(y),
                                label: String(y),
                            }))}
                            className="w-full"
                        />
                    </div>

                    {lembar.per_machine && options.machines.length === 0 && (
                        <p className="text-[13px] text-amber-600">
                            Unit ini belum punya data mesin — tambahkan di
                            Master Mesin.
                        </p>
                    )}

                    <DayStrip
                        items={lembar.grid.map((c) => ({
                            key: c.key,
                            label: c.label,
                            sub: c.sub ?? c.group,
                            isRed: c.is_red,
                            done: rows.some((row) =>
                                lembar.lines.some(
                                    (line) => row.cells[line.key]?.[c.key],
                                ),
                            ),
                        }))}
                        value={column?.key ?? ''}
                        onChange={setSelectedColumn}
                    />

                    <p className="flex flex-wrap gap-x-3 gap-y-1 px-0.5 text-[12px] text-muted-foreground">
                        <span className="font-semibold text-foreground">
                            {lembar.legend_title}:
                        </span>
                        {lembar.codes.map((c) => (
                            <span key={c.code}>
                                <strong>{shownCode(c.code)}</strong> = {c.label}
                            </span>
                        ))}
                    </p>

                    {lembar.sections.map((section, sectionIndex) => {
                        const collapsible = lembar.sections.length > 1;
                        const expanded =
                            !collapsible ||
                            (openSection ?? lembar.sections[0]?.key) ===
                                section.key;
                        const count = rows.filter(
                            (row) => row.section === section.key,
                        ).length;

                        return (
                            <div
                                key={section.key}
                                className="flex flex-col gap-2"
                            >
                                {collapsible ? (
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setOpenSection(
                                                expanded ? '' : section.key,
                                            )
                                        }
                                        className="flex items-center gap-2 rounded-lg border border-border bg-card px-3 py-2.5 text-left"
                                        aria-expanded={expanded}
                                    >
                                        <span className="min-w-0 flex-1 truncate text-[12px] font-semibold tracking-wide text-foreground uppercase">
                                            {section.title ||
                                                `Bagian ${sectionIndex + 1}`}
                                        </span>
                                        <span className="shrink-0 text-[11px] text-muted-foreground">
                                            {count} baris
                                        </span>
                                        <ChevronDown
                                            className={`size-4 shrink-0 text-muted-foreground transition ${expanded ? 'rotate-180' : ''}`}
                                        />
                                    </button>
                                ) : (
                                    section.title && (
                                        <p className="px-0.5 text-[12px] font-semibold tracking-wide text-muted-foreground uppercase">
                                            {section.title}
                                        </p>
                                    )
                                )}
                                {expanded &&
                                    rows.map((row, index) => {
                                        if (row.section !== section.key) {
                                            return null;
                                        }

                                        // Detail fields (name, notes …) show as text; inputs only on "Ubah detail".
                                        const detailOpen =
                                            !viewing &&
                                            canManageItems &&
                                            detailRow === index;
                                        const summary = [...before, ...after]
                                            .map((f) => row.fields[f.key])
                                            .filter(Boolean);

                                        return (
                                            <div
                                                key={index}
                                                className="list-rise flex flex-col gap-2.5 rounded-xl border border-border bg-card p-3"
                                            >
                                                {viewing || detailOpen ? (
                                                    before.map((f) =>
                                                        mobileField(
                                                            f,
                                                            index,
                                                            row,
                                                        ),
                                                    )
                                                ) : (
                                                    <p className="text-[14px] leading-snug font-medium text-foreground">
                                                        {summary[0] || (
                                                            <span className="text-muted-foreground italic">
                                                                Baris baru — isi
                                                                detail
                                                            </span>
                                                        )}
                                                    </p>
                                                )}
                                                {lembar.lines.map((line) => (
                                                    <div
                                                        key={line.key}
                                                        className="flex flex-col gap-1"
                                                    >
                                                        {multiLine && (
                                                            <span className="text-[12px] font-medium text-muted-foreground">
                                                                {line.label}
                                                            </span>
                                                        )}
                                                        {mobileCell(
                                                            index,
                                                            line.key,
                                                            column
                                                                ? (row.cells[
                                                                      line.key
                                                                  ]?.[
                                                                      column.key
                                                                  ] ?? '')
                                                                : '',
                                                        )}
                                                    </div>
                                                ))}
                                                {(viewing || detailOpen) &&
                                                    after.map((f) =>
                                                        mobileField(
                                                            f,
                                                            index,
                                                            row,
                                                        ),
                                                    )}
                                                {canManageItems && !viewing && (
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                setDetailRow(
                                                                    detailOpen
                                                                        ? null
                                                                        : index,
                                                                )
                                                            }
                                                            className="text-[12px] font-medium text-primary"
                                                        >
                                                            {detailOpen
                                                                ? 'Tutup detail'
                                                                : 'Ubah detail baris'}
                                                        </button>
                                                        {detailOpen && (
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                onClick={() =>
                                                                    removeRow(
                                                                        index,
                                                                    )
                                                                }
                                                                className="ml-auto text-destructive"
                                                            >
                                                                <Trash2 className="size-4" />
                                                                Hapus baris
                                                            </Button>
                                                        )}
                                                    </div>
                                                )}
                                            </div>
                                        );
                                    })}
                                {expanded && canManageItems && !viewing && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => {
                                            setDetailRow(
                                                rows
                                                    .map((row) => row.section)
                                                    .lastIndexOf(section.key) +
                                                    1,
                                            );
                                            addRow(section.key);
                                        }}
                                        className="h-auto max-w-full self-start py-1.5 text-left whitespace-normal"
                                    >
                                        <Plus className="size-4" />
                                        Tambah baris
                                        {section.title
                                            ? ` ${section.title}`
                                            : ''}
                                    </Button>
                                )}
                            </div>
                        );
                    })}

                    {lembar.note_label && (
                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="catatan">{lembar.note_label}</Label>
                            <Textarea
                                id="catatan"
                                value={catatan}
                                onChange={(e) => {
                                    setCatatan(e.target.value);
                                    touch();
                                }}
                                disabled={!can_write || viewing}
                                rows={3}
                            />
                        </div>
                    )}
                </div>

                {can_write && (!viewing || dirty) && (
                    <StickyActionBar>
                        <Button
                            size="lg"
                            onClick={() => save()}
                            disabled={
                                saving ||
                                preparingPhotos ||
                                !dirty ||
                                (lembar.per_machine && !filters.machine_id)
                            }
                        >
                            <Save className="size-4" />
                            {saving
                                ? 'Menyimpan…'
                                : dirty
                                  ? 'Simpan'
                                  : 'Tersimpan'}
                        </Button>
                    </StickyActionBar>
                )}
            </>
        );
    }

    let number = 0;

    return (
        <>
            <Head title={`${lembar.title} - ${unit.name}`} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={lembar.title}
                    description={`${lembar.description} — ${unit.name} · ${periodLabel}${machineName ? ` · ${machineName}` : ''}.`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {(lembar.menu !== 'input' ||
                                can('har.input.view')) && (
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        router.get(
                                            lembar.menu === 'input'
                                                ? harInput.index().url
                                                : harJadwal.index().url,
                                        )
                                    }
                                >
                                    Kembali
                                </Button>
                            )}
                            {can_write && pair && (
                                <Button
                                    variant="outline"
                                    onClick={markTodayNormal}
                                    className="gap-1.5 border-emerald-600/30 text-emerald-700 hover:bg-emerald-50 dark:text-emerald-400 dark:hover:bg-emerald-950/20"
                                >
                                    <CheckCheck className="size-4" />
                                    Tandai Normal Hari Ini
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                onClick={() =>
                                    window.open(
                                        routes.pdf(lembar.key, { query }).url,
                                        '_blank',
                                    )
                                }
                                className="gap-1.5"
                            >
                                <Download className="size-4 text-rose-600" />
                                PDF
                            </Button>
                            {can_write && (
                                <Button
                                    onClick={() => save()}
                                    disabled={
                                        saving ||
                                        preparingPhotos ||
                                        !dirty ||
                                        (lembar.per_machine &&
                                            !filters.machine_id)
                                    }
                                    className="gap-1.5"
                                >
                                    <Save className="size-4" />
                                    {saving ? 'Menyimpan…' : 'Simpan'}
                                </Button>
                            )}
                        </div>
                    }
                />
                <InputDraftNotice draft={draft} />

                <div className="flex flex-wrap items-end justify-between gap-3 rounded-md border border-border bg-card p-3">
                    <div className="flex flex-wrap items-end gap-3">
                        <OperasiSelect
                            label="Unit"
                            value={String(filters.unit_id)}
                            onChange={(v) => visit({ unit_id: Number(v) })}
                            options={options.units.map((u) => ({
                                value: String(u.id),
                                label: u.name,
                            }))}
                        />
                        {lembar.per_machine && (
                            <OperasiSelect
                                label="Mesin"
                                value={String(filters.machine_id ?? '')}
                                onChange={(v) =>
                                    visit({ machine_id: Number(v) })
                                }
                                options={options.machines.map((m) => ({
                                    value: String(m.id),
                                    label: m.name,
                                }))}
                            />
                        )}
                        <OperasiSelect
                            label={lembar.yearly ? 'Bulan (rekap)' : 'Bulan'}
                            value={String(filters.month)}
                            onChange={(v) => visit({ month: Number(v) })}
                            options={OPERASI_MONTHS.map((label, index) => ({
                                value: String(index + 1),
                                label,
                            }))}
                        />
                        <OperasiSelect
                            label="Tahun"
                            value={String(filters.year)}
                            onChange={(v) => visit({ year: Number(v) })}
                            options={options.years.map((y) => ({
                                value: String(y),
                                label: String(y),
                            }))}
                        />
                    </div>
                    {dirty ? (
                        <StatusBadge tone="warning">
                            Ada perubahan belum disimpan
                        </StatusBadge>
                    ) : has_saved ? (
                        <StatusBadge tone="success">Tersimpan</StatusBadge>
                    ) : (
                        <StatusBadge tone="neutral">
                            Belum ada data — daftar item bawaan
                        </StatusBadge>
                    )}
                </div>

                {lembar.per_machine && options.machines.length === 0 && (
                    <p className="text-[13px] text-amber-600">
                        Unit ini belum punya data mesin — tambahkan di Master
                        Mesin.
                    </p>
                )}

                <div className="grid grid-cols-[64px_1fr_64px] items-center gap-3 rounded-md border border-border bg-muted/10 p-4 sm:grid-cols-[140px_1fr_140px]">
                    <img
                        src="/logo/sidebar-logo.png"
                        alt="PLN Nusantara Power"
                        className="h-8 w-auto rounded-sm bg-white object-contain p-0.5 sm:h-11"
                    />
                    <div className="text-center">
                        {kop_lines.map((line, index) => (
                            <div
                                key={`${index}-${line}`}
                                className={
                                    index === kop_lines.length - 1
                                        ? 'text-base font-bold text-foreground uppercase'
                                        : 'text-xs font-semibold text-muted-foreground uppercase'
                                }
                            >
                                {line}
                            </div>
                        ))}
                        {machineName && (
                            <div className="mt-1 text-xs font-semibold">
                                MESIN: {machineName.toUpperCase()}
                            </div>
                        )}
                    </div>
                    <img
                        src="/logo/mkp.jpg"
                        alt="Mitra Karya Prima"
                        className="ml-auto h-8 w-auto rounded-sm bg-white object-contain p-0.5 sm:h-11"
                    />
                </div>

                <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs">
                    <span className="font-semibold">
                        {lembar.legend_title}:
                    </span>
                    {lembar.codes.map((c) => (
                        <span key={c.code}>
                            <strong>{shownCode(c.code)}</strong> = {c.label}
                        </span>
                    ))}
                    {lembar.grid.some((c) => c.is_red) && (
                        <span className="text-red-600">
                            Kolom merah = akhir pekan / hari libur
                        </span>
                    )}
                    {can_write && pair && (
                        <span className="text-muted-foreground">
                            {DRAG_HINT}
                        </span>
                    )}
                </div>

                <div className="overflow-x-auto bg-card">
                    <table
                        className="w-full border-collapse border-2 border-black text-xs dark:border-white"
                        style={{
                            minWidth: Math.max(
                                900,
                                before.length * 120 +
                                    lembar.grid.length * perColumn * 26 +
                                    200,
                            ),
                        }}
                    >
                        <thead className="bg-yellow-200 text-center text-[11px] font-bold text-black uppercase dark:bg-yellow-800 dark:text-yellow-50">
                            <tr>
                                <th className={`${th} w-8`} rowSpan={headRows}>
                                    NO
                                </th>
                                {before.map((f) => (
                                    <th
                                        key={f.key}
                                        className={th}
                                        rowSpan={headRows}
                                    >
                                        {f.label}
                                    </th>
                                ))}
                                {multiLine && (
                                    <th className={th} rowSpan={headRows}>
                                        {lembar.lines
                                            .map((l) => l.label)
                                            .join(' & ')}
                                    </th>
                                )}
                                {hasGroups
                                    ? groups.map((g, i) => (
                                          <th
                                              key={`${g.label}-${i}`}
                                              className={th}
                                              colSpan={g.span * perColumn}
                                          >
                                              {g.label}
                                          </th>
                                      ))
                                    : lembar.grid.map((c) => (
                                          <th
                                              key={c.key}
                                              className={`${th} ${c.is_red ? 'bg-red-500/60 text-white' : ''}`}
                                              colSpan={perColumn}
                                          >
                                              {c.label}
                                          </th>
                                      ))}
                                {lembar.show_count && (
                                    <th className={th} rowSpan={headRows}>
                                        JUMLAH
                                    </th>
                                )}
                                {after.map((f) => (
                                    <th
                                        key={f.key}
                                        className={th}
                                        rowSpan={headRows}
                                    >
                                        {f.label}
                                    </th>
                                ))}
                                {canManageItems && (
                                    <th
                                        className={`${th} w-8`}
                                        rowSpan={headRows}
                                        aria-label="Aksi"
                                    />
                                )}
                            </tr>
                            {hasGroups && (
                                <tr>
                                    {lembar.grid.map((c) => (
                                        <th
                                            key={c.key}
                                            className={th}
                                            colSpan={perColumn}
                                        >
                                            {c.label}
                                        </th>
                                    ))}
                                </tr>
                            )}
                            {hasSub && (
                                <tr>
                                    {lembar.grid.map((c) => (
                                        <th
                                            key={c.key}
                                            className={`${th} ${c.is_red ? 'bg-red-500/60 text-white' : ''}`}
                                            colSpan={perColumn}
                                        >
                                            {c.sub}
                                        </th>
                                    ))}
                                </tr>
                            )}
                            {pair && (
                                <tr>
                                    {lembar.grid.flatMap((c) =>
                                        codes.map((code) => (
                                            <th
                                                key={`${c.key}-${code}`}
                                                className={`${th} ${c.is_red ? 'bg-red-500/60 text-white' : ''}`}
                                            >
                                                {code}
                                            </th>
                                        )),
                                    )}
                                </tr>
                            )}
                        </thead>
                        <tbody>
                            {lembar.sections.map((section) => (
                                <Fragment key={section.key}>
                                    {section.title && (
                                        <tr className="bg-yellow-200/70 font-bold italic dark:bg-yellow-900/40">
                                            <td
                                                className={`${td} px-2 py-1`}
                                                colSpan={totalCols}
                                            >
                                                {section.title}
                                            </td>
                                        </tr>
                                    )}
                                    {rows.map((row, index) => {
                                        if (row.section !== section.key) {
                                            return null;
                                        }

                                        number++;

                                        return lembar.lines.map(
                                            (line, lineIndex) => {
                                                const cells =
                                                    row.cells[line.key] ?? {};

                                                return (
                                                    <tr
                                                        key={`${index}-${line.key}`}
                                                        className="hover:bg-muted/30"
                                                    >
                                                        {lineIndex === 0 && (
                                                            <>
                                                                <td
                                                                    className={`${td} text-center`}
                                                                    rowSpan={
                                                                        lembar
                                                                            .lines
                                                                            .length
                                                                    }
                                                                >
                                                                    {number}
                                                                </td>
                                                                {before.map(
                                                                    (f) =>
                                                                        fieldCell(
                                                                            f,
                                                                            index,
                                                                            row,
                                                                        ),
                                                                )}
                                                            </>
                                                        )}
                                                        {multiLine && (
                                                            <td
                                                                className={`${td} px-1 text-center text-[11px] font-medium`}
                                                            >
                                                                {line.label}
                                                            </td>
                                                        )}
                                                        {lembar.grid.map(
                                                            (column) =>
                                                                pair ? (
                                                                    <Fragment
                                                                        key={
                                                                            column.key
                                                                        }
                                                                    >
                                                                        {cellEditor(
                                                                            index,
                                                                            line.key,
                                                                            column,
                                                                            cells[
                                                                                column
                                                                                    .key
                                                                            ] ??
                                                                                '',
                                                                        )}
                                                                    </Fragment>
                                                                ) : (
                                                                    <td
                                                                        key={
                                                                            column.key
                                                                        }
                                                                        className={`${td} p-0 text-center ${column.is_red ? 'bg-red-500/25' : ''}`}
                                                                    >
                                                                        {cellEditor(
                                                                            index,
                                                                            line.key,
                                                                            column,
                                                                            cells[
                                                                                column
                                                                                    .key
                                                                            ] ??
                                                                                '',
                                                                        )}
                                                                    </td>
                                                                ),
                                                        )}
                                                        {lembar.show_count && (
                                                            <td
                                                                className={`${td} text-center font-semibold`}
                                                            >
                                                                {
                                                                    Object.keys(
                                                                        cells,
                                                                    ).length
                                                                }
                                                            </td>
                                                        )}
                                                        {lineIndex === 0 && (
                                                            <>
                                                                {after.map(
                                                                    (f) =>
                                                                        fieldCell(
                                                                            f,
                                                                            index,
                                                                            row,
                                                                        ),
                                                                )}
                                                                {canManageItems && (
                                                                    <td
                                                                        className={`${td} text-center`}
                                                                        rowSpan={
                                                                            lembar
                                                                                .lines
                                                                                .length
                                                                        }
                                                                    >
                                                                        <Button
                                                                            variant="ghost"
                                                                            size="icon"
                                                                            onClick={() =>
                                                                                removeRow(
                                                                                    index,
                                                                                )
                                                                            }
                                                                            className="size-7 text-muted-foreground hover:text-destructive"
                                                                            aria-label={`Hapus baris ${number}`}
                                                                        >
                                                                            <Trash2 className="size-3.5" />
                                                                        </Button>
                                                                    </td>
                                                                )}
                                                            </>
                                                        )}
                                                    </tr>
                                                );
                                            },
                                        );
                                    })}
                                    {canManageItems && (
                                        <tr>
                                            <td
                                                className={`${td} bg-muted/10 p-1`}
                                                colSpan={totalCols}
                                            >
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        addRow(section.key)
                                                    }
                                                    className="h-7 gap-1 text-[11px] text-primary"
                                                >
                                                    <Plus className="size-3.5" />
                                                    Tambah Baris
                                                    {section.title
                                                        ? ` ${section.title}`
                                                        : ''}
                                                </Button>
                                            </td>
                                        </tr>
                                    )}
                                </Fragment>
                            ))}
                            {lembar.show_count && (
                                <tr className="font-bold">
                                    <td
                                        className={`${td} py-1 text-center`}
                                        colSpan={
                                            1 +
                                            before.length +
                                            (multiLine ? 1 : 0) +
                                            lembar.grid.length * perColumn
                                        }
                                    >
                                        TOTAL
                                    </td>
                                    <td className={`${td} text-center`}>
                                        {grandTotal}
                                    </td>
                                    <td
                                        className={td}
                                        colSpan={
                                            after.length +
                                            (canManageItems ? 1 : 0)
                                        }
                                    />
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {summary && (
                    <div className="flex flex-col gap-1.5">
                        <div className="text-sm font-semibold">
                            {summary.title}{' '}
                            <span className="text-xs font-normal text-muted-foreground">
                                (dari data tersimpan)
                            </span>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="border-collapse border-2 border-black text-xs dark:border-white">
                                <thead className="bg-yellow-200 font-bold text-black dark:bg-yellow-800 dark:text-yellow-50">
                                    <tr>
                                        {summary.columns.map((label) => (
                                            <th
                                                key={label}
                                                className={`${th} px-3`}
                                            >
                                                {label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {summary.rows.map((line, i) => (
                                        <tr key={i}>
                                            {line.map((cell, j) => (
                                                <td
                                                    key={j}
                                                    className={`${td} px-3 py-1 ${typeof cell === 'number' || String(cell).endsWith('%') ? 'text-center' : ''}`}
                                                >
                                                    {cell}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {hasFindings && desktopFindings.length > 0 && (
                    <div className="flex flex-col gap-2 rounded-lg border border-border bg-card p-3">
                        <p className="text-xs font-semibold text-foreground">
                            Temuan Tidak Normal ({desktopFindings.length}) —
                            pilih tindak lanjut, isi alasan dan eviden foto
                        </p>
                        <div className="grid gap-2 md:grid-cols-2 xl:grid-cols-3">
                            {desktopFindings.map(({ index, column, name }) => (
                                <Fragment key={`${index}-${column.key}`}>
                                    {findingPanel(
                                        index,
                                        column,
                                        `${name} · tanggal ${column.label}`,
                                    )}
                                </Fragment>
                            ))}
                        </div>
                    </div>
                )}

                {lembar.note_label && (
                    <div className="flex flex-col gap-1.5">
                        <Label htmlFor="catatan">{lembar.note_label}</Label>
                        <Textarea
                            id="catatan"
                            value={catatan}
                            onChange={(e) => {
                                setCatatan(e.target.value);
                                touch();
                            }}
                            disabled={!can_write}
                            rows={3}
                        />
                    </div>
                )}

                {evidenceBlock()}
            </div>
        </>
    );
}

/**
 * Breadcrumbs of a HAR sheet page (pages/har/{menu}/{key}/index.tsx).
 */
export function harLembarBreadcrumbs(
    menu: 'jadwal' | 'input',
    key: string,
    title: string,
) {
    return [
        { title: 'Dashboard', href: dashboard() },
        menu === 'input'
            ? {
                  title: 'Input Laporan Project Pemeliharaan',
                  href: harInput.index(),
              }
            : { title: 'Jadwal Pemeliharaan', href: harJadwal.index() },
        {
            title,
            href: (menu === 'input' ? inputLembar : jadwalLembar).index(key),
        },
    ];
}
