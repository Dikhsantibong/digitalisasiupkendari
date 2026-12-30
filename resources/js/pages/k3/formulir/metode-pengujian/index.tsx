import { Head, router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import { toast } from 'sonner';
import {
    CompactSelect,
    FormulirDocumentLayout,
    MetaField,
    savedDocumentDraft,
    useFormulirDocument,
} from '@/components/k3/formulir-document';
import type { FormulirDocumentProps } from '@/components/k3/formulir-document';
import {
    FormulirNotes,
    FormulirPeriodFilters,
} from '@/components/k3/formulir-sheet';
import { choiceTone, FormulirTools } from '@/components/k3/formulir-tools';
import { ChoiceChips } from '@/components/mobile/choice-chips';
import { MobileRowEditor } from '@/components/mobile/row-editor';
import { OPERASI_MONTHS } from '@/components/operasi/filter-select';
import { AutoWrapCellInput } from '@/components/ui/auto-wrap-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useInputDraft } from '@/hooks/use-input-draft';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { confirmLeaveDraft, confirmReset } from '@/lib/confirm-dialog';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import formulir from '@/routes/k3/formulir';
import metodePengujianRoutes from '@/routes/k3/formulir/metode-pengujian';
import type { IdName } from '@/types';

export type ServerRow = {
    id: number | null;
    no_urut: string | null;
    nama_peralatan: string;
    no_pengesahan: string | null;
    nama_kategori_alat: string | null;
    uji_visual: string | null;
    uji_fungsi: string | null;
    uji_beban: string | null;
    uji_hydro: string | null;
    ndt: string | null;
    uji_ultrasonic_thickness: string | null;
    uji_ketahanan: string | null;
    sertifikasi_terakhir: string | null;
    sertifikasi_ulang: string | null;
    keterangan: string | null;
    sort_order?: number;
};

type Row = ServerRow & { _key: number };

type HistoryItem = {
    year: number;
    month: number;
    items: number;
    updated_at: string | null;
};

type Props = FormulirDocumentProps & {
    unit: { id: number; name: string; service_unit_name: string | null };
    filters: { unit_id: number; month: number; year: number };
    options: {
        units: IdName[];
        years: number[];
        answers: string[];
    };
    rows: ServerRow[];
    meta: {
        catatan?: string | null;
    };
    has_saved: boolean;
    history: HistoryItem[];
    can_write: boolean;
};

const DEFAULT_METODE_OPTIONS = ['-', 'Memenuhi', 'Tidak Memenuhi', 'N/A'];

const TEST_FIELDS = [
    { field: 'uji_visual', label: 'Uji Visual' },
    { field: 'uji_fungsi', label: 'Uji Fungsi' },
    { field: 'uji_beban', label: 'Uji Beban' },
    { field: 'uji_hydro', label: 'Uji Hydro' },
    { field: 'ndt', label: 'NDT' },
    { field: 'uji_ultrasonic_thickness', label: 'Uji Ultrasonic Thickness' },
    { field: 'uji_ketahanan', label: 'Uji Ketahanan' },
] as const satisfies readonly { field: keyof ServerRow; label: string }[];

/** Text colour of a test result, on the sheet and in the legend. */
const TONES: Record<string, string> = {
    Memenuhi: 'text-emerald-800 dark:text-emerald-300',
    'Tidak Memenuhi': 'text-rose-800 dark:text-rose-300',
    'N/A': 'text-amber-800 dark:text-amber-300',
};

const withKeys = (rows: ServerRow[]): Row[] =>
    rows.map((row, index) => ({ ...row, _key: index + 1 }));

export default function MetodePengujianPeralatanPage(props: Props) {
    const {
        unit,
        filters,
        options,
        rows: initialRows,
        meta,
        has_saved,
        history,
        can_write,
    } = props;

    const [keyCounter, setKeyCounter] = useState<number>(
        () => initialRows.length + 10,
    );
    const [rows, setRows] = useState<Row[]>(() => withKeys(initialRows));
    const [catatan, setCatatan] = useState<string>(() => meta.catatan ?? '');
    const [dirty, setDirty] = useState<boolean>(false);
    const [saving, setSaving] = useState<boolean>(false);
    const compact = useCompactLayout();
    const doc = useFormulirDocument(props, () => setDirty(true));

    // Unsaved input stays a draft on this device, like the other input pages.
    const saved = useMemo(
        () => ({
            rows: withKeys(initialRows),
            catatan: meta.catatan ?? '',
            document: savedDocumentDraft(props),
        }),
        [props, initialRows, meta.catatan],
    );
    const showRows = (next: Row[]) => {
        setRows(next);
        setKeyCounter(Math.max(0, ...next.map((row) => row._key)) + 10);
    };
    const draft = useInputDraft({
        key: `k3-formulir:metode-pengujian:${filters.unit_id}:${filters.year}-${filters.month}`,
        value: { rows, catatan, document: doc.draft },
        pristine: saved,
        onRestore: (value) => {
            showRows(value.rows);
            setCatatan(value.catatan);
            doc.restore(value.document);
            setDirty(value !== saved);
        },
        enabled: can_write,
        dirty,
    });

    const monthName =
        OPERASI_MONTHS[filters.month - 1] ?? `Bulan ${filters.month}`;
    const testingOptions = options.answers?.length
        ? options.answers
        : DEFAULT_METODE_OPTIONS;

    const visit = async (patch: Partial<Props['filters']>) => {
        if (dirty && !(await confirmLeaveDraft())) {
            return;
        }

        router.get(
            metodePengujianRoutes.index().url,
            { ...filters, ...patch },
            { preserveState: false, preserveScroll: true },
        );
    };

    const goBack = async () => {
        if (dirty && !(await confirmLeaveDraft())) {
            return;
        }

        router.get(formulir.index().url, filters);
    };

    const updateRow = <K extends keyof ServerRow>(
        key: number,
        field: K,
        val: ServerRow[K],
    ) => {
        setRows((prev) =>
            prev.map((r) => (r._key === key ? { ...r, [field]: val } : r)),
        );
        setDirty(true);
    };

    const addRow = () => {
        const nextKey = keyCounter + 1;
        setKeyCounter(nextKey);
        const newRow: Row = {
            id: null,
            _key: nextKey,
            no_urut: String(rows.length + 1),
            nama_peralatan: '',
            no_pengesahan: '-',
            nama_kategori_alat: '-',
            uji_visual: '-',
            uji_fungsi: '-',
            uji_beban: '-',
            uji_hydro: '-',
            ndt: '-',
            uji_ultrasonic_thickness: '-',
            uji_ketahanan: '-',
            sertifikasi_terakhir: '-',
            sertifikasi_ulang: '-',
            keterangan: '',
            sort_order: rows.length,
        };
        setRows((prev) => [...prev, newRow]);
        setDirty(true);
        toast.info('Baris peralatan baru ditambahkan.');
    };

    const deleteRow = (key: number) => {
        if (rows.length <= 1) {
            toast.error('Minimal harus ada satu baris data.');

            return;
        }

        setRows((prev) => {
            const filtered = prev.filter((r) => r._key !== key);

            return filtered.map((r, idx) => ({
                ...r,
                no_urut: String(idx + 1),
            }));
        });
        setDirty(true);
        toast.success('Baris berhasil dihapus.');
    };

    const resetChanges = async () => {
        if (await confirmReset()) {
            draft.discard();
            toast.info('Perubahan dibatalkan.');
        }
    };

    const save = (onSuccess?: () => void) => {
        if (!can_write) {
            return;
        }

        setSaving(true);

        router.post(
            metodePengujianRoutes.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                rows: rows.map((r, idx) => ({
                    no_urut: r.no_urut || String(idx + 1),
                    nama_peralatan:
                        r.nama_peralatan.trim() || `Peralatan ${idx + 1}`,
                    no_pengesahan: r.no_pengesahan || '-',
                    nama_kategori_alat: r.nama_kategori_alat || '-',
                    uji_visual: r.uji_visual || '-',
                    uji_fungsi: r.uji_fungsi || '-',
                    uji_beban: r.uji_beban || '-',
                    uji_hydro: r.uji_hydro || '-',
                    ndt: r.ndt || '-',
                    uji_ultrasonic_thickness: r.uji_ultrasonic_thickness || '-',
                    uji_ketahanan: r.uji_ketahanan || '-',
                    sertifikasi_terakhir: r.sertifikasi_terakhir || '-',
                    sertifikasi_ulang: r.sertifikasi_ulang || '-',
                    keterangan: r.keterangan || null,
                    sort_order: idx,
                })),
                meta: {
                    catatan: catatan.trim(),
                },
                ...doc.payload(),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setDirty(false);
                    draft.clear();
                    doc.refreshPreview();
                    onSuccess?.();
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    const updateCatatan = (value: string) => {
        setCatatan(value);
        setDirty(true);
    };

    const results = useMemo(() => {
        const values = rows.flatMap((r) =>
            TEST_FIELDS.map(({ field }) => r[field]),
        );

        return ['Memenuhi', 'Tidak Memenuhi', 'N/A'].map((answer) => ({
            answer,
            total: values.filter((value) => value === answer).length,
        }));
    }, [rows]);

    const previous = has_saved
        ? undefined
        : history.find(
              (item) =>
                  item.year * 100 + item.month <
                  filters.year * 100 + filters.month,
          );

    return (
        <>
            <Head
                title={`Formulir Metode Pengujian Peralatan - ${unit.name}`}
            />

            <FormulirDocumentLayout
                title="Formulir Metode Pengujian Peralatan"
                unitName={unit.name}
                periodLabel={`${monthName} ${filters.year}`}
                backHref={formulir.index({ query: filters })}
                hasSaved={has_saved}
                canWrite={can_write}
                dirty={dirty}
                saving={saving}
                doc={doc}
                documentProps={props}
                draft={draft}
                tools={
                    <FormulirTools<{ rows: ServerRow[] }>
                        filters={filters}
                        copyFrom={
                            previous
                                ? `${OPERASI_MONTHS[previous.month - 1]} ${previous.year}`
                                : null
                        }
                        dirty={dirty}
                        onCopy={(copy) => {
                            showRows(withKeys(copy.rows));
                            setDirty(true);
                        }}
                    />
                }
                onSave={save}
                onReset={resetChanges}
                onBack={goBack}
                history={history.map((item) => ({
                    key: `${item.year}-${item.month}`,
                    label: `${OPERASI_MONTHS[item.month - 1]} ${item.year}`,
                    description: `${item.items} peralatan • diperbarui ${item.updated_at ?? '-'}`,
                    onOpen: () => visit({ month: item.month, year: item.year }),
                }))}
                periodControls={
                    !compact ? (
                        <FormulirPeriodFilters
                            filters={filters}
                            units={options.units}
                            years={options.years}
                            onChange={visit}
                        />
                    ) : (
                        <>
                            <MetaField label="Unit Pembangkit">
                                <CompactSelect
                                    value={String(filters.unit_id)}
                                    onChange={(v) =>
                                        visit({ unit_id: Number(v) })
                                    }
                                    options={options.units.map((u) => ({
                                        value: String(u.id),
                                        label: u.name,
                                    }))}
                                    disabled={options.units.length <= 1}
                                />
                            </MetaField>
                            <div className="grid grid-cols-2 gap-2">
                                <MetaField label="Bulan">
                                    <CompactSelect
                                        value={String(filters.month)}
                                        onChange={(v) =>
                                            visit({ month: Number(v) })
                                        }
                                        options={OPERASI_MONTHS.map(
                                            (label, index) => ({
                                                value: String(index + 1),
                                                label,
                                            }),
                                        )}
                                    />
                                </MetaField>
                                <MetaField label="Tahun">
                                    <CompactSelect
                                        value={String(filters.year)}
                                        onChange={(v) =>
                                            visit({ year: Number(v) })
                                        }
                                        options={options.years.map((y) => ({
                                            value: String(y),
                                            label: String(y),
                                        }))}
                                    />
                                </MetaField>
                            </div>
                        </>
                    )
                }
            >
                {compact ? (
                    <div className="flex flex-col gap-3">
                        <MobileRowEditor<Row>
                            rows={rows}
                            rowKey={(r) => r._key}
                            title={(r) =>
                                r.nama_peralatan || `Peralatan #${r.no_urut}`
                            }
                            subtitle={(r) =>
                                `${r.nama_kategori_alat || '-'} · Visual ${r.uji_visual || '-'} · Fungsi ${r.uji_fungsi || '-'}`
                            }
                            canWrite={can_write}
                            removeLabel="Hapus peralatan"
                            fields={[
                                {
                                    key: 'nama_peralatan',
                                    label: 'Nama Peralatan',
                                    placeholder: 'Mis. Crane',
                                    span: 2,
                                },
                                {
                                    key: 'no_pengesahan',
                                    label: 'No. Pengesahan',
                                    span: 1,
                                },
                                {
                                    key: 'nama_kategori_alat',
                                    label: 'Nama Kategori Alat',
                                    span: 1,
                                },
                                ...TEST_FIELDS.map(({ field, label }, i) => ({
                                    key: field,
                                    label,
                                    type: 'custom' as const,
                                    // One tap per answer; a second tap empties it.
                                    render: (
                                        row: Row,
                                        set: (value: string) => void,
                                        disabled: boolean,
                                    ) => (
                                        <TestChoices
                                            value={row[field] || '-'}
                                            options={testingOptions}
                                            onChange={set}
                                            disabled={disabled}
                                        />
                                    ),
                                    span: 2 as const,
                                    group:
                                        i === 0
                                            ? 'Metode Pemeriksaan'
                                            : undefined,
                                })),
                                {
                                    key: 'sertifikasi_terakhir',
                                    label: 'Sertifikasi Terakhir',
                                    span: 1,
                                    group: 'Sertifikasi',
                                },
                                {
                                    key: 'sertifikasi_ulang',
                                    label: 'Sertifikasi Ulang',
                                    span: 1,
                                },
                                {
                                    key: 'keterangan',
                                    label: 'Keterangan',
                                    type: 'textarea',
                                    span: 2,
                                },
                            ]}
                            onChange={(idx, key, value) =>
                                updateRow(
                                    rows[idx]._key,
                                    key as keyof ServerRow,
                                    String(value ?? ''),
                                )
                            }
                            onRemove={(idx) => deleteRow(rows[idx]._key)}
                        />
                        {can_write && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={addRow}
                                className="h-9 w-full justify-center gap-1.5 border-dashed text-xs"
                            >
                                <Plus className="size-4" />
                                Tambah Peralatan
                            </Button>
                        )}
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="excel-sheet w-full min-w-[1360px] text-xs">
                            <thead className="[&_th]:p-1.5 [&_th]:text-center [&_th]:leading-tight">
                                <tr>
                                    <th rowSpan={2} className="w-10">
                                        No.
                                    </th>
                                    <th rowSpan={2} className="min-w-[140px]">
                                        Nama Peralatan
                                    </th>
                                    <th rowSpan={2} className="min-w-[185px]">
                                        No. Pengesahan
                                    </th>
                                    <th rowSpan={2} className="min-w-[130px]">
                                        Nama Kategori Alat
                                    </th>
                                    <th colSpan={TEST_FIELDS.length}>
                                        Metode Pemeriksaan
                                    </th>
                                    <th colSpan={2}>Sertifikasi</th>
                                    <th rowSpan={2} className="min-w-[150px]">
                                        Keterangan
                                    </th>
                                    {can_write && (
                                        <th rowSpan={2} className="w-12">
                                            Aksi
                                        </th>
                                    )}
                                </tr>
                                <tr>
                                    {TEST_FIELDS.map(({ field, label }) => (
                                        <th
                                            key={field}
                                            className="min-w-[88px]"
                                        >
                                            {label}
                                        </th>
                                    ))}
                                    <th className="min-w-[90px]">Terakhir</th>
                                    <th className="min-w-[90px]">Ulang</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row, idx) => (
                                    <tr
                                        key={row._key}
                                        className="[&>td]:p-1 [&>td]:align-middle"
                                    >
                                        <td className="text-center text-muted-foreground">
                                            {can_write ? (
                                                <Input
                                                    value={
                                                        row.no_urut ??
                                                        String(idx + 1)
                                                    }
                                                    onChange={(e) =>
                                                        updateRow(
                                                            row._key,
                                                            'no_urut',
                                                            e.target.value,
                                                        )
                                                    }
                                                    className="h-7 w-10 px-1 text-center text-xs md:text-xs"
                                                />
                                            ) : (
                                                (row.no_urut ?? idx + 1)
                                            )}
                                        </td>
                                        <td>
                                            <CellText
                                                value={row.nama_peralatan}
                                                onChange={(v) =>
                                                    updateRow(
                                                        row._key,
                                                        'nama_peralatan',
                                                        v,
                                                    )
                                                }
                                                placeholder="Nama peralatan..."
                                                canWrite={can_write}
                                                className="font-medium"
                                            />
                                        </td>
                                        <td>
                                            <CellText
                                                value={row.no_pengesahan ?? '-'}
                                                onChange={(v) =>
                                                    updateRow(
                                                        row._key,
                                                        'no_pengesahan',
                                                        v,
                                                    )
                                                }
                                                placeholder="No. pengesahan..."
                                                canWrite={can_write}
                                            />
                                        </td>
                                        <td>
                                            <CellText
                                                value={
                                                    row.nama_kategori_alat ??
                                                    '-'
                                                }
                                                onChange={(v) =>
                                                    updateRow(
                                                        row._key,
                                                        'nama_kategori_alat',
                                                        v,
                                                    )
                                                }
                                                placeholder="Kategori alat..."
                                                canWrite={can_write}
                                            />
                                        </td>
                                        {TEST_FIELDS.map(({ field }) => (
                                            <td key={field}>
                                                <MetodeCellSelect
                                                    value={row[field]}
                                                    onChange={(val) =>
                                                        updateRow(
                                                            row._key,
                                                            field,
                                                            val,
                                                        )
                                                    }
                                                    options={testingOptions}
                                                    disabled={!can_write}
                                                />
                                            </td>
                                        ))}
                                        <td>
                                            <CellText
                                                value={
                                                    row.sertifikasi_terakhir ??
                                                    '-'
                                                }
                                                onChange={(v) =>
                                                    updateRow(
                                                        row._key,
                                                        'sertifikasi_terakhir',
                                                        v,
                                                    )
                                                }
                                                placeholder="-"
                                                canWrite={can_write}
                                                className="text-center"
                                            />
                                        </td>
                                        <td>
                                            <CellText
                                                value={
                                                    row.sertifikasi_ulang ?? '-'
                                                }
                                                onChange={(v) =>
                                                    updateRow(
                                                        row._key,
                                                        'sertifikasi_ulang',
                                                        v,
                                                    )
                                                }
                                                placeholder="-"
                                                canWrite={can_write}
                                                className="text-center"
                                            />
                                        </td>
                                        <td>
                                            <CellText
                                                value={row.keterangan ?? ''}
                                                onChange={(v) =>
                                                    updateRow(
                                                        row._key,
                                                        'keterangan',
                                                        v,
                                                    )
                                                }
                                                placeholder="Catatan / keterangan..."
                                                canWrite={can_write}
                                            />
                                        </td>
                                        {can_write && (
                                            <td className="text-center">
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    onClick={() =>
                                                        deleteRow(row._key)
                                                    }
                                                    className="size-7 text-muted-foreground hover:text-destructive"
                                                    title="Hapus baris"
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </Button>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {!compact && (
                    <div className="-mt-2 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-muted-foreground">
                        {can_write && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={addRow}
                                className="gap-1.5 text-primary"
                            >
                                <Plus className="size-4" />
                                Tambah Peralatan
                            </Button>
                        )}
                        {results.map(({ answer, total }) => (
                            <span key={answer}>
                                <span
                                    className={cn('font-medium', TONES[answer])}
                                >
                                    {answer}
                                </span>{' '}
                                {total}
                            </span>
                        ))}
                        <span>- = tidak diuji</span>
                    </div>
                )}

                {compact ? (
                    <div className="space-y-1.5 text-xs">
                        <Label htmlFor="catatan" className="font-semibold">
                            Catatan Tambahan &amp; Rekomendasi:
                        </Label>
                        {can_write ? (
                            <Textarea
                                id="catatan"
                                value={catatan}
                                onChange={(e) => updateCatatan(e.target.value)}
                                placeholder="Tuliskan catatan khusus atau rekomendasi pemeliharaan/sertifikasi ulang..."
                                rows={3}
                                className="text-xs"
                            />
                        ) : (
                            <p className="text-muted-foreground italic">
                                {catatan || 'Tidak ada catatan tambahan.'}
                            </p>
                        )}
                    </div>
                ) : (
                    <FormulirNotes
                        label="Catatan Tambahan & Rekomendasi"
                        value={catatan}
                        onChange={updateCatatan}
                        canWrite={can_write}
                        placeholder="Tuliskan catatan khusus atau rekomendasi pemeliharaan/sertifikasi ulang..."
                    />
                )}
            </FormulirDocumentLayout>
        </>
    );
}

function CellText({
    value,
    onChange,
    placeholder,
    canWrite,
    className = '',
}: {
    value: string;
    onChange: (value: string) => void;
    placeholder: string;
    canWrite: boolean;
    className?: string;
}) {
    if (!canWrite) {
        return <div className={className}>{value || '-'}</div>;
    }

    return (
        <AutoWrapCellInput
            value={value}
            onChange={onChange}
            placeholder={placeholder}
            className={className}
        />
    );
}

/** The answers of one test on the phone, on one line. */
function TestChoices({
    value,
    options,
    onChange,
    disabled,
}: {
    value: string;
    options: string[];
    onChange: (value: string) => void;
    disabled: boolean;
}) {
    const choices = [...new Set([...options, value])].filter(
        (option) => option !== '-',
    );

    return (
        <ChoiceChips
            options={choices}
            labels={{ 'Tidak Memenuhi': 'Tidak' }}
            columns={choices.length}
            value={value}
            onChange={(choice) => onChange(choice || '-')}
            disabled={disabled}
            tone={(option) =>
                choiceTone(option === 'Tidak Memenuhi', option === 'N/A')
            }
        />
    );
}

function MetodeCellSelect({
    value,
    onChange,
    options,
    disabled = false,
}: {
    value: string | null | undefined;
    onChange: (val: string) => void;
    options: string[];
    disabled?: boolean;
}) {
    const val = value && value.trim() !== '' ? value : '-';
    const choices = options.includes(val) ? options : [val, ...options];

    return (
        // `form` keeps a hidden <select> in the cell for a block pasted from Excel (see RecordCell).
        <Select
            value={val}
            onValueChange={onChange}
            disabled={disabled}
            form="isi-formulir"
        >
            <SelectTrigger
                size="sm"
                className={cn(
                    'h-7 w-full justify-center gap-1 px-1 text-center text-xs font-medium disabled:opacity-60',
                    TONES[val] ?? 'text-muted-foreground',
                )}
            >
                <SelectValue placeholder="-" />
            </SelectTrigger>
            <SelectContent>
                {choices.map((opt) => (
                    <SelectItem key={opt} value={opt} className="text-xs">
                        {opt}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

MetodePengujianPeralatanPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Formulir Laporan Project K3', href: formulir.index() },
        {
            title: 'Formulir Metode Pengujian Peralatan',
            href: metodePengujianRoutes.index(),
        },
    ],
};
