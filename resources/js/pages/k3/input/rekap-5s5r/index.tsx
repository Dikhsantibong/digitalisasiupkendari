import { Head, Link, router } from '@inertiajs/react';
import {
    CheckCircle2,
    ClipboardCheck,
    ExternalLink,
    Image,
    Sparkles,
} from 'lucide-react';
import { useMemo } from 'react';
import { InputPageHeader } from '@/components/input-page-header';
import {
    K3MobileFilterCard,
    K3MobileHeader,
} from '@/components/k3/mobile-page-shell';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { usePermissions } from '@/hooks/use-permissions';
import { dashboard } from '@/routes';
import k3Input from '@/routes/k3/input';
import k3Program5s5r from '@/routes/k3/input/program-5s5r';
import k3Rekap5s5r from '@/routes/k3/input/rekap-5s5r';
import type { IdName } from '@/types';

/** One division's 5S5R input (App\Services\K3\K3DivisionFeed::program5s5r). */
type Program = {
    key: string;
    sumber: string;
    judul: string;
    saved: boolean;
    rows: {
        program: string;
        rencana: number;
        realisasi: number;
        kinerja: string;
        catatan: string | null;
    }[];
    total: { rencana: number; realisasi: number; kinerja: string };
    temuan: string[];
    eviden: number;
    url: string | null;
};

/** One division's lembar as its own page prints it (K3DivisionFeed::program5s5rSheet). */
type Lembar = { scope: string; css: string; body: string };

type Props = {
    unit: { id: number; name: string };
    filters: {
        unit_id: number;
        month: number;
        year: number;
        /** null = Ringkasan; else the division whose lembar is shown. */
        divisi: string | null;
    };
    options: { units: IdName[]; years: number[] };
    programs: Program[];
    lembar: Lembar | null;
    summary: {
        divisions: number;
        filled: number;
        rencana: number;
        realisasi: number;
        kinerja: string;
    };
};

/**
 * Rekap 5S5R Seluruh Divisi: what Operasi, Pemeliharaan, K3 & Keamanan, PdM
 * and Logistik & Gudang filled in their own 5S5R pages for the month, side by
 * side. Read-only.
 */
