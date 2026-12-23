import { Link, router } from '@inertiajs/react';
import { FileText, Pencil, Plus, Trash2 } from 'lucide-react';
import { ConfirmDeleteDialog } from '@/components/confirm-delete-dialog';
import { EmptyState } from '@/components/empty-state';
import { ExportActions } from '@/components/export-actions';
import { MobileEntryList } from '@/components/mobile/entry-flow';
import { EntryBadge, MobileEntryCard } from '@/components/mobile/entry-screen';
import { OperasiSelect } from '@/components/operasi/filter-select';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { SheetPageHeader } from '@/components/up-kendari/sheet-page-header';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { fieldText } from '@/lib/up-kendari-project';
import type {
    ProjectDefinition,
    ProjectListItem,
} from '@/lib/up-kendari-project';
import upKendariProject from '@/routes/up-kendari/project';
import input from '@/routes/up-kendari/project/input';

/** The records of an Input Project, in the order the report prints them. */
export function ProjectList({
    project,
    records,
    year,
    years,
    canWrite,
}: {
    project: ProjectDefinition;
    records: ProjectListItem[];
    /** null: this input has no period, its records are in every report. */
    year: number | null;
    years: number[];
    canWrite: boolean;
}) {
    const compact = useCompactLayout();
    const noun = project.noun.toLowerCase();
    const columns = project.fields.filter((field) => field.list);
    const period = year === null ? '' : ` di tahun ${year}`;
    const query = year === null ? {} : { query: { year } };

    const yearSelect = year !== null && (
        <OperasiSelect
            label="Tahun"
            className={compact ? 'w-full' : 'w-28'}
            value={String(year)}
            onChange={(value) =>
                router.get(
                    input.index(project.key).url,
                    { year: Number(value) },
                    { preserveScroll: true, replace: true },
                )
            }
            options={years.map((item) => ({
                value: String(item),
                label: String(item),
            }))}
        />
    );

    if (compact) {
        return (
            <MobileEntryList
                heading={project.title}
                count={records.length}
                empty={`Belum ada data ${noun}${period}.${canWrite ? ' Tekan Tambah untuk mengisi.' : ''}`}
                canWrite={canWrite}
                onAdd={() => router.visit(input.create(project.key))}
                above={yearSelect || undefined}
            >
                {records.map((record) => {
                    const details = columns.filter(
                        (field) => field.key !== project.title_field,
                    );

                    return (
                        <MobileEntryCard
                            key={record.id}
                            title={record.title}
                            subtitle={
                                details[0] &&
                                fieldText(
                                    details[0],
                                    record.data[details[0].key],
                                )
                            }
                            badge={
                                <EntryBadge tone="done">Tersimpan</EntryBadge>
                            }
                            meta={[
                                ...details
                                    .slice(1)
                                    .map((field): [string, string] => [
                                        field.label,
                                        fieldText(
                                            field,
                                            record.data[field.key],
                                        ),
                                    ]),
                                [
                                    'Spesifikasi',
                                    record.specs_count
                                        ? `${record.specs_count} baris`
                                        : '',
                                ],
                                [
                                    project.files?.label ?? 'Berkas',
                                    record.files.length
                                        ? `${record.files.length} berkas`
                                        : '',
                                ],
                            ]}
                            onClick={() =>
                                router.visit(
                                    input.edit([project.key, record.id]),
                                )
                            }
                        />
                    );
                })}
            </MobileEntryList>
        );
    }

    return (
        <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
            <SheetPageHeader
                back={upKendariProject.index()}
                title={project.title}
                badges={['UP Kendari', year === null ? '' : String(year)]}
                description="Dipakai langsung di Laporan CBM, PDM & Maturity Level UP Kendari."
            />
            <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                {yearSelect || (
                    <p className="self-center text-[13px] text-muted-foreground">
                        {records.length} {noun} tercatat, ikut di setiap
                        semester.
                    </p>
                )}
                <ExportActions
                    pdfUrl={input.pdf(project.key, query).url}
                    name={project.title}
                    disabled={records.length === 0}
                >
                    {canWrite && (
                        <Button asChild className="gap-1.5">
                            <Link href={input.create(project.key)}>
                                <Plus className="size-4" /> Tambah{' '}
                                {project.noun}
                            </Link>
                        </Button>
                    )}
                </ExportActions>
            </div>
            <div className="overflow-x-auto rounded-md border border-border bg-card">
                {records.length === 0 ? (
                    <EmptyState
                        title={`Belum ada data ${noun}`}
                        description={`Belum ada data yang diisi${period}.`}
                    />
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow className="bg-secondary hover:bg-secondary">
                                <TableHead className="w-12 text-center">
                                    No
                                </TableHead>
                                {columns.map((field) => (
                                    <TableHead key={field.key}>
                                        {field.label}
                                    </TableHead>
                                ))}
                                {project.specs && (
                                    <TableHead>Spesifikasi</TableHead>
                                )}
                                {project.files && (
                                    <TableHead>{project.files.label}</TableHead>
                                )}
                                <TableHead className="text-right">
                                    Aksi
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {records.map((record, index) => (
                                <TableRow key={record.id}>
                                    <TableCell className="text-center tabular-nums">
                                        {index + 1}
                                    </TableCell>
                                    {columns.map((field) => (
                                        <TableCell
                                            key={field.key}
                                            className="max-w-xs whitespace-normal"
                                        >
                                            {field.key ===
                                            project.title_field ? (
                                                <Link
                                                    href={input.edit([
                                                        project.key,
                                                        record.id,
                                                    ])}
                                                    className="font-medium text-primary hover:underline"
                                                >
                                                    {record.title}
                                                </Link>
                                            ) : (
                                                <span className="line-clamp-2">
                                                    {fieldText(
                                                        field,
                                                        record.data[field.key],
                                                    ) || '—'}
                                                </span>
                                            )}
                                        </TableCell>
                                    ))}
                                    {project.specs && (
                                        <TableCell className="text-muted-foreground">
                                            {record.specs_count
                                                ? `${record.specs_count} baris`
                                                : '—'}
                                        </TableCell>
                                    )}
                                    {project.files && (
                                        <TableCell>
                                            <SavedFiles record={record} />
                                        </TableCell>
                                    )}
                                    <TableCell>
                                        <div className="flex justify-end gap-1">
                                            {canWrite && (
                                                <>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        asChild
                                                    >
                                                        <Link
                                                            href={input.edit([
                                                                project.key,
                                                                record.id,
                                                            ])}
                                                            aria-label={`Ubah ${record.title}`}
                                                            title="Ubah"
                                                        >
                                                            <Pencil className="size-4" />
                                                        </Link>
                                                    </Button>
                                                    <ConfirmDeleteDialog
                                                        action={input.destroy.form(
                                                            [
                                                                project.key,
                                                                record.id,
                                                            ],
                                                        )}
                                                        title={`Hapus ${noun} ini?`}
                                                        description={`${record.title} beserta berkasnya akan dihapus dari ${project.title} dan tidak bisa dikembalikan.`}
                                                        trigger={
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                                className="text-muted-foreground hover:text-destructive"
                                                                aria-label={`Hapus ${record.title}`}
                                                            >
                                                                <Trash2 className="size-4" />
                                                            </Button>
                                                        }
                                                    />
                                                </>
                                            )}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </div>
        </div>
    );
}

/** The photos as small pictures and the PDF files as a link. */
function SavedFiles({ record }: { record: ProjectListItem }) {
    if (record.files.length === 0) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <div className="flex flex-wrap items-center gap-1">
            {record.files.map((file) => (
                <a
                    key={file.path}
                    href={file.url}
                    target="_blank"
                    rel="noreferrer"
                    title={file.name}
                    aria-label={`Buka ${file.name}`}
                    className="flex size-9 items-center justify-center overflow-hidden rounded-md border border-border bg-muted"
                >
                    {file.pdf ? (
                        <FileText className="size-4 text-rose-600" />
                    ) : (
                        <img
                            src={file.url}
                            alt=""
                            loading="lazy"
                            className="size-full object-cover"
                        />
                    )}
                </a>
            ))}
        </div>
    );
}
