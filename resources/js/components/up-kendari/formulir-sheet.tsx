import { router } from '@inertiajs/react';
import { FileDown, Save, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ExportActions } from '@/components/export-actions';
import { KegiatanPhotos } from '@/components/har/kegiatan-photos';
import { InputDraftNotice } from '@/components/input-draft-notice';
import { MobileFrame } from '@/components/mobile/entry-flow';
import { MobileRowEditor } from '@/components/mobile/row-editor';
import type { RowField } from '@/components/mobile/row-editor';
import { OperasiSelect } from '@/components/operasi/filter-select';
import {
    CellInput,
    FieldInput,
    Section,
    SheetFields,
} from '@/components/pdm/formulir-page';
import type { FormulirField } from '@/components/pdm/formulir-page';
import { AutoWrapCellInput } from '@/components/ui/auto-wrap-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    SheetKop,
    SheetPageHeader,
    UnsavedMark,
} from '@/components/up-kendari/sheet-page-header';
import { useEvidenceRequired } from '@/hooks/use-evidence-required';
import { useInputDraft } from '@/hooks/use-input-draft';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { showValidationErrors } from '@/lib/form-errors';
import {
    columnTitle,
    dayDateLabel,
    TEXT_FIELDS,
} from '@/lib/up-kendari-formulir';
import type {
    FormulirDefinition,
    FormulirMachine,
    FormulirRecord,
    FormulirSite,
    IdentityField,
    TextField,
} from '@/lib/up-kendari-formulir';
import { cn } from '@/lib/utils';
import sheet from '@/routes/up-kendari/formulir/sheet';

type FormState = { data: FormulirRecord; files: File[] };

/** A measured row on the phone: its label and one value per column. */
type PhoneRow = Record<string, string>;