export default function K3Rekap5s5rPage({
    unit,
    filters,
    options,
    programs,
    lembar,
    summary,
}: Props) {
    const compact = useCompactLayout();
    const { can } = usePermissions();
    const canWriteK3 = can('k3.input.write');
    const input5s5rUrl = k3Program5s5r.index({
        query: {
            unit_id: filters.unit_id,
            month: filters.month,
            year: filters.year,
        },
    }).url;
    const monthName =
        OPERASI_MONTHS[filters.month - 1] ?? `Bulan ${filters.month}`;
    const selected =
        programs.find((program) => program.key === filters.divisi) ?? null;

    const visit = (patch: Partial<Props['filters']>) => {
        const next = { ...filters, ...patch };
        router.get(
            k3Rekap5s5r.index().url,
            {
                unit_id: next.unit_id,
                month: next.month,
                year: next.year,
                ...(next.divisi ? { divisi: next.divisi } : {}),
            },
            { preserveScroll: true, replace: true },
        );
    };

    const tabs = (
        <DivisiTabs
            programs={programs}
            active={selected?.key ?? null}
            onChange={(divisi) => visit({ divisi })}
        />
    );

    if (compact) {
        return (
            <>
                <Head title={`Rekap 5S5R Seluruh Divisi - ${unit.name}`} />
                <div className="flex flex-1 flex-col gap-3 p-3">
                    <K3MobileHeader
                        title="Rekap 5S5R Divisi"
                        backHref={k3Input.index().url}
                    />

                    {canWriteK3 && (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => router.get(input5s5rUrl)}
                            className="w-full gap-1.5"
                        >
                            <Sparkles className="size-3.5 text-primary" />
                            Input 5S 5R K3 &amp; Keamanan
                        </Button>
                    )}

                    <K3MobileFilterCard
                        unitId={filters.unit_id}
                        units={options.units}
                        onUnitChange={(v) => visit({ unit_id: v })}
                        month={filters.month}
                        onMonthChange={(v) => visit({ month: v })}
                        year={filters.year}
                        years={options.years}
                        onYearChange={(v) => visit({ year: v })}
                    />

                    {tabs}

                    {selected ? (
                        <DivisiLembar
                            program={selected}
                            lembar={lembar}
                            periodLabel={`${monthName} ${filters.year}`}
                        />
                    ) : (
                        <>
                            <div className="grid grid-cols-2 gap-2">
                                <SummaryTile
                                    icon={ClipboardCheck}
                                    label="Divisi Input"
                                    value={`${summary.filled} / ${summary.divisions}`}
                                />
                                <SummaryTile
                                    icon={CheckCircle2}
                                    label="Kinerja Total"
                                    value={summary.kinerja}
                                />
                            </div>

                            <div className="flex flex-col gap-3">
                                {programs.map((program) => (
                                    <Card
                                        key={program.key}
                                        className="gap-0 overflow-hidden p-0 py-0 shadow-xs"
                                    >
                                        <div className="flex items-center justify-between gap-2 border-b border-border bg-muted/20 p-3">
                                            <div className="min-w-0 flex-1">
                                                <div className="truncate text-sm font-semibold text-foreground">
                                                    {program.sumber}
                                                </div>
                                                <div className="truncate text-[11px] text-muted-foreground">
                                                    {program.saved
                                                        ? `Kinerja ${program.total.kinerja}`
                                                        : 'Belum diinput'}
                                                    {program.eviden > 0
                                                        ? ` · ${program.eviden} eviden`
                                                        : ''}
                                                </div>
                                            </div>
                                            {program.url && (
                                                <Link
                                                    href={program.url}
                                                    className="inline-flex shrink-0 items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1 text-xs font-medium text-primary"
                                                >
                                                    <ExternalLink className="size-3.5" />
                                                    Buka
                                                </Link>
                                            )}
                                        </div>

                                        {program.saved ? (
                                            <div className="divide-y divide-border">
                                                {program.rows.map((row) => (
                                                    <div
                                                        key={row.program}
                                                        className="flex items-center justify-between gap-2 px-3 py-2 text-xs"
                                                    >
                                                        <div className="min-w-0 flex-1">
                                                            <div className="font-medium text-foreground">
                                                                {row.program}
                                                            </div>
                                                            {row.catatan && (
                                                                <div className="text-[11px] text-muted-foreground">
                                                                    {
                                                                        row.catatan
                                                                    }
                                                                </div>
                                                            )}
                                                        </div>
                                                        <div className="shrink-0 text-right tabular-nums">
                                                            <div className="font-semibold text-foreground">
                                                                {row.kinerja}
                                                            </div>
                                                            <div className="text-[10.5px] text-muted-foreground">
                                                                {row.realisasi}/
                                                                {row.rencana}
                                                            </div>
                                                        </div>
                                                    </div>
                                                ))}
                                            </div>
                                        ) : (
                                            <p className="p-3 text-center text-xs text-muted-foreground">
                                                Belum diinput pada periode ini.
                                            </p>
                                        )}
                                    </Card>
                                ))}
                            </div>
                        </>
                    )}
                </div>
            </>
        );
    }

    return (
        <>
            <Head title={`Rekap 5S5R Seluruh Divisi - ${unit.name}`} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <InputPageHeader
                    back={k3Input.index()}
                    backLabel="Kembali ke Input Laporan Project"
                    title="Rekap 5S5R Seluruh Divisi"
                    unit={unit.name}
                    period={`${monthName} ${filters.year}`}
                    hint="Terisi otomatis dari input 5S5R Operasi, Pemeliharaan, K3 & Keamanan, PdM, serta Logistik & Gudang, dan ikut tercetak di Laporan K3."
                    actions={
                        canWriteK3 ? (
                            <Button
                                size="sm"
                                onClick={() => router.get(input5s5rUrl)}
                                className="gap-1.5"
                            >
                                <Sparkles className="size-4" />
                                Input 5S5R K3
                            </Button>
                        ) : undefined
                    }
                />

                <Card className="flex flex-row flex-wrap items-end gap-3 p-3 py-3">
                    <OperasiSelect
                        label="Unit Pembangkit"
                        value={String(filters.unit_id)}
                        onChange={(v) => visit({ unit_id: Number(v) })}
                        options={options.units.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))}
                    />
                    <OperasiSelect
                        label="Bulan"
                        value={String(filters.month)}
                        onChange={(v) => visit({ month: Number(v) })}
                        options={OPERASI_MONTHS.map((label, index) => ({
                            value: String(index + 1),
                            label,
                        }))}
                    />
                    <OperasiSelect
                        label="Tahun"
                        value={String(filters.year)}
                        onChange={(v) => visit({ year: Number(v) })}
                        options={options.years.map((y) => ({
                            value: String(y),
                            label: String(y),
                        }))}
                    />
                </Card>

                {tabs}

                {selected ? (
                    <DivisiLembar
                        program={selected}
                        lembar={lembar}
                        periodLabel={`${monthName} ${filters.year}`}
                    />
                ) : (
                    <>
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <SummaryTile
                                icon={ClipboardCheck}
                                label="Divisi sudah input"
                                value={`${summary.filled} / ${summary.divisions}`}
                            />
                            <SummaryTile
                                icon={Sparkles}
                                label="Rencana"
                                value={String(summary.rencana)}
                            />
                            <SummaryTile
                                icon={CheckCircle2}
                                label="Realisasi"
                                value={String(summary.realisasi)}
                            />
                            <SummaryTile
                                icon={CheckCircle2}
                                label="Kinerja"
                                value={summary.kinerja}
                            />
                        </div>

                        <div className="grid gap-4 xl:grid-cols-2">
                            {programs.map((program) => (
                                <Card
                                    key={program.key}
                                    className="gap-0 overflow-hidden p-0 py-0 shadow-xs"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2 border-b border-border bg-muted/20 p-3">
                                        <div>
                                            <div className="text-sm font-semibold text-foreground">
                                                {program.sumber}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {program.judul} — {monthName}{' '}
                                                {filters.year}
                                            </div>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            {program.saved ? (
                                                <Badge variant="secondary">
                                                    Kinerja{' '}
                                                    {program.total.kinerja}
                                                </Badge>
                                            ) : (
                                                <Badge variant="outline">
                                                    Belum diinput
                                                </Badge>
                                            )}
                                            {program.eviden > 0 && (
                                                <Badge
                                                    variant="secondary"
                                                    className="gap-1"
                                                >
                                                    <Image className="size-3" />
                                                    {program.eviden} eviden
                                                </Badge>
                                            )}
                                            {program.url && (
                                                <Link
                                                    href={program.url}
                                                    className="inline-flex items-center gap-1 text-xs text-primary hover:underline"
                                                >
                                                    <ExternalLink className="size-3.5" />
                                                    Buka
                                                </Link>
                                            )}
                                        </div>
                                    </div>

                                    {program.saved ? (
                                        <>
                                            <table className="excel-sheet w-full border-collapse text-xs">
                                                <thead className="bg-muted/40 text-left text-[11px] text-muted-foreground uppercase">
                                                    <tr>
                                                        <th className="border-b border-border px-3 py-2">
                                                            Program
                                                        </th>
                                                        <th className="border-b border-border px-3 py-2 text-center">
                                                            Rencana
                                                        </th>
                                                        <th className="border-b border-border px-3 py-2 text-center">
                                                            Realisasi
                                                        </th>
                                                        <th className="border-b border-border px-3 py-2 text-center">
                                                            Kinerja
                                                        </th>
                                                        <th className="border-b border-border px-3 py-2">
                                                            Catatan
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {program.rows.map((row) => (
                                                        <tr key={row.program}>
                                                            <td className="border-b border-border px-3 py-2 font-medium">
                                                                {row.program}
                                                            </td>
                                                            <td className="border-b border-border px-3 py-2 text-center tabular-nums">
                                                                {row.rencana}
                                                            </td>
                                                            <td className="border-b border-border px-3 py-2 text-center tabular-nums">
                                                                {row.realisasi}
                                                            </td>
                                                            <td className="border-b border-border px-3 py-2 text-center tabular-nums">
                                                                {row.kinerja}
                                                            </td>
                                                            <td className="border-b border-border px-3 py-2 text-muted-foreground">
                                                                {row.catatan ??
                                                                    '-'}
                                                            </td>
                                                        </tr>
                                                    ))}
                                                    <tr className="font-semibold">
                                                        <td className="px-3 py-2">
                                                            Total
                                                        </td>
                                                        <td className="px-3 py-2 text-center tabular-nums">
                                                            {
                                                                program.total
                                                                    .rencana
                                                            }
                                                        </td>
                                                        <td className="px-3 py-2 text-center tabular-nums">
                                                            {
                                                                program.total
                                                                    .realisasi
                                                            }
                                                        </td>
                                                        <td className="px-3 py-2 text-center tabular-nums">
                                                            {
                                                                program.total
                                                                    .kinerja
                                                            }
                                                        </td>
                                                        <td className="px-3 py-2" />
                                                    </tr>
                                                </tbody>
                                            </table>
                                            {program.temuan.length > 0 && (
                                                <div className="border-t border-border p-3 text-xs">
                                                    <div className="mb-1 font-semibold text-foreground">
                                                        Temuan / catatan
                                                    </div>
                                                    <ul className="list-disc space-y-0.5 pl-4 text-muted-foreground">
                                                        {program.temuan.map(
                                                            (text, index) => (
                                                                <li key={index}>
                                                                    {text}
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                </div>
                                            )}
                                        </>
                                    ) : (
                                        <p className="p-4 text-center text-xs text-muted-foreground">
                                            {program.sumber} belum menginput
                                            5S5R pada periode ini.
                                        </p>
                                    )}
                                </Card>
                            ))}
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

/** Ringkasan (all divisions) or one division's lembar. */
function DivisiTabs({
    programs,
    active,
    onChange,
}: {
    programs: Program[];
    active: string | null;
    onChange: (divisi: string | null) => void;
}) {
    return (
        <div
            className="flex flex-wrap gap-1.5"
            role="tablist"
            aria-label="Tampilan rekap 5S5R"
        >
            <Button
                size="sm"
                variant={active === null ? 'default' : 'outline'}
                onClick={() => onChange(null)}
                role="tab"
                aria-selected={active === null}
            >
                Ringkasan
            </Button>
            {programs.map((program) => (
                <Button
                    key={program.key}
                    size="sm"
                    variant={active === program.key ? 'default' : 'outline'}
                    onClick={() => onChange(program.key)}
                    role="tab"
                    aria-selected={active === program.key}
                    className="gap-1.5"
                >
                    {program.sumber}
                    {!program.saved && (
                        <span className="text-[10.5px] font-normal opacity-70">
                            (belum)
                        </span>
                    )}
                </Button>
            ))}
        </div>
    );
}

/**
 * Desktop CSS safety & readability overrides for `.k3-rekap-sheet`:
 * protects `<table class="grid">` from Tailwind v4 `.grid { display: grid; }`,
 * keeps the right MKP logo aligned inside `.kop`, and scales print px fonts
 * for comfortable desktop reading.
 */
const REKAP_SHEET_DESKTOP_CSS = `
.k3-rekap-sheet table { display: table !important; border-collapse: collapse; }
.k3-rekap-sheet table.grid { width: 100%; table-layout: auto; }
.k3-rekap-sheet thead { display: table-header-group !important; }
.k3-rekap-sheet tbody { display: table-row-group !important; }
.k3-rekap-sheet tfoot { display: table-footer-group !important; }
.k3-rekap-sheet tr { display: table-row !important; }
.k3-rekap-sheet th, .k3-rekap-sheet td { display: table-cell !important; }
.k3-rekap-sheet .kop { width: 100%; margin-bottom: 6px; }
.k3-rekap-sheet .kop .logo img { display: inline-block; max-height: 42px; max-width: 135px; }
.k3-rekap-sheet .kop .line, .k3-rekap-sheet .kop .lines td { font-size: 11.5px; line-height: 1.4; padding: 4px 8px; }
.k3-rekap-sheet .period, .k3-rekap-sheet .heading, .k3-rekap-sheet .form-title, .k3-rekap-sheet .field-group { font-size: 11.5px; margin: 8px 0 4px; }
.k3-rekap-sheet table.grid th, .k3-rekap-sheet table.grid td { font-size: 11px; line-height: 1.35; padding: 4px 6px; }
.k3-rekap-sheet table.grid th { font-size: 10.5px; }
.k3-rekap-sheet table.grid th.day, .k3-rekap-sheet table.grid td.day { font-size: 10px; padding: 2px 3px; }
.k3-rekap-sheet .program { font-size: 11px; }
.k3-rekap-sheet .program em { font-size: 10px; }
.k3-rekap-sheet .slot-shift { font-size: 10px; padding: 1px 6px; margin-top: 3px; }
.k3-rekap-sheet .eviden img { display: block; max-width: 136px; max-height: 100px; margin: 4px auto; object-fit: cover; border-radius: 2px; }
.k3-rekap-sheet .ident th, .k3-rekap-sheet .ident td, .k3-rekap-sheet .field-grid td, .k3-rekap-sheet .fields td, .k3-rekap-sheet .legend td, .k3-rekap-sheet .note, .k3-rekap-sheet .form-note, .k3-rekap-sheet .muted { font-size: 11px; line-height: 1.35; }
.k3-rekap-sheet .ident th, .k3-rekap-sheet .ident td, .k3-rekap-sheet .field-grid td, .k3-rekap-sheet .fields td { padding: 4px 6px; }
`;

/**
 * One division's 5S5R lembar, read-only, exactly as its own page prints it
 * (kop, Program Kerja 5S 5R per shift per hari, tindakan, progres, eviden).
 * The HTML is rendered server-side from the division's PDF view; its tables
 * keep their layout on phones (`data-keep-table`, see MobileTableCards).
 */
function DivisiLembar({
    program,
    lembar,
    periodLabel,
}: {
    program: Program;
    lembar: Lembar | null;
    periodLabel: string;
}) {
    const html = useMemo(
        () =>
            lembar
                ? lembar.body.replace(
                      /<table(?=[\s>])/gi,
                      '<table data-keep-table',
                  )
                : '',
        [lembar],
    );

    return (
        <Card className="gap-0 overflow-hidden p-0 py-0 shadow-xs">
            <div className="flex flex-wrap items-start justify-between gap-2 border-b border-border bg-muted/20 p-3">
                <div>
                    <div className="text-sm font-semibold text-foreground">
                        {program.sumber}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {program.judul} — {periodLabel}
                    </div>
                </div>
                <div className="flex flex-wrap items-center gap-1.5">
                    {program.saved ? (
                        <Badge variant="secondary">
                            Kinerja {program.total.kinerja}
                        </Badge>
                    ) : (
                        <Badge variant="outline">Belum diinput</Badge>
                    )}
                    {program.eviden > 0 && (
                        <Badge variant="secondary" className="gap-1">
                            <Image className="size-3" />
                            {program.eviden} eviden
                        </Badge>
                    )}
                    {program.url && (
                        <Link
                            href={program.url}
                            className="inline-flex items-center gap-1 text-xs text-primary hover:underline"
                        >
                            <ExternalLink className="size-3.5" />
                            Buka
                        </Link>
                    )}
                </div>
            </div>

            {lembar ? (
                <div className="overflow-x-auto bg-white p-4 text-black">
                    <style>{lembar.css}</style>
                    <style>{REKAP_SHEET_DESKTOP_CSS}</style>
                    <div
                        className={`${lembar.scope} k3-rekap-sheet min-w-[1060px]`}
                        dangerouslySetInnerHTML={{ __html: html }}
                    />
                </div>
            ) : (
                <div className="flex flex-col items-center gap-2 p-6 text-center text-xs text-muted-foreground">
                    <p>
                        {program.sumber} belum menginput 5S5R pada periode ini.
                    </p>
                    {program.url && (
                        <Button size="sm" variant="outline" asChild>
                            <Link href={program.url} className="gap-1.5">
                                <ExternalLink className="size-3.5" />
                                Isi {program.sumber}
                            </Link>
                        </Button>
                    )}
                </div>
            )}
        </Card>
    );
}

function SummaryTile({
    icon: Icon,
    label,
    value,
}: {
    icon: typeof CheckCircle2;
    label: string;
    value: string;
}) {
    return (
        <Card className="flex flex-row items-center gap-3 p-3 py-3">
            <div className="flex size-9 items-center justify-center rounded-lg bg-primary/10 text-primary">
                <Icon className="size-5" />
            </div>
            <div>
                <div className="text-[11px] font-medium text-muted-foreground uppercase">
                    {label}
                </div>
                <div className="text-base font-bold text-foreground">
                    {value}
                </div>
            </div>
        </Card>
    );
}

K3Rekap5s5rPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Laporan Project K3', href: k3Input.index() },
        { title: 'Rekap 5S5R Seluruh Divisi', href: k3Rekap5s5r.index() },
    ],
};
