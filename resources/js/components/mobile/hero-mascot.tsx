import { useEffect, useState } from 'react';
import { isImageReady, keepImage } from '@/lib/keep-image';
import { cn } from '@/lib/utils';

/** First frame (≈14 KB): what the Beranda shows right away. */
export const STILL_SRC = '/images/mobile/mascot-still.webp';

/** The user's animated mascot (30 frames, 3 s loop, ≈270 KB): fetched once the page is idle, then cached. */
const ANIMATED_SRC = '/images/mobile/mascot.webp';

/**
 * The PLN worker on the phone Beranda header (user, 2026-12-22). The source
 * frames cut the arms at their left & right edges and the body at the bottom:
 * the header places it flush right and a little below the bottom (so the
 * float never shows a cut) and the left edge fades out. Keeps the
 * first paint light: the still frame shows at once and the animated WebP is
 * swapped in after the page settles. With "reduce motion" it stays still and
 * does not float. Back on Beranda, the animation loaded before shows at once.
 */
export function HeroMascot({ className }: { className?: string }) {
    const [src, setSrc] = useState(() =>
        isImageReady(ANIMATED_SRC) ? ANIMATED_SRC : STILL_SRC,
    );

    useEffect(() => {
        if (
            isImageReady(ANIMATED_SRC) ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches
        ) {
            return;
        }

        let cancelled = false;
        const load = () => {
            const show = () => {
                if (!cancelled) {
                    setSrc(ANIMATED_SRC);
                }
            };
            const image = keepImage(ANIMATED_SRC);

            if (isImageReady(ANIMATED_SRC)) {
                show();
            } else {
                image.addEventListener('load', show, { once: true });
            }
        };

        if (typeof window.requestIdleCallback === 'function') {
            const id = window.requestIdleCallback(load, { timeout: 2500 });

            return () => {
                cancelled = true;
                window.cancelIdleCallback(id);
            };
        }

        const timer = window.setTimeout(load, 1200);

        return () => {
            cancelled = true;
            window.clearTimeout(timer);
        };
    }, []);

    return (
        <img
            src={src}
            alt=""
            aria-hidden
            width={180}
            height={320}
            decoding="sync"
            draggable={false}
            className={cn(
                'pointer-events-none select-none motion-safe:animate-hero-float',
                // The source frames cut the waving hand at their left edge: fade that edge instead of a hard line.
                '[mask-image:linear-gradient(90deg,transparent_0,#000_15%)] [-webkit-mask-image:linear-gradient(90deg,transparent_0,#000_15%)]',
                className,
            )}
        />
    );
}
