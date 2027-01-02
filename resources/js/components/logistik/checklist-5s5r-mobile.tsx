import { Camera, Check, Sparkles, X } from 'lucide-react';
import { useState } from 'react';
import type { LogistikSheetMobileProps } from '@/components/logistik/jadwal-sheet-mobile';
import { DayStrip } from '@/components/mobile/day-strip';
import { MobileEntryList } from '@/components/mobile/entry-flow';
import {
    EntryBadge,
    MobileEntryCard,
    MobileFormScreen,
} from '@/components/mobile/entry-screen';
import { Button } from '@/components/ui/button';
import { FilePreviewThumb } from '@/components/ui/file-preview-thumb';
import { useEvidenceRequired } from '@/hooks/use-evidence-required';
import { dayLabel } from '@/lib/logistik-jadwal-excel';
import { REQUIRED_BOX, needsEvidence } from '@/lib/required-mark';

/**
 * Phone layout of the Laporan Inspeksi Checklist 5S5R Logistik & Gudang
 * (layout `checklist`), copying the operator Program 5S 5R entry flow (user,
 * 2026-12-03): a list of the filled dates → a form screen per date with the
 * date strip, a header card with "Isi Standar", one card per 5S5R section
 * (Ringkas … Rajin) with a tick per item and the item's eviden photos. Data &
 * save stay in LogistikJadwalSheetPage (code `D` per date, user 2026-12-31).
 */
