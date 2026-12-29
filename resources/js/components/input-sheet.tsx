import { Plus, Trash2 } from 'lucide-react';
import { memo, useEffect, useEffectEvent, useRef, useState } from 'react';
import type { KeyboardEvent, ReactNode } from 'react';
import { toast } from 'sonner';
import {
    isTyping,
    noCellChosen,
    SELECTED_ATTR,
} from '@/components/sheet-clipboard';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type {
    SheetPatch,
    SheetProblems,
    SheetRowBase,
} from '@/hooks/use-input-sheet';
import {
    isHeadingRow,
    parseSheetClipboard,
    placeByName,
    sheetValue,
    toIsoDate,
} from '@/lib/input-sheet';
import type { SheetColumn } from '@/lib/input-sheet';
import { cn } from '@/lib/utils';

/** Empty rows always ready under the data, like a new Excel sheet. */
const BLANK_ROWS = 8;
const MORE_ROWS = 10;

const FIELD =
    'block h-full min-h-8 w-full scroll-mt-12 bg-transparent px-2 py-1.5 text-xs outline-none';

/** A column shown but not typed in (e.g. the Material/Jasa button). */
export type SheetExtra<R> = {
    label: string;
    width: number;
    render: (row: R) => ReactNode;
};

type Cell = { row: number; col: string };

const valueOf = (row: SheetRowBase, key: string): string =>
    String((row as unknown as Record<string, unknown>)[key] ?? '');

/** Radix Select forbids an empty item value, so "kosongkan" uses this one. */
const EMPTY = '__kosong__';

/**
 * The app's dropdown in a cell (user, 2026-12-23: not the plain HTML select).
 * It opens on click instead of on press, so a block can be dragged from it, and
 * its choices are only built once the cell is used, which keeps a long sheet light.
 */
function SheetSelect({
    column,
    value,
    label,
    invalid,
    className,
    onChange,
}: {
    column: SheetColumn;
    value: string;
    label: string;
    invalid: boolean;
    className?: string;
    onChange: (value: string | null) => void;
}) {
    const [used, setUsed] = useState(false);
    const options = column.options ?? [];
    const current = options.find((option) => option.value === value);

    return (
        <Select
            value={value === '' ? EMPTY : value}
            onValueChange={(next) => onChange(next === EMPTY ? null : next)}
        >
            <SelectTrigger
                size="sm"
                aria-label={label}
                aria-invalid={invalid || undefined}
                onFocus={() => setUsed(true)}
                onPointerDownCapture={(event) => event.stopPropagation()}
                onClick={(event) => {
                    if (event.shiftKey) {
                        // Shift+click selects a block up to this cell.
                        event.preventDefault();
                    }
                }}
                onKeyDown={(event) => {
                    if (event.key === 'Delete' || event.key === 'Backspace') {
                        event.preventDefault();
                        onChange(null);
                    }
                }}
                className={cn(
                    'h-full min-h-8 w-full gap-1 border-0 px-2 py-1 text-xs shadow-none focus-visible:ring-0 data-[size=sm]:h-full dark:bg-transparent [&_svg]:size-3',
                    className,
                )}
            >
                <SelectValue>{current?.label ?? value}</SelectValue>
            </SelectTrigger>
            {used && (
                <SelectContent align="start">
                    <SelectItem
                        value={EMPTY}
                        className="text-xs text-muted-foreground"
                    >
                        — Kosong —
                    </SelectItem>
                    {value !== '' && !current && (
                        <SelectItem value={value} className="text-xs">
                            {value}
                        </SelectItem>
                    )}
                    {options.map((option) => (
                        <SelectItem
                            key={option.value}
                            value={option.value}
                            className="text-xs"
                        >
                            {option.label}
                            {option.name && option.name !== option.label && (
                                <span className="text-muted-foreground">
                                    {' '}
                                    — {option.name}
                                </span>
                            )}
                        </SelectItem>
                    ))}
                </SelectContent>
            )}
        </Select>
    );
}

