import { Deferred, Head, router } from '@inertiajs/react';
import {
    Award,
    ChevronDown,
    ChevronUp,
    Clock,
    ClipboardCheck,
    FileText,
    Info,
    Printer,
    RefreshCw,
    Search,
    Trophy,
    Zap,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';
import adminRewardRoutes from '@/routes/admin/reward';

type RewardRow = {
    rank: number;
    employee_id: number;
    user_id: number | null;
    name: string;
    position: string | null;
    regu: string | null;
    unit_id: number;
    unit_name: string;
    bagian: string;
    bagian_label: string;
    has_account: boolean;
    jadwal_kerja: number;
    hadir: number;
    hadir_terjadwal: number;
    tepat_waktu: number;
    terlambat: number;
    tidak_hadir: number;
    di_luar_jadwal: number;
    alpha: number;
    total_input_modul: number;
    total_aktivitas: number;
    effective_inputs: number;
    hari_aktif_input: number;
    own_logsheet: number;
    is_operator: boolean;
    jam_wajib: number;
    jam_diisi: number;
    jam_kosong: number;
    status_wajib: number;
    status_kosong: number;
    jadwal_wajib: number;
    jadwal_diinput: number;
    jadwal_tidak: number;
    mutasi_wajib: number;
    mutasi_kosong: number;
    penjadwalan_kosong: number;
    total_wajib: number;
    total_tidak_input: number;
    total_terpenuhi: number;
    absensi_score: number | null;
    input_score: number;
    logsheet_score: number | null;
    kepatuhan_score: number | null;
    total_score: number;
    effective_weights: {
        absensi: number;
        input: number;
        logsheet: number;
        kepatuhan: number;
    };
    benchmarks: {
        max_inputs: number;
        max_days: number;
        max_logsheet: number;
    };
};

type RankingPayload = {
    rows: RewardRow[];
    summary: {
        total_employees: number;
        avg_score: number;
        zero_missed_count: number;
        perfect_ontime_count: number;
    };
    highlights: {
        best_overall: RewardRow | null;
        most_inputs: RewardRow | null;
        most_punctual: RewardRow | null;
        best_logsheet: RewardRow | null;
        least_missed: RewardRow | null;
    };
    weights: {
        absensi: number;
        input: number;
        logsheet: number;
        kepatuhan: number;
    };
};

type Props = {
    filters: {
        unit_id: string;
        month: number;
        year: number;
        bagian: string;
    };
    scope_label: string;
    period_label: string;
    units: { id: number; name: string }[];
    bagian_options: { value: string; label: string }[];
    years: number[];
    ranking?: RankingPayload;
};

const SCORE_FMT = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 1,
    maximumFractionDigits: 1,
});
const INT_FMT = new Intl.NumberFormat('id-ID');

const fmtScore = (val: number | null) =>
    val === null ? '-' : SCORE_FMT.format(val);
const fmtInt = (val: number) => INT_FMT.format(val);

function rankBadgeClass(rank: number): string {
    if (rank === 1) {
        return 'border-amber-400/70 bg-amber-100 text-amber-900 dark:border-amber-600 dark:bg-amber-950 dark:text-amber-200';
    }
    if (rank === 2) {
        return 'border-slate-300 bg-slate-100 text-slate-800 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100';
    }
    if (rank === 3) {
        return 'border-orange-300 bg-orange-100 text-orange-900 dark:border-orange-700 dark:bg-orange-950 dark:text-orange-200';
    }
    return 'border-border bg-secondary text-muted-foreground';
}

function scoreColorClass(score: number | null): string {
    if (score === null) return 'text-muted-foreground';
    if (score >= 85) return 'text-emerald-700 dark:text-emerald-400';
    if (score >= 65) return 'text-sky-700 dark:text-sky-400';
    if (score >= 45) return 'text-amber-700 dark:text-amber-400';
    return 'text-rose-700 dark:text-rose-400';
}

function RankingSkeleton() {
    return (
        <div className="flex flex-col gap-4">
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                {Array.from({ length: 4 }).map((_, i) => (
                    <Skeleton key={i} className="h-24 w-full rounded-md" />
                ))}
            </div>
            <Skeleton className="h-80 w-full rounded-md" />
        </div>
    );
}

