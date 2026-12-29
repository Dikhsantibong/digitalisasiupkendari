import { router } from '@inertiajs/react';
import { useEffect, useEffectEvent, useRef } from 'react';
import type { ClipboardEvent as ReactClipboardEvent, ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { toast } from 'sonner';
import { isNumberField } from '@/lib/copy-table-excel';
import { parseSheetClipboard } from '@/lib/input-sheet';
import type {
    BlockStart,
    PastedBlock,
    Rect,
    TableGrid,
} from '@/lib/sheet-clipboard';
import {
    cellsIn,
    editableControl,
    expandRect,
    firstEditable,
    hasMoreDecimals,
    holdsValue,
    placeBlock,
    readTargets,
    rectSize,
    rectToClipboard,
    startBeside,
    startByLabels,
    startInRect,
    tableGrid,
    writeControl,
} from '@/lib/sheet-clipboard';
import { decimalsOf, roundedTo } from '@/lib/sheet-number';

/** Marks the cells of the selected block (also read by components/input-sheet.tsx). */
export const SELECTED_ATTR = 'data-sheet-selected';

/** Selection tint over the cell's own colour (fields inside go transparent so it shows). */
const SELECTION_STYLES = `
[${SELECTED_ATTR}] { box-shadow: inset 0 0 0 9999px rgb(37 99 235 / 0.16); }
[${SELECTED_ATTR}] :is(input, select, textarea) { background-color: transparent !important; }
.sheet-selecting, .sheet-selecting * { user-select: none !important; cursor: cell; }
`;

type Mode = 'cell' | 'row' | 'column';

type Selection = {
    table: HTMLTableElement;
    mode: Mode;
    anchor: HTMLTableCellElement;
    focus: HTMLTableCellElement;
    rect: Rect;
};

const isField = (node: Element | null): boolean =>
    node instanceof HTMLInputElement ||
    node instanceof HTMLTextAreaElement ||
    node instanceof HTMLSelectElement;

/** The button of a dropdown or a tick box that is the field of its cell. */
const isChoice = (node: Element | null): boolean => {
    const cell = node instanceof HTMLButtonElement ? cellOf(node) : null;

    return cell !== null && editableControl(cell) === node;
};

/** Tables the feature works on: hand-built ones, not opted out with data-sheet-clipboard="off". */
function tableOf(cell: Element | null): HTMLTableElement | null {
    const table = cell?.closest('table') ?? null;

    return table && !table.closest('[data-sheet-clipboard="off"]')
        ? table
        : null;
}

/** A table whose page reads the paste itself (InputSheet, Start Stop): only select and copy here. */
const pastesItself = (table: HTMLTableElement): boolean =>
    table.dataset.sheetPaste === 'own';

/** Somewhere text is typed: a field, or an editor. */
export const isTyping = (node: Element | null): boolean =>
    isField(node) || (node instanceof HTMLElement && node.isContentEditable);

/** Ctrl+V without a cell chosen anywhere: nothing typed in, no block selected, no dialog in front. */
export const noCellChosen = (): boolean =>
    !isTyping(document.activeElement) &&
    document.querySelector(
        `[${SELECTED_ATTR}], [role="dialog"][data-state="open"]`,
    ) === null;

function cellOf(target: EventTarget | null): HTMLTableCellElement | null {
    // The cell of a row: a page may put a <td> of its own inside it.
    return target instanceof Element
        ? target.closest<HTMLTableCellElement>('tr > td, tr > th')
        : null;
}

/** A header cell selects its whole column(s); a row label (first column, no field) its whole row. */
function modeOf(cell: HTMLTableCellElement, grid: TableGrid): Mode {
    const pos = grid.position(cell);

    if (!pos || editableControl(cell) !== null) {
        return 'cell';
    }

    if (cell.closest('thead') !== null) {
        return 'column';
    }

    return pos.col === 0 && cell.closest('tbody') !== null ? 'row' : 'cell';
}

function rectOf(
    grid: TableGrid,
    mode: Mode,
    anchor: HTMLTableCellElement,
    focus: HTMLTableCellElement,
): Rect | null {
    const a = grid.position(anchor);
    const b = grid.position(focus);

    if (!a || !b) {
        return null;
    }

    const cols = {
        left: Math.min(a.col, b.col),
        right: Math.max(a.col + a.colSpan, b.col + b.colSpan) - 1,
    };
    const rows = {
        top: Math.min(a.row, b.row),
        bottom: Math.max(a.row + a.rowSpan, b.row + b.rowSpan) - 1,
    };

    if (mode === 'column') {
        return { top: rows.top, bottom: grid.rows - 1, ...cols };
    }

    if (mode === 'row') {
        return { ...rows, left: 0, right: grid.cols - 1 };
    }

    return expandRect(grid, { ...rows, ...cols });
}

const write = (cells: PastedBlock['cells']): void =>
    cells.forEach(({ cell, value }) => {
        const control = editableControl(cell);

        if (control !== null && !holdsValue(control, value)) {
            writeControl(control, value);
        }
    });

const notTaken = (cells: PastedBlock['cells']): PastedBlock['cells'] =>
    cells.filter(({ cell, value }) => {
        const control = editableControl(cell);

        return control !== null && !holdsValue(control, value);
    });

const isHeld = (item: PastedBlock['cells'][number]): boolean =>
    notTaken([item]).length === 0;

/** A zero in a number field that stands empty: refused, or a page that shows no zeros. */
const isBlankZero = ({
    cell,
    value,
}: PastedBlock['cells'][number]): boolean => {
    const control = editableControl(cell);

    return (
        control !== null &&
        isNumberField(control) &&
        control.value === '' &&
        value !== '' &&
        Number(value) === 0
    );
};

/**
 * Write one field in a render of its own. A number field that refuses the
 * figure gets it rounded, one decimal less at a time; returns the decimals it
 * then took, null when it took the value as it is (or not at all).
 */
function writeAlone(item: PastedBlock['cells'][number]): number | null {
    flushSync(() => write([item]));

    const control = editableControl(item.cell);

    if (isHeld(item) || !control || !isNumberField(control)) {
        return null;
    }

    for (const decimals of [3, 2, 1, 0]) {
        if (hasMoreDecimals(item.value, decimals)) {
            const rounded = {
                ...item,
                value: roundedTo(item.value, decimals),
            };
            flushSync(() => write([rounded]));

            if (isHeld(rounded) || isBlankZero(rounded)) {
                item.value = rounded.value;

                return decimals;
            }
        }
    }

    return null;
}

/**
 * What the fields did not take of a written block, tried again, for one of two
 * reasons: a field that allows two decimals refuses 38585,96752, and a page
 * whose onChange builds on the rows of the last render keeps only part of a
 * batch. The longest figure of each column tells which it is, so a refusing
 * column is rounded in one go and nothing else loses a decimal. Returns the
 * cells that still hold something else.
 */
function settle(
    cells: PastedBlock['cells'],
    batch: (run: () => void) => void,
): PastedBlock['cells'] {
    const columns = new Map<number, PastedBlock['cells']>();

    for (const item of notTaken(cells)) {
        const column = item.cell.cellIndex;
        columns.set(column, [...(columns.get(column) ?? []), item]);
    }

    /** Columns that show a zero as an empty field, known once one was written by itself. */
    const blankZeros = new Set<number>();
    const isMissing = (item: PastedBlock['cells'][number]) =>
        !(blankZeros.has(item.cell.cellIndex) && isBlankZero(item));

    const rounded = [...columns].flatMap(([column, all]) => {
        const zero = all.find(isBlankZero);

        if (zero) {
            writeAlone(zero);

            if (isBlankZero(zero)) {
                blankZeros.add(column);
            }
        }

        const missing = all.filter(isMissing);

        if (missing.length === 0) {
            return [];
        }

        const [longest] = missing.toSorted(
            (a, b) => decimalsOf(b.value) - decimalsOf(a.value),
        );
        const decimals = writeAlone(longest);

        if (decimals !== null && isBlankZero(longest)) {
            blankZeros.add(column);
        }

        const tooLong =
            decimals === null
                ? []
                : missing.filter(({ value }) =>
                      hasMoreDecimals(value, decimals),
                  );

        tooLong.forEach((item) => {
            item.value = roundedTo(item.value, decimals!);
        });

        return tooLong;
    });

    if (rounded.length > 0) {
        batch(() => write(rounded));
    }

    notTaken(cells).filter(isMissing).forEach(writeAlone);

    // A figure or a choice must be the same; a text may be tidied by its page.
    const refused = notTaken(cells).filter((item) => {
        const control = editableControl(item.cell);

        return (
            control !== null &&
            isMissing(item) &&
            (isNumberField(control) ||
                control.matches('select, [data-slot="select-trigger"]'))
        );
    });

    // A field that kept part of it (-100 as 100) gets back what it held.
    for (const item of refused) {
        flushSync(() => write([{ ...item, value: item.previous }]));
    }

    return refused;
}

/** "3 sel dilewati: abc, #REF!, …" */
const listed = (texts: string[]): string =>
    `${[...new Set(texts)].slice(0, 3).join(', ')}${new Set(texts).size > 3 ? ', …' : ''}`;

/**
 * Excel-style copy & paste on the hand-built tables of a page (user,
 * 2026-12-22, every Input Operasi page of Akses 2): drag over cells (or
 * Shift+click) to select a block, a header cell for whole columns, the row
 * label for whole rows; Ctrl+C copies it for Excel; Ctrl+V pastes a block
 * copied from Excel down and right from the focused / selected cell. A single
 * value pasted on a selected block fills every field of it. With no cell
 * chosen the block goes into the page's own table (user, 2026-12-29: Ctrl+V
 * puts the data in right away). Desktop only: when `enabled` is false the
 * children render untouched.
 */
export function SheetClipboard({
    enabled,
    children,
}: {
    enabled: boolean;
    children: ReactNode;
}) {
    const selectionRef = useRef<Selection | null>(null);
    const wrapperRef = useRef<HTMLDivElement>(null);
    /** Fields to write inside React's own paste handler, see {@link batch}. */
    const batchRef = useRef<(() => void) | null>(null);

    useEffect(() => {
        if (!enabled) {
            return;
        }

        let dragging = false;
        let grid: TableGrid | null = null;

        const paint = () => {
            const selection = selectionRef.current;
            document
                .querySelectorAll(`[${SELECTED_ATTR}]`)
                .forEach((node) => node.removeAttribute(SELECTED_ATTR));

            if (selection && grid && rectSize(selection.rect) > 1) {
                cellsIn(grid, selection.rect).forEach((cell) =>
                    cell.setAttribute(SELECTED_ATTR, ''),
                );
            }
        };

        const clear = () => {
            selectionRef.current = null;
            grid = null;
            dragging = false;
            document.body.classList.remove('sheet-selecting');
            paint();
        };

        const select = (focus: HTMLTableCellElement) => {
            const selection = selectionRef.current;

            if (!selection || !grid) {
                return;
            }

            const rect = rectOf(grid, selection.mode, selection.anchor, focus);

            if (rect) {
                selectionRef.current = { ...selection, focus, rect };
                paint();
            }
        };

        const onMouseDown = (event: MouseEvent) => {
            if (event.button !== 0) {
                return;
            }

            const cell = cellOf(event.target);
            const table = tableOf(cell);

            if (!cell || !table) {
                clear();

                return;
            }

            if (event.shiftKey && selectionRef.current?.table === table) {
                event.preventDefault();
                select(cell);

                return;
            }

            grid = tableGrid(table);
            const mode = modeOf(cell, grid);
            const rect = rectOf(grid, mode, cell, cell);

            if (!rect) {
                clear();

                return;
            }

            selectionRef.current = {
                table,
                mode,
                anchor: cell,
                focus: cell,
                rect,
            };
            dragging = true;
            paint();

            if (mode !== 'cell') {
                // A whole row / column right away, like Excel's headers.
                event.preventDefault();
                (document.activeElement as HTMLElement | null)?.blur?.();
                document.body.classList.add('sheet-selecting');
            }
        };

        const onMouseOver = (event: MouseEvent) => {
            const selection = selectionRef.current;

            if (!dragging || !selection || (event.buttons & 1) === 0) {
                return;
            }

            const cell = cellOf(event.target);

            if (
                !cell ||
                tableOf(cell) !== selection.table ||
                cell === selection.focus
            ) {
                return;
            }

            if (!document.body.classList.contains('sheet-selecting')) {
                // Left the first cell: a block, not typing in the field.
                document.body.classList.add('sheet-selecting');
                window.getSelection()?.removeAllRanges();
                (document.activeElement as HTMLElement | null)?.blur?.();
            }

            select(cell);
        };

        const onMouseUp = () => {
            dragging = false;
            document.body.classList.remove('sheet-selecting');
        };

        const onKeyDown = (event: KeyboardEvent) => {
            const selection = selectionRef.current;

            if (
                event.key === 'Escape' &&
                selection &&
                rectSize(selection.rect) > 1
            ) {
                clear();
            }
        };

        const onCopy = (event: ClipboardEvent) => {
            const selection = selectionRef.current;

            if (
                !selection ||
                !event.clipboardData ||
                !selection.table.isConnected
            ) {
                return;
            }

            const active = document.activeElement;
            const block = rectSize(selection.rect) > 1;
            const elsewhere =
                active !== null &&
                active !== document.body &&
                !(block ? selection.table : selection.anchor).contains(active);

            if (elsewhere) {
                return;
            }

            if (!block) {
                // One cell: the browser copies the text selected in a field or on the page.
                const textSelected =
                    active instanceof HTMLInputElement ||
                    active instanceof HTMLTextAreaElement
                        ? (active.selectionStart ?? 0) !==
                          (active.selectionEnd ?? 0)
                        : (window.getSelection()?.toString() ?? '') !== '';

                // A whole number is given like a cell, or Excel reads it as text.
                const wholeNumber =
                    active instanceof HTMLInputElement &&
                    isNumberField(active) &&
                    (active.selectionStart === null ||
                        active.selectionEnd! - active.selectionStart ===
                            active.value.length) &&
                    active.value !== '';

                if (textSelected && !wholeNumber) {
                    return;
                }
            }

            grid = tableGrid(selection.table);
            const { text, html } = rectToClipboard(grid, selection.rect);
            event.clipboardData.setData('text/plain', text);
            event.clipboardData.setData('text/html', html);
            event.preventDefault();

            if (block) {
                toast.success(
                    `${rectSize(selection.rect)} sel disalin — tempel di Excel.`,
                );
            }
        };

        document.addEventListener('mousedown', onMouseDown);
        document.addEventListener('mouseover', onMouseOver);
        document.addEventListener('mouseup', onMouseUp);
        document.addEventListener('keydown', onKeyDown);
        document.addEventListener('copy', onCopy);
        const offNavigate = router.on('navigate', clear);

        return () => {
            document.removeEventListener('mousedown', onMouseDown);
            document.removeEventListener('mouseover', onMouseOver);
            document.removeEventListener('mouseup', onMouseUp);
            document.removeEventListener('keydown', onKeyDown);
            document.removeEventListener('copy', onCopy);
            offNavigate();
            clear();
        };
    }, [enabled]);

    /**
     * Run the writes inside a React event: every onChange of the block then
     * renders once at the end, not once per field (a 31×30 month took ~34 s).
     */
    const batch = (run: () => void) => {
        batchRef.current = run;
        wrapperRef.current?.dispatchEvent(
            new ClipboardEvent('paste', { bubbles: true, cancelable: true }),
        );
        batchRef.current = null;
    };

    /**
     * Write a block, then say what went in and what did not. `again` lays it
     * over the table once more: a choice just pasted may have opened a field
     * (Uraian Kondisi once an item is not complete).
     */
    const fill = (block: PastedBlock, again?: () => PastedBlock) => {
        const undo = () => {
            const before = block.cells
                .filter(({ cell }) => cell.isConnected)
                .map((item) => ({ ...item, value: item.previous }));
            batch(() => write(before));
            window.setTimeout(() => settle(before, batch), 0);
        };

        const wanted = block.cells.map(({ value }) => value);
        batch(() => write(block.cells));

        window.setTimeout(() => {
            const refused = settle(block.cells, batch);
            const known = new Set(block.cells.map(({ cell }) => cell));
            const opened =
                again?.().cells.filter(
                    ({ cell, raw }) => raw !== '' && !known.has(cell),
                ) ?? [];

            if (opened.length > 0) {
                block.cells.push(...opened);
                wanted.push(...opened.map(({ value }) => value));
                batch(() => write(opened));
                refused.push(...settle(opened, batch));
            }

            const rounded = block.cells.filter(
                (item, index) =>
                    item.value !== wanted[index] && !refused.includes(item),
            ).length;
            const filled = block.cells.length - refused.length;
            const left = [...block.unread, ...refused.map(({ raw }) => raw)];
            const notes = [
                left.length > 0 &&
                    `${left.length} sel dilewati karena isinya tidak cocok (${listed(left)}).`,
                block.rowsOutside > 0 &&
                    `${block.rowsOutside} baris tidak muat di tabel.`,
                block.columnsOutside > 0 &&
                    `${block.columnsOutside} kolom tidak muat di tabel.`,
            ].filter((note) => note !== false);
            const description = [
                ...notes,
                rounded > 0 &&
                    `${rounded} angka dibulatkan sesuai batas desimal kolomnya.`,
            ].filter((note) => note !== false);
            const options = {
                description:
                    description.length > 0 ? description.join(' ') : undefined,
                duration: 8000,
                action: { label: 'Batalkan', onClick: undo },
            };

            if (notes.length > 0) {
                toast.warning(`${filled} sel ditempel.`, options);
            } else if (block.cells.length > 1) {
                toast.success(
                    `${filled} sel ditempel. Jangan lupa Simpan.`,
                    options,
                );
            }
        }, 0);
    };

    /**
     * Nothing could be pasted: say so instead of staying silent (user,
     * 2026-12-29). A table worked out from another page names that page with
     * data-sheet-source and data-sheet-source-url.
     */
    const explain = (table: HTMLTableElement) => {
        const { sheetSource, sheetSourceUrl } = table.dataset;
        const options = { id: 'sheet-paste-info', duration: 8000 };

        if (firstEditable(tableGrid(table)) !== null) {
            toast.info('Sel ini tidak bisa diisi.', {
                ...options,
                description: 'Klik kolom yang bisa diisi, lalu tekan Ctrl+V.',
            });
        } else if (sheetSource) {
            toast.info(
                'Tabel ini dihitung otomatis, jadi tidak bisa ditempel di sini.',
                {
                    ...options,
                    description: `Isi atau tempel datanya di ${sheetSource}.`,
                    action: sheetSourceUrl
                        ? {
                              label: 'Buka',
                              onClick: () => router.visit(sheetSourceUrl),
                          }
                        : undefined,
                },
            );
        } else {
            toast.info('Tabel ini hanya bisa dilihat, tidak bisa ditempel.', {
                ...options,
            });
        }
    };

    /** Where a block goes when no cell is chosen: the one table that can be filled, or the one with its row labels. */
    const openTable = (
        matrix: string[][],
    ): { sheet: TableGrid; start: { row: number; col: number } } | null => {
        const tables = [
            ...(wrapperRef.current?.querySelectorAll('table') ?? []),
        ].filter(
            (table) =>
                tableOf(table) !== null &&
                !pastesItself(table) &&
                table.offsetParent !== null,
        );
        const sheets = tables.flatMap((table) => {
            const sheet = tableGrid(table);
            const first = startInRect(sheet, matrix);

            return first ? [{ sheet, first }] : [];
        });

        for (const { sheet } of sheets) {
            const start = startByLabels(sheet, matrix);

            if (start) {
                return { sheet, start };
            }
        }

        // Without row labels to go by: only a table that has room for the block, not a form with a few fields.
        const cells = matrix.flat().filter((raw) => raw.trim() !== '').length;
        const [only] = sheets;
        const placed =
            sheets.length === 1
                ? placeBlock(only.sheet, matrix, only.first)
                : null;

        if (
            placed &&
            (placed.cells.length + placed.unread.length >= cells / 2 ||
                // As wide as the table: a copy of it, computed columns included.
                (placed.cells.length > 0 &&
                    matrix[0].length > 2 &&
                    [only.sheet.cols, only.sheet.cols - 1].includes(
                        matrix[0].length,
                    )))
        ) {
            return { sheet: only.sheet, start: only.first };
        }

        if (sheets.length > 0) {
            toast.info('Klik dulu sel tujuannya, lalu tekan Ctrl+V.');
        } else {
            const computed = tables.find((table) => table.dataset.sheetSource);

            if (computed) {
                explain(computed);
            }
        }

        return null;
    };

    /** Ctrl+V. `prevent` stops the browser's own paste once the block is taken. */
    const paste = (data: DataTransfer, prevent: () => void) => {
        const text = data.getData('text/plain');
        const active = document.activeElement;
        const typing = isTyping(active);
        const activeCell =
            isField(active) || isChoice(active) ? cellOf(active) : null;
        const activeTable = tableOf(activeCell);

        if (
            text === '' ||
            (typing && !activeTable) ||
            (activeTable && pastesItself(activeTable))
        ) {
            // Typing outside a table, or in one that reads the paste itself.
            return;
        }

        const chosen = selectionRef.current;
        const selection =
            chosen?.table.isConnected &&
            (activeTable === null || chosen.table === activeTable)
                ? chosen
                : null;

        if (selection && pastesItself(selection.table)) {
            return;
        }

        const block = selection !== null && rectSize(selection.rect) > 1;
        const fromSheet =
            text.includes('\t') || /<table/i.test(data.getData('text/html'));
        const matrix = parseSheetClipboard(text);

        if (matrix.length === 1 && matrix[0].length === 1) {
            const control = activeCell ? editableControl(activeCell) : null;
            /** A plain text goes at the caret, unless it is the whole figure of the field. */
            const whole =
                fromSheet ||
                (control instanceof HTMLInputElement &&
                    isNumberField(control) &&
                    (control.value === '' ||
                        (control.selectionStart === 0 &&
                            control.selectionEnd === control.value.length)));
            const targets = block
                ? cellsIn(tableGrid(selection.table), selection.rect)
                : whole &&
                    activeCell &&
                    control &&
                    control === active &&
                    (isNumberField(control) ||
                        control instanceof HTMLSelectElement ||
                        control instanceof HTMLButtonElement)
                  ? [activeCell]
                  : [];

            const fields = targets.flatMap((cell) => {
                const field = editableControl(cell);

                return field
                    ? [{ cell, control: field, raw: matrix[0][0] }]
                    : [];
            });

            if (fields.length === 0) {
                // One value into one field: the browser's own paste.
                if (selection && !typing && !isChoice(active)) {
                    explain(selection.table);
                }

                return;
            }

            prevent();
            fill({
                ...readTargets(fields),
                rowsOutside: 0,
                columnsOutside: 0,
            });

            return;
        }

        if (active instanceof HTMLTextAreaElement && !fromSheet && !block) {
            // Several lines of plain text belong in this one field.
            return;
        }

        const table = selection?.table ?? activeTable;
        let sheet: TableGrid;
        let start: BlockStart | null;

        if (table) {
            sheet = tableGrid(table);
            const at = block
                ? { row: selection.rect.top, col: selection.rect.left }
                : sheet.position(activeCell ?? selection!.anchor);
            const cell = at && sheet.at(at.row, at.col);
            const labelled = startByLabels(sheet, matrix);
            /** Copied with its TGL column, for the columns of the chosen cell. */
            const beside =
                labelled && at
                    ? startBeside(sheet, matrix, labelled, at)
                    : null;

            if (cell && editableControl(cell)) {
                // The TGL column was copied along: it goes on TGL, not in the first field.
                const firstOfRow = firstEditable(sheet, {
                    top: at.row,
                    bottom: at.row,
                    left: 0,
                    right: sheet.cols - 1,
                });
                start =
                    labelled &&
                    firstOfRow?.col === at.col &&
                    placeBlock(sheet, matrix, labelled).cells.length > 0
                        ? labelled
                        : (beside ?? labelled ?? at);
            } else {
                // A row label, a heading or a total: the first field of what is selected.
                start =
                    beside ??
                    labelled ??
                    (block
                        ? startInRect(sheet, matrix, selection.rect)
                        : (at ?? null));
            }
        } else if (fromSheet) {
            const open = openTable(matrix);

            if (!open) {
                return;
            }

            ({ sheet, start } = open);
        } else {
            return;
        }

        const placed = start && placeBlock(sheet, matrix, start);

        if (!placed || placed.cells.length + placed.unread.length === 0) {
            if (table && !typing) {
                explain(table);
            }

            return;
        }

        prevent();
        fill(placed, () => placeBlock(sheet, matrix, start!));
    };

    const onPaste = (event: ReactClipboardEvent<HTMLDivElement>) => {
        if (batchRef.current) {
            batchRef.current();

            return;
        }

        if (enabled && !event.defaultPrevented) {
            paste(event.clipboardData, () => event.preventDefault());
        }
    };

    // With a block selected or nothing chosen the paste lands on the page itself.
    const onPagePaste = useEffectEvent((event: ClipboardEvent) => {
        if (
            event.defaultPrevented ||
            !event.clipboardData ||
            wrapperRef.current?.contains(event.target as Node) ||
            document.querySelector('[role="dialog"][data-state="open"]')
        ) {
            return;
        }

        paste(event.clipboardData, () => event.preventDefault());
    });

    useEffect(() => {
        if (!enabled) {
            return;
        }

        const listener = (event: ClipboardEvent) => onPagePaste(event);
        document.addEventListener('paste', listener);

        return () => document.removeEventListener('paste', listener);
    }, [enabled]);

    return (
        <div ref={wrapperRef} className="contents" onPaste={onPaste}>
            {enabled && <style>{SELECTION_STYLES}</style>}
            {children}
        </div>
    );
}
