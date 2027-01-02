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
import { K3PhotoField } from '@/components/k3/photo-field';
import { MobileRowEditor } from '@/components/mobile/row-editor';
import type { RowField } from '@/components/mobile/row-editor';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { AutoWrapCellInput } from '@/components/ui/auto-wrap-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useEvidenceRequired } from '@/hooks/use-evidence-required';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { showValidationErrors } from '@/lib/form-errors';
import { REQUIRED_MARK } from '@/lib/required-mark';
import { dashboard } from '@/routes';
import k3Input from '@/routes/k3/input';
import cctv from '@/routes/k3/input/cctv';
import type { IdName } from '@/types';

type Row = {
    id: number | null;
    tanggal: string;
    no_cctv: string;
    titik_lokasi: string;
    status: string;
    foto_terpasang: string;
    foto_tampilan: string;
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
    tanggal: '',
    no_cctv: '',
    titik_lokasi: '',
    status: 'on',
    foto_terpasang: '',
    foto_tampilan: '',
    keterangan: '',
});
const toRow = (r: Partial<Row> & { id: number }): Row => ({
    ...empty(),
    ...r,
    id: r.id,
    tanggal: (r.tanggal as string) ?? '',
    status: (r.status as string) || 'on',
    foto_terpasang: (r.foto_terpasang as string) ?? '',
    foto_tampilan: (r.foto_tampilan as string) ?? '',
});

