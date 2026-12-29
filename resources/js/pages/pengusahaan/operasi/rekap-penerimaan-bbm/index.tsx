import { Head, router } from '@inertiajs/react';
import { Loader2, Plus, RotateCcw, Save, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { ExportActions, PhoneExportActions } from '@/components/export-actions';
import { StickyActionBar } from '@/components/mobile/sticky-action-bar';
import { formatStamp } from '@/components/monitoring/shared';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { PdmCellSelect } from '@/components/pdm/cell-select';
import { SummaryCard } from '@/components/summary-card';
import { Button } from '@/components/ui/button';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { confirmDiscard } from '@/lib/confirm-dialog';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import operasiPengusahaan from '@/routes/operasi/pengusahaan';
import rekapPenerimaan from '@/routes/operasi/pengusahaan/rekap-penerimaan-bbm';

const FIELDS = [
    'tanggal',
    'unit',
    'transportir_laut',
    'transportir',
    'no_polisi',
    'no_do_bl',
    'jam',
    'penerima_nama',
    'volume_liter',
    'jenis_bbm',
    'pemasok',
    'nilai_kalor',
    'harga_per_liter',
    'ongkos_angkut',
    'biaya_surveyor',
    'keterangan',
] as const;

/** Numbers of the Laporan Operasi (kcal/L, Rp): right-aligned. */
const NUMBER_FIELDS: Field[] = [
    'volume_liter',
    'nilai_kalor',
    'harga_per_liter',
    'ongkos_angkut',
    'biaya_surveyor',
];

type Field = (typeof FIELDS)[number];
type Values = Record<Field, string>;

type Row = Values & {
    key: string;
    is_manual: boolean;
    receipt_id: number | null;
    transport_mode: 'mobil' | 'kapal' | null;
    /** The Fuel Facility values (null for an added row). */
    source: Values | null;
    edited: Field[];
};

type Filters = { unit_id: number; month: number; year: number };

type Props = {
    unit: { id: number; name: string };
    units: { id: number; name: string }[];
    filters: Filters;
    period_label: string;
    rows: Row[];
    unit_names: string[];
    total_liters: number;
    saved_at: string | null;
    can_write: boolean;
};

const LABELS: Record<Field, string> = {
    tanggal: 'Tanggal',
    unit: 'Unit',
    transportir_laut: 'Transportir Laut',
    transportir: 'Transportir',
    no_polisi: 'No. Polisi',
    no_do_bl: 'No DO/BL',
    jam: 'Jam',
    penerima_nama: 'Penerima',
    volume_liter: 'Volume (Liter)',
    jenis_bbm: 'Jenis BBM',
    pemasok: 'Pemasok',
    nilai_kalor: 'Nilai Kalor (kcal/L)',
    harga_per_liter: 'Harga BBM/L (Rp)',
    ongkos_angkut: 'Ongkos Angkut/L (Rp)',
    biaya_surveyor: 'Biaya Surveyor/L (Rp)',
    keterangan: 'Keterangan',
};
const YEARS = Array.from(
    { length: 7 },
    (_, i) => new Date().getFullYear() - 4 + i,
);
const LITER = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });

/** Liters in a free-text volume, as the server reads it ("16.000", "16 KL"). */
const liters = (text: string): number => {
    let number = text.replace(/[^\d.,]/g, '');

    if (!/\d/.test(number)) {
        return 0;
    }

    const dot = number.lastIndexOf('.');
    const comma = number.lastIndexOf(',');

    if (dot >= 0 && comma >= 0) {
        const decimal = comma > dot ? ',' : '.';
        number = number
            .split(decimal === ',' ? '.' : ',')
            .join('')
            .replace(decimal, '.');
    } else if (dot >= 0 || comma >= 0) {
        const separator = dot >= 0 ? '.' : ',';
        const thousands = new RegExp(`^\\d{1,3}(\\${separator}\\d{3})+$`);
        number = thousands.test(number)
            ? number.split(separator).join('')
            : number.replace(separator, '.');
    }

    let value = Number(number) || 0;

    if (value > 0 && value < 1000 && /\bk\s*l\b|kilo/i.test(text)) {
        value *= 1000;
    }

    return value;
};

