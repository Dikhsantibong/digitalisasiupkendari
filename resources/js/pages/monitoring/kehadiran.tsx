import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeftRight,
    CalendarClock,
    ExternalLink,
    Search,
    Thermometer,
    UserRoundCheck,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import {
    MonitoringFilterBar,
    MonitoringTabs,
    PercentPill,
} from '@/components/monitoring/shared';
import type {
    MonitoringCapabilities,
    MonitoringFilters,
    MonitoringOptions,
} from '@/components/monitoring/shared';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import monitoring from '@/routes/monitoring';
import type { Tone } from '@/types';

type EmployeeRow = {
    id: number;
    unit_id: number;
    unit_name: string;
    name: string;
    nip: string | null;
    position: string | null;
    regu: string | null;
    group: string;
    group_label: string;
    hadir: number;
    terlambat: number;
    tidak_hadir: number;
    jadwal_kerja: number;
    sakit: number;
    izin: number;
    cuti: number;
    alpha: number;
    tukar_shift: number;
    percent: number | null;
    schedule_url: string;
};

type RequestRow = {
    id: number;
    unit_id: number;
    unit_name: string;
    employee_name: string;
    regu: string | null;
    position: string | null;
    type: string;
    type_label: string;
    status: string;
    status_label: string;
    status_tone: string;
    start_date: string;
    end_date: string;
    swap_date: string | null;
    substitute_name: string | null;
    substitute_regu: string | null;
    reason: string;
    decider_name: string | null;
    decided_at: string | null;
    url: string;
};

type Props = {
    filters: MonitoringFilters;
    options: MonitoringOptions;
    capabilities?: MonitoringCapabilities;
    period_label: string;
    summary: {
        total_employees: number;
        hadir: number;
        terlambat: number;
        tidak_hadir: number;
        jadwal_kerja: number;
        percent: number | null;
        sakit: number;
        izin: number;
        cuti: number;
        alpha: number;
        tukar_shift: number;
        pending_requests: number;
    };
    employees: EmployeeRow[];
    requests: RequestRow[];
};

const REQ_FILTERS = [
    { key: 'all', label: 'Semua Pengajuan' },
    { key: 'sakit', label: 'Sakit' },
    { key: 'izin', label: 'Izin' },
    { key: 'cuti', label: 'Cuti' },
    { key: 'tukar_shift', label: 'Tukar Shift' },
    { key: 'pending', label: 'Menunggu' },
] as const;

