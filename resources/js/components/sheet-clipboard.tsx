import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import type { ClipboardEvent as ReactClipboardEvent, ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { toast } from 'sonner';
import type { EditableControl, Rect, TableGrid } from '@/lib/sheet-clipboard';
import {
    cellsIn,
    currentValue,
    editableControl,
    expandRect,
    parseClipboard,
    rectSize,
    rectToClipboard,
    tableGrid,
    valueFor,
    writeControl,
} from '@/lib/sheet-clipboard';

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

type Assignment = {
    cell: HTMLTableCellElement;
    value: string;
};

const isField = (node: Element | null): boolean =>
    node instanceof HTMLInputElement ||
    node instanceof HTMLTextAreaElement ||
    node instanceof HTMLSelectElement;

/** Tables the feature works on: hand-built ones, not opted out with data-sheet-clipboard="off". */
function tableOf(cell: Element | null): HTMLTableElement | null {
    const table = cell?.closest('table') ?? null;

    return table && !table.closest('[data-sheet-clipboard="off"]')
        ? table
        : null;
}

function cellOf(target: EventTarget | null): HTMLTableCellElement | null {
    return target instanceof Element
        ? target.closest<HTMLTableCellElement>('td, th')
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

/**
 * Write the fields. Called inside React's own paste handler, so every
 * onChange of the batch renders once at the end (not once per field). A page
 * whose onChange builds on the rows of the last render keeps only part of a
 * batch: what it did not keep is written again afterwards, one field per
 * render. Returns how many fields changed.
 */
function applyAssignments(assignments: Assignment[]): number {
    const pending = (list: Assignment[]) =>
        list
            .map((item) => ({ item, control: editableControl(item.cell) }))
            .filter(
                (
                    entry,
                ): entry is { item: Assignment; control: EditableControl } =>
                    entry.control !== null &&
                    currentValue(entry.control) !== entry.item.value,
            );

    const first = pending(assignments);
    first.forEach(({ item, control }) => writeControl(control, item.value));

    window.setTimeout(() => {
        for (const { item } of pending(first.map(({ item }) => item))) {
            const control = editableControl(item.cell);

            if (control !== null) {
                flushSync(() => writeControl(control, item.value));
            }
        }
    }, 0);

    return first.length;
}

/**
 * Excel-style copy & paste on the hand-built tables of a page (user,
 * 2026-12-22, every Input Operasi page of Akses 2): drag over cells (or
 * Shift+click) to select a block, a header cell for whole columns, the row
 * label for whole rows; Ctrl+C copies it for Excel; Ctrl+V pastes a block
 * copied from Excel down and right from the focused / selected cell. A single
 * value pasted on a selected block fills every field of it. Desktop only:
 * when `enabled` is false the children render untouched.
 */
export function SheetClipboard({
    enabled,
    children,
}: {
    enabled: boolean;
    children: ReactNode;
}) {
    const selectionRef = useRef<Selection | null>(null);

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

                if (textSelected) {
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

    /** Paste runs in React's handler so the whole block renders once. */
    const onPaste = (event: ReactClipboardEvent<HTMLDivElement>) => {
        if (!enabled || event.defaultPrevented) {
            return;
        }

        const text = event.clipboardData.getData('text/plain');

        if (text === '') {
            return;
        }

        const selection = selectionRef.current;
        const active = document.activeElement;
        const activeCell = isField(active) ? cellOf(active) : null;
        const blockSelected =
            selection !== null &&
            selection.table.isConnected &&
            rectSize(selection.rect) > 1 &&
            (activeCell === null || selection.table.contains(activeCell));
        const table = blockSelected ? selection.table : tableOf(activeCell);

        if (!table) {
            return;
        }

        const sheet = tableGrid(table);
        const matrix = parseClipboard(text);
        const single = matrix.length === 1 && matrix[0].length === 1;
        const assignments: Assignment[] = [];

        if (single) {
            if (!blockSelected) {
                // One value into one field: the browser's own paste.
                return;
            }

            cellsIn(sheet, selection.rect).forEach((cell) => {
                const control = editableControl(cell);
                const value = control ? valueFor(control, matrix[0][0]) : null;

                if (value !== null) {
                    assignments.push({ cell, value });
                }
            });
        } else {
            const start = blockSelected
                ? { row: selection.rect.top, col: selection.rect.left }
                : activeCell
                  ? sheet.position(activeCell)
                  : undefined;

            if (!start) {
                return;
            }

            matrix.forEach((cells, rowOffset) =>
                cells.forEach((raw, colOffset) => {
                    const row = start.row + rowOffset;
                    const col = start.col + colOffset;
                    const cell = sheet.at(row, col);
                    const pos = cell ? sheet.position(cell) : undefined;

                    // A merged cell takes the value of its own top-left position only.
                    if (!cell || !pos || pos.row !== row || pos.col !== col) {
                        return;
                    }

                    const control = editableControl(cell);
                    const value = control ? valueFor(control, raw) : null;

                    if (value !== null) {
                        assignments.push({ cell, value });
                    }
                }),
            );
        }

        if (assignments.length === 0) {
            return;
        }

        event.preventDefault();
        const changed = applyAssignments(assignments);

        if (assignments.length > 1) {
            toast.success(
                changed > 0
                    ? `${assignments.length} sel ditempel. Jangan lupa Simpan.`
                    : 'Data yang ditempel sama dengan isian sekarang.',
            );
        }
    };

    return (
        <div className="contents" onPaste={onPaste}>
            {enabled && <style>{SELECTION_STYLES}</style>}
            {children}
        </div>
    );
}
