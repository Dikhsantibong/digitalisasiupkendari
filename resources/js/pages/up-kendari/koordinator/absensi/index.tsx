import { Head, router } from '@inertiajs/react';
import { FileSpreadsheet, FileText } from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import { ExportActions, PhoneExportActions } from '@/components/export-actions';
import { MobileRecordList } from '@/components/mobile/record-list';
import { PercentPill } from '@/components/monitoring/shared';
import { OPERASI_MONTHS } from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import {
    KoordinatorFilterCard,
    matchesSearch,
    PeriodFilter,
    PhoneUnitSection,
    SearchFilter,
    UnitFilter,
} from '@/components/up-kendari/koordinator-parts';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { downloadAbsensiWorkbook } from '@/lib/operator-absensi-excel';
import { attendanceRecap, STATUS_META } from '@/lib/operator-attendance';
import type {
    AttendanceRecap,
    AttendanceStatus,
    Presence,
} from '@/lib/operator-attendance';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import absensi from '@/routes/up-kendari/koordinator/absensi';
import type { IdName } from '@/types';

type Counts = {
    jadwal_kerja: number;
    hadir: number;
    terlambat: number;
    tidak_hadir: number;
    sakit: number;
    izin: number;
    cuti: number;
    alpha: number;
    percent: number | null;
};

type Totals = Counts & { pegawai: number };

type EmployeeRow = Counts & {
    id: number;
    name: string;
    nip: string | null;
    position: string | null;
    regu: string | null;
    group_label: string;
};

type Day = {
    day: number;
    name: string;
    is_weekend: boolean;
    is_holiday: boolean;
    holiday: string | null;
};

type SheetEmployee = {
    id: number;
    name: string;
    nip: string | null;
    position: string | null;
    regu: string | null;
    is_shift_leader: boolean;
    cells: Record<string, string>;
    notes?: Record<string, string>;
    presence: Record<string, Presence>;
};

type SheetSection = {
    key: string;
    label: string;
    employees: SheetEmployee[];
};

type UnitSheet = {
    unit: IdName;
    sections: SheetSection[];
};

type Code = {
    code: string;
    label: string;
    type: string;
    hitung_hadir: boolean;
    jam_mulai: string | null;
    jam_selesai: string | null;
};

type Filters = { unit_id: number | 'all'; month: number; year: number };

type Props = {
    filters: Filters;
    options: { units: IdName[]; years: number[] };
    groups: { unit: IdName; totals: Totals; employees: EmployeeRow[] }[];
    totals: Totals;
    days: Day[];
    codes: Code[];
    today: string;
    sheets: UnitSheet[];
};

/** Cell colours follow the Operator Jadwal Shift sheet. */
const CODE_STYLE: Record<string, string> = {
    P: 'bg-white text-slate-900',
    S: 'bg-sky-500 text-white',
    M: 'bg-slate-400 text-white',
    OFF: 'bg-red-600 text-white',
    C: 'bg-black text-white',
    SKT: 'bg-cyan-300 text-cyan-950',
    I: 'bg-sky-200 text-sky-950',
    A: 'bg-neutral-700 text-white',
};

/** Recap columns, in the order of the Operator Jadwal Shift sheet. */
const RECAP = [
    { code: 'P', label: 'Pagi' },
    { code: 'S', label: 'Sore' },
    { code: 'M', label: 'Malam' },
    { code: 'OFF', label: 'Off' },
    { code: 'SKT', label: 'Sakit' },
    { code: 'I', label: 'Izin' },
    { code: 'A', label: 'Alpha' },
    { code: 'C', label: 'Cuti' },
];

const cellStyle = (code: string | undefined) =>
    code ? (CODE_STYLE[code] ?? 'bg-muted text-foreground') : '';

const dayHeaderClass = (d: Day) =>
    d.is_holiday
        ? 'bg-red-600 text-white'
        : d.is_weekend
          ? 'bg-amber-300 text-amber-950'
          : 'bg-card text-foreground';

