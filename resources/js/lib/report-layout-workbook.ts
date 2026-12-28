import ExcelJS from 'exceljs';
import contentCss from 'tinymce/skins/content/default/content.min.css?inline';
import { downloadWorkbook } from '@/lib/jadwal-excel';
import { reportBlocks, sheetName, tabColor } from '@/lib/report-book';
import type { ReportBlock } from '@/lib/report-book';

/**
 * Excel of a laporan laid out exactly like its PDF (user, 2026-11-26: "format
 * excel harus sama persis layoutnya dengan format pdf"). The report document —
 * the HTML the PDF is printed from, with its own styles — is laid out in a
 * hidden page at the PDF's paper width; every table cell, text line, logo and
 * chart is then measured and placed on the sheet at the same position: the
 * column / row edges are the edges of what is drawn, so a cell keeps its width,
 * height, merges, borders, fill, font size, bold, colour and alignment. One
 * sheet per lembar (Sampul, then each section — see reportBlocks), each with its
 * own tab colour, A4 with the lembar's own orientation, fitted to the page width.
 *
 * What keeps it the same as the PDF (user, 2026-12-21):
 * - the PDF font is DejaVu Sans, which PCs do not have; Verdana (Windows / Office
 *   / Mac) has the same proportions, so the page is measured and written in it;
 * - the cover is artwork with text over it, which cells cannot show: it is drawn
 *   as one picture;
 * - a text that fits one line in the PDF never wraps in its cell (it shrinks);
 * - lines thinner than a row or column are drawn as cell borders.
 */

/** The printable width of A4 at 96 dpi (10 mm margins): portrait / landscape. */
const PORTRAIT_PX = 718;
const LANDSCAPE_PX = 1047;
const COVER_PX = 794;
const COVER_HEIGHT_PX = 1123;
/** The height A4 leaves for a lembar of that width. */
const PORTRAIT_PAGE_PX = 1035;
const LANDSCAPE_PAGE_PX = 702;
/** Edges closer than this (px) are one column / row edge. */
const SNAP_PX = 2.5;
/** A filled box thinner than this (px) is a line, not a cell. */
const LINE_PX = 4;
/** Excel rows end at 409 pt; taller gaps are split. */
const MAX_ROW_PX = 500;
const FONT = 'Verdana';
const MIN_FONT_PT = 3;

