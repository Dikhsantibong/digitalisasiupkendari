import { Deferred, Head, router } from '@inertiajs/react';
import {
    ArrowRightLeft,
    BarChart3,
    CalendarDays,
    ChevronDown,
    ClipboardCheck,
    ClipboardList,
    Download,
    UserRound,
} from 'lucide-react';
import { useState } from 'react';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import resume from '@/routes/operator/resume';
import type { IdName } from '@/types';

type EmployeeResume = {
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
    tukar_shift: { menggantikan: number; digantikan: number };
    pekerjaan: Record<string, number>;
};

type Day = {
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
    status:
        | 'hadir'
        | 'terlambat'
        | 'tidak_hadir'
        | 'menunggu'
        | 'di_luar_jadwal'
        | null;
    logsheet: number;
    aktivitas: { time: string; description: string }[];
};

/** Kepatuhan input: what the employee was scheduled to input and did or did not. */
type JadwalRingkas = {
    total: number;
    diinput: number;
    tidak: number;
    berjalan: number;
};

type LogsheetRingkas = {
    shifts: number;
    jam_wajib: number;
    jam_diisi: number;
    jam_kosong: number;
    status_wajib: number;
    status_kosong: number;
};

type Kepatuhan = {
    jadwal: JadwalRingkas & {
        terjadwal: number;
        per_jenis: (JadwalRingkas & { module: string; label: string })[];
        tidak_list: {
            date: string;
            module: string;
            label: string;
            title: string;
        }[];
    };
    logsheet:
        | (LogsheetRingkas & {
              tidak_list: {
                  date: string;
                  shift: string;
                  machine: string;
                  sheet: string;
                  slots: string[];
              }[];
              status_list: { date: string; shift: string; machine: string }[];
          })
        | null;
};

type KepatuhanRingkas = Record<
    number,
    { jadwal: JadwalRingkas; logsheet: LogsheetRingkas | null }
>;

type Props = {
    unit: IdName;
    filters: {
        unit_id: number;
        month: number;
        year: number;
        employee_id: number | null;
    };
    period_label: string;
    options: {
        units: IdName[];
        years: number[];
        pekerjaan: Record<string, string>;
        pekerjaan_bagian: Record<string, Record<string, string>>;
        absen: Record<string, string>;
    };
    employees: EmployeeResume[];
    selected: EmployeeResume | null;
    days: Day[];
    sees_all: boolean;
    me_id: number | null;
    /** Deferred: the counts per employee, and the lists of the selected one. */
    kepatuhan_ringkas?: KepatuhanRingkas;
    kepatuhan?: Kepatuhan | null;
};

const STATUS: Record<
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

const percent = (value: number | null) =>
    value === null ? '-' : `${Math.round(value * 100)}%`;

/**
 * Resume Statistik — every employee's summary (kegiatan follow their bagian):
 * realisasi harian: kehadiran against the
 * Jadwal Shift, tukar shift, the work saved and, per day, the planned shift,
 * the absen masuk / pulang and what was done. An operator sees only their own.
 */
