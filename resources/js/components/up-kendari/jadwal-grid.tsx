import { memo } from 'react';
import { SheetKop } from '@/components/up-kendari/sheet-page-header';
import { useDragCells } from '@/hooks/use-drag-cells';
import {
    DOCUMENT_LABELS,
    groupRows,
    jadwalWeeks,
    MONTHS,
    STATUSES,
    weekLabel,
    weeksInMonth,
} from '@/lib/up-kendari-jadwal';
import type {
    JadwalDefinition,
    JadwalRow,
    JadwalSettings,
    JadwalStatus,
    JadwalWeek,
} from '@/lib/up-kendari-jadwal';
import { cn } from '@/lib/utils';

const fill = (hex: string | null) =>
    hex ? { backgroundColor: `#${hex}`, color: '#000' } : undefined;

/**
 * The desktop sheet of a yearly UP Kendari jadwal, drawn like the Excel of the
 * user: click (or drag over) Rencana / Realisasi cells to fill or empty them, click a week
 * title to mark it red.
 */
export function JadwalGrid({
    definition,
    settings,
    rows,
    canWrite,
    onToggle,
    onToggleRed,
    onTravel,
}: {
    definition: JadwalDefinition;
    settings: JadwalSettings;
    rows: JadwalRow[];
    canWrite: boolean;
    onToggle: (unitId: number, status: JadwalStatus, week: string) => void;
    onToggleRed: (week: string) => void;
    onTravel: (unitId: number, value: string) => void;
}) {
    const { colors } = definition;
    const dragCell = useDragCells(canWrite);
    const weeks = jadwalWeeks(settings.five_week_months);
    const labelCols =
        1 +
        (definition.travel_column ? 1 : 0) +
        (definition.status_column ? 1 : 0);
    const groups = groupRows(rows);
    const bodyRows = rows.length * 2 + Math.max(0, groups.length - 1);
    const activities = new Map(
        settings.activities.map((activity) => [activity.week, activity.label]),
    );

    return (
        <div className="overflow-hidden rounded-md border border-border bg-card">
            <SheetKop
                lines={definition.heading}
                document={
                    definition.document_box
                        ? DOCUMENT_LABELS.map(([field, label]) => [
                              label,
                              settings.document[field],
                          ])
                        : undefined
                }
            />

            <div className="overflow-x-auto">
                <table className="excel-sheet w-full text-[11px]">
                    <thead>
                        <tr>
                            <th
                                rowSpan={2}
                                className="sticky left-0 z-20 min-w-44 px-2"
                            >
                                UNIT &amp; SENTRAL
                            </th>
                            {definition.travel_column && (
                                <th rowSpan={2} className="px-1.5">
                                    LAMA
                                    <br />
                                    PERJALANAN
                                </th>
                            )}
                            {definition.status_column && (
                                <th rowSpan={2} className="px-1.5">
                                    RENCANA/
                                    <br />
                                    REALISASI
                                </th>
                            )}
                            {MONTHS.map((month, index) => (
                                <th
                                    key={month}
                                    colSpan={weeksInMonth(
                                        index + 1,
                                        settings.five_week_months,
                                    )}
                                    className="h-6 uppercase"
                                >
                                    {month}
                                </th>
                            ))}
                        </tr>
                        <tr>
                            {weeks.map((week) => {
                                const red = settings.red_weeks.includes(
                                    week.key,
                                );
                                const className = cn(
                                    'h-6 min-w-[22px] p-0',
                                    red && 'bg-[#ff0000] text-black',
                                );

                                return (
                                    <th key={week.key} className={className}>
                                        {canWrite && definition.activities ? (
                                            <button
                                                type="button"
                                                className="size-full hover:bg-black/10 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary"
                                                aria-pressed={red}
                                                aria-label={`Tandai merah ${weekLabel(week.key)}`}
                                                title={
                                                    red
                                                        ? `${weekLabel(week.key)}: klik untuk menghapus tanda merah`
                                                        : `${weekLabel(week.key)}: klik untuk menandai merah`
                                                }
                                                onClick={() =>
                                                    onToggleRed(week.key)
                                                }
                                            >
                                                M{week.week}
                                            </button>
                                        ) : (
                                            `M${week.week}`
                                        )}
                                    </th>
                                );
                            })}
                        </tr>
                    </thead>
                    <tbody>
                        {groups.map((group, groupIndex) => [
                            groupIndex > 0 && (
                                <tr key={`sep-${group.group}`}>
                                    <td
                                        colSpan={labelCols}
                                        className="h-5"
                                        style={fill(colors.separator)}
                                    />
                                    {weeks.map(
                                        (week) =>
                                            !activities.has(week.key) && (
                                                <td
                                                    key={week.key}
                                                    style={fill(
                                                        colors.separator,
                                                    )}
                                                />
                                            ),
                                    )}
                                </tr>
                            ),
                            ...group.rows.map((row, rowIndex) => (
                                <UnitRows
                                    key={row.unit_id}
                                    definition={definition}
                                    row={row}
                                    weeks={weeks}
                                    settings={settings}
                                    activityRows={
                                        groupIndex === 0 && rowIndex === 0
                                            ? bodyRows
                                            : 0
                                    }
                                    canWrite={canWrite}
                                    dragCell={dragCell}
                                    onToggle={onToggle}
                                    onTravel={onTravel}
                                />
                            )),
                        ])}
                    </tbody>
                </table>
            </div>

            <div className="flex flex-wrap gap-x-16 gap-y-3 p-4 text-[13px]">
                {definition.has_items && settings.items.length > 0 && (
                    <div>
                        <p className="font-semibold">
                            Item CBM Rutin Quarterly
                        </p>
                        <ol className="list-inside list-decimal">
                            {settings.items.map((item) => (
                                <li key={item}>{item}</li>
                            ))}
                        </ol>
                    </div>
                )}
                <div>
                    <p className="font-semibold">Keterangan</p>
                    {STATUSES.map((status) => (
                        <p key={status} className="flex items-center gap-2">
                            <span
                                className="h-3 w-7 border border-black"
                                style={fill(colors[status])}
                            />
                            {status === 'rencana' ? 'Rencana' : 'Realisasi'}
                        </p>
                    ))}
                </div>
            </div>
        </div>
    );
}

