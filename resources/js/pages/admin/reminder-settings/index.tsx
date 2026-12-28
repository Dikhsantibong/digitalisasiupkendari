import { Head, router, usePage } from '@inertiajs/react';
import { AlertTriangle, RotateCcw, Save } from 'lucide-react';
import { useState } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import reminderSettings from '@/routes/admin/reminder-settings';

type Field = {
    key: string;
    type: 'time' | 'number';
    label: string;
    unit: string;
    value: number | string;
    default: number | string;
    min: number | string;
    max: number | string;
};

type Reminder = {
    key: string;
    label: string;
    description: string;
    /** Shown as a panel inside the app. */
    panel: boolean;
    /** Sent to the bell and the phone. */
    push: boolean;
    switchable: boolean;
    active: boolean;
    fields: Field[];
};

type Props = {
    groups: { label: string; reminders: Reminder[] }[];
    scheduler: { running: boolean; last_run_at: string | null };
    last_change: { at: string | null; by: string | null } | null;
};

type Entry = { active: boolean; values: Record<string, string> };
type Form = Record<string, Entry>;

function formOf(reminders: Reminder[], from: 'value' | 'default'): Form {
    return Object.fromEntries(
        reminders.map((reminder) => [
            reminder.key,
            {
                active: from === 'default' || reminder.active,
                values: Object.fromEntries(
                    reminder.fields.map((field) => [
                        field.key,
                        String(field[from]),
                    ]),
                ),
            },
        ]),
    );
}

function sameEntry(a: Entry, b: Entry): boolean {
    return (
        a.active === b.active &&
        Object.keys(a.values).every((key) => a.values[key] === b.values[key])
    );
}

function sameForm(a: Form, b: Form): boolean {
    return Object.keys(a).every((key) => sameEntry(a[key], b[key]));
}