function SheetField({
    column,
    value,
    label,
    problem,
    onChange,
}: {
    column: SheetColumn;
    value: string;
    label: string;
    problem?: string;
    onChange: (value: string | null) => void;
}) {
    const common = {
        'aria-label': label,
        'aria-invalid': problem ? (true as const) : undefined,
        value,
        onChange: (event: { target: { value: string } }) =>
            onChange(event.target.value === '' ? null : event.target.value),
    };
    const className = cn(
        FIELD,
        column.center && 'text-center',
        column.tone?.(value),
    );

    if (column.type === 'multiline') {
        return (
            <textarea
                {...common}
                rows={Math.min(8, value.split('\n').length)}
                className={cn(
                    className,
                    'field-sizing-content resize-none leading-snug',
                )}
            />
        );
    }

    if (column.type === 'check') {
        return (
            <button
                type="button"
                role="checkbox"
                aria-checked={value !== ''}
                aria-label={label}
                onClick={(event) => {
                    // Shift+click selects a block up to this cell.
                    if (!event.shiftKey) {
                        onChange(value === '' ? '1' : null);
                    }
                }}
                className={cn(
                    FIELD,
                    'cursor-pointer text-center font-semibold text-primary hover:bg-primary/10 focus-visible:bg-primary/10',
                )}
            >
                {value === '' ? '' : '✓'}
            </button>
        );
    }

    if (column.type === 'select') {
        return (
            <SheetSelect
                column={column}
                value={value}
                label={label}
                invalid={problem !== undefined}
                className={column.tone?.(value)}
                onChange={onChange}
            />
        );
    }

    // A pasted date that could not be read stays visible as text to be fixed.
    const asDate =
        column.type === 'date' &&
        (value === '' || /^\d{4}-\d{2}-\d{2}$/.test(value));

    return (
        <input
            {...common}
            type={asDate ? 'date' : 'text'}
            max={asDate ? '9999-12-31' : undefined}
            onBlur={
                column.type === 'date' && !asDate
                    ? () => onChange(toIsoDate(value) ?? value)
                    : undefined
            }
            autoComplete="off"
            className={cn(
                className,
                // An empty date cell looks empty, without "dd/mm/yyyy".
                column.type === 'date' &&
                    value === '' &&
                    'text-transparent focus:text-foreground',
            )}
        />
    );
}

type RowProps<R> = {
    row: R;
    number: number;
    columns: SheetColumn[];
    extra?: SheetExtra<R>;
    canWrite: boolean;
    /** Has the delete column. */
    removable: boolean;
    placeholder: boolean;
    problems?: Record<string, string>;
    onPatch: (patch: SheetPatch) => void;
    onRemove: (key: number) => void;
};

function SheetRowView<R extends SheetRowBase>({
    row,
    number,
    columns,
    extra,
    canWrite,
    removable,
    placeholder,
    problems,
    onPatch,
    onRemove,
}: RowProps<R>) {
    return (
        <tr className="group">
            <td className="sticky left-0 z-10 h-8 bg-muted text-center text-[11px] font-semibold text-muted-foreground shadow-[inset_-1px_0_0_#000]">
                {number}
            </td>
            {columns.map((column, index) => {
                const value = valueOf(row, column.key);
                const problem = problems?.[column.key];

                return (
                    <td
                        key={column.key}
                        data-sheet-row={row._key}
                        data-sheet-col={column.key}
                        title={problem}
                        className={cn(
                            'h-8 p-0',
                            index === 0 &&
                                'sticky left-10 z-10 bg-card font-semibold shadow-[inset_-1px_0_0_#000]',
                            problem && 'bg-red-100 dark:bg-red-950',
                        )}
                    >
                        {canWrite && !column.readOnly ? (
                            <SheetField
                                column={column}
                                value={value}
                                label={`${column.label} baris ${number}`}
                                problem={problem}
                                onChange={(next) =>
                                    onPatch(
                                        new Map([
                                            [row._key, { [column.key]: next }],
                                        ]),
                                    )
                                }
                            />
                        ) : (
                            <span
                                // Reachable, so a block can be pasted from this cell.
                                tabIndex={canWrite ? 0 : undefined}
                                className={cn(
                                    'block px-2 py-1.5 text-xs whitespace-pre-wrap',
                                    canWrite &&
                                        'min-h-8 outline-none focus-visible:bg-primary/10',
                                    column.type === 'check' &&
                                        'text-center font-semibold text-primary',
                                    column.center && 'text-center',
                                    column.tone?.(value),
                                )}
                            >
                                {column.type === 'check'
                                    ? value && '✓'
                                    : (column.options?.find(
                                          (o) => o.value === value,
                                      )?.label ?? value)}
                            </span>
                        )}
                    </td>
                );
            })}
            {extra && (
                <td className="h-8 px-1 text-center" data-copy-skip>
                    {placeholder ? null : extra.render(row)}
                </td>
            )}
            {removable && (
                <td className="h-8 p-0 text-center" data-copy-skip>
                    {!placeholder && (
                        <button
                            type="button"
                            onClick={() => onRemove(row._key)}
                            title="Hapus baris"
                            aria-label={`Hapus baris ${number}`}
                            className="inline-flex size-7 items-center justify-center rounded text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                        >
                            <Trash2 className="size-3.5" />
                        </button>
                    )}
                </td>
            )}
        </tr>
    );
}

