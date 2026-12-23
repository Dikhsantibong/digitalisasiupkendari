import { X } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { InputSheet } from '@/components/input-sheet';
import { Button } from '@/components/ui/button';
import type { SheetPatch, SheetProblems } from '@/hooks/use-input-sheet';
import { sheetProblem } from '@/lib/input-sheet';
import type { SheetColumn } from '@/lib/input-sheet';

/** One material / jasa line of a waiting WO (WO Waiting Material dan Jasa, A17). */
export type WoMaterial = {
    description: string | null;
    stockcode: string | null;
    amount: string | null;
};

type MaterialRow = WoMaterial & { _key: number };

const COLUMNS: SheetColumn[] = [
    {
        key: 'description',
        label: 'Uraian Material / Jasa',
        type: 'multiline',
        width: 280,
        maxLength: 255,
    },
    {
        key: 'stockcode',
        label: 'Stockcode',
        type: 'text',
        width: 180,
        maxLength: 100,
    },
    {
        key: 'amount',
        label: 'Jumlah',
        type: 'text',
        width: 140,
        maxLength: 50,
        center: true,
    },
];

/** The most lines a WO takes (WorkOrderController::store). */
const MAX_LINES = 50;

const blank = (key: number): MaterialRow => ({
    _key: key,
    description: null,
    stockcode: null,
    amount: null,
});

const lineProblems = (line: WoMaterial): Record<string, string> =>
    Object.fromEntries(
        COLUMNS.flatMap((column) => {
            const message = sheetProblem(
                column,
                line[column.key as keyof WoMaterial],
            );

            return message ? [[column.key, message]] : [];
        }),
    );

/** Lines that hold something. */
export const filledMaterials = (lines: WoMaterial[]): WoMaterial[] =>
    lines.filter((line) =>
        [line.description, line.stockcode, line.amount].some(
            (value) => (value ?? '').trim() !== '',
        ),
    );

/** Why the lines of a WO cannot be saved, or null. */
export function materialProblem(lines: WoMaterial[]): string | null {
    if (filledMaterials(lines).length > MAX_LINES) {
        return `Material/Jasa maksimal ${MAX_LINES} baris per WO`;
    }

    return (
        lines.flatMap((line) => Object.values(lineProblems(line)))[0] ?? null
    );
}

/**
 * The material / jasa lines of one WO, under the Work Order sheet: the same
 * Excel-style sheet, instead of a dialog. Saved together with the WO.
 */
export function WoMaterialSheet({
    title,
    lines,
    canWrite,
    onChange,
    onClose,
}: {
    title: string;
    lines: WoMaterial[];
    canWrite: boolean;
    onChange: (lines: WoMaterial[]) => void;
    onClose: () => void;
}) {
    const ref = useRef<HTMLElement>(null);

    useEffect(() => {
        ref.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }, []);

    const rows: MaterialRow[] = lines.map((line, index) => ({
        ...line,
        _key: index,
    }));
    const problems: SheetProblems = new Map(
        rows.flatMap((row) => {
            const found = lineProblems(row);

            return Object.keys(found).length > 0 ? [[row._key, found]] : [];
        }),
    );

    const patch = (changes: SheetPatch) => {
        const next = [...lines];

        [...changes.entries()]
            .sort(([a], [b]) => a - b)
            .forEach(([key, values]) => {
                next[key] = {
                    ...(next[key] ?? {
                        description: null,
                        stockcode: null,
                        amount: null,
                    }),
                    ...values,
                };
            });
        onChange(next);
    };

    return (
        <section ref={ref} className="flex scroll-mb-4 flex-col gap-2">
            <div className="flex items-center justify-between gap-3">
                <h2 className="text-sm font-semibold text-foreground">
                    Material / Jasa — {title}
                </h2>
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    onClick={onClose}
                    className="gap-1.5 text-muted-foreground"
                >
                    <X className="size-4" />
                    Tutup
                </Button>
            </div>
            <InputSheet
                label={`Material / Jasa ${title}`}
                columns={COLUMNS}
                rows={rows}
                nextKey={rows.length}
                blank={blank}
                canWrite={canWrite}
                problems={problems}
                onPatch={patch}
                onRemove={(key) =>
                    onChange(lines.filter((_, index) => index !== key))
                }
                blankRows={3}
                empty="Belum ada material / jasa."
            />
        </section>
    );
}