const valuesOf = (row: Row): Values =>
    Object.fromEntries(FIELDS.map((field) => [field, row[field]])) as Values;
const newKey = () => `m-${Math.random().toString(36).slice(2, 12)}`;

const xlTh =
    'border border-border bg-secondary px-2 py-1.5 text-center text-[12px] font-semibold uppercase';
const xlTd = 'h-8 border border-border p-0';
const TONE = {
    source: 'bg-sky-50 dark:bg-sky-950/30',
    edited: 'bg-amber-50 dark:bg-amber-950/30',
    manual: '',
};

/**
 * Rekap Penerimaan BBM — Akses 2 Input Operasi (user, 2026-12-22): the rows
 * are Fuel Facility's Penerimaan BBM of the UL; a cell can be corrected here
 * and rows can be added. Only the corrections and added rows are saved
 * (App\Services\Operasi\RekapPenerimaanBbmSheet) — the Fuel Facility
 * receipts never change.
 */
export default function RekapPenerimaanBbmIndex({
    unit,
    units,
    filters,
    period_label,
    rows: savedRows,
    unit_names,
    saved_at,
    can_write,
}: Props) {
    const compact = useCompactLayout();
    const [rows, setRows] = useState<Row[]>(savedRows);
    const [baseline, setBaseline] = useState<Row[]>(savedRows);
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const prefix = `${filters.year}-${String(filters.month).padStart(2, '0')}`;

    const dirty = useMemo(
        () =>
            JSON.stringify(rows.map((row) => [row.key, valuesOf(row)])) !==
            JSON.stringify(baseline.map((row) => [row.key, valuesOf(row)])),
        [rows, baseline],
    );
    const total = rows.reduce((sum, row) => sum + liters(row.volume_liter), 0);
    const fromFuelFacility = rows.filter((row) => !row.is_manual).length;
    const isEdited = (row: Row, field: Field) =>
        row.source !== null && row[field] !== row.source[field];
    const editedRows = rows.filter((row) =>
        FIELDS.some((field) => isEdited(row, field)),
    ).length;

    const update = (key: string, field: Field, value: string) =>
        setRows((current) =>
            current.map((row) =>
                row.key === key ? { ...row, [field]: value } : row,
            ),
        );
    const resetRow = (key: string) =>
        setRows((current) =>
            current.map((row) =>
                row.key === key && row.source ? { ...row, ...row.source } : row,
            ),
        );
    const addRow = () =>
        setRows((current) => [
            ...current,
            {
                key: newKey(),
                is_manual: true,
                receipt_id: null,
                transport_mode: null,
                source: null,
                edited: [],
                tanggal: '',
                unit: unit_names[0] ?? unit.name,
                transportir_laut: '',
                transportir: '',
                no_polisi: '',
                no_do_bl: '',
                jam: '',
                penerima_nama: '',
                volume_liter: '',
                jenis_bbm: '',
                pemasok: 'PT. PERTAMINA',
                nilai_kalor: '',
                harga_per_liter: '',
                ongkos_angkut: '',
                biaya_surveyor: '',
                keterangan: '',
            },
        ]);
    const removeRow = (key: string) =>
        setRows((current) => current.filter((row) => row.key !== key));

    const visit = async (patch: Partial<Filters>) => {
        if (dirty && !(await confirmDiscard())) {
            return;
        }

        router.get(
            rekapPenerimaan.index().url,
            { ...filters, ...patch },
            { preserveScroll: true },
        );
    };

    const save = () => {
        setErrors({});
        router.post(
            rekapPenerimaan.store().url,
            {
                ...filters,
                rows: rows.map((row) => ({ key: row.key, ...valuesOf(row) })),
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: (page) => {
                    const fresh = (page.props as unknown as Props).rows;
                    setRows(fresh);
                    setBaseline(fresh);
                },
                onError: (errs) => setErrors(errs),
            },
        );
    };

    const errorOf = (row: Row, field: Field) =>
        errors[`rows.${rows.indexOf(row)}.${field}`];
    const toneOf = (row: Row, field: Field) =>
        row.is_manual
            ? TONE.manual
            : isEdited(row, field)
              ? TONE.edited
              : TONE.source;
    const titleOf = (row: Row, field: Field) =>
        row.source === null
            ? 'Baris tambahan (tidak ada di Fuel Facility)'
            : isEdited(row, field)
              ? `Dikoreksi. Fuel Facility: ${row.source[field] || '(kosong)'} — data Fuel Facility tidak berubah.`
              : 'Dari Penerimaan BBM Fuel Facility';

    const query = {
        unit_id: filters.unit_id,
        month: filters.month,
        year: filters.year,
    };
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
        pdfUrl: rekapPenerimaan.pdf({ query }).url,
        name: 'Rekap Penerimaan BBM',
        dirty,
    };

    const input = (row: Row, field: Field, className?: string) => {
        if (field === 'unit') {
            return (
                <PdmCellSelect
                    value={row.unit}
                    onChange={(value) => update(row.key, 'unit', value)}
                    options={unit_names}
                    placeholder="Pilih unit…"
                    className={cn('h-8', className)}
                    disabled={!can_write}
                    ariaLabel={`Unit baris ${row.key}`}
                />
            );
        }

        return (
            <input
                type={field === 'tanggal' ? 'date' : 'text'}
                min={field === 'tanggal' ? `${prefix}-01` : undefined}
                max={field === 'tanggal' ? `${prefix}-31` : undefined}
                value={row[field]}
                onChange={(e) => update(row.key, field, e.target.value)}
                disabled={!can_write}
                maxLength={120}
                // The figure stays as typed (8.713, 30.207,64), see `liters`; Excel still gets a number.
                data-sheet-number={
                    NUMBER_FIELDS.includes(field) ? 'text' : undefined
                }
                aria-label={`${LABELS[field]} ${row.key}`}
                className={cn(
                    'h-8 w-full bg-transparent px-2 text-[13px] outline-none focus:bg-primary/5 disabled:cursor-default',
                    NUMBER_FIELDS.includes(field) && 'text-right tabular-nums',
                    className,
                )}
            />
        );
    };

    const rowActions = (row: Row) =>
        can_write &&
        (row.is_manual ? (
            <Button
                variant="ghost"
                size="icon"
                className="size-7 text-muted-foreground hover:text-destructive"
                onClick={() => removeRow(row.key)}
                title="Hapus baris tambahan"
            >
                <Trash2 className="size-3.5" />
            </Button>
        ) : (
            FIELDS.some((field) => isEdited(row, field)) && (
                <Button
                    variant="ghost"
                    size="icon"
                    className="size-7 text-muted-foreground hover:text-foreground"
                    onClick={() => resetRow(row.key)}
                    title="Kembalikan ke data Fuel Facility"
                >
                    <RotateCcw className="size-3.5" />
                </Button>
            )
        ));

    return (
        <>
            <Head title="Rekap Penerimaan BBM" />
            <div
                className={cn(
                    'flex min-w-0 flex-col gap-4 p-4 md:p-6',
                    compact && can_write && 'pb-28',
                )}
            >
                <PageHeader
                    title="Rekap Penerimaan BBM"
                    description={`Penerimaan BBM via mobil transportir & kapal dari inputan Fuel Facility — ${unit.name}, ${period_label}.`}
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
                        label="Bulan"
                        className="w-36"
                        value={String(filters.month)}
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
                            `Koreksi tersimpan ${formatStamp(saved_at)}`
                        ) : (
                            'Belum ada koreksi'
                        )}
                    </p>
                    <ExportActions {...exportProps}>
                        {can_write && (
                            <Button variant="outline" onClick={addRow}>
                                <Plus className="size-4" />
                                Tambah Baris
                            </Button>
                        )}
                        {editedRows > 0 && can_write && (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    setRows((current) =>
                                        current.map((row) =>
                                            row.source
                                                ? { ...row, ...row.source }
                                                : row,
                                        ),
                                    )
                                }
                                title="Kembalikan semua baris Fuel Facility ke data aslinya"
                            >
                                <RotateCcw className="size-4" />
                                Samakan ({editedRows})
                            </Button>
                        )}
                        {saveButton}
                    </ExportActions>
                </div>

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <SummaryCard
                        label="Total volume"
                        value={LITER.format(total)}
                        unit="liter"
                    />
                    <SummaryCard
                        label="Penerimaan"
                        value={rows.length}
                        unit="kali"
                    />
                    <SummaryCard
                        label="Dari Fuel Facility"
                        value={fromFuelFacility}
                        unit="baris"
                    />
                    <SummaryCard
                        label="Dikoreksi / ditambah"
                        value={`${editedRows} / ${rows.length - fromFuelFacility}`}
                        unit="baris"
                    />
                </div>

                <p className="text-[13px] text-muted-foreground">
                    Baris diambil otomatis dari Penerimaan BBM Fuel Facility
                    (sel{' '}
                    <span className="rounded-sm bg-sky-100 px-1 text-sky-800 dark:bg-sky-950/60 dark:text-sky-200">
                        biru
                    </span>
                    ) dan bisa dikoreksi di sini (sel{' '}
                    <span className="rounded-sm bg-amber-100 px-1 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200">
                        kuning
                    </span>
                    ); penerimaan yang belum tercatat bisa ditambah dengan
                    Tambah Baris. Koreksi hanya tersimpan di rekap ini dan tidak
                    mengubah data Fuel Facility.
                </p>

                {rows.length === 0 ? (
                    <section className="rounded-md border border-border bg-card">
                        <EmptyState
                            title={`Belum ada penerimaan BBM ${period_label}`}
                            description="Penerimaan diisi oleh Fuel Facility (Input Project → Penerimaan BBM), atau tambahkan baris di sini."
                        />
                    </section>
                ) : compact ? (
                    <div className="flex flex-col gap-3">
                        {rows.map((row, index) => (
                            <section
                                key={row.key}
                                className="list-rise flex flex-col gap-2 rounded-xl border border-border bg-card p-3"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <p className="text-sm font-semibold">
                                        {index + 1}.{' '}
                                        {row.is_manual
                                            ? 'Baris tambahan'
                                            : `Fuel Facility · ${row.transport_mode === 'kapal' ? 'Kapal' : 'Mobil'}`}
                                    </p>
                                    {rowActions(row)}
                                </div>
                                <div className="grid grid-cols-2 gap-2">
                                    {FIELDS.map((field) => (
                                        <label
                                            key={field}
                                            className="flex flex-col gap-1 text-[11px] font-semibold text-muted-foreground"
                                            title={titleOf(row, field)}
                                        >
                                            {LABELS[field]}
                                            <span
                                                className={cn(
                                                    'overflow-hidden rounded-md border',
                                                    errorOf(row, field)
                                                        ? 'border-destructive'
                                                        : 'border-input',
                                                    toneOf(row, field),
                                                )}
                                            >
                                                {input(row, field, 'h-10')}
                                            </span>
                                        </label>
                                    ))}
                                </div>
                            </section>
                        ))}
                    </div>
                ) : (
                    <section className="overflow-hidden rounded-md border border-border bg-card">
                        <div className="overflow-x-auto">
                            <table className="excel-sheet w-full min-w-[2100px] border-collapse text-[13px]">
                                <thead>
                                    <tr>
                                        <th
                                            rowSpan={2}
                                            className={cn(xlTh, 'w-10')}
                                        >
                                            NO
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={cn(xlTh, 'w-36')}
                                        >
                                            Tanggal
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={cn(xlTh, 'min-w-40')}
                                        >
                                            Unit
                                        </th>
                                        <th rowSpan={2} className={xlTh}>
                                            Transportir Laut
                                        </th>
                                        <th rowSpan={2} className={xlTh}>
                                            Transportir
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={cn(xlTh, 'w-28')}
                                        >
                                            No. Polisi
                                        </th>
                                        <th rowSpan={2} className={xlTh}>
                                            No DO/BL
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={cn(xlTh, 'w-24')}
                                        >
                                            Jam
                                        </th>
                                        <th className={xlTh}>Penerima</th>
                                        <th
                                            rowSpan={2}
                                            className={cn(xlTh, 'w-36')}
                                        >
                                            Keterangan Volume (Liter)
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={cn(xlTh, 'w-24')}
                                        >
                                            Jenis BBM
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={cn(xlTh, 'min-w-36')}
                                        >
                                            Pemasok
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={cn(xlTh, 'w-28')}
                                        >
                                            Nilai Kalor (kcal/L)
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={cn(xlTh, 'w-32')}
                                        >
                                            Harga BBM/L (Rp)
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={cn(xlTh, 'w-32')}
                                        >
                                            Ongkos Angkut/L (Rp)
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={cn(xlTh, 'w-32')}
                                        >
                                            Biaya Surveyor/L (Rp)
                                        </th>
                                        <th
                                            rowSpan={2}
                                            className={cn(xlTh, 'min-w-40')}
                                        >
                                            Keterangan
                                        </th>
                                        {can_write && (
                                            <th
                                                rowSpan={2}
                                                className={cn(xlTh, 'w-10')}
                                            />
                                        )}
                                    </tr>
                                    <tr>
                                        <th className={xlTh}>Nama</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((row, index) => (
                                        <tr
                                            key={row.key}
                                            className="hover:bg-muted/30"
                                        >
                                            <td
                                                className={cn(
                                                    xlTd,
                                                    'text-center text-[12px] font-medium text-muted-foreground',
                                                )}
                                                title={
                                                    row.is_manual
                                                        ? 'Baris tambahan'
                                                        : `Fuel Facility · via ${row.transport_mode === 'kapal' ? 'kapal' : 'mobil'}`
                                                }
                                            >
                                                {index + 1}
                                            </td>
                                            {FIELDS.map((field) => (
                                                <td
                                                    key={field}
                                                    title={
                                                        errorOf(row, field) ??
                                                        titleOf(row, field)
                                                    }
                                                    className={cn(
                                                        xlTd,
                                                        toneOf(row, field),
                                                        errorOf(row, field) &&
                                                            'bg-destructive/10 ring-1 ring-destructive ring-inset',
                                                    )}
                                                >
                                                    {input(row, field)}
                                                </td>
                                            ))}
                                            {can_write && (
                                                <td
                                                    className={cn(
                                                        xlTd,
                                                        'text-center',
                                                    )}
                                                >
                                                    {rowActions(row)}
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                    <tr className="bg-secondary font-semibold">
                                        <td
                                            colSpan={9}
                                            className={cn(
                                                xlTd,
                                                'px-2 text-right',
                                            )}
                                        >
                                            TOTAL VOLUME
                                        </td>
                                        <td
                                            className={cn(
                                                xlTd,
                                                'px-2 text-right tabular-nums',
                                            )}
                                        >
                                            {LITER.format(total)}
                                        </td>
                                        {can_write && <td className={xlTd} />}
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}
            </div>

            {compact && can_write && (
                <StickyActionBar>
                    <Button variant="outline" onClick={addRow}>
                        <Plus className="size-4" />
                        Tambah
                    </Button>
                    {saveButton}
                </StickyActionBar>
            )}
        </>
    );
}

RekapPenerimaanBbmIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Operasi', href: operasiPengusahaan.index('input') },
        { title: 'Rekap Penerimaan BBM', href: rekapPenerimaan.index() },
    ],
};
