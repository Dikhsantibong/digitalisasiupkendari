import { useCallback } from 'react';

/** Thumbnail of a photo that was picked but not saved yet; a tap opens it in the photo viewer. */
export function FilePreviewThumb({
    file,
    alt,
    className,
}: {
    file: File;
    alt?: string;
    className?: string;
}) {
    // The address lives exactly as long as the image shows this file, so it still opens in the viewer.
    // Kept between renders, or the picture would flicker.
    const show = useCallback(
        (image: HTMLImageElement) => {
            const url = URL.createObjectURL(file);
            image.src = url;

            return () => URL.revokeObjectURL(url);
        },
        [file],
    );

    return (
        <img
            ref={show}
            data-photo
            alt={alt ?? file.name}
            className={className}
        />
    );
}
