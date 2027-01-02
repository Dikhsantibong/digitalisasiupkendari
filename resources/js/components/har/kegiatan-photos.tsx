import { ImagePlus, X } from 'lucide-react';
import { useEffect, useMemo, useRef } from 'react';
import { prepareImageFiles } from '@/lib/image-upload';
import { REQUIRED_BOX } from '@/lib/required-mark';
import { cn } from '@/lib/utils';

export type SavedPhoto = { path: string; url: string };

/** Eviden foto per kegiatan (user, 2026-12-11). */
export const MAX_KEGIATAN_PHOTOS = 6;

/**
 * The eviden photos of one Laporan Kegiatan Pemeliharaan entry: the saved
 * photos and the newly chosen files as thumbnails (tap to open), a button to
 * add photos (camera or gallery on phones) and one to remove each photo. While
 * a photo is required (useEvidenceRequired), the empty box is red.
 */
export function KegiatanPhotos({
    photos,
    files,
    onChange,
    disabled = false,
    size = 'md',
    required,
}: {
    photos: SavedPhoto[];
    files: File[];
    onChange: (photos: SavedPhoto[], files: File[]) => void;
    disabled?: boolean;
    size?: 'sm' | 'md';
    required: boolean;
}) {
    const input = useRef<HTMLInputElement>(null);
    const previews = useMemo(
        () => files.map((file) => URL.createObjectURL(file)),
        [files],
    );

    useEffect(
        () => () => previews.forEach((url) => URL.revokeObjectURL(url)),
        [previews],
    );

    const room = MAX_KEGIATAN_PHOTOS - photos.length - files.length;
    const box = size === 'sm' ? 'size-10' : 'size-20';

    const thumb = (src: string, key: string, onRemove: () => void) => (
        <div
            key={key}
            className={cn(
                'relative shrink-0 overflow-hidden rounded-md border border-border bg-muted',
                box,
            )}
        >
            <a href={src} target="_blank" rel="noreferrer" title="Lihat foto">
                <img
                    src={src}
                    alt="Eviden kegiatan"
                    className="size-full object-cover"
                />
            </a>
            {!disabled && (
                <button
                    type="button"
                    onClick={onRemove}
                    className="absolute top-0.5 right-0.5 flex size-4 items-center justify-center rounded-full bg-black/60 text-white"
                    aria-label="Hapus foto"
                >
                    <X className="size-3" />
                </button>
            )}
        </div>
    );

    if (disabled && photos.length === 0 && files.length === 0) {
        return <span className="text-[11px] text-muted-foreground">-</span>;
    }

    return (
        <div className="flex flex-wrap items-center gap-1.5">
            <input
                ref={input}
                type="file"
                accept="image/*"
                multiple
                className="hidden"
                onChange={(event) => {
                    const picked = event.target.files;
                    const limit = room;
                    void prepareImageFiles(picked, limit).then((ready) => {
                        if (ready.length > 0) {
                            onChange(photos, [...files, ...ready]);
                        }
                    });
                    event.target.value = '';
                }}
            />
            {photos.map((photo) =>
                thumb(photo.url, photo.path, () =>
                    onChange(
                        photos.filter((p) => p.path !== photo.path),
                        files,
                    ),
                ),
            )}
            {previews.map((src, index) =>
                thumb(src, src, () =>
                    onChange(
                        photos,
                        files.filter((_, i) => i !== index),
                    ),
                ),
            )}
            {!disabled && room > 0 && (
                <button
                    type="button"
                    onClick={() => input.current?.click()}
                    className={cn(
                        'flex shrink-0 flex-col items-center justify-center gap-0.5 rounded-md border border-dashed border-border text-[10px] text-muted-foreground transition hover:bg-muted/50',
                        box,
                        required &&
                            photos.length + files.length === 0 &&
                            REQUIRED_BOX,
                    )}
                    aria-label="Tambah foto eviden"
                    title={`Tambah foto eviden (maks. ${MAX_KEGIATAN_PHOTOS})`}
                >
                    <ImagePlus className="size-4" />
                    {size === 'md' && 'Foto'}
                </button>
            )}
        </div>
    );
}
