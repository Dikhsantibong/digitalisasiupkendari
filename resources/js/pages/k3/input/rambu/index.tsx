import { Head, router } from '@inertiajs/react';
import { Plus, Save, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { InputPageHeader } from '@/components/input-page-header';
import {
    K3InputExportButtons,
    K3MobilePdfButton,
} from '@/components/k3/input-export-buttons';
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
import { AutoWrapCellInput } from '@/components/ui/auto-wrap-input';
import { Button } from '@/components/ui/button';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { dashboard } from '@/routes';
import k3Input from '@/routes/k3/input';
import rambu from '@/routes/k3/input/rambu';
import type { IdName } from '@/types';

type Row = {
    id: number | null;
    rambu: string;
    lokasi: string;
    kondisi: string;
    keterangan: string;
};

type Props = {
    unit: { id: number; name: string };
    filters: { unit_id: number; month: number; year: number };
    rows: Array<Partial<Row> & { id: number }>;
    options: { units: IdName[]; years: number[] };
    can_write: boolean;
};

const empty = (): Row => ({
    id: null,
    rambu: '',
    lokasi: '',
    kondisi: '',
    keterangan: '',
});
const toRow = (r: Partial<Row> & { id: number }): Row => ({
    ...empty(),
    ...r,
    id: r.id,
});

export default function RambuInput({
    unit,
    filters,
    rows: initial,
    options,
    can_write,
}: Props) {
    const [rows, setRows] = useState<Row[]>(initial.map(toRow));
    const compact = useCompactLayout();
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);

    const signature = `${filters.unit_id}-${filters.month}-${filters.year}`;
    const [sig, setSig] = useState(signature);

    if (sig !== signature) {
        setSig(signature);
        setRows(initial.map(toRow));
        setDirty(false);
    }

    const visit = (patch: Partial<Props['filters']>) =>
        router.get(
            rambu.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const update = (i: number, k: keyof Row, v: string) => {
        setRows((p) => p.map((r, idx) => (idx === i ? { ...r, [k]: v } : r)));
        setDirty(true);
    };
    const addRow = () => {
        setRows((p) => [...p, empty()]);
        setDirty(true);
    };
    const removeRow = (i: number) => {
        setRows((p) => p.filter((_, idx) => idx !== i));
        setDirty(true);
    };
    const save = (onSaved?: () => void) => {
        setSaving(true);
        router.post(
            rambu.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                rows,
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

    const cell = (i: number, k: keyof Row) => (
        <AutoWrapCellInput
            value={rows[i][k] as string}
            onChange={(val) => update(i, k, val)}
            emptyFallback="-"
            readOnly={!can_write}
        />
    );

    const cols = can_write ? 6 : 5;

    const mobileFields: RowField<Row>[] = [
        { key: 'rambu', label: 'Rambu-Rambu K3', span: 2 },
        { key: 'lokasi', label: 'Lokasi', span: 1 },
        {
            key: 'kondisi',
            label: 'Kondisi',
            type: 'dropdown',
            options: ['Baik', 'Tidak Baik'],
            placeholder: 'Pilih Kondisi',
            span: 1,
        },
        { key: 'keterangan', label: 'Keterangan', type: 'textarea', span: 2 },
    ];

    if (compact) {
        return (
            <>
                <Head title="Inspeksi Rambu-Rambu K3 & B3" />
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 ${can_write ? 'pb-24' : 'pb-20'}`}
                >
                    <K3MobileHeader
                        title="Inspeksi Rambu-Rambu K3 & B3"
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

                    <div className="flex justify-end">
                        <K3MobilePdfButton
                                input="rambu"
                                query={{
                                    unit_id: filters.unit_id,
                                    month: filters.month,
                                    year: filters.year,
                                }}
                            />
                    </div>
                    <MobileRowEditor<Row>
                        rows={rows}
                        fields={mobileFields}
                        title={(r) => r.rambu || 'Rambu belum diisi'}
                        subtitle={(r) =>
                            `${r.lokasi || '-'} · ${r.kondisi || '-'}`
                        }
                        onChange={(i, k, v) => update(i, k, String(v ?? ''))}
                        onRemove={removeRow}
                        canWrite={can_write}
                        removeLabel="Hapus rambu"
                        confirmRemove={false}
                        flow={{
                            onSave: (done) => save(done),
                            saving,
                            dirty: dirty,
                            onAdd: addRow,
                            formSubtitle: 'Inspeksi Rambu',
                        }}
                    />


                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Inspeksi Rambu-Rambu K3 & B3" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <InputPageHeader
                    back={k3Input.index()}
                    backLabel="Kembali ke Input Laporan Project"
                    title="Inspeksi Rambu-Rambu K3 & B3"
                    unit={unit.name}
                    period={`${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`}
                    dirty={dirty}
                    actions={
                        <>
                            {can_write && (
                                <>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={addRow}
                                        className="gap-1.5"
                                    >
                                        <Plus className="size-4" />
                                        Tambah Baris
                                    </Button>
                                    <Button
                                        size="sm"
                                        onClick={() => save()}
                                        disabled={saving || !dirty}
                                        className="gap-2"
                                    >
                                        <Save className="size-4" />
                                        {saving ? 'Menyimpan…' : 'Simpan'}
                                    </Button>
                                </>
                            )}
                            <K3InputExportButtons
                                input="rambu"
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
                        onChange={(v) => visit({ unit_id: Number(v) })}
                        options={options.units.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))}
                    />
                    <OperasiSelect
                        label="Bulan"
                        value={String(filters.month)}
                        onChange={(v) => visit({ month: Number(v) })}
                        options={OPERASI_MONTHS.map((l, i) => ({
                            value: String(i + 1),
                            label: l,
                        }))}
                    />
                    <OperasiSelect
                        label="Tahun"
                        value={String(filters.year)}
                        onChange={(v) => visit({ year: Number(v) })}
                        options={options.years.map((y) => ({
                            value: String(y),
                            label: String(y),
                        }))}
                    />
                </div>

                {compact ? (
                    <MobileRowEditor<Row>
                        rows={rows}
                        fields={mobileFields}
                        title={(r) => r.rambu || 'Rambu belum diisi'}
                        subtitle={(r) =>
                            `${r.lokasi || '-'} · ${r.kondisi || '-'}`
                        }
                        onChange={(i, k, v) => update(i, k, String(v ?? ''))}
                        onRemove={removeRow}
                        canWrite={can_write}
                        removeLabel="Hapus rambu"
                        confirmRemove={false}
                    />
                ) : (
                    <div className="overflow-x-auto bg-card">
                        <table className="excel-sheet w-full border-collapse text-xs">
                            <thead className="bg-muted/50">
                                <tr className="[&>th]:border [&>th]:border-border [&>th]:p-2 [&>th]:font-bold [&>th]:text-foreground">
                                    <th className="w-10">No</th>
                                    <th className="text-left">
                                        Rambu-Rambu K3
                                    </th>
                                    <th className="text-left">Lokasi</th>
                                    <th>Kondisi</th>
                                    <th className="text-left">Keterangan</th>
                                    {can_write && (
                                        <th className="w-12">Aksi</th>
                                    )}
                                </tr>
                            </thead>
                            <tbody>
                                {rows.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={cols}
                                            className="border border-border p-4 text-center text-muted-foreground"
                                        >
                                            Belum ada data. Klik “Tambah Baris”.
                                        </td>
                                    </tr>
                                ) : (
                                    rows.map((_, i) => (
                                        <tr
                                            key={i}
                                            className="hover:bg-muted/20 [&>td]:border [&>td]:border-border [&>td]:p-1 [&>td]:align-middle [&>td]:whitespace-normal"
                                        >
                                            <td className="text-center">
                                                {i + 1}
                                            </td>
                                            <td className="min-w-[200px]">
                                                {cell(i, 'rambu')}
                                            </td>
                                            <td className="min-w-[200px]">
                                                {cell(i, 'lokasi')}
                                            </td>
                                            <td className="min-w-[120px]">
                                                {cell(i, 'kondisi')}
                                            </td>
                                            <td className="min-w-[180px]">
                                                {cell(i, 'keterangan')}
                                            </td>
                                            {can_write && (
                                                <td className="text-center">
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        className="size-7 text-muted-foreground hover:text-destructive"
                                                        onClick={() =>
                                                            removeRow(i)
                                                        }
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </Button>
                                                </td>
                                            )}
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </>
    );
}

RambuInput.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Laporan Project K3', href: k3Input.index() },
        { title: 'Inspeksi Rambu-Rambu K3 & B3', href: rambu.index() },
    ],
};
