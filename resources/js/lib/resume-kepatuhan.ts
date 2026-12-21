/**
 * Rincian "yang belum diinput" of one employee in the Resume Statistik, in the
 * same wording as the Kepatuhan WhatsApp message (user, 2026-12-21): day ·
 * machines · empty hours as ranges, machines sharing the same day / shift /
 * hours on one line, lembar mutasi per day with its shifts, jadwal tasks and
 * monthly jadwal not made yet. Also the text to copy into WhatsApp.
 */

export type ResumeKepatuhanInput = {
    jadwal: {
        tidak: number;
        tidak_list: {
            date: string;
            module: string;
            label: string;
            title: string;
        }[];
    };
    logsheet: {
        jam_kosong: number;
        status_kosong: number;
        tidak_list: {
            date: string;
            shift: string;
            machine: string;
            sheet: string;
            slots: string[];
        }[];
        status_list: { date: string; shift: string; machine: string }[];
    } | null;
    mutasi?: {
        wajib: number;
        kosong: number;
        list: {
            date: string;
            shift: string;
            status: string;
            status_label: string;
            role: string;
        }[];
    } | null;
    penjadwalan?: { module: string; label: string }[];
};

export type MissedGroup = {
    key: 'logsheet' | 'status' | 'mutasi' | 'jadwal' | 'penjadwalan';
    title: string;
    /** The real count (hours, shifts, tasks), not the number of lines. */
    count: number;
    unit: string;
    lines: string[];
};

const DAYS = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
const MONTHS = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'Mei',
    'Jun',
    'Jul',
    'Agu',
    'Sep',
    'Okt',
    'Nov',
    'Des',
];
const SHIFT_NAMES: Record<string, string> = {
    P: 'Pagi',
    S: 'Sore',
    M: 'Malam',
    pagi: 'Pagi',
    sore: 'Sore',
    malam: 'Malam',
};
const SHIFT_ORDER = ['Pagi', 'Sore', 'Malam'];

/** "2026-12-14" → "Sen, 14 Des". */
export function dayLabel(date: string): string {
    const [year, month, day] = date.split('-').map(Number);

    if (!year || !month || !day) {
        return date;
    }

    const weekday = new Date(Date.UTC(year, month - 1, day)).getUTCDay();

    return `${DAYS[weekday]}, ${day} ${MONTHS[month - 1]}`;
}

export function shiftName(shift: string): string {
    return SHIFT_NAMES[shift] ?? shift;
}

/** ["08:00","09:00","10:00","14:00"] → "08.00–10.00, 14.00". */
export function hourRanges(slots: string[]): string {
    const minutes = [
        ...new Set(
            slots.map((slot) => {
                const [h, m] = slot.split(':').map(Number);

                return (h || 0) * 60 + (m || 0);
            }),
        ),
    ].sort((a, b) => a - b);
    const label = (m: number) =>
        `${String(Math.floor(m / 60)).padStart(2, '0')}.${String(m % 60).padStart(2, '0')}`;
    const ranges: [number, number][] = [];

    for (const minute of minutes) {
        const last = ranges[ranges.length - 1];

        if (last && minute - last[1] === 60) {
            last[1] = minute;
        } else {
            ranges.push([minute, minute]);
        }
    }

    return ranges
        .map(([a, b]) => (a === b ? label(a) : `${label(a)}–${label(b)}`))
        .join(', ');
}

/** Lines that share a key are merged, naming every subject (machines / shifts). */
function merge<T>(
    rows: T[],
    keyOf: (row: T) => string,
    subjectOf: (row: T) => string,
    lineOf: (row: T, subjects: string[]) => string,
    sortSubjects?: (a: string, b: string) => number,
): string[] {
    const groups = new Map<string, { row: T; subjects: string[] }>();

    for (const row of rows) {
        const key = keyOf(row);
        const group = groups.get(key) ?? { row, subjects: [] };
        const subject = subjectOf(row);

        if (!group.subjects.includes(subject)) {
            group.subjects.push(subject);
        }

        groups.set(key, group);
    }

    return [...groups.values()].map(({ row, subjects }) =>
        lineOf(row, sortSubjects ? [...subjects].sort(sortSubjects) : subjects),
    );
}

type LogsheetRow = NonNullable<
    ResumeKepatuhanInput['logsheet']
>['tidak_list'][number];

/**
 * One line per day · shift · machines: machines missing the same lembar and
 * hours share a line, and the lembar of those machines follow each other
 * ("CCR 1 & CCR 2 jam 08.00–15.00; Lokal 04 jam 09.00, 11.00").
 */
