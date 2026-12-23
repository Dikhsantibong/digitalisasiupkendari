import { Head, router } from '@inertiajs/react';
import { Download, Droplets, Loader2, Save } from 'lucide-react';
import { useMemo, useState } from 'react';
import {
    EntryBadge,
    MobileEntryCard,
    MobileEntryList,
    MobileFormScreen,
} from '@/components/mobile/entry-flow';
import { formatStamp } from '@/components/monitoring/shared';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import fuelFacilityInput from '@/routes/fuel-facility/input';
import analisaAirPendingin from '@/routes/fuel-facility/input/analisa-air-pendingin';

type Field =
    | 'raw_ph'
    | 'raw_tds'
    | 'raw_conductivity'
    | 'raw_caco3'
    | 'makeup_ph'
    | 'makeup_tds'
    | 'makeup_conductivity'
    | 'makeup_caco3';
type Row = Partial<Record<Field | 'keterangan', number | string>>;
type Sheet = Record<string, Row>;
type Filters = { unit_id: number; month: number; year: number };

type Props = {
    filters: Filters;
    period_label: string;
    days_in_month: number;
    readings: Sheet;
    averages: Partial<Record<Field, number>>;
    catatan: string;
    saved_at: string | null;
    saved_by: string | null;
    options: { units: { id: number; name: string }[]; years: number[] };
    can_write: boolean;
};

/** The two water samples of the form, each with the same four measurements. */
const GROUPS: { key: 'raw' | 'makeup'; label: string; fields: Field[] }[] = [
    {
        key: 'raw',
        label: 'Raw Water',
        fields: ['raw_ph', 'raw_tds', 'raw_conductivity', 'raw_caco3'],
    },
    {
        key: 'makeup',
        label: 'Makeup',
        fields: [
            'makeup_ph',
            'makeup_tds',
            'makeup_conductivity',
            'makeup_caco3',
        ],
    },
];
const FIELDS = GROUPS.flatMap((group) => group.fields);
const MEASURE: Record<
    'ph' | 'tds' | 'conductivity' | 'caco3',
    { label: string; unit: string }
> = {
    ph: { label: 'pH', unit: '' },
    tds: { label: 'TDS', unit: 'ppm' },
    conductivity: { label: 'Conductivity', unit: 'µS/cm' },
    caco3: { label: 'CaCO₃', unit: 'mg/l' },
};
const measureOf = (field: Field) =>
    MEASURE[field.replace(/^(raw|makeup)_/, '') as keyof typeof MEASURE];
const NUMBER = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });

const toText = (value: number | string | undefined): string =>
    value === undefined || value === null ? '' : String(value);
const toNumber = (value: number | string | undefined): number | null => {
    const text = toText(value).replace(',', '.').trim();

    if (text === '' || text === '-') {
        return null;
    }

    const parsed = Number(text);

    return Number.isFinite(parsed) ? parsed : null;
};
const longDate = (day: number, period: { month: number; year: number }) =>
    new Date(period.year, period.month - 1, day).toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
const rowFilled = (row: Row | undefined) =>
    !!row && Object.values(row).some((value) => toText(value).trim() !== '');

// The look of the Excel form: green date column & sub-heads, blue groups, yellow cells.
const thGreen =
    'border border-black bg-[#6aa84f] px-1 py-1 text-center text-[11px] font-bold text-black dark:border-white';
const thBlue =
    'border border-black bg-[#00b0f0] px-1 py-1 text-center text-[11px] font-semibold text-black dark:border-white';
const tdCell =
    'h-7 border border-black bg-[#ffff00] p-0 text-center dark:border-white/60 dark:bg-yellow-900/40';
const cellInput =
    'h-7 w-full min-w-14 bg-transparent px-1 text-center text-xs text-black tabular-nums outline-none focus:bg-white focus:ring-1 focus:ring-primary disabled:cursor-not-allowed dark:text-yellow-50 dark:focus:bg-yellow-950';

/**
 * Fuel Facility — Form Analisa Air Pendingin (Make Up / Raw Water), user
 * 2026-12-09: the monthly Excel form typed per tanggal (desktop) or per
 * tanggal card (phone), saved in one go, printed as the form.
 */
