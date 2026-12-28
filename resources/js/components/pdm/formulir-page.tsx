import { Head, router } from '@inertiajs/react';
import {
    ArrowLeft,
    FileDown,
    History,
    Plus,
    RotateCcw,
    Save,
    Trash2,
} from 'lucide-react';
import { Fragment, useState } from 'react';
import type { ReactNode } from 'react';
import { ExportActions } from '@/components/export-actions';
import {
    EntryBadge,
    formScreenOpen,
    MobileEntryCard,
    MobileEntryList,
    MobileFrame,
} from '@/components/mobile/entry-flow';
import { MobileRowEditor } from '@/components/mobile/row-editor';
import type { RowField } from '@/components/mobile/row-editor';
import { OperasiSelect } from '@/components/operasi/filter-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useCompactLayout, useInMobileShell } from '@/hooks/use-mobile-module';
import {
    confirmAction,
    confirmDiscard,
    confirmReset,
} from '@/lib/confirm-dialog';
import { showValidationErrors } from '@/lib/form-errors';
import { cn } from '@/lib/utils';
import formulirPemeliharaan from '@/routes/har/formulir-pemeliharaan';
import pdmFormulir from '@/routes/pdm/formulir';
import type { IdName } from '@/types';

export type FormRow = Record<string, string | number | null>;

export type FormValues = Record<string, unknown>;

export type FormulirField = {
    key: string;
    label: string;
    type?: 'text' | 'number' | 'textarea' | 'select';
    options?: readonly string[];
    optionLabels?: Record<string, string>;
    placeholder?: string;
    /** Grid / table width hint. */
    wide?: boolean;
};

export type FormulirTable = {
    /** JSON column of the rows (checklist_items, measurements, items …). */
    key: string;
    title: string;
    description?: string;
    /** Header & value of the first (fixed) column, e.g. "Silinder" / the cylinder number. */
    rowHeader: string;
    rowLabel: (row: FormRow, index: number) => string;
    columns: FormulirField[];
    /** The rows follow `cylinders_count`: one per cylinder, numbered in `numberKey`. */
    cylinders?: { numberKey: string; blank: FormRow };
    /** Rows can be added / removed by the user. */
    addable?: { label: string; blank: (rows: FormRow[]) => FormRow };
};

export type PdmFormulirProps = {
    unit: IdName;
    units: IdName[];
    machines: IdName[];
    filters: { unit_id: number; machine_id: number | null; test_date: string };
    form: FormValues;
    document: {
        title: string;
        number: string;
        revision: string;
        effective_date: string;
    };
    signatories: { title: string; name: string }[];
    has_saved: boolean;
    history: { id: number; test_date: string; updated_at: string | null }[];
    pdf_url: string;
    can_write: boolean;
};

/** The engine identity block shared by most formulir. */
export const MACHINE_FIELDS: FormulirField[] = [
    { key: 'brand', label: 'Merk' },
    { key: 'model_type', label: 'Type' },
    { key: 'serial_number', label: 'No. Seri' },
    { key: 'machine_number', label: 'No. Mesin' },
    { key: 'installed_power', label: 'Daya Terpasang (kW)' },
    { key: 'capable_power', label: 'Daya Mampu (kW)' },
    { key: 'rpm', label: 'RPM' },
];

/** ✓ / X checklist cell (the PDF prints ✓ for "v"). */
export const CHECK_FIELD = {
    type: 'select',
    options: ['v', 'X', '-'],
    optionLabels: { v: '✓ Baik', X: '✗ Tidak', '-': '— N/A' },
} as const;

/** Baik / Tidak condition cell. */
export const CONDITION_FIELD = {
    type: 'select',
    options: ['baik', 'tidak'],
    optionLabels: { baik: 'Baik', tidak: 'Tidak Baik' },
} as const;

const TONE: Record<string, string> = {
    v: 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300',
    baik: 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300',
    X: 'border-rose-300 bg-rose-50 text-rose-800 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300',
    tidak: 'border-rose-300 bg-rose-50 text-rose-800 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300',
};

/** Excel-style sheet: black grid, yellow headers, cells typed into directly. */
const xlTh =
    'border border-black bg-yellow-200 px-1.5 py-1.5 text-center text-[11px] font-bold text-black uppercase dark:border-white dark:bg-yellow-800 dark:text-yellow-50';
const xlTd = 'h-8 border border-black p-0 dark:border-white/60';
const xlCell =
    'h-8 w-full rounded-none border-0 bg-transparent px-1.5 text-xs shadow-none outline-none focus:bg-yellow-50 focus-visible:border-0 focus-visible:ring-0 disabled:opacity-100 dark:bg-transparent dark:focus:bg-yellow-950/40';

const CHIP_TONE: Record<string, string> = {
    v: 'border-emerald-600 bg-emerald-600 text-white',
    baik: 'border-emerald-600 bg-emerald-600 text-white',
    X: 'border-rose-600 bg-rose-600 text-white',
    tidak: 'border-rose-600 bg-rose-600 text-white',
};

