import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

/** Drafts older than this are dropped instead of restored. */
const MAX_AGE_MS = 14 * 24 * 60 * 60 * 1000;
const DB_NAME = 'kit-sipp-drafts';
const STORE = 'drafts';
const PREFIX = 'v1';

type StoredDraft = { savedAt: number; value: unknown };

/**
 * A comparable fingerprint of the input: photos (File/Blob) count by name,
 * size and date, so picking one makes the page "changed".
 */
function fingerprint(value: unknown): string {
    return JSON.stringify(value, (_key, item: unknown) => {
        if (typeof File !== 'undefined' && item instanceof File) {
            return { __file: [item.name, item.size, item.lastModified] };
        }

        if (typeof Blob !== 'undefined' && item instanceof Blob) {
            return { __blob: [item.type, item.size] };
        }

        return item;
    });
}

let dbPromise: Promise<IDBDatabase | null> | null = null;

/** The drafts database (IndexedDB keeps the photos too); null when blocked. */
function database(): Promise<IDBDatabase | null> {
    if (dbPromise !== null) {
        return dbPromise;
    }

    dbPromise = new Promise((resolve) => {
        try {
            if (typeof indexedDB === 'undefined') {
                resolve(null);

                return;
            }

            const request = indexedDB.open(DB_NAME, 1);
            request.onupgradeneeded = () => {
                request.result.createObjectStore(STORE);
            };
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => resolve(null);
            request.onblocked = () => resolve(null);
        } catch {
            resolve(null);
        }
    });

    return dbPromise;
}

async function run<T>(
    mode: IDBTransactionMode,
    action: (store: IDBObjectStore) => IDBRequest<T>,
): Promise<T | null> {
    const db = await database();

    if (db === null) {
        return null;
    }

    return new Promise((resolve) => {
        try {
            const request = action(
                db.transaction(STORE, mode).objectStore(STORE),
            );
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => resolve(null);
        } catch {
            // Quota full, a value that cannot be cloned…: the page keeps working without a draft.
            resolve(null);
        }
    });
}

async function read(storageKey: string): Promise<StoredDraft | null> {
    const draft = (await run('readonly', (store) => store.get(storageKey))) as
        StoredDraft | null | undefined;

    if (draft === null || draft === undefined) {
        return null;
    }

    if (
        typeof draft.savedAt !== 'number' ||
        Date.now() - draft.savedAt > MAX_AGE_MS
    ) {
        void remove(storageKey);

        return null;
    }

    return draft;
}

function write(storageKey: string, value: unknown): void {
    void run('readwrite', (store) =>
        store.put(
            { savedAt: Date.now(), value } satisfies StoredDraft,
            storageKey,
        ),
    );
}

function remove(storageKey: string): Promise<unknown> {
    return run('readwrite', (store) => store.delete(storageKey));
}

export type InputDraft = {
    /** When the restored draft was last typed, or null when nothing was restored. */
    restoredAt: Date | null;
    /** The page holds changes that are not saved yet (kept as a draft on this device). */
    isDirty: boolean;
    /** Throw the draft away and go back to the saved data. */
    discard: () => void;
    /** Forget the draft after a successful save. */
    clear: () => void;
};

/**
 * Unsaved input kept as a draft on this device (user, 2026-12-16): what is typed
 * — and the eviden photos picked — but not saved yet is stored per account, page
 * and period in the browser (IndexedDB), and restored when the page is opened
 * again. Saving or "Buang Draft" removes it. The server data is never touched.
 *
 * `pristine` is the state built from the saved props; `value` the current input
 * (it may hold File objects). `dirty` is the page's own "unsaved changes" flag
 * when it has one (set it after a restore, clear it after Simpan): no draft is
 * kept while it is false. Pass `key: null` (or `enabled: false`) for read-only views.
 */
export function useInputDraft<T>({
    key,
    value,
    pristine,
    onRestore,
    enabled = true,
    dirty,
}: {
    key: string | null;
    value: T;
    pristine: T;
    onRestore: (value: T) => void;
    enabled?: boolean;
    dirty?: boolean;
}): InputDraft {
    const userId = (usePage().props as { auth?: { user?: { id?: number } } })
        .auth?.user?.id;
    const storageKey =
        enabled && key !== null && userId !== undefined
            ? `${PREFIX}:${userId}:${key}`
            : null;

    const valuePrint = useMemo(() => fingerprint(value), [value]);
    const pristinePrint = useMemo(() => fingerprint(pristine), [pristine]);
    const isDirty =
        storageKey !== null && valuePrint !== pristinePrint && (dirty ?? true);

    const [restored, setRestored] = useState<{ key: string; at: Date } | null>(
        null,
    );
    const restoredAt =
        restored !== null && restored.key === storageKey ? restored.at : null;
    // Writing starts only after the stored draft of this key was checked.
    const [readyKey, setReadyKey] = useState<string | null>(null);

    const latest = useRef({ value, pristinePrint, pristine, onRestore });
    useEffect(() => {
        latest.current = { value, pristinePrint, pristine, onRestore };
    });
    const pending = useRef<{ key: string; value: unknown } | null>(null);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

    const flush = useCallback(() => {
        if (timer.current !== null) {
            clearTimeout(timer.current);
            timer.current = null;
        }

        if (pending.current !== null) {
            write(pending.current.key, pending.current.value);
            pending.current = null;
        }
    }, []);

    useEffect(() => {
        flush();

        if (storageKey === null) {
            return;
        }

        let cancelled = false;
        void read(storageKey).then((draft) => {
            if (cancelled) {
                return;
            }

            if (draft !== null) {
                if (fingerprint(draft.value) !== latest.current.pristinePrint) {
                    latest.current.onRestore(draft.value as T);
                    setRestored({
                        key: storageKey,
                        at: new Date(draft.savedAt),
                    });
                } else {
                    void remove(storageKey);
                }
            }

            setReadyKey(storageKey);
        });

        return () => {
            cancelled = true;
        };
    }, [storageKey, flush]);

    useEffect(() => {
        if (storageKey === null || readyKey !== storageKey) {
            return;
        }

        if (!isDirty) {
            pending.current = null;

            if (timer.current !== null) {
                clearTimeout(timer.current);
                timer.current = null;
            }

            void remove(storageKey);

            return;
        }

        pending.current = { key: storageKey, value: latest.current.value };

        if (timer.current !== null) {
            clearTimeout(timer.current);
        }

        timer.current = setTimeout(flush, 300);
    }, [storageKey, readyKey, valuePrint, isDirty, flush]);

    // Closing the tab or leaving the page keeps the last keystrokes.
    useEffect(() => {
        window.addEventListener('pagehide', flush);

        return () => {
            window.removeEventListener('pagehide', flush);
            flush();
        };
    }, [flush]);

    const clear = useCallback(() => {
        pending.current = null;

        if (timer.current !== null) {
            clearTimeout(timer.current);
            timer.current = null;
        }

        if (storageKey !== null) {
            void remove(storageKey);
        }

        setRestored(null);
    }, [storageKey]);

    const discard = useCallback(() => {
        clear();
        latest.current.onRestore(latest.current.pristine);
    }, [clear]);

    return { restoredAt, isDirty, discard, clear };
}
