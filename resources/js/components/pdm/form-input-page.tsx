import { Head, router, setLayoutProps, usePage } from '@inertiajs/react';
import {
    Check,
    Download,
    Eraser,
    FileSpreadsheet,
    ImagePlus,
    Plus,
    Save,
    Sparkles,
    Trash2,
    X,
} from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import { toast } from 'sonner';
import { InputDraftNotice } from '@/components/input-draft-notice';
import {
    CompactField,
    MobileCompactRows,
} from '@/components/mobile/compact-rows';
import {
    EntryBadge,
    MobileEntryCard,
    MobileEntryList,
    MobileFormScreen,
} from '@/components/mobile/entry-flow';
import { StickyActionBar } from '@/components/mobile/sticky-action-bar';
import { DaySelect } from '@/components/operasi/day-select';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { PdmCellSelect } from '@/components/pdm/cell-select';
import { PdmChecklist5s5rMobile } from '@/components/pdm/checklist-5s5r-mobile';
import { PdmDocumentHeader } from '@/components/pdm/document-header';
import { PdmInputToolbar } from '@/components/pdm/input-toolbar';
import type { PdmInputFilters } from '@/components/pdm/input-toolbar';
import { PdmMobileFold } from '@/components/pdm/mobile-input';
import { PdmPatrolCheckMobile } from '@/components/pdm/patrol-check-pdm-mobile';
import { StatusBadge } from '@/components/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { FilePreviewThumb } from '@/components/ui/file-preview-thumb';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useDragCells } from '@/hooks/use-drag-cells';
import { useEvidenceRequired } from '@/hooks/use-evidence-required';
import { useInputDraft } from '@/hooks/use-input-draft';
import {
    useCompactLayout,
    useSimplifiedMobileInput,
} from '@/hooks/use-mobile-module';
import { usePermissions } from '@/hooks/use-permissions';
import { confirmDelete, confirmLeaveDraft } from '@/lib/confirm-dialog';
import { showValidationErrors } from '@/lib/form-errors';
import { prepareImageFile, prepareImageFiles } from '@/lib/image-upload';
import { DRAG_HINT } from '@/lib/jadwal-mark';
import { rowSummary } from '@/lib/mobile-row-summary';
import {
    columnTotal,
    downloadPdmFormWorkbook,
    sectionNumberOffset,
} from '@/lib/pdm-input-excel';
import type {
    PdmFormColumn,
    PdmFormDefinition,
    PdmFormField,
    PdmFormSection,
    PdmFormSummary,
} from '@/lib/pdm-input-excel';
import { REQUIRED_MARK } from '@/lib/required-mark';
import { dashboard } from '@/routes';
import pdmFormulir from '@/routes/pdm/formulir';
import pdmInput from '@/routes/pdm/input';
import forms from '@/routes/pdm/input/forms';
import type { IdName } from '@/types';

type RowData = Record<string, string | null>;
type Image = { path: string; url: string };
type RowImageMap = Record<string, Record<number, Record<string, Image>>>;
type RowUploadMap = Record<string, Record<number, Record<string, File>>>;

const normalizeRowImages = (raw?: RowImageMap | []): RowImageMap => {
    if (!raw || Array.isArray(raw)) {
        return {};
    }

    const out: RowImageMap = {};

    for (const [sectionKey, sectionRows] of Object.entries(raw)) {
        if (!sectionRows || Array.isArray(sectionRows)) {
            continue;
        }

        const mappedRows: Record<number, Record<string, Image>> = {};

        for (const [idxStr, cols] of Object.entries(sectionRows)) {
            if (!cols || Array.isArray(cols)) {
                continue;
            }

            mappedRows[Number(idxStr)] = cols;
        }

        out[sectionKey] = mappedRows;
    }

    return out;
};

const shiftRecordAfterRemove = <T,>(
    map: Record<number, T> | undefined,
    removedIndex: number,
): Record<number, T> => {
    if (!map) {
        return {};
    }

    const next: Record<number, T> = {};

    for (const [k, v] of Object.entries(map)) {
        const idx = Number(k);

        if (idx < removedIndex) {
            next[idx] = v;
        } else if (idx > removedIndex) {
            next[idx - 1] = v;
        }
    }

    return next;
};

export type PdmDayItem = {
    day: number;
    date: string;
    date_label: string;
    short_label: string;
    weekday: string;
    minggu: number;
    saved: boolean;
};

export type PdmSavedDaySummary = {
    day: number;
    date: string;
    date_label: string;
    weekday: string;
    minggu: number;
    subject: string;
    actor?: string;
    pic_pdm: string;
    waktu: string;
    metric_label?: string;
    detail_summary?: string;
    total_items: number;
    standar_met: number;
    kinerja_pct: number | null;
    per_s_summary: string;
    eviden_count: number;
};

export type PdmFormInputPageProps = {
    form: PdmFormDefinition;
    kop_lines: string[];
    unit: IdName;
    filters: PdmInputFilters & {
        machine_id: number | null;
        day?: number | null;
    };
    options: { units: IdName[]; years: number[]; machines: IdName[] };
    document: {
        id: number | null;
        saved: boolean;
        header: Record<string, string | string[] | null>;
        rows: Record<string, RowData[]>;
        summary: PdmFormSummary;
        images: Record<string, Image[]>;
        row_images?: RowImageMap | [];
    };
    can_write: boolean;
    days?: PdmDayItem[];
    saved_days?: PdmSavedDaySummary[];
    has_saved?: boolean;
};

const HEAD_COLORS: Record<string, string> = {
    orange: 'bg-[#ed7d31] text-slate-900',
    navy: 'bg-[#1f4e79] text-white',
    cyan: 'bg-[#00b0f0] text-slate-900',
};

const cellInput =
    'h-7 rounded-none border-0 bg-transparent px-1 text-xs shadow-none focus-visible:ring-1';
const textareaClass =
    'min-h-20 rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-none';

const blankRow = (section: PdmFormSection): RowData =>
    Object.fromEntries(section.columns.map((c) => [c.key, null]));

/**
 * Shared PdM input page for the forms defined in App\Support\PdmForms
 * (Checklist 5S5R, Kualitas Air Pendingin, Pelumas, Vibrasi, Kontrol Material,
 * Patrol Check PdM, Checklist Patrol Check). Each form has its own thin page
 * at resources/js/pages/pdm/input/{form}/index.tsx that renders this component:
 * header fields, section tables (with group/unit headers and totals), footer
 * fields & photos, Simpan, PDF and Excel. Signatures come later with the
 * verification flow.
 */
export function PdmFormInputPage(props: PdmFormInputPageProps) {
    const instanceKey = `${props.form.key}:${props.filters.unit_id}:${props.filters.year}-${props.filters.month}:${props.filters.machine_id ?? ''}:${props.filters.day ?? ''}`;

    return <PdmFormInputPageInner key={instanceKey} {...props} />;
}

