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
import { showValidationErrors } from '@/lib/form-errors';
import { dashboard } from '@/routes';
import k3Input from '@/routes/k3/input';
import aparCheck from '@/routes/k3/input/apar-check';
import type { IdName } from '@/types';

type RowData = {
    extinguisher_id: number | null;
    label: string;
    rfid: string | null;
    location: string | null;
    merk: string | null;
    jenis: string | null;
    berat_kg: string | null;
    tgl_periksa: string | null;
    kondisi_tabung: string | null;
    kondisi_nozzle: string | null;
    indikator_tekanan: string | null;
    kondisi_pin_segel: string | null;
    exp_date: string | null;
    keterangan: string | null;
};

/** A row of the sheet; `_key` keeps new (unsaved) tubes apart. */
type SheetRow = RowData & { _key: string };

type Props = {
    filters: { unit_id: number; month: number; year: number };
    rows: RowData[];
    options: { units: IdName[]; years: number[]; jenis: string[] };
    can_write: boolean;
};

const GOOD_BAD = ['Baik', 'Tidak Baik'];
const PRESSURE = ['Normal', 'Kurang', 'Kosong', 'Tidak Baik'];
/** Narrower than the browser's own date input, so the sheet fits 1440px. */
const DATE_COLUMN =
    'w-28 [&_input]:w-[110px] [&_input]:min-w-full [&_input]:px-1';

const toSheet = (rows: RowData[]): SheetRow[] =>
    rows.map((row) => ({ ...row, _key: `apar-${row.extinguisher_id}` }));

const labelOf = (row: RowData): string =>
    [row.rfid, row.location].filter(Boolean).join(' · ') || 'APAR baru';

