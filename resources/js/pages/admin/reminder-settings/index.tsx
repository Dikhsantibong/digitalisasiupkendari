import { Head, router, usePoll } from '@inertiajs/react';
import {
    AlertTriangle,
    Copy,
    MoreVertical,
    Pencil,
    Plus,
    Send,
    SlidersHorizontal,
    Trash2,
} from 'lucide-react';
import { Fragment, useEffect, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { NotificationSettingDialog } from '@/components/notifications/notification-setting-dialog';
import { OwnNotificationDialog } from '@/components/notifications/own-notification-dialog';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { confirmAction, confirmDelete } from '@/lib/confirm-dialog';
import type {
    Channel,
    NotificationSetting,
    OwnNotification,
    RecipientOptions,
    SettingGroup,
    TextLimits,
} from '@/lib/notification-settings';
import {
    describeChannels,
    describeOwnAudience,
    describeSchedule,
    describeSettingAudience,
} from '@/lib/notification-settings';
import type { NotificationCode } from '@/lib/notification-text';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import customNotifications from '@/routes/admin/custom-notifications';
import reminderSettings from '@/routes/admin/reminder-settings';

type Props = {
    groups: SettingGroup[];
    event_groups: SettingGroup[];
    own: OwnNotification[];
    own_codes: NotificationCode[];
    options: RecipientOptions;
    limits: TextLimits;
    scheduler: { running: boolean; last_run_at: string | null };
    last_change: { at: string | null; by: string | null } | null;
};

type TabKey = 'pengingat' | 'kejadian' | 'buatan';

/**
 * Every notification of the application in one place (user, 2026-12-29: "bisa
 * di atur fleksibel, dari narasinya, akan dikirim ke user siapa"): the built-in
 * ones with their times, channels, texts and recipients, and the own ones.
 */
export default function ReminderSettingsPage(props: Props) {
    const [tab, setTab] = useState<TabKey>('pengingat');
    const compact = useCompactLayout();

    const activeCount = (groups: SettingGroup[]) => {
        const switchable = groups
            .flatMap((group) => group.reminders)
            .filter((setting) => setting.switchable);
        const on = switchable.filter((setting) => setting.active).length;

        return switchable.length > 0 ? `${on}/${switchable.length}` : null;
    };

    const pengingatCount = activeCount(props.groups);
    const kejadianCount = activeCount(props.event_groups);

    // `more` is left out on a phone, where all three tabs stay in sight.
    const tabs: {
        key: TabKey;
        label: string;
        more?: string;
        count?: string | null;
    }[] = [
        {
            key: 'pengingat',
            label: 'Pengingat',
            more: 'otomatis',
            count: pengingatCount,
        },
        {
            key: 'kejadian',
            label: 'Kejadian',
            more: '& persetujuan',
            count: kejadianCount,
        },
        {
            key: 'buatan',
            label:
                props.own.length > 0
                    ? `Buatan sendiri (${props.own.length})`
                    : 'Buatan sendiri',
        },
    ];

    return (
        <>
            <Head title="Pengaturan Notifikasi" />
            <div className="flex w-full flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Pengaturan Notifikasi"
                    description="Atur narasi, penerima, waktu, dan tempat tampil setiap notifikasi, atau buat notifikasi sendiri."
                />

                {!props.scheduler.running && (
                    <div
                        role="alert"
                        className="flex items-start gap-2.5 rounded-md border border-amber-300 bg-amber-50 px-3 py-2.5 text-[13px] text-amber-950 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100"
                    >
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                        <p>
                            Penjadwal server tidak berjalan
                            {props.scheduler.last_run_at &&
                                ` sejak ${props.scheduler.last_run_at}`}
                            , jadi lonceng dan notifikasi HP yang terjadwal
                            tidak terkirim. Panel di dalam aplikasi tetap
                            tampil.
                        </p>
                    </div>
                )}

                <div
                    role="tablist"
                    className="flex border-b border-border sm:gap-1"
                >
                    {tabs.map((item) => (
                        <button
                            key={item.key}
                            type="button"
                            role="tab"
                            aria-selected={tab === item.key}
                            onClick={() => setTab(item.key)}
                            className={cn(
                                '-mb-px min-h-11 grow cursor-pointer border-b-2 px-2 text-sm font-medium whitespace-nowrap sm:min-h-10 sm:grow-0 sm:px-3',
                                tab === item.key
                                    ? 'border-primary text-foreground'
                                    : 'border-transparent text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {item.label}
                            {item.more && (
                                <span className="max-sm:hidden">
                                    {' '}
                                    {item.more}
                                </span>
                            )}
                            {item.count && (
                                <span className="ml-1.5 hidden rounded bg-muted px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground tabular-nums sm:inline">
                                    {item.count}
                                </span>
                            )}
                        </button>
                    ))}
                </div>

                {tab === 'buatan' ? (
                    <OwnNotifications {...props} compact={compact} />
                ) : (
                    <BuiltIn
                        key={tab}
                        groups={
                            tab === 'pengingat'
                                ? props.groups
                                : props.event_groups
                        }
                        options={props.options}
                        limits={props.limits}
                        compact={compact}
                    />
                )}

                {tab !== 'buatan' && (
                    <p className="text-[12.5px] text-muted-foreground">
                        {props.last_change
                            ? `Terakhir diubah ${props.last_change.at} WITA${props.last_change.by ? ` oleh ${props.last_change.by}` : ''}.`
                            : 'Semua notifikasi memakai pengaturan bawaan.'}
                    </p>
                )}
            </div>
        </>
    );
}

function StatusPill({
    active,
    system = false,
}: {
    active: boolean;
    system?: boolean;
}) {
    if (system) {
        return (
            <span className="inline-flex items-center rounded border border-border bg-secondary px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground">
                Sistem
            </span>
        );
    }

    return (
        <span
            className={cn(
                'inline-flex items-center rounded border px-1.5 py-0.5 text-[11px] font-medium',
                active
                    ? 'border-emerald-300 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300'
                    : 'border-border bg-muted text-muted-foreground',
            )}
        >
            {active ? 'Aktif' : 'Mati'}
        </span>
    );
}

function ChannelBadges({
    channels,
}: {
    channels: Partial<Record<Channel, boolean>>;
}) {
    const pills = [
        channels.panel && 'Panel',
        channels.bell && 'Lonceng',
        channels.bell && channels.push && 'HP',
    ].filter(Boolean) as string[];

    if (pills.length === 0) {
        return (
            <span className="text-xs text-muted-foreground">Tidak tampil</span>
        );
    }

    return (
        <div className="flex flex-wrap gap-1">
            {pills.map((label) => (
                <span
                    key={label}
                    className="inline-flex items-center rounded border border-border bg-secondary/70 px-1.5 py-0.5 text-[11px] font-medium text-foreground"
                >
                    {label}
                </span>
            ))}
        </div>
    );
}

function BuiltIn({
    groups,
    options,
    limits,
    compact,
}: {
    groups: SettingGroup[];
    options: RecipientOptions;
    limits: TextLimits;
    compact: boolean;
}) {
    const [editing, setEditing] = useState<string | null>(null);
    const [switching, setSwitching] = useState<string | null>(null);
    const current = groups
        .flatMap((group) => group.reminders)
        .find((setting) => setting.key === editing);

    const toggle = (setting: NotificationSetting) => {
        setSwitching(setting.key);
        router.put(
            reminderSettings.update().url,
            { reminders: { [setting.key]: { active: !setting.active } } },
            { preserveScroll: true, onFinish: () => setSwitching(null) },
        );
    };

    return (
        <>
            {compact ? (
                <div className="overflow-hidden rounded-md border border-border bg-card">
                    {groups.map((group) => (
                        <section
                            key={group.label}
                            className="border-border not-first:border-t"
                        >
                            <h2 className="border-b border-border bg-muted/60 px-4 py-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                {group.label}
                            </h2>
                            <div className="divide-y divide-border">
                                {group.reminders.map((setting) => (
                                    <SettingCard
                                        key={setting.key}
                                        setting={setting}
                                        options={options}
                                        switching={switching === setting.key}
                                        onToggle={() => toggle(setting)}
                                        onEdit={() => setEditing(setting.key)}
                                    />
                                ))}
                            </div>
                        </section>
                    ))}
                </div>
            ) : (
                <div className="overflow-hidden rounded-md border border-border bg-card">
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow className="bg-secondary/60 hover:bg-secondary/60">
                                    <TableHead className="w-28 text-center">
                                        Aktif
                                    </TableHead>
                                    <TableHead className="min-w-64">
                                        Notifikasi
                                    </TableHead>
                                    <TableHead className="min-w-56">
                                        Waktu &amp; Aturan
                                    </TableHead>
                                    <TableHead className="min-w-40">
                                        Saluran Tampil
                                    </TableHead>
                                    <TableHead className="min-w-44">
                                        Penerima
                                    </TableHead>
                                    <TableHead className="w-24 text-right">
                                        Aksi
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {groups.map((group) => (
                                    <Fragment key={group.label}>
                                        <TableRow className="bg-muted/60 hover:bg-muted/60">
                                            <TableCell
                                                colSpan={6}
                                                className="py-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                                            >
                                                {group.label}
                                            </TableCell>
                                        </TableRow>
                                        {group.reminders.map((setting) => {
                                            const recipients =
                                                describeSettingAudience(
                                                    setting.audience,
                                                    options,
                                                );
                                            const rewritten =
                                                setting.messages.filter(
                                                    ({
                                                        value,
                                                        default: builtIn,
                                                    }) =>
                                                        value.title !==
                                                            builtIn.title ||
                                                        value.body !==
                                                            builtIn.body,
                                                ).length;

                                            return (
                                                <TableRow
                                                    key={setting.key}
                                                    className={cn(
                                                        'align-top',
                                                        !setting.active &&
                                                            'bg-muted/20 opacity-75',
                                                    )}
                                                >
                                                    <TableCell className="text-center">
                                                        {setting.switchable ? (
                                                            <div className="flex flex-col items-center gap-1.5 pt-0.5">
                                                                <Checkbox
                                                                    checked={
                                                                        setting.active
                                                                    }
                                                                    disabled={
                                                                        switching ===
                                                                        setting.key
                                                                    }
                                                                    onCheckedChange={() =>
                                                                        toggle(
                                                                            setting,
                                                                        )
                                                                    }
                                                                    aria-label={`Nyalakan ${setting.label}`}
                                                                />
                                                                <StatusPill
                                                                    active={
                                                                        setting.active
                                                                    }
                                                                />
                                                            </div>
                                                        ) : (
                                                            <div className="pt-0.5">
                                                                <StatusPill
                                                                    active
                                                                    system
                                                                />
                                                            </div>
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="whitespace-normal">
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <span
                                                                className={cn(
                                                                    'text-sm font-medium',
                                                                    setting.active
                                                                        ? 'text-foreground'
                                                                        : 'text-muted-foreground',
                                                                )}
                                                            >
                                                                {setting.label}
                                                            </span>
                                                            {rewritten > 0 && (
                                                                <span className="inline-flex items-center rounded border border-sky-200 bg-sky-50 px-1.5 py-0.5 text-[11px] font-medium text-sky-700 dark:border-sky-800 dark:bg-sky-950/60 dark:text-sky-300">
                                                                    {rewritten}{' '}
                                                                    teks diubah
                                                                </span>
                                                            )}
                                                        </div>
                                                        <p className="mt-0.5 text-xs leading-snug text-muted-foreground">
                                                            {
                                                                setting.description
                                                            }
                                                        </p>
                                                    </TableCell>
                                                    <TableCell className="whitespace-normal">
                                                        {setting.fields.length >
                                                        0 ? (
                                                            <div className="grid gap-1 text-xs">
                                                                {setting.fields.map(
                                                                    (field) => (
                                                                        <div
                                                                            key={
                                                                                field.key
                                                                            }
                                                                            className="flex items-baseline justify-between gap-3"
                                                                        >
                                                                            <span className="text-muted-foreground">
                                                                                {
                                                                                    field.label
                                                                                }
                                                                            </span>
                                                                            <span className="shrink-0 font-medium text-foreground tabular-nums">
                                                                                {
                                                                                    field.value
                                                                                }{' '}
                                                                                {
                                                                                    field.unit
                                                                                }
                                                                            </span>
                                                                        </div>
                                                                    ),
                                                                )}
                                                            </div>
                                                        ) : (
                                                            <span className="text-xs text-muted-foreground">
                                                                Otomatis saat
                                                                kejadian
                                                            </span>
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="whitespace-normal">
                                                        {setting.switchable ? (
                                                            <ChannelBadges
                                                                channels={
                                                                    setting.channels
                                                                }
                                                            />
                                                        ) : (
                                                            <span className="text-xs text-muted-foreground">
                                                                —
                                                            </span>
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="whitespace-normal">
                                                        {recipients ? (
                                                            <span className="block text-xs leading-snug text-foreground first-letter:uppercase">
                                                                {recipients}
                                                            </span>
                                                        ) : (
                                                            <span className="text-xs text-muted-foreground">
                                                                Sesuai bawaan
                                                            </span>
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                setEditing(
                                                                    setting.key,
                                                                )
                                                            }
                                                            aria-label={`Atur ${setting.label}`}
                                                        >
                                                            <SlidersHorizontal className="size-3.5" />
                                                            Atur
                                                        </Button>
                                                    </TableCell>
                                                </TableRow>
                                            );
                                        })}
                                    </Fragment>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </div>
            )}
            {current && (
                <NotificationSettingDialog
                    key={current.key}
                    setting={current}
                    options={options}
                    limits={limits}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function SettingCard({
    setting,
    options,
    switching,
    onToggle,
    onEdit,
}: {
    setting: NotificationSetting;
    options: RecipientOptions;
    switching: boolean;
    onToggle: () => void;
    onEdit: () => void;
}) {
    const recipients = describeSettingAudience(setting.audience, options);
    const rewritten = setting.messages.filter(
        ({ value, default: builtIn }) =>
            value.title !== builtIn.title || value.body !== builtIn.body,
    ).length;

    return (
        <div
            className={cn(
                'flex flex-col gap-2.5 px-4 py-3',
                !setting.active && 'bg-muted/20 opacity-75',
            )}
        >
            <div className="flex items-start justify-between gap-3">
                <label
                    className={cn(
                        'flex min-w-0 items-start gap-2.5',
                        setting.switchable && 'cursor-pointer',
                    )}
                >
                    {setting.switchable && (
                        <Checkbox
                            checked={setting.active}
                            disabled={switching}
                            onCheckedChange={onToggle}
                            aria-label={`Nyalakan ${setting.label}`}
                            className="mt-0.5"
                        />
                    )}
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-1.5">
                            <span
                                className={cn(
                                    'text-sm font-medium',
                                    setting.active
                                        ? 'text-foreground'
                                        : 'text-muted-foreground',
                                )}
                            >
                                {setting.label}
                            </span>
                            <StatusPill
                                active={setting.active}
                                system={!setting.switchable}
                            />
                            {rewritten > 0 && (
                                <span className="inline-flex items-center rounded border border-sky-200 bg-sky-50 px-1.5 py-0.5 text-[11px] font-medium text-sky-700 dark:border-sky-800 dark:bg-sky-950/60 dark:text-sky-300">
                                    {rewritten} teks diubah
                                </span>
                            )}
                        </div>
                        <p className="mt-0.5 text-xs leading-snug text-muted-foreground">
                            {setting.description}
                        </p>
                    </div>
                </label>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={onEdit}
                    aria-label={`Atur ${setting.label}`}
                    className="shrink-0"
                >
                    <SlidersHorizontal className="size-3.5" />
                    Atur
                </Button>
            </div>

            <div
                className={cn(
                    'grid gap-1 text-xs',
                    setting.switchable && 'pl-7',
                )}
            >
                {setting.fields.map((field) => (
                    <div
                        key={field.key}
                        className="flex items-baseline justify-between gap-3"
                    >
                        <span className="text-muted-foreground">
                            {field.label}
                        </span>
                        <span className="shrink-0 font-medium tabular-nums">
                            {field.value} {field.unit}
                        </span>
                    </div>
                ))}
                {setting.switchable && (
                    <div className="flex items-center justify-between gap-3">
                        <span className="text-muted-foreground">Saluran</span>
                        <ChannelBadges channels={setting.channels} />
                    </div>
                )}
                {recipients && (
                    <div className="flex items-baseline justify-between gap-3">
                        <span className="text-muted-foreground">Penerima</span>
                        <span className="text-right first-letter:uppercase">
                            {recipients}
                        </span>
                    </div>
                )}
            </div>
        </div>
    );
}

function OwnNotifications({
    own,
    own_codes,
    options,
    limits,
    compact,
}: Props & { compact: boolean }) {
    const [editing, setEditing] = useState<{
        notification: OwnNotification | null;
        copy: boolean;
    } | null>(null);
    const [busy, setBusy] = useState<number | null>(null);
    const sending = own.some((notification) => notification.sending);
    const { start, stop } = usePoll(
        4000,
        { only: ['own'] },
        { autoStart: false },
    );

    // The number of recipients follows once the sending is done.
    useEffect(() => {
        if (sending) {
            start();
        } else {
            stop();
        }
    }, [sending, start, stop]);

    const visit = (id: number) => ({
        preserveScroll: true,
        onFinish: () => setBusy(null),
        onStart: () => setBusy(id),
    });

    const send = async (notification: OwnNotification) => {
        const agreed = await confirmAction({
            title: `Kirim "${notification.title}" sekarang?`,
            description: `Penerima: ${describeOwnAudience(notification.audience, options)}.`,
            confirmLabel: 'Kirim',
        });

        if (agreed) {
            router.post(
                customNotifications.send(notification.id).url,
                {},
                visit(notification.id),
            );
        }
    };

    const remove = async (notification: OwnNotification) => {
        if (
            await confirmDelete(
                `Hapus "${notification.title}"?`,
                'Notifikasi yang sudah terkirim tetap ada di lonceng penerima.',
            )
        ) {
            router.delete(
                customNotifications.destroy(notification.id).url,
                visit(notification.id),
            );
        }
    };

    const create = (
        <Button
            type="button"
            onClick={() => setEditing({ notification: null, copy: false })}
        >
            <Plus className="size-4" />
            Buat notifikasi
        </Button>
    );

    const renderActions = (notification: OwnNotification) => (
        <div className="flex items-center justify-end gap-1">
            <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={
                    !notification.is_active ||
                    notification.sending ||
                    busy === notification.id
                }
                onClick={() => void send(notification)}
            >
                <Send className="size-3.5" />
                {notification.sending ? 'Mengirim…' : 'Kirim'}
            </Button>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="size-9 md:size-8"
                        aria-label={`Pilihan lain untuk ${notification.title}`}
                    >
                        <MoreVertical className="size-4" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem
                        onSelect={() =>
                            setEditing({ notification, copy: false })
                        }
                    >
                        <Pencil className="size-4" />
                        Ubah
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        onSelect={() =>
                            setEditing({ notification, copy: true })
                        }
                    >
                        <Copy className="size-4" />
                        Salin jadi baru
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        variant="destructive"
                        onSelect={() => void remove(notification)}
                    >
                        <Trash2 className="size-4" />
                        Hapus
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    return (
        <>
            {own.length === 0 ? (
                <div className="rounded-md border border-border bg-card">
                    <EmptyState
                        title="Belum ada notifikasi buatan sendiri"
                        description="Tulis pesannya, pilih siapa yang menerima, lalu kirim sekarang atau jadwalkan sekali maupun berulang."
                        action={create}
                    />
                </div>
            ) : (
                <>
                    <div className="flex justify-end">{create}</div>
                    {compact ? (
                        <div className="divide-y divide-border overflow-hidden rounded-md border border-border bg-card">
                            {own.map((notification) => (
                                <div
                                    key={notification.id}
                                    className={cn(
                                        'flex flex-col gap-2.5 px-4 py-3',
                                        !notification.is_active &&
                                            'bg-muted/20 opacity-75',
                                    )}
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <label className="flex min-w-0 cursor-pointer items-start gap-2.5">
                                            <Checkbox
                                                checked={notification.is_active}
                                                disabled={
                                                    busy === notification.id
                                                }
                                                onCheckedChange={() =>
                                                    router.patch(
                                                        customNotifications.toggle(
                                                            notification.id,
                                                        ).url,
                                                        {},
                                                        visit(notification.id),
                                                    )
                                                }
                                                aria-label={`Nyalakan ${notification.title}`}
                                                className="mt-0.5"
                                            />
                                            <span className="min-w-0">
                                                <span className="flex flex-wrap items-center gap-1.5">
                                                    <span
                                                        className={cn(
                                                            'text-sm font-medium break-words',
                                                            !notification.is_active &&
                                                                'text-muted-foreground',
                                                        )}
                                                    >
                                                        {notification.title}
                                                    </span>
                                                    <StatusPill
                                                        active={
                                                            notification.is_active
                                                        }
                                                    />
                                                </span>
                                                <span className="mt-0.5 line-clamp-2 block text-xs leading-snug break-words text-muted-foreground">
                                                    {notification.body}
                                                </span>
                                            </span>
                                        </label>
                                        {renderActions(notification)}
                                    </div>
                                    <dl className="grid grid-cols-[5rem_minmax(0,1fr)] gap-x-2 gap-y-1 pl-7 text-xs leading-snug">
                                        <dt className="text-muted-foreground">
                                            Penerima
                                        </dt>
                                        <dd>
                                            {describeOwnAudience(
                                                notification.audience,
                                                options,
                                            )}
                                        </dd>
                                        <dt className="text-muted-foreground">
                                            Saluran
                                        </dt>
                                        <dd>
                                            {describeChannels({
                                                panel: notification.show_panel,
                                                bell: notification.send_bell,
                                                push: notification.send_push,
                                            })}
                                        </dd>
                                        <dt className="text-muted-foreground">
                                            Waktu
                                        </dt>
                                        <dd>
                                            {describeSchedule(notification)}
                                        </dd>
                                        <OwnStatus
                                            notification={notification}
                                        />
                                    </dl>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <div className="overflow-hidden rounded-md border border-border bg-card">
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-secondary/60 hover:bg-secondary/60">
                                            <TableHead className="w-28 text-center">
                                                Aktif
                                            </TableHead>
                                            <TableHead className="min-w-60">
                                                Judul &amp; Pesan
                                            </TableHead>
                                            <TableHead className="min-w-44">
                                                Penerima
                                            </TableHead>
                                            <TableHead className="min-w-36">
                                                Saluran Tampil
                                            </TableHead>
                                            <TableHead className="min-w-56">
                                                Jadwal &amp; Riwayat
                                            </TableHead>
                                            <TableHead className="w-32 text-right">
                                                Aksi
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {own.map((notification) => (
                                            <TableRow
                                                key={notification.id}
                                                className={cn(
                                                    'align-top',
                                                    !notification.is_active &&
                                                        'bg-muted/20 opacity-75',
                                                )}
                                            >
                                                <TableCell className="text-center">
                                                    <div className="flex flex-col items-center gap-1.5 pt-0.5">
                                                        <Checkbox
                                                            checked={
                                                                notification.is_active
                                                            }
                                                            disabled={
                                                                busy ===
                                                                notification.id
                                                            }
                                                            onCheckedChange={() =>
                                                                router.patch(
                                                                    customNotifications.toggle(
                                                                        notification.id,
                                                                    ).url,
                                                                    {},
                                                                    visit(
                                                                        notification.id,
                                                                    ),
                                                                )
                                                            }
                                                            aria-label={`Nyalakan ${notification.title}`}
                                                        />
                                                        <StatusPill
                                                            active={
                                                                notification.is_active
                                                            }
                                                        />
                                                    </div>
                                                </TableCell>
                                                <TableCell className="whitespace-normal">
                                                    <div
                                                        className={cn(
                                                            'text-sm font-medium break-words',
                                                            !notification.is_active &&
                                                                'text-muted-foreground',
                                                        )}
                                                    >
                                                        {notification.title}
                                                    </div>
                                                    <p className="mt-0.5 line-clamp-2 text-xs leading-snug break-words text-muted-foreground">
                                                        {notification.body}
                                                    </p>
                                                </TableCell>
                                                <TableCell className="whitespace-normal">
                                                    <span className="text-xs leading-snug">
                                                        {describeOwnAudience(
                                                            notification.audience,
                                                            options,
                                                        )}
                                                    </span>
                                                </TableCell>
                                                <TableCell className="whitespace-normal">
                                                    <ChannelBadges
                                                        channels={{
                                                            panel: notification.show_panel,
                                                            bell: notification.send_bell,
                                                            push: notification.send_push,
                                                        }}
                                                    />
                                                </TableCell>
                                                <TableCell className="whitespace-normal">
                                                    <div className="text-xs leading-snug">
                                                        <div>
                                                            {describeSchedule(
                                                                notification,
                                                            )}
                                                        </div>
                                                        {notification.next_at && (
                                                            <div className="mt-1 text-muted-foreground tabular-nums">
                                                                Berikutnya:{' '}
                                                                <span className="font-medium text-foreground">
                                                                    {
                                                                        notification.next_at
                                                                    }
                                                                </span>
                                                            </div>
                                                        )}
                                                        {notification.last_sent_at && (
                                                            <div className="mt-0.5 text-muted-foreground tabular-nums">
                                                                Terakhir:{' '}
                                                                {
                                                                    notification.last_sent_at
                                                                }{' '}
                                                                (
                                                                {
                                                                    notification.last_sent_count
                                                                }{' '}
                                                                akun)
                                                            </div>
                                                        )}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {renderActions(
                                                        notification,
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        </div>
                    )}
                </>
            )}
            {editing && (
                <OwnNotificationDialog
                    notification={editing.notification}
                    copy={editing.copy}
                    codes={own_codes}
                    options={options}
                    limits={limits}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function OwnStatus({ notification }: { notification: OwnNotification }) {
    return (
        <>
            {notification.next_at && (
                <>
                    <dt className="text-muted-foreground">Berikutnya</dt>
                    <dd className="tabular-nums">{notification.next_at}</dd>
                </>
            )}
            {notification.last_sent_at && (
                <>
                    <dt className="text-muted-foreground">Terakhir</dt>
                    <dd className="tabular-nums">
                        {notification.last_sent_at},{' '}
                        {notification.last_sent_count} akun
                    </dd>
                </>
            )}
        </>
    );
}

ReminderSettingsPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Pengaturan Notifikasi', href: reminderSettings.index() },
    ],
};
