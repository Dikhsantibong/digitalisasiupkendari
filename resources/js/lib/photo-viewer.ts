import { closeScreen, openScreen } from '@/lib/screen-history';

/**
 * Photos open over the page, never in a new tab (user, 2026-12-24): in the
 * installed app a new tab is a new window, which showed the app icon first, had
 * no close button and quit the app on the phone's back button.
 *
 * `components/photo-viewer.tsx` (mounted once in app.tsx) shows them. A page
 * needs no code: a link around its own thumbnail is recognised, anything else
 * gets `data-photo` (bare on an <img> or a link, or with the address of the photo).
 */
export type Photo = { url: string; title: string };

export type PhotoViewing = {
    id: number;
    open: boolean;
    photos: Photo[];
    index: number;
    /** The thumbnail of each photo: the picture grows out of it and lands on it again. */
    origins: Element[];
} | null;

let current: PhotoViewing = null;
let opened = 0;
const listeners = new Set<() => void>();

function set(next: PhotoViewing) {
    current = next;
    listeners.forEach((listener) => listener());
}

export function subscribePhotos(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

export const photoViewing = (): PhotoViewing => current;

function openPhotos(photos: Photo[], index: number, origins: Element[]) {
    const opens = openScreen(() => {
        if (current) {
            set({ ...current, open: false });
        }
    });

    if (opens) {
        opened += 1;
        set({ id: opened, open: true, photos, index, origins });
    }
}

export function closePhotos() {
    if (current?.open) {
        void closeScreen();
    }
}

const IMAGE_FILE = /\.(?:jpe?g|png|webp|gif|bmp|avif)$/i;
const CANDIDATES = '[data-photo], a[href][target="_blank"]';

/** The photo an element opens; null for any other link (a PDF, the page behind a QR). */
function photoOf(element: Element): Photo | null {
    const image =
        element instanceof HTMLImageElement
            ? element
            : element.querySelector('img');
    const link = element instanceof HTMLAnchorElement ? element : null;
    const marked = element.getAttribute('data-photo');
    let url = marked;

    if (marked === null) {
        url =
            link && (image?.src === link.href || IMAGE_FILE.test(link.pathname))
                ? link.href
                : null;
    } else if (marked === '' || marked === 'true') {
        url = link?.href ?? image?.src ?? null;
    }

    if (!url) {
        return null;
    }

    const title =
        element.getAttribute('data-photo-title') ||
        image?.alt ||
        (element.getAttribute('title') ?? '').replace(/^lihat\s+/i, '') ||
        'Foto';

    return { url, title: title.charAt(0).toUpperCase() + title.slice(1) };
}

/** The photos shown together with this one: the same field, or the same table row. */
function photosAround(element: Element): Map<string, [Photo, Element]> {
    let area: Element | null = element;
    let found = new Map<string, [Photo, Element]>();

    for (let level = 0; level < 3 && area && found.size < 2; level += 1) {
        found = new Map();

        for (const candidate of [
            ...(area === element ? [element] : []),
            ...area.querySelectorAll(CANDIDATES),
        ]) {
            const photo = photoOf(candidate);

            if (photo && !found.has(photo.url)) {
                found.set(photo.url, [photo, candidate]);
            }
        }

        area = area.parentElement;
    }

    return found;
}

/** Opens every photo of the app in the viewer; returns the function that stops it. */
export function installPhotoLinks(): () => void {
    const onClick = (event: MouseEvent) => {
        const element =
            event.target instanceof Element
                ? event.target.closest(CANDIDATES)
                : null;
        const photo = element ? photoOf(element) : null;

        if (
            !element ||
            !photo ||
            event.button !== 0 ||
            event.ctrlKey ||
            event.metaKey ||
            event.shiftKey
        ) {
            return;
        }

        // Neither the new tab nor the row or card around the photo.
        event.preventDefault();
        event.stopPropagation();

        const around = [...photosAround(element).values()];

        openPhotos(
            around.map(([item]) => item),
            Math.max(
                0,
                around.findIndex(([item]) => item.url === photo.url),
            ),
            around.map(([, source]) => source.querySelector('img') ?? source),
        );
    };

    document.addEventListener('click', onClick, true);

    return () => document.removeEventListener('click', onClick, true);
}
