import { Head, router } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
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
import { Input } from '@/components/ui/input';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { dashboard } from '@/routes';
import k3Input from '@/routes/k3/input';
import inspection from '@/routes/k3/input/inspection';
import type { IdName } from '@/types';

type RowData = {
    item_id: number | null;
    item_ref: string;
    kondisi: string | null;
    tindak_lanjut: string | null;
    nilai: string | null;
    catatan: string | null;
};

type GridRow = RowData & {
    _key: string;
    [key: string]: number | string | null;
};

type Header = {
    inspection_date: string | null;
    inspector_team: string | null;
    ketua_tim: string | null;
    keterangan: string | null;
};

/**
 * Phone label of a checklist form code (user, 2026-12-03): the raw key such as
 * "isi-p3k" is shown as "Isi Kotak P3K"; unknown codes are title-cased.
 */
const FORM_CODE_LABELS: Record<string, string> = {
    'tempat-kerja': 'Tempat Kerja',
    'isi-p3k': 'Isi Kotak P3K',
};

const formCodeLabel = (code: string): string =>
    FORM_CODE_LABELS[code] ??
    code
        .split(/[-_]/)
        .filter(Boolean)
        .map((word) =>
            /^[a-z]*\d/i.test(word)
                ? word.toUpperCase()
                : word.charAt(0).toUpperCase() + word.slice(1),
        )
        .join(' ');

const GOOD_BAD = ['Baik', 'Tidak Baik'];

type Props = {
    filters: {
        unit_id: number;
        month: number;
        year: number;
        form_code: string;
    };
    header: Header;
    rows: RowData[];
    options: { units: IdName[]; years: number[]; form_codes: string[] };
    can_write: boolean;
};

