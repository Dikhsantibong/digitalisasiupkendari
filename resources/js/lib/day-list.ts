/**
 * Normalize a day selection payload from the backend into a sorted, unique list
 * of day-of-month integers (`1..31`), defending against legacy associative maps
 * (`{ "4": true }`, `{ "4": "D" }`, `{ "1": { rencana: true, realisasi: true } }`).
 */
export function toDayList(value: unknown): number[] {
    if (value == null) {
        return [];
    }

    const days = new Set<number>();

    if (Array.isArray(value)) {
        for (const item of value) {
            const day = Number(item);
            if (Number.isInteger(day) && day >= 1 && day <= 31) {
                days.add(day);
            }
        }
        return Array.from(days).sort((a, b) => a - b);
    }

    if (typeof value === 'object') {
        for (const [key, entry] of Object.entries(
            value as Record<string, unknown>,
        )) {
            const day = Number(key);
            if (!Number.isInteger(day) || day < 1 || day > 31) {
                continue;
            }
            if (entry === true || entry === 1) {
                days.add(day);
            } else if (typeof entry === 'string' && entry.trim() !== '') {
                days.add(day);
            } else if (entry && typeof entry === 'object') {
                const obj = entry as Record<string, unknown>;
                if (Boolean(obj.realisasi || obj.rencana)) {
                    days.add(day);
                }
            }
        }
        return Array.from(days).sort((a, b) => a - b);
    }

    return [];
}

/**
 * Ensure `rencana` and `realisasi` fields on every row are clean `number[]` day lists.
 */
export function normalizeRencRealRows<
    T extends { rencana: unknown; realisasi: unknown },
>(
    rows: T[],
): Array<
    Omit<T, 'rencana' | 'realisasi'> & {
        rencana: number[];
        realisasi: number[];
    }
> {
    return rows.map((row) => ({
        ...row,
        rencana: toDayList(row.rencana),
        realisasi: toDayList(row.realisasi),
    }));
}

/**
 * Ensure `jadwal` fields on every row are clean `number[]` day lists.
 */
export function normalizeJadwalRows<T extends { jadwal: unknown }>(
    rows: T[],
): Array<Omit<T, 'jadwal'> & { jadwal: number[] }> {
    return rows.map((row) => ({
        ...row,
        jadwal: toDayList(row.jadwal),
    }));
}

/** Realisasi of a Jadwal Kegiatan row: hand ticks, days from the field input, and input days taken off by hand. */
export type RealisasiDays = {
    jadwal_manual?: number[];
    jadwal_input?: number[];
    jadwal_off?: number[];
};

/** The row's day lists with its shown `jadwal` (hand ticks + input days) worked out again. */
export function realisasiDays({
    jadwal_manual = [],
    jadwal_input = [],
    jadwal_off = [],
}: RealisasiDays) {
    const jadwal = toDayList([...jadwal_manual, ...jadwal_input]);

    return {
        jadwal_manual: toDayList(jadwal_manual),
        jadwal_input: toDayList(jadwal_input),
        jadwal_off: toDayList(jadwal_off),
        jadwal,
        realisasi_count: jadwal.length,
    };
}

/** Click on a day: a done day is taken off (also one from the input), an empty one is ticked. */
export function toggleRealisasiDay(row: RealisasiDays, day: number) {
    const { jadwal_manual, jadwal_input, jadwal_off, jadwal } =
        realisasiDays(row);
    const without = (list: number[]) => list.filter((d) => d !== day);

    if (jadwal.includes(day)) {
        return realisasiDays({
            jadwal_manual: without(jadwal_manual),
            jadwal_input: without(jadwal_input),
            jadwal_off: jadwal_input.includes(day)
                ? [...jadwal_off, day]
                : jadwal_off,
        });
    }

    return jadwal_off.includes(day)
        ? realisasiDays({
              jadwal_manual,
              jadwal_input: [...jadwal_input, day],
              jadwal_off: without(jadwal_off),
          })
        : realisasiDays({
              jadwal_manual: [...jadwal_manual, day],
              jadwal_input,
              jadwal_off,
          });
}

/** Mark these days done by hand; the ones taken off before count as input again. */
export function markRealisasiDays(row: RealisasiDays, days: number[]) {
    const off = row.jadwal_off ?? [];

    return realisasiDays({
        jadwal_manual: days,
        jadwal_input: [
            ...(row.jadwal_input ?? []),
            ...off.filter((d) => days.includes(d)),
        ],
        jadwal_off: off.filter((d) => !days.includes(d)),
    });
}

/** A month of a Pembuatan IK row: planned (R), done (D), both (RD) or neither. */
export type MonthStatus = '' | 'R' | 'D' | 'RD';

type IkMonths = { rencana_bulan: number[]; realisasi_bulan: number[] };

/** Click on a month: Blank → R → ✓ → R & ✓ → Blank. */
export const NEXT_MONTH_STATUS: Record<MonthStatus, MonthStatus> = {
    '': 'R',
    R: 'D',
    D: 'RD',
    RD: '',
};

export const monthStatus = (row: IkMonths, month: number) =>
    `${row.rencana_bulan.includes(month) ? 'R' : ''}${row.realisasi_bulan.includes(month) ? 'D' : ''}` as MonthStatus;

export function withMonthStatus<T extends IkMonths>(
    row: T,
    month: number,
    status: MonthStatus,
): T {
    const put = (list: number[], on: boolean) =>
        [...list.filter((m) => m !== month), ...(on ? [month] : [])].sort(
            (a, b) => a - b,
        );

    return {
        ...row,
        rencana_bulan: put(row.rencana_bulan, status.includes('R')),
        realisasi_bulan: put(row.realisasi_bulan, status.includes('D')),
    };
}
