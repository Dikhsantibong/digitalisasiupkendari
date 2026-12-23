import { router } from '@inertiajs/react';
import { Plus, Save, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { InputDraftNotice } from '@/components/input-draft-notice';
import { MobileFrame } from '@/components/mobile/entry-flow';
import { MobileRowEditor } from '@/components/mobile/row-editor';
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
import { ProjectFiles } from '@/components/up-kendari/project-files';
import {
    SheetKop,
    SheetPageHeader,
    UnsavedMark,
} from '@/components/up-kendari/sheet-page-header';
import { useInputDraft } from '@/hooks/use-input-draft';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { showValidationErrors } from '@/lib/form-errors';
import type {
    ProjectDefinition,
    ProjectField,
    ProjectLimits,
    ProjectRecord,
    ProjectSpecs,
} from '@/lib/up-kendari-project';
import input from '@/routes/up-kendari/project/input';

type FormState = { data: ProjectRecord; files: File[] };
type SpecItem = ProjectSpecs['items'][number];

/** Mirrors ProjectRequest. */
const MAX_SPECS = 30;

const maxLength = (field: ProjectField) =>
    field.type === 'textarea' ? 2000 : (field.max ?? 200);

const fieldLabel = (field: ProjectField) =>
    field.required ? `${field.label} *` : field.label;

/** One record of an Input Project: a sheet on the desktop, one form screen on the phone. */
export function ProjectForm({
    project,
    record,
    limits,
    canWrite,
}: {
    project: ProjectDefinition;
    record: ProjectRecord;
    limits: ProjectLimits;
    canWrite: boolean;
}) {
    const compact = useCompactLayout();
    const [pristine] = useState<FormState>({ data: record, files: [] });
    const [form, setForm] = useState<FormState>(pristine);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const { data, files } = form;
    const noun = project.noun.toLowerCase();
    const isNew = record.id === null;
    const name = record.data[project.title_field] ?? '';
    const year = project.date_field
        ? (data.data[project.date_field] ?? '').slice(0, 4)
        : '';
    const listUrl = input.index(project.key, {
        query: { year: year || undefined },
    }).url;

    const draft = useInputDraft({
        key: `up-kendari-project:${project.key}:${record.id ?? 'baru'}`,
        value: form,
        pristine,
        onRestore: (value) => {
            setForm(value);
            setDirty(value !== pristine);
        },
        enabled: canWrite,
        dirty,
    });

    const patch = (change: Partial<ProjectRecord>) => {
        setForm((current) => ({
            ...current,
            data: { ...current.data, ...change },
        }));
        setDirty(true);
    };

    const setField = (field: ProjectField, value: string) =>
        patch({
            data: {
                ...data.data,
                [field.key]: value.slice(0, maxLength(field)),
            },
        });

    const setSpecs = (change: Partial<ProjectSpecs>) =>
        patch({ specs: { ...data.specs, ...change } });

    const setSpec = (index: number, key: keyof SpecItem, value: string) =>
        setSpecs({
            items: data.specs.items.map((item, i) =>
                i === index
                    ? {
                          ...item,
                          [key]: value.slice(0, key === 'label' ? 100 : 2000),
                      }
                    : item,
            ),
        });

    const addSpec = () =>
        setSpecs({ items: [...data.specs.items, { label: '', isi: '' }] });

    const removeSpec = (index: number) =>
        setSpecs({ items: data.specs.items.filter((_, i) => i !== index) });

    const save = () => {
        setSaving(true);
        router.post(
            data.id === null
                ? input.store(project.key).url
                : input.update([project.key, data.id]).url,
            {
                data: data.data,
                ...(project.specs ? { specs: data.specs } : {}),
                ...(project.files
                    ? {
                          files: data.files.map((file) => file.path),
                          new_files: files,
                      }
                    : {}),
                ...(data.id === null ? {} : { _method: 'put' }),
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => draft.clear(),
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
        router.delete(input.destroy([project.key, record.id]).url, {
            onSuccess: () => draft.clear(),
            onFinish: () => setDeleting(false),
        });
    };

    /** The app's own field for text, area and pilihan; a date has the date input. */
    const control = (field: ProjectField, sheet: boolean) => {
        const value = data.data[field.key] ?? '';
        const formulirField: FormulirField = {
            key: field.key,
            label: fieldLabel(field),
            type: field.type === 'date' ? 'text' : field.type,
            options: field.options,
            placeholder: field.placeholder,
        };

        if (field.type === 'date') {
            const date = (
                <Input
                    type="date"
                    value={value}
                    disabled={!canWrite}
                    aria-label={field.label}
                    className={
                        sheet
                            ? 'h-8 rounded-none border-0 bg-transparent px-2 text-sm shadow-none'
                            : 'h-9 w-full'
                    }
                    onChange={(event) => setField(field, event.target.value)}
                />
            );

            return sheet ? (
                date
            ) : (
                <label
                    key={field.key}
                    className="flex flex-col gap-1 text-[12px] text-muted-foreground"
                >
                    {fieldLabel(field)}
                    {date}
                </label>
            );
        }

        const props = {
            field: formulirField,
            value,
            onChange: (next: string) => setField(field, next),
            canWrite,
        };

        return sheet ? (
            <CellInput {...props} sheet />
        ) : (
            <FieldInput key={field.key} {...props} />
        );
    };

    const addSpecButton = canWrite && data.specs.items.length < MAX_SPECS && (
        <Button type="button" variant="outline" size="sm" onClick={addSpec}>
            <Plus className="size-4" /> Baris
        </Button>
    );

    const fileSection = project.files && (
        <Section title={project.files.label}>
            <ProjectFiles
                saved={data.files}
                added={files}
                pdf={project.files.pdf}
                limits={limits}
                disabled={!canWrite}
                onChange={(saved, added) => {
                    setForm((current) => ({
                        data: { ...current.data, files: saved },
                        files: added,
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
                    title: isNew ? `${project.noun} baru` : name,
                    subtitle: project.title,
                    onBack: () => router.get(listUrl),
                    canWrite,
                    onSave: save,
                    saving,
                    saveDisabled: !dirty,
                    onDelete: isNew ? undefined : () => setDeleteOpen(true),
                    deleteLabel: `Hapus ${noun}`,
                }}
            >
                {compact ? (
                    <>
                        <InputDraftNotice draft={draft} />
                        <Section title={`Data ${project.noun}`}>
                            <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                {project.fields.map((field) =>
                                    control(field, false),
                                )}
                            </div>
                        </Section>
                        {project.specs && (
                            <Section title="Spesifikasi" action={addSpecButton}>
                                <FieldInput
                                    field={{
                                        key: 'judul',
                                        label: 'Judul Spesifikasi',
                                    }}
                                    value={data.specs.judul}
                                    onChange={(judul) =>
                                        setSpecs({ judul: judul.slice(0, 200) })
                                    }
                                    canWrite={canWrite}
                                />
                                <MobileRowEditor<SpecItem>
                                    rows={data.specs.items}
                                    fields={[
                                        {
                                            key: 'label',
                                            label: 'Nama',
                                            placeholder: 'Fungsi',
                                        },
                                        {
                                            key: 'isi',
                                            label: 'Isi',
                                            type: 'textarea',
                                        },
                                    ]}
                                    title={(item, index) =>
                                        item.label || `Baris ${index + 1}`
                                    }
                                    subtitle={(item) => item.isi.split('\n')[0]}
                                    onChange={(index, key, value) =>
                                        setSpec(index, key, String(value ?? ''))
                                    }
                                    onRemove={removeSpec}
                                    canWrite={canWrite}
                                />
                            </Section>
                        )}
                        {fileSection}
                    </>
                ) : (
                    <>
                        <SheetPageHeader
                            back={listUrl}
                            title={
                                isNew ? `Tambah ${project.noun}` : project.title
                            }
                            badges={['UP Kendari', name]}
                            saved={!isNew}
                            description="Isi seperti lembar Excel, lalu Simpan. Tanda * wajib diisi."
                        />
                        <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                            {dirty ? (
                                <UnsavedMark />
                            ) : (
                                <p className="self-center text-[13px] text-muted-foreground">
                                    Dipakai di Laporan CBM, PDM &amp; Maturity
                                    Level.
                                </p>
                            )}
                            {canWrite && (
                                <div className="ml-auto flex items-center gap-2">
                                    {!isNew && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="gap-1.5 text-destructive hover:text-destructive"
                                            onClick={() => setDeleteOpen(true)}
                                        >
                                            <Trash2 className="size-4" /> Hapus
                                        </Button>
                                    )}
                                    <Button
                                        type="button"
                                        className="gap-1.5"
                                        onClick={save}
                                        disabled={saving || !dirty}
                                    >
                                        <Save className="size-4" />
                                        {saving ? 'Menyimpan…' : 'Simpan'}
                                    </Button>
                                </div>
                            )}
                        </div>
                        <InputDraftNotice draft={draft} />

                        <div className="overflow-hidden rounded-md border border-border bg-card">
                            <SheetKop lines={project.heading} />
                            <div className="flex flex-col gap-4 p-4">
                                <Section title={`Data ${project.noun}`}>
                                    <SheetFields
                                        perRow={2}
                                        fields={project.fields.map((field) => ({
                                            field: {
                                                key: field.key,
                                                label: fieldLabel(field),
                                            },
                                            cell: control(field, true),
                                        }))}
                                    />
                                </Section>
                                {project.specs && (
                                    <Section
                                        title="Spesifikasi"
                                        action={addSpecButton}
                                    >
                                        <SpecsTable
                                            specs={data.specs}
                                            canWrite={canWrite}
                                            onTitle={(judul) =>
                                                setSpecs({
                                                    judul: judul.slice(0, 200),
                                                })
                                            }
                                            onItem={setSpec}
                                            onRemove={removeSpec}
                                        />
                                    </Section>
                                )}
                                {fileSection}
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
                    <DialogTitle>Hapus {noun} ini?</DialogTitle>
                    <DialogDescription>
                        {name} beserta berkasnya akan dihapus dari{' '}
                        {project.title} dan tidak bisa dikembalikan.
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

/** The SPESIFIKASI column of the user's Excel: a title, then a name and its lines per row. */
function SpecsTable({
    specs,
    canWrite,
    onTitle,
    onItem,
    onRemove,
}: {
    specs: ProjectSpecs;
    canWrite: boolean;
    onTitle: (value: string) => void;
    onItem: (index: number, key: keyof SpecItem, value: string) => void;
    onRemove: (index: number) => void;
}) {
    return (
        <div className="overflow-x-auto">
            <table className="excel-sheet w-full text-xs">
                <thead>
                    <tr>
                        <th className="w-10 py-1.5">NO</th>
                        <th className="w-56 px-1.5 py-1.5">NAMA</th>
                        <th className="px-1.5 py-1.5">ISI</th>
                        {canWrite && <th className="w-10" aria-label="Hapus" />}
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td />
                        <td className="bg-yellow-50/60 px-2 text-xs font-semibold text-foreground dark:bg-yellow-950/20">
                            Judul spesifikasi
                        </td>
                        <td className="h-8" colSpan={canWrite ? 2 : 1}>
                            <AutoWrapCellInput
                                value={specs.judul}
                                readOnly={!canWrite}
                                ariaLabel="Judul spesifikasi"
                                onChange={onTitle}
                            />
                        </td>
                    </tr>
                    {specs.items.map((item, index) => (
                        <tr key={index}>
                            <td className="text-center">{index + 1}</td>
                            <td className="h-8">
                                <AutoWrapCellInput
                                    value={item.label}
                                    readOnly={!canWrite}
                                    ariaLabel={`Nama spesifikasi ${index + 1}`}
                                    onChange={(value) =>
                                        onItem(index, 'label', value)
                                    }
                                />
                            </td>
                            <td className="h-8">
                                <AutoWrapCellInput
                                    value={item.isi}
                                    readOnly={!canWrite}
                                    allowNewlines
                                    ariaLabel={`Isi spesifikasi ${index + 1}`}
                                    onChange={(value) =>
                                        onItem(index, 'isi', value)
                                    }
                                />
                            </td>
                            {canWrite && (
                                <td className="text-center">
                                    <button
                                        type="button"
                                        className="inline-flex size-7 items-center justify-center text-muted-foreground hover:text-destructive"
                                        onClick={() => onRemove(index)}
                                        aria-label={`Hapus baris ${index + 1}`}
                                        title="Hapus baris"
                                    >
                                        <Trash2 className="size-4" />
                                    </button>
                                </td>
                            )}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
