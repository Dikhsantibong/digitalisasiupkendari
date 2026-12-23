/**
 * Excel-style copy & paste for hand-built input tables (user, 2026-12-22,
 * Input Operasi / Akses 2): a block of cells is selected with the mouse,
 * Ctrl+C copies it as tab-separated text (+ an HTML table) that Excel pastes
 * cell by cell, and a block copied from Excel is pasted down and right from
 * the focused cell into the inputs / selects of the table.
 *
 * These helpers only read the DOM table; the listeners live in
 * components/sheet-clipboard.tsx.
 */
import { cellText } from '@/lib/copy-table-excel';

export type CellPosition = {
    row: number;
    col: number;
    rowSpan: number;
    colSpan: number;
};

export type TableGrid = {
    rows: number;
    cols: number;
    /** The cell covering a logical position (merged cells cover several). */
    at: (row: number, col: number) => HTMLTableCellElement | undefined;
    position: (cell: HTMLTableCellElement) => CellPosition | undefined;
};

export type Rect = { top: number; left: number; bottom: number; right: number };

/** The logical grid of a table: rowspan / colspan placed like the browser lays them out. */
export function tableGrid(table: HTMLTableElement): TableGrid {
    const matrix: HTMLTableCellElement[][] = [];
    const positions = new Map<HTMLTableCellElement, CellPosition>();
    let cols = 0;

    Array.from(table.rows).forEach((tr, rowIndex) => {
        matrix[rowIndex] ??= [];
        let col = 0;

        Array.from(tr.cells).forEach((cell) => {
            while (matrix[rowIndex][col] !== undefined) {
                col++;
            }

            const rowSpan = Math.max(1, cell.rowSpan || 1);
            const colSpan = Math.max(1, cell.colSpan || 1);
            positions.set(cell, { row: rowIndex, col, rowSpan, colSpan });

            for (let r = rowIndex; r < rowIndex + rowSpan; r++) {
                matrix[r] ??= [];

                for (let c = col; c < col + colSpan; c++) {
                    matrix[r][c] = cell;
                }
            }

            col += colSpan;
            cols = Math.max(cols, col);
        });
    });

    return {
        rows: matrix.length,
        cols,
        at: (row, col) => matrix[row]?.[col],
        position: (cell) => positions.get(cell),
    };
}

/** A rectangle grown until no merged cell sticks out of it (like Excel does). */
export function expandRect(grid: TableGrid, rect: Rect): Rect {
    const next = { ...rect };
    let grown = true;

    while (grown) {
        grown = false;

        for (let r = next.top; r <= next.bottom; r++) {
            for (let c = next.left; c <= next.right; c++) {
                const cell = grid.at(r, c);
                const pos = cell ? grid.position(cell) : undefined;

                if (!pos) {
                    continue;
                }

                const bottom = pos.row + pos.rowSpan - 1;
                const right = pos.col + pos.colSpan - 1;

                if (pos.row < next.top) {
                    next.top = pos.row;
                    grown = true;
                }

                if (pos.col < next.left) {
                    next.left = pos.col;
                    grown = true;
                }

                if (bottom > next.bottom) {
                    next.bottom = bottom;
                    grown = true;
                }

                if (right > next.right) {
                    next.right = right;
                    grown = true;
                }
            }
        }
    }

    return next;
}

export const rectSize = (rect: Rect): number =>
    (rect.bottom - rect.top + 1) * (rect.right - rect.left + 1);

/** The cells of a rectangle, each merged cell once. */
export function cellsIn(grid: TableGrid, rect: Rect): HTMLTableCellElement[] {
    const cells = new Set<HTMLTableCellElement>();

    for (let r = rect.top; r <= rect.bottom; r++) {
        for (let c = rect.left; c <= rect.right; c++) {
            const cell = grid.at(r, c);

            if (cell) {
                cells.add(cell);
            }
        }
    }

    return [...cells];
}

const escapeHtml = (text: string): string =>
    text
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;');

/**
 * The rectangle as tab-separated text and a plain HTML table: a merged cell
 * gives its value once, at its top-left position, so columns stay aligned.
 */
export function rectToClipboard(
    grid: TableGrid,
    rect: Rect,
): { text: string; html: string } {
    const lines: string[][] = [];

    for (let r = rect.top; r <= rect.bottom; r++) {
        const line: string[] = [];

        for (let c = rect.left; c <= rect.right; c++) {
            const cell = grid.at(r, c);
            const pos = cell ? grid.position(cell) : undefined;
            // A merged cell is given once: at the first of its positions inside the rectangle.
            const origin =
                pos !== undefined &&
                r === Math.max(pos.row, rect.top) &&
                c === Math.max(pos.col, rect.left);
            line.push(cell && origin ? cellText(cell) : '');
        }

        lines.push(line);
    }

    const text = lines
        .map((line) =>
            line.map((value) => value.replace(/[\t\n]/g, ' ')).join('\t'),
        )
        .join('\r\n');
    const html =
        '<table border="1" style="border-collapse:collapse">' +
        lines
            .map(
                (line) =>
                    `<tr>${line.map((value) => `<td>${escapeHtml(value)}</td>`).join('')}</tr>`,
            )
            .join('') +
        '</table>';

    return { text, html };
}