/** One measurement: the Excel of the user on the desktop, one form screen on the phone. */
export function FormulirSheet({
    formulir,
    record,
    sites,
    machines,
    canWrite,
}: {
    formulir: FormulirDefinition;
    record: FormulirRecord;
    sites: FormulirSite[];
    machines: Record<number, FormulirMachine[]>;
    canWrite: boolean;
}) {
    const compact = useCompactLayout();
    const evidenceRequired = useEvidenceRequired('up-kendari-dokumentasi-ukur');
    const [pristine] = useState<FormState>({ data: record, files: [] });
    const [form, setForm] = useState<FormState>(pristine);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const { data, files } = form;
    const listUrl = sheet.index(formulir.key, {
        query: { year: data.measured_at.slice(0, 4) || undefined },
    }).url;

    const draft = useInputDraft({
        key: `up-kendari-formulir:${formulir.key}:${record.id ?? 'baru'}`,
        value: form,
        pristine,
        onRestore: (value) => {
            setForm(value);
            setDirty(value !== pristine);
        },
        enabled: canWrite,
        dirty,
    });

    const patch = (change: Partial<FormulirRecord>) => {
        setForm((current) => ({
            ...current,
            data: { ...current.data, ...change },
        }));
        setDirty(true);
    };

    const setValue = (row: string, column: string, value: string) => {
        setForm((current) => ({
            ...current,
            data: {
                ...current.data,
                values: {
                    ...current.data.values,
                    [row]: {
                        ...current.data.values[row],
                        [column]: value.slice(0, 60),
                    },
                },
            },
        }));
        setDirty(true);
    };

    const save = () => {
        const { id, photos, ...fields } = data;
        setSaving(true);
        router.post(
            id === null
                ? sheet.store(formulir.key).url
                : sheet.update([formulir.key, id]).url,
            {
                ...fields,
                photos: photos.map((photo) => photo.path),
                new_photos: files,
                ...(id === null ? {} : { _method: 'put' }),
            },
            {
                forceFormData: true,
                preserveScroll: true,
                // The saved record is loaded again, with its stored photos.
                preserveState: 'errors',
                onSuccess: () => {
                    draft.clear();

                    // Phone: saved, back to the list.
                    if (compact) {
                        router.get(listUrl, {}, { replace: true });
                    }
                },
                onError: (errors) => showValidationErrors(errors),
                onFinish: () => setSaving(false),
            },
        );
    };

    const remove = () => {
        if (record.id === null) {
            return;
        }

        setDeleting(true);
        router.delete(sheet.destroy([formulir.key, record.id]).url, {
            onSuccess: () => draft.clear(),
            onFinish: () => setDeleting(false),
        });
    };

    const pdfUrl =
        record.id === null ? '' : sheet.pdf([formulir.key, record.id]).url;

    const siteName =
        sites.find((site) => site.id === data.site_unit_id)?.name ?? '';
    // One entry per name: the picker fills in the name and its serial number.
    const siteMachines = (
        data.site_unit_id ? (machines[data.site_unit_id] ?? []) : []
    ).filter(
        (machine, index, all) =>
            machine.name !== '' &&
            all.findIndex((other) => other.name === machine.name) === index,
    );

    const identity: { field: FormulirField; key: 'engine' | IdentityField }[] =
        [
            {
                field: { key: 'engine', label: 'Engine/Equipment' },
                key: 'engine',
            },
            ...formulir.identity.map((item) => ({
                field: { key: item.key, label: item.label },
                key: item.key,
            })),
        ];
    const identityProps = ({ field, key }: (typeof identity)[number]) => ({
        field,
        value: data[key],
        onChange: (value: string) =>
            patch({ [key]: value.slice(0, key === 'nomor_seri' ? 100 : 150) }),
        canWrite,
    });
    const setText = (key: TextField, value: string) =>
        patch({ [key]: value.slice(0, 3000) });

    const filters = (
        <>
            <OperasiSelect
                label="Pembangkit"
                className={compact ? 'w-full' : 'w-60'}
                labelClassName={compact ? 'col-span-2' : ''}
                value={data.site_unit_id ? String(data.site_unit_id) : ''}
                onChange={(value) =>
                    canWrite && patch({ site_unit_id: Number(value) })
                }
                options={(canWrite
                    ? sites
                    : sites.filter((site) => site.id === data.site_unit_id)
                ).map((site) => ({
                    value: String(site.id),
                    label: site.name,
                }))}
            />
            {canWrite && siteMachines.length > 0 && (
                <OperasiSelect
                    label="Mesin"
                    className={compact ? 'w-full' : 'w-48'}
                    value={
                        siteMachines.some((item) => item.name === data.engine)
                            ? data.engine
                            : ''
                    }
                    onChange={(name) =>
                        patch({
                            engine: name,
                            nomor_seri:
                                siteMachines.find((item) => item.name === name)
                                    ?.serial_number ?? '',
                        })
                    }
                    options={siteMachines.map((item) => ({
                        value: item.name,
                        label: item.name,
                    }))}
                />
            )}
            <label className="flex flex-col gap-1 text-[13px]">
                <span className="text-muted-foreground">
                    {compact ? 'Tanggal' : 'Tanggal Pelaksanaan'}
                </span>
                <Input
                    type="date"
                    value={data.measured_at}
                    disabled={!canWrite}
                    className={cn('h-9 w-full', !compact && 'sm:w-44')}
                    onChange={(event) =>
                        event.target.value &&
                        patch({ measured_at: event.target.value })
                    }
                />
            </label>
        </>
    );

    const photos = (
        <Section
            title={
                evidenceRequired
                    ? 'Dokumentasi Ukur (wajib)'
                    : 'Dokumentasi Ukur'
            }
        >
            <KegiatanPhotos
                photos={data.photos}
                files={files}
                required={evidenceRequired}
                disabled={!canWrite}
                onChange={(savedPhotos, newFiles) => {
                    setForm((current) => ({
                        data: { ...current.data, photos: savedPhotos },
                        files: newFiles,
                    }));
                    setDirty(true);
                }}
            />
        </Section>
    );

    return (
        <>
            <MobileFrame
                phone={compact}
                className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6"
                screen={{
                    title:
                        record.id === null
                            ? 'Formulir baru'
                            : siteName || formulir.title,
                    subtitle: `${formulir.title} · ${dayDateLabel(data.measured_at)}`,
                    onBack: () => router.get(listUrl),
                    canWrite,
                    onSave: save,
                    saving,
                    saveDisabled: !dirty,
                    onDelete:
                        record.id === null
                            ? undefined
                            : () => setDeleteOpen(true),
                    deleteLabel: 'Hapus formulir',
                    extraAction: pdfUrl && (
                        <Button size="lg" variant="outline" asChild>
                            <a href={pdfUrl} target="_blank" rel="noreferrer">
                                <FileDown className="size-4" /> PDF
                            </a>
                        </Button>
                    ),
                }}
            >
                {compact ? (
                    <>
                        <InputDraftNotice draft={draft} />
                        <div className="grid grid-cols-2 gap-2 rounded-lg border border-border bg-card p-2.5">
                            {filters}
                        </div>
                        <Section title="Data Peralatan">
                            <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                {identity.map((item) => (
                                    <FieldInput
                                        key={item.key}
                                        {...identityProps(item)}
                                    />
                                ))}
                            </div>
                        </Section>
                        <Section title={formulir.column_group ?? 'Hasil Ukur'}>
                            <PhoneValues
                                formulir={formulir}
                                values={data.values}
                                canWrite={canWrite}
                                onChange={setValue}
                            />
                        </Section>
                        <Section title="Kesimpulan">
                            <div className="grid grid-cols-1 gap-3">
                                {TEXT_FIELDS.map((field) => (
                                    <FieldInput
                                        key={field.key}
                                        field={{ ...field, type: 'textarea' }}
                                        value={data[field.key]}
                                        onChange={(value) =>
                                            setText(field.key, value)
                                        }
                                        canWrite={canWrite}
                                    />
                                ))}
                            </div>
                        </Section>
                        {photos}
                    </>
                ) : (
                    <>
                        <SheetPageHeader
                            back={listUrl}
                            title={formulir.title}
                            badges={[siteName, dayDateLabel(data.measured_at)]}
                            saved={record.id !== null}
                            description="Isi seperti lembar Excel, lalu Simpan. Kolom GAP dan STATUS ditulis sendiri."
                        />
                        <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                            {filters}
                            {dirty && <UnsavedMark />}
                            <ExportActions
                                pdfUrl={pdfUrl}
                                name={formulir.title}
                                dirty={dirty}
                                disabled={record.id === null}
                            >
                                {canWrite && record.id !== null && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="gap-1.5 text-destructive hover:text-destructive"
                                        onClick={() => setDeleteOpen(true)}
                                    >
                                        <Trash2 className="size-4" /> Hapus
                                    </Button>
                                )}
                                {canWrite && (
                                    <Button
                                        type="button"
                                        className="gap-1.5"
                                        onClick={save}
                                        disabled={saving || !dirty}
                                    >
                                        <Save className="size-4" />
                                        {saving ? 'Menyimpan…' : 'Simpan'}
                                    </Button>
                                )}
                            </ExportActions>
                        </div>
                        <InputDraftNotice draft={draft} />

                        <div className="overflow-hidden rounded-md border border-border bg-card">
                            <SheetKop lines={formulir.heading} />
                            <div className="flex flex-col gap-4 p-4">
                                <Section title="Data Peralatan">
                                    <SheetFields
                                        perRow={2}
                                        fields={identity.map((item) => ({
                                            field: item.field,
                                            cell: (
                                                <CellInput
                                                    {...identityProps(item)}
                                                    sheet
                                                />
                                            ),
                                        }))}
                                    />
                                </Section>
                                <Section title="Hasil Ukur">
                                    <SheetTable
                                        formulir={formulir}
                                        data={data}
                                        canWrite={canWrite}
                                        onValue={setValue}
                                        onText={setText}
                                    />
                                </Section>
                                {photos}
                            </div>
                        </div>
                    </>
                )}
            </MobileFrame>

            <Dialog
                open={deleteOpen}
                onOpenChange={(open) => !deleting && setDeleteOpen(open)}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogTitle>Hapus formulir ini?</DialogTitle>
                    <DialogDescription>
                        {formulir.title} {siteName} tanggal{' '}
                        {dayDateLabel(record.measured_at)} beserta fotonya akan
                        dihapus dan tidak bisa dikembalikan.
                    </DialogDescription>
                    <DialogFooter className="gap-2">
                        <Button
                            variant="secondary"
                            disabled={deleting}
                            onClick={() => setDeleteOpen(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            variant="destructive"
                            disabled={deleting}
                            onClick={remove}
                        >
                            {deleting ? 'Menghapus…' : 'Hapus'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

/** The measured rows as the row cards of the other phone formulir. */
function PhoneValues({
    formulir,
    values,
    canWrite,
    onChange,
}: {
    formulir: FormulirDefinition;
    values: FormulirRecord['values'];
    canWrite: boolean;
    onChange: (row: string, column: string, value: string) => void;
}) {
    const rows: PhoneRow[] = formulir.rows.map((row) => values[row.key] ?? {});
    const fields: RowField<PhoneRow>[] = formulir.columns.map((column) => ({
        key: column.key,
        label: columnTitle(column),
        span: formulir.columns.length > 1 ? 1 : 2,
    }));

    return (
        <MobileRowEditor<PhoneRow>
            rows={rows}
            rowKey={(_, index) => formulir.rows[index].key}
            fields={fields}
            title={(_, index) => formulir.rows[index].label}
            subtitle={(row) =>
                formulir.columns
                    .filter((column) => row[column.key])
                    .slice(0, 3)
                    .map((column) =>
                        formulir.columns.length > 1
                            ? `${column.label}: ${row[column.key]}`
                            : row[column.key],
                    )
                    .join(' · ')
            }
            onChange={(index, column, value) =>
                onChange(formulir.rows[index].key, column, String(value ?? ''))
            }
            canWrite={canWrite}
        />
    );
}

/** The table of the Excel: NO, URAIAN DATA, a column per parameter, then the three texts. */
function SheetTable({
    formulir,
    data,
    canWrite,
    onValue,
    onText,
}: {
    formulir: FormulirDefinition;
    data: FormulirRecord;
    canWrite: boolean;
    onValue: (row: string, column: string, value: string) => void;
    onText: (field: TextField, value: string) => void;
}) {
    const labelColumns = formulir.rows.some((row) => row.group) ? 2 : 1;
    const headSpan = formulir.column_group ? 2 : 1;
    const labelClass =
        'bg-yellow-50/60 px-2 text-xs font-semibold text-foreground dark:bg-yellow-950/20';
    const columnHeads: ReactNode = formulir.columns.map((column) => (
        <th key={column.key} className="min-w-[4.5rem] px-1 py-1.5 text-[11px]">
            {column.label}
            {column.unit && (
                <span className="block font-medium">({column.unit})</span>
            )}
        </th>
    ));

    return (
        <div className="overflow-x-auto">
            <table className="excel-sheet w-full text-xs">
                <thead>
                    <tr>
                        <th rowSpan={headSpan} className="w-10 py-1.5">
                            NO
                        </th>
                        <th
                            rowSpan={headSpan}
                            colSpan={labelColumns}
                            className="min-w-32 px-1.5 py-1.5"
                        >
                            URAIAN DATA
                        </th>
                        {formulir.column_group ? (
                            <th
                                colSpan={formulir.columns.length}
                                className="px-1.5 py-1.5"
                            >
                                {formulir.column_group}
                            </th>
                        ) : (
                            columnHeads
                        )}
                    </tr>
                    {formulir.column_group && <tr>{columnHeads}</tr>}
                </thead>
                <tbody>
                    {formulir.rows.map((row, index) => {
                        const first = formulir.rows[index - 1]?.no !== row.no;
                        const span = formulir.rows.filter(
                            (other) => other.no === row.no,
                        ).length;

                        return (
                            <tr key={row.key}>
                                {first && (
                                    <td rowSpan={span} className="text-center">
                                        {row.no}
                                    </td>
                                )}
                                {row.group && first && (
                                    <td
                                        rowSpan={span}
                                        className={cn(
                                            labelClass,
                                            'w-9 px-1 text-center',
                                        )}
                                    >
                                        <span className="inline-block rotate-180 whitespace-nowrap [writing-mode:vertical-rl]">
                                            {row.group}
                                        </span>
                                    </td>
                                )}
                                <td
                                    colSpan={row.group ? 1 : labelColumns}
                                    className={labelClass}
                                >
                                    {row.label}
                                </td>
                                {formulir.columns.map((column) => (
                                    <td
                                        key={column.key}
                                        className="h-8 text-center"
                                    >
                                        <AutoWrapCellInput
                                            value={
                                                data.values[row.key]?.[
                                                    column.key
                                                ] ?? ''
                                            }
                                            readOnly={!canWrite}
                                            ariaLabel={`${row.label} ${column.label}`}
                                            className="text-center"
                                            onChange={(value) =>
                                                onValue(
                                                    row.key,
                                                    column.key,
                                                    value,
                                                )
                                            }
                                        />
                                    </td>
                                ))}
                            </tr>
                        );
                    })}
                    {TEXT_FIELDS.map((field, index) => (
                        <tr key={field.key}>
                            <td className="text-center">
                                {formulir.text_no + index}
                            </td>
                            <td colSpan={labelColumns} className={labelClass}>
                                {field.label}
                            </td>
                            <td
                                colSpan={formulir.columns.length}
                                className="h-12"
                            >
                                <AutoWrapCellInput
                                    value={data[field.key]}
                                    readOnly={!canWrite}
                                    allowNewlines
                                    ariaLabel={field.label}
                                    onChange={(value) =>
                                        onText(field.key, value)
                                    }
                                />
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