function computeHighlights(rows: RewardRow[]) {
    const bestOverall = rows.length > 0 && rows[0].total_score > 0 ? rows[0] : null;

    const mostInputs = [...rows]
        .filter((r) => r.effective_inputs > 0)
        .sort(
            (a, b) =>
                b.effective_inputs - a.effective_inputs ||
                b.hari_aktif_input - a.hari_aktif_input ||
                b.total_score - a.total_score,
        )[0] ?? null;

    const mostPunctual = [...rows]
        .filter((r) => r.jadwal_kerja > 0 && r.hadir_terjadwal > 0)
        .sort(
            (a, b) =>
                (b.absensi_score ?? 0) - (a.absensi_score ?? 0) ||
                b.tepat_waktu - a.tepat_waktu ||
                a.terlambat - b.terlambat,
        )[0] ?? null;

    const bestLogsheet = [...rows]
        .filter((r) => r.is_operator && r.logsheet_score !== null)
        .sort(
            (a, b) =>
                (b.logsheet_score ?? 0) - (a.logsheet_score ?? 0) ||
                b.own_logsheet - a.own_logsheet ||
                b.jam_diisi - a.jam_diisi,
        )[0] ?? null;

    return { bestOverall, mostInputs, mostPunctual, bestLogsheet };
}