export default function OperatorResume({
    unit,
    filters,
    period_label,
    options,
    employees,
    selected,
    days,
    sees_all,
    kepatuhan_ringkas,
    kepatuhan,
}: Props) {
    const [openDay, setOpenDay] = useState<number | null>(null);

    const visit = (patch: Partial<Props['filters']>) =>
        router.get(
            resume.index().url,
            { ...filters, ...patch },
            { preserveScroll: true },
        );
    // Each card counts the pekerjaan of the employee's own bagian (user, 2026-12-10).
    const pekerjaanOf = (employee: EmployeeResume): [string, string][] =>
        Object.entries(
            options.pekerjaan_bagian[employee.bagian] ?? options.pekerjaan,
        );
    const groups = (['shift', 'non_shift'] as const)
        .map((group) => ({
            group,
            rows: employees.filter((e) => e.group === group),
        }))
        .filter((g) => g.rows.length > 0);

    return (
        <>
            <Head title="Resume Statistik" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Resume Statistik"
                    description={`Ringkasan kehadiran & kegiatan ${sees_all ? 'setiap pegawai' : 'Anda'} sesuai bagian dan tugasnya — ${unit.name}, ${period_label}. Kehadiran dihitung dari absen masuk terhadap Jadwal Shift; kegiatan dari data yang disimpan dengan akun masing-masing.`}
                />

                <Card className="grid grid-cols-2 gap-3 p-3 py-3 sm:flex sm:flex-row sm:flex-wrap sm:items-end">
                    {sees_all && options.units.length > 1 && (
                        <OperasiSelect
                            label="Unit"
                            value={String(filters.unit_id)}
                            onChange={(v) =>
                                visit({
                                    unit_id: Number(v),
                                    employee_id: null,
                                })
                            }
                            options={options.units.map((u) => ({
                                value: String(u.id),
                                label: u.name,
                            }))}
                            className="w-full sm:w-56"
                            labelClassName="col-span-2 sm:col-span-1"
                        />
                    )}
                    <OperasiSelect
                        label="Bulan"
                        value={String(filters.month)}
                        onChange={(v) => visit({ month: Number(v) })}
                        options={OPERASI_MONTHS.map((label, index) => ({
                            value: String(index + 1),
                            label,
                        }))}
                        className="w-full sm:w-40"
                    />
                    <OperasiSelect
                        label="Tahun"
                        value={String(filters.year)}
                        onChange={(v) => visit({ year: Number(v) })}
                        options={options.years.map((y) => ({
                            value: String(y),
                            label: String(y),
                        }))}
                        className="w-full sm:w-28"
                    />
                </Card>

                {employees.length === 0 && (
                    <p className="rounded-md border border-dashed border-border p-6 text-center text-[13px] text-muted-foreground">
                        Belum ada pegawai di Jadwal Shift unit ini.
                    </p>
                )}

                {groups.map(({ group, rows }) => (
                    <section key={group} className="flex flex-col gap-2">
                        {sees_all && (
                            <h2 className="text-sm font-semibold text-foreground">
                                {group === 'shift'
                                    ? 'Kerja Shift'
                                    : 'Non Shift'}
                            </h2>
                        )}
                        <div className="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                            {rows.map((employee) => (
                                <button
                                    key={employee.id}
                                    type="button"
                                    onClick={() =>
                                        sees_all &&
                                        visit({ employee_id: employee.id })
                                    }
                                    className={cn(
                                        'w-full min-w-0 rounded-xl border bg-card p-3 text-left transition',
                                        selected?.id === employee.id
                                            ? 'border-primary ring-1 ring-primary'
                                            : 'border-border',
                                        sees_all && 'hover:border-primary/60',
                                    )}
                                >
                                    <EmployeeCard
                                        employee={employee}
                                        pekerjaan={pekerjaanOf(employee)}
                                        absen={options.absen}
                                        ringkas={
                                            kepatuhan_ringkas?.[employee.id]
                                        }
                                        loading={
                                            kepatuhan_ringkas === undefined
                                        }
                                    />
                                </button>
                            ))}
                        </div>
                    </section>
                ))}

                {selected && (
                    <section className="flex flex-col gap-2">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                <ClipboardCheck className="size-4 text-primary" />
                                Kepatuhan input — {selected.name}
                            </h2>
                            <Button asChild variant="outline" size="sm">
                                <a
                                    href={
                                        resume.pdf({
                                            query: {
                                                unit_id: filters.unit_id,
                                                month: filters.month,
                                                year: filters.year,
                                                employee_id: selected.id,
                                            },
                                        }).url
                                    }
                                >
                                    <Download className="size-4" />
                                    Unduh PDF
                                </a>
                            </Button>
                        </div>
                        <Deferred
                            data="kepatuhan"
                            fallback={<KepatuhanSkeleton />}
                        >
                            {() =>
                                kepatuhan ? (
                                    <KepatuhanDetail kepatuhan={kepatuhan} />
                                ) : null
                            }
                        </Deferred>
                    </section>
                )}

                {selected && (
                    <section className="flex flex-col gap-2">
                        <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                            <CalendarDays className="size-4 text-primary" />
                            Realisasi harian — {selected.name}
                        </h2>
                        {!selected.has_account && (
                            <p className="text-[12px] text-amber-600">
                                Pegawai ini belum terhubung ke akun, jadi absen
                                & pekerjaannya belum tercatat.
                            </p>
                        )}
                        <Card className="gap-0 divide-y divide-border p-0 py-0">
                            {days.map((day) => {
                                const open = openDay === day.day;
                                const status = day.status
                                    ? STATUS[day.status]
                                    : null;
                                const done = day.aktivitas.length;

                                return (
                                    <div key={day.date}>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setOpenDay(
                                                    open ? null : day.day,
                                                )
                                            }
                                            disabled={done === 0 && !day.note}
                                            className="flex w-full items-center gap-3 px-3 py-2 text-left disabled:cursor-default"
                                        >
                                            <span className="w-14 shrink-0 text-[12px] text-muted-foreground">
                                                <span className="block text-[14px] font-semibold text-foreground">
                                                    {day.day}
                                                </span>
                                                {day.name.slice(0, 3)}
                                            </span>
                                            <span
                                                className={cn(
                                                    'flex h-7 w-11 shrink-0 items-center justify-center rounded-md text-[12px] font-bold',
                                                    day.working
                                                        ? 'bg-primary/10 text-primary'
                                                        : 'bg-muted text-muted-foreground',
                                                )}
                                                title={
                                                    day.code_label ??
                                                    'Belum dijadwalkan'
                                                }
                                            >
                                                {day.code ?? '–'}
                                            </span>
                                            <span className="min-w-0 flex-1 text-[12px]">
                                                <span className="flex flex-wrap items-center gap-1.5">
                                                    {status && (
                                                        <span
                                                            className={cn(
                                                                'rounded px-1.5 py-0.5 text-[11px] font-semibold',
                                                                status.className,
                                                            )}
                                                        >
                                                            {status.label}
                                                        </span>
                                                    )}
                                                    {day.check_in && (
                                                        <span className="text-muted-foreground">
                                                            Masuk {day.check_in}
                                                            {day.check_out
                                                                ? ` · Pulang ${day.check_out}`
                                                                : ''}
                                                            {day.late_minutes
                                                                ? ` · telat ${day.late_minutes} mnt`
                                                                : ''}
                                                        </span>
                                                    )}
                                                </span>
                                                {day.note && (
                                                    <span className="mt-0.5 block truncate text-violet-600 dark:text-violet-400">
                                                        {day.note}
                                                    </span>
                                                )}
                                            </span>
                                            <span className="flex shrink-0 items-center gap-1 text-[12px] text-muted-foreground">
                                                {day.logsheet > 0 && (
                                                    <span className="rounded bg-sky-500/10 px-1.5 py-0.5 text-sky-700 dark:text-sky-400">
                                                        {day.logsheet} logsheet
                                                    </span>
                                                )}
                                                {done > 0 && (
                                                    <>
                                                        <ClipboardList className="size-3.5" />
                                                        {done}
                                                        <ChevronDown
                                                            className={cn(
                                                                'size-3.5 transition',
                                                                open &&
                                                                    'rotate-180',
                                                            )}
                                                        />
                                                    </>
                                                )}
                                            </span>
                                        </button>
                                        {open && done > 0 && (
                                            <ul className="space-y-1 bg-muted/30 px-3 py-2 pl-[5.5rem] text-[12px]">
                                                {day.aktivitas.map(
                                                    (activity, index) => (
                                                        <li
                                                            key={index}
                                                            className="flex gap-2"
                                                        >
                                                            <span className="shrink-0 font-mono text-muted-foreground">
                                                                {activity.time}
                                                            </span>
                                                            <span className="text-foreground">
                                                                {
                                                                    activity.description
                                                                }
                                                            </span>
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        )}
                                    </div>
                                );
                            })}
                        </Card>
                    </section>
                )}
            </div>
        </>
    );
}

