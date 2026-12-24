import { ChevronDown, Download, Pencil } from 'lucide-react';
import { Fragment, useState } from 'react';
import type { ReactNode } from 'react';
import { StampText } from '@/components/operator/work-hours';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dateLabel, missedCount, percent, STATUS } from '@/lib/resume-rows';
import type { Day, EmployeeResume, KepatuhanRingkas } from '@/lib/resume-rows';
import { cn } from '@/lib/utils';
import { durationLabel, needsCheck } from '@/lib/work-hours';
import type {
    AttendanceStatus,
    DateWorkHours,
    WorkHours,
} from '@/lib/work-hours';

const GROUPS = [
    ['shift', 'Kerja Shift'],
    ['non_shift', 'Non Shift'],
] as const;

const numeric = 'whitespace-nowrap tabular-nums';

function Sub({
    tone = 'muted',
    children,
}: {
    tone?: 'muted' | 'warning' | 'danger';
    children: ReactNode;
}) {
    return (
        <span
            className={cn(
                'block text-xs font-normal',
                tone === 'muted' && 'text-muted-foreground',
                tone === 'warning' && 'text-amber-700 dark:text-amber-400',
                tone === 'danger' && 'text-rose-700 dark:text-rose-400',
            )}
        >
            {children}
        </span>
    );
}

function ShiftCell({ shift }: { shift: WorkHours['shift'] }) {
    return (
        <TableCell className={numeric}>
            {shift?.label ?? <span className="text-muted-foreground">—</span>}
            {shift?.start && (
                <Sub>
                    {shift.start}–{shift.end}
                </Sub>
            )}
        </TableCell>
    );
}

/** Jam datang, jam pulang & jam kerja of one date: the same three cells in both tables. */
function HoursCells({
    hours,
    status,
}: {
    hours: WorkHours;
    status: AttendanceStatus;
}) {
    return (
        <>
            <TableCell className={cn('font-medium', numeric)}>
                {hours.check_in ? (
                    <>
                        <StampText stamp={hours.check_in} />
                        {hours.late_minutes > 0 && (
                            <Sub tone="warning">
                                telat {durationLabel(hours.late_minutes)}
                            </Sub>
                        )}
                        {status === 'di_luar_jadwal' && (
                            <Sub>di luar jadwal</Sub>
                        )}
                    </>
                ) : status === 'tidak_hadir' ? (
                    <Sub tone="danger">Tidak absen</Sub>
                ) : status === 'menunggu' ? (
                    <Sub>Belum absen</Sub>
                ) : (
                    <Sub>—</Sub>
                )}
            </TableCell>
            <TableCell className={cn('font-medium', numeric)}>
                {hours.check_out ? (
                    <StampText stamp={hours.check_out} />
                ) : (
                    <Sub>{hours.check_in ? 'Belum absen' : '—'}</Sub>
                )}
            </TableCell>
            <TableCell className={numeric}>
                {hours.minutes !== null ? (
                    durationLabel(hours.minutes)
                ) : needsCheck(hours) ? (
                    <Sub tone="warning">Periksa jamnya</Sub>
                ) : (
                    <Sub>—</Sub>
                )}
            </TableCell>
        </>
    );
}

/**
 * Monitoring User on the desktop (user, 2026-12-24): one row per employee, the
 * jam kerja of the chosen date beside the kehadiran and the inputs of the
 * month. A click on a row opens that employee.
 */
