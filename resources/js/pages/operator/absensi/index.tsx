import { Head, router } from '@inertiajs/react';
import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    Eraser,
    FileDown,
    FileSpreadsheet,
    RotateCcw,
    Save,
    Sparkles,
    UserCheck,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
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
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { addDays } from '@/lib/month-list';
import { downloadAbsensiWorkbook } from '@/lib/operator-absensi-excel';
import {
    attendanceRecap,
    dateOf,
    STATUS_META,
} from '@/lib/operator-attendance';
import type { AttendanceStatus, Presence } from '@/lib/operator-attendance';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import absensi from '@/routes/operator/absensi';
import type { IdName } from '@/types';

type Day = {
    day: number;
    name: string;
    is_weekend: boolean;
    is_holiday: boolean;
    holiday: string | null;
};

type Employee = {
    id: number;
    name: string;
    nip: string | null;
    position: string | null;
    regu: string | null;
    is_shift_leader: boolean;
    cells: Record<string, string>;
    /** Presensi (absen masuk / pulang) per day of the month. */
    presence: Record<string, Presence>;
    /** Cells set by an approved Pengajuan Absensi (izin / sakit / cuti / tukar shift), per day. */
    notes?: Record<string, string>;
};

/** "Ubah Kehadiran" (Super Admin): the statuses a click / drag can set. */
type PresenceBrush = 'hadir' | 'tepat_waktu' | 'terlambat' | 'tidak_hadir';

const PRESENCE_BRUSHES: {
    value: PresenceBrush;
    label: string;
    active: string;
    hint: string;
}[] = [
    {
        value: 'hadir',
        label: '✓ Hadir',
        active: 'bg-emerald-600 text-white',
        hint: 'Klik atau seret di sel P/S/M yang sudah lewat untuk menandai Hadir',
    },
    {
        value: 'tepat_waktu',
        label: 'Tepat Waktu',
        active: 'bg-emerald-600 text-white',
        hint: 'Klik atau seret di sel yang terlambat untuk menghapus label terlambat',
    },
    {
        value: 'terlambat',
        label: 'Terlambat',
        active: 'bg-amber-500 text-white',
        hint: 'Klik atau seret di sel P/S/M untuk memberi label terlambat',
    },
    {
        value: 'tidak_hadir',
        label: '✗ Tidak Hadir',
        active: 'bg-rose-600 text-white',
        hint: 'Klik atau seret di sel yang sudah absen untuk menandai Tidak Hadir',
    },
];

type Section = { key: string; label: string; employees: Employee[] };

type Code = {
    code: string;
    label: string;
    type: string;
    hitung_hadir: boolean;
    jam_mulai: string | null;
    jam_selesai: string | null;
};

type Props = {
    filters: { unit_id: number; year: number; month: number };
    period_label: string;
    options: { units: IdName[]; years: number[] };
    days: Day[];
    sections: Section[];
    codes: Code[];
    patterns: { regu: string; sequence: string }[];
    /** Today (WITA), Y-m-d: working shifts before it without presensi are "tidak hadir". */
    today: string;
    can_write: boolean;
    is_super_admin?: boolean;
};

/** cells[employeeId][day] = code */
type Cells = Record<number, Record<number, string>>;

/** Cell colours follow the Excel sheet the unit already uses. */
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

/** Recap columns, in the order of the Excel sheet. */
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

/** Keyboard shortcut → code for picking the brush. */
const SHORTCUT: Record<string, string> = {
    p: 'P',
    s: 'S',
    m: 'M',
    o: 'OFF',
    c: 'C',
    k: 'SKT',
    i: 'I',
    a: 'A',
};

const PRINT_STYLES = `
@media print {
    @page { size: A4 landscape; margin: 8mm; }
    body * { visibility: hidden !important; }
    .absensi-print, .absensi-print * { visibility: visible !important; }
    .absensi-print { position: absolute; inset: 0 auto auto 0; width: 100%; }
    .absensi-scroll { overflow: visible !important; }
    .absensi-print table { font-size: 7px; }
    .absensi-print .sticky { position: static !important; }
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}`;

const cellStyle = (code: string | undefined) =>
    code ? (CODE_STYLE[code] ?? 'bg-muted text-foreground') : '';

function initialCells(sections: Section[]): Cells {
    const out: Cells = {};

    for (const section of sections) {
        for (const employee of section.employees) {
            out[employee.id] = Object.fromEntries(
                Object.entries(employee.cells).map(([day, code]) => [
                    Number(day),
                    code,
                ]),
            );
        }
    }

    return out;
}

/** The day the phone opens on: `?day=` (a date picked in another month), else today, else the 1st. */
function firstDay({ filters, days, today }: Props): number {
    const asked = Number(
        typeof window === 'undefined'
            ? null
            : new URLSearchParams(window.location.search).get('day'),
    );

    if (days.some((d) => d.day === asked)) {
        return asked;
    }

    return today.startsWith(dateOf(filters.year, filters.month, 1).slice(0, 7))
        ? Number(today.slice(8, 10))
        : 1;
}

export default function AbsensiPage(props: Props) {
    // Kept here so a save (which re-mounts the sheet) stays on the day being filled.
    const [phoneDay, setPhoneDay] = useState(() => firstDay(props));

    // Re-mount the sheet whenever the saved jadwal changes (save, isi otomatis, filter).
    // Not for the absen: marking kehadiran keeps the mode and the unsaved codes.
    return (
        <AbsensiSheet
            key={JSON.stringify(
                [props.filters, props.sections],
                (name, value) => (name === 'presence' ? undefined : value),
            )}
            {...props}
            phoneDay={phoneDay}
            onPhoneDay={setPhoneDay}
        />
    );
}