function PdmFormInputPageInner({
    form,
    kop_lines,
    unit,
    filters,
    options,
    document,
    can_write,
    days = [],
    saved_days = [],
}: PdmFormInputPageProps) {
    const savedHeader = useMemo(
        () =>
            Object.fromEntries(
                Object.entries(document.header)
                    .filter(([, v]) => !Array.isArray(v))
                    .map(([k, v]) => [k, (v as string | null) ?? null]),
            ) as Record<string, string | null>,
        [document.header],
    );
    const [header, setHeader] =
        useState<Record<string, string | null>>(savedHeader);
    const [rows, setRows] = useState<Record<string, RowData[]>>(document.rows);
    const savedRowImages = useMemo(
        () => normalizeRowImages(document.row_images),
        [document.row_images],
    );
    const [keptImages, setKeptImages] = useState<Record<string, Image[]>>(
        document.images,
    );
    const [uploads, setUploads] = useState<Record<string, File[]>>({});
    const [keptRowImages, setKeptRowImages] =
        useState<RowImageMap>(savedRowImages);
    const [rowUploads, setRowUploads] = useState<RowUploadMap>({});
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const [exporting, setExporting] = useState(false);
    const { can } = usePermissions();
    const compact = useCompactLayout();
    const evidenceRequired = useEvidenceRequired(`pdm-${form.key}`);
    const simplified = useSimplifiedMobileInput();
    const pageUrl = usePage().url;
    const [formOpen, setFormOpen] = useState(() => {
        const qs = new URLSearchParams(pageUrl.split('?')[1] ?? '');

        return qs.has('day') || qs.get('open') === '1';
    });
    const hasPdmInput = can('pdm.input.view');
    const backHref = hasPdmInput
        ? pdmInput.index().url
        : pdmFormulir.index().url;

    setLayoutProps({
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            hasPdmInput
                ? {
                      title: 'Input PdM & Maturity Level',
                      href: pdmInput.index(),
                  }
                : { title: 'Formulir PdM', href: pdmFormulir.index() },
            { title: form.title, href: forms.index(form.key) },
        ],
    });

    // Phone: the row just added opens in the compact list (flat index across sections).
    const [focus, setFocus] = useState<{ index: number; nonce: number } | null>(
        null,
    );

    const periodLabel = `${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`;
    const machineName = options.machines.find(
        (m) => m.id === filters.machine_id,
    )?.name;
    const isPerDay = Boolean(form.per_day);
    const dateField = form.date_field ?? 'tanggal';
    const activeDay = isPerDay
        ? (days.find((d) => d.day === filters.day) ?? days[0] ?? null)
        : null;
    const recapConfig = (() => {
        if (form.key === 'patrol-check-pdm') {
            return {
                heading: 'Rekap Pelaksanaan Patrol Check PdM Bulan Ini',
                emptyLabel: 'patrol check PdM',
                actorLabel: 'Pelaksana',
                metricLabel: 'Hasil Patrol',
                detailLabel: 'Ringkasan',
                quickFillLabel: 'Isi Semua Ya (Normal)',
            };
        }

        if (form.key === 'checklist-patrol-check') {
            return {
                heading:
                    'Rekap Pelaksanaan Checklist Patrol Check PdM Bulan Ini',
                emptyLabel: 'checklist patrol check PdM',
                actorLabel: 'Petugas Patroli',
                metricLabel: 'Realisasi',
                detailLabel: 'Ringkasan',
                quickFillLabel: 'Isi Semua OK',
            };
        }

        return {
            heading: 'Rekap Pelaksanaan 5S5R PdM Bulan Ini',
            emptyLabel: 'inspeksi 5S5R PdM',
            actorLabel: 'PIC PDM',
            metricLabel: 'Standar Terpenuhi',
            detailLabel: 'Ringkasan Per S',
            quickFillLabel: 'Isi Semua Standar',
        };
    })();
    const query = {
        unit_id: filters.unit_id,
        month: filters.month,
        year: filters.year,
        ...(form.per_machine && filters.machine_id
            ? { machine_id: filters.machine_id }
            : {}),
        ...(isPerDay && filters.day ? { day: filters.day } : {}),
    };
    const touch = () => setDirty(true);

    const liveSummary = useMemo<PdmFormSummary>(() => {
        if (form.key === 'checklist-5s5r') {
            const summaryRows = form.sections.map((section) => {
                const list = (rows[section.key] ?? []).filter(
                    (row) => String(row.item ?? '').trim() !== '',
                );
                const met = list.filter((row) => row.standar === '1').length;
                const rawLabel = section.title
                    .replace(/^\d+\.\s*/, '')
                    .split(/\s+/)[0]
                    ?.toUpperCase();

                return [
                    rawLabel || section.key.toUpperCase(),
                    String(list.length),
                    String(met),
                    list.length > 0
                        ? `${Math.round((met / list.length) * 100)}%`
                        : '-',
                ];
            });

            return {
                title: 'AKUMULATIF',
                columns: ['Akumulatif', 'Item', 'Sesuai Standar', 'A. Kinerja'],
                rows: summaryRows,
            };
        }

        if (form.key === 'patrol-check-pdm') {
            const list = rows.checklist ?? [];
            const ya = list.filter((row) => row.ya === '1').length;
            const tidak = list.filter((row) => row.tidak === '1').length;
            const na = list.filter((row) => row.na === '1').length;
            const filled = ya + tidak + na;

            return {
                title: 'Rekap Hasil Patrol',
                columns: [
                    'Total Item',
                    'Ya',
                    'Tidak',
                    'N/A',
                    'Belum Diisi',
                    '% Sesuai',
                ],
                rows: [
                    [
                        String(list.length),
                        String(ya),
                        String(tidak),
                        String(na),
                        String(Math.max(0, list.length - filled)),
                        ya + tidak > 0
                            ? `${Math.round((ya / (ya + tidak)) * 100)}%`
                            : '-',
                    ],
                ],
            };
        }

        if (form.key === 'checklist-patrol-check') {
            const statuses = form.sections.flatMap((section) =>
                (rows[section.key] ?? []).map((row) => row.status ?? null),
            );
            const total = statuses.length;
            const ok = statuses.filter((s) => s === 'OK').length;
            const nok = statuses.filter((s) => s === 'NOK').length;
            const na = statuses.filter((s) => s === 'N/A').length;
            const checked = ok + nok + na;

            return {
                title: 'Ringkasan Hasil Patroli',
                columns: [
                    'Total Item',
                    'Sesuai (OK)',
                    'Temuan (NOK)',
                    'N/A',
                    'Belum Diisi',
                    'Realisasi',
                ],
                rows: [
                    [
                        String(total),
                        String(ok),
                        String(nok),
                        String(na),
                        String(Math.max(0, total - checked)),
                        total > 0
                            ? `${Math.round((checked / total) * 100)}%`
                            : '-',
                    ],
                ],
            };
        }

        return document.summary;
    }, [document.summary, form.key, form.sections, rows]);

    // Unsaved input, eviden photos included, stays a draft on this device (user, 2026-12-16).
    const savedDraft = useMemo(
        () => ({
            header: savedHeader,
            rows: document.rows,
            images: document.images,
            uploads: {} as Record<string, File[]>,
            rowImages: savedRowImages,
            rowUploads: {} as RowUploadMap,
        }),
        [savedHeader, document.rows, document.images, savedRowImages],
    );
    const draft = useInputDraft({
        key: `pdm-form:${form.key}:${filters.unit_id}:${filters.year}-${filters.month}:${filters.machine_id ?? ''}:${isPerDay ? (filters.day ?? '') : ''}`,
        value: {
            header,
            rows,
            images: keptImages,
            uploads,
            rowImages: keptRowImages,
            rowUploads,
        },
        pristine: savedDraft,
        onRestore: (value) => {
            setHeader(value.header);
            setRows(value.rows);
            setKeptImages(value.images);
            setUploads(value.uploads ?? {});
            setKeptRowImages(value.rowImages ?? savedRowImages);
            setRowUploads(value.rowUploads ?? {});
            setDirty(value !== savedDraft);
        },
        enabled: can_write,
        dirty,
    });

    const visit = async (
        patch: Partial<PdmFormInputPageProps['filters']>,
        opts?: { open?: boolean },
    ) => {
        if (dirty && !(await confirmLeaveDraft())) {
            return;
        }

        const nextParams: Record<string, number | string> = {
            ...query,
            ...Object.fromEntries(
                Object.entries(patch).filter(
                    (entry): entry is [string, number] =>
                        entry[1] !== null && entry[1] !== undefined,
                ),
            ),
        };

        if (
            isPerDay &&
            (patch.unit_id !== undefined ||
                patch.month !== undefined ||
                patch.year !== undefined) &&
            patch.day === undefined
        ) {
            delete nextParams.day;
        }

        if (opts?.open) {
            nextParams.open = 1;
        }

        router.get(forms.index(form.key).url, nextParams, {
            preserveScroll: true,
        });
    };

    const setField = (key: string, value: string) => {
        setHeader((current) => ({
            ...current,
            [key]: value === '' ? null : value,
        }));
        touch();
    };

    const setCell = (
        section: string,
        index: number,
        key: string,
        value: string,
    ) => {
        setRows((current) => ({
            ...current,
            [section]: current[section].map((row, i) =>
                i === index
                    ? { ...row, [key]: value === '' ? null : value }
                    : row,
            ),
        }));
        touch();
    };

    const dragCell = useDragCells(can_write);

    /** Tick box cell; columns sharing an `exclusive` group allow one tick per row (Ya / Tidak / N/A). */
    const toggleCheck = (
        section: PdmFormSection,
        index: number,
        column: PdmFormColumn,
    ) => {
        setRows((current) => ({
            ...current,
            [section.key]: current[section.key].map((row, i) => {
                if (i !== index) {
                    return row;
                }

                const checked = row[column.key] !== '1';
                const siblings =
                    column.exclusive && checked
                        ? Object.fromEntries(
                              section.columns
                                  .filter(
                                      (c) =>
                                          c.exclusive === column.exclusive &&
                                          c.key !== column.key,
                                  )
                                  .map((c) => [c.key, null]),
                          )
                        : {};

                return {
                    ...row,
                    ...siblings,
                    [column.key]: checked ? '1' : null,
                };
            }),
        }));
        touch();
    };

    const addRow = (section: PdmFormSection) => {
        const before = form.sections
            .slice(0, form.sections.findIndex((s) => s.key === section.key) + 1)
            .reduce((sum, s) => sum + (rows[s.key]?.length ?? 0), 0);
        setFocus({ index: before, nonce: (focus?.nonce ?? 0) + 1 });
        setRows((current) => ({
            ...current,
            [section.key]: [...current[section.key], blankRow(section)],
        }));
        touch();
    };

    const removeRow = (section: string, index: number) => {
        setRows((current) => ({
            ...current,
            [section]: current[section].filter((_, i) => i !== index),
        }));
        setKeptRowImages((current) => ({
            ...current,
            [section]: shiftRecordAfterRemove(current[section], index),
        }));
        setRowUploads((current) => ({
            ...current,
            [section]: shiftRecordAfterRemove(current[section], index),
        }));
        touch();
    };

    const clearFixedRow = (section: PdmFormSection, index: number) => {
        setRows((current) => ({
            ...current,
            [section.key]: current[section.key].map((row, i) => {
                if (i !== index) {
                    return row;
                }

                const cleared = { ...row };
                section.columns.forEach((column) => {
                    if (column.type !== 'readonly') {
                        cleared[column.key] = null;
                    }
                });

                return cleared;
            }),
        }));
        setKeptRowImages((current) => {
            if (!current[section.key]?.[index]) {
                return current;
            }

            const nextSection = { ...current[section.key] };
            delete nextSection[index];

            return { ...current, [section.key]: nextSection };
        });
        setRowUploads((current) => {
            if (!current[section.key]?.[index]) {
                return current;
            }

            const nextSection = { ...current[section.key] };
            delete nextSection[index];

            return { ...current, [section.key]: nextSection };
        });
        touch();
    };

    const setRowPhoto = (
        sectionKey: string,
        index: number,
        colKey: string,
        file: File | null,
    ) => {
        if (file === null) {
            setRowUploads((current) => {
                const nextCols = { ...(current[sectionKey]?.[index] ?? {}) };
                delete nextCols[colKey];

                const nextSection = { ...(current[sectionKey] ?? {}) };

                if (Object.keys(nextCols).length === 0) {
                    delete nextSection[index];
                } else {
                    nextSection[index] = nextCols;
                }

                return { ...current, [sectionKey]: nextSection };
            });
            touch();

            return;
        }

        void prepareImageFile(file).then((ready) => {
            if (!ready) {
                return;
            }

            setRowUploads((current) => ({
                ...current,
                [sectionKey]: {
                    ...(current[sectionKey] ?? {}),
                    [index]: {
                        ...(current[sectionKey]?.[index] ?? {}),
                        [colKey]: ready,
                    },
                },
            }));
            touch();
        });
    };

    const removeSavedRowPhoto = (
        sectionKey: string,
        index: number,
        colKey: string,
    ) => {
        setKeptRowImages((current) => {
            const nextCols = { ...(current[sectionKey]?.[index] ?? {}) };
            delete nextCols[colKey];

            const nextSection = { ...(current[sectionKey] ?? {}) };

            if (Object.keys(nextCols).length === 0) {
                delete nextSection[index];
            } else {
                nextSection[index] = nextCols;
            }

            return { ...current, [sectionKey]: nextSection };
        });
        setCell(sectionKey, index, colKey, '');
    };

    const hasImageCols = form.sections.some((s) =>
        s.columns.some((c) => c.type === 'image'),
    );
    const hasAnyRowPhoto =
        Object.values(keptRowImages).some((sec) =>
            Object.values(sec).some((cols) => Object.keys(cols).length > 0),
        ) ||
        Object.values(rowUploads).some((sec) =>
            Object.values(sec).some((cols) => Object.keys(cols).length > 0),
        );

    const fillQuickStandar = () => {
        setRows((current) => {
            const next: Record<string, RowData[]> = {};

            for (const section of form.sections) {
                next[section.key] = (current[section.key] ?? []).map((row) => {
                    if (String(row.item ?? '').trim() === '') {
                        return row;
                    }

                    if (form.key === 'checklist-5s5r') {
                        return { ...row, standar: '1' };
                    }

                    if (form.key === 'patrol-check-pdm') {
                        if (
                            row.ya === '1' ||
                            row.tidak === '1' ||
                            row.na === '1'
                        ) {
                            return row;
                        }

                        return { ...row, ya: '1', tidak: null, na: null };
                    }

                    if (form.key === 'checklist-patrol-check') {
                        if (String(row.status ?? '').trim() !== '') {
                            return row;
                        }

                        return { ...row, status: 'OK' };
                    }

                    return row;
                });
            }

            return next;
        });
        touch();
    };

    const deleteDay = async (item: PdmSavedDaySummary, closeAfter = false) => {
        const confirmed = await confirmDelete(
            `Hapus data ${form.title}?`,
            `Data beserta foto eviden pada ${item.weekday}, ${item.date_label} akan dihapus permanen.`,
            'Hapus Data',
        );

        if (!confirmed) {
            return;
        }

        router.delete(forms.destroy(form.key).url, {
            data: {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                day: item.day,
            },
            preserveScroll: true,
            onSuccess: (page) => {
                const nextDoc = (
                    page.props as unknown as Partial<PdmFormInputPageProps>
                ).document;

                if (item.day === filters.day) {
                    if (nextDoc) {
                        setHeader(
                            Object.fromEntries(
                                Object.entries(nextDoc.header)
                                    .filter(([, v]) => !Array.isArray(v))
                                    .map(([k, v]) => [
                                        k,
                                        (v as string | null) ?? null,
                                    ]),
                            ) as Record<string, string | null>,
                        );
                        setRows(nextDoc.rows);
                        setKeptImages(nextDoc.images);
                        setKeptRowImages(
                            normalizeRowImages(nextDoc.row_images),
                        );
                    }

                    setDirty(false);
                    setUploads({});
                    setRowUploads({});
                    draft.clear();

                    if (closeAfter) {
                        setFormOpen(false);
                    }
                }
            },
            onError: (errors) => showValidationErrors(errors),
        });
    };

    const save = (onSaved?: () => void) => {
        const imageFields = form.fields.filter((f) => f.type === 'images');
        const payload = {
            ...query,
            header: {
                ...header,
                ...Object.fromEntries(
                    imageFields.map((f) => [
                        f.key,
                        (keptImages[f.key] ?? []).map((image) => image.path),
                    ]),
                ),
            },
            rows,
            uploads,
            ...(hasImageCols ? { row_uploads: rowUploads } : {}),
        };

        setSaving(true);
        router.post(forms.store(form.key).url, payload, {
            forceFormData: imageFields.length > 0 || hasImageCols,
            preserveScroll: true,
            onSuccess: (page) => {
                const nextDoc = (
                    page.props as unknown as Partial<PdmFormInputPageProps>
                ).document;

                if (nextDoc) {
                    setHeader(
                        Object.fromEntries(
                            Object.entries(nextDoc.header)
                                .filter(([, v]) => !Array.isArray(v))
                                .map(([k, v]) => [
                                    k,
                                    (v as string | null) ?? null,
                                ]),
                        ) as Record<string, string | null>,
                    );
                    setRows(nextDoc.rows);
                    setKeptImages(nextDoc.images);
                    setKeptRowImages(normalizeRowImages(nextDoc.row_images));
                }

                setDirty(false);
                setUploads({});
                setRowUploads({});
                draft.clear();
                onSaved?.();
            },
            onError: (errors) => showValidationErrors(errors),
            onFinish: () => setSaving(false),
        });
    };

    const exportExcel = async () => {
        setExporting(true);

        try {
            await downloadPdmFormWorkbook(
                form,
                [kop_lines[0] ?? '', kop_lines[1] ?? '', kop_lines[2] ?? ''],
                [
                    kop_lines[3],
                    activeDay
                        ? activeDay.date_label.toUpperCase()
                        : periodLabel.toUpperCase(),
                    machineName ? `MESIN ${machineName}` : null,
                ]
                    .filter(Boolean)
                    .join(' — '),
                header,
                rows,
                liveSummary,
                `${form.title.replace(/\s+/g, '_')}_${unit.name.replace(/\s+/g, '_')}_${activeDay ? activeDay.date : `${filters.month}_${filters.year}`}${machineName ? `_${machineName.replace(/\s+/g, '_')}` : ''}.xlsx`,
                (sectionKey, index, colKey) =>
                    Boolean(
                        rowUploads[sectionKey]?.[index]?.[colKey] ||
                        keptRowImages[sectionKey]?.[index]?.[colKey],
                    ),
            );
        } catch {
            toast.error('Gagal membuat file Excel.');
        } finally {
            setExporting(false);
        }
    };

    const fieldInput = (field: PdmFormField) => {
        const value = header[field.key] ?? '';

        if (field.type === 'textarea') {
            return (
                <textarea
                    value={value}
                    onChange={(e) => setField(field.key, e.target.value)}
                    disabled={!can_write}
                    className={textareaClass}
                />
            );
        }

        if (field.type === 'images') {
            const pendingList = uploads[field.key] ?? [];
            const keptList = keptImages[field.key] ?? [];
            const room = Math.max(0, 10 - keptList.length - pendingList.length);

            return (
                <div className="flex flex-col gap-2">
                    <div className="flex flex-wrap gap-2">
                        {keptList.map((image) => (
                            <div key={image.path} className="relative">
                                <a
                                    href={image.url}
                                    target="_blank"
                                    rel="noreferrer"
                                    title="Lihat foto"
                                >
                                    <img
                                        src={image.url}
                                        alt={field.label}
                                        className="h-24 rounded border object-cover"
                                    />
                                </a>
                                {can_write && (
                                    <button
                                        type="button"
                                        className="absolute top-1 right-1 rounded-full bg-destructive p-0.5 text-white"
                                        onClick={() => {
                                            setKeptImages((current) => ({
                                                ...current,
                                                [field.key]: current[
                                                    field.key
                                                ].filter(
                                                    (i) =>
                                                        i.path !== image.path,
                                                ),
                                            }));
                                            touch();
                                        }}
                                        title="Hapus foto"
                                    >
                                        <X className="size-3" />
                                    </button>
                                )}
                            </div>
                        ))}
                        {pendingList.map((file, idx) => (
                            <div
                                key={`${file.name}-${idx}`}
                                className="relative"
                            >
                                <FilePreviewThumb
                                    file={file}
                                    alt={file.name}
                                    className="h-24 rounded border object-cover ring-2 ring-amber-400"
                                />
                                <button
                                    type="button"
                                    className="absolute top-1 right-1 rounded-full bg-destructive p-0.5 text-white"
                                    onClick={() => {
                                        setUploads((current) => ({
                                            ...current,
                                            [field.key]: (
                                                current[field.key] ?? []
                                            ).filter((_, i) => i !== idx),
                                        }));
                                        touch();
                                    }}
                                    title="Batalkan foto"
                                >
                                    <X className="size-3" />
                                </button>
                            </div>
                        ))}
                    </div>
                    {can_write && room > 0 && (
                        <label className="inline-flex w-fit cursor-pointer items-center gap-1.5 rounded-md border border-input px-3 py-1.5 text-xs hover:bg-muted">
                            <ImagePlus className="size-4" />
                            Tambah foto ({room} tersisa)
                            <input
                                type="file"
                                accept="image/*"
                                multiple
                                className="hidden"
                                onChange={(e) => {
                                    const picked = Array.from(
                                        e.target.files ?? [],
                                    );
                                    e.target.value = '';
                                    void prepareImageFiles(picked, room).then(
                                        (ready) => {
                                            if (ready.length > 0) {
                                                setUploads((current) => ({
                                                    ...current,
                                                    [field.key]: [
                                                        ...(current[
                                                            field.key
                                                        ] ?? []),
                                                        ...ready,
                                                    ].slice(0, 10),
                                                }));
                                                touch();
                                            }
                                        },
                                    );
                                }}
                            />
                        </label>
                    )}
                </div>
            );
        }

        return (
            <Input
                type={
                    field.type === 'date'
                        ? 'date'
                        : field.type === 'time'
                          ? 'time'
                          : field.type === 'number'
                            ? 'number'
                            : 'text'
                }
                value={value}
                onChange={(e) => {
                    const nextVal = e.target.value;

                    if (isPerDay && field.key === dateField) {
                        const match = nextVal.match(
                            /^(\d{4})-(\d{2})-(\d{2})$/,
                        );

                        if (match) {
                            void visit(
                                {
                                    year: Number(match[1]),
                                    month: Number(match[2]),
                                    day: Number(match[3]),
                                },
                                { open: compact && formOpen },
                            );
                        }

                        return;
                    }

                    setField(field.key, nextVal);
                }}
                disabled={!can_write && !(isPerDay && field.key === dateField)}
            />
        );
    };

    const fieldBlock = (position: 'header' | 'footer') => {
        const fields = form.fields.filter(
            (f) => (f.position ?? 'header') === position,
        );

        if (fields.length === 0) {
            return null;
        }

        const groups = fields.reduce<Record<string, PdmFormField[]>>(
            (acc, field) => {
                (acc[field.group ?? ''] ??= []).push(field);

                return acc;
            },
            {},
        );

        return Object.entries(groups).map(([group, items]) => (
            <div
                key={`${position}-${group}`}
                className="pdm-fold-plain flex flex-col gap-2 rounded-md border border-border bg-card p-3"
            >
                {group && (
                    <span className="text-[13px] font-semibold">{group}</span>
                )}
                <div className="grid gap-3 md:grid-cols-2">
                    {items.map((field) => (
                        <div
                            key={field.key}
                            className={`flex flex-col gap-1.5 ${field.type === 'textarea' || field.type === 'images' ? 'md:col-span-1' : ''}`}
                        >
                            <Label
                                className={
                                    evidenceRequired &&
                                    field.type === 'images' &&
                                    !(hasImageCols && hasAnyRowPhoto)
                                        ? REQUIRED_MARK
                                        : undefined
                                }
                            >
                                {field.label}
                            </Label>
                            {fieldInput(field)}
                        </div>
                    ))}
                </div>
            </div>
        ));
    };

    const cellEditor = (
        section: PdmFormSection,
        column: PdmFormColumn,
        row: RowData,
        index: number,
    ) => {
        const value = row[column.key] ?? '';

        if (column.type === 'readonly') {
            return (
                <span className="block px-1 text-center text-xs font-medium">
                    {value}
                </span>
            );
        }

        if (column.type === 'check') {
            const checked = value === '1';

            return (
                <div className="flex justify-center">
                    <button
                        type="button"
                        role="checkbox"
                        aria-checked={checked}
                        aria-label={`${column.label} baris ${index + 1}`}
                        disabled={!can_write}
                        // On the desktop the cell around it takes the click (`dragCell`).
                        onClick={
                            compact
                                ? () => toggleCheck(section, index, column)
                                : undefined
                        }
                        className={`flex size-5 items-center justify-center rounded border transition-colors disabled:cursor-not-allowed disabled:opacity-60 ${
                            checked
                                ? column.key === 'tidak'
                                    ? 'border-rose-600 bg-rose-600 text-white'
                                    : column.key === 'na'
                                      ? 'border-slate-500 bg-slate-500 text-white'
                                      : 'border-emerald-600 bg-emerald-600 text-white'
                                : 'border-input bg-background hover:border-primary'
                        }`}
                    >
                        {checked && <Check className="size-3.5" />}
                    </button>
                </div>
            );
        }

        if (column.type === 'select') {
            return (
                <PdmCellSelect
                    value={value}
                    onChange={(next) =>
                        setCell(section.key, index, column.key, next)
                    }
                    options={column.options ?? []}
                    disabled={!can_write}
                />
            );
        }

        if (column.type === 'image') {
            const pending = rowUploads[section.key]?.[index]?.[column.key];
            const saved = keptRowImages[section.key]?.[index]?.[column.key];

            return (
                <div className="flex items-center justify-center p-1">
                    {pending ? (
                        <span className="relative inline-block">
                            <FilePreviewThumb
                                file={pending}
                                alt={column.label}
                                className="h-14 w-20 cursor-pointer rounded border object-cover ring-2 ring-amber-400"
                            />
                            {can_write && (
                                <button
                                    type="button"
                                    onClick={() =>
                                        setRowPhoto(
                                            section.key,
                                            index,
                                            column.key,
                                            null,
                                        )
                                    }
                                    className="absolute -top-1.5 -right-1.5 rounded-full bg-destructive p-0.5 text-white shadow"
                                    aria-label="Batalkan foto"
                                    title="Batalkan foto"
                                >
                                    <X className="size-3" />
                                </button>
                            )}
                        </span>
                    ) : saved ? (
                        <span className="relative inline-block">
                            <img
                                data-photo
                                src={saved.url}
                                alt={column.label}
                                className="h-14 w-20 cursor-pointer rounded border object-cover"
                            />
                            {can_write && (
                                <button
                                    type="button"
                                    onClick={() =>
                                        removeSavedRowPhoto(
                                            section.key,
                                            index,
                                            column.key,
                                        )
                                    }
                                    className="absolute -top-1.5 -right-1.5 rounded-full bg-destructive p-0.5 text-white shadow"
                                    aria-label="Hapus foto"
                                    title="Hapus foto"
                                >
                                    <X className="size-3" />
                                </button>
                            )}
                        </span>
                    ) : can_write ? (
                        <label
                            className="inline-flex h-10 cursor-pointer items-center justify-center gap-1 rounded border border-dashed border-border px-2.5 text-[11px] text-muted-foreground transition-colors hover:border-primary/50 hover:bg-muted hover:text-foreground"
                            title={`Unggah foto ${column.label.toLowerCase()}`}
                        >
                            <ImagePlus className="size-3.5" />
                            <span>Foto</span>
                            <input
                                type="file"
                                accept="image/*"
                                className="hidden"
                                onChange={(e) => {
                                    const file = e.target.files?.[0] ?? null;
                                    e.target.value = '';

                                    if (file) {
                                        setRowPhoto(
                                            section.key,
                                            index,
                                            column.key,
                                            file,
                                        );
                                    }
                                }}
                            />
                        </label>
                    ) : (
                        <span className="text-[11px] text-muted-foreground">
                            —
                        </span>
                    )}
                </div>
            );
        }

        return (
            <Input
                type={
                    column.type === 'number'
                        ? 'number'
                        : column.type === 'date'
                          ? 'date'
                          : column.type === 'time'
                            ? 'time'
                            : 'text'
                }
                value={value}
                onChange={(e) =>
                    setCell(section.key, index, column.key, e.target.value)
                }
                className={`${cellInput} ${column.align === 'c' || column.type === 'number' ? 'text-center' : ''}`}
                disabled={!can_write}
            />
        );
    };

    const sectionTable = (section: PdmFormSection) => {
        const grouped = section.columns.some((c) => c.group);
        const units = section.columns.some((c) => c.unit);
        const headRows = 1 + (grouped ? 1 : 0) + (units ? 1 : 0);
        const head = HEAD_COLORS[form.header_color] ?? HEAD_COLORS.orange;
        const list = rows[section.key] ?? [];
        const groupCells: {
            label: string;
            span: number;
            column: PdmFormColumn;
            grouped: boolean;
        }[] = [];
        section.columns.forEach((column) => {
            const last = groupCells[groupCells.length - 1];

            if (column.group && last?.grouped && last.label === column.group) {
                last.span++;
            } else {
                groupCells.push({
                    label: column.group ?? column.label,
                    span: 1,
                    column,
                    grouped: !!column.group,
                });
            }
        });
        const canAdd = can_write && !section.fixed;
        const hasActionCol =
            canAdd ||
            (can_write &&
                !!section.fixed &&
                section.columns.some((c) => c.type !== 'readonly'));

        return (
            <div key={section.key} className="flex flex-col gap-1.5">
                <div className="flex items-center justify-between gap-2">
                    <div>
                        <div className="text-sm font-semibold">
                            {section.title}
                        </div>
                        {section.note && (
                            <div className="text-xs text-muted-foreground">
                                {section.note}
                                {can_write &&
                                    section.columns.some(
                                        (c) => c.type === 'check',
                                    ) &&
                                    ` ${DRAG_HINT}`}
                            </div>
                        )}
                    </div>
                    {canAdd && (
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => addRow(section)}
                            className="h-7 gap-1 text-xs"
                        >
                            <Plus className="size-3.5" />
                            Tambah Baris
                        </Button>
                    )}
                </div>
                <div className="overflow-x-auto bg-card">
                    <table
                        className="excel-sheet w-full border-collapse text-xs"
                        style={{
                            minWidth: Math.max(
                                720,
                                section.columns.length * 80,
                            ),
                        }}
                    >
                        <thead
                            className={`${head} text-center text-[11px] font-semibold`}
                        >
                            <tr>
                                <th
                                    rowSpan={headRows}
                                    className="w-9 border border-slate-400 p-1"
                                >
                                    No
                                </th>
                                {groupCells.map((cell, i) =>
                                    cell.grouped ? (
                                        <th
                                            key={i}
                                            colSpan={cell.span}
                                            className="border border-slate-400 p-1"
                                        >
                                            {cell.label}
                                        </th>
                                    ) : (
                                        <th
                                            key={i}
                                            rowSpan={
                                                headRows -
                                                (units && cell.column.unit
                                                    ? 1
                                                    : 0)
                                            }
                                            className="border border-slate-400 p-1 leading-tight"
                                            style={
                                                cell.column.width
                                                    ? {
                                                          minWidth:
                                                              cell.column.width,
                                                      }
                                                    : undefined
                                            }
                                        >
                                            {cell.label}
                                        </th>
                                    ),
                                )}
                                {hasActionCol && (
                                    <th
                                        rowSpan={headRows}
                                        className="w-9 border border-slate-400 p-1"
                                    />
                                )}
                            </tr>
                            {grouped && (
                                <tr>
                                    {section.columns
                                        .filter((c) => c.group)
                                        .map((c) => (
                                            <th
                                                key={c.key}
                                                className="border border-slate-400 p-1 leading-tight"
                                                style={
                                                    c.width
                                                        ? { minWidth: c.width }
                                                        : undefined
                                                }
                                            >
                                                {c.label}
                                            </th>
                                        ))}
                                </tr>
                            )}
                            {units && (
                                <tr>
                                    {section.columns
                                        .filter((c) => c.unit || c.group)
                                        .map((c) => (
                                            <th
                                                key={c.key}
                                                className="border border-slate-400 p-0.5 font-normal"
                                            >
                                                {c.unit ?? ''}
                                            </th>
                                        ))}
                                </tr>
                            )}
                        </thead>
                        <tbody>
                            {list.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={
                                            1 +
                                            section.columns.length +
                                            (hasActionCol ? 1 : 0)
                                        }
                                        className="border border-border p-3 text-center text-muted-foreground"
                                    >
                                        Belum ada baris data. Klik &quot;Tambah
                                        Baris&quot; untuk menambahkan.
                                    </td>
                                </tr>
                            )}
                            {list.map((row, index) => (
                                <tr key={index} className="hover:bg-muted/30">
                                    <td className="border border-border p-1 text-center">
                                        {sectionNumberOffset(
                                            form,
                                            rows,
                                            section.key,
                                        ) +
                                            index +
                                            1}
                                    </td>
                                    {section.columns.map((column) => (
                                        <td
                                            key={column.key}
                                            {...(column.type === 'check'
                                                ? dragCell({
                                                      value:
                                                          row[column.key] ===
                                                          '1',
                                                      next:
                                                          row[column.key] !==
                                                          '1',
                                                      group: column.key,
                                                      // Dragging Ya never undoes a Tidak, which has its temuan; a click does.
                                                      locked:
                                                          column.key !==
                                                              'tidak' &&
                                                          Boolean(
                                                              column.exclusive,
                                                          ) &&
                                                          row.tidak === '1',
                                                      apply: () =>
                                                          toggleCheck(
                                                              section,
                                                              index,
                                                              column,
                                                          ),
                                                  })
                                                : {})}
                                            className={`border border-border p-0 ${column.type === 'check' ? 'select-none' : ''}`}
                                            style={
                                                column.width
                                                    ? { minWidth: column.width }
                                                    : undefined
                                            }
                                        >
                                            {cellEditor(
                                                section,
                                                column,
                                                row,
                                                index,
                                            )}
                                        </td>
                                    ))}
                                    {hasActionCol && (
                                        <td className="border border-border p-0 text-center">
                                            {canAdd ? (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-7 text-muted-foreground hover:text-destructive"
                                                    onClick={() =>
                                                        removeRow(
                                                            section.key,
                                                            index,
                                                        )
                                                    }
                                                    title="Hapus baris"
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </Button>
                                            ) : (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-7 text-muted-foreground hover:text-destructive"
                                                    onClick={() =>
                                                        clearFixedRow(
                                                            section,
                                                            index,
                                                        )
                                                    }
                                                    title="Kosongkan isi baris"
                                                >
                                                    <Eraser className="size-3.5" />
                                                </Button>
                                            )}
                                        </td>
                                    )}
                                </tr>
                            ))}
                            {section.totals && section.totals.length > 0 && (
                                <tr className="bg-muted/50 font-semibold">
                                    <td
                                        colSpan={2}
                                        className="border border-border p-1 text-center"
                                    >
                                        TOTAL
                                    </td>
                                    {section.columns.slice(1).map((column) => (
                                        <td
                                            key={column.key}
                                            className="border border-border p-1 text-center"
                                        >
                                            {section.totals?.includes(
                                                column.key,
                                            )
                                                ? columnTotal(list, column.key)
                                                : ''}
                                        </td>
                                    ))}
                                    {hasActionCol && (
                                        <td className="border border-border" />
                                    )}
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        );
    };

    const dayOptions = days.map((d) => ({
        day: d.day,
        label: `${d.weekday}, ${d.day}`,
        filled: d.saved,
    }));

    const recapSection = isPerDay && (
        <div className="rounded-md border border-border bg-card p-4">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 className="text-sm font-bold text-foreground">
                        {recapConfig.heading}
                    </h2>
                    <p className="text-xs text-muted-foreground">
                        Klik salah satu baris untuk membuka atau mengubah detail
                        pada tanggal tersebut.
                    </p>
                </div>
                <Badge variant="secondary">
                    {saved_days.length} Hari Terlaksana
                </Badge>
            </div>

            {saved_days.length === 0 ? (
                <p className="py-4 text-center text-xs text-muted-foreground">
                    Belum ada {recapConfig.emptyLabel} yang disimpan pada
                    periode {periodLabel}.
                </p>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full border-collapse text-xs">
                        <thead className="bg-muted/50 text-left text-[11px] font-semibold text-muted-foreground uppercase">
                            <tr>
                                <th className="border-b border-border px-3 py-2">
                                    Tanggal
                                </th>
                                <th className="border-b border-border px-3 py-2">
                                    {recapConfig.actorLabel}
                                </th>
                                <th className="border-b border-border px-3 py-2 text-center">
                                    {recapConfig.metricLabel}
                                </th>
                                <th className="border-b border-border px-3 py-2">
                                    {recapConfig.detailLabel}
                                </th>
                                <th className="border-b border-border px-3 py-2 text-center">
                                    Eviden
                                </th>
                                <th className="border-b border-border px-3 py-2 text-right">
                                    Aksi
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {saved_days.map((item) => {
                                const isCurrent = item.day === filters.day;
                                const actor = item.actor || item.pic_pdm || '—';
                                const metric =
                                    item.metric_label ||
                                    `${item.standar_met} / ${item.total_items}${item.kinerja_pct !== null ? ` (${item.kinerja_pct}%)` : ''}`;
                                const detail =
                                    item.detail_summary ||
                                    item.per_s_summary ||
                                    '—';

                                return (
                                    <tr
                                        key={item.date}
                                        className={`border-b border-border transition hover:bg-muted/30 ${
                                            isCurrent
                                                ? 'bg-primary/5 font-medium'
                                                : ''
                                        }`}
                                    >
                                        <td className="px-3 py-2 whitespace-nowrap">
                                            {item.weekday}, {item.date_label}
                                        </td>
                                        <td className="px-3 py-2">{actor}</td>
                                        <td className="px-3 py-2 text-center whitespace-nowrap">
                                            <Badge variant="secondary">
                                                {metric}
                                            </Badge>
                                        </td>
                                        <td className="px-3 py-2 text-muted-foreground">
                                            {detail}
                                        </td>
                                        <td className="px-3 py-2 text-center whitespace-nowrap">
                                            {item.eviden_count} foto
                                        </td>
                                        <td className="px-3 py-2 text-right whitespace-nowrap">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant={
                                                    isCurrent
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                className="h-7 text-xs"
                                                onClick={() =>
                                                    void visit({
                                                        day: item.day,
                                                    })
                                                }
                                            >
                                                {isCurrent
                                                    ? 'Sedang Dibuka'
                                                    : 'Buka'}
                                            </Button>
                                            {can_write && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    className="ml-1 h-7 text-xs text-destructive hover:text-destructive"
                                                    onClick={() =>
                                                        void deleteDay(item)
                                                    }
                                                >
                                                    <Trash2 className="size-3.5" />
                                                    Hapus
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );

    // Phones: one collapsed line per row; tick-only rows (checklists) tick inline,
    // other rows render their inputs only when opened.
    if (compact) {
        const flat = form.sections.flatMap((section) =>
            (rows[section.key] ?? []).map((row, i) => ({ section, row, i })),
        );
        const editable = (section: PdmFormSection) =>
            section.columns.filter((c) => c.type !== 'readonly');
        const tickOnly = (section: PdmFormSection) =>
            editable(section).length > 0 &&
            editable(section).every((c) => c.type === 'check');
        const ticks = (section: PdmFormSection, row: RowData, i: number) => (
            <div className="flex flex-wrap gap-3">
                {editable(section).map((column) => (
                    <label
                        key={column.key}
                        className="flex items-center gap-1.5 text-[12.5px]"
                    >
                        {cellEditor(section, column, row, i)}
                        {column.label}
                    </label>
                ))}
            </div>
        );

        // The form's header data (identitas) folds into one panel, open while a field is still empty.
        const headerFields = form.fields.filter(
            (f) => (f.position ?? 'header') === 'header',
        );
        const headerFold = headerFields.length > 0 && (
            <PdmMobileFold
                title="Identitas formulir"
                hint={headerFields.map((f) => f.label).join(' · ')}
                filled={
                    can_write &&
                    headerFields.some(
                        (f) => String(header[f.key] ?? '').trim() === '',
                    )
                }
            >
                {fieldBlock('header')}
            </PdmMobileFold>
        );

        const liveSummaryCard = liveSummary && (
            <div className="flex flex-col gap-1.5 rounded-xl border border-border bg-card p-3 text-[12.5px]">
                <p className="font-semibold">{liveSummary.title}</p>
                {liveSummary.rows.map((row, i) => (
                    <p key={i} className="text-muted-foreground">
                        {row
                            .map(
                                (cell, j) =>
                                    `${liveSummary.columns[j]}: ${cell}`,
                            )
                            .join(' · ')}
                    </p>
                ))}
            </div>
        );

        // Per-day forms (Checklist 5S5R, Patrol Check PdM, Checklist Patrol Check PdM)
        // use the same MobileEntryList -> MobileFormScreen flow as Program 5S 5R.
        if (isPerDay) {
            const currentSavedDay =
                saved_days.find((item) => item.day === filters.day) ?? null;
            const handleAddDay = () => {
                const now = new Date();
                const isSameMonth =
                    now.getFullYear() === filters.year &&
                    now.getMonth() + 1 === filters.month;
                const targetDay = isSameMonth
                    ? Math.min(now.getDate(), days.length || now.getDate())
                    : 1;

                if (targetDay === filters.day) {
                    setFormOpen(true);
                } else {
                    void visit({ day: targetDay }, { open: true });
                }
            };

            return (
                <>
                    <Head title={form.title} />
                    <InputDraftNotice draft={draft} className="mx-3 mt-3" />
                    {!formOpen ? (
                        <MobileEntryList
                            heading={`${form.title} · ${periodLabel}`}
                            count={saved_days.length}
                            empty={`Belum ada ${recapConfig.emptyLabel} ${periodLabel}. Tekan Tambah untuk mengisi.`}
                            canWrite={can_write}
                            onAdd={handleAddDay}
                            above={
                                !simplified ? (
                                    <PdmInputToolbar
                                        filters={filters}
                                        options={options}
                                        onChange={visit}
                                        dirty={dirty}
                                    />
                                ) : undefined
                            }
                        >
                            {saved_days.map((item) => {
                                const actor = item.actor || item.pic_pdm || '—';
                                const metric =
                                    item.metric_label ||
                                    `${item.standar_met}/${item.total_items}`;
                                const detail =
                                    item.detail_summary ||
                                    item.per_s_summary ||
                                    '—';

                                return (
                                    <MobileEntryCard
                                        key={item.date}
                                        title={`${item.weekday}, ${item.date_label}`}
                                        subtitle={`${actor} · Minggu ke-${item.minggu}`}
                                        badge={
                                            <EntryBadge
                                                tone={
                                                    item.kinerja_pct !== null &&
                                                    item.kinerja_pct >= 80
                                                        ? 'done'
                                                        : 'open'
                                                }
                                            >
                                                {metric}
                                            </EntryBadge>
                                        }
                                        meta={[
                                            ['Ringkasan', detail],
                                            [
                                                'Eviden',
                                                `${item.eviden_count} foto`,
                                            ],
                                        ]}
                                        onClick={() => {
                                            if (item.day === filters.day) {
                                                setFormOpen(true);
                                            } else {
                                                void visit(
                                                    { day: item.day },
                                                    { open: true },
                                                );
                                            }
                                        }}
                                    />
                                );
                            })}
                        </MobileEntryList>
                    ) : (
                        <MobileFormScreen
                            title={
                                activeDay
                                    ? `${activeDay.weekday}, ${activeDay.date_label}`
                                    : form.title
                            }
                            subtitle={form.title}
                            onBack={async () => {
                                if (dirty && !(await confirmLeaveDraft())) {
                                    return;
                                }

                                setFormOpen(false);
                            }}
                            canWrite={can_write}
                            onSave={() => save(() => setFormOpen(false))}
                            saving={saving}
                            saveDisabled={!dirty}
                        >
                            {activeDay && (
                                <div className="flex flex-wrap items-end justify-between gap-2 rounded-xl border border-border bg-card p-3">
                                    <DaySelect
                                        days={dayOptions}
                                        value={activeDay.day}
                                        onChange={(day) =>
                                            void visit({ day }, { open: true })
                                        }
                                    />
                                    <div className="flex items-center gap-1.5">
                                        {document.saved ? (
                                            <StatusBadge tone="success">
                                                Tersimpan
                                            </StatusBadge>
                                        ) : (
                                            <StatusBadge tone="neutral">
                                                Belum diisi
                                            </StatusBadge>
                                        )}
                                        {can_write &&
                                            document.saved &&
                                            currentSavedDay && (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-8 text-destructive hover:text-destructive"
                                                    aria-label="Hapus tanggal ini"
                                                    onClick={() =>
                                                        void deleteDay(
                                                            currentSavedDay,
                                                            true,
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            )}
                                    </div>
                                </div>
                            )}

                            {form.key === 'patrol-check-pdm' &&
                            rows.checklist ? (
                                <>
                                    <PdmPatrolCheckMobile
                                        rows={rows.checklist}
                                        canWrite={can_write}
                                        onChange={(index, patch) => {
                                            setRows((current) => ({
                                                ...current,
                                                checklist:
                                                    current.checklist.map(
                                                        (row, i) =>
                                                            i === index
                                                                ? {
                                                                      ...row,
                                                                      ...patch,
                                                                  }
                                                                : row,
                                                    ),
                                            }));
                                            touch();
                                        }}
                                        header={null}
                                        footer={
                                            <>
                                                {liveSummaryCard}
                                                {fieldBlock('footer')}
                                            </>
                                        }
                                    />
                                </>
                            ) : form.key === 'checklist-5s5r' ? (
                                <PdmChecklist5s5rMobile
                                    sections={form.sections}
                                    rows={rows}
                                    canWrite={can_write}
                                    keptRowImages={keptRowImages}
                                    rowUploads={rowUploads}
                                    header={null}
                                    summary={liveSummaryCard}
                                    footer={fieldBlock('footer')}
                                    onFillAllStandar={fillQuickStandar}
                                    onToggleStandar={(sectionKey, index) => {
                                        const section = form.sections.find(
                                            (s) => s.key === sectionKey,
                                        );
                                        const column = section?.columns.find(
                                            (c) => c.key === 'standar',
                                        );

                                        if (section && column) {
                                            toggleCheck(section, index, column);
                                        }
                                    }}
                                    onCellChange={setCell}
                                    onAddRow={addRow}
                                    onRemoveRow={removeRow}
                                    onRowPhoto={setRowPhoto}
                                    onRemoveSavedRowPhoto={removeSavedRowPhoto}
                                />
                            ) : (
                                <>
                                    {can_write && (
                                        <div className="flex items-center justify-between gap-2 rounded-xl border border-primary/20 bg-primary/5 px-3 py-2">
                                            <p className="text-[12.5px] font-semibold text-foreground">
                                                Checklist Area PdM
                                            </p>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={fillQuickStandar}
                                                className="h-8 gap-1 text-xs"
                                            >
                                                <Sparkles className="size-3.5 text-primary" />
                                                {recapConfig.quickFillLabel}
                                            </Button>
                                        </div>
                                    )}
                                    <MobileCompactRows
                                        canWrite={can_write}
                                        focus={focus}
                                        onSave={(done) => save(done)}
                                        saving={saving}
                                        dirty={dirty}
                                        formSubtitle={form.title}
                                        rows={flat.map(
                                            ({ section, row, i }, index) => {
                                                const summaryLine = rowSummary(
                                                    section.columns,
                                                    row,
                                                );
                                                const quick = tickOnly(section);

                                                return {
                                                    key: index,
                                                    index,
                                                    section: section.key,
                                                    title: summaryLine.title,
                                                    subtitle: quick
                                                        ? undefined
                                                        : summaryLine.subtitle,
                                                    searchText:
                                                        summaryLine.searchText,
                                                    empty: summaryLine.empty,
                                                    quick: quick
                                                        ? ticks(section, row, i)
                                                        : undefined,
                                                    quickOnly: quick,
                                                };
                                            },
                                        )}
                                        sections={form.sections.map(
                                            (section) => ({
                                                key: section.key,
                                                title: section.title,
                                                action: can_write &&
                                                    !section.fixed && (
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            className="h-7 gap-1 text-xs"
                                                            onClick={() =>
                                                                addRow(section)
                                                            }
                                                        >
                                                            <Plus className="size-3.5" />
                                                            Tambah
                                                        </Button>
                                                    ),
                                            }),
                                        )}
                                        renderEditor={(index) => {
                                            const { section, row, i } =
                                                flat[index];

                                            return (
                                                <>
                                                    {editable(section).map(
                                                        (column) => (
                                                            <CompactField
                                                                key={column.key}
                                                                label={`${column.group ? `${column.group} · ` : ''}${column.label}${column.unit ? ` (${column.unit})` : ''}`}
                                                            >
                                                                <div
                                                                    className={
                                                                        column.type ===
                                                                            'check' ||
                                                                        column.type ===
                                                                            'image'
                                                                            ? ''
                                                                            : 'rounded-md border border-input bg-background'
                                                                    }
                                                                >
                                                                    {cellEditor(
                                                                        section,
                                                                        column,
                                                                        row,
                                                                        i,
                                                                    )}
                                                                </div>
                                                            </CompactField>
                                                        ),
                                                    )}
                                                </>
                                            );
                                        }}
                                        onRemove={(index) => {
                                            const { section, i } = flat[index];

                                            if (!section.fixed) {
                                                removeRow(section.key, i);
                                            }
                                        }}
                                    />
                                    {liveSummaryCard}
                                    {fieldBlock('footer')}
                                </>
                            )}
                        </MobileFormScreen>
                    )}
                </>
            );
        }

        return (
            <>
                <Head title={form.title} />
                <div
                    className={`flex flex-1 flex-col gap-3 p-4 ${can_write ? 'pb-28' : ''}`}
                >
                    <PageHeader
                        title={form.title}
                        description={`${unit.name} · ${periodLabel}${machineName ? ` · ${machineName}` : ''}`}
                    />
                    {/* Phone (user, 2026-12-11): straight to the input — no Excel / PDF row, kop or info note. */}
                    <PdmInputToolbar
                        filters={filters}
                        options={options}
                        onChange={visit}
                        dirty={dirty}
                    />
                    <InputDraftNotice draft={draft} />
                    {form.per_machine && options.machines.length > 0 && (
                        <div className="rounded-md border border-border bg-card p-3">
                            <OperasiSelect
                                label="Mesin"
                                value={String(filters.machine_id ?? '')}
                                onChange={(value) =>
                                    visit({ machine_id: Number(value) })
                                }
                                options={options.machines.map((m) => ({
                                    value: String(m.id),
                                    label: m.name,
                                }))}
                                className="w-full"
                            />
                        </div>
                    )}
                    {form.key === 'patrol-check-pdm' && rows.checklist ? (
                        // Patrol Check PdM on the phone: the operator Patrol Check layout (user, 2026-12-03).
                        <PdmPatrolCheckMobile
                            rows={rows.checklist}
                            canWrite={can_write}
                            onChange={(index, patch) => {
                                setRows((current) => ({
                                    ...current,
                                    checklist: current.checklist.map(
                                        (row, i) =>
                                            i === index
                                                ? { ...row, ...patch }
                                                : row,
                                    ),
                                }));
                                touch();
                            }}
                            header={null}
                            footer={fieldBlock('footer')}
                        />
                    ) : (
                        <>
                            {headerFold}

                            <MobileCompactRows
                                canWrite={can_write}
                                focus={focus}
                                onSave={(done) => save(done)}
                                saving={saving}
                                dirty={dirty}
                                formSubtitle={form.title}
                                rows={flat.map(({ section, row, i }, index) => {
                                    const summaryLine = rowSummary(
                                        section.columns,
                                        row,
                                    );
                                    const quick = tickOnly(section);

                                    return {
                                        key: index,
                                        index,
                                        section: section.key,
                                        title: summaryLine.title,
                                        subtitle: quick
                                            ? undefined
                                            : summaryLine.subtitle,
                                        searchText: summaryLine.searchText,
                                        empty: summaryLine.empty,
                                        quick: quick
                                            ? ticks(section, row, i)
                                            : undefined,
                                        quickOnly: quick,
                                    };
                                })}
                                sections={form.sections.map((section) => ({
                                    key: section.key,
                                    title: section.title,
                                    action: can_write && !section.fixed && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            className="h-7 gap-1 text-xs"
                                            onClick={() => addRow(section)}
                                        >
                                            <Plus className="size-3.5" />
                                            Tambah
                                        </Button>
                                    ),
                                    footer: section.totals &&
                                        section.totals.length > 0 && (
                                            <p className="rounded-lg bg-muted/60 px-3 py-2 text-[12px]">
                                                <span className="font-semibold">
                                                    Total
                                                </span>{' '}
                                                {section.totals
                                                    .map(
                                                        (key) =>
                                                            `${section.columns.find((c) => c.key === key)?.label ?? key}: ${columnTotal(rows[section.key] ?? [], key)}`,
                                                    )
                                                    .join(' · ')}
                                            </p>
                                        ),
                                }))}
                                renderEditor={(index) => {
                                    const { section, row, i } = flat[index];
                                    const readonlyCols = section.columns.filter(
                                        (column) =>
                                            column.type === 'readonly' &&
                                            String(
                                                row[column.key] ?? '',
                                            ).trim() !== '',
                                    );

                                    return (
                                        <>
                                            {readonlyCols.map((column) => (
                                                <CompactField
                                                    key={column.key}
                                                    label={`${column.group ? `${column.group} · ` : ''}${column.label}${column.unit ? ` (${column.unit})` : ''}`}
                                                >
                                                    <div className="rounded-md border border-border/70 bg-muted/60 px-2.5 py-2 text-xs leading-snug font-medium break-words whitespace-normal text-foreground">
                                                        {String(
                                                            row[column.key],
                                                        )}
                                                    </div>
                                                </CompactField>
                                            ))}
                                            {editable(section).map((column) => (
                                                <CompactField
                                                    key={column.key}
                                                    label={`${column.group ? `${column.group} · ` : ''}${column.label}${column.unit ? ` (${column.unit})` : ''}`}
                                                >
                                                    <div
                                                        className={
                                                            column.type ===
                                                                'check' ||
                                                            column.type ===
                                                                'image'
                                                                ? ''
                                                                : 'rounded-md border border-input bg-background'
                                                        }
                                                    >
                                                        {cellEditor(
                                                            section,
                                                            column,
                                                            row,
                                                            i,
                                                        )}
                                                    </div>
                                                </CompactField>
                                            ))}
                                        </>
                                    );
                                }}
                                onRemove={(index) => {
                                    const { section, i } = flat[index];

                                    if (!section.fixed) {
                                        removeRow(section.key, i);
                                    }
                                }}
                            />

                            {liveSummary && (
                                <div className="flex flex-col gap-1.5 rounded-xl border border-border bg-card p-3 text-[12.5px]">
                                    <p className="font-semibold">
                                        {liveSummary.title}
                                    </p>
                                    {liveSummary.rows.map((row, i) => (
                                        <p
                                            key={i}
                                            className="text-muted-foreground"
                                        >
                                            {row
                                                .map(
                                                    (cell, j) =>
                                                        `${liveSummary.columns[j]}: ${cell}`,
                                                )
                                                .join(' · ')}
                                        </p>
                                    ))}
                                </div>
                            )}

                            {fieldBlock('footer')}
                            {recapSection}
                        </>
                    )}
                </div>

                {can_write && (
                    <StickyActionBar>
                        <Button
                            onClick={() => save()}
                            disabled={saving || !dirty}
                            className="h-11 w-full gap-1.5"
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

    return (
        <>
            <Head title={form.title} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={form.title}
                    description={`${form.description} — ${unit.name} · ${periodLabel}${machineName ? ` · ${machineName}` : ''}.`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                onClick={() => router.get(backHref)}
                            >
                                Kembali
                            </Button>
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
                                onClick={() =>
                                    window.open(
                                        forms.pdf(form.key, {
                                            query: isPerDay
                                                ? {
                                                      unit_id: filters.unit_id,
                                                      month: filters.month,
                                                      year: filters.year,
                                                  }
                                                : query,
                                        }).url,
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
                                    disabled={saving || !dirty}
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
                {isPerDay && activeDay ? (
                    <div className="flex flex-wrap items-end justify-between gap-3 rounded-md border border-border bg-card p-3">
                        <div className="flex flex-wrap items-end gap-3">
                            <OperasiSelect
                                label="Unit"
                                value={String(filters.unit_id)}
                                onChange={(value) =>
                                    void visit({ unit_id: Number(value) })
                                }
                                options={options.units.map((u) => ({
                                    value: String(u.id),
                                    label: u.name,
                                }))}
                            />
                            <OperasiSelect
                                label="Bulan"
                                value={String(filters.month)}
                                onChange={(value) =>
                                    void visit({ month: Number(value) })
                                }
                                options={OPERASI_MONTHS.map((label, index) => ({
                                    value: String(index + 1),
                                    label,
                                }))}
                            />
                            <OperasiSelect
                                label="Tahun"
                                value={String(filters.year)}
                                onChange={(value) =>
                                    void visit({ year: Number(value) })
                                }
                                options={options.years.map((y) => ({
                                    value: String(y),
                                    label: String(y),
                                }))}
                            />
                            <DaySelect
                                days={dayOptions}
                                value={activeDay.day}
                                onChange={(day) => void visit({ day })}
                            />
                        </div>
                        <div className="flex flex-wrap items-center gap-2 text-[13px]">
                            {dirty ? (
                                <div className="flex items-center gap-2">
                                    <StatusBadge tone="warning">
                                        Ada perubahan belum disimpan
                                    </StatusBadge>
                                    {can_write && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            onClick={() => save()}
                                            disabled={saving}
                                            className="h-7 gap-1 px-2.5 text-xs"
                                        >
                                            <Save className="size-3.5" />
                                            {saving ? 'Menyimpan…' : 'Simpan'}
                                        </Button>
                                    )}
                                </div>
                            ) : saved_days.length > 0 ? (
                                <StatusBadge tone="success">
                                    {saved_days.length} hari terisi
                                </StatusBadge>
                            ) : (
                                <StatusBadge tone="neutral">
                                    Belum ada data
                                </StatusBadge>
                            )}
                        </div>
                    </div>
                ) : (
                    <div className="flex flex-wrap items-end gap-3">
                        <PdmInputToolbar
                            filters={filters}
                            options={options}
                            onChange={visit}
                            dirty={dirty}
                        />
                        {form.per_machine && (
                            <div className="rounded-md border border-border bg-card p-3">
                                {options.machines.length > 0 ? (
                                    <OperasiSelect
                                        label="Mesin"
                                        value={String(filters.machine_id ?? '')}
                                        onChange={(value) =>
                                            visit({ machine_id: Number(value) })
                                        }
                                        options={options.machines.map((m) => ({
                                            value: String(m.id),
                                            label: m.name,
                                        }))}
                                    />
                                ) : (
                                    <p className="text-[13px] text-amber-600">
                                        Unit ini belum punya data mesin —
                                        tambahkan di Master Mesin.
                                    </p>
                                )}
                            </div>
                        )}
                    </div>
                )}

                {!document.saved && (
                    <p className="text-[13px] text-muted-foreground">
                        Belum ada data tersimpan untuk{' '}
                        {activeDay
                            ? `tanggal ${activeDay.weekday}, ${activeDay.date_label}`
                            : 'periode ini'}
                        {machineName ? ` (${machineName})` : ''}. Baris kosong
                        tidak ikut disimpan. PDF mencetak data tersimpan; Excel
                        mencetak isian di layar.
                    </p>
                )}

                <div className="flex flex-col gap-2">
                    <PdmDocumentHeader
                        lines={kop_lines}
                        period={`${periodLabel}${machineName ? ` · Mesin ${machineName}` : ''}`}
                    />
                    {isPerDay && activeDay && (
                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border bg-muted/20 px-3 py-2 text-xs">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="text-muted-foreground">
                                    Periode: Bulan {periodLabel}
                                </span>
                                <Badge variant="default" className="text-xs">
                                    {activeDay.weekday}, {activeDay.date_label}{' '}
                                    — Minggu ke-{activeDay.minggu}
                                </Badge>
                            </div>
                            {can_write && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={fillQuickStandar}
                                    className="h-7 gap-1.5 text-xs"
                                >
                                    <Sparkles className="size-3.5 text-primary" />
                                    {recapConfig.quickFillLabel}
                                </Button>
                            )}
                        </div>
                    )}
                </div>

                {fieldBlock('header')}

                {form.sections.map((section) => (
                    <Fragment key={section.key}>
                        {sectionTable(section)}
                    </Fragment>
                ))}

                {liveSummary && (
                    <div className="flex flex-col gap-1.5">
                        <div className="text-sm font-semibold">
                            {liveSummary.title}
                        </div>
                        <div className="overflow-x-auto bg-card md:w-2/3">
                            <table className="excel-sheet w-full border-collapse text-xs">
                                <thead
                                    className={`${HEAD_COLORS[form.header_color] ?? HEAD_COLORS.orange} text-center text-[11px] font-semibold`}
                                >
                                    <tr>
                                        {liveSummary.columns.map((label) => (
                                            <th
                                                key={label}
                                                className="border border-slate-400 p-1"
                                            >
                                                {label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {liveSummary.rows.map((row, i) => (
                                        <tr key={i}>
                                            {row.map((cell, j) => (
                                                <td
                                                    key={j}
                                                    className="border border-border p-1 text-center"
                                                >
                                                    {cell}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <p className="text-[12px] text-muted-foreground">
                            {isPerDay
                                ? 'Rekap dihitung otomatis dari isian pada tanggal ini (simpan untuk menyimpan perubahan).'
                                : 'Akumulatif dihitung dari data tersimpan (perbarui dengan Simpan).'}
                        </p>
                    </div>
                )}

                {fieldBlock('footer')}
                {recapSection}
            </div>
        </>
    );
}

/**
 * Breadcrumbs of a generic PdM form page (pages/pdm/input/{form}/index.tsx).
 */
export function pdmFormBreadcrumbs(formKey: string, title: string) {
    return [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input PdM & Maturity Level', href: pdmInput.index() },
        { title, href: forms.index(formKey) },
    ];
}
