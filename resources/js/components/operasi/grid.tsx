import { useMemo, useRef, useState } from 'react';
import type { ClipboardEvent, Key, MouseEvent } from 'react';
import DataGrid from 'react-data-grid';
import type { ColumnOrColumnGroup } from 'react-data-grid';
import 'react-data-grid/lib/styles.css';
import { MobileGridForm } from '@/components/mobile/grid-form';
import { useCompactLayout } from '@/hooks/use-mobile-module';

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
 * single pasted value fills it. Returns the props for the grid's container.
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

        const lines: string[] = [];

        for (let r = block.top; r <= block.bottom && r < rows.length; r++) {
            if (r < 0) {
                continue;
            }

            const cells: string[] = [];

            for (let c = block.left; c <= block.right; c++) {
                const column = leaves[c];
                cells.push(
                    column
                        ? cellString(
                              (rows[r] as Record<string, unknown>)[column.key],
                          ).replace(/[\t\n]/g, ' ')
                        : '',
                );
            }

            lines.push(cells.join('\t'));
        }

        event.clipboardData.setData('text/plain', lines.join('\r\n'));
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

    const onPaste = (event: ClipboardEvent<HTMLDivElement>) => {
        const anchor = selectedRef.current;

        if (anchor === null) {
            return;
        }

        const text = event.clipboardData.getData('text/plain');

        if (!text) {
            return;
        }

        const matrix = text
            .replace(/\r/g, '')
            .replace(/\n$/, '')
            .split('\n')
            .map((line) => line.split('\t'));

        // One value on a selected block fills every editable cell of it.
        if (matrix.length === 1 && matrix[0].length === 1) {
            if (!blockSelected) {
                // A single cell copy is left to react-data-grid's own editor.
                return;
            }

            event.preventDefault();
            const value = matrix[0][0].trim();
            const next = rows.map((row) => ({ ...row }));

            for (let r = range.top; r <= range.bottom && r < next.length; r++) {
                for (let c = range.left; c <= range.right; c++) {
                    const column = leaves[c];

                    if (r >= 0 && column?.editable) {
                        (next[r] as Record<string, unknown>)[column.key] =
                            value === '' ? null : value;
                    }
                }
            }

            onChange(next);

            return;
        }

        // A block pasted on a selected block starts at its top-left cell.
        const start = blockSelected
            ? { rowIdx: range.top, colIdx: range.left }
            : {
                  rowIdx: anchor.rowIdx,
                  colIdx: leaves.findIndex((c) => c.key === anchor.columnKey),
              };
        const anchorCol = start.colIdx;

        if (anchorCol < 0) {
            return;
        }

        event.preventDefault();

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

                const trimmed = value.trim();
                (next[rowIdx] as Record<string, unknown>)[column.key] =
                    trimmed === '' ? null : trimmed;
            });
        });

        onChange(next);
    };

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
