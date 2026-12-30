import ExcelJS from 'exceljs';
import type { RekapPenerimaanData } from '@/components/fuel-facility/rekap-penerimaan-bbm-sheet';
import {
    applyStyle,
    downloadWorkbook,
    loadImageBase64,
    mergeCells,
    setColWidths,
    XLSX_COLORS,
} from '@/lib/jadwal-excel';

const BORDER_ALL = {
    top: { style: 'thin' as const, color: { argb: 'FF000000' } },
    bottom: { style: 'thin' as const, color: { argb: 'FF000000' } },
    left: { style: 'thin' as const, color: { argb: 'FF000000' } },
    right: { style: 'thin' as const, color: { argb: 'FF000000' } },
};

function styleRange(
    ws: ExcelJS.Worksheet,
    r1: number,
    c1: number,
    r2: number,
    c2: number,
    spec: Parameters<typeof applyStyle>[1] = {},
) {
    for (let r = r1; r <= r2; r++) {
        for (let c = c1; c <= c2; c++) {
            const cell = ws.getRow(r + 1).getCell(c + 1);
            applyStyle(cell, { ...spec, border: true });
            cell.border = BORDER_ALL;
        }
    }
}

export async function downloadRekapPenerimaanBbmExcel(
    rekap: RekapPenerimaanData,
    unitName: string,
    month: number,
    year: number,
    filterSuffix?: string,
): Promise<void> {
    const workbook = new ExcelJS.Workbook();
    const ws = workbook.addWorksheet('REKAP PENERIMAAN BBM', {
        pageSetup: {
            paperSize: 9,
            orientation: 'landscape',
            fitToPage: true,
            fitToWidth: 1,
            fitToHeight: 0,
        },
    });

    // 10 columns: NO | UNIT | TRANSPORTIR LAUT | TRANSPORTIR | NO. POLISI | NO DO/BL | JAM | PENERIMA NAMA | PENERIMA TTD | KETERANGAN VOLUME (LITER)
    setColWidths(ws, [5, 22, 20, 20, 14, 16, 12, 20, 10, 22]);

    // Kop IMS (rows 0..3)
    mergeCells(ws, 0, 0, 3, 1);
    mergeCells(ws, 0, 2, 0, 7);
    mergeCells(ws, 1, 2, 1, 7);
    mergeCells(ws, 2, 2, 3, 7);

    ws.getRow(1).getCell(3).value = 'PT PLN NUSANTARA POWER';
    ws.getRow(2).getCell(3).value = 'INTEGRATED MANAGEMENT SYSTEM';
    ws.getRow(3).getCell(3).value = 'FORMULIR REKAP PENERIMAAN BBM';

    const metaRows: Array<[string, string]> = [
        ['No. Dokum', `: ${rekap.document_number}`],
        ['Revisi', `: ${rekap.revisi}`],
        ['Tanggal', `: ${rekap.tanggal_dokumen}`],
        ['Halaman', `: ${rekap.halaman}`],
    ];
    metaRows.forEach(([lbl, val], idx) => {
        ws.getRow(idx + 1).getCell(9).value = lbl;
        ws.getRow(idx + 1).getCell(10).value = val;
    });

    styleRange(ws, 0, 0, 3, 9, { size: 9, valign: 'center' });
    applyStyle(ws.getRow(1).getCell(3), {
        bold: true,
        size: 11,
        align: 'center',
        border: true,
    });
    applyStyle(ws.getRow(2).getCell(3), {
        bold: true,
        size: 10,
        align: 'center',
        border: true,
    });
    applyStyle(ws.getRow(3).getCell(3), {
        bold: true,
        size: 11,
        align: 'center',
        border: true,
    });

    for (let r = 1; r <= 4; r++) {
        ws.getRow(r).height = 18;
    }

    const logoBase64 = await loadImageBase64('/logo/sidebar-logo.png');

    if (logoBase64) {
        const logoId = workbook.addImage({
            base64: logoBase64,
            extension: 'png',
        });
        ws.addImage(logoId, {
            tl: { col: 0.25, row: 0.35 },
            ext: { width: 150, height: 42 },
        });
    }

    // Header 2 rows (rows 5..6, 0-based)
    const headerRow = 5;
    ws.getRow(headerRow + 1).getCell(1).value = 'NO';
    ws.getRow(headerRow + 1).getCell(2).value = 'UNIT';
    ws.getRow(headerRow + 1).getCell(3).value = 'TRANSPORTIR LAUT';
    ws.getRow(headerRow + 1).getCell(4).value = 'TRANSPORTIR';
    ws.getRow(headerRow + 1).getCell(5).value = 'NO. POLISI';
    ws.getRow(headerRow + 1).getCell(6).value = 'NO DO/BL';
    ws.getRow(headerRow + 1).getCell(7).value = 'JAM';
    ws.getRow(headerRow + 1).getCell(8).value = 'PENERIMA';
    ws.getRow(headerRow + 1).getCell(10).value =
        'KETERANGAN VOLUME (LITER)';
    ws.getRow(headerRow + 2).getCell(8).value = 'NAMA';
    ws.getRow(headerRow + 2).getCell(9).value = 'TTD';

    [0, 1, 2, 3, 4, 5, 6, 9].forEach((c) => {
        mergeCells(ws, headerRow, c, headerRow + 1, c);
    });
    mergeCells(ws, headerRow, 7, headerRow, 8);

    styleRange(ws, headerRow, 0, headerRow + 1, 9, {
        fill: XLSX_COLORS.labelGrey,
        bold: true,
        size: 9,
        align: 'center',
        wrap: true,
    });
    ws.getRow(headerRow + 1).height = 18;
    ws.getRow(headerRow + 2).height = 18;

    const totalRows = Math.max(12, rekap.rows.length);
    const startRow = headerRow + 2;

    for (let i = 0; i < totalRows; i++) {
        const r = startRow + i;
        const item = rekap.rows[i];

        ws.getRow(r + 1).getCell(1).value = i + 1;
        ws.getRow(r + 1).getCell(2).value = item?.unit ?? '';
        ws.getRow(r + 1).getCell(3).value = item?.transportir_laut ?? '';
        ws.getRow(r + 1).getCell(4).value = item?.transportir ?? '';
        ws.getRow(r + 1).getCell(5).value = item?.no_polisi ?? '';
        ws.getRow(r + 1).getCell(6).value = item?.no_do_bl ?? '';
        ws.getRow(r + 1).getCell(7).value = item?.jam ?? '';
        ws.getRow(r + 1).getCell(8).value = item?.penerima_nama ?? '';
        ws.getRow(r + 1).getCell(9).value = '';
        ws.getRow(r + 1).getCell(10).value = item?.volume_liter ?? '';

        styleRange(ws, r, 0, r, 9, {
            size: 9,
            align: 'left',
            wrap: true,
        });
        [0, 4, 5, 6, 8, 9].forEach((c) => {
            applyStyle(ws.getRow(r + 1).getCell(c + 1), {
                align: 'center',
                size: 9,
                wrap: true,
                border: true,
            });
        });
        ws.getRow(r + 1).height = item ? 34 : 20;

        if (item?.penerima_qr) {
            const qrBase64 = await loadImageBase64(item.penerima_qr);

            if (qrBase64) {
                const qrId = workbook.addImage({
                    base64: qrBase64,
                    extension: 'png',
                });
                ws.addImage(qrId, {
                    tl: { col: 8.18, row: r + 0.08 },
                    ext: { width: 38, height: 38 },
                });
            }
        }
    }

    const slugUnit = unitName.toLowerCase().replace(/[^a-z0-9]+/g, '-');
    const mm = String(month).padStart(2, '0');
    const periodPart = filterSuffix ? filterSuffix : `${year}-${mm}`;
    await downloadWorkbook(
        workbook,
        `rekap-penerimaan-bbm-${slugUnit}-${periodPart}.xlsx`,
    );
}