const formatDate = (iso: string): string => {
    const date = new Date(`${iso}T00:00:00`);

    return Number.isNaN(date.getTime())
        ? iso
        : date.toLocaleDateString('id-ID', {
              day: 'numeric',
              month: 'short',
              year: 'numeric',
          });
};

/**
 * An Akses 2 — Pengusahaan HAR technical formulir (Prelube Test, Clearance
 * Valve, Tegangan Baterai …): pick unit, machine and test date, fill the
 * engine data, the measurement tables and the notes, then Simpan. The kop is
 * static and the signatories come from the unit's jabatan holders; the PDF is
 * rendered by the server from the saved data. On a phone the tables become
 * row cards with the actions pinned to the bottom.
 */
export function PdmFormulirPage({
    props,
    description,
    indexUrl,
    storeUrl,
    identity = MACHINE_FIELDS,
    tables,
    notes = [],
    extra,
    extraPayload,
}: {
    props: PdmFormulirProps;
    description: string;
    indexUrl: string;
    storeUrl: string;
    identity?: FormulirField[];
    tables: FormulirTable[];
    notes?: FormulirField[];
    /** Extra section under the notes (e.g. a photo). */
    extra?: (state: { canWrite: boolean; markDirty: () => void }) => ReactNode;
    /** Extra values posted with the form (e.g. a photo file); a File switches to multipart. */
    extraPayload?: () => Record<string, unknown>;
}) {
    const {
        unit,
        units,
        machines,
        filters,
        document,
        signatories,
        has_saved,
        history,
        pdf_url,
        can_write,
    } = props;
    const compact = useCompactLayout();
    const inShell = useInMobileShell();
    // Phone (user, 2026-11-27): the saved formulir as cards; a record opens on its own screen (?form=1).
    const formOpen = compact && formScreenOpen();
    const [form, setForm] = useState<FormValues>(props.form);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);

    // A new record (unit / machine / date) replaces the form.
    const signature = `${filters.unit_id}-${filters.machine_id}-${filters.test_date}-${has_saved}`;
    const [lastSignature, setLastSignature] = useState(signature);

    if (signature !== lastSignature) {
        setLastSignature(signature);
        setForm(props.form);
        setDirty(false);
    }

    // Formulir Pemeliharaan (/har/formulir-pemeliharaan) or Formulir PdM (user, 2026-12-11).
    const isHarFormulir = indexUrl.startsWith('/har/');
    const hubUrl = isHarFormulir
        ? formulirPemeliharaan.index().url
        : pdmFormulir.index().url;
    const hubLabel = isHarFormulir ? 'Formulir Pemeliharaan' : 'Formulir PdM';

    const machineName =
        machines.find((m) => m.id === filters.machine_id)?.name ?? '—';

    const visit = async (
        patch: Partial<PdmFormulirProps['filters']> & { form?: 1 | null },
    ) => {
        if (dirty && !(await confirmDiscard())) {
            return;
        }

        router.get(
            indexUrl,
            // The phone form screen stays open while another machine / date is picked.
            { ...filters, ...(formOpen ? { form: 1 } : {}), ...patch },
            { preserveScroll: true, replace: true },
        );
    };

    const setValue = (key: string, value: unknown) => {
        setForm((prev) => ({ ...prev, [key]: value }));
        setDirty(true);
    };

    const rowsOf = (table: FormulirTable): FormRow[] =>
        Array.isArray(form[table.key]) ? (form[table.key] as FormRow[]) : [];

    const setCell = (
        table: FormulirTable,
        index: number,
        column: string,
        value: string,
    ) =>
        setValue(
            table.key,
            rowsOf(table).map((row, i) =>
                i === index ? { ...row, [column]: value } : row,
            ),
        );

    const setCylinders = (count: number) => {
        const cylinders = Math.min(32, Math.max(1, count || 1));
        const next: FormValues = { ...form, cylinders_count: cylinders };

        tables
            .filter((table) => table.cylinders)
            .forEach((table) => {
                const { numberKey, blank } = table.cylinders!;
                const current = new Map(
                    rowsOf(table).map((row) => [Number(row[numberKey]), row]),
                );

                next[table.key] = Array.from(
                    { length: cylinders },
                    (_, i) =>
                        current.get(i + 1) ?? { ...blank, [numberKey]: i + 1 },
                );
            });

        setForm(next);
        setDirty(true);
    };

    const addRow = (table: FormulirTable) =>
        setValue(table.key, [
            ...rowsOf(table),
            table.addable!.blank(rowsOf(table)),
        ]);

    const removeRow = (table: FormulirTable, index: number) =>
        setValue(
            table.key,
            rowsOf(table).filter((_, i) => i !== index),
        );

    const clearRow = (table: FormulirTable, index: number) =>
        setValue(
            table.key,
            rowsOf(table).map((row, i) => {
                if (i !== index) {
                    return row;
                }

                const cleared = { ...row };
                table.columns.forEach((column) => {
                    cleared[column.key] = '';
                });

                return cleared;
            }),
        );

    const reset = async () => {
        if (await confirmReset()) {
            setForm(props.form);
            setDirty(false);
        }
    };

    const save = () => {
        const extraValues = extraPayload?.() ?? {};
        const hasFile = Object.values(extraValues).some(
            (value) => value instanceof File,
        );

        setSaving(true);
        router.post(
            storeUrl,
            {
                unit_id: filters.unit_id,
                machine_id: filters.machine_id,
                test_date: filters.test_date,
                ...form,
                ...extraValues,
            } as never,
            {
                preserveScroll: true,
                forceFormData: hasFile,
                onSuccess: () => {
                    setDirty(false);

                    // Phone: saved — back to the list of records.
                    if (formOpen) {
                        router.get(indexUrl, { ...filters }, { replace: true });
                    }
                },
                onError: (errors) => showValidationErrors(errors),
                onFinish: () => setSaving(false),
            },
        );
    };

    const openPdf = async () => {
        if (
            dirty &&
            !(await confirmAction({
                title: 'Tetap buka PDF?',
                description:
                    'Perubahan belum disimpan. PDF memakai data yang tersimpan.',
                confirmLabel: 'Buka PDF',
                opensTab: true,
            }))
        ) {
            return;
        }

        window.open(pdf_url, '_blank', 'noopener');
    };

    const text = (key: string): string => {
        const value = form[key];

        return value === null || value === undefined ? '' : String(value);
    };

    const actions = (
        <>
            {dirty && (
                <Button
                    variant="outline"
                    onClick={reset}
                    disabled={saving}
                    className="gap-1.5"
                >
                    <RotateCcw className="size-4" />
                    Reset
                </Button>
            )}
            {can_write && (
                <Button
                    onClick={save}
                    disabled={saving || !dirty || !filters.machine_id}
                    className="gap-1.5"
                >
                    <Save className="size-4" />
                    {saving ? 'Menyimpan…' : 'Simpan'}
                </Button>
            )}
        </>
    );

    const hasCylinders = tables.some((table) => Boolean(table.cylinders));
    // Formulir Pemeliharaan open straight on the form (user, 2026-12-23): Data Mesin is static, so only the
    // machine name shows; the values still come from Master Mesin and are saved & printed with the formulir.
    // Formulir PdM keep the editable block (user, 2026-12-08).
    const visibleIdentity = isHarFormulir ? [] : identity;
    const showIdentitySection =
        visibleIdentity.length > 0 ||
        (!isHarFormulir && compact && hasCylinders);
    const cylinderTable = isHarFormulir
        ? tables.find((table) => Boolean(table.cylinders))
        : undefined;

    if (compact && !formOpen) {
        return (
            <>
                <Head title={`${document.title} — ${unit.name}`} />
                <MobileEntryList
                    heading={document.title}
                    count={machines.length === 0 ? 0 : history.length}
                    empty={
                        machines.length === 0
                            ? 'Unit ini belum memiliki data mesin aktif. Tambahkan mesin di master data terlebih dahulu.'
                            : `Belum ada ${document.title} untuk ${machineName}. Tekan Tambah untuk mengisi.`
                    }
                    canWrite={can_write && machines.length > 0}
                    onAdd={() =>
                        visit({
                            test_date: new Date().toLocaleDateString('sv-SE'),
                            form: 1,
                        })
                    }
                    onSave={() => undefined}
                    above={
                        machines.length > 0 && (
                            <OperasiSelect
                                label="Mesin"
                                value={
                                    filters.machine_id
                                        ? String(filters.machine_id)
                                        : ''
                                }
                                onChange={(value) =>
                                    visit({ machine_id: Number(value) })
                                }
                                options={machines.map((m) => ({
                                    value: String(m.id),
                                    label: m.name,
                                }))}
                                className="w-full"
                            />
                        )
                    }
                >
                    {history.map((item) => (
                        <MobileEntryCard
                            key={item.id}
                            title={formatDate(item.test_date)}
                            subtitle={machineName}
                            badge={
                                <EntryBadge tone="done">Tersimpan</EntryBadge>
                            }
                            meta={[
                                [
                                    'Diperbarui',
                                    item.updated_at
                                        ? new Date(
                                              item.updated_at,
                                          ).toLocaleString('id-ID', {
                                              day: 'numeric',
                                              month: 'short',
                                              year: 'numeric',
                                              hour: '2-digit',
                                              minute: '2-digit',
                                          })
                                        : '',
                                ],
                            ]}
                            onClick={() =>
                                visit({ test_date: item.test_date, form: 1 })
                            }
                        />
                    ))}
                </MobileEntryList>
            </>
        );
    }

    return (
        <>
            <Head title={`${document.title} — ${unit.name}`} />

            <MobileFrame
                phone={compact}
                className={cn(
                    'flex flex-1 flex-col gap-3 p-3 md:gap-4 md:p-6',
                    compact && 'pb-28',
                )}
                screen={{
                    title: has_saved
                        ? formatDate(filters.test_date)
                        : 'Formulir baru',
                    subtitle: `${document.title} · ${machineName}`,
                    onBack: () => visit({ form: null }),
                    canWrite: can_write,
                    onSave: save,
                    saving,
                    saveDisabled: !dirty || !filters.machine_id,
                    extraAction: (
                        <Button
                            size="lg"
                            variant="outline"
                            onClick={openPdf}
                            disabled={!filters.machine_id}
                            className="gap-1.5"
                        >
                            <FileDown className="size-4" />
                            PDF
                        </Button>
                    ),
                }}
            >
                {/* Header: full header with badges & description on Desktop only; hidden in mobile shell (bar already holds title) */}
                {!compact ? (
                    <div className="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                        <div className="flex min-w-0 items-start gap-3">
                            {!inShell && (
                                <Button
                                    variant="outline"
                                    size="icon"
                                    onClick={() => router.get(hubUrl)}
                                    title={`Kembali ke ${hubLabel}`}
                                    className="shrink-0"
                                >
                                    <ArrowLeft className="size-4" />
                                </Button>
                            )}
                            <div className="min-w-0">
                                <h1 className="text-lg font-bold text-foreground md:text-xl">
                                    {document.title}
                                </h1>
                                <div className="mt-1 flex flex-wrap items-center gap-1.5">
                                    <Badge
                                        variant="outline"
                                        className="border-primary/30 bg-primary/10 text-primary"
                                    >
                                        {unit.name}
                                    </Badge>
                                    <Badge variant="outline">
                                        {machineName}
                                    </Badge>
                                    <Badge variant="outline">
                                        {formatDate(filters.test_date)}
                                    </Badge>
                                    {has_saved ? (
                                        <Badge
                                            variant="secondary"
                                            className="bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                                        >
                                            Tersimpan
                                        </Badge>
                                    ) : (
                                        <Badge
                                            variant="outline"
                                            className="border-amber-300 text-amber-700 dark:text-amber-300"
                                        >
                                            Belum disimpan
                                        </Badge>
                                    )}
                                </div>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {description}
                                </p>
                            </div>
                        </div>
                    </div>
                ) : (
                    !inShell && (
                        <div className="flex items-center gap-2">
                            <Button
                                variant="outline"
                                size="icon"
                                onClick={() => router.get(hubUrl)}
                                title="Kembali"
                                className="size-8 shrink-0"
                            >
                                <ArrowLeft className="size-4" />
                            </Button>
                            <h1 className="min-w-0 truncate text-base font-bold text-foreground">
                                {document.title}
                            </h1>
                        </div>
                    )
                )}

                {/* Filters */}
                <div
                    className={cn(
                        'rounded-lg border border-border bg-card',
                        compact
                            ? 'grid grid-cols-2 gap-2 p-2.5'
                            : 'flex flex-col gap-3 p-3 sm:flex-row sm:flex-wrap sm:items-end',
                    )}
                >
                    <OperasiSelect
                        label="Unit Pembangkit"
                        value={String(filters.unit_id)}
                        onChange={(value) =>
                            visit({ unit_id: Number(value), machine_id: null })
                        }
                        options={units.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))}
                        className="w-full sm:w-48"
                        labelClassName={compact ? 'col-span-2' : ''}
                    />
                    <OperasiSelect
                        label="Mesin"
                        value={
                            filters.machine_id ? String(filters.machine_id) : ''
                        }
                        onChange={(value) =>
                            visit({ machine_id: Number(value) })
                        }
                        options={machines.map((m) => ({
                            value: String(m.id),
                            label: m.name,
                        }))}
                        className="w-full sm:w-48"
                    />
                    <label className="flex flex-col gap-1 text-[13px]">
                        <span className="text-muted-foreground">
                            {compact ? 'Tanggal' : 'Tanggal Pemeriksaan'}
                        </span>
                        <Input
                            type="date"
                            value={filters.test_date}
                            onChange={(e) =>
                                e.target.value &&
                                visit({ test_date: e.target.value })
                            }
                            className="h-9 w-full sm:w-44"
                        />
                    </label>
                    {dirty && !compact && (
                        <div className="flex items-center gap-1.5 pb-2 text-xs font-medium text-amber-600 dark:text-amber-400">
                            <span className="size-2 animate-pulse rounded-full bg-amber-500" />
                            Ada perubahan belum disimpan
                        </div>
                    )}
                    <ExportActions
                        pdfUrl={pdf_url}
                        name={document.title}
                        dirty={dirty}
                        disabled={!filters.machine_id}
                    >
                        {actions}
                    </ExportActions>
                </div>

                {!compact && history.length > 0 && (
                    <div
                        className={cn(
                            'flex items-center gap-1.5 text-xs',
                            compact
                                ? '[scrollbar-width:none] overflow-x-auto pb-0.5 whitespace-nowrap [&::-webkit-scrollbar]:hidden'
                                : 'flex-wrap',
                        )}
                    >
                        <span className="flex shrink-0 items-center gap-1 text-muted-foreground">
                            <History className="size-3.5" />
                            Riwayat:
                        </span>
                        {history.map((item) => (
                            <button
                                key={item.id}
                                type="button"
                                onClick={() =>
                                    visit({ test_date: item.test_date })
                                }
                                className={cn(
                                    'shrink-0 rounded-md border px-2 py-1 font-medium transition hover:bg-muted',
                                    item.test_date === filters.test_date
                                        ? 'border-primary bg-primary/10 text-primary'
                                        : 'border-border bg-card text-foreground',
                                )}
                            >
                                {formatDate(item.test_date)}
                            </button>
                        ))}
                    </div>
                )}

                {machines.length === 0 ? (
                    <p className="rounded-lg border border-dashed border-border p-8 text-center text-sm text-muted-foreground">
                        Unit ini belum memiliki data mesin aktif. Tambahkan
                        mesin di master data terlebih dahulu.
                    </p>
                ) : (
                    <div className="flex flex-col gap-4 rounded-lg border border-border bg-card p-3 md:p-4">
                        {/* Static kop (Desktop only; omitted on mobile to maximize working area) */}
                        {!compact && (
                            <div className="grid grid-cols-1 gap-2 rounded-md border border-border p-3 sm:grid-cols-[auto_1fr_auto] sm:items-center">
                                <img
                                    src="/logo/sidebar-logo.png"
                                    alt="PLN Nusantara Power"
                                    className="hidden max-h-10 object-contain sm:block"
                                    onError={(e) => {
                                        (
                                            e.target as HTMLElement
                                        ).style.display = 'none';
                                    }}
                                />
                                <div className="text-center">
                                    <div className="text-[11px] font-bold tracking-wide text-muted-foreground uppercase">
                                        PT PLN Nusantara Power · {unit.name}
                                    </div>
                                    <div className="text-sm font-extrabold text-foreground uppercase">
                                        {document.title}
                                    </div>
                                </div>
                                <dl className="grid grid-cols-[auto_1fr] gap-x-2 text-[11px] text-muted-foreground">
                                    <dt>No. Dokumen</dt>
                                    <dd className="font-mono text-foreground">
                                        {document.number || '—'}
                                    </dd>
                                    <dt>Revisi</dt>
                                    <dd className="font-mono text-foreground">
                                        {document.revision || '—'}
                                    </dd>
                                    <dt>Berlaku</dt>
                                    <dd className="text-foreground">
                                        {document.effective_date || '—'}
                                    </dd>
                                </dl>
                            </div>
                        )}

                        {/* Identity (Data Mesin): sheet on desktop, fields on a phone — always editable, saved per formulir */}
                        {showIdentitySection && (
                            <Section
                                title="Data Mesin"
                                description={
                                    identity.length > 0
                                        ? 'Terisi otomatis dari Master Mesin dan dapat diubah. Perubahan hanya tersimpan di formulir ini, tidak mengubah Master Mesin (kosongkan untuk kembali ke nilai master).'
                                        : undefined
                                }
                            >
                                {!compact ? (
                                    <SheetFields
                                        fields={[
                                            ...identity.map((field) => ({
                                                field,
                                                cell: (
                                                    <CellInput
                                                        field={field}
                                                        value={text(field.key)}
                                                        onChange={(v) =>
                                                            setValue(
                                                                field.key,
                                                                v,
                                                            )
                                                        }
                                                        canWrite={can_write}
                                                        sheet
                                                    />
                                                ),
                                            })),
                                            ...(hasCylinders
                                                ? [
                                                      {
                                                          field: {
                                                              key: 'cylinders_count',
                                                              label: 'Jumlah Silinder',
                                                          },
                                                          cell: (
                                                              <Input
                                                                  type="number"
                                                                  inputMode="numeric"
                                                                  min={1}
                                                                  max={32}
                                                                  value={text(
                                                                      'cylinders_count',
                                                                  )}
                                                                  onChange={(
                                                                      e,
                                                                  ) =>
                                                                      setCylinders(
                                                                          Number(
                                                                              e
                                                                                  .target
                                                                                  .value,
                                                                          ),
                                                                      )
                                                                  }
                                                                  disabled={
                                                                      !can_write
                                                                  }
                                                                  aria-label="Jumlah Silinder"
                                                                  className={cn(
                                                                      xlCell,
                                                                      'text-center',
                                                                  )}
                                                              />
                                                          ),
                                                      },
                                                  ]
                                                : []),
                                        ]}
                                        perRow={2}
                                    />
                                ) : (
                                    <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                        {visibleIdentity.map((field) => (
                                            <FieldInput
                                                key={field.key}
                                                field={field}
                                                value={text(field.key)}
                                                onChange={(v) =>
                                                    setValue(field.key, v)
                                                }
                                                canWrite={can_write}
                                            />
                                        ))}
                                        {hasCylinders && (
                                            <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                                                Jumlah Silinder
                                                <Input
                                                    type="number"
                                                    inputMode="numeric"
                                                    min={1}
                                                    max={32}
                                                    value={text(
                                                        'cylinders_count',
                                                    )}
                                                    onChange={(e) =>
                                                        setCylinders(
                                                            Number(
                                                                e.target.value,
                                                            ),
                                                        )
                                                    }
                                                    disabled={!can_write}
                                                    className="h-9 text-sm"
                                                />
                                            </label>
                                        )}
                                    </div>
                                )}
                            </Section>
                        )}

                        {/* Tables */}
                        {tables.map((table) => (
                            <Section
                                key={table.key}
                                title={table.title}
                                description={
                                    compact ? undefined : table.description
                                }
                                action={
                                    table === cylinderTable && (
                                        <label className="flex shrink-0 items-center gap-2 text-xs text-muted-foreground">
                                            Jumlah Silinder
                                            <Input
                                                type="number"
                                                inputMode="numeric"
                                                min={1}
                                                max={32}
                                                value={text('cylinders_count')}
                                                onChange={(e) =>
                                                    setCylinders(
                                                        Number(e.target.value),
                                                    )
                                                }
                                                disabled={!can_write}
                                                className="h-8 w-16 text-center text-sm"
                                            />
                                        </label>
                                    )
                                }
                            >
                                {compact ? (
                                    <MobileRowEditor<FormRow>
                                        rows={rowsOf(table)}
                                        fields={[
                                            ...(table.rowHeader !== 'No'
                                                ? [
                                                      {
                                                          key: '__row_label__',
                                                          label: table.rowHeader,
                                                          type: 'display' as const,
                                                          span: 2 as const,
                                                          display: (
                                                              row: FormRow,
                                                              index: number,
                                                          ) =>
                                                              table.rowLabel(
                                                                  row,
                                                                  index,
                                                              ),
                                                      },
                                                  ]
                                                : []),
                                            ...table.columns.map(
                                                (
                                                    column,
                                                ): RowField<FormRow> => ({
                                                    key: column.key,
                                                    label: column.label,
                                                    type:
                                                        column.type === 'select'
                                                            ? 'dropdown'
                                                            : (column.type ??
                                                              'text'),
                                                    options: column.options
                                                        ? [...column.options]
                                                        : undefined,
                                                    optionLabels:
                                                        column.optionLabels,
                                                    optionTone: (option) =>
                                                        CHIP_TONE[option] ??
                                                        'border-primary bg-primary text-primary-foreground',
                                                    placeholder:
                                                        column.placeholder,
                                                    parse: (value) =>
                                                        String(value),
                                                }),
                                            ),
                                        ]}
                                        title={(row, index) =>
                                            table.rowLabel(row, index)
                                        }
                                        subtitle={(row) =>
                                            table.columns
                                                .filter(
                                                    (c) =>
                                                        c.type !== 'textarea' &&
                                                        row[c.key] !== '' &&
                                                        row[c.key] !== null &&
                                                        row[c.key] !==
                                                            undefined,
                                                )
                                                .slice(0, 3)
                                                .map(
                                                    (c) =>
                                                        `${c.label}: ${c.optionLabels?.[String(row[c.key])] ?? row[c.key]}`,
                                                )
                                                .join(' · ')
                                        }
                                        onChange={(index, key, value) =>
                                            setCell(
                                                table,
                                                index,
                                                key,
                                                String(value ?? ''),
                                            )
                                        }
                                        onRemove={
                                            table.addable
                                                ? (index) =>
                                                      removeRow(table, index)
                                                : undefined
                                        }
                                        canWrite={can_write}
                                    />
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full border-collapse border-2 border-black text-sm dark:border-white">
                                            <thead>
                                                <tr>
                                                    <th
                                                        className={cn(
                                                            xlTh,
                                                            'w-32',
                                                        )}
                                                    >
                                                        {table.rowHeader}
                                                    </th>
                                                    {table.columns.map(
                                                        (column) => (
                                                            <th
                                                                key={column.key}
                                                                className={cn(
                                                                    xlTh,
                                                                    column.wide
                                                                        ? 'min-w-56'
                                                                        : 'min-w-28',
                                                                )}
                                                            >
                                                                {column.label}
                                                            </th>
                                                        ),
                                                    )}
                                                    {can_write && (
                                                        <th
                                                            className={cn(
                                                                xlTh,
                                                                'w-10',
                                                            )}
                                                        />
                                                    )}
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {rowsOf(table).map(
                                                    (row, index) => (
                                                        <tr
                                                            key={index}
                                                            className="hover:bg-yellow-50/40 dark:hover:bg-yellow-950/10"
                                                        >
                                                            <td
                                                                className={cn(
                                                                    xlTd,
                                                                    'bg-yellow-50/60 px-2 text-xs font-semibold text-foreground dark:bg-yellow-950/20',
                                                                )}
                                                            >
                                                                {table.rowLabel(
                                                                    row,
                                                                    index,
                                                                )}
                                                            </td>
                                                            {table.columns.map(
                                                                (column) => (
                                                                    <td
                                                                        key={
                                                                            column.key
                                                                        }
                                                                        className={
                                                                            xlTd
                                                                        }
                                                                    >
                                                                        <CellInput
                                                                            field={
                                                                                column
                                                                            }
                                                                            value={
                                                                                row[
                                                                                    column
                                                                                        .key
                                                                                ] ===
                                                                                    null ||
                                                                                row[
                                                                                    column
                                                                                        .key
                                                                                ] ===
                                                                                    undefined
                                                                                    ? ''
                                                                                    : String(
                                                                                          row[
                                                                                              column
                                                                                                  .key
                                                                                          ],
                                                                                      )
                                                                            }
                                                                            onChange={(
                                                                                value,
                                                                            ) =>
                                                                                setCell(
                                                                                    table,
                                                                                    index,
                                                                                    column.key,
                                                                                    value,
                                                                                )
                                                                            }
                                                                            canWrite={
                                                                                can_write
                                                                            }
                                                                            sheet
                                                                        />
                                                                    </td>
                                                                ),
                                                            )}
                                                            {can_write && (
                                                                <td
                                                                    className={cn(
                                                                        xlTd,
                                                                        'text-center',
                                                                    )}
                                                                >
                                                                    <Button
                                                                        variant="ghost"
                                                                        size="icon"
                                                                        onClick={() =>
                                                                            table.addable
                                                                                ? removeRow(
                                                                                      table,
                                                                                      index,
                                                                                  )
                                                                                : clearRow(
                                                                                      table,
                                                                                      index,
                                                                                  )
                                                                        }
                                                                        className="size-7 rounded-none text-muted-foreground hover:text-destructive"
                                                                        title={
                                                                            table.addable
                                                                                ? 'Hapus baris'
                                                                                : 'Hapus isian baris'
                                                                        }
                                                                    >
                                                                        <Trash2 className="size-4" />
                                                                    </Button>
                                                                </td>
                                                            )}
                                                        </tr>
                                                    ),
                                                )}
                                                {rowsOf(table).length === 0 && (
                                                    <tr>
                                                        <td
                                                            colSpan={
                                                                table.columns
                                                                    .length + 2
                                                            }
                                                            className={cn(
                                                                xlTd,
                                                                'p-4 text-center text-xs text-muted-foreground',
                                                            )}
                                                        >
                                                            Belum ada baris.
                                                        </td>
                                                    </tr>
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                                {table.addable && can_write && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => addRow(table)}
                                        className="mt-2 gap-1.5 self-start"
                                    >
                                        <Plus className="size-4" />
                                        {table.addable.label}
                                    </Button>
                                )}
                            </Section>
                        ))}

                        {/* Notes */}
                        {notes.length > 0 && (
                            <Section title="Catatan & Standar">
                                {!compact ? (
                                    <SheetFields
                                        fields={notes.map((field) => ({
                                            field,
                                            cell: (
                                                <CellInput
                                                    field={field}
                                                    value={text(field.key)}
                                                    onChange={(v) =>
                                                        setValue(field.key, v)
                                                    }
                                                    canWrite={can_write}
                                                    sheet
                                                />
                                            ),
                                        }))}
                                        perRow={1}
                                    />
                                ) : (
                                    <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                        {notes.map((field) => (
                                            <div
                                                key={field.key}
                                                className={
                                                    field.type === 'textarea' &&
                                                    field.wide
                                                        ? 'md:col-span-2'
                                                        : ''
                                                }
                                            >
                                                <FieldInput
                                                    field={field}
                                                    value={text(field.key)}
                                                    onChange={(v) =>
                                                        setValue(field.key, v)
                                                    }
                                                    canWrite={can_write}
                                                />
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </Section>
                        )}

                        {extra?.({
                            canWrite: can_write,
                            markDirty: () => setDirty(true),
                        })}

                        {/* Signatories (Desktop only; omitted on mobile to maximize form workspace) */}
                        {!compact && (
                            <div className="rounded-md border border-dashed border-border bg-muted/20 p-3 text-xs text-muted-foreground">
                                <span className="font-semibold text-foreground">
                                    Tanda tangan di PDF (otomatis dari pemegang
                                    jabatan unit):
                                </span>
                                <div className="mt-1.5 grid grid-cols-1 gap-1 sm:grid-cols-3">
                                    {signatories.map((signatory) => (
                                        <div key={signatory.title}>
                                            <span className="block text-[11px]">
                                                {signatory.title}
                                            </span>
                                            <span className="font-medium text-foreground">
                                                {signatory.name || '—'}
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>
                )}
            </MobileFrame>
        </>
    );
}

export function Section({
    title,
    description,
    action,
    children,
}: {
    title: string;
    description?: string;
    /** A small control at the right end of the heading. */
    action?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="flex flex-col gap-2">
            <div className="flex items-center justify-between gap-3">
                <div className="min-w-0">
                    <h2 className="text-sm font-semibold text-foreground">
                        {title}
                    </h2>
                    {description && (
                        <p className="text-xs text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
                {action}
            </div>
            {children}
        </section>
    );
}

/** Label / value pairs laid out as an Excel grid: yellow label cell, typed-in value cell. */
export function SheetFields({
    fields,
    perRow,
}: {
    fields: { field: FormulirField; cell: ReactNode }[];
    perRow: number;
}) {
    const rows = Array.from(
        { length: Math.ceil(fields.length / perRow) },
        (_, i) => fields.slice(i * perRow, i * perRow + perRow),
    );

    return (
        <div className="overflow-x-auto">
            <table className="w-full table-fixed border-collapse border-2 border-black text-sm dark:border-white">
                <tbody>
                    {rows.map((pairs, rowIndex) => (
                        <tr key={rowIndex}>
                            {pairs.map(({ field, cell }) => (
                                <Fragment key={field.key}>
                                    <th
                                        scope="row"
                                        className={cn(
                                            xlTh,
                                            'w-48 text-left normal-case',
                                            perRow === 1 && 'w-64',
                                        )}
                                    >
                                        {field.label}
                                    </th>
                                    <td
                                        className={xlTd}
                                        colSpan={
                                            pairs.length < perRow
                                                ? (perRow - pairs.length) * 2 +
                                                  1
                                                : 1
                                        }
                                    >
                                        {cell}
                                    </td>
                                </Fragment>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export function FieldInput({
    field,
    value,
    onChange,
    canWrite,
}: {
    field: FormulirField;
    value: string;
    onChange: (value: string) => void;
    canWrite: boolean;
}) {
    return (
        <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
            {field.label}
            {field.type === 'textarea' ? (
                <Textarea
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                    disabled={!canWrite}
                    placeholder={field.placeholder}
                    rows={3}
                    className="text-sm"
                />
            ) : (
                <CellInput
                    field={field}
                    value={value}
                    onChange={onChange}
                    canWrite={canWrite}
                    className="h-9"
                />
            )}
        </label>
    );
}

export function CellInput({
    field,
    value,
    onChange,
    canWrite,
    className = 'h-8',
    sheet = false,
}: {
    field: FormulirField;
    value: string;
    onChange: (value: string) => void;
    canWrite: boolean;
    className?: string;
    /** Borderless cell of an Excel-style sheet. */
    sheet?: boolean;
}) {
    if (field.type === 'select' && field.options) {
        const options =
            value === '' || field.options.includes(value)
                ? field.options
                : [value, ...field.options];

        return (
            <Select
                value={value || undefined}
                onValueChange={onChange}
                disabled={!canWrite}
            >
                <SelectTrigger
                    size="sm"
                    aria-label={field.label}
                    className={cn(
                        'w-full text-sm',
                        className,
                        TONE[value],
                        sheet &&
                            cn(
                                xlCell,
                                'font-medium focus-visible:ring-0 data-[size=sm]:h-8',
                            ),
                    )}
                >
                    <SelectValue placeholder="Pilih" />
                </SelectTrigger>
                <SelectContent>
                    {options.map((option) => (
                        <SelectItem key={option} value={option}>
                            {field.optionLabels?.[option] ?? option}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        );
    }

    if (field.type === 'textarea') {
        return (
            <Textarea
                value={value}
                onChange={(e) => onChange(e.target.value)}
                disabled={!canWrite}
                placeholder={field.placeholder}
                rows={sheet ? 1 : 2}
                aria-label={field.label}
                className={cn(
                    'min-h-8 text-sm',
                    sheet &&
                        cn(
                            xlCell,
                            '[field-sizing:content] h-auto resize-none py-1.5',
                        ),
                )}
            />
        );
    }

    return (
        <Input
            value={value}
            onChange={(e) => onChange(e.target.value)}
            disabled={!canWrite}
            placeholder={field.placeholder}
            inputMode={field.type === 'number' ? 'decimal' : undefined}
            aria-label={field.label}
            className={cn(
                'text-sm',
                className,
                sheet && cn(xlCell, field.type === 'number' && 'text-center'),
            )}
        />
    );
}
