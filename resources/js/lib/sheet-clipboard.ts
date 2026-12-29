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
import {
    cellCopy,
    EXCEL_HTML_OPEN,
    excelNumberAttribute,
    isNumberField,
} from '@/lib/copy-table-excel';
import type { CellCopy } from '@/lib/copy-table-excel';
import { bare, toIsoDate } from '@/lib/input-sheet';
import { choiceOf } from '@/lib/sheet-choice';
import {
    decimalsOf,
    numberStyleOf,
    readSheetNumber,
    typedNumber,
} from '@/lib/sheet-number';
import type { NumberStyle } from '@/lib/sheet-number';
import { toTime } from '@/lib/start-stop-paste';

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

/** Lines of cells as tab-separated text and an HTML table; Excel takes the HTML. */
export function linesToClipboard(lines: CellCopy[][]): {
    text: string;
    html: string;
} {
    const text = lines
        .map((line) =>
            line.map((copy) => copy.text.replace(/[\t\n]/g, ' ')).join('\t'),
        )
        .join('\r\n');
    const html =
        EXCEL_HTML_OPEN +
        '<table border="1" style="border-collapse:collapse">' +
        lines
            .map(
                (line) =>
                    `<tr>${line
                        .map(
                            (copy) =>
                                `<td${excelNumberAttribute(copy)}${copy.literal ? ' style="mso-number-format:\\@"' : ''}>${escapeHtml(copy.text)}</td>`,
                        )
                        .join('')}</tr>`,
            )
            .join('') +
        '</table></body></html>';

    return { text, html };
}

/**
 * The rectangle for the clipboard: a merged cell gives its value once, at its
 * top-left position, so columns stay aligned.
 */
export function rectToClipboard(
    grid: TableGrid,
    rect: Rect,
): { text: string; html: string } {
    const lines: CellCopy[][] = [];

    for (let r = rect.top; r <= rect.bottom; r++) {
        const line: CellCopy[] = [];

        for (let c = rect.left; c <= rect.right; c++) {
            const cell = grid.at(r, c);
            const pos = cell ? grid.position(cell) : undefined;
            // A merged cell is given once: at the first of its positions inside the rectangle.
            const origin =
                pos !== undefined &&
                r === Math.max(pos.row, rect.top) &&
                c === Math.max(pos.col, rect.left);
            line.push(
                cell && origin
                    ? cellCopy(cell)
                    : { text: '', number: null, literal: false },
            );
        }

        lines.push(line);
    }

    return linesToClipboard(lines);
}

type Field = HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement;

/** A field, or the button of a dropdown or a tick box (lib/sheet-choice.ts). */
export type EditableControl = Field | HTMLButtonElement;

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

const CHOICE_BUTTONS =
    'button[data-slot="select-trigger"], button[role="checkbox"]';

/** The one field a cell is typed into; none for a read-only / computed cell. */
export function editableControl(
    cell: HTMLTableCellElement,
): EditableControl | null {
    const controls = cell.querySelectorAll<Field>('input, textarea, select');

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

    // A choice that moves its row elsewhere would shift the rest of the block.
    if (cell.closest('[data-paste-skip]')) {
        return null;
    }

    const buttons = cell.querySelectorAll<HTMLButtonElement>(CHOICE_BUTTONS);
    const choice = buttons.length === 1 ? choiceOf(buttons[0]) : null;

    return choice && !choice.disabled ? buttons[0] : null;
}

/** Fields the page shows; a cell may hold the phone's copy of a field, hidden on the desktop. */
const shownControl = (cell: HTMLTableCellElement): EditableControl | null =>
    Array.from(
        cell.querySelectorAll(`input, textarea, select, ${CHOICE_BUTTONS}`),
    ).some((control) => control.getClientRects().length > 0)
        ? editableControl(cell)
        : null;

/** Ticked; "ü" is the tick of Wingdings. */
const TRUTHY = new Set([
    '✓',
    '✔',
    '√',
    'ü',
    'v',
    'x',
    '1',
    'ya',
    'y',
    'true',
    'ok',
]);

const ticked = (text: string): string =>
    TRUTHY.has(text.toLowerCase()) ? 'on' : '';

/** Empty in Excel: nothing, or the dash of an accounting format. */
const isBlank = (text: string): boolean => /^[\s\-–—]*$/.test(text);

