/**
 * "Salin ke Excel" (user, 2026-12-11): copies on-screen tables to the
 * clipboard as an HTML table (merged headers, borders, header fills, bold)
 * plus a tab-separated plain-text copy, so pasting into Excel keeps the same
 * layout as the page. Inputs and selects are copied as their typed value.
 */

import {
    excelNumberText,
    readSheetNumber,
    typedNumber,
} from '@/lib/sheet-number';

/** Light-theme fills of the logsheet header classes (dark mode keeps the printed colours). */
const FILL_BY_CLASS: [RegExp, string][] = [
    [/(^|\s)bg-yellow-400(\s|$)/, '#facc15'],
    [/(^|\s)bg-yellow-300(\s|$)/, '#fde047'],
    [/(^|\s)bg-yellow-200(\s|$)/, '#fef08a'],
    [/(^|\s)bg-yellow-100(\s|$)/, '#fef9c3'],
    [/(^|\s)bg-secondary(\s|$)/, '#f1f5f9'],
];

const escapeHtml = (text: string): string =>
    text
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;');

/** The text a cell shows: typed values for form controls, skipping hidden bits. */
export function cellText(cell: Element): string {
    const clone = cell.cloneNode(true) as Element;
    const originals = cell.querySelectorAll('input, textarea, select');

    clone
        .querySelectorAll('input, textarea, select')
        .forEach((control, index) => {
            const original = originals[index] as
                | HTMLInputElement
                | HTMLTextAreaElement
                | HTMLSelectElement
                | undefined;
            let value = '';

            if (original instanceof HTMLSelectElement) {
                // Radix's hidden copy of a dropdown: its button already shows the choice.
                value =
                    original.getAttribute('aria-hidden') === 'true'
                        ? ''
                        : (original.selectedOptions[0]?.text ?? '');
            } else if (
                original instanceof HTMLInputElement &&
                (original.type === 'checkbox' || original.type === 'radio')
            ) {
                value = original.checked ? '✓' : '';
            } else if (original) {
                value = original.value;
            }

            control.replaceWith(document.createTextNode(value));
        });
    // A dropdown without a choice shows a hint ("Pilih unit…"), not a value.
    clone
        .querySelectorAll('[data-slot="select-trigger"][data-placeholder]')
        .forEach((trigger) => trigger.remove());
    clone.querySelectorAll('button[role="checkbox"]').forEach((box) => {
        box.replaceWith(
            document.createTextNode(
                box.getAttribute('aria-checked') === 'true' ? '✓' : '',
            ),
        );
    });
    clone
        .querySelectorAll(
            '.sr-only, [aria-hidden="true"], [data-copy-skip], svg',
        )
        .forEach((node) => node.remove());

    return (clone.textContent ?? '').replace(/\s+/g, ' ').trim();
}

/** A field that holds a number: its "." or "," is always the decimal separator. */
export const isNumberField = (control: Element): boolean =>
    control instanceof HTMLInputElement &&
    (control.type === 'number' ||
        control.inputMode === 'decimal' ||
        control.inputMode === 'numeric');

/** Texts Excel would turn into something else: 0812, 1-2, 26.881 of a name, =A1. */
const EXCEL_WOULD_CHANGE = /^(0\d+|\d{1,4}[-/.]\d{1,4}|\d{16,}|[=+@].*|-\D.*)$/;

/** A figure as the pages write it: 8.713 or 30.207,64. "1.10" is a number of a list, "0812" a code. */
const SHOWN_FIGURE =
    /^(?!0\d)(-?|(?=\(.*\)$)\()(\d{1,3}(\.\d{3})+|\d{1,15})(,\d+)?\)?$/;

export type CellCopy = {
    text: string;
    /** The plain number behind the text ("8713.27"). */
    number: string | null;
    /** A text Excel has to leave as it is. */
    literal: boolean;
};

/**
 * What a cell gives to Excel. A number goes as "8713,27" with its plain value
 * beside it (x:num): without it Excel with Indonesian settings keeps "8713.27"
 * as text and reads "123.456" as 123456.
 */
export function cellCopy(cell: HTMLTableCellElement): CellCopy {
    const text = cellText(cell);
    const control = cell.querySelector('input, textarea, select');

    if (
        control instanceof HTMLInputElement &&
        isNumberField(control) &&
        control.value.trim() === text
    ) {
        const number = typedNumber(text);

        return {
            text: number === null ? text : excelNumberText(number),
            number,
            literal: false,
        };
    }

    // A logsheet shows its readings as they are stored: in "8.713" the point is the decimal separator.
    const reading =
        control === null &&
        cell.closest('tbody') !== null &&
        cell.closest('table[data-logsheet-copy]') !== null &&
        /^-?(0|[1-9]\d*)(\.\d+)?$/.test(text)
            ? typedNumber(text)
            : null;

    if (reading !== null) {
        return {
            text: excelNumberText(reading),
            number: reading,
            literal: false,
        };
    }

    // A field that keeps the figure as it was typed, or a figure on the page; a heading is a name.
    const isFigure =
        control === null
            ? cell.closest('thead') === null && SHOWN_FIGURE.test(text)
            : (control as HTMLElement).dataset.sheetNumber === 'text';
    const number = (isFigure && readSheetNumber(text)) || null;

    return {
        text,
        number,
        literal: number === null && EXCEL_WOULD_CHANGE.test(text),
    };
}

/** The attribute of a <td> that gives Excel the plain number. */
export const excelNumberAttribute = ({ number }: CellCopy): string =>
    number === null ? '' : ` x:num="${number}"`;

/** The namespace Excel needs to read x:num. */
export const EXCEL_HTML_OPEN =
    '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="utf-8"></head><body>';

