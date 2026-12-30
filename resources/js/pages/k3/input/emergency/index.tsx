import { Head, router } from '@inertiajs/react';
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
import emergency from '@/routes/k3/input/emergency';
import type { IdName } from '@/types';

type RowData = {
    equipment_id: number | null;
    equipment_name: string;
    group_name: string | null;
    name: string | null;
    jml_total: string | number | null;
    jml_ready: string | number | null;
    jml_not_ready: string | number | null;
    persen_kesiapan: string;
    kendala: string | null;
    tindak_lanjut: string | null;
};

/** A row of the sheet; `_key` keeps new (unsaved) equipment apart. */
type GridRow = RowData & { _key: string } & {
    [key: string]: number | string | null;
};

type Props = {
    filters: { unit_id: number; month: number; year: number; week: string };
    rows: RowData[];
    options: {
        units: IdName[];
        years: number[];
        weeks: { value: string; label: string }[];
    };
    can_write: boolean;
};

const toSheet = (rows: RowData[]): GridRow[] =>
    rows.map((row) => ({ ...row, _key: `eq-${row.equipment_id}` }));

const nameOf = (row: GridRow): string =>
    [row.group_name, row.name].filter(Boolean).join(' — ') || 'Fasilitas baru';

const readiness = (row: GridRow): string => {
    const total = Number(row.jml_total);
    const ready = Number(row.jml_ready);

    if (!Number.isFinite(total) || total <= 0) {
        return '—';
    }

    return `${Math.round((ready / total) * 1000) / 10}%`;
};