function optionFor(
    options: { value: string; text: string }[],
    text: string,
): string | null {
    const lower = text.toLowerCase();
    const exact = options.find(
        (o) =>
            o.value.toLowerCase() === lower ||
            o.text.trim().toLowerCase() === lower,
    );

    if (exact) {
        return exact.value;
    }

    if (isBlank(text)) {
        const empty = options.find((o) => o.value === '' || isBlank(o.text));

        return empty?.value ?? null;
    }

    // Written a little differently: "MAK #1" for "Mak 1".
    const loose = options.filter(
        (o) => bare(o.value) === bare(text) || bare(o.text) === bare(text),
    );

    return loose.length === 1 && bare(text) !== '' ? loose[0].value : null;
}

/** The value the control will hold for a pasted text (null = it cannot be read, leave the cell). */
export function valueFor(
    control: EditableControl,
    raw: string,
    style: NumberStyle = 'id',
): string | null {
    const text = raw.trim();

    if (control instanceof HTMLSelectElement) {
        return optionFor(Array.from(control.options), text);
    }

    if (control instanceof HTMLButtonElement) {
        return control.getAttribute('role') === 'checkbox'
            ? ticked(text)
            : optionFor(choiceOf(control)?.options ?? [], text);
    }

    if (isNumberField(control)) {
        return readSheetNumber(text, style);
    }

    switch (control.type) {
        case 'checkbox':
            return ticked(text);
        case 'date':
            return isBlank(text) ? '' : toIsoDate(text);
        case 'time':
            return isBlank(text) ? '' : toTime(text);
        default:
            return text;
    }
}

/** What the control holds now, in the same form as {@link valueFor}. */
export function currentValue(control: EditableControl): string {
    if (control instanceof HTMLInputElement && control.type === 'checkbox') {
        return control.checked ? 'on' : '';
    }

    if (control instanceof HTMLButtonElement) {
        return choiceOf(control)?.value ?? '';
    }

    return control.value;
}

/** The field took the value: the same text, or for a number the same figure (an emptied one may read 0). */
export function holdsValue(control: EditableControl, value: string): boolean {
    const current = currentValue(control);

    if (current === value || !isNumberField(control)) {
        return current === value;
    }

    const held = typedNumber(current);

    return held !== null && Number(held) === Number(value || 0);
}

/** One field of a pasted block and what it gets. */
export type PastedCell = {
    cell: HTMLTableCellElement;
    value: string;
    /** The text as it was copied. */
    raw: string;
    /** What it held before, for "Batalkan". */
    previous: string;
};

export type PastedBlock = {
    cells: PastedCell[];
    /** Texts a field cannot hold (a word in a number, a name that is no choice). */
    unread: string[];
    /** Filled rows of the block below the last row of the table. */
    rowsOutside: number;
    /** Filled columns of the block right of the last column of the table. */
    columnsOutside: number;
};

/** The cell of the block's top-left; `labels` = its first columns that are not written. */
export type BlockStart = { row: number; col: number; labels?: number };

/** The title of a group of rows: one cell across the table. */
function groupTitle(grid: TableGrid, row: number): string | null {
    const cell = grid.at(row, 0);
    const pos = cell ? grid.position(cell) : undefined;

    return cell &&
        pos &&
        grid.cols > 2 &&
        pos.row === row &&
        pos.colSpan >= grid.cols - 1 &&
        cell.closest('tbody') !== null &&
        editableControl(cell) === null
        ? bare(cell.textContent ?? '')
        : null;
}

/** The pasted line is that title too (then it falls on it), and not a line of data. */
function isTitleLine(cells: string[], title: string): boolean {
    const filled = cells.filter((raw) => !isBlank(raw));

    return (
        filled.length === 1 && (cells.length > 1 || bare(filled[0]) === title)
    );
}

/**
 * The block was copied with its group titles but without the column they stand
 * in: every title of the table meets an empty line of the block. A block of
 * just the numbered rows (TGL 1 to 31) has none, whatever days are empty.
 */
function carriesTitles(
    grid: TableGrid,
    matrix: string[][],
    start: BlockStart,
): boolean {
    const titles: number[] = [];
    let numbered = 0;

    for (let row = start.row; row < grid.rows; row++) {
        const label = grid.at(row, 0)?.textContent?.trim() ?? '';
        numbered += /^\d+$/.test(label) ? 1 : 0;

        if (row < start.row + matrix.length && groupTitle(grid, row) !== null) {
            titles.push(row - start.row);
        }
    }

    return (
        titles.length > 0 &&
        matrix.length > numbered &&
        titles.every((index) => matrix[index].every(isBlank))
    );
}