/** The Excel font of a CSS font-family: the one it was measured in. */
function excelFont(family: string): string {
    const first = family.split(',')[0].replace(/["']/g, '').trim();

    if (/courier|monospace/i.test(first)) {
        return 'Courier New';
    }

    if (/^(arial|helvetica)/i.test(first)) {
        return 'Arial';
    }

    return /^times/i.test(first) ? 'Times New Roman' : FONT;
}
/** Room Excel keeps left and right of a text, together. */
const CELL_PADDING_PX = 8;
const PX_TO_PT = 0.75;

type Rect = { left: number; top: number; right: number; bottom: number };

type Side = { style: ExcelJS.BorderStyle; color: string } | null;

type Decoration = {
    rect: Rect;
    fill: string | null;
    top: Side;
    right: Side;
    bottom: Side;
    left: Side;
};

type TextRun = {
    text: string;
    bold: boolean;
    italic: boolean;
    underline: boolean;
    size: number;
    font: string;
    color: string;
};

type TextBox = {
    rect: Rect;
    text: string;
    /** Parts with their own colour / weight (a name with its badges); null = one style. */
    runs: TextRun[] | null;
    /** More than one line as drawn: the cell may wrap. */
    multiline: boolean;
    /** The sheet a Daftar Isi entry points at. */
    link: string | null;
    bold: boolean;
    italic: boolean;
    underline: boolean;
    size: number;
    font: string;
    color: string;
    align: 'left' | 'center' | 'right' | 'justify';
    valign: 'top' | 'middle' | 'bottom';
};

type Picture = { rect: Rect; dataUrl: string };

type Layout = {
    width: number;
    height: number;
    decorations: Decoration[];
    texts: TextBox[];
    pictures: Picture[];
    /** Tops of the parts that start a new printed page. */
    breaks: number[];
    /** The header rows of the tables. */
    heads: Rect[];
};

const SKIP_TAGS = new Set(['STYLE', 'SCRIPT', 'NOSCRIPT', 'TEMPLATE', 'HEAD']);
const PICTURE_TAGS = new Set(['IMG', 'SVG', 'CANVAS']);

/** "rgb(1, 2, 3)" / "rgba(…, a)" → "RRGGBB" over white; null when transparent. */
function hexColor(value: string): string | null {
    const match = value.match(/rgba?\(([^)]+)\)/);

    if (!match) {
        return null;
    }

    const [r, g, b, a = 1] = match[1]
        .split(/[\s,/]+/)
        .filter(Boolean)
        .map(Number);

    if (a <= 0.05) {
        return null;
    }

    const blend = (channel: number) =>
        Math.round(channel * a + 255 * (1 - a))
            .toString(16)
            .padStart(2, '0');

    return `${blend(r)}${blend(g)}${blend(b)}`.toUpperCase();
}

function side(style: CSSStyleDeclaration, name: string): Side {
    const width = parseFloat(style.getPropertyValue(`border-${name}-width`));
    const line = style.getPropertyValue(`border-${name}-style`);
    const color = hexColor(style.getPropertyValue(`border-${name}-color`));

    if (!width || line === 'none' || line === 'hidden' || !color) {
        return null;
    }

    const excelStyle: ExcelJS.BorderStyle =
        line === 'double'
            ? 'double'
            : line === 'dashed'
              ? 'dashed'
              : line === 'dotted'
                ? 'dotted'
                : width >= 2.5
                  ? 'thick'
                  : width >= 1.5
                    ? 'medium'
                    : 'thin';

    return { style: excelStyle, color };
}

/** The document's styles as the hidden page (and the cover picture) uses them. */
function pageStyles(contentStyles: string): string {
    return `${contentCss}
        @font-face { font-family: 'DejaVu Sans'; src: local('Verdana'), local('DejaVu Sans'); }
        @font-face { font-family: 'DejaVu Sans'; font-weight: bold; src: local('Verdana Bold'), local('Verdana-Bold'), local('DejaVu Sans Bold'); }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 12px; color: #000; margin: 0; background: #fff; }
        table { border-collapse: collapse; }
        ${contentStyles.replace(/<\/?style[^>]*>/gi, '')}
        /* On a sheet the ribbon of the kop starts in the first column, not left of it. */
        .kop-pita { margin-top: 0 !important; }
        .kop-pita-gambar { margin-left: 0 !important; }
        .op-cover, .har-cover, .k3-cover, .pc-cover { margin: 0; width: 210mm; height: 297mm; }`;
}

/** Lay the report out in a hidden page with the document's styles. */
async function mountReport(
    html: string,
    contentStyles: string,
): Promise<{ frame: HTMLIFrameElement; root: HTMLElement }> {
    const frame = document.createElement('iframe');
    frame.setAttribute('aria-hidden', 'true');
    frame.setAttribute('sandbox', 'allow-same-origin');
    frame.style.cssText =
        'position:fixed;left:-30000px;top:0;width:1400px;height:900px;opacity:0;pointer-events:none;border:0;';
    frame.srcdoc = `<!doctype html><html><head><meta charset="utf-8"><style>${pageStyles(contentStyles)}</style></head><body><div id="__report">${html}</div></body></html>`;

    await new Promise<void>((resolve) => {
        frame.addEventListener('load', () => resolve(), { once: true });
        document.body.appendChild(frame);
    });

    const doc = frame.contentDocument as Document;
    await Promise.all(
        Array.from(doc.images).map((image) =>
            image.complete
                ? Promise.resolve()
                : new Promise<void>((resolve) => {
                      image.addEventListener('load', () => resolve(), {
                          once: true,
                      });
                      image.addEventListener('error', () => resolve(), {
                          once: true,
                      });
                  }),
        ),
    );
    await doc.fonts?.ready;

    return { frame, root: doc.getElementById('__report') as HTMLElement };
}

const isLandscape = (element: Element): boolean =>
    Array.from(element.classList).some((name) => /landscape/.test(name)) ||
    element.querySelector('[class*="landscape"]') !== null;

/** An `<img>` / `<svg>` / `<canvas>` as a PNG data URL (null when it cannot be read). */
async function pictureUrl(
    element: Element,
    width: number,
    height: number,
): Promise<string | null> {
    const scale = 2;
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(width * scale));
    canvas.height = Math.max(1, Math.round(height * scale));
    const context = canvas.getContext('2d');

    if (!context) {
        return null;
    }

    try {
        let source: CanvasImageSource;

        if (element.tagName.toUpperCase() === 'SVG') {
            const markup = new XMLSerializer().serializeToString(element);
            const image = new Image();
            image.src = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(
                markup.includes('xmlns=')
                    ? markup
                    : markup.replace(
                          '<svg',
                          '<svg xmlns="http://www.w3.org/2000/svg"',
                      ),
            )}`;
            await image.decode();
            source = image;
        } else {
            source = element as unknown as CanvasImageSource;
        }

        context.drawImage(source, 0, 0, canvas.width, canvas.height);

        return canvas.toDataURL('image/png');
    } catch {
        return null;
    }
}

/** A cover drawn as one picture (its artwork lies behind the text); null when the browser cannot. */
async function coverPicture(
    cover: Element,
    contentStyles: string,
): Promise<string | null> {
    const copy = cover.cloneNode(true) as HTMLElement;
    const originals = Array.from(cover.querySelectorAll('img'));
    const urls = await Promise.all(
        originals.map((image) => {
            const box = image.getBoundingClientRect();

            return pictureUrl(image, box.width, box.height);
        }),
    );

    if (urls.includes(null)) {
        return null;
    }

    copy.querySelectorAll('img').forEach((image, index) => {
        image.src = urls[index] as string;
    });

    const page = document.createElement('div');
    page.setAttribute('xmlns', 'http://www.w3.org/1999/xhtml');
    page.style.cssText = `width:${COVER_PX}px;height:${COVER_HEIGHT_PX}px;overflow:hidden;background:#fff;color:#000;font-family:'DejaVu Sans',Arial,sans-serif;font-size:12px;`;
    const style = document.createElement('style');
    style.textContent = pageStyles(contentStyles);
    page.append(style, copy);

    try {
        const picture = new Image();
        picture.src = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(
            `<svg xmlns="http://www.w3.org/2000/svg" width="${COVER_PX}" height="${COVER_HEIGHT_PX}"><foreignObject width="100%" height="100%">${new XMLSerializer().serializeToString(page)}</foreignObject></svg>`,
        )}`;
        await picture.decode();
        const canvas = document.createElement('canvas');
        canvas.width = COVER_PX * 2;
        canvas.height = COVER_HEIGHT_PX * 2;
        canvas
            .getContext('2d')
            ?.drawImage(picture, 0, 0, canvas.width, canvas.height);

        return canvas.toDataURL('image/png');
    } catch {
        return null;
    }
}

/** Everything drawn in one lembar, in px relative to its top-left corner. */
async function measure(
    block: Element,
    sheetOf: (link: HTMLAnchorElement) => string | null,
): Promise<Layout> {
    const win = block.ownerDocument.defaultView as Window;
    const origin = block.getBoundingClientRect();
    const rectOf = (rect: DOMRect): Rect => ({
        left: rect.left - origin.left,
        top: rect.top - origin.top,
        right: rect.right - origin.left,
        bottom: rect.bottom - origin.top,
    });
    const layout: Layout = {
        width: origin.width,
        height: origin.height,
        decorations: [],
        texts: [],
        pictures: [],
        breaks: [],
        heads: [],
    };
    const styles = new Map<Element, CSSStyleDeclaration>();
    const styleOf = (element: Element) => {
        let style = styles.get(element);

        if (!style) {
            style = win.getComputedStyle(element);
            styles.set(element, style);
        }

        return style;
    };
    const hidden = (element: Element) => {
        const style = styleOf(element);

        return (
            style.display === 'none' ||
            style.visibility === 'hidden' ||
            hasPageBreak(element)
        );
    };
    // Elements holding block content (tables, divs, pictures) somewhere inside.
    const holdsBlocks = new Map<Element, boolean>();
    const isBlocky = (element: Element): boolean => {
        const tag = element.tagName.toUpperCase();

        if (PICTURE_TAGS.has(tag) || tag === 'TABLE') {
            return true;
        }

        const display = styleOf(element).display;

        return display !== 'inline' && display !== 'contents' && tag !== 'BR';
    };
    const containsBlocks = (element: Element): boolean => {
        const known = holdsBlocks.get(element);

        if (known !== undefined) {
            return known;
        }

        const result = Array.from(element.children).some(
            (child) =>
                !SKIP_TAGS.has(child.tagName.toUpperCase()) &&
                !hidden(child) &&
                (isBlocky(child) || containsBlocks(child)),
        );
        holdsBlocks.set(element, result);

        return result;
    };
    const pending: Promise<void>[] = [];

    const textRun = (text: string, style: CSSStyleDeclaration): TextRun => ({
        text,
        bold: Number(style.fontWeight) >= 600 || style.fontWeight === 'bold',
        italic: style.fontStyle === 'italic',
        underline: style.textDecorationLine.includes('underline'),
        size: Math.max(
            MIN_FONT_PT,
            Math.round(parseFloat(style.fontSize) * PX_TO_PT * 2) / 2,
        ),
        font: excelFont(style.fontFamily),
        color: hexColor(style.color) ?? '000000',
    });

    /** The text of `nodes` in runs of one style each, white space as drawn. */
    const textRuns = (nodes: Node[]): TextRun[] => {
        const runs: TextRun[] = [];
        const add = (text: string, element: Element) => {
            const last = runs.at(-1);
            const atLineStart = !last || /\s$/.test(last.text);
            const value = atLineStart ? text.replace(/^ +/, '') : text;

            if (value === '') {
                return;
            }

            const run = textRun(value, styleOf(element));

            // An underline set on a parent is drawn under its inline children too.
            for (
                let parent = element.parentElement;
                !run.underline &&
                parent &&
                styleOf(element).display === 'inline';
                parent =
                    styleOf(parent).display === 'inline'
                        ? parent.parentElement
                        : null
            ) {
                run.underline =
                    styleOf(parent).textDecorationLine.includes('underline');
            }

            if (
                last &&
                (value.trim() === '' ||
                    (last.bold === run.bold &&
                        last.italic === run.italic &&
                        last.underline === run.underline &&
                        last.size === run.size &&
                        last.font === run.font &&
                        last.color === run.color))
            ) {
                last.text += value;
            } else {
                runs.push(run);
            }
        };
        const visit = (node: Node) => {
            if (node.nodeType === 3) {
                const parent = node.parentElement as Element;
                const text = (node.textContent ?? '').replace(/\s+/g, ' ');
                add(
                    styleOf(parent).textTransform === 'uppercase'
                        ? text.toUpperCase()
                        : text,
                    parent,
                );
            } else if (node.nodeType === 1) {
                const element = node as Element;
                const tag = element.tagName.toUpperCase();

                if (tag === 'BR') {
                    const last = runs.at(-1);

                    if (last) {
                        last.text = `${last.text.replace(/ +$/, '')}\n`;
                    }
                } else if (!SKIP_TAGS.has(tag) && !hidden(element)) {
                    element.childNodes.forEach(visit);
                }
            }
        };
        nodes.forEach(visit);

        while (runs.length > 0) {
            const last = runs[runs.length - 1];
            last.text = last.text.replace(/\s+$/, '');

            if (last.text !== '') {
                break;
            }

            runs.pop();
        }

        return runs;
    };

    /** How `range` is drawn: the number of lines and the width of the widest. */
    const drawnLines = (range: Range): { count: number; widest: number } => {
        const lines: {
            top: number;
            bottom: number;
            left: number;
            right: number;
        }[] = [];

        for (const rect of Array.from(range.getClientRects())) {
            if (rect.width <= 0.5 || rect.height <= 0.5) {
                continue;
            }

            const line = lines.find(
                (known) =>
                    rect.top < known.bottom - 1 && rect.bottom > known.top + 1,
            );

            if (line) {
                line.left = Math.min(line.left, rect.left);
                line.right = Math.max(line.right, rect.right);
            } else {
                lines.push({
                    top: rect.top,
                    bottom: rect.bottom,
                    left: rect.left,
                    right: rect.right,
                });
            }
        }

        return {
            count: lines.length,
            widest: Math.max(0, ...lines.map((line) => line.right - line.left)),
        };
    };

    const textBox = (
        rect: Rect,
        nodes: Node[],
        style: CSSStyleDeclaration,
        prefix = '',
    ) => {
        const runs = textRuns(nodes);

        if (runs.length === 0 || rect.right - rect.left < 1) {
            return;
        }

        runs[0].text = prefix + runs[0].text;
        const range = block.ownerDocument.createRange();
        range.setStartBefore(nodes[0]);
        range.setEndAfter(nodes[nodes.length - 1]);
        const holder = nodes[0].parentElement as Element;
        const link =
            nodes.length === 1 && (nodes[0] as Element).tagName === 'A'
                ? (nodes[0] as HTMLAnchorElement)
                : holder.querySelector<HTMLAnchorElement>('a[href^="#"]');
        const drawn = drawnLines(range);
        const multiline =
            drawn.count > 1 || runs.some((run) => run.text.includes('\n'));
        const room = rect.right - rect.left - CELL_PADDING_PX;

        if (multiline && drawn.widest > room) {
            // Excel keeps some room beside the text: a little smaller, so it breaks at the same words.
            runs.forEach((run) => {
                run.size = Math.max(
                    MIN_FONT_PT,
                    Math.floor(
                        ((run.size * Math.max(room, 1)) / drawn.widest) * 4,
                    ) / 4,
                );
            });
        }

        const align = style.textAlign;
        const valign = style.verticalAlign;
        layout.texts.push({
            ...runs[0],
            rect,
            text: runs.map((run) => run.text).join(''),
            runs: runs.length > 1 ? runs : null,
            multiline,
            link: link ? sheetOf(link) : null,
            align:
                align === 'center' || align === '-webkit-center'
                    ? 'center'
                    : align === 'right' || align === 'end'
                      ? 'right'
                      : align === 'justify'
                        ? 'justify'
                        : 'left',
            valign:
                valign === 'top'
                    ? 'top'
                    : valign === 'bottom'
                      ? 'bottom'
                      : 'middle',
        });
    };

    const listPrefix = (element: Element): string => {
        if (element.tagName.toUpperCase() !== 'LI') {
            return '';
        }

        const list = element.parentElement;

        if (styleOf(element).listStyleType === 'none') {
            return '';
        }

        if (list?.tagName.toUpperCase() === 'OL') {
            return `${Array.from(list.children).indexOf(element) + 1}. `;
        }

        return '• ';
    };

    const walk = (element: Element) => {
        const tag = element.tagName.toUpperCase();

        if (SKIP_TAGS.has(tag) || hidden(element)) {
            return;
        }

        const style = styleOf(element);
        const rect = rectOf(element.getBoundingClientRect());

        if (PICTURE_TAGS.has(tag)) {
            const width = rect.right - rect.left;
            const height = rect.bottom - rect.top;

            if (width >= 2 && height >= 2) {
                pending.push(
                    pictureUrl(element, width, height).then((dataUrl) => {
                        if (dataUrl) {
                            layout.pictures.push({ rect, dataUrl });
                        }
                    }),
                );
            }

            return;
        }

        const decoration: Decoration = {
            rect,
            fill: hexColor(style.backgroundColor),
            top: side(style, 'top'),
            right: side(style, 'right'),
            bottom: side(style, 'bottom'),
            left: side(style, 'left'),
        };

        if (/page|always/.test(style.breakBefore) && rect.top > 1) {
            layout.breaks.push(rect.top);
        }

        if (tag === 'THEAD') {
            layout.heads.push(rect);
        }

        if (
            decoration.fill ||
            decoration.top ||
            decoration.right ||
            decoration.bottom ||
            decoration.left
        ) {
            layout.decorations.push(decoration);
        }

        if (!containsBlocks(element)) {
            if (element.childNodes.length > 0) {
                textBox(
                    rect,
                    Array.from(element.childNodes),
                    style,
                    listPrefix(element),
                );
            }

            return;
        }

        // Mixed content: runs of inline text between the blocks are their own lines.
        let run: Node[] = [];
        const flush = () => {
            if (run.length === 0) {
                return;
            }

            const range = element.ownerDocument.createRange();
            range.setStartBefore(run[0]);
            range.setEndAfter(run[run.length - 1]);
            const only = run.length === 1 && run[0].nodeType === 1;
            const box = rectOf(range.getBoundingClientRect());
            const alone = Array.from(element.children).every((child) => {
                if (
                    run.includes(child) ||
                    SKIP_TAGS.has(child.tagName.toUpperCase()) ||
                    hidden(child)
                ) {
                    return true;
                }

                const other = rectOf(child.getBoundingClientRect());

                return (
                    other.bottom <= box.top + 2 || other.top >= box.bottom - 2
                );
            });

            // A line of its own has the whole width of its block (a shift code over its mark).
            if (alone && style.display !== 'inline') {
                box.left = rect.left + parseFloat(style.paddingLeft);
                box.right = rect.right - parseFloat(style.paddingRight);
            }

            textBox(
                box,
                run,
                // An inline part lines up with the text of its block.
                only && styleOf(run[0] as Element).display !== 'inline'
                    ? styleOf(run[0] as Element)
                    : style,
            );
            run = [];
        };

        element.childNodes.forEach((child) => {
            if (child.nodeType === 3) {
                run.push(child);

                return;
            }

            if (child.nodeType !== 1) {
                return;
            }

            const childElement = child as Element;

            if (
                SKIP_TAGS.has(childElement.tagName.toUpperCase()) ||
                hidden(childElement)
            ) {
                return;
            }

            if (isBlocky(childElement) || containsBlocks(childElement)) {
                flush();
                walk(childElement);
            } else {
                run.push(child);
            }
        });
        flush();
    };

    Array.from(block.children).forEach(walk);

    // Text directly in the block (rare) is kept as well.
    if (!containsBlocks(block) && block.childNodes.length > 0) {
        textBox(rectOf(origin), Array.from(block.childNodes), styleOf(block));
    }

    await Promise.all(pending);

    return layout;
}

const hasPageBreak = (element: Element): boolean =>
    element.classList.contains('page-break');

/** Sorted edges, those within SNAP_PX of each other made one. */
function edges(values: number[]): number[] {
    const sorted = values
        .filter((value) => Number.isFinite(value))
        .sort((a, b) => a - b);
    const result: number[] = [];

    for (const value of sorted) {
        if (
            result.length === 0 ||
            value - result[result.length - 1] > SNAP_PX
        ) {
            // Rows cannot be taller than Excel allows.
            for (
                let last = result.at(-1) ?? value;
                value - last > MAX_ROW_PX;
                last = result.at(-1) as number
            ) {
                result.push(last + MAX_ROW_PX);
            }

            result.push(value);
        }
    }

    return result;
}

/** Index of the edge nearest to `value`. */
function nearest(list: number[], value: number): number {
    let low = 0;
    let high = list.length - 1;

    while (low < high) {
        const middle = (low + high) >> 1;

        if (list[middle] < value) {
            low = middle + 1;
        } else {
            high = middle;
        }
    }

    if (low > 0 && value - list[low - 1] < list[low] - value) {
        return low - 1;
    }

    return low;
}

/** The stored width of a column of `px` pixels (7 px per character of the default font). */
const columnWidth = (px: number): number =>
    Math.max(0.1, Math.round((px / 7) * 100) / 100);

/** The cover as one full A4 page. */
function writeCover(
    workbook: ExcelJS.Workbook,
    dataUrl: string,
    name: string,
): void {
    const sheet = workbook.addWorksheet(name, {
        properties: {
            tabColor: { argb: tabColor(workbook.worksheets.length) },
        },
        views: [{ showGridLines: false }],
        pageSetup: {
            paperSize: 9,
            orientation: 'portrait',
            fitToPage: true,
            fitToWidth: 1,
            fitToHeight: 1,
            horizontalCentered: true,
            margins: {
                left: 0,
                right: 0,
                top: 0,
                bottom: 0,
                header: 0,
                footer: 0,
            },
        },
    });
    sheet.addImage(workbook.addImage({ base64: dataUrl, extension: 'png' }), {
        tl: { col: 0, row: 0 } as ExcelJS.Anchor,
        ext: { width: COVER_PX, height: COVER_HEIGHT_PX },
        editAs: 'absolute',
    });
}

function writeLayout(
    workbook: ExcelJS.Workbook,
    layout: Layout,
    name: string,
    landscape: boolean,
    imageIds: Map<string, number>,
): void {
    const pageHeight = landscape ? LANDSCAPE_PAGE_PX : PORTRAIT_PAGE_PX;
    const onePage =
        layout.breaks.length === 0 && layout.height <= pageHeight * 1.12;
    const sheet = workbook.addWorksheet(name, {
        properties: {
            tabColor: { argb: tabColor(workbook.worksheets.length) },
        },
        views: [{ showGridLines: false }],
        pageSetup: {
            paperSize: 9,
            orientation: landscape ? 'landscape' : 'portrait',
            fitToPage: true,
            fitToWidth: 1,
            fitToHeight: onePage ? 1 : 0,
            horizontalCentered: true,
            margins: {
                left: 0.4,
                right: 0.4,
                top: 0.4,
                bottom: 0.4,
                header: 0.2,
                footer: 0.2,
            },
        },
    });
    const boxes: Rect[] = [
        ...layout.texts.map((box) => box.rect),
        ...layout.decorations.map((box) => box.rect),
        ...layout.pictures.map((box) => box.rect),
    ];
    const xs = edges([
        0,
        layout.width,
        ...boxes.flatMap((rect) => [rect.left, rect.right]),
    ]);
    const ys = edges([0, ...boxes.flatMap((rect) => [rect.top, rect.bottom])]);
    const cellRange = (rect: Rect) => {
        const c1 = nearest(xs, rect.left);
        const r1 = nearest(ys, rect.top);

        return {
            r1,
            c1,
            r2: Math.max(r1, nearest(ys, rect.bottom) - 1),
            c2: Math.max(c1, nearest(xs, rect.right) - 1),
        };
    };

    for (let c = 0; c < xs.length - 1; c++) {
        sheet.getColumn(c + 1).width = columnWidth(xs[c + 1] - xs[c]);
    }

    for (let r = 0; r < ys.length - 1; r++) {
        sheet.getRow(r + 1).height = Math.max(
            1,
            Math.round((ys[r + 1] - ys[r]) * PX_TO_PT * 10) / 10,
        );
    }

    // Fills and borders, outer elements first so inner ones are drawn over them.
    const borders = new Map<string, Partial<ExcelJS.Borders>>();
    const borderAt = (r: number, c: number) => {
        const key = `${r}:${c}`;
        let border = borders.get(key);

        if (!border) {
            border = {};
            borders.set(key, border);
        }

        return border;
    };
    const line = (value: Side): Partial<ExcelJS.Border> | undefined =>
        value
            ? { style: value.style, color: { argb: `FF${value.color}` } }
            : undefined;

    const filled = new Set<string>();

    for (const decoration of layout.decorations) {
        const { r1, c1, r2, c2 } = cellRange(decoration.rect);
        const flat = decoration.rect.bottom - decoration.rect.top < LINE_PX;
        const slim = decoration.rect.right - decoration.rect.left < LINE_PX;

        if (decoration.fill && (flat || slim)) {
            // A drawn line (the red "no data" line, a divider): a border, not a filled cell.
            const drawn = line({ style: 'medium', color: decoration.fill });

            for (let r = r1; r <= (flat ? r1 : r2); r++) {
                for (let c = c1; c <= (slim ? c1 : c2); c++) {
                    borderAt(r, c)[flat ? 'top' : 'left'] = drawn;
                }
            }

            continue;
        }

        if (decoration.fill) {
            for (let r = r1; r <= r2; r++) {
                for (let c = c1; c <= c2; c++) {
                    // White only matters over a coloured box.
                    if (
                        decoration.fill === 'FFFFFF' &&
                        !filled.has(`${r}:${c}`)
                    ) {
                        continue;
                    }

                    filled.add(`${r}:${c}`);
                    sheet.getCell(r + 1, c + 1).fill = {
                        type: 'pattern',
                        pattern: 'solid',
                        fgColor: { argb: `FF${decoration.fill}` },
                    };
                }
            }
        }

        for (let c = c1; c <= c2; c++) {
            if (decoration.top) {
                borderAt(r1, c).top = line(decoration.top);
            }

            if (decoration.bottom) {
                borderAt(r2, c).bottom = line(decoration.bottom);
            }
        }

        for (let r = r1; r <= r2; r++) {
            if (decoration.left) {
                borderAt(r, c1).left = line(decoration.left);
            }

            if (decoration.right) {
                borderAt(r, c2).right = line(decoration.right);
            }
        }
    }

    borders.forEach((border, key) => {
        const [r, c] = key.split(':').map(Number);
        sheet.getCell(r + 1, c + 1).border = border;
    });

    // Text: each box in the cells it covers, merged when it spans several.
    const owner = new Set<string>();

    for (const box of layout.texts) {
        const { r1, c1, r2, c2 } = cellRange(box.rect);
        let free = true;

        for (let r = r1; r <= r2 && free; r++) {
            for (let c = c1; c <= c2; c++) {
                if (owner.has(`${r}:${c}`)) {
                    free = false;
                    break;
                }
            }
        }

        if (owner.has(`${r1}:${c1}`)) {
            continue;
        }

        const target = sheet.getCell(r1 + 1, c1 + 1);
        const font = (run: TextRun): Partial<ExcelJS.Font> => ({
            name: run.font,
            size: run.size,
            bold: run.bold,
            italic: run.italic,
            underline: run.underline,
            color: { argb: `FF${run.color}` },
        });
        // Plain whole numbers stay numbers, so they can be summed.
        const value =
            !box.runs && /^-?(0|[1-9]\d{0,14})$/.test(box.text)
                ? Number(box.text)
                : box.text;
        target.value = box.link
            ? {
                  text: box.text,
                  hyperlink: `#'${box.link.replace(/'/g, "''")}'!A1`,
              }
            : box.runs
              ? {
                    richText: box.runs.map((run) => ({
                        text: run.text,
                        font: font(run),
                    })),
                }
              : value;
        target.font = font(box);
        target.alignment = {
            horizontal: box.align,
            vertical: box.valign,
            wrapText: box.multiline,
            shrinkToFit: !box.multiline,
        };

        if (free && (r2 > r1 || c2 > c1)) {
            for (let r = r1; r <= r2; r++) {
                for (let c = c1; c <= c2; c++) {
                    owner.add(`${r}:${c}`);
                }
            }

            try {
                sheet.mergeCells(r1 + 1, c1 + 1, r2 + 1, c2 + 1);
                const style = { ...target.style };

                // ExcelJS gives merged cells one shared style object: each edge cell needs its own lines.
                for (let r = r1; r <= r2; r++) {
                    for (let c = c1; c <= c2; c++) {
                        const border = borders.get(`${r}:${c}`);
                        sheet.getCell(r + 1, c + 1).style = {
                            ...style,
                            border: border ?? {},
                        };
                    }
                }
            } catch {
                // An overlapping range from irregular markup: the text stays in its first cell.
            }
        } else {
            owner.add(`${r1}:${c1}`);
        }
    }

    for (const picture of layout.pictures) {
        const { r1, c1 } = cellRange(picture.rect);
        // The letterhead logos are on every sheet: one copy in the file.
        const imageId =
            imageIds.get(picture.dataUrl) ??
            workbook.addImage({ base64: picture.dataUrl, extension: 'png' });
        imageIds.set(picture.dataUrl, imageId);
        sheet.addImage(imageId, {
            tl: { col: c1, row: r1 } as ExcelJS.Anchor,
            ext: {
                width: picture.rect.right - picture.rect.left,
                height: picture.rect.bottom - picture.rect.top,
            },
            editAs: 'oneCell',
        });
    }

    for (const top of layout.breaks) {
        const row = nearest(ys, top);

        if (row > 0) {
            sheet.getRow(row).addPageBreak();
        }
    }

    // A table over several pages repeats its header, as the PDF does.
    if (!onePage && layout.heads.length === 1) {
        const { r1, r2 } = cellRange(layout.heads[0]);
        sheet.pageSetup.printTitlesRow = `${r1 + 1}:${r2 + 1}`;
    }
}