export default function EmergencyInput({
    filters,
    rows: initialRows,
    options,
    can_write,
}: Props) {
    const [rows, setRows] = useState<GridRow[]>(() => toSheet(initialRows));
    const [nextKey, setNextKey] = useState(1);
    /** Equipment taken off the list; sent on Simpan (master is_active = false). */
    const [removed, setRemoved] = useState<number[]>([]);
    const compact = useCompactLayout();
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);

    const signature = `${filters.unit_id}-${filters.month}-${filters.year}-${filters.week}`;
    const [lastSignature, setLastSignature] = useState(signature);

    if (signature !== lastSignature) {
        setLastSignature(signature);
        setRows(toSheet(initialRows));
        setRemoved([]);
        setDirty(false);
    }

    const visit = (patch: Partial<Props['filters']>) => {
        router.get(
            emergency.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const setCell = (index: number, key: string, value: unknown) => {
        setRows((current) =>
            current.map((row, i) => {
                if (i !== index) {
                    return row;
                }

                const next = { ...row, [key]: value } as GridRow;

                return { ...next, equipment_name: nameOf(next) };
            }),
        );
        setDirty(true);
    };

    const addRow = () => {
        setRows((current) => [
            ...current,
            {
                _key: `new-${nextKey}`,
                equipment_id: null,
                equipment_name: 'Fasilitas baru',
                group_name: current.at(-1)?.group_name ?? '',
                name: '',
                jml_total: '',
                jml_ready: '',
                jml_not_ready: '',
                persen_kesiapan: '—',
                kendala: '',
                tindak_lanjut: '',
            },
        ]);
        setNextKey((key) => key + 1);
        setDirty(true);
    };

    /** Hapus: off the list at once (saved with Simpan); no confirmation. */
    const removeRow = (index: number) => {
        const target = rows[index];

        if (!target) {
            return;
        }

        setRows((current) => current.filter((_, i) => i !== index));

        if (target.equipment_id !== null) {
            const id = target.equipment_id;
            setRemoved((current) =>
                current.includes(id) ? current : [...current, id],
            );
        }

        setDirty(true);
    };

    const columns: SheetColumn<GridRow>[] = [
        { key: 'group_name', label: 'Kelompok', className: 'w-40' },
        {
            key: 'name',
            label: 'Fasilitas Darurat',
            className: 'min-w-[200px]',
        },
        { key: 'jml_total', label: 'Total', type: 'number', className: 'w-20' },
        { key: 'jml_ready', label: 'Ready', type: 'number', className: 'w-20' },
        {
            key: 'jml_not_ready',
            label: 'Not Ready',
            type: 'number',
            className: 'w-24',
        },
        {
            key: 'persen_kesiapan',
            label: '% Kesiapan',
            className: 'w-24 font-semibold',
            render: (row) => readiness(row),
        },
        { key: 'kendala', label: 'Kendala', className: 'min-w-[160px]' },
        {
            key: 'tindak_lanjut',
            label: 'Tindak Lanjut',
            className: 'min-w-[160px]',
        },
    ];

    const save = (onSaved?: () => void) => {
        setSaving(true);
        router.post(
            emergency.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                week: filters.week,
                removed,
                rows: rows.map((row) => ({
                    equipment_id: row.equipment_id,
                    group_name: row.group_name || null,
                    name: row.name || null,
                    jml_total: Number(row.jml_total) || 0,
                    jml_ready: Number(row.jml_ready) || 0,
                    jml_not_ready: Number(row.jml_not_ready) || 0,
                    kendala: row.kendala || null,
                    tindak_lanjut: row.tindak_lanjut || null,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setDirty(false);
                    setRemoved([]);
                    onSaved?.();
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    const mobileFields: RowField<GridRow>[] = [
        { key: 'group_name', label: 'Kelompok', type: 'text', span: 2 },
        {
            key: 'name',
            label: 'Nama Fasilitas Darurat',
            type: 'text',
            span: 2,
        },
        {
            key: 'jml_total',
            label: 'Jumlah Total',
            type: 'number',
            span: 1,
            parse: (v) => (v === '' ? null : Number(v)),
        },
        {
            key: 'jml_ready',
            label: 'Jumlah Ready',
            type: 'number',
            span: 1,
            parse: (v) => (v === '' ? null : Number(v)),
        },
        {
            key: 'jml_not_ready',
            label: 'Jumlah Not Ready',
            type: 'number',
            span: 1,
            parse: (v) => (v === '' ? null : Number(v)),
        },
        {
            key: 'persen_kesiapan',
            label: '% Kesiapan',
            type: 'display',
            span: 1,
            display: (row) => readiness(row),
        },
        { key: 'kendala', label: 'Kendala', type: 'textarea', span: 2 },
        {
            key: 'tindak_lanjut',
            label: 'Tindak Lanjut',
            type: 'textarea',
            span: 2,
        },
    ];

    return (
        <>
            <Head title="Input K3 — Kesiapan Fasilitas Darurat" />
            {compact ? (
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 ${can_write ? 'pb-24' : 'pb-20'}`}
                >
                    <K3MobileHeader
                        title="Kesiapan Fasilitas Darurat"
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
                        extra={
                            <OperasiSelect
                                label="Periode"
                                value={filters.week}
                                onChange={(value) => visit({ week: value })}
                                options={options.weeks}
                                className="w-full"
                            />
                        }
                    />

                    <div className="flex justify-end">
                        <K3MobilePdfButton
                            input="emergency"
                            query={{
                                unit_id: filters.unit_id,
                                month: filters.month,
                                year: filters.year,
                                week: filters.week,
                            }}
                        />
                    </div>
                    <MobileRowEditor<GridRow>
                        rows={rows}
                        rowKey={(row) => row._key}
                        title={(row) => row.equipment_name}
                        subtitle={(row) =>
                            `Ready ${row.jml_ready || 0}/${row.jml_total || 0} · ${readiness(row)}`
                        }
                        canWrite={can_write}
                        fields={mobileFields}
                        onRemove={can_write ? removeRow : undefined}
                        removeLabel="Hapus fasilitas"
                        confirmRemove={false}
                        onChange={(index, key, value) =>
                            setCell(index, key, value)
                        }
                        flow={{
                            onSave: (done) => save(done),
                            saving,
                            dirty,
                            onAdd: can_write ? addRow : undefined,
                            addLabel: 'Tambah Fasilitas',
                            empty: 'Belum ada fasilitas darurat. Tekan Tambah untuk mengisi.',
                            formSubtitle: 'Kondisi Darurat',
                        }}
                    />
                </div>
            ) : (
                <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                    <InputPageHeader
                        back={k3Input.index()}
                        backLabel="Kembali ke Input Laporan Project"
                        title="Kesiapan Fasilitas Darurat"
                        unit={
                            options.units.find((u) => u.id === filters.unit_id)
                                ?.name
                        }
                        period={`${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`}
                        dirty={dirty}
                        hint="Isi langsung di tabel seperti Excel; % kesiapan dihitung otomatis dari Ready/Total. Tambah Fasilitas menambah baris; ikon hapus mengeluarkannya dari daftar setelah Simpan (riwayat periode lain tetap)."
                        actions={
                            <>
                                {can_write && (
                                    <Button
                                        size="sm"
                                        onClick={() => save()}
                                        disabled={saving || !dirty}
                                    >
                                        {saving
                                            ? 'Menyimpan…'
                                            : dirty
                                              ? 'Simpan'
                                              : 'Tersimpan'}
                                    </Button>
                                )}
                                <K3InputExportButtons
                                    input="emergency"
                                    query={{
                                        unit_id: filters.unit_id,
                                        month: filters.month,
                                        year: filters.year,
                                        week: filters.week,
                                    }}
                                />
                            </>
                        }
                    />

                    <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                        <OperasiSelect
                            label="Unit"
                            value={String(filters.unit_id)}
                            onChange={(value) =>
                                visit({ unit_id: Number(value) })
                            }
                            options={options.units.map((u) => ({
                                value: String(u.id),
                                label: u.name,
                            }))}
                        />
                        <OperasiSelect
                            label="Bulan"
                            value={String(filters.month)}
                            onChange={(value) =>
                                visit({ month: Number(value) })
                            }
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
                        <OperasiSelect
                            label="Periode"
                            value={filters.week}
                            onChange={(value) => visit({ week: value })}
                            options={options.weeks}
                        />
                    </div>

                    <K3InputSheet<GridRow>
                        columns={columns}
                        rows={rows}
                        rowKey={(row) => row._key}
                        canWrite={can_write}
                        onCellChange={setCell}
                        onRemove={removeRow}
                        onAdd={addRow}
                        addLabel="Tambah Fasilitas"
                        empty="Belum ada fasilitas darurat. Tekan Tambah Fasilitas untuk mengisi."
                    />
                </div>
            )}
        </>
    );
}

EmergencyInput.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Laporan Project K3', href: k3Input.index() },
        { title: 'Kesiapan Fasilitas Darurat', href: emergency.index() },
    ],
};