/**
 * A block laid over the table with its top-left cell at `start`. A group title
 * the Excel does not have is stepped over, so no line of data gets lost on it.
 * The first `labels` columns only named the rows: they are not written.
 */
export function placeBlock(
    grid: TableGrid,
    matrix: string[][],
    start: BlockStart,
): PastedBlock {
    const targets: {
        cell: HTMLTableCellElement;
        control: EditableControl;
        raw: string;
    }[] = [];
    let rowsOutside = 0;
    const columnsOutside = new Set<number>();
    let titles = 0;
    const carried = carriesTitles(grid, matrix, start);

    matrix.forEach((cells, down) => {
        for (;;) {
            const title = groupTitle(grid, start.row + down + titles);

            if (carried || title === null || isTitleLine(cells, title)) {
                break;
            }

            titles++;
        }

        const row = start.row + down + titles;

        if (row >= grid.rows) {
            rowsOutside += cells.some((raw) => !isBlank(raw)) ? 1 : 0;

            return;
        }

        cells.forEach((raw, right) => {
            if (right < (start.labels ?? 0)) {
                return;
            }

            const col = start.col + right;

            if (col >= grid.cols && !isBlank(raw)) {
                columnsOutside.add(col);
            }

            const cell = grid.at(row, col);
            const pos = cell ? grid.position(cell) : undefined;

            // A merged cell takes the value of its own top-left position only.
            if (!cell || !pos || pos.row !== row || pos.col !== col) {
                return;
            }

            const control = shownControl(cell);

            if (control) {
                targets.push({ cell, control, raw });
            }
        });
    });

    return {
        ...readTargets(targets),
        rowsOutside,
        columnsOutside: columnsOutside.size,
    };
}

/** The texts in the form their fields hold; one number style for the whole block. */
export function readTargets(
    targets: {
        cell: HTMLTableCellElement;
        control: EditableControl;
        raw: string;
    }[],
): Pick<PastedBlock, 'cells' | 'unread'> {
    const style = numberStyleOf(
        targets
            .filter(({ control }) => isNumberField(control))
            .map(({ raw }) => raw),
    );
    const cells: PastedCell[] = [];
    const unread: string[] = [];

    for (const { cell, control, raw } of targets) {
        const value = valueFor(control, raw, style);

        if (value !== null) {
            cells.push({
                cell,
                value,
                raw: raw.trim(),
                previous: currentValue(control),
            });
        } else if (!isBlank(raw)) {
            unread.push(raw.trim());
        }
    }

    return { cells, unread };
}

/** The first cell of a rectangle (or the table) that can be typed into. */
export function firstEditable(
    grid: TableGrid,
    rect: Rect = {
        top: 0,
        left: 0,
        bottom: grid.rows - 1,
        right: grid.cols - 1,
    },
): { row: number; col: number } | null {
    for (let row = rect.top; row <= rect.bottom; row++) {
        for (let col = rect.left; col <= rect.right; col++) {
            const cell = grid.at(row, col);

            if (cell && shownControl(cell)) {
                return { row, col };
            }
        }
    }

    return null;
}

/**
 * Where a block that was copied together with its first column (TGL 1, 2, 3 …)
 * starts, found by comparing that column with the row labels of the table;
 * headings copied along then fall on the headings. Null when the first column
 * is something else.
 */
export function startByLabels(
    grid: TableGrid,
    matrix: string[][],
): { row: number; col: number } | null {
    if (matrix.length < 3 || matrix[0].length < 2) {
        return null;
    }

    const rowOf = new Map<string, number>();

    for (let row = 0; row < grid.rows; row++) {
        const cell = grid.at(row, 0);
        const label =
            cell && editableControl(cell) === null && !cell.closest('thead')
                ? bare(cell.textContent ?? '')
                : '';

        if (label !== '' && !rowOf.has(label)) {
            rowOf.set(label, row);
        }
    }

    const votes = new Map<number, number>();
    const labels = matrix.map((cells) => bare(cells[0]));
    labels.forEach((label, index) => {
        const row = rowOf.get(label);

        if (row !== undefined) {
            votes.set(row - index, (votes.get(row - index) ?? 0) + 1);
        }
    });

    const [start, hits] = [...votes].sort((a, b) => b[1] - a[1])[0] ?? [0, 0];
    const named = labels.filter((label) => label !== '').length;

    return hits >= 3 && hits >= named * 0.6 ? { row: start, col: 0 } : null;
}

