import { Head, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    ClipboardList,
    ExternalLink,
    Shield,
} from 'lucide-react';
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
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import monitoring from '@/routes/monitoring';

type OperasiSection = {
    planned: number;
    done: number;
    percent: number | null;
    total_checks: number;
    normal_items: number;
    regu: {
        unit_id: number;
        unit_name: string;
        regu: string;
        planned: number;
        done: number;
        percent: number | null;
        url: string;
    }[];
    findings: {
        unit_name: string;
        tanggal: string;
        shift: string;
        jam: string;
        mesin: string;
        system: string;
        peralatan: string;
        catatan: string;
        tindak_lanjut: string;
        operator: string;
        source: string;
        url: string;
    }[];
    /** Patrol Check Mesin input per machine sheet of the month (user, 2026-12-05). */
    sheets?: {
        unit_name: string;
        mesin: string;
        format: string;
        days: number;
        last_date: string | null;
        checks: number;
        normal: number;
        findings: number;
        operator: string | null;
        url: string;
    }[];
};

type HarSection = {
    planned: number;
    done: number;
    percent: number | null;
    rows: {
        unit_name: string;
        employee_name: string;
        position: string | null;
        planned: number;
        done: number;
        percent: number | null;
        url: string;
    }[];
};

type K3Section = {
    planned: number;
    done: number;
    percent: number | null;
    total_scans: number;
    security_days: number;
    rows: {
        unit_name: string;
        uraian: string;
        pic: string | null;
        planned: number;
        done: number;
        percent: number | null;
        url: string;
    }[];
};

type PdmSection = {
    planned: number;
    rows: {
        unit_name: string;
        nama: string;
        kategori: string;
        target: number;
        scheduled_days: number;
        url: string;
    }[];
};

type Props = {
    filters: MonitoringFilters;
    options: MonitoringOptions;
    capabilities?: MonitoringCapabilities;
    period_label: string;
    summary: {
        planned: number;
        done: number;
        percent: number | null;
        abnormal_findings: number;
        areas: string[];
    };
    sections: {
        operasi?: OperasiSection;
        pemeliharaan?: HarSection;
        k3?: K3Section;
        pdm?: PdmSection;
    };
};