/** The Rencana & Realisasi rows of one pembangkit; only the touched unit redraws. */
const UnitRows = memo(function UnitRows({
    definition,
    row,
    weeks,
    settings,
    activityRows,
    canWrite,
    dragCell,
    onToggle,
    onTravel,
}: {
    definition: JadwalDefinition;
    row: JadwalRow;
    weeks: JadwalWeek[];
    settings: JadwalSettings;
    /** On the first unit: how many rows a kegiatan column covers. */
    activityRows: number;
    canWrite: boolean;
    /** Shared by the units, so a drag runs on from one to the next. */
    dragCell: ReturnType<typeof useDragCells>;
    onToggle: (unitId: number, status: JadwalStatus, week: string) => void;
    onTravel: (unitId: number, value: string) => void;
}) {
    const { colors } = definition;
    const name = `${row.no}. ${row.name.toUpperCase()}`;

    return STATUSES.map((status) => (
        <tr key={status}>
            {definition.status_column && status === 'rencana' && (
                <td
                    rowSpan={2}
                    className="sticky left-0 z-10 bg-card px-2 font-semibold whitespace-nowrap"
                >
                    {name}
                </td>
            )}
            {definition.travel_column &&
                (status === 'rencana' ? (
                    <td className="text-center font-semibold">
                        {canWrite ? (
                            <input
                                value={row.lama_perjalanan}
                                maxLength={20}
                                aria-label={`Lama perjalanan ke ${row.name}`}
                                className="h-[21px] w-16 text-center font-semibold"
                                onChange={(event) =>
                                    onTravel(row.unit_id, event.target.value)
                                }
                            />
                        ) : (
                            row.lama_perjalanan
                        )}
                    </td>
                ) : (
                    <td />
                ))}
            {definition.status_column ? (
                <td
                    className="px-1.5 text-center font-semibold"
                    style={fill(colors[`${status}_label`])}
                >
                    {status.toUpperCase()}
                </td>
            ) : (
                <td
                    className={cn(
                        'sticky left-0 z-10 bg-card px-2 font-semibold whitespace-nowrap',
                        status === 'realisasi' && 'text-center',
                    )}
                    style={
                        status === 'realisasi'
                            ? fill(colors.realisasi_label)
                            : undefined
                    }
                >
                    {status === 'rencana' ? name : 'REALISASI'}
                </td>
            )}
            {weeks.map((week) => {
                const activity = settings.activities.find(
                    (item) => item.week === week.key,
                );

                if (activity) {
                    return activityRows > 0 && status === 'rencana' ? (
                        <td
                            key={week.key}
                            rowSpan={activityRows}
                            className="p-0 text-center"
                            title={`${weekLabel(week.key)}: ${activity.label}`}
                        >
                            <span className="inline-block rotate-180 text-xs font-bold whitespace-nowrap [writing-mode:vertical-rl]">
                                {activity.label}
                            </span>
                        </td>
                    ) : null;
                }

                const on = row[status].includes(week.key);
                const label = `${row.name}, ${status} ${weekLabel(week.key)}`;

                return (
                    <td
                        key={week.key}
                        className="h-[22px] p-0"
                        style={on ? fill(colors[status]) : undefined}
                    >
                        {canWrite ? (
                            <button
                                type="button"
                                aria-pressed={on}
                                aria-label={label}
                                title={label}
                                className="block size-full min-h-[21px] hover:bg-primary/20 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary"
                                {...dragCell({
                                    value: on,
                                    next: !on,
                                    group: status,
                                    apply: () =>
                                        onToggle(row.unit_id, status, week.key),
                                })}
                            />
                        ) : (
                            on && <span className="sr-only">{label}</span>
                        )}
                    </td>
                );
            })}
        </tr>
    ));
});
