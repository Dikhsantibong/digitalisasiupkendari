/**
 * Touch feedback of the phone shell (user, 2026-12-23: "saat klik button harusnya
 * ada feel premium"): a pressed control sinks a little at once and springs back
 * when it is let go. One listener serves every page, so pages need no classes.
 *
 * It runs through the Web Animations API: nothing is written on the element, so
 * its own transitions and `active:` styles are untouched, and clicks are never
 * delayed or prevented.
 */
const PRESSABLE =
    'button, a[href], summary, [role="button"], [role="tab"], [role="radio"], [role="option"]';

/** How long a quick tap stays visibly pressed. */
const MIN_PRESS = 90;

type Press = { element: Element; animation: Animation; since: number };

/** Every side sinks by about the same few pixels: a small button more, a wide card barely. */
function pressedScale(rect: DOMRect): number {
    return Math.max(0.92, 1 - 7 / Math.max(rect.width, rect.height));
}

function pressable(target: EventTarget | null): Element | null {
    const element =
        target instanceof Element ? target.closest(PRESSABLE) : null;

    if (
        !element ||
        element.matches(':disabled, [aria-disabled="true"], [data-no-press]')
    ) {
        return null;
    }

    return element;
}

/** Starts the feedback; returns the function that stops it. */
export function installPressFeedback(): () => void {
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    let press: Press | null = null;
    let timer = 0;

    const release = () => {
        const current = press;

        if (!current) {
            return;
        }

        press = null;
        window.clearTimeout(timer);

        const spring = () => {
            const { scale, filter } = getComputedStyle(current.element);

            current.animation.cancel();
            current.element.animate(
                [
                    { scale, filter },
                    { scale: '1', filter: 'brightness(1)' },
                ],
                { duration: 380, easing: 'cubic-bezier(0.34, 1.7, 0.5, 1)' },
            );
        };
        const wait = MIN_PRESS - (performance.now() - current.since);

        if (wait > 0) {
            window.setTimeout(spring, wait);
        } else {
            spring();
        }
    };

    const onDown = (event: PointerEvent) => {
        release();

        const element = event.button === 0 ? pressable(event.target) : null;

        if (!element || reduced.matches || !('animate' in element)) {
            return;
        }

        const rect = element.getBoundingClientRect();

        // A backdrop or a whole-screen control is not a button to the eye.
        if (rect.height > window.innerHeight * 0.6) {
            return;
        }

        press = {
            element,
            since: performance.now(),
            animation: element.animate(
                [
                    { scale: '1', filter: 'brightness(1)' },
                    {
                        scale: String(pressedScale(rect)),
                        filter: 'brightness(0.95)',
                    },
                ],
                { duration: 110, easing: 'ease-out', fill: 'forwards' },
            ),
        };
        // Safety net: no release event reaches us when the page takes over the touch.
        timer = window.setTimeout(release, 1500);
    };

    const events = ['pointerup', 'pointercancel', 'dragstart'] as const;
    const root = document.documentElement;
    const highlight = root.style.getPropertyValue(
        '-webkit-tap-highlight-color',
    );

    // The browser's own grey tap flash would show through the feedback.
    root.style.setProperty('-webkit-tap-highlight-color', 'transparent');
    document.addEventListener('pointerdown', onDown, { passive: true });
    events.forEach((name) => document.addEventListener(name, release));

    return () => {
        release();
        document.removeEventListener('pointerdown', onDown);
        events.forEach((name) => document.removeEventListener(name, release));
        root.style.setProperty('-webkit-tap-highlight-color', highlight);
    };
}
