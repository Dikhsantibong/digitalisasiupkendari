import { Head, router } from '@inertiajs/react';
import { Camera, Eye, Plus, Save, Trash2 } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { InputDraftNotice } from '@/components/input-draft-notice';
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
import {
    MobileEntryCard,
    MobileFormScreen,
} from '@/components/mobile/entry-flow';
import { MobileMatrixForm } from '@/components/mobile/matrix-form';
import { StickyActionBar } from '@/components/mobile/sticky-action-bar';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { FilePreviewThumb } from '@/components/ui/file-preview-thumb';
import { Input } from '@/components/ui/input';
import { useInputDraft } from '@/hooks/use-input-draft';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { showValidationErrors } from '@/lib/form-errors';
import { prepareImageFiles } from '@/lib/image-upload';
import { dashboard } from '@/routes';
import k3Input from '@/routes/k3/input';
import patrol from '@/routes/k3/input/patrol';
import type { IdName } from '@/types';

type GridRow = {
    location_id: number | null;
    location_name: string;
    code: string | null;
    name: string | null;
} & Record<string, number | string | null>;

/** A row of the sheet; `_key` keeps new (unsaved) checkpoints apart. */
type SheetRow = GridRow & { _key: string };

const toSheet = (rows: GridRow[]): SheetRow[] =>
    rows.map((row) => ({ ...row, _key: `loc-${row.location_id}` }));

const nameOf = (row: GridRow): string =>
    [row.code, row.name].filter(Boolean).join(' — ') || 'Lokasi baru';

type EvidenceItem = {
    id: number;
    url: string;
};

const MAX_EVIDENCE = 6;

type Props = {
    filters: { unit_id: number; month: number; year: number };
    days: number;
    rows: GridRow[];
    evidence?: EvidenceItem[];
    options: { units: IdName[]; years: number[] };
    can_write: boolean;
};

const rowTotal = (row: GridRow, days: number): number => {
    let sum = 0;

    for (let d = 1; d <= days; d++) {
        const v = Number(row[`day_${d}`]);

        if (!Number.isNaN(v)) {
            sum += v;
        }
    }

    return sum;
};

