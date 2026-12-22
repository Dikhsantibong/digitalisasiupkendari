import { Eye, Pencil } from 'lucide-react';
import { cn } from '@/lib/utils';

/**
 * View / edit switch of the phone schedule layouts: the phone opens a
 * schedule read-only, and "Ubah Jadwal" switches to the input layout.
 * One slim segmented control (user, 2026-12-22 "boros tempat"): the active
 * edit segment turns amber, so no explanatory sentence is needed.
 */
export function MobileModeBar({
    editing,
    onChange,
}: {
    editing: boolean;
    onChange: (editing: boolean) => void;
}) {
    const segment =
        'flex h-9 min-w-0 items-center justify-center gap-1.5 rounded-lg text-[13px] font-medium transition-colors';

    return (
        <div
            role="group"
            aria-label="Mode jadwal"
            className="grid grid-cols-2 gap-1 rounded-xl border border-border bg-muted/50 p-1"
        >
            <button
                type="button"
                aria-pressed={!editing}
                onClick={() => onChange(false)}
                className={cn(
                    segment,
                    editing
                        ? 'text-muted-foreground active:bg-background/60'
                        : 'bg-background text-foreground shadow-xs',
                )}
            >
                <Eye className="size-4 shrink-0" />
                Lihat Jadwal
            </button>
            <button
                type="button"
                aria-pressed={editing}
                onClick={() => onChange(true)}
                className={cn(
                    segment,
                    editing
                        ? 'bg-amber-100 text-amber-900 shadow-xs ring-1 ring-amber-300 dark:bg-amber-500/15 dark:text-amber-200 dark:ring-amber-500/40'
                        : 'text-muted-foreground active:bg-background/60',
                )}
            >
                <Pencil className="size-4 shrink-0" />
                Ubah Jadwal
            </button>
        </div>
    );
}
