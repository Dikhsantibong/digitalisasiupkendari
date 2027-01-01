import { usePage } from '@inertiajs/react';
import { OPERASI_MONTHS } from '@/components/operasi/filter-select';

/**
 * The newest month whose report the account may open (`EnsureReportPeriodIsOpen`);
 * null for the Super Admin and on pages without the lock.
 */
type ReportPeriodLock = { month: number; year: number; notice: string } | null;

/** The Bulan & Tahun options of a report page, with the months that are not open yet locked. */
export function useReportPeriodLock() {
    const lock = (usePage().props.reportPeriodLock ?? null) as ReportPeriodLock;
    const isLocked = (month: number, year: number) =>
        lock !== null &&
        (year > lock.year || (year === lock.year && month > lock.month));

    return {
        notice: lock?.notice ?? null,
        monthOptions: (year: number) =>
            OPERASI_MONTHS.map((label, index) => ({
                value: String(index + 1),
                label,
                locked: isLocked(index + 1, year),
            })),
        yearOptions: (years: number[]) =>
            years.map((year) => ({
                value: String(year),
                label: String(year),
                locked: isLocked(1, year),
            })),
        /** The period after choosing another year: its newest open month when the month is still locked there. */
        inYear: (year: number, month: number) =>
            lock !== null && isLocked(month, year)
                ? { month: lock.month, year: lock.year }
                : { month, year },
    };
}