function cellStyle(cell: HTMLTableCellElement, literal: boolean): string {
    const computed = window.getComputedStyle(cell);
    const dark = document.documentElement.classList.contains('dark');
    const className = typeof cell.className === 'string' ? cell.className : '';
    const isHeader = cell.tagName === 'TH';
    let fill =
        FILL_BY_CLASS.find(([pattern]) => pattern.test(className))?.[1] ?? null;

    if (fill === null && !dark) {
        const background = computed.backgroundColor;
        fill =
            background &&
            background !== 'transparent' &&
            !/rgba\(.*,\s*0\)$/.test(background)
                ? background
                : null;
    }

    const bold = isHeader || Number(computed.fontWeight) >= 600;
    const color = !dark && computed.color ? computed.color : '#000000';
    const align =
        computed.textAlign === 'start' || computed.textAlign === 'left'
            ? 'left'
            : computed.textAlign === 'right' || computed.textAlign === 'end'
              ? 'right'
              : 'center';

    return [
        'border:0.5pt solid #000000',
        'padding:2px 4px',
        'vertical-align:middle',
        `text-align:${align}`,
        `color:${color}`,
        bold ? 'font-weight:700' : 'font-weight:400',
        fill ? `background:${fill}` : '',
        literal ? 'mso-number-format:\\@' : 'mso-number-format:General',
        'white-space:nowrap',
    ]
        .filter(Boolean)
        .join(';');
}

/** One table as Excel-friendly HTML (rowSpan/colSpan kept). */
export function tableHtml(table: HTMLTableElement): string {
    const rows = [...table.rows].map((row) => {
        const cells = [...row.cells]
            .filter((cell) => !cell.hasAttribute('data-copy-skip'))
            .map((cell) => {
                const tag = cell.tagName === 'TH' ? 'th' : 'td';
                const span = `${cell.colSpan > 1 ? ` colspan="${cell.colSpan}"` : ''}${cell.rowSpan > 1 ? ` rowspan="${cell.rowSpan}"` : ''}`;
                const copy = cellCopy(cell);

                return `<${tag}${span}${excelNumberAttribute(copy)} style="${cellStyle(cell, copy.literal)}">${escapeHtml(copy.text)}</${tag}>`;
            })
            .join('');

        return `<tr>${cells}</tr>`;
    });

    return `<table style="border-collapse:collapse;font-family:Calibri,Arial,sans-serif;font-size:10pt">${rows.join('')}</table>`;
}

/** One table as tab-separated text, merged cells spread over their grid. */
export function tableTsv(table: HTMLTableElement): string {
    const grid: string[][] = [];

    [...table.rows].forEach((row, rowIndex) => {
        grid[rowIndex] ??= [];
        let column = 0;

        [...row.cells]
            .filter((cell) => !cell.hasAttribute('data-copy-skip'))
            .forEach((cell) => {
                while (grid[rowIndex][column] !== undefined) {
                    column++;
                }

                const { text } = cellCopy(cell);

                for (let r = 0; r < Math.max(1, cell.rowSpan); r++) {
                    grid[rowIndex + r] ??= [];

                    for (let c = 0; c < Math.max(1, cell.colSpan); c++) {
                        grid[rowIndex + r][column + c] =
                            r === 0 && c === 0 ? text : '';
                    }
                }

                column += Math.max(1, cell.colSpan);
            });
    });

    return grid
        .map((cells) => Array.from(cells, (cell) => cell ?? '').join('\t'))
        .join('\n');
}

/** The name above one table of several, e.g. a lembar of the logsheet. */
const tableCaption = (table: HTMLTableElement): string =>
    table.dataset.logsheetCopy ?? '';

/**
 * Copy the tables (with optional caption lines above) to the clipboard.
 * Returns false when the browser blocks the clipboard.
 */
export async function copyTablesToClipboard(
    tables: HTMLTableElement[],
    captionLines: string[] = [],
): Promise<boolean> {
    if (tables.length === 0) {
        return false;
    }

    const captionHtml = (line: string) =>
        `<p style="margin:0;font-family:Calibri,Arial,sans-serif;font-size:10pt;font-weight:700">${escapeHtml(line)}</p>`;
    const html = `${EXCEL_HTML_OPEN}${captionLines.map(captionHtml).join('')}${tables
        .map(
            (table) =>
                `${tableCaption(table) ? captionHtml(tableCaption(table)) : ''}${tableHtml(table)}`,
        )
        .join('<br>')}</body></html>`;
    const text = [
        ...captionLines,
        ...(captionLines.length > 0 ? [''] : []),
        tables
            .map((table) =>
                [tableCaption(table), tableTsv(table)]
                    .filter(Boolean)
                    .join('\n'),
            )
            .join('\n\n'),
    ].join('\n');

    try {
        if (
            typeof ClipboardItem !== 'undefined' &&
            navigator.clipboard?.write
        ) {
            await navigator.clipboard.write([
                new ClipboardItem({
                    'text/html': new Blob([html], { type: 'text/html' }),
                    'text/plain': new Blob([text], { type: 'text/plain' }),
                }),
            ]);

            return true;
        }
    } catch {
        // Fall through to the legacy copy below.
    }

    return legacyCopy(html, text);
}

/** execCommand fallback (older browsers / insecure origins). */
function legacyCopy(html: string, text: string): boolean {
    const onCopy = (event: ClipboardEvent) => {
        event.clipboardData?.setData('text/html', html);
        event.clipboardData?.setData('text/plain', text);
        event.preventDefault();
    };

    document.addEventListener('copy', onCopy);

    try {
        return document.execCommand('copy');
    } catch {
        return false;
    } finally {
        document.removeEventListener('copy', onCopy);
    }
}
