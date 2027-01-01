import ExcelJS from 'exceljs';
import {
    applyStyle,
    downloadWorkbook,
    loadImageBase64,
    mergeCells,
} from '@/lib/jadwal-excel';
import type { StyleSpec } from '@/lib/jadwal-excel';
import {
    headerRows,
    referenceCells,
    referenceRows,
} from '@/lib/logsheet-layout';
import type { LayoutParameter } from '@/lib/logsheet-layout';

/**
 * Excel export of one or many Operator Logsheets (time slot × parameter) plus
 * an optional Rekapitulasi sheet, mirroring the PDF layouts.
 */

export type LogsheetExcel = {
    unit: string;
    engine: string;
    /** The sheet filled for all mesin of a unit: its own kop, and no status mesin. */
    unitSheet?: { title: string; document: string | null } | null;
    logDate?: string;
    shortDate?: string;
    hariTanggal: string;
    shift: string | null;
    operatorName?: string | null;
    status: string;
    machineStatus?: string | null;
    machineStatusLabel?: string | null;
    machineStatusNote?: string | null;
    parameters: ({
        id: number;
        label: string;
        unit_of_measure: string | null;
    } & LayoutParameter)[];
    rows: {
        time_slot: string;
        values: Record<string, number | string | null>;
    }[];
    stats: { label: string; value: string; unit?: string }[];
    /** Another jenis mesin's template: grouped head + Normal / Alarm / Trip rows (the default sheet stays flat). */
    grouped?: boolean;
    templateName?: string | null;
    /** The lembar printed (forms with several sheets) and its MIN / MAX / RATA2 rows. */
    sheet?: {
        key?: string | null;
        name: string;
        interval: string | null;
    } | null;
    summaries?: { label: string; values: Record<string, string> }[];
};

export type LogsheetSummaryItem = {
    date: string;
    date_label: string;
    hari_tanggal: string;
    engine_id: number;
    engine: string;
    shift: string;
    machine_status_code: string;
    machine_status_label: string;
    machine_status_note: string | null;
    operator_name: string;
    sheets_filled: number;
    sheets_total: number;
    slots_filled: number;
    slots_total: number;
    peak_load: string | null;
    kwh_last: string | null;
};

export type LogsheetExportPayload = {
    meta: {
        unit: string;
        date_from: string;
        date_to: string;
        period_label: string;
        machine_label: string;
        total_days: number;
        total_machines: number;
        total_entries: number;
        total_filled_slots: number;
        only_filled: boolean;
        include_summary: boolean;
        empty: boolean;
        filename_base: string;
    };
    summary: LogsheetSummaryItem[];
    entries: LogsheetExcel[];
};

type Logos = { pln: string | null; mkp: string | null };

/** Evening peak hours, highlighted (hourly only — no half-hour slots). */
const PEAK = ['18:00', '19:00', '20:00', '21:00'];
const CELL: StyleSpec = {
    align: 'center',
    valign: 'center',
    border: true,
    size: 9,
};
const HEAD: StyleSpec = {
    ...CELL,
    bold: true,
    wrap: true,
    fill: 'D9D9D9',
    size: 8,
};

const put = (
    sheet: ExcelJS.Worksheet,
    row: number,
    col: number,
    value: string | number | null,
    spec: StyleSpec,
) => {
    const cell = sheet.getRow(row).getCell(col);
    cell.value = value ?? '';
    applyStyle(cell, spec);
};

/** Numbers stay numbers in Excel (so they can be summed / charted). */
const numeric = (
    value: number | string | null | undefined,
): string | number => {
    if (value === null || value === undefined || value === '') {
        return '';
    }

    const n = Number(value);

    return Number.isFinite(n) ? n : String(value);
};

const loadLogos = async (): Promise<Logos> => {
    const [pln, mkp] = await Promise.all([
        loadImageBase64('/logo/sidebar-logo.png'),
        loadImageBase64('/logo/mkp.jpg'),
    ]);

    return { pln, mkp };
};

const addLogos = (
    workbook: ExcelJS.Workbook,
    sheet: ExcelJS.Worksheet,
    totalCols: number,
    logos: Logos,
): void => {
    sheet.getRow(1).height = 34;

    if (logos.pln) {
        sheet.addImage(
            workbook.addImage({ base64: logos.pln, extension: 'png' }),
            {
                tl: { col: 0.1, row: 0.1 },
                ext: { width: 140, height: 38 },
            },
        );
    }

    if (logos.mkp) {
        sheet.addImage(
            workbook.addImage({ base64: logos.mkp, extension: 'jpeg' }),
            {
                tl: { col: Math.max(1, totalCols - 0.8), row: 0.1 },
                ext: { width: 54, height: 40 },
            },
        );
    }
};

