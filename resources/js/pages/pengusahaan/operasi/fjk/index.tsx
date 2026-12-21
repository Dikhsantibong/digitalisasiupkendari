import { Head, router } from '@inertiajs/react';
import { Loader2, RotateCcw, Save } from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { ExportActions, PhoneExportActions } from '@/components/export-actions';
import { StickyActionBar } from '@/components/mobile/sticky-action-bar';
import { formatStamp } from '@/components/monitoring/shared';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import operasiPengusahaan from '@/routes/operasi/pengusahaan';
import fjk from '@/routes/operasi/pengusahaan/fjk';

const TEXTS = ['no_sektor', 'no_sentral', 'no_unit'] as const;
const OPENINGS = ['jsmo_awal', 'jsi_awal', 'jsb_awal'] as const;
const EVENTS = ['to', 'so', 'mo'] as const;

type Text = (typeof TEXTS)[number];
type Opening = (typeof OPENINGS)[number];
type EventKey = (typeof EVENTS)[number];

type Column = {
    machine: {
        id: number;
        name: string;
        merk: string | null;
        type: string | null;
    };
    no_sektor: string;
    no_sentral: string;
    no_unit: string;
    openings: Record<Opening, number | null>;
    carried: Record<Opening, boolean>;
    jk_source: Record<string, number>;
    jk: Record<string, number>;
    events: Record<EventKey, { bulan: string; jsmo: number | null }>;
};

type Filters = { unit_id: number; month: number; year: number };

type Props = {
    unit: { id: number; name: string };
    units: { id: number; name: string }[];
    filters: Filters;
    period_label: string;
    columns: Column[];
    saved_at: string | null;
    can_write: boolean;
};

type EventDraft = { bulan: string; jsmo: string };

/** What the user types per machine (strings, as in the cells). */
type Draft = Record<Text, string> &
    Record<Opening, string> & {
        jk: Record<number, string>;
        events: Record<EventKey, EventDraft>;
    };

const NUMBER = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});
const WHOLE = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
const YEARS = Array.from(
    { length: 7 },
    (_, i) => new Date().getFullYear() - 4 + i,
);
const TEXT_LABELS: Record<Text, string> = {
    no_sektor: 'NO SEKTOR',
    no_sentral: 'NO SENTRAL',
    no_unit: 'UNIT',
};
const LEGEND: [string, string][] = [
    ['JK', 'Jam kerja (jam operasi) bulan itu — dari Jam Pembangkit.'],
    ['JSMO', 'Jam setelah MO terakhir; setelah MO dihitung dari 0 kembali.'],
    [
        'JSI',
        'Jam setelah inspection / overhaul terakhir; setelah TO, SO, MO dihitung dari 0 kembali.',
    ],
    ['JSB', 'Jam sejak mesin beroperasi.'],
];

/** "11.115,38", "11115.38" or "11115,38" → 11115.38. */
const parse = (value: string): number | null => {
    const text = value.trim();

    if (text === '') {
        return null;
    }

    const normalized = text.includes(',')
        ? text.replace(/\./g, '').replace(',', '.')
        : text;
    const parsed = Number(normalized);

    return Number.isFinite(parsed) ? parsed : null;
};
const show = (value: number | null) => (value === null ? '' : String(value));
const fmt = (value: number) => (value === 0 ? '-' : NUMBER.format(value));

const draftOf = (column: Column, month: number): Draft => ({
    no_sektor: column.no_sektor,
    no_sentral: column.no_sentral,
    no_unit: column.no_unit,
    jsmo_awal: show(column.openings.jsmo_awal),
    jsi_awal: show(column.openings.jsi_awal),
    jsb_awal: show(column.openings.jsb_awal),
    jk: Object.fromEntries(
        Array.from({ length: month }, (_, i) => [
            i + 1,
            String(column.jk[i + 1] ?? 0),
        ]),
    ),
    events: {
        to: {
            bulan: column.events.to.bulan,
            jsmo: show(column.events.to.jsmo),
        },
        so: {
            bulan: column.events.so.bulan,
            jsmo: show(column.events.so.jsmo),
        },
        mo: {
            bulan: column.events.mo.bulan,
            jsmo: show(column.events.mo.jsmo),
        },
    },
});