export function LogistikChecklist5s5rMobile(props: LogistikSheetMobileProps) {
    const {
        sheet,
        sections,
        columns,
        rows,
        filters,
        periodLabel,
        canWrite,
        dirty,
        saving,
        uploads,
    } = props;
    const evidenceRequired = useEvidenceRequired('logistik-checklist');
    // A to-do link (?day=) opens that date's form, as on the other 5S5R pages.
    const [formOpen, setFormOpen] = useState(() => {
        if (typeof window === 'undefined') {
            return false;
        }

        const link = new URLSearchParams(window.location.search);

        return link.has('day') || link.get('form') === '1';
    });
    const filledSlots = columns.filter((c) =>
        rows.some((row) => !!row.days[String(c.col)]),
    );
    const [selected, setSelected] = useState(filters.day);

    const slot = columns.find((c) => c.col === selected) ?? columns[0];
    const isDone = (index: number, col: number) =>
        rows[index]?.days[String(col)] === 'D';
    const itemCount = rows.filter((row) => row.nama.trim() !== '').length;
    const doneCount = (col: number) =>
        rows.filter((row) => row.days[String(col)] === 'D').length;
    const photoCount = rows.reduce(
        (sum, row, index) =>
            sum + row.evidence.length + (uploads[index]?.length ?? 0),
        0,
    );
    const groups = sections.map((section) => ({
        ...section,
        indexes: rows
            .map((row, index) =>
                row.section === section.key && row.nama.trim() !== ''
                    ? index
                    : -1,
            )
            .filter((index) => index >= 0),
    }));

    const fillStandard = () => {
        if (!slot) {
            return;
        }

        rows.forEach((row, index) => {
            if (row.nama.trim() !== '' && !isDone(index, slot.col)) {
                props.onSetCode(index, slot.col, 'D');
            }
        });
    };

    if (!formOpen) {
        return (
            <MobileEntryList
                heading={`Inspeksi 5S5R ${periodLabel}`}
                count={filledSlots.length}
                empty={`Belum ada Inspeksi 5S5R ${periodLabel}. Tekan Tambah untuk mengisi.`}
                canWrite={canWrite}
                onAdd={() => {
                    setSelected(filters.day);
                    setFormOpen(true);
                }}
                onSave={() => props.onSave()}
                saving={saving}
                dirty={dirty}
            >
                {filledSlots.map((c) => {
                    const done = doneCount(c.col);

                    return (
                        <MobileEntryCard
                            key={c.col}
                            title={`${dayLabel(c)} ${periodLabel}`}
                            badge={
                                <EntryBadge
                                    tone={done >= itemCount ? 'done' : 'open'}
                                >
                                    {done}/{itemCount} terisi
                                </EntryBadge>
                            }
                            meta={[
                                ['Foto eviden bulan ini', `${photoCount} foto`],
                            ]}
                            onClick={() => {
                                setSelected(c.col);
                                setFormOpen(true);
                            }}
                        />
                    );
                })}
            </MobileEntryList>
        );
    }

    return (
        <MobileFormScreen
            title={slot ? `${dayLabel(slot)} ${periodLabel}` : 'Inspeksi 5S5R'}
            subtitle="Inspeksi Checklist 5S5R"
            onBack={() => setFormOpen(false)}
            canWrite={canWrite}
            onSave={() => props.onSave(() => setFormOpen(false))}
            saving={saving}
            saveDisabled={!dirty}
        >
            <DayStrip
                items={columns.map((c) => ({
                    key: String(c.col),
                    label: String(c.col),
                    sub: c.dow,
                    isRed: c.is_red,
                    done: rows.some((row) => !!row.days[String(c.col)]),
                }))}
                value={String(slot?.col ?? '')}
                onChange={(key) => setSelected(Number(key))}
            />

            {slot && (
                <div className="flex items-center justify-between gap-2 rounded-xl border border-primary/20 bg-primary/5 px-3 py-2">
                    <div className="min-w-0">
                        <p className="text-[13px] font-semibold text-foreground">
                            {dayLabel(slot)} {periodLabel}
                        </p>
                        <p className="truncate text-[11px] text-muted-foreground">
                            {doneCount(slot.col)}/{itemCount} item dilaksanakan
                        </p>
                    </div>
                    {canWrite && (
                        <Button
                            type="button"
                            size="sm"
                            variant="secondary"
                            onClick={fillStandard}
                            className="h-8 shrink-0 gap-1 text-xs"
                        >
                            <Sparkles className="size-3.5" />
                            Isi Standar
                        </Button>
                    )}
                </div>
            )}

            {slot &&
                groups.map((group) => {
                    const done = group.indexes.filter((index) =>
                        isDone(index, slot.col),
                    ).length;
                    const [label, istilah] = group.title.split(' (');

                    return (
                        <div
                            key={group.key}
                            className="list-rise flex flex-col gap-2.5 rounded-xl border border-border bg-card p-3"
                        >
                            <div className="flex items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <p className="text-[14px] font-semibold text-foreground">
                                        {group.number}. {label}
                                    </p>
                                    {istilah && (
                                        <p className="text-[12px] text-muted-foreground italic">
                                            ({istilah}
                                        </p>
                                    )}
                                    {group.note && (
                                        <p className="mt-0.5 text-[11.5px] text-muted-foreground">
                                            {group.note}
                                        </p>
                                    )}
                                </div>
                                <EntryBadge
                                    tone={
                                        done >= group.indexes.length && done > 0
                                            ? 'done'
                                            : 'neutral'
                                    }
                                >
                                    {done}/{group.indexes.length}
                                </EntryBadge>
                            </div>

                            {group.indexes.map((index) => {
                                const row = rows[index];
                                const checked = isDone(index, slot.col);
                                const pending = uploads[index] ?? [];
                                const room =
                                    sheet.evidence -
                                    row.evidence.length -
                                    pending.length;
                                const hasPhotos =
                                    row.evidence.length + pending.length > 0;

                                return (
                                    <div
                                        key={index}
                                        className="flex flex-col gap-1.5 border-t border-border pt-2"
                                    >
                                        <button
                                            type="button"
                                            role="checkbox"
                                            aria-checked={checked}
                                            disabled={!canWrite}
                                            onClick={() =>
                                                props.onSetCode(
                                                    index,
                                                    slot.col,
                                                    checked ? '' : 'D',
                                                )
                                            }
                                            className="flex items-center gap-2.5 text-left disabled:opacity-70"
                                        >
                                            <span
                                                className={`flex size-6 shrink-0 items-center justify-center rounded-md border transition ${
                                                    checked
                                                        ? 'border-primary bg-primary text-primary-foreground'
                                                        : 'border-input bg-background'
                                                }`}
                                            >
                                                {checked && (
                                                    <Check className="size-4" />
                                                )}
                                            </span>
                                            <span className="min-w-0 flex-1 text-[13.5px] text-foreground">
                                                {row.nama}
                                            </span>
                                        </button>

                                        {(row.evidence_urls.length > 0 ||
                                            pending.length > 0 ||
                                            (canWrite && room > 0)) && (
                                            <div className="flex flex-wrap items-center gap-1.5 pl-8.5">
                                                {row.evidence_urls.map(
                                                    (url, photo) => (
                                                        <span
                                                            key={url}
                                                            className="relative"
                                                        >
                                                            <a
                                                                href={url}
                                                                target="_blank"
                                                                rel="noreferrer"
                                                            >
                                                                <img
                                                                    src={url}
                                                                    alt="Eviden"
                                                                    className="size-11 rounded-md object-cover"
                                                                />
                                                            </a>
                                                            {canWrite && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        props.onRemoveKeptPhoto(
                                                                            index,
                                                                            photo,
                                                                        )
                                                                    }
                                                                    className="absolute -top-1.5 -right-1.5 rounded-full bg-destructive p-0.5 text-white"
                                                                    aria-label="Hapus foto"
                                                                >
                                                                    <X className="size-3" />
                                                                </button>
                                                            )}
                                                        </span>
                                                    ),
                                                )}
                                                {pending.map((file, photo) => (
                                                    <span
                                                        key={`${file.name}-${photo}`}
                                                        className="relative"
                                                    >
                                                        <FilePreviewThumb
                                                            file={file}
                                                            alt={file.name}
                                                            className="size-11 rounded-md object-cover ring-2 ring-amber-400"
                                                        />
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                props.onRemoveNewPhoto(
                                                                    index,
                                                                    photo,
                                                                )
                                                            }
                                                            className="absolute -top-1.5 -right-1.5 rounded-full bg-destructive p-0.5 text-white"
                                                            aria-label="Batalkan foto"
                                                        >
                                                            <X className="size-3" />
                                                        </button>
                                                    </span>
                                                ))}
                                                {canWrite && room > 0 && (
                                                    <label
                                                        className={`inline-flex h-7 cursor-pointer items-center gap-1 rounded-md border border-dashed px-2 text-[11px] ${evidenceRequired && !hasPhotos && needsEvidence('checklist', row.days) ? REQUIRED_BOX : 'border-input text-muted-foreground'}`}
                                                    >
                                                        <Camera className="size-3.5" />
                                                        Foto eviden ({room})
                                                        <input
                                                            type="file"
                                                            accept="image/*"
                                                            multiple
                                                            className="sr-only"
                                                            onChange={(e) => {
                                                                props.onAddPhotos(
                                                                    index,
                                                                    e.target
                                                                        .files,
                                                                );
                                                                e.target.value =
                                                                    '';
                                                            }}
                                                        />
                                                    </label>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    );
                })}
        </MobileFormScreen>
    );
}
