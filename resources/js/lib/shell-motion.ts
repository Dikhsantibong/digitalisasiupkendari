/**
 * Screen-to-screen motion of the phone shell (user, 2026-12-23: "animasi pop up
 * dan smooth"). It uses the browser's View Transitions through Inertia's
 * `viewTransition`, so the outgoing and incoming screens move together on the
 * compositor while the footer stays put; app.css holds the keyframes per kind.
 *
 * - open / close — Semua Menu pops up from its footer button and back into it;
 * - page / back  — a page opened from a menu, and its back arrow;
 * - tab          — any other footer tab.
 */
export type ShellMotion = 'open' | 'close' | 'page' | 'back' | 'tab';

let running: ViewTransition | null = null;

const play = (kind: ShellMotion) => (transition: ViewTransition) => {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        transition.skipTransition();

        return;
    }

    const root = document.documentElement;

    // Set right after the start, before the browser captures the old screen.
    running = transition;
    root.dataset.shellMotion = kind;

    const done = () => {
        // A newer transition took over: it owns the attribute now.
        if (running === transition) {
            running = null;
            delete root.dataset.shellMotion;
        }
    };

    transition.finished.then(done, done);
};

/** Pass to the `viewTransition` of an Inertia Link / visit. */
export const SHELL_MOTION: Record<
    ShellMotion,
    (transition: ViewTransition) => void
> = {
    open: play('open'),
    close: play('close'),
    page: play('page'),
    back: play('back'),
    tab: play('tab'),
};

/**
 * True while a transition moves the screens. A home view mounted without one
 * (older browser, the phone's own back button) plays a CSS entrance instead.
 */
export function isShellMoving(): boolean {
    return running !== null;
}
