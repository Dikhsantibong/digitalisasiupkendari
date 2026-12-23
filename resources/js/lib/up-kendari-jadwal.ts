/** Shared shapes & week helpers of the yearly UP Kendari jadwal (App\Support\UpKendariJadwal). */

export type JadwalStatus = 'rencana' | 'realisasi';

export type JadwalActivity = { week: string; label: string };

export type JadwalDocument = {
    nomor: string;
    tanggal_terbit: string;
    revisi: string;
    halaman: string;
};

export type JadwalSettings = {
    five_week_months: number[];
    red_weeks: string[];
    activities: JadwalActivity[];
    document: JadwalDocument;
    items: string[];
};

export type JadwalRow = {
    unit_id: number;
    no: number;
    name: string;
    group: string;
    lama_perjalanan: string;
    rencana: string[];
    realisasi: string[];
};

export type JadwalDefinition = {
    key: string;
    title: string;
    heading: string[];
    colors: {
        header: string;
        separator: string;
        rencana: string;
        realisasi: string;
        rencana_label: string | null;
        realisasi_label: string | null;
    };
    travel_column: boolean;
    status_column: boolean;
    document_box: boolean;
    activities: boolean;
    has_items: boolean;
};

export type JadwalSheet = {
    year: number;
    settings: JadwalSettings;
    rows: JadwalRow[];
};

export type JadwalWeek = {
    /** "{month}-{week}", as stored. */
    key: string;
    month: number;
    week: number;
};

export const MONTHS = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'Nopember',
    'Desember',
];

export const STATUSES: JadwalStatus[] = ['rencana', 'realisasi'];

export const DOCUMENT_LABELS: [keyof JadwalDocument, string][] = [
    ['nomor', 'Nomor Dokumen'],
    ['tanggal_terbit', 'Tanggal Terbit'],
    ['revisi', 'Revisi'],
    ['halaman', 'Halaman'],
];

export function weeksInMonth(month: number, fiveWeekMonths: number[]): number {
    return fiveWeekMonths.includes(month) ? 5 : 4;
}

/** Every week column of the year, in order. */
export function jadwalWeeks(fiveWeekMonths: number[]): JadwalWeek[] {
    return MONTHS.flatMap((_, index) =>
        Array.from(
            { length: weeksInMonth(index + 1, fiveWeekMonths) },
            (__, week) => ({
                key: `${index + 1}-${week + 1}`,
                month: index + 1,
                week: week + 1,
            }),
        ),
    );
}

/** "M2 Maret" of "3-2". */
export function weekLabel(key: string): string {
    const [month, week] = key.split('-').map(Number);

    return `M${week} ${MONTHS[month - 1]}`;
}

const weekOrder = (key: string): number => {
    const [month, week] = key.split('-').map(Number);

    return month * 10 + week;
};

export function sortWeeks(keys: string[]): string[] {
    return [...keys].sort((a, b) => weekOrder(a) - weekOrder(b));
}

/** The week added, or taken off when it is already there. */
export function toggleWeek(keys: string[], key: string): string[] {
    return keys.includes(key)
        ? keys.filter((item) => item !== key)
        : sortWeeks([...keys, key]);
}

/** The rows per Unit Layanan, in their order. */
export function groupRows(
    rows: JadwalRow[],
): { group: string; rows: JadwalRow[] }[] {
    const groups: { group: string; rows: JadwalRow[] }[] = [];

    for (const row of rows) {
        const last = groups[groups.length - 1];

        if (last && last.group === row.group) {
            last.rows.push(row);
        } else {
            groups.push({ group: row.group, rows: [row] });
        }
    }

    return groups;
}

/** Why the settings cannot be used with this plan (it would hide filled weeks), or null. */
export function settingsConflict(
    settings: JadwalSettings,
    rows: JadwalRow[],
): string | null {
    const weeks = new Set(
        jadwalWeeks(settings.five_week_months).map((week) => week.key),
    );
    const planned = new Set(
        rows.flatMap((row) => [...row.rencana, ...row.realisasi]),
    );
    const lost = [
        ...planned,
        ...settings.activities.map((activity) => activity.week),
    ].find((week) => !weeks.has(week));

    if (lost) {
        return `${weekLabel(lost)} masih terisi. Kosongkan dulu sebelum minggu ke-5 bulan itu dihilangkan.`;
    }

    const taken = settings.activities.find((activity) =>
        planned.has(activity.week),
    );

    return taken
        ? `${weekLabel(taken.week)} masih berisi rencana atau realisasi unit. Kosongkan dulu, atau pilih minggu lain untuk kegiatan ini.`
        : null;
}
