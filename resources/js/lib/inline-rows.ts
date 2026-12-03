import { toast } from 'sonner';

/**
 * Rows added inline on desktop (user, 2026-12-04: tables are filled like Excel,
 * not through a dialog) may still have an empty name when Simpan is pressed.
 * Untouched blank rows are dropped; a blank name on a row that already holds
 * data stops the save with a toast so nothing typed is lost.
 *
 * @returns the rows to save, or null when a named field is still missing.
 */
export function rowsReadyToSave<R>(
    rows: R[],
    name: (row: R) => string | null | undefined,
    hasData: (row: R) => boolean,
    label: string,
): R[] | null {
    const kept: R[] = [];

    for (const [index, row] of rows.entries()) {
        if ((name(row) ?? '').trim() !== '') {
            kept.push(row);

            continue;
        }

        if (hasData(row)) {
            toast.error(`${label} baris ${index + 1} belum diisi.`);

            return null;
        }
    }

    return kept;
}