export default function MonitoringPatrolCheck({
    filters,
    options,
    capabilities,
    period_label,
    summary,
    sections,
}: Props) {
    return (
        <>
            <Head title="Monitoring — Patrol Check" />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Monitoring Patrol Check"
                    description={`Kepatuhan jadwal & temuan Patrol Check sesuai bidang tugas Anda — ${period_label}.`}
                />
                <MonitoringTabs filters={filters} capabilities={capabilities} />
                <MonitoringFilterBar
                    url={monitoring.patrolCheck().url}
                    filters={filters}
                    options={options}
                />

                <div className="grid gap-3 sm:grid-cols-3">
                    <div className="rounded-md border border-border bg-card p-4">
                        <div className="flex items-center justify-between text-[13px] text-muted-foreground">
                            <span>Realisasi Jadwal Patrol Check</span>
                            <ClipboardList className="size-4 text-primary" />
                        </div>
                        <p className="mt-1 text-2xl font-bold text-foreground tabular-nums">
                            {summary.percent === null
                                ? '—'
                                : `${summary.percent}%`}
                        </p>
                        <p className="mt-1 text-[12px] text-muted-foreground">
                            {summary.done} terlaksana dari {summary.planned}{' '}
                            jadwal rencana.
                        </p>
                    </div>

                    {sections.operasi && (
                        <div className="rounded-md border border-border bg-card p-4">
                            <div className="flex items-center justify-between text-[13px] text-muted-foreground">
                                <span>Pemeriksaan Patrol Check Mesin</span>
                                <CheckCircle2 className="size-4 text-emerald-600" />
                            </div>
                            <p className="mt-1 text-2xl font-bold text-foreground tabular-nums">
                                {sections.operasi.total_checks}
                            </p>
                            <p className="mt-1 text-[12px] text-muted-foreground">
                                Item normal (N):{' '}
                                <b>{sections.operasi.normal_items}</b>
                            </p>
                        </div>
                    )}

                    {sections.operasi && (
                        <div className="rounded-md border border-border bg-card p-4">
                            <div className="flex items-center justify-between text-[13px] text-muted-foreground">
                                <span>Temuan Tidak Normal (TN/T)</span>
                                <AlertTriangle className="size-4 text-rose-600" />
                            </div>
                            <p
                                className={cn(
                                    'mt-1 text-2xl font-bold tabular-nums',
                                    summary.abnormal_findings > 0
                                        ? 'text-rose-600'
                                        : 'text-foreground',
                                )}
                            >
                                {summary.abnormal_findings}
                            </p>
                            <p className="mt-1 text-[12px] text-muted-foreground">
                                Otomatis terhubung ke tindak lanjut FLM / CM.
                            </p>
                        </div>
                    )}
                </div>

                {sections.operasi && (
                    <section className="flex flex-col gap-3 rounded-md border border-border bg-card p-4">
                        <div className="flex items-center justify-between gap-2">
                            <h2 className="text-[15px] font-semibold text-foreground">
                                Operasi — Jadwal Patrol Check per Regu
                            </h2>
                            <PercentPill percent={sections.operasi.percent} />
                        </div>
                        <div className="overflow-x-auto">
                            <table
                                className="w-full border-collapse text-[13px]"
                                data-keep-table
                            >
                                <thead>
                                    <tr className="border-b border-border bg-muted/50 text-left text-[12px] text-muted-foreground">
                                        <th className="px-3 py-2 font-semibold">
                                            Unit
                                        </th>
                                        <th className="px-3 py-2 font-semibold">
                                            Regu
                                        </th>
                                        <th className="px-3 py-2 text-center font-semibold">
                                            Rencana
                                        </th>
                                        <th className="px-3 py-2 text-center font-semibold">
                                            Realisasi
                                        </th>
                                        <th className="px-3 py-2 text-center font-semibold">
                                            Kinerja
                                        </th>
                                        <th className="px-3 py-2 text-right font-semibold">
                                            Jadwal
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {sections.operasi.regu.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={6}
                                                className="px-3 py-6 text-center text-muted-foreground"
                                            >
                                                Belum ada jadwal patrol check
                                                operasi pada periode ini.
                                            </td>
                                        </tr>
                                    ) : (
                                        sections.operasi.regu.map((row) => (
                                            <tr
                                                key={`${row.unit_id}-${row.regu}`}
                                                className="border-b border-border last:border-0"
                                            >
                                                <td className="px-3 py-2 font-medium text-foreground">
                                                    {row.unit_name}
                                                </td>
                                                <td className="px-3 py-2">
                                                    Regu {row.regu}
                                                </td>
                                                <td className="px-3 py-2 text-center tabular-nums">
                                                    {row.planned}
                                                </td>
                                                <td className="px-3 py-2 text-center font-semibold tabular-nums">
                                                    {row.done}
                                                </td>
                                                <td className="px-3 py-2 text-center">
                                                    <PercentPill
                                                        percent={row.percent}
                                                    />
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
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>

                        <div className="pt-2">
                            <h3 className="mb-2 text-[14px] font-semibold text-foreground">
                                Hasil Input Patrol Check Mesin (
                                {(sections.operasi.sheets ?? []).length} mesin)
                            </h3>
                            <div className="overflow-x-auto">
                                <table
                                    className="w-full border-collapse text-[13px]"
                                    data-keep-table
                                >
                                    <thead>
                                        <tr className="border-b border-border bg-muted/50 text-left text-[12px] text-muted-foreground">
                                            <th className="px-3 py-2 font-semibold">
                                                Unit / Mesin
                                            </th>
                                            <th className="px-3 py-2 text-center font-semibold">
                                                Hari Diisi
                                            </th>
                                            <th className="px-3 py-2 text-center font-semibold">
                                                Pengecekan
                                            </th>
                                            <th className="px-3 py-2 text-center font-semibold">
                                                Normal
                                            </th>
                                            <th className="px-3 py-2 text-center font-semibold">
                                                Tidak Normal
                                            </th>
                                            <th className="px-3 py-2 font-semibold">
                                                Terakhir
                                            </th>
                                            <th className="px-3 py-2 text-right font-semibold">
                                                Input
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {(sections.operasi.sheets ?? [])
                                            .length === 0 ? (
                                            <tr>
                                                <td
                                                    colSpan={7}
                                                    className="px-3 py-6 text-center text-muted-foreground"
                                                >
                                                    Belum ada input patrol check
                                                    mesin pada periode ini.
                                                </td>
                                            </tr>
                                        ) : (
                                            (sections.operasi.sheets ?? []).map(
                                                (sheet) => (
                                                    <tr
                                                        key={`${sheet.unit_name}-${sheet.mesin}`}
                                                        className="border-b border-border last:border-0"
                                                    >
                                                        <td className="px-3 py-2">
                                                            <div className="font-medium text-foreground">
                                                                {sheet.mesin}
                                                            </div>
                                                            <div className="text-[11.5px] text-muted-foreground">
                                                                {
                                                                    sheet.unit_name
                                                                }{' '}
                                                                · Format{' '}
                                                                {sheet.format}
                                                                {sheet.operator
                                                                    ? ` · ${sheet.operator}`
                                                                    : ''}
                                                            </div>
                                                        </td>
                                                        <td className="px-3 py-2 text-center tabular-nums">
                                                            {sheet.days}
                                                        </td>
                                                        <td className="px-3 py-2 text-center font-semibold tabular-nums">
                                                            {sheet.checks}
                                                        </td>
                                                        <td className="px-3 py-2 text-center text-emerald-700 tabular-nums dark:text-emerald-400">
                                                            {sheet.normal}
                                                        </td>
                                                        <td
                                                            className={cn(
                                                                'px-3 py-2 text-center tabular-nums',
                                                                sheet.findings >
                                                                    0 &&
                                                                    'font-semibold text-rose-600',
                                                            )}
                                                        >
                                                            {sheet.findings}
                                                        </td>
                                                        <td className="px-3 py-2 text-[12px] text-muted-foreground">
                                                            {sheet.last_date ??
                                                                '—'}
                                                        </td>
                                                        <td className="px-3 py-2 text-right">
                                                            <Link
                                                                href={sheet.url}
                                                                className="inline-flex items-center gap-1 text-[12px] font-medium text-primary hover:underline"
                                                            >
                                                                Buka{' '}
                                                                <ExternalLink className="size-3" />
                                                            </Link>
                                                        </td>
                                                    </tr>
                                                ),
                                            )
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div className="pt-2">
                            <h3 className="mb-2 text-[14px] font-semibold text-foreground">
                                Rincian Temuan Tidak Normal (
                                {sections.operasi.findings.length})
                            </h3>
                            <div className="overflow-x-auto">
                                <table
                                    className="w-full border-collapse text-[13px]"
                                    data-keep-table
                                >
                                    <thead>
                                        <tr className="border-b border-border bg-muted/50 text-left text-[12px] text-muted-foreground">
                                            <th className="px-3 py-2 font-semibold">
                                                Tanggal / Shift
                                            </th>
                                            <th className="px-3 py-2 font-semibold">
                                                Unit / Mesin
                                            </th>
                                            <th className="px-3 py-2 font-semibold">
                                                Peralatan &amp; Catatan
                                            </th>
                                            <th className="px-3 py-2 font-semibold">
                                                Tindak Lanjut
                                            </th>
                                            <th className="px-3 py-2 font-semibold">
                                                Pelapor
                                            </th>
                                            <th className="px-3 py-2 text-right font-semibold">
                                                Input
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {sections.operasi.findings.length ===
                                        0 ? (
                                            <tr>
                                                <td
                                                    colSpan={6}
                                                    className="px-3 py-6 text-center text-muted-foreground"
                                                >
                                                    Tidak ada temuan tidak
                                                    normal pada periode ini.
                                                </td>
                                            </tr>
                                        ) : (
                                            sections.operasi.findings.map(
                                                (f, index) => (
                                                    <tr
                                                        key={index}
                                                        className="border-b border-border align-top last:border-0"
                                                    >
                                                        <td className="px-3 py-2 whitespace-nowrap tabular-nums">
                                                            <p className="font-medium text-foreground">
                                                                {f.tanggal}
                                                            </p>
                                                            <p className="text-[11.5px] text-muted-foreground">
                                                                {f.shift}
                                                                {f.jam
                                                                    ? ` · ${f.jam}`
                                                                    : ''}
                                                            </p>
                                                        </td>
                                                        <td className="px-3 py-2">
                                                            <p className="font-medium text-foreground">
                                                                {f.mesin}
                                                            </p>
                                                            <p className="text-[11.5px] text-muted-foreground">
                                                                {f.unit_name}
                                                            </p>
                                                        </td>
                                                        <td className="px-3 py-2">
                                                            <p className="font-medium text-foreground">
                                                                {f.system
                                                                    ? `${f.system} — `
                                                                    : ''}
                                                                {f.peralatan}
                                                            </p>
                                                            <p className="text-[12px] text-muted-foreground">
                                                                {f.catatan ||
                                                                    '—'}
                                                            </p>
                                                        </td>
                                                        <td className="px-3 py-2">
                                                            {f.tindak_lanjut ? (
                                                                <Badge
                                                                    variant="outline"
                                                                    className="font-semibold uppercase"
                                                                >
                                                                    {
                                                                        f.tindak_lanjut
                                                                    }
                                                                </Badge>
                                                            ) : (
                                                                <span className="text-muted-foreground">
                                                                    —
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="px-3 py-2 text-muted-foreground">
                                                            {f.operator || '—'}
                                                        </td>
                                                        <td className="px-3 py-2 text-right">
                                                            <Link
                                                                href={f.url}
                                                                className="inline-flex items-center gap-1 text-[12px] font-medium text-primary hover:underline"
                                                            >
                                                                Lihat{' '}
                                                                <ExternalLink className="size-3" />
                                                            </Link>
                                                        </td>
                                                    </tr>
                                                ),
                                            )
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>
                )}

                {sections.pemeliharaan && (
                    <section className="flex flex-col gap-3 rounded-md border border-border bg-card p-4">
                        <div className="flex items-center justify-between gap-2">
                            <h2 className="text-[15px] font-semibold text-foreground">
                                Pemeliharaan — Jadwal Piket Patrol Check Harian
                            </h2>
                            <PercentPill
                                percent={sections.pemeliharaan.percent}
                            />
                        </div>
                        <div className="overflow-x-auto">
                            <table
                                className="w-full border-collapse text-[13px]"
                                data-keep-table
                            >
                                <thead>
                                    <tr className="border-b border-border bg-muted/50 text-left text-[12px] text-muted-foreground">
                                        <th className="px-3 py-2 font-semibold">
                                            Pegawai
                                        </th>
                                        <th className="px-3 py-2 font-semibold">
                                            Unit
                                        </th>
                                        <th className="px-3 py-2 text-center font-semibold">
                                            Rencana
                                        </th>
                                        <th className="px-3 py-2 text-center font-semibold">
                                            Realisasi
                                        </th>
                                        <th className="px-3 py-2 text-center font-semibold">
                                            Kinerja
                                        </th>
                                        <th className="px-3 py-2 text-right font-semibold">
                                            Jadwal
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {sections.pemeliharaan.rows.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={6}
                                                className="px-3 py-6 text-center text-muted-foreground"
                                            >
                                                Belum ada jadwal patrol check
                                                pemeliharaan pada periode ini.
                                            </td>
                                        </tr>
                                    ) : (
                                        sections.pemeliharaan.rows.map(
                                            (row, idx) => (
                                                <tr
                                                    key={idx}
                                                    className="border-b border-border last:border-0"
                                                >
                                                    <td className="px-3 py-2">
                                                        <p className="font-medium text-foreground">
                                                            {row.employee_name}
                                                        </p>
                                                        <p className="text-[11.5px] text-muted-foreground">
                                                            {row.position ??
                                                                '—'}
                                                        </p>
                                                    </td>
                                                    <td className="px-3 py-2 text-muted-foreground">
                                                        {row.unit_name}
                                                    </td>
                                                    <td className="px-3 py-2 text-center tabular-nums">
                                                        {row.planned}
                                                    </td>
                                                    <td className="px-3 py-2 text-center font-semibold tabular-nums">
                                                        {row.done}
                                                    </td>
                                                    <td className="px-3 py-2 text-center">
                                                        <PercentPill
                                                            percent={
                                                                row.percent
                                                            }
                                                        />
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
                                            ),
                                        )
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}

                {sections.k3 && (
                    <section className="flex flex-col gap-3 rounded-md border border-border bg-card p-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex items-center gap-2">
                                <Shield className="size-4 text-primary" />
                                <h2 className="text-[15px] font-semibold text-foreground">
                                    K3 &amp; Keamanan — Jadwal Patrol Check
                                    &amp; Patroli Keamanan
                                </h2>
                            </div>
                            <div className="flex items-center gap-2 text-[12px] text-muted-foreground">
                                <span>
                                    Patroli Security:{' '}
                                    <b>{sections.k3.total_scans}</b> scan (
                                    {sections.k3.security_days} hari)
                                </span>
                                <PercentPill percent={sections.k3.percent} />
                            </div>
                        </div>
                        <div className="overflow-x-auto">
                            <table
                                className="w-full border-collapse text-[13px]"
                                data-keep-table
                            >
                                <thead>
                                    <tr className="border-b border-border bg-muted/50 text-left text-[12px] text-muted-foreground">
                                        <th className="px-3 py-2 font-semibold">
                                            Uraian
                                        </th>
                                        <th className="px-3 py-2 font-semibold">
                                            Unit / PIC
                                        </th>
                                        <th className="px-3 py-2 text-center font-semibold">
                                            Rencana
                                        </th>
                                        <th className="px-3 py-2 text-center font-semibold">
                                            Realisasi
                                        </th>
                                        <th className="px-3 py-2 text-center font-semibold">
                                            Kinerja
                                        </th>
                                        <th className="px-3 py-2 text-right font-semibold">
                                            Jadwal
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {sections.k3.rows.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={6}
                                                className="px-3 py-6 text-center text-muted-foreground"
                                            >
                                                Belum ada jadwal patrol check K3
                                                pada periode ini.
                                            </td>
                                        </tr>
                                    ) : (
                                        sections.k3.rows.map((row, idx) => (
                                            <tr
                                                key={idx}
                                                className="border-b border-border last:border-0"
                                            >
                                                <td className="px-3 py-2 font-medium text-foreground">
                                                    {row.uraian}
                                                </td>
                                                <td className="px-3 py-2 text-muted-foreground">
                                                    {row.unit_name}
                                                    {row.pic
                                                        ? ` · ${row.pic}`
                                                        : ''}
                                                </td>
                                                <td className="px-3 py-2 text-center tabular-nums">
                                                    {row.planned}
                                                </td>
                                                <td className="px-3 py-2 text-center font-semibold tabular-nums">
                                                    {row.done}
                                                </td>
                                                <td className="px-3 py-2 text-center">
                                                    <PercentPill
                                                        percent={row.percent}
                                                    />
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
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}

                {sections.pdm && (
                    <section className="flex flex-col gap-3 rounded-md border border-border bg-card p-4">
                        <h2 className="text-[15px] font-semibold text-foreground">
                            PdM &amp; Maturity Level — Jadwal Piket Patrol Check
                        </h2>
                        <div className="overflow-x-auto">
                            <table
                                className="w-full border-collapse text-[13px]"
                                data-keep-table
                            >
                                <thead>
                                    <tr className="border-b border-border bg-muted/50 text-left text-[12px] text-muted-foreground">
                                        <th className="px-3 py-2 font-semibold">
                                            Petugas
                                        </th>
                                        <th className="px-3 py-2 font-semibold">
                                            Unit / Kategori
                                        </th>
                                        <th className="px-3 py-2 text-center font-semibold">
                                            Target
                                        </th>
                                        <th className="px-3 py-2 text-center font-semibold">
                                            Hari Terjadwal
                                        </th>
                                        <th className="px-3 py-2 text-right font-semibold">
                                            Jadwal
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {sections.pdm.rows.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={5}
                                                className="px-3 py-6 text-center text-muted-foreground"
                                            >
                                                Belum ada jadwal patrol check
                                                PdM pada periode ini.
                                            </td>
                                        </tr>
                                    ) : (
                                        sections.pdm.rows.map((row, idx) => (
                                            <tr
                                                key={idx}
                                                className="border-b border-border last:border-0"
                                            >
                                                <td className="px-3 py-2 font-medium text-foreground">
                                                    {row.nama}
                                                </td>
                                                <td className="px-3 py-2 text-muted-foreground">
                                                    {row.unit_name} ·{' '}
                                                    {row.kategori}
                                                </td>
                                                <td className="px-3 py-2 text-center tabular-nums">
                                                    {row.target}
                                                </td>
                                                <td className="px-3 py-2 text-center font-semibold tabular-nums">
                                                    {row.scheduled_days}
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
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}
            </div>
        </>
    );
}

MonitoringPatrolCheck.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Monitoring', href: monitoring.index() },
        { title: 'Patrol Check', href: monitoring.patrolCheck() },
    ],
};