export default function AparCheckInput({
    filters,
    rows: initialRows,
    options,
    can_write,
}: Props) {
    const [rows, setRows] = useState<SheetRow[]>(() => toSheet(initialRows));
    /** Tubes taken off the list; sent on Simpan (is_active = false, history kept). */
    const [removed, setRemoved] = useState<number[]>([]);
    const [nextKey, setNextKey] = useState(1);
    const compact = useCompactLayout();
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);

    const signature = `${filters.unit_id}-${filters.month}-${filters.year}-${JSON.stringify(initialRows)}`;
    const [lastSignature, setLastSignature] = useState(signature);

    if (signature !== lastSignature) {
        setLastSignature(signature);
        setRows(toSheet(initialRows));
        setRemoved([]);
        setDirty(false);
    }

    const visit = (patch: Partial<Props['filters']>) => {
        router.get(
            aparCheck.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const setCell = (index: number, key: string, value: string) => {
        setRows((current) =>
            current.map((row, i) => {
                if (i !== index) {
                    return row;
                }

                // "3,5" pasted from an Indonesian Excel.
                const next = {
                    ...row,
                    [key]: key === 'berat_kg' ? value.replace(',', '.') : value,
                };

                return { ...next, label: labelOf(next) };
            }),
        );
        setDirty(true);
    };

    const addRow = () => {
        setRows((current) => [
            ...current,
            {
                _key: `new-${nextKey}`,
                extinguisher_id: null,
                label: 'APAR baru',
                rfid: '',
                location: '',
                merk: '',
                jenis: '',
                berat_kg: '',
                tgl_periksa: '',
                kondisi_tabung: '',
                kondisi_nozzle: '',
                indikator_tekanan: '',
                kondisi_pin_segel: '',
                exp_date: '',
                keterangan: '',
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

        if (target.extinguisher_id !== null) {
            const id = target.extinguisher_id;
            setRemoved((current) =>
                current.includes(id) ? current : [...current, id],
            );
        }

        setDirty(true);
    };

    const save = (onSaved?: () => void) => {
        setSaving(true);
        router.post(
            aparCheck.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                removed,
                rows: rows.map((row) => ({
                    extinguisher_id: row.extinguisher_id,
                    rfid: row.rfid || null,
                    location: row.location || null,
                    merk: row.merk || null,
                    jenis: row.jenis || null,
                    berat_kg: row.berat_kg || null,
                    tgl_periksa: row.tgl_periksa || null,
                    kondisi_tabung: row.kondisi_tabung || null,
                    kondisi_nozzle: row.kondisi_nozzle || null,
                    indikator_tekanan: row.indikator_tekanan || null,
                    kondisi_pin_segel: row.kondisi_pin_segel || null,
                    exp_date: row.exp_date || null,
                    keterangan: row.keterangan || null,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setDirty(false);
                    setRemoved([]);
                    onSaved?.();
                },
                onError: (errors) => showValidationErrors(errors),
                onFinish: () => setSaving(false),
            },
        );
    };

    const columns: SheetColumn<SheetRow>[] = [
        { key: 'rfid', label: 'RFID / No', className: 'min-w-[76px]' },
        { key: 'location', label: 'Lokasi', className: 'min-w-[160px]' },
        { key: 'merk', label: 'Merek', className: 'min-w-[86px]' },
        {
            key: 'jenis',
            label: 'Jenis APAR',
            type: 'select',
            options: options.jenis,
            className: 'min-w-[112px]',
        },
        {
            key: 'berat_kg',
            label: 'Berat (kg)',
            type: 'number',
            className: 'w-12 [&_input]:px-1',
        },
        {
            key: 'tgl_periksa',
            label: 'Tgl Periksa',
            type: 'date',
            className: DATE_COLUMN,
        },
        {
            key: 'kondisi_tabung',
            label: 'Tabung',
            type: 'select',
            options: GOOD_BAD,
            className: 'w-28',
        },
        {
            key: 'kondisi_nozzle',
            label: 'Nozzle',
            type: 'select',
            options: GOOD_BAD,
            className: 'w-28',
        },
        {
            key: 'indikator_tekanan',
            label: 'Tekanan',
            type: 'select',
            options: PRESSURE,
            className: 'w-28',
        },
        {
            key: 'kondisi_pin_segel',
            label: 'Pin/Segel',
            type: 'select',
            options: GOOD_BAD,
            className: 'w-28',
        },
        {
            key: 'exp_date',
            label: 'Exp Date',
            type: 'date',
            className: DATE_COLUMN,
        },
        { key: 'keterangan', label: 'Keterangan', className: 'min-w-[95px]' },
    ];

    const mobileFields: RowField<SheetRow>[] = [
        { key: 'rfid', label: 'RFID / No', type: 'text', span: 1 },
        { key: 'location', label: 'Lokasi', type: 'text', span: 1 },
        { key: 'merk', label: 'Merek', type: 'text', span: 1 },
        {
            key: 'jenis',
            label: 'Jenis APAR',
            type: 'dropdown',
            options: options.jenis,
            span: 1,
        },
        {
            key: 'berat_kg',
            label: 'Berat (kg)',
            type: 'number',
            placeholder: 'mis. 6',
            // Emptied stays empty, not 0.
            parse: (value) => value,
            span: 2,
        },
        { key: 'tgl_periksa', label: 'Tanggal Periksa', type: 'date', span: 1 },
        { key: 'exp_date', label: 'Tanggal Kadaluarsa', type: 'date', span: 1 },
        {
            key: 'kondisi_tabung',
            label: 'Kondisi Tabung',
            type: 'dropdown',
            options: GOOD_BAD,
            group: 'Pemeriksaan',
            span: 1,
        },
        {
            key: 'kondisi_nozzle',
            label: 'Kondisi Nozzle',
            type: 'dropdown',
            options: GOOD_BAD,
            span: 1,
        },
        {
            key: 'indikator_tekanan',
            label: 'Indikator Tekanan',
            type: 'dropdown',
            options: PRESSURE,
            span: 1,
        },
        {
            key: 'kondisi_pin_segel',
            label: 'Kondisi Pin/Segel',
            type: 'dropdown',
            options: GOOD_BAD,
            span: 1,
        },
        {
            key: 'keterangan',
            label: 'Keterangan',
            type: 'textarea',
            group: 'Lainnya',
            span: 2,
        },
    ];

    return (
        <>
            <Head title="Input K3 — Inspeksi APAR/APAB" />
            {compact ? (
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 ${can_write ? 'pb-24' : 'pb-20'}`}
                >
                    <K3MobileHeader
                        title="Inspeksi APAR/APAB"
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
                            input="apar-checks"
                            query={{
                                unit_id: filters.unit_id,
                                month: filters.month,
                                year: filters.year,
                            }}
                        />
                    </div>
                    <MobileRowEditor<SheetRow>
                        rows={rows}
                        rowKey={(row) => row._key}
                        title={(row) => row.label}
                        subtitle={(row) =>
                            [
                                row.merk,
                                row.jenis,
                                row.berat_kg ? `${row.berat_kg} kg` : null,
                                row.tgl_periksa || 'Belum diperiksa',
                                row.kondisi_tabung
                                    ? `Tabung ${row.kondisi_tabung}`
                                    : null,
                            ]
                                .filter(Boolean)
                                .join(' · ')
                        }
                        canWrite={can_write}
                        fields={mobileFields}
                        onRemove={can_write ? removeRow : undefined}
                        removeLabel="Hapus APAR"
                        confirmRemove={false}
                        onChange={(index, key, value) =>
                            setCell(index, key, String(value ?? ''))
                        }
                        flow={{
                            onSave: (done) => save(done),
                            saving,
                            dirty,
                            onAdd: can_write ? addRow : undefined,
                            addLabel: 'Tambah APAR',
                            empty: 'Belum ada APAR/APAB. Tekan Tambah untuk mengisi.',
                            formSubtitle: 'Inspeksi APAR/APAB',
                        }}
                    />
                </div>
            ) : (
                <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                    <InputPageHeader
                        back={k3Input.index()}
                        backLabel="Kembali ke Input Laporan Project"
                        title="Inspeksi APAR/APAB"
                        unit={
                            options.units.find((u) => u.id === filters.unit_id)
                                ?.name
                        }
                        period={`${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`}
                        dirty={dirty}
                        hint="Isi langsung di tabel seperti Excel (paste dari Excel didukung). Tambah APAR menambah baris; ikon hapus mengeluarkannya dari daftar setelah Simpan (riwayat bulan lalu tetap)."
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
                                    input="apar-checks"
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
                    </div>

                    <K3InputSheet<SheetRow>
                        columns={columns}
                        rows={rows}
                        rowKey={(row) => row._key}
                        canWrite={can_write}
                        onCellChange={setCell}
                        onRemove={removeRow}
                        onAdd={addRow}
                        addLabel="Tambah APAR"
                        empty="Belum ada APAR/APAB. Tekan Tambah APAR untuk mengisi."
                    />
                </div>
            )}
        </>
    );
}

AparCheckInput.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Laporan Project K3', href: k3Input.index() },
        { title: 'Inspeksi APAR/APAB', href: aparCheck.index() },
    ],
};
