import { router } from '@inertiajs/react';
import { CheckCircle2, Copy } from 'lucide-react';
import { useState } from 'react';
import type { FocusEvent, KeyboardEvent, MouseEvent, ReactNode } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { confirmAction } from '@/lib/confirm-dialog';
import { editableControl, tableGrid } from '@/lib/sheet-clipboard';
import { cn } from '@/lib/utils';

/** Colour of the chosen chip on the phone: red for what needs follow-up. */
export const choiceTone = (attention: boolean, neutral = false): string =>
    neutral
        ? 'border-slate-600 bg-slate-600 text-white'
        : attention
          ? 'border-rose-600 bg-rose-600 text-white'
          : 'border-emerald-600 bg-emerald-600 text-white';

const twoDigits = (value: number) => String(value).padStart(2, '0');

/** Today, when it falls in the month of the form; otherwise the date stays to be picked. */
function defaultDate(month: number, year: number): string {
    const now = new Date();

    return now.getFullYear() === year && now.getMonth() + 1 === month
        ? `${year}-${twoDigits(month)}-${twoDigits(now.getDate())}`
        : '';
}

/**
 * Shortcuts to fill a Formulir Project K3 (user, 2026-12-28: "inputannya sangat
 * user friendly"): start from the previous saved period, one date for every
 * row, and the good answer everywhere so only the exceptions are picked. The
 * two fills touch empty cells only. Nothing is stored until Simpan.
 */
export function FormulirTools<TCopy>({
    filters,
    copyFrom,
    dirty,
    onCopy,
    onFillDate,
    goodAnswers = [],
    onFillGood,
}: {
    filters: { month: number; year: number };
    /** Label of the previous saved period; null when there is none or this period is saved. */
    copyFrom: string | null;
    dirty: boolean;
    onCopy: (copy: TCopy) => void;
    /** Fills the empty dates and returns how many; absent when the form has none. */
    onFillDate?: (date: string) => number;
    /** The answers the button sets, e.g. Baik and Sesuai; none hides it. */
    goodAnswers?: string[];
    onFillGood?: () => number;
}) {
    const compact = useCompactLayout();
    const [date, setDate] = useState<string>(() =>
        defaultDate(filters.month, filters.year),
    );
    const [loading, setLoading] = useState<boolean>(false);

    const copy = async () => {
        if (
            dirty &&
            !(await confirmAction({
                title: 'Ganti isian di layar?',
                description: `Isian yang belum disimpan akan diganti dengan data ${copyFrom}.`,
                confirmLabel: 'Ganti',
                destructive: true,
            }))
        ) {
            return;
        }

        setLoading(true);
        router.reload({
            only: ['salinan'],
            onSuccess: (page) => {
                const data = page.props.salinan as TCopy | null | undefined;

                if (!data) {
                    toast.info('Belum ada periode sebelumnya yang tersimpan.');

                    return;
                }

                onCopy(data);
                toast.success(
                    `Isian ${copyFrom} disalin. Sesuaikan, lalu Simpan.`,
                );
            },
            onError: () => toast.error('Gagal menyalin periode sebelumnya.'),
            onFinish: () => setLoading(false),
        });
    };

    const report = (filled: number, what: string) =>
        filled > 0
            ? toast.success(`${filled} ${what} diisi. Ubah yang berbeda.`)
            : toast.info(`Semua ${what} sudah terisi.`);

    const buttonClass = cn('gap-1.5', compact && 'h-9 w-full text-xs');

    return (
        <>
            {copyFrom && (
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={copy}
                    disabled={loading}
                    title="Daftar item dan data tetap tersalin; hasil pemeriksaan diisi baru"
                    className={buttonClass}
                >
                    <Copy className="size-4" />
                    {loading ? 'Menyalin…' : `Salin dari ${copyFrom}`}
                </Button>
            )}
            {onFillDate && (
                <div className="flex items-center gap-2">
                    <Input
                        type="date"
                        value={date}
                        onChange={(event) => setDate(event.target.value)}
                        aria-label="Tanggal pemeriksaan untuk semua baris"
                        className={
                            compact ? 'h-9 min-w-0 flex-1 text-xs' : 'h-8 w-40'
                        }
                    />
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => report(onFillDate(date), 'tanggal')}
                        disabled={date === ''}
                        title="Mengisi tanggal yang masih kosong"
                        className={compact ? 'h-9 text-xs' : undefined}
                    >
                        Isi Tanggal Semua
                    </Button>
                </div>
            )}
            {onFillGood && goodAnswers.length > 0 && (
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => report(onFillGood(), 'pilihan')}
                    title="Mengisi pilihan yang masih kosong"
                    className={buttonClass}
                >
                    <CheckCircle2 className="size-4" />
                    Setel Semua {goodAnswers.join(' & ')}
                </Button>
            )}
        </>
    );
}

type TextField = HTMLInputElement | HTMLTextAreaElement;

const textField = (target: EventTarget): TextField | null =>
    target instanceof HTMLTextAreaElement || target instanceof HTMLInputElement
        ? target
        : null;

/** An empty cell prints "-": it is selected so typing replaces it. */
const selectDash = (event: FocusEvent | MouseEvent) => {
    const field = textField(event.target);

    if (field && field.type !== 'date' && field.value.trim() === '-') {
        field.select();
    }
};

/** Enter, ↓ and ↑ go to the same column of the next row, like InputSheet. */
const moveInColumn = (event: KeyboardEvent) => {
    const field = textField(event.target);
    const cell = field?.closest<HTMLTableCellElement>('td');
    const table = cell?.closest('table');

    if (!field || !cell || !table || event.nativeEvent.isComposing) {
        return;
    }

    let step = 0;

    if (event.key === 'Enter') {
        step = event.shiftKey ? -1 : 1;
    } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        // A date field uses the arrows itself; a wrapped text moves its caret first.
        if (field.type === 'date') {
            return;
        }

        const down = event.key === 'ArrowDown';
        const passed = down
            ? field.value.slice(field.selectionEnd ?? 0)
            : field.value.slice(0, field.selectionStart ?? 0);

        if (passed.trim() !== '') {
            return;
        }

        step = down ? 1 : -1;
    }

    if (step === 0) {
        return;
    }

    event.preventDefault();
    const grid = tableGrid(table);
    const position = grid.position(cell);

    if (!position) {
        return;
    }

    for (
        let row = position.row + step;
        row >= 0 && row < grid.rows;
        row += step
    ) {
        const next = grid.at(row, position.col);
        const control = next ? editableControl(next) : null;

        if (
            control instanceof HTMLInputElement ||
            control instanceof HTMLTextAreaElement
        ) {
            control.focus();
            control.select();

            return;
        }
    }
};

/** Typing helpers for the tables and fields inside. */
export function FormulirKeys({ children }: { children: ReactNode }) {
    return (
        <div
            className="contents"
            onFocus={selectDash}
            onClick={selectDash}
            onKeyDown={moveInColumn}
        >
            {children}
        </div>
    );
}
