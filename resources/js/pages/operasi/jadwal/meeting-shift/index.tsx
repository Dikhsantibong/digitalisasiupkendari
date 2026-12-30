import { Head, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCheck,
    Download,
    FileSpreadsheet,
    Plus,
    Printer,
    RotateCcw,
    Save,
    Trash2,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { MobileDayValuesForm } from '@/components/mobile/day-values-form';
import {
    monthTimelineDays,
    TimelineField,
} from '@/components/mobile/timeline-form';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { AutoWrapCellInput } from '@/components/ui/auto-wrap-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useDragCells } from '@/hooks/use-drag-cells';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import type { StyleSpec } from '@/lib/jadwal-excel';
import {
    buildDocumentHeader,
    createSheet,
    downloadWorkbook,
    paintSheet,
    setColWidths,
    SPECS,
    XLSX_COLORS,
} from '@/lib/jadwal-excel';
import { DONE_MARK } from '@/lib/jadwal-mark';
import { dashboard } from '@/routes';
import jadwal from '@/routes/operasi/jadwal';
import meeting from '@/routes/operasi/jadwal/meeting-shift';
import type { IdName } from '@/types';

type RowType = 'mark' | 'shift';
type ServerRow = {
    id: number | null;
    label: string;
    row_type: RowType;
    days: Record<string, string>;
    days_manual?: Record<string, string>;
    realisasi_input?: number[];
    target: number;
};
type Row = ServerRow & {
    _key: number;
    days_manual: Record<string, string>;
    realisasi_input: number[];
};

type Props = {
    unit: { id: number; name: string };
    filters: { unit_id: number; month: number; year: number };
    options: { units: IdName[]; years: number[] };
    days_in_month: number;
    rows: ServerRow[];
    can_write: boolean;
};

const PRINT_CSS = `@media print { @page { size:A4 landscape; margin:6mm; } body *{visibility:hidden!important;} .print-container,.print-container *{visibility:visible!important;} .print-container{position:absolute!important;left:0!important;top:0!important;width:100%!important;} .no-print{display:none!important;} .p-table th,.p-table td{border:1px solid #000!important;font-size:7px!important;} .p-th{background:#ea7315!important;color:#fff!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;} .p-done{background:#cbd5e1!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;} }`;

const hydrate = (rows: ServerRow[]): Row[] =>
    rows.map((r, i) => ({
        ...r,
        _key: i,
        days: { ...r.days },
        days_manual: { ...(r.days_manual ?? r.days) },
        realisasi_input: r.realisasi_input ?? [],
    }));

export default function MeetingShiftPage({
    unit,
    filters,
    options,
    days_in_month,
    rows: initial,
    can_write,
}: Props) {
    const [rows, setRows] = useState<Row[]>(() => hydrate(initial));
    const compact = useCompactLayout();
    const [mobileEditing, setMobileEditing] = useState(false);
    const timelineDays = useMemo(
        () => monthTimelineDays(filters.year, filters.month, days_in_month),
        [filters.year, filters.month, days_in_month],
    );
    const [nextKey, setNextKey] = useState(initial.length);
    const [dirty, setDirty] = useState(false);
    const dragCell = useDragCells(can_write);
    const [saving, setSaving] = useState(false);
    const [isAddOpen, setIsAddOpen] = useState(false);
    const [form, setForm] = useState<{
        label: string;
        row_type: RowType;
        target: number;
    }>({ label: '', row_type: 'mark', target: 0 });

    const sig = `${filters.unit_id}-${filters.month}-${filters.year}`;
    const [last, setLast] = useState(sig);
    const [lastInitial, setLastInitial] = useState(initial);

    if (last !== sig || lastInitial !== initial) {
        setLast(sig);
        setLastInitial(initial);
        setRows(hydrate(initial));
        setNextKey(initial.length);
        setDirty(false);
    }

    const monthName = useMemo(
        () => OPERASI_MONTHS[filters.month - 1] ?? '',
        [filters.month],
    );
    const days = useMemo(
        () => Array.from({ length: days_in_month }, (_, i) => i + 1),
        [days_in_month],
    );

    const visit = (p: Partial<Props['filters']>) =>
        router.get(
            meeting.index().url,
            { ...filters, ...p },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const setDay = (key: number, day: number, v: string) => {
        setRows((p) =>
            p.map((r) => {
                if (r._key !== key) {
                    return r;
                }

                if (r.row_type === 'mark' && r.realisasi_input.includes(day)) {
                    return r;
                }

                const manual = { ...r.days_manual };

                if (v.trim() === '') {
                    delete manual[String(day)];
                } else {
                    manual[String(day)] = v;
                }

                const merged = { ...manual };

                if (r.row_type === 'mark') {
                    r.realisasi_input.forEach((d) => {
                        merged[String(d)] = merged[String(d)] || '1';
                    });
                }

                return { ...r, days_manual: manual, days: merged };
            }),
        );
        setDirty(true);
    };
    const toggleMark = (key: number, day: number) => {
        if (!can_write) {
            return;
        }

        setRows((p) =>
            p.map((r) => {
                if (r._key !== key || r.realisasi_input.includes(day)) {
                    return r;
                }

                const manual = { ...r.days_manual };

                if (manual[String(day)]) {
                    delete manual[String(day)];
                } else {
                    manual[String(day)] = '1';
                }

                const merged = { ...manual };
                r.realisasi_input.forEach((d) => {
                    merged[String(d)] = merged[String(d)] || '1';
                });

                return { ...r, days_manual: manual, days: merged };
            }),
        );
        setDirty(true);
    };
    const setMeta = (key: number, f: 'label' | 'target', v: string) => {
        setRows((p) =>
            p.map((r) =>
                r._key === key
                    ? {
                          ...r,
                          [f]:
                              f === 'target'
                                  ? Math.max(0, parseInt(v, 10) || 0)
                                  : v,
                      }
                    : r,
            ),
        );
        setDirty(true);
    };
    const addRow = () => {
        setRows((p) => [
            ...p,
            {
                _key: nextKey,
                id: null,
                label: form.label || 'Kegiatan',
                row_type: form.row_type,
                days: {},
                days_manual: {},
                realisasi_input: [],
                target: Number(form.target) || 0,
            },
        ]);
        setNextKey((k) => k + 1);
        setDirty(true);
        setIsAddOpen(false);
        setForm({ label: '', row_type: 'mark', target: 0 });
    };
    const remove = (key: number) => {
        setRows((p) => p.filter((r) => r._key !== key));
        setDirty(true);
    };
    const markAll = () => {
        if (!can_write) {
            return;
        }

        setRows((p) =>
            p.map((r) => {
                if (r.row_type !== 'mark') {
                    return r;
                }

                const manual = Object.fromEntries(
                    days.map((d) => [String(d), '1']),
                );

                return { ...r, days_manual: manual, days: manual };
            }),
        );
        setDirty(true);
    };
    const reset = () => {
        setRows(hydrate(initial));
        setDirty(false);
    };
    const realisasiOf = (r: Row) =>
        Object.values(r.days).filter((v) => String(v).trim() !== '').length;
    const save = () => {
        if (!can_write) {
            return;
        }

        setSaving(true);
        router.post(
            meeting.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                rows: rows.map((r) => ({
                    id: r.id,
                    label: r.label,
                    row_type: r.row_type,
                    days: r.days_manual,
                    target: r.target,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => setDirty(false),
                onFinish: () => setSaving(false),
            },
        );
    };

    const handleExcel = async () => {
        const H: (string | number)[][] = [[], [], [], []];
        H.push([
            'HARI / TANGGAL',
            ...days.map(String),
            'RENCANA',
            'TARGET',
            'REALISASI',
            'A. KINERJA',
        ]);
        rows.forEach((r) => {
            const isShift = r.row_type === 'shift';
            const re = realisasiOf(r);
            const kin = r.target > 0 ? Math.round((re / r.target) * 100) : 0;
            H.push([
                r.label,
                ...days.map((d) => {
                    const v = r.days[String(d)] ?? '';

                    return isShift ? v : v !== '' ? 1 : '';
                }),
                isShift ? '' : r.target,
                isShift ? '' : r.target,
                isShift ? '' : re,
                isShift ? '' : `${kin}%`,
            ]);
        });
        const { workbook, worksheet: ws } = createSheet('Meeting_Shift', H);
        const dayStart = 1;
        const dayEnd = days.length;
        const totalCols = 1 + days.length + 4;
        const done: StyleSpec = {
            fill: XLSX_COLORS.slate,
            bold: true,
            align: 'center',
            valign: 'center',
            border: true,
        };
        paintSheet(ws, H.length, totalCols, (r, c) => {
            if (r < 4) {
                return null;
            }

            if (r === 4) {
                return SPECS.headerOrange;
            }

            if (c === 0) {
                return SPECS.cellLeft;
            }

            if (c >= dayStart && c <= dayEnd) {
                return H[r]?.[c] === 1 ? done : SPECS.cell;
            }

            return { ...SPECS.cell, bold: true };
        });
        const colWidths = [30, ...Array(days.length).fill(3.2), 9, 8, 9, 11];
        setColWidths(ws, colWidths);
        await buildDocumentHeader(
            { workbook, worksheet: ws },
            {
                totalCols,
                colWidths,
                titleLines: [
                    'JASA PENDUKUNG TEKNIS 11 & 6 SITE - KIT',
                    `LAPORAN PROJECT — ${unit.name.toUpperCase()}`,
                    'JADWAL MEETING SHIFT PEMBANGKIT',
                ],
                barTitle: `JADWAL MEETING SHIFT PEMBANGKIT — ${monthName.toUpperCase()} ${filters.year}`,
            },
        );
        await downloadWorkbook(
            workbook,
            `Jadwal_Meeting_Shift_${unit.name.replace(/\s+/g, '_')}_${filters.month}_${filters.year}.xlsx`,
        );
    };

    const th =
        'p-th border border-black bg-[#ea7315] p-1 text-center text-[10px] font-bold text-white';

    return (
        <>
            <Head title={`Jadwal Meeting Shift — ${unit.name}`} />
            <style>{PRINT_CSS}</style>
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="no-print flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex items-center gap-3">
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() => router.get(jadwal.index().url)}
                        >
                            <ArrowLeft className="size-4" />
                        </Button>
                        <div>
                            <div className="flex items-center gap-2">
                                <h1 className="text-xl font-bold text-foreground">
                                    Jadwal Meeting Shift Pembangkit
                                </h1>
                                <Badge
                                    variant="outline"
                                    className="border-primary/30 bg-primary/10 text-primary"
                                >
                                    {unit.name}
                                </Badge>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Klik atau geser pada sel baris kegiatan untuk
                                memberi ✓; baris shift diisi huruf (A/B/C/D).
                                Realisasi &amp; kinerja otomatis.
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {dirty && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={reset}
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
                                    onClick={markAll}
                                    className="gap-1.5 text-xs"
                                >
                                    <CheckCheck className="size-3.5 text-primary" />
                                    Tandai Semua Hari
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setIsAddOpen(true)}
                                    className="gap-1.5 text-xs"
                                >
                                    <Plus className="size-3.5" />
                                    Tambah
                                </Button>
                                <Button
                                    size="sm"
                                    onClick={save}
                                    disabled={saving || !dirty}
                                    className="gap-1.5 text-xs"
                                >
                                    <Save className="size-3.5" />
                                    {saving ? 'Menyimpan…' : 'Simpan'}
                                </Button>
                            </>
                        )}
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={handleExcel}
                            className="gap-1.5 text-xs"
                        >
                            <FileSpreadsheet className="size-3.5 text-emerald-600" />
                            Excel
                        </Button>
                        <a
                            href={`${meeting.pdf().url}?unit_id=${filters.unit_id}&month=${filters.month}&year=${filters.year}`}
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
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => window.print()}
                            className="gap-1.5 text-xs"
                        >
                            <Printer className="size-3.5" />
                            Cetak
                        </Button>
                    </div>
                </div>

                <div className="no-print flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3 shadow-xs">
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
                                    JADWAL MEETING SHIFT PEMBANGKIT —{' '}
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
                        <div className="p-3">
                            <MobileDayValuesForm<Row>
                                days={timelineDays}
                                rows={rows}
                                rowKey={(row) => row._key}
                                title={(row) => row.label || 'Kegiatan'}
                                fields={[
                                    {
                                        key: 'v',
                                        label: 'Realisasi',
                                        options: ['1'],
                                        labels: { '1': '✓ Terlaksana' },
                                        tone: () =>
                                            'border-slate-500 bg-slate-300 text-black',
                                    },
                                ]}
                                fieldsOf={(row) =>
                                    row.row_type === 'shift'
                                        ? [
                                              {
                                                  key: 'v',
                                                  label: 'Kode shift tanggal ini',
                                              },
                                          ]
                                        : [
                                              {
                                                  key: 'v',
                                                  label: 'Realisasi',
                                                  options: ['1'],
                                                  labels: {
                                                      '1': '✓ Terlaksana',
                                                  },
                                                  tone: () =>
                                                      'border-slate-500 bg-slate-300 text-black',
                                              },
                                          ]
                                }
                                value={(row, _field, day) =>
                                    row.days[String(day)] ?? ''
                                }
                                onChange={(row, _field, day, value) =>
                                    setDay(row._key, day, value.toUpperCase())
                                }
                                details={(row) => (
                                    <>
                                        <TimelineField
                                            label="Hari / Tanggal (uraian)"
                                            value={row.label}
                                            onChange={(v) =>
                                                setMeta(row._key, 'label', v)
                                            }
                                            readOnly={!can_write}
                                        />
                                        {row.row_type !== 'shift' && (
                                            <TimelineField
                                                label="Target"
                                                type="number"
                                                value={row.target}
                                                onChange={(v) =>
                                                    setMeta(
                                                        row._key,
                                                        'target',
                                                        v,
                                                    )
                                                }
                                                readOnly={!can_write}
                                            />
                                        )}
                                        {can_write && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() => remove(row._key)}
                                                className="gap-1.5 text-destructive"
                                            >
                                                <Trash2 className="size-3.5" />
                                                Hapus baris
                                            </Button>
                                        )}
                                    </>
                                )}
                                summary={(row) =>
                                    row.row_type === 'shift'
                                        ? 'Jadwal shift'
                                        : `Realisasi ${realisasiOf(row)} / target ${row.target} · Kinerja ${row.target > 0 ? Math.round((realisasiOf(row) / row.target) * 100) : 0}%`
                                }
                                readOnly={!can_write}
                                editing={mobileEditing}
                                onEditingChange={setMobileEditing}
                                empty="Belum ada baris meeting."
                            />
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="excel-sheet p-table w-full border-collapse text-xs">
                                <thead>
                                    <tr>
                                        <th
                                            rowSpan={2}
                                            className={`${th} min-w-56 text-left whitespace-normal`}
                                        >
                                            Hari / Tanggal
                                        </th>
                                        <th
                                            colSpan={days.length}
                                            className={th}
                                        >
                                            Bulan {monthName}
                                        </th>
                                        <th rowSpan={2} className={th}>
                                            Rencana
                                        </th>
                                        <th rowSpan={2} className={th}>
                                            Target
                                        </th>
                                        <th rowSpan={2} className={th}>
                                            Realisasi
                                        </th>
                                        <th rowSpan={2} className={th}>
                                            A. Kinerja
                                        </th>
                                        {can_write && (
                                            <th
                                                rowSpan={2}
                                                className={`${th} no-print`}
                                            >
                                                Aksi
                                            </th>
                                        )}
                                    </tr>
                                    <tr>
                                        {days.map((d) => (
                                            <th key={d} className={`${th} w-6`}>
                                                {d}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((r) => {
                                        const isShift = r.row_type === 'shift';
                                        const re = realisasiOf(r);
                                        const kin =
                                            r.target > 0
                                                ? Math.round(
                                                      (re / r.target) * 100,
                                                  )
                                                : 0;

                                        return (
                                            <tr
                                                key={r._key}
                                                className="hover:bg-muted/10"
                                            >
                                                <td
                                                    rowSpan={2}
                                                    className="min-w-56 border border-black p-1 text-left align-middle whitespace-normal"
                                                >
                                                    <AutoWrapCellInput
                                                        value={r.label}
                                                        onChange={(val) =>
                                                            setMeta(
                                                                r._key,
                                                                'label',
                                                                val,
                                                            )
                                                        }
                                                        readOnly={!can_write}
                                                    />
                                                </td>
                                                {days.map((d) => {
                                                    const val =
                                                        r.days[String(d)] ?? '';

                                                    if (isShift) {
                                                        return (
                                                            <td
                                                                key={d}
                                                                className="border border-black p-0 text-center"
                                                            >
                                                                {can_write ? (
                                                                    <input
                                                                        maxLength={
                                                                            2
                                                                        }
                                                                        value={
                                                                            val
                                                                        }
                                                                        onChange={(
                                                                            e,
                                                                        ) =>
                                                                            setDay(
                                                                                r._key,
                                                                                d,
                                                                                e.target.value.toUpperCase(),
                                                                            )
                                                                        }
                                                                        className="h-6 w-7 bg-transparent text-center text-[10px] font-semibold uppercase focus:bg-background focus:ring-1 focus:ring-primary focus:outline-none"
                                                                    />
                                                                ) : (
                                                                    <span className="text-[10px] font-semibold">
                                                                        {val}
                                                                    </span>
                                                                )}
                                                            </td>
                                                        );
                                                    }

                                                    const fromInput =
                                                        r.realisasi_input.includes(
                                                            d,
                                                        );
                                                    const on = val !== '';

                                                    return (
                                                        <td
                                                            key={d}
                                                            {...dragCell({
                                                                value: on,
                                                                next: !on,
                                                                locked: fromInput,
                                                                apply: () =>
                                                                    toggleMark(
                                                                        r._key,
                                                                        d,
                                                                    ),
                                                            })}
                                                            title={
                                                                fromInput
                                                                    ? 'Otomatis dari Lembar Mutasi Operator'
                                                                    : on
                                                                      ? 'Ditandai manual (klik untuk hapus)'
                                                                      : undefined
                                                            }
                                                            className={`border border-black text-center text-[11px] font-bold select-none ${
                                                                fromInput
                                                                    ? 'p-done bg-emerald-500/20 text-emerald-800 dark:bg-emerald-500/30 dark:text-emerald-200'
                                                                    : on
                                                                      ? 'p-done bg-slate-300 dark:bg-slate-600'
                                                                      : 'hover:bg-muted/40'
                                                            } ${can_write && !fromInput ? 'cursor-pointer' : ''}`}
                                                        >
                                                            {on
                                                                ? DONE_MARK
                                                                : ''}
                                                        </td>
                                                    );
                                                })}
                                                <td className="border border-black p-1 text-center font-bold">
                                                    {isShift ? '' : r.target}
                                                </td>
                                                <td className="border border-black p-0 text-center">
                                                    {isShift ? (
                                                        ''
                                                    ) : can_write ? (
                                                        <input
                                                            type="number"
                                                            min="0"
                                                            value={
                                                                r.target || ''
                                                            }
                                                            onChange={(e) =>
                                                                setMeta(
                                                                    r._key,
                                                                    'target',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="h-7 w-12 bg-transparent text-center text-xs font-bold focus:bg-background focus:ring-1 focus:ring-primary focus:outline-none"
                                                            placeholder="0"
                                                        />
                                                    ) : (
                                                        r.target
                                                    )}
                                                </td>
                                                <td className="border border-black p-1 text-center font-extrabold">
                                                    {isShift ? '' : re}
                                                </td>
                                                <td
                                                    className={`border border-black p-1 text-center font-extrabold ${isShift ? '' : kin >= 100 ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'}`}
                                                >
                                                    {isShift ? '' : `${kin}%`}
                                                </td>
                                                {can_write && (
                                                    <td className="no-print border border-black p-0 text-center">
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            className="size-6 text-muted-foreground hover:text-destructive"
                                                            onClick={() =>
                                                                remove(r._key)
                                                            }
                                                        >
                                                            <Trash2 className="size-3.5" />
                                                        </Button>
                                                    </td>
                                                )}
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>
            </div>

            <Dialog open={isAddOpen} onOpenChange={setIsAddOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Tambah Baris Meeting Shift</DialogTitle>
                    </DialogHeader>
                    <div className="grid gap-3 py-2 text-sm">
                        <div className="grid gap-1.5">
                            <Label>Tipe</Label>
                            <Select
                                value={form.row_type}
                                onValueChange={(value) =>
                                    setForm((f) => ({
                                        ...f,
                                        row_type: value as RowType,
                                    }))
                                }
                            >
                                <SelectTrigger className="h-9 w-full text-sm">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="mark">
                                        Kegiatan (klik isi ✓)
                                    </SelectItem>
                                    <SelectItem value="shift">
                                        Jadwal shift (huruf)
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-1.5">
                            <Label>Uraian</Label>
                            <Input
                                value={form.label}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        label: e.target.value,
                                    }))
                                }
                                placeholder="mis. Serah Terima Tugas (PAGI)"
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label>Target</Label>
                            <Input
                                type="number"
                                min="0"
                                value={form.target}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        target: Number(e.target.value),
                                    }))
                                }
                            />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setIsAddOpen(false)}
                        >
                            Batal
                        </Button>
                        <Button onClick={addRow}>Tambahkan</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

MeetingShiftPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Jadwal Operasi', href: jadwal.index() },
        { title: 'Jadwal Meeting Shift', href: meeting.index() },
    ],
};
