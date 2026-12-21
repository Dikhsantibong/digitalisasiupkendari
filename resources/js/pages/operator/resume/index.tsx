import { Deferred, Head, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRightLeft,
    BarChart3,
    CalendarDays,
    CheckCircle2,
    ChevronDown,
    ClipboardCheck,
    ClipboardList,
    Download,
    Eye,
    MessageCircle,
    Search,
    UserRound,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { toast } from 'sonner';
import { MonitoringTabs } from '@/components/monitoring/shared';
import type { MonitoringCapabilities } from '@/components/monitoring/shared';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { copyText } from '@/lib/kepatuhan-whatsapp';
import { missedGroups, resumeWhatsappText } from '@/lib/resume-kepatuhan';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import monitoring from '@/routes/monitoring';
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

type JadwalTaskRow = {
    date: string;
    module: string;
    label: string;
    title: string;
};

type Kepatuhan = {
    jadwal: JadwalRingkas & {
        terjadwal: number;
        per_jenis: (JadwalRingkas & { module: string; label: string })[];
        diinput_list?: JadwalTaskRow[];
        tidak_list: JadwalTaskRow[];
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
    /** Lembar Mutasi owed in the shifts worked (operators). */
    mutasi?: {
        wajib: number;
        kosong: number;
        list: {
            date: string;
            shift: string;
            status: string;
            status_label: string;
            role: string;
        }[];
    } | null;
    /** Monthly jadwal not made yet (coordinators, running month). */
    penjadwalan?: { module: string; label: string }[];
};

type KepatuhanRingkas = Record<
    number,
    {
        jadwal: JadwalRingkas;
        logsheet: LogsheetRingkas | null;
        mutasi?: { wajib: number; kosong: number } | null;
        penjadwalan?: number;
    }
>;

type DetailTab = 'kepatuhan' | 'input' | 'missed' | 'daily';

type Props = {
    unit: IdName;
    filters: {
        unit_id: number;
        month: number;
        year: number;
        employee_id: number | null;
    };
    period_label: string;
    can_monitoring?: boolean;
    capabilities?: MonitoringCapabilities | null;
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

const dateLabel = (value: string) =>
    new Date(`${value}T00:00:00`).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
    });

const share = (part: number, total: number) =>
    total > 0 ? `${Math.round((part / total) * 100)}%` : '-';

/**
 * Resume Statistik — ringkasan kehadiran, detail input/aktivitas, kepatuhan
 * jadwal & logsheet, serta unduh PDF per pegawai dalam menu Monitoring.
 */
export default function OperatorResume({
    unit,
    filters,
    period_label,
    can_monitoring = false,
    capabilities,
    options,
    employees,
    selected,
    days,
    sees_all,
    kepatuhan_ringkas,
    kepatuhan,
}: Props) {
    const [searchQuery, setSearchQuery] = useState('');
    const [bagianFilter, setBagianFilter] = useState('all');

    const visit = (patch: Partial<Props['filters']>) =>
        router.get(
            resume.index().url,
            { ...filters, ...patch },
            { preserveScroll: true },
        );

    const selectEmployee = (employeeId: number) => {
        if (!sees_all) {
            return;
        }

        if (selected?.id === employeeId) {
            document
                .getElementById('detail-pegawai')
                ?.scrollIntoView({ behavior: 'smooth', block: 'start' });

            return;
        }

        router.get(
            resume.index().url,
            { ...filters, employee_id: employeeId },
            {
                preserveScroll: false,
                onSuccess: () => {
                    document
                        .getElementById('detail-pegawai')
                        ?.scrollIntoView({
                            behavior: 'smooth',
                            block: 'start',
                        });
                },
            },
        );
    };

    const pekerjaanOf = (employee: EmployeeResume): [string, string][] =>
        Object.entries(
            options.pekerjaan_bagian[employee.bagian] ?? options.pekerjaan,
        );

    const bagianOptions = useMemo(() => {
        const seen = new Map<string, string>();

        for (const emp of employees) {
            if (!seen.has(emp.bagian)) {
                seen.set(emp.bagian, emp.bagian_label);
            }
        }

        return Array.from(seen.entries()).map(([value, label]) => ({
            value,
            label,
        }));
    }, [employees]);

    const filteredEmployees = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();

        return employees.filter((emp) => {
            if (bagianFilter !== 'all' && emp.bagian !== bagianFilter) {
                return false;
            }

            if (!q) {
                return true;
            }

            return (
                emp.name.toLowerCase().includes(q) ||
                (emp.position ?? '').toLowerCase().includes(q) ||
                (emp.regu ? `regu ${emp.regu}` : '')
                    .toLowerCase()
                    .includes(q) ||
                emp.bagian_label.toLowerCase().includes(q)
            );
        });
    }, [employees, bagianFilter, searchQuery]);

    const groups = (['shift', 'non_shift'] as const)
        .map((group) => ({
            group,
            rows: filteredEmployees.filter((e) => e.group === group),
        }))
        .filter((g) => g.rows.length > 0);

    return (
        <>
            <Head title="Resume Statistik" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Resume Statistik Pegawai"
                    description={`Ringkasan kehadiran, rincian data yang diinput & aktivitas, kepatuhan jadwal/logsheet, serta ekspor PDF ${sees_all ? 'setiap pegawai' : 'Anda'} — ${unit.name}, ${period_label}.`}
                />

                {can_monitoring && (
                    <MonitoringTabs
                        filters={{
                            month: filters.month,
                            year: filters.year,
                            service_unit_id: null,
                            unit_id: filters.unit_id,
                        }}
                        capabilities={capabilities ?? undefined}
                    />
                )}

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
                            className="w-full sm:w-52"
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
                        className="w-full sm:w-36"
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
                    {sees_all && bagianOptions.length > 1 && (
                        <OperasiSelect
                            label="Bagian"
                            value={bagianFilter}
                            onChange={setBagianFilter}
                            options={[
                                { value: 'all', label: 'Semua Bagian' },
                                ...bagianOptions,
                            ]}
                            className="w-full sm:w-44"
                        />
                    )}
                    {sees_all && (
                        <div className="col-span-2 flex flex-col gap-1 sm:ml-auto sm:w-64">
                            <span className="text-[11px] font-medium text-muted-foreground">
                                Cari Pegawai
                            </span>
                            <div className="relative">
                                <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    type="search"
                                    value={searchQuery}
                                    onChange={(e) =>
                                        setSearchQuery(e.target.value)
                                    }
                                    placeholder="Nama, regu, jabatan..."
                                    className="h-9 pl-8 text-[13px]"
                                />
                            </div>
                        </div>
                    )}
                </Card>

                {/* Panel Detail Pegawai Terpilih: Ringkasan, Yang Diinput & Aktivitas, Yang Tidak Diinput, PDF */}
                {selected && (
                    <SelectedEmployeeDetail
                        key={selected.id}
                        unit={unit}
                        periodLabel={period_label}
                        filters={filters}
                        employee={selected}
                        pekerjaan={pekerjaanOf(selected)}
                        days={days}
                        absen={options.absen}
                        kepatuhan={kepatuhan}
                        ringkas={kepatuhan_ringkas?.[selected.id]}
                    />
                )}

                {employees.length === 0 ? (
                    <p className="rounded-md border border-dashed border-border p-6 text-center text-[13px] text-muted-foreground">
                        Belum ada pegawai di Jadwal Shift unit ini.
                    </p>
                ) : groups.length === 0 ? (
                    <p className="rounded-md border border-dashed border-border p-6 text-center text-[13px] text-muted-foreground">
                        Tidak ada pegawai yang cocok dengan pencarian Anda.
                    </p>
                ) : null}

                {groups.map(({ group, rows }) => (
                    <section key={group} className="flex flex-col gap-2">
                        {sees_all && (
                            <div className="flex items-center justify-between">
                                <h2 className="text-sm font-semibold text-foreground">
                                    {group === 'shift'
                                        ? 'Kerja Shift'
                                        : 'Non Shift'}{' '}
                                    <span className="font-normal text-muted-foreground">
                                        ({rows.length} pegawai)
                                    </span>
                                </h2>
                            </div>
                        )}
                        <div className="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                            {rows.map((employee) => {
                                const isSelected = selected?.id === employee.id;
                                const pdfUrl = resume.pdf({
                                    query: {
                                        unit_id: filters.unit_id,
                                        month: filters.month,
                                        year: filters.year,
                                        employee_id: employee.id,
                                    },
                                }).url;

                                return (
                                    <div
                                        key={employee.id}
                                        role={sees_all ? 'button' : undefined}
                                        tabIndex={sees_all ? 0 : undefined}
                                        onClick={() =>
                                            sees_all &&
                                            selectEmployee(employee.id)
                                        }
                                        onKeyDown={(e) => {
                                            if (
                                                sees_all &&
                                                (e.key === 'Enter' ||
                                                    e.key === ' ')
                                            ) {
                                                e.preventDefault();
                                                selectEmployee(employee.id);
                                            }
                                        }}
                                        className={cn(
                                            'flex w-full min-w-0 flex-col justify-between rounded-xl border bg-card p-3 text-left transition',
                                            isSelected
                                                ? 'border-primary ring-1 ring-primary'
                                                : 'border-border',
                                            sees_all &&
                                                'cursor-pointer hover:border-primary/60',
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
                                        <div className="mt-2.5 flex items-center justify-between gap-2 border-t border-border pt-2">
                                            {sees_all ? (
                                                <button
                                                    type="button"
                                                    onClick={(e) => {
                                                        e.stopPropagation();
                                                        selectEmployee(
                                                            employee.id,
                                                        );
                                                    }}
                                                    className={cn(
                                                        'inline-flex cursor-pointer items-center gap-1.5 rounded-md px-2.5 py-1 text-[12px] font-medium transition',
                                                        isSelected
                                                            ? 'bg-primary text-primary-foreground'
                                                            : 'bg-primary/10 text-primary hover:bg-primary/20',
                                                    )}
                                                >
                                                    <Eye className="size-3.5" />
                                                    {isSelected
                                                        ? 'Detail Dibuka'
                                                        : 'Lihat Detail'}
                                                </button>
                                            ) : (
                                                <span className="text-[11px] text-muted-foreground">
                                                    Detail &amp; aktivitas di
                                                    atas
                                                </span>
                                            )}
                                            <a
                                                href={pdfUrl}
                                                onClick={(e) =>
                                                    e.stopPropagation()
                                                }
                                                className="inline-flex items-center gap-1 rounded-md border border-border bg-background px-2.5 py-1 text-[12px] font-medium text-foreground transition hover:bg-muted"
                                            >
                                                <Download className="size-3.5" />
                                                PDF
                                            </a>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </section>
                ))}
            </div>
        </>
    );
}

function SelectedEmployeeDetail({
    unit,
    periodLabel,
    filters,
    employee,
    pekerjaan,
    days,
    absen,
    kepatuhan,
    ringkas,
}: {
    unit: IdName;
    periodLabel: string;
    filters: Props['filters'];
    employee: EmployeeResume;
    pekerjaan: [string, string][];
    days: Day[];
    absen: Record<string, string>;
    kepatuhan?: Kepatuhan | null;
    ringkas?: KepatuhanRingkas[number];
}) {
    const [tab, setTab] = useState<DetailTab>('kepatuhan');
    const [activitySearch, setActivitySearch] = useState('');
    const [openDay, setOpenDay] = useState<number | null>(null);

    const allActivities = useMemo(() => {
        const list: {
            day: number;
            date: string;
            dayName: string;
            time: string;
            description: string;
        }[] = [];

        for (const day of days) {
            for (const act of day.aktivitas) {
                list.push({
                    day: day.day,
                    date: day.date,
                    dayName: day.name,
                    time: act.time,
                    description: act.description,
                });
            }
        }

        return list.reverse();
    }, [days]);

    const filteredActivities = useMemo(() => {
        const q = activitySearch.trim().toLowerCase();

        if (!q) {
            return allActivities;
        }

        return allActivities.filter(
            (a) =>
                a.description.toLowerCase().includes(q) ||
                a.date.includes(q) ||
                a.dayName.toLowerCase().includes(q) ||
                a.time.includes(q),
        );
    }, [allActivities, activitySearch]);

    const absenceOrLateDays = useMemo(
        () =>
            days.filter(
                (d) => d.status === 'tidak_hadir' || d.status === 'terlambat',
            ),
        [days],
    );

    const pdfHref = resume.pdf({
        query: {
            unit_id: filters.unit_id,
            month: filters.month,
            year: filters.year,
            employee_id: employee.id,
        },
    }).url;

    const totalActivities = allActivities.length;
    const missedTotal =
        (ringkas?.jadwal.tidak ?? kepatuhan?.jadwal.tidak ?? 0) +
        (ringkas?.logsheet?.jam_kosong ??
            kepatuhan?.logsheet?.jam_kosong ??
            0) +
        (ringkas?.logsheet?.status_kosong ??
            kepatuhan?.logsheet?.status_kosong ??
            0) +
        (ringkas?.mutasi?.kosong ?? kepatuhan?.mutasi?.kosong ?? 0) +
        (ringkas?.penjadwalan ?? kepatuhan?.penjadwalan?.length ?? 0);

    const tabs: { key: DetailTab; label: string; count?: number }[] = [
        { key: 'kepatuhan', label: 'Ringkasan & Kepatuhan' },
        {
            key: 'input',
            label: 'Yang Diinput & Aktivitas',
            count: totalActivities,
        },
        {
            key: 'missed',
            label: 'Yang Tidak Diinput',
            count: missedTotal,
        },
        { key: 'daily', label: 'Realisasi Harian', count: days.length },
    ];

    const k = employee.kehadiran;
    const absences = Object.entries(absen).filter(
        ([code]) => (k.absen[code] ?? 0) > 0,
    );

    return (
        <section id="detail-pegawai" className="scroll-mt-16">
            <Card className="gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3 border-b border-border pb-3">
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                            <h2 className="text-base font-semibold text-foreground">
                                Detail Pegawai — {employee.name}
                            </h2>
                            <span className="rounded bg-primary/10 px-2 py-0.5 text-[11px] font-medium text-primary">
                                {employee.bagian_label}
                            </span>
                            {employee.regu && (
                                <span className="rounded bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground">
                                    Regu {employee.regu}
                                    {employee.is_shift_leader
                                        ? ' · Leader Shift'
                                        : ''}
                                </span>
                            )}
                        </div>
                        <p className="mt-0.5 text-[12px] text-muted-foreground">
                            {employee.position ?? '-'} · {unit.name} ·{' '}
                            {periodLabel} · Kehadiran{' '}
                            <strong className="text-foreground">
                                {percent(k.percent)}
                            </strong>{' '}
                            ({k.hadir}/{k.jadwal_kerja} hari)
                        </p>
                        {!employee.has_account && (
                            <p className="mt-1 text-[12px] text-amber-600">
                                Pegawai ini belum terhubung ke akun, jadi absen
                                &amp; inputan pekerjaannya belum tercatat.
                            </p>
                        )}
                    </div>
                    <Button asChild variant="default" size="sm">
                        <a href={pdfHref}>
                            <Download className="size-4" />
                            Unduh PDF Lengkap
                        </a>
                    </Button>
                </div>

                {/* Detail Tabs */}
                <div className="flex flex-wrap gap-1.5 border-b border-border pb-2.5">
                    {tabs.map((t) => (
                        <button
                            key={t.key}
                            type="button"
                            onClick={() => setTab(t.key)}
                            className={cn(
                                'inline-flex cursor-pointer items-center gap-1.5 rounded-md border px-3 py-1.5 text-[12px] font-medium transition',
                                tab === t.key
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-background text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <span>{t.label}</span>
                            {t.count !== undefined && (
                                <span
                                    className={cn(
                                        'py-0.2 rounded px-1.5 text-[11px] tabular-nums',
                                        tab === t.key
                                            ? 'bg-primary-foreground/20 text-primary-foreground'
                                            : t.key === 'missed' && t.count > 0
                                              ? 'bg-rose-500/15 text-rose-700 dark:text-rose-400'
                                              : 'bg-muted text-muted-foreground',
                                    )}
                                >
                                    {t.count}
                                </span>
                            )}
                        </button>
                    ))}
                </div>

                {tab === 'kepatuhan' && (
                    <div className="flex flex-col gap-4">
                        <div className="flex flex-wrap gap-2 text-[12px]">
                            <span className="rounded-md border border-border bg-muted/30 px-2.5 py-1">
                                Shift: P {k.shift.P} · S {k.shift.S} · M{' '}
                                {k.shift.M} · OFF {k.shift.OFF}
                            </span>
                            <span className="rounded-md border border-border bg-muted/30 px-2.5 py-1">
                                Terlambat: {k.terlambat} kali
                            </span>
                            <span className="rounded-md border border-border bg-muted/30 px-2.5 py-1">
                                Di luar jadwal: {k.di_luar_jadwal} kali
                            </span>
                            {absences.map(([code, label]) => (
                                <span
                                    key={code}
                                    className="rounded-md border border-amber-200 bg-amber-50 px-2.5 py-1 text-amber-800"
                                >
                                    {label}: {k.absen[code]}
                                </span>
                            ))}
                            {(employee.tukar_shift.menggantikan > 0 ||
                                employee.tukar_shift.digantikan > 0) && (
                                <span className="rounded-md border border-violet-200 bg-violet-50 px-2.5 py-1 text-violet-800">
                                    Tukar shift: menggantikan{' '}
                                    {employee.tukar_shift.menggantikan} ·
                                    digantikan {employee.tukar_shift.digantikan}
                                </span>
                            )}
                        </div>

                        <Deferred
                            data="kepatuhan"
                            fallback={<KepatuhanSkeleton />}
                        >
                            {() =>
                                kepatuhan ? (
                                    <KepatuhanSummarySection
                                        kepatuhan={kepatuhan}
                                    />
                                ) : null
                            }
                        </Deferred>
                    </div>
                )}

                {tab === 'input' && (
                    <div className="flex flex-col gap-4">
                        <div>
                            <h3 className="mb-2 flex items-center gap-1.5 text-[12px] font-semibold text-foreground uppercase">
                                <CheckCircle2 className="size-4 text-emerald-600" />
                                Rekap Data yang Diinput ({employee.bagian_label}
                                )
                            </h3>
                            <div className="grid grid-cols-2 gap-2 md:grid-cols-4">
                                {pekerjaan.map(([key, label]) => (
                                    <div
                                        key={key}
                                        className={cn(
                                            'rounded-md border border-border px-3 py-2',
                                            key === 'aktivitas' &&
                                                'bg-primary/5',
                                        )}
                                    >
                                        <div className="text-[11px] text-muted-foreground">
                                            {label}
                                        </div>
                                        <div className="text-lg font-semibold text-foreground tabular-nums">
                                            {employee.pekerjaan[key] ?? 0}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <Deferred
                            data="kepatuhan"
                            fallback={<KepatuhanSkeleton />}
                        >
                            {() =>
                                kepatuhan ? (
                                    <div className="flex flex-col gap-1.5">
                                        <h3 className="text-[12px] font-semibold text-foreground uppercase">
                                            Jadwal Wajib yang Sudah Diinput (
                                            {kepatuhan.jadwal.diinput_list
                                                ?.length ?? 0}
                                            )
                                        </h3>
                                        {(kepatuhan.jadwal.diinput_list ?? [])
                                            .length === 0 ? (
                                            <p className="rounded-md border border-dashed border-border px-3 py-3 text-[12px] text-muted-foreground">
                                                Belum ada jadwal wajib yang
                                                tercatat sudah diinput pada
                                                periode ini.
                                            </p>
                                        ) : (
                                            <ul className="max-h-56 divide-y divide-border overflow-y-auto rounded-md border border-border text-[12px]">
                                                {(
                                                    kepatuhan.jadwal
                                                        .diinput_list ?? []
                                                ).map((row, index) => (
                                                    <li
                                                        key={index}
                                                        className="flex gap-3 px-3 py-1.5"
                                                    >
                                                        <span className="w-16 shrink-0 text-muted-foreground tabular-nums">
                                                            {dateLabel(
                                                                row.date,
                                                            )}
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
                                        )}
                                    </div>
                                ) : null
                            }
                        </Deferred>

                        <div className="flex flex-col gap-2">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h3 className="text-[12px] font-semibold text-foreground uppercase">
                                    Rincian Seluruh Aktivitas &amp; Inputan (
                                    {filteredActivities.length})
                                </h3>
                                <div className="relative w-full sm:w-64">
                                    <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                                    <Input
                                        type="search"
                                        value={activitySearch}
                                        onChange={(e) =>
                                            setActivitySearch(e.target.value)
                                        }
                                        placeholder="Cari aktivitas atau inputan..."
                                        className="h-8 pl-8 text-[12px]"
                                    />
                                </div>
                            </div>
                            {filteredActivities.length === 0 ? (
                                <p className="rounded-md border border-dashed border-border px-3 py-4 text-center text-[12px] text-muted-foreground">
                                    Belum ada aktivitas yang tercatat pada
                                    filter ini.
                                </p>
                            ) : (
                                <ul className="max-h-80 divide-y divide-border overflow-y-auto rounded-md border border-border text-[12px]">
                                    {filteredActivities.map((act, index) => (
                                        <li
                                            key={`${act.date}-${act.time}-${index}`}
                                            className="flex flex-wrap items-baseline gap-2.5 px-3 py-2"
                                        >
                                            <span className="w-24 shrink-0 text-muted-foreground tabular-nums">
                                                {dateLabel(act.date)} ·{' '}
                                                {act.time}
                                            </span>
                                            <span className="min-w-0 flex-1 text-foreground">
                                                {act.description}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </div>
                )}

                {tab === 'missed' && (
                    <div className="flex flex-col gap-4">
                        <Deferred
                            data="kepatuhan"
                            fallback={<KepatuhanSkeleton />}
                        >
                            {() =>
                                kepatuhan ? (
                                    <KepatuhanMissedSection
                                        kepatuhan={kepatuhan}
                                        employeeName={employee.name}
                                        unitName={unit.name}
                                        periodLabel={periodLabel}
                                        pageUrl={
                                            resume.index({
                                                query: {
                                                    unit_id: filters.unit_id,
                                                    month: filters.month,
                                                    year: filters.year,
                                                    employee_id: employee.id,
                                                },
                                            }).url
                                        }
                                    />
                                ) : null
                            }
                        </Deferred>

                        <div className="flex flex-col gap-1.5">
                            <h3 className="flex items-center gap-1.5 text-[12px] font-semibold text-foreground uppercase">
                                <AlertTriangle className="size-3.5 text-amber-600" />
                                Tidak Hadir &amp; Terlambat Absen (
                                {absenceOrLateDays.length})
                            </h3>
                            {absenceOrLateDays.length === 0 ? (
                                <p className="text-[12px] text-muted-foreground">
                                    Tidak ada catatan terlambat atau tidak hadir
                                    pada periode ini.
                                </p>
                            ) : (
                                <ul className="max-h-56 divide-y divide-border overflow-y-auto rounded-md border border-border text-[12px]">
                                    {absenceOrLateDays.map((day) => (
                                        <li
                                            key={day.date}
                                            className="flex flex-wrap items-center justify-between gap-2 px-3 py-1.5"
                                        >
                                            <span className="text-foreground">
                                                {dateLabel(day.date)} (
                                                {day.name}) · Shift{' '}
                                                {day.code ?? '-'}
                                            </span>
                                            <span
                                                className={cn(
                                                    'rounded px-2 py-0.5 text-[11px] font-semibold',
                                                    day.status
                                                        ? STATUS[day.status]
                                                              .className
                                                        : '',
                                                )}
                                            >
                                                {day.status
                                                    ? STATUS[day.status].label
                                                    : '-'}
                                                {day.late_minutes
                                                    ? ` (${day.late_minutes} menit)`
                                                    : ''}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </div>
                )}

                {tab === 'daily' && (
                    <div className="flex flex-col gap-2">
                        <div className="flex items-center justify-between">
                            <h3 className="flex items-center gap-1.5 text-[12px] font-semibold text-foreground uppercase">
                                <CalendarDays className="size-4 text-primary" />
                                Realisasi Kehadiran &amp; Aktivitas Harian
                            </h3>
                            <span className="text-[11px] text-muted-foreground">
                                Klik baris tanggal untuk melihat aktivitas hari
                                itu
                            </span>
                        </div>
                        <div className="divide-y divide-border rounded-md border border-border">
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
                                            className="flex w-full cursor-pointer items-center gap-3 px-3 py-2 text-left transition hover:bg-muted/30 disabled:cursor-default disabled:hover:bg-transparent"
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
                        </div>
                    </div>
                )}
            </Card>
        </section>
    );
}

function KepatuhanSkeleton() {
    return (
        <div className="flex flex-col gap-3">
            <Skeleton className="h-4 w-48 animate-pulse" />
            <div className="grid grid-cols-2 gap-2 md:grid-cols-4">
                {[0, 1, 2, 3].map((i) => (
                    <Skeleton key={i} className="h-14 animate-pulse" />
                ))}
            </div>
            <Skeleton className="h-24 animate-pulse" />
        </div>
    );
}

function KepatuhanSummarySection({ kepatuhan }: { kepatuhan: Kepatuhan }) {
    const { jadwal, logsheet } = kepatuhan;
    const due = jadwal.total - jadwal.berjalan;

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
        ...(kepatuhan.mutasi
            ? ([
                  [
                      'Lembar mutasi belum lengkap',
                      String(kepatuhan.mutasi.kosong),
                      `dari ${kepatuhan.mutasi.wajib} shift`,
                  ],
              ] as [string, string, string][])
            : []),
        ...((kepatuhan.penjadwalan?.length ?? 0) > 0
            ? ([
                  [
                      'Jadwal bulanan belum dibuat',
                      String(kepatuhan.penjadwalan?.length ?? 0),
                      'bulan berjalan',
                  ],
              ] as [string, string, string][])
            : []),
    ];

    return (
        <div className="flex flex-col gap-4">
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

            <p className="text-[11px] text-muted-foreground">
                Jadwal dihitung dari halaman jadwal tiap bagian sampai hari ini
                (jadwal hari ini yang belum diinput belum dihitung tidak
                diinput). Logsheet dihitung per jam baca mesin unit di dalam
                shift yang dijalani setelah jam terkunci; jam mesin yang tidak
                beroperasi tidak diwajibkan.
            </p>
        </div>
    );
}

/**
 * Yang belum diinput, in the Kepatuhan WhatsApp wording (user, 2026-12-21):
 * hari · mesin · jam kosong as ranges (machines with the same hours on one
 * line), status mesin, lembar mutasi per hari & shift, tugas jadwal and jadwal
 * bulanan — with a button copying it as a personal WhatsApp reminder.
 */
function KepatuhanMissedSection({
    kepatuhan,
    employeeName,
    unitName,
    periodLabel,
    pageUrl,
}: {
    kepatuhan: Kepatuhan;
    employeeName: string;
    unitName: string;
    periodLabel: string;
    pageUrl: string;
}) {
    const groups = useMemo(() => missedGroups(kepatuhan), [kepatuhan]);
    const [copying, setCopying] = useState(false);

    const copy = async () => {
        setCopying(true);
        const copied = await copyText(
            resumeWhatsappText(
                employeeName,
                unitName,
                periodLabel,
                groups,
                new URL(pageUrl, window.location.origin).toString(),
            ),
        );
        setCopying(false);

        if (copied) {
            toast.success('Rincian disalin. Tempel di WhatsApp.');
        } else {
            toast.error('Gagal menyalin. Coba lagi.');
        }
    };

    return (
        <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-[12px] text-muted-foreground">
                    Rincian input yang belum diisi pada periode ini, per hari,
                    shift dan jam.
                </p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={copy}
                    disabled={copying}
                    className="gap-1.5"
                    title="Salin rincian sebagai pesan pengingat WhatsApp"
                >
                    <MessageCircle className="size-4 text-green-600" />
                    Salin WhatsApp
                </Button>
            </div>

            {groups.map((group) => (
                <div key={group.key} className="flex flex-col gap-1.5">
                    <h3 className="text-[12px] font-semibold text-foreground uppercase">
                        {group.title} ({group.count} {group.unit})
                    </h3>
                    {group.lines.length === 0 ? (
                        <p className="text-[12px] text-muted-foreground">
                            {group.count === 0
                                ? 'Tidak ada, sudah lengkap.'
                                : 'Rincian tidak tersedia.'}
                        </p>
                    ) : (
                        <ul className="max-h-64 divide-y divide-border overflow-y-auto rounded-md border border-border text-[12px]">
                            {group.lines.map((line, index) => {
                                const [day, ...rest] = line.split(' · ');

                                return (
                                    <li
                                        key={index}
                                        className="flex gap-3 px-3 py-1.5"
                                    >
                                        {group.key === 'penjadwalan' ? (
                                            <span className="min-w-0 text-foreground">
                                                {line}
                                            </span>
                                        ) : (
                                            <>
                                                <span className="w-24 shrink-0 text-muted-foreground tabular-nums">
                                                    {day}
                                                </span>
                                                <span className="min-w-0 text-foreground">
                                                    {rest.join(' · ')}
                                                </span>
                                            </>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </div>
            ))}
        </div>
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
                        {ringkas.mutasi && (
                            <KepatuhanLine
                                label="Mutasi belum lengkap"
                                value={`${ringkas.mutasi.kosong}/${ringkas.mutasi.wajib}`}
                                alert={ringkas.mutasi.kosong > 0}
                            />
                        )}
                        {(ringkas.penjadwalan ?? 0) > 0 && (
                            <KepatuhanLine
                                label="Jadwal belum dibuat"
                                value={String(ringkas.penjadwalan)}
                                alert
                            />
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
        { title: 'Monitoring', href: monitoring.index() },
        { title: 'Resume Statistik', href: resume.index() },
    ],
};
