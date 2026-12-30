import {
    Check,
    CheckCheck,
    ChevronDown,
    ImagePlus,
    Plus,
    Trash2,
    X,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { FilePreviewThumb } from '@/components/ui/file-preview-thumb';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import type { PdmFormSection } from '@/lib/pdm-input-excel';

type RowData = Record<string, string | null>;
type ImageItem = { path: string; url: string };
type RowImageMap = Record<string, Record<number, Record<string, ImageItem>>>;
type RowUploadMap = Record<string, Record<number, Record<string, File>>>;

/**
 * Phone checklist of Laporan Inspeksi Checklist 5S5R PdM, aligned with
 * PdmPatrolCheckMobile and Program 5S 5R mobile:
 * - Header summary card with "Semua Standar" quick action
 * - 5 collapsible cards (Ringkas, Rapi, Resik, Rawat, Rajin)
 * - One-tap Standar checkbox on each row + expandable detail panel for Item,
 *   Temuan, Tindak Lanjut, per-row Eviden (Foto), and row delete
 */
export function PdmChecklist5s5rMobile({
    sections,
    rows,
    canWrite,
    keptRowImages,
    rowUploads,
    header,
    summary,
    footer,
    onFillAllStandar,
    onToggleStandar,
    onCellChange,
    onAddRow,
    onRemoveRow,
    onRowPhoto,
    onRemoveSavedRowPhoto,
}: {
    sections: PdmFormSection[];
    rows: Record<string, RowData[]>;
    canWrite: boolean;
    keptRowImages: RowImageMap;
    rowUploads: RowUploadMap;
    header: ReactNode;
    summary: ReactNode;
    footer: ReactNode;
    onFillAllStandar: () => void;
    onToggleStandar: (sectionKey: string, index: number) => void;
    onCellChange: (
        sectionKey: string,
        index: number,
        colKey: string,
        value: string,
    ) => void;
    onAddRow: (section: PdmFormSection) => void;
    onRemoveRow: (sectionKey: string, index: number) => void;
    onRowPhoto: (
        sectionKey: string,
        index: number,
        colKey: string,
        file: File | null,
    ) => void;
    onRemoveSavedRowPhoto: (
        sectionKey: string,
        index: number,
        colKey: string,
    ) => void;
}) {
    const [openSections, setOpenSections] = useState<Record<string, boolean>>(
        () => {
            const first = sections[0]?.key;

            return first ? { [first]: true } : {};
        },
    );
    const [openRow, setOpenRow] = useState<string | null>(null);

    const allItems = sections.flatMap((section) =>
        (rows[section.key] ?? []).filter(
            (row) => String(row.item ?? '').trim() !== '',
        ),
    );
    const totalItems = allItems.length;
    const totalMet = allItems.filter((row) => row.standar === '1').length;
    const totalPct =
        totalItems > 0 ? Math.round((totalMet / totalItems) * 100) : 0;

    return (
        <>
            {header}

            <div className="flex items-center justify-between gap-2 rounded-xl border border-primary/20 bg-primary/5 px-3 py-2">
                <div className="min-w-0">
                    <p className="text-[13px] font-semibold text-foreground">
                        Checklist 5S5R PdM
                    </p>
                    <p className="text-[11px] text-muted-foreground">
                        {totalMet}/{totalItems} sesuai standar ({totalPct}%)
                    </p>
                </div>
                {canWrite && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={onFillAllStandar}
                        className="shrink-0 border-emerald-600/40 text-emerald-700 dark:text-emerald-400"
                    >
                        <CheckCheck className="size-4" />
                        Semua Standar
                    </Button>
                )}
            </div>

            {sections.map((section) => {
                const list = rows[section.key] ?? [];
                const named = list.filter(
                    (row) => String(row.item ?? '').trim() !== '',
                );
                const met = named.filter((row) => row.standar === '1').length;
                const isSectionOpen = Boolean(openSections[section.key]);

                return (
                    <div
                        key={section.key}
                        className={`list-rise flex flex-col rounded-xl border bg-card ${
                            isSectionOpen ? 'border-primary/40' : 'border-border'
                        }`}
                    >
                        <button
                            type="button"
                            onClick={() =>
                                setOpenSections((current) => ({
                                    ...current,
                                    [section.key]: !isSectionOpen,
                                }))
                            }
                            aria-expanded={isSectionOpen}
                            className="flex items-start justify-between gap-2 p-3 text-left"
                        >
                            <div className="min-w-0 flex-1">
                                <p className="text-[13px] font-semibold text-foreground">
                                    {section.title}
                                </p>
                                {section.note && (
                                    <p className="mt-0.5 text-[11px] text-muted-foreground">
                                        {section.note}
                                    </p>
                                )}
                            </div>
                            <div className="flex shrink-0 items-center gap-1.5 pt-0.5">
                                <Badge variant="secondary" className="text-[11px]">
                                    {met}/{named.length}
                                </Badge>
                                <ChevronDown
                                    className={`size-4 text-muted-foreground transition ${
                                        isSectionOpen ? 'rotate-180' : ''
                                    }`}
                                />
                            </div>
                        </button>

                        {isSectionOpen && (
                            <div className="flex flex-col border-t border-border px-3 pb-3">
                                {list.map((row, index) => {
                                    const rowKey = `${section.key}:${index}`;
                                    const isRowOpen = openRow === rowKey;
                                    const checked = row.standar === '1';
                                    const savedPhoto =
                                        keptRowImages[section.key]?.[index]
                                            ?.eviden;
                                    const pendingPhoto =
                                        rowUploads[section.key]?.[index]?.eviden;
                                    const hasTemuan =
                                        String(row.temuan ?? '').trim() !== '';
                                    const hasFollowUp =
                                        String(row.tindak_lanjut ?? '').trim() !==
                                        '';
                                    const hasPhoto = Boolean(
                                        savedPhoto || pendingPhoto,
                                    );

                                    return (
                                        <div
                                            key={rowKey}
                                            className="flex flex-col gap-2 border-b border-border py-2.5 last:border-b-0"
                                        >
                                            <div className="flex items-center justify-between gap-2.5">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setOpenRow(
                                                            isRowOpen
                                                                ? null
                                                                : rowKey,
                                                        )
                                                    }
                                                    className="min-w-0 flex-1 text-left"
                                                >
                                                    <p className="text-[13px] leading-snug text-foreground">
                                                        {row.item || (
                                                            <span className="text-muted-foreground italic">
                                                                Item baru (ketuk
                                                                untuk mengisi)
                                                            </span>
                                                        )}
                                                    </p>
                                                    {(hasTemuan ||
                                                        hasFollowUp ||
                                                        hasPhoto) && (
                                                        <div className="mt-1 flex flex-wrap gap-1">
                                                            {hasTemuan && (
                                                                <Badge
                                                                    variant="outline"
                                                                    className="h-5 border-amber-400/70 px-1.5 text-[10px] text-amber-700 dark:text-amber-300"
                                                                >
                                                                    Temuan
                                                                </Badge>
                                                            )}
                                                            {hasFollowUp && (
                                                                <Badge
                                                                    variant="outline"
                                                                    className="h-5 px-1.5 text-[10px]"
                                                                >
                                                                    Tindak
                                                                    lanjut
                                                                </Badge>
                                                            )}
                                                            {hasPhoto && (
                                                                <Badge
                                                                    variant="outline"
                                                                    className="h-5 border-emerald-500/60 px-1.5 text-[10px] text-emerald-700 dark:text-emerald-300"
                                                                >
                                                                    Foto
                                                                </Badge>
                                                            )}
                                                        </div>
                                                    )}
                                                </button>

                                                <div className="flex shrink-0 items-center gap-1.5">
                                                    <button
                                                        type="button"
                                                        role="checkbox"
                                                        aria-checked={checked}
                                                        aria-label={`Standar ${row.item || `baris ${index + 1}`}`}
                                                        disabled={!canWrite}
                                                        onClick={() =>
                                                            onToggleStandar(
                                                                section.key,
                                                                index,
                                                            )
                                                        }
                                                        className={`flex size-8 items-center justify-center rounded-lg border transition active:scale-95 disabled:opacity-60 ${
                                                            checked
                                                                ? 'border-emerald-600 bg-emerald-600 text-white'
                                                                : 'border-input bg-background text-muted-foreground'
                                                        }`}
                                                    >
                                                        {checked && (
                                                            <Check className="size-4" />
                                                        )}
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setOpenRow(
                                                                isRowOpen
                                                                    ? null
                                                                    : rowKey,
                                                            )
                                                        }
                                                        aria-expanded={isRowOpen}
                                                        aria-label="Detail item"
                                                        className="flex size-8 items-center justify-center rounded-lg border border-border bg-muted/40 text-muted-foreground"
                                                    >
                                                        <ChevronDown
                                                            className={`size-4 transition ${
                                                                isRowOpen
                                                                    ? 'rotate-180'
                                                                    : ''
                                                            }`}
                                                        />
                                                    </button>
                                                </div>
                                            </div>

                                            {isRowOpen && (
                                                <div className="flex flex-col gap-2.5 rounded-lg border border-border/80 bg-muted/20 p-2.5">
                                                    <label className="flex flex-col gap-1 text-[11.5px] font-medium text-muted-foreground">
                                                        Item Pemeriksaan
                                                        <Input
                                                            value={
                                                                row.item ?? ''
                                                            }
                                                            onChange={(e) =>
                                                                onCellChange(
                                                                    section.key,
                                                                    index,
                                                                    'item',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            disabled={!canWrite}
                                                            className="bg-background text-[13px]"
                                                        />
                                                    </label>
                                                    <label className="flex flex-col gap-1 text-[11.5px] font-medium text-muted-foreground">
                                                        Temuan
                                                        <Textarea
                                                            rows={2}
                                                            value={
                                                                row.temuan ?? ''
                                                            }
                                                            onChange={(e) =>
                                                                onCellChange(
                                                                    section.key,
                                                                    index,
                                                                    'temuan',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            disabled={!canWrite}
                                                            placeholder="Tulis temuan jika tidak sesuai standar…"
                                                            className="bg-background text-[13px]"
                                                        />
                                                    </label>
                                                    <label className="flex flex-col gap-1 text-[11.5px] font-medium text-muted-foreground">
                                                        Tindak Lanjut
                                                        <Textarea
                                                            rows={2}
                                                            value={
                                                                row.tindak_lanjut ??
                                                                ''
                                                            }
                                                            onChange={(e) =>
                                                                onCellChange(
                                                                    section.key,
                                                                    index,
                                                                    'tindak_lanjut',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            disabled={!canWrite}
                                                            placeholder="Rencana / tindakan perbaikan…"
                                                            className="bg-background text-[13px]"
                                                        />
                                                    </label>
                                                    <div className="flex flex-col gap-1 text-[11.5px] font-medium text-muted-foreground">
                                                        <span>
                                                            Eviden (Foto)
                                                        </span>
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            {pendingPhoto ? (
                                                                <span className="relative inline-block">
                                                                    <FilePreviewThumb
                                                                        file={
                                                                            pendingPhoto
                                                                        }
                                                                        alt="Eviden"
                                                                        className="h-20 w-28 rounded-lg border object-cover ring-2 ring-amber-400"
                                                                    />
                                                                    {canWrite && (
                                                                        <button
                                                                            type="button"
                                                                            onClick={() =>
                                                                                onRowPhoto(
                                                                                    section.key,
                                                                                    index,
                                                                                    'eviden',
                                                                                    null,
                                                                                )
                                                                            }
                                                                            className="absolute -top-1.5 -right-1.5 rounded-full bg-destructive p-0.5 text-white shadow"
                                                                            aria-label="Batalkan foto"
                                                                        >
                                                                            <X className="size-3" />
                                                                        </button>
                                                                    )}
                                                                </span>
                                                            ) : savedPhoto ? (
                                                                <span className="relative inline-block">
                                                                    <img
                                                                        data-photo
                                                                        src={
                                                                            savedPhoto.url
                                                                        }
                                                                        alt="Eviden"
                                                                        className="h-20 w-28 rounded-lg border object-cover"
                                                                    />
                                                                    {canWrite && (
                                                                        <button
                                                                            type="button"
                                                                            onClick={() =>
                                                                                onRemoveSavedRowPhoto(
                                                                                    section.key,
                                                                                    index,
                                                                                    'eviden',
                                                                                )
                                                                            }
                                                                            className="absolute -top-1.5 -right-1.5 rounded-full bg-destructive p-0.5 text-white shadow"
                                                                            aria-label="Hapus foto"
                                                                        >
                                                                            <X className="size-3" />
                                                                        </button>
                                                                    )}
                                                                </span>
                                                            ) : canWrite ? (
                                                                <label className="inline-flex min-h-10 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-dashed border-input bg-background px-3 text-xs text-muted-foreground active:bg-muted">
                                                                    <ImagePlus className="size-4" />
                                                                    Ambil /
                                                                    pilih foto
                                                                    <input
                                                                        type="file"
                                                                        accept="image/*"
                                                                        className="hidden"
                                                                        onChange={(
                                                                            e,
                                                                        ) => {
                                                                            const file =
                                                                                e
                                                                                    .target
                                                                                    .files?.[0] ??
                                                                                null;
                                                                            e.target.value =
                                                                                '';

                                                                            if (
                                                                                file
                                                                            ) {
                                                                                onRowPhoto(
                                                                                    section.key,
                                                                                    index,
                                                                                    'eviden',
                                                                                    file,
                                                                                );
                                                                            }
                                                                        }}
                                                                    />
                                                                </label>
                                                            ) : (
                                                                <span className="text-[11px] text-muted-foreground">
                                                                    Belum ada
                                                                    foto.
                                                                </span>
                                                            )}
                                                        </div>
                                                    </div>
                                                    {canWrite &&
                                                        !section.fixed && (
                                                            <div className="flex justify-end">
                                                                <Button
                                                                    type="button"
                                                                    variant="ghost"
                                                                    size="sm"
                                                                    onClick={() => {
                                                                        setOpenRow(
                                                                            null,
                                                                        );
                                                                        onRemoveRow(
                                                                            section.key,
                                                                            index,
                                                                        );
                                                                    }}
                                                                    className="h-7 gap-1 text-xs text-destructive hover:text-destructive"
                                                                >
                                                                    <Trash2 className="size-3.5" />
                                                                    Hapus Baris
                                                                </Button>
                                                            </div>
                                                        )}
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}

                                {canWrite && !section.fixed && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => {
                                            const nextIndex = list.length;
                                            onAddRow(section);
                                            setOpenRow(
                                                `${section.key}:${nextIndex}`,
                                            );
                                        }}
                                        className="mt-2 h-8 gap-1 self-start text-xs"
                                    >
                                        <Plus className="size-3.5" />
                                        Tambah Baris
                                    </Button>
                                )}
                            </div>
                        )}
                    </div>
                );
            })}

            {summary}
            {footer}
        </>
    );
}
