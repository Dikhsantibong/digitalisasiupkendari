import { useCallback, useMemo, useState } from 'react';
import type { Dispatch, SetStateAction } from 'react';
import { toast } from 'sonner';
import { sheetProblem } from '@/lib/input-sheet';
import type { SheetColumn } from '@/lib/input-sheet';

export type SheetRowBase = { _key: number };

/** New values per row key; a key the sheet does not hold yet is a new row. */
export type SheetPatch = Map<number, Record<string, string | null>>;

/** Problems per row key: column key → message. */
export type SheetProblems = Map<number, Record<string, string>>;

const NOTHING_PINNED: ReadonlySet<number> = new Set();

const read = (row: SheetRowBase, key: string): string | null =>
    ((row as unknown as Record<string, unknown>)[key] as string | null) ?? null;

/**
 * The rows behind an {@link InputSheet}: edits by row key, the rows to show
 * under a filter, and the checks before saving. A row being typed stays in view
 * even when its new value no longer matches the filter.
 */
export function useInputSheet<R extends SheetRowBase>({
    rows,
    setRows,
    onDirty,
    columns,
    numberKey,
    matching,
    filterKey,
    blank,
    seed,
    unique = true,
}: {
    rows: R[];
    setRows: Dispatch<SetStateAction<R[]>>;
    onDirty: () => void;
    columns: SheetColumn[];
    /** The column every filled row needs (WONUM, No. SR), once unless `unique` is false. */
    numberKey: string;
    /** The rows that match the page's filter. */
    matching: R[];
    /** Changes with the filter. */
    filterKey: string;
    blank: (key: number) => R;
    /** Values a new row starts with, unless given. */
    seed: Record<string, string | null>;
    unique?: boolean;
}) {
    const [pinned, setPinned] = useState<{
        filterKey: string;
        keys: ReadonlySet<number>;
    }>({ filterKey, keys: NOTHING_PINNED });
    const [tried, setTried] = useState(false);

    const pins = pinned.filterKey === filterKey ? pinned.keys : NOTHING_PINNED;
    // A row holding nothing but its starting values is still an empty row.
    const isEmpty = useCallback(
        (row: R) =>
            columns.every((column) => {
                const value = read(row, column.key);

                return !value || value === seed[column.key];
            }),
        [columns, seed],
    );
    const filled = useMemo(
        () => rows.filter((row) => !isEmpty(row)),
        [rows, isEmpty],
    );
    const visible = useMemo(() => {
        const shown = new Set(matching.map((row) => row._key));

        return rows.filter(
            (row) => shown.has(row._key) || pins.has(row._key) || isEmpty(row),
        );
    }, [rows, matching, pins, isEmpty]);
    const nextKey = rows.reduce((max, row) => Math.max(max, row._key + 1), 0);

    const patch = useCallback(
        (changes: SheetPatch) => {
            setRows((current) => {
                const held = new Set(current.map((row) => row._key));
                const added = [...changes.keys()]
                    .filter((key) => !held.has(key))
                    .sort((a, b) => a - b)
                    .map(blank);

                return [...current, ...added].map((row) => {
                    const values = changes.get(row._key);

                    if (!values) {
                        return row;
                    }

                    const starts =
                        isEmpty(row) && Object.values(values).some(Boolean);

                    return {
                        ...row,
                        ...(starts ? seed : {}),
                        ...(starts
                            ? Object.fromEntries(
                                  Object.entries(values).filter(
                                      ([, value]) => value !== null,
                                  ),
                              )
                            : values),
                    };
                });
            });
            setPinned((current) => ({
                filterKey,
                keys: new Set([
                    ...(current.filterKey === filterKey ? current.keys : []),
                    ...changes.keys(),
                ]),
            }));
            onDirty();
        },
        [setRows, onDirty, blank, seed, isEmpty, filterKey],
    );

    const remove = useCallback(
        (key: number) => {
            setRows((current) => current.filter((row) => row._key !== key));
            onDirty();
        },
        [setRows, onDirty],
    );

    const problems = useMemo(() => {
        const found: SheetProblems = new Map();
        const seen = new Map<string, number>();
        const add = (key: number, column: string, message: string) =>
            found.set(key, { ...found.get(key), [column]: message });
        const numberLabel =
            columns.find((column) => column.key === numberKey)?.label ?? '';

        filled.forEach((row) => {
            columns.forEach((column) => {
                const message = sheetProblem(column, read(row, column.key));

                if (message) {
                    add(row._key, column.key, message);
                }
            });

            const number = (read(row, numberKey) ?? '').trim().toLowerCase();

            if (number === '') {
                if (tried) {
                    add(row._key, numberKey, `${numberLabel} wajib diisi`);
                }
            } else if (unique && seen.has(number)) {
                const message = `${numberLabel} "${read(row, numberKey)}" dobel`;
                add(row._key, numberKey, message);
                add(seen.get(number)!, numberKey, message);
            } else {
                seen.set(number, row._key);
            }
        });

        return found;
    }, [filled, columns, numberKey, tried, unique]);

    /** The filled rows when all of them can be saved; otherwise says what to fix. */
    const rowsToSave = (): R[] | null => {
        const unnumbered = filled.filter(
            (row) => (read(row, numberKey) ?? '').trim() === '',
        );
        const count = new Set([
            ...problems.keys(),
            ...unnumbered.map((row) => row._key),
        ]).size;

        if (count === 0) {
            setTried(false);

            return filled;
        }

        setTried(true);
        const first = [...problems.values()][0];
        const label =
            columns.find((column) => column.key === numberKey)?.label ?? '';
        toast.error(
            `Belum disimpan: ${count} baris perlu diperbaiki (sel merah). ${
                first
                    ? Object.values(first)[0]
                    : `${label} wajib diisi di setiap baris`
            }.`,
        );

        return null;
    };

    return { filled, visible, nextKey, patch, remove, problems, rowsToSave };
}