/** The same rules as App\Services\Operasi\FjkSheet::compute(). */
function compute(draft: Draft, month: number, year: number) {
    const eventMonth = (event: EventKey): number | null => {
        const match = /^(\d{4})-(\d{2})$/.exec(draft.events[event].bulan);

        return match && Number(match[1]) === year ? Number(match[2]) : null;
    };
    const mo = eventMonth('mo');
    const inspection = Math.max(0, ...EVENTS.map((e) => eventMonth(e) ?? 0));
    let jsmo = parse(draft.jsmo_awal) ?? 0;
    let jsi = parse(draft.jsi_awal) ?? 0;
    let jsb = parse(draft.jsb_awal) ?? 0;
    let total = 0;
    const perMonth: Record<number, number> = {};

    for (let m = 1; m <= month; m++) {
        if (mo !== null && m === mo + 1) {
            jsmo = 0;
        }

        if (inspection > 0 && m === inspection + 1) {
            jsi = 0;
        }

        const hours = parse(draft.jk[m] ?? '') ?? 0;
        jsmo += hours;
        jsi += hours;
        jsb += hours;
        total += hours;
        perMonth[m] = jsmo;
    }

    return {
        jsmo: perMonth,
        jsi: inspection === month ? 0 : jsi,
        jsb,
        rata: total / month,
    };
}

const labelCell =
    'sticky left-0 z-10 border border-border bg-secondary px-2 py-1 text-left text-[12px] font-semibold whitespace-nowrap';
const cell = 'h-8 border border-border p-0';
const headCell =
    'border border-border bg-secondary text-center text-[12px] font-semibold';
const inputClass =
    'h-8 w-full min-w-0 bg-transparent px-2 text-right text-[13px] tabular-nums outline-none focus:bg-primary/5 disabled:cursor-default';

/**
 * FJK — Realisasi Jam Kerja Bulanan Mesin Pembangkit (user, 2026-12-22): one
 * sheet per UL and year, like the field Excel. JK comes from Jam Pembangkit
 * (Jam Operasi) and may be corrected here without changing it; JSMO, JSI, JSB
 * and JK rata-rata are computed (App\Services\Operasi\FjkSheet).
 */
