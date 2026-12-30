import { Head, router } from '@inertiajs/react';
import { ChevronDown, Plus, Trash2 } from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import { toast } from 'sonner';
import {
    CompactSelect,
    FormulirDocumentLayout,
    MetaField,
    savedDocumentDraft,
    useFormulirDocument,
} from '@/components/k3/formulir-document';
import type { FormulirDocumentProps } from '@/components/k3/formulir-document';
import {
    FormulirNotes,
    FormulirPeriodFilters,
} from '@/components/k3/formulir-sheet';
import { choiceTone, FormulirTools } from '@/components/k3/formulir-tools';
import { ChoiceChips } from '@/components/mobile/choice-chips';
import { OPERASI_MONTHS } from '@/components/operasi/filter-select';
import { StatusBadge } from '@/components/status-badge';
import { AutoWrapCellInput } from '@/components/ui/auto-wrap-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useInputDraft } from '@/hooks/use-input-draft';
import {
    useCompactLayout,
    useSimplifiedMobileInput,
} from '@/hooks/use-mobile-module';
import { confirmLeaveDraft, confirmReset } from '@/lib/confirm-dialog';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import formulir from '@/routes/k3/formulir';
import recordRoutes from '@/routes/k3/formulir/record';
import type { IdName } from '@/types';

export type RecordColumn = {
    key: string;
    label: string;
    type: 'text' | 'date' | 'select';
    options?: string[];
    group?: string;
    width?: string;
    align?: 'left' | 'center';
    item?: boolean;
};

export type RecordSection = {
    key: string;
    label: string | null;
    letter: string | null;
    addable: boolean;
    columns: RecordColumn[];
};

type CellValues = Record<string, string>;

type Row = CellValues & { _key: string };

type HistoryItem = {
    year: number;
    month: number;
    week: number;
    label: string;
    format: string;
    updated_at: string | null;
};

export type FormulirRecordPageProps = FormulirDocumentProps & {
    form: {
        key: string;
        title: string;
        description: string;
        period: 'monthly' | 'weekly';
        single_table: boolean;
        header_fields: { key: string; label: string }[];
        notes_label: string | null;
        sign_place: boolean;
        sections: RecordSection[];
    };
    unit: { id: number; name: string; service_unit_name: string | null };
    filters: { unit_id: number; month: number; year: number; week: number };
    options: { units: IdName[]; years: number[] };
    sections: Record<string, CellValues[]>;
    header: Record<string, string>;
    catatan: string;
    has_saved: boolean;
    history: HistoryItem[];
    can_write: boolean;
};

/** Nilai yang dianggap perlu tindak lanjut pada ringkasan. */
const ATTENTION_VALUES = [
    'Rusak',
    'Kurang Baik',
    'Tidak Ada',
    'Tidak Sesuai',
    'Open',
    'On Progress',
];

let rowSeed = 0;
const withKeys = (rows: CellValues[]): Row[] =>
    rows.map((row) => ({ ...row, _key: `r${++rowSeed}` }));

const toRowState = (
    sections: Record<string, CellValues[]>,
    definitions: RecordSection[],
) =>
    Object.fromEntries(
        definitions.map((section) => [
            section.key,
            withKeys(sections[section.key] ?? []),
        ]),
    ) as Record<string, Row[]>;

/** The rows as stored, without the keys of the screen. */
const toStored = (rows: Record<string, Row[]>): Record<string, CellValues[]> =>
    Object.fromEntries(
        Object.entries(rows).map(([key, sectionRows]) => [
            key,
            sectionRows.map((row) => {
                const { _key, ...values } = row; // eslint-disable-line @typescript-eslint/no-unused-vars

                return values;
            }),
        ]),
    );

const isBlank = (value: string | undefined) =>
    ['', '-'].includes((value ?? '').trim());

/** The answer when nothing is wrong, e.g. "Baik" or "Sesuai". */
const goodAnswer = (column: RecordColumn): string | undefined =>
    column.type === 'select'
        ? ['Baik', 'Sesuai'].find((answer) => column.options?.includes(answer))
        : undefined;

const emptyRow = (section: RecordSection): Row => ({
    ...Object.fromEntries(
        section.columns.map((column) => [
            column.key,
            column.type === 'text' ? '' : '-',
        ]),
    ),
    _key: `r${++rowSeed}`,
});

/**
 * Halaman bersama Formulir K3 berbasis lembar (definisi kolom dari
 * K3FormulirRegistry): editor tabel + dokumen resmi / PDF.
 */
