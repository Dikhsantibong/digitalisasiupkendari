import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import {
    DocCard,
    DocField,
    DocRow,
    MobileDocumentFold,
} from '@/components/mobile/document-form';
import {
    AmountCell,
    NO_PELUMAS,
    RincianShell,
    formatAmount,
    toNumber,
} from '@/components/operasi/rincian-pelumas';
import type {
    Lubricant,
    RincianShellProps,
} from '@/components/operasi/rincian-pelumas';
import { Input } from '@/components/ui/input';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';
import baFisik from '@/routes/operasi/pengusahaan/ba-fisik-pelumas';

type Row = {
    awal: number;
    penerimaan: number;
    stock: number;
    pemakaian: number;
    pengiriman: number;
    administrasi: number;
};

type Header = {
    nomor: string;
    tanggal: string;
    pukul: string;
    mengetahui: string;
    mengetahui_jabatan: string;
    dibuat: string;
    dibuat_jabatan: string;
};

type Count = { drum: number | null; cm: number | null; liter: number | null };

type Props = Omit<RincianShellProps, 'title'> & {
    lubricants: Lubricant[];
    rows: Record<string, Row>;
    header: Header;
    items: Record<string, Count>;
    catatan: string;
};

type CountInputs = Record<string, { drum: string; cm: string; liter: string }>;

const text = (value: number | null) => (value === null ? '' : String(value));

const COLUMNS: [keyof Row, string][] = [
    ['awal', 'Persediaan awal'],
    ['penerimaan', 'Penerimaan'],
    ['stock', 'Stock'],
    ['pemakaian', 'Pemk. sendiri'],
    ['pengiriman', 'Pengiriman (TUG 8)'],
    ['administrasi', 'Persediaan menurut administrasi'],
];

/**
 * Berita Acara Pemeriksaan Fisik Pelumas: the stock per jenis pelumas from
 * Perincian Minyak Pelumas next to the counted stock (drum, cm, liter) and
 * the selisih fisik − administrasi. The counted liters become the default
 * sisa fisik of Perincian and Rekap Pelumas.
 */
