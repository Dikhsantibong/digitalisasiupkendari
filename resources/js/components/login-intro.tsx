import { useEffect, useState } from 'react';
import { clearLoginIntro, hasLoginIntro } from '@/lib/login-intro';
import { cn } from '@/lib/utils';

/** The animation (30 frames × 100 ms, played once). */
const ANIMATION_MS = 2900;
/** The final logo stays this long before the fade. */
const HOLD_MS = 500;
const FADE_MS = 450;
/** Gives up when the animation has not loaded by then (slow connection). */
const LOAD_TIMEOUT_MS = 4000;

const ANIMATION_SRC = '/images/login-intro.webp';
/** The last frame, swapped in when the animation ends (a browser may loop it). */
const STILL_SRC = '/images/login-intro-still.webp';

type Phase = 'hidden' | 'loading' | 'playing' | 'still' | 'leaving';

function prefersReducedMotion(): boolean {
    try {
        return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    } catch {
        return false;
    }
}

/**
 * Full-screen PLN logo animation on the first page after login, before the
 * Beranda (user, 2026-12-22) — desktop and phone. A tap / click or Esc skips
 * it; with "reduce motion" it is not shown.
 */
export function LoginIntro() {
    // Decided on the first render, so the Beranda does not flash first.
    const [phase, setPhase] = useState<Phase>(() =>
        hasLoginIntro() && !prefersReducedMotion() ? 'loading' : 'hidden',
    );

    // Shown once: cleared after mount (not in the initializer, which React
    // may call twice).
    useEffect(() => {
        clearLoginIntro();
    }, []);

    useEffect(() => {
        const next: Partial<Record<Phase, [Phase, number]>> = {
            loading: ['leaving', LOAD_TIMEOUT_MS],
            playing: ['still', ANIMATION_MS],
            still: ['leaving', HOLD_MS],
            leaving: ['hidden', FADE_MS],
        };
        const step = next[phase];

        if (!step) {
            return;
        }

        const timer = window.setTimeout(() => setPhase(step[0]), step[1]);

        return () => window.clearTimeout(timer);
    }, [phase]);

    useEffect(() => {
        if (phase === 'hidden') {
            return;
        }

        const skip = (event: KeyboardEvent) => {
            if (event.key === 'Escape' || event.key === 'Enter') {
                setPhase((current) =>
                    current === 'hidden' ? current : 'leaving',
                );
            }
        };
        window.addEventListener('keydown', skip);

        return () => window.removeEventListener('keydown', skip);
    }, [phase]);

    if (phase === 'hidden') {
        return null;
    }

    return (
        <div
            role="status"
            aria-label="Memuat Beranda"
            onClick={() => setPhase('leaving')}
            className={cn(
                'fixed inset-0 z-[200] flex cursor-pointer items-center justify-center bg-white transition-opacity ease-out',
                phase === 'leaving' && 'pointer-events-none opacity-0',
            )}
            style={{ transitionDuration: `${FADE_MS}ms` }}
        >
            <img
                src={
                    phase === 'still' || phase === 'leaving'
                        ? STILL_SRC
                        : ANIMATION_SRC
                }
                alt=""
                draggable={false}
                onLoad={() =>
                    setPhase((current) =>
                        current === 'loading' ? 'playing' : current,
                    )
                }
                onError={() => setPhase('leaving')}
                className="aspect-video w-full max-w-[720px] object-contain select-none"
            />
            {/* Preloads the last frame for the swap. */}
            <link rel="preload" as="image" href={STILL_SRC} />
        </div>
    );
}
