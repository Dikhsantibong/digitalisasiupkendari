import { CheckCheck, ChevronDown, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ChoiceChips } from '@/components/mobile/choice-chips';
import { DayStrip } from '@/components/mobile/day-strip';
import { MobileEntryList } from '@/components/mobile/entry-flow';
import {
    EntryBadge,
    MobileEntryCard,
    MobileFormScreen,
} from '@/components/mobile/entry-screen';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { FormColumn, FormRow, FormValue } from '@/lib/logistik-form-excel';

const DAY_KEY = /^d(\d+)_(n|t)$/;
const DOW = ['MG', 'SN', 'SL', 'RB', 'KM', 'JM', 'SB'];
const CODE_TONE = (code: string) =>
    code === 'N'
        ? 'border-emerald-600 bg-emerald-600 text-white'
        : 'border-rose-600 bg-rose-600 text-white';

/** The date and result of an N / T column (`d5_n`), null for any other column. */
export const dayOfColumn = (column: FormColumn) => {
    const match = DAY_KEY.exec(column.key);

    return match ? { day: Number(match[1]), code: match[2] } : null;
};

/** True for a Logistik form with one N / T tick pair per date (Inventaris Lainnya). */
export const isDailyCheckForm = (columns: FormColumn[]) =>
    columns.some((column) => DAY_KEY.test(column.key));

/**
 * Phone layout of a Logistik form ticked N / T per date (Laporan Inventaris
 * Lainnya) — the Patrol Check entry flow (user, 2026-12-03): a list of the
 * checked dates → a form screen per date with the date strip, "Semua Normal"
 * and one line per item (N / T chips); the item's own fields (uraian, merek,
 * jumlah, satuan, target) fold open under it. Same rows & save as the table.
 */
