import {
    sheetJamTh,
    sheetSubTh,
    sheetTd,
    sheetTh,
} from '@/components/operator/logsheet-sheet-style';
import { MachineStatusBadge } from '@/components/operator/machine-status-bar';
import {
    footerRows,
    headerRows,
    referenceCells,
    referenceRows,
} from '@/lib/logsheet-layout';
import type { LayoutParameter } from '@/lib/logsheet-layout';
import { cn } from '@/lib/utils';

type ReviewParameter = LayoutParameter & {
    id: number;
    unit_of_measure: string | null;
    input_type?: string;
};

type ReviewRow = {
    time_slot: string;
    values: Record<string, number | string | null>;
    filled: boolean;
};

export type ReviewSheet = {
    key: string;
    name: string;
    interval: string | null;
    summary: boolean;
    min_max?: boolean;
    fill_statuses?: string[];
    parameters: ReviewParameter[];
    rows: ReviewRow[];
    slot_status_at: Record<string, string | null>;
};

/** Why hours have no reading: the machine stood still, or nothing was entered at all. */
export function EmptyHoursCell({
    code,
    label,
    span,
}: {
    code: string | null;
    label: string;
    span: number;
}) {
    return (
        <td
            colSpan={span}
            className={cn(
                sheetTd,
                'bg-muted/40 text-left text-xs text-muted-foreground',
            )}
        >
            {/* Stays in view next to JAM however wide the table scrolls. */}
            <span className="sticky left-32 inline-flex items-center gap-1.5 px-1">
                {code === null ? (
                    'Belum ada status dan isian pada tanggal ini'
                ) : (
                    <>
                        <MachineStatusBadge code={code} />
                        {label} · mesin tidak beroperasi
                    </>
                )}
            </span>
        </td>
    );
}

type Line =
    | { kind: 'hour'; row: ReviewRow }
    | { kind: 'empty'; from: string; to: string; code: string | null };

/**
 * The lines of a lembar. Without a single reading, the hours the machine stood
 * still become one line ("01:00 – 24:00 RSH"): the parameters stay in view and
 * the page stays short. With readings, every hour keeps its own line.
 */
function linesOf(sheet: ReviewSheet): Line[] {
    const hasReadings = sheet.rows.some((row) => row.filled);
    const lines: Line[] = [];

    for (const row of sheet.rows) {
        const code = sheet.slot_status_at[row.time_slot] ?? null;
        const runs =
            code === 'OPS' || (sheet.fill_statuses ?? []).includes(code ?? '');

        if (row.filled || runs || (hasReadings && code === null)) {
            lines.push({ kind: 'hour', row });
            continue;
        }

        const last = lines[lines.length - 1];

        if (!hasReadings && last?.kind === 'empty' && last.code === code) {
            last.to = row.time_slot;
            continue;
        }

        lines.push({
            kind: 'empty',
            from: row.time_slot,
            to: row.time_slot,
            code,
        });
    }

    return lines;
}

/** Tight columns, so that a form of some 20 parameters fits a 1366 px laptop without scrolling sideways. */
const paramTh = cn(sheetTh, 'min-w-9 px-0.5');
const paramTd = cn(sheetTd, 'px-0.5');