/** Clipboard text (Excel / Sheets) as rows of cells (one row of one cell for a plain value). */
export function parseClipboard(text: string): string[][] {
    const trimmed = text.replace(/\r\n?/g, '\n').replace(/\n$/, '');

    return trimmed.split('\n').map((line) => line.split('\t'));
}

export type EditableControl =
    HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement;

const SKIPPED_INPUT_TYPES = new Set([
    'hidden',
    'button',
    'submit',
    'reset',
    'file',
    'image',
    'radio',
    'color',
    'range',
]);

/** The one field a cell is typed into; none for a read-only / computed cell. */
export function editableControl(
    cell: HTMLTableCellElement,
): EditableControl | null {
    const controls = cell.querySelectorAll<EditableControl>(
        'input, textarea, select',
    );

    for (const control of controls) {
        if (control.disabled || control.closest('[data-copy-skip]')) {
            continue;
        }

        if (control instanceof HTMLSelectElement) {
            return control;
        }

        if (control.readOnly) {
            continue;
        }

        if (
            control instanceof HTMLInputElement &&
            SKIPPED_INPUT_TYPES.has(control.type)
        ) {
            continue;
        }

        return control;
    }

    return null;
}

/** A number typed the Indonesian (1.234,5) or English (1,234.5) way, for <input type="number">. */
export function toNumberInput(raw: string): string {
    const value = raw.trim().replace(/\s/g, '');

    if (/^-?\d{1,3}(\.\d{3})+(,\d+)?$/.test(value)) {
        return value.replace(/\./g, '').replace(',', '.');
    }

    if (/^-?\d+,\d+$/.test(value)) {
        return value.replace(',', '.');
    }

    if (/^-?\d{1,3}(,\d{3})+(\.\d+)?$/.test(value)) {
        return value.replace(/,/g, '');
    }

    return value;
}

/** dd/mm/yyyy (or d-m-yyyy) to the yyyy-mm-dd of <input type="date">. */
export function toDateInput(raw: string): string {
    const value = raw.trim();

    if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        return value;
    }

    const match = value.match(/^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$/);

    return match
        ? `${match[3]}-${match[2].padStart(2, '0')}-${match[1].padStart(2, '0')}`
        : '';
}

const TRUTHY = new Set(['✓', '✔', 'v', 'x', '1', 'ya', 'y', 'true', 'ok']);

/** The value the control will hold for a pasted text (null = leave it). */
export function valueFor(control: EditableControl, raw: string): string | null {
    const text = raw.trim();

    if (control instanceof HTMLSelectElement) {
        const lower = text.toLowerCase();
        const option = Array.from(control.options).find(
            (o) =>
                o.value.toLowerCase() === lower ||
                o.text.trim().toLowerCase() === lower,
        );

        return option ? option.value : null;
    }

    if (control instanceof HTMLInputElement) {
        if (control.type === 'checkbox') {
            return TRUTHY.has(text.toLowerCase()) ? 'on' : '';
        }

        if (control.type === 'number') {
            const value = toNumberInput(text);

            // A dash is an empty cell; any other text (a heading, a name) leaves the figure as it is.
            return /^[-–—]?$/.test(value)
                ? ''
                : Number.isFinite(Number(value))
                  ? value
                  : null;
        }

        if (control.type === 'date') {
            return text === '' ? '' : toDateInput(text) || null;
        }
    }

    return text;
}

/** What the control holds now, in the same form as {@link valueFor}. */
export function currentValue(control: EditableControl): string {
    if (control instanceof HTMLInputElement && control.type === 'checkbox') {
        return control.checked ? 'on' : '';
    }

    return control.value;
}

/**
 * Put a value into a React-controlled field: the native setter, then the
 * event React listens to, so the page's own onChange updates its state.
 */
export function writeControl(control: EditableControl, value: string): void {
    if (control instanceof HTMLInputElement && control.type === 'checkbox') {
        if (control.checked !== (value === 'on')) {
            control.click();
        }

        return;
    }

    const prototype =
        control instanceof HTMLSelectElement
            ? HTMLSelectElement.prototype
            : control instanceof HTMLTextAreaElement
              ? HTMLTextAreaElement.prototype
              : HTMLInputElement.prototype;
    Object.getOwnPropertyDescriptor(prototype, 'value')?.set?.call(
        control,
        value,
    );
    control.dispatchEvent(
        new Event(control instanceof HTMLSelectElement ? 'change' : 'input', {
            bubbles: true,
        }),
    );
}
