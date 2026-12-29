import { Check, ChevronsUpDown, Search } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

export type MultiSelectOption<V extends string | number> = {
    value: V;
    label: string;
    detail?: string | null;
};

/** Longer lists are searched, not scrolled: the rest shows while typing. */
const MOST_SHOWN = 80;

/**
 * Several choices from a list in one line: a dropdown with a search box and
 * ticks that stays open while choosing.
 */
export function MultiSelect<V extends string | number>({
    id,
    options,
    value,
    onChange,
    placeholder,
    searchPlaceholder = 'Cari…',
    invalid = false,
}: {
    id?: string;
    options: MultiSelectOption<V>[];
    value: V[];
    onChange: (value: V[]) => void;
    /** What it means when nothing is chosen: "Semua unit". */
    placeholder: string;
    searchPlaceholder?: string;
    invalid?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    // What was chosen when the list opened stands on top, and does not jump while ticking.
    const [first, setFirst] = useState<V[]>([]);
    const search = useRef<HTMLInputElement>(null);

    const gone = value
        .filter((chosen) => !options.some((option) => option.value === chosen))
        .map((chosen) => ({
            value: chosen,
            label: 'Tidak aktif lagi',
            detail: 'hapus centangnya',
        }));
    const all: MultiSelectOption<V>[] = [...gone, ...options];
    const needle = query.trim().toLowerCase();
    const found = (
        needle === ''
            ? [
                  ...all.filter((option) => first.includes(option.value)),
                  ...all.filter((option) => !first.includes(option.value)),
              ]
            : all.filter((option) =>
                  `${option.label} ${option.detail ?? ''}`
                      .toLowerCase()
                      .includes(needle),
              )
    ).slice(0, MOST_SHOWN);

    const chosen = value.map(
        (item) => all.find((option) => option.value === item)?.label ?? '',
    );

    const toggle = (item: V) =>
        onChange(
            value.includes(item)
                ? value.filter((other) => other !== item)
                : [...value, item],
        );

    return (
        <DropdownMenu
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                setQuery('');
                setFirst(value);

                // Typing searches at once; on a phone the keyboard would cover the list.
                if (next && window.matchMedia('(min-width: 768px)').matches) {
                    window.setTimeout(() => search.current?.focus());
                }
            }}
        >
            <DropdownMenuTrigger asChild>
                <button
                    id={id}
                    type="button"
                    aria-invalid={invalid || undefined}
                    className="flex h-10 w-full min-w-0 cursor-pointer items-center gap-2 rounded-md border border-input bg-transparent px-3 text-left text-sm outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring aria-invalid:border-destructive md:h-9"
                >
                    <span
                        className={cn(
                            'min-w-0 flex-1 truncate',
                            value.length === 0 && 'text-muted-foreground',
                        )}
                    >
                        {value.length === 0 ? placeholder : chosen.join(', ')}
                    </span>
                    {value.length > 1 && (
                        <span className="shrink-0 rounded bg-muted px-1.5 text-xs text-muted-foreground tabular-nums">
                            {value.length}
                        </span>
                    )}
                    <ChevronsUpDown className="size-3.5 shrink-0 text-muted-foreground" />
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="start"
                collisionPadding={8}
                className="w-(--radix-dropdown-menu-trigger-width) min-w-64 p-0"
            >
                {/* A menu jumps to an item with each letter and blocks Tab; Escape still closes it. */}
                <div
                    onKeyDown={(e) => e.key !== 'Escape' && e.stopPropagation()}
                >
                    {options.length > 8 && (
                        <div className="relative border-b border-border p-2">
                            <Search className="pointer-events-none absolute top-1/2 left-4 size-3.5 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                ref={search}
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder={searchPlaceholder}
                                aria-label={searchPlaceholder}
                                className="h-9 pl-8 md:h-8"
                            />
                        </div>
                    )}
                    <div className="max-h-60 overflow-y-auto p-1">
                        {found.map((option) => {
                            const ticked = value.includes(option.value);

                            return (
                                <button
                                    key={option.value}
                                    type="button"
                                    role="menuitemcheckbox"
                                    aria-checked={ticked}
                                    onClick={() => toggle(option.value)}
                                    className="flex min-h-10 w-full cursor-pointer items-center gap-2 rounded-sm px-2 py-1.5 text-left text-[13px] outline-none hover:bg-accent focus-visible:bg-accent md:min-h-0"
                                >
                                    <span
                                        className={cn(
                                            'flex size-4 shrink-0 items-center justify-center rounded-[4px] border',
                                            ticked
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'border-input',
                                        )}
                                    >
                                        {ticked && <Check className="size-3" />}
                                    </span>
                                    <span className="min-w-0 flex-1 leading-snug">
                                        <span className="block truncate">
                                            {option.label}
                                        </span>
                                        {option.detail && (
                                            <span className="block truncate text-xs text-muted-foreground">
                                                {option.detail}
                                            </span>
                                        )}
                                    </span>
                                </button>
                            );
                        })}
                        {found.length === 0 && (
                            <p className="px-2 py-4 text-center text-[13px] text-muted-foreground">
                                Tidak ada yang cocok.
                            </p>
                        )}
                        {found.length === MOST_SHOWN && (
                            <p className="px-2 py-1.5 text-xs text-muted-foreground">
                                Ketik nama untuk melihat yang lain.
                            </p>
                        )}
                    </div>
                    {value.length > 0 && (
                        <div className="border-t border-border p-1">
                            <button
                                type="button"
                                onClick={() => onChange([])}
                                className="w-full cursor-pointer rounded-sm px-2 py-2 text-left text-[13px] text-muted-foreground hover:bg-accent hover:text-foreground md:py-1.5"
                            >
                                Hapus semua pilihan
                            </button>
                        </div>
                    )}
                </div>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