function populateLogsheetWorksheet(
    workbook: ExcelJS.Workbook,
    sheet: ExcelJS.Worksheet,
    data: LogsheetExcel,
    logos: Logos,
): void {
    const head = data.grouped ? headerRows(data.parameters) : [];
    const references = data.grouped ? referenceRows(data.parameters) : [];
    const headRows = data.grouped ? head.length + 1 : 2;
    sheet.views = [
        {
            showGridLines: false,
            state: 'frozen',
            xSplit: 1,
            ySplit: 4 + headRows + references.length,
        },
    ];

    const totalCols = Math.max(4, data.parameters.length + 1);
    sheet.getColumn(1).width = 8;
    data.parameters.forEach((_, i) => (sheet.getColumn(i + 2).width = 11));

    addLogos(workbook, sheet, totalCols, logos);

    put(
        sheet,
        2,
        1,
        data.unitSheet?.title ?? `LOGSHEET OPERATOR ${data.unit.toUpperCase()}`,
        {
            bold: true,
            size: 13,
            align: 'center',
        },
    );
    mergeCells(sheet, 1, 0, 1, totalCols - 1);

    const statusInfo = data.machineStatus
        ? ` · Status Mesin: ${data.machineStatus}${data.machineStatusLabel ? ` - ${data.machineStatusLabel}` : ''}${data.machineStatusNote ? ` (${data.machineStatusNote})` : ''}`
        : '';
    const operatorInfo = data.operatorName
        ? ` · Operator: ${data.operatorName}`
        : '';
    const sheetInfo = data.sheet
        ? ` · ${data.sheet.name}${data.sheet.interval ? ` (${data.sheet.interval})` : ''}`
        : '';

    const unitInfo = data.unitSheet
        ? `${data.unitSheet.document ? `${data.unitSheet.document} · ` : ''}${data.hariTanggal} · Semua mesin · Regu/Shift: ${data.shift ?? '-'}${operatorInfo} · Status: ${data.status}`
        : null;

    put(
        sheet,
        3,
        1,
        unitInfo ??
            `${data.engine.toUpperCase()} — ${data.hariTanggal} · Regu/Shift: ${data.shift ?? '-'}${statusInfo}${operatorInfo} · Status: ${data.status}${data.grouped && data.templateName ? ` · Form ${data.templateName}` : ''}${sheetInfo}`,
        { size: 9, align: 'center', italic: true, wrap: true },
    );
    mergeCells(sheet, 2, 0, 2, totalCols - 1);

    // Header rows: parameter label + unit.
    const top = 5;

    if (data.grouped) {
        // Grouped head (group → name → sub), merged like the paper form, then the unit row.
        for (let row = 0; row <= head.length; row++) {
            put(sheet, top + row, 1, row === 0 ? 'JAM' : '', HEAD);
        }

        mergeCells(sheet, top - 1, 0, top - 1 + head.length, 0);
        const taken = new Set<string>();
        head.forEach((cells, level) => {
            let col = 0;
            cells.forEach((cell) => {
                while (taken.has(`${level}:${col}`)) {
                    col++;
                }

                for (let rr = 0; rr < cell.rowspan; rr++) {
                    for (let cc = 0; cc < cell.colspan; cc++) {
                        taken.add(`${level + rr}:${col + cc}`);
                        put(
                            sheet,
                            top + level + rr,
                            col + cc + 2,
                            rr === 0 && cc === 0 ? cell.label : '',
                            HEAD,
                        );
                    }
                }

                if (cell.rowspan > 1 || cell.colspan > 1) {
                    mergeCells(
                        sheet,
                        top - 1 + level,
                        col + 1,
                        top - 1 + level + cell.rowspan - 1,
                        col + cell.colspan,
                    );
                }

                col += cell.colspan;
            });
            sheet.getRow(top + level).height = 22;
        });
        data.parameters.forEach((p, i) =>
            put(sheet, top + head.length, i + 2, p.unit_of_measure || '-', {
                ...HEAD,
                bold: false,
                fill: 'F2F2F2',
            }),
        );
        references.forEach((reference, k) => {
            const rr = top + head.length + 1 + k;
            put(sheet, rr, 1, reference.label, {
                ...CELL,
                bold: true,
                size: 8,
                fill: 'EDEDED',
            });
            let col = 0;
            referenceCells(data.parameters, reference.field).forEach((cell) => {
                put(sheet, rr, col + 2, cell.value, {
                    ...CELL,
                    size: 8,
                    fill: 'F7F7F7',
                });

                for (let extra = 1; extra < cell.colspan; extra++) {
                    put(sheet, rr, col + 2 + extra, '', {
                        ...CELL,
                        size: 8,
                        fill: 'F7F7F7',
                    });
                }

                if (cell.colspan > 1) {
                    mergeCells(
                        sheet,
                        rr - 1,
                        col + 1,
                        rr - 1,
                        col + cell.colspan,
                    );
                }

                col += cell.colspan;
            });
        });
    } else {
        put(sheet, top, 1, 'JAM', HEAD);
        put(sheet, top + 1, 1, '', HEAD);
        mergeCells(sheet, top - 1, 0, top, 0);
        data.parameters.forEach((p, i) => {
            put(sheet, top, i + 2, p.label, HEAD);
            put(sheet, top + 1, i + 2, p.unit_of_measure || '-', {
                ...HEAD,
                bold: false,
                fill: 'F2F2F2',
            });
        });
        sheet.getRow(top).height = 32;
    }

    let r = top + headRows + references.length;

    for (const row of data.rows) {
        const fill = PEAK.includes(row.time_slot) ? 'FFF7E0' : undefined;
        put(sheet, r, 1, row.time_slot, {
            ...CELL,
            bold: true,
            fill: 'F2F2F2',
        });
        data.parameters.forEach((p, i) =>
            put(sheet, r, i + 2, numeric(row.values[`p_${p.id}`]), {
                ...CELL,
                fill,
            }),
        );
        r++;
    }

    for (const summary of data.summaries ?? []) {
        put(sheet, r, 1, summary.label, {
            ...CELL,
            bold: true,
            fill: 'EDEDED',
        });
        data.parameters.forEach((p, i) =>
            put(sheet, r, i + 2, numeric(summary.values[`p_${p.id}`]), {
                ...CELL,
                bold: true,
                fill: 'F7F7F7',
            }),
        );
        r++;
    }

    r++;
    data.stats.forEach((stat, i) => {
        put(sheet, r + i, 1, stat.label, { size: 9, bold: true });
        mergeCells(sheet, r + i - 1, 0, r + i - 1, 2);
        put(
            sheet,
            r + i,
            4,
            `${stat.value}${stat.unit ? ` ${stat.unit}` : ''}`,
            { size: 9 },
        );
    });
}

