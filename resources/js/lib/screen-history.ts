/**
 * The phone's back button closes what is open over the page (a photo, the
 * camera) instead of leaving the page or the installed app: opening adds an
 * entry to the history. Inertia must not see that entry go, because it would
 * build the page again and the form being filled in would be lost.
 */
let close: (() => void) | null = null;

/** On the way back from the entry; called once it is gone. */
let left: (() => void) | null = null;

const isScreenEntry = (state: unknown): boolean =>
    typeof state === 'object' && state !== null && 'overPage' in state;

function onPopState(event: PopStateEvent) {
    const onEntry = isScreenEntry(event.state);

    if (!close && !left && !onEntry) {
        return;
    }

    event.stopImmediatePropagation();

    if (onEntry) {
        // "Forward" to a screen that is closed: stay on the page.
        left ??= () => undefined;
        window.history.back();

        return;
    }

    const done = left ?? close;

    left = null;
    close = null;
    done?.();
}

// While this file loads, so before Inertia adds its own listener.
if (typeof window !== 'undefined') {
    window.addEventListener('popstate', onPopState, true);
}

/** False when another screen is still open or closing: then nothing may be opened. */
export function openScreen(onClose: () => void): boolean {
    if (close || left) {
        return false;
    }

    window.history.pushState({ overPage: true }, '');
    close = onClose;

    return true;
}

/** Closes the open screen at once; resolves when the history is the page's own again. */
export function closeScreen(): Promise<void> {
    const onClose = close;

    if (!onClose) {
        return Promise.resolve();
    }

    close = null;
    onClose();

    if (!isScreenEntry(window.history.state)) {
        return Promise.resolve();
    }

    return new Promise((resolve) => {
        left = resolve;
        window.history.back();
    });
}
