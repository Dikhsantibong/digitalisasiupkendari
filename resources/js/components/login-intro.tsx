import { useEffect, useState } from 'react';
import type { CSSProperties } from 'react';
import { clearLoginIntro, hasLoginIntro } from '@/lib/login-intro';
import { cn } from '@/lib/utils';

/** The two rings draw themselves closed (login-ring in app.css). */
const DRAW_MS = 1250;
/** The circle opens onto the Beranda (login-iris in app.css). */
const OPEN_MS = 700;

/** Radius of the hole in `.login-iris` before it opens. */
const HOLE_PX = 52;

type Phase = 'hidden' | 'drawing' | 'opening';

function prefersReducedMotion(): boolean {
    try {
        return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    } catch {
        return false;
    }
}

/** How far the hole must grow to reach the corners of this screen. */
function irisScale(): number {
    return (
        (Math.hypot(window.innerWidth, window.innerHeight) / 2 / HOLE_PX) * 1.05
    );
}

/**
 * Full-screen circle animation on the first page after login, before the
 * Beranda (user, 2026-12-23, instead of the logo animation) — desktop and
 * phone. A tap / click, Esc or Enter opens it at once; with "reduce motion" it
 * is not shown. Only transform and opacity move, so it stays smooth while the
 * Beranda loads underneath.
 */
export function LoginIntro() {
    // Decided on the first render, so the Beranda does not flash first.
    const [phase, setPhase] = useState<Phase>(() =>
        hasLoginIntro() && !prefersReducedMotion() ? 'drawing' : 'hidden',
    );

    // Shown once: cleared after mount (not in the initializer, which React
    // may call twice).
    useEffect(() => {
        clearLoginIntro();
    }, []);

    useEffect(() => {
        if (phase === 'hidden') {
            return;
        }

        const timer = window.setTimeout(
            () => setPhase(phase === 'drawing' ? 'opening' : 'hidden'),
            phase === 'drawing' ? DRAW_MS : OPEN_MS,
        );
        const skip = (event: KeyboardEvent) => {
            if (event.key === 'Escape' || event.key === 'Enter') {
                setPhase('opening');
            }
        };
        window.addEventListener('keydown', skip);

        return () => {
            window.clearTimeout(timer);
            window.removeEventListener('keydown', skip);
        };
    }, [phase]);

    if (phase === 'hidden') {
        return null;
    }

    return (
        <div
            role="status"
            aria-label="Memuat Beranda"
            onClick={() => setPhase('opening')}
            className={cn(
                'fixed inset-0 z-[200] flex cursor-pointer items-center justify-center overflow-hidden',
                phase === 'opening' && 'login-opening pointer-events-none',
            )}
            style={{ '--iris-scale': irisScale() } as CSSProperties}
        >
            <div className="login-iris absolute inset-0" />
            <div className="login-lens relative size-[108px] rounded-full bg-white">
                <Ring className="inset-0 border-[3px] text-primary" />
                <Ring className="inset-[13px] -scale-x-100 border-2 text-amber-400 [--ring-delay:120ms] [--ring-width:2px]" />
            </div>
        </div>
    );
}

/** A faint track, and the line that closes over it: two half circles turning into view. */
function Ring({ className }: { className: string }) {
    return (
        <div
            className={cn('absolute rounded-full border-current/15', className)}
        >
            {(['first', 'second'] as const).map((half) => (
                <span key={half} className={`login-ring-half is-${half}`}>
                    <span />
                </span>
            ))}
        </div>
    );
}
