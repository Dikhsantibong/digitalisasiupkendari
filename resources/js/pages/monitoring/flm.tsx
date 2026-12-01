import { Head, Link } from '@inertiajs/react';
import {
    CheckCircle2,
    ClockAlert,
    ExternalLink,
    Search,
    Wrench,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import {
    MonitoringFilterBar,
    MonitoringTabs,
} from '@/components/monitoring/shared';
import type {
    MonitoringCapabilities,
    MonitoringFilters,
    MonitoringOptions,
} from '@/components/monitoring/shared';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import monitoring from '@/routes/monitoring';

type FlmItem = {
    id: number;
    unit_id: number;
    unit_name: string;
    tanggal: string | null;
    jam: string | null;
    mesin: string;
    masalah: string;
    tindakan: string[];
    kondisi_akhir: string | null;
    catatan: string | null;
    status: string;
    open_days: number | null;
    kategori: string;
    kategori_label: string;
    from_patrol: boolean;
    reporter_name: string | null;
    reporter_shift: string | null;
    closed_by_name: string | null;
    url: string;
};

type Props = {
    filters: MonitoringFilters;
    options: MonitoringOptions;
    capabilities?: MonitoringCapabilities;
    period_label: string;
    summary: {
        total: number;
        open: number;
        open_overdue: number;
        close: number;
        rutin: number;
        non_rutin: number;
        from_patrol: number;
        jadwal_planned: number;
        jadwal_done: number;
        jadwal_percent: number | null;
    };
    items: FlmItem[];
};

export default function MonitoringFlm({
    filters,
    options,
    capabilities,
    period_label,
    summary,
    items,
}: Props) {
    const [statusFilter, setStatusFilter] = useState<'all' | 'open' | 'close'>(
        'all',
    );
    const [categoryFilter, setCategoryFilter] = useState<
        'all' | 'rutin' | 'non_rutin' | 'patrol'
    >('all');
    const [search, setSearch] = useState('');

    const shownItems = useMemo(() => {
        const q = search.trim().toLowerCase();

        return items.filter((item) => {
            if (statusFilter === 'open' && item.status === 'close') {
                return false;
            }

            if (statusFilter === 'close' && item.status !== 'close') {
                return false;
            }

            if (categoryFilter === 'rutin' && item.kategori !== 'rutin') {
                return false;
            }

            if (
                categoryFilter === 'non_rutin' &&
                item.kategori !== 'non_rutin'
            ) {
                return false;
            }

            if (categoryFilter === 'patrol' && !item.from_patrol) {
                return false;
            }

            if (q !== '') {
                return (
                    item.mesin.toLowerCase().includes(q) ||
                    item.masalah.toLowerCase().includes(q) ||
                    item.unit_name.toLowerCase().includes(q) ||
                    (item.reporter_name ?? '').toLowerCase().includes(q)
                );
            }

            return true;
        });
    }, [items, statusFilter, categoryFilter, search]);

    return (
        <>
            <Head title="Monitoring — FLM" />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Monitoring FLM (First Line Maintenance)"
                    description={`Pemantauan temuan FLM rutin, non rutin dari Patrol Check & penyelesaian Open/Close — ${period_label}.`}
                />
                <MonitoringTabs filters={filters} capabilities={capabilities} />
                <MonitoringFilterBar
                    url={monitoring.flm().url}
                    filters={filters}
                    options={options}
                >
                    <label className="flex flex-col gap-1 text-[13px]">
                        <span className="text-muted-foreground">
                            Cari mesin / masalah
                        </span>
                        <span className="relative">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Mesin, uraian, pelapor…"
                                className="h-9 w-52 pl-8"
                            />
                        </span>
                    </label>
                </MonitoringFilterBar>

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div className="rounded-md border border-border bg-card p-4">
                        <div className="flex items-center justify-between text-[13px] text-muted-foreground">
                            <span>Total Temuan FLM</span>
                            <Wrench className="size-4 text-primary" />
                        </div>
                        <p className="mt-1 text-2xl font-bold text-foreground tabular-nums">
                            {summary.total}
                        </p>
                        <p className="mt-1 text-[12px] text-muted-foreground">
                            Rutin: <b>{summary.rutin}</b> · Non Rutin:{' '}
                            <b>{summary.non_rutin}</b> (Patrol Check:{' '}
                            {summary.from_patrol})
                        </p>
                    </div>

                    <div className="rounded-md border border-border bg-card p-4">
                        <div className="flex items-center justify-between text-[13px] text-muted-foreground">
                            <span>Status Open</span>
                            <ClockAlert className="size-4 text-amber-600" />
                        </div>
                        <p
                            className={cn(
                                'mt-1 text-2xl font-bold tabular-nums',
                                summary.open > 0
                                    ? 'text-amber-600'
                                    : 'text-foreground',
                            )}
                        >
                            {summary.open}
                        </p>
                        <p className="mt-1 text-[12px] text-muted-foreground">
                            Terbuka ≥ 3 hari:{' '}
                            <b
                                className={
                                    summary.open_overdue > 0
                                        ? 'text-rose-600'
                                        : ''
                                }
                            >
                                {summary.open_overdue}
                            </b>
                        </p>
                    </div>

                    <div className="rounded-md border border-border bg-card p-4">
                        <div className="flex items-center justify-between text-[13px] text-muted-foreground">
                            <span>Status Close</span>
                            <CheckCircle2 className="size-4 text-emerald-600" />
                        </div>
                        <p className="mt-1 text-2xl font-bold text-emerald-700 tabular-nums dark:text-emerald-400">
                            {summary.close}
                        </p>
                        <p className="mt-1 text-[12px] text-muted-foreground">
                            Sudah ditindaklanjuti dan ditutup.
                        </p>
                    </div>

                    <div className="rounded-md border border-border bg-card p-4">
                        <div className="flex items-center justify-between text-[13px] text-muted-foreground">
                            <span>Kepatuhan Jadwal FLM</span>
                            <Wrench className="size-4 text-primary" />
                        </div>
                        <p className="mt-1 text-2xl font-bold text-foreground tabular-nums">
                            {summary.jadwal_percent === null
                                ? '—'
                                : `${summary.jadwal_percent}%`}
                        </p>
                        <p className="mt-1 text-[12px] text-muted-foreground">
                            {summary.jadwal_done} realisasi /{' '}
                            {summary.jadwal_planned} rencana shift.
                        </p>
                    </div>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap gap-1.5">
                        {(['all', 'open', 'close'] as const).map((st) => (
                            <button
                                key={st}
                                type="button"
                                onClick={() => setStatusFilter(st)}
                                className={cn(
                                    'rounded-md border px-2.5 py-1 text-[12.5px] font-medium transition',
                                    statusFilter === st
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-card text-foreground',
                                )}
                            >
                                {st === 'all'
                                    ? 'Semua Status'
                                    : st === 'open'
                                      ? 'Open'
                                      : 'Close'}
                            </button>
                        ))}
                    </div>

                    <div className="flex flex-wrap gap-1.5">
                        {(
                            [
                                ['all', 'Semua Kategori'],
                                ['rutin', 'Rutin'],
                                ['non_rutin', 'Non Rutin'],
                                ['patrol', 'Dari Patrol Check'],
                            ] as const
                        ).map(([key, label]) => (
                            <button
                                key={key}
                                type="button"
                                onClick={() => setCategoryFilter(key)}
                                className={cn(
                                    'rounded-md border px-2.5 py-1 text-[12.5px] font-medium transition',
                                    categoryFilter === key
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-card text-foreground',
                                )}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                </div>

                <div className="overflow-hidden rounded-md border border-border bg-card">
                    <div className="overflow-x-auto">
                        <table
                            className="w-full border-collapse text-[13px]"
                            data-keep-table
                        >
                            <thead>
                                <tr className="border-b border-border bg-muted/50 text-left text-[12px] text-muted-foreground">
                                    <th className="px-3 py-2.5 font-semibold">
                                        Tanggal
                                    </th>
                                    <th className="px-3 py-2.5 font-semibold">
                                        Unit / Mesin
                                    </th>
                                    <th className="px-3 py-2.5 font-semibold">
                                        Kategori
                                    </th>
                                    <th className="px-3 py-2.5 font-semibold">
                                        Masalah &amp; Tindakan
                                    </th>
                                    <th className="px-3 py-2.5 font-semibold">
                                        Pelapor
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
                                {shownItems.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            Tidak ada temuan FLM sesuai filter.
                                        </td>
                                    </tr>
                                ) : (
                                    shownItems.map((item) => (
                                        <tr
                                            key={item.id}
                                            className="border-b border-border align-top last:border-0 hover:bg-muted/30"
                                        >
                                            <td className="px-3 py-2 whitespace-nowrap tabular-nums">
                                                <p className="font-medium text-foreground">
                                                    {item.tanggal ?? '—'}
                                                </p>
                                                {item.jam && (
                                                    <p className="text-[11.5px] text-muted-foreground">
                                                        {item.jam} WITA
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-3 py-2">
                                                <p className="font-medium text-foreground">
                                                    {item.mesin}
                                                </p>
                                                <p className="text-[11.5px] text-muted-foreground">
                                                    {item.unit_name}
                                                </p>
                                            </td>
                                            <td className="px-3 py-2">
                                                <Badge
                                                    variant="outline"
                                                    className="font-medium"
                                                >
                                                    {item.kategori_label}
                                                </Badge>
                                                {item.from_patrol && (
                                                    <p className="mt-1 text-[11px] font-medium text-primary">
                                                        Dari Patrol Check
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-3 py-2">
                                                <p className="font-medium text-foreground">
                                                    {item.masalah}
                                                </p>
                                                {item.tindakan.length > 0 && (
                                                    <p className="text-[12px] text-muted-foreground">
                                                        Tindakan:{' '}
                                                        {item.tindakan.join(
                                                            ', ',
                                                        )}
                                                    </p>
                                                )}
                                                {item.kondisi_akhir && (
                                                    <p className="text-[12px] text-muted-foreground">
                                                        Akhir:{' '}
                                                        {item.kondisi_akhir}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-3 py-2 text-muted-foreground">
                                                <p>
                                                    {item.reporter_name ?? '—'}
                                                </p>
                                                {item.reporter_shift && (
                                                    <p className="text-[11.5px]">
                                                        {item.reporter_shift}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-3 py-2">
                                                <span
                                                    className={cn(
                                                        'inline-flex rounded px-2 py-0.5 text-[11px] font-bold uppercase',
                                                        item.status === 'close'
                                                            ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                                            : 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
                                                    )}
                                                >
                                                    {item.status === 'close'
                                                        ? 'Close'
                                                        : 'Open'}
                                                </span>
                                                {item.status !== 'close' &&
                                                    item.open_days !== null && (
                                                        <p
                                                            className={cn(
                                                                'mt-1 text-[11px]',
                                                                item.open_days >=
                                                                    3
                                                                    ? 'font-semibold text-rose-600'
                                                                    : 'text-muted-foreground',
                                                            )}
                                                        >
                                                            {item.open_days}{' '}
                                                            hari
                                                        </p>
                                                    )}
                                                {item.closed_by_name && (
                                                    <p className="mt-1 text-[11px] text-muted-foreground">
                                                        Oleh:{' '}
                                                        {item.closed_by_name}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-3 py-2 text-right">
                                                <Link
                                                    href={item.url}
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
            </div>
        </>
    );
}

MonitoringFlm.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Monitoring', href: monitoring.index() },
        { title: 'FLM', href: monitoring.flm() },
    ],
};
