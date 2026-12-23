/**
 * Reading and checking the values of an Excel-style input sheet
 * (components/input-sheet.tsx): a block copied from Excel becomes a matrix, and
 * every value is brought to the form its column stores (code of a dropdown,
 * yyyy-mm-dd of a date).
 */

export type SheetOption = {
    value: string;
    /** Shown in the cell (and copied to Excel). */
    label: string;
    /** The full name, shown beside the label in the list; also accepted when pasted. */
    name?: string;
    /** Other spellings accepted when pasted. */
    aliases?: string[];
};

export type SheetColumn = {
    key: string;
    label: string;
    /** `check` is a tick, stored as '1'. */
    type: 'text' | 'multiline' | 'date' | 'select' | 'check';
    /** Column width in px (a multiline column takes what is left). */
    width: number;
    options?: SheetOption[];
    maxLength?: number;
    center?: boolean;
    /** Text colour of a value (e.g. a status). */
    tone?: (value: string) => string;
    /** Shown, never typed or pasted into. */
    readOnly?: boolean;
    /** The form a value must have (e.g. 16 digits). */
    pattern?: { test: RegExp; message: string };
    /** Other headings of this column in the user's Excel (see {@link placeByName}). */
    aliases?: string[];
};

/**
 * Clipboard text of Excel / Sheets as rows of cells. A cell with line breaks
 * arrives between quotes and stays one cell; a quote typed in a plain cell is
 * kept as it is.
 */
export function parseSheetClipboard(text: string): string[][] {
    const source = text.replace(/\r\n?/g, '\n').replace(/\n$/, '');
    const matrix: string[][] = [[]];
    let at = 0;

    for (;;) {
        let cell: string | null = null;

        if (source[at] === '"') {
            const quoted = /^"((?:[^"]|"")*)"(?=\t|\n|$)/.exec(
                source.slice(at),
            );

            if (quoted && /[\n\t]|""/.test(quoted[1])) {
                cell = quoted[1].replaceAll('""', '"');
                at += quoted[0].length;
            }
        }

        if (cell === null) {
            const rest = source.slice(at).search(/[\t\n]/);
            const end = rest === -1 ? source.length : at + rest;
            cell = source.slice(at, end);
            at = end;
        }

        matrix[matrix.length - 1].push(cell);

        if (at >= source.length) {
            return matrix;
        }

        if (source[at] === '\n') {
            matrix.push([]);
        }

        at++;
    }
}

const MONTHS: Record<string, number> = {
    jan: 1,
    feb: 2,
    mar: 3,
    apr: 4,
    mei: 5,
    may: 5,
    jun: 6,
    jul: 7,
    agu: 8,
    agt: 8,
    ags: 8,
    aug: 8,
    sep: 9,
    okt: 10,
    oct: 10,
    nov: 11,
    des: 12,
    dec: 12,
};

function isoDate(year: number, month: number, day: number): string | null {
    const fullYear = year < 100 ? 2000 + year : year;
    const date = new Date(Date.UTC(fullYear, month - 1, day));

    return date.getUTCFullYear() === fullYear &&
        date.getUTCMonth() === month - 1 &&
        date.getUTCDate() === day
        ? date.toISOString().slice(0, 10)
        : null;
}

/**
 * A date as Excel shows it (03/12/2026, 3-Des-26, 03 December 2026, with or
 * without a time) as yyyy-mm-dd; null when it cannot be read. Day comes before
 * month, unless that is impossible (12/31/2026).
 */
