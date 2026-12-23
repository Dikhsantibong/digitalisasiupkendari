const kept = new Map<string, HTMLImageElement>();

/**
 * Loads an image once and holds on to it, so a screen that is left and opened
 * again (the phone Beranda) paints it with its first frame instead of fetching
 * and decoding it anew.
 */
export function keepImage(src: string): HTMLImageElement {
    let image = kept.get(src);

    if (!image) {
        image = new Image();
        image.src = src;
        kept.set(src, image);
    }

    return image;
}

/** True once a kept image can be painted at once. */
export function isImageReady(src: string): boolean {
    const image = kept.get(src);

    return image !== undefined && image.complete && image.naturalWidth > 0;
}