export default function MonitoringKehadiran({
    filters,
    options,
    capabilities,
    period_label,
    summary,
    employees,
    requests,
}: Props) {
    const [tab, setTab] = useState<'employees' | 'requests'>('employees');
    const [search, setSearch] = useState('');
    const [groupFilter, setGroupFilter] = useState<
        'all' | 'shift' | 'non_shift'
    >('all');
    const [reqFilter, setReqFilter] =
        useState<(typeof REQ_FILTERS)[number]['key']>('all');

    const shownEmployees = useMemo(() => {
        const q = search.trim().toLowerCase();

        return employees.filter((e) => {
            if (groupFilter !== 'all' && e.group !== groupFilter) {
                return false;
            }

            if (q !== '') {
                return (
                    e.name.toLowerCase().includes(q) ||
                    e.unit_name.toLowerCase().includes(q) ||
                    (e.regu ?? '').toLowerCase().includes(q) ||
                    (e.position ?? '').toLowerCase().includes(q)
                );
            }

            return true;
        });
    }, [employees, groupFilter, search]);

    const shownRequests = useMemo(() => {
        const q = search.trim().toLowerCase();

        return requests.filter((r) => {
            if (reqFilter === 'pending') {
                if (
                    r.status !== 'menunggu_pengganti' &&
                    r.status !== 'menunggu_persetujuan'
                ) {
                    return false;
                }
            } else if (reqFilter !== 'all' && r.type !== reqFilter) {
                return false;
            }

            if (q !== '') {
                return (
                    r.employee_name.toLowerCase().includes(q) ||
                    r.unit_name.toLowerCase().includes(q) ||
                    (r.substitute_name ?? '').toLowerCase().includes(q) ||
                    r.reason.toLowerCase().includes(q)
                );
            }

            return true;
        });
    }, [requests, reqFilter, search]);

    return (
        <>
            <Head title="Monitoring — Kehadiran, Sakit & Tukar Shift" />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Monitoring Kehadiran, Sakit & Tukar Shift"
                    description={`Rekap kehadiran presensi GPS, sakit, izin, cuti, alpha & tukar shift pegawai — ${period_label}.`}
                />
                <MonitoringTabs filters={filters} capabilities={capabilities} />
                <MonitoringFilterBar
                    url={monitoring.kehadiran().url}
                    filters={filters}
                    options={options}
                >
                    <label className="flex flex-col gap-1 text-[13px]">
                        <span className="text-muted-foreground">
                            Cari pegawai / unit
                        </span>
                        <span className="relative">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Nama / regu / unit…"
                                className="h-9 w-52 pl-8"
                            />
                        </span>
                    </label>
                </MonitoringFilterBar>

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div className="rounded-md border border-border bg-card p-4">
                        <div className="flex items-center justify-between text-[13px] text-muted-foreground">
                            <span>Kehadiran Presensi</span>
                            <UserRoundCheck className="size-4 text-primary" />
                        </div>
                        <p className="mt-1 text-2xl font-bold text-foreground tabular-nums">
                            {summary.percent === null
                                ? '—'
                                : `${summary.percent}%`}
                            <span className="ml-1.5 text-xs font-medium text-muted-foreground">
                                ({summary.total_employees} pegawai)
                            </span>
                        </p>
                        <p className="mt-1 text-[12px] text-muted-foreground">
                            Hadir: <b>{summary.hadir}</b> (Terlambat{' '}
                            {summary.terlambat}) · Tdk Hadir:{' '}
                            <b
                                className={
                                    summary.tidak_hadir > 0
                                        ? 'text-rose-600'
                                        : ''
                                }
                            >
                                {summary.tidak_hadir}
                            </b>
                        </p>
                    </div>

                    <div className="rounded-md border border-border bg-card p-4">
                        <div className="flex items-center justify-between text-[13px] text-muted-foreground">
                            <span>Sakit, Izin, Cuti &amp; Alpha</span>
                            <Thermometer className="size-4 text-primary" />
                        </div>
                        <p className="mt-1 text-2xl font-bold text-foreground tabular-nums">
                            {summary.sakit +
                                summary.izin +
                                summary.cuti +
                                summary.alpha}
                            <span className="ml-1.5 text-xs font-medium text-muted-foreground">
                                hari jadwal
                            </span>
                        </p>
                        <p className="mt-1 text-[12px] text-muted-foreground">
                            Sakit: <b>{summary.sakit}</b> · Izin:{' '}
                            <b>{summary.izin}</b> · Cuti: <b>{summary.cuti}</b>{' '}
                            · Alpha:{' '}
                            <b
                                className={
                                    summary.alpha > 0 ? 'text-rose-600' : ''
                                }
                            >
                                {summary.alpha}
                            </b>
                        </p>
                    </div>

                    <div className="rounded-md border border-border bg-card p-4">
                        <div className="flex items-center justify-between text-[13px] text-muted-foreground">
                            <span>Tukar Shift Disetujui</span>
                            <ArrowLeftRight className="size-4 text-primary" />
                        </div>
                        <p className="mt-1 text-2xl font-bold text-foreground tabular-nums">
                            {summary.tukar_shift}
                            <span className="ml-1.5 text-xs font-medium text-muted-foreground">
                                kali
                            </span>
                        </p>
                        <p className="mt-1 text-[12px] text-muted-foreground">
                            Total {requests.length} pengajuan absensi di periode
                            ini.
                        </p>
                    </div>

                    <div className="rounded-md border border-border bg-card p-4">
                        <div className="flex items-center justify-between text-[13px] text-muted-foreground">
                            <span>Pengajuan Menunggu</span>
                            <CalendarClock className="size-4 text-primary" />
                        </div>
                        <p
                            className={cn(
                                'mt-1 text-2xl font-bold tabular-nums',
                                summary.pending_requests > 0
                                    ? 'text-amber-600'
                                    : 'text-foreground',
                            )}
                        >
                            {summary.pending_requests}
                        </p>
                        <p className="mt-1 text-[12px] text-muted-foreground">
                            Menunggu konfirmasi pengganti / persetujuan.
                        </p>
                    </div>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div
                        className="flex rounded-lg bg-muted p-1"
                        role="tablist"
                    >
                        <button
                            type="button"
                            role="tab"
                            aria-selected={tab === 'employees'}
                            onClick={() => setTab('employees')}
                            className={cn(
                                'rounded-md px-3 py-1.5 text-[13px] font-medium transition',
                                tab === 'employees'
                                    ? 'bg-background text-foreground shadow-sm'
                                    : 'text-muted-foreground',
                            )}
                        >
                            Rekap Kehadiran Pegawai ({shownEmployees.length})
                        </button>
                        <button
                            type="button"
                            role="tab"
                            aria-selected={tab === 'requests'}
                            onClick={() => setTab('requests')}
                            className={cn(
                                'rounded-md px-3 py-1.5 text-[13px] font-medium transition',
                                tab === 'requests'
                                    ? 'bg-background text-foreground shadow-sm'
                                    : 'text-muted-foreground',
                            )}
                        >
                            Pengajuan Sakit, Izin, Cuti &amp; Tukar Shift (
                            {shownRequests.length})
                        </button>
                    </div>

                    {tab === 'employees' ? (
                        <div className="flex flex-wrap gap-1.5">
                            {(['all', 'shift', 'non_shift'] as const).map(
                                (key) => (
                                    <button
                                        key={key}
                                        type="button"
                                        onClick={() => setGroupFilter(key)}
                                        className={cn(
                                            'rounded-md border px-2.5 py-1 text-[12.5px] font-medium transition',
                                            groupFilter === key
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'border-border bg-card text-foreground',
                                        )}
                                    >
                                        {key === 'all'
                                            ? 'Semua'
                                            : key === 'shift'
                                              ? 'Kerja Shift'
                                              : 'Non Shift'}
                                    </button>
                                ),
                            )}
                        </div>
                    ) : (
                        <div className="flex flex-wrap gap-1.5">
                            {REQ_FILTERS.map((item) => (
                                <button
                                    key={item.key}
                                    type="button"
                                    onClick={() => setReqFilter(item.key)}
                                    className={cn(
                                        'rounded-md border px-2.5 py-1 text-[12.5px] font-medium transition',
                                        reqFilter === item.key
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-card text-foreground',
                                    )}
                                >
                                    {item.label}
                                </button>
                            ))}
                        </div>
                    )}
                </div>

                {tab === 'employees' ? (
                    <div className="overflow-hidden rounded-md border border-border bg-card">
                        <div className="overflow-x-auto">
                            <table
                                className="w-full border-collapse text-[13px]"
                                data-keep-table
                            >
                                <thead>
                                    <tr className="border-b border-border bg-muted/50 text-left text-[12px] text-muted-foreground">
                                        <th className="px-3 py-2.5 font-semibold">
                                            Pegawai
                                        </th>
                                        <th className="px-3 py-2.5 font-semibold">
                                            Unit
                                        </th>
                                        <th className="px-3 py-2.5 font-semibold">
                                            Kelompok
                                        </th>
                                        <th className="px-2 py-2.5 text-center font-semibold">
                                            Hadir
                                        </th>
                                        <th className="px-2 py-2.5 text-center font-semibold">
                                            Terlambat
                                        </th>
                                        <th className="px-2 py-2.5 text-center font-semibold">
                                            Tdk Hadir
                                        </th>
                                        <th className="px-2 py-2.5 text-center font-semibold">
                                            Sakit
                                        </th>
                                        <th className="px-2 py-2.5 text-center font-semibold">
                                            Izin
                                        </th>
                                        <th className="px-2 py-2.5 text-center font-semibold">
                                            Cuti
                                        </th>
                                        <th className="px-2 py-2.5 text-center font-semibold">
                                            Alpha
                                        </th>
                                        <th className="px-2 py-2.5 text-center font-semibold">
                                            Tukar Shift
                                        </th>
                                        <th className="px-3 py-2.5 text-center font-semibold">
                                            % Hadir
                                        </th>
                                        <th className="px-3 py-2.5 text-right font-semibold">
                                            Jadwal
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {shownEmployees.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={13}
                                                className="px-4 py-8 text-center text-muted-foreground"
                                            >
                                                Tidak ada pegawai sesuai filter.
                                            </td>
                                        </tr>
                                    ) : (
                                        shownEmployees.map((emp) => (
                                            <tr
                                                key={emp.id}
                                                className="border-b border-border last:border-0 hover:bg-muted/30"
                                            >
                                                <td className="px-3 py-2">
                                                    <p className="font-medium text-foreground">
                                                        {emp.name}
                                                    </p>
                                                    <p className="text-[11.5px] text-muted-foreground">
                                                        {emp.position ?? '—'}
                                                        {emp.regu
                                                            ? ` · Regu ${emp.regu}`
                                                            : ''}
                                                    </p>
                                                </td>
                                                <td className="px-3 py-2 text-muted-foreground">
                                                    {emp.unit_name}
                                                </td>
                                                <td className="px-3 py-2 text-muted-foreground">
                                                    {emp.group_label}
                                                </td>
                                                <td className="px-2 py-2 text-center font-semibold text-emerald-700 tabular-nums dark:text-emerald-400">
                                                    {emp.hadir}
                                                </td>
                                                <td className="px-2 py-2 text-center tabular-nums">
                                                    {emp.terlambat}
                                                </td>
                                                <td
                                                    className={cn(
                                                        'px-2 py-2 text-center font-semibold tabular-nums',
                                                        emp.tidak_hadir > 0
                                                            ? 'text-rose-600'
                                                            : 'text-muted-foreground',
                                                    )}
                                                >
                                                    {emp.tidak_hadir}
                                                </td>
                                                <td className="px-2 py-2 text-center tabular-nums">
                                                    {emp.sakit}
                                                </td>
                                                <td className="px-2 py-2 text-center tabular-nums">
                                                    {emp.izin}
                                                </td>
                                                <td className="px-2 py-2 text-center tabular-nums">
                                                    {emp.cuti}
                                                </td>
                                                <td
                                                    className={cn(
                                                        'px-2 py-2 text-center tabular-nums',
                                                        emp.alpha > 0 &&
                                                            'font-semibold text-rose-600',
                                                    )}
                                                >
                                                    {emp.alpha}
                                                </td>
                                                <td className="px-2 py-2 text-center tabular-nums">
                                                    {emp.tukar_shift}
                                                </td>
                                                <td className="px-3 py-2 text-center">
                                                    <PercentPill
                                                        percent={emp.percent}
                                                    />
                                                </td>
                                                <td className="px-3 py-2 text-right">
                                                    <Link
                                                        href={emp.schedule_url}
                                                        className="inline-flex items-center gap-1 text-[12px] font-medium text-primary hover:underline"
                                                    >
                                                        Jadwal{' '}
                                                        <ExternalLink className="size-3" />
                                                    </Link>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                ) : (
                    <div className="overflow-hidden rounded-md border border-border bg-card">
                        <div className="overflow-x-auto">
                            <table
                                className="w-full border-collapse text-[13px]"
                                data-keep-table
                            >
                                <thead>
                                    <tr className="border-b border-border bg-muted/50 text-left text-[12px] text-muted-foreground">
                                        <th className="px-3 py-2.5 font-semibold">
                                            Pegawai
                                        </th>
                                        <th className="px-3 py-2.5 font-semibold">
                                            Unit
                                        </th>
                                        <th className="px-3 py-2.5 font-semibold">
                                            Jenis
                                        </th>
                                        <th className="px-3 py-2.5 font-semibold">
                                            Tanggal
                                        </th>
                                        <th className="px-3 py-2.5 font-semibold">
                                            Pengganti / Keterangan
                                        </th>
                                        <th className="px-3 py-2.5 font-semibold">
                                            Status
                                        </th>
                                        <th className="px-3 py-2.5 text-right font-semibold">
                                            Halaman
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {shownRequests.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={7}
                                                className="px-4 py-8 text-center text-muted-foreground"
                                            >
                                                Belum ada pengajuan sakit, izin,
                                                cuti, atau tukar shift pada
                                                periode ini.
                                            </td>
                                        </tr>
                                    ) : (
                                        shownRequests.map((req) => (
                                            <tr
                                                key={req.id}
                                                className="border-b border-border align-top last:border-0 hover:bg-muted/30"
                                            >
                                                <td className="px-3 py-2">
                                                    <p className="font-medium text-foreground">
                                                        {req.employee_name}
                                                    </p>
                                                    <p className="text-[11.5px] text-muted-foreground">
                                                        {req.position ?? '—'}
                                                        {req.regu
                                                            ? ` · Regu ${req.regu}`
                                                            : ''}
                                                    </p>
                                                </td>
                                                <td className="px-3 py-2 text-muted-foreground">
                                                    {req.unit_name}
                                                </td>
                                                <td className="px-3 py-2 font-medium text-foreground">
                                                    {req.type_label}
                                                </td>
                                                <td className="px-3 py-2 whitespace-nowrap text-muted-foreground tabular-nums">
                                                    {req.start_date ===
                                                    req.end_date
                                                        ? req.start_date
                                                        : `${req.start_date} s/d ${req.end_date}`}
                                                </td>
                                                <td className="px-3 py-2 text-muted-foreground">
                                                    {req.substitute_name && (
                                                        <p className="font-medium text-foreground">
                                                            Pengganti:{' '}
                                                            {
                                                                req.substitute_name
                                                            }
                                                            {req.substitute_regu
                                                                ? ` (Regu ${req.substitute_regu})`
                                                                : ''}
                                                        </p>
                                                    )}
                                                    <p className="text-[12px]">
                                                        {req.reason || '—'}
                                                    </p>
                                                </td>
                                                <td className="px-3 py-2">
                                                    <StatusBadge
                                                        tone={
                                                            req.status_tone as Tone
                                                        }
                                                    >
                                                        {req.status_label}
                                                    </StatusBadge>
                                                    {req.decider_name && (
                                                        <p className="mt-1 text-[11px] text-muted-foreground">
                                                            Oleh:{' '}
                                                            {req.decider_name}
                                                        </p>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2 text-right">
                                                    <Link
                                                        href={req.url}
                                                        className="inline-flex items-center gap-1 text-[12px] font-medium text-primary hover:underline"
                                                    >
                                                        Buka{' '}
                                                        <ExternalLink className="size-3" />
                                                    </Link>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

MonitoringKehadiran.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Monitoring', href: monitoring.index() },
        { title: 'Kehadiran & Tukar Shift', href: monitoring.kehadiran() },
    ],
};
