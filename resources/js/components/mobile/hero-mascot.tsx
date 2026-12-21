import { useEffect, useState } from 'react';
import { cn } from '@/lib/utils';

/** First frame (≈14 KB): what the Beranda shows right away. */
const STILL_SRC = '/images/mobile/mascot-still.webp';

/** The user's animated mascot (30 frames, 3 s loop, ≈270 KB): fetched once the page is idle, then cached. */
const ANIMATED_SRC = '/images/mobile/mascot.webp';

/**
 * The PLN worker on the phone Beranda header (user, 2026-12-22). The source
 * frames cut the arms at their left & right edges and the body at the bottom:
 * the header places it flush right and a little below the bottom (so the
 * float never shows a cut) and the left edge fades out. Keeps the
 * first paint light: the still frame shows at once and the animated WebP is
 * swapped in after the page settles. With "reduce motion" it stays still and
 * does not float.
 */
export function HeroMascot({ className }: { className?: string }) {
    const [src, setSrc] = useState(STILL_SRC);

    useEffect(() => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        let cancelled = false;
        const load = () => {
            const image = new Image();
            image.decoding = 'async';
            image.onload = () => {
                if (!cancelled) {
                    setSrc(ANIMATED_SRC);
                }
            };
            image.src = ANIMATED_SRC;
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
            decoding="async"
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