// Typing in one row must not draw the others again.
const SheetRow = memo(SheetRowView) as typeof SheetRowView;

/**
 * A desktop sheet typed into like Excel (user, 2026-12-23, Work Order & Service
 * Request: "tidak perlu pakai modal"): every cell is a field, empty rows wait
 * under the data, and a block copied from Excel is pasted from any cell — over
 * the rows below it and on into new ones. Enter / ↑ / ↓ move between rows.
 * Selecting a block and Ctrl+C come from SheetClipboard (AppLayout,
 * SHEET_CLIPBOARD_PAGES). Nothing is stored until the page saves.
 */
export function InputSheet<R extends SheetRowBase>({
    label,
    columns,
    rows,
    nextKey,
    blank,
    extra,
    canWrite,
    problems,
    onPatch,
    onRemove,
    blankRows = BLANK_ROWS,
    empty,
    fixed = false,
    matchBy,
}: {
    label: string;
    columns: SheetColumn[];
    rows: R[];
    /** The key of the first empty row under the data. */
    nextKey: number;
    blank: (key: number) => R;
    extra?: SheetExtra<R>;
    canWrite: boolean;
    problems: SheetProblems;
    onPatch: (patch: SheetPatch) => void;
    onRemove: (key: number) => void;
    blankRows?: number;
    /** Read-only sheet without rows. */
    empty?: ReactNode;
    /** The rows are given (e.g. one per employee): none are added or removed. */
    fixed?: boolean;
    /** The column with the name of each row: a pasted block that holds these names is laid over them, whatever its order. */
    matchBy?: string;
}) {
    const tableRef = useRef<HTMLTableElement>(null);
    const [waiting, setWaiting] = useState(blankRows);
    const removable = canWrite && !fixed;
    const placeholders = removable
        ? Array.from({ length: waiting }, (_, index) => blank(nextKey + index))
        : [];
    const order = [...rows, ...placeholders].map((row) => row._key);

    const cellOf = (node: Element | null): Cell | null => {
        const td = node?.closest<HTMLElement>('td[data-sheet-col]');

        return td && td.closest('table') === tableRef.current
            ? { row: Number(td.dataset.sheetRow), col: td.dataset.sheetCol! }
            : null;
    };

    /** The cells of a block selected with the mouse (none for a single cell). */
    const selectedCells = (): Cell[] =>
        [
            ...(tableRef.current?.querySelectorAll(
                `td[data-sheet-col][${SELECTED_ATTR}]`,
            ) ?? []),
        ]
            .map(cellOf)
            .filter((cell): cell is Cell => cell !== null);

    /** Where a block goes when no cell is chosen: under the data, never over it (or by name, see `matchBy`). */
    const firstFree = (): Cell | null => {
        const row = fixed
            ? matchBy
                ? order[0]
                : undefined
            : order[rows.length];

        return row === undefined ? null : { row, col: columns[0].key };
    };

    /** Changes for cells; the empty rows skipped over become rows too, so nothing jumps up. */
    const commit = (
        cells: { row: number; col: string; value: string | null }[],
    ) => {
        const patch: SheetPatch = new Map();
        const last = Math.max(...cells.map((cell) => cell.row));

        for (let key = nextKey; key <= last && !fixed; key++) {
            patch.set(key, {});
        }

        cells.forEach(({ row, col, value }) =>
            patch.set(row, { ...patch.get(row), [col]: value }),
        );
        onPatch(patch);
    };

    /**
     * One value (or nothing) in every selected cell. The empty rows are filled
     * only when nothing but empty rows is selected, so a whole column does not
     * turn them all into rows.
     */
    const fill = (cells: Cell[], raw: string) => {
        const held = new Set(rows.map((row) => row._key));
        const typed = cells.filter(
            (cell) =>
                !columns.find((column) => column.key === cell.col)?.readOnly,
        );
        const used = typed.filter((cell) => held.has(cell.row));
        const changes = (used.length > 0 || raw === '' ? used : typed).map(
            (cell) => ({
                ...cell,
                value: sheetValue(
                    columns.find((column) => column.key === cell.col)!,
                    raw,
                ),
            }),
        );

        if (changes.length > 0) {
            commit(changes);
        }
    };

    const onPaste = useEffectEvent((event: ClipboardEvent) => {
        const active = document.activeElement;
        const activeCell = cellOf(active);
        const text = event.clipboardData?.getData('text/plain') ?? '';

        if (!canWrite || text === '' || (isTyping(active) && !activeCell)) {
            return;
        }

        const fromTable =
            text.includes('\t') ||
            /<table/i.test(event.clipboardData?.getData('text/html') ?? '');
        const selected = selectedCells();
        const start =
            selected[0] ??
            activeCell ??
            (text.includes('\t') && noCellChosen() ? firstFree() : null);

        if (!start) {
            return;
        }

        const column = columns.find((item) => item.key === start.col)!;

        if (
            selected.length === 0 &&
            !column.readOnly &&
            (column.type === 'multiline' || column.type === 'text') &&
            !fromTable &&
            (column.type === 'multiline' || !text.trim().includes('\n'))
        ) {
            // Plain text into a text cell: the browser's own paste, at the caret.
            return;
        }

        event.preventDefault();
        // Also past a second sheet on the page.
        event.stopImmediatePropagation();

        let matrix = parseSheetClipboard(text);

        if (matrix.length === 1 && matrix[0].length === 1) {
            if (selected.length > 0) {
                fill(selected, matrix[0][0]);
            } else if (!column.readOnly) {
                commit([{ ...start, value: sheetValue(column, matrix[0][0]) }]);
            }

            return;
        }

        const byName = matchBy
            ? placeByName(
                  matrix,
                  columns,
                  matchBy,
                  rows.map((row) => ({
                      row: row._key,
                      name: valueOf(row, matchBy),
                  })),
              )
            : null;

        if (byName) {
            if (byName.cells.length > 0) {
                commit(byName.cells);
                toast.success(
                    `Data ${byName.placed} orang ditempel sesuai nama. Periksa, lalu tekan Simpan.`,
                );
            }

            if (byName.unknown.length > 0) {
                toast.warning(
                    `${byName.unknown.length} nama tidak ada di lembar ini: ${byName.unknown.slice(0, 5).join(', ')}${byName.unknown.length > 5 ? ', …' : ''}`,
                );
            }

            return;
        }

        const startCol = columns.indexOf(column);
        const startRow = order.indexOf(start.row);

        if (isHeadingRow(matrix[0], columns, startCol)) {
            matrix = matrix.slice(1);
        }

        // Past the last empty row the sheet simply grows.
        const lastKey = order[order.length - 1];
        const changes = matrix.flatMap((cells, down) =>
            cells.flatMap((raw, right) => {
                const target = columns[startCol + right];

                return target &&
                    !target.readOnly &&
                    !(fixed && order[startRow + down] === undefined)
                    ? [
                          {
                              row:
                                  order[startRow + down] ??
                                  lastKey + startRow + down - order.length + 1,
                              col: target.key,
                              value: sheetValue(target, raw),
                          },
                      ]
                    : [];
            }),
        );

        if (changes.length > 0) {
            commit(changes);
            toast.success(
                `${matrix.length} baris ditempel. Periksa, lalu tekan Simpan.`,
            );
        }
    });

    /** Delete empties a selected block. */
    const onDelete = useEffectEvent((event: globalThis.KeyboardEvent) => {
        if (
            !canWrite ||
            event.key !== 'Delete' ||
            document.activeElement !== document.body
        ) {
            return;
        }

        const selected = selectedCells();

        if (selected.length > 0) {
            event.preventDefault();
            fill(selected, '');
        }
    });

    useEffect(() => {
        const paste = (event: ClipboardEvent) => onPaste(event);
        const remove = (event: globalThis.KeyboardEvent) => onDelete(event);
        // Before SheetClipboard's own paste, which only fills existing fields.
        document.addEventListener('paste', paste, true);
        document.addEventListener('keydown', remove);

        return () => {
            document.removeEventListener('paste', paste, true);
            document.removeEventListener('keydown', remove);
        };
    }, []);

    const onKeyDown = (event: KeyboardEvent<HTMLTableElement>) => {
        const field = event.target as HTMLElement;
        const cell = cellOf(field);

        // A dropdown keeps its own keys (Enter / arrows open it).
        if (
            !cell ||
            field instanceof HTMLButtonElement ||
            event.nativeEvent.isComposing
        ) {
            return;
        }

        const { key } = event;
        let step = 0;

        if (key === 'Enter') {
            if (field instanceof HTMLTextAreaElement && event.shiftKey) {
                return;
            }

            if (field instanceof HTMLTextAreaElement && event.altKey) {
                // Excel's line break inside a cell.
                event.preventDefault();
                field.setRangeText(
                    '\n',
                    field.selectionStart,
                    field.selectionEnd,
                    'end',
                );
                field.dispatchEvent(new Event('input', { bubbles: true }));

                return;
            }

            step = event.shiftKey ? -1 : 1;
        } else if (key === 'ArrowDown' || key === 'ArrowUp') {
            const down = key === 'ArrowDown';

            if (field instanceof HTMLTextAreaElement) {
                const passed = down
                    ? field.value.slice(field.selectionEnd)
                    : field.value.slice(0, field.selectionStart);

                if (passed.trim() !== '') {
                    return;
                }
            } else if (
                field instanceof HTMLInputElement &&
                field.type === 'date'
            ) {
                return;
            }

            step = down ? 1 : -1;
        }

        const target = order[order.indexOf(cell.row) + step];

        if (step === 0) {
            return;
        }

        event.preventDefault();

        if (target !== undefined) {
            const next = tableRef.current?.querySelector<
                HTMLInputElement | HTMLTextAreaElement
            >(
                `td[data-sheet-row="${target}"][data-sheet-col="${cell.col}"] > :is(input, textarea)`,
            );
            next?.focus();
            next?.select();
        }
    };

    const all = [...rows, ...placeholders];
    const minWidth =
        40 +
        columns.reduce((sum, column) => sum + column.width, 0) +
        (extra?.width ?? 0) +
        (removable ? 44 : 0);

    return (
        <div className="overflow-hidden rounded-md border border-border bg-card">
            <div className="max-h-[70vh] overflow-auto">
                <table
                    ref={tableRef}
                    data-sheet-paste="own"
                    aria-label={label}
                    className="excel-sheet w-full table-fixed text-xs"
                    style={{ minWidth }}
                    onKeyDown={onKeyDown}
                >
                    <colgroup>
                        <col style={{ width: 40 }} />
                        {columns.map((column) => (
                            <col
                                key={column.key}
                                style={
                                    column.type === 'multiline'
                                        ? undefined
                                        : { width: column.width }
                                }
                            />
                        ))}
                        {extra && <col style={{ width: extra.width }} />}
                        {removable && <col style={{ width: 44 }} />}
                    </colgroup>
                    <thead>
                        <tr>
                            <th className="sticky top-0 left-0 z-30 h-9 px-1 text-[11px] shadow-[inset_-1px_-1px_0_#000]">
                                NO
                            </th>
                            {columns.map((column, index) => (
                                <th
                                    key={column.key}
                                    className={cn(
                                        'sticky top-0 h-9 px-1.5 text-center text-[11px] uppercase shadow-[inset_-1px_-1px_0_#000]',
                                        index === 0 ? 'left-10 z-30' : 'z-20',
                                    )}
                                >
                                    {column.label}
                                </th>
                            ))}
                            {extra && (
                                <th
                                    data-copy-skip
                                    className="sticky top-0 z-20 h-9 px-1.5 text-center text-[11px] uppercase shadow-[inset_-1px_-1px_0_#000]"
                                >
                                    {extra.label}
                                </th>
                            )}
                            {removable && (
                                <th
                                    data-copy-skip
                                    className="sticky top-0 z-20 h-9 text-center text-[11px] shadow-[inset_0_-1px_0_#000]"
                                >
                                    <span className="sr-only">Hapus</span>
                                </th>
                            )}
                        </tr>
                    </thead>
                    <tbody>
                        {all.length === 0 && (
                            <tr>
                                <td
                                    colSpan={columns.length + (extra ? 2 : 1)}
                                    className="px-3 py-8 text-center text-muted-foreground"
                                >
                                    {empty}
                                </td>
                            </tr>
                        )}
                        {all.map((row, index) => (
                            <SheetRow
                                key={row._key}
                                row={row}
                                number={index + 1}
                                columns={columns}
                                extra={extra}
                                canWrite={canWrite}
                                removable={removable}
                                placeholder={index >= rows.length}
                                problems={problems.get(row._key)}
                                onPatch={onPatch}
                                onRemove={onRemove}
                            />
                        ))}
                    </tbody>
                </table>
            </div>
            {canWrite && (
                <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-t border-border p-2">
                    {removable && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                setWaiting((count) => count + MORE_ROWS)
                            }
                        >
                            <Plus className="size-4" />
                            Tambah {MORE_ROWS} Baris
                        </Button>
                    )}
                    <p className="text-xs text-muted-foreground">
                        {matchBy
                            ? 'Tempel dari Excel: salin tabel beserta kolom namanya, klik sel mana saja, lalu Ctrl+V. Data masuk ke orang yang namanya sama.'
                            : 'Tempel dari Excel: klik sel awal, lalu Ctrl+V. Enter pindah ke bawah, Alt+Enter baris baru dalam sel.'}
                    </p>
                </div>
            )}
        </div>
    );
}