export default function AnalisaAirPendinginPage({
    filters,
    period_label,
    days_in_month,
    readings: saved,
    catatan,
    saved_at,
    saved_by,
    options,
    can_write,
}: Props) {
    const compact = useCompactLayout();
    const [sheet, setSheet] = useState<Sheet>(saved);
    const [note, setNote] = useState(catatan);
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    // Phone: the tanggal open on the form screen (a copy, applied on Simpan).
    const [draft, setDraft] = useState<{
        day: number;
        row: Row;
        isNew: boolean;
    } | null>(null);

    const days = Array.from({ length: days_in_month }, (_, i) => i + 1);
    const dirty = useMemo(
        () =>
            JSON.stringify(sheet) !== JSON.stringify(saved) || note !== catatan,
        [sheet, saved, note, catatan],
    );

    /** Live average of a field over the days it is filled. */
    const average = (field: Field): number | null => {
        const values = days
            .map((day) => toNumber(sheet[day]?.[field]))
            .filter((value): value is number => value !== null);

        return values.length > 0
            ? values.reduce((total, value) => total + value, 0) / values.length
            : null;
    };

    const setCell = (day: number, field: Field | 'keterangan', value: string) =>
        setSheet((current) => {
            const row = { ...(current[day] ?? {}) };

            if (value === '') {
                delete row[field];
            } else {
                row[field] =
                    field === 'keterangan' ? value : value.replace(',', '.');
            }

            return { ...current, [day]: row };
        });

    const visit = (patch: Partial<Filters>) => {
        if (
            dirty &&
            can_write &&
            !window.confirm(
                'Perubahan belum disimpan. Pindah halaman dan buang perubahan?',
            )
        ) {
            return;
        }

        router.get(
            analisaAirPendingin.index().url,
            { ...filters, ...patch },
            { preserveScroll: true },
        );
    };

    /** Save a sheet (the desktop's, or the phone's with its form merged in). */
    const saveSheet = (next: Sheet, nextNote: string, onDone?: () => void) => {
        setSaving(true);
        setErrors({});
        router.post(
            analisaAirPendingin.store().url,
            { ...filters, readings: next, catatan: nextNote },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    const props = page.props as unknown as Props;
                    setSheet(props.readings);
                    setNote(props.catatan);
                    onDone?.();
                },
                onError: (errs) => setErrors(errs),
                onFinish: () => setSaving(false),
            },
        );
    };
    const save = () => saveSheet(sheet, note);

    const openPdf = () =>
        window.open(analisaAirPendingin.pdf({ query: filters }).url, '_blank');

    const errorList = Object.values(errors);
    const errorBox = errorList.length > 0 && (
        <div className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-[13px] text-destructive">
            {errorList.slice(0, 5).map((message) => (
                <p key={message}>{message}</p>
            ))}
            {errorList.length > 5 && (
                <p>… dan {errorList.length - 5} lainnya.</p>
            )}
        </div>
    );

    const filterBar = (
        <div
            className={cn(
                compact
                    ? 'grid grid-cols-1 gap-2'
                    : 'flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3',
            )}
        >
            {options.units.length > 1 && (
                <OperasiSelect
                    label="Unit"
                    value={String(filters.unit_id)}
                    onChange={(v) => visit({ unit_id: Number(v) })}
                    options={options.units.map((u) => ({
                        value: String(u.id),
                        label: u.name,
                    }))}
                    className={compact ? 'w-full' : 'w-56'}
                />
            )}
            <OperasiSelect
                label="Bulan"
                value={String(filters.month)}
                onChange={(v) => visit({ month: Number(v) })}
                options={OPERASI_MONTHS.map((label, index) => ({
                    value: String(index + 1),
                    label,
                }))}
                className={compact ? 'w-full' : undefined}
            />
            <OperasiSelect
                label="Tahun"
                value={String(filters.year)}
                onChange={(v) => visit({ year: Number(v) })}
                options={options.years.map((y) => ({
                    value: String(y),
                    label: String(y),
                }))}
                className={compact ? 'w-full' : 'w-28'}
            />
            {saved_at && (
                <span
                    className={cn(
                        'text-[12px] text-muted-foreground',
                        !compact && 'ml-auto pb-2',
                    )}
                >
                    Disimpan {formatStamp(saved_at)}
                    {saved_by ? ` oleh ${saved_by}` : ''}
                </span>
            )}
        </div>
    );

    if (compact) {
        const formRow = draft?.row ?? {};
        const draftError = (field: string) =>
            draft ? errors[`readings.${draft.day}.${field}`] : undefined;
        const openDay = (day: number) =>
            setDraft({ day, row: { ...(sheet[day] ?? {}) }, isNew: false });
        const openNew = () => {
            const today = new Date();
            const thisMonth =
                today.getMonth() + 1 === filters.month &&
                today.getFullYear() === filters.year;
            const day =
                thisMonth && !rowFilled(sheet[today.getDate()])
                    ? today.getDate()
                    : (days.find((d) => !rowFilled(sheet[d])) ?? 1);

            setErrors({});
            setDraft({ day, row: { ...(sheet[day] ?? {}) }, isNew: true });
        };
        const setDraftCell = (field: Field | 'keterangan', value: string) =>
            setDraft((current) => {
                if (!current) {
                    return current;
                }

                const row = { ...current.row };

                if (value === '') {
                    delete row[field];
                } else {
                    row[field] =
                        field === 'keterangan'
                            ? value
                            : value.replace(',', '.');
                }

                return { ...current, row };
            });
        const saveDraft = () => {
            if (!draft) {
                return;
            }

            const next = { ...sheet };

            if (rowFilled(draft.row)) {
                next[draft.day] = draft.row;
            } else {
                delete next[draft.day];
            }

            saveSheet(next, note, () => setDraft(null));
        };
        const removeDraft = () => {
            if (
                !draft ||
                !window.confirm(
                    `Hapus analisa tanggal ${draft.day} ${period_label}?`,
                )
            ) {
                return;
            }

            const next = { ...sheet };
            delete next[draft.day];
            saveSheet(next, note, () => setDraft(null));
        };
        const entryDays = days.filter((day) => rowFilled(sheet[day])).reverse();
        const show = (value: number | string | undefined) =>
            toText(value) === '' ? '–' : NUMBER.format(toNumber(value) ?? 0);

        return (
            <>
                <Head title="Analisa Air Pendingin" />
                <MobileEntryList
                    heading={`Analisa ${period_label}`}
                    count={entryDays.length}
                    empty={`Belum ada analisa air pendingin ${period_label}. Tekan Tambah untuk mengisi.`}
                    canWrite={can_write}
                    onAdd={openNew}
                    onSave={() => saveSheet(sheet, note)}
                    saving={saving}
                    dirty={dirty}
                >
                    {entryDays.map((day) => {
                        const row = sheet[day] ?? {};
                        const hasRaw = GROUPS[0].fields.some(
                            (field) => toText(row[field]) !== '',
                        );
                        const hasMakeup = GROUPS[1].fields.some(
                            (field) => toText(row[field]) !== '',
                        );

                        return (
                            <MobileEntryCard
                                key={day}
                                title={longDate(day, filters)}
                                subtitle={toText(row.keterangan) || undefined}
                                badge={
                                    <EntryBadge
                                        tone={
                                            hasRaw && hasMakeup
                                                ? 'done'
                                                : 'info'
                                        }
                                    >
                                        {hasRaw && hasMakeup
                                            ? 'Raw + Makeup'
                                            : hasRaw
                                              ? 'Raw Water'
                                              : hasMakeup
                                                ? 'Makeup'
                                                : 'Keterangan'}
                                    </EntryBadge>
                                }
                                meta={[
                                    [
                                        'Raw pH / TDS',
                                        `${show(row.raw_ph)} / ${show(row.raw_tds)}`,
                                    ],
                                    [
                                        'Makeup pH / TDS',
                                        `${show(row.makeup_ph)} / ${show(row.makeup_tds)}`,
                                    ],
                                ]}
                                onClick={() => {
                                    setErrors({});
                                    openDay(day);
                                }}
                            />
                        );
                    })}
                </MobileEntryList>

                {draft && (
                    <MobileFormScreen
                        title={
                            draft.isNew
                                ? 'Analisa baru'
                                : longDate(draft.day, filters)
                        }
                        subtitle="Analisa Air Pendingin · Make Up / Raw Water"
                        onBack={() => setDraft(null)}
                        onSave={saveDraft}
                        saving={saving}
                        saveDisabled={!rowFilled(draft.row)}
                        canWrite={can_write}
                        onDelete={
                            !draft.isNew && can_write ? removeDraft : undefined
                        }
                    >
                        <div className="flex flex-col gap-4">
                            {draft.isNew && (
                                <div className="flex flex-col gap-1 text-[13px]">
                                    <span className="text-muted-foreground">
                                        Tanggal
                                    </span>
                                    <Select
                                        value={String(draft.day)}
                                        onValueChange={(value) => {
                                            const day = Number(value);
                                            setDraft({
                                                day,
                                                row: { ...(sheet[day] ?? {}) },
                                                isNew: true,
                                            });
                                        }}
                                    >
                                        <SelectTrigger className="h-11 w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent position="popper">
                                            {days.map((day) => (
                                                <SelectItem
                                                    key={day}
                                                    value={String(day)}
                                                >
                                                    {longDate(day, filters)}
                                                    {rowFilled(sheet[day])
                                                        ? ' · sudah diisi'
                                                        : ''}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}

                            {errorBox}

                            {GROUPS.map((group) => (
                                <div
                                    key={group.key}
                                    className="list-rise flex flex-col gap-2.5 rounded-xl border border-border bg-card p-3"
                                >
                                    <p className="flex items-center gap-1.5 font-semibold text-foreground">
                                        <Droplets className="size-4 text-sky-500" />
                                        {group.label}
                                    </p>
                                    <div className="grid grid-cols-2 gap-2">
                                        {group.fields.map((field) => {
                                            const measure = measureOf(field);

                                            return (
                                                <label
                                                    key={field}
                                                    className="flex flex-col gap-1 text-[12px] font-medium text-muted-foreground"
                                                >
                                                    <span>
                                                        {measure.label}
                                                        {measure.unit
                                                            ? ` (${measure.unit})`
                                                            : ''}
                                                    </span>
                                                    <Input
                                                        inputMode="decimal"
                                                        value={toText(
                                                            formRow[field],
                                                        )}
                                                        onChange={(e) =>
                                                            setDraftCell(
                                                                field,
                                                                e.target.value,
                                                            )
                                                        }
                                                        disabled={!can_write}
                                                        placeholder="-"
                                                        aria-invalid={Boolean(
                                                            draftError(field),
                                                        )}
                                                        className="h-11 text-center text-[15px] font-semibold tabular-nums"
                                                    />
                                                </label>
                                            );
                                        })}
                                    </div>
                                </div>
                            ))}

                            <label className="flex flex-col gap-1 text-[13px] text-muted-foreground">
                                Keterangan
                                <Textarea
                                    value={toText(formRow.keterangan)}
                                    onChange={(e) =>
                                        setDraftCell(
                                            'keterangan',
                                            e.target.value,
                                        )
                                    }
                                    disabled={!can_write}
                                    rows={2}
                                    maxLength={255}
                                    placeholder="Opsional"
                                />
                            </label>

                            <p className="text-[11.5px] text-muted-foreground">
                                Kosongkan bila tidak diukur. Angka desimal boleh
                                memakai koma atau titik.
                            </p>
                        </div>
                    </MobileFormScreen>
                )}
            </>
        );
    }

    return (
        <>
            <Head title="Analisa Air Pendingin" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Analisa Air Pendingin"
                    description={`Form analisa air pendingin Make Up / Raw Water per tanggal — ${period_label}. Kosongkan sel yang tidak diukur.`}
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            {dirty && (
                                <span className="text-[13px] text-amber-600">
                                    Ada perubahan belum disimpan.
                                </span>
                            )}
                            <Button
                                variant="outline"
                                onClick={openPdf}
                                className="gap-1.5"
                            >
                                <Download className="size-4 text-rose-600" />
                                PDF
                            </Button>
                            {can_write && (
                                <Button
                                    onClick={save}
                                    disabled={saving || !dirty}
                                    className="gap-1.5"
                                >
                                    {saving ? (
                                        <Loader2 className="size-4 animate-spin" />
                                    ) : (
                                        <Save className="size-4" />
                                    )}
                                    {saving ? 'Menyimpan…' : 'Simpan'}
                                </Button>
                            )}
                        </div>
                    }
                />

                {filterBar}
                {errorBox}

                <div className="overflow-x-auto rounded-md border border-border bg-card">
                    <div className="border-b border-border py-2 text-center text-[12px] leading-snug font-bold">
                        FORM ANALISA AIR PENDINGIN
                        <br />
                        MAKE UP/RAW WATER
                        <br />
                        PERIODE {period_label.toUpperCase()}
                    </div>
                    <table className="w-full border-collapse border-2 border-black text-xs dark:border-white">
                        <thead>
                            <tr>
                                <th
                                    rowSpan={3}
                                    className={cn(
                                        thGreen,
                                        'sticky left-0 z-20 w-24 min-w-24',
                                    )}
                                >
                                    TANGGAL
                                </th>
                                {GROUPS.map((group) => (
                                    <th
                                        key={group.key}
                                        colSpan={group.fields.length}
                                        className={thBlue}
                                    >
                                        {group.label.toUpperCase()}
                                    </th>
                                ))}
                                <th
                                    rowSpan={3}
                                    className={cn(thGreen, 'min-w-40')}
                                >
                                    KETERANGAN
                                </th>
                            </tr>
                            <tr>
                                {FIELDS.map((field) => (
                                    <th
                                        key={field}
                                        className={cn(thGreen, 'font-normal')}
                                    >
                                        {['TDS', 'Conductivity'].includes(
                                            measureOf(field).label,
                                        )
                                            ? measureOf(field).label
                                            : ''}
                                    </th>
                                ))}
                            </tr>
                            <tr>
                                {FIELDS.map((field) => {
                                    const measure = measureOf(field);

                                    return (
                                        <th
                                            key={field}
                                            className={cn(
                                                thBlue,
                                                'font-normal',
                                            )}
                                        >
                                            {measure.label === 'pH'
                                                ? 'PH'
                                                : measure.label === 'CaCO₃'
                                                  ? 'CaCO₃ (mg/l)'
                                                  : measure.unit}
                                        </th>
                                    );
                                })}
                            </tr>
                        </thead>
                        <tbody>
                            {days.map((day) => (
                                <tr key={day}>
                                    <td
                                        className={cn(
                                            'sticky left-0 z-10 border border-black bg-[#6aa84f] px-1 text-center font-semibold text-black tabular-nums dark:border-white/60',
                                        )}
                                    >
                                        {String(day).padStart(2, '0')}/
                                        {String(filters.month).padStart(2, '0')}
                                        /{filters.year}
                                    </td>
                                    {FIELDS.map((field) => {
                                        const error =
                                            errors[`readings.${day}.${field}`];

                                        return (
                                            <td
                                                key={field}
                                                className={cn(
                                                    tdCell,
                                                    error &&
                                                        'bg-destructive/20',
                                                )}
                                                title={error}
                                            >
                                                <input
                                                    inputMode="decimal"
                                                    value={toText(
                                                        sheet[day]?.[field],
                                                    )}
                                                    onChange={(e) =>
                                                        setCell(
                                                            day,
                                                            field,
                                                            e.target.value,
                                                        )
                                                    }
                                                    disabled={!can_write}
                                                    placeholder={
                                                        field.endsWith('caco3')
                                                            ? '-'
                                                            : ''
                                                    }
                                                    className={cellInput}
                                                    aria-label={`${field.startsWith('raw') ? 'Raw Water' : 'Makeup'} ${measureOf(field).label} tanggal ${day}`}
                                                />
                                            </td>
                                        );
                                    })}
                                    <td className={tdCell}>
                                        <input
                                            value={toText(
                                                sheet[day]?.keterangan,
                                            )}
                                            onChange={(e) =>
                                                setCell(
                                                    day,
                                                    'keterangan',
                                                    e.target.value,
                                                )
                                            }
                                            disabled={!can_write}
                                            maxLength={255}
                                            className={cn(
                                                cellInput,
                                                'text-left',
                                            )}
                                            aria-label={`Keterangan tanggal ${day}`}
                                        />
                                    </td>
                                </tr>
                            ))}
                            <tr className="bg-amber-200 font-bold text-black dark:bg-amber-800 dark:text-amber-50">
                                <td className="sticky left-0 z-10 border border-black bg-amber-200 px-1 py-1 text-center dark:border-white/60 dark:bg-amber-800">
                                    RATA-RATA
                                </td>
                                {FIELDS.map((field) => {
                                    const value = average(field);

                                    return (
                                        <td
                                            key={field}
                                            className="border border-black px-1 text-center tabular-nums dark:border-white/60"
                                        >
                                            {value === null
                                                ? ''
                                                : NUMBER.format(value)}
                                        </td>
                                    );
                                })}
                                <td className="border border-black dark:border-white/60" />
                            </tr>
                        </tbody>
                    </table>
                </div>

                <label className="flex flex-col gap-1 text-[13px] text-muted-foreground">
                    Catatan
                    <Textarea
                        value={note}
                        onChange={(e) => setNote(e.target.value)}
                        disabled={!can_write}
                        rows={2}
                        placeholder="Catatan analisa air pendingin bulan ini (opsional)"
                    />
                </label>
            </div>
        </>
    );
}

AnalisaAirPendinginPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        {
            title: 'Input Project Fuel Facility',
            href: fuelFacilityInput.index(),
        },
        {
            title: 'Analisa Air Pendingin',
            href: analisaAirPendingin.index(),
        },
    ],
};