function SheetTable({
    sheet,
    statusLabel,
}: {
    sheet: ReviewSheet;
    statusLabel: (code: string) => string;
}) {
    const { parameters } = sheet;
    const head = headerRows(parameters);
    const footer = footerRows(
        sheet,
        parameters,
        Object.fromEntries(
            sheet.rows.map((row) => [row.time_slot, row.values]),
        ),
    );

    return (
        <div className="overflow-x-auto">
            <table
                data-logsheet-copy={`${sheet.name}${sheet.interval ? ` (${sheet.interval})` : ''}`}
                className="w-full border-collapse border-2 border-black text-center text-xs dark:border-white"
            >
                <thead>
                    {head.map((cells, level) => (
                        <tr key={level}>
                            {level === 0 && (
                                <th
                                    rowSpan={head.length + 1}
                                    className={cn(
                                        sheetTh,
                                        sheetJamTh,
                                        'sticky left-0 z-20 w-16 min-w-16',
                                    )}
                                >
                                    JAM
                                </th>
                            )}
                            {cells.map((cell, i) => (
                                <th
                                    key={`${level}-${i}`}
                                    colSpan={cell.colspan}
                                    rowSpan={cell.rowspan}
                                    className={cn(
                                        paramTh,
                                        level > 0 && sheetSubTh,
                                    )}
                                >
                                    {cell.label}
                                </th>
                            ))}
                        </tr>
                    ))}
                    <tr>
                        {parameters.map((p) => (
                            <th
                                key={p.id}
                                className={cn(
                                    paramTh,
                                    sheetSubTh,
                                    'font-medium normal-case',
                                )}
                            >
                                {p.unit_of_measure ?? '–'}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {referenceRows(parameters).map((reference) => (
                        <tr key={reference.field} className="bg-muted/60">
                            <td
                                className={cn(
                                    sheetTd,
                                    'sticky left-0 z-10 bg-muted text-[10px] font-semibold whitespace-nowrap uppercase',
                                )}
                            >
                                {reference.label}
                            </td>
                            {referenceCells(parameters, reference.field).map(
                                (cell, i) => (
                                    <td
                                        key={i}
                                        colSpan={cell.colspan}
                                        className={cn(
                                            paramTd,
                                            'text-[11px] font-medium text-muted-foreground',
                                            cell.colspan > 1
                                                ? 'text-center whitespace-normal'
                                                : 'whitespace-nowrap',
                                        )}
                                    >
                                        {cell.value}
                                    </td>
                                ),
                            )}
                        </tr>
                    ))}
                    {linesOf(sheet).map((line) => {
                        if (line.kind === 'empty') {
                            return (
                                <tr key={line.from}>
                                    <td
                                        className={cn(
                                            sheetTd,
                                            'sticky left-0 z-10 bg-muted font-semibold whitespace-nowrap tabular-nums',
                                        )}
                                    >
                                        {line.from === line.to
                                            ? line.from
                                            : `${line.from} – ${line.to}`}
                                    </td>
                                    <EmptyHoursCell
                                        code={line.code}
                                        label={
                                            line.code === null
                                                ? ''
                                                : statusLabel(line.code)
                                        }
                                        span={parameters.length}
                                    />
                                </tr>
                            );
                        }

                        const { row } = line;
                        const code =
                            sheet.slot_status_at[row.time_slot] ?? null;

                        return (
                            <tr
                                key={row.time_slot}
                                className="hover:bg-muted/40"
                            >
                                <td
                                    className={cn(
                                        sheetTd,
                                        'sticky left-0 z-10 font-semibold whitespace-nowrap tabular-nums',
                                        row.filled
                                            ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300'
                                            : 'bg-amber-50 dark:bg-card',
                                    )}
                                >
                                    {row.time_slot}
                                    {code !== null && code !== 'OPS' && (
                                        <MachineStatusBadge
                                            code={code}
                                            className="ml-1"
                                        />
                                    )}
                                </td>
                                {parameters.map((p) => (
                                    <td
                                        key={p.id}
                                        className={cn(paramTd, 'tabular-nums')}
                                    >
                                        {row.values[`p_${p.id}`] ?? ''}
                                    </td>
                                ))}
                            </tr>
                        );
                    })}
                    {footer.map((summary) => (
                        <tr key={summary.label} className="bg-muted/60">
                            <td
                                className={cn(
                                    sheetTd,
                                    'sticky left-0 z-10 bg-muted text-[11px] font-bold',
                                )}
                            >
                                {summary.label}
                            </td>
                            {parameters.map((p) => (
                                <td
                                    key={p.id}
                                    className={cn(
                                        paramTd,
                                        'font-semibold tabular-nums',
                                    )}
                                >
                                    {summary.values[`p_${p.id}`] ?? ''}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/**
 * The logsheet as the reviewer reads it on the desktop (user, 2027-01-01):
 * every lembar of the mesin under each other with all its parameters, also
 * while the mesin does not run. Read-only; mode koreksi uses the page's table.
 */
export function LogsheetReviewSheets({
    sheets,
    statusLabel,
}: {
    sheets: ReviewSheet[];
    statusLabel: (code: string) => string;
}) {
    return (
        <>
            {sheets.map((sheet) => {
                const filled = sheet.rows.filter((row) => row.filled).length;

                return (
                    <section
                        key={sheet.key}
                        aria-label={sheet.name}
                        className="rounded-md border border-border bg-card"
                    >
                        <div className="flex flex-wrap items-baseline gap-x-3 gap-y-0.5 px-3 py-2">
                            <h3 className="text-[13px] font-semibold text-foreground">
                                {sheet.name}
                            </h3>
                            <p className="text-xs text-muted-foreground">
                                {sheet.interval ? `${sheet.interval} · ` : ''}
                                {sheet.parameters.length} parameter
                            </p>
                            <p className="ml-auto text-xs text-muted-foreground">
                                Terisi{' '}
                                <b className="font-semibold text-foreground tabular-nums">
                                    {filled}/{sheet.rows.length} jam
                                </b>
                            </p>
                        </div>
                        <SheetTable sheet={sheet} statusLabel={statusLabel} />
                    </section>
                );
            })}
        </>
    );
}
