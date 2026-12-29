import type { NotificationCode } from '@/lib/notification-text';

/** The props of Administrasi → Pengaturan Notifikasi, shared by its dialogs. */
export type SettingField = {
    key: string;
    type: 'time' | 'number';
    label: string;
    unit: string;
    value: number | string;
    default: number | string;
    min: number | string;
    max: number | string;
};

export type SettingText = { title: string; body: string | null };

export type SettingMessage = {
    key: string;
    label: string;
    /** panel = inside the app, push = bell & phone, semua = both the same. */
    on: 'panel' | 'push' | 'semua';
    default: SettingText;
    value: SettingText;
};

export type Channel = 'panel' | 'bell' | 'push';

export type SettingAudience = {
    roles: string[];
    unit_ids: number[];
    except_ids: number[];
    copy_roles: string[];
    copy_user_ids: number[];
};

/** One built-in notification with what is set on it. */
export type NotificationSetting = {
    key: string;
    label: string;
    description: string;
    /** Shown as a panel inside the app. */
    panel: boolean;
    /** Sent to the bell and the phone. */
    push: boolean;
    switchable: boolean;
    active: boolean;
    fields: SettingField[];
    channels: Record<Channel, boolean>;
    audience: SettingAudience;
    codes: NotificationCode[];
    messages: SettingMessage[];
};

export type SettingGroup = { label: string; reminders: NotificationSetting[] };

export type Option<V extends string | number> = {
    value: V;
    label: string;
    detail: string | null;
};

export type RecipientOptions = {
    roles: Option<string>[];
    units: Option<number>[];
    users: Option<number>[];
};

export type OwnAudience = {
    all: boolean;
    roles: string[];
    unit_ids: number[];
    user_ids: number[];
    except_ids: number[];
    on_duty: boolean;
};

export type Frequency = 'manual' | 'sekali' | 'harian' | 'mingguan' | 'bulanan';

export type Tone = 'info' | 'penting' | 'darurat';

/** A notification the Super Admin wrote himself. */
export type OwnNotification = {
    id: number;
    title: string;
    body: string;
    url: string | null;
    tone: Tone;
    audience: OwnAudience;
    send_bell: boolean;
    send_push: boolean;
    show_panel: boolean;
    panel_closable: boolean;
    panel_hours: number;
    frequency: Frequency;
    times: string[];
    days: number[];
    /** 0 = the last date of the month. */
    dates: number[];
    starts_on: string | null;
    ends_on: string | null;
    is_active: boolean;
    next_at: string | null;
    last_sent_at: string | null;
    last_sent_count: number;
    sending: boolean;
    created_by: string | null;
};

export type TextLimits = { title: number; body: number; own_body: number };

export const DAY_LABELS = [
    'Senin',
    'Selasa',
    'Rabu',
    'Kamis',
    'Jumat',
    'Sabtu',
    'Minggu',
];

export const FREQUENCY_LABELS: Record<Frequency, string> = {
    manual: 'Hanya saat ditekan Kirim',
    sekali: 'Sekali',
    harian: 'Setiap hari',
    mingguan: 'Setiap minggu',
    bulanan: 'Setiap bulan',
};

const DATE = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

const LIST = new Intl.ListFormat('id-ID');

/** "Senin, Rabu, dan Jumat". */
const listed = (parts: string[]) => LIST.format(parts);

const shortDate = (date: string) => DATE.format(new Date(`${date}T00:00:00`));

/** "Operator, Koordinator Operasi" or "Operator, Koordinator Operasi, +3". */
export function namesOf<V extends string | number>(
    values: V[],
    options: Option<V>[],
    shown = 2,
): string {
    const names = values.map(
        (value) =>
            options.find((option) => option.value === value)?.label ??
            'tidak aktif lagi',
    );

    return names.length > shown
        ? `${names.slice(0, shown).join(', ')}, +${names.length - shown}`
        : names.join(', ');
}

/** What was changed on the recipients of a built-in notification; empty = as built. */
export function describeSettingAudience(
    audience: SettingAudience,
    options: RecipientOptions,
): string {
    return [
        audience.roles.length > 0 &&
            `hanya ${namesOf(audience.roles, options.roles)}`,
        audience.unit_ids.length > 0 &&
            `hanya ${namesOf(audience.unit_ids, options.units)}`,
        audience.except_ids.length > 0 &&
            `kecuali ${namesOf(audience.except_ids, options.users)}`,
        audience.copy_roles.length + audience.copy_user_ids.length > 0 &&
            `tembusan ke ${[
                namesOf(audience.copy_roles, options.roles),
                namesOf(audience.copy_user_ids, options.users),
            ]
                .filter(Boolean)
                .join(', ')}`,
    ]
        .filter(Boolean)
        .join('; ');
}

export function describeOwnAudience(
    audience: OwnAudience,
    options: RecipientOptions,
): string {
    const chosen = [
        namesOf(audience.roles, options.roles),
        namesOf(audience.unit_ids, options.units),
    ].filter(Boolean);

    return [
        audience.all
            ? 'Semua akun'
            : [chosen.join(' di '), namesOf(audience.user_ids, options.users)]
                  .filter(Boolean)
                  .join(', '),
        audience.on_duty && 'yang masuk kerja hari itu',
        audience.except_ids.length > 0 &&
            `kecuali ${namesOf(audience.except_ids, options.users)}`,
    ]
        .filter(Boolean)
        .join(', ');
}

export function describeSchedule(
    notification: Pick<
        OwnNotification,
        'frequency' | 'times' | 'days' | 'dates' | 'starts_on' | 'ends_on'
    >,
): string {
    const { frequency, times, days, dates, starts_on, ends_on } = notification;

    if (frequency === 'manual') {
        return FREQUENCY_LABELS.manual;
    }

    const at = `pukul ${listed(times.map((time) => time.replace(':', '.')))} WITA`;

    if (frequency === 'sekali') {
        return `${starts_on ? shortDate(starts_on) : ''} ${at}`.trim();
    }

    const numbered = dates.filter((date) => date > 0).sort((a, b) => a - b);
    const when = {
        harian: 'Setiap hari',
        mingguan: `Setiap ${listed(days.map((day) => DAY_LABELS[day - 1]))}`,
        bulanan: `Setiap ${listed([
            ...numbered.map((date, i) => (i ? `${date}` : `tanggal ${date}`)),
            ...(dates.includes(0) ? ['tanggal terakhir'] : []),
        ])}`,
    }[frequency];

    return [
        `${when} ${at}`,
        starts_on && `mulai ${shortDate(starts_on)}`,
        ends_on && `sampai ${shortDate(ends_on)}`,
    ]
        .filter(Boolean)
        .join(', ');
}

export function describeChannels(
    channels: Partial<Record<Channel, boolean>>,
): string {
    const names = [
        channels.panel && 'panel',
        channels.bell && 'lonceng',
        channels.bell && channels.push && 'notifikasi HP',
    ].filter(Boolean) as string[];
    const text = names.join(', ') || 'tidak tampil di mana pun';

    return text.charAt(0).toUpperCase() + text.slice(1);
}
