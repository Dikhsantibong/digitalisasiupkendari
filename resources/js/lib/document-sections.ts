/**
 * Splits heavy report HTML into logical page sections and prepares scoped CSS
 * for Shadow DOM + virtualized read rendering across all division reports.
 */

export type DocumentSection = {
    index: number;
    id: string;
    title: string;
    html: string;
    isCover: boolean;
    isLandscape: boolean;
};

export type ParsedDocument = {
    sections: DocumentSection[];
    inlineStyles: string;
    anchorToSection: Map<string, number>;
};

const SECTION_CLASS = /^(?:[a-z0-9]+(?:-[a-z0-9]+)*-section|section-box|break-before)$/;
const MULTI_SEGMENT_WRAPPER = /^(?:seg-cover-info|seg-tables-wide|seg-attachments)$/;
const COVER_CLASS = /^[a-z0-9]+-cover$/;
const LANDSCAPE_CLASS = /^(?:[a-z0-9]+(?:-[a-z0-9]+)*-landscape|seg-tables-wide)$/;
const HEADING_SELECTORS =
    'h1, h2, h3, .pk-title, .op-p-toc-title, .k3-kop-title, .op-kop-title, .har-title, .title';

const hasClassPattern = (el: Element, pattern: RegExp): boolean =>
    Array.from(el.classList).some((name) => pattern.test(name));

const cleanText = (value: string): string => value.replace(/\s+/g, ' ').trim();

function isPageBreakElement(node: Node): boolean {
    if (node.nodeType === Node.TEXT_NODE) {
        return cleanText(node.textContent ?? '') === '';
    }

    if (!(node instanceof Element)) {
        return true;
    }

    const tag = node.tagName.toUpperCase();

    if (tag === 'BR' || tag === 'STYLE' || tag === 'SCRIPT') {
        return true;
    }

    return node.classList.contains('page-break') && cleanText(node.textContent ?? '') === '';
}

function collectTocTitles(root: ParentNode): Map<string, string> {
    const titles = new Map<string, string>();

    root.querySelectorAll('a[href^="#"]').forEach((link) => {
        const id = (link.getAttribute('href') ?? '').slice(1);
        const row = link.closest('tr');

        if (!id || !row || titles.has(id)) {
            return;
        }

        const label = Array.from(row.querySelectorAll('td, th'))
            .filter((cell) => !cell.contains(link))
            .map((cell) => cleanText(cell.textContent ?? ''))
            .filter((text) => text !== '' && !/^[\divxlcIVXLC.\s-]+$/.test(text))
            .sort((a, b) => b.length - a.length)[0];

        if (label) {
            titles.set(id, label);
        }
    });

    return titles;
}

function prepareImagesLazy(root: ParentNode): void {
    root.querySelectorAll('img').forEach((img) => {
        if (!img.hasAttribute('loading')) {
            img.setAttribute('loading', 'lazy');
        }

        if (!img.hasAttribute('decoding')) {
            img.setAttribute('decoding', 'async');
        }
    });
}

function resolveSectionTitle(
    elements: Element[],
    tocTitles: Map<string, string>,
    isCover: boolean,
    index: number,
): string {
    for (const el of elements) {
        if (el.id && tocTitles.has(el.id)) {
            return tocTitles.get(el.id)!;
        }

        const tagged = el.querySelectorAll('[id]');

        for (const desc of tagged) {
            if (desc.id && tocTitles.has(desc.id)) {
                return tocTitles.get(desc.id)!;
            }
        }
    }

    if (isCover) {
        return 'Sampul';
    }

    for (const el of elements) {
        const heading = el.querySelector(HEADING_SELECTORS);

        if (heading) {
            const txt = cleanText(heading.textContent ?? '');

            if (txt !== '' && txt.length <= 90) {
                return txt;
            }
        }
    }

    return `Bagian ${index + 1}`;
}

function splitWrapperChildren(wrapper: Element): { elements: Element[]; wrapperClass: string }[] {
    const wrapperClass = wrapper.getAttribute('class') ?? '';
    const groups: Element[][] = [];
    let current: Element[] = [];

    const flush = () => {
        if (current.length > 0) {
            groups.push(current);
            current = [];
        }
    };

    Array.from(wrapper.childNodes).forEach((child) => {
        if (isPageBreakElement(child)) {
            flush();

            return;
        }

        if (!(child instanceof Element)) {
            const p = wrapper.ownerDocument.createElement('p');
            p.textContent = child.textContent ?? '';
            current.push(p);

            return;
        }

        const isBoundary =
            hasClassPattern(child, SECTION_CLASS) ||
            hasClassPattern(child, COVER_CLASS) ||
            child.querySelector('.pc-cover') !== null;

        if (isBoundary) {
            flush();
            groups.push([child]);

            return;
        }

        current.push(child);
    });

    flush();

    return groups.map((elements) => ({ elements, wrapperClass }));
}