/**
 * The printed pages of one menu's PDF, each a lembar: split at every
 * `page-break` element and at blocks that always start or end a page
 * (`page-break-after: always`). Named by `data-sheet`, else by `name`.
 */
function printedPages(root: HTMLElement, name: string): ReportBlock[] {
    const view = root.ownerDocument.defaultView as Window;
    const pages: HTMLElement[][] = [[]];

    for (const node of Array.from(root.children) as HTMLElement[]) {
        if (SKIP_TAGS.has(node.tagName.toUpperCase())) {
            continue;
        }

        const style = view.getComputedStyle(node);
        const endsPage = /^(page|always)$/.test(style.breakAfter);

        if (/^(page|always)$/.test(style.breakBefore)) {
            pages.push([]);
        }

        // An empty element that only breaks the page is not content.
        if (!(
            endsPage &&
            node.childElementCount === 0 &&
            !node.textContent?.trim()
        )) {
            pages[pages.length - 1].push(node);
        }

        if (endsPage) {
            pages.push([]);
        }
    }

    const filled = pages.filter((nodes) => nodes.length > 0);

    return filled.map((nodes, index) => {
        const element = root.ownerDocument.createElement('div');
        nodes[0].before(element);
        element.append(...nodes);

        return {
            element,
            name:
                element.querySelector<HTMLElement>('[data-sheet]')?.dataset
                    .sheet ??
                (filled.length > 1
                    ? `${name.slice(0, 27)} ${index + 1}`
                    : name),
            isCover: false,
        };
    });
}

