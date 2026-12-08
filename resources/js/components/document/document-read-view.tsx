import { ChevronLeft, ChevronRight, Layers, ListFilter } from 'lucide-react';
import { memo, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import contentCss from 'tinymce/skins/content/default/content.min.css?inline';
import { Button } from '@/components/ui/button';
import {
    buildReadViewCss,
    extractReportSections,
} from '@/lib/document-sections';
import type { DocumentSection } from '@/lib/document-sections';

/** An A4 page at 96 dpi: the width a document is laid out at before it is scaled to fit. */
const PAGE_WIDTH_PX = 794;
/** Always mount at least the first few sections immediately for instant above-the-fold display. */
const INITIAL_MOUNTED = [0, 1, 2];
/** Above this section count, virtualize off-screen sheets with IntersectionObserver. */
const VIRTUALIZE_THRESHOLD = 4;
/**
 * Browsers with `content-visibility` skip layout & paint of off-screen sheets
 * themselves, so a sheet is built once and kept (no re-parse of big tables when
 * scrolling back) and the remaining sheets are built ahead while the browser is
 * idle. Older browsers keep the mount/unmount virtualization.
 */
const SUPPORTS_CONTENT_VISIBILITY =
    typeof CSS !== 'undefined' &&
    typeof CSS.supports === 'function' &&
    CSS.supports('content-visibility', 'auto');

function whenIdle(callback: () => void): () => void {
    if (typeof window.requestIdleCallback === 'function') {
        const id = window.requestIdleCallback(callback, { timeout: 500 });

        return () => window.cancelIdleCallback(id);
    }

    const id = window.setTimeout(callback, 60);

    return () => window.clearTimeout(id);
}

type ReadMode = 'all' | 'single';

function compileShadowSheet(cssText: string): CSSStyleSheet | null {
    if (
        typeof CSSStyleSheet === 'undefined' ||
        !('replaceSync' in CSSStyleSheet.prototype)
    ) {
        return null;
    }

    try {
        const sheet = new CSSStyleSheet();
        sheet.replaceSync(cssText);

        return sheet;
    } catch {
        return null;
    }
}

function applyNarrowScaling(sheetBody: HTMLElement, host: HTMLElement): void {
    sheetBody.style.removeProperty('zoom');
    sheetBody.style.removeProperty('width');
    const available = host.clientWidth;

    if (available > 0 && available < PAGE_WIDTH_PX) {
        sheetBody.style.width = `${PAGE_WIDTH_PX}px`;
        sheetBody.style.zoom = String(Math.min(1, available / PAGE_WIDTH_PX));
    }
}

type SheetProps = {
    section: DocumentSection;
    mounted: boolean;
    sharedSheet: CSSStyleSheet | null;
    fallbackCss: string;
    anchorToSection: Map<string, number>;
    getEstimatedHeight: (index: number, isCover: boolean) => number;
    recordMeasuredHeight: (index: number, height: number) => void;
    onJumpSection: (index: number) => void;
    registerElement: (index: number, el: HTMLDivElement | null) => void;
};

const ShadowSectionSheet = memo(function ShadowSectionSheet({
    section,
    mounted,
    sharedSheet,
    fallbackCss,
    anchorToSection,
    getEstimatedHeight,
    recordMeasuredHeight,
    onJumpSection,
    registerElement,
}: SheetProps) {
    const wrapperRef = useRef<HTMLDivElement | null>(null);
    const hostRef = useRef<HTMLDivElement | null>(null);

    const setWrapperNode = useCallback(
        (node: HTMLDivElement | null) => {
            wrapperRef.current = node;
            registerElement(section.index, node);
        },
        [registerElement, section.index],
    );

    useEffect(() => {
        const wrapper = wrapperRef.current;

        if (!wrapper) {
            return;
        }

        if (!mounted) {
            wrapper.style.height = `${getEstimatedHeight(section.index, section.isCover)}px`;

            return;
        }

        wrapper.style.height = '';

        if (SUPPORTS_CONTENT_VISIBILITY) {
            // Off-screen sheets are skipped by the browser; `auto` remembers the last rendered height.
            wrapper.style.setProperty('content-visibility', 'auto');
            wrapper.style.setProperty(
                'contain-intrinsic-size',
                `auto ${getEstimatedHeight(section.index, section.isCover)}px`,
            );
        }

        const host = hostRef.current;

        if (!host) {
            return;
        }

        const shadow = host.shadowRoot ?? host.attachShadow({ mode: 'open' });

        if (sharedSheet) {
            shadow.adoptedStyleSheets = [sharedSheet];
        } else {
            shadow.adoptedStyleSheets = [];
        }

        shadow.replaceChildren();

        if (!sharedSheet) {
            const styleEl = document.createElement('style');
            styleEl.textContent = fallbackCss;
            shadow.appendChild(styleEl);
        }

        const bodyEl = document.createElement('div');
        bodyEl.className = section.isCover
            ? 'doc-sheet-body is-cover'
            : 'doc-sheet-body';
        bodyEl.innerHTML = section.html;
        // Decode photos & charts off the main thread so they never stall scrolling.
        bodyEl.querySelectorAll('img').forEach((img) => {
            img.decoding = 'async';
            img.loading = 'lazy';
        });
        shadow.appendChild(bodyEl);

        const rescale = () => applyNarrowScaling(bodyEl, host);
        rescale();

        const handleAnchorClick = (event: Event) => {
            const target = event.target as Element | null;
            const link = target?.closest?.('a[href^="#"]') ?? null;

            if (!link) {
                return;
            }

            const href = (link.getAttribute('href') ?? '').slice(1);
            const targetIdx = anchorToSection.get(href);

            if (targetIdx !== undefined) {
                event.preventDefault();
                onJumpSection(targetIdx);
            }
        };
        shadow.addEventListener('click', handleAnchorClick);

        const resizeObserver =
            typeof ResizeObserver !== 'undefined'
                ? new ResizeObserver(() => {
                      rescale();
                      const measured = wrapper.getBoundingClientRect().height;

                      if (measured > 0) {
                          recordMeasuredHeight(
                              section.index,
                              Math.ceil(measured),
                          );
                      }
                  })
                : null;
        resizeObserver?.observe(wrapper);

        return () => {
            shadow.removeEventListener('click', handleAnchorClick);
            resizeObserver?.disconnect();
        };
    }, [
        mounted,
        section.html,
        section.index,
        section.isCover,
        sharedSheet,
        fallbackCss,
        anchorToSection,
        getEstimatedHeight,
        recordMeasuredHeight,
        onJumpSection,
    ]);

    return (
        <div
            ref={setWrapperNode}
            data-section-index={section.index}
            className="mb-4 overflow-hidden bg-white shadow-[0_1px_3px_rgba(0,0,0,0.18)]"
        >
            {mounted ? (
                <div ref={hostRef} />
            ) : (
                <div className="flex h-full min-h-[240px] flex-col items-center justify-center gap-1 bg-white/90 px-4 text-center text-xs text-muted-foreground">
                    <span className="font-medium text-foreground/70">
                        {section.index + 1}. {section.title}
                    </span>
                    <span>Gulir untuk memuat tampilan bagian ini…</span>
                </div>
            )}
        </div>
    );
});

const DocumentReadViewInner = memo(function DocumentReadViewInner({
    html,
    contentStyles,
}: {
    html: string;
    contentStyles: string;
}) {
    const parsed = useMemo(() => extractReportSections(html), [html]);
    const cssText = useMemo(
        () => buildReadViewCss(contentCss, contentStyles, parsed.inlineStyles),
        [contentStyles, parsed.inlineStyles],
    );
    const sharedSheet = useMemo(() => compileShadowSheet(cssText), [cssText]);

    const [viewMode, setViewMode] = useState<ReadMode>('all');
    const [activeIndex, setActiveIndex] = useState(0);
    const [mountedSet, setMountedSet] = useState<Set<number>>(
        () => new Set(INITIAL_MOUNTED),
    );
    const [pendingScrollIndex, setPendingScrollIndex] = useState<number | null>(
        null,
    );

    const sectionRefs = useRef<Map<number, HTMLDivElement>>(new Map());
    const heightsMapRef = useRef<Map<number, number>>(new Map());
    const observerRef = useRef<IntersectionObserver | null>(null);

    const getEstimatedHeight = useCallback(
        (index: number, isCover: boolean): number =>
            heightsMapRef.current.get(index) ?? (isCover ? 1120 : 780),
        [],
    );

    const recordMeasuredHeight = useCallback(
        (index: number, height: number) => {
            heightsMapRef.current.set(index, height);
        },
        [],
    );

    const totalSections = parsed.sections.length;
    const shouldVirtualize =
        viewMode === 'all' && totalSections > VIRTUALIZE_THRESHOLD;

    const registerElement = useCallback(
        (index: number, el: HTMLDivElement | null) => {
            const observer = observerRef.current;
            const prev = sectionRefs.current.get(index);

            if (prev && prev !== el && observer) {
                observer.unobserve(prev);
            }

            if (el) {
                sectionRefs.current.set(index, el);

                if (observer) {
                    observer.observe(el);
                }
            } else {
                sectionRefs.current.delete(index);
            }
        },
        [],
    );

    useEffect(() => {
        if (!shouldVirtualize || typeof IntersectionObserver === 'undefined') {
            observerRef.current?.disconnect();
            observerRef.current = null;

            return;
        }

        const visibleIndices = new Set<number>();

        const observer = new IntersectionObserver(
            (entries) => {
                setMountedSet((prev) => {
                    let changed = false;
                    const next = new Set(prev);

                    for (const entry of entries) {
                        const raw = (entry.target as HTMLElement).dataset
                            .sectionIndex;
                        const idx = raw !== undefined ? Number(raw) : NaN;

                        if (!Number.isFinite(idx)) {
                            continue;
                        }

                        if (entry.isIntersecting) {
                            visibleIndices.add(idx);

                            if (!next.has(idx)) {
                                next.add(idx);
                                changed = true;
                            }
                        } else {
                            visibleIndices.delete(idx);

                            if (
                                !SUPPORTS_CONTENT_VISIBILITY &&
                                next.has(idx) &&
                                !INITIAL_MOUNTED.includes(idx)
                            ) {
                                next.delete(idx);
                                changed = true;
                            }
                        }
                    }

                    return changed ? next : prev;
                });

                if (visibleIndices.size > 0) {
                    let topMost = Infinity;

                    for (const idx of visibleIndices) {
                        if (idx < topMost) {
                            topMost = idx;
                        }
                    }

                    if (Number.isFinite(topMost)) {
                        setActiveIndex(topMost);
                    }
                }
            },
            {
                rootMargin: '1200px 0px',
                threshold: 0,
            },
        );

        observerRef.current = observer;
        sectionRefs.current.forEach((el) => observer.observe(el));

        return () => {
            observer.disconnect();
            observerRef.current = null;
        };
    }, [shouldVirtualize, totalSections]);

    // Build the remaining sheets one at a time while the browser is idle, so a
    // sheet is ready (never parsed mid-scroll) by the time it is scrolled to.
    useEffect(() => {
        if (!shouldVirtualize || !SUPPORTS_CONTENT_VISIBILITY) {
            return;
        }

        const nextUnmounted = parsed.sections.findIndex(
            (section) => !mountedSet.has(section.index),
        );

        if (nextUnmounted === -1) {
            return;
        }

        return whenIdle(() => {
            setMountedSet((prev) => {
                if (prev.has(nextUnmounted)) {
                    return prev;
                }

                const next = new Set(prev);
                next.add(nextUnmounted);

                return next;
            });
        });
    }, [shouldVirtualize, parsed.sections, mountedSet]);

    const jumpToSection = useCallback(
        (targetIndex: number) => {
            const clamped = Math.max(
                0,
                Math.min(targetIndex, Math.max(0, totalSections - 1)),
            );
            setActiveIndex(clamped);

            if (viewMode === 'all') {
                setMountedSet((prev) => {
                    const next = new Set(prev);
                    next.add(Math.max(0, clamped - 1));
                    next.add(clamped);
                    next.add(Math.min(totalSections - 1, clamped + 1));

                    return next;
                });
                setPendingScrollIndex(clamped);
            }
        },
        [totalSections, viewMode],
    );

    useEffect(() => {
        if (pendingScrollIndex === null) {
            return;
        }

        const frame = requestAnimationFrame(() => {
            const node = sectionRefs.current.get(pendingScrollIndex);

            if (node) {
                node.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }

            setPendingScrollIndex(null);
        });

        return () => cancelAnimationFrame(frame);
    }, [pendingScrollIndex, mountedSet]);

    const displayedSections = useMemo(() => {
        if (viewMode === 'single') {
            const current = parsed.sections[activeIndex] ?? parsed.sections[0];

            return current ? [current] : [];
        }

        return parsed.sections;
    }, [parsed.sections, viewMode, activeIndex]);

    const safeActiveIndex = Math.min(
        activeIndex,
        Math.max(0, totalSections - 1),
    );

    if (totalSections === 0) {
        return (
            <div className="rounded-md bg-muted/40 p-8 text-center text-sm text-muted-foreground">
                Dokumen kosong.
            </div>
        );
    }

    return (
        <div className="flex flex-col">
            {totalSections > 1 && (
                <div className="sticky top-0 z-10 flex flex-wrap items-center justify-between gap-2 border-b border-border bg-card px-3 py-2 text-xs">
                    <div className="flex min-w-0 flex-1 items-center gap-2">
                        <ListFilter className="size-3.5 shrink-0 text-muted-foreground" />
                        <label
                            htmlFor="doc-section-jump"
                            className="hidden shrink-0 font-medium text-muted-foreground sm:inline"
                        >
                            Loncat ke bagian:
                        </label>
                        <select
                            id="doc-section-jump"
                            aria-label="Pilih bagian laporan"
                            value={safeActiveIndex}
                            onChange={(e) =>
                                jumpToSection(Number(e.target.value))
                            }
                            className="h-8 max-w-xs min-w-0 flex-1 rounded-md border border-input bg-background px-2 text-xs text-foreground sm:flex-initial"
                        >
                            {parsed.sections.map((section) => (
                                <option
                                    key={`${section.id}-${section.index}`}
                                    value={section.index}
                                >
                                    {section.index + 1}. {section.title}
                                </option>
                            ))}
                        </select>
                        <span className="shrink-0 font-medium text-muted-foreground">
                            {safeActiveIndex + 1} / {totalSections}
                        </span>
                    </div>

                    <div className="flex flex-wrap items-center gap-1.5">
                        {viewMode === 'single' && (
                            <div className="flex items-center gap-1">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    className="h-7 px-2 text-xs"
                                    disabled={safeActiveIndex <= 0}
                                    onClick={() =>
                                        jumpToSection(safeActiveIndex - 1)
                                    }
                                >
                                    <ChevronLeft className="size-3.5" />
                                    Sebelumnya
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    className="h-7 px-2 text-xs"
                                    disabled={
                                        safeActiveIndex >= totalSections - 1
                                    }
                                    onClick={() =>
                                        jumpToSection(safeActiveIndex + 1)
                                    }
                                >
                                    Berikutnya
                                    <ChevronRight className="size-3.5" />
                                </Button>
                            </div>
                        )}

                        <div className="flex overflow-hidden rounded-md border border-border">
                            <button
                                type="button"
                                onClick={() => setViewMode('all')}
                                className={`flex items-center gap-1 px-2.5 py-1 text-[11px] font-medium ${viewMode === 'all' ? 'bg-primary text-primary-foreground' : 'bg-secondary text-secondary-foreground'}`}
                            >
                                <Layers className="size-3" />
                                Semua Bagian
                            </button>
                            <button
                                type="button"
                                onClick={() => setViewMode('single')}
                                className={`px-2.5 py-1 text-[11px] font-medium ${viewMode === 'single' ? 'bg-primary text-primary-foreground' : 'bg-secondary text-secondary-foreground'}`}
                            >
                                Per Bagian
                            </button>
                        </div>
                    </div>
                </div>
            )}

            <div className="bg-[#e5e7eb] p-2 sm:p-4">
                {displayedSections.map((section) => {
                    const isMounted =
                        !shouldVirtualize ||
                        mountedSet.has(section.index) ||
                        Math.abs(section.index - safeActiveIndex) <= 1;

                    return (
                        <ShadowSectionSheet
                            key={`${section.id}-${section.index}`}
                            section={section}
                            mounted={isMounted}
                            sharedSheet={sharedSheet}
                            fallbackCss={cssText}
                            anchorToSection={parsed.anchorToSection}
                            getEstimatedHeight={getEstimatedHeight}
                            recordMeasuredHeight={recordMeasuredHeight}
                            onJumpSection={jumpToSection}
                            registerElement={registerElement}
                        />
                    );
                })}
            </div>
        </div>
    );
});

/**
 * Virtualized, Shadow-DOM document reader: splits multi-page reports into
 * isolated A4 sheets so scrolling stays 60fps even on huge monthly reports,
 * compiles report CSS once via adoptedStyleSheets, lazy-loads images, and
 * supports quick section jumping (plus Daftar Isi links) across all modules.
 */
export const DocumentReadView = memo(function DocumentReadView({
    html,
    contentStyles,
}: {
    html: string;
    contentStyles: string;
}) {
    return (
        <DocumentReadViewInner
            key={html}
            html={html}
            contentStyles={contentStyles}
        />
    );
});
