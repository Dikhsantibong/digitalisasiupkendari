import { Head } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { DataPagination } from '@/components/data-pagination';
import { EmptyState } from '@/components/empty-state';
import { FilterBar, FilterSelect } from '@/components/filter-bar';
import { MobileEntryList } from '@/components/mobile/entry-flow';
import { MobileEntryCard } from '@/components/mobile/entry-screen';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useIndexFilters } from '@/hooks/use-index-filters';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { formatDateTime } from '@/lib/format';
import { dashboard } from '@/routes';
import activityLogs from '@/routes/admin/activity-logs';
import type { ActivityRow, IdName, Option, Paginated } from '@/types';

type Props = {
    logs: Paginated<ActivityRow>;
    filters: {
        search?: string;
        event?: string;
        user_id?: string;
        unit_id?: string;
        from?: string;
        to?: string;
    };
    options: {
        events: Option[];
        units: IdName[];
        users: IdName[];
    };
};

export default function ActivityLogsIndex({ logs, filters, options }: Props) {
    const { values, setFilter, setSearch, reset, isFiltered } = useIndexFilters(
        activityLogs.index().url,
        {
            search: filters.search,
            event: filters.event,
            user_id: filters.user_id,
            unit_id: filters.unit_id,
            from: filters.from,
            to: filters.to,
        },
    );
    const compact = useCompactLayout();
    const eventOptions = options.events;
    const userOptions = options.users.map((user) => ({
        value: String(user.id),
        label: user.name,
    }));
    const unitOptions = options.units.map((unit) => ({
        value: String(unit.id),
        label: unit.name,
    }));

    if (compact) {
        // Phone (Super Admin shell, user 2026-12-22): the log as cards with the
        // filters stacked above, in place of the six-column table.
        return (
            <>
                <Head title="Log Aktivitas" />
                <MobileEntryList
                    heading="Aktivitas"
                    count={logs.data.length}
                    canWrite={false}
                    empty={
                        isFiltered
                            ? 'Tidak ada aktivitas sesuai filter.'
                            : 'Belum ada aktivitas. Aktivitas pengguna akan tercatat di sini.'
                    }
                    above={
                        <div className="flex flex-col gap-2">
                            <div className="relative">
                                <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    type="search"
                                    value={values.search ?? ''}
                                    onChange={(event) =>
                                        setSearch('search', event.target.value)
                                    }
                                    placeholder="Cari keterangan atau nama pengguna…"
                                    className="h-9 bg-card pl-8 text-[13px]"
                                />
                            </div>
                            <div className="grid grid-cols-2 gap-2 [&_[data-slot=select-trigger]]:h-9 [&_[data-slot=select-trigger]]:w-full [&_[data-slot=select-trigger]]:min-w-0">
                                <FilterSelect
                                    value={values.event}
                                    onChange={(value) =>
                                        setFilter('event', value)
                                    }
                                    placeholder="Aksi"
                                    allLabel="Semua Aksi"
                                    options={eventOptions}
                                />
                                <FilterSelect
                                    value={values.unit_id}
                                    onChange={(value) =>
                                        setFilter('unit_id', value)
                                    }
                                    placeholder="Unit"
                                    allLabel="Semua Unit"
                                    options={unitOptions}
                                />
                                <div className="col-span-2 min-w-0">
                                    <FilterSelect
                                        value={values.user_id}
                                        onChange={(value) =>
                                            setFilter('user_id', value)
                                        }
                                        placeholder="Pengguna"
                                        allLabel="Semua Pengguna"
                                        options={userOptions}
                                    />
                                </div>
                                <label className="flex min-w-0 flex-col gap-1 text-[12px] text-muted-foreground">
                                    Dari
                                    <Input
                                        type="date"
                                        value={values.from ?? ''}
                                        onChange={(event) =>
                                            setFilter(
                                                'from',
                                                event.target.value || undefined,
                                            )
                                        }
                                        className="h-9 bg-card text-[13px]"
                                    />
                                </label>
                                <label className="flex min-w-0 flex-col gap-1 text-[12px] text-muted-foreground">
                                    s.d.
                                    <Input
                                        type="date"
                                        value={values.to ?? ''}
                                        onChange={(event) =>
                                            setFilter(
                                                'to',
                                                event.target.value || undefined,
                                            )
                                        }
                                        className="h-9 bg-card text-[13px]"
                                    />
                                </label>
                            </div>
                            {isFiltered && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    className="self-end"
                                    onClick={reset}
                                >
                                    Reset filter
                                </Button>
                            )}
                        </div>
                    }
                >
                    {logs.data.map((log) => (
                        <MobileEntryCard
                            key={log.id}
                            title={log.description}
                            subtitle={
                                log.user
                                    ? `${log.user.name} · ${log.user.email}`
                                    : 'Sistem'
                            }
                            badge={
                                <StatusBadge tone={log.tone}>
                                    {log.event_label}
                                </StatusBadge>
                            }
                            meta={[
                                ['Waktu', formatDateTime(log.created_at)],
                                ['Unit', log.unit ?? '—'],
                                ['Alamat IP', log.ip_address ?? '—'],
                            ]}
                        />
                    ))}
                </MobileEntryList>

                {logs.last_page > 1 && (
                    <div className="px-4 pb-6">
                        <div className="overflow-hidden rounded-md border border-border bg-card">
                            <DataPagination meta={logs} />
                        </div>
                    </div>
                )}
            </>
        );
    }

    return (
        <>
            <Head title="Log Aktivitas" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Log Aktivitas"
                    description="Rekaman aksi pengguna untuk kebutuhan audit dan pemantauan."
                />

                <div className="overflow-hidden rounded-md border border-border bg-card">
                    <FilterBar
                        searchValue={values.search ?? ''}
                        onSearchChange={(value) => setSearch('search', value)}
                        searchPlaceholder="Cari keterangan atau nama pengguna…"
                        isFiltered={isFiltered}
                        onReset={reset}
                    >
                        <FilterSelect
                            value={values.event}
                            onChange={(value) => setFilter('event', value)}
                            placeholder="Aksi"
                            allLabel="Semua Aksi"
                            options={options.events}
                        />
                        <FilterSelect
                            value={values.user_id}
                            onChange={(value) => setFilter('user_id', value)}
                            placeholder="Pengguna"
                            allLabel="Semua Pengguna"
                            options={options.users.map((user) => ({
                                value: String(user.id),
                                label: user.name,
                            }))}
                        />
                        <FilterSelect
                            value={values.unit_id}
                            onChange={(value) => setFilter('unit_id', value)}
                            placeholder="Unit"
                            allLabel="Semua Unit"
                            options={options.units.map((unit) => ({
                                value: String(unit.id),
                                label: unit.name,
                            }))}
                        />
                        <div className="flex items-center gap-1.5">
                            <Label
                                htmlFor="from"
                                className="text-xs text-muted-foreground"
                            >
                                Dari
                            </Label>
                            <Input
                                id="from"
                                type="date"
                                value={values.from ?? ''}
                                onChange={(event) =>
                                    setFilter(
                                        'from',
                                        event.target.value || undefined,
                                    )
                                }
                                className="h-8 w-36 bg-card text-[13px]"
                            />
                            <Label
                                htmlFor="to"
                                className="text-xs text-muted-foreground"
                            >
                                s.d.
                            </Label>
                            <Input
                                id="to"
                                type="date"
                                value={values.to ?? ''}
                                onChange={(event) =>
                                    setFilter(
                                        'to',
                                        event.target.value || undefined,
                                    )
                                }
                                className="h-8 w-36 bg-card text-[13px]"
                            />
                        </div>
                    </FilterBar>

                    {logs.data.length === 0 ? (
                        <EmptyState
                            title={
                                isFiltered
                                    ? 'Tidak ada hasil'
                                    : 'Belum ada aktivitas'
                            }
                            description={
                                isFiltered
                                    ? 'Ubah filter atau rentang tanggal yang digunakan.'
                                    : 'Aktivitas pengguna akan tercatat di sini.'
                            }
                            action={
                                isFiltered ? (
                                    <Button variant="secondary" onClick={reset}>
                                        Reset Filter
                                    </Button>
                                ) : undefined
                            }
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="w-44">
                                        Waktu
                                    </TableHead>
                                    <TableHead>Pengguna</TableHead>
                                    <TableHead>Aksi</TableHead>
                                    <TableHead>Keterangan</TableHead>
                                    <TableHead>Unit</TableHead>
                                    <TableHead>Alamat IP</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {logs.data.map((log) => (
                                    <TableRow key={log.id}>
                                        <TableCell className="whitespace-nowrap text-muted-foreground tabular-nums">
                                            {formatDateTime(log.created_at)}
                                        </TableCell>
                                        <TableCell>
                                            {log.user ? (
                                                <>
                                                    <span className="font-medium">
                                                        {log.user.name}
                                                    </span>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {log.user.email}
                                                    </span>
                                                </>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    Sistem
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge tone={log.tone}>
                                                {log.event_label}
                                            </StatusBadge>
                                        </TableCell>
                                        <TableCell>{log.description}</TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {log.unit ?? '—'}
                                        </TableCell>
                                        <TableCell className="font-mono text-xs text-muted-foreground">
                                            {log.ip_address ?? '—'}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}

                    <DataPagination meta={logs} />
                </div>
            </div>
        </>
    );
}

ActivityLogsIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Log Aktivitas', href: activityLogs.index() },
    ],
};
