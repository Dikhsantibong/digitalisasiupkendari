import { Head, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    Clock,
    ExternalLink,
    FileWarning,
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

type AbnormalItem = {
    id: number;
    unit_id: number;
    unit_name: string;
    tanggal: string | null;
    shift: string | null;
    jam_kejadian: string | null;
    jam_mulai: string | null;
    jam_selesai: string | null;
    machine: string | null;
    peralatan: string | null;
    uraian_kondisi: string;
    is_abnormal: boolean;
    is_gangguan: boolean;
    durasi_abnormal: number;
    durasi_gangguan: number;
    tindak_lanjut: string[];
    tl_pendek_keterangan: string | null;
    tl_panjang: string | null;
    dampak_sistem: string | null;
    from_patrol: boolean;
    url: string;
};

type Lh05Item = {
    id: number;
    unit_name: string;
    nomor: string;
    tanggal: string | null;
    machine: string;
    peralatan_rusak: string;
    gejala: string | null;
    tindak_lanjut_pendek: string | null;
    url: string;
};

type Props = {
    filters: MonitoringFilters;
    options: MonitoringOptions;
    capabilities?: MonitoringCapabilities;
    period_label: string;
    summary: {
        total: number;
        abnormal_count: number;
        gangguan_count: number;
        durasi_abnormal: number;
        durasi_gangguan: number;
        tl_sr: number;
        tl_flm: number;
        from_patrol: number;
        lh05_count: number;
        include_lh05: boolean;
    };
    items: AbnormalItem[];
    lh05: Lh05Item[];
};

export default function MonitoringAbnormal({
    filters,
    options,
    capabilities,
    period_label,
    summary,
    items,
    lh05,
}: Props) {
    const [kind, setKind] = useState<
        'all' | 'abnormal' | 'gangguan' | 'patrol'
    >('all');
    const [search, setSearch] = useState('');

    const shownItems = useMemo(() => {
        const q = search.trim().toLowerCase();

        return items.filter((item) => {
            if (kind === 'abnormal' && !item.is_abnormal) {
                return false;
            }

            if (kind === 'gangguan' && !item.is_gangguan) {
                return false;
            }

            if (kind === 'patrol' && !item.from_patrol) {
                return false;
            }

            if (q !== '') {
                return (
                    item.uraian_kondisi.toLowerCase().includes(q) ||
                    item.unit_name.toLowerCase().includes(q) ||
                    (item.machine ?? '').toLowerCase().includes(q) ||
                    (item.peralatan ?? '').toLowerCase().includes(q)
                );
            }

            return true;
        });
    }, [items, kind, search]);

    return (
        <>
            <Head title="Monitoring — Abnormal & Gangguan" />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Monitoring Abnormal & Gangguan"
                    description={`Pemantauan kejadian abnormal, gangguan pembangkit, durasi, tindak lanjut SR/FLM & LH-05 — ${period_label}.`}
                />
                <MonitoringTabs filters={filters} capabilities={capabilities} />
                <MonitoringFilterBar
                    url={monitoring.abnormal().url}
                    filters={filters}
                    options={options}
                >
                    <label className="flex flex-col gap-1 text-[13px]">
                        <span className="text-muted-foreground">
                            Cari mesin / uraian
                        </span>
                        <span className="relative">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Mesin, peralatan, kondisi…"
                                className="h-9 w-52 pl-8"
                            />
                        </span>
                    </label>
                </MonitoringFilterBar>

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div className="rounded-md border border-border bg-card p-4">
                        <div className="flex items-center justify-between text-[13px] text-muted-foreground">
                            <span>Total Kejadian</span>
                            <AlertTriangle className="size-4 text-primary" />
                        </div>
                        <p className="mt-1 text-2xl font-bold text-foreground tabular-nums">
                            {summary.total}
                        </p>
                        <p className="mt-1 text-[12px] text-muted-foreground">
                            Dari Patrol Check (CM): {summary.from_patrol}
                        </p>
                    </div>

                    <div className="rounded-md border border-border bg-card p-4">
                        <div className="flex items-center justify-between text-[13px] text-muted-foreground">
                            <span>Kondisi Abnormal</span>
                            <Clock className="size-4 text-amber-600" />
                        </div>
                        <p className="mt-1 text-2xl font-bold text-amber-700 tabular-nums dark:text-amber-400">
                            {summary.abnormal_count}
                        </p>
                        <p className="mt-1 text-[12px] text-muted-foreground">
                            Total durasi: {summary.durasi_abnormal} jam
                        </p>
                    </div>

                    <div className="rounded-md border border-border bg-card p-4">
                        <div className="flex items-center justify-between text-[13px] text-muted-foreground">
                            <span>Gangguan Pembangkit</span>
                            <FileWarning className="size-4 text-rose-600" />
                        </div>
                        <p
                            className={cn(
                                'mt-1 text-2xl font-bold tabular-nums',
                                summary.gangguan_count > 0
                                    ? 'text-rose-600'
                                    : 'text-foreground',
                            )}
                        >
                            {summary.gangguan_count}
                        </p>
                        <p className="mt-1 text-[12px] text-muted-foreground">
                            Total durasi: {summary.durasi_gangguan} jam
                        </p>
                    </div>

                    <div className="rounded-md border border-border bg-card p-4">
                        <div className="flex items-center justify-between text-[13px] text-muted-foreground">
                            <span>Tindak Lanjut</span>
                            <Wrench className="size-4 text-primary" />
                        </div>
                        <p className="mt-1 text-2xl font-bold text-foreground tabular-nums">
                            {summary.tl_sr} SR · {summary.tl_flm} FLM
                        </p>
                        <p className="mt-1 text-[12px] text-muted-foreground">
                            {summary.include_lh05
                                ? `Formulir LH-05: ${summary.lh05_count}`
                                : 'Tindak lanjut jangka pendek.'}
                        </p>
                    </div>
                </div>

                <div className="flex flex-wrap gap-1.5">
                    {(
                        [
                            ['all', 'Semua'],
                            ['abnormal', 'Abnormal'],
                            ['gangguan', 'Gangguan'],
                            ['patrol', 'Dari Patrol Check (CM)'],
                        ] as const
                    ).map(([key, label]) => (
                        <button
                            key={key}
                            type="button"
                            onClick={() => setKind(key)}
                            className={cn(
                                'rounded-md border px-2.5 py-1 text-[12.5px] font-medium transition',
                                kind === key
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-card text-foreground',
                            )}
                        >
                            {label}
                        </button>
                    ))}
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
                                        Tanggal / Jam
                                    </th>
                                    <th className="px-3 py-2.5 font-semibold">
                                        Unit / Mesin
                                    </th>
                                    <th className="px-3 py-2.5 font-semibold">
                                        Jenis &amp; Durasi
                                    </th>
                                    <th className="px-3 py-2.5 font-semibold">
                                        Uraian Kondisi
                                    </th>
                                    <th className="px-3 py-2.5 font-semibold">
                                        Tindak Lanjut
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
                                            colSpan={6}
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            Tidak ada laporan abnormal atau
                                            gangguan pada periode ini.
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
                                                <p className="text-[11.5px] text-muted-foreground">
                                                    {item.shift
                                                        ? `Shift ${item.shift}`
                                                        : ''}
                                                    {item.jam_mulai &&
                                                    item.jam_selesai
                                                        ? ` · ${item.jam_mulai}–${item.jam_selesai}`
                                                        : item.jam_kejadian
                                                          ? ` · ${item.jam_kejadian}`
                                                          : ''}
                                                </p>
                                            </td>
                                            <td className="px-3 py-2">
                                                <p className="font-medium text-foreground">
                                                    {item.machine ??
                                                        item.peralatan ??
                                                        '—'}
                                                </p>
                                                <p className="text-[11.5px] text-muted-foreground">
                                                    {item.unit_name}
                                                </p>
                                            </td>
                                            <td className="px-3 py-2 whitespace-nowrap">
                                                <div className="flex flex-wrap gap-1">
                                                    {item.is_abnormal && (
                                                        <span className="rounded bg-amber-500/15 px-1.5 py-0.5 text-[11px] font-bold text-amber-800 dark:text-amber-300">
                                                            Abnormal (
                                                            {
                                                                item.durasi_abnormal
                                                            }
                                                            j)
                                                        </span>
                                                    )}
                                                    {item.is_gangguan && (
                                                        <span className="rounded bg-rose-500/15 px-1.5 py-0.5 text-[11px] font-bold text-rose-700 dark:text-rose-300">
                                                            Gangguan (
                                                            {
                                                                item.durasi_gangguan
                                                            }
                                                            j)
                                                        </span>
                                                    )}
                                                </div>
                                                {item.from_patrol && (
                                                    <p className="mt-1 text-[11px] font-medium text-primary">
                                                        Dari Patrol CM
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-3 py-2">
                                                <p className="font-medium text-foreground">
                                                    {item.uraian_kondisi}
                                                </p>
                                                {item.dampak_sistem && (
                                                    <p className="text-[12px] text-muted-foreground">
                                                        Dampak:{' '}
                                                        {item.dampak_sistem}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-3 py-2">
                                                <div className="flex flex-wrap gap-1">
                                                    {item.tindak_lanjut.map(
                                                        (t) => (
                                                            <Badge
                                                                key={t}
                                                                variant="outline"
                                                                className="text-[11px]"
                                                            >
                                                                {t}
                                                            </Badge>
                                                        ),
                                                    )}
                                                </div>
                                                {item.tl_pendek_keterangan && (
                                                    <p className="mt-1 text-[12px] text-muted-foreground">
                                                        {
                                                            item.tl_pendek_keterangan
                                                        }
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

                {summary.include_lh05 && lh05.length > 0 && (
                    <section className="flex flex-col gap-3 rounded-md border border-border bg-card p-4">
                        <h2 className="text-[15px] font-semibold text-foreground">
                            Formulir Laporan Gangguan (LH-05) — {lh05.length}
                        </h2>
                        <div className="overflow-x-auto">
                            <table
                                className="w-full border-collapse text-[13px]"
                                data-keep-table
                            >
                                <thead>
                                    <tr className="border-b border-border bg-muted/50 text-left text-[12px] text-muted-foreground">
                                        <th className="px-3 py-2 font-semibold">
                                            Nomor / Tanggal
                                        </th>
                                        <th className="px-3 py-2 font-semibold">
                                            Unit / Mesin
                                        </th>
                                        <th className="px-3 py-2 font-semibold">
                                            Peralatan Rusak &amp; Gejala
                                        </th>
                                        <th className="px-3 py-2 font-semibold">
                                            Tindak Lanjut Pendek
                                        </th>
                                        <th className="px-3 py-2 text-right font-semibold">
                                            Formulir
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {lh05.map((row) => (
                                        <tr
                                            key={row.id}
                                            className="border-b border-border align-top last:border-0"
                                        >
                                            <td className="px-3 py-2 whitespace-nowrap tabular-nums">
                                                <p className="font-medium text-foreground">
                                                    {row.nomor}
                                                </p>
                                                <p className="text-[11.5px] text-muted-foreground">
                                                    {row.tanggal ?? '—'}
                                                </p>
                                            </td>
                                            <td className="px-3 py-2">
                                                <p className="font-medium text-foreground">
                                                    {row.machine}
                                                </p>
                                                <p className="text-[11.5px] text-muted-foreground">
                                                    {row.unit_name}
                                                </p>
                                            </td>
                                            <td className="px-3 py-2">
                                                <p className="font-medium text-foreground">
                                                    {row.peralatan_rusak}
                                                </p>
                                                {row.gejala && (
                                                    <p className="text-[12px] text-muted-foreground">
                                                        {row.gejala}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-3 py-2 text-muted-foreground">
                                                {row.tindak_lanjut_pendek ??
                                                    '—'}
                                            </td>
                                            <td className="px-3 py-2 text-right">
                                                <Link
                                                    href={row.url}
                                                    className="inline-flex items-center gap-1 text-[12px] font-medium text-primary hover:underline"
                                                >
                                                    Buka{' '}
                                                    <ExternalLink className="size-3" />
                                                </Link>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}
            </div>
        </>
    );
}

MonitoringAbnormal.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Monitoring', href: monitoring.index() },
        { title: 'Abnormal & Gangguan', href: monitoring.abnormal() },
    ],
};
