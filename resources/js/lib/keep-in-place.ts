/** Every element around `element` that can scroll up and down, from the inside out. */
function scrollersAround(element: HTMLElement): Element[] {
    const scrollers: Element[] = [];

    for (
        let parent = element.parentElement;
        parent && parent !== document.body;
        parent = parent.parentElement
    ) {
        if (
            /auto|scroll/.test(getComputedStyle(parent).overflowY) &&
            parent.scrollHeight > parent.clientHeight + 1
        ) {
            scrollers.push(parent);
        }
    }

    return [
        ...scrollers,
        document.scrollingElement ?? document.documentElement,
    ];
}

/**
 * Holds an element where it is on the screen while the mouse button is down.
 * The first change of a sheet brings up the draft notice and "Ada perubahan
 * belum disimpan" above the table: the table then jumps about 100 px, and a
 * drag goes on in another row. The page is scrolled along; what a short page
 * cannot scroll is made up on the table until the button is released.
 *
 * `check` puts it back at once, `release` lets go.
 */
export function keepInPlace(element: HTMLElement) {
    const scrollers = scrollersAround(element);
    const table = element.closest('table');
    const scrolled = () =>
        scrollers.reduce((sum, scroller) => sum + scroller.scrollTop, 0);
    const position = () => element.getBoundingClientRect().top;

    let top = position();
    let scroll = scrolled();
    let lift = 0;
    let frame = 0;

    const check = () => {
        const moved = position() - top;

        // A page the user scrolls moves the element as far as it scrolls: that is no jump.
        if (Math.abs(moved + scrolled() - scroll) > 1 && Math.abs(moved) > 1) {
            for (const scroller of [...scrollers].reverse()) {
                const rest = position() - top;

                if (Math.abs(rest) > 1) {
                    scroller.scrollTop += rest;
                }
            }

            const rest = position() - top;

            if (table && Math.abs(rest) > 1) {
                lift += rest;
                table.style.transform = `translateY(${-lift}px)`;
            }
        }

        top = position();
        scroll = scrolled();
    };

    const watch = () => {
        check();
        frame = requestAnimationFrame(watch);
    };
    frame = requestAnimationFrame(watch);

    return {
        check,
        release: () => {
            cancelAnimationFrame(frame);

            if (table && lift !== 0) {
                table.style.transform = '';
            }
        },
    };
}
