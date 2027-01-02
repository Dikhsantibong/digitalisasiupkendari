import { Camera, CheckCheck, Plus, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import type { LogistikSheetMobileProps } from '@/components/logistik/jadwal-sheet-mobile';
import { ChoiceChips } from '@/components/mobile/choice-chips';
import { DayStrip } from '@/components/mobile/day-strip';
import { MobileEntryList } from '@/components/mobile/entry-flow';
import {
    EntryBadge,
    MobileEntryCard,
    MobileFormScreen,
} from '@/components/mobile/entry-screen';
import { Button } from '@/components/ui/button';
import { FilePreviewThumb } from '@/components/ui/file-preview-thumb';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useEvidenceRequired } from '@/hooks/use-evidence-required';
import { REQUIRED_BOX, needsEvidence } from '@/lib/required-mark';

const CODE_TONE = (code: string) =>
    code === 'N'
        ? 'border-emerald-600 bg-emerald-600 text-white'
        : 'border-rose-600 bg-rose-600 text-white';

/**
 * Phone layout of the Laporan Patrol Checklist Logistik & Gudang (layout
 * `patrol`), the same entry flow as the operator Patrol Check (user,
 * 2026-12-03): a list of the checked dates → a form screen per date with the
 * date strip, "Semua Normal" and one compact line per item (N / T chips), the
 * item's eviden photos under it. State & save stay in LogistikJadwalSheetPage.
 */
