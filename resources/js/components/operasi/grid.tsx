import { useEffect, useEffectEvent, useMemo, useRef, useState } from 'react';
import type { ClipboardEvent, Key, MouseEvent } from 'react';
import DataGrid from 'react-data-grid';
import type { ColumnOrColumnGroup } from 'react-data-grid';
import 'react-data-grid/lib/styles.css';
import { MobileGridForm } from '@/components/mobile/grid-form';
import { isTyping, noCellChosen } from '@/components/sheet-clipboard';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { parseSheetClipboard } from '@/lib/input-sheet';
import { linesToClipboard } from '@/lib/sheet-clipboard';
import {
    excelNumberText,
    numberStyleOf,
    readSheetNumber,
    typedNumber,
} from '@/lib/sheet-number';

/** Excel-like styling shared by every operasi date-row grid. */
export const OPERASI_GRID_STYLES = `
.operasi-grid {
    border: 0 !important;
    border-radius: 0 !important;
}
.operasi-grid .rdg {
    --rdg-header-row-height: 32px;
    --rdg-border-color: #000;
    --rdg-header-background-color: #fef08a;
    --rdg-selection-color: #ca8a04;
    --rdg-row-hover-background-color: #fefce8;
    font-size: 12px;
    border: 2px solid #000;
    border-radius: 0;
}
.operasi-grid .rdg-cell[aria-selected='true'] {
    background: #fefce8;
}
.operasi-grid .rdg-group-header,
.operasi-grid .rdg-sub-header {
    text-align: center;
    justify-content: center;
    color: #000;
    text-transform: uppercase;
    font-size: 11px;
}
.operasi-grid .rdg-group-header {
    background: #fde047;
    font-weight: 700;
    letter-spacing: 0.02em;
}
.operasi-grid .rdg-sub-header {
    background: #fef08a;
    font-weight: 700;
}
.operasi-grid .rdg-derived-header {
    background: #eef0f3;
    color: #64748b;
}
.operasi-grid .rdg-derived-cell {
    background: #f8fafc;
}
`;

/** A leaf column with the only bits the paste logic needs. */
type LeafColumn = { key: string; editable: boolean };

/**
 * Flatten grouped columns into the left-to-right order of their leaf columns,
 * marking which are editable — the order Excel paste maps onto.
 */
function flattenColumns<R>(
    columns: readonly ColumnOrColumnGroup<R>[],
): LeafColumn[] {
    const leaves: LeafColumn[] = [];

    for (const column of columns) {
        if ('children' in column) {
            leaves.push(...flattenColumns(column.children));
        } else {
            leaves.push({
                key: String(column.key),
                editable: Boolean(column.editable),
            });
        }
    }

    return leaves;
}

type SelectedCell = { rowIdx: number; columnKey: string } | null;

/** A block of grid cells: data row indexes and leaf column indexes (0-based, inclusive). */
type GridRange = { top: number; bottom: number; left: number; right: number };

/** Header rows above the data: one per level of column groups. */
function headerDepth<R>(columns: readonly ColumnOrColumnGroup<R>[]): number {
    return columns.reduce(
        (depth, column) =>
            Math.max(
                depth,
                'children' in column ? 1 + headerDepth(column.children) : 1,
            ),
        0,
    );
}

/** The data row & leaf column of a rendered grid cell (aria indexes are 1-based). */
function gridCellAt(
    target: EventTarget | null,
    depth: number,
): { rowIdx: number; colIdx: number } | null {
    const cell =
        target instanceof Element
            ? target.closest<HTMLElement>('[role="gridcell"]')
            : null;
    const row = cell?.closest<HTMLElement>('[role="row"]');
    const rowIndex = Number(row?.getAttribute('aria-rowindex'));
    const colIndex = Number(cell?.getAttribute('aria-colindex'));

    if (!cell || !Number.isFinite(rowIndex) || !Number.isFinite(colIndex)) {
        return null;
    }

    return { rowIdx: rowIndex - depth - 1, colIdx: colIndex - 1 };
}