function RankingContent({
    ranking,
    bagianFilter,
    search,
    compact,
    onSelect,
}: {
    ranking: RankingPayload;
    bagianFilter: string;
    search: string;
    compact: boolean;
    onSelect: (row: RewardRow) => void;
}) {
    const [showMethodology, setShowMethodology] = useState(false);

    const filteredRows = useMemo(() => {
        const needle = search.trim().toLowerCase();
        const byBagian =
            bagianFilter === 'all'
                ? ranking.rows
                : ranking.rows.filter((r) => r.bagian === bagianFilter);

        // Re-rank cleanly within the selected bagian filter.
        const reranked = byBagian.map((row, idx) => ({
            ...row,
            rank: idx + 1,
        }));

        if (!needle) return reranked;
        return reranked.filter(
            (r) =>
                r.name.toLowerCase().includes(needle) ||
                r.unit_name.toLowerCase().includes(needle) ||
                (r.position ?? '').toLowerCase().includes(needle) ||
                (r.regu ?? '').toLowerCase().includes(needle),
        );
    }, [ranking.rows, bagianFilter, search]);

    const highlights = useMemo(() => {
        const byBagian =
            bagianFilter === 'all'
                ? ranking.rows
                : ranking.rows
                      .filter((r) => r.bagian === bagianFilter)
                      .map((r, idx) => ({ ...r, rank: idx + 1 }));
        return computeHighlights(byBagian);
    }, [ranking.rows, bagianFilter]);

    const avgScore = useMemo(() => {
        if (filteredRows.length === 0) return 0;
        const sum = filteredRows.reduce((acc, r) => acc + r.total_score, 0);
        return sum / filteredRows.length;
    }, [filteredRows]);

    const cards = [
        {
            label: 'Peringkat #1 Terbaik',
            icon: Trophy,
            tone: 'text-amber-600 dark:text-amber-400',
            row: highlights.bestOverall,
            detail: highlights.bestOverall
                ? `Skor ${fmtScore(highlights.bestOverall.total_score)} · ${highlights.bestOverall.unit_name}`
                : 'Belum ada skor',
        },
        {
            label: 'Paling Sering Menginput',
            icon: Zap,
            tone: 'text-sky-600 dark:text-sky-400',
            row: highlights.mostInputs,
            detail: highlights.mostInputs
                ? `${fmtInt(highlights.mostInputs.effective_inputs)} input · ${highlights.mostInputs.hari_aktif_input} hari aktif`
                : 'Belum ada input',
        },
        {
            label: 'Absen Paling Tepat Waktu',
            icon: Clock,
            tone: 'text-emerald-600 dark:text-emerald-400',
            row: highlights.mostPunctual,
            detail: highlights.mostPunctual
                ? `${highlights.mostPunctual.tepat_waktu}/${highlights.mostPunctual.jadwal_kerja} tepat · ${highlights.mostPunctual.terlambat} telat`
                : 'Belum ada jadwal absen',
        },
        {
            label: 'Paling Rajin Logsheet',
            icon: ClipboardCheck,
            tone: 'text-indigo-600 dark:text-indigo-400',
            row: highlights.bestLogsheet,
            detail: highlights.bestLogsheet
                ? `${fmtInt(highlights.bestLogsheet.own_logsheet)} logsheet · ${highlights.bestLogsheet.jam_diisi}/${highlights.bestLogsheet.jam_wajib} jam`
                : 'Khusus bagian Operasi',
        },
    ];

    return (
        <div className="flex flex-col gap-4">
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                {cards.map((card) => {
                    const Icon = card.icon;
                    return (
                        <div
                            key={card.label}
                            className="flex flex-col justify-between gap-2 rounded-md border border-border bg-card p-3.5"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-xs font-medium text-muted-foreground">
                                    {card.label}
                                </span>
                                <Icon className={cn('size-4', card.tone)} />
                            </div>
                            <div>
                                <div className="truncate text-sm font-semibold text-foreground">
                                    {card.row ? card.row.name : '-'}
                                </div>
                                <div className="mt-0.5 truncate text-xs text-muted-foreground">
                                    {card.detail}
                                </div>
                            </div>
                        </div>
                    );
                })}
            </div>

            <div className="rounded-md border border-border bg-card">
                <button
                    type="button"
                    onClick={() => setShowMethodology((v) => !v)}
                    className="flex w-full items-center justify-between gap-2 px-4 py-2.5 text-left text-sm font-medium text-foreground transition-colors hover:bg-muted/40"
                >
                    <span className="flex items-center gap-2">
                        <Info className="size-4 text-primary" />
                        Metodologi Penilaian Adil (Bobot {ranking.weights.absensi}% /{' '}
                        {ranking.weights.input}% / {ranking.weights.logsheet}% /{' '}
                        {ranking.weights.kepatuhan}%)
                    </span>
                    <span className="flex items-center gap-2 text-xs text-muted-foreground">
                        <span className="hidden sm:inline">
                            {filteredRows.length} pegawai · Rata-rata{' '}
                            {fmtScore(avgScore)}
                        </span>
                        {showMethodology ? (
                            <ChevronUp className="size-4" />
                        ) : (
                            <ChevronDown className="size-4" />
                        )}
                    </span>
                </button>
                {showMethodology && (
                    <div className="grid grid-cols-1 gap-3 border-t border-border bg-muted/20 p-4 text-xs text-muted-foreground sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <div className="font-semibold text-foreground">
                                1. Absensi &amp; Tepat Waktu ({ranking.weights.absensi}%)
                            </div>
                            <p className="mt-1 leading-relaxed">
                                50% rasio hadir terjadwal + 50% rasio tepat waktu
                                (tidak terlambat). Pegawai tanpa jadwal bulan ini
                                tidak mendapat poin gratis; bobot dialihkan
                                proporsional.
                            </p>
                        </div>
                        <div>
                            <div className="font-semibold text-foreground">
                                2. Frekuensi &amp; Konsistensi Input (
                                {ranking.weights.input}%)
                            </div>
                            <p className="mt-1 leading-relaxed">
                                60% volume input &amp; aktivitas + 40% hari aktif
                                input, dinormalisasi adil terhadap rekan tertinggi
                                di bagian yang sama (min. acuan 5).
                            </p>
                        </div>
                        <div>
                            <div className="font-semibold text-foreground">
                                3. Kerajinan Logsheet ({ranking.weights.logsheet}%)
                            </div>
                            <p className="mt-1 leading-relaxed">
                                Khusus Operator: 50% rasio jam logsheet wajib
                                terisi + 50% jumlah logsheet sendiri vs operator
                                tertinggi. Non-operator tidak dihukum; bobot
                                dibagi rata proporsional.
                            </p>
                        </div>
                        <div>
                            <div className="font-semibold text-foreground">
                                4. Minim Tidak Input ({ranking.weights.kepatuhan}%)
                            </div>
                            <p className="mt-1 leading-relaxed">
                                Persentase kewajiban yang terpenuhi dari jadwal
                                tugas, jam &amp; status logsheet, lembar mutasi,
                                serta kelengkapan penjadwalan bulanan.
                            </p>
                        </div>
                    </div>
                )}
            </div>

            {filteredRows.length === 0 ? (
                <section className="rounded-md border border-border bg-card">
                    <EmptyState
                        title="Tidak ada data pegawai"
                        description="Ubah filter Unit, Bagian, Periode, atau kata kunci pencarian."
                    />
                </section>
            ) : compact ? (
                <div className="flex flex-col gap-2.5">
                    {filteredRows.map((row) => (
                        <div
                            key={row.employee_id}
                            className="flex flex-col gap-2.5 rounded-md border border-border bg-card p-3.5"
                        >
                            <div className="flex items-start justify-between gap-2">
                                <div className="flex min-w-0 items-start gap-2.5">
                                    <span
                                        className={cn(
                                            'inline-flex h-7 min-w-7 shrink-0 items-center justify-center rounded border px-1.5 text-xs font-bold tabular-nums',
                                            rankBadgeClass(row.rank),
                                        )}
                                    >
                                        #{row.rank}
                                    </span>
                                    <div className="min-w-0">
                                        <div className="truncate text-sm font-semibold text-foreground">
                                            {row.name}
                                        </div>
                                        <div className="truncate text-xs text-muted-foreground">
                                            {row.unit_name} · {row.bagian_label}
                                            {row.regu ? ` · Regu ${row.regu}` : ''}
                                        </div>
                                    </div>
                                </div>
                                <div className="shrink-0 text-right">
                                    <div
                                        className={cn(
                                            'text-lg font-bold tabular-nums',
                                            scoreColorClass(row.total_score),
                                        )}
                                    >
                                        {fmtScore(row.total_score)}
                                    </div>
                                    <div className="text-[10px] text-muted-foreground">
                                        Total Skor
                                    </div>
                                </div>
                            </div>

                            <div className="grid grid-cols-2 gap-2 rounded bg-muted/30 p-2 text-xs">
                                <div>
                                    <span className="text-muted-foreground">
                                        Absen Tepat
                                    </span>
                                    <div className="font-semibold tabular-nums">
                                        {row.absensi_score !== null
                                            ? `${fmtScore(row.absensi_score)} (${row.tepat_waktu}/${row.jadwal_kerja})`
                                            : 'N/A'}
                                    </div>
                                </div>
                                <div>
                                    <span className="text-muted-foreground">
                                        Input
                                    </span>
                                    <div className="font-semibold tabular-nums">
                                        {fmtScore(row.input_score)} (
                                        {fmtInt(row.effective_inputs)})
                                    </div>
                                </div>
                                <div>
                                    <span className="text-muted-foreground">
                                        Logsheet
                                    </span>
                                    <div className="font-semibold tabular-nums">
                                        {row.logsheet_score !== null
                                            ? `${fmtScore(row.logsheet_score)} (${row.own_logsheet})`
                                            : row.is_operator
                                              ? 'N/A'
                                              : 'Non-Op'}
                                    </div>
                                </div>
                                <div>
                                    <span className="text-muted-foreground">
                                        Tidak Input
                                    </span>
                                    <div className="font-semibold tabular-nums">
                                        {row.kepatuhan_score !== null
                                            ? `${row.total_tidak_input} / ${row.total_wajib}`
                                            : 'N/A'}
                                    </div>
                                </div>
                            </div>

                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="w-full"
                                onClick={() => onSelect(row)}
                            >
                                <Award className="size-3.5" />
                                Lihat Rincian Skor
                            </Button>
                        </div>
                    ))}
                </div>
            ) : (
                <section className="overflow-hidden rounded-md border border-border bg-card">
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow className="bg-secondary/60">
                                    <TableHead className="w-14 text-center">
                                        #
                                    </TableHead>
                                    <TableHead className="min-w-52">
                                        Pegawai
                                    </TableHead>
                                    <TableHead className="min-w-32 text-right">
                                        Absen Tepat Waktu
                                    </TableHead>
                                    <TableHead className="min-w-32 text-right">
                                        Frekuensi Input
                                    </TableHead>
                                    <TableHead className="min-w-32 text-right">
                                        Kerajinan Logsheet
                                    </TableHead>
                                    <TableHead className="min-w-32 text-right">
                                        Minim Tidak Input
                                    </TableHead>
                                    <TableHead className="min-w-24 text-right">
                                        Total Skor
                                    </TableHead>
                                    <TableHead className="w-20 text-center">
                                        Aksi
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {filteredRows.map((row) => (
                                    <TableRow
                                        key={row.employee_id}
                                        className={cn(
                                            row.rank === 1 &&
                                                'bg-amber-50/50 dark:bg-amber-950/15',
                                        )}
                                    >
                                        <TableCell className="text-center">
                                            <span
                                                className={cn(
                                                    'inline-flex h-6 min-w-6 items-center justify-center rounded border px-1.5 text-xs font-bold tabular-nums',
                                                    rankBadgeClass(row.rank),
                                                )}
                                            >
                                                {row.rank}
                                            </span>
                                        </TableCell>
                                        <TableCell>
                                            <div className="font-semibold text-foreground">
                                                {row.name}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {row.unit_name} ·{' '}
                                                {row.bagian_label}
                                                {row.regu
                                                    ? ` · Regu ${row.regu}`
                                                    : ''}
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {row.absensi_score !== null ? (
                                                <>
                                                    <div className="font-medium">
                                                        {fmtScore(
                                                            row.absensi_score,
                                                        )}
                                                    </div>
                                                    <div className="text-[11px] text-muted-foreground">
                                                        {row.tepat_waktu}/
                                                        {row.jadwal_kerja} tepat
                                                        · {row.terlambat} telat
                                                    </div>
                                                </>
                                            ) : (
                                                <span className="text-xs text-muted-foreground">
                                                    N/A
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            <div className="font-medium">
                                                {fmtScore(row.input_score)}
                                            </div>
                                            <div className="text-[11px] text-muted-foreground">
                                                {fmtInt(row.effective_inputs)}{' '}
                                                input · {row.hari_aktif_input}{' '}
                                                hari
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {row.logsheet_score !== null ? (
                                                <>
                                                    <div className="font-medium">
                                                        {fmtScore(
                                                            row.logsheet_score,
                                                        )}
                                                    </div>
                                                    <div className="text-[11px] text-muted-foreground">
                                                        {fmtInt(
                                                            row.own_logsheet,
                                                        )}{' '}
                                                        lgs · {row.jam_diisi}/
                                                        {row.jam_wajib} jam
                                                    </div>
                                                </>
                                            ) : (
                                                <span className="text-xs text-muted-foreground">
                                                    {row.is_operator
                                                        ? 'N/A'
                                                        : 'Non-Op'}
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {row.kepatuhan_score !== null ? (
                                                <>
                                                    <div className="font-medium">
                                                        {fmtScore(
                                                            row.kepatuhan_score,
                                                        )}
                                                    </div>
                                                    <div className="text-[11px] text-muted-foreground">
                                                        {row.total_tidak_input}{' '}
                                                        terlewat /{' '}
                                                        {row.total_wajib}
                                                    </div>
                                                </>
                                            ) : (
                                                <span className="text-xs text-muted-foreground">
                                                    N/A
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <span
                                                className={cn(
                                                    'text-base font-bold tabular-nums',
                                                    scoreColorClass(
                                                        row.total_score,
                                                    ),
                                                )}
                                            >
                                                {fmtScore(row.total_score)}
                                            </span>
                                        </TableCell>
                                        <TableCell className="text-center">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => onSelect(row)}
                                            >
                                                Detail
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </section>
            )}
        </div>
    );
}

export default function AdminRewardIndex({
    filters,
    scope_label,
    period_label,
    units,
    bagian_options,
    years,
    ranking,
}: Props) {
    const compact = useCompactLayout();
    const [bagianFilter, setBagianFilter] = useState(filters.bagian || 'all');
    const [search, setSearch] = useState('');
    const [selected, setSelected] = useState<RewardRow | null>(null);

    const visit = (
        patch: Partial<{
            unit_id: string;
            month: number;
            year: number;
            bagian: string;
            refresh: number;
        }>,
    ) => {
        router.get(
            adminRewardRoutes.index().url,
            {
                unit_id: patch.unit_id ?? filters.unit_id,
                month: patch.month ?? filters.month,
                year: patch.year ?? filters.year,
                bagian: patch.bagian ?? bagianFilter,
                ...(patch.refresh ? { refresh: 1 } : {}),
            },
            { preserveScroll: true },
        );
    };

    const pdfUrl = adminRewardRoutes.pdf({
        query: {
            unit_id: filters.unit_id,
            month: filters.month,
            year: filters.year,
            ...(bagianFilter !== 'all' ? { bagian: bagianFilter } : {}),
        },
    }).url;

    return (
        <>
            <Head title="Reward & Ranking Pegawai" />
            <div className="flex min-w-0 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Reward & Ranking Pegawai"
                    description={`Peringkat kinerja adil lintas bagian berdasarkan absensi tepat waktu, frekuensi input, kerajinan logsheet, dan minim tidak menginput — ${scope_label}, ${period_label}.`}
                />

                <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-secondary p-3">
                    <OperasiSelect
                        label="Unit"
                        className="w-52"
                        value={filters.unit_id}
                        onChange={(v) => visit({ unit_id: v })}
                        options={[
                            { value: 'all', label: 'Semua Unit' },
                            ...units.map((u) => ({
                                value: String(u.id),
                                label: u.name,
                            })),
                        ]}
                    />
                    <OperasiSelect
                        label="Bulan"
                        className="w-36"
                        value={String(filters.month)}
                        onChange={(v) => visit({ month: Number(v) })}
                        options={OPERASI_MONTHS.map((label, index) => ({
                            value: String(index + 1),
                            label,
                        }))}
                    />
                    <OperasiSelect
                        label="Tahun"
                        className="w-28"
                        value={String(filters.year)}
                        onChange={(v) => visit({ year: Number(v) })}
                        options={years.map((y) => ({
                            value: String(y),
                            label: String(y),
                        }))}
                    />
                    <OperasiSelect
                        label="Bagian"
                        className="w-40"
                        value={bagianFilter}
                        onChange={setBagianFilter}
                        options={[
                            { value: 'all', label: 'Semua Bagian' },
                            ...bagian_options,
                        ]}
                    />
                    <div className="flex min-w-44 flex-1 flex-col gap-1 text-[13px]">
                        <span className="text-muted-foreground">Cari</span>
                        <div className="relative">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Nama, jabatan, regu..."
                                className="h-9 bg-background pl-8"
                            />
                        </div>
                    </div>
                    <div className="ml-auto flex items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => visit({ refresh: 1 })}
                        >
                            <RefreshCw className="size-4" />
                            <span className="hidden sm:inline">Muat Ulang</span>
                        </Button>
                        <Button type="button" variant="outline" asChild>
                            <a href={pdfUrl} target="_blank" rel="noreferrer">
                                <Printer className="size-4" />
                                <span className="hidden sm:inline">PDF</span>
                            </a>
                        </Button>
                    </div>
                </div>

                <Deferred data="ranking" fallback={<RankingSkeleton />}>
                    {ranking ? (
                        <RankingContent
                            ranking={ranking}
                            bagianFilter={bagianFilter}
                            search={search}
                            compact={compact}
                            onSelect={setSelected}
                        />
                    ) : (
                        <RankingSkeleton />
                    )}
                </Deferred>
            </div>

            <Dialog
                open={selected !== null}
                onOpenChange={(open) => {
                    if (!open) setSelected(null);
                }}
            >
                <DialogContent className="max-w-lg">
                    {selected && (
                        <>
                            <DialogHeader>
                                <DialogTitle className="flex items-center gap-2">
                                    <span
                                        className={cn(
                                            'inline-flex h-6 min-w-6 items-center justify-center rounded border px-1.5 text-xs font-bold tabular-nums',
                                            rankBadgeClass(selected.rank),
                                        )}
                                    >
                                        #{selected.rank}
                                    </span>
                                    <span>{selected.name}</span>
                                </DialogTitle>
                                <DialogDescription>
                                    {selected.unit_name} ·{' '}
                                    {selected.bagian_label}
                                    {selected.position
                                        ? ` · ${selected.position}`
                                        : ''}
                                    {selected.regu
                                        ? ` · Regu ${selected.regu}`
                                        : ''}{' '}
                                    — {period_label}
                                </DialogDescription>
                            </DialogHeader>

                            <div className="flex items-center justify-between rounded-md border border-border bg-secondary/60 px-4 py-3">
                                <div className="text-sm font-medium text-foreground">
                                    Total Skor Akhir
                                </div>
                                <div
                                    className={cn(
                                        'text-2xl font-bold tabular-nums',
                                        scoreColorClass(selected.total_score),
                                    )}
                                >
                                    {fmtScore(selected.total_score)}
                                    <span className="text-xs font-normal text-muted-foreground">
                                        {' '}
                                        / 100
                                    </span>
                                </div>
                            </div>

                            <div className="flex flex-col gap-2.5 text-xs">
                                {[
                                    {
                                        title: 'Absensi & Ketepatan Waktu',
                                        score: selected.absensi_score,
                                        weight: selected.effective_weights
                                            .absensi,
                                        detail:
                                            selected.jadwal_kerja > 0
                                                ? `Hadir ${selected.hadir_terjadwal}/${selected.jadwal_kerja} jadwal · Tepat waktu ${selected.tepat_waktu} · Telat ${selected.terlambat} · Tidak hadir ${selected.tidak_hadir}`
                                                : 'Belum ada jadwal kerja pada bulan ini (bobot dialihkan).',
                                    },
                                    {
                                        title: 'Frekuensi & Konsistensi Input',
                                        score: selected.input_score,
                                        weight: selected.effective_weights.input,
                                        detail: `Input modul ${fmtInt(selected.total_input_modul)} + aktivitas ${fmtInt(selected.total_aktivitas)} = ${fmtInt(selected.effective_inputs)} (acuan ${fmtInt(selected.benchmarks.max_inputs)}) · Aktif ${selected.hari_aktif_input} hari (acuan ${selected.benchmarks.max_days} hari).`,
                                    },
                                    {
                                        title: 'Kerajinan Mengisi Logsheet',
                                        score: selected.logsheet_score,
                                        weight: selected.effective_weights
                                            .logsheet,
                                        detail: selected.is_operator
                                            ? selected.logsheet_score !== null
                                                ? `${fmtInt(selected.own_logsheet)} logsheet (acuan ${fmtInt(selected.benchmarks.max_logsheet)}) · Jam wajib terisi ${selected.jam_diisi}/${selected.jam_wajib}.`
                                                : 'Belum ada kewajiban atau input logsheet (bobot dialihkan).'
                                            : 'Bukan bagian Operator (bobot dialihkan proporsional).',
                                    },
                                    {
                                        title: 'Kepatuhan / Minim Tidak Input',
                                        score: selected.kepatuhan_score,
                                        weight: selected.effective_weights
                                            .kepatuhan,
                                        detail:
                                            selected.total_wajib > 0
                                                ? `Terpenuhi ${selected.total_terpenuhi}/${selected.total_wajib} kewajiban (terlewat: jadwal ${selected.jadwal_tidak}, jam logsheet ${selected.jam_kosong}, status mesin ${selected.status_kosong}, mutasi ${selected.mutasi_kosong}, penjadwalan ${selected.penjadwalan_kosong}).`
                                                : 'Belum ada kewajiban tercatat bulan ini (bobot dialihkan).',
                                    },
                                ].map((pillar) => (
                                    <div
                                        key={pillar.title}
                                        className="rounded-md border border-border p-3"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="font-semibold text-foreground">
                                                {pillar.title}
                                            </span>
                                            <span className="tabular-nums">
                                                <strong
                                                    className={scoreColorClass(
                                                        pillar.score,
                                                    )}
                                                >
                                                    {fmtScore(pillar.score)}
                                                </strong>
                                                <span className="ml-1.5 text-muted-foreground">
                                                    (bobot{' '}
                                                    {fmtScore(pillar.weight)}%)
                                                </span>
                                            </span>
                                        </div>
                                        <p className="mt-1 leading-relaxed text-muted-foreground">
                                            {pillar.detail}
                                        </p>
                                    </div>
                                ))}
                            </div>

                            <div className="flex items-center gap-1.5 text-[11px] text-muted-foreground">
                                <FileText className="size-3.5 shrink-0" />
                                Total skor adalah rata-rata tertimbang seluruh
                                pilar yang berlaku (jumlah bobot efektif selalu
                                100%).
                            </div>
                        </>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}