function populateSummaryWorksheet(
    workbook: ExcelJS.Workbook,
    payload: LogsheetExportPayload,
    logos: Logos,
): void {
    const sheet = workbook.addWorksheet('Rekapitulasi', {
        views: [
            { showGridLines: false, state: 'frozen', xSplit: 0, ySplit: 6 },
        ],
        pageSetup: {
            orientation: 'landscape',
            paperSize: 9,
            fitToPage: true,
            fitToWidth: 1,
            fitToHeight: 0,
        },
    });

    const widths = [6, 13, 22, 9, 26, 22, 14, 15, 17, 17];
    widths.forEach((w, idx) => (sheet.getColumn(idx + 1).width = w));
    const totalCols = widths.length;

    addLogos(workbook, sheet, totalCols, logos);

    put(
        sheet,
        2,
        1,
        `REKAPITULASI LOGSHEET OPERATOR ${payload.meta.unit.toUpperCase()}`,
        { bold: true, size: 13, align: 'center' },
    );
    mergeCells(sheet, 1, 0, 1, totalCols - 1);

    put(
        sheet,
        3,
        1,
        `Periode: ${payload.meta.period_label} (${payload.meta.total_days} hari) · Mesin: ${payload.meta.machine_label} · Total Lembar: ${payload.meta.total_entries} · Total Jam Terisi: ${payload.meta.total_filled_slots}`,
        { size: 9, align: 'center', italic: true },
    );
    mergeCells(sheet, 2, 0, 2, totalCols - 1);

    const headers = [
        'No',
        'Tanggal',
        'Mesin',
        'Shift',
        'Status Mesin',
        'Operator / Penginput',
        'Lembar Terisi',
        'Slot Jam Terisi',
        'Beban Puncak (kW)',
        'kWh Akhir',
    ];
    const headerRow = 5;
    sheet.getRow(headerRow).height = 24;
    headers.forEach((title, i) => put(sheet, headerRow, i + 1, title, HEAD));

    payload.summary.forEach((item, idx) => {
        const r = headerRow + 1 + idx;
        const statusDesc = !item.machine_status_code
            ? item.machine_status_label
            : item.machine_status_note
              ? `${item.machine_status_code} - ${item.machine_status_label} (${item.machine_status_note})`
              : `${item.machine_status_code} - ${item.machine_status_label}`;

        put(sheet, r, 1, idx + 1, CELL);
        put(sheet, r, 2, item.date_label, CELL);
        put(sheet, r, 3, item.engine, { ...CELL, align: 'left', bold: true });
        put(sheet, r, 4, item.shift, CELL);
        put(sheet, r, 5, statusDesc, { ...CELL, align: 'left', wrap: true });
        put(sheet, r, 6, item.operator_name, { ...CELL, align: 'left' });
        put(sheet, r, 7, `${item.sheets_filled} / ${item.sheets_total}`, CELL);
        put(sheet, r, 8, `${item.slots_filled} / ${item.slots_total}`, CELL);
        put(
            sheet,
            r,
            9,
            item.peak_load !== null ? numeric(item.peak_load) : '-',
            { ...CELL, align: 'right' },
        );
        put(
            sheet,
            r,
            10,
            item.kwh_last !== null ? numeric(item.kwh_last) : '-',
            { ...CELL, align: 'right' },
        );
    });
}

