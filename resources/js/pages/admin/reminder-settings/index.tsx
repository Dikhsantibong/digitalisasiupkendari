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
import { useEffect, useState } from 'react';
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
import { confirmAction, confirmDelete } from '@/lib/confirm-dialog';
import type {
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
    // `more` is left out on a phone, where all three tabs stay in sight.
    const tabs: { key: TabKey; label: string; more?: string }[] = [
        { key: 'pengingat', label: 'Pengingat', more: 'otomatis' },
        { key: 'kejadian', label: 'Kejadian', more: '& persetujuan' },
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
                        </button>
                    ))}
                </div>

                {tab === 'buatan' ? (
                    <OwnNotifications {...props} />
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

function BuiltIn({
    groups,
    options,
    limits,
}: {
    groups: SettingGroup[];
    options: RecipientOptions;
    limits: TextLimits;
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
            <div className="overflow-hidden rounded-md border border-border bg-card">
                {groups.map((group) => (
                    <section
                        key={group.label}
                        className="border-border not-first:border-t"
                    >
                        <h2 className="border-b border-border bg-muted/50 px-4 py-2 text-[13px] font-semibold text-foreground">
                            {group.label}
                        </h2>
                        <div className="divide-y divide-border">
                            {group.reminders.map((setting) => (
                                <SettingRow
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

function SettingRow({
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
        <div className="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-6 gap-y-2 px-4 py-3 lg:grid-cols-[minmax(0,1fr)_24rem_auto]">
            <label
                className={cn(
                    'flex items-start gap-3',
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
                <span className="min-w-0">
                    <span
                        className={cn(
                            'text-[14px] font-medium',
                            setting.active
                                ? 'text-foreground'
                                : 'text-muted-foreground',
                        )}
                    >
                        {setting.label}
                        {!setting.active && (
                            <span className="ml-2 text-[12px] font-normal">
                                Dimatikan
                            </span>
                        )}
                    </span>
                    <span className="mt-0.5 block text-[12.5px] leading-snug text-muted-foreground">
                        {setting.description}
                    </span>
                </span>
            </label>
            <div
                className={cn(
                    'col-span-2 grid gap-0.5 text-[12.5px] leading-snug lg:col-span-1',
                    setting.switchable && 'pl-7 lg:pl-0',
                    !setting.active && 'text-muted-foreground',
                )}
            >
                {setting.fields.map((field) => (
                    <p key={field.key} className="flex justify-between gap-3">
                        <span className="text-muted-foreground">
                            {field.label}
                        </span>
                        <span className="shrink-0 tabular-nums">
                            {field.value} {field.unit}
                        </span>
                    </p>
                ))}
                {setting.switchable && (
                    <p className="flex justify-between gap-3">
                        <span className="text-muted-foreground">Tampil di</span>
                        <span className="text-right">
                            {describeChannels(setting.channels)}
                        </span>
                    </p>
                )}
                {recipients && (
                    <p className="flex justify-between gap-3">
                        <span className="text-muted-foreground">Penerima</span>
                        <span className="text-right first-letter:uppercase">
                            {recipients}
                        </span>
                    </p>
                )}
                {rewritten > 0 && (
                    <p className="flex justify-between gap-3">
                        <span className="text-muted-foreground">Narasi</span>
                        <span>{rewritten} teks diubah</span>
                    </p>
                )}
            </div>
            <Button
                type="button"
                variant="outline"
                size="sm"
                className="col-start-2 row-start-1 lg:col-start-3"
                onClick={onEdit}
                aria-label={`Atur ${setting.label}`}
            >
                <SlidersHorizontal className="size-3.5" />
                Atur
            </Button>
        </div>
    );
}

function OwnNotifications({ own, own_codes, options, limits }: Props) {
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
                    <div className="divide-y divide-border overflow-hidden rounded-md border border-border bg-card">
                        {own.map((notification) => (
                            <div
                                key={notification.id}
                                className="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-6 gap-y-2 px-4 py-3 lg:grid-cols-[minmax(0,1fr)_24rem_auto]"
                            >
                                <label className="flex cursor-pointer items-start gap-3">
                                    <Checkbox
                                        checked={notification.is_active}
                                        disabled={busy === notification.id}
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
                                        <span
                                            className={cn(
                                                'text-[14px] font-medium break-words',
                                                !notification.is_active &&
                                                    'text-muted-foreground',
                                            )}
                                        >
                                            {notification.title}
                                            {!notification.is_active && (
                                                <span className="ml-2 text-[12px] font-normal">
                                                    Dimatikan
                                                </span>
                                            )}
                                        </span>
                                        <span className="mt-0.5 line-clamp-2 text-[12.5px] leading-snug break-words text-muted-foreground">
                                            {notification.body}
                                        </span>
                                    </span>
                                </label>
                                <dl className="col-span-2 grid grid-cols-[5rem_minmax(0,1fr)] gap-x-2 gap-y-0.5 pl-7 text-[12.5px] leading-snug lg:col-span-1 lg:pl-0">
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
                                        Tampil di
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
                                    <dd>{describeSchedule(notification)}</dd>
                                    <OwnStatus notification={notification} />
                                </dl>
                                <div className="col-start-2 row-start-1 flex items-center gap-1 lg:col-start-3">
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
                                        {notification.sending
                                            ? 'Mengirim…'
                                            : 'Kirim'}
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
                                                    setEditing({
                                                        notification,
                                                        copy: false,
                                                    })
                                                }
                                            >
                                                <Pencil className="size-4" />
                                                Ubah
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                onSelect={() =>
                                                    setEditing({
                                                        notification,
                                                        copy: true,
                                                    })
                                                }
                                            >
                                                <Copy className="size-4" />
                                                Salin jadi baru
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                variant="destructive"
                                                onSelect={() =>
                                                    void remove(notification)
                                                }
                                            >
                                                <Trash2 className="size-4" />
                                                Hapus
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </div>
                            </div>
                        ))}
                    </div>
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
