/** Rows of the resume (Monitoring User): the page and its desktop tables. */

import type { AttendanceStatus, WorkHours } from '@/lib/work-hours';

export type EmployeeResume = {
    id: number;
    name: string;
    position: string | null;
    regu: string | null;
    is_shift_leader: boolean;
    group: 'shift' | 'non_shift';
    /** The bagian whose pekerjaan are counted (Operasi, Pemeliharaan, K3, …). */
    bagian: string;
    bagian_label: string;
    has_account: boolean;
    kehadiran: {
        jadwal_kerja: number;
        shift: Record<'P' | 'S' | 'M' | 'OFF', number>;
        hadir: number;
        terlambat: number;
        tidak_hadir: number;
        di_luar_jadwal: number;
        percent: number | null;
        absen: Record<string, number>;
    };
    /** The days with both a jam datang and a jam pulang. */
    jam_kerja: { minutes: number; days: number };
    tukar_shift: { menggantikan: number; digantikan: number };
    pekerjaan: Record<string, number>;
};

export type Day = {
    day: number;
    date: string;
    name: string;
    code: string | null;
    code_label: string | null;
    working: boolean;
    note: string | null;
    check_in: string | null;
    check_out: string | null;
    late_minutes: number | null;
    status: AttendanceStatus;
    hours: WorkHours;
    logsheet: number;
    aktivitas: { time: string; description: string }[];
};

export type JadwalRingkas = {
    total: number;
    diinput: number;
    tidak: number;
    berjalan: number;
};

export type LogsheetRingkas = {
    shifts: number;
    jam_wajib: number;
    jam_diisi: number;
    jam_kosong: number;
    status_wajib: number;
    status_kosong: number;
};

export type KepatuhanRingkas = Record<
    number,
    {
        jadwal: JadwalRingkas;
        logsheet: LogsheetRingkas | null;
        mutasi?: { wajib: number; kosong: number } | null;
        penjadwalan?: number;
    }
>;

export const STATUS: Record<
    NonNullable<Day['status']>,
    { label: string; className: string }
> = {
    hadir: {
        label: 'Hadir',
        className: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400',
    },
    terlambat: {
        label: 'Terlambat',
        className: 'bg-amber-500/15 text-amber-700 dark:text-amber-400',
    },
    tidak_hadir: {
        label: 'Tidak hadir',
        className: 'bg-rose-500/15 text-rose-700 dark:text-rose-400',
    },
    menunggu: {
        label: 'Menunggu absen',
        className: 'bg-sky-500/15 text-sky-700 dark:text-sky-400',
    },
    di_luar_jadwal: {
        label: 'Di luar jadwal',
        className: 'bg-violet-500/15 text-violet-700 dark:text-violet-400',
    },
};

export const percent = (value: number | null) =>
    value === null ? '-' : `${Math.round(value * 100)}%`;

export const dateLabel = (value: string) =>
    new Date(`${value}T00:00:00`).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
    });

/** Everything one employee still owes in the period. */
export const missedCount = (ringkas: KepatuhanRingkas[number]): number =>
    ringkas.jadwal.tidak +
    (ringkas.logsheet?.jam_kosong ?? 0) +
    (ringkas.logsheet?.status_kosong ?? 0) +
    (ringkas.mutasi?.kosong ?? 0) +
    (ringkas.penjadwalan ?? 0);