export default function BaFisikPelumasIndex(props: Props) {
    // On the phone the tables become cards (MobileTableCards): one card per row.
    const compact = useCompactLayout();
    const {
        lubricants,
        rows,
        header: savedHeader,
        items,
        filters,
        catatan,
        can_write,
    } = props;
    const initial = useMemo(
        () => ({
            header: savedHeader,
            counts: Object.fromEntries(
                lubricants.map((l) => [
                    l.key,
                    {
                        drum: text(items[l.key]?.drum ?? null),
                        cm: text(items[l.key]?.cm ?? null),
                        liter: text(items[l.key]?.liter ?? null),
                    },
                ]),
            ) as CountInputs,
        }),
        [savedHeader, items, lubricants],
    );
    const [form, setForm] = useState(initial);
    const [note, setNote] = useState(catatan);
    const [saving, setSaving] = useState(false);
    const dirty =
        JSON.stringify(form) !== JSON.stringify(initial) || note !== catatan;

    const setHeader = (field: keyof Header, value: string) =>
        setForm((current) => ({
            ...current,
            header: { ...current.header, [field]: value },
        }));
    const setCount = (
        key: string,
        field: 'drum' | 'cm' | 'liter',
        value: string,
    ) =>
        setForm((current) => ({
            ...current,
            counts: {
                ...current.counts,
                [key]: { ...current.counts[key], [field]: value },
            },
        }));

    const counted = lubricants.filter((l) => form.counts[l.key]?.liter !== '');
    const sum = (field: keyof Row) =>
        lubricants.reduce((total, l) => total + rows[l.key][field], 0);
    const literTotal = counted.reduce(
        (total, l) => total + toNumber(form.counts[l.key].liter),
        0,
    );
    const selisihTotal = counted.reduce(
        (total, l) =>
            total +
            toNumber(form.counts[l.key].liter) -
            rows[l.key].administrasi,
        0,
    );

    const save = () =>
        router.post(
            baFisik.store().url,
            {
                ...filters,
                header: form.header,
                items: Object.fromEntries(
                    Object.entries(form.counts).map(([key, count]) => [
                        key,
                        {
                            drum:
                                count.drum === '' ? null : toNumber(count.drum),
                            cm: count.cm === '' ? null : toNumber(count.cm),
                            liter:
                                count.liter === ''
                                    ? null
                                    : toNumber(count.liter),
                        },
                    ]),
                ),
                catatan: note,
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );

    const cellField = (
        label: string,
        name: keyof Header,
        type: 'text' | 'date' = 'text',
    ) => (
        <>
            <th
                scope="row"
                className="w-40 border border-black bg-yellow-200 px-2 py-1.5 text-left text-[11px] font-bold text-black dark:border-white/60 dark:bg-yellow-800 dark:text-yellow-50"
            >
                {label}
            </th>
            <td className="h-8 border border-black p-0 dark:border-white/60">
                <Input
                    type={type}
                    value={form.header[name]}
                    disabled={!can_write}
                    onChange={(e) => setHeader(name, e.target.value)}
                    className="h-8 w-full rounded-none border-0 bg-transparent px-2 text-xs shadow-none outline-none focus:bg-yellow-50 focus-visible:border-0 focus-visible:ring-0 disabled:opacity-100 dark:bg-transparent dark:focus:bg-yellow-950/40"
                />
            </td>
        </>
    );

    return (
        <RincianShell
            props={{ ...props, title: 'BA Pemeriksaan Fisik Pelumas' }}
            description="Berita acara pemeriksaan fisik pelumas: stock menurut administrasi (dari Perincian Minyak Pelumas) dan stock fisik hasil pemeriksaan"
            routes={{ index: baFisik.index, pdf: baFisik.pdf }}
            empty={lubricants.length === 0 ? NO_PELUMAS : null}
            dirty={dirty}
            saving={saving}
            onSave={save}
            note={note}
            setNote={setNote}
        >
            {compact ? (
                <>
                    {lubricants.map((l) => {
                        const row = rows[l.key];
                        const count = form.counts[l.key];
                        const selisih =
                            count.liter === ''
                                ? null
                                : toNumber(count.liter) - row.administrasi;

                        return (
                            <section
                                key={l.key}
                                className="list-rise flex flex-col gap-2.5 rounded-xl border border-border bg-card p-3"
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <p className="text-[14px] leading-snug font-semibold text-foreground">
                                            {l.name}
                                            {l.code && (
                                                <span className="ml-1 font-normal text-muted-foreground">
                                                    {l.code}
                                                </span>
                                            )}
                                        </p>
                                        <p className="text-[11.5px] text-muted-foreground">
                                            Administrasi{' '}
                                            {formatAmount(row.administrasi)}{' '}
                                            liter
                                        </p>
                                    </div>
                                    <span
                                        className={cn(
                                            'shrink-0 text-right font-mono text-[13px] font-semibold',
                                            selisih !== null && selisih !== 0
                                                ? 'text-destructive'
                                                : 'text-muted-foreground',
                                        )}
                                    >
                                        {selisih === null
                                            ? 'Belum diisi'
                                            : `Selisih ${formatAmount(selisih)}`}
                                    </span>
                                </div>
                                <div className="grid grid-cols-3 gap-2">
                                    {(['drum', 'cm', 'liter'] as const).map(
                                        (unit) => (
                                            <DocField
                                                key={unit}
                                                label={
                                                    unit === 'liter'
                                                        ? 'Liter (fisik)'
                                                        : unit === 'cm'
                                                          ? 'cm'
                                                          : 'Drum'
                                                }
                                            >
                                                <AmountCell
                                                    value={count[unit]}
                                                    placeholder={
                                                        unit === 'liter'
                                                            ? formatAmount(
                                                                  row.administrasi,
                                                              )
                                                            : undefined
                                                    }
                                                    disabled={!can_write}
                                                    label={`${unit} ${l.name}`}
                                                    onChange={(value) =>
                                                        setCount(
                                                            l.key,
                                                            unit,
                                                            value,
                                                        )
                                                    }
                                                    className="h-10 rounded-md border border-input bg-background text-[14px] text-foreground"
                                                />
                                            </DocField>
                                        ),
                                    )}
                                </div>
                                <details className="group">
                                    <summary className="cursor-pointer list-none text-[12px] font-medium text-primary [&::-webkit-details-marker]:hidden">
                                        <span className="group-open:hidden">
                                            Lihat rincian administrasi
                                        </span>
                                        <span className="hidden group-open:inline">
                                            Tutup rincian
                                        </span>
                                    </summary>
                                    <div className="mt-1 flex flex-col divide-y divide-border">
                                        {COLUMNS.map(([key, label]) => (
                                            <DocRow
                                                key={key}
                                                label={label}
                                                display={formatAmount(row[key])}
                                                strong={key === 'administrasi'}
                                            />
                                        ))}
                                    </div>
                                </details>
                            </section>
                        );
                    })}

                    {lubricants.length > 0 && (
                        <DocCard
                            title="Jumlah total"
                            hint="Liter yang diisi menjadi sisa fisik di Perincian & Rekap Pelumas"
                        >
                            <DocRow
                                label="Persediaan administrasi"
                                display={formatAmount(sum('administrasi'))}
                            />
                            <DocRow
                                label="Stock fisik"
                                display={
                                    counted.length === 0
                                        ? '—'
                                        : formatAmount(literTotal)
                                }
                                strong
                                tone="text-primary"
                            />
                            <DocRow
                                label="Selisih fisik − administrasi"
                                display={
                                    counted.length === 0
                                        ? '—'
                                        : formatAmount(selisihTotal)
                                }
                                strong
                                tone={
                                    counted.length > 0 && selisihTotal !== 0
                                        ? 'text-destructive'
                                        : undefined
                                }
                            />
                        </DocCard>
                    )}

                    <MobileDocumentFold
                        title="Data BA"
                        hint={`${form.header.nomor || 'Nomor belum diisi'} · ${form.header.tanggal || '—'} · ${form.header.pukul || '—'}`}
                    >
                        <DocField label="Nomor BA">
                            <Input
                                value={form.header.nomor}
                                disabled={!can_write}
                                onChange={(e) =>
                                    setHeader('nomor', e.target.value)
                                }
                                className="h-11 text-[14px]"
                            />
                        </DocField>
                        <div className="grid grid-cols-2 gap-2">
                            <DocField label="Tanggal pemeriksaan">
                                <Input
                                    type="date"
                                    value={form.header.tanggal}
                                    disabled={!can_write}
                                    onChange={(e) =>
                                        setHeader('tanggal', e.target.value)
                                    }
                                    className="h-11 text-[14px]"
                                />
                            </DocField>
                            <DocField label="Pukul (Wita)">
                                <Input
                                    value={form.header.pukul}
                                    disabled={!can_write}
                                    onChange={(e) =>
                                        setHeader('pukul', e.target.value)
                                    }
                                    className="h-11 text-[14px]"
                                />
                            </DocField>
                        </div>
                    </MobileDocumentFold>
                </>
            ) : (
                <>
                    <div className="overflow-x-auto">
                        <table className="w-full table-fixed border-collapse border-2 border-black text-xs dark:border-white">
                            <tbody>
                                <tr>
                                    {cellField('Nomor BA', 'nomor')}
                                    {cellField(
                                        'Tanggal Pemeriksaan',
                                        'tanggal',
                                        'date',
                                    )}
                                    {cellField('Pukul (Wita)', 'pukul')}
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <section className="overflow-hidden rounded-md border border-border bg-card">
                        <div className="overflow-x-auto">
                            <table
                                className="excel-sheet w-full border-collapse text-[13px]"
                                data-keep-table={compact ? undefined : true}
                            >
                                <thead className="text-[12px]">
                                    <tr className="bg-secondary">
                                        <th
                                            rowSpan={2}
                                            className="border-r border-b border-border px-3 py-2 text-left font-semibold"
                                        >
                                            Jenis pelumas
                                        </th>
                                        {COLUMNS.map(([key, label]) => (
                                            <th
                                                key={key}
                                                rowSpan={2}
                                                className="min-w-24 border-r border-b border-border px-2 py-2 font-semibold"
                                            >
                                                {label}
                                            </th>
                                        ))}
                                        <th
                                            colSpan={3}
                                            className="border-r border-b border-border px-2 py-1.5 font-semibold"
                                        >
                                            Stock fisik
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className="min-w-24 border-b border-border px-2 py-2 font-semibold"
                                        >
                                            Selisih fisik − administrasi
                                        </th>
                                    </tr>
                                    <tr className="bg-secondary">
                                        {['drum', 'cm', 'liter'].map((unit) => (
                                            <th
                                                key={unit}
                                                className="min-w-20 border-r border-b border-border px-2 py-1 font-normal"
                                            >
                                                {unit}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {lubricants.map((l) => {
                                        const row = rows[l.key];
                                        const count = form.counts[l.key];
                                        const selisih =
                                            count.liter === ''
                                                ? null
                                                : toNumber(count.liter) -
                                                  row.administrasi;

                                        return (
                                            <tr key={l.key}>
                                                <td className="border-b border-border px-3 py-1.5 font-medium whitespace-nowrap">
                                                    {l.name}
                                                    {l.code && (
                                                        <span className="ml-1 text-muted-foreground">
                                                            {l.code}
                                                        </span>
                                                    )}
                                                </td>
                                                {COLUMNS.map(([key]) => (
                                                    <td
                                                        key={key}
                                                        className={cn(
                                                            'border-b border-l border-border px-2 py-1.5 text-right tabular-nums',
                                                            key ===
                                                                'administrasi'
                                                                ? 'font-semibold'
                                                                : 'text-muted-foreground',
                                                        )}
                                                    >
                                                        {formatAmount(row[key])}
                                                    </td>
                                                ))}
                                                {(
                                                    [
                                                        'drum',
                                                        'cm',
                                                        'liter',
                                                    ] as const
                                                ).map((unit) => (
                                                    <td
                                                        key={unit}
                                                        className="border-b border-l border-border p-0"
                                                    >
                                                        <AmountCell
                                                            value={count[unit]}
                                                            placeholder={
                                                                unit === 'liter'
                                                                    ? formatAmount(
                                                                          row.administrasi,
                                                                      )
                                                                    : undefined
                                                            }
                                                            disabled={
                                                                !can_write
                                                            }
                                                            label={`${unit} ${l.name}`}
                                                            onChange={(value) =>
                                                                setCount(
                                                                    l.key,
                                                                    unit,
                                                                    value,
                                                                )
                                                            }
                                                        />
                                                    </td>
                                                ))}
                                                <td
                                                    className={cn(
                                                        'border-b border-l border-border px-2 py-1.5 text-right font-semibold tabular-nums',
                                                        selisih !== null &&
                                                            selisih !== 0 &&
                                                            'text-destructive',
                                                    )}
                                                >
                                                    {selisih === null
                                                        ? '—'
                                                        : formatAmount(selisih)}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                    <tr className="bg-secondary font-semibold">
                                        <td className="px-3 py-1.5">
                                            JUMLAH TOTAL
                                        </td>
                                        {COLUMNS.map(([key]) => (
                                            <td
                                                key={key}
                                                className="border-l border-border px-2 py-1.5 text-right tabular-nums"
                                            >
                                                {formatAmount(sum(key))}
                                            </td>
                                        ))}
                                        <td className="border-l border-border bg-muted" />
                                        <td className="border-l border-border bg-muted" />
                                        <td className="border-l border-border px-2 py-1.5 text-right tabular-nums">
                                            {counted.length === 0
                                                ? '—'
                                                : formatAmount(literTotal)}
                                        </td>
                                        <td className="border-l border-border px-2 py-1.5 text-right tabular-nums">
                                            {counted.length === 0
                                                ? '—'
                                                : formatAmount(selisihTotal)}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p className="border-t border-border px-4 py-2 text-[12px] text-muted-foreground">
                            Isi stock fisik (liter) hasil pemeriksaan; drum dan
                            cm sebagai keterangan. Liter yang diisi menjadi sisa
                            fisik di Perincian Minyak Pelumas dan Rekap Pelumas.
                        </p>
                    </section>
                </>
            )}

            {!compact && (
                <div className="rounded-md border border-dashed border-border bg-muted/20 p-3 text-xs text-muted-foreground">
                    <span className="font-semibold text-foreground">
                        Tanda tangan di PDF (otomatis dari pemegang jabatan unit
                        &amp; barcode verifikasi):
                    </span>
                    <div className="mt-1.5 grid grid-cols-1 gap-1 sm:grid-cols-2">
                        <div>
                            <span className="block text-[11px]">
                                Mengetahui ({form.header.mengetahui_jabatan})
                            </span>
                            <span className="font-medium text-foreground">
                                {form.header.mengetahui || '—'}
                            </span>
                        </div>
                        <div>
                            <span className="block text-[11px]">
                                Dibuat ({form.header.dibuat_jabatan})
                            </span>
                            <span className="font-medium text-foreground">
                                {form.header.dibuat || '—'}
                            </span>
                        </div>
                    </div>
                </div>
            )}
        </RincianShell>
    );
}