const dateLabel = (value: string) =>
    new Date(`${value}T00:00:00`).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
    });

const share = (part: number, total: number) =>
    total > 0 ? `${Math.round((part / total) * 100)}%` : '-';

function KepatuhanSkeleton() {
    return (
        <Card className="gap-3 p-4">
            <Skeleton className="h-4 w-48 animate-pulse" />
            <div className="grid grid-cols-2 gap-2 md:grid-cols-4">
                {[0, 1, 2, 3].map((i) => (
                    <Skeleton key={i} className="h-14 animate-pulse" />
                ))}
            </div>
            <Skeleton className="h-24 animate-pulse" />
        </Card>
    );
}

/**
 * The selected employee's kepatuhan input: jadwal tasks per jenis and every
 * one not input, then (operators) the logsheet hours left empty in their
 * shifts and the shifts without a status mesin.
 */
function KepatuhanDetail({ kepatuhan }: { kepatuhan: Kepatuhan }) {
    const { jadwal, logsheet } = kepatuhan;
    const due = jadwal.total - jadwal.berjalan;
    const statusRows = Object.values(
        (logsheet?.status_list ?? []).reduce<
            Record<string, { date: string; shift: string; machines: string[] }>
        >((rows, row) => {
            const key = `${row.date}|${row.shift}`;
            rows[key] ??= { date: row.date, shift: row.shift, machines: [] };
            rows[key].machines.push(row.machine);

            return rows;
        }, {}),
    );
    const stats: [string, string, string][] = [
        [
            'Jadwal diinput',
            `${jadwal.diinput}/${due}`,
            jadwal.berjalan > 0 ? `+${jadwal.berjalan} hari ini` : '',
        ],
        [
            'Jadwal tidak diinput',
            String(jadwal.tidak),
            share(jadwal.tidak, due),
        ],
        ...(logsheet
            ? ([
                  [
                      'Jam logsheet diisi',
                      `${logsheet.jam_diisi}/${logsheet.jam_wajib}`,
                      `${logsheet.shifts} shift`,
                  ],
                  [
                      'Status mesin tidak tercatat',
                      String(logsheet.status_kosong),
                      `dari ${logsheet.status_wajib} mesin × shift`,
                  ],
              ] as [string, string, string][])
            : []),
    ];

    return (
        <Card className="gap-4 p-4">
            <div className="grid grid-cols-2 gap-2 md:grid-cols-4">
                {stats.map(([label, value, hint]) => (
                    <div
                        key={label}
                        className="rounded-md border border-border px-3 py-2"
                    >
                        <div className="text-[11px] text-muted-foreground">
                            {label}
                        </div>
                        <div className="text-lg font-semibold text-foreground tabular-nums">
                            {value}
                        </div>
                        {hint && (
                            <div className="text-[11px] text-muted-foreground">
                                {hint}
                            </div>
                        )}
                    </div>
                ))}
            </div>

            <div className="flex flex-col gap-1.5">
                <h3 className="text-[12px] font-semibold text-foreground uppercase">
                    Jadwal per jenis
                </h3>
                {jadwal.per_jenis.length === 0 ? (
                    <p className="text-[12px] text-muted-foreground">
                        Tidak ada jadwal yang mewajibkan input pada periode ini.
                    </p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-[12px]">
                            <thead className="text-muted-foreground">
                                <tr className="border-b border-border text-left">
                                    <th className="py-1 pr-2 font-medium">
                                        Jadwal
                                    </th>
                                    <th className="py-1 pr-2 text-right font-medium">
                                        Wajib
                                    </th>
                                    <th className="py-1 pr-2 text-right font-medium">
                                        Diinput
                                    </th>
                                    <th className="py-1 pr-2 text-right font-medium">
                                        Tidak
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {jadwal.per_jenis.map((row) => (
                                    <tr
                                        key={`${row.module}-${row.label}`}
                                        className="border-b border-border/60"
                                    >
                                        <td className="py-1 pr-2">
                                            <span className="text-muted-foreground">
                                                {row.module} ·{' '}
                                            </span>
                                            {row.label}
                                        </td>
                                        <td className="py-1 pr-2 text-right tabular-nums">
                                            {row.total - row.berjalan}
                                        </td>
                                        <td className="py-1 pr-2 text-right tabular-nums">
                                            {row.diinput}
                                        </td>
                                        <td
                                            className={cn(
                                                'py-1 pr-2 text-right tabular-nums',
                                                row.tidak > 0 &&
                                                    'font-semibold text-destructive',
                                            )}
                                        >
                                            {row.tidak}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>

            {jadwal.tidak_list.length > 0 && (
                <div className="flex flex-col gap-1.5">
                    <h3 className="text-[12px] font-semibold text-foreground uppercase">
                        Jadwal tidak diinput ({jadwal.tidak_list.length})
                    </h3>
                    <ul className="max-h-64 divide-y divide-border overflow-y-auto rounded-md border border-border text-[12px]">
                        {jadwal.tidak_list.map((row, index) => (
                            <li key={index} className="flex gap-3 px-3 py-1.5">
                                <span className="w-14 shrink-0 text-muted-foreground tabular-nums">
                                    {dateLabel(row.date)}
                                </span>
                                <span className="min-w-0 text-foreground">
                                    {row.title}
                                    <span className="text-muted-foreground">
                                        {' '}
                                        · {row.module}
                                    </span>
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {logsheet && (
                <div className="flex flex-col gap-1.5">
                    <h3 className="text-[12px] font-semibold text-foreground uppercase">
                        Jam logsheet tidak diisi ({logsheet.jam_kosong})
                    </h3>
                    {logsheet.tidak_list.length === 0 ? (
                        <p className="text-[12px] text-muted-foreground">
                            Semua jam logsheet selama shift sudah diisi.
                        </p>
                    ) : (
                        <ul className="max-h-64 divide-y divide-border overflow-y-auto rounded-md border border-border text-[12px]">
                            {logsheet.tidak_list.map((row, index) => (
                                <li
                                    key={index}
                                    className="flex gap-3 px-3 py-1.5"
                                >
                                    <span className="w-20 shrink-0 text-muted-foreground tabular-nums">
                                        {dateLabel(row.date)} · {row.shift}
                                    </span>
                                    <span className="min-w-0 text-foreground">
                                        {row.machine} — {row.sheet}:{' '}
                                        <span className="text-muted-foreground">
                                            {row.slots.join(', ')} (
                                            {row.slots.length} jam)
                                        </span>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}

            {logsheet && statusRows.length > 0 && (
                <div className="flex flex-col gap-1.5">
                    <h3 className="text-[12px] font-semibold text-foreground uppercase">
                        Status mesin tidak tercatat ({logsheet.status_kosong})
                    </h3>
                    <ul className="max-h-64 divide-y divide-border overflow-y-auto rounded-md border border-border text-[12px]">
                        {statusRows.map((row) => (
                            <li
                                key={`${row.date}-${row.shift}`}
                                className="flex gap-3 px-3 py-1.5"
                            >
                                <span className="w-20 shrink-0 text-muted-foreground tabular-nums">
                                    {dateLabel(row.date)} · {row.shift}
                                </span>
                                <span className="min-w-0 text-foreground">
                                    {row.machines.join(', ')}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            <p className="text-[11px] text-muted-foreground">
                Jadwal dihitung dari halaman jadwal tiap bagian sampai hari ini
                (jadwal hari ini yang belum diinput belum dihitung tidak
                diinput). Logsheet dihitung per jam baca mesin unit di dalam
                shift yang dijalani setelah jam terkunci; jam mesin yang tidak
                beroperasi tidak diwajibkan.
            </p>
        </Card>
    );
}

function EmployeeCard({
    employee: e,
    pekerjaan,
    absen,
    ringkas,
    loading,
}: {
    employee: EmployeeResume;
    pekerjaan: [string, string][];
    absen: Record<string, string>;
    ringkas?: KepatuhanRingkas[number];
    loading: boolean;
}) {
    const k = e.kehadiran;
    const pct = k.percent === null ? null : Math.round(k.percent * 100);
    const absences = Object.entries(absen).filter(
        ([code]) => (k.absen[code] ?? 0) > 0,
    );

    return (
        <div className="flex flex-col gap-2">
            <div className="flex items-start justify-between gap-2">
                <div className="flex min-w-0 items-center gap-2">
                    <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                        <UserRound className="size-4" />
                    </span>
                    <div className="min-w-0">
                        <div className="truncate text-[14px] font-semibold text-foreground">
                            {e.name}
                        </div>
                        <div className="truncate text-[12px] text-muted-foreground">
                            {e.regu
                                ? `Regu ${e.regu}${e.is_shift_leader ? ' · Leader Shift' : ''}`
                                : (e.position ?? '-')}
                            {' · '}
                            <span className="font-medium text-primary">
                                {e.bagian_label}
                            </span>
                        </div>
                    </div>
                </div>
                <div className="text-right">
                    <div
                        className={cn(
                            'text-lg font-bold',
                            pct === null
                                ? 'text-muted-foreground'
                                : pct >= 90
                                  ? 'text-emerald-600'
                                  : pct >= 75
                                    ? 'text-amber-600'
                                    : 'text-rose-600',
                        )}
                    >
                        {percent(k.percent)}
                    </div>
                    <div className="text-[11px] text-muted-foreground">
                        hadir
                    </div>
                </div>
            </div>

            <div className="grid grid-cols-4 gap-1.5 text-center text-[11px]">
                {[
                    ['Jadwal', k.jadwal_kerja],
                    ['Hadir', k.hadir],
                    ['Terlambat', k.terlambat],
                    ['Tdk hadir', k.tidak_hadir],
                ].map(([label, value]) => (
                    <div
                        key={label}
                        className="rounded-md bg-muted/50 px-1 py-1"
                    >
                        <div className="text-[14px] font-semibold text-foreground">
                            {value}
                        </div>
                        <div className="text-muted-foreground">{label}</div>
                    </div>
                ))}
            </div>

            <div className="flex flex-wrap gap-1 text-[11px] text-muted-foreground">
                <span className="rounded bg-muted px-1.5 py-0.5">
                    P {k.shift.P} · S {k.shift.S} · M {k.shift.M} · OFF{' '}
                    {k.shift.OFF}
                </span>
                {absences.map(([code, label]) => (
                    <span
                        key={code}
                        className="rounded bg-amber-500/10 px-1.5 py-0.5 text-amber-700 dark:text-amber-400"
                    >
                        {label} {k.absen[code]}
                    </span>
                ))}
                {(e.tukar_shift.menggantikan > 0 ||
                    e.tukar_shift.digantikan > 0) && (
                    <span className="inline-flex items-center gap-1 rounded bg-violet-500/10 px-1.5 py-0.5 text-violet-700 dark:text-violet-400">
                        <ArrowRightLeft className="size-3" />
                        Menggantikan {e.tukar_shift.menggantikan} · Digantikan{' '}
                        {e.tukar_shift.digantikan}
                    </span>
                )}
            </div>

            <div className="border-t border-border pt-2">
                <div className="mb-1 flex items-center gap-1 text-[11px] font-semibold text-muted-foreground uppercase">
                    <BarChart3 className="size-3.5" />
                    Kegiatan {e.bagian_label} bulan ini
                </div>
                <div className="grid grid-cols-2 gap-x-3 gap-y-0.5 text-[12px]">
                    {pekerjaan.map(([key, label]) => (
                        <div
                            key={key}
                            className={cn(
                                'flex justify-between gap-2',
                                key === 'aktivitas' &&
                                    'col-span-2 border-t border-dashed border-border pt-0.5 font-semibold',
                            )}
                        >
                            <span className="truncate text-muted-foreground">
                                {label}
                            </span>
                            <span className="text-foreground tabular-nums">
                                {e.pekerjaan[key] ?? 0}
                            </span>
                        </div>
                    ))}
                </div>
            </div>

            <div className="border-t border-border pt-2">
                <div className="mb-1 flex items-center gap-1 text-[11px] font-semibold text-muted-foreground uppercase">
                    <ClipboardCheck className="size-3.5" />
                    Kepatuhan input
                </div>
                {loading ? (
                    <Skeleton className="h-8 animate-pulse" />
                ) : ringkas ? (
                    <div className="grid grid-cols-2 gap-x-3 gap-y-0.5 text-[12px]">
                        <KepatuhanLine
                            label="Jadwal diinput"
                            value={`${ringkas.jadwal.diinput}/${ringkas.jadwal.total - ringkas.jadwal.berjalan}`}
                        />
                        <KepatuhanLine
                            label="Jadwal tidak diinput"
                            value={String(ringkas.jadwal.tidak)}
                            alert={ringkas.jadwal.tidak > 0}
                        />
                        {ringkas.logsheet && (
                            <>
                                <KepatuhanLine
                                    label="Jam logsheet kosong"
                                    value={`${ringkas.logsheet.jam_kosong}/${ringkas.logsheet.jam_wajib}`}
                                    alert={ringkas.logsheet.jam_kosong > 0}
                                />
                                <KepatuhanLine
                                    label="Status mesin kosong"
                                    value={String(
                                        ringkas.logsheet.status_kosong,
                                    )}
                                    alert={ringkas.logsheet.status_kosong > 0}
                                />
                            </>
                        )}
                    </div>
                ) : (
                    <p className="text-[12px] text-muted-foreground">-</p>
                )}
            </div>
        </div>
    );
}

function KepatuhanLine({
    label,
    value,
    alert = false,
}: {
    label: string;
    value: string;
    alert?: boolean;
}) {
    return (
        <div className="flex justify-between gap-2">
            <span className="truncate text-muted-foreground">{label}</span>
            <span
                className={cn(
                    'tabular-nums',
                    alert
                        ? 'font-semibold text-destructive'
                        : 'text-foreground',
                )}
            >
                {value}
            </span>
        </div>
    );
}

OperatorResume.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Resume Statistik', href: resume.index() },
    ],
};
