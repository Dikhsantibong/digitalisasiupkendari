import { Plus, Trash2 } from 'lucide-react';
import { Fragment } from 'react';
import type { ClipboardEvent, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/** Spreadsheet look of the Operasi input sheets (black grid, yellow headers). */
const xlTh =
    'border border-black bg-yellow-200 px-1.5 py-1.5 text-center text-[11px] font-bold text-black uppercase dark:border-white dark:bg-yellow-800 dark:text-yellow-50';
const xlTd = 'h-8 border border-black p-0 dark:border-white/60';
const xlInput =
    'h-8 w-full bg-transparent px-2 text-xs outline-none focus:bg-yellow-50 focus:ring-0 dark:focus:bg-yellow-950/40';

export type SheetColumn<R> = {
    key: keyof R & string;
    label: string;
    type?: 'text' | 'date' | 'number' | 'select' | 'readonly';
    /** For `select`: the choices (an empty choice is always offered). */
    options?: (string | { value: string; label: string })[];
    /** Extra classes for the header & cells, e.g. a width. */
    className?: string;
    placeholder?: string;
    /** Read-only cell content (computed values such as % kesiapan). */
    render?: (row: R, index: number) => ReactNode;
};

/**
 * Desktop K3 input sheet edited like Excel (user, 2026-12-05), the same way as
 * the Operasi input tables: every cell is an input, Tambah Baris adds a row,
 * the trash button removes a row at once (no confirm — nothing is stored until
 * Simpan), and a block copied from Excel can be pasted from any cell.
 */
export function K3InputSheet<R>({
    columns,
    rows,
    rowKey,
    canWrite,
    onCellChange,
    onRemove,
    onAdd,
    addLabel = 'Tambah Baris',
    groupOf,
    onAddToGroup,
    empty = 'Belum ada data. Tekan Tambah Baris untuk mengisi.',
    footer,
}: {
    columns: SheetColumn<R>[];
    rows: R[];
    rowKey: (row: R, index: number) => string | number;
    canWrite: boolean;
    onCellChange: (index: number, key: keyof R & string, value: string) => void;
    onRemove?: (index: number) => void;
    onAdd?: () => void;
    addLabel?: string;
    /** Rows are shown under a heading per group (kept in the given order). */
    groupOf?: (row: R) => string;
    onAddToGroup?: (group: string) => void;
    empty?: ReactNode;
    footer?: ReactNode;
}) {
    const editable = columns.filter(
        (column) => column.type !== 'readonly' && !column.render,
    );
    const colSpan = columns.length + 1 + (canWrite && onRemove ? 1 : 0);

    /** Paste a block from Excel starting at this cell (existing rows only). */
    const pasteFrom =
        (rowIndex: number, key: string) =>
        (event: ClipboardEvent<HTMLElement>) => {
            const text = event.clipboardData.getData('text/plain');

            if (!text.includes('\t') && !text.includes('\n')) {
                return;
            }

            event.preventDefault();
            const startCol = editable.findIndex((column) => column.key === key);
            text.replace(/\r/g, '')
                .replace(/\n$/, '')
                .split('\n')
                .forEach((line, r) => {
                    if (rowIndex + r >= rows.length) {
                        return;
                    }

                    line.split('\t').forEach((value, c) => {
                        const column = editable[startCol + c];

                        if (column) {
                            onCellChange(
                                rowIndex + r,
                                column.key,
                                value.trim(),
                            );
                        }
                    });
                });
        };

    const cell = (row: R, index: number, column: SheetColumn<R>) => {
        if (column.render) {
            return (
                <span className="block px-2 text-center text-xs">
                    {column.render(row, index)}
                </span>
            );
        }

        const value = String((row[column.key] as unknown) ?? '');

        if (!canWrite || column.type === 'readonly') {
            return <span className="block px-2 text-xs">{value || '-'}</span>;
        }

        const common = {
            'aria-label': `${column.label} baris ${index + 1}`,
            onPaste: pasteFrom(index, column.key),
        };

        if (column.type === 'select') {
            const options = (column.options ?? []).map((option) =>
                typeof option === 'string'
                    ? { value: option, label: option }
                    : option,
            );

            return (
                <select
                    {...common}
                    value={value}
                    onChange={(e) =>
                        onCellChange(index, column.key, e.target.value)
                    }
                    className={cn(xlInput, 'cursor-pointer')}
                >
                    <option value="">-</option>
                    {value !== '' &&
                        !options.some((option) => option.value === value) && (
                            <option value={value}>{value}</option>
                        )}
                    {options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </select>
            );
        }

        return (
            <input
                {...common}
                type={
                    column.type === 'date'
                        ? 'date'
                        : column.type === 'number'
                          ? 'number'
                          : 'text'
                }
                value={value}
                placeholder={column.placeholder}
                onChange={(e) =>
                    onCellChange(index, column.key, e.target.value)
                }
                className={cn(
                    xlInput,
                    column.type !== 'text' && column.type && 'text-center',
                )}
            />
        );
    };

    const groups: { name: string; items: { row: R; index: number }[] }[] = [];
    rows.forEach((row, index) => {
        const name = groupOf ? groupOf(row) : '';
        const group = groups.find((g) => g.name === name);

        if (group) {
            group.items.push({ row, index });
        } else {
            groups.push({ name, items: [{ row, index }] });
        }
    });

    let number = 0;

    return (
        <div className="overflow-x-auto rounded-md border border-border bg-card">
            <table className="excel-sheet w-full border-collapse border-2 border-black text-xs dark:border-white">
                <thead>
                    <tr>
                        <th className={cn(xlTh, 'w-12')}>NO</th>
                        {columns.map((column) => (
                            <th
                                key={column.key}
                                className={cn(xlTh, column.className)}
                            >
                                {column.label}
                            </th>
                        ))}
                        {canWrite && onRemove && (
                            <th className={cn(xlTh, 'w-14')}>AKSI</th>
                        )}
                    </tr>
                </thead>
                <tbody>
                    {rows.length === 0 && (
                        <tr>
                            <td
                                colSpan={colSpan}
                                className="border border-black px-3 py-6 text-center text-muted-foreground dark:border-white/60"
                            >
                                {empty}
                            </td>
                        </tr>
                    )}
                    {groups.map((group) => (
                        <Fragment key={group.name || '_'}>
                            {groupOf && (
                                <tr className="bg-muted/60">
                                    <td
                                        colSpan={colSpan}
                                        className="border border-black px-2 py-1 text-left text-[11px] font-bold uppercase dark:border-white/60"
                                    >
                                        {group.name || '-'}
                                    </td>
                                </tr>
                            )}
                            {group.items.map(({ row, index }) => {
                                number += 1;

                                return (
                                    <tr
                                        key={rowKey(row, index)}
                                        className="hover:bg-muted/30"
                                    >
                                        <td
                                            className={cn(
                                                xlTd,
                                                'text-center font-bold text-muted-foreground',
                                            )}
                                        >
                                            {number}
                                        </td>
                                        {columns.map((column) => (
                                            <td
                                                key={column.key}
                                                className={cn(
                                                    xlTd,
                                                    column.className,
                                                )}
                                            >
                                                {cell(row, index, column)}
                                            </td>
                                        ))}
                                        {canWrite && onRemove && (
                                            <td
                                                className={cn(
                                                    xlTd,
                                                    'text-center',
                                                )}
                                            >
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="ghost"
                                                    className="size-7 text-muted-foreground hover:text-destructive"
                                                    onClick={() =>
                                                        onRemove(index)
                                                    }
                                                    title="Hapus baris"
                                                    aria-label={`Hapus baris ${number}`}
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </Button>
                                            </td>
                                        )}
                                    </tr>
                                );
                            })}
                            {canWrite && onAddToGroup && group.name && (
                                <tr>
                                    <td
                                        colSpan={colSpan}
                                        className="border border-black p-0 dark:border-white/60"
                                    >
                                        <button
                                            type="button"
                                            onClick={() =>
                                                onAddToGroup(group.name)
                                            }
                                            className="flex h-7 w-full items-center gap-1 px-2 text-[11px] text-muted-foreground hover:bg-yellow-50 hover:text-foreground dark:hover:bg-yellow-950/40"
                                        >
                                            <Plus className="size-3" />
                                            Tambah baris — {group.name}
                                        </button>
                                    </td>
                                </tr>
                            )}
                        </Fragment>
                    ))}
                    {footer}
                </tbody>
            </table>
            {canWrite && onAdd && (
                <div className="flex justify-start border-t border-border p-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={onAdd}
                    >
                        <Plus className="size-4" />
                        {addLabel}
                    </Button>
                </div>
            )}
        </div>
    );
}
