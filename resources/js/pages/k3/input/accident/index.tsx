import { Head, router } from '@inertiajs/react';
import { Plus, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { InputPageHeader } from '@/components/input-page-header';
import {
    K3InputExportButtons,
    K3MobilePdfButton,
} from '@/components/k3/input-export-buttons';
import { K3InputSheet } from '@/components/k3/input-sheet';
import type { SheetColumn } from '@/components/k3/input-sheet';
import {
    K3MobileFilterCard,
    K3MobileHeader,
} from '@/components/k3/mobile-page-shell';
import { MobileRowEditor } from '@/components/mobile/row-editor';
import type { RowField } from '@/components/mobile/row-editor';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { Button } from '@/components/ui/button';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { dashboard } from '@/routes';
import k3Input from '@/routes/k3/input';
import accident from '@/routes/k3/input/accident';
import type { IdName } from '@/types';

type RowData = {
    category: string | null;
    incident_date: string | null;
    fungsi: string | null;
    lokasi: string | null;
    luka_ringan: string | number | null;
    luka_berat: string | number | null;
    meninggal: string | number | null;
    kerugian_material: string | number | null;
    is_nihil: string | number | boolean | null;
    keterangan: string | null;
};

type GridRow = RowData & {
    _key: number;
    [key: string]: number | string | boolean | null;
};

type Props = {
    filters: { unit_id: number; month: number; year: number };
    rows: RowData[];
    options: {
        units: IdName[];
        years: number[];
        categories: { value: string; label: string }[];
    };
    can_write: boolean;
};

const asNihil = (v: RowData['is_nihil']): string =>
    v === true || v === 1 || v === '1' || v === 'ya'
        ? 'ya'
        : v
          ? String(v)
          : 'tidak';

const blankRow = (key: number, nihil = false): GridRow => ({
    _key: key,
    category: 'pak',
    incident_date: null,
    fungsi: null,
    lokasi: null,
    luka_ringan: 0,
    luka_berat: 0,
    meninggal: 0,
    kerugian_material: null,
    is_nihil: nihil ? 'ya' : 'tidak',
    keterangan: null,
});

const hydrate = (rows: RowData[]): GridRow[] =>
    rows.length
        ? rows.map((row, index) => ({
              ...row,
              is_nihil: asNihil(row.is_nihil),
              _key: index,
          }))
        : [blankRow(0)];

export default function AccidentInput({
    filters,
    rows: initialRows,
    options,
    can_write,
}: Props) {
    const [rows, setRows] = useState<GridRow[]>(() => hydrate(initialRows));
    const compact = useCompactLayout();
    const [nextKey, setNextKey] = useState(Math.max(initialRows.length, 1));
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);

    const signature = `${filters.unit_id}-${filters.month}-${filters.year}`;
    const [lastSignature, setLastSignature] = useState(signature);

    if (signature !== lastSignature) {
        setLastSignature(signature);
        setRows(hydrate(initialRows));
        setNextKey(Math.max(initialRows.length, 1));
        setDirty(false);
    }

    // Phone (user, 2026-12-03): an empty month shows the empty state like the Operasi inputs, not a blank card.
    const [phoneCleared, setPhoneCleared] = useState<string | null>(null);

    if (compact && initialRows.length === 0 && phoneCleared !== signature) {
        setPhoneCleared(signature);

        if (!dirty) {
            setRows([]);
        }
    }

    const visit = (patch: Partial<Props['filters']>) => {
        router.get(
            accident.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    /** Hapus: the row goes at once (saved with Simpan); no confirmation. */
    const removeRow = (index: number) => {
        setRows((current) => current.filter((_, i) => i !== index));
        setDirty(true);
    };

    const setCell = (index: number, key: string, value: string) => {
        setRows((current) =>
            current.map((row, i) =>
                i === index ? { ...row, [key]: value } : row,
            ),
        );
        setDirty(true);
    };

    const columns: SheetColumn<GridRow>[] = [
        {
            key: 'category',
            label: 'Kategori',
            type: 'select',
            options: options.categories,
            className: 'w-32',
        },
        {
            key: 'incident_date',
            label: 'Tanggal',
            type: 'date',
            className: 'w-32',
        },
        { key: 'fungsi', label: 'Fungsi', className: 'min-w-[120px]' },
        { key: 'lokasi', label: 'Lokasi', className: 'min-w-[120px]' },
        {
            key: 'luka_ringan',
            label: 'Luka Ringan',
            type: 'number',
            className: 'w-20',
        },
        {
            key: 'luka_berat',
            label: 'Luka Berat',
            type: 'number',
            className: 'w-20',
        },
        {
            key: 'meninggal',
            label: 'Meninggal',
            type: 'number',
            className: 'w-20',
        },
        {
            key: 'kerugian_material',
            label: 'Kerugian (Rp)',
            type: 'number',
            className: 'w-28',
        },
        {
            key: 'is_nihil',
            label: 'NIHIL',
            type: 'select',
            options: [
                { value: 'ya', label: 'Ya' },
                { value: 'tidak', label: 'Tidak' },
            ],
            className: 'w-20',
        },
        { key: 'keterangan', label: 'Keterangan', className: 'min-w-[200px]' },
    ];

    const addRow = () => {
        setRows((current) => [...current, blankRow(nextKey)]);
        setNextKey((k) => k + 1);
        setDirty(true);
    };

    const payload = (row: GridRow) => ({
        category: row.category,
        incident_date: row.incident_date || null,
        fungsi: row.fungsi,
        lokasi: row.lokasi,
        luka_ringan: Number(row.luka_ringan) || 0,
        luka_berat: Number(row.luka_berat) || 0,
        meninggal: Number(row.meninggal) || 0,
        kerugian_material:
            row.kerugian_material === '' || row.kerugian_material === null
                ? null
                : Number(row.kerugian_material),
        is_nihil: asNihil(row.is_nihil) === 'ya',
        keterangan: row.keterangan,
    });

    const persist = (nextRows: GridRow[], onSaved?: () => void) => {
        setSaving(true);
        router.post(
            accident.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                rows: nextRows.map(payload),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setDirty(false);
                    onSaved?.();
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    const markNihil = () => {
        const nihilRows = [blankRow(0, true)];
        setRows(nihilRows);
        setNextKey(1);
        persist(nihilRows);
    };

    const updateMobileRow = (
        index: number,
        field: keyof GridRow,
        value: string | number | null,
    ) => {
        setRows((current) =>
            current.map((row, i) =>
                i === index ? { ...row, [field]: value } : row,
            ),
        );
        setDirty(true);
    };

    const categoryLabels = Object.fromEntries(
        options.categories.map((c) => [c.value, c.label]),
    );

    if (compact) {
        return (
            <>
                <Head title="Input K3 — Laporan Kecelakaan" />
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 ${can_write ? 'pb-24' : 'pb-20'}`}
                >
                    <K3MobileHeader
                        title="Laporan Kecelakaan (PAK/PAHK)"
                        backHref={k3Input.index().url}
                    />

                    <K3MobileFilterCard
                        unitId={filters.unit_id}
                        units={options.units}
                        onUnitChange={(v) => visit({ unit_id: v })}
                        month={filters.month}
                        onMonthChange={(v) => visit({ month: v })}
                        year={filters.year}
                        years={options.years}
                        onYearChange={(v) => visit({ year: v })}
                    />

                    {can_write && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={markNihil}
                            disabled={saving}
                            className="h-9 w-full justify-center gap-1.5 text-xs font-medium"
                        >
                            <ShieldCheck className="size-4 text-emerald-600" />
                            Tandai Bulan Ini NIHIL
                        </Button>
                    )}

                    <div className="flex justify-end">
                        <K3MobilePdfButton
                            input="accidents"
                            query={{
                                unit_id: filters.unit_id,
                                month: filters.month,
                                year: filters.year,
                            }}
                        />
                    </div>
                    <MobileRowEditor<GridRow>
                        rows={rows}
                        rowKey={(r) => r._key}
                        fields={
                            [
                                {
                                    key: 'category',
                                    label: 'Kategori',
                                    type: 'select',
                                    options: options.categories.map(
                                        (c) => c.value,
                                    ),
                                    optionLabels: categoryLabels,
                                    group: 'Kejadian',
                                    span: 2,
                                },
                                {
                                    key: 'is_nihil',
                                    label: 'Status NIHIL',
                                    type: 'select',
                                    options: ['tidak', 'ya'],
                                    optionLabels: {
                                        tidak: 'Ada Kejadian',
                                        ya: 'NIHIL (Nol Kejadian)',
                                    },
                                    span: 2,
                                },
                                {
                                    key: 'incident_date',
                                    label: 'Tanggal',
                                    type: 'date',
                                    span: 1,
                                },
                                { key: 'fungsi', label: 'Fungsi', span: 1 },
                                { key: 'lokasi', label: 'Lokasi', span: 2 },
                                {
                                    key: 'luka_ringan',
                                    label: 'Luka Ringan',
                                    type: 'number',
                                    group: 'Korban & Kerugian',
                                    span: 1,
                                },
                                {
                                    key: 'luka_berat',
                                    label: 'Luka Berat',
                                    type: 'number',
                                    span: 1,
                                },
                                {
                                    key: 'meninggal',
                                    label: 'Meninggal',
                                    type: 'number',
                                    span: 1,
                                },
                                {
                                    key: 'kerugian_material',
                                    label: 'Kerugian (Rp)',
                                    type: 'number',
                                    span: 1,
                                },
                                {
                                    key: 'keterangan',
                                    label: 'Keterangan',
                                    type: 'textarea',
                                    group: 'Lainnya',
                                    span: 2,
                                },
                            ] satisfies RowField<GridRow>[]
                        }
                        title={(r) =>
                            categoryLabels[r.category ?? ''] ??
                            (r.category || 'Kategori')
                        }
                        subtitle={(r) =>
                            asNihil(r.is_nihil) === 'ya'
                                ? 'NIHIL'
                                : [
                                      r.incident_date || 'Tanpa tanggal',
                                      r.lokasi || null,
                                  ]
                                      .filter(Boolean)
                                      .join(' · ')
                        }
                        onChange={(i, k, v) =>
                            updateMobileRow(
                                i,
                                k,
                                v === '' ? null : (v as string | number),
                            )
                        }
                        onRemove={removeRow}
                        confirmRemove={false}
                        canWrite={can_write}
                        removeLabel="Hapus kejadian"
                        flow={{
                            onSave: (done) => persist(rows, done),
                            saving,
                            dirty,
                            onAdd: addRow,
                            formSubtitle: 'Laporan Kecelakaan',
                        }}
                    />
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Input K3 — Laporan Kecelakaan" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <InputPageHeader
                    back={k3Input.index()}
                    backLabel="Kembali ke Input Laporan Project"
                    title="Laporan Kecelakaan (PAK/PAHK)"
                    unit={
                        options.units.find((u) => u.id === filters.unit_id)
                            ?.name
                    }
                    period={`${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`}
                    dirty={dirty}
                    hint="Bila tidak ada kejadian pada periode ini, gunakan tombol Tandai NIHIL."
                    actions={
                        <>
                            {can_write && (
                                <>
                                    <Button
                                        size="sm"
                                        variant="secondary"
                                        onClick={markNihil}
                                        disabled={saving}
                                    >
                                        <ShieldCheck className="size-4" />
                                        Tandai NIHIL
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="secondary"
                                        onClick={addRow}
                                    >
                                        <Plus className="size-4" />
                                        Tambah Baris
                                    </Button>
                                    <Button
                                        size="sm"
                                        onClick={() => persist(rows)}
                                        disabled={saving}
                                    >
                                        {saving ? 'Menyimpan…' : 'Simpan'}
                                    </Button>
                                </>
                            )}
                            <K3InputExportButtons
                                input="accidents"
                                query={{
                                    unit_id: filters.unit_id,
                                    month: filters.month,
                                    year: filters.year,
                                }}
                            />
                        </>
                    }
                />

                <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                    <OperasiSelect
                        label="Unit"
                        value={String(filters.unit_id)}
                        onChange={(value) => visit({ unit_id: Number(value) })}
                        options={options.units.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))}
                    />
                    <OperasiSelect
                        label="Bulan"
                        value={String(filters.month)}
                        onChange={(value) => visit({ month: Number(value) })}
                        options={OPERASI_MONTHS.map((label, index) => ({
                            value: String(index + 1),
                            label,
                        }))}
                    />
                    <OperasiSelect
                        label="Tahun"
                        value={String(filters.year)}
                        onChange={(value) => visit({ year: Number(value) })}
                        options={options.years.map((y) => ({
                            value: String(y),
                            label: String(y),
                        }))}
                    />
                </div>

                <K3InputSheet<GridRow>
                    columns={columns}
                    rows={rows}
                    rowKey={(row) => row._key}
                    canWrite={can_write}
                    onCellChange={setCell}
                    onRemove={removeRow}
                    empty="Belum ada data kecelakaan. Tekan Tambah Baris atau Tandai NIHIL."
                />

                <div className="rounded-md border border-border bg-card p-3 text-[12px] text-muted-foreground">
                    <span className="font-medium">Kategori valid:</span>{' '}
                    {options.categories
                        .map((c) => `${c.value} (${c.label})`)
                        .join(' · ')}
                </div>
            </div>
        </>
    );
}

AccidentInput.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Laporan Project K3', href: k3Input.index() },
        { title: 'Laporan Kecelakaan', href: accident.index() },
    ],
};
