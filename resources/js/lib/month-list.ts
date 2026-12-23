import { OPERASI_MONTHS } from '@/components/operasi/filter-select';

/** "2026-12" → "Desember 2026". */
export const monthLabel = (bulan: string): string =>
    `${OPERASI_MONTHS[Number(bulan.slice(5, 7)) - 1] ?? ''} ${bulan.slice(0, 4)}`;

/** The date some days before / after an ISO date. */
export const addDays = (iso: string, days: number): string => {
    const date = new Date(`${iso}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() + days);

    return date.toISOString().slice(0, 10);
};

/** Today in WITA, the operators' day. */
export const todayWita = (): string =>
    new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Makassar' });