function StatusMark({ status }: { status: AttendanceStatus }) {
    return (
        <span
            className={cn(
                'pointer-events-none absolute top-0 right-0 flex size-3 items-center justify-center rounded-bl-sm text-[7.5px] leading-none font-bold',
                STATUS_META[status].className,
            )}
        >
            {STATUS_META[status].mark}
        </span>
    );
}

function cellTitle(
    code: string | undefined,
    status: AttendanceStatus | undefined,
    presence: Presence | undefined,
    note?: string,
): string {
    const parts = [code ? `Jadwal: ${code}` : 'Tidak dijadwalkan'];
    if (note) parts.push(note);
    if (status) parts.push(STATUS_META[status].label);
    if (presence) {
        parts.push(
            `Masuk ${presence.in}${presence.out ? ` · Pulang ${presence.out}` : ' · belum pulang'}${presence.late ? ` · terlambat ${presence.late} mnt` : ''}`,
        );
        if (presence.note) parts.push(`Catatan: ${presence.note}`);
    }
    return parts.join('\n');
}

function kelompok(employee: EmployeeRow): string {
    return employee.regu ? `Regu ${employee.regu}` : employee.group_label;
}

export default function KoordinatorAbsensi({
    filters,
    options,
    groups,
    totals,
    days,
    codes,
    today,
    sheets,
}: Props) {
    const compact = useCompactLayout();
    const [search, setSearch] = useState('');
    const [exportingUnit, setExportingUnit] = useState<number | null>(null);
    const period = `${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`;
    const pdfUrl = absensi.pdf({ query: filters }).url;

    const codeMap = useMemo(
        () => new Map(codes.map((c) => [c.code, c])),
        [codes],
    );
    const recapCodes = useMemo(
        () => RECAP.filter((r) => codeMap.has(r.code)),
        [codeMap],
    );
    const shiftCodes = useMemo(
        () => codes.filter((c) => c.type === 'shift' && c.jam_mulai),
        [codes],
    );
    const holidays = useMemo(() => days.filter((d) => d.is_holiday), [days]);
    const dayNumbers = useMemo(() => days.map((d) => d.day), [days]);
    const totalsByUnit = useMemo(
        () => new Map(groups.map((g) => [g.unit.id, g.totals])),
        [groups],
    );

    const shownGroups = useMemo(
        () =>
            groups
                .map((group) => ({
                    ...group,
                    employees: group.employees.filter((employee) =>
                        matchesSearch(search, employee),
                    ),
                }))
                .filter(
                    (group) =>
                        search.trim() === '' || group.employees.length > 0,
                ),
        [groups, search],
    );

    const shownSheets = useMemo(
        () =>
            sheets
                .map((sheet) => {
                    const filteredSections = sheet.sections.map((section) => ({
                        ...section,
                        employees: section.employees.filter((emp) =>
                            matchesSearch(search, emp),
                        ),
                    }));
                    const empCount = filteredSections.reduce(
                        (sum, s) => sum + s.employees.length,
                        0,
                    );
                    return {
                        ...sheet,
                        sections: filteredSections,
                        empCount,
                    };
                })
                .filter(
                    (sheet) => search.trim() === '' || sheet.empCount > 0,
                ),
        [sheets, search],
    );

    const visit = (patch: Partial<Filters>) =>
        router.get(
            absensi.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const dailyUrl = (unit: IdName) =>
        absensi.harian({
            query: {
                unit_id: unit.id,
                month: filters.month,
                year: filters.year,
            },
        }).url;

    const exportUnitExcel = async (sheet: UnitSheet) => {
        const exportName =
            `Jadwal_Shift_${sheet.unit.name}_${filters.year}_${String(filters.month).padStart(2, '0')}`.replace(
                /\s+/g,
                '_',
            );
        setExportingUnit(sheet.unit.id);
        try {
            await downloadAbsensiWorkbook(
                {
                    unit: sheet.unit.name,
                    periodLabel: period,
                    year: filters.year,
                    month: filters.month,
                    today,
                    days,
                    sections: sheet.sections,
                    codes,
                },
                `${exportName}.xlsx`,
            );
        } finally {
            setExportingUnit(null);
        }
    };

    const filterFields = (
        <>
            <UnitFilter
                units={options.units}
                value={filters.unit_id}
                onChange={(unit_id) => visit({ unit_id })}
            />
            <PeriodFilter
                month={filters.month}
                year={filters.year}
                years={options.years}
                onChange={visit}
            />
            <SearchFilter value={search} onChange={setSearch} />
        </>
    );

    return (
        <>
            <Head title="Absensi Tenaga Kerja" />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Absensi Tenaga Kerja"
                    description={`Lembar Jadwal Shift & rekap kehadiran ${period} (hanya baca). ${totals.pegawai} orang, kehadiran ${totals.percent === null ? 'belum terhitung' : `${totals.percent}%`}.`}
                    actions={
                        compact ? (
                            <PhoneExportActions
                                pdfUrl={pdfUrl}
                                name="Absensi Tenaga Kerja"
                            />
                        ) : undefined
                    }
                />

                <KoordinatorFilterCard>
                    {filterFields}
                    {!compact && (
                        <ExportActions
                            pdfUrl={pdfUrl}
                            name="Absensi Tenaga Kerja"
                        />
                    )}
                </KoordinatorFilterCard>

                {(compact ? shownGroups.length === 0 : shownSheets.length === 0) && (
                    <p className="rounded-md border border-dashed border-border p-6 text-center text-[13px] text-muted-foreground">
                        Tidak ada pegawai yang cocok dengan “{search}”.
                    </p>
                )}

                {compact ? (
                    shownGroups.map((group) => (
                        <PhoneUnitSection
                            key={group.unit.id}
                            name={group.unit.name}
                            detail={`${group.totals.pegawai} orang, tidak hadir ${group.totals.tidak_hadir}`}
                            badge={<PercentPill percent={group.totals.percent} />}
                            forceOpen={
                                groups.length === 1 || search.trim() !== ''
                            }
                        >
                            <a
                                href={dailyUrl(group.unit)}
                                target="_blank"
                                rel="noreferrer"
                                className="flex items-center gap-1.5 px-1 text-[13px] font-medium text-primary"
                            >
                                <FileText className="size-4" /> Absensi harian
                                (PDF)
                            </a>
                            <MobileRecordList
                                records={group.employees.map((employee) => ({
                                    key: employee.id,
                                    title: employee.name,
                                    badge: (
                                        <PercentPill
                                            percent={employee.percent}
                                        />
                                    ),
                                    meta: [
                                        ['Jabatan', employee.position],
                                        [
                                            'Kelompok',
                                            kelompok(employee) || null,
                                        ],
                                        [
                                            'Hadir',
                                            `${employee.hadir} dari ${employee.jadwal_kerja}`,
                                        ],
                                        ['Tidak hadir', employee.tidak_hadir],
                                        ['Terlambat', employee.terlambat],
                                        [
                                            'Sakit, izin, cuti, alpha',
                                            `${employee.sakit}, ${employee.izin}, ${employee.cuti}, ${employee.alpha}`,
                                        ],
                                    ],
                                }))}
                                empty={
                                    <p className="px-1 text-[13px] text-muted-foreground">
                                        Belum ada pegawai pada jadwal unit ini.
                                    </p>
                                }
                            />
                        </PhoneUnitSection>
                    ))
                ) : (
                    <>
                        {shownSheets.map((sheet) => {
                            const unitTotals = totalsByUnit.get(sheet.unit.id);
                            return (
                                <UnitJadwalSheet
                                    key={sheet.unit.id}
                                    sheet={sheet}
                                    period={period}
                                    days={days}
                                    dayNumbers={dayNumbers}
                                    recapCodes={recapCodes}
                                    codeMap={codeMap}
                                    year={filters.year}
                                    month={filters.month}
                                    today={today}
                                    percent={unitTotals?.percent ?? null}
                                    dailyUrl={dailyUrl(sheet.unit)}
                                    exporting={exportingUnit === sheet.unit.id}
                                    onExportExcel={() =>
                                        void exportUnitExcel(sheet)
                                    }
                                />
                            );
                        })}

                        {shownSheets.length > 0 && (
                            <div className="grid gap-3 text-[11.5px] md:grid-cols-3">
                                <div className="flex flex-col gap-1.5 rounded-lg border border-border bg-card p-3">
                                    <p className="font-semibold text-foreground">
                                        Keterangan Kode
                                    </p>
                                    <div className="grid grid-cols-2 gap-1">
                                        {codes.map((c) => (
                                            <span
                                                key={c.code}
                                                className="inline-flex items-center gap-1.5"
                                            >
                                                <span
                                                    className={cn(
                                                        'inline-flex h-4.5 min-w-7 items-center justify-center rounded border border-border px-1 text-[9.5px] font-bold',
                                                        cellStyle(c.code),
                                                    )}
                                                >
                                                    {c.code}
                                                </span>
                                                {c.label}
                                            </span>
                                        ))}
                                    </div>
                                    <div className="mt-1 flex flex-wrap gap-3">
                                        <span className="inline-flex items-center gap-1.5">
                                            <span className="size-3 rounded-sm bg-amber-300" />{' '}
                                            Sabtu–Minggu
                                        </span>
                                        <span className="inline-flex items-center gap-1.5">
                                            <span className="size-3 rounded-sm bg-red-600" />{' '}
                                            Libur nasional
                                        </span>
                                    </div>
                                    <p className="mt-1.5 font-semibold text-foreground">
                                        Kehadiran (dari absen masuk akun)
                                    </p>
                                    <div className="grid grid-cols-2 gap-1">
                                        {(
                                            Object.keys(
                                                STATUS_META,
                                            ) as AttendanceStatus[]
                                        ).map((key) => (
                                            <span
                                                key={key}
                                                className="inline-flex items-center gap-1.5"
                                            >
                                                <span
                                                    className={cn(
                                                        'inline-flex size-4 items-center justify-center rounded-full text-[9px] leading-none font-bold',
                                                        STATUS_META[key]
                                                            .className,
                                                    )}
                                                >
                                                    {STATUS_META[key].mark}
                                                </span>
                                                {STATUS_META[key].label}
                                            </span>
                                        ))}
                                    </div>
                                    <p className="text-[10.5px] text-muted-foreground">
                                        % Hadir = jadwal kerja (P/S/M) yang
                                        diabsen ÷ jadwal kerja yang sudah lewat.
                                    </p>
                                </div>
                                <div className="flex flex-col gap-1 rounded-lg border border-border bg-card p-3">
                                    <p className="font-semibold text-foreground">
                                        Jam Kerja
                                    </p>
                                    <p className="text-muted-foreground">
                                        Shift:
                                    </p>
                                    {shiftCodes.map((c) => (
                                        <p key={c.code}>
                                            {c.label}: {c.jam_mulai?.slice(0, 5)}{' '}
                                            – {c.jam_selesai?.slice(0, 5)} WITA
                                        </p>
                                    ))}
                                    <p className="mt-1 text-muted-foreground">
                                        Non Shift:
                                    </p>
                                    <p>Senin–Kamis: 08.00 – 16.30 WITA</p>
                                    <p>Jumat: 07.30 – 16.30 WITA</p>
                                </div>
                                <div className="flex flex-col gap-1 rounded-lg border border-border bg-card p-3">
                                    <p className="font-semibold text-foreground">
                                        Ringkasan &amp; Libur Nasional
                                    </p>
                                    <p className="text-muted-foreground">
                                        Total pegawai:{' '}
                                        <strong className="text-foreground">
                                            {totals.pegawai} orang
                                        </strong>
                                    </p>
                                    <p className="text-muted-foreground">
                                        Kehadiran keseluruhan:{' '}
                                        <strong className="text-foreground">
                                            {totals.percent === null
                                                ? 'Belum terhitung'
                                                : `${totals.percent}%`}
                                        </strong>
                                    </p>
                                    <p className="text-muted-foreground">
                                        Tidak hadir:{' '}
                                        <strong className="text-foreground">
                                            {totals.tidak_hadir}
                                        </strong>{' '}
                                        · Terlambat:{' '}
                                        <strong className="text-foreground">
                                            {totals.terlambat}
                                        </strong>
                                    </p>
                                    {holidays.length > 0 && (
                                        <>
                                            <p className="mt-1 font-semibold text-foreground">
                                                Libur Nasional
                                            </p>
                                            {holidays.map((d) => (
                                                <p key={d.day}>
                                                    {d.day} — {d.holiday}
                                                </p>
                                            ))}
                                        </>
                                    )}
                                </div>
                            </div>
                        )}
                    </>
                )}
            </div>
        </>
    );
}

function UnitJadwalSheet({
    sheet,
    period,
    days,
    dayNumbers,
    recapCodes,
    codeMap,
    year,
    month,
    today,
    percent,
    dailyUrl,
    exporting,
    onExportExcel,
}: {
    sheet: UnitSheet & { empCount: number };
    period: string;
    days: Day[];
    dayNumbers: number[];
    recapCodes: { code: string; label: string }[];
    codeMap: Map<string, Code>;
    year: number;
    month: number;
    today: string;
    percent: number | null;
    dailyUrl: string;
    exporting: boolean;
    onExportExcel: () => void;
}) {
    const isWorking = (code: string) => !!codeMap.get(code)?.hitung_hadir;

    const { recaps, dayTotals, rowNumbers, visibleSections } = useMemo(() => {
        const recapMap = new Map<number, AttendanceRecap>();
        const totalsMap: Record<string, Record<number, number>> = {};
        const numbers = new Map<number, number>();
        let num = 1;

        for (const section of sheet.sections) {
            for (const employee of section.employees) {
                numbers.set(employee.id, num++);
                const recap = attendanceRecap(
                    dayNumbers,
                    employee.cells,
                    employee.presence,
                    isWorking,
                    year,
                    month,
                    today,
                );
                recapMap.set(employee.id, recap);

                for (const d of days) {
                    const code = employee.cells[d.day];
                    if (code) {
                        totalsMap[code] ??= {};
                        totalsMap[code][d.day] =
                            (totalsMap[code][d.day] ?? 0) + 1;
                    }
                }
            }
        }

        const nonEmpty = sheet.sections.filter((s) => s.employees.length > 0);
        return {
            recaps: recapMap,
            dayTotals: totalsMap,
            rowNumbers: numbers,
            visibleSections: nonEmpty.length > 0 ? nonEmpty : [],
        };
    }, [sheet.sections, dayNumbers, days, codeMap, year, month, today]);

    const dataColumns = days.length + recapCodes.length + 3;

    return (
        <section className="flex flex-col gap-2">
            <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-card px-3 py-2">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="text-[14px] font-bold tracking-wide text-foreground uppercase">
                        Jadwal Kerja {sheet.unit.name}
                    </span>
                    <span className="text-xs text-muted-foreground">
                        · {period} · {sheet.empCount} orang
                    </span>
                    <PercentPill percent={percent} />
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={exporting || sheet.empCount === 0}
                        onClick={onExportExcel}
                    >
                        <FileSpreadsheet className="size-3.5 text-emerald-600" />
                        {exporting ? 'Menyiapkan…' : 'Excel'}
                    </Button>
                    <Button type="button" variant="outline" size="sm" asChild>
                        <a href={dailyUrl} target="_blank" rel="noreferrer">
                            <FileText className="size-3.5 text-rose-600" />
                            PDF Harian
                        </a>
                    </Button>
                </div>
            </div>

            {sheet.empCount === 0 ? (
                <div className="rounded-lg border border-dashed border-border p-4 text-center text-[13px] text-muted-foreground">
                    Belum ada pegawai pada jadwal unit ini.
                </div>
            ) : (
                <div className="overflow-x-auto rounded-lg border border-border bg-card">
                    <table className="excel-sheet w-full border-collapse text-[11.5px] select-none">
                        <thead>
                            <tr className="bg-[#5b2c8f] text-white">
                                <th
                                    rowSpan={2}
                                    className="sticky left-0 z-20 w-8 border border-white/20 bg-[#5b2c8f] px-1"
                                >
                                    No
                                </th>
                                <th
                                    rowSpan={2}
                                    className="w-24 border border-white/20 px-1.5"
                                >
                                    NIP
                                </th>
                                <th
                                    rowSpan={2}
                                    className="w-36 border border-white/20 px-1.5"
                                >
                                    Jabatan
                                </th>
                                <th
                                    rowSpan={2}
                                    className="sticky left-8 z-20 min-w-44 border border-white/20 bg-[#5b2c8f] px-1.5"
                                >
                                    Nama
                                </th>
                                {days.map((d) => (
                                    <th
                                        key={d.day}
                                        className={cn(
                                            'h-16 w-7 min-w-7 border border-border px-0 align-bottom font-medium',
                                            dayHeaderClass(d),
                                        )}
                                        title={d.holiday ?? d.name}
                                    >
                                        <span className="inline-block rotate-180 pb-1 text-[10px] [writing-mode:vertical-rl]">
                                            {d.name}
                                        </span>
                                    </th>
                                ))}
                                <th
                                    colSpan={recapCodes.length}
                                    className="border border-white/20 px-1.5"
                                >
                                    Rekap Jadwal
                                </th>
                                <th
                                    colSpan={2}
                                    className="border border-white/20 bg-emerald-700 px-1.5"
                                    title="Dihitung dari absen masuk (presensi) akun pegawai"
                                >
                                    Kehadiran (Absen)
                                </th>
                                <th
                                    rowSpan={2}
                                    className="w-16 border border-white/20 bg-rose-200 px-1 text-rose-950"
                                >
                                    % Hadir
                                </th>
                            </tr>
                            <tr>
                                {days.map((d) => (
                                    <th
                                        key={d.day}
                                        className={cn(
                                            'border border-border py-0.5 text-center text-[10.5px] font-semibold tabular-nums',
                                            dayHeaderClass(d),
                                        )}
                                    >
                                        {String(d.day).padStart(2, '0')}
                                    </th>
                                ))}
                                {recapCodes.map((r) => (
                                    <th
                                        key={r.code}
                                        className={cn(
                                            'w-9 min-w-9 border border-border px-0.5 text-[10px] font-semibold',
                                            cellStyle(r.code),
                                        )}
                                    >
                                        {r.label}
                                    </th>
                                ))}
                                <th className="w-10 min-w-10 border border-border bg-emerald-100 px-0.5 text-[10px] font-semibold text-emerald-900">
                                    Hadir
                                </th>
                                <th className="w-10 min-w-10 border border-border bg-rose-100 px-0.5 text-[10px] font-semibold text-rose-900">
                                    Tdk Hadir
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {visibleSections.map((section) => (
                                <Fragment key={section.key}>
                                    <tr>
                                        <td
                                            colSpan={4}
                                            className="sticky left-0 z-10 border border-border bg-neutral-900 px-2 py-1 text-[11px] font-bold tracking-wider text-white uppercase"
                                        >
                                            {section.label}{' '}
                                            <span className="font-normal text-white/60">
                                                · {section.employees.length}{' '}
                                                orang
                                            </span>
                                        </td>
                                        <td
                                            colSpan={dataColumns}
                                            className="border border-border bg-neutral-900"
                                        />
                                    </tr>
                                    {section.employees.map((employee) => {
                                        const recap = recaps.get(employee.id)!;
                                        return (
                                            <tr
                                                key={employee.id}
                                                className="group"
                                            >
                                                <td className="sticky left-0 z-10 border border-border bg-card text-center tabular-nums group-hover:bg-muted">
                                                    {rowNumbers.get(
                                                        employee.id,
                                                    )}
                                                </td>
                                                <td className="border border-border px-1.5 whitespace-nowrap tabular-nums">
                                                    {employee.nip ?? '—'}
                                                </td>
                                                <td
                                                    className="max-w-36 truncate border border-border px-1.5"
                                                    title={
                                                        employee.position ?? ''
                                                    }
                                                >
                                                    {employee.position ?? '—'}
                                                </td>
                                                <td className="sticky left-8 z-10 border border-border bg-card px-1.5 whitespace-nowrap group-hover:bg-muted">
                                                    <span className="font-medium">
                                                        {employee.name}
                                                    </span>
                                                    {employee.regu && (
                                                        <span className="ml-1.5 rounded bg-primary/10 px-1 text-[10px] font-semibold text-primary">
                                                            Regu {employee.regu}
                                                        </span>
                                                    )}
                                                    {employee.is_shift_leader && (
                                                        <span className="ml-1 rounded bg-amber-500/15 px-1 text-[10px] font-semibold text-amber-700 dark:text-amber-400">
                                                            Leader
                                                        </span>
                                                    )}
                                                </td>
                                                {days.map((d) => {
                                                    const code =
                                                        employee.cells[d.day];
                                                    const status =
                                                        recap.days[d.day];
                                                    const presence =
                                                        employee.presence?.[
                                                            d.day
                                                        ];
                                                    const note =
                                                        employee.notes?.[d.day];

                                                    return (
                                                        <td
                                                            key={d.day}
                                                            title={cellTitle(
                                                                code,
                                                                status,
                                                                presence,
                                                                note,
                                                            )}
                                                            className={cn(
                                                                'relative h-7 border border-border p-0 text-center text-[10px] font-bold',
                                                                status ===
                                                                    'tidak_hadir' &&
                                                                    'outline-2 -outline-offset-2 outline-rose-600',
                                                                cellStyle(code),
                                                                !code &&
                                                                    (d.is_holiday
                                                                        ? 'bg-red-50'
                                                                        : d.is_weekend
                                                                          ? 'bg-amber-50'
                                                                          : ''),
                                                            )}
                                                        >
                                                            {code ?? ''}
                                                            {note && (
                                                                <span className="absolute top-0 left-0 size-0 border-t-[6px] border-r-[6px] border-t-violet-600 border-r-transparent" />
                                                            )}
                                                            {status && (
                                                                <StatusMark
                                                                    status={
                                                                        status
                                                                    }
                                                                />
                                                            )}
                                                        </td>
                                                    );
                                                })}
                                                {recapCodes.map((r) => (
                                                    <td
                                                        key={r.code}
                                                        className="border border-border text-center tabular-nums"
                                                    >
                                                        {recap.counts[r.code] ??
                                                            0}
                                                    </td>
                                                ))}
                                                <td className="border border-border bg-emerald-50 text-center font-semibold text-emerald-800 tabular-nums">
                                                    {recap.hadir}
                                                </td>
                                                <td
                                                    className={cn(
                                                        'border border-border text-center font-semibold tabular-nums',
                                                        recap.tidakHadir > 0
                                                            ? 'bg-rose-50 text-rose-700'
                                                            : 'text-muted-foreground',
                                                    )}
                                                >
                                                    {recap.tidakHadir}
                                                </td>
                                                <td
                                                    className={cn(
                                                        'border border-border px-1 text-center font-semibold tabular-nums',
                                                        recap.percent === null
                                                            ? 'text-muted-foreground'
                                                            : recap.percent >=
                                                                70
                                                              ? 'bg-emerald-50 text-emerald-700'
                                                              : 'bg-rose-50 text-rose-700',
                                                    )}
                                                >
                                                    {recap.percent === null
                                                        ? '—'
                                                        : `${recap.percent}%`}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </Fragment>
                            ))}
                        </tbody>
                        <tfoot>
                            {recapCodes.map((r, index) => (
                                <tr key={r.code}>
                                    {index === 0 && (
                                        <td
                                            colSpan={4}
                                            rowSpan={recapCodes.length}
                                            className="sticky left-0 z-10 border border-border bg-muted text-center text-[12px] font-bold tracking-wide uppercase"
                                        >
                                            Total per Hari
                                        </td>
                                    )}
                                    {days.map((d) => (
                                        <td
                                            key={d.day}
                                            className="border border-border text-center text-[10px] tabular-nums"
                                        >
                                            {dayTotals[r.code]?.[d.day] ?? 0}
                                        </td>
                                    ))}
                                    <td
                                        colSpan={recapCodes.length + 3}
                                        className={cn(
                                            'border border-border px-2 text-[10.5px] font-semibold',
                                            cellStyle(r.code),
                                        )}
                                    >
                                        {r.label}
                                    </td>
                                </tr>
                            ))}
                        </tfoot>
                    </table>
                </div>
            )}
        </section>
    );
}

KoordinatorAbsensi.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Absensi Tenaga Kerja', href: absensi.index() },
    ],
};