export function FormulirRecordPage(props: FormulirRecordPageProps) {
    const {
        form,
        unit,
        filters,
        options,
        header: initialHeader,
        has_saved,
        history,
        can_write,
    } = props;

    const [rows, setRows] = useState<Record<string, Row[]>>(() =>
        toRowState(props.sections, form.sections),
    );
    const [openRowKey, setOpenRowKey] = useState<string | null>(() => {
        for (const section of form.sections) {
            const first = rows[section.key]?.[0];

            if (first) {
                return first._key;
            }
        }

        return null;
    });
    const [header, setHeader] = useState<Record<string, string>>(initialHeader);
    const [catatan, setCatatan] = useState<string>(props.catatan);
    const [dirty, setDirty] = useState<boolean>(false);
    const [saving, setSaving] = useState<boolean>(false);
    const compact = useCompactLayout();
    const simplified = useSimplifiedMobileInput();
    const doc = useFormulirDocument(props, () => setDirty(true));

    // Unsaved input stays a draft on this device, like the other input pages.
    const saved = useMemo(
        () => ({
            sections: toStored(toRowState(props.sections, form.sections)),
            header: initialHeader,
            catatan: props.catatan,
            document: savedDocumentDraft(props),
        }),
        [props, form.sections, initialHeader],
    );
    const draft = useInputDraft({
        key: `k3-formulir:${form.key}:${filters.unit_id}:${filters.year}-${filters.month}-${filters.week}`,
        value: {
            sections: toStored(rows),
            header,
            catatan,
            document: doc.draft,
        },
        pristine: saved,
        onRestore: (value) => {
            setRows(toRowState(value.sections, form.sections));
            setOpenRowKey(null);
            setHeader(value.header);
            setCatatan(value.catatan);
            doc.restore(value.document);
            setDirty(value !== saved);
        },
        enabled: can_write,
        dirty,
    });

    const isWeekly = form.period === 'weekly';
    const monthName =
        OPERASI_MONTHS[filters.month - 1] ?? `Bulan ${filters.month}`;
    const periodLabel = `${isWeekly ? `Minggu ke-${filters.week} ` : ''}${monthName} ${filters.year}`;

    const visit = async (
        patch: Partial<FormulirRecordPageProps['filters']>,
    ) => {
        if (dirty && !(await confirmLeaveDraft())) {
            return;
        }

        router.get(
            recordRoutes.index({ form: form.key }).url,
            { ...filters, ...patch },
            { preserveState: false, preserveScroll: true },
        );
    };

    const goBack = async () => {
        if (dirty && !(await confirmLeaveDraft())) {
            return;
        }

        router.get(formulir.index().url, {
            unit_id: filters.unit_id,
            month: filters.month,
            year: filters.year,
        });
    };

    const updateCell = (
        sectionKey: string,
        rowKey: string,
        column: string,
        value: string,
    ) => {
        setRows((prev) => ({
            ...prev,
            [sectionKey]: prev[sectionKey].map((row) =>
                row._key === rowKey ? { ...row, [column]: value } : row,
            ),
        }));
        setDirty(true);
    };

    const addRow = (section: RecordSection) => {
        const created = emptyRow(section);

        setRows((prev) => ({
            ...prev,
            [section.key]: [...prev[section.key], created],
        }));
        setOpenRowKey(created._key);
        setDirty(true);
        toast.info(
            `Baris baru ditambahkan${section.label ? ` pada ${section.label}` : ''}.`,
        );
    };

    const toggleOpenRow = (rowKey: string) =>
        setOpenRowKey((prev) => (prev === rowKey ? null : rowKey));

    const deleteRow = (sectionKey: string, rowKey: string) => {
        setRows((prev) => ({
            ...prev,
            [sectionKey]: prev[sectionKey].filter((row) => row._key !== rowKey),
        }));
        setDirty(true);
    };

    const resetChanges = async () => {
        if (await confirmReset()) {
            draft.discard();
            toast.info('Perubahan dibatalkan.');
        }
    };

    const save = (onSuccess?: () => void) => {
        if (!can_write) {
            return;
        }

        setSaving(true);

        router.post(
            recordRoutes.store({ form: form.key }).url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                week: filters.week,
                sections: toStored(rows),
                header,
                catatan: catatan.trim(),
                ...doc.payload(),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setDirty(false);
                    draft.clear();
                    doc.refreshPreview();
                    onSuccess?.();
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    const attention = useMemo(() => {
        const selectKeys = form.sections.flatMap((section) =>
            section.columns
                .filter((c) => c.type === 'select')
                .map((c) => c.key),
        );

        return Object.values(rows)
            .flat()
            .filter((row) =>
                selectKeys.some((key) => ATTENTION_VALUES.includes(row[key])),
            ).length;
    }, [rows, form.sections]);

    // Only lists of items are filled in one go; a list of findings is typed per finding.
    const listSections = form.sections.filter((section) =>
        section.columns.some((column) => column.item),
    );
    const listColumns = listSections.flatMap((section) => section.columns);
    const goodAnswers = [
        ...new Set(listColumns.map(goodAnswer).filter((answer) => !!answer)),
    ] as string[];

    /** Puts a value in the empty cells of the named items; returns how many. */
    const fillBlank = (
        valueOf: (column: RecordColumn) => string | undefined,
    ): number => {
        let filled = 0;
        const next = { ...rows };

        listSections.forEach((section) => {
            next[section.key] = rows[section.key].map((row) => {
                if (isBlank(row.item)) {
                    return row;
                }

                const patch: CellValues = {};
                section.columns.forEach((column) => {
                    const value = valueOf(column);

                    if (value !== undefined && isBlank(row[column.key])) {
                        patch[column.key] = value;
                        filled++;
                    }
                });

                return { ...row, ...patch };
            });
        });

        if (filled > 0) {
            setRows(next);
            setDirty(true);
        }

        return filled;
    };

    const previous = has_saved
        ? undefined
        : history.find(
              (item) =>
                  item.year * 1000 + item.month * 10 + item.week <
                  filters.year * 1000 + filters.month * 10 + filters.week,
          );

    const updateHeader = (key: string, value: string) => {
        setHeader((prev) => ({ ...prev, [key]: value }));
        setDirty(true);
    };

    const updateCatatan = (value: string) => {
        setCatatan(value);
        setDirty(true);
    };

    return (
        <>
            <Head title={`${form.title} - ${unit.name}`} />

            <FormulirDocumentLayout
                title={form.title}
                unitName={unit.name}
                periodLabel={periodLabel}
                backHref={formulir.index({
                    query: {
                        unit_id: filters.unit_id,
                        month: filters.month,
                        year: filters.year,
                    },
                })}
                badges={
                    attention > 0 && (
                        <StatusBadge tone="warning">
                            {attention} perlu tindak lanjut
                        </StatusBadge>
                    )
                }
                hasSaved={has_saved}
                canWrite={can_write}
                dirty={dirty}
                saving={saving}
                doc={doc}
                documentProps={props}
                showSignPlace={form.sign_place}
                draft={draft}
                tools={
                    <FormulirTools<{
                        sections: Record<string, CellValues[]>;
                        header: Record<string, string>;
                    }>
                        filters={filters}
                        copyFrom={previous?.label ?? null}
                        dirty={dirty}
                        onCopy={(copy) => {
                            setRows(toRowState(copy.sections, form.sections));
                            setOpenRowKey(null);
                            setHeader(copy.header);
                            setDirty(true);
                        }}
                        onFillDate={
                            listColumns.some((column) => column.type === 'date')
                                ? (date) =>
                                      fillBlank((column) =>
                                          column.type === 'date'
                                              ? date
                                              : undefined,
                                      )
                                : undefined
                        }
                        goodAnswers={goodAnswers}
                        onFillGood={() => fillBlank(goodAnswer)}
                    />
                }
                onSave={save}
                onReset={resetChanges}
                onBack={goBack}
                history={history.map((item) => ({
                    key: `${item.year}-${item.month}-${item.week}`,
                    label: item.label,
                    description: `Mode: ${item.format === 'html' ? 'Teks HTML' : 'Form'} • diperbarui ${item.updated_at ?? '-'}`,
                    onOpen: () =>
                        visit({
                            month: item.month,
                            year: item.year,
                            week: item.week,
                        }),
                }))}
                periodControls={
                    !compact ? (
                        <FormulirPeriodFilters
                            filters={{
                                unit_id: filters.unit_id,
                                month: filters.month,
                                year: filters.year,
                                week: isWeekly ? filters.week : undefined,
                            }}
                            units={options.units}
                            years={options.years}
                            onChange={visit}
                        />
                    ) : (
                        <>
                            <MetaField label="Unit Pembangkit">
                                <CompactSelect
                                    value={String(filters.unit_id)}
                                    onChange={(v) =>
                                        visit({ unit_id: Number(v) })
                                    }
                                    options={options.units.map((u) => ({
                                        value: String(u.id),
                                        label: u.name,
                                    }))}
                                    disabled={options.units.length <= 1}
                                />
                            </MetaField>
                            <div
                                className={`grid gap-2 ${
                                    isWeekly && simplified
                                        ? 'grid-cols-1'
                                        : 'grid-cols-2'
                                }`}
                            >
                                {isWeekly && (
                                    <MetaField label="Minggu">
                                        <CompactSelect
                                            value={String(filters.week)}
                                            onChange={(v) =>
                                                visit({ week: Number(v) })
                                            }
                                            options={[1, 2, 3, 4, 5].map(
                                                (w) => ({
                                                    value: String(w),
                                                    label: `Ke-${w}`,
                                                }),
                                            )}
                                        />
                                    </MetaField>
                                )}
                                <MetaField
                                    label="Bulan"
                                    className={isWeekly ? 'col-span-2' : ''}
                                >
                                    <CompactSelect
                                        value={String(filters.month)}
                                        onChange={(v) =>
                                            visit({ month: Number(v) })
                                        }
                                        options={OPERASI_MONTHS.map(
                                            (label, index) => ({
                                                value: String(index + 1),
                                                label,
                                            }),
                                        )}
                                    />
                                </MetaField>
                                <MetaField label="Tahun">
                                    <CompactSelect
                                        value={String(filters.year)}
                                        onChange={(v) =>
                                            visit({ year: Number(v) })
                                        }
                                        options={options.years.map((y) => ({
                                            value: String(y),
                                            label: String(y),
                                        }))}
                                    />
                                </MetaField>
                            </div>
                        </>
                    )
                }
            >
                {form.header_fields.length > 0 &&
                    (compact ? (
                        <div className="grid grid-cols-2 gap-2.5 rounded-md border border-border p-2.5">
                            {form.header_fields.map((field) => (
                                <MetaField key={field.key} label={field.label}>
                                    <Input
                                        value={header[field.key] ?? ''}
                                        onChange={(e) =>
                                            updateHeader(
                                                field.key,
                                                e.target.value,
                                            )
                                        }
                                        disabled={!can_write}
                                        className="h-9 text-xs"
                                    />
                                </MetaField>
                            ))}
                        </div>
                    ) : (
                        <table className="excel-sheet w-full text-xs [&_td]:h-8">
                            <tbody>
                                <tr>
                                    <td className="bg-muted/60 px-2 font-semibold whitespace-nowrap">
                                        Unit / Lokasi
                                    </td>
                                    <td className="px-2">{unit.name}</td>
                                    {form.header_fields.map((field) => (
                                        <Fragment key={field.key}>
                                            <td className="bg-muted/60 px-2 font-semibold whitespace-nowrap">
                                                {field.label}
                                            </td>
                                            <td
                                                className={
                                                    can_write ? '' : 'px-2'
                                                }
                                            >
                                                {can_write ? (
                                                    <input
                                                        value={
                                                            header[field.key] ??
                                                            ''
                                                        }
                                                        onChange={(e) =>
                                                            updateHeader(
                                                                field.key,
                                                                e.target.value,
                                                            )
                                                        }
                                                        aria-label={field.label}
                                                        className="h-8 w-full"
                                                    />
                                                ) : (
                                                    header[field.key] || '-'
                                                )}
                                            </td>
                                        </Fragment>
                                    ))}
                                </tr>
                            </tbody>
                        </table>
                    ))}

                {form.single_table ? (
                    <SectionTable
                        sections={form.sections}
                        rows={rows}
                        canWrite={can_write}
                        showSectionRows
                        openRowKey={openRowKey}
                        onToggleRow={toggleOpenRow}
                        onChange={updateCell}
                        onAdd={addRow}
                        onDelete={deleteRow}
                    />
                ) : (
                    form.sections.map((section) => (
                        <div key={section.key} className="space-y-0">
                            {compact && section.label && (
                                <div className="rounded-t-md bg-[#1f4e79] px-3 py-1.5 text-xs font-bold tracking-wide text-white uppercase">
                                    {section.letter
                                        ? `${section.letter}. `
                                        : ''}
                                    {section.label}
                                </div>
                            )}
                            <SectionTable
                                sections={[section]}
                                rows={rows}
                                canWrite={can_write}
                                showSectionRows={false}
                                openRowKey={openRowKey}
                                onToggleRow={toggleOpenRow}
                                onChange={updateCell}
                                onAdd={addRow}
                                onDelete={deleteRow}
                            />
                        </div>
                    ))
                )}

                {form.notes_label &&
                    (compact ? (
                        <div className="space-y-1.5 text-xs">
                            <Label htmlFor="catatan" className="font-semibold">
                                {form.notes_label}:
                            </Label>
                            {can_write ? (
                                <Textarea
                                    id="catatan"
                                    value={catatan}
                                    onChange={(e) =>
                                        updateCatatan(e.target.value)
                                    }
                                    rows={3}
                                    placeholder="Tulis catatan pemeriksaan di sini..."
                                    className="text-xs"
                                />
                            ) : (
                                <p className="text-muted-foreground italic">
                                    {catatan || 'Tidak ada catatan.'}
                                </p>
                            )}
                        </div>
                    ) : (
                        <FormulirNotes
                            label={form.notes_label}
                            value={catatan}
                            onChange={updateCatatan}
                            canWrite={can_write}
                            placeholder="Tulis catatan pemeriksaan di sini..."
                        />
                    ))}
            </FormulirDocumentLayout>
        </>
    );
}

/** Narrowest a column gets, so ten columns still fit a laptop beside the sidebar. */
function columnMinWidth(column: RecordColumn): number {
    if (column.item) {
        return 138;
    }

    if (column.type === 'date') {
        return 116;
    }

    if (column.type === 'select') {
        return 96;
    }

    return column.align === 'center' ? 66 : 86;
}

/**
 * Header 2 baris bila ada kolom ber-group (mis. "Kondisi / Masa Berlaku").
 */
function headerCells(columns: RecordColumn[]) {
    const top: {
        label: string;
        colSpan: number;
        rowSpan: number;
        group?: string;
        width?: string;
        minWidth?: number;
    }[] = [];
    const bottom: RecordColumn[] = [];

    columns.forEach((column) => {
        if (!column.group) {
            top.push({
                label: column.label,
                colSpan: 1,
                rowSpan: 2,
                width: column.width,
                minWidth: columnMinWidth(column),
            });

            return;
        }

        const last = top[top.length - 1];

        if (last?.group === column.group) {
            last.colSpan++;
        } else {
            top.push({
                label: column.group,
                group: column.group,
                colSpan: 1,
                rowSpan: 1,
            });
        }

        bottom.push(column);
    });

    return { top, bottom };
}

function SectionTable({
    sections,
    rows,
    canWrite,
    showSectionRows,
    openRowKey,
    onToggleRow,
    onChange,
    onAdd,
    onDelete,
}: {
    sections: RecordSection[];
    rows: Record<string, Row[]>;
    canWrite: boolean;
    showSectionRows: boolean;
    openRowKey: string | null;
    onToggleRow: (rowKey: string) => void;
    onChange: (
        sectionKey: string,
        rowKey: string,
        column: string,
        value: string,
    ) => void;
    onAdd: (section: RecordSection) => void;
    onDelete: (sectionKey: string, rowKey: string) => void;
}) {
    const compact = useCompactLayout();
    const columns = sections[0].columns;
    const { top, bottom } = headerCells(columns);
    const hasGroup = bottom.length > 0;
    const totalColumns = columns.length + 1 + (canWrite ? 1 : 0);

    // Phone: collapsible accordion cards with a compact 2-column field grid.
    if (compact) {
        return (
            <SectionCards
                sections={sections}
                rows={rows}
                canWrite={canWrite}
                showSectionRows={showSectionRows}
                openRowKey={openRowKey}
                onToggleRow={onToggleRow}
                onChange={onChange}
                onAdd={onAdd}
                onDelete={onDelete}
            />
        );
    }

    const withSectionRows = showSectionRows || sections[0].label !== null;
    const sectionRow = (section: RecordSection, Cell: 'th' | 'td') => (
        <tr>
            <Cell className="bg-muted p-2 text-center font-bold text-foreground">
                {section.letter}
            </Cell>
            <Cell
                colSpan={totalColumns - 1}
                className="bg-muted p-2 text-left! font-bold text-foreground uppercase"
            >
                {section.label}
            </Cell>
        </tr>
    );

    return (
        <div>
            <div className="overflow-x-auto">
                <table className="excel-sheet w-full text-xs">
                    <thead className="[&_th]:p-1.5 [&_th]:text-center [&_th]:leading-tight">
                        {!showSectionRows &&
                            withSectionRows &&
                            sectionRow(sections[0], 'th')}
                        <tr>
                            <th rowSpan={hasGroup ? 2 : 1} className="w-9">
                                No
                            </th>
                            {top.map((cell) => (
                                <th
                                    key={cell.label}
                                    colSpan={cell.colSpan}
                                    rowSpan={hasGroup ? cell.rowSpan : 1}
                                    style={{
                                        width: cell.width,
                                        minWidth: cell.minWidth,
                                    }}
                                >
                                    {cell.label}
                                </th>
                            ))}
                            {canWrite && (
                                <th rowSpan={hasGroup ? 2 : 1} className="w-10">
                                    Aksi
                                </th>
                            )}
                        </tr>
                        {hasGroup && (
                            <tr>
                                {bottom.map((column) => (
                                    <th
                                        key={column.key}
                                        style={{
                                            width: column.width,
                                            minWidth: columnMinWidth(column),
                                        }}
                                    >
                                        {column.label}
                                    </th>
                                ))}
                            </tr>
                        )}
                    </thead>
                    <tbody>
                        {sections.map((section) => (
                            <Fragment key={section.key}>
                                {showSectionRows &&
                                    section.label &&
                                    sectionRow(section, 'td')}
                                {(rows[section.key] ?? []).map((row, index) => (
                                    <tr
                                        key={row._key}
                                        className="[&>td]:p-1 [&>td]:align-middle"
                                    >
                                        <td className="text-center text-muted-foreground">
                                            {index + 1}
                                        </td>
                                        {section.columns.map((column) => (
                                            <td key={column.key}>
                                                <RecordCell
                                                    column={column}
                                                    value={
                                                        row[column.key] ?? ''
                                                    }
                                                    canWrite={canWrite}
                                                    onChange={(value) =>
                                                        onChange(
                                                            section.key,
                                                            row._key,
                                                            column.key,
                                                            value,
                                                        )
                                                    }
                                                />
                                            </td>
                                        ))}
                                        {canWrite && (
                                            <td className="text-center">
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    onClick={() =>
                                                        onDelete(
                                                            section.key,
                                                            row._key,
                                                        )
                                                    }
                                                    className="size-7 text-muted-foreground hover:text-destructive"
                                                    title="Hapus baris"
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </Button>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                                {showSectionRows &&
                                    canWrite &&
                                    section.addable && (
                                        <tr>
                                            <td
                                                colSpan={totalColumns}
                                                className="p-1"
                                            >
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        onAdd(section)
                                                    }
                                                    className="h-7 gap-1.5 text-xs text-primary"
                                                >
                                                    <Plus className="size-3.5" />
                                                    Tambah {section.label}
                                                </Button>
                                            </td>
                                        </tr>
                                    )}
                            </Fragment>
                        ))}
                    </tbody>
                </table>
            </div>
            {!showSectionRows && canWrite && sections[0].addable && (
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => onAdd(sections[0])}
                    className="mt-2 gap-1.5 text-primary"
                >
                    <Plus className="size-4" />
                    Tambah Baris
                </Button>
            )}
        </div>
    );
}

const WIDE_COLUMN_KEYS = new Set([
    'keterangan',
    'rencana_perbaikan',
    'temuan',
    'tindakan',
    'tindakan_perbaikan',
    'tindakan_pengendalian',
    'potensi_bahaya',
    'tindak_lanjut',
    'kriteria',
    'spesifikasi',
    'kontrol_k3',
]);

function computeRecordSpans(columns: RecordColumn[]): (1 | 2)[] {
    const spans: (1 | 2)[] = columns.map((column) =>
        column.item ||
        column.type === 'select' ||
        WIDE_COLUMN_KEYS.has(column.key)
            ? 2
            : 1,
    );

    // Balance any trailing odd half-row field before a full-width break or group heading.
    let runStart = 0;

    for (let i = 0; i <= columns.length; i++) {
        const breaksRun =
            i === columns.length ||
            spans[i] === 2 ||
            (i > 0 && columns[i].group !== columns[i - 1].group);

        if (breaksRun) {
            const runLen = i - runStart;

            if (runLen % 2 === 1 && runLen > 0) {
                spans[i - 1] = 2;
            }

            runStart = i + (spans[i] === 2 ? 1 : 0);
        }
    }

    return spans;
}

function summarizeRecordRow(section: RecordSection, row: Row): string {
    const itemColumn =
        section.columns.find((column) => column.item) ?? section.columns[0];
    const parts: string[] = [];

    for (const column of section.columns) {
        if (column.key === itemColumn?.key || column.key === 'keterangan') {
            continue;
        }

        const raw = (row[column.key] ?? '').trim();

        if (!raw || raw === '-') {
            continue;
        }

        parts.push(column.type === 'select' ? `${column.label}: ${raw}` : raw);

        if (parts.length >= 3) {
            break;
        }
    }

    return parts.join(' · ') || 'Belum diisi';
}

/**
 * Phone layout of {@link SectionTable}: collapsible accordion cards with a
 * clean 2-column field grid and concise row summaries.
 */
function SectionCards({
    sections,
    rows,
    canWrite,
    showSectionRows,
    openRowKey,
    onToggleRow,
    onChange,
    onAdd,
    onDelete,
}: {
    sections: RecordSection[];
    rows: Record<string, Row[]>;
    canWrite: boolean;
    showSectionRows: boolean;
    openRowKey: string | null;
    onToggleRow: (rowKey: string) => void;
    onChange: (
        sectionKey: string,
        rowKey: string,
        column: string,
        value: string,
    ) => void;
    onAdd: (section: RecordSection) => void;
    onDelete: (sectionKey: string, rowKey: string) => void;
}) {
    const openRow = (rowKey: string) => {
        onToggleRow(rowKey);
        // After the filled card closed, so the next one stands at the top.
        window.setTimeout(
            () =>
                document
                    .getElementById(`baris-${rowKey}`)
                    ?.scrollIntoView({ behavior: 'smooth', block: 'start' }),
            60,
        );
    };

    return (
        <div className="flex flex-col gap-3">
            {sections.map((section) => {
                const itemColumn =
                    section.columns.find((column) => column.item) ??
                    section.columns[0];
                const spans = computeRecordSpans(section.columns);

                return (
                    <div key={section.key} className="flex flex-col gap-2">
                        {showSectionRows && section.label && (
                            <p className="text-[11.5px] font-semibold tracking-wide text-muted-foreground uppercase">
                                {section.letter ? `${section.letter}. ` : ''}
                                {section.label}
                            </p>
                        )}
                        {(rows[section.key] ?? []).length === 0 && (
                            <p className="rounded-xl border border-dashed border-border p-4 text-center text-[13px] text-muted-foreground">
                                Belum ada baris.
                            </p>
                        )}
                        {(rows[section.key] ?? []).map((row, index) => {
                            const isOpen = openRowKey === row._key;
                            const next = rows[section.key][index + 1];
                            const hasAttention = section.columns.some(
                                (c) =>
                                    c.type === 'select' &&
                                    ATTENTION_VALUES.includes(row[c.key] ?? ''),
                            );

                            return (
                                <div
                                    key={row._key}
                                    id={`baris-${row._key}`}
                                    className="list-rise scroll-mt-20 rounded-xl border border-border bg-card"
                                >
                                    <button
                                        type="button"
                                        onClick={() => onToggleRow(row._key)}
                                        className="flex w-full items-center gap-2.5 p-2.5 text-left"
                                    >
                                        <span
                                            className={cn(
                                                'flex size-7 shrink-0 items-center justify-center rounded-lg text-[12px] font-bold',
                                                hasAttention
                                                    ? 'bg-rose-500/10 text-rose-600'
                                                    : 'bg-primary/10 text-primary',
                                            )}
                                        >
                                            {index + 1}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate text-[13px] font-medium text-foreground">
                                                {row[itemColumn?.key ?? ''] ||
                                                    'Baris baru'}
                                            </span>
                                            <span className="block truncate text-[11.5px] text-muted-foreground">
                                                {summarizeRecordRow(
                                                    section,
                                                    row,
                                                )}
                                            </span>
                                        </span>
                                        <ChevronDown
                                            className={cn(
                                                'size-4 shrink-0 text-muted-foreground transition',
                                                isOpen && 'rotate-180',
                                            )}
                                        />
                                    </button>
                                    {isOpen && (
                                        <div className="grid grid-cols-2 gap-x-2.5 gap-y-2 border-t border-border p-3">
                                            {section.columns.map(
                                                (column, colIndex) => {
                                                    // A label would press its first chip.
                                                    const Field =
                                                        column.type === 'select'
                                                            ? 'div'
                                                            : 'label';
                                                    const span =
                                                        spans[colIndex];
                                                    const showGroup =
                                                        column.group &&
                                                        column.group !==
                                                            section.columns[
                                                                colIndex - 1
                                                            ]?.group;

                                                    return (
                                                        <Fragment
                                                            key={column.key}
                                                        >
                                                            {showGroup && (
                                                                <p className="col-span-2 mt-1 border-t border-border/50 pt-2 text-[10.5px] font-semibold tracking-wider text-muted-foreground uppercase first:mt-0 first:border-t-0 first:pt-0">
                                                                    {
                                                                        column.group
                                                                    }
                                                                </p>
                                                            )}
                                                            <Field
                                                                className={cn(
                                                                    'flex min-w-0 flex-col gap-1 text-[11.5px] leading-tight font-medium text-muted-foreground',
                                                                    span === 2
                                                                        ? 'col-span-2'
                                                                        : 'col-span-1',
                                                                )}
                                                            >
                                                                <span className="truncate">
                                                                    {
                                                                        column.label
                                                                    }
                                                                </span>
                                                                <RecordCell
                                                                    column={
                                                                        column
                                                                    }
                                                                    value={
                                                                        row[
                                                                            column
                                                                                .key
                                                                        ] ?? ''
                                                                    }
                                                                    canWrite={
                                                                        canWrite
                                                                    }
                                                                    onChange={(
                                                                        value,
                                                                    ) =>
                                                                        onChange(
                                                                            section.key,
                                                                            row._key,
                                                                            column.key,
                                                                            value,
                                                                        )
                                                                    }
                                                                />
                                                            </Field>
                                                        </Fragment>
                                                    );
                                                },
                                            )}
                                            {canWrite && (
                                                <div className="col-span-2 flex items-center justify-between border-t border-border/60 pt-1.5">
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() =>
                                                            onDelete(
                                                                section.key,
                                                                row._key,
                                                            )
                                                        }
                                                        className="h-7 gap-1 px-2 text-xs text-destructive"
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                        Hapus baris
                                                    </Button>
                                                    {next && (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                openRow(
                                                                    next._key,
                                                                )
                                                            }
                                                            className="h-9 gap-1 text-xs"
                                                        >
                                                            Berikutnya
                                                            <ChevronDown className="size-3.5" />
                                                        </Button>
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                        {canWrite && section.addable && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => onAdd(section)}
                                className="h-9 w-full justify-center gap-1.5 border-dashed text-xs"
                            >
                                <Plus className="size-4" />
                                Tambah Baris
                                {section.label ? ` — ${section.label}` : ''}
                            </Button>
                        )}
                    </div>
                );
            })}
        </div>
    );
}

const ISO_DATE = /^\d{4}-\d{2}-\d{2}$/;

function RecordCell({
    column,
    value,
    canWrite,
    onChange,
}: {
    column: RecordColumn;
    value: string;
    canWrite: boolean;
    onChange: (value: string) => void;
}) {
    const align = column.align === 'center' ? 'text-center' : '';
    const compact = useCompactLayout();
    const touch = compact ? 'h-9 w-full min-w-0 text-xs' : '';

    if (!canWrite) {
        return (
            <div className={`${align} ${column.item ? 'font-medium' : ''}`}>
                {value || (column.type === 'text' ? '' : '-')}
            </div>
        );
    }

    if (column.type === 'select') {
        const current = value.trim() !== '' ? value : '-';
        const choices = column.options?.includes(current)
            ? column.options
            : [current, ...(column.options ?? [])];

        // Phone: the answers stand open, one tap each; a second tap empties it.
        if (compact) {
            return (
                <ChoiceChips
                    options={choices.filter((choice) => choice !== '-')}
                    value={current}
                    onChange={(choice) => onChange(choice || '-')}
                    tone={(choice) =>
                        choiceTone(ATTENTION_VALUES.includes(choice))
                    }
                />
            );
        }

        const tone = ATTENTION_VALUES.includes(current)
            ? 'border-rose-300 bg-rose-50/80 text-rose-800 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300'
            : current === '-'
              ? 'text-muted-foreground'
              : 'border-emerald-300 bg-emerald-50/80 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300';

        return (
            // `form` makes Radix keep a hidden <select> in the cell, which a block pasted from Excel fills (SheetClipboard).
            <Select
                value={current}
                onValueChange={onChange}
                form="isi-formulir"
            >
                <SelectTrigger
                    size="sm"
                    aria-label={column.label}
                    className={`h-7 w-full justify-center gap-1 px-1 text-xs ${tone}`}
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {choices.map((option) => (
                        <SelectItem
                            key={option}
                            value={option}
                            className="text-xs"
                        >
                            {option}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        );
    }

    if (column.type === 'date') {
        return (
            <Input
                type="date"
                value={ISO_DATE.test(value) ? value : ''}
                onChange={(e) => onChange(e.target.value || '-')}
                className={`h-7 text-xs ${compact ? 'px-2' : 'px-1 md:text-xs'} ${touch}`}
            />
        );
    }

    if (!compact) {
        return (
            <AutoWrapCellInput
                value={value}
                onChange={onChange}
                ariaLabel={column.label}
                className={`${align} ${column.item ? 'font-medium' : ''}`}
            />
        );
    }

    return (
        <Input
            value={value}
            onChange={(e) => onChange(e.target.value)}
            className={`h-7 text-xs ${align} ${column.item ? 'font-medium' : ''} ${touch}`}
        />
    );
}

/** Breadcrumb bersama untuk halaman formulir berbasis lembar. */
export function recordBreadcrumbs(formKey: string, title: string) {
    return [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Formulir Laporan Project K3', href: formulir.index() },
        { title, href: recordRoutes.index({ form: formKey }) },
    ];
}
