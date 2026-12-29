import { router } from '@inertiajs/react';
import { RotateCcw } from 'lucide-react';
import { useState } from 'react';
import { MultiSelect } from '@/components/multi-select';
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
import { confirmDiscard } from '@/lib/confirm-dialog';
import type {
    Channel,
    NotificationSetting,
    RecipientOptions,
    SettingAudience,
    SettingField,
    SettingText,
    TextLimits,
} from '@/lib/notification-settings';
import { cn } from '@/lib/utils';
import reminderSettings from '@/routes/admin/reminder-settings';

type Form = {
    values: Record<string, string>;
    channels: Record<Channel, boolean>;
    audience: SettingAudience;
    texts: Record<string, SettingText>;
};

type Part = 'waktu' | 'narasi' | 'penerima';

const NOBODY: SettingAudience = {
    roles: [],
    unit_ids: [],
    except_ids: [],
    copy_roles: [],
    copy_user_ids: [],
};

function formOf(setting: NotificationSetting, from: 'value' | 'default'): Form {
    return {
        values: Object.fromEntries(
            setting.fields.map((field) => [field.key, String(field[from])]),
        ),
        channels:
            from === 'value'
                ? setting.channels
                : {
                      panel: setting.panel,
                      bell: setting.push,
                      push: setting.push,
                  },
        audience: from === 'value' ? setting.audience : NOBODY,
        texts: Object.fromEntries(
            setting.messages.map((message) => [message.key, message[from]]),
        ),
    };
}

/** The same limits as the server, so a wrong value shows while typing. */
function problemOf(field: SettingField, value: string): string | null {
    if (field.type === 'time') {
        return value >= String(field.min) && value <= String(field.max)
            ? null
            : `Isi pukul ${field.min} sampai ${field.max}.`;
    }

    return /^\d+$/.test(value) &&
        Number(value) >= Number(field.min) &&
        Number(value) <= Number(field.max)
        ? null
        : `Isi ${field.min} sampai ${field.max} ${field.unit}.`;
}