export default function CctvInput({
    unit,
    filters,
    rows: initial,
    options,
    can_write,
}: Props) {
    const [rows, setRows] = useState<Row[]>(initial.map(toRow));
    const compact = useCompactLayout();
    const mountedRequired = useEvidenceRequired('k3-cctv-terpasang');
    const viewRequired = useEvidenceRequired('k3-cctv-tampilan');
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
            cctv.index().url,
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
            cctv.store().url,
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
                onError: (errs) => showValidationErrors(errs),
                onFinish: () => setSaving(false),
            },
        );
    };

    const cell = (i: number, k: keyof Row, type = 'text', placeholder = '') => {
        if (type === 'date') {
            return can_write ? (
                <Input
                    type="date"
                    value={rows[i][k] as string}
                    onChange={(e) => update(i, k, e.target.value)}
                    className="h-8 text-xs"
                    placeholder={placeholder}
                />
            ) : (
                <span className="text-xs">{(rows[i][k] as string) || '-'}</span>
            );
        }

        return (
            <AutoWrapCellInput
                value={rows[i][k] as string}
                onChange={(val) => update(i, k, val)}
                placeholder={placeholder}
                emptyFallback="-"
                readOnly={!can_write}
            />
        );
    };

    const cols = can_write ? 9 : 8;

    const mobileFields: RowField<Row>[] = [
        { key: 'no_cctv', label: 'No CCTV', group: 'Identitas', span: 1 },
        { key: 'tanggal', label: 'Tanggal', type: 'date', span: 1 },
        { key: 'titik_lokasi', label: 'Titik Lokasi CCTV', span: 2 },
        {
            key: 'status',
            label: 'Status',
            type: 'select',
            options: ['on', 'off', 'rusak'],
            optionLabels: { on: 'ON', off: 'OFF', rusak: 'RUSAK' },
            parse: (v) => String(v) || 'on',
            span: 2,
        },
        {
            key: 'foto_terpasang',
            label: 'Foto Terpasang',
            type: 'custom',
            required: mountedRequired,
            render: (row, set, disabled) => (
                <K3PhotoField
                    value={row.foto_terpasang}
                    onChange={set}
                    uploadUrl={cctv.upload().url}
                    label="Foto terpasang"
                    canWrite={!disabled}
                    required={mountedRequired}
                />
            ),
            group: 'Dokumentasi',
            span: 2,
        },
        {
            key: 'foto_tampilan',
            label: 'Foto Tampilan',
            type: 'custom',
            required: (row) => viewRequired && row.status === 'on',
            render: (row, set, disabled) => (
                <K3PhotoField
                    value={row.foto_tampilan}
                    onChange={set}
                    uploadUrl={cctv.upload().url}
                    label="Foto tampilan"
                    canWrite={!disabled}
                    required={viewRequired && row.status === 'on'}
                />
            ),
            span: 2,
        },
        { key: 'keterangan', label: 'Keterangan', type: 'textarea', span: 2 },
    ];

    if (compact) {
        return (
            <>
                <Head title="Daftar CCTV" />
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 ${can_write ? 'pb-24' : 'pb-20'}`}
                >
                    <K3MobileHeader
                        title="Daftar CCTV"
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
                            input="cctv"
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
                        title={(r) => r.titik_lokasi || 'Lokasi belum diisi'}
                        subtitle={(r) =>
                            `No ${r.no_cctv || '-'} · ${r.status.toUpperCase()}`
                        }
                        onChange={(i, k, v) => update(i, k, String(v ?? ''))}
                        onRemove={removeRow}
                        canWrite={can_write}
                        removeLabel="Hapus CCTV"
                        confirmRemove={false}
                        flow={{
                            onSave: (done) => save(done),
                            saving,
                            dirty: dirty,
                            onAdd: addRow,
                            formSubtitle: 'Laporan CCTV',
                        }}
                    />
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Daftar CCTV" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <InputPageHeader
                    back={k3Input.index()}
                    backLabel="Kembali ke Input Laporan Project"
                    title="Daftar CCTV"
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
                                input="cctv"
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
                        title={(r) => r.titik_lokasi || 'Lokasi belum diisi'}
                        subtitle={(r) =>
                            `No ${r.no_cctv || '-'} · ${r.status.toUpperCase()}`
                        }
                        onChange={(i, k, v) => update(i, k, String(v ?? ''))}
                        onRemove={removeRow}
                        canWrite={can_write}
                        removeLabel="Hapus CCTV"
                        confirmRemove={false}
                    />
                ) : (
                    <div className="overflow-x-auto bg-card">
                        <table className="excel-sheet w-full border-collapse text-xs">
                            <thead className="bg-muted/50">
                                <tr className="[&>th]:border [&>th]:border-border [&>th]:p-2 [&>th]:font-bold [&>th]:text-foreground">
                                    <th className="w-10">No</th>
                                    <th className="w-32">Tanggal</th>
                                    <th>No CCTV</th>
                                    <th className="text-left">
                                        Titik Lokasi CCTV
                                    </th>
                                    <th>Status</th>
                                    <th
                                        className={
                                            mountedRequired
                                                ? REQUIRED_MARK
                                                : undefined
                                        }
                                    >
                                        Foto Terpasang
                                    </th>
                                    <th>Foto Tampilan</th>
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
                                            <td>
                                                {cell(i, 'tanggal', 'date')}
                                            </td>
                                            <td className="min-w-[80px]">
                                                {cell(i, 'no_cctv')}
                                            </td>
                                            <td className="min-w-[200px]">
                                                {cell(i, 'titik_lokasi')}
                                            </td>
                                            <td className="min-w-[90px]">
                                                {can_write ? (
                                                    <Select
                                                        value={rows[i].status}
                                                        onValueChange={(
                                                            value,
                                                        ) =>
                                                            update(
                                                                i,
                                                                'status',
                                                                value,
                                                            )
                                                        }
                                                    >
                                                        <SelectTrigger className="h-8 w-full text-xs">
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem
                                                                value="on"
                                                                className="text-xs"
                                                            >
                                                                ON
                                                            </SelectItem>
                                                            <SelectItem
                                                                value="off"
                                                                className="text-xs"
                                                            >
                                                                OFF
                                                            </SelectItem>
                                                            <SelectItem
                                                                value="rusak"
                                                                className="text-xs"
                                                            >
                                                                RUSAK
                                                            </SelectItem>
                                                        </SelectContent>
                                                    </Select>
                                                ) : (
                                                    <span className="text-xs uppercase">
                                                        {rows[i].status}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="min-w-[140px]">
                                                <K3PhotoField
                                                    value={
                                                        rows[i].foto_terpasang
                                                    }
                                                    onChange={(url) =>
                                                        update(
                                                            i,
                                                            'foto_terpasang',
                                                            url,
                                                        )
                                                    }
                                                    uploadUrl={
                                                        cctv.upload().url
                                                    }
                                                    label="Foto terpasang"
                                                    canWrite={can_write}
                                                    size="sm"
                                                    required={mountedRequired}
                                                />
                                            </td>
                                            <td className="min-w-[140px]">
                                                <K3PhotoField
                                                    value={
                                                        rows[i].foto_tampilan
                                                    }
                                                    onChange={(url) =>
                                                        update(
                                                            i,
                                                            'foto_tampilan',
                                                            url,
                                                        )
                                                    }
                                                    uploadUrl={
                                                        cctv.upload().url
                                                    }
                                                    label="Foto tampilan"
                                                    required={
                                                        viewRequired &&
                                                        rows[i].status === 'on'
                                                    }
                                                    canWrite={can_write}
                                                    size="sm"
                                                />
                                            </td>
                                            <td className="min-w-[160px]">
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

CctvInput.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Laporan Project K3', href: k3Input.index() },
        { title: 'Daftar CCTV', href: cctv.index() },
    ],
};
