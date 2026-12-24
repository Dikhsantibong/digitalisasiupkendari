/** Jam kerja of the employees on Monitoring User (App\Services\Operator\WorkHours). */

export type WorkStamp = {
    time: string;
    /** "23 Des" when the time is not on the work date itself. */
    other_day: string | null;
};

export type AttendanceStatus =
    | 'hadir'
    | 'terlambat'
    | 'tidak_hadir'
    | 'menunggu'
    | 'di_luar_jadwal'
    | null;

export type WorkHours = {
    shift: {
        code: string;
        label: string;
        start: string | null;
        end: string | null;
        opens_evening_before: boolean;
    } | null;
    check_in: WorkStamp | null;
    check_out: WorkStamp | null;
    /** Null while a time is missing, or when they cannot be right. */
    minutes: number | null;
    late_minutes: number;
    note: string | null;
};

export type DateWorkHours = WorkHours & { status: AttendanceStatus };

/** The absen filters of one date. */
export const ABSEN_FILTERS = [
    { value: 'lengkap', label: 'Lengkap' },
    { value: 'belum_pulang', label: 'Belum absen pulang' },
    { value: 'belum_masuk', label: 'Belum absen datang' },
    { value: 'terlambat', label: 'Terlambat' },
] as const;

export type AbsenFilter = 'semua' | (typeof ABSEN_FILTERS)[number]['value'];

export function matchesAbsen(
    hours: DateWorkHours | undefined,
    filter: AbsenFilter,
): boolean {
    switch (filter) {
        case 'lengkap':
            return Boolean(hours?.check_in && hours.check_out);
        case 'belum_pulang':
            return Boolean(hours?.check_in && !hours.check_out);
        case 'belum_masuk':
            return (
                hours?.status === 'tidak_hadir' || hours?.status === 'menunggu'
            );
        case 'terlambat':
            return hours?.status === 'terlambat';
        default:
            return true;
    }
}

/** "8 jam 5 mnt" */
export function durationLabel(minutes: number): string {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return (
        [hours > 0 && `${hours} jam`, rest > 0 && `${rest} mnt`]
            .filter(Boolean)
            .join(' ') || '0 mnt'
    );
}

/** "Pagi 08:00–16:00" */
export function shiftLabel(shift: WorkHours['shift']): string {
    if (shift === null) {
        return 'Belum dijadwalkan';
    }

    return shift.start === null
        ? shift.label
        : `${shift.label} ${shift.start}–${shift.end}`;
}

/** Both times recorded, but the jam pulang is not after the jam datang. */
export const needsCheck = (hours: WorkHours): boolean =>
    hours.check_in !== null &&
    hours.check_out !== null &&
    hours.minutes === null;

/** What the typed times mean: how long, and on which day they fall. */
export function hoursHint(
    shift: WorkHours['shift'],
    checkIn: string,
    checkOut: string,
): string | null {
    if (!checkIn) {
        return null;
    }

    const minutesOf = (time: string) =>
        Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
    const eveningBefore =
        (shift?.opens_evening_before ?? false) && minutesOf(checkIn) >= 12 * 60;
    const facts: string[] = [];

    if (checkOut) {
        const worked = minutesOf(checkOut) - minutesOf(checkIn);
        const nextDay = worked <= 0;

        facts.push(
            `Jam kerja ${durationLabel(nextDay ? worked + 1440 : worked)}`,
        );

        if (nextDay && !eveningBefore) {
            facts.push('jam pulang dihitung keesokan harinya');
        }
    }

    if (eveningBefore) {
        facts.push('jam datang dihitung malam sebelum tanggal kerja');
    }

    if (facts.length === 0) {
        return null;
    }

    const text = facts.join(', ');

    return `${text.charAt(0).toUpperCase()}${text.slice(1)}.`;
}