/** The same limits as the server, so a wrong value shows while typing. */
function problemOf(field: Field, value: string): string | null {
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

function appearsAs(reminder: Reminder): string {
    if (reminder.panel && reminder.push) {
        return 'Panel & notifikasi';
    }

    return reminder.panel ? 'Panel' : 'Notifikasi';
}

function FieldRow({
    field,
    value,
    disabled,
    error,
    onChange,
}: {
    field: Field;
    value: string;
    disabled: boolean;
    error?: string;
    onChange: (value: string) => void;
}) {
    const problem = problemOf(field, value) ?? error;

    return (
        <label className="block text-[13px]">
            <span className="grid grid-cols-[minmax(0,1fr)_6.5rem_2.75rem] items-center gap-2">
                <span className={cn(disabled && 'text-muted-foreground')}>
                    {field.label}
                </span>
                <Input
                    type={field.type}
                    value={value}
                    min={field.min}
                    max={field.max}
                    step={field.type === 'time' ? 300 : 1}
                    inputMode={field.type === 'number' ? 'numeric' : undefined}
                    // A wrong value stays reachable: it would block saving.
                    disabled={disabled && !problem}
                    aria-invalid={problem ? true : undefined}
                    onChange={(e) => onChange(e.target.value)}
                    className="h-10 tabular-nums md:h-8"
                />
                <span className="text-[12px] text-muted-foreground">
                    {field.unit}
                </span>
            </span>
            {problem ? (
                <span className="mt-0.5 block text-[12px] text-destructive">
                    {problem}
                </span>
            ) : (
                value !== String(field.default) && (
                    <span className="mt-0.5 block text-[12px] text-muted-foreground">
                        Bawaan {field.default} {field.unit}
                    </span>
                )
            )}
        </label>
    );
}

export default function ReminderSettingsPage({
    groups,
    scheduler,
    last_change,
}: Props) {
    const errors = usePage().props.errors as Record<string, string>;
    const reminders = groups.flatMap((group) => group.reminders);
    const saved = formOf(reminders, 'value');
    const defaults = formOf(reminders, 'default');
    const [form, setForm] = useState<Form>(saved);
    const [saving, setSaving] = useState(false);

    const dirty = !sameForm(form, saved);
    const invalid = reminders.some((reminder) =>
        reminder.fields.some(
            (field) =>
                problemOf(field, form[reminder.key].values[field.key]) !== null,
        ),
    );

    const change = (key: string, patch: Partial<Entry>) =>
        setForm((current) => ({
            ...current,
            [key]: { ...current[key], ...patch },
        }));

    const save = () => {
        setSaving(true);
        router.put(
            reminderSettings.update().url,
            { reminders: form },
            { preserveScroll: true, onFinish: () => setSaving(false) },
        );
    };

    return (
        <>
            <Head title="Pengaturan Notifikasi" />
            <div className="flex w-full flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Pengaturan Notifikasi"
                    description="Nyalakan, matikan, dan atur waktu pengingat otomatis untuk semua akun. Panel adalah kotak peringatan di dalam aplikasi; notifikasi adalah lonceng dan notifikasi HP."
                    actions={
                        <Button
                            type="button"
                            variant="outline"
                            disabled={saving || sameForm(form, defaults)}
                            onClick={() => setForm(defaults)}
                        >
                            <RotateCcw className="size-4" />
                            Isi nilai bawaan
                        </Button>
                    }
                />

                {!scheduler.running && (
                    <div
                        role="alert"
                        className="flex items-start gap-2.5 rounded-md border border-amber-300 bg-amber-50 px-3 py-2.5 text-[13px] text-amber-950 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100"
                    >
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                        <p>
                            Penjadwal server tidak berjalan
                            {scheduler.last_run_at &&
                                ` sejak ${scheduler.last_run_at}`}
                            , jadi lonceng dan notifikasi HP tidak terkirim.
                            Panel di dalam aplikasi tetap tampil.
                        </p>
                    </div>
                )}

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
                                {group.reminders.map((reminder) => {
                                    const entry = form[reminder.key];

                                    return (
                                        <div
                                            key={reminder.key}
                                            className="grid gap-x-8 gap-y-3 px-4 py-3 lg:grid-cols-[minmax(0,1fr)_27rem]"
                                        >
                                            <label
                                                className={cn(
                                                    'flex items-start gap-3',
                                                    reminder.switchable &&
                                                        'cursor-pointer',
                                                )}
                                            >
                                                {reminder.switchable && (
                                                    <Checkbox
                                                        checked={entry.active}
                                                        onCheckedChange={(
                                                            checked,
                                                        ) =>
                                                            change(
                                                                reminder.key,
                                                                {
                                                                    active:
                                                                        checked ===
                                                                        true,
                                                                },
                                                            )
                                                        }
                                                        className="mt-0.5"
                                                    />
                                                )}
                                                <span className="min-w-0">
                                                    <span className="flex flex-wrap items-baseline gap-x-2">
                                                        <span className="text-[14px] font-medium text-foreground">
                                                            {reminder.label}
                                                        </span>
                                                        {reminder.switchable && (
                                                            <span className="text-[12px] text-muted-foreground">
                                                                {entry.active
                                                                    ? appearsAs(
                                                                          reminder,
                                                                      )
                                                                    : 'Tidak dikirim'}
                                                            </span>
                                                        )}
                                                    </span>
                                                    <span className="mt-0.5 block text-[12.5px] leading-snug text-muted-foreground">
                                                        {reminder.description}
                                                    </span>
                                                </span>
                                            </label>
                                            {reminder.fields.length > 0 && (
                                                <div className="flex flex-col gap-2">
                                                    {reminder.fields.map(
                                                        (field) => (
                                                            <FieldRow
                                                                key={field.key}
                                                                field={field}
                                                                value={
                                                                    entry
                                                                        .values[
                                                                        field
                                                                            .key
                                                                    ]
                                                                }
                                                                disabled={
                                                                    !entry.active
                                                                }
                                                                error={
                                                                    errors[
                                                                        `reminders.${reminder.key}.values.${field.key}`
                                                                    ]
                                                                }
                                                                onChange={(
                                                                    value,
                                                                ) =>
                                                                    change(
                                                                        reminder.key,
                                                                        {
                                                                            values: {
                                                                                ...entry.values,
                                                                                [field.key]:
                                                                                    value,
                                                                            },
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        ),
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        </section>
                    ))}
                </div>

                {!dirty && (
                    <p className="text-[12.5px] text-muted-foreground">
                        {last_change
                            ? `Terakhir diubah ${last_change.at} WITA${last_change.by ? ` oleh ${last_change.by}` : ''}.`
                            : 'Semua pengingat memakai nilai bawaan.'}
                    </p>
                )}

                {/* Fixed, not sticky: the app frame clips its overflow, so nothing sticks inside it. */}
                {dirty && (
                    <>
                        <div aria-hidden className="h-14 shrink-0" />
                        <div
                            role="status"
                            className="fixed inset-x-3 bottom-[max(0.75rem,env(safe-area-inset-bottom))] z-30 flex items-center justify-between gap-3 rounded-md border border-border bg-card px-3 py-2.5 shadow-sm sm:left-auto md:right-6"
                        >
                            <p className="text-[12.5px] leading-snug text-foreground">
                                {invalid
                                    ? 'Perbaiki isian yang ditandai merah.'
                                    : 'Ada perubahan yang belum disimpan.'}
                            </p>
                            <div className="flex shrink-0 gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={saving}
                                    onClick={() => setForm(saved)}
                                >
                                    Batal
                                </Button>
                                <Button
                                    type="button"
                                    disabled={invalid || saving}
                                    onClick={save}
                                >
                                    <Save className="size-4" />
                                    {saving ? 'Menyimpan…' : 'Simpan'}
                                </Button>
                            </div>
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

ReminderSettingsPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Pengaturan Notifikasi', href: reminderSettings.index() },
    ],
};