export function extractReportSections(rawHtml: string): ParsedDocument {
    const anchorToSection = new Map<string, number>();

    if (!rawHtml || rawHtml.trim() === '') {
        return { sections: [], inlineStyles: '', anchorToSection };
    }

    if (typeof DOMParser === 'undefined') {
        return {
            sections: [
                {
                    index: 0,
                    id: 'section-0',
                    title: 'Dokumen',
                    html: rawHtml,
                    isCover: false,
                    isLandscape: false,
                },
            ],
            inlineStyles: '',
            anchorToSection,
        };
    }

    const doc = new DOMParser().parseFromString(rawHtml, 'text/html');
    const styleBlocks: string[] = [];
    doc.querySelectorAll('style').forEach((styleEl) => {
        if (styleEl.textContent) {
            styleBlocks.push(styleEl.textContent);
        }

        styleEl.remove();
    });
    const inlineStyles = styleBlocks.join('\n');

    const tocTitles = collectTocTitles(doc.body);

    const rawGroups: { elements: Element[]; wrapperClass?: string }[] = [];
    let loose: Element[] = [];

    const flushLoose = () => {
        if (loose.length > 0) {
            rawGroups.push({ elements: loose });
            loose = [];
        }
    };

    Array.from(doc.body.childNodes).forEach((node) => {
        if (isPageBreakElement(node)) {
            flushLoose();

            return;
        }

        if (!(node instanceof Element)) {
            const wrapper = doc.createElement('div');
            wrapper.textContent = node.textContent ?? '';
            loose.push(wrapper);

            return;
        }

        if (hasClassPattern(node, MULTI_SEGMENT_WRAPPER)) {
            flushLoose();
            const split = splitWrapperChildren(node);

            if (split.length > 0) {
                rawGroups.push(...split);
            } else {
                rawGroups.push({ elements: [node] });
            }

            return;
        }

        if (hasClassPattern(node, SECTION_CLASS) || hasClassPattern(node, COVER_CLASS)) {
            flushLoose();
            rawGroups.push({ elements: [node] });

            return;
        }

        // Preserve cover pages nested in generic wrappers
        if (node.querySelector('.op-cover, .har-cover, .k3-cover, .pc-cover') !== null) {
            flushLoose();
            rawGroups.push({ elements: [node] });

            return;
        }

        loose.push(node);
    });

    flushLoose();

    if (rawGroups.length === 0) {
        return {
            sections: [
                {
                    index: 0,
                    id: 'section-0',
                    title: 'Dokumen',
                    html: rawHtml,
                    isCover: false,
                    isLandscape: false,
                },
            ],
            inlineStyles,
            anchorToSection,
        };
    }

    const sections: DocumentSection[] = rawGroups.map((group, index) => {
        const isCover = group.elements.some(
            (el) =>
                hasClassPattern(el, COVER_CLASS) ||
                el.querySelector('.op-cover, .har-cover, .k3-cover, .pc-cover') !== null,
        );
        const isLandscape =
            (group.wrapperClass
                ? group.wrapperClass.split(/\s+/).some((cls) => LANDSCAPE_CLASS.test(cls))
                : false) ||
            group.elements.some((el) => hasClassPattern(el, LANDSCAPE_CLASS));

        group.elements.forEach((el) => prepareImagesLazy(el));

        const id =
            group.elements.find((el) => el.id)?.id || `doc-section-${index}`;
        const title = resolveSectionTitle(group.elements, tocTitles, isCover, index);

        group.elements.forEach((el) => {
            if (el.id && !anchorToSection.has(el.id)) {
                anchorToSection.set(el.id, index);
            }

            el.querySelectorAll('[id]').forEach((desc) => {
                if (desc.id && !anchorToSection.has(desc.id)) {
                    anchorToSection.set(desc.id, index);
                }
            });
        });

        const innerHtml = group.elements.map((el) => el.outerHTML).join('');
        const html = group.wrapperClass
            ? `<div class="${group.wrapperClass.replace(/"/g, '&quot;')}">${innerHtml}</div>`
            : innerHtml;

        return {
            index,
            id,
            title,
            html,
            isCover,
            isLandscape,
        };
    });

    return { sections, inlineStyles, anchorToSection };
}

function sanitizeReportCss(css: string): string {
    let out = css.replace(/\/\*[\s\S]*?\*\//g, '');
    out = out.replace(/<\/?style[^>]*>/gi, '');
    out = out.replace(/@import[^;]*;/gi, '');
    out = out.replace(/@page[^{]*\{[^}]*\}/gi, '');
    // Rewrite standalone html / body selectors to .doc-sheet-body without touching class names
    out = out.replace(/(^|[},;])\s*(?:html|body)(?=[\s{,:.#[>+~])/gi, '$1 .doc-sheet-body');

    return out;
}

export function buildReadViewCss(
    tinyMceContentCss: string,
    contentStyles: string,
    inlineStyles: string,
): string {
    const cleanTinyMce = sanitizeReportCss(tinyMceContentCss);
    const cleanReport = sanitizeReportCss(contentStyles);
    const cleanInline = sanitizeReportCss(inlineStyles);

    return `
        ${cleanTinyMce}
        :host {
            display: block;
            box-sizing: border-box;
        }
        .doc-sheet-body {
            font-family: 'DejaVu Sans', Arial, sans-serif;
            font-size: 12px;
            color: #000;
            background: #fff;
            padding: 28px;
            margin: 0;
            box-sizing: border-box;
            position: relative;
            overflow-x: auto;
        }
        .doc-sheet-body.is-cover {
            overflow: hidden;
        }
        .doc-sheet-body table {
            border-collapse: collapse;
        }
        ${cleanReport}
        ${cleanInline}
        .doc-sheet-body .page-break {
            display: none;
        }
        .op-cover, .har-cover, .k3-cover {
            margin: 0 auto;
            width: 210mm;
            height: 297mm;
            max-width: 100%;
        }
        .op-cover-bg, .har-cover-bg, .k3-cover-bg {
            max-width: 100%;
        }
        /* A whole A4 page, edge to edge and centred on a wider sheet. */
        .doc-sheet-body.is-cover:has(.pc-cover) {
            padding: 0;
        }
        .pc-cover {
            left: 50%;
            margin: 0 0 0 -105mm;
        }
    `;
}