export default function FjkIndex({
    unit,
    units,
    filters,
    period_label,
    columns,
    saved_at,
    can_write,
}: Props) {
    const compact = useCompactLayout();
    const month = filters.month;
    const initial = useMemo(
        () =>
            Object.fromEntries(
                columns.map((c) => [c.machine.id, draftOf(c, month)]),
            ) as Record<number, Draft>,
        [columns, month],
    );
    const [drafts, setDrafts] = useState(initial);
    const [saving, setSaving] = useState(false);
    const dirty = JSON.stringify(drafts) !== JSON.stringify(initial);
    const months = Array.from({ length: 12 }, (_, i) => i + 1);
    const shownMonths = months.slice(0, month);
    const results = Object.fromEntries(
        columns.map((c) => [
            c.machine.id,
            compute(drafts[c.machine.id], month, filters.year),
        ]),
    );

    const patch = (id: number, change: (draft: Draft) => Draft) =>
        setDrafts((current) => ({ ...current, [id]: change(current[id]) }));
    const setEvent = (
        id: number,
        event: EventKey,
        change: Partial<EventDraft>,
    ) =>
        patch(id, (d) => ({
            ...d,
            events: { ...d.events, [event]: { ...d.events[event], ...change } },
        }));
    const setJk = (id: number, m: number, value: string) =>
        patch(id, (d) => ({ ...d, jk: { ...d.jk, [m]: value } }));
    const sourceOf = (column: Column, m: number) =>
        Number(column.jk_source[m] ?? 0);
    const jkEdited = (column: Column, m: number) =>
        Math.abs(
            (parse(drafts[column.machine.id].jk[m] ?? '') ?? 0) -
                sourceOf(column, m),
        ) > 0.004;
    const editedCount = columns.reduce(
        (sum, c) => sum + shownMonths.filter((m) => jkEdited(c, m)).length,
        0,
    );
    const resyncJk = () =>
        setDrafts((current) =>
            Object.fromEntries(
                columns.map((c) => [
                    c.machine.id,
                    {
                        ...current[c.machine.id],
                        jk: Object.fromEntries(
                            shownMonths.map((m) => [m, String(sourceOf(c, m))]),
                        ),
                    },
                ]),
            ),
        );

    const visit = (next: Partial<Filters>) => {
        if (
            dirty &&
            !window.confirm(
                'Perubahan belum disimpan. Pindah halaman dan buang perubahan?',
            )
        ) {
            return;
        }

        router.get(
            fjk.index().url,
            { ...filters, ...next },
            { preserveScroll: true },
        );
    };

    const payloadOf = (column: Column) => {
        const draft = drafts[column.machine.id];
        const start = initial[column.machine.id];
        const payload: Record<
            string,
            string | number | null | Record<string, number>
        > = {};

        TEXTS.forEach((field) => {
            payload[field] = draft[field];
        });
        // A carried opening left as it is stays carried (not stored).
        OPENINGS.forEach((field) => {
            payload[field] =
                column.carried[field] && draft[field] === start[field]
                    ? null
                    : parse(draft[field]);
        });
        payload.jk = Object.fromEntries(
            Object.entries(draft.jk).map(([m, value]) => [
                m,
                parse(value) ?? 0,
            ]),
        );
        EVENTS.forEach((event) => {
            payload[`${event}_bulan`] = draft.events[event].bulan;
            payload[`${event}_jsmo`] = parse(draft.events[event].jsmo);
        });

        return payload;
    };

    const save = () => {
        router.post(
            fjk.store().url,
            {
                ...filters,
                machines: Object.fromEntries(
                    columns.map((c) => [c.machine.id, payloadOf(c)]),
                ),
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );
    };

    const query = { unit_id: filters.unit_id, month, year: filters.year };
    const saveButton = can_write && (
        <Button onClick={save} disabled={saving || !dirty}>
            {saving ? (
                <Loader2 className="size-4 animate-spin" />
            ) : (
                <Save className="size-4" />
            )}
            Simpan
        </Button>
    );
    const exportProps = {
        pdfUrl: fjk.pdf({ query }).url,
        name: 'FJK Mesin',
        dirty,
    };

    const numberInput = (
        value: string,
        onChange: (value: string) => void,
        label: string,
    ) => (
        <input
            inputMode="decimal"
            value={value}
            onChange={(e) => onChange(e.target.value.replace(/[^\d.,]/g, ''))}
            disabled={!can_write}
            aria-label={label}
            className={inputClass}
        />
    );

    return (
        <>
            <Head title="FJK Mesin" />
            <div
                className={cn(
                    'flex min-w-0 flex-col gap-4 p-4 md:p-6',
                    compact && can_write && 'pb-28',
                )}
            >
                <PageHeader
                    title="FJK Mesin"
                    description={`Realisasi jam kerja bulanan mesin pembangkit — ${unit.name}, ${period_label}. JK diambil dari Jam Pembangkit (jam operasi); JSMO, JSI dan JSB dihitung otomatis.`}
                    actions={<PhoneExportActions {...exportProps} />}
                />

                <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-secondary p-3">
                    <OperasiSelect
                        label="Unit Layanan (UL)"
                        className="w-52"
                        value={String(filters.unit_id)}
                        onChange={(value) => visit({ unit_id: Number(value) })}
                        options={units.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))}
                    />
                    <OperasiSelect
                        label="s.d. Bulan"
                        className="w-36"
                        value={String(month)}
                        onChange={(value) => visit({ month: Number(value) })}
                        options={OPERASI_MONTHS.map((label, index) => ({
                            value: String(index + 1),
                            label,
                        }))}
                    />
                    <OperasiSelect
                        label="Tahun"
                        className="w-28"
                        value={String(filters.year)}
                        onChange={(value) => visit({ year: Number(value) })}
                        options={YEARS.map((y) => ({
                            value: String(y),
                            label: String(y),
                        }))}
                    />
                    <p className="ml-auto self-center text-[13px] text-muted-foreground md:ml-0">
                        {dirty ? (
                            <span className="font-medium text-amber-700">
                                Ada perubahan yang belum disimpan
                            </span>
                        ) : saved_at ? (
                            `Tersimpan ${formatStamp(saved_at)}`
                        ) : (
                            'Belum disimpan'
                        )}
                    </p>
                    <ExportActions {...exportProps}>
                        {can_write && editedCount > 0 && (
                            <Button
                                variant="outline"
                                title="Kembalikan semua JK ke jam operasi Jam Pembangkit"
                                onClick={resyncJk}
                            >
                                <RotateCcw className="size-4" />
                                Samakan JK ({editedCount})
                            </Button>
                        )}
                        {!compact && saveButton}
                    </ExportActions>
                </div>

                <p className="text-[13px] text-muted-foreground">
                    JK dari Jam Pembangkit tampil di sel{' '}
                    <span className="rounded-sm bg-sky-100 px-1 text-sky-800 dark:bg-sky-950/60 dark:text-sky-200">
                        biru
                    </span>
                    ; bila dikoreksi menjadi{' '}
                    <span className="rounded-sm bg-amber-100 px-1 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200">
                        kuning
                    </span>{' '}
                    tanpa mengubah Jam Pembangkit. JSMO, JSI dan JSB 1 Januari
                    otomatis dari 31 Desember tahun lalu bila tahun lalu sudah
                    diisi.
                </p>

                {columns.length === 0 ? (
                    <section className="rounded-md border border-border bg-card">
                        <EmptyState
                            title="Belum ada mesin aktif"
                            description="Tambahkan mesin unit ini di Master Mesin."
                        />
                    </section>
                ) : (
                    <section className="overflow-hidden rounded-md border border-border bg-card">
                        <div className="overflow-x-auto">
                            <table className="excel-sheet w-full border-collapse text-[13px]">
                                <thead>
                                    <tr>
                                        <th className={cn(labelCell, 'w-44')}>
                                            MESIN
                                        </th>
                                        {columns.map((c) => (
                                            <th
                                                key={c.machine.id}
                                                colSpan={2}
                                                className="min-w-48 border border-border bg-secondary px-2 py-1.5 text-center text-[12px] font-semibold text-primary"
                                            >
                                                {c.machine.name}
                                                <span className="block text-[11px] font-normal text-muted-foreground">
                                                    {[
                                                        c.machine.merk,
                                                        c.machine.type,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ') || '—'}
                                                </span>
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {TEXTS.map((field) => (
                                        <tr key={field}>
                                            <td className={labelCell}>
                                                {TEXT_LABELS[field]}
                                            </td>
                                            {columns.map((c) => (
                                                <td
                                                    key={c.machine.id}
                                                    colSpan={2}
                                                    className={cell}
                                                >
                                                    <input
                                                        value={
                                                            drafts[
                                                                c.machine.id
                                                            ][field]
                                                        }
                                                        onChange={(e) =>
                                                            patch(
                                                                c.machine.id,
                                                                (d) => ({
                                                                    ...d,
                                                                    [field]:
                                                                        e.target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        disabled={!can_write}
                                                        maxLength={30}
                                                        aria-label={`${TEXT_LABELS[field]} ${c.machine.name}`}
                                                        className={cn(
                                                            inputClass,
                                                            'text-center',
                                                        )}
                                                    />
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                    {OPENINGS.map((field) => (
                                        <tr
                                            key={field}
                                            className="bg-yellow-50/70 dark:bg-yellow-950/20"
                                        >
                                            <td className={labelCell}>
                                                {field
                                                    .replace('_awal', '')
                                                    .toUpperCase()}{' '}
                                                1 JAN {filters.year}
                                            </td>
                                            {columns.map((c) => (
                                                <td
                                                    key={c.machine.id}
                                                    colSpan={2}
                                                    className={cell}
                                                    title={
                                                        c.carried[field]
                                                            ? `Dari 31 Desember ${filters.year - 1}`
                                                            : undefined
                                                    }
                                                >
                                                    {numberInput(
                                                        drafts[c.machine.id][
                                                            field
                                                        ],
                                                        (value) =>
                                                            patch(
                                                                c.machine.id,
                                                                (d) => ({
                                                                    ...d,
                                                                    [field]:
                                                                        value,
                                                                }),
                                                            ),
                                                        `${field} ${c.machine.name}`,
                                                    )}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                    <tr>
                                        <td className={labelCell}>BULAN</td>
                                        {columns.map((c) => (
                                            <Fragment key={c.machine.id}>
                                                <td className={headCell}>JK</td>
                                                <td className={headCell}>
                                                    JSMO
                                                </td>
                                            </Fragment>
                                        ))}
                                    </tr>
                                    {months.map((m) => (
                                        <tr
                                            key={m}
                                            className={cn(
                                                m > month && 'opacity-50',
                                            )}
                                        >
                                            <td className={labelCell}>
                                                {OPERASI_MONTHS[
                                                    m - 1
                                                ].toUpperCase()}
                                            </td>
                                            {columns.map((c) => {
                                                const shown = m <= month;
                                                const edited =
                                                    shown && jkEdited(c, m);

                                                return (
                                                    <Fragment
                                                        key={c.machine.id}
                                                    >
                                                        <td
                                                            className={cn(
                                                                cell,
                                                                shown &&
                                                                    (edited
                                                                        ? 'bg-amber-50 dark:bg-amber-950/30'
                                                                        : 'bg-sky-50 dark:bg-sky-950/30'),
                                                            )}
                                                            title={
                                                                !shown
                                                                    ? undefined
                                                                    : edited
                                                                      ? `Dikoreksi. Jam Pembangkit: ${NUMBER.format(sourceOf(c, m))} jam — tidak berubah.`
                                                                      : 'Dari Jam Pembangkit (jam operasi)'
                                                            }
                                                        >
                                                            {shown &&
                                                                numberInput(
                                                                    drafts[
                                                                        c
                                                                            .machine
                                                                            .id
                                                                    ].jk[m] ??
                                                                        '',
                                                                    (value) =>
                                                                        setJk(
                                                                            c
                                                                                .machine
                                                                                .id,
                                                                            m,
                                                                            value,
                                                                        ),
                                                                    `JK ${c.machine.name} bulan ${m}`,
                                                                )}
                                                        </td>
                                                        <td className="border border-border bg-secondary/40 px-2 text-right font-medium tabular-nums">
                                                            {shown
                                                                ? fmt(
                                                                      results[
                                                                          c
                                                                              .machine
                                                                              .id
                                                                      ].jsmo[
                                                                          m
                                                                      ] ?? 0,
                                                                  )
                                                                : ''}
                                                        </td>
                                                    </Fragment>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                    {(
                                        [
                                            ['jsi', 'JSI s.d.'],
                                            ['jsb', 'JSB s.d.'],
                                            ['rata', 'JK RATA-RATA'],
                                        ] as const
                                    ).map(([key, label]) => (
                                        <tr
                                            key={key}
                                            className="bg-amber-100/60 font-semibold dark:bg-amber-950/30"
                                        >
                                            <td className={labelCell}>
                                                {label}{' '}
                                                {key === 'rata'
                                                    ? filters.year
                                                    : `${OPERASI_MONTHS[month - 1].toUpperCase()} ${filters.year}`}
                                            </td>
                                            {columns.map((c) => {
                                                const value =
                                                    results[c.machine.id][key];

                                                return (
                                                    <td
                                                        key={c.machine.id}
                                                        colSpan={2}
                                                        className="border border-border px-2 py-1 text-right tabular-nums"
                                                    >
                                                        {key === 'jsi'
                                                            ? fmt(value)
                                                            : WHOLE.format(
                                                                  value,
                                                              )}
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                    <tr>
                                        <td className={labelCell}>REALISASI</td>
                                        {columns.map((c) => (
                                            <Fragment key={c.machine.id}>
                                                <td className={headCell}>
                                                    BL/TH
                                                </td>
                                                <td className={headCell}>
                                                    JSMO
                                                </td>
                                            </Fragment>
                                        ))}
                                    </tr>
                                    {EVENTS.map((event) => (
                                        <tr key={event}>
                                            <td className={labelCell}>
                                                {event.toUpperCase()}
                                            </td>
                                            {columns.map((c) => {
                                                const draft =
                                                    drafts[c.machine.id].events[
                                                        event
                                                    ];

                                                return (
                                                    <Fragment
                                                        key={c.machine.id}
                                                    >
                                                        <td className={cell}>
                                                            <input
                                                                type="month"
                                                                value={
                                                                    draft.bulan
                                                                }
                                                                onChange={(e) =>
                                                                    setEvent(
                                                                        c
                                                                            .machine
                                                                            .id,
                                                                        event,
                                                                        {
                                                                            bulan: e
                                                                                .target
                                                                                .value,
                                                                        },
                                                                    )
                                                                }
                                                                disabled={
                                                                    !can_write
                                                                }
                                                                aria-label={`Bulan ${event.toUpperCase()} ${c.machine.name}`}
                                                                className={cn(
                                                                    inputClass,
                                                                    'text-center',
                                                                )}
                                                            />
                                                        </td>
                                                        <td className={cell}>
                                                            {numberInput(
                                                                draft.jsmo,
                                                                (value) =>
                                                                    setEvent(
                                                                        c
                                                                            .machine
                                                                            .id,
                                                                        event,
                                                                        {
                                                                            jsmo: value,
                                                                        },
                                                                    ),
                                                                `JSMO ${event.toUpperCase()} ${c.machine.name}`,
                                                            )}
                                                        </td>
                                                    </Fragment>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}

                <dl className="grid gap-1 text-[12px] text-muted-foreground sm:grid-cols-2">
                    {LEGEND.map(([term, text]) => (
                        <div key={term} className="flex gap-2">
                            <dt className="w-12 shrink-0 font-semibold text-foreground">
                                {term}
                            </dt>
                            <dd>{text}</dd>
                        </div>
                    ))}
                </dl>
            </div>

            {compact && can_write && (
                <StickyActionBar>{saveButton}</StickyActionBar>
            )}
        </>
    );
}

FjkIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Operasi', href: operasiPengusahaan.index('input') },
        { title: 'FJK Mesin', href: fjk.index() },
    ],
};