export function LogistikPatrolCheckMobile(props: LogistikSheetMobileProps) {
    const {
        sheet,
        columns,
        rows,
        filters,
        periodLabel,
        canWrite,
        dirty,
        saving,
        uploads,
    } = props;
    const evidenceRequired = useEvidenceRequired('logistik-patrol');
    const [formOpen, setFormOpen] = useState(
        () =>
            typeof window !== 'undefined' &&
            new URLSearchParams(window.location.search).get('form') === '1',
    );
    const [selected, setSelected] = useState(() => {
        const today = new Date();
        const current =
            today.getFullYear() === filters.year &&
            today.getMonth() + 1 === filters.month
                ? today.getDate()
                : (columns[0]?.col ?? 1);

        return columns.some((c) => c.col === current)
            ? current
            : (columns[0]?.col ?? 1);
    });

    const column = columns.find((c) => c.col === selected) ?? columns[0];
    const dayCode = (index: number, col: number) =>
        rows[index]?.days[String(col)] ?? '';
    const itemIndexes = rows
        .map((row, index) => (row.nama.trim() !== '' || canWrite ? index : -1))
        .filter((index) => index >= 0);
    const checkedColumns = columns.filter((c) =>
        rows.some((row) => !!row.days[String(c.col)]),
    );
    const dateLabel = (col: number) => {
        const c = columns.find((x) => x.col === col);

        return `${c?.dow ? `${c.dow}, ` : ''}${col} ${periodLabel}`;
    };

    const markAllNormal = () => {
        if (!column) {
            return;
        }

        rows.forEach((row, index) => {
            if (row.nama.trim() !== '' && dayCode(index, column.col) !== 'N') {
                props.onSetCode(index, column.col, 'N');
            }
        });
    };

    const addItem = () => {
        props.onAddRow(null);
    };

    if (!formOpen) {
        return (
            <MobileEntryList
                heading={`Patrol checklist ${periodLabel}`}
                count={checkedColumns.length}
                empty={`Belum ada patrol checklist ${periodLabel}. Tekan Tambah untuk mengisi.`}
                canWrite={canWrite}
                onAdd={() => {
                    const today = new Date();

                    if (
                        today.getFullYear() === filters.year &&
                        today.getMonth() + 1 === filters.month &&
                        columns.some((c) => c.col === today.getDate())
                    ) {
                        setSelected(today.getDate());
                    }

                    setFormOpen(true);
                }}
                onSave={() => props.onSave()}
                saving={saving}
                dirty={dirty}
            >
                {checkedColumns.map((c) => {
                    const key = String(c.col);
                    const trouble = rows.filter(
                        (row) => row.days[key] === 'T',
                    ).length;
                    const normal = rows.filter(
                        (row) => row.days[key] === 'N',
                    ).length;
                    const filled = rows.filter(
                        (row) => row.nama.trim() !== '',
                    ).length;

                    return (
                        <MobileEntryCard
                            key={c.col}
                            title={dateLabel(c.col)}
                            badge={
                                <EntryBadge
                                    tone={trouble > 0 ? 'danger' : 'done'}
                                >
                                    {trouble > 0 ? `${trouble} T` : 'Normal'}
                                </EntryBadge>
                            }
                            meta={[
                                ['Normal', `${normal} item`],
                                ['Diperiksa', `${normal + trouble}/${filled}`],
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
            title={column ? dateLabel(column.col) : 'Patrol checklist'}
            subtitle="Patrol Checklist Logistik & Gudang"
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
                value={String(column?.col ?? '')}
                onChange={(key) => setSelected(Number(key))}
            />

            {column && (
                <>
                    <div className="flex items-center justify-between gap-2 px-0.5">
                        <p className="text-[13px] font-semibold text-foreground">
                            {dateLabel(column.col)}
                            {column.is_holiday && (
                                <span className="ml-1 text-rose-600">
                                    (libur)
                                </span>
                            )}
                        </p>
                        {canWrite && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={markAllNormal}
                                className="border-emerald-600/40 text-emerald-700 dark:text-emerald-400"
                            >
                                <CheckCheck className="size-4" />
                                Semua Normal
                            </Button>
                        )}
                    </div>

                    <div className="flex flex-col gap-2 rounded-xl border border-border bg-card p-3">
                        <p className="text-[12px] font-semibold tracking-wide text-muted-foreground uppercase">
                            {sheet.row_label}
                        </p>
                        {itemIndexes.map((index, number) => {
                            const row = rows[index];
                            const value = dayCode(index, column.col);
                            const pending = uploads[index] ?? [];
                            const room =
                                sheet.evidence -
                                row.evidence.length -
                                pending.length;
                            const hasPhotos =
                                row.evidence_urls.length > 0 ||
                                pending.length > 0;

                            return (
                                <div
                                    key={index}
                                    className="flex flex-col gap-2 border-t border-border pt-2 first-of-type:border-t-0 first-of-type:pt-0"
                                >
                                    <div className="flex items-center justify-between gap-3">
                                        {row.nama.trim() === '' && canWrite ? (
                                            <Input
                                                value={row.nama}
                                                placeholder="Nama item & area"
                                                onChange={(e) =>
                                                    props.onUpdateRow(index, {
                                                        nama: e.target.value,
                                                    })
                                                }
                                                className="h-9 min-w-0 flex-1"
                                            />
                                        ) : (
                                            <span className="min-w-0 flex-1 text-[13.5px] text-foreground">
                                                <span className="mr-1 text-muted-foreground">
                                                    {number + 1}.
                                                </span>
                                                {row.nama}
                                            </span>
                                        )}
                                        <ChoiceChips
                                            options={['N', 'T']}
                                            value={value}
                                            onChange={(next) =>
                                                props.onSetCode(
                                                    index,
                                                    column.col,
                                                    next,
                                                )
                                            }
                                            disabled={
                                                !canWrite ||
                                                row.nama.trim() === ''
                                            }
                                            tone={CODE_TONE}
                                        />
                                    </div>

                                    {value === 'T' && (
                                        <label className="flex flex-col gap-1 rounded-lg border border-rose-300 bg-rose-50/70 p-2.5 text-[12px] font-medium text-rose-800 dark:border-rose-700/60 dark:bg-rose-950/30 dark:text-rose-200">
                                            Keterangan tidak normal (wajib)
                                            <Textarea
                                                value={
                                                    row.day_notes?.[
                                                        String(column.col)
                                                    ] ?? ''
                                                }
                                                onChange={(e) =>
                                                    props.onUpdateRow(index, {
                                                        day_notes: {
                                                            ...(row.day_notes ??
                                                                {}),
                                                            [String(
                                                                column.col,
                                                            )]: e.target.value,
                                                        },
                                                    })
                                                }
                                                rows={2}
                                                maxLength={500}
                                                disabled={!canWrite}
                                                placeholder="Jelaskan kenapa tidak normal…"
                                                className="bg-background text-[13px] font-normal text-foreground"
                                            />
                                        </label>
                                    )}

                                    {(hasPhotos || (canWrite && room > 0)) && (
                                        <div className="flex flex-wrap items-center gap-1.5">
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
                                                    className={`inline-flex h-7 cursor-pointer items-center gap-1 rounded-md border border-dashed px-2 text-[11px] ${evidenceRequired && !hasPhotos && needsEvidence('patrol', row.days) ? REQUIRED_BOX : 'border-input text-muted-foreground'}`}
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
                                                                e.target.files,
                                                            );
                                                            e.target.value = '';
                                                        }}
                                                    />
                                                </label>
                                            )}
                                            {canWrite &&
                                                row.nama.trim() === '' && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            props.onRemoveRow(
                                                                index,
                                                            )
                                                        }
                                                        className="ml-auto inline-flex h-7 items-center gap-1 px-1 text-[11px] text-destructive"
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                        Hapus
                                                    </button>
                                                )}
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                    </div>

                    {canWrite && (
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={addItem}
                            className="gap-1.5 self-start text-primary"
                        >
                            <Plus className="size-4" />
                            Tambah item pemeriksaan
                        </Button>
                    )}
                </>
            )}
        </MobileFormScreen>
    );
}
