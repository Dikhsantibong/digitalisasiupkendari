import { router } from '@inertiajs/react';
import { Loader2, Plus, Save, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { InputDraftNotice } from '@/components/input-draft-notice';
import {
    MobileTimelineForm,
    RENC_REAL,
    TimelineField,
} from '@/components/mobile/timeline-form';
import type { TimelineDay } from '@/components/mobile/timeline-form';
import {
    periodLabel,
    ProjectSheetFrame,
    TakenFrom,
} from '@/components/project-leader/sheet-frame';
import type { ProjectSheetProps } from '@/components/project-leader/sheet-page';
import { Button } from '@/components/ui/button';
import { useInputDraft } from '@/hooks/use-input-draft';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { confirmDelete } from '@/lib/confirm-dialog';
import { showValidationErrors } from '@/lib/form-errors';
import { cn } from '@/lib/utils';
import sheetRoutes from '@/routes/project-leader/input/sheet';

type Plan = 'rencana' | 'realisasi';

type Meeting = {
    _key: number;
    uraian: string | null;
    target: string | null;
    keterangan: string | null;
    rencana: number[];
    realisasi: number[];
};

export type MeetingProps = ProjectSheetProps & { days: TimelineDay[] };

const PLANS: { key: Plan; label: string; on: string }[] = [
    { key: 'rencana', label: 'RENCANA', on: 'bg-black dark:bg-white' },
    { key: 'realisasi', label: 'REALISASI', on: 'bg-emerald-500' },
];

const FIELD =
    'field-sizing-content block min-h-12 w-full resize-none bg-transparent px-2 py-1.5 text-xs outline-none';

const hydrate = (rows: ProjectSheetProps['rows']): Meeting[] =>
    rows.map((row, index) => ({
        ...(row as unknown as Omit<Meeting, '_key'>),
        _key: index,
    }));

const toggled = (days: number[], day: number): number[] =>
    days.includes(day)
        ? days.filter((item) => item !== day)
        : [...days, day].sort((a, b) => a - b);

/** Realisasi of the target, as printed. */
const kinerja = (row: Meeting): string => {
    const target = Number(row.target ?? 0) || row.rencana.length;

    return target > 0
        ? `${Math.round((row.realisasi.length / target) * 100)}%`
        : '-';
};

/**
 * Jadwal Meeting Konsolidasi Program & Laporan JPT (user, 2026-12-24): the days
 * planned and held per agenda. A new month takes over the agenda, not the days.
 */
export function MeetingPage(props: MeetingProps) {
    const { unit_id, month, year } = props.filters;

    return <Meetings key={`${unit_id}-${year}-${month}`} {...props} />;
}

function Meetings({
    sheet,
    rows: initial,
    days,
    saved,
    taken_from: takenFrom,
    filters,
    options,
    can_write: canWrite,
}: MeetingProps) {
    const compact = useCompactLayout();
    const [pristine, setPristine] = useState(() => hydrate(initial));
    const [rows, setRows] = useState<Meeting[]>(pristine);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const [editing, setEditing] = useState(false);

    const draft = useInputDraft({
        key: `project-leader:${sheet.key}:${filters.unit_id}:${filters.year}-${filters.month}`,
        value: rows,
        pristine,
        onRestore: (value) => {
            setRows(value);
            setDirty(value !== pristine);
        },
        enabled: canWrite,
        dirty,
    });

    const change = (next: (current: Meeting[]) => Meeting[]) => {
        setRows(next);
        setDirty(true);
    };
    const set = (key: number, patch: Partial<Meeting>) =>
        change((current) =>
            current.map((row) =>
                row._key === key ? { ...row, ...patch } : row,
            ),
        );
    const toggle = (row: Meeting, plan: Plan, day: number) =>
        set(row._key, { [plan]: toggled(row[plan], day) });
    const add = () =>
        change((current) => [
            ...current,
            {
                _key: Math.max(-1, ...current.map((row) => row._key)) + 1,
                uraian: null,
                target: '1',
                keterangan: null,
                rencana: [],
                realisasi: [],
            },
        ]);
    const remove = async (row: Meeting) => {
        if (await confirmDelete(`Hapus agenda "${row.uraian ?? 'kosong'}"?`)) {
            change((current) => current.filter((item) => item !== row));
        }
    };

    const save = () => {
        // An agenda that was added and left empty is not a mistake.
        const filled = rows.filter(
            (row) =>
                row.uraian?.trim() ||
                row.keterangan?.trim() ||
                row.rencana.length > 0 ||
                row.realisasi.length > 0,
        );

        if (filled.some((row) => !row.uraian?.trim())) {
            toast.error(
                'Belum disimpan: isi Agenda Meeting di baris yang sudah diberi tanggal atau keterangan.',
            );

            return;
        }

        setSaving(true);
        router.post(
            sheetRoutes.store(sheet.key).url,
            {
                ...filters,
                rows: filled.map((row) => ({
                    uraian: row.uraian,
                    target: row.target || null,
                    keterangan: row.keterangan || null,
                    rencana: row.rencana,
                    realisasi: row.realisasi,
                })),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) => {
                    const next = hydrate(
                        (page.props as unknown as MeetingProps).rows,
                    );
                    setPristine(next);
                    setRows(next);
                    setDirty(false);
                    setEditing(false);
                    draft.clear();
                },
                onError: (errors) => showValidationErrors(errors),
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <ProjectSheetFrame
            title={sheet.title}
            description={sheet.description}
            pageUrl={sheetRoutes.show(sheet.key).url}
            pdfUrl={sheetRoutes.pdf(sheet.key, { query: filters }).url}
            filters={filters}
            options={options}
            saved={saved}
            dirty={dirty}
            saving={saving}
            canSave={canWrite}
            onSave={save}
        >
            {compact ? (
                <div className="flex flex-col gap-3 p-4">
                    <TakenFrom period={takenFrom} canWrite={canWrite} />
                    <InputDraftNotice draft={draft} />
                    {canWrite && (editing || dirty) && (
                        <div className="grid grid-cols-2 gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={add}
                            >
                                <Plus className="size-4" /> Agenda
                            </Button>
                            <Button
                                type="button"
                                onClick={save}
                                disabled={saving || !(dirty || !saved)}
                            >
                                {saving ? (
                                    <Loader2 className="size-4 animate-spin" />
                                ) : (
                                    <Save className="size-4" />
                                )}
                                {saving ? 'Menyimpan…' : 'Simpan'}
                            </Button>
                        </div>
                    )}
                    <MobileTimelineForm
                        days={days}
                        rows={rows}
                        rowKey={(row) => row._key}
                        title={(row) => row.uraian ?? 'Agenda baru'}
                        isOn={(row, plan, day) =>
                            row[plan as Plan].includes(day)
                        }
                        onToggle={(row, plan, day) =>
                            toggle(row, plan as Plan, day)
                        }
                        categories={RENC_REAL}
                        details={(row) => (
                            <>
                                <TimelineField
                                    label="Agenda meeting"
                                    value={row.uraian ?? ''}
                                    onChange={(uraian) =>
                                        set(row._key, { uraian })
                                    }
                                />
                                <TimelineField
                                    label="Target sebulan"
                                    type="number"
                                    value={row.target ?? ''}
                                    onChange={(target) =>
                                        set(row._key, { target })
                                    }
                                />
                                <TimelineField
                                    label="Keterangan"
                                    value={row.keterangan ?? ''}
                                    onChange={(keterangan) =>
                                        set(row._key, { keterangan })
                                    }
                                />
                            </>
                        )}
                        summary={(row) =>
                            `Realisasi ${row.realisasi.length} dari target ${row.target ?? 0} · kinerja ${kinerja(row)}`
                        }
                        onRemove={remove}
                        readOnly={!canWrite}
                        editing={editing}
                        onEditingChange={setEditing}
                        empty="Belum ada agenda meeting."
                        emptyDay="Tidak ada meeting pada tanggal ini."
                    />
                </div>
            ) : (
                <>
                    <TakenFrom period={takenFrom} canWrite={canWrite} />
                    <InputDraftNotice draft={draft} />
                    <MeetingGrid
                        days={days}
                        rows={rows}
                        period={periodLabel(filters)}
                        canWrite={canWrite}
                        onSet={set}
                        onToggle={toggle}
                        onRemove={remove}
                        onAdd={add}
                    />
                </>
            )}
        </ProjectSheetFrame>
    );
}

/** The desktop sheet, drawn like the printed page: click a day to tick it. */
function MeetingGrid({
    days,
    rows,
    period,
    canWrite,
    onSet,
    onToggle,
    onRemove,
    onAdd,
}: {
    days: TimelineDay[];
    rows: Meeting[];
    period: string;
    canWrite: boolean;
    onSet: (key: number, patch: Partial<Meeting>) => void;
    onToggle: (row: Meeting, plan: Plan, day: number) => void;
    onRemove: (row: Meeting) => void;
    onAdd: () => void;
}) {
    return (
        <div className="overflow-hidden rounded-md border border-border bg-card">
            <div className="overflow-x-auto">
                <table
                    aria-label="Jadwal Meeting JPT"
                    className="excel-sheet w-full text-[11px]"
                >
                    <thead>
                        <tr>
                            <th rowSpan={2} className="w-9 px-1">
                                NO
                            </th>
                            <th rowSpan={2} className="min-w-52 px-2">
                                AGENDA MEETING
                            </th>
                            <th className="h-6 px-2 whitespace-nowrap uppercase">
                                {period}
                            </th>
                            {days.map((day) => (
                                <th
                                    key={day.day}
                                    className={cn(
                                        'h-6 min-w-[22px] p-0 font-medium',
                                        day.is_red && 'bg-red-200 text-red-800',
                                    )}
                                >
                                    {day.dow.slice(0, 2)}
                                </th>
                            ))}
                            <th rowSpan={2} className="w-14 px-1">
                                TARGET
                            </th>
                            <th rowSpan={2} className="w-14 px-1">
                                REALISASI
                            </th>
                            <th rowSpan={2} className="w-14 px-1">
                                KINERJA
                            </th>
                            <th rowSpan={2} className="min-w-36 px-2">
                                KETERANGAN
                            </th>
                            {canWrite && (
                                <th rowSpan={2} className="w-10" data-copy-skip>
                                    <span className="sr-only">Hapus</span>
                                </th>
                            )}
                        </tr>
                        <tr>
                            <th className="h-6 px-1">TANGGAL</th>
                            {days.map((day) => (
                                <th
                                    key={day.day}
                                    className={cn(
                                        'h-6 p-0',
                                        day.is_red && 'bg-red-200 text-red-800',
                                    )}
                                >
                                    {day.day}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.length === 0 && (
                            <tr>
                                <td
                                    colSpan={days.length + 8}
                                    className="px-3 py-8 text-center text-xs text-muted-foreground"
                                >
                                    Belum ada agenda meeting.
                                </td>
                            </tr>
                        )}
                        {rows.map((row, index) =>
                            PLANS.map((plan, line) => (
                                <tr key={`${row._key}-${plan.key}`}>
                                    {line === 0 && (
                                        <>
                                            <td
                                                rowSpan={2}
                                                className="bg-muted text-center font-semibold text-muted-foreground"
                                            >
                                                {index + 1}
                                            </td>
                                            <td
                                                rowSpan={2}
                                                className="font-semibold"
                                            >
                                                <textarea
                                                    aria-label={`Agenda meeting ${index + 1}`}
                                                    value={row.uraian ?? ''}
                                                    maxLength={300}
                                                    readOnly={!canWrite}
                                                    onChange={(event) =>
                                                        onSet(row._key, {
                                                            uraian: event.target
                                                                .value,
                                                        })
                                                    }
                                                    className={FIELD}
                                                />
                                            </td>
                                        </>
                                    )}
                                    <td className="h-7 px-2 text-center font-semibold">
                                        {plan.label}
                                    </td>
                                    {days.map((day) => {
                                        const on = row[plan.key].includes(
                                            day.day,
                                        );

                                        return (
                                            <td
                                                key={day.day}
                                                className={cn(
                                                    'h-7 p-0',
                                                    day.is_red &&
                                                        'bg-red-100 dark:bg-red-950',
                                                    on && plan.on,
                                                )}
                                            >
                                                <button
                                                    type="button"
                                                    disabled={!canWrite}
                                                    aria-pressed={on}
                                                    aria-label={`${plan.label} ${row.uraian ?? ''} tanggal ${day.day}`}
                                                    onClick={() =>
                                                        onToggle(
                                                            row,
                                                            plan.key,
                                                            day.day,
                                                        )
                                                    }
                                                    className="block size-full min-h-7 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary enabled:hover:bg-primary/20"
                                                />
                                            </td>
                                        );
                                    })}
                                    {line === 0 && (
                                        <>
                                            <td rowSpan={2}>
                                                <input
                                                    aria-label={`Target ${index + 1}`}
                                                    inputMode="numeric"
                                                    value={row.target ?? ''}
                                                    maxLength={2}
                                                    readOnly={!canWrite}
                                                    onChange={(event) =>
                                                        onSet(row._key, {
                                                            target: event.target.value.replace(
                                                                /\D/g,
                                                                '',
                                                            ),
                                                        })
                                                    }
                                                    className="h-full min-h-14 w-full bg-transparent text-center text-xs outline-none"
                                                />
                                            </td>
                                            <td
                                                rowSpan={2}
                                                className="text-center tabular-nums"
                                            >
                                                {row.realisasi.length}
                                            </td>
                                            <td
                                                rowSpan={2}
                                                className="text-center tabular-nums"
                                            >
                                                {kinerja(row)}
                                            </td>
                                            <td rowSpan={2}>
                                                <textarea
                                                    aria-label={`Keterangan ${index + 1}`}
                                                    value={row.keterangan ?? ''}
                                                    maxLength={300}
                                                    readOnly={!canWrite}
                                                    onChange={(event) =>
                                                        onSet(row._key, {
                                                            keterangan:
                                                                event.target
                                                                    .value,
                                                        })
                                                    }
                                                    className={FIELD}
                                                />
                                            </td>
                                            {canWrite && (
                                                <td
                                                    rowSpan={2}
                                                    className="text-center"
                                                    data-copy-skip
                                                >
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            onRemove(row)
                                                        }
                                                        title="Hapus agenda"
                                                        aria-label={`Hapus agenda ${index + 1}`}
                                                        className="inline-flex size-7 items-center justify-center rounded text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                    </button>
                                                </td>
                                            )}
                                        </>
                                    )}
                                </tr>
                            )),
                        )}
                    </tbody>
                </table>
            </div>
            {canWrite && (
                <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-t border-border p-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={onAdd}
                    >
                        <Plus className="size-4" />
                        Tambah Agenda
                    </Button>
                    <p className="text-xs text-muted-foreground">
                        Klik kotak tanggal untuk mengisi, klik lagi untuk
                        mengosongkan.
                    </p>
                </div>
            )}
        </div>
    );
}
