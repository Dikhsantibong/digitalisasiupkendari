/**
 * The touch of the photo viewer: pinch, double tap or wheel to zoom, drag to
 * look around, swipe to the next photo, swipe up or down to close. It writes the
 * transforms itself, so a moving finger never waits for React.
 */
type Point = { x: number; y: number };
type View = Point & { scale: number };

const MAX_SCALE = 5;
const TAP_SCALE = 2.5;
/** Between two photos while swiping. */
const GAP = 24;
const HOME: View = { x: 0, y: 0, scale: 1 };

const distance = (a: Point, b: Point) => Math.hypot(a.x - b.x, a.y - b.y);
const middle = (a: Point, b: Point) => ({
    x: (a.x + b.x) / 2,
    y: (a.y + b.y) / 2,
});
const clamp = (value: number, limit: number) =>
    Math.min(limit, Math.max(-limit, value));

export type PhotoGestures = {
    /** To another photo; past the first or last one nothing happens. */
    go: (step: number) => void;
    toggleZoom: () => void;
    /** Back to the whole picture while the viewer closes; true when it was enlarged. */
    reset: () => boolean;
    detach: () => void;
};

export function attachPhotoGestures({
    surface,
    stage,
    track,
    backdrop,
    count,
    start,
    onIndex,
    onZoom,
    onClose,
}: {
    /** Takes the touches: the whole screen. */
    surface: HTMLElement;
    /** Where a picture fits: the screen without the bar. */
    stage: HTMLElement;
    /** The photos side by side. */
    track: HTMLElement;
    backdrop: HTMLElement;
    count: number;
    start: number;
    onIndex: (index: number) => void;
    onZoom: (zoomed: boolean) => void;
    onClose: () => void;
}): PhotoGestures {
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    const pointers = new Map<number, Point>();
    let index = start;
    let view = HOME;
    let mode: 'none' | 'press' | 'swipe' | 'close' | 'look' | 'pinch' = 'none';
    let from: Point & { time: number } = { x: 0, y: 0, time: 0 };
    let base = HOME;
    let spread = 1;
    let lastTap: (Point & { time: number }) | null = null;
    /** The second click of a double click on the thumbnail lands on the viewer. */
    const readyAt = performance.now() + 350;

    const picture = () =>
        track.children[index]?.querySelector<HTMLElement>('[data-picture]') ??
        null;

    /** A point on the screen, measured from the centre of the picture. */
    const local = (point: Point): Point => {
        const rect = stage.getBoundingClientRect();

        return {
            x: point.x - rect.left - rect.width / 2,
            y: point.y - rect.top - rect.height / 2,
        };
    };

    const move = (element: HTMLElement, transform: string, smooth: boolean) => {
        element.style.transition =
            smooth && !reduced.matches
                ? 'transform 0.3s cubic-bezier(0.2, 0.8, 0.2, 1)'
                : 'none';
        element.style.transform = transform;
    };

    const showTrack = (offset: number, smooth: boolean) =>
        move(
            track,
            `translate3d(${offset - index * (stage.clientWidth + GAP)}px, 0, 0)`,
            smooth,
        );

    const show = (next: View, smooth: boolean) => {
        const element = picture();
        const wasZoomed = view.scale > 1;
        view = next;

        if (element) {
            move(
                element,
                next === HOME
                    ? ''
                    : `translate3d(${next.x}px, ${next.y}px, 0) scale(${next.scale})`,
                smooth,
            );
        }

        if (next.scale > 1 !== wasZoomed) {
            onZoom(next.scale > 1);
        }
    };

    /** The picture never leaves an empty edge while it is larger than the screen. */
    const inside = (next: View): View => {
        const element = picture();

        if (!element || next.scale <= 1.02) {
            return HOME;
        }

        const width = element.offsetWidth * next.scale - stage.clientWidth;
        const height = element.offsetHeight * next.scale - stage.clientHeight;

        return {
            scale: next.scale,
            x: clamp(next.x, Math.max(0, width / 2)),
            y: clamp(next.y, Math.max(0, height / 2)),
        };
    };

    /** Zooms while the spot under the finger or cursor stays where it is. */
    const zoomAt = (
        origin: View,
        scale: number,
        spot: Point,
        to = spot,
    ): View => ({
        scale,
        x: to.x - ((spot.x - origin.x) * scale) / origin.scale,
        y: to.y - ((spot.y - origin.y) * scale) / origin.scale,
    });

    const toggleZoom = (spot: Point = { x: 0, y: 0 }) =>
        show(
            view.scale > 1 ? HOME : inside(zoomAt(view, TAP_SCALE, spot)),
            true,
        );

    const go = (step: number) => {
        const next = index + step;

        if (next >= 0 && next < count) {
            show(HOME, true);
            index = next;
            onIndex(next);
        }

        showTrack(0, true);
    };

    const settle = () => {
        show(HOME, true);
        showTrack(0, true);
        backdrop.style.opacity = '';
    };

    const press = (point: Point) => {
        mode = 'press';
        from = { ...point, time: performance.now() };
        base = view;
    };

    const onDown = (event: PointerEvent) => {
        if (
            event.button !== 0 ||
            pointers.size === 2 ||
            (event.target as Element).closest('button, a')
        ) {
            return;
        }

        surface.setPointerCapture(event.pointerId);
        pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });

        const [first, second] = [...pointers.values()];

        if (!second) {
            press(first);

            return;
        }

        if (mode === 'swipe' || mode === 'close') {
            settle();
        }

        mode = 'pinch';
        from = { ...middle(first, second), time: 0 };
        spread = Math.max(1, distance(first, second));
        base = view;
    };

    const onMove = (event: PointerEvent) => {
        if (!pointers.has(event.pointerId)) {
            return;
        }

        pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });

        const [first, second] = [...pointers.values()];

        if (mode === 'pinch' && second) {
            const scale = Math.min(
                MAX_SCALE,
                Math.max(0.8, (base.scale * distance(first, second)) / spread),
            );

            show(
                zoomAt(base, scale, local(from), local(middle(first, second))),
                false,
            );

            return;
        }

        const x = first.x - from.x;
        const y = first.y - from.y;

        if (mode === 'press' && Math.hypot(x, y) > 8) {
            mode =
                view.scale > 1
                    ? 'look'
                    : Math.abs(x) > Math.abs(y)
                      ? 'swipe'
                      : 'close';
        }

        if (mode === 'look') {
            show(inside({ ...base, x: base.x + x, y: base.y + y }), false);
        } else if (mode === 'swipe') {
            const atEnd = x > 0 ? index === 0 : index === count - 1;
            showTrack(atEnd ? x / 4 : x, false);
        } else if (mode === 'close') {
            const away = Math.min(1, Math.abs(y) / stage.clientHeight);
            show({ x: x / 3, y, scale: 1 - away * 0.25 }, false);
            backdrop.style.opacity = String(1 - away * 1.2);
        }
    };

    const tap = (event: PointerEvent) => {
        const point = { x: event.clientX, y: event.clientY };
        const rect = picture()?.getBoundingClientRect();
        const now = performance.now();

        if (
            !rect ||
            point.x < rect.left ||
            point.x > rect.right ||
            point.y < rect.top ||
            point.y > rect.bottom
        ) {
            onClose();
        } else if (event.pointerType === 'mouse') {
            toggleZoom(local(point));
        } else if (
            lastTap &&
            now - lastTap.time < 320 &&
            distance(lastTap, point) < 40
        ) {
            lastTap = null;
            toggleZoom(local(point));
        } else {
            lastTap = { ...point, time: now };
        }
    };

    const onUp = (event: PointerEvent) => {
        const point = pointers.get(event.pointerId);

        if (!point) {
            return;
        }

        pointers.delete(event.pointerId);

        const [left] = pointers.values();

        if (mode === 'pinch') {
            show(inside(view), true);

            if (left) {
                press(left);
            }

            // The finger that stays may look around; lifting it is no tap.
            mode = left && view.scale > 1 ? 'look' : 'none';

            return;
        }

        const x = point.x - from.x;
        const y = point.y - from.y;
        const quick = performance.now() - from.time < 280;
        const ended = mode;
        mode = 'none';

        if (event.type === 'pointercancel') {
            if (ended !== 'look') {
                settle();
            }
        } else if (ended === 'press') {
            if (quick && performance.now() > readyAt) {
                tap(event);
            }
        } else if (ended === 'swipe') {
            const far =
                Math.abs(x) > stage.clientWidth / 4 ||
                (quick && Math.abs(x) > 30);
            go(far ? -Math.sign(x) : 0);
        } else if (ended === 'close') {
            if (Math.abs(y) > 110 || (quick && Math.abs(y) > 45)) {
                onClose();
            } else {
                settle();
            }
        }
    };

    const onWheel = (event: WheelEvent) => {
        event.preventDefault();

        const speed = event.ctrlKey ? 0.01 : 0.002;
        const scale = Math.min(
            MAX_SCALE,
            Math.max(1, view.scale * Math.exp(-event.deltaY * speed)),
        );

        show(
            inside(
                zoomAt(
                    view,
                    scale,
                    local({ x: event.clientX, y: event.clientY }),
                ),
            ),
            false,
        );
    };

    const resized = new ResizeObserver(() => {
        showTrack(0, false);
        show(inside(view), false);
    });

    showTrack(0, false);
    resized.observe(stage);
    surface.addEventListener('pointerdown', onDown);
    surface.addEventListener('pointermove', onMove);
    surface.addEventListener('pointerup', onUp);
    surface.addEventListener('pointercancel', onUp);
    surface.addEventListener('wheel', onWheel, { passive: false });

    return {
        go,
        toggleZoom: () => toggleZoom(),
        reset: () => {
            const enlarged = view.scale > 1;
            show(HOME, true);

            return enlarged;
        },
        detach: () => {
            resized.disconnect();
            surface.removeEventListener('pointerdown', onDown);
            surface.removeEventListener('pointermove', onMove);
            surface.removeEventListener('pointerup', onUp);
            surface.removeEventListener('pointercancel', onUp);
            surface.removeEventListener('wheel', onWheel);
        },
    };
}
