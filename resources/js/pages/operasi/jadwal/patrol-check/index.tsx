import { Head, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarCheck,
    Download,
    RotateCcw,
    Save,
} from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useDragCells } from '@/hooks/use-drag-cells';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import jadwal from '@/routes/operasi/jadwal';
import patrol from '@/routes/operasi/jadwal/patrol-check';
import type { IdName } from '@/types';

type ShiftCode = 'P' | 'S' | 'M';

type ServerRow = {
    regu: string;
    pelaksana: string;
    rencana: Record<string, ShiftCode>;
    realisasi_manual: number[];
    realisasi_input: number[];
    realisasi: number[];
    rencana_count: number;
    realisasi_count: number;
    performance: number;
};

type Props = {
    unit: { id: number; name: string };
    filters: { unit_id: number; month: number; year: number };
    options: {
        units: IdName[];
        years: number[];
        shift_labels: Record<ShiftCode, string>;
    };
    days_in_month: number;
    rows: ServerRow[];
    can_write: boolean;
};

/** Click order of a RENCANA cell. */
const CYCLE: (ShiftCode | '')[] = ['', 'P', 'S', 'M'];

const CODE_TONE: Record<ShiftCode, string> = {
    P: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
    S: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
    M: 'bg-indigo-500/15 text-indigo-700 dark:text-indigo-300',
};

const cellBase =
    'h-8 min-w-7 border border-black text-center text-[11px] font-semibold select-none';

const thBase =
    'border border-black bg-[#ea7315] p-1 text-center text-[10px] font-bold text-white';

/**
 * Jadwal Patrol Check Operasi (user, 2026-12-02): one patrol check per shift.
 * RENCANA holds the shift each regu works that day (Isi Otomatis reads the
 * Jadwal Shift); REALISASI shows ✓ when the regu's Patrol Check Mesin input
 * exists for the day (synced, read-only) or the day was ticked by hand.
 */
