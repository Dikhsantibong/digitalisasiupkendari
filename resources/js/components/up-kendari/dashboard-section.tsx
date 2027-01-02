import { Link } from '@inertiajs/react';
import { CalendarRange } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    BarsChart,
    HBarsChart,
    LinesChart,
    Panel,
} from '@/components/dashboard/charts';
import type { MultiSeries } from '@/components/dashboard/charts';
import { OperasiSelect } from '@/components/operasi/filter-select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDate } from '@/lib/format';
import { columnTitle } from '@/lib/up-kendari-formulir';
import type { FormulirColumn } from '@/lib/up-kendari-formulir';
import { cn } from '@/lib/utils';
import formulirSheet from '@/routes/up-kendari/formulir/sheet';
import jadwalSheet from '@/routes/up-kendari/jadwal/sheet';

type Visit = { jadwal: string; title: string; site: string; week: string };

type Measurement = {
    formulir: string;
    site: string;
    engine: string;
    date: string;
    /** row => column => number */
    values: Record<string, Record<string, number>>;
    limits: Record<string, number | null>;
};

type FormInfo = {
    key: string;
    title: string;
    total: number;
    columns: FormulirColumn[];
    rows: { key: string; label: string }[];
};

/** Payload of App\Services\UpKendari\UpKendariDashboard. */
export type UpKendariDashboardData = {
    jadwal: {
        sheets: {
            key: string;
            title: string;
            year: number;
            rencana: number;
            realisasi: number;
            due: number;
            late: number;
            monthly: MultiSeries;
        }[];
        upcoming: Visit[];
        upcoming_count: number;
        late: Visit[];
        late_count: number;
    } | null;
    formulir: {
        year: number;
        forms: FormInfo[];
        monthly: MultiSeries;
        coverage: {
            site: string;
            dates: ({ id: number; date: string } | null)[];
        }[];
        recent: {
            id: number;
            formulir: string;
            title: string;
            site: string;
            date: string;
            engine: string;
            status: string;
            keterangan: string;
        }[];
        measurements: Measurement[];
    } | null;
};

const PLAN_COLORS = ['text-slate-400', 'text-emerald-500'];

export function UpKendariDashboardSkeleton() {
    return (
        <section className="grid grid-cols-1 gap-3 lg:grid-cols-12">
            {[4, 4, 4, 6, 6].map((span, index) => (
                <div
                    key={index}
                    className={cn(
                        'shimmer h-64 rounded-md border border-border bg-primary/10',
                        span === 4 ? 'lg:col-span-4' : 'lg:col-span-6',
                    )}
                />
            ))}
        </section>
    );
}

