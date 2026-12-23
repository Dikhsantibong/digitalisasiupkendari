import {
    applyStyle,
    createSheet,
    downloadWorkbook,
    loadImageBase64,
    setColWidths,
} from '@/lib/jadwal-excel';
import type { StyleSpec } from '@/lib/jadwal-excel';
import {
    DOCUMENT_LABELS,
    groupRows,
    jadwalWeeks,
    MONTHS,
    STATUSES,
    weeksInMonth,
} from '@/lib/up-kendari-jadwal';
import type { JadwalDefinition, JadwalSheet } from '@/lib/up-kendari-jadwal';

const BASE: StyleSpec = {
    align: 'center',
    valign: 'center',
    border: true,
    size: 9,
};
const RED = 'FF0000';

/**
 * The Excel of a yearly UP Kendari jadwal, cell for cell like its PDF: the
 * letterhead, the week grid with its fills, the upright kegiatan and the
 * keterangan under it.
 */
export async function downloadUpKendariJadwalExcel(
    definition: JadwalDefinition,
    sheet: JadwalSheet,
): Promise<void> {
    const { colors } = definition;
    const { settings } = sheet;
    const weeks = jadwalWeeks(settings.five_week_months);
    const statusCol = definition.travel_column ? 3 : 2;
    const labelCols = definition.status_column ? statusCol : 1;
    const totalCols = labelCols + weeks.length;
    const { workbook, worksheet: ws } = createSheet(
        `${sheet.year} ${definition.title}`.replace(/[\\/?*[\]:]/g, ' '),
        [],
    );
    ws.pageSetup = {
        paperSize: 9,
        orientation: 'landscape',
        fitToPage: true,
        fitToWidth: 1,
        fitToHeight: 1,
        margins: {
            left: 0.25,
            right: 0.25,
            top: 0.3,
            bottom: 0.3,
            header: 0.1,
            footer: 0.1,
        },
    };

    /** One (merged) block; every cell keeps its own style object, so its borders stay. */
    const block = (
        row: number,
        col: number,
        rowEnd: number,
        colEnd: number,
        value: string,
        spec: StyleSpec,
        rotated = false,
    ) => {
        if (rowEnd > row || colEnd > col) {
            ws.mergeCells(row, col, rowEnd, colEnd);
        }

        for (let r = row; r <= rowEnd; r++) {
            for (let c = col; c <= colEnd; c++) {
                applyStyle(ws.getCell(r, c), spec);
            }
        }

        const cell = ws.getCell(row, col);

        if (value !== '') {
            cell.value = value;
        }

        if (rotated) {
            cell.alignment = {
                horizontal: 'center',
                vertical: 'middle',
                textRotation: 90,
            };
        }
    };

    setColWidths(ws, [
        definition.status_column ? 27 : 30,
        ...(definition.travel_column ? [12] : []),
        ...(definition.status_column ? [11] : []),
        ...weeks.map(() => 4.2),
    ]);

    // Letterhead: logo | judul | dokumen or MKP logo.
    const headRows = definition.heading.length;
    const rightCols = definition.document_box ? 9 : 6;
    const rightStart = totalCols - rightCols + 1;
    block(1, 1, headRows, labelCols, '', BASE);
    definition.heading.forEach((line, index) => {
        ws.getRow(index + 1).height = 20;
        block(index + 1, labelCols + 1, index + 1, rightStart - 1, line, {
            ...BASE,
            bold: true,
            size: 12,
            fill: colors.header,
        });
    });

    if (definition.document_box) {
        DOCUMENT_LABELS.forEach(([field, label], index) => {
            const row = index + 1;
            block(
                row,
                rightStart,
                row,
                totalCols,
                `${label} : ${settings.document[field]}`,
                { ...BASE, align: 'left' },
            );
        });
    } else {
        block(1, rightStart, headRows, totalCols, '', BASE);
    }

    const pln = await loadImageBase64('/logo/sidebar-logo.png');

    if (pln) {
        ws.addImage(workbook.addImage({ base64: pln, extension: 'png' }), {
            tl: { col: 0.15, row: headRows / 2 - 0.95 },
            ext: { width: 170, height: 46 },
        });
    }

    if (!definition.document_box) {
        const mkp = await loadImageBase64('/logo/mkp.jpg');

        if (mkp) {
            ws.addImage(workbook.addImage({ base64: mkp, extension: 'jpeg' }), {
                tl: { col: rightStart + 0.6, row: 0.3 },
                ext: { width: 88, height: 62 },
            });
        }
    }

    // Column titles.
    const monthRow = headRows + 1;
    const weekRow = headRows + 2;
    const title: StyleSpec = { ...BASE, bold: true, wrap: true };
    block(monthRow, 1, weekRow, 1, 'UNIT & SENTRAL', title);

    if (definition.travel_column) {
        block(monthRow, 2, weekRow, 2, 'LAMA PERJALANAN', title);
    }

    if (definition.status_column) {
        block(
            monthRow,
            statusCol,
            weekRow,
            statusCol,
            'RENCANA/ REALISASI',
            title,
        );
    }

    let col = labelCols + 1;
    MONTHS.forEach((month, index) => {
        const count = weeksInMonth(index + 1, settings.five_week_months);
        block(
            monthRow,
            col,
            monthRow,
            col + count - 1,
            month.toUpperCase(),
            title,
        );
        col += count;
    });
    weeks.forEach((week, index) =>
        block(
            weekRow,
            labelCols + 1 + index,
            weekRow,
            labelCols + 1 + index,
            `M${week.week}`,
            {
                ...title,
                ...(settings.red_weeks.includes(week.key) ? { fill: RED } : {}),
            },
        ),
    );

    // Body.
    const activities = new Map(
        settings.activities.map((activity) => [activity.week, activity.label]),
    );
    const firstRow = weekRow + 1;
    let row = firstRow;
    const weekCell = (key: string, index: number, spec: StyleSpec) => {
        if (!activities.has(key)) {
            applyStyle(ws.getCell(row, labelCols + 1 + index), spec);
        }
    };

    groupRows(sheet.rows).forEach((group, groupIndex) => {
        if (groupIndex > 0) {
            const spec = { ...BASE, fill: colors.separator };
            block(row, 1, row, labelCols, '', spec);
            weeks.forEach((week, index) => weekCell(week.key, index, spec));
            row++;
        }

        group.rows.forEach((unit) => {
            const name = `${unit.no}. ${unit.name.toUpperCase()}`;
            const nameSpec: StyleSpec = { ...BASE, align: 'left', bold: true };

            if (definition.status_column) {
                block(row, 1, row + 1, 1, name, nameSpec);
            }

            STATUSES.forEach((status) => {
                const label = colors[`${status}_label`];
                const labelSpec = {
                    ...BASE,
                    bold: true,
                    ...(label ? { fill: label } : {}),
                };

                if (definition.travel_column) {
                    block(
                        row,
                        2,
                        row,
                        2,
                        status === 'rencana' ? unit.lama_perjalanan : '',
                        { ...BASE, bold: true },
                    );
                }

                if (definition.status_column) {
                    block(
                        row,
                        statusCol,
                        row,
                        statusCol,
                        status.toUpperCase(),
                        labelSpec,
                    );
                } else if (status === 'rencana') {
                    block(row, 1, row, 1, name, nameSpec);
                } else {
                    block(row, 1, row, 1, 'REALISASI', labelSpec);
                }

                weeks.forEach((week, index) =>
                    weekCell(week.key, index, {
                        ...BASE,
                        ...(unit[status].includes(week.key)
                            ? { fill: colors[status] }
                            : {}),
                    }),
                );
                row++;
            });
        });
    });

    const lastRow = row - 1;
    weeks.forEach((week, index) => {
        const label = activities.get(week.key);

        if (label !== undefined && lastRow >= firstRow) {
            const at = labelCols + 1 + index;
            block(
                firstRow,
                at,
                lastRow,
                at,
                label,
                { ...BASE, bold: true, size: 11 },
                true,
            );
        }
    });

    // Under the table.
    row = lastRow + 2;
    const legendCol = definition.has_items ? labelCols + 25 : 1;
    const plain: StyleSpec = { align: 'left', valign: 'center', size: 9 };
    const text = (r: number, c: number, value: string, bold = false) => {
        ws.getCell(r, c).value = value;
        applyStyle(ws.getCell(r, c), { ...plain, bold });
    };

    if (definition.has_items) {
        text(row, 1, 'Item CBM Rutin Quarterly :', true);
        settings.items.forEach((item, index) =>
            text(row + 1 + index, 1, `${index + 1}. ${item}`),
        );
    }

    text(row, legendCol, 'Keterangan :', true);
    STATUSES.forEach((status, index) => {
        applyStyle(ws.getCell(row + 1 + index, legendCol), {
            ...BASE,
            fill: colors[status],
        });
        text(row + 1 + index, legendCol + 1, status.toUpperCase());
    });

    ws.views = [
        {
            state: 'frozen',
            xSplit: labelCols,
            ySplit: weekRow,
            showGridLines: false,
        },
    ];

    await downloadWorkbook(
        workbook,
        `${definition.title.replace(/\s+/g, '_')}_UP_Kendari_${sheet.year}.xlsx`,
    );
}