export default function InspectionInput({
    filters,
    header: initialHeader,
    rows: initialRows,
    options,
    can_write,
}: Props) {
    const hydrate = (rows: RowData[]): GridRow[] =>
        rows.map((row, index) => ({
            ...row,
            _key: `item-${row.item_id ?? index}`,
        }));

    const [rows, setRows] = useState<GridRow[]>(() => hydrate(initialRows));
    /** Items taken off the list; sent on Simpan (is_active = false, history kept). */
    const [removed, setRemoved] = useState<number[]>([]);
    const [nextKey, setNextKey] = useState(1);
    const compact = useCompactLayout();
    const [header, setHeader] = useState<Header>(initialHeader);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);

    const signature = `${filters.unit_id}-${filters.month}-${filters.year}-${filters.form_code}`;
    const [lastSignature, setLastSignature] = useState(signature);

    if (signature !== lastSignature) {
        setLastSignature(signature);
        setRows(hydrate(initialRows));
        setHeader(initialHeader);
        setRemoved([]);
        setDirty(false);
    }

    const visit = (patch: Partial<Props['filters']>) => {
        router.get(
            inspection.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const setHeaderField = (key: keyof Header, value: string) => {
        setHeader((current) => ({ ...current, [key]: value }));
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

    const addRow = () => {
        setRows((current) => [
            ...current,
            {
                _key: `new-${nextKey}`,
                item_id: null,
                item_ref: '',
                kondisi: '',
                tindak_lanjut: '',
                nilai: '',
                catatan: '',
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

        if (target.item_id !== null) {
            const id = target.item_id;
            setRemoved((current) =>
                current.includes(id) ? current : [...current, id],
            );
        }

        setDirty(true);
    };

    const columns: SheetColumn<GridRow>[] = [
        {
            key: 'item_ref',
            label: 'Item Pemeriksaan',
            className: 'min-w-[260px]',
        },
        {
            key: 'kondisi',
            label: 'Kondisi',
            type: 'select',
            options: GOOD_BAD,
            className: 'w-32',
        },
        {
            key: 'tindak_lanjut',
            label: 'Tindak Lanjut',
            className: 'min-w-[180px]',
        },
        { key: 'nilai', label: 'Nilai', className: 'w-24' },
        { key: 'catatan', label: 'Catatan', className: 'min-w-[180px]' },
    ];

    const save = (onSaved?: () => void) => {
        setSaving(true);
        router.post(
            inspection.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                form_code: filters.form_code,
                header,
                removed,
                rows: rows.map((row) => ({
                    item_id: row.item_id,
                    item_ref: row.item_ref || null,
                    kondisi: row.kondisi || null,
                    tindak_lanjut: row.tindak_lanjut || null,
                    nilai: row.nilai || null,
                    catatan: row.catatan || null,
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
        {
            key: 'item_ref',
            label: 'Item Pemeriksaan',
            type: 'text',
            span: 2,
        },
        {
            key: 'kondisi',
            label: 'Kondisi',
            type: 'dropdown',
            options: GOOD_BAD,
            placeholder: 'Pilih Kondisi',
            span: 1,
        },
        {
            key: 'nilai',
            label: 'Nilai / Skor',
            placeholder: 'Contoh: 100%',
            span: 1,
        },
        { key: 'tindak_lanjut', label: 'Tindak Lanjut', span: 2 },
        { key: 'catatan', label: 'Catatan', type: 'textarea', span: 2 },
    ];

    if (compact) {
        return (
            <>
                <Head title="Input K3 — Inspeksi" />
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 ${can_write ? 'pb-24' : 'pb-20'}`}
                >
                    <K3MobileHeader
                        title="Inspeksi Checklist"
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
                            options.form_codes.length > 0 ? (
                                <OperasiSelect
                                    label="Form"
                                    value={filters.form_code}
                                    onChange={(value) =>
                                        visit({ form_code: value })
                                    }
                                    options={options.form_codes.map((code) => ({
                                        value: code,
                                        label: formCodeLabel(code),
                                    }))}
                                    className="w-full"
                                />
                            ) : undefined
                        }
                    />

                    <div className="flex flex-col gap-2.5 rounded-xl border border-border bg-card p-3">
                        <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                            Tanggal Inspeksi
                            <Input
                                type="date"
                                value={header.inspection_date ?? ''}
                                onChange={(e) =>
                                    setHeaderField(
                                        'inspection_date',
                                        e.target.value,
                                    )
                                }
                                disabled={!can_write}
                                className="h-9 text-xs"
                            />
                        </label>
                        <details className="group">
                            <summary className="flex cursor-pointer list-none items-center justify-between text-[12px] font-medium text-foreground">
                                Detail Tim Inspeksi (opsional)
                                <ChevronDown className="size-4 text-muted-foreground transition-transform group-open:rotate-180" />
                            </summary>
                            <div className="mt-2.5 grid grid-cols-2 gap-2.5">
                                <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                                    Ketua Tim
                                    <Input
                                        value={header.ketua_tim ?? ''}
                                        onChange={(e) =>
                                            setHeaderField(
                                                'ketua_tim',
                                                e.target.value,
                                            )
                                        }
                                        disabled={!can_write}
                                        className="h-9 text-xs"
                                    />
                                </label>
                                <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                                    Tim Inspeksi
                                    <Input
                                        value={header.inspector_team ?? ''}
                                        onChange={(e) =>
                                            setHeaderField(
                                                'inspector_team',
                                                e.target.value,
                                            )
                                        }
                                        disabled={!can_write}
                                        className="h-9 text-xs"
                                    />
                                </label>
                                <label className="col-span-2 flex flex-col gap-1 text-[12px] text-muted-foreground">
                                    Keterangan
                                    <Input
                                        value={header.keterangan ?? ''}
                                        onChange={(e) =>
                                            setHeaderField(
                                                'keterangan',
                                                e.target.value,
                                            )
                                        }
                                        disabled={!can_write}
                                        className="h-9 text-xs"
                                    />
                                </label>
                            </div>
                        </details>
                    </div>

                    <div className="flex justify-end">
                        <K3MobilePdfButton
                            input="inspections"
                            query={{
                                unit_id: filters.unit_id,
                                month: filters.month,
                                year: filters.year,
                                form_code: filters.form_code,
                            }}
                        />
                    </div>
                    <MobileRowEditor<GridRow>
                        rows={rows}
                        rowKey={(row) => row._key}
                        title={(row) => row.item_ref || 'Item baru'}
                        subtitle={(row) =>
                            `${row.kondisi || 'Belum diisi'}${row.nilai ? ` · Nilai ${row.nilai}` : ''}`
                        }
                        canWrite={can_write}
                        fields={mobileFields}
                        onRemove={can_write ? removeRow : undefined}
                        removeLabel="Hapus item"
                        confirmRemove={false}
                        onChange={(index, key, value) =>
                            setCell(index, key, String(value ?? ''))
                        }
                        flow={{
                            onSave: (done) => save(done),
                            saving,
                            dirty: dirty,
                            onAdd: can_write ? addRow : undefined,
                            addLabel: 'Tambah Item',
                            empty: 'Belum ada item checklist pada form ini. Tekan Tambah untuk mengisi.',
                            formSubtitle: 'Inspeksi K3',
                        }}
                    />
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Input K3 — Inspeksi" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <InputPageHeader
                    back={k3Input.index()}
                    backLabel="Kembali ke Input Laporan Project"
                    title="Inspeksi Checklist"
                    unit={
                        options.units.find((u) => u.id === filters.unit_id)
                            ?.name
                    }
                    period={`${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`}
                    dirty={dirty}
                    hint="Isi langsung di tabel seperti Excel. Tambah Item menambah baris; ikon hapus mengeluarkannya dari daftar setelah Simpan (riwayat bulan lalu tetap)."
                    actions={
                        <>
                            {can_write && (
                                <Button
                                    size="sm"
                                    onClick={() => save()}
                                    disabled={
                                        saving ||
                                        !dirty ||
                                        filters.form_code === ''
                                    }
                                >
                                    {saving
                                        ? 'Menyimpan…'
                                        : dirty
                                          ? 'Simpan'
                                          : 'Tersimpan'}
                                </Button>
                            )}
                            <K3InputExportButtons
                                input="inspections"
                                query={{
                                    unit_id: filters.unit_id,
                                    month: filters.month,
                                    year: filters.year,
                                    form_code: filters.form_code,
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
                    {options.form_codes.length > 0 && (
                        <OperasiSelect
                            label="Form"
                            value={filters.form_code}
                            onChange={(value) => visit({ form_code: value })}
                            options={options.form_codes.map((code) => ({
                                value: code,
                                label: formCodeLabel(code),
                            }))}
                        />
                    )}
                </div>

                <div className="grid gap-3 rounded-md border border-border bg-card p-3 md:grid-cols-4">
                    <label className="flex flex-col gap-1 text-[13px]">
                        <span className="text-muted-foreground">
                            Tanggal Inspeksi
                        </span>
                        <Input
                            type="date"
                            value={header.inspection_date ?? ''}
                            onChange={(e) =>
                                setHeaderField(
                                    'inspection_date',
                                    e.target.value,
                                )
                            }
                            disabled={!can_write}
                        />
                    </label>
                    <label className="flex flex-col gap-1 text-[13px]">
                        <span className="text-muted-foreground">
                            Tim Inspeksi
                        </span>
                        <Input
                            value={header.inspector_team ?? ''}
                            onChange={(e) =>
                                setHeaderField('inspector_team', e.target.value)
                            }
                            disabled={!can_write}
                        />
                    </label>
                    <label className="flex flex-col gap-1 text-[13px]">
                        <span className="text-muted-foreground">Ketua Tim</span>
                        <Input
                            value={header.ketua_tim ?? ''}
                            onChange={(e) =>
                                setHeaderField('ketua_tim', e.target.value)
                            }
                            disabled={!can_write}
                        />
                    </label>
                    <label className="flex flex-col gap-1 text-[13px]">
                        <span className="text-muted-foreground">
                            Keterangan
                        </span>
                        <Input
                            value={header.keterangan ?? ''}
                            onChange={(e) =>
                                setHeaderField('keterangan', e.target.value)
                            }
                            disabled={!can_write}
                        />
                    </label>
                </div>

                <K3InputSheet<GridRow>
                    columns={columns}
                    rows={rows}
                    rowKey={(row) => row._key}
                    canWrite={can_write}
                    onCellChange={setCell}
                    onRemove={removeRow}
                    onAdd={addRow}
                    addLabel="Tambah Item"
                    empty="Belum ada item checklist pada form ini. Tekan Tambah Item untuk mengisi."
                />
            </div>
        </>
    );
}

InspectionInput.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Laporan Project K3', href: k3Input.index() },
        { title: 'Inspeksi K3', href: inspection.index() },
    ],
};