/** The dashboard of UP Kendari: its Jadwal and its CBM/PDM Formulir (user, 2026-12-24). */
export function UpKendariDashboardSection({
    data,
    trend = '6 bulan terakhir',
    past,
}: {
    data: UpKendariDashboardData;
    /** The months drawn per month. */
    trend?: string;
    /** Name of a past period picked on the dashboard. */
    past?: string;
}) {
    const { jadwal, formulir } = data;

    return (
        <section id="modul-up_kendari" className="flex flex-col gap-3">
            <div className="flex items-center gap-3 border-b border-border pb-2">
                <CalendarRange className="size-5 shrink-0 text-primary" />
                <div className="min-w-0">
                    <h2 className="text-base leading-tight font-semibold text-foreground">
                        UP Kendari
                    </h2>
                    <p className="text-[13px] text-muted-foreground">
                        Jadwal kunjungan dan hasil ukur CBM/PDM di seluruh
                        pembangkit
                    </p>
                </div>
            </div>

            <div className="grid grid-cols-1 gap-3 lg:grid-cols-12">
                {jadwal?.sheets.map((sheet) => (
                    <Panel
                        key={sheet.key}
                        title={`${sheet.title} ${sheet.year}`}
                        subtitle={`${sheet.realisasi} terealisasi dari ${sheet.rencana} rencana setahun`}
                        className="lg:col-span-4"
                        action={
                            <Link
                                href={jadwalSheet.index(sheet.key, {
                                    query: { year: sheet.year },
                                })}
                                className="shrink-0 text-[12px] font-medium text-primary hover:underline"
                            >
                                Buka jadwal
                            </Link>
                        }
                    >
                        {sheet.rencana + sheet.realisasi === 0 ? (
                            <Empty text="Belum ada rencana yang diisi." />
                        ) : (
                            <BarsChart
                                data={sheet.monthly}
                                colors={PLAN_COLORS}
                            />
                        )}
                        <p className="mt-2 text-[12px] text-muted-foreground">
                            {sheet.due === 0
                                ? 'Belum ada rencana yang jatuh tempo.'
                                : sheet.late === 0
                                  ? 'Semua rencana yang jatuh tempo sudah terealisasi.'
                                  : `${sheet.late} dari ${sheet.due} rencana yang jatuh tempo belum terealisasi.`}
                        </p>
                    </Panel>
                ))}

                {jadwal && (
                    <>
                        <VisitPanel
                            title="Belum Terealisasi"
                            subtitle="Rencana yang minggunya sudah lewat, terlama di atas"
                            visits={jadwal.late}
                            total={jadwal.late_count}
                            empty="Tidak ada rencana yang terlewat."
                        />
                        <VisitPanel
                            title="Kunjungan Berikutnya"
                            subtitle={
                                past
                                    ? `Rencana sesudah ${past}`
                                    : 'Rencana mulai minggu ini'
                            }
                            visits={jadwal.upcoming}
                            total={jadwal.upcoming_count}
                            empty="Belum ada rencana berikutnya."
                        />
                    </>
                )}

                {formulir && (
                    <>
                        <Panel
                            title="Pengukuran per Bulan"
                            subtitle={`${trend}, jumlah formulir terisi`}
                            className="lg:col-span-7"
                        >
                            <BarsChart data={formulir.monthly} mode="stacked" />
                        </Panel>
                        <Panel
                            title={`Jumlah Pengukuran ${formulir.year}`}
                            subtitle="Per jenis formulir"
                            className="lg:col-span-5"
                        >
                            <HBarsChart
                                data={{
                                    labels: formulir.forms.map(
                                        (form) => form.title,
                                    ),
                                    series: [
                                        {
                                            name: 'Formulir',
                                            values: formulir.forms.map(
                                                (form) => form.total,
                                            ),
                                        },
                                    ],
                                }}
                            />
                        </Panel>
                        <TrendPanel
                            forms={formulir.forms}
                            measurements={formulir.measurements}
                        />
                        <Panel
                            title="Hasil Ukur Terbaru"
                            subtitle="Status dan keterangan seperti tertulis di formulir"
                            className="lg:col-span-12"
                        >
                            <DataTable
                                head={[
                                    'Tanggal',
                                    'Formulir',
                                    'Pembangkit',
                                    'Engine/Equipment',
                                    'Status',
                                    'Keterangan',
                                ]}
                                empty={formulir.recent.length === 0}
                            >
                                {formulir.recent.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell className="whitespace-nowrap">
                                            <Link
                                                href={formulirSheet.edit([
                                                    row.formulir,
                                                    row.id,
                                                ])}
                                                className="font-medium text-primary hover:underline"
                                            >
                                                {formatDate(row.date)}
                                            </Link>
                                        </TableCell>
                                        <TableCell>{row.title}</TableCell>
                                        <TableCell className="font-medium">
                                            {row.site}
                                        </TableCell>
                                        <TableCell>
                                            {row.engine || '—'}
                                        </TableCell>
                                        <TableCell className="min-w-40 whitespace-normal">
                                            {row.status || '—'}
                                        </TableCell>
                                        <TableCell className="min-w-48 whitespace-normal">
                                            <span className="line-clamp-2">
                                                {row.keterangan || '—'}
                                            </span>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </DataTable>
                        </Panel>
                        <Panel
                            title="Pengukuran Terakhir per Pembangkit"
                            subtitle="Tanggal hasil ukur terakhir, kosong berarti belum pernah diukur"
                            className="lg:col-span-12"
                        >
                            <DataTable
                                head={[
                                    'Pembangkit',
                                    ...formulir.forms.map((form) => form.title),
                                ]}
                                empty={formulir.coverage.length === 0}
                            >
                                {formulir.coverage.map((row) => (
                                    <TableRow key={row.site}>
                                        <TableCell className="font-medium whitespace-nowrap">
                                            {row.site}
                                        </TableCell>
                                        {row.dates.map((date, index) => (
                                            <TableCell
                                                key={formulir.forms[index].key}
                                                className="whitespace-nowrap tabular-nums"
                                            >
                                                {date ? (
                                                    <Link
                                                        href={formulirSheet.edit(
                                                            [
                                                                formulir.forms[
                                                                    index
                                                                ].key,
                                                                date.id,
                                                            ],
                                                        )}
                                                        className="text-primary hover:underline"
                                                    >
                                                        {formatDate(date.date)}
                                                    </Link>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        —
                                                    </span>
                                                )}
                                            </TableCell>
                                        ))}
                                    </TableRow>
                                ))}
                            </DataTable>
                        </Panel>
                    </>
                )}
            </div>
        </section>
    );
}

function Empty({ text }: { text: string }) {
    return (
        <p className="py-8 text-center text-[13px] text-muted-foreground">
            {text}
        </p>
    );
}

function VisitPanel({
    title,
    subtitle,
    visits,
    total,
    empty,
}: {
    title: string;
    subtitle: string;
    visits: Visit[];
    total: number;
    empty: string;
}) {
    return (
        <Panel title={title} subtitle={subtitle} className="lg:col-span-6">
            {visits.length === 0 ? (
                <Empty text={empty} />
            ) : (
                <ul className="flex flex-col divide-y divide-border text-[13px]">
                    {visits.map((visit) => (
                        <li
                            key={`${visit.jadwal}-${visit.site}-${visit.week}`}
                            className="grid grid-cols-[1fr_auto] gap-3 py-1.5"
                        >
                            <span className="min-w-0">
                                <span className="font-medium">
                                    {visit.site}
                                </span>
                                <span className="block truncate text-xs text-muted-foreground">
                                    {visit.title}
                                </span>
                            </span>
                            <span className="self-center whitespace-nowrap text-muted-foreground tabular-nums">
                                {visit.week}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            {total > visits.length && (
                <p className="mt-2 text-xs text-muted-foreground">
                    dan {total - visits.length} rencana lainnya
                </p>
            )}
        </Panel>
    );
}

function DataTable({
    head,
    empty,
    children,
}: {
    head: string[];
    empty: boolean;
    children: ReactNode;
}) {
    if (empty) {
        return <Empty text="Belum ada hasil ukur." />;
    }

    return (
        <div className="-mx-4 -mb-4 overflow-x-auto border-t border-border">
            <Table>
                <TableHeader>
                    <TableRow className="bg-secondary hover:bg-secondary">
                        {head.map((label) => (
                            <TableHead
                                key={label}
                                className="h-9 text-xs font-semibold"
                            >
                                {label}
                            </TableHead>
                        ))}
                    </TableRow>
                </TableHeader>
                <TableBody className="text-[13px]">{children}</TableBody>
            </Table>
        </div>
    );
}

/** One parameter of one engine over the last twelve months, against its limit. */
function TrendPanel({
    forms,
    measurements,
}: {
    forms: FormInfo[];
    measurements: Measurement[];
}) {
    const measured = forms.filter((form) =>
        measurements.some((item) => item.formulir === form.key),
    );
    const [picked, setPicked] = useState({
        form: '',
        site: '',
        engine: '',
        column: '',
    });

    // A choice that no longer exists falls back to the first that has data.
    const form =
        measured.find((item) => item.key === picked.form) ?? measured[0];
    const ofForm = measurements.filter((item) => item.formulir === form?.key);
    const pick = (values: string[], value: string) =>
        values.includes(value) ? value : (values[0] ?? '');
    const sites = [...new Set(ofForm.map((item) => item.site))].sort();
    // Opens on the pembangkit measured most often: that one has a trend to show.
    const count = (value: string) =>
        ofForm.filter((item) => item.site === value).length;
    const site = sites.includes(picked.site)
        ? picked.site
        : (sites.toSorted((a, b) => count(b) - count(a))[0] ?? '');
    const ofSite = ofForm.filter((item) => item.site === site);
    const engines = [...new Set(ofSite.map((item) => item.engine))].sort();
    const engine = pick(engines, picked.engine);
    const points = ofSite.filter((item) => item.engine === engine);
    const columns = (form?.columns ?? []).filter((column) =>
        points.some((item) =>
            Object.values(item.values).some(
                (row) => row[column.key] !== undefined,
            ),
        ),
    );
    const column =
        columns.find((item) => item.key === picked.column) ?? columns[0];
    const rows = (form?.rows ?? []).filter((row) =>
        points.some(
            (item) => item.values[row.key]?.[column?.key ?? ''] !== undefined,
        ),
    );
    const limit = points
        .map((item) => (column ? item.limits[column.key] : null))
        .filter((value): value is number => typeof value === 'number')
        .at(-1);

    return (
        <Panel
            title="Tren Hasil Ukur"
            subtitle="12 bulan terakhir, dari angka yang ditulis di formulir"
            className="lg:col-span-12"
        >
            {!form ? (
                <Empty text="Belum ada hasil ukur." />
            ) : (
                <div className="flex flex-col gap-3">
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:flex lg:flex-wrap">
                        <OperasiSelect
                            label="Formulir"
                            className="w-full lg:w-52"
                            value={form.key}
                            onChange={(value) =>
                                setPicked({ ...picked, form: value })
                            }
                            options={measured.map((item) => ({
                                value: item.key,
                                label: item.title,
                            }))}
                        />
                        <OperasiSelect
                            label="Pembangkit"
                            className="w-full lg:w-52"
                            value={site}
                            onChange={(value) =>
                                setPicked({ ...picked, site: value })
                            }
                            options={sites.map((value) => ({
                                value,
                                label: value,
                            }))}
                        />
                        {engines.length > 1 && (
                            <OperasiSelect
                                label="Engine/Equipment"
                                className="w-full lg:w-52"
                                // A Select item cannot hold an empty value.
                                value={engine || '-'}
                                onChange={(value) =>
                                    setPicked({
                                        ...picked,
                                        engine: value === '-' ? '' : value,
                                    })
                                }
                                options={engines.map((value) => ({
                                    value: value || '-',
                                    label: value || 'Tanpa nama',
                                }))}
                            />
                        )}
                        {columns.length > 1 && column && (
                            <OperasiSelect
                                label="Parameter"
                                className="w-full lg:w-52"
                                value={column.key}
                                onChange={(value) =>
                                    setPicked({ ...picked, column: value })
                                }
                                options={columns.map((item) => ({
                                    value: item.key,
                                    label: columnTitle(item),
                                }))}
                            />
                        )}
                    </div>
                    {column && rows.length > 0 ? (
                        <LinesChart
                            data={{
                                labels: points.map((item) =>
                                    new Date(
                                        `${item.date}T00:00:00`,
                                    ).toLocaleDateString('id-ID', {
                                        day: 'numeric',
                                        month: 'short',
                                        year: '2-digit',
                                    }),
                                ),
                                series: rows.map((row) => ({
                                    name:
                                        row.key === 'hasil'
                                            ? columnTitle(column)
                                            : row.label,
                                    values: points.map(
                                        (item) =>
                                            item.values[row.key]?.[
                                                column.key
                                            ] ?? Number.NaN,
                                    ),
                                })),
                            }}
                            threshold={limit}
                            thresholdLabel="Standar"
                        />
                    ) : (
                        <Empty text="Formulir ini belum berisi angka hasil ukur." />
                    )}
                </div>
            )}
        </Panel>
    );
}