function AbsensiSheet({
    filters,
    period_label,
    options,
    days,
    sections,
    codes,
    patterns,
    today,
    can_write,
    is_super_admin = false,
    phoneDay,
    onPhoneDay,
}: Props & { phoneDay: number; onPhoneDay: (day: number) => void }) {
    const original = useMemo(() => initialCells(sections), [sections]);
    const [cells, setCells] = useState<Cells>(original);
    const [brush, setBrush] = useState<string>('P');
    const [presenceMode, setPresenceMode] = useState(false);
    const [presenceTarget, setPresenceTarget] = useState<{
        employee: Employee;
        day: Day;
    } | null>(null);
    const [presenceStatus, setPresenceStatus] = useState<
        'hadir' | 'terlambat' | 'tidak_hadir'
    >('hadir');
    const [presenceIn, setPresenceIn] = useState('08:00');
    const [presenceOut, setPresenceOut] = useState('');
    const [presenceLate, setPresenceLate] = useState('15');
    const [presenceNote, setPresenceNote] = useState('');
    const [presenceSaving, setPresenceSaving] = useState(false);
    const [presenceError, setPresenceError] = useState<string>();
    /** "Ubah Kehadiran": what a click / drag over the cells sets. */
    const [presenceBrush, setPresenceBrush] = useState<PresenceBrush>('hadir');
    const [brushLate, setBrushLate] = useState('15');
    const brushLateMinutes = Math.min(
        720,
        Math.max(1, Math.round(Number(brushLate)) || 1),
    );
    /** Cells marked by the current click / drag, until the server answers. */
    const [presencePending, setPresencePending] = useState<Set<string>>(
        () => new Set(),
    );
    const presenceDragging = useRef(false);
    const presenceQueue = useRef(
        new Map<string, { employee_id: number; day: number }>(),
    );
    const flushPresenceRef = useRef<() => void>(() => {});
    const [saving, setSaving] = useState(false);
    const [generateOpen, setGenerateOpen] = useState(false);
    const [resetOpen, setResetOpen] = useState(false);
    const [exporting, setExporting] = useState(false);

    const openPdf = () =>
        window.open(
            absensi.pdf({
                query: {
                    unit_id: filters.unit_id,
                    year: filters.year,
                    month: filters.month,
                },
            }).url,
            '_blank',
        );

    /** Excel of the saved sheet (same content as the PDF). */
    const exportExcel = async () => {
        const exportName =
            `Jadwal_Shift_${unitName}_${filters.year}_${String(filters.month).padStart(2, '0')}`.replace(
                /\s+/g,
                '_',
            );
        setExporting(true);

        try {
            await downloadAbsensiWorkbook(
                {
                    unit: unitName,
                    periodLabel: period_label,
                    year: filters.year,
                    month: filters.month,
                    today,
                    days,
                    sections,
                    codes,
                },
                `${exportName}.xlsx`,
            );
        } finally {
            setExporting(false);
        }
    };
    const painting = useRef(false);
    const compact = useCompactLayout();

    const codeMap = useMemo(
        () => new Map(codes.map((c) => [c.code, c])),
        [codes],
    );
    const unitName =
        options.units.find((u) => u.id === filters.unit_id)?.name ?? '';

    const changes = useMemo(() => {
        const out: { employee_id: number; day: number; code: string | null }[] =
            [];

        for (const [employeeId, row] of Object.entries(cells)) {
            for (const d of days) {
                const now = row[d.day] ?? '';
                const before = original[Number(employeeId)]?.[d.day] ?? '';

                if (now !== before) {
                    out.push({
                        employee_id: Number(employeeId),
                        day: d.day,
                        code: now === '' ? null : now,
                    });
                }
            }
        }

        return out;
    }, [cells, original, days]);

    const dirty = changes.length > 0;

    useEffect(() => {
        const stop = () => {
            painting.current = false;

            if (presenceDragging.current) {
                presenceDragging.current = false;
                flushPresenceRef.current();
            }
        };
        window.addEventListener('pointerup', stop);

        return () => window.removeEventListener('pointerup', stop);
    }, []);

    useEffect(() => {
        if (!can_write) {
            return;
        }

        const onKey = (e: KeyboardEvent) => {
            const target = e.target as HTMLElement;

            if (
                e.ctrlKey ||
                e.metaKey ||
                e.altKey ||
                ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName) ||
                target.isContentEditable
            ) {
                return;
            }

            const key = e.key.toLowerCase();

            if (key === 'backspace' || key === 'delete') {
                setPresenceMode(false);
                setBrush('');
            } else if (SHORTCUT[key] && codeMap.has(SHORTCUT[key])) {
                setPresenceMode(false);
                setBrush(SHORTCUT[key]);
            }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [can_write, codeMap]);

    const paint = (employeeId: number, day: number) => {
        setCells((current) => {
            if ((current[employeeId]?.[day] ?? '') === brush) {
                return current;
            }

            const row = { ...current[employeeId] };

            if (brush === '') {
                delete row[day];
            } else {
                row[day] = brush;
            }

            return { ...current, [employeeId]: row };
        });
    };

    const visit = (
        patch: Partial<Props['filters']>,
        query: { day?: number } = {},
    ) => {
        if (
            dirty &&
            !window.confirm(
                'Ada perubahan yang belum disimpan. Tinggalkan halaman ini?',
            )
        ) {
            return;
        }

        router.get(
            absensi.index().url,
            { ...filters, ...patch, ...query },
            { preserveScroll: true },
        );
    };

    const shiftMonth = (delta: number) => {
        const date = new Date(filters.year, filters.month - 1 + delta, 1);
        visit({ year: date.getFullYear(), month: date.getMonth() + 1 });
    };

    const save = () => {
        setSaving(true);
        router.post(
            absensi.store().url,
            { ...filters, cells: changes },
            { preserveScroll: true, onFinish: () => setSaving(false) },
        );
    };

    // The cells typed on screen go along (saved first): they are the start the rotation carries on from.
    const generate = () => {
        setGenerateOpen(false);
        router.post(
            absensi.generate().url,
            { ...filters, cells: changes },
            { preserveScroll: true },
        );
    };

    const reset = () => {
        setResetOpen(false);
        router.post(absensi.reset().url, filters, { preserveScroll: true });
    };

    const presenceOf = useMemo(
        () =>
            new Map(
                sections.flatMap((s) =>
                    s.employees.map((e) => [e.id, e.presence ?? {}] as const),
                ),
            ),
        [sections],
    );

    /** Plan counts + real attendance (from the presensi) of one employee. */
    const recapOf = (employeeId: number) =>
        attendanceRecap(
            days.map((d) => d.day),
            cells[employeeId] ?? {},
            presenceOf.get(employeeId) ?? {},
            (code) => !!codeMap.get(code)?.hitung_hadir,
            filters.year,
            filters.month,
            today,
        );

    const dayTotals = useMemo(() => {
        const totals: Record<string, Record<number, number>> = {};

        for (const row of Object.values(cells)) {
            for (const [day, code] of Object.entries(row)) {
                totals[code] ??= {};
                totals[code][Number(day)] =
                    (totals[code][Number(day)] ?? 0) + 1;
            }
        }

        return totals;
    }, [cells]);

    const dayHeaderClass = (d: Day) =>
        d.is_holiday
            ? 'bg-red-600 text-white'
            : d.is_weekend
              ? 'bg-amber-300 text-amber-950'
              : 'bg-card';
    const holidays = days.filter((d) => d.is_holiday);
    const shiftCodes = ['P', 'S', 'M']
        .map((c) => codeMap.get(c))
        .filter((c): c is Code => c !== undefined && c.jam_mulai !== null);
    const recapCodes = RECAP.filter((r) => codeMap.has(r.code));
    const totalEmployees = sections.reduce(
        (sum, s) => sum + s.employees.length,
        0,
    );
    const rowNumbers = new Map(
        sections
            .flatMap((s) => s.employees)
            .map((e, index) => [e.id, index + 1]),
    );

    const generateDialog = (
        <Dialog open={generateOpen} onOpenChange={setGenerateOpen}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Isi otomatis jadwal {period_label}?
                    </DialogTitle>
                    <DialogDescription>
                        Cukup isi 1 hari (mis. tanggal 1) untuk satu operator
                        atau satu regu, lalu hari yang masih kosong diisi
                        mengikuti isian itu dan putaran shift bulan lalu.
                        Anggota regu yang belum diisi mengikuti rekan seregunya,
                        juga bila regu itu tidak punya Leader Shift. Isian yang
                        sudah ada tidak diubah; untuk menyusun ulang baris yang
                        sudah penuh, isi lagi mulai tanggal 1 atau kosongkan
                        jadwalnya dulu. Non Shift diisi Pagi pada hari kerja dan
                        OFF pada Sabtu, Minggu, dan libur nasional. Bulan lain
                        tidak berubah.
                        {dirty &&
                            ' Isian yang belum disimpan ikut disimpan sebagai jadwal awal.'}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        variant="secondary"
                        onClick={() => setGenerateOpen(false)}
                    >
                        Batal
                    </Button>
                    <Button onClick={generate}>
                        <Sparkles className="size-4" />
                        Isi Otomatis
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );

    const resetDialog = (
        <Dialog open={resetOpen} onOpenChange={setResetOpen}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Reset jadwal {period_label}?</DialogTitle>
                    <DialogDescription>
                        Semua kode di lembar ini (Kerja Shift dan Non Shift)
                        dikosongkan agar jadwal bisa diisi ulang dari awal.
                        Jadwal hasil pengajuan yang sudah disetujui tetap
                        dipertahankan. Tindakan ini tidak bisa dibatalkan.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        variant="secondary"
                        onClick={() => setResetOpen(false)}
                    >
                        Batal
                    </Button>
                    <Button variant="destructive" onClick={reset}>
                        <RotateCcw className="size-4" />
                        Reset Jadwal
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );

    const setCode = (employeeId: number, day: number, code: string) => {
        setCells((current) => {
            const row = { ...current[employeeId] };

            if (code === '') {
                delete row[day];
            } else {
                row[day] = code;
            }

            return { ...current, [employeeId]: row };
        });
    };

    /**
     * Click / drag in "Ubah Kehadiran": Hadir fills past working shifts (P/S/M)
     * without an absen; Tepat Waktu takes the late mark off; Terlambat sets the
     * late minutes; Tidak Hadir clears an existing absen. Other cells are
     * skipped (right-click opens the detail dialog for them).
     */
    const canMarkPresence = (employee: Employee, d: Day) => {
        if (dateOf(filters.year, filters.month, d.day) > today) {
            return false;
        }

        const presence = employee.presence?.[d.day];

        if (presenceBrush === 'tidak_hadir') {
            return !!presence;
        }

        if (!codeMap.get(cells[employee.id]?.[d.day] ?? '')?.hitung_hadir) {
            return false;
        }

        if (presenceBrush === 'tepat_waktu') {
            return (presence?.late ?? 0) > 0;
        }

        if (presenceBrush === 'terlambat') {
            return !presence || (presence.late ?? 0) !== brushLateMinutes;
        }

        return !presence;
    };

    const markPresence = (employee: Employee, d: Day) => {
        const key = `${employee.id}-${d.day}`;

        if (
            !canMarkPresence(employee, d) ||
            presenceQueue.current.has(key) ||
            presencePending.has(key)
        ) {
            return;
        }

        presenceQueue.current.set(key, {
            employee_id: employee.id,
            day: d.day,
        });
        setPresencePending((current) => new Set(current).add(key));
    };

    // Unsaved schedule codes stay on screen (preserveState): only the absen is written.
    const flushPresence = () => {
        const queued = [...presenceQueue.current.entries()];
        presenceQueue.current.clear();

        if (queued.length === 0) {
            return;
        }

        const keys = queued.map(([key]) => key);
        const forget = () =>
            setPresencePending((current) => {
                const next = new Set(current);
                keys.forEach((key) => next.delete(key));

                return next;
            });

        router.post(
            absensi.presenceBatch().url,
            {
                ...filters,
                status: presenceBrush,
                late_minutes:
                    presenceBrush === 'terlambat' ? brushLateMinutes : null,
                entries: queued.map(([, entry]) => entry),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: forget,
            },
        );
    };

    useEffect(() => {
        flushPresenceRef.current = flushPresence;
    });

    const openPresenceDialog = (employee: Employee, d: Day) => {
        if (!is_super_admin) {
            return;
        }

        const existing = employee.presence?.[d.day];
        const code = codeMap.get(cells[employee.id]?.[d.day] ?? '');
        const shiftEnd = code?.jam_selesai?.slice(0, 5) ?? '16:00';

        setPresenceError(undefined);
        setPresenceStatus(
            existing && (existing.late ?? 0) > 0 ? 'terlambat' : 'hadir',
        );
        setPresenceIn(existing?.in ?? code?.jam_mulai?.slice(0, 5) ?? '08:00');
        // Sore ends at "24:00" in the master data, which a time field cannot hold.
        setPresenceOut(
            existing
                ? (existing.out ?? '')
                : shiftEnd === '24:00'
                  ? '00:00'
                  : shiftEnd,
        );
        setPresenceLate(
            String(existing?.late && existing.late > 0 ? existing.late : 15),
        );
        setPresenceNote(existing?.note ?? '');
        setPresenceTarget({ employee, day: d });
    };

    const submitPresence = () => {
        if (!is_super_admin || !presenceTarget) {
            return;
        }

        setPresenceSaving(true);
        setPresenceError(undefined);
        router.post(
            absensi.presence().url,
            {
                ...filters,
                employee_id: presenceTarget.employee.id,
                day: presenceTarget.day.day,
                status: presenceStatus,
                check_in:
                    presenceStatus === 'tidak_hadir'
                        ? null
                        : presenceIn || null,
                check_out:
                    presenceStatus === 'tidak_hadir'
                        ? null
                        : presenceOut || null,
                late_minutes:
                    presenceStatus === 'terlambat'
                        ? Math.max(1, Number(presenceLate) || 1)
                        : null,
                note:
                    presenceStatus === 'tidak_hadir'
                        ? null
                        : presenceNote.trim() || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => setPresenceTarget(null),
                onError: (errors) =>
                    setPresenceError(
                        Object.values(errors)[0] ??
                            'Kehadiran belum tersimpan. Coba lagi.',
                    ),
                onFinish: () => setPresenceSaving(false),
            },
        );
    };

    const presenceDialogCode = presenceTarget
        ? (cells[presenceTarget.employee.id]?.[presenceTarget.day.day] ?? '')
        : '';
    const presenceDialogWorking =
        presenceDialogCode !== '' &&
        !!codeMap.get(presenceDialogCode)?.hitung_hadir;
    const presenceDialogStatus = presenceTarget
        ? recapOf(presenceTarget.employee.id).days[presenceTarget.day.day]
        : undefined;

    const presenceDialog = is_super_admin ? (
        <Dialog
            open={presenceTarget !== null}
            onOpenChange={(open) => {
                if (!open && !presenceSaving) {
                    setPresenceTarget(null);
                }
            }}
        >
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Ubah Status Kehadiran</DialogTitle>
                    <DialogDescription>
                        Koreksi kehadiran khusus Super Admin. Perubahan langsung
                        memperbarui rekap kehadiran, % Hadir, PDF, dan Excel.
                    </DialogDescription>
                </DialogHeader>

                {presenceTarget && (
                    <div className="flex flex-col gap-3 text-[13px]">
                        <div className="rounded-lg border border-border bg-muted/40 p-3">
                            <p className="font-semibold text-foreground">
                                {presenceTarget.employee.name}
                            </p>
                            <p className="text-[12px] text-muted-foreground">
                                {presenceTarget.day.name},{' '}
                                {presenceTarget.day.day} {period_label} ·
                                Jadwal:{' '}
                                <span className="font-semibold text-foreground">
                                    {presenceDialogCode || 'Belum dijadwalkan'}
                                </span>
                            </p>
                            {presenceDialogStatus && (
                                <p className="mt-1 inline-flex items-center gap-1.5 text-[12px] font-medium">
                                    <span>Status saat ini:</span>
                                    <span
                                        className={cn(
                                            'inline-flex size-4 items-center justify-center rounded-full text-[9px] leading-none font-bold',
                                            STATUS_META[presenceDialogStatus]
                                                .className,
                                        )}
                                    >
                                        {STATUS_META[presenceDialogStatus].mark}
                                    </span>
                                    <span>
                                        {
                                            STATUS_META[presenceDialogStatus]
                                                .label
                                        }
                                    </span>
                                </p>
                            )}
                        </div>

                        {!presenceDialogWorking &&
                            presenceStatus !== 'tidak_hadir' && (
                                <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-[12px] text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300">
                                    Jadwal tanggal ini bukan shift kerja (
                                    {presenceDialogCode || 'kosong'}). Kehadiran
                                    akan tercatat sebagai{' '}
                                    <b>Absen di luar jadwal</b> kecuali kode
                                    jadwal diubah ke P/S/M.
                                </p>
                            )}

                        <div className="flex flex-col gap-1.5">
                            <Label>Status Kehadiran Baru</Label>
                            <div className="grid grid-cols-3 gap-2">
                                <button
                                    type="button"
                                    onClick={() => setPresenceStatus('hadir')}
                                    className={cn(
                                        'rounded-md border px-2 py-2 text-center text-[12px] font-semibold transition',
                                        presenceStatus === 'hadir'
                                            ? 'border-emerald-600 bg-emerald-600 text-white'
                                            : 'border-border bg-card text-foreground hover:bg-muted',
                                    )}
                                >
                                    Hadir Tepat Waktu
                                </button>
                                <button
                                    type="button"
                                    onClick={() =>
                                        setPresenceStatus('terlambat')
                                    }
                                    className={cn(
                                        'rounded-md border px-2 py-2 text-center text-[12px] font-semibold transition',
                                        presenceStatus === 'terlambat'
                                            ? 'border-amber-500 bg-amber-500 text-white'
                                            : 'border-border bg-card text-foreground hover:bg-muted',
                                    )}
                                >
                                    Terlambat
                                </button>
                                <button
                                    type="button"
                                    onClick={() =>
                                        setPresenceStatus('tidak_hadir')
                                    }
                                    className={cn(
                                        'rounded-md border px-2 py-2 text-center text-[12px] font-semibold transition',
                                        presenceStatus === 'tidak_hadir'
                                            ? 'border-rose-600 bg-rose-600 text-white'
                                            : 'border-border bg-card text-foreground hover:bg-muted',
                                    )}
                                >
                                    Tidak Hadir
                                </button>
                            </div>
                        </div>

                        {presenceStatus === 'tidak_hadir' ? (
                            <p className="rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-[12px] text-rose-800 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-300">
                                Data absen masuk/pulang pegawai pada tanggal ini
                                akan dihapus. Jika tanggal ini adalah shift
                                kerja yang sudah lewat, statusnya menjadi{' '}
                                <b>Tidak hadir (tidak absen)</b>.
                            </p>
                        ) : (
                            <>
                                <div className="grid grid-cols-2 gap-3">
                                    <div className="flex flex-col gap-1.5">
                                        <Label htmlFor="presence-in">
                                            Jam Masuk (WITA)
                                        </Label>
                                        <Input
                                            id="presence-in"
                                            type="time"
                                            value={presenceIn}
                                            onChange={(e) =>
                                                setPresenceIn(e.target.value)
                                            }
                                        />
                                    </div>
                                    <div className="flex flex-col gap-1.5">
                                        <Label htmlFor="presence-out">
                                            Jam Pulang (WITA)
                                        </Label>
                                        <Input
                                            id="presence-out"
                                            type="time"
                                            value={presenceOut}
                                            onChange={(e) =>
                                                setPresenceOut(e.target.value)
                                            }
                                        />
                                    </div>
                                </div>

                                {presenceStatus === 'terlambat' && (
                                    <div className="flex flex-col gap-1.5">
                                        <Label htmlFor="presence-late">
                                            Terlambat (menit)
                                        </Label>
                                        <Input
                                            id="presence-late"
                                            type="number"
                                            min={1}
                                            max={720}
                                            value={presenceLate}
                                            onChange={(e) =>
                                                setPresenceLate(e.target.value)
                                            }
                                        />
                                    </div>
                                )}

                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="presence-note">
                                        Catatan (opsional)
                                    </Label>
                                    <Input
                                        id="presence-note"
                                        type="text"
                                        maxLength={255}
                                        placeholder="Mis. Koreksi hadir oleh Super Admin"
                                        value={presenceNote}
                                        onChange={(e) =>
                                            setPresenceNote(e.target.value)
                                        }
                                    />
                                </div>
                            </>
                        )}

                        <InputError role="alert" message={presenceError} />
                    </div>
                )}

                <DialogFooter>
                    <Button
                        type="button"
                        variant="secondary"
                        onClick={() => setPresenceTarget(null)}
                        disabled={presenceSaving}
                    >
                        Batal
                    </Button>
                    <Button
                        type="button"
                        onClick={submitPresence}
                        disabled={presenceSaving}
                    >
                        <UserCheck className="size-4" />
                        {presenceSaving ? 'Menyimpan…' : 'Simpan Kehadiran'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    ) : null;

    if (compact) {
        return (
            <AbsensiMobile
                filters={filters}
                options={options}
                period_label={period_label}
                days={days}
                sections={sections}
                codes={codes}
                can_write={can_write}
                is_super_admin={is_super_admin}
                onEditPresence={openPresenceDialog}
                cells={cells}
                onSetCode={setCode}
                percentOf={(employeeId) => recapOf(employeeId).percent}
                statusOf={(employeeId, d) => recapOf(employeeId).days[d]}
                changeCount={changes.length}
                saving={saving}
                onSave={save}
                onGenerate={() => setGenerateOpen(true)}
                onReset={() => setResetOpen(true)}
                onVisit={visit}
                selectedDay={phoneDay}
                onSelectDay={onPhoneDay}
                generateDialog={
                    <>
                        {generateDialog}
                        {resetDialog}
                        {presenceDialog}
                    </>
                }
                exportActions={
                    <div className="grid grid-cols-2 gap-2">
                        <Button
                            variant="outline"
                            onClick={openPdf}
                            className="gap-1.5"
                        >
                            <FileDown className="size-4 text-rose-600" />
                            PDF
                        </Button>
                        <Button
                            variant="outline"
                            onClick={exportExcel}
                            disabled={exporting}
                            className="gap-1.5"
                        >
                            <FileSpreadsheet className="size-4 text-emerald-600" />
                            {exporting ? 'Menyiapkan…' : 'Excel'}
                        </Button>
                    </div>
                }
            />
        );
    }

    return (
        <>
            <Head title="Jadwal Shift" />
            <style>{PRINT_STYLES}</style>
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Jadwal Shift"
                    description="Satu lembar per unit per bulan: Kerja Shift (operator per regu) dan Non Shift. Pilih kode, lalu klik atau geser di sel tanggal."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                onClick={openPdf}
                                title={
                                    dirty
                                        ? 'PDF memakai data yang sudah tersimpan'
                                        : undefined
                                }
                            >
                                <FileDown className="size-4 text-rose-600" />
                                Export PDF
                            </Button>
                            <Button
                                variant="outline"
                                onClick={exportExcel}
                                disabled={exporting}
                                title={
                                    dirty
                                        ? 'Excel memakai data yang sudah tersimpan'
                                        : undefined
                                }
                            >
                                <FileSpreadsheet className="size-4 text-emerald-600" />
                                {exporting ? 'Menyiapkan…' : 'Export Excel'}
                            </Button>
                            {can_write && (
                                <>
                                    <Button
                                        variant="outline"
                                        onClick={() => setResetOpen(true)}
                                    >
                                        <RotateCcw className="size-4 text-rose-600" />
                                        Reset
                                    </Button>
                                    <Button
                                        variant="outline"
                                        onClick={() => setGenerateOpen(true)}
                                    >
                                        <Sparkles className="size-4" />
                                        Isi Otomatis
                                    </Button>
                                    <Button
                                        onClick={save}
                                        disabled={!dirty || saving}
                                    >
                                        <Save className="size-4" />
                                        {saving
                                            ? 'Menyimpan…'
                                            : dirty
                                              ? `Simpan (${changes.length})`
                                              : 'Tersimpan'}
                                    </Button>
                                </>
                            )}
                        </div>
                    }
                />

                <div className="flex flex-wrap items-end gap-3 rounded-lg border border-border bg-card p-3">
                    <OperasiSelect
                        label="Unit"
                        value={String(filters.unit_id)}
                        onChange={(value) => visit({ unit_id: Number(value) })}
                        options={options.units.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))}
                        className="w-52"
                    />
                    <div className="flex items-end gap-1">
                        <Button
                            variant="outline"
                            size="icon"
                            className="size-9"
                            onClick={() => shiftMonth(-1)}
                            aria-label="Bulan sebelumnya"
                        >
                            <ChevronLeft className="size-4" />
                        </Button>
                        <OperasiSelect
                            label="Bulan"
                            value={String(filters.month)}
                            onChange={(value) =>
                                visit({ month: Number(value) })
                            }
                            options={OPERASI_MONTHS.map((label, index) => ({
                                value: String(index + 1),
                                label,
                            }))}
                            className="w-36"
                        />
                        <OperasiSelect
                            label="Tahun"
                            value={String(filters.year)}
                            onChange={(value) => visit({ year: Number(value) })}
                            options={options.years.map((y) => ({
                                value: String(y),
                                label: String(y),
                            }))}
                            className="w-24"
                        />
                        <Button
                            variant="outline"
                            size="icon"
                            className="size-9"
                            onClick={() => shiftMonth(1)}
                            aria-label="Bulan berikutnya"
                        >
                            <ChevronRight className="size-4" />
                        </Button>
                    </div>
                    {dirty && (
                        <span className="self-center text-[12.5px] font-medium text-amber-600">
                            ● {changes.length} sel belum disimpan
                        </span>
                    )}
                </div>

                {can_write && totalEmployees > 0 && (
                    <div className="flex flex-wrap items-center gap-1.5 rounded-lg border border-border bg-card p-2">
                        <span className="px-1.5 text-[12px] font-medium text-muted-foreground">
                            Kode:
                        </span>
                        {codes.map((c) => (
                            <button
                                key={c.code}
                                type="button"
                                onClick={() => {
                                    setPresenceMode(false);
                                    setBrush(c.code);
                                }}
                                className={cn(
                                    'inline-flex items-center gap-1.5 rounded-md border px-2 py-1 text-[12px] transition',
                                    !presenceMode && brush === c.code
                                        ? 'border-primary bg-primary/10 ring-2 ring-primary/30'
                                        : 'border-border hover:bg-muted',
                                )}
                                title={`Shortcut: ${
                                    Object.keys(SHORTCUT)
                                        .find((k) => SHORTCUT[k] === c.code)
                                        ?.toUpperCase() ?? '-'
                                }`}
                            >
                                <span
                                    className={cn(
                                        'inline-flex h-5 min-w-7 items-center justify-center rounded border border-border px-1 text-[10px] font-bold',
                                        cellStyle(c.code),
                                    )}
                                >
                                    {c.code}
                                </span>
                                {c.label}
                            </button>
                        ))}
                        <button
                            type="button"
                            onClick={() => {
                                setPresenceMode(false);
                                setBrush('');
                            }}
                            className={cn(
                                'inline-flex items-center gap-1.5 rounded-md border px-2 py-1 text-[12px] transition',
                                !presenceMode && brush === ''
                                    ? 'border-primary bg-primary/10 ring-2 ring-primary/30'
                                    : 'border-border hover:bg-muted',
                            )}
                        >
                            <Eraser className="size-3.5" />
                            Hapus
                        </button>
                        {is_super_admin && (
                            <>
                                <span className="mx-0.5 h-5 w-px bg-border" />
                                <button
                                    type="button"
                                    onClick={() => setPresenceMode((v) => !v)}
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-[12px] font-semibold transition',
                                        presenceMode
                                            ? 'border-emerald-600 bg-emerald-600 text-white ring-2 ring-emerald-600/30'
                                            : 'border-emerald-300 bg-emerald-50 text-emerald-800 hover:bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300',
                                    )}
                                    title="Mode khusus Super Admin: klik atau seret di sel tanggal untuk menandai Hadir / Tepat Waktu / Terlambat / Tidak Hadir"
                                >
                                    <UserCheck className="size-3.5" />
                                    Ubah Kehadiran
                                </button>
                            </>
                        )}
                        {is_super_admin && presenceMode && (
                            <span className="inline-flex items-center gap-1 rounded-md border border-emerald-200 bg-emerald-50/60 p-0.5 dark:border-emerald-900 dark:bg-emerald-950/30">
                                {PRESENCE_BRUSHES.map(
                                    ({ value, label, active }) => (
                                        <button
                                            key={value}
                                            type="button"
                                            aria-pressed={
                                                presenceBrush === value
                                            }
                                            onClick={() =>
                                                setPresenceBrush(value)
                                            }
                                            className={cn(
                                                'rounded px-2 py-0.5 text-[12px] font-semibold transition',
                                                presenceBrush === value
                                                    ? active
                                                    : 'text-muted-foreground hover:bg-card',
                                            )}
                                        >
                                            {label}
                                        </button>
                                    ),
                                )}
                            </span>
                        )}
                        {is_super_admin &&
                            presenceMode &&
                            presenceBrush === 'terlambat' && (
                                <label className="inline-flex items-center gap-1.5 text-[12px] text-muted-foreground">
                                    <Input
                                        type="number"
                                        min={1}
                                        max={720}
                                        value={brushLate}
                                        onChange={(e) =>
                                            setBrushLate(e.target.value)
                                        }
                                        onBlur={() =>
                                            setBrushLate(
                                                String(brushLateMinutes),
                                            )
                                        }
                                        aria-label="Terlambat (menit)"
                                        className="h-7 w-16 px-2 text-[12px]"
                                    />
                                    menit
                                </label>
                            )}
                        {presenceMode ? (
                            <span className="ml-auto px-1.5 text-[11px] font-medium text-emerald-700 dark:text-emerald-400">
                                {
                                    PRESENCE_BRUSHES.find(
                                        (b) => b.value === presenceBrush,
                                    )?.hint
                                }{' '}
                                · klik kanan untuk isi jam
                            </span>
                        ) : (
                            <span className="ml-auto hidden px-1.5 text-[11px] text-muted-foreground lg:inline">
                                {is_super_admin
                                    ? 'Tip: tekan P/S/M/O/C/K/I/A untuk ganti kode · klik kanan sel untuk ubah kehadiran'
                                    : 'Tip: tekan huruf P/S/M/O/C/K/I/A untuk ganti kode'}
                            </span>
                        )}
                    </div>
                )}

                {totalEmployees === 0 ? (
                    <div className="rounded-lg border border-dashed border-border p-8 text-center text-sm text-muted-foreground">
                        Belum ada pegawai pada unit ini. Tambahkan lewat Master
                        Pegawai: isi <b>Regu (A–D)</b> untuk operator shift,
                        atau jabatan Project Leader / Koordinator untuk Non
                        Shift.
                    </div>
                ) : (
                    <div className="absensi-print flex flex-col gap-3">
                        <div className="text-center">
                            <p className="text-[15px] font-bold tracking-wide text-foreground uppercase">
                                Jadwal Kerja {unitName}
                            </p>
                            <p className="text-[12.5px] text-muted-foreground">
                                Periode {period_label}
                            </p>
                        </div>

                        <div className="absensi-scroll overflow-x-auto rounded-lg border border-border bg-card">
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
                                                    !d.is_weekend &&
                                                        !d.is_holiday &&
                                                        'text-foreground',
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
                                    {sections.map((section) => (
                                        <SectionRows
                                            key={section.key}
                                            section={section}
                                            dataColumns={
                                                days.length +
                                                recapCodes.length +
                                                3
                                            }
                                        >
                                            {section.employees.map(
                                                (employee) => {
                                                    const {
                                                        counts,
                                                        percent,
                                                        hadir,
                                                        tidakHadir,
                                                        days: statusByDay,
                                                    } = recapOf(employee.id);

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
                                                                {employee.nip ??
                                                                    '—'}
                                                            </td>
                                                            <td
                                                                className="max-w-36 truncate border border-border px-1.5"
                                                                title={
                                                                    employee.position ??
                                                                    ''
                                                                }
                                                            >
                                                                {employee.position ??
                                                                    '—'}
                                                            </td>
                                                            <td className="sticky left-8 z-10 border border-border bg-card px-1.5 whitespace-nowrap group-hover:bg-muted">
                                                                <span className="font-medium">
                                                                    {
                                                                        employee.name
                                                                    }
                                                                </span>
                                                                {employee.regu && (
                                                                    <span className="ml-1.5 rounded bg-primary/10 px-1 text-[10px] font-semibold text-primary">
                                                                        Regu{' '}
                                                                        {
                                                                            employee.regu
                                                                        }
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
                                                                    cells[
                                                                        employee
                                                                            .id
                                                                    ]?.[d.day];
                                                                const status =
                                                                    statusByDay[
                                                                        d.day
                                                                    ];
                                                                const presence =
                                                                    employee
                                                                        .presence?.[
                                                                        d.day
                                                                    ];
                                                                const note =
                                                                    employee
                                                                        .notes?.[
                                                                        d.day
                                                                    ];

                                                                return (
                                                                    <td
                                                                        key={
                                                                            d.day
                                                                        }
                                                                        onPointerDown={(
                                                                            e,
                                                                        ) => {
                                                                            if (
                                                                                is_super_admin &&
                                                                                presenceMode
                                                                            ) {
                                                                                e.preventDefault();

                                                                                if (
                                                                                    e.button !==
                                                                                    0
                                                                                ) {
                                                                                    return;
                                                                                }

                                                                                presenceDragging.current = true;
                                                                                markPresence(
                                                                                    employee,
                                                                                    d,
                                                                                );

                                                                                return;
                                                                            }

                                                                            // Right-click only opens the dialog; it never paints.
                                                                            if (
                                                                                !can_write ||
                                                                                e.button !==
                                                                                    0
                                                                            ) {
                                                                                return;
                                                                            }

                                                                            e.preventDefault();
                                                                            painting.current = true;
                                                                            paint(
                                                                                employee.id,
                                                                                d.day,
                                                                            );
                                                                        }}
                                                                        onPointerEnter={() => {
                                                                            if (
                                                                                is_super_admin &&
                                                                                presenceMode &&
                                                                                presenceDragging.current
                                                                            ) {
                                                                                markPresence(
                                                                                    employee,
                                                                                    d,
                                                                                );

                                                                                return;
                                                                            }

                                                                            if (
                                                                                can_write &&
                                                                                !presenceMode &&
                                                                                painting.current
                                                                            ) {
                                                                                paint(
                                                                                    employee.id,
                                                                                    d.day,
                                                                                );
                                                                            }
                                                                        }}
                                                                        onContextMenu={(
                                                                            e,
                                                                        ) => {
                                                                            if (
                                                                                !is_super_admin
                                                                            ) {
                                                                                return;
                                                                            }

                                                                            e.preventDefault();
                                                                            openPresenceDialog(
                                                                                employee,
                                                                                d,
                                                                            );
                                                                        }}
                                                                        title={cellTitle(
                                                                            code,
                                                                            status,
                                                                            presence,
                                                                            note,
                                                                            is_super_admin,
                                                                        )}
                                                                        className={cn(
                                                                            'relative h-7 border border-border p-0 text-center text-[10px] font-bold',
                                                                            status ===
                                                                                'tidak_hadir' &&
                                                                                'outline-2 -outline-offset-2 outline-rose-600',
                                                                            cellStyle(
                                                                                code,
                                                                            ),
                                                                            !code &&
                                                                                (d.is_holiday
                                                                                    ? 'bg-red-50'
                                                                                    : d.is_weekend
                                                                                      ? 'bg-amber-50'
                                                                                      : ''),
                                                                            is_super_admin &&
                                                                                presenceMode
                                                                                ? canMarkPresence(
                                                                                      employee,
                                                                                      d,
                                                                                  )
                                                                                    ? 'cursor-pointer hover:outline-2 hover:-outline-offset-2 hover:outline-emerald-600'
                                                                                    : 'cursor-not-allowed'
                                                                                : can_write &&
                                                                                      'cursor-pointer hover:outline-2 hover:-outline-offset-2 hover:outline-primary',
                                                                            presencePending.has(
                                                                                `${employee.id}-${d.day}`,
                                                                            ) &&
                                                                                'animate-pulse outline-2 -outline-offset-2 outline-emerald-500',
                                                                        )}
                                                                    >
                                                                        {code ??
                                                                            ''}
                                                                        {note && (
                                                                            // Set by an approved pengajuan (izin / sakit / cuti / tukar shift).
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
                                                            {recapCodes.map(
                                                                (r) => (
                                                                    <td
                                                                        key={
                                                                            r.code
                                                                        }
                                                                        className="border border-border text-center tabular-nums"
                                                                    >
                                                                        {counts[
                                                                            r
                                                                                .code
                                                                        ] ?? 0}
                                                                    </td>
                                                                ),
                                                            )}
                                                            <td className="border border-border bg-emerald-50 text-center font-semibold text-emerald-800 tabular-nums">
                                                                {hadir}
                                                            </td>
                                                            <td
                                                                className={cn(
                                                                    'border border-border text-center font-semibold tabular-nums',
                                                                    tidakHadir >
                                                                        0
                                                                        ? 'bg-rose-50 text-rose-700'
                                                                        : 'text-muted-foreground',
                                                                )}
                                                            >
                                                                {tidakHadir}
                                                            </td>
                                                            <td
                                                                className={cn(
                                                                    'border border-border px-1 text-center font-semibold tabular-nums',
                                                                    percent ===
                                                                        null
                                                                        ? 'text-muted-foreground'
                                                                        : percent >=
                                                                            70
                                                                          ? 'bg-emerald-50 text-emerald-700'
                                                                          : 'bg-rose-50 text-rose-700',
                                                                )}
                                                            >
                                                                {percent ===
                                                                null
                                                                    ? '—'
                                                                    : `${percent}%`}
                                                            </td>
                                                        </tr>
                                                    );
                                                },
                                            )}
                                        </SectionRows>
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
                                                    {dayTotals[r.code]?.[
                                                        d.day
                                                    ] ?? 0}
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
                                                    STATUS_META[key].className,
                                                )}
                                            >
                                                {STATUS_META[key].mark}
                                            </span>
                                            {STATUS_META[key].label}
                                        </span>
                                    ))}
                                </div>
                                <p className="text-[10.5px] text-muted-foreground">
                                    % Hadir = jadwal kerja (P/S/M) yang diabsen
                                    ÷ jadwal kerja yang sudah lewat.
                                </p>
                            </div>
                            <div className="flex flex-col gap-1 rounded-lg border border-border bg-card p-3">
                                <p className="font-semibold text-foreground">
                                    Jam Kerja
                                </p>
                                <p className="text-muted-foreground">Shift:</p>
                                {shiftCodes.map((c) => (
                                    <p key={c.code}>
                                        {c.label}: {c.jam_mulai?.slice(0, 5)} –{' '}
                                        {c.jam_selesai?.slice(0, 5)} WITA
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
                                    Pola Regu (Isi Otomatis)
                                </p>
                                {patterns.map((p) => (
                                    <p key={p.regu}>
                                        <span className="font-semibold">
                                            Regu {p.regu}:
                                        </span>{' '}
                                        <span className="text-muted-foreground">
                                            {p.sequence}
                                        </span>
                                    </p>
                                ))}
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
                    </div>
                )}
            </div>

            {generateDialog}
            {resetDialog}
            {presenceDialog}
        </>
    );
}

function SectionRows({
    section,
    dataColumns,
    children,
}: {
    section: Section;
    dataColumns: number;
    children: ReactNode;
}) {
    return (
        <>
            <tr>
                <td
                    colSpan={4}
                    className="sticky left-0 z-10 border border-border bg-neutral-900 px-2 py-1 text-[11px] font-bold tracking-wider text-white uppercase"
                >
                    {section.label}{' '}
                    <span className="font-normal text-white/60">
                        · {section.employees.length} orang
                    </span>
                </td>
                <td
                    colSpan={dataColumns}
                    className="border border-border bg-neutral-900"
                />
            </tr>
            {section.employees.length === 0 ? (
                <tr>
                    <td
                        colSpan={4 + dataColumns}
                        className="border border-border px-3 py-3 text-center text-muted-foreground"
                    >
                        {section.key === 'shift'
                            ? 'Belum ada operator ber-regu pada unit ini.'
                            : 'Belum ada Project Leader / Koordinator pada unit ini.'}
                    </td>
                </tr>
            ) : (
                children
            )}
        </>
    );
}

/**
 * Phone layout: no table. Pick a date from the strip, then tap a code on each
 * employee's card. Shares state (cells, save, isi otomatis) with the sheet.
 */
function AbsensiMobile({
    filters,
    options,
    period_label,
    days,
    sections,
    codes,
    can_write,
    is_super_admin = false,
    onEditPresence,
    cells,
    onSetCode,
    percentOf,
    statusOf,
    changeCount,
    saving,
    onSave,
    onGenerate,
    onReset,
    onVisit,
    selectedDay,
    onSelectDay,
    generateDialog,
    exportActions,
}: Pick<
    Props,
    | 'filters'
    | 'options'
    | 'period_label'
    | 'days'
    | 'sections'
    | 'codes'
    | 'can_write'
    | 'is_super_admin'
> & {
    onEditPresence?: (employee: Employee, day: Day) => void;
    cells: Cells;
    onSetCode: (employeeId: number, day: number, code: string) => void;
    percentOf: (employeeId: number) => number | null;
    /** Attendance status (from the presensi) of an employee on a day. */
    statusOf: (employeeId: number, day: number) => AttendanceStatus | undefined;
    changeCount: number;
    saving: boolean;
    onSave: () => void;
    onGenerate: () => void;
    onReset: () => void;
    onVisit: (
        patch: Partial<Props['filters']>,
        query?: { day?: number },
    ) => void;
    selectedDay: number;
    onSelectDay: (day: number) => void;
    generateDialog: ReactNode;
    /** PDF / Excel export buttons. */
    exportActions: ReactNode;
}) {
    const day = days.find((d) => d.day === selectedDay) ?? days[0];
    const employees = sections.flatMap((s) => s.employees);
    const filledOn = (d: number) =>
        employees.filter((e) => cells[e.id]?.[d]).length;

    /** Another day; one outside this month opens its month on that day. */
    const openDate = (date: string) => {
        const [year, month, dayOfMonth] = date.split('-').map(Number);

        if (year === filters.year && month === filters.month) {
            onSelectDay(dayOfMonth);
        } else {
            onVisit({ year, month }, { day: dayOfMonth });
        }
    };
    const selectedDate = dateOf(filters.year, filters.month, day.day);

    return (
        <>
            <Head title="Jadwal Shift" />
            <div
                className={cn('flex flex-col gap-3 p-4', can_write && 'pb-28')}
            >
                <PageHeader
                    title="Jadwal Shift"
                    description="Pilih tanggal, lalu ketuk kode untuk setiap pegawai."
                />
                {exportActions}

                <div className="flex flex-col gap-3 rounded-xl border border-border bg-card p-3">
                    <OperasiSelect
                        label="Unit"
                        value={String(filters.unit_id)}
                        onChange={(value) =>
                            onVisit({ unit_id: Number(value) })
                        }
                        options={options.units.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))}
                        className="w-full"
                    />
                    <div className="flex items-center gap-2">
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() => openDate(addDays(selectedDate, -1))}
                            aria-label="Hari sebelumnya"
                        >
                            <ChevronLeft className="size-4" />
                        </Button>
                        <label className="relative min-w-0 flex-1 rounded-lg py-0.5 text-center transition focus-within:ring-2 focus-within:ring-ring active:bg-muted">
                            <span
                                className={cn(
                                    'flex items-center justify-center gap-1.5 text-[15px] font-semibold',
                                    day.is_holiday
                                        ? 'text-red-600 dark:text-red-400'
                                        : 'text-foreground',
                                )}
                            >
                                <CalendarDays className="size-4 shrink-0 text-muted-foreground" />
                                <span className="truncate">
                                    {day.name}, {day.day} {period_label}
                                </span>
                            </span>
                            <span className="block text-[12px] text-muted-foreground">
                                {filledOn(day.day)}/{employees.length} terisi
                            </span>
                            <input
                                type="date"
                                aria-label="Pilih tanggal"
                                value={selectedDate}
                                onChange={(e) =>
                                    e.target.value >= '2000-01-01' &&
                                    openDate(e.target.value)
                                }
                                onClick={(e) => {
                                    try {
                                        e.currentTarget.showPicker?.();
                                    } catch {
                                        // Without it the field opens its own calendar.
                                    }
                                }}
                                className="absolute inset-0 size-full cursor-pointer opacity-0"
                            />
                        </label>
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() => openDate(addDays(selectedDate, 1))}
                            aria-label="Hari berikutnya"
                        >
                            <ChevronRight className="size-4" />
                        </Button>
                    </div>
                    {day.is_holiday && (
                        <p className="text-center text-[12px] font-medium text-red-600">
                            Libur nasional: {day.holiday}
                        </p>
                    )}
                </div>

                {employees.length === 0 && (
                    <p className="rounded-xl border border-dashed border-border p-6 text-center text-[13px] text-muted-foreground">
                        Belum ada pegawai pada unit ini.
                    </p>
                )}

                {sections
                    .filter((section) => section.employees.length > 0)
                    .map((section) => (
                        <div key={section.key} className="flex flex-col gap-2">
                            <p className="px-0.5 text-[11.5px] font-semibold tracking-wide text-muted-foreground uppercase">
                                {section.label} · {section.employees.length}{' '}
                                orang
                            </p>
                            {section.employees.map((employee) => {
                                const current =
                                    cells[employee.id]?.[day.day] ?? '';
                                const percent = percentOf(employee.id);
                                const status = statusOf(employee.id, day.day);
                                const presence = employee.presence?.[day.day];
                                const note = employee.notes?.[day.day];

                                return (
                                    <div
                                        key={employee.id}
                                        className="list-rise flex flex-col gap-2.5 rounded-xl border border-border bg-card p-3"
                                    >
                                        {note && (
                                            <p className="-mb-1 rounded-md bg-violet-500/10 px-2 py-1 text-[11.5px] text-violet-700 dark:text-violet-400">
                                                {note}
                                            </p>
                                        )}
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="truncate text-[14px] font-semibold text-foreground">
                                                    {employee.name}
                                                </p>
                                                <p className="truncate text-[11.5px] text-muted-foreground">
                                                    {employee.regu
                                                        ? `Regu ${employee.regu}${employee.is_shift_leader ? ' (Leader Shift)' : ''} · `
                                                        : ''}
                                                    {employee.position ?? '—'}
                                                    {percent !== null &&
                                                        ` · Hadir ${percent}%`}
                                                </p>
                                                {status && (
                                                    <p className="mt-1 inline-flex items-center gap-1.5 text-[11.5px] font-medium">
                                                        <span
                                                            className={cn(
                                                                'inline-flex size-4 items-center justify-center rounded-full text-[9px] leading-none font-bold',
                                                                STATUS_META[
                                                                    status
                                                                ].className,
                                                            )}
                                                        >
                                                            {
                                                                STATUS_META[
                                                                    status
                                                                ].mark
                                                            }
                                                        </span>
                                                        {
                                                            STATUS_META[status]
                                                                .label
                                                        }
                                                        {presence &&
                                                            ` · ${presence.in}${presence.out ? `–${presence.out}` : ''}`}
                                                    </p>
                                                )}
                                                {is_super_admin &&
                                                    onEditPresence && (
                                                        <div className="mt-1.5">
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() =>
                                                                    onEditPresence(
                                                                        employee,
                                                                        day,
                                                                    )
                                                                }
                                                                className="h-7 gap-1 px-2 text-[11.5px]"
                                                            >
                                                                <UserCheck className="size-3.5 text-emerald-600" />
                                                                Ubah Kehadiran
                                                            </Button>
                                                        </div>
                                                    )}
                                            </div>
                                            <span
                                                className={cn(
                                                    'inline-flex h-8 min-w-12 shrink-0 items-center justify-center rounded-lg border border-border px-2 text-[12px] font-bold',
                                                    current
                                                        ? cellStyle(current)
                                                        : 'text-muted-foreground',
                                                )}
                                            >
                                                {current || '—'}
                                            </span>
                                        </div>
                                        {can_write && (
                                            <div className="grid grid-cols-4 gap-1.5">
                                                {codes.map((c) => {
                                                    const active =
                                                        current === c.code;

                                                    return (
                                                        <button
                                                            key={c.code}
                                                            type="button"
                                                            onClick={() =>
                                                                onSetCode(
                                                                    employee.id,
                                                                    day.day,
                                                                    active
                                                                        ? ''
                                                                        : c.code,
                                                                )
                                                            }
                                                            className={cn(
                                                                'flex flex-col items-center rounded-lg border py-1.5 transition active:scale-95',
                                                                active
                                                                    ? cn(
                                                                          cellStyle(
                                                                              c.code,
                                                                          ),
                                                                          'border-transparent ring-2 ring-primary ring-offset-1',
                                                                      )
                                                                    : 'border-border bg-background',
                                                            )}
                                                        >
                                                            <span className="text-[12px] leading-tight font-bold">
                                                                {c.code}
                                                            </span>
                                                            <span
                                                                className={cn(
                                                                    'text-[9.5px] leading-tight',
                                                                    active
                                                                        ? 'opacity-90'
                                                                        : 'text-muted-foreground',
                                                                )}
                                                            >
                                                                {c.label}
                                                            </span>
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    ))}
            </div>

            {can_write && (
                <div className="fixed inset-x-0 bottom-0 z-30 grid grid-cols-3 gap-2 border-t border-border bg-background/95 p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur">
                    <Button size="lg" variant="outline" onClick={onReset}>
                        <RotateCcw className="size-4 text-rose-600" />
                        Reset
                    </Button>
                    <Button size="lg" variant="outline" onClick={onGenerate}>
                        <Sparkles className="size-4" />
                        Isi Otomatis
                    </Button>
                    <Button
                        size="lg"
                        onClick={onSave}
                        disabled={changeCount === 0 || saving}
                    >
                        <Save className="size-4" />
                        {saving
                            ? 'Menyimpan…'
                            : changeCount > 0
                              ? `Simpan (${changeCount})`
                              : 'Tersimpan'}
                    </Button>
                </div>
            )}

            {generateDialog}
        </>
    );
}

AbsensiPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Jadwal Shift', href: absensi.index() },
    ],
};

/** Small corner mark of the attendance status on a schedule cell. */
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
    isSuperAdmin = false,
): string {
    const parts = [code ? `Jadwal: ${code}` : 'Tidak dijadwalkan'];

    if (note) {
        parts.push(note);
    }

    if (status) {
        parts.push(STATUS_META[status].label);
    }

    if (presence) {
        parts.push(
            `Masuk ${presence.in}${presence.out ? ` · Pulang ${presence.out}` : ' · belum pulang'}${presence.late ? ` · terlambat ${presence.late} mnt` : ''}`,
        );

        if (presence.note) {
            parts.push(`Catatan: ${presence.note}`);
        }
    }

    if (isSuperAdmin) {
        parts.push(
            'Ubah Kehadiran: klik / seret untuk Hadir, Tepat Waktu, Terlambat, atau Tidak Hadir · klik kanan untuk isi jam (Super Admin)',
        );
    }

    return parts.join('\n');
}
