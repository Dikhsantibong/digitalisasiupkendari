import { router } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { MultiSelect } from '@/components/multi-select';
import { Labelled } from '@/components/notifications/notification-setting-dialog';
import {
    NotificationTextEditor,
    Problem,
    textProblem,
} from '@/components/notifications/notification-text-editor';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { confirmAction, confirmDiscard } from '@/lib/confirm-dialog';
import type {
    Frequency,
    OwnAudience,
    OwnNotification,
    RecipientOptions,
    TextLimits,
    Tone,
} from '@/lib/notification-settings';
import {
    DAY_LABELS,
    describeOwnAudience,
    FREQUENCY_LABELS,
} from '@/lib/notification-settings';
import type { NotificationCode } from '@/lib/notification-text';
import { jsonRequest } from '@/lib/notifications';
import { cn } from '@/lib/utils';
import customNotifications from '@/routes/admin/custom-notifications';

type Form = Pick<
    OwnNotification,
    | 'title'
    | 'body'
    | 'tone'
    | 'audience'
    | 'send_bell'
    | 'send_push'
    | 'show_panel'
    | 'panel_closable'
    | 'panel_hours'
    | 'frequency'
    | 'times'
    | 'days'
    | 'dates'
    | 'is_active'
> & { url: string; starts_on: string; ends_on: string };

const EMPTY: Form = {
    title: '',
    body: '',
    url: '',
    tone: 'info',
    audience: {
        all: true,
        roles: [],
        unit_ids: [],
        user_ids: [],
        except_ids: [],
        on_duty: false,
    },
    send_bell: true,
    send_push: true,
    show_panel: false,
    panel_closable: true,
    panel_hours: 24,
    frequency: 'manual',
    times: ['08:00'],
    days: [],
    dates: [],
    starts_on: '',
    ends_on: '',
    is_active: true,
};

const TONE_LABELS: Record<Tone, string> = {
    info: 'Biru (informasi)',
    penting: 'Kuning (penting)',
    darurat: 'Merah (darurat)',
};

const PANEL_HOURS: [number, string][] = [
    [1, '1 jam'],
    [2, '2 jam'],
    [4, '4 jam'],
    [8, '8 jam'],
    [12, '12 jam'],
    [24, '1 hari'],
    [48, '2 hari'],
    [72, '3 hari'],
    [168, '1 minggu'],
];

const DATES = [
    { value: 0, label: 'Tanggal terakhir bulan itu' },
    ...Array.from({ length: 31 }, (_, i) => ({
        value: i + 1,
        label: `Tanggal ${i + 1}`,
    })),
];

function formOf(notification: OwnNotification): Form {
    const form = Object.fromEntries(
        Object.keys(EMPTY).map((key) => [
            key,
            notification[key as keyof Form] ?? '',
        ]),
    ) as unknown as Form;

    return form.times.length > 0 ? form : { ...form, times: EMPTY.times };
}

const hasRecipients = (audience: OwnAudience) =>
    audience.all ||
    audience.roles.length +
        audience.unit_ids.length +
        audience.user_ids.length >
        0;