const cellString = (value: unknown): string =>
    value === null || value === undefined ? '' : String(value);

/**
 * Excel-style paste for a react-data-grid: paste a block copied from Excel and
 * it fills down and right from the selected cell into the editable columns.
 * Drag over cells to select a block (user, 2026-12-22): Ctrl+C copies it as
 * tab-separated text for Excel, a pasted block starts at its top-left and a
 * single pasted value fills it. With no cell chosen the block starts at the
 * first cell that can be typed into (user, 2026-12-29), and a TGL column copied
 * along falls on the dates. Returns the props for the grid's container.
 */
export function useExcelPaste<R extends Record<string, unknown>>({
    columns,
    rows,
    onChange,
}: {
    columns: readonly ColumnOrColumnGroup<R>[];
    rows: R[];
    onChange: (rows: R[]) => void;
}) {
    const selectedRef = useRef<SelectedCell>(null);
    const leaves = useMemo(() => flattenColumns(columns), [columns]);
    const depth = useMemo(() => headerDepth(columns), [columns]);
    const [range, setRange] = useState<GridRange | null>(null);
    const dragRef = useRef<{ rowIdx: number; colIdx: number } | null>(null);
    const blockSelected =
        range !== null &&
        (range.bottom > range.top || range.right > range.left);

    /** Drag over cells to select a block (user, 2026-12-22). */
    const onMouseDown = (event: MouseEvent<HTMLDivElement>) => {
        if (event.button !== 0) {
            return;
        }

        const at = gridCellAt(event.target, depth);
        dragRef.current = at;

        if (event.shiftKey && at && range) {
            const anchor = selectedRef.current;
            const anchorCol = anchor
                ? leaves.findIndex((c) => c.key === anchor.columnKey)
                : range.left;
            const anchorRow = anchor?.rowIdx ?? range.top;
            setRange({
                top: Math.min(anchorRow, at.rowIdx),
                bottom: Math.max(anchorRow, at.rowIdx),
                left: Math.min(anchorCol, at.colIdx),
                right: Math.max(anchorCol, at.colIdx),
            });

            return;
        }

        setRange(
            at
                ? {
                      top: at.rowIdx,
                      bottom: at.rowIdx,
                      left: at.colIdx,
                      right: at.colIdx,
                  }
                : null,
        );
    };

    const onMouseOver = (event: MouseEvent<HTMLDivElement>) => {
        const start = dragRef.current;

        if (start === null || (event.buttons & 1) === 0) {
            return;
        }

        const at = gridCellAt(event.target, depth);

        if (at === null) {
            return;
        }

        setRange({
            top: Math.max(0, Math.min(start.rowIdx, at.rowIdx)),
            bottom: Math.max(start.rowIdx, at.rowIdx),
            left: Math.max(0, Math.min(start.colIdx, at.colIdx)),
            right: Math.max(start.colIdx, at.colIdx),
        });
    };

    const onMouseUp = () => {
        dragRef.current = null;
    };

    /** Ctrl+C: the selected block (or cell) as tab-separated text for Excel. */
    const onCopy = (event: ClipboardEvent<HTMLDivElement>) => {
        const active = document.activeElement;

        if (
            active instanceof HTMLInputElement ||
            active instanceof HTMLTextAreaElement
        ) {
            // Typing in a cell editor: the browser copies the selected text.
            return;
        }

        const anchor = selectedRef.current;
        const block: GridRange | null = blockSelected
            ? range
            : anchor
              ? (() => {
                    const col = leaves.findIndex(
                        (c) => c.key === anchor.columnKey,
                    );

                    return col < 0
                        ? null
                        : {
                              top: anchor.rowIdx,
                              bottom: anchor.rowIdx,
                              left: col,
                              right: col,
                          };
                })()
              : null;

        if (block === null) {
            return;
        }

        const lines: Parameters<typeof linesToClipboard>[0] = [];

        for (let r = block.top; r <= block.bottom && r < rows.length; r++) {
            if (r < 0) {
                continue;
            }

            lines.push(
                leaves.slice(block.left, block.right + 1).map((column) => {
                    const text = cellString(
                        (rows[r] as Record<string, unknown>)[column.key],
                    );
                    const number = typedNumber(text);

                    return {
                        text: number === null ? text : excelNumberText(number),
                        number,
                        literal: false,
                    };
                }),
            );
        }

        const { text, html } = linesToClipboard(lines);
        event.clipboardData.setData('text/plain', text);
        event.clipboardData.setData('text/html', html);
        event.preventDefault();
    };

    /** The selected block lit up (rows outside the viewport are not rendered). */
    const rangeStyles = blockSelected
        ? Array.from(
              { length: range.bottom - range.top + 1 },
              (_, i) =>
                  `.operasi-grid [aria-rowindex="${range.top + i + depth + 1}"] > :is(${Array.from(
                      { length: range.right - range.left + 1 },
                      (_, j) => `[aria-colindex="${range.left + j + 1}"]`,
                  ).join(',')})`,
          ).join(',\n') +
          ' { box-shadow: inset 0 0 0 9999px rgb(37 99 235 / 0.16); }'
        : '';

    const onSelectedCellChange = (args: {
        rowIdx: number;
        column: { key: string | number };
    }) => {
        selectedRef.current = {
            rowIdx: args.rowIdx,
            columnKey: String(args.column.key),
        };
    };

    /** Where a block lands that holds the dates in its first column; null when it does not. */
    const startByDate = (
        matrix: string[][],
    ): { rowIdx: number; colIdx: number } | null => {
        const [first] = leaves;

        if (!first || first.editable || matrix[0].length < 2) {
            return null;
        }

        const labels = matrix.map((cells) => cells[0].trim());
        const starts = labels.flatMap((label, index) => {
            const row = rows.findIndex(
                (item) => label !== '' && cellString(item[first.key]) === label,
            );

            return row < 0 ? [] : [row - index];
        });
        const start = starts.at(-1);

        return start !== undefined &&
            starts.filter((row) => row === start).length >= 3
            ? { rowIdx: start, colIdx: 0 }
            : null;
    };

    const pasteText = (text: string, prevent: () => void) => {
        const anchor = selectedRef.current;

        if (!text || (anchor === null && !text.includes('\t'))) {
            return;
        }

        const matrix = parseSheetClipboard(text);
        const style = numberStyleOf(matrix.flat());
        /** Every typed column of these grids is a figure; a text leaves the cell as it is. */
        const put = (row: R, key: string, raw: string) => {
            const value = readSheetNumber(raw, style);

            if (value !== null) {
                (row as Record<string, unknown>)[key] =
                    value === '' ? null : value;
            }
        };

        // One value on a selected block fills every editable cell of it.
        if (matrix.length === 1 && matrix[0].length === 1) {
            const value = readSheetNumber(matrix[0][0], style);

            if (isTyping(document.activeElement)) {
                // The open cell editor: the figure as the field holds it.
                if (value) {
                    prevent();
                    document.execCommand('insertText', false, value);
                }

                return;
            }

            const next = rows.map((row) => ({ ...row }));
            prevent();

            if (!blockSelected) {
                const column = leaves.find((c) => c.key === anchor?.columnKey);

                if (anchor && column?.editable && next[anchor.rowIdx]) {
                    put(next[anchor.rowIdx], column.key, matrix[0][0]);
                    onChange(next);
                }

                return;
            }

            for (let r = range.top; r <= range.bottom && r < next.length; r++) {
                for (let c = range.left; c <= range.right; c++) {
                    const column = leaves[c];

                    if (r >= 0 && column?.editable) {
                        put(next[r], column.key, matrix[0][0]);
                    }
                }
            }

            onChange(next);

            return;
        }

        // A block pasted on a selected block starts at its top-left cell.
        const firstEditable = leaves.findIndex((column) => column.editable);
        const chosen = blockSelected
            ? { rowIdx: range.top, colIdx: range.left }
            : {
                  rowIdx: anchor?.rowIdx ?? 0,
                  colIdx: leaves.findIndex((c) => c.key === anchor?.columnKey),
              };
        const start = (chosen.colIdx <= firstEditable
            ? startByDate(matrix)
            : null) ?? {
            rowIdx: Math.max(0, chosen.rowIdx),
            colIdx: Math.max(firstEditable, chosen.colIdx),
        };
        const anchorCol = start.colIdx;

        if (firstEditable < 0) {
            return;
        }

        prevent();

        const next = rows.map((row) => ({ ...row }));
        matrix.forEach((cells, rowOffset) => {
            const rowIdx = start.rowIdx + rowOffset;

            if (rowIdx < 0 || rowIdx >= next.length) {
                return;
            }

            cells.forEach((value, colOffset) => {
                const column = leaves[anchorCol + colOffset];

                if (!column || !column.editable) {
                    return;
                }

                put(next[rowIdx], column.key, value);
            });
        });

        onChange(next);
    };

    const onPaste = (event: ClipboardEvent<HTMLDivElement>) =>
        pasteText(event.clipboardData.getData('text/plain'), () =>
            event.preventDefault(),
        );

    // No cell chosen: the paste lands on the page itself.
    const onPagePaste = useEffectEvent((event: globalThis.ClipboardEvent) => {
        if (
            event.target === document.body &&
            !event.defaultPrevented &&
            selectedRef.current === null &&
            noCellChosen()
        ) {
            pasteText(event.clipboardData?.getData('text/plain') ?? '', () =>
                event.preventDefault(),
            );
        }
    });

    useEffect(() => {
        const listener = (event: globalThis.ClipboardEvent) =>
            onPagePaste(event);
        document.addEventListener('paste', listener);

        return () => document.removeEventListener('paste', listener);
    }, []);

    return {
        onSelectedCellChange,
        onPaste,
        onCopy,
        onMouseDown,
        onMouseOver,
        onMouseUp,
        rangeStyles,
    };
}

