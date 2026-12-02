import { useEffect, useMemo } from 'react';

/**
 * Renders a thumbnail for a pending `File` while properly revoking its object URL
 * and memoizing across unrelated component re-renders so previews never flicker.
 */
export function FilePreviewThumb({
    file,
    alt,
    className,
}: {
    file: File;
    alt?: string;
    className?: string;
}) {
    const url = useMemo(() => URL.createObjectURL(file), [file]);

    useEffect(() => () => URL.revokeObjectURL(url), [url]);

    return <img src={url} alt={alt ?? file.name} className={className} />;
}