/** Writing a notification, or changing one. */
export function OwnNotificationDialog({
    notification,
    copy = false,
    codes,
    options,
    limits,
    onClose,
}: {
    /** What the form starts with; null for an empty one. */
    notification: OwnNotification | null;
    /** Saved as a new one. */
    copy?: boolean;
    codes: NotificationCode[];
    options: RecipientOptions;
    limits: TextLimits;
    onClose: () => void;
}) {
    const start = notification === null ? EMPTY : formOf(notification);
    const [form, setForm] = useState<Form>(start);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    // An empty form is no mistake yet: "Harus diisi" shows after trying to save.
    const [checked, setChecked] = useState(notification !== null);

    const change = (patch: Partial<Form>) => setForm({ ...form, ...patch });
    const setAudience = (patch: Partial<OwnAudience>) =>
        change({ audience: { ...form.audience, ...patch } });

    const dirty = JSON.stringify(form) !== JSON.stringify(start);
    const manual = form.frequency === 'manual';
    const wrongText =
        textProblem(form.title, limits.title, codes) !== null ||
        textProblem(form.body, limits.own_body, codes) !== null;

    const close = async () => {
        if (!dirty || (await confirmDiscard())) {
            onClose();
        }
    };

    const save = async (sendNow = false) => {
        setChecked(true);

        if (
            wrongText ||
            (sendNow &&
                !(await confirmAction({
                    title: `Kirim "${form.title}" sekarang?`,
                    description: `Penerima: ${describeOwnAudience(form.audience, options)}.`,
                    confirmLabel: 'Kirim',
                })))
        ) {
            return;
        }

        setSaving(true);

        const data = { ...form, send_now: sendNow };
        const visit = {
            preserveScroll: true,
            onSuccess: onClose,
            onError: setErrors,
            onFinish: () => setSaving(false),
        };

        if (notification === null || copy) {
            router.post(customNotifications.store().url, data, visit);
        } else {
            router.put(
                customNotifications.update(notification.id).url,
                data,
                visit,
            );
        }
    };

    const timesError =
        errors.times ??
        Object.entries(errors).find(([key]) => key.startsWith('times.'))?.[1];
    const audienceError = Object.entries(errors).find(([key]) =>
        key.startsWith('audience'),
    )?.[1];

    return (
        <Dialog open onOpenChange={(open) => !open && void close()}>
            <DialogContent className="flex max-h-[92dvh] flex-col gap-0 p-0 sm:max-w-4xl">
                <div className="border-b border-border px-4 py-3.5 md:px-5">
                    <DialogTitle className="pr-8 text-base leading-snug">
                        {notification === null || copy
                            ? 'Buat notifikasi'
                            : 'Ubah notifikasi'}
                    </DialogTitle>
                    <DialogDescription className="sr-only">
                        Tulis pesannya, pilih penerima, tempat tampil, dan
                        waktunya.
                    </DialogDescription>
                </div>

                <div className="grid min-h-0 flex-1 gap-x-7 gap-y-6 overflow-y-auto px-4 py-4 md:grid-cols-2 md:px-5">
                    <Section title="Pesan">
                        <NotificationTextEditor
                            value={{ title: form.title, body: form.body }}
                            codes={codes}
                            limits={{
                                title: limits.title,
                                body: limits.own_body,
                            }}
                            errors={errors}
                            url={form.url}
                            untouched={!checked}
                            onChange={({ title, body }) =>
                                change({ title, body: body ?? '' })
                            }
                        />
                        <Labelled
                            label="Tautan (boleh kosong)"
                            error={errors.url}
                        >
                            <Input
                                value={form.url}
                                onChange={(e) =>
                                    change({ url: e.target.value })
                                }
                                placeholder="Tempel alamat halaman yang dibuka"
                                inputMode="url"
                                aria-label="Tautan"
                                aria-invalid={Boolean(errors.url) || undefined}
                            />
                        </Labelled>
                    </Section>

                    <div className="grid content-start gap-6">
                        <Section title="Penerima">
                            <Select
                                value={form.audience.all ? 'semua' : 'pilih'}
                                onValueChange={(value) =>
                                    setAudience({ all: value === 'semua' })
                                }
                            >
                                <SelectTrigger
                                    className="w-full"
                                    aria-label="Penerima"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="semua">
                                        Semua akun
                                    </SelectItem>
                                    <SelectItem value="pilih">
                                        Pilih role, unit, atau akun
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            {!form.audience.all && (
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Labelled label="Role">
                                        <MultiSelect
                                            options={options.roles}
                                            value={form.audience.roles}
                                            onChange={(roles) =>
                                                setAudience({ roles })
                                            }
                                            placeholder="Semua role"
                                            searchPlaceholder="Cari role…"
                                        />
                                    </Labelled>
                                    <Labelled label="Unit">
                                        <MultiSelect
                                            options={options.units}
                                            value={form.audience.unit_ids}
                                            onChange={(unit_ids) =>
                                                setAudience({ unit_ids })
                                            }
                                            placeholder="Semua unit"
                                            searchPlaceholder="Cari unit…"
                                        />
                                    </Labelled>
                                    <Labelled label="Ditambah akun">
                                        <MultiSelect
                                            options={options.users}
                                            value={form.audience.user_ids}
                                            onChange={(user_ids) =>
                                                setAudience({ user_ids })
                                            }
                                            placeholder="Tidak ada"
                                            searchPlaceholder="Cari nama, jabatan, atau unit…"
                                        />
                                    </Labelled>
                                    <Labelled label="Kecuali akun">
                                        <MultiSelect
                                            options={options.users}
                                            value={form.audience.except_ids}
                                            onChange={(except_ids) =>
                                                setAudience({ except_ids })
                                            }
                                            placeholder="Tidak ada"
                                            searchPlaceholder="Cari nama, jabatan, atau unit…"
                                        />
                                    </Labelled>
                                </div>
                            )}
                            {form.audience.all && (
                                <Labelled label="Kecuali akun">
                                    <MultiSelect
                                        options={options.users}
                                        value={form.audience.except_ids}
                                        onChange={(except_ids) =>
                                            setAudience({ except_ids })
                                        }
                                        placeholder="Tidak ada"
                                        searchPlaceholder="Cari nama, jabatan, atau unit…"
                                    />
                                </Labelled>
                            )}
                            <Tick
                                checked={form.audience.on_duty}
                                onChange={(on_duty) => setAudience({ on_duty })}
                                label="Hanya yang masuk kerja hari itu (Jadwal Shift)"
                            />
                            <Recipients audience={form.audience} />
                            <Problem text={audienceError} />
                        </Section>

                        <Section title="Tampil di">
                            <div className="grid gap-2">
                                <Tick
                                    checked={form.send_bell}
                                    onChange={(send_bell) =>
                                        change({ send_bell })
                                    }
                                    label="Lonceng di aplikasi"
                                />
                                <Tick
                                    checked={form.send_push && form.send_bell}
                                    disabled={!form.send_bell}
                                    onChange={(send_push) =>
                                        change({ send_push })
                                    }
                                    label="Notifikasi HP (butuh lonceng)"
                                />
                                <Tick
                                    checked={form.show_panel}
                                    onChange={(show_panel) =>
                                        change({ show_panel })
                                    }
                                    label="Panel di setiap halaman aplikasi"
                                />
                            </div>
                            {form.show_panel && (
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Labelled label="Panel tampil selama">
                                        <Choice
                                            value={String(form.panel_hours)}
                                            options={PANEL_HOURS.map(
                                                ([hours, label]) => [
                                                    String(hours),
                                                    label,
                                                ],
                                            )}
                                            onChange={(value) =>
                                                change({
                                                    panel_hours: Number(value),
                                                })
                                            }
                                        />
                                    </Labelled>
                                    <Labelled label="Warna panel">
                                        <Choice
                                            value={form.tone}
                                            options={Object.entries(
                                                TONE_LABELS,
                                            )}
                                            onChange={(value) =>
                                                change({ tone: value as Tone })
                                            }
                                        />
                                    </Labelled>
                                    <div className="sm:col-span-2">
                                        <Tick
                                            checked={form.panel_closable}
                                            onChange={(panel_closable) =>
                                                change({ panel_closable })
                                            }
                                            label="Penerima boleh menutup panelnya"
                                        />
                                    </div>
                                </div>
                            )}
                            <Problem text={errors.channels} />
                        </Section>

                        <Section title="Waktu (WITA)">
                            <Choice
                                label="Seberapa sering"
                                value={form.frequency}
                                options={Object.entries(FREQUENCY_LABELS)}
                                onChange={(value) =>
                                    change({ frequency: value as Frequency })
                                }
                            />
                            {form.frequency === 'mingguan' && (
                                <div>
                                    <div className="flex flex-wrap gap-x-4 gap-y-2">
                                        {DAY_LABELS.map((label, index) => (
                                            <Tick
                                                key={label}
                                                checked={form.days.includes(
                                                    index + 1,
                                                )}
                                                onChange={(on) =>
                                                    change({
                                                        days: on
                                                            ? [
                                                                  ...form.days,
                                                                  index + 1,
                                                              ].sort()
                                                            : form.days.filter(
                                                                  (day) =>
                                                                      day !==
                                                                      index + 1,
                                                              ),
                                                    })
                                                }
                                                label={label}
                                            />
                                        ))}
                                    </div>
                                    <Problem text={errors.days} />
                                </div>
                            )}
                            {form.frequency === 'bulanan' && (
                                <Labelled label="Tanggal" error={errors.dates}>
                                    <MultiSelect
                                        options={DATES}
                                        value={form.dates}
                                        onChange={(dates) => change({ dates })}
                                        placeholder="Pilih tanggal"
                                        searchPlaceholder="Cari tanggal…"
                                        invalid={Boolean(errors.dates)}
                                    />
                                </Labelled>
                            )}
                            {!manual && (
                                <>
                                    <Times
                                        value={form.times}
                                        error={timesError}
                                        onChange={(times) => change({ times })}
                                    />
                                    <div className="grid grid-cols-2 gap-3">
                                        <Labelled
                                            label={
                                                form.frequency === 'sekali'
                                                    ? 'Tanggal'
                                                    : 'Mulai (boleh kosong)'
                                            }
                                            error={errors.starts_on}
                                        >
                                            <Input
                                                type="date"
                                                value={form.starts_on}
                                                aria-label="Tanggal mulai"
                                                aria-invalid={
                                                    Boolean(errors.starts_on) ||
                                                    undefined
                                                }
                                                onChange={(e) =>
                                                    change({
                                                        starts_on:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </Labelled>
                                        {form.frequency !== 'sekali' && (
                                            <Labelled
                                                label="Selesai (boleh kosong)"
                                                error={errors.ends_on}
                                            >
                                                <Input
                                                    type="date"
                                                    value={form.ends_on}
                                                    aria-label="Tanggal selesai"
                                                    aria-invalid={
                                                        Boolean(
                                                            errors.ends_on,
                                                        ) || undefined
                                                    }
                                                    onChange={(e) =>
                                                        change({
                                                            ends_on:
                                                                e.target.value,
                                                        })
                                                    }
                                                />
                                            </Labelled>
                                        )}
                                    </div>
                                </>
                            )}
                        </Section>
                    </div>
                </div>

                <div className="flex flex-wrap items-center justify-end gap-2 border-t border-border px-4 py-3 md:px-5">
                    {Object.keys(errors).length > 0 && (
                        <p className="mr-auto text-xs text-destructive">
                            Periksa isian yang ditandai merah.
                        </p>
                    )}
                    <Button
                        type="button"
                        variant="outline"
                        disabled={saving}
                        onClick={() => void close()}
                    >
                        Batal
                    </Button>
                    {manual && form.is_active && (
                        <Button
                            type="button"
                            variant="outline"
                            disabled={saving || !hasRecipients(form.audience)}
                            onClick={() => void save(true)}
                        >
                            Simpan & kirim
                        </Button>
                    )}
                    <Button
                        type="button"
                        disabled={saving || !hasRecipients(form.audience)}
                        onClick={() => void save()}
                    >
                        {saving ? 'Menyimpan…' : 'Simpan'}
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    );
}

function Section({
    title,
    children,
}: {
    title: string;
    children: React.ReactNode;
}) {
    return (
        <section className="grid min-w-0 content-start gap-3">
            <h3 className="text-[13px] font-semibold">{title}</h3>
            {children}
        </section>
    );
}

function Tick({
    checked,
    onChange,
    label,
    disabled = false,
}: {
    checked: boolean;
    onChange: (checked: boolean) => void;
    label: string;
    disabled?: boolean;
}) {
    return (
        <label
            className={cn(
                'flex min-h-9 items-center gap-2.5 text-[13px] md:min-h-0',
                disabled ? 'text-muted-foreground' : 'cursor-pointer',
            )}
        >
            <Checkbox
                checked={checked}
                disabled={disabled}
                onCheckedChange={(next) => onChange(next === true)}
            />
            {label}
        </label>
    );
}

function Choice({
    label,
    value,
    options,
    onChange,
}: {
    label?: string;
    value: string;
    options: [string, string][];
    onChange: (value: string) => void;
}) {
    return (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger className="w-full" aria-label={label}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {options.map(([key, text]) => (
                    <SelectItem key={key} value={key}>
                        {text}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

/** The hours of one day, one or more. */
function Times({
    value,
    error,
    onChange,
}: {
    value: string[];
    error?: string;
    onChange: (value: string[]) => void;
}) {
    return (
        <div className="grid gap-1">
            <span className="text-xs font-medium">Jam kirim</span>
            <div className="flex flex-wrap items-center gap-2">
                {value.map((time, index) => (
                    // The hours have no other identity than their place in the list.
                    <span key={index} className="relative">
                        <Input
                            type="time"
                            step={300}
                            value={time}
                            aria-label={`Jam kirim ${index + 1}`}
                            aria-invalid={Boolean(error) || undefined}
                            onChange={(e) =>
                                onChange(value.with(index, e.target.value))
                            }
                            className={cn(
                                'w-32 tabular-nums',
                                value.length > 1 && 'pr-9',
                            )}
                        />
                        {value.length > 1 && (
                            <button
                                type="button"
                                aria-label={`Hapus jam ${time}`}
                                onClick={() =>
                                    onChange(
                                        value.filter((_, i) => i !== index),
                                    )
                                }
                                className="absolute inset-y-0 right-0 flex w-8 cursor-pointer items-center justify-center text-muted-foreground hover:text-foreground"
                            >
                                <X className="size-3.5" />
                            </button>
                        )}
                    </span>
                ))}
                {value.length < 12 && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => onChange([...value, '16:00'])}
                    >
                        <Plus className="size-3.5" />
                        Tambah jam
                    </Button>
                )}
            </div>
            <Problem text={error} />
        </div>
    );
}

type Found = {
    /** The audience it was asked for. */
    asked: string;
    count: number;
    people: { id: number; name: string; unit: string | null }[];
};

/** How many accounts the choice reaches now, and who they are. */
function Recipients({ audience }: { audience: OwnAudience }) {
    const [found, setFound] = useState<Found | null>(null);
    const [open, setOpen] = useState(false);
    const chosen = hasRecipients(audience);
    const asked = JSON.stringify(audience);

    useEffect(() => {
        if (!chosen) {
            return;
        }

        let outdated = false;
        const timer = window.setTimeout(async () => {
            try {
                const answer = await jsonRequest<Omit<Found, 'asked'>>(
                    'POST',
                    customNotifications.recipients().url,
                    { audience: JSON.parse(asked) as OwnAudience },
                );

                if (!outdated) {
                    setFound({ ...answer, asked });
                }
            } catch {
                // The count is a help only; saving checks the choice itself.
            }
        }, 400);

        return () => {
            outdated = true;
            window.clearTimeout(timer);
        };
    }, [asked, chosen]);

    if (!chosen) {
        return (
            <p className="text-xs text-muted-foreground">
                Pilih paling sedikit satu role, unit, atau akun.
            </p>
        );
    }

    if (found === null) {
        return (
            <p className="text-xs text-muted-foreground">
                Menghitung penerima…
            </p>
        );
    }

    return (
        <div className={cn(found.asked !== asked && 'opacity-60')}>
            <p className="text-[13px]">
                {audience.on_duty && 'Hari ini: '}
                <span className="font-medium tabular-nums">
                    {found.count} akun
                </span>{' '}
                {found.count > 0 && (
                    <button
                        type="button"
                        aria-expanded={open}
                        onClick={() => setOpen(!open)}
                        className="cursor-pointer font-medium text-primary hover:underline"
                    >
                        {open ? 'Tutup' : 'Lihat nama'}
                    </button>
                )}
            </p>
            {open && found.count > 0 && (
                <ul className="mt-1.5 max-h-40 overflow-y-auto rounded-md border border-border px-3 py-1.5 text-[13px]">
                    {found.people.map((person) => (
                        <li key={person.id} className="py-0.5">
                            {person.name}
                            {person.unit && (
                                <span className="text-muted-foreground">
                                    {' '}
                                    · {person.unit}
                                </span>
                            )}
                        </li>
                    ))}
                    {found.count > found.people.length && (
                        <li className="py-0.5 text-muted-foreground">
                            dan {found.count - found.people.length} akun lainnya
                        </li>
                    )}
                </ul>
            )}
        </div>
    );
}
