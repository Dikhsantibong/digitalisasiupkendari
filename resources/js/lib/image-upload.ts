import { toast } from 'sonner';

const BROWSER_SAFE_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp']);
const DEFAULT_MAX_DIMENSION = 1600;
const DEFAULT_TARGET_MAX_BYTES = 1400 * 1024; // Fits safely under PHP upload_max_filesize=2M

function looksLikeImage(file: File): boolean {
    return (
        file.type.startsWith('image/') ||
        /\.(jpe?g|png|webp|gif|bmp|heic|heif|avif)$/i.test(file.name)
    );
}

function renameToJpg(filename: string): string {
    const base = filename.replace(/\.[^.]+$/, '') || 'foto';

    return `${base}.jpg`;
}

function loadHtmlImage(file: File): Promise<{
    width: number;
    height: number;
    draw: (ctx: CanvasRenderingContext2D, w: number, h: number) => void;
}> {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => {
            const width = img.naturalWidth || img.width;
            const height = img.naturalHeight || img.height;
            resolve({
                width,
                height,
                draw: (ctx, w, h) => ctx.drawImage(img, 0, 0, w, h),
            });
            URL.revokeObjectURL(url);
        };
        img.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('decode-failed'));
        };
        img.src = url;
    });
}

async function decodeImage(file: File): Promise<{
    width: number;
    height: number;
    draw: (ctx: CanvasRenderingContext2D, w: number, h: number) => void;
    close?: () => void;
}> {
    if (typeof createImageBitmap === 'function') {
        try {
            const bitmap = await createImageBitmap(file);

            return {
                width: bitmap.width,
                height: bitmap.height,
                draw: (ctx, w, h) => ctx.drawImage(bitmap, 0, 0, w, h),
                close: () => bitmap.close(),
            };
        } catch {
            // Fall through to HTMLImageElement decoder.
        }
    }

    return loadHtmlImage(file);
}

function canvasToBlob(
    canvas: HTMLCanvasElement,
    quality: number,
): Promise<Blob | null> {
    return new Promise((resolve) =>
        canvas.toBlob((blob) => resolve(blob), 'image/jpeg', quality),
    );
}

/**
 * Validates and proportionally resizes/compresses an image before upload so
 * mobile camera photos stay reliably under server PHP upload limits while
 * rejecting unsupported formats (like HEIC on non-Apple browsers) cleanly.
 */
export async function prepareImageFile(
    file: File,
    options?: { maxDimension?: number; targetMaxBytes?: number },
): Promise<File | null> {
    if (!looksLikeImage(file)) {
        toast.error('File yang dipilih bukan gambar.');

        return null;
    }

    const maxDimension = options?.maxDimension ?? DEFAULT_MAX_DIMENSION;
    const targetMaxBytes = options?.targetMaxBytes ?? DEFAULT_TARGET_MAX_BYTES;

    let decoded: Awaited<ReturnType<typeof decodeImage>>;

    try {
        decoded = await decodeImage(file);
    } catch {
        toast.error(
            'Format foto tidak didukung browser. Gunakan format JPG, PNG, atau WEBP.',
        );

        return null;
    }

    try {
        const withinDimension =
            decoded.width <= maxDimension && decoded.height <= maxDimension;

        if (
            BROWSER_SAFE_TYPES.has(file.type) &&
            file.size <= 900 * 1024 &&
            withinDimension
        ) {
            return file;
        }

        const scale = Math.min(
            1,
            maxDimension / Math.max(decoded.width, decoded.height, 1),
        );
        const targetWidth = Math.max(1, Math.round(decoded.width * scale));
        const targetHeight = Math.max(1, Math.round(decoded.height * scale));

        const canvas = document.createElement('canvas');
        canvas.width = targetWidth;
        canvas.height = targetHeight;

        const ctx = canvas.getContext('2d');

        if (!ctx) {
            return file;
        }

        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, targetWidth, targetHeight);
        decoded.draw(ctx, targetWidth, targetHeight);

        let resultBlob: Blob | null = null;

        for (const quality of [0.82, 0.72, 0.62, 0.52]) {
            const blob = await canvasToBlob(canvas, quality);

            if (!blob) {
                continue;
            }

            resultBlob = blob;

            if (blob.size <= targetMaxBytes) {
                break;
            }
        }

        if (!resultBlob) {
            toast.error('Gagal memproses foto. Silakan pilih foto lain.');

            return null;
        }

        if (resultBlob.size > 1900 * 1024) {
            toast.error(
                'Ukuran foto masih terlalu besar setelah dikompresi. Gunakan foto yang lebih kecil.',
            );

            return null;
        }

        return new File([resultBlob], renameToJpg(file.name), {
            type: 'image/jpeg',
            lastModified: file.lastModified,
        });
    } finally {
        decoded.close?.();
    }
}

export async function prepareImageFiles(
    files: FileList | File[] | null | undefined,
    limit?: number,
): Promise<File[]> {
    const raw = Array.from(files ?? []);
    const slice = limit !== undefined ? raw.slice(0, Math.max(0, limit)) : raw;
    const processed: File[] = [];

    for (const file of slice) {
        const prepared = await prepareImageFile(file);

        if (prepared) {
            processed.push(prepared);
        }
    }

    return processed;
}
