/**
 * Numbers on their way between Excel and the app (user, 2026-12-29: a pasted
 * block must hold the same figures as the Excel). Excel gives the text it
 * shows, "8.713" or "30.207,64" with Indonesian settings, while the fields of
 * the app hold "8713" and "30207.64"; a field that takes two decimals even
 * refuses "8.713". Excel in turn reads "8713.27" as text and "123.456" as
 * 123456. No React and no DOM here.
 */

/** How the copied sheet writes numbers: `id` 1.234,5 or `en` 1,234.5. */
export type NumberStyle = 'id' | 'en';

/** The figure without spaces, Rp and %, brackets as a minus; null when it holds anything else. */
function figureOf(raw: string): { sign: string; figure: string } | null {
    let text = raw
        .replace(/\s/g, '')
        .replace(/[−–—]/g, '-')
        .replace(/^(-?)Rp\.?/i, '$1')
        .replace(/%$/, '');
    let sign = '';

    if (/^\(.+\)$/.test(text)) {
        sign = '-';
        text = text.slice(1, -1);
    }

    if (/^[-+]./.test(text)) {
        sign = text[0] === '-' ? '-' : sign;
        text = text.slice(1);
    } else if (/.-$/.test(text)) {
        sign = '-';
        text = text.slice(0, -1);
    }

    return /^(-?|\d[\d.,]*|[.,]\d+)$/.test(text)
        ? { sign, figure: text }
        : null;
}

const count = (text: string, char: string): number =>
    text.split(char).length - 1;

/**
 * The decimal separator of a figure: a character, `null` when it has none, or
 * `undefined` when only the style of the sheet tells ("8.713").
 */
function decimalOf(figure: string): '.' | ',' | null | undefined {
    const dots = count(figure, '.');
    const commas = count(figure, ',');

    if (dots > 0 && commas > 0) {
        return figure.lastIndexOf('.') > figure.lastIndexOf(',') ? '.' : ',';
    }

    if (dots + commas !== 1) {
        return null;
    }

    const separator = dots === 1 ? '.' : ',';
    const [whole, rest] = figure.split(separator);

    return rest.length === 3 && /^[1-9]\d{0,2}$/.test(whole)
        ? undefined
        : separator;
}

/**
 * How the numbers of a copied block are written, from the figures that can be
 * read in one way only; Indonesian when none or both ways are found.
 */
export function numberStyleOf(cells: string[]): NumberStyle {
    const found = new Set<NumberStyle>();

    for (const cell of cells) {
        const figure = figureOf(cell)?.figure ?? '';
        const decimal = decimalOf(figure);

        if (decimal) {
            found.add(decimal === ',' ? 'id' : 'en');
        } else if (decimal === null && /[.,]/.test(figure)) {
            // Two or more groups: 1.234.567 or 1,234,567.
            found.add(figure.includes('.') ? 'id' : 'en');
        }
    }

    return found.size === 1 && found.has('en') ? 'en' : 'id';
}

/**
 * A number as a sheet shows it, in the form a field holds ("8713.5"); '' for
 * an empty cell or a dash, null when it is not a number.
 */
export function readSheetNumber(
    raw: string,
    style: NumberStyle = 'id',
): string | null {
    const read = figureOf(raw);

    if (read === null) {
        const power = Number(raw.trim().replace(',', '.'));

        return /^-?\d+([.,]\d+)?e[-+]?\d+$/i.test(raw.trim()) &&
            Number.isFinite(power)
            ? String(power)
            : null;
    }

    const { sign, figure } = read;

    if (figure === '' || figure === '-') {
        return '';
    }

    const known = decimalOf(figure);
    const decimal = known === undefined ? (style === 'en' ? '.' : ',') : known;
    const at = decimal === null ? -1 : figure.lastIndexOf(decimal);
    const whole = at === -1 ? figure : figure.slice(0, at);
    const rest = at === -1 ? '' : figure.slice(at + 1);

    if (
        (!/^\d*$/.test(whole) &&
            !/^\d{1,3}((\.\d{3})+|(,\d{3})+)$/.test(whole)) ||
        (decimal !== null && whole.includes(decimal))
    ) {
        // Not a number: 01.12.2026, 1.2.3
        return null;
    }

    const digits = whole.replace(/\D/g, '').replace(/^0+(?=\d)/, '') || '0';
    const decimals = rest.replace(/0+$/, '');
    const value = decimals === '' ? digits : `${digits}.${decimals}`;

    return sign === '-' && Number(value) !== 0 ? `-${value}` : value;
}

/** What a number field of the app holds ("8713.27", "8713,27") as a plain number; null when it is empty or no number. */
export function typedNumber(value: string): string | null {
    const text = value.trim();
    const plain = text.includes(',')
        ? text.replace(/\./g, '').replace(',', '.')
        : text;

    return plain !== '' && Number.isFinite(Number(plain)) ? plain : null;
}

/** A plain number as Excel with Indonesian settings reads it: "8713,27". */
export const excelNumberText = (plain: string): string =>
    plain.replace('.', ',');

/** How many decimals a plain number has. */
export const decimalsOf = (plain: string): number =>
    plain.split('.')[1]?.length ?? 0;

/** A plain number with at most this many decimals, a half rounded up as Excel does (0.245 → 0.25). */
export const roundedTo = (plain: string, decimals: number): string => {
    const size = Math.abs(Number(plain));
    const rounded = Number(
        `${Math.round(Number(`${size}e${decimals}`))}e-${decimals}`,
    );

    return Number.isFinite(rounded)
        ? String(Number(plain) < 0 && rounded !== 0 ? -rounded : rounded)
        : plain;
};
