import { Link, router } from '@inertiajs/react';
import { FileText, Images, Plus, Trash2 } from 'lucide-react';
import { ConfirmDeleteDialog } from '@/components/confirm-delete-dialog';
import { EmptyState } from '@/components/empty-state';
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
import type {
    FormulirDefinition,
    FormulirListItem,
    FormulirSite,
} from '@/lib/up-kendari-formulir';
import upKendariFormulir from '@/routes/up-kendari/formulir';
import sheet from '@/routes/up-kendari/formulir/sheet';

const ALL = 'semua';

/** The saved formulir of a year, newest first. */
export function FormulirList({
    formulir,
    records,
    filters,
    sites,
    years,
    canWrite,
}: {
    formulir: FormulirDefinition;
    records: FormulirListItem[];
    filters: { year: number; unit_id: number | null };
    sites: FormulirSite[];
    years: number[];
    canWrite: boolean;
}) {
    const compact = useCompactLayout();
    const hasPoint = formulir.identity.some(
        (field) => field.key === 'titik_ambil_data',
    );

    const visit = (patch: Partial<typeof filters>) => {
        const next = { ...filters, ...patch };
        router.get(
            sheet.index(formulir.key).url,
            { year: next.year, unit_id: next.unit_id ?? undefined },
            { preserveScroll: true, replace: true },
        );
    };

    const selectors = (
        <>
            <OperasiSelect
                label="Pembangkit"
                className={compact ? 'w-full' : 'w-60'}
                value={filters.unit_id ? String(filters.unit_id) : ALL}
                onChange={(value) =>
                    visit({ unit_id: value === ALL ? null : Number(value) })
                }
                options={[
                    { value: ALL, label: 'Semua pembangkit' },
                    ...sites.map((site) => ({
                        value: String(site.id),
                        label: site.name,
                    })),
                ]}
            />
            <OperasiSelect
                label="Tahun"
                className={compact ? 'w-full' : 'w-28'}
                value={String(filters.year)}
                onChange={(value) => visit({ year: Number(value) })}
                options={years.map((year) => ({
                    value: String(year),
                    label: String(year),
                }))}
            />
        </>
    );

    if (compact) {
        return (
            <MobileEntryList
                heading={formulir.title}
                count={records.length}
                empty={`Belum ada hasil ukur di tahun ${filters.year}.${canWrite ? ' Tekan Tambah untuk mengisi.' : ''}`}
                canWrite={canWrite}
                onAdd={() => router.visit(sheet.create(formulir.key))}
                above={
                    <div className="grid grid-cols-[1fr_6.5rem] gap-2">
                        {selectors}
                    </div>
                }
            >
                {records.map((record) => (
                    <MobileEntryCard
                        key={record.id}
                        title={record.site}
                        subtitle={record.date_label}
                        badge={<EntryBadge tone="done">Tersimpan</EntryBadge>}
                        meta={[
                            ['Engine/Equipment', record.engine],
                            ['Titik ambil data', record.titik_ambil_data],
                            ['Keterangan', record.keterangan],
                            [
                                'Foto',
                                record.photos_count
                                    ? `${record.photos_count} foto`
                                    : '',
                            ],
                        ]}
                        onClick={() =>
                            router.visit(sheet.edit([formulir.key, record.id]))
                        }
                    />
                ))}
            </MobileEntryList>
        );
    }

    return (
        <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
            <SheetPageHeader
                back={upKendariFormulir.index()}
                title={formulir.title}
                badges={['UP Kendari', String(filters.year)]}
                description="Hasil ukur CBM/PDM di seluruh pembangkit, satu lembar untuk tiap pengukuran."
                actions={
                    canWrite && (
                        <Button asChild>
                            <Link href={sheet.create(formulir.key)}>
                                <Plus className="size-4" /> Buat Formulir
                            </Link>
                        </Button>
                    )
                }
            />
            <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                {selectors}
            </div>
            <div className="overflow-x-auto rounded-md border border-border bg-card">
                {records.length === 0 ? (
                    <EmptyState
                        title="Belum ada formulir"
                        description={`Belum ada hasil ukur ${filters.unit_id ? 'pembangkit ini ' : ''}di tahun ${filters.year}.`}
                    />
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow className="bg-secondary hover:bg-secondary">
                                <TableHead>Tanggal</TableHead>
                                <TableHead>Unit/Pembangkit</TableHead>
                                <TableHead>Engine/Equipment</TableHead>
                                {hasPoint && (
                                    <TableHead>Titik ambil data</TableHead>
                                )}
                                <TableHead>Keterangan</TableHead>
                                <TableHead>Diisi oleh</TableHead>
                                <TableHead className="text-right">
                                    Aksi
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {records.map((record) => (
                                <TableRow key={record.id}>
                                    <TableCell className="whitespace-nowrap tabular-nums">
                                        <Link
                                            href={sheet.edit([
                                                formulir.key,
                                                record.id,
                                            ])}
                                            className="font-medium text-primary hover:underline"
                                        >
                                            {record.date_label}
                                        </Link>
                                    </TableCell>
                                    <TableCell className="font-medium">
                                        {record.site}
                                    </TableCell>
                                    <TableCell>
                                        {record.engine || '—'}
                                    </TableCell>
                                    {hasPoint && (
                                        <TableCell>
                                            {record.titik_ambil_data || '—'}
                                        </TableCell>
                                    )}
                                    <TableCell className="max-w-xs whitespace-normal">
                                        <span className="line-clamp-2">
                                            {record.keterangan || '—'}
                                        </span>
                                        {record.photos_count > 0 && (
                                            <span className="mt-0.5 flex items-center gap-1 text-xs text-muted-foreground">
                                                <Images className="size-3.5" />
                                                {record.photos_count} foto
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {record.input_by || '—'}
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex justify-end gap-1">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                asChild
                                            >
                                                <a
                                                    href={
                                                        sheet.pdf([
                                                            formulir.key,
                                                            record.id,
                                                        ]).url
                                                    }
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    aria-label={`PDF ${record.site} ${record.date_label}`}
                                                    title="Buka PDF"
                                                >
                                                    <FileText className="size-4 text-rose-600" />
                                                </a>
                                            </Button>
                                            {canWrite && (
                                                <ConfirmDeleteDialog
                                                    action={sheet.destroy.form([
                                                        formulir.key,
                                                        record.id,
                                                    ])}
                                                    title="Hapus formulir ini?"
                                                    description={`${formulir.title} ${record.site} tanggal ${record.date_label} beserta fotonya akan dihapus dan tidak bisa dikembalikan.`}
                                                    trigger={
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            className="text-muted-foreground hover:text-destructive"
                                                            aria-label={`Hapus ${record.site} ${record.date_label}`}
                                                        >
                                                            <Trash2 className="size-4" />
                                                        </Button>
                                                    }
                                                />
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