/** Everything that can be set on one built-in notification; saved by itself. */
export function NotificationSettingDialog({
    setting,
    options,
    limits,
    onClose,
}: {
    setting: NotificationSetting;
    options: RecipientOptions;
    limits: TextLimits;
    onClose: () => void;
}) {
    const saved = formOf(setting, 'value');
    const builtIn = formOf(setting, 'default');
    const [form, setForm] = useState<Form>(saved);
    const [message, setMessage] = useState(setting.messages[0]?.key ?? '');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    const parts: { key: Part; label: string; changed: boolean }[] = [
        ...(setting.fields.length > 0 || setting.switchable
            ? [
                  {
                      key: 'waktu' as const,
                      label:
                          setting.fields.length > 0
                              ? setting.switchable
                                  ? 'Waktu & saluran'
                                  : 'Waktu'
                              : 'Saluran',
                      changed: false,
                  },
              ]
            : []),
        ...(setting.messages.length > 0
            ? [
                  {
                      key: 'narasi' as const,
                      label: 'Narasi',
                      changed: !same(form.texts, builtIn.texts),
                  },
              ]
            : []),
        ...(setting.switchable
            ? [
                  {
                      key: 'penerima' as const,
                      label: 'Penerima',
                      changed: !same(form.audience, builtIn.audience),
                  },
              ]
            : []),
    ];
    const [part, setPart] = useState<Part>(parts[0].key);

    const dirty = !same(form, saved);
    const wrongTexts = setting.messages.filter(({ key }) => {
        const text = form.texts[key];

        return (
            textProblem(text.title, limits.title, setting.codes) !== null ||
            (text.body !== null &&
                textProblem(text.body, limits.body, setting.codes) !== null)
        );
    });
    const invalid =
        wrongTexts.length > 0 ||
        setting.fields.some(
            (field) => problemOf(field, form.values[field.key]) !== null,
        );

    const setAudience = (patch: Partial<SettingAudience>) =>
        setForm({ ...form, audience: { ...form.audience, ...patch } });

    const close = async () => {
        if (!dirty || (await confirmDiscard())) {
            onClose();
        }
    };

    const save = () => {
        setSaving(true);
        router.put(
            reminderSettings.update().url,
            { reminders: { [setting.key]: form } },
            {
                preserveScroll: true,
                onSuccess: onClose,
                onError: setErrors,
                onFinish: () => setSaving(false),
            },
        );
    };

    const errorOf = (path: string) =>
        errors[`reminders.${setting.key}.${path}`];
    const current = setting.messages.find(({ key }) => key === message);
    const otherErrors = Object.entries(errors)
        .filter(
            ([key]) => key.includes('.audience.') || !key.includes('.texts.'),
        )
        .filter(([key]) => !key.includes('.values.'))
        .map(([, text]) => text);

    return (
        <Dialog open onOpenChange={(open) => !open && void close()}>
            <DialogContent className="flex max-h-[92dvh] flex-col gap-0 p-0 sm:max-w-2xl">
                <div className="border-b border-border px-4 pt-4 md:px-5">
                    <DialogTitle className="pr-8 text-base leading-snug">
                        {setting.label}
                    </DialogTitle>
                    <DialogDescription className="mt-1 pr-6 text-[13px] leading-snug">
                        {setting.description}
                    </DialogDescription>
                    {parts.length > 1 ? (
                        <div className="mt-2 flex gap-1" role="tablist">
                            {parts.map((item) => (
                                <button
                                    key={item.key}
                                    type="button"
                                    role="tab"
                                    aria-selected={part === item.key}
                                    onClick={() => setPart(item.key)}
                                    className={cn(
                                        '-mb-px min-h-10 cursor-pointer border-b-2 px-2.5 text-[13px] font-medium whitespace-nowrap md:min-h-9',
                                        part === item.key
                                            ? 'border-primary text-foreground'
                                            : 'border-transparent text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    {item.label}
                                    {item.changed && (
                                        <>
                                            <span className="ml-1 text-xs font-normal text-muted-foreground max-sm:sr-only">
                                                (diubah)
                                            </span>
                                            <span
                                                aria-hidden
                                                className="ml-1.5 inline-block size-1.5 rounded-full bg-primary align-middle sm:hidden"
                                            />
                                        </>
                                    )}
                                </button>
                            ))}
                        </div>
                    ) : (
                        <div className="h-3" />
                    )}
                </div>

                <div className="min-h-0 flex-1 overflow-y-auto px-4 py-4 md:px-5">
                    {part === 'waktu' && (
                        <div className="grid gap-5">
                            {setting.fields.length > 0 && (
                                <div className="grid gap-3">
                                    {setting.fields.map((field) => (
                                        <FieldRow
                                            key={field.key}
                                            field={field}
                                            value={form.values[field.key]}
                                            error={errorOf(
                                                `values.${field.key}`,
                                            )}
                                            onChange={(value) =>
                                                setForm({
                                                    ...form,
                                                    values: {
                                                        ...form.values,
                                                        [field.key]: value,
                                                    },
                                                })
                                            }
                                        />
                                    ))}
                                </div>
                            )}
                            {setting.switchable && (
                                <Channels
                                    setting={setting}
                                    value={form.channels}
                                    onChange={(channels) =>
                                        setForm({ ...form, channels })
                                    }
                                />
                            )}
                        </div>
                    )}

                    {part === 'narasi' && current && (
                        <div className="grid gap-3">
                            {setting.messages.length > 1 && (
                                <label className="grid gap-1">
                                    <span className="text-xs font-medium">
                                        Teks yang diatur
                                    </span>
                                    <Select
                                        value={message}
                                        onValueChange={setMessage}
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {setting.messages.map((item) => (
                                                <SelectItem
                                                    key={item.key}
                                                    value={item.key}
                                                >
                                                    {item.label}
                                                    {same(
                                                        form.texts[item.key],
                                                        item.default,
                                                    )
                                                        ? ''
                                                        : ' (diubah)'}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </label>
                            )}
                            <NotificationTextEditor
                                key={current.key}
                                reminder={setting.key}
                                value={form.texts[current.key]}
                                codes={setting.codes}
                                limits={limits}
                                errors={{
                                    title: errorOf(
                                        `texts.${current.key}.title`,
                                    ),
                                    body: errorOf(`texts.${current.key}.body`),
                                }}
                                onChange={(text) =>
                                    setForm({
                                        ...form,
                                        texts: {
                                            ...form.texts,
                                            [current.key]: text,
                                        },
                                    })
                                }
                            />
                            {!same(
                                form.texts[current.key],
                                current.default,
                            ) && (
                                <button
                                    type="button"
                                    onClick={() =>
                                        setForm({
                                            ...form,
                                            texts: {
                                                ...form.texts,
                                                [current.key]: current.default,
                                            },
                                        })
                                    }
                                    className="min-h-9 cursor-pointer justify-self-start text-[13px] font-medium text-primary hover:underline md:min-h-0"
                                >
                                    Pakai teks bawaan
                                </button>
                            )}
                        </div>
                    )}

                    {part === 'penerima' && (
                        <div className="grid gap-5">
                            <div className="grid gap-3">
                                <p className="text-[13px] leading-snug text-muted-foreground">
                                    Kosong berarti semua penerima di atas.
                                    Pilihan di sini hanya mempersempitnya
                                    {setting.push
                                        ? '; untuk menambah penerima lain, pakai tembusan.'
                                        : '.'}
                                </p>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Labelled label="Hanya role">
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
                                    <Labelled label="Hanya unit">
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
                                </div>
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
                            {setting.push && (
                                <div className="grid gap-3 border-t border-border pt-4">
                                    <p className="text-[13px] leading-snug text-muted-foreground">
                                        <span className="font-medium text-foreground">
                                            Tembusan.
                                        </span>{' '}
                                        Ikut menerima di lonceng dan HP. Role
                                        hanya menerima untuk unitnya sendiri.
                                    </p>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <Labelled label="Tembusan ke role">
                                            <MultiSelect
                                                options={options.roles}
                                                value={form.audience.copy_roles}
                                                onChange={(copy_roles) =>
                                                    setAudience({ copy_roles })
                                                }
                                                placeholder="Tidak ada"
                                                searchPlaceholder="Cari role…"
                                            />
                                        </Labelled>
                                        <Labelled label="Tembusan ke akun">
                                            <MultiSelect
                                                options={options.users}
                                                value={
                                                    form.audience.copy_user_ids
                                                }
                                                onChange={(copy_user_ids) =>
                                                    setAudience({
                                                        copy_user_ids,
                                                    })
                                                }
                                                placeholder="Tidak ada"
                                                searchPlaceholder="Cari nama, jabatan, atau unit…"
                                            />
                                        </Labelled>
                                    </div>
                                </div>
                            )}
                        </div>
                    )}
                </div>

                <div className="border-t border-border px-4 py-3 md:px-5">
                    {(otherErrors.length > 0 || (invalid && dirty)) && (
                        <p className="mb-2 text-xs text-destructive">
                            {otherErrors[0] ??
                                (wrongTexts.length > 0
                                    ? `Perbaiki dulu narasi "${wrongTexts[0].label}".`
                                    : 'Perbaiki isian yang ditandai merah.')}
                        </p>
                    )}
                    <div className="flex items-center gap-2">
                        <Button
                            type="button"
                            variant="ghost"
                            className="mr-auto px-2"
                            disabled={saving || same(form, builtIn)}
                            onClick={() => setForm(builtIn)}
                        >
                            <RotateCcw className="size-4" />
                            <span>
                                Isi bawaan
                                <span className="sr-only">
                                    {' '}
                                    untuk {setting.label}
                                </span>
                            </span>
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={saving}
                            onClick={() => void close()}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            disabled={saving || invalid || !dirty}
                            onClick={save}
                        >
                            {saving ? 'Menyimpan…' : 'Simpan'}
                        </Button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}

const same = (a: unknown, b: unknown): boolean =>
    JSON.stringify(a) === JSON.stringify(b);

export function Labelled({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid min-w-0 gap-1">
            <span className="text-xs font-medium">{label}</span>
            {children}
            <Problem text={error} />
        </div>
    );
}

function FieldRow({
    field,
    value,
    error,
    onChange,
}: {
    field: SettingField;
    value: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    const problem = problemOf(field, value) ?? error;

    return (
        <label className="block text-[13px]">
            <span className="grid grid-cols-[minmax(0,1fr)_6.5rem_2.75rem] items-center gap-2">
                <span>{field.label}</span>
                <Input
                    type={field.type}
                    value={value}
                    min={field.min}
                    max={field.max}
                    step={field.type === 'time' ? 300 : 1}
                    inputMode={field.type === 'number' ? 'numeric' : undefined}
                    aria-invalid={problem ? true : undefined}
                    onChange={(e) => onChange(e.target.value)}
                    className="h-10 tabular-nums md:h-9"
                />
                <span className="text-xs text-muted-foreground">
                    {field.unit}
                </span>
            </span>
            {problem ? (
                <Problem text={problem} className="mt-0.5 block" />
            ) : (
                value !== String(field.default) && (
                    <span className="mt-0.5 block text-xs text-muted-foreground">
                        Bawaan {field.default} {field.unit}
                    </span>
                )
            )}
        </label>
    );
}

function Channels({
    setting,
    value,
    onChange,
}: {
    setting: NotificationSetting;
    value: Record<Channel, boolean>;
    onChange: (value: Record<Channel, boolean>) => void;
}) {
    const channels: { key: Channel; label: string; about: string }[] = [
        ...(setting.panel
            ? [
                  {
                      key: 'panel' as const,
                      label: 'Panel',
                      about: 'Kotak peringatan di dalam aplikasi',
                  },
              ]
            : []),
        ...(setting.push
            ? [
                  {
                      key: 'bell' as const,
                      label: 'Lonceng',
                      about: 'Halaman Notifikasi di aplikasi',
                  },
                  {
                      key: 'push' as const,
                      label: 'Notifikasi HP',
                      about: 'Muncul di layar HP, butuh lonceng',
                  },
              ]
            : []),
    ];

    return (
        <fieldset className="grid gap-2">
            <legend className="mb-2 text-xs font-medium">Tampil di</legend>
            {channels.map((channel) => {
                const blocked = channel.key === 'push' && !value.bell;

                return (
                    <label
                        key={channel.key}
                        className={cn(
                            'flex min-h-9 items-center gap-2.5 text-[13px] md:min-h-0',
                            blocked
                                ? 'text-muted-foreground'
                                : 'cursor-pointer',
                        )}
                    >
                        <Checkbox
                            checked={value[channel.key] && !blocked}
                            disabled={blocked}
                            onCheckedChange={(checked) =>
                                onChange({
                                    ...value,
                                    [channel.key]: checked === true,
                                })
                            }
                        />
                        <span>
                            {channel.label}
                            <span className="text-muted-foreground">
                                {' '}
                                · {channel.about}
                            </span>
                        </span>
                    </label>
                );
            })}
        </fieldset>
    );
}
