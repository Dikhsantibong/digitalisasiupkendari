/**
 * Reading a block copied from Excel into the Start Stop sheet
 * (components/operator/start-stop-sheet.tsx): which column each pasted cell
 * belongs to, and its value in the form a row stores.
 */
import { parseSheetClipboard, sheetValue, toIsoDate } from '@/lib/input-sheet';
import type { SheetOption } from '@/lib/input-sheet';

/** The columns of the sheet after NO, as they stand in the table; `jam` is computed. */
export const START_STOP_COLUMNS = [
    'tanggal',
    'engine_id',
    'start_time',
    'cbg_on',
    'cbg_off',
    'stop_time',
    'jam',
    'penyebab_stop',
    'keterangan',
] as const;

export type StartStopColumn = (typeof START_STOP_COLUMNS)[number];
export type StartStopField = Exclude<StartStopColumn, 'jam'>;

/** Per field its value; `unread` holds the texts that could not be read. */
export type PastedRun = {
    values: Partial<Record<StartStopField, string>>;
    unread: Partial<Record<StartStopField, string>>;
};

const HEADINGS = new Set([
    'no',
    'tanggal',
    'mesin',
    'jamoperasimesin',
    'start',
    'cbgon',
    'cbgoff',
    'stop',
    'jamoperasi',
    'penyebab',
    'penyebabstop',
    'keterangan',
]);

const bare = (text: string): string =>
    text.toLowerCase().replace(/[^a-z0-9]/g, '');
const isBlank = (text: string): boolean => /^[\s\-–—:]*$/.test(text);

/** A time as Excel shows it (8:05, 08.05, 08:05:00, 8:05 PM, with or without a date) as HH:MM; null when it cannot be read. */
export function toTime(raw: string): string | null {
    const match =
        /(?:^|[\sT])(\d{1,2})[:.](\d{2})(?:[:.]\d{2})?\s*(am|pm)?(?:\s*wita)?$/i.exec(
            raw.trim(),
        );

    if (!match) {
        return null;
    }

    const half = match[3]?.toLowerCase();
    let hours = Number(match[1]);

    if (half && (hours < 1 || hours > 12)) {
        return null;
    }

    if (half) {
        hours = (hours % 12) + (half === 'pm' ? 12 : 0);
    }

    // 24:00 is midnight: the sheet counts a stop at or before its start as the next day.
    if (hours === 24 && match[2] === '00') {
        hours = 0;
    }

    return hours <= 23 && Number(match[2]) <= 59
        ? `${String(hours).padStart(2, '0')}:${match[2]}`
        : null;
}

/** Machines as options; "MAN #1" also finds "PLTD Langara · MAN #1" when only one unit has it. */
function machineOptions(
    machines: { id: number; name: string }[],
): SheetOption[] {
    const short = (name: string) => name.split(' · ').pop() ?? name;

    return machines.map((machine) => ({
        value: String(machine.id),
        label: machine.name,
        name:
            machines.filter((m) => short(m.name) === short(machine.name))
                .length === 1
                ? short(machine.name)
                : undefined,
    }));
}

/**
 * The runs of a pasted block whose first cell lands on `start`. The heading
 * rows, the TOTAL row, a NO column in front and a missing JAM OPERASI column
 * are recognised, so the table can be copied from Excel as a whole.
 */
export function readStartStopBlock(
    text: string,
    start: StartStopColumn,
    machines: { id: number; name: string }[],
    penyebab: Record<string, string>,
): PastedRun[] {
    const options = machineOptions(machines);
    const causes = Object.entries(penyebab);
    let matrix = parseSheetClipboard(text);

    if (matrix.length > 1 || matrix[0].length > 1) {
        const isHeading = (cells: string[]) => {
            const filled = cells.map(bare).filter((cell) => cell !== '');

            return (
                filled.length > 0 && filled.every((cell) => HEADINGS.has(cell))
            );
        };

        while (matrix.length > 0 && isHeading(matrix[0])) {
            matrix = matrix.slice(1);
        }

        matrix = matrix.filter(
            (cells) =>
                !/^total\b/i.test(
                    cells.find((cell) => cell.trim() !== '')?.trim() ?? '',
                ),
        );

        while (
            matrix.length > 0 &&
            matrix[matrix.length - 1].every((cell) => cell.trim() === '')
        ) {
            matrix = matrix.slice(0, -1);
        }
    }

    const startIndex = START_STOP_COLUMNS.indexOf(start);

    if (
        start === 'tanggal' &&
        matrix.some((cells) => toIsoDate(cells[1] ?? '') !== null) &&
        matrix.every((cells) => /^\d*\.?$/.test(cells[0].trim()))
    ) {
        // Copied together with its NO column.
        matrix = matrix.map((cells) => cells.slice(1));
    }

    const jam = START_STOP_COLUMNS.indexOf('jam') - startIndex;
    const isCause = (cell: string | undefined) =>
        causes.some(([, label]) => bare(label) === bare(cell ?? ''));

    if (jam > 0 && matrix.some((cells) => isCause(cells[jam]))) {
        // A sheet without the computed column: PENYEBAB STOP follows STOP.
        matrix = matrix.map((cells) => [
            ...cells.slice(0, jam),
            '',
            ...cells.slice(jam),
        ]);
    }

    return matrix.map((cells) => {
        const run: PastedRun = { values: {}, unread: {} };

        cells.forEach((raw, offset) => {
            const column = START_STOP_COLUMNS[startIndex + offset];
            const cell = raw.trim();

            if (column === undefined || column === 'jam') {
                return;
            }

            const put = (value: string | null) => {
                if (value === null) {
                    run.unread[column] = cell;
                }

                run.values[column] = value ?? '';
            };

            switch (column) {
                case 'tanggal':
                    // Empty (e.g. merged over several runs): the date of the row above stays.
                    if (!isBlank(cell)) {
                        put(toIsoDate(cell));
                    }

                    break;
                case 'engine_id': {
                    if (!isBlank(cell)) {
                        const found = sheetValue(
                            {
                                key: column,
                                label: 'Mesin',
                                type: 'select',
                                width: 0,
                                options,
                            },
                            cell,
                        );
                        put(
                            options.some((option) => option.value === found)
                                ? found
                                : null,
                        );
                    }

                    break;
                }
                case 'penyebab_stop':
                    put(
                        isBlank(cell)
                            ? 'normal'
                            : (causes.find(
                                  ([key, label]) =>
                                      bare(key) === bare(cell) ||
                                      bare(label) === bare(cell),
                              )?.[0] ?? null),
                    );
                    break;
                case 'keterangan':
                    put(cell.replace(/\s*\n\s*/g, ' '));
                    break;
                default:
                    put(isBlank(cell) ? '' : toTime(cell));
            }
        });

        return run;
    });
}