export function MonitoringUserTable({
    employees,
    hours,
    dateLabel: workDateLabel,
    periodLabel,
    ringkas,
    onOpen,
    onEdit,
    pdfHref,
}: {
    employees: EmployeeResume[];
    hours: Record<number, DateWorkHours>;
    dateLabel: string;
    periodLabel: string;
    /** Deferred: undefined while it is counted. */
    ringkas?: KepatuhanRingkas;
    onOpen: (employeeId: number) => void;
    /** Null = the viewer only reads. */
    onEdit: ((employee: EmployeeResume, hours: WorkHours) => void) | null;
    pdfHref: (employeeId: number) => string;
}) {
    const groups = GROUPS.map(([key, label]) => ({
        key,
        label,
        rows: employees.filter((employee) => employee.group === key),
    })).filter((group) => group.rows.length > 0);

    return (
        <div className="overflow-hidden rounded-md border border-border bg-card">
            <Table className="[&_td]:px-2 [&_th]:px-2">
                <TableHeader>
                    <TableRow className="hover:bg-transparent">
                        <TableHead rowSpan={2}>Pegawai</TableHead>
                        <TableHead
                            colSpan={4}
                            className="border-l border-border text-foreground normal-case"
                        >
                            {workDateLabel}
                        </TableHead>
                        <TableHead
                            colSpan={3}
                            className="border-l border-border text-foreground normal-case"
                        >
                            {periodLabel}
                        </TableHead>
                        <TableHead
                            rowSpan={2}
                            className="sticky right-0 bg-secondary text-right"
                        >
                            Aksi
                        </TableHead>
                    </TableRow>
                    <TableRow className="hover:bg-transparent">
                        <TableHead className="border-l border-border">
                            Jadwal
                        </TableHead>
                        <TableHead>Jam datang</TableHead>
                        <TableHead>Jam pulang</TableHead>
                        <TableHead>Jam kerja</TableHead>
                        <TableHead className="border-l border-border">
                            Hadir
                        </TableHead>
                        <TableHead>Total jam</TableHead>
                        <TableHead>Inputan</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {groups.map((group) => (
                        <Fragment key={group.key}>
                            <TableRow className="bg-muted/40 hover:bg-muted/40">
                                <TableCell
                                    colSpan={9}
                                    className="py-1.5 text-xs font-semibold"
                                >
                                    {group.label}{' '}
                                    <span className="font-normal text-muted-foreground">
                                        {group.rows.length} pegawai
                                    </span>
                                </TableCell>
                            </TableRow>
                            {group.rows.map((employee) => {
                                const day = hours[employee.id];
                                const k = employee.kehadiran;
                                const own = ringkas?.[employee.id];
                                const missed = own ? missedCount(own) : null;

                                return (
                                    <TableRow
                                        key={employee.id}
                                        className="group/row cursor-pointer"
                                        onClick={(event) => {
                                            if (
                                                !(
                                                    event.target as HTMLElement
                                                ).closest('a, button')
                                            ) {
                                                onOpen(employee.id);
                                            }
                                        }}
                                    >
                                        <TableCell className="min-w-36">
                                            <span className="font-medium">
                                                {employee.name}
                                            </span>
                                            <Sub>
                                                {employeeDetail(employee)}
                                            </Sub>
                                        </TableCell>
                                        {day ? (
                                            <>
                                                <ShiftCell shift={day.shift} />
                                                <HoursCells
                                                    hours={day}
                                                    status={day.status}
                                                />
                                            </>
                                        ) : (
                                            <TableCell colSpan={4} />
                                        )}
                                        <TableCell className={numeric}>
                                            {k.hadir}/{k.jadwal_kerja} hari
                                            <span className="ml-1 text-muted-foreground">
                                                {percent(k.percent)}
                                            </span>
                                            {(k.terlambat > 0 ||
                                                k.tidak_hadir > 0) && (
                                                <Sub>
                                                    {[
                                                        k.terlambat > 0 &&
                                                            `${k.terlambat} telat`,
                                                        k.tidak_hadir > 0 &&
                                                            `${k.tidak_hadir} tidak absen`,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </Sub>
                                            )}
                                        </TableCell>
                                        <TableCell className={numeric}>
                                            {employee.jam_kerja.days === 0 ? (
                                                <Sub>—</Sub>
                                            ) : (
                                                <>
                                                    {durationLabel(
                                                        employee.jam_kerja
                                                            .minutes,
                                                    )}
                                                    <Sub>
                                                        {
                                                            employee.jam_kerja
                                                                .days
                                                        }{' '}
                                                        hari
                                                    </Sub>
                                                </>
                                            )}
                                        </TableCell>
                                        <TableCell className={numeric}>
                                            {employee.pekerjaan.aktivitas ?? 0}{' '}
                                            aktivitas
                                            {ringkas === undefined ? (
                                                <Skeleton className="mt-1 h-3 w-20" />
                                            ) : (
                                                missed !== null &&
                                                missed > 0 && (
                                                    <Sub tone="danger">
                                                        {missed} belum diinput
                                                    </Sub>
                                                )
                                            )}
                                        </TableCell>
                                        <TableCell className="sticky right-0 bg-card">
                                            <div className="flex justify-end gap-1.5">
                                                {onEdit && day && (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        aria-label={`Ubah jam kerja ${employee.name}`}
                                                        onClick={() =>
                                                            onEdit(
                                                                employee,
                                                                day,
                                                            )
                                                        }
                                                    >
                                                        <Pencil className="size-3.5" />
                                                        Ubah
                                                    </Button>
                                                )}
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    aria-label={`Detail ${employee.name}`}
                                                    onClick={() =>
                                                        onOpen(employee.id)
                                                    }
                                                >
                                                    Detail
                                                </Button>
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                    title="Unduh PDF"
                                                >
                                                    <a
                                                        href={pdfHref(
                                                            employee.id,
                                                        )}
                                                        aria-label={`Unduh PDF ${employee.name}`}
                                                    >
                                                        <Download className="size-3.5" />
                                                    </a>
                                                </Button>
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                );
                            })}
                        </Fragment>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}

/** "Operator · Regu A · Leader Shift" */
export function employeeDetail(employee: EmployeeResume): string {
    return (
        [
            employee.position,
            employee.regu && `Regu ${employee.regu}`,
            employee.is_shift_leader && 'Leader Shift',
        ]
            .filter(Boolean)
            .join(' · ') || employee.bagian_label
    );
}

/** Realisasi Harian of one employee on the desktop: a row per date with its jam kerja. */
export function DailyHoursTable({
    days,
    total,
    lastDate,
    onEdit,
}: {
    days: Day[];
    total: EmployeeResume['jam_kerja'];
    /** The last date that can hold an absen. */
    lastDate: string;
    onEdit: ((day: Day) => void) | null;
}) {
    const [openDate, setOpenDate] = useState<string | null>(null);
    const columns = onEdit ? 9 : 8;

    return (
        <div className="overflow-hidden rounded-md border border-border">
            <Table>
                <TableHeader>
                    <TableRow className="hover:bg-transparent">
                        <TableHead>Tanggal</TableHead>
                        <TableHead>Jadwal</TableHead>
                        <TableHead>Jam datang</TableHead>
                        <TableHead>Jam pulang</TableHead>
                        <TableHead>Jam kerja</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead className="text-right">Logsheet</TableHead>
                        <TableHead className="text-right">Aktivitas</TableHead>
                        {onEdit && (
                            <TableHead className="text-right">Aksi</TableHead>
                        )}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {days.map((day) => {
                        const open = openDate === day.date;
                        const count = day.aktivitas.length;

                        return (
                            <Fragment key={day.date}>
                                <TableRow>
                                    <TableCell className={numeric}>
                                        <span className="font-medium">
                                            {dateLabel(day.date)}
                                        </span>
                                        <Sub>{day.name}</Sub>
                                    </TableCell>
                                    <ShiftCell shift={day.hours.shift} />
                                    <HoursCells
                                        hours={day.hours}
                                        status={day.status}
                                    />
                                    <TableCell>
                                        {day.status && (
                                            <span
                                                className={cn(
                                                    'rounded px-1.5 py-0.5 text-xs font-semibold whitespace-nowrap',
                                                    STATUS[day.status]
                                                        .className,
                                                )}
                                            >
                                                {STATUS[day.status].label}
                                            </span>
                                        )}
                                        {(day.note ?? day.hours.note) && (
                                            <span className="mt-0.5 block max-w-60 text-xs break-words text-muted-foreground">
                                                {[day.note, day.hours.note]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell
                                        className={cn('text-right', numeric)}
                                    >
                                        {day.logsheet || '—'}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {count === 0 ? (
                                            '—'
                                        ) : (
                                            <button
                                                type="button"
                                                aria-expanded={open}
                                                aria-label={`${count} aktivitas ${dateLabel(day.date)}`}
                                                onClick={() =>
                                                    setOpenDate(
                                                        open ? null : day.date,
                                                    )
                                                }
                                                className="inline-flex cursor-pointer items-center gap-1 rounded-md px-1.5 py-0.5 font-medium text-primary tabular-nums hover:bg-primary/10"
                                            >
                                                {count}
                                                <ChevronDown
                                                    className={cn(
                                                        'size-3.5 transition',
                                                        open && 'rotate-180',
                                                    )}
                                                />
                                            </button>
                                        )}
                                    </TableCell>
                                    {onEdit && (
                                        <TableCell className="text-right">
                                            {day.date <= lastDate && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    aria-label={`Ubah jam kerja ${dateLabel(day.date)}`}
                                                    onClick={() => onEdit(day)}
                                                >
                                                    <Pencil className="size-3.5" />
                                                    Ubah jam
                                                </Button>
                                            )}
                                        </TableCell>
                                    )}
                                </TableRow>
                                {open && (
                                    <TableRow className="bg-muted/30 hover:bg-muted/30">
                                        <TableCell colSpan={columns}>
                                            <ul className="space-y-1">
                                                {day.aktivitas.map(
                                                    (activity, index) => (
                                                        <li
                                                            key={index}
                                                            className="flex gap-3"
                                                        >
                                                            <span className="shrink-0 text-muted-foreground tabular-nums">
                                                                {activity.time}
                                                            </span>
                                                            <span className="min-w-0 break-words">
                                                                {
                                                                    activity.description
                                                                }
                                                            </span>
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        </TableCell>
                                    </TableRow>
                                )}
                            </Fragment>
                        );
                    })}
                </TableBody>
                <TableFooter>
                    <TableRow className="hover:bg-transparent">
                        <TableCell colSpan={4}>Total jam kerja</TableCell>
                        <TableCell
                            colSpan={columns - 4}
                            className="tabular-nums"
                        >
                            {durationLabel(total.minutes)}{' '}
                            <span className="font-normal text-muted-foreground">
                                dari {total.days} hari dengan jam datang dan jam
                                pulang
                            </span>
                        </TableCell>
                    </TableRow>
                </TableFooter>
            </Table>
        </div>
    );
}
