import { CheckCheck } from 'lucide-react';
import type { ReactNode } from 'react';
import { ChoiceChips } from '@/components/mobile/choice-chips';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';

type RowData = Record<string, string | null>;

const CODE_TONE = (code: string) =>
    code === 'N'
        ? 'border-emerald-600 bg-emerald-600 text-white'
        : 'border-rose-600 bg-rose-600 text-white';

/** Ya / Tidak / N/A ticks of a checklist row as a code: N (Ya), T (Tidak), NA, ''. */
const codeOf = (row: RowData) =>
    row.ya === '1' ? 'N' : row.tidak === '1' ? 'T' : row.na === '1' ? 'NA' : '';

/**
 * Phone checklist of the Patrol Check Predictive Maintenance (PdM), the
 * operator Patrol Check layout (user, 2026-12-03): items grouped per
 * Area/Objek, each a compact line with "✓ Normal / ✗ Tidak Normal" (= Ya /
 * Tidak), "Semua Normal" per page, and the Temuan / Keterangan box only once
 * an item is Tidak Normal. Writes the same ya / tidak / na / temuan cells as
 * the desktop table; identity and footer fields stay above / below.
 */
export function PdmPatrolCheckMobile({
    rows,
    canWrite,
    onChange,
    header,
    footer,
}: {
    rows: RowData[];
    canWrite: boolean;
    /** Replaces the cells of one checklist row (the page marks the form dirty). */
    onChange: (index: number, patch: RowData) => void;
    header: ReactNode;
    footer: ReactNode;
}) {
    const groups = rows.reduce<
        { area: string; entries: { row: RowData; index: number }[] }[]
    >((list, row, index) => {
        const area = (row.area ?? '').trim() || 'Lainnya';
        const last = list[list.length - 1];

        if (last && last.area === area) {
            last.entries.push({ row, index });
        } else {
            list.push({ area, entries: [{ row, index }] });
        }

        return list;
    }, []);
    const named = rows.filter((row) => (row.item ?? '').trim() !== '');
    const normal = named.filter((row) => codeOf(row) === 'N').length;
    const trouble = named.filter((row) => codeOf(row) === 'T').length;

    const setCode = (index: number, code: string) =>
        onChange(index, {
            ya: code === 'N' ? '1' : null,
            tidak: code === 'T' ? '1' : null,
            na: null,
        });

    return (
        <>
            {header}

            <div className="flex items-center justify-between gap-2 rounded-xl border border-primary/20 bg-primary/5 px-3 py-2">
                <div className="min-w-0">
                    <p className="text-[13px] font-semibold text-foreground">
                        Checklist Patrol PdM
                    </p>
                    <p className="text-[11px] text-muted-foreground">
                        {normal + trouble}/{named.length} diperiksa · {normal}{' '}
                        normal · {trouble} tidak normal
                    </p>
                </div>
                {canWrite && (
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            rows.forEach((row, index) => {
                                if (
                                    (row.item ?? '').trim() !== '' &&
                                    codeOf(row) === ''
                                ) {
                                    setCode(index, 'N');
                                }
                            })
                        }
                        className="shrink-0 border-emerald-600/40 text-emerald-700 dark:text-emerald-400"
                    >
                        <CheckCheck className="size-4" />
                        Semua Normal
                    </Button>
                )}
            </div>

            {groups.map((group) => (
                <div
                    key={`${group.area}-${group.entries[0].index}`}
                    className="list-rise flex flex-col gap-2 rounded-xl border border-border bg-card p-3"
                >
                    <p className="text-[12px] font-semibold tracking-wide text-muted-foreground uppercase">
                        {group.area}
                    </p>
                    {group.entries.map(({ row, index }) => {
                        const code = codeOf(row);

                        return (
                            <div
                                key={index}
                                className="flex flex-col gap-2 border-t border-border pt-2 first-of-type:border-t-0 first-of-type:pt-0"
                            >
                                <div className="flex items-center justify-between gap-3">
                                    <div className="min-w-0 flex-1">
                                        <p className="text-[13.5px] text-foreground">
                                            {row.item || '—'}
                                        </p>
                                        {row.standar && (
                                            <p className="text-[11.5px] text-muted-foreground">
                                                Standar: {row.standar}
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex shrink-0 flex-col items-end gap-1">
                                        <ChoiceChips
                                            options={['N', 'T']}
                                            labels={{ N: '✓', T: '✗' }}
                                            value={code}
                                            onChange={(next) =>
                                                setCode(index, next)
                                            }
                                            disabled={!canWrite}
                                            tone={CODE_TONE}
                                        />
                                        {code === 'NA' && (
                                            <span className="text-[10.5px] text-muted-foreground">
                                                Tercatat N/A
                                            </span>
                                        )}
                                    </div>
                                </div>
                                {code === 'T' && (
                                    <label className="flex flex-col gap-1 rounded-lg border border-rose-300 bg-rose-50/70 p-2.5 text-[12px] font-medium text-rose-800 dark:border-rose-700/60 dark:bg-rose-950/30 dark:text-rose-200">
                                        Temuan / keterangan tidak normal
                                        <Textarea
                                            value={row.temuan ?? ''}
                                            onChange={(e) =>
                                                onChange(index, {
                                                    temuan:
                                                        e.target.value === ''
                                                            ? null
                                                            : e.target.value,
                                                })
                                            }
                                            rows={2}
                                            disabled={!canWrite}
                                            placeholder="Jelaskan temuan / kenapa tidak normal…"
                                            className="bg-background text-[13px] font-normal text-foreground"
                                        />
                                    </label>
                                )}
                            </div>
                        );
                    })}
                </div>
            ))}

            <p className="px-0.5 text-[11.5px] text-muted-foreground">
                ✓ Normal = Ya (sesuai standar) · ✗ Tidak Normal = Tidak (tulis
                temuan).
            </p>

            {footer}
        </>
    );
}