/**
 * Where a block without row labels starts in a selection (or the table): its
 * first field. A block as long as the numbered rows (TGL 1 to 31) starts at
 * number 1, not in a row above it (stand bulan lalu), and one as wide as the
 * selection at its left edge, computed column or not.
 */
export function startInRect(
    grid: TableGrid,
    matrix: string[][],
    rect: Rect = {
        top: 0,
        left: 0,
        bottom: grid.rows - 1,
        right: grid.cols - 1,
    },
): { row: number; col: number } | null {
    const field = firstEditable(grid, rect);

    if (!field) {
        return null;
    }

    const numbered: number[] = [];

    for (let row = rect.top; row <= rect.bottom; row++) {
        const label = grid.at(row, 0)?.textContent?.trim();

        if (label === String(numbered.length + 1)) {
            numbered.push(row);
        }
    }

    const width = rect.right - rect.left + 1;
    const beside = rect.left === 0 && width - 1 === matrix[0].length ? 1 : 0;

    return {
        row:
            numbered.length > 1 && numbered.length === matrix.length
                ? numbered[0]
                : field.row,
        col:
            width - beside === matrix[0].length
                ? rect.left + beside
                : field.col,
    };
}

/** How many first columns of the block repeat the first columns of the table (TGL, or No + Uraian). */
function repeatedColumns(
    grid: TableGrid,
    matrix: string[][],
    start: { row: number; col: number },
): number {
    let count = 1;

    for (; count < matrix[0].length - 1; count++) {
        let filled = 0;
        let same = 0;

        matrix.forEach((cells, index) => {
            const cell = grid.at(start.row + index, count);
            const text = bare(cells[count] ?? '');

            if (cell && text !== '' && !cell.closest('thead')) {
                filled++;
                same +=
                    editableControl(cell) === null &&
                    bare(cell.textContent ?? '') === text
                        ? 1
                        : 0;
            }
        });

        if (filled < 3 || same < filled * 0.6) {
            break;
        }
    }

    return count;
}

/**
 * Where a block copied with its TGL column starts when a cell further right
 * was chosen: the rows by their labels, the figures in the columns that were
 * chosen. Under a heading that spans several columns (one machine) a block
 * chosen by its first field, or too wide to fit from there, starts at the
 * first column of that heading. Null when the block has no room there: then
 * it is a copy of the whole table.
 */
export function startBeside(
    grid: TableGrid,
    matrix: string[][],
    labelled: { row: number; col: number },
    chosen: { row: number; col: number },
): BlockStart | null {
    const labels = repeatedColumns(grid, matrix, labelled);
    const width = matrix[0].length - labels;

    if (chosen.col <= labels) {
        return null;
    }

    let group = { left: chosen.col, right: chosen.col };

    for (let row = 0; row < grid.rows; row++) {
        const cell = grid.at(row, chosen.col);
        const pos = cell ? grid.position(cell) : undefined;

        if (!cell?.closest('thead')) {
            break;
        }

        if (pos && pos.colSpan > 1) {
            group = { left: pos.col, right: pos.col + pos.colSpan - 1 };
            break;
        }
    }

    const field = firstEditable(grid, {
        top: chosen.row,
        bottom: chosen.row,
        ...group,
    });
    const starts =
        field?.col === chosen.col || chosen.col + width - 1 > group.right
            ? [group.left, chosen.col]
            : [chosen.col];

    for (const left of starts) {
        const start = { row: labelled.row, col: left - labels, labels };

        if (
            left + width <= grid.cols &&
            placeBlock(grid, matrix, start).cells.length > 0
        ) {
            return start;
        }
    }

    return null;
}

/** A number with more decimals than this, so a field that refused it may take it rounded. */
export const hasMoreDecimals = (value: string, decimals: number): boolean =>
    /^-?\d+\.\d+$/.test(value) && decimalsOf(value) > decimals;

/**
 * Put a value into a React-controlled field: the native setter, then the
 * event React listens to, so the page's own onChange updates its state.
 */
export function writeControl(control: EditableControl, value: string): void {
    if (control instanceof HTMLButtonElement) {
        choiceOf(control)?.choose(value);

        return;
    }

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