/**
 * Download one PDF page set — what a menu's PDF route answers to `?layout=1`
 * (App\Http\Middleware\ExportPdfLayout) — as an .xlsx laid out like it.
 */
export function downloadPageLayoutWorkbook(
    page: { html: string; styles: string; orientation: string },
    name: string,
    filename: string,
): Promise<void> {
    return writeLayoutWorkbook(page.html, page.styles, filename, {
        blocksOf: (root) => printedPages(root, name),
        landscape: page.orientation === 'landscape',
    });
}

/** Download the report document as an .xlsx laid out like its PDF. */
export function downloadReportLayoutWorkbook(
    html: string,
    contentStyles: string,
    filename: string,
): Promise<void> {
    return writeLayoutWorkbook(html, contentStyles, filename, {
        blocksOf: reportBlocks,
    });
}

async function writeLayoutWorkbook(
    html: string,
    contentStyles: string,
    filename: string,
    options: {
        blocksOf: (root: HTMLElement) => ReportBlock[];
        /** The paper of every sheet; without it each lembar has its own. */
        landscape?: boolean;
    },
): Promise<void> {
    const landscapeOf = (element: Element): boolean =>
        options.landscape ?? isLandscape(element);
    const mounted = await mountReport(html, contentStyles);

    try {
        const workbook = new ExcelJS.Workbook();
        workbook.creator = 'KIT-SIPP';
        workbook.created = new Date();
        const used = new Set<string>();
        const blocks = options.blocksOf(mounted.root);

        // Each lembar at its paper width, as the PDF prints it.
        blocks.forEach(({ element, isCover }) => {
            const target = element as HTMLElement;
            target.style.boxSizing = 'border-box';
            target.style.width = `${isCover ? COVER_PX : landscapeOf(element) ? LANDSCAPE_PX : PORTRAIT_PX}px`;
            target.style.margin = '0';
        });

        // Daftar Isi: the sheet number instead of the page number, linked to that sheet.
        const names = blocks.map((block) => sheetName(block.name, used));
        const targetOf = (link: HTMLAnchorElement): number => {
            const target = mounted.root.ownerDocument.getElementById(
                (link.getAttribute('href') ?? '').slice(1),
            );

            return target
                ? blocks.findIndex(({ element }) => element.contains(target))
                : -1;
        };
        const links = Array.from(
            mounted.root.querySelectorAll<HTMLAnchorElement>('a[href^="#"]'),
        );
        links.forEach((link) => {
            if (/^[\s.…]*$/.test(link.textContent ?? '')) {
                const index = targetOf(link);
                link.textContent = index < 0 ? '-' : String(index + 1);
            }
        });
        const imageIds = new Map<string, number>();

        for (const [index, block] of blocks.entries()) {
            const cover = block.isCover
                ? await coverPicture(block.element, contentStyles)
                : null;

            if (cover) {
                writeCover(workbook, cover, names[index]);

                continue;
            }

            const layout = await measure(
                block.element,
                (link) => names[targetOf(link)] ?? null,
            );

            if (layout.texts.length === 0 && layout.pictures.length === 0) {
                continue;
            }

            writeLayout(
                workbook,
                layout,
                names[index],
                !block.isCover && landscapeOf(block.element),
                imageIds,
            );
        }

        if (workbook.worksheets.length === 0) {
            workbook.addWorksheet('Laporan');
        }

        await downloadWorkbook(workbook, filename);
    } finally {
        mounted.frame.remove();
    }
}
