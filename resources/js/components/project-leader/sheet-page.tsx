import { router } from '@inertiajs/react';
import { CornerDownRight } from 'lucide-react';
import { useCallback, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { InputDraftNotice } from '@/components/input-draft-notice';
import { InputSheet } from '@/components/input-sheet';
import {
    EntryBadge,
    entryDate,
    MobileRowFlow,
} from '@/components/mobile/entry-flow';
import type { RowField } from '@/components/mobile/row-editor';
import {
    ProjectSheetFrame,
    TakenFrom,
} from '@/components/project-leader/sheet-frame';
import type { ProjectFilters } from '@/components/project-leader/sheet-frame';
import { useInputDraft } from '@/hooks/use-input-draft';
import { useInputSheet } from '@/hooks/use-input-sheet';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { showValidationErrors } from '@/lib/form-errors';
import type { SheetColumn, SheetOption } from '@/lib/input-sheet';
import { cn } from '@/lib/utils';
import sheetRoutes from '@/routes/project-leader/input/sheet';
import type { IdName } from '@/types';

type Cell = string | number | number[] | null | undefined;
type Stored = Record<string, Cell>;
type Row = { _key: number; [column: string]: Cell };

export type ProjectSheetColumn = {
    key: string;
    label: string;
    type: SheetColumn['type'];
    width: number;
    max?: number;
    center?: boolean;
    options: SheetOption[] | null;
};

export type ProjectSheetProps = {
    sheet: {
        key: string;
        title: string;
        description: string;
        /** The column every filled row needs. */
        required: string;
        columns: ProjectSheetColumn[];
        /** Parts the rows are divided in (Jadwal Administrasi). */
        bagian: SheetOption[] | null;
    };
    rows: Stored[];
    saved: boolean;
    taken_from: { month: number; year: number } | null;
    filters: ProjectFilters;
    options: { units: IdName[]; years: number[] };
    can_write: boolean;
};

const NO_SEED = {};

/** Colour of a status, the same words on every lembar. */
const TONES: Record<string, string> = {
    terpenuhi: 'font-medium text-emerald-700 dark:text-emerald-400',
    selesai: 'font-medium text-emerald-700 dark:text-emerald-400',
    proses: 'font-medium text-amber-700 dark:text-amber-400',
    diproses: 'font-medium text-amber-700 dark:text-amber-400',
    belum: 'font-medium text-red-700 dark:text-red-400',
};

const hydrate = (rows: Stored[]): Row[] =>
    rows.map((row, index) => ({ ...row, _key: index }));

const text = (value: Cell): string => String(value ?? '');

/**
 * One monthly lembar of the Project Leader (user, 2026-12-24): typed or pasted
 * like Excel on the desktop, a list with a form per row on the phone. A month
 * not filled yet opens on the rows of the last filled month.
 */
export function ProjectLeaderSheetPage(props: ProjectSheetProps) {
    const { unit_id, month, year } = props.filters;

    // Another lembar, unit or month starts from its own data.
    return (
        <Sheet
            key={`${props.sheet.key}-${unit_id}-${year}-${month}`}
            {...props}
        />
    );
}

function Sheet({
    sheet,
    rows: initial,
    saved,
    taken_from: takenFrom,
    filters,
    options,
    can_write: canWrite,
}: ProjectSheetProps) {
    const compact = useCompactLayout();
    const [pristine, setPristine] = useState(() => hydrate(initial));
    const [rows, setRows] = useState<Row[]>(pristine);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const [bagian, setBagian] = useState(sheet.bagian?.[0]?.value ?? null);
    const markDirty = useCallback(() => setDirty(true), []);

    const draft = useInputDraft({
        key: `project-leader:${sheet.key}:${filters.unit_id}:${filters.year}-${filters.month}`,
        value: rows,
        pristine,
        onRestore: (value) => {
            setRows(value);
            setDirty(value !== pristine);
        },
        enabled: canWrite,
        dirty,
    });

    const columns = useMemo<SheetColumn[]>(
        () =>
            sheet.columns.map(({ max, options: choices, ...column }) => ({
                ...column,
                maxLength: max,
                options: choices ?? undefined,
                tone:
                    column.key === 'status'
                        ? (value: string) => TONES[value] ?? ''
                        : undefined,
            })),
        [sheet.columns],
    );
    const blank = useCallback(
        (key: number): Row => ({
            _key: key,
            ...Object.fromEntries(
                sheet.columns.map((column) => [column.key, null]),
            ),
            ...(bagian ? { bagian } : {}),
        }),
        [sheet.columns, bagian],
    );
    const inBagian = useCallback(
        (row: Row) => bagian === null || row.bagian === bagian,
        [bagian],
    );
    const grid = useInputSheet<Row>({
        rows,
        setRows,
        onDirty: markDirty,
        columns,
        numberKey: sheet.required,
        matching: rows,
        filterKey: 'all',
        blank,
        seed: NO_SEED,
        unique: false,
    });
    const shown = useMemo(
        () => grid.visible.filter(inBagian),
        [grid.visible, inBagian],
    );

    const save = (done?: () => void) => {
        const ready = grid.rowsToSave();

        if (!ready) {
            return;
        }

        setSaving(true);
        router.post(
            sheetRoutes.store(sheet.key).url,
            {
                ...filters,
                rows: ready.map((row) =>
                    Object.fromEntries(
                        [
                            ...(sheet.bagian ? ['bagian'] : []),
                            ...sheet.columns.map((column) => column.key),
                        ].map((key) => [key, row[key] ?? null]),
                    ),
                ) as never,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) => {
                    const next = hydrate(
                        (page.props as unknown as ProjectSheetProps).rows,
                    );
                    setPristine(next);
                    setRows(next);
                    setDirty(false);
                    draft.clear();
                    done?.();
                },
                onError: (errors) => showValidationErrors(errors),
                onFinish: () => setSaving(false),
            },
        );
    };

    /** An empty line under this one, e.g. another document of the same kegiatan. */
    const insertBelow = (key: number) => {
        setRows((current) => {
            const at = current.findIndex((row) => row._key === key);
            const next =
                Math.max(...current.map((row) => row._key), grid.nextKey - 1) +
                1;

            return current.toSpliced(at + 1, 0, blank(next));
        });
        markDirty();
    };

    const tabs = sheet.bagian && bagian && (
        <div
            role="tablist"
            aria-label="Bagian"
            className={cn(
                'gap-1 rounded-md bg-muted p-1',
                compact ? 'grid grid-cols-2' : 'flex w-fit',
            )}
        >
            {sheet.bagian.map((part) => (
                <button
                    key={part.value}
                    type="button"
                    role="tab"
                    aria-selected={part.value === bagian}
                    onClick={() => setBagian(part.value)}
                    className={cn(
                        'rounded px-4 py-1.5 text-sm font-medium transition',
                        part.value === bagian
                            ? 'bg-background text-foreground shadow-sm'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {part.label.replace(' PEMBANGKIT', '')}
                </button>
            ))}
        </div>
    );
    const query = { query: filters };

    return (
        <ProjectSheetFrame
            title={sheet.title}
            description={sheet.description}
            pageUrl={sheetRoutes.show(sheet.key).url}
            pdfUrl={sheetRoutes.pdf(sheet.key, query).url}
            filters={filters}
            options={options}
            saved={saved}
            dirty={dirty}
            saving={saving}
            canSave={canWrite}
            onSave={() => save()}
        >
            {compact ? (
                <PhoneRows
                    sheet={sheet}
                    rows={rows}
                    inBagian={inBagian}
                    canWrite={canWrite}
                    saving={saving}
                    dirty={dirty || (!saved && rows.length > 0)}
                    above={
                        <>
                            <TakenFrom period={takenFrom} canWrite={canWrite} />
                            <InputDraftNotice draft={draft} />
                            {tabs}
                        </>
                    }
                    onChange={(key, column, value) =>
                        grid.patch(new Map([[key, { [column]: value }]]))
                    }
                    onRemove={grid.remove}
                    onAdd={() => {
                        setRows((current) => [...current, blank(grid.nextKey)]);
                        markDirty();
                    }}
                    onSave={save}
                />
            ) : (
                <>
                    <TakenFrom period={takenFrom} canWrite={canWrite} />
                    <InputDraftNotice draft={draft} />
                    {tabs}
                    <InputSheet
                        // The empty rows waiting under the data belong to the open bagian.
                        key={bagian ?? 'all'}
                        label={sheet.title}
                        columns={columns}
                        rows={shown}
                        nextKey={grid.nextKey}
                        blank={blank}
                        canWrite={canWrite}
                        problems={grid.problems}
                        onPatch={grid.patch}
                        onRemove={grid.remove}
                        blankRows={sheet.bagian ? 3 : 5}
                        extra={
                            sheet.bagian && canWrite
                                ? {
                                      label: 'Sisip',
                                      width: 56,
                                      render: (row) => (
                                          <button
                                              type="button"
                                              onClick={() =>
                                                  insertBelow(row._key)
                                              }
                                              title="Sisipkan baris kosong di bawahnya"
                                              aria-label={`Sisipkan baris di bawah ${text(row[sheet.required])}`}
                                              className="inline-flex size-7 items-center justify-center rounded text-muted-foreground hover:bg-primary/10 hover:text-primary"
                                          >
                                              <CornerDownRight className="size-3.5" />
                                          </button>
                                      ),
                                  }
                                : undefined
                        }
                        empty="Belum ada isian untuk bulan ini."
                    />
                </>
            )}
        </ProjectSheetFrame>
    );
}

const PHONE_TYPES = {
    text: 'text',
    multiline: 'textarea',
    date: 'date',
    select: 'select',
    check: 'check',
} as const;

function PhoneRows({
    sheet,
    rows,
    inBagian,
    canWrite,
    saving,
    dirty,
    above,
    onChange,
    onRemove,
    onAdd,
    onSave,
}: {
    sheet: ProjectSheetProps['sheet'];
    rows: Row[];
    inBagian: (row: Row) => boolean;
    canWrite: boolean;
    saving: boolean;
    dirty: boolean;
    above: ReactNode;
    onChange: (key: number, column: string, value: string | null) => void;
    onRemove: (key: number) => void;
    onAdd: () => void;
    onSave: (done?: () => void) => void;
}) {
    const list = rows.filter(inBagian);
    const statuses = sheet.columns.find((column) => column.key === 'status');
    const weeks = sheet.columns.filter((column) => column.type === 'check');
    const fields = sheet.columns.map((column): RowField<Row> => ({
        key: column.key as keyof Row & string,
        label: column.label,
        type: PHONE_TYPES[column.type],
        options: column.options?.map((option) => option.value),
        optionLabels: column.options
            ? Object.fromEntries(
                  column.options.map((option) => [option.value, option.label]),
              )
            : undefined,
        span:
            column.type === 'text' && (column.max ?? 99) <= 60 ? 1 : undefined,
        parse: (value) =>
            column.type === 'check'
                ? value
                    ? '1'
                    : null
                : value === ''
                  ? null
                  : value,
    }));

    return (
        <MobileRowFlow
            rows={list}
            fields={fields}
            isFilled={(row) =>
                sheet.columns.some((column) => text(row[column.key]) !== '')
            }
            title={(row) =>
                `${row.no ? `${text(row.no)}. ` : ''}${text(row[sheet.required]) || 'Belum diisi'}`
            }
            subtitle={(row) =>
                [
                    entryDate(text(row.tanggal)),
                    row.jumlah ? `Jumlah ${text(row.jumlah)}` : '',
                    text(row.frekuensi),
                    weeks
                        .filter((week) => row[week.key])
                        .map((week) => week.label)
                        .join(', '),
                ]
                    .filter(Boolean)
                    .join(' · ')
            }
            badge={(row) => {
                const status = statuses?.options?.find(
                    (option) => option.value === row.status,
                );

                return status ? (
                    <EntryBadge
                        tone={
                            ['terpenuhi', 'selesai'].includes(status.value)
                                ? 'done'
                                : status.value === 'belum'
                                  ? 'danger'
                                  : 'open'
                        }
                    >
                        {status.label}
                    </EntryBadge>
                ) : null;
            }}
            onChange={(index, column, value) =>
                onChange(list[index]._key, column, value)
            }
            onRemove={(index) => onRemove(list[index]._key)}
            canWrite={canWrite}
            onAdd={() => {
                onAdd();

                return list.length;
            }}
            onSave={onSave}
            saving={saving}
            dirty={dirty}
            heading={sheet.title}
            empty={
                canWrite
                    ? 'Belum ada isian untuk bulan ini. Tekan Tambah untuk mengisi.'
                    : 'Belum ada isian untuk bulan ini.'
            }
            formTitle={(_, __, isNew) =>
                isNew ? 'Tambah Baris' : 'Ubah Baris'
            }
            formSubtitle={sheet.title}
            above={above}
            rowKey={(row) => row._key}
        />
    );
}