export default function JadwalPatrolCheckPage({
    unit,
    filters,
    options,
    days_in_month,
    rows: initial,
    can_write,
}: Props) {
    const compact = useCompactLayout();
    const [rows, setRows] = useState<ServerRow[]>(initial);
    const [dirty, setDirty] = useState(false);
    const dragCell = useDragCells(can_write);
    const [saving, setSaving] = useState(false);
    const [autoFilling, setAutoFilling] = useState(false);

    const sig = `${filters.unit_id}-${filters.month}-${filters.year}`;
    const [last, setLast] = useState(sig);
    const [lastInitial, setLastInitial] = useState(initial);

    // A new period or a fresh server answer (after save / isi otomatis) resets the grid.
    if (last !== sig || lastInitial !== initial) {
        setLast(sig);
        setLastInitial(initial);
        setRows(initial);
        setDirty(false);
    }

    const days = useMemo(
        () => Array.from({ length: days_in_month }, (_, i) => i + 1),
        [days_in_month],
    );
    const monthName = OPERASI_MONTHS[filters.month - 1] ?? '';
    const today = new Date();
    const todayDay =
        today.getFullYear() === filters.year &&
        today.getMonth() + 1 === filters.month
            ? today.getDate()
            : null;

    const visit = (p: Partial<Props['filters']>) =>
        router.get(
            patrol.index().url,
            { ...filters, ...p },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const update = (regu: string, change: (row: ServerRow) => ServerRow) => {
        setRows((current) =>
            current.map((row) => (row.regu === regu ? change(row) : row)),
        );
        setDirty(true);
    };

    const setPlan = (regu: string, day: number, next: ShiftCode | '') => {
        if (!can_write) {
            return;
        }

        update(regu, (row) => {
            const key = String(day);
            const rencana = { ...row.rencana };

            if (next === '') {
                delete rencana[key];
            } else {
                rencana[key] = next;
            }

            return { ...row, rencana };
        });
    };

    const nextPlan = (row: ServerRow, day: number) =>
        CYCLE[
            (CYCLE.indexOf(row.rencana[String(day)] ?? '') + 1) % CYCLE.length
        ];

    const toggleDone = (regu: string, day: number) => {
        if (!can_write) {
            return;
        }

        update(regu, (row) => {
            // Days synced from the Patrol Check input stay ticked.
            if (row.realisasi_input.includes(day)) {
                return row;
            }

            const manual = row.realisasi_manual.includes(day)
                ? row.realisasi_manual.filter((d) => d !== day)
                : [...row.realisasi_manual, day].sort((a, b) => a - b);
            const realisasi = [
                ...new Set([...manual, ...row.realisasi_input]),
            ].sort((a, b) => a - b);

            return { ...row, realisasi_manual: manual, realisasi };
        });
    };

    const save = () => {
        setSaving(true);
        router.post(
            patrol.store().url,
            {
                ...filters,
                rows: rows.map((row) => ({
                    regu: row.regu,
                    rencana: row.rencana,
                    realisasi: row.realisasi_manual,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => setDirty(false),
                onFinish: () => setSaving(false),
            },
        );
    };

    const autoFill = () => {
        setAutoFilling(true);
        router.post(patrol.autoFill().url, filters, {
            preserveScroll: true,
            onFinish: () => setAutoFilling(false),
        });
    };

    const empty = rows.every((row) => Object.keys(row.rencana).length === 0);

    return (
        <>
            <Head title={`Jadwal Patrol Check — ${unit.name}`} />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex items-center gap-3">
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() => router.get(jadwal.index().url)}
                            aria-label="Kembali ke Jadwal Operasi"
                        >
                            <ArrowLeft className="size-4" />
                        </Button>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h1 className="text-xl font-bold text-foreground">
                                    Jadwal Patrol Check Operasi
                                </h1>
                                <Badge
                                    variant="outline"
                                    className="border-primary/30 bg-primary/10 text-primary"
                                >
                                    {unit.name}
                                </Badge>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                1 shift 1 kali patrol check. Isi Otomatis
                                mengikuti Jadwal Shift operator; realisasi
                                tercentang otomatis dari input Patrol Check
                                Mesin.
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {can_write && dirty && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => {
                                    setRows(initial);
                                    setDirty(false);
                                }}
                                disabled={saving}
                                className="gap-1.5 text-xs text-muted-foreground"
                            >
                                <RotateCcw className="size-3.5" />
                                Reset
                            </Button>
                        )}
                        {can_write && (
                            <>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={autoFill}
                                    disabled={saving || autoFilling}
                                    className="gap-1.5 text-xs"
                                    title="Isi RENCANA sesuai Jadwal Shift operator (1 shift 1 kali)"
                                >
                                    <CalendarCheck className="size-3.5 text-primary" />
                                    {autoFilling ? 'Mengisi…' : 'Isi Otomatis'}
                                </Button>
                                <Button
                                    size="sm"
                                    onClick={save}
                                    disabled={saving || autoFilling || !dirty}
                                    className="gap-1.5 text-xs"
                                >
                                    <Save className="size-3.5" />
                                    {saving ? 'Menyimpan…' : 'Simpan'}
                                </Button>
                            </>
                        )}
                        <a
                            href={`${patrol.pdf().url}?unit_id=${filters.unit_id}&month=${filters.month}&year=${filters.year}`}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <Button
                                variant="outline"
                                size="sm"
                                className="gap-1.5 text-xs"
                            >
                                <Download className="size-3.5 text-rose-600" />
                                PDF
                            </Button>
                        </a>
                    </div>
                </div>

                <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3 shadow-xs">
                    <OperasiSelect
                        label="Unit"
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
                        options={OPERASI_MONTHS.map((l, i) => ({
                            value: String(i + 1),
                            label: l,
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
                </div>

                {empty && (
                    <p className="rounded-md border border-dashed border-border bg-muted/40 px-4 py-3 text-[13px] text-muted-foreground">
                        Jadwal {monthName} {filters.year} belum diisi.
                        {can_write
                            ? ' Tekan Isi Otomatis untuk mengambil shift tiap regu dari Jadwal Shift operator.'
                            : ''}
                    </p>
                )}

                <div className="flex flex-wrap items-center gap-3 text-[11.5px] text-muted-foreground">
                    {(Object.keys(CODE_TONE) as ShiftCode[]).map((code) => (
                        <span key={code} className="flex items-center gap-1.5">
                            <span
                                className={cn(
                                    'inline-flex size-5 items-center justify-center rounded text-[10.5px] font-bold',
                                    CODE_TONE[code],
                                )}
                            >
                                {code}
                            </span>
                            Shift {options.shift_labels[code]}
                        </span>
                    ))}
                    <span className="flex items-center gap-1.5">
                        <span className="inline-flex size-5 items-center justify-center rounded bg-emerald-500/20 text-[11px] font-bold text-emerald-700 dark:text-emerald-300">
                            ✓
                        </span>
                        Sudah patrol check
                    </span>
                </div>

                <div className="print-container rounded-md border border-border bg-card">
                    <div className="border-b border-border p-3">
                        <div className="grid grid-cols-12 items-stretch border border-black dark:border-border">
                            <div className="col-span-3 flex items-center justify-center border-r border-black p-2 dark:border-border">
                                <img
                                    src="/logo/sidebar-logo.png"
                                    alt="PLN"
                                    className="max-h-11 object-contain"
                                    onError={(e) => {
                                        (
                                            e.target as HTMLElement
                                        ).style.display = 'none';
                                    }}
                                />
                            </div>
                            <div className="col-span-6 flex flex-col justify-center p-2 text-center">
                                <div className="text-xs font-bold text-foreground uppercase">
                                    JASA PENDUKUNG TEKNIS 11 &amp; 6 SITE - KIT
                                </div>
                                <div className="text-[11px] font-semibold text-foreground uppercase">
                                    LAPORAN PROJECT — {unit.name.toUpperCase()}
                                </div>
                                <div className="text-[11px] font-bold text-foreground uppercase">
                                    JADWAL PATROL CHECK OPERASI —{' '}
                                    {monthName.toUpperCase()} {filters.year}
                                </div>
                            </div>
                            <div className="col-span-3 flex items-center justify-center border-l border-black p-2 dark:border-border">
                                <img
                                    src="/logo/mkp.jpg"
                                    alt="MKP"
                                    className="max-h-11 object-contain"
                                    onError={(e) => {
                                        (
                                            e.target as HTMLElement
                                        ).style.display = 'none';
                                    }}
                                />
                            </div>
                        </div>
                    </div>

                    {compact ? (
                        <div className="flex flex-col gap-3 p-3">
                            {rows.map((row) => (
                                <div
                                    key={row.regu}
                                    className="rounded-xl border border-border bg-card p-3"
                                >
                                    <div className="mb-2 flex items-center justify-between gap-2">
                                        <p className="truncate text-[14px] font-semibold text-foreground">
                                            {row.pelaksana}
                                        </p>
                                        <Badge
                                            variant="outline"
                                            className="shrink-0"
                                        >
                                            {row.realisasi_count}/
                                            {row.rencana_count} ·{' '}
                                            {row.performance}%
                                        </Badge>
                                    </div>
                                    <div className="grid grid-cols-7 gap-1">
                                        {days.map((day) => {
                                            const code = rows.find(
                                                (r) => r.regu === row.regu,
                                            )?.rencana[String(day)];
                                            const done =
                                                row.realisasi.includes(day);

                                            return (
                                                <button
                                                    key={day}
                                                    type="button"
                                                    disabled={!can_write}
                                                    onClick={() =>
                                                        code
                                                            ? toggleDone(
                                                                  row.regu,
                                                                  day,
                                                              )
                                                            : setPlan(
                                                                  row.regu,
                                                                  day,
                                                                  nextPlan(
                                                                      row,
                                                                      day,
                                                                  ),
                                                              )
                                                    }
                                                    className={cn(
                                                        'flex h-11 flex-col items-center justify-center rounded-md border text-[10px] leading-none',
                                                        day === todayDay
                                                            ? 'border-primary'
                                                            : 'border-border',
                                                        done
                                                            ? 'bg-emerald-500/20 text-emerald-800 dark:text-emerald-200'
                                                            : code
                                                              ? CODE_TONE[code]
                                                              : 'text-muted-foreground',
                                                    )}
                                                >
                                                    <span>{day}</span>
                                                    <span className="mt-0.5 text-[12px] font-bold">
                                                        {done
                                                            ? '✓'
                                                            : (code ?? '·')}
                                                    </span>
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="excel-sheet w-full border-collapse text-xs">
                                <thead>
                                    <tr>
                                        <th
                                            rowSpan={2}
                                            className={cn(
                                                thBase,
                                                'sticky left-0 z-10 min-w-44 text-left whitespace-normal',
                                            )}
                                        >
                                            Pelaksana
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={cn(thBase, 'min-w-20')}
                                        >
                                            Rencana / Realisasi
                                        </th>
                                        <th
                                            colSpan={days.length}
                                            className={thBase}
                                        >
                                            Bulan {monthName}
                                        </th>
                                        <th rowSpan={2} className={thBase}>
                                            Rencana
                                        </th>
                                        <th rowSpan={2} className={thBase}>
                                            Realisasi
                                        </th>
                                        <th rowSpan={2} className={thBase}>
                                            A. Kinerja
                                        </th>
                                    </tr>
                                    <tr>
                                        {days.map((day) => (
                                            <th
                                                key={day}
                                                className={cn(
                                                    thBase,
                                                    'min-w-7 px-0.5',
                                                    day === todayDay &&
                                                        'bg-[#c2560a] ring-1 ring-yellow-200 ring-inset',
                                                )}
                                            >
                                                {day}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((row) => (
                                        <Fragment key={row.regu}>
                                            <tr className="hover:bg-muted/10">
                                                <td
                                                    rowSpan={2}
                                                    className="sticky left-0 z-10 border border-black bg-card px-2 py-1.5 font-semibold"
                                                >
                                                    {row.pelaksana}
                                                </td>
                                                <td className="border border-black bg-muted/40 px-2 text-center text-[10.5px] font-bold">
                                                    RENCANA
                                                </td>
                                                {days.map((day) => {
                                                    const code =
                                                        row.rencana[
                                                            String(day)
                                                        ];

                                                    return (
                                                        <td
                                                            key={day}
                                                            className={cn(
                                                                cellBase,
                                                                code &&
                                                                    CODE_TONE[
                                                                        code
                                                                    ],
                                                                can_write &&
                                                                    'cursor-pointer hover:ring-2 hover:ring-primary/40 hover:ring-inset',
                                                            )}
                                                            {...dragCell<
                                                                ShiftCode | ''
                                                            >({
                                                                value:
                                                                    code ?? '',
                                                                next: nextPlan(
                                                                    row,
                                                                    day,
                                                                ),
                                                                group: 'rencana',
                                                                apply: (next) =>
                                                                    setPlan(
                                                                        row.regu,
                                                                        day,
                                                                        next,
                                                                    ),
                                                            })}
                                                            title={
                                                                code
                                                                    ? `Shift ${options.shift_labels[code]}`
                                                                    : undefined
                                                            }
                                                        >
                                                            {code ?? ''}
                                                        </td>
                                                    );
                                                })}
                                                <td
                                                    rowSpan={2}
                                                    className="border border-black text-center font-semibold"
                                                >
                                                    {row.rencana_count}
                                                </td>
                                                <td
                                                    rowSpan={2}
                                                    className="border border-black text-center font-semibold"
                                                >
                                                    {row.realisasi_count}
                                                </td>
                                                <td
                                                    rowSpan={2}
                                                    className="border border-black text-center font-semibold"
                                                >
                                                    {row.performance}%
                                                </td>
                                            </tr>
                                            <tr className="hover:bg-muted/10">
                                                <td className="border border-black bg-muted/40 px-2 text-center text-[10.5px] font-bold">
                                                    REALISASI
                                                </td>
                                                {days.map((day) => {
                                                    const done =
                                                        row.realisasi.includes(
                                                            day,
                                                        );
                                                    const fromInput =
                                                        row.realisasi_input.includes(
                                                            day,
                                                        );

                                                    return (
                                                        <td
                                                            key={day}
                                                            className={cn(
                                                                cellBase,
                                                                done &&
                                                                    'bg-emerald-500/20 text-emerald-700 dark:text-emerald-300',
                                                                can_write &&
                                                                    !fromInput &&
                                                                    'cursor-pointer hover:ring-2 hover:ring-primary/40 hover:ring-inset',
                                                            )}
                                                            {...dragCell({
                                                                value: done,
                                                                next: !done,
                                                                group: 'realisasi',
                                                                locked: fromInput,
                                                                apply: () =>
                                                                    toggleDone(
                                                                        row.regu,
                                                                        day,
                                                                    ),
                                                            })}
                                                            title={
                                                                fromInput
                                                                    ? 'Dari input Patrol Check Mesin'
                                                                    : done
                                                                      ? 'Ditandai manual'
                                                                      : undefined
                                                            }
                                                        >
                                                            {done ? '✓' : ''}
                                                        </td>
                                                    );
                                                })}
                                            </tr>
                                        </Fragment>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

JadwalPatrolCheckPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Jadwal Operasi', href: jadwal.index() },
        { title: 'Jadwal Patrol Check', href: patrol.index() },
    ],
};
