import { useCallback, useEffect, useRef } from 'react';
import type { MouseEvent, PointerEvent } from 'react';
import { keepInPlace } from '@/lib/keep-in-place';

type Status = string | boolean;
type Point = { x: number; y: number };

/** Pixels between two looks at what lies under the path of the cursor: less than any cell. */
const STEP = 6;

/**
 * Tells every element on the line between two points that the cursor passed it.
 * A fast mouse reports a point every few cells; the ones in between would
 * otherwise be left out.
 */
function passOver(from: Point, to: Point) {
    const steps = Math.max(
        1,
        Math.ceil(Math.hypot(to.x - from.x, to.y - from.y) / STEP),
    );
    let last: Element | null = null;

    for (let step = 1; step <= steps; step++) {
        const element = document.elementFromPoint(
            from.x + ((to.x - from.x) * step) / steps,
            from.y + ((to.y - from.y) * step) / steps,
        );

        if (element && element !== last) {
            element.dispatchEvent(
                new window.PointerEvent('pointermove', { bubbles: true }),
            );
        }

        last = element;
    }
}

export type DragCell<T extends Status> = {
    /** The status the cell has now. */
    value: T;
    /** The status a click gives it; a drag hands this one on to every cell it passes. */
    next: T;
    /** Gives the cell that status. */
    apply: (status: T) => void;
    /** Only cells of the same group join a drag, e.g. "rencana" or "realisasi". */
    group?: string;
    /** The cell keeps its status: a click still reaches `apply` (which may say why), a drag passes it over. */
    locked?: boolean;
};

/**
 * Click or drag over the cells of a schedule, as on the Absensi (user,
 * 2026-12-31): the first cell gets its next status and every cell the cursor
 * passes while the button is down gets the same one. Spread the result on the
 * cell in place of its onClick:
 *
 *   const dragCell = useDragCells(can_write);
 *   <td {...dragCell({ value: on, next: !on, apply: () => toggle(id, day) })}>
 *
 * `apply` runs at most once per cell and drag, and only on a cell with another
 * status, so a plain toggle will do. It must update the state from its current
 * value (`setRows((rows) => …)`): one drag changes several cells between two
 * renders. A finger scrolls the table, so touch only taps. The cell stays under
 * the cursor although the first change brings up notices above the table.
 */
export function useDragCells(enabled = true) {
    const drag = useRef<{
        status: Status;
        group?: string;
        seen: Set<EventTarget>;
        at: Point;
    } | null>(null);
    const mouse = useRef(false);
    const hold = useRef<ReturnType<typeof keepInPlace> | null>(null);

    useEffect(() => {
        const stop = () => {
            drag.current = null;
            hold.current?.release();
            hold.current = null;
        };
        const move = (event: globalThis.PointerEvent) => {
            const current = drag.current;

            // Our own events of `passOver` come by here too.
            if (!current || !event.isTrusted || event.buttons !== 1) {
                return;
            }

            const to = { x: event.clientX, y: event.clientY };
            hold.current?.check();
            passOver(current.at, to);
            current.at = to;
        };
        window.addEventListener('pointermove', move, true);
        window.addEventListener('pointerup', stop);
        window.addEventListener('pointercancel', stop);

        return () => {
            stop();
            window.removeEventListener('pointermove', move, true);
            window.removeEventListener('pointerup', stop);
            window.removeEventListener('pointercancel', stop);
        };
    }, []);

    return useCallback(
        <T extends Status>({
            value,
            next,
            apply,
            group,
            locked = false,
        }: DragCell<T>) =>
            enabled
                ? {
                      onPointerDown: (event: PointerEvent<HTMLElement>) => {
                          mouse.current = event.pointerType === 'mouse';

                          if (!mouse.current || event.button !== 0) {
                              return;
                          }

                          // No text selection while dragging.
                          event.preventDefault();
                          hold.current?.release();
                          hold.current = keepInPlace(event.currentTarget);

                          if (!locked) {
                              drag.current = {
                                  status: next,
                                  group,
                                  seen: new Set([event.currentTarget]),
                                  at: { x: event.clientX, y: event.clientY },
                              };
                          }

                          apply(next);
                      },
                      onPointerMove: (event: PointerEvent<HTMLElement>) => {
                          const current = drag.current;

                          if (
                              !current ||
                              event.isTrusted ||
                              current.group !== group ||
                              current.seen.has(event.currentTarget)
                          ) {
                              return;
                          }

                          current.seen.add(event.currentTarget);

                          if (!locked && current.status !== value) {
                              apply(current.status as T);
                          }
                      },
                      // The mouse is done on press; this is a tap or the keyboard.
                      onClick: (event: MouseEvent<HTMLElement>) => {
                          if (!mouse.current || event.detail === 0) {
                              apply(next);
                          }
                      },
                  }
                : {},
        [enabled],
    );
}