function uniqueSheetName(
    usedLower: Set<string>,
    entry: LogsheetExcel,
    includeDate: boolean,
    includeMachine: boolean,
    includeSheet: boolean,
): string {
    const clean = (raw: string) =>
        raw
            .replace(/[\\/?*[\]:]/g, ' ')
            .replace(/\s+/g, ' ')
            .trim();

    const datePart = entry.logDate ? entry.logDate.slice(5) : '';
    const parts: string[] = [];

    if (includeDate && datePart) {
        parts.push(datePart);
    }

    if (includeMachine) {
        parts.push(clean(entry.engine));
    }

    if (includeSheet && entry.sheet?.name) {
        parts.push(
            clean(entry.sheet.name)
                .replace(/^Logsheet\s+/i, '')
                .replace(/\s*\(.*?\)/g, ''),
        );
    }

    let base = parts.filter(Boolean).join(' ') || 'Logsheet';
    base = base.slice(0, 31).trim();

    let candidate = base;
    let counter = 2;

    while (usedLower.has(candidate.toLowerCase())) {
        const suffix = ` ${counter}`;
        candidate = `${base.slice(0, 31 - suffix.length).trim()}${suffix}`;
        counter++;
    }

    usedLower.add(candidate.toLowerCase());

    return candidate;
}

export async function downloadLogsheetWorkbook(
    data: LogsheetExcel,
    filename: string,
): Promise<void> {
    const workbook = new ExcelJS.Workbook();
    const sheet = workbook.addWorksheet('Logsheet', {
        pageSetup: {
            orientation: 'landscape',
            paperSize: 9,
            fitToPage: true,
            fitToWidth: 1,
            fitToHeight: 0,
        },
    });
    const logos = await loadLogos();
    populateLogsheetWorksheet(workbook, sheet, data, logos);

    await downloadWorkbook(workbook, filename);
}

export async function downloadMergedLogsheetWorkbook(
    payload: LogsheetExportPayload,
    filename?: string,
): Promise<void> {
    const workbook = new ExcelJS.Workbook();
    const logos = await loadLogos();
    const usedNames = new Set<string>();

    if (
        payload.meta.include_summary &&
        payload.entries.length > 1 &&
        payload.summary.length > 0
    ) {
        usedNames.add('rekapitulasi');
        populateSummaryWorksheet(workbook, payload, logos);
    }

    const multiDate = payload.meta.date_from !== payload.meta.date_to;
    const distinctMachines = new Set(payload.entries.map((e) => e.engine)).size;
    const multiMachine = distinctMachines > 1 || !multiDate;
    const hasMultiSheets = payload.entries.some((e) => Boolean(e.sheet?.name));

    for (const entry of payload.entries) {
        const tabName = uniqueSheetName(
            usedNames,
            entry,
            multiDate,
            multiMachine,
            hasMultiSheets,
        );
        const ws = workbook.addWorksheet(tabName, {
            pageSetup: {
                orientation: 'landscape',
                paperSize: 9,
                fitToPage: true,
                fitToWidth: 1,
                fitToHeight: 0,
            },
        });
        populateLogsheetWorksheet(workbook, ws, entry, logos);
    }

    const outName = filename || `${payload.meta.filename_base}.xlsx`;
    await downloadWorkbook(workbook, outName);
}