/**
 * A themed wrapper around react-data-grid used by the operasi input tabs, so
 * every date-row grid renders identically. Excel paste is wired in. On a phone
 * it renders {@link MobileGridForm} (a per-date form) instead of the grid.
 */
export function OperasiGrid<R extends Record<string, unknown>>({
    columns,
    rows,
    onRowsChange,
    rowKey,
    height = '60vh',
}: {
    columns: readonly ColumnOrColumnGroup<R>[];
    rows: R[];
    onRowsChange: (rows: R[]) => void;
    rowKey: (row: R) => Key;
    height?: string;
}) {
    const {
        onSelectedCellChange,
        onPaste,
        onCopy,
        onMouseDown,
        onMouseOver,
        onMouseUp,
        rangeStyles,
    } = useExcelPaste({
        columns,
        rows,
        onChange: onRowsChange,
    });
    const compact = useCompactLayout();

    // Phone: the same rows as a per-date form instead of the grid.
    if (compact) {
        return (
            <MobileGridForm
                columns={columns}
                rows={rows}
                onRowsChange={onRowsChange}
                rowKey={rowKey}
            />
        );
    }

    return (
        <div
            className="operasi-grid overflow-hidden rounded-md border border-border"
            onPaste={onPaste}
            onCopy={onCopy}
            onMouseDown={onMouseDown}
            onMouseOver={onMouseOver}
            onMouseUp={onMouseUp}
        >
            <style>{OPERASI_GRID_STYLES}</style>
            {rangeStyles !== '' && <style>{rangeStyles}</style>}
            <DataGrid
                className="rdg-light"
                style={{ blockSize: height }}
                columns={columns}
                rows={rows}
                rowKeyGetter={rowKey}
                onRowsChange={onRowsChange}
                onSelectedCellChange={onSelectedCellChange}
            />
        </div>
    );
}