export function LogistikDailyCheckFormMobile({
    title,
    columns,
    rows,
    sectionKey,
    month,
    year,
    periodLabel,
    canWrite,
    dirty,
    saving,
    onSetValue,
    onAddRow,
    onRemoveRow,
    onSave,
}: {
    title: string;
    columns: FormColumn[];
    rows: FormRow[];
    sectionKey: string;
    month: number;
    year: number;
    periodLabel: string;
    canWrite: boolean;
    dirty: boolean;
    saving: boolean;
    onSetValue: (index: number, key: string, value: FormValue) => void;
    onAddRow: (section: string) => void;
    onRemoveRow: (index: number) => void;
    onSave: (done?: () => void) => void;
}) {
    const daysInMonth = new Date(year, month, 0).getDate();
    const formDays = Array.from(
        new Set(
            columns
                .map((column) => DAY_KEY.exec(column.key)?.[1])
                .filter((day): day is string => !!day)
                .map(Number),
        ),
    ).filter((day) => day <= daysInMonth);
    const detailColumns = columns.filter(
        (column) =>
            !DAY_KEY.test(column.key) &&
            ['text', 'textarea', 'number'].includes(column.type),
    );
    const nameKey = detailColumns[0]?.key ?? 'uraian';

    const today = new Date();
    const [formOpen, setFormOpen] = useState(false);
    const [selected, setSelected] = useState(() =>
        today.getFullYear() === year &&
        today.getMonth() + 1 === month &&
        formDays.includes(today.getDate())
            ? today.getDate()
            : (formDays[0] ?? 1),
    );
    const [openItem, setOpenItem] = useState<number | null>(null);

    const isTicked = (value: FormValue | undefined) =>
        String(value ?? '') === '1';
    const codeOf = (row: FormRow, day: number) =>
        isTicked(row.data[`d${day}_n`])
            ? 'N'
            : isTicked(row.data[`d${day}_t`])
              ? 'T'
              : '';
    const setCode = (index: number, day: number, code: string) => {
        onSetValue(index, `d${day}_n`, code === 'N' ? 1 : null);
        onSetValue(index, `d${day}_t`, code === 'T' ? 1 : null);
    };
    const nameOf = (row: FormRow) => String(row.data[nameKey] ?? '').trim();
    const itemIndexes = rows
        .map((row, index) =>
            nameOf(row) !== '' || index === openItem ? index : -1,
        )
        .filter((index) => index >= 0);
    const named = rows.filter((row) => nameOf(row) !== '').length;
    const checkedDays = formDays.filter((day) =>
        rows.some((row) => codeOf(row, day) !== ''),
    );
    const dateLabel = (day: number) =>
        `${DOW[new Date(year, month - 1, day).getDay()]}, ${day} ${periodLabel}`;
    const isRed = (day: number) =>
        [0, 6].includes(new Date(year, month - 1, day).getDay());

    if (!formOpen) {
        return (
            <MobileEntryList
                heading={`Pemeriksaan ${periodLabel}`}
                count={checkedDays.length}
                empty={`Belum ada pemeriksaan ${periodLabel}. Tekan Tambah untuk mengisi.`}
                canWrite={canWrite}
                onAdd={() => {
                    if (
                        today.getFullYear() === year &&
                        today.getMonth() + 1 === month &&
                        formDays.includes(today.getDate())
                    ) {
                        setSelected(today.getDate());
                    }

                    setFormOpen(true);
                }}
                onSave={() => onSave()}
                saving={saving}
                dirty={dirty}
            >
                {checkedDays.map((day) => {
                    const trouble = rows.filter(
                        (row) => codeOf(row, day) === 'T',
                    ).length;
                    const normal = rows.filter(
                        (row) => codeOf(row, day) === 'N',
                    ).length;

                    return (
                        <MobileEntryCard
                            key={day}
                            title={dateLabel(day)}
                            badge={
                                <EntryBadge
                                    tone={trouble > 0 ? 'danger' : 'done'}
                                >
                                    {trouble > 0 ? `${trouble} T` : 'Normal'}
                                </EntryBadge>
                            }
                            meta={[
                                ['Normal', `${normal} item`],
                                ['Diperiksa', `${normal + trouble}/${named}`],
                            ]}
                            onClick={() => {
                                setSelected(day);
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
            title={dateLabel(selected)}
            subtitle={title}
            onBack={() => setFormOpen(false)}
            canWrite={canWrite}
            onSave={() => onSave(() => setFormOpen(false))}
            saving={saving}
            saveDisabled={!dirty}
        >
            <DayStrip
                items={formDays.map((day) => ({
                    key: String(day),
                    label: String(day),
                    sub: DOW[new Date(year, month - 1, day).getDay()],
                    isRed: isRed(day),
                    done: rows.some((row) => codeOf(row, day) !== ''),
                }))}
                value={String(selected)}
                onChange={(key) => setSelected(Number(key))}
            />

            <div className="flex items-center justify-between gap-2 px-0.5">
                <p className="text-[13px] font-semibold text-foreground">
                    {dateLabel(selected)}
                </p>
                {canWrite && (
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            rows.forEach((row, index) => {
                                if (
                                    nameOf(row) !== '' &&
                                    codeOf(row, selected) !== 'N'
                                ) {
                                    setCode(index, selected, 'N');
                                }
                            })
                        }
                        className="border-emerald-600/40 text-emerald-700 dark:text-emerald-400"
                    >
                        <CheckCheck className="size-4" />
                        Semua Normal
                    </Button>
                )}
            </div>

            <div className="flex flex-col gap-2 rounded-xl border border-border bg-card p-3">
                <p className="text-[12px] font-semibold tracking-wide text-muted-foreground uppercase">
                    Uraian inventaris
                </p>
                {itemIndexes.map((index, number) => {
                    const row = rows[index];
                    const name = nameOf(row);
                    const open = openItem === index;
                    const meta = detailColumns
                        .slice(1)
                        .filter((column) => column.key !== 'target')
                        .map((column) =>
                            String(row.data[column.key] ?? '').trim(),
                        )
                        .filter(Boolean)
                        .join(' · ');

                    return (
                        <div
                            key={index}
                            className="flex flex-col gap-2 border-t border-border pt-2 first-of-type:border-t-0 first-of-type:pt-0"
                        >
                            <div className="flex items-center justify-between gap-3">
                                <button
                                    type="button"
                                    onClick={() =>
                                        setOpenItem(open ? null : index)
                                    }
                                    className="flex min-w-0 flex-1 items-start gap-1 text-left"
                                >
                                    <span className="min-w-0">
                                        <span className="block text-[13.5px] text-foreground">
                                            <span className="mr-1 text-muted-foreground">
                                                {number + 1}.
                                            </span>
                                            {name || 'Item baru'}
                                        </span>
                                        {meta && (
                                            <span className="block text-[11.5px] text-muted-foreground">
                                                {meta}
                                            </span>
                                        )}
                                    </span>
                                    <ChevronDown
                                        className={`mt-0.5 size-3.5 shrink-0 text-muted-foreground transition ${open ? 'rotate-180' : ''}`}
                                    />
                                </button>
                                <ChoiceChips
                                    options={['N', 'T']}
                                    value={codeOf(row, selected)}
                                    onChange={(next) =>
                                        setCode(index, selected, next)
                                    }
                                    disabled={!canWrite || name === ''}
                                    tone={CODE_TONE}
                                />
                            </div>

                            {open && (
                                <div className="grid grid-cols-2 gap-2 rounded-lg bg-muted/40 p-2.5">
                                    {detailColumns.map((column, i) => (
                                        <label
                                            key={column.key}
                                            className={`flex flex-col gap-1 text-[11.5px] text-muted-foreground ${i === 0 ? 'col-span-2' : ''}`}
                                        >
                                            {column.label}
                                            <Input
                                                type={
                                                    column.type === 'number'
                                                        ? 'number'
                                                        : 'text'
                                                }
                                                inputMode={
                                                    column.type === 'number'
                                                        ? 'numeric'
                                                        : undefined
                                                }
                                                value={String(
                                                    row.data[column.key] ?? '',
                                                )}
                                                onChange={(e) =>
                                                    onSetValue(
                                                        index,
                                                        column.key,
                                                        column.type ===
                                                            'number' &&
                                                            e.target.value !==
                                                                ''
                                                            ? Number(
                                                                  e.target
                                                                      .value,
                                                              )
                                                            : e.target.value ||
                                                                  null,
                                                    )
                                                }
                                                disabled={!canWrite}
                                                className="h-9 bg-background text-[13px]"
                                            />
                                        </label>
                                    ))}
                                    {canWrite && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => {
                                                setOpenItem(null);
                                                onRemoveRow(index);
                                            }}
                                            className="col-span-2 gap-1.5 justify-self-start text-destructive"
                                        >
                                            <Trash2 className="size-4" />
                                            Hapus item
                                        </Button>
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
                    onClick={() => {
                        setOpenItem(
                            rows
                                .map((row) => row.section)
                                .lastIndexOf(sectionKey) + 1,
                        );
                        onAddRow(sectionKey);
                    }}
                    className="gap-1.5 self-start text-primary"
                >
                    <Plus className="size-4" />
                    Tambah item inventaris
                </Button>
            )}
        </MobileFormScreen>
    );
}