function logsheetLines(rows: LogsheetRow[]): string[] {
    const sorted = [...rows].sort((a, b) => a.date.localeCompare(b.date));
    const bySheet = new Map<string, { row: LogsheetRow; machines: string[] }>();

    for (const row of sorted) {
        const key = `${row.date}|${row.shift}|${row.sheet}|${row.slots.join(',')}`;
        const group = bySheet.get(key) ?? { row, machines: [] };

        if (!group.machines.includes(row.machine)) {
            group.machines.push(row.machine);
        }

        bySheet.set(key, group);
    }

    const lines = new Map<
        string,
        {
            date: string;
            shift: string;
            machines: string[];
            sheets: Map<string, string[]>;
        }
    >();

    for (const { row, machines } of bySheet.values()) {
        const key = `${row.date}|${row.shift}|${machines.join(',')}`;
        const line = lines.get(key) ?? {
            date: row.date,
            shift: row.shift,
            machines,
            sheets: new Map<string, string[]>(),
        };
        const hours = hourRanges(row.slots);
        const sheets = line.sheets.get(hours) ?? [];

        if (row.sheet && row.sheet !== 'Logsheet') {
            sheets.push(row.sheet);
        }

        line.sheets.set(hours, sheets);
        lines.set(key, line);
    }

    return [...lines.values()].map((line) => {
        const sheets = [...line.sheets.entries()]
            .map(([hours, names]) =>
                names.length > 0
                    ? `${names.join(' & ')} jam ${hours}`
                    : `jam ${hours}`,
            )
            .join('; ');

        return `${dayLabel(line.date)} · shift ${shiftName(line.shift)} · ${line.machines.join(', ')} · ${sheets}`;
    });
}

export function missedGroups(kepatuhan: ResumeKepatuhanInput): MissedGroup[] {
    const groups: MissedGroup[] = [];
    const { jadwal, logsheet, mutasi, penjadwalan } = kepatuhan;

    if (logsheet) {
        groups.push({
            key: 'logsheet',
            title: 'Logsheet belum diinput',
            count: logsheet.jam_kosong,
            unit: 'jam',
            lines: logsheetLines(logsheet.tidak_list),
        });
        groups.push({
            key: 'status',
            title: 'Status mesin belum dicatat',
            count: logsheet.status_kosong,
            unit: 'mesin × shift',
            lines: merge(
                [...logsheet.status_list].sort((a, b) =>
                    a.date.localeCompare(b.date),
                ),
                (row) => `${row.date}|${row.shift}`,
                (row) => row.machine,
                (row, machines) =>
                    `${dayLabel(row.date)} · shift ${shiftName(row.shift)} · ${machines.join(', ')}`,
            ),
        });
    }

    if (mutasi) {
        groups.push({
            key: 'mutasi',
            title: 'Lembar mutasi belum lengkap',
            count: mutasi.list.length,
            unit: 'lembar',
            lines: merge(
                [...mutasi.list].sort((a, b) => a.date.localeCompare(b.date)),
                (row) => `${row.date}|${row.status}|${row.role}`,
                (row) => shiftName(row.shift),
                (row, shifts) =>
                    `${dayLabel(row.date)} · shift ${shifts.join(', ')} · ${row.status_label.toLowerCase()} (sebagai ${row.role})`,
                (a, b) => SHIFT_ORDER.indexOf(a) - SHIFT_ORDER.indexOf(b),
            ),
        });
    }

    groups.push({
        key: 'jadwal',
        title: 'Tugas terjadwal belum diinput',
        count: jadwal.tidak,
        unit: 'tugas',
        lines: jadwal.tidak_list.map(
            (row) => `${dayLabel(row.date)} · ${row.module} · ${row.title}`,
        ),
    });

    if (penjadwalan && penjadwalan.length > 0) {
        groups.push({
            key: 'penjadwalan',
            title: 'Jadwal bulanan belum dibuat',
            count: penjadwalan.length,
            unit: 'jadwal',
            lines: penjadwalan.map((row) => `${row.module} · ${row.label}`),
        });
    }

    return groups;
}

/** Lines per group in the WhatsApp text before "dan N lainnya". */
const MAX_LINES = 20;

/** A polite personal reminder with every detail, ready to paste into WhatsApp. */
export function resumeWhatsappText(
    name: string,
    unitName: string,
    periodLabel: string,
    groups: MissedGroup[],
    pageUrl: string,
): string {
    const open = groups.filter((group) => group.count > 0);
    const lines = [
        '*PENGINGAT KELENGKAPAN INPUT*',
        `Nama: ${name}`,
        `Unit: ${unitName}`,
        `Periode: ${periodLabel}`,
        '',
    ];

    if (open.length === 0) {
        lines.push(
            `Yth. Bapak/Ibu ${name}, seluruh input pada periode ini sudah lengkap. Terima kasih atas kerja keras dan kerja samanya 🙏`,
            '',
            `Detail: ${pageUrl}`,
        );

        return lines.join('\n');
    }

    lines.push(
        `Yth. Bapak/Ibu ${name},`,
        'Dengan hormat, berikut beberapa input yang belum diisi pada periode ini. Mohon bantuannya untuk dapat dilengkapi:',
        '',
    );

    for (const group of open) {
        lines.push(`*${group.title} (${group.count} ${group.unit}):*`);
        group.lines
            .slice(0, MAX_LINES)
            .forEach((line) => lines.push(`- ${line}`));

        if (group.lines.length > MAX_LINES) {
            lines.push(
                `- … dan ${group.lines.length - MAX_LINES} lainnya (lihat aplikasi)`,
            );
        }

        lines.push('');
    }

    lines.push(
        'Apabila sudah diinput atau ada kendala, mohon dapat diinformasikan. Terima kasih atas perhatian dan kerja samanya 🙏',
        '',
        `Detail: ${pageUrl}`,
    );

    return lines.join('\n');
}