export function toIsoDate(raw: string): string | null {
    const value = raw
        .trim()
        .replace(/^[a-z']+,\s*/i, '')
        .replace(/[\sT]+\d{1,2}[:.]\d{2}.*$/, '');
    const iso = /^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$/.exec(value);

    if (iso) {
        return isoDate(+iso[1], +iso[2], +iso[3]);
    }

    const numeric = /^(\d{1,2})[-/.](\d{1,2})[-/.](\d{2}|\d{4})$/.exec(value);

    if (numeric) {
        return (
            isoDate(+numeric[3], +numeric[2], +numeric[1]) ??
            isoDate(+numeric[3], +numeric[1], +numeric[2])
        );
    }

    const named =
        /^(\d{1,2})[-/.\s]+([a-z]{3})[a-z]*[-/.\s]+(\d{2}|\d{4})$/i.exec(value);
    const month = named ? MONTHS[named[2].toLowerCase()] : undefined;

    return named && month ? isoDate(+named[3], month, +named[1]) : null;
}

/** Letters and digits only, lower case: how names and headings are compared. */
export const bare = (text: string): string =>
    text.toLowerCase().replace(/[^a-z0-9]/g, '');

/** The option a pasted text means: its code or name, whatever the case, spaces or "#". */
function matchOption(options: SheetOption[], text: string): string | null {
    const names = (option: SheetOption) => [
        option.value,
        option.label,
        option.name ?? '',
        ...(option.aliases ?? []),
    ];
    const lower = text.toLowerCase();
    const exact = options.find((option) =>
        names(option).some((name) => name.toLowerCase() === lower),
    );

    if (exact) {
        return exact.value;
    }

    const loose = options.filter((option) =>
        names(option).some((name) => bare(name) === bare(text)),
    );

    return loose.length === 1 && bare(text) !== '' ? loose[0].value : null;
}

/** A pasted text in the form the column stores; one that is not recognised is kept, so the cell can point it out. */
export function sheetValue(column: SheetColumn, raw: string): string | null {
    const text = raw.trim();

    if (
        text === '' ||
        ((text === '-' || text === '—') && column.type !== 'text')
    ) {
        return null;
    }

    switch (column.type) {
        case 'check':
            return /^(0|tidak|false|no)$/i.test(text) ? null : '1';
        case 'select':
            return matchOption(column.options ?? [], text) ?? text;
        case 'date':
            return toIsoDate(text) ?? text;
        case 'text':
            return text.replace(/\s*\n\s*/g, ' ');
        default:
            return text;
    }
}

/** What is wrong with a stored cell value, or null. */
export function sheetProblem(
    column: SheetColumn,
    value: string | null,
): string | null {
    if (!value) {
        return null;
    }

    if (
        column.type === 'select' &&
        !(column.options ?? []).some((option) => option.value === value)
    ) {
        return `"${value}" tidak ada di pilihan ${column.label}`;
    }

    if (column.type === 'date' && !/^(19|20)\d{2}-\d{2}-\d{2}$/.test(value)) {
        return `"${value}" bukan tanggal yang dikenali`;
    }

    if (column.pattern && !column.pattern.test.test(value)) {
        return column.pattern.message;
    }

    if (column.maxLength && value.length > column.maxLength) {
        return `${column.label} maksimal ${column.maxLength} huruf (sekarang ${value.length})`;
    }

    return null;
}

/** True when the first pasted row is the table's own heading (copied along with the data). */
export function isHeadingRow(
    cells: string[],
    columns: SheetColumn[],
    start: number,
): boolean {
    const same = cells.filter(
        (cell, offset) =>
            bare(cell) !== '' &&
            bare(cell) === bare(columns[start + offset]?.label ?? ''),
    ).length;

    return same > 0 && same >= Math.min(2, cells.length);
}

/** Options plus the codes already stored in the rows (e.g. a machine no longer active). */
export function withStored(
    options: SheetOption[],
    stored: (string | null)[],
): SheetOption[] {
    const extra = [...new Set(stored)].filter(
        (value): value is string =>
            !!value && !options.some((option) => option.value === value),
    );

    return [...options, ...extra.map((value) => ({ value, label: value }))];
}

/** A person's name as compared: without a note in brackets, e.g. "ANDI (Leader Shift)". */
const bareName = (text: string): string =>
    bare(text.replace(/\([^)]*\)/g, ' '));

export type PlacedRows = {
    cells: { row: number; col: string; value: string }[];
    /** How many people of the sheet got values. */
    placed: number;
    /** Names in the block that are not in the sheet. */
    unknown: string[];
};

/**
 * A block copied from Excel laid over a sheet of people by their names, so the
 * order of the Excel does not matter. With its heading row copied along, the
 * columns are found by their headings too; without it they follow the sheet's
 * own order from the name column. An empty cell never clears what the sheet
 * holds. Null when no name of the sheet is in the block.
 */
export function placeByName(
    matrix: string[][],
    columns: SheetColumn[],
    nameKey: string,
    people: { row: number; name: string }[],
): PlacedRows | null {
    const rowOf = new Map(people.map((p) => [bareName(p.name), p.row]));
    const width = Math.max(...matrix.map((cells) => cells.length));
    const hits = Array.from(
        { length: width },
        (_, at) =>
            matrix.filter((cells) => rowOf.has(bareName(cells[at] ?? '')))
                .length,
    );
    const nameAt = hits.indexOf(Math.max(...hits));

    if (hits[nameAt] === 0) {
        return null;
    }

    const first = matrix.findIndex((cells) =>
        rowOf.has(bareName(cells[nameAt] ?? '')),
    );
    const headed = new Map<number, SheetColumn>();
    const headings = new Set<number>();
    // A heading may take two rows (NOMOR BPJS above KPJ and KODE_TK).
    matrix.slice(0, first).forEach((cells, index) =>
        cells.forEach((cell, at) => {
            const column = columns.find((item) =>
                [item.label, ...(item.aliases ?? [])].some(
                    (label) => bare(cell) !== '' && bare(label) === bare(cell),
                ),
            );

            if (column) {
                headed.set(at, column);
                headings.add(index);
            }
        }),
    );
    const nameColumn = columns.findIndex((column) => column.key === nameKey);
    const columnAt = (at: number): SheetColumn | undefined =>
        [...headed.keys()].some((key) => key !== nameAt)
            ? headed.get(at)
            : columns[nameColumn + at - nameAt];

    const cells: PlacedRows['cells'] = [];
    const placed = new Set<number>();
    const unknown: string[] = [];

    matrix.forEach((line, index) => {
        const name = (line[nameAt] ?? '').trim();
        const row = rowOf.get(bareName(name));

        if (row === undefined) {
            if (!headings.has(index) && bareName(name) !== '') {
                unknown.push(name);
            }

            return;
        }

        line.forEach((raw, at) => {
            const column = at === nameAt ? undefined : columnAt(at);
            const value =
                column && !column.readOnly ? sheetValue(column, raw) : null;

            if (column && value !== null) {
                cells.push({ row, col: column.key, value });
                placed.add(row);
            }
        });
    });

    return { cells, placed: placed.size, unknown };
}