export default function PatrolInput({
    filters,
    days,
    rows: initialRows,
    evidence: initialEvidence = [],
    options,
    can_write,
}: Props) {
    const [rows, setRows] = useState<SheetRow[]>(() => toSheet(initialRows));
    /** Checkpoints taken off the list; sent on Simpan (is_active = false). */
    const [removed, setRemoved] = useState<number[]>([]);
    const [nextKey, setNextKey] = useState(1);
    const [keptEvidence, setKeptEvidence] =
        useState<EvidenceItem[]>(initialEvidence);
    const [uploads, setUploads] = useState<File[]>([]);
    const [previewImage, setPreviewImage] = useState<string | null>(null);
    const fileInputRef = useRef<HTMLInputElement>(null);
    const compact = useCompactLayout();
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    // Phone (user, 2026-11-27): one location's month on its own screen.
    const [openLocation, setOpenLocation] = useState<string | null>(null);

    const signature = `${filters.unit_id}-${filters.month}-${filters.year}`;
    const [lastSignature, setLastSignature] = useState(signature);

    if (signature !== lastSignature) {
        setLastSignature(signature);
        setRows(toSheet(initialRows));
        setRemoved([]);
        setKeptEvidence(initialEvidence);
        setUploads([]);
        setDirty(false);
    }

    // Unsaved input stays a draft on this device (user, 2026-12-16).
    const savedDraft = useMemo(
        () => ({
            rows: toSheet(initialRows),
            removed: [] as number[],
            nextKey: 1,
            evidence: initialEvidence,
            uploads: [] as File[],
        }),
        [initialRows, initialEvidence],
    );
    const draft = useInputDraft({
        key: `k3-patrol:${signature}`,
        value: { rows, removed, nextKey, evidence: keptEvidence, uploads },
        pristine: savedDraft,
        onRestore: (value) => {
            setRows(value.rows);
            setRemoved(value.removed);
            setNextKey(value.nextKey);
            setKeptEvidence(value.evidence);
            setUploads(value.uploads ?? []);
            setDirty(value !== savedDraft);
        },
        enabled: can_write,
        dirty,
    });

    const visit = (patch: Partial<Props['filters']>) => {
        router.get(
            patrol.index().url,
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

                const next = { ...row, [key]: value } as SheetRow;

                return { ...next, location_name: nameOf(next) };
            }),
        );
        setDirty(true);
    };

    const addRow = (): string => {
        const key = `new-${nextKey}`;
        const fresh: SheetRow = {
            _key: key,
            location_id: null,
            location_name: 'Lokasi baru',
            code: '',
            name: '',
        };

        for (let d = 1; d <= days; d++) {
            fresh[`day_${d}`] = null;
        }

        setRows((current) => [...current, fresh]);
        setNextKey((value) => value + 1);
        setDirty(true);

        return key;
    };

    /** Hapus: off the list at once (saved with Simpan); no confirmation. */
    const removeRow = (index: number) => {
        const target = rows[index];

        if (!target) {
            return;
        }

        setRows((current) => current.filter((_, i) => i !== index));

        if (target.location_id !== null) {
            const id = target.location_id;
            setRemoved((current) =>
                current.includes(id) ? current : [...current, id],
            );
        }

        setDirty(true);
    };

    const columns: SheetColumn<SheetRow>[] = [
        { key: 'code', label: 'Kode', className: 'w-20' },
        { key: 'name', label: 'Lokasi Patroli', className: 'min-w-[180px]' },
        {
            key: 'total',
            label: 'Total',
            className: 'w-16 font-semibold',
            render: (row) => rowTotal(row, days),
        },
        ...Array.from({ length: days }, (_, i): SheetColumn<SheetRow> => ({
            key: `day_${i + 1}`,
            label: String(i + 1),
            className: 'w-10 min-w-10 text-center',
        })),
    ];

    const totalPhotos = keptEvidence.length + uploads.length;

    const handleAddPhotos = async (files: FileList | null) => {
        if (!files || !can_write) {
            return;
        }

        const remaining = Math.max(0, MAX_EVIDENCE - totalPhotos);
        const prepared = await prepareImageFiles(files, remaining);

        if (prepared.length === 0) {
            return;
        }

        setUploads((prev) =>
            [...prev, ...prepared].slice(0, remaining + uploads.length),
        );
        setDirty(true);
    };

    const removeKeptPhoto = (id: number) => {
        setKeptEvidence((prev) => prev.filter((item) => item.id !== id));
        setDirty(true);
    };

    const removeUploadPhoto = (index: number) => {
        setUploads((prev) => prev.filter((_, idx) => idx !== index));
        setDirty(true);
    };

    const save = (onSaved?: () => void) => {
        setSaving(true);
        const payload = rows.map((row) => {
            const daysMap: Record<string, string | number | null> = {};

            for (let d = 1; d <= days; d++) {
                daysMap[d] = row[`day_${d}`];
            }

            return {
                location_id: row.location_id,
                code: row.code || null,
                name: row.name || null,
                days: daysMap,
            };
        });

        const hasFiles = uploads.length > 0;
        const body = hasFiles
            ? {
                  unit_id: filters.unit_id,
                  month: filters.month,
                  year: filters.year,
                  rows_json: JSON.stringify(payload),
                  removed,
                  keep_evidence: keptEvidence.map((item) => item.id),
                  evidence_files: uploads,
              }
            : {
                  unit_id: filters.unit_id,
                  month: filters.month,
                  year: filters.year,
                  rows: payload,
                  removed,
                  keep_evidence: keptEvidence.map((item) => item.id),
              };

        router.post(patrol.store().url, body, {
            forceFormData: hasFiles,
            preserveScroll: true,
            onSuccess: (page) => {
                const nextProps = page.props as unknown as Props;
                setRows(toSheet(nextProps.rows ?? []));
                setRemoved([]);
                setKeptEvidence(nextProps.evidence ?? []);
                setUploads([]);
                setDirty(false);
                draft.clear();
                onSaved?.();
            },
            onError: (errors) => showValidationErrors(errors),
            onFinish: () => setSaving(false),
        });
    };

    const evidencePanel = (
        <div className="rounded-md border border-border bg-card p-3">
            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <p className="text-xs font-semibold text-foreground">
                        Foto Eviden Patroli Keamanan ({totalPhotos}/
                        {MAX_EVIDENCE})
                    </p>
                    <p className="text-[11px] text-muted-foreground">
                        Unggah dokumentasi patroli keamanan (maksimal{' '}
                        {MAX_EVIDENCE} foto).
                    </p>
                </div>
                {can_write && totalPhotos < MAX_EVIDENCE && (
                    <div>
                        <input
                            ref={fileInputRef}
                            type="file"
                            accept="image/*"
                            multiple
                            className="hidden"
                            onChange={(e) => {
                                void handleAddPhotos(e.target.files);
                                e.target.value = '';
                            }}
                        />
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => fileInputRef.current?.click()}
                            className="h-8 gap-1.5 text-xs"
                        >
                            <Camera className="size-3.5" />
                            Tambah Foto
                        </Button>
                    </div>
                )}
            </div>

            {totalPhotos === 0 ? (
                <p className="rounded border border-dashed border-border py-3 text-center text-xs text-muted-foreground">
                    Belum ada foto eviden diunggah.
                </p>
            ) : (
                <div className="grid grid-cols-3 gap-2 sm:grid-cols-6">
                    {keptEvidence.map((item, idx) => (
                        <div
                            key={item.id}
                            className="group relative overflow-hidden rounded-md border border-border bg-muted/20"
                        >
                            <button
                                type="button"
                                onClick={() => setPreviewImage(item.url)}
                                className="block h-20 w-full cursor-pointer"
                                title="Lihat foto"
                            >
                                <img
                                    src={item.url}
                                    alt={`Eviden patroli ${idx + 1}`}
                                    className="h-full w-full object-cover"
                                />
                            </button>
                            <button
                                type="button"
                                onClick={() => setPreviewImage(item.url)}
                                className="absolute bottom-1 left-1 rounded bg-black/60 p-1 text-white"
                                aria-label="Pratinjau foto"
                            >
                                <Eye className="size-3" />
                            </button>
                            {can_write && (
                                <button
                                    type="button"
                                    onClick={() => removeKeptPhoto(item.id)}
                                    className="absolute top-1 right-1 rounded bg-destructive p-1 text-white"
                                    aria-label="Hapus foto"
                                >
                                    <Trash2 className="size-3" />
                                </button>
                            )}
                        </div>
                    ))}
                    {uploads.map((file, idx) => (
                        <div
                            key={`${file.name}-${idx}`}
                            className="relative overflow-hidden rounded-md border border-dashed border-primary/60 bg-primary/5"
                        >
                            <FilePreviewThumb
                                file={file}
                                alt={file.name}
                                className="h-20 w-full object-cover"
                            />
                            {can_write && (
                                <button
                                    type="button"
                                    onClick={() => removeUploadPhoto(idx)}
                                    className="absolute top-1 right-1 rounded bg-destructive p-1 text-white"
                                    aria-label="Batalkan foto"
                                >
                                    <Trash2 className="size-3" />
                                </button>
                            )}
                        </div>
                    ))}
                </div>
            )}
        </div>
    );

    const previewDialog = (
        <Dialog
            open={previewImage !== null}
            onOpenChange={(open) => {
                if (!open) {
                    setPreviewImage(null);
                }
            }}
        >
            <DialogContent className="max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Pratinjau Foto Eviden Patroli</DialogTitle>
                </DialogHeader>
                {previewImage && (
                    <img
                        src={previewImage}
                        alt="Eviden patroli"
                        className="max-h-[75vh] w-full rounded object-contain"
                    />
                )}
            </DialogContent>
        </Dialog>
    );

    if (compact) {
        return (
            <>
                <Head title="Input K3 — Patroli Keamanan" />
                {previewDialog}
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 ${can_write ? 'pb-24' : 'pb-20'}`}
                >
                    <K3MobileHeader
                        title="Patroli Keamanan"
                        backHref={k3Input.index().url}
                    />
                    <InputDraftNotice draft={draft} />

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

                    {rows.length === 0 ? (
                        <div className="rounded-xl border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
                            Belum ada lokasi patroli. Tekan Tambah Lokasi untuk
                            mengisi.
                        </div>
                    ) : (
                        <div className="flex flex-col gap-2">
                            {rows.map((row) => (
                                <MobileEntryCard
                                    key={row._key}
                                    title={row.location_name}
                                    subtitle={`Total bulan ini: ${rowTotal(row, days)}`}
                                    onClick={() => setOpenLocation(row._key)}
                                />
                            ))}
                        </div>
                    )}
                    {can_write && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpenLocation(addRow())}
                        >
                            <Plus className="size-4" />
                            Tambah Lokasi
                        </Button>
                    )}

                    {evidencePanel}

                    {openLocation !== null && (
                        <MobileFormScreen
                            title={
                                rows.find((row) => row._key === openLocation)
                                    ?.location_name ?? 'Lokasi'
                            }
                            subtitle="Patroli Keamanan"
                            onBack={() => setOpenLocation(null)}
                            canWrite={can_write}
                            onSave={() => save(() => setOpenLocation(null))}
                            saving={saving}
                            saveDisabled={!dirty}
                            onDelete={
                                can_write
                                    ? () => {
                                          removeRow(
                                              rows.findIndex(
                                                  (row) =>
                                                      row._key === openLocation,
                                              ),
                                          );
                                          setOpenLocation(null);
                                      }
                                    : undefined
                            }
                            deleteLabel="Hapus lokasi"
                        >
                            <div className="grid grid-cols-3 gap-2.5">
                                {(['code', 'name'] as const).map((key) => (
                                    <label
                                        key={key}
                                        className={`flex flex-col gap-1 text-[12px] text-muted-foreground ${key === 'name' ? 'col-span-2' : ''}`}
                                    >
                                        {key === 'code' ? 'Kode' : 'Lokasi'}
                                        <Input
                                            value={
                                                rows.find(
                                                    (row) =>
                                                        row._key ===
                                                        openLocation,
                                                )?.[key] ?? ''
                                            }
                                            onChange={(e) =>
                                                setCell(
                                                    rows.findIndex(
                                                        (row) =>
                                                            row._key ===
                                                            openLocation,
                                                    ),
                                                    key,
                                                    e.target.value,
                                                )
                                            }
                                            disabled={!can_write}
                                            className="h-9 text-xs"
                                        />
                                    </label>
                                ))}
                            </div>
                            <MobileMatrixForm<SheetRow>
                                columns={Array.from(
                                    { length: days },
                                    (_, i) => ({
                                        key: `day_${i + 1}`,
                                        label: String(i + 1),
                                    }),
                                )}
                                rows={rows.filter(
                                    (row) => row._key === openLocation,
                                )}
                                rowKey={(row) => row._key}
                                rowLabel={(row) => row.location_name}
                                rowSub={(row) =>
                                    `Total bulan ini: ${rowTotal(row, days)}`
                                }
                                value={(row, column) =>
                                    row[column] === null ||
                                    row[column] === undefined
                                        ? ''
                                        : String(row[column])
                                }
                                onChange={(index, column, value) => {
                                    setRows((current) =>
                                        current.map((row) =>
                                            row._key === openLocation
                                                ? { ...row, [column]: value }
                                                : row,
                                        ),
                                    );
                                    setDirty(true);
                                }}
                                inputMode="numeric"
                                readOnly={!can_write}
                            />
                        </MobileFormScreen>
                    )}

                    <StickyActionBar>
                        <K3MobilePdfButton
                            input="patrols"
                            query={{
                                unit_id: filters.unit_id,
                                month: filters.month,
                                year: filters.year,
                            }}
                        />
                        {can_write && (
                            <Button
                                size="lg"
                                onClick={() => save()}
                                disabled={saving || !dirty}
                            >
                                <Save className="size-4" />
                                {saving
                                    ? 'Menyimpan…'
                                    : dirty
                                      ? 'Simpan'
                                      : 'Tersimpan'}
                            </Button>
                        )}
                    </StickyActionBar>
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Input K3 — Patroli Keamanan" />
            {previewDialog}
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Patroli Keamanan"
                    description="Matriks lokasi patroli (POA…) × tanggal. Isi langsung di tabel seperti Excel (paste dari Excel didukung); total per lokasi dihitung otomatis. Tambah Lokasi menambah titik patroli, ikon hapus mengeluarkannya dari daftar setelah Simpan (riwayat bulan lalu tetap)."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <K3InputExportButtons
                                input="patrols"
                                query={{
                                    unit_id: filters.unit_id,
                                    month: filters.month,
                                    year: filters.year,
                                }}
                            />
                            {can_write && (
                                <Button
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
                        </div>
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
                    {dirty && !saving && (
                        <span className="text-[13px] text-amber-600">
                            Ada perubahan belum disimpan.
                        </span>
                    )}
                </div>

                <InputDraftNotice draft={draft} />

                <K3InputSheet<SheetRow>
                    columns={columns}
                    rows={rows}
                    rowKey={(row) => row._key}
                    canWrite={can_write}
                    onCellChange={setCell}
                    onRemove={removeRow}
                    onAdd={() => {
                        addRow();
                    }}
                    addLabel="Tambah Lokasi"
                    empty="Belum ada lokasi patroli. Tekan Tambah Lokasi untuk mengisi."
                />

                {evidencePanel}
            </div>
        </>
    );
}

PatrolInput.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Patroli Keamanan', href: patrol.index() },
    ],
};
