import ExcelJS from 'exceljs';
import {
    formatIndonesianDateShort,
    formatIndonesianDateUpper,
} from '@/components/fuel-facility/penerimaan-bbm-form';
import type { PenerimaanBbmRecord } from '@/components/fuel-facility/penerimaan-bbm-form';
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

export async function downloadPenerimaanBbmExcel(
    receipt: PenerimaanBbmRecord,
    unitName: string,
): Promise<void> {
    const workbook = new ExcelJS.Workbook();
    const isMobil = receipt.transport_mode === 'mobil';
    const ws = workbook.addWorksheet(isMobil ? 'VIA MOBIL' : 'VIA KAPAL', {
        pageSetup: {
            paperSize: 9,
            orientation: 'portrait',
            fitToPage: true,
            fitToWidth: 1,
            fitToHeight: 1,
        },
    });

    setColWidths(ws, [5, 30, 11, 11, 11, 11, 11, 11]);

    // Kop IMS (rows 0..3)
    mergeCells(ws, 0, 0, 3, 1);
    mergeCells(ws, 0, 2, 0, 5);
    mergeCells(ws, 1, 2, 1, 5);
    mergeCells(ws, 2, 2, 3, 5);

    ws.getRow(1).getCell(3).value = 'PT PLN NUSANTARA POWER';
    ws.getRow(2).getCell(3).value = 'INTEGRATED MANAGEMENT SYSTEM';
    ws.getRow(3).getCell(3).value = isMobil
        ? 'FORMULIR PENERIMAAN BBM VIA MOBIL TRANSPORTIR'
        : 'FORMULIR PENERIMAAN BBM VIA KAPAL PENGANGKUT BBM';

    const metaRows: Array<[string, string]> = [
        [
            'No. Dokumen',
            `: ${receipt.no_dokumen || (isMobil ? 'FMKD-309-4.1.3.c.d.a.001' : 'FMKD-309-4.1.3.c.d.a.002')}`,
        ],
        ['Revisi', `: ${receipt.revisi || '-'}`],
        ['Tanggal', `: ${receipt.tanggal_dokumen || '-'}`],
        ['Halaman', `: ${receipt.halaman || ''}`],
    ];
    metaRows.forEach(([lbl, val], idx) => {
        ws.getRow(idx + 1).getCell(7).value = lbl;
        ws.getRow(idx + 1).getCell(8).value = val;
    });

    styleRange(ws, 0, 0, 3, 7, { size: 9, valign: 'center' });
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
        size: 9.5,
        align: 'center',
        wrap: true,
        border: true,
    });

    for (let r = 1; r <= 4; r++) {
        ws.getRow(r).height = 17;
    }

    const logoBase64 = await loadImageBase64('/logo/sidebar-logo.png');
    if (logoBase64) {
        const logoId = workbook.addImage({
            base64: logoBase64,
            extension: 'png',
        });
        ws.addImage(logoId, {
            tl: { col: 0.25, row: 0.35 },
            ext: { width: 135, height: 38 },
        });
    }

    let r = 5; // 0-based row after 1-row spacer

    const putTableHeader = () => {
        ws.getRow(r + 1).getCell(1).value = 'NO';
        ws.getRow(r + 1).getCell(2).value = 'URAIAN PEKERJAAN';
        ws.getRow(r + 1).getCell(3).value = 'KETERANGAN';
        mergeCells(ws, r, 2, r, 7);
        styleRange(ws, r, 0, r, 7, {
            fill: XLSX_COLORS.labelGrey,
            bold: true,
            size: 9,
            align: 'center',
        });
        ws.getRow(r + 1).height = 20;
        r++;
    };

    const putSection = (title: string) => {
        ws.getRow(r + 1).getCell(1).value = title;
        mergeCells(ws, r, 0, r, 7);
        styleRange(ws, r, 0, r, 7, {
            fill: XLSX_COLORS.categoryGrey,
            bold: true,
            size: 9.5,
            align: 'center',
        });
        ws.getRow(r + 1).height = 19;
        r++;
    };

    const putSimpleRow = (no: number | string, label: string, val: string) => {
        ws.getRow(r + 1).getCell(1).value = no;
        ws.getRow(r + 1).getCell(2).value = label;
        ws.getRow(r + 1).getCell(3).value = val;
        mergeCells(ws, r, 2, r, 7);
        styleRange(ws, r, 0, r, 7, { size: 9, align: 'left' });
        applyStyle(ws.getRow(r + 1).getCell(1), {
            align: 'center',
            size: 9,
            border: true,
        });
        applyStyle(ws.getRow(r + 1).getCell(2), {
            bold: true,
            size: 9,
            border: true,
        });
        ws.getRow(r + 1).height = 18;
        r++;
    };

    const putSplitRow = (
        no: number | string,
        label: string,
        leftVal: string,
        rightVal = '',
    ) => {
        ws.getRow(r + 1).getCell(1).value = no;
        ws.getRow(r + 1).getCell(2).value = label;
        ws.getRow(r + 1).getCell(3).value = leftVal;
        ws.getRow(r + 1).getCell(6).value = rightVal;
        mergeCells(ws, r, 2, r, 4);
        mergeCells(ws, r, 5, r, 7);
        styleRange(ws, r, 0, r, 7, { size: 9, align: 'left' });
        applyStyle(ws.getRow(r + 1).getCell(1), {
            align: 'center',
            size: 9,
            border: true,
        });
        applyStyle(ws.getRow(r + 1).getCell(2), {
            bold: true,
            size: 9,
            border: true,
        });
        ws.getRow(r + 1).height = 18;
        r++;
    };

    const slots = receipt.details.kompartemen;
    const tanggalStr = formatIndonesianDateUpper(receipt.tanggal);

    putTableHeader();
    putSplitRow(
        1,
        'TANGGAL',
        tanggalStr,
        `KETERLAMBATAN : ${receipt.keterlambatan || ''}`,
    );

    if (isMobil) {
        putSplitRow(2, 'JAM KELUAR DEPOT', receipt.details.jam_keluar_depot || '');
        putSplitRow(3, 'JAM MASUK PLTD', receipt.details.jam_masuk_pltd || '');
        putSimpleRow(
            4,
            'NO. POL. TRANSPORTIR',
            receipt.details.no_pol_transportir || '',
        );
        putSimpleRow(5, 'NO. DELIVERY ORDER', receipt.no_delivery_order || '');
        putSimpleRow(6, 'VOLUME ANGKUT', receipt.volume_angkut || '');
        putSimpleRow(7, 'KODE GUDANG', receipt.kode_gudang || '');
        putSimpleRow(8, 'TANKI STORAGE', receipt.tanki_storage || '');
        putSimpleRow(9, 'TRANSPORTIR', receipt.transportir || '');

        putSection('CHECKLIST (√)');
        putSimpleRow(10, 'NO. SEGEL', receipt.details.no_segel || '');

        // 11 Kondisi Segel
        ws.getRow(r + 1).getCell(1).value = 11;
        ws.getRow(r + 1).getCell(2).value = 'KONDISI SEGEL';
        mergeCells(ws, r, 0, r + 1, 0);
        mergeCells(ws, r, 1, r + 1, 1);
        for (let i = 0; i < 3; i++) {
            const c = 2 + i * 2;
            ws.getRow(r + 1).getCell(c + 1).value =
                slots[i].kondisi_segel === 'normal' ? '✓' : '';
            ws.getRow(r + 1).getCell(c + 2).value =
                slots[i].kondisi_segel === 'abnormal' ? '✓' : '';
            ws.getRow(r + 2).getCell(c + 1).value = 'NORMAL';
            ws.getRow(r + 2).getCell(c + 2).value = 'ABNORMAL';
        }
        styleRange(ws, r, 0, r + 1, 7, { size: 8.5, align: 'center' });
        applyStyle(ws.getRow(r + 1).getCell(2), {
            bold: true,
            size: 9,
            align: 'left',
            border: true,
        });
        r += 2;

        // 12 Sounding Tangki
        ws.getRow(r + 1).getCell(1).value = 12;
        ws.getRow(r + 1).getCell(2).value = 'SOUNDING TANGKI';
        mergeCells(ws, r, 0, r + 2, 0);
        mergeCells(ws, r, 1, r + 2, 1);
        for (let i = 0; i < 3; i++) {
            const c = 2 + i * 2;
            ws.getRow(r + 1).getCell(c + 1).value = 'mm';
            mergeCells(ws, r, c, r, c + 1);
            ws.getRow(r + 2).getCell(c + 1).value = slots[i].sounding_depot || '';
            ws.getRow(r + 2).getCell(c + 2).value = slots[i].sounding_pltd || '';
            ws.getRow(r + 3).getCell(c + 1).value = 'DEPOT';
            ws.getRow(r + 3).getCell(c + 2).value = 'PLTD';
        }
        styleRange(ws, r, 0, r + 2, 7, { size: 8.5, align: 'center' });
        applyStyle(ws.getRow(r + 1).getCell(2), {
            bold: true,
            size: 9,
            align: 'left',
            border: true,
        });
        r += 3;

        // 13 Pemeriksaan Mutu
        ws.getRow(r + 1).getCell(1).value = 13;
        ws.getRow(r + 1).getCell(2).value = 'PEMERIKSAAN MUTU/WARNA DAN BAU BBM';
        mergeCells(ws, r, 0, r + 1, 0);
        mergeCells(ws, r, 1, r + 1, 1);
        for (let i = 0; i < 3; i++) {
            const c = 2 + i * 2;
            ws.getRow(r + 1).getCell(c + 1).value =
                slots[i].mutu_bbm === 'normal' ? '✓' : '';
            ws.getRow(r + 1).getCell(c + 2).value =
                slots[i].mutu_bbm === 'tidak_normal' ||
                slots[i].mutu_bbm === 'rusak'
                    ? '✓'
                    : '';
            ws.getRow(r + 2).getCell(c + 1).value = 'NORMAL';
            ws.getRow(r + 2).getCell(c + 2).value =
                i === 0 ? 'T. NORMAL' : 'RUSAK';
        }
        styleRange(ws, r, 0, r + 1, 7, { size: 8.5, align: 'center', wrap: true });
        applyStyle(ws.getRow(r + 1).getCell(2), {
            bold: true,
            size: 9,
            align: 'left',
            wrap: true,
            border: true,
        });
        r += 2;

        putSection('PENGUKURAN BERAT JENIS');
        ws.getRow(r + 1).getCell(1).value = 14;
        ws.getRow(r + 1).getCell(2).value = '- TEMPERATUR';
        ws.getRow(r + 1).getCell(3).value = receipt.temperatur || '';
        ws.getRow(r + 2).getCell(2).value = '- DENSITY';
        ws.getRow(r + 2).getCell(3).value = receipt.density || '';
        mergeCells(ws, r, 0, r + 1, 0);
        mergeCells(ws, r, 2, r, 7);
        mergeCells(ws, r + 1, 2, r + 1, 7);
        styleRange(ws, r, 0, r + 1, 7, { size: 9, align: 'left' });
        applyStyle(ws.getRow(r + 1).getCell(1), {
            align: 'center',
            border: true,
        });
        applyStyle(ws.getRow(r + 1).getCell(2), { bold: true, border: true });
        applyStyle(ws.getRow(r + 2).getCell(2), { bold: true, border: true });
        r += 2;

        putSection('UNLOADING');
        ws.getRow(r + 1).getCell(1).value = 15;
        ws.getRow(r + 1).getCell(2).value =
            'PEMBACAAN FLOWMETER (SEBELUM-SESUDAH/JIKA ADA)';
        mergeCells(ws, r, 0, r + 1, 0);
        mergeCells(ws, r, 1, r + 1, 1);
        for (let i = 0; i < 3; i++) {
            const c = 2 + i * 2;
            ws.getRow(r + 1).getCell(c + 1).value =
                slots[i].flowmeter_sebelum || '';
            ws.getRow(r + 1).getCell(c + 2).value =
                slots[i].flowmeter_sesudah || '';
            ws.getRow(r + 2).getCell(c + 1).value = 'SEBELUM';
            ws.getRow(r + 2).getCell(c + 2).value = 'SESUDAH';
        }
        styleRange(ws, r, 0, r + 1, 7, { size: 8.5, align: 'center', wrap: true });
        applyStyle(ws.getRow(r + 1).getCell(2), {
            bold: true,
            size: 9,
            align: 'left',
            wrap: true,
            border: true,
        });
        r += 2;

        ws.getRow(r + 1).getCell(1).value = 16;
        ws.getRow(r + 1).getCell(2).value = 'KONDISI TANGKI MOBIL';
        mergeCells(ws, r, 0, r + 1, 0);
        mergeCells(ws, r, 1, r + 1, 1);
        for (let i = 0; i < 3; i++) {
            const c = 2 + i * 2;
            ws.getRow(r + 1).getCell(c + 1).value =
                slots[i].kondisi_tangki === 'kosong' ? '✓' : '';
            ws.getRow(r + 1).getCell(c + 2).value =
                slots[i].kondisi_tangki === 'tidak_kosong' ? '✓' : '';
            ws.getRow(r + 2).getCell(c + 1).value = 'KOSONG';
            ws.getRow(r + 2).getCell(c + 2).value = 'T. KOSONG';
        }
        styleRange(ws, r, 0, r + 1, 7, { size: 8.5, align: 'center' });
        applyStyle(ws.getRow(r + 1).getCell(2), {
            bold: true,
            size: 9,
            align: 'left',
            border: true,
        });
        r += 2;
    } else {
        putSplitRow(2, 'TANGGAL DATANG', receipt.details.tanggal_datang || '');
        putSplitRow(3, 'TANGGAL KELUAR', receipt.details.tanggal_keluar || '');
        putSimpleRow(4, 'NO BL', receipt.details.no_bl || '');
        putSimpleRow(5, 'NO. DELIVERY ORDER', receipt.no_delivery_order || '');
        putSimpleRow(6, 'ISI MUATAN', receipt.volume_angkut || '');
        putSimpleRow(7, 'KODE GUDANG', receipt.kode_gudang || '');

        putSection('CHECKLIST (√)');

        // 8 Portside
        ws.getRow(r + 1).getCell(1).value = 8;
        ws.getRow(r + 1).getCell(2).value = 'SOUNDING TANGKI CARGO (PORTSIDE)';
        mergeCells(ws, r, 0, r + 2, 0);
        mergeCells(ws, r, 1, r + 2, 1);
        for (let i = 0; i < 3; i++) {
            const c = 2 + i * 2;
            ws.getRow(r + 1).getCell(c + 1).value = 'mm';
            mergeCells(ws, r, c, r, c + 1);
            ws.getRow(r + 2).getCell(c + 1).value = slots[i].portside_mm || '';
            mergeCells(ws, r + 1, c, r + 1, c + 1);
            ws.getRow(r + 3).getCell(c + 1).value =
                `${slots[i].portside_status === 'sesuai' ? '✓ ' : ''}SESUAI`;
            ws.getRow(r + 3).getCell(c + 2).value =
                `${slots[i].portside_status === 'tidak_sesuai' ? '✓ ' : ''}T. SESUAI`;
        }
        styleRange(ws, r, 0, r + 2, 7, { size: 8.5, align: 'center', wrap: true });
        applyStyle(ws.getRow(r + 1).getCell(2), {
            bold: true,
            size: 9,
            align: 'left',
            wrap: true,
            border: true,
        });
        r += 3;

        // 9 Starboard
        ws.getRow(r + 1).getCell(1).value = 9;
        ws.getRow(r + 1).getCell(2).value =
            'SOUNDING TANGKI CARGO (STARBOARD)';
        mergeCells(ws, r, 0, r + 2, 0);
        mergeCells(ws, r, 1, r + 2, 1);
        for (let i = 0; i < 3; i++) {
            const c = 2 + i * 2;
            ws.getRow(r + 1).getCell(c + 1).value = 'mm';
            mergeCells(ws, r, c, r, c + 1);
            ws.getRow(r + 2).getCell(c + 1).value = slots[i].starboard_mm || '';
            mergeCells(ws, r + 1, c, r + 1, c + 1);
            ws.getRow(r + 3).getCell(c + 1).value =
                `${slots[i].starboard_status === 'sesuai' ? '✓ ' : ''}SESUAI`;
            ws.getRow(r + 3).getCell(c + 2).value =
                `${slots[i].starboard_status === 'tidak_sesuai' ? '✓ ' : ''}T. SESUAI`;
        }
        styleRange(ws, r, 0, r + 2, 7, { size: 8.5, align: 'center', wrap: true });
        applyStyle(ws.getRow(r + 1).getCell(2), {
            bold: true,
            size: 9,
            align: 'left',
            wrap: true,
            border: true,
        });
        r += 3;

        // 10 Bunker
        ws.getRow(r + 1).getCell(1).value = 10;
        ws.getRow(r + 1).getCell(2).value = 'SOUNDING TANGKI BUNKER';
        for (let i = 0; i < 3; i++) {
            const c = 2 + i * 2;
            ws.getRow(r + 1).getCell(c + 1).value = slots[i].bunker_sebelum || '';
            ws.getRow(r + 1).getCell(c + 2).value = slots[i].bunker_sesudah || '';
        }
        styleRange(ws, r, 0, r, 7, { size: 8.5, align: 'center' });
        applyStyle(ws.getRow(r + 1).getCell(2), {
            bold: true,
            size: 9,
            align: 'left',
            border: true,
        });
        r++;

        // 11 Mutu
        ws.getRow(r + 1).getCell(1).value = 11;
        ws.getRow(r + 1).getCell(2).value = 'PEMERIKSAAN MUTU/WARNA DAN BAU BBM';
        mergeCells(ws, r, 0, r + 1, 0);
        mergeCells(ws, r, 1, r + 1, 1);
        for (let i = 0; i < 3; i++) {
            const c = 2 + i * 2;
            ws.getRow(r + 1).getCell(c + 1).value =
                slots[i].mutu_bbm === 'normal' ? '✓' : '';
            ws.getRow(r + 1).getCell(c + 2).value =
                slots[i].mutu_bbm === 'tidak_normal' ||
                slots[i].mutu_bbm === 'rusak'
                    ? '✓'
                    : '';
            ws.getRow(r + 2).getCell(c + 1).value = 'NORMAL';
            ws.getRow(r + 2).getCell(c + 2).value =
                i === 0 ? 'T. NORMAL' : 'RUSAK';
        }
        styleRange(ws, r, 0, r + 1, 7, { size: 8.5, align: 'center', wrap: true });
        applyStyle(ws.getRow(r + 1).getCell(2), {
            bold: true,
            size: 9,
            align: 'left',
            wrap: true,
            border: true,
        });
        r += 2;

        putSection('PENGUKURAN BERAT JENIS');
        ws.getRow(r + 1).getCell(1).value = 12;
        ws.getRow(r + 1).getCell(2).value = '- TEMPERATUR';
        ws.getRow(r + 1).getCell(3).value = receipt.temperatur || '';
        ws.getRow(r + 2).getCell(2).value = '- DENSITY';
        ws.getRow(r + 2).getCell(3).value = receipt.density || '';
        mergeCells(ws, r, 0, r + 1, 0);
        mergeCells(ws, r, 2, r, 7);
        mergeCells(ws, r + 1, 2, r + 1, 7);
        styleRange(ws, r, 0, r + 1, 7, { size: 9, align: 'left' });
        applyStyle(ws.getRow(r + 1).getCell(1), {
            align: 'center',
            border: true,
        });
        applyStyle(ws.getRow(r + 1).getCell(2), { bold: true, border: true });
        applyStyle(ws.getRow(r + 2).getCell(2), { bold: true, border: true });
        r += 2;

        putSection('UNLOADING');
        ws.getRow(r + 1).getCell(1).value = 13;
        ws.getRow(r + 1).getCell(2).value =
            'PEMBACAAN FLOWMETER (SEBELUM-SESUDAH/JIKA ADA)';
        mergeCells(ws, r, 0, r + 1, 0);
        mergeCells(ws, r, 1, r + 1, 1);
        for (let i = 0; i < 3; i++) {
            const c = 2 + i * 2;
            ws.getRow(r + 1).getCell(c + 1).value =
                slots[i].flowmeter_sebelum || '';
            ws.getRow(r + 1).getCell(c + 2).value =
                slots[i].flowmeter_sesudah || '';
            ws.getRow(r + 2).getCell(c + 1).value = 'SEBELUM';
            ws.getRow(r + 2).getCell(c + 2).value = 'SESUDAH';
        }
        styleRange(ws, r, 0, r + 1, 7, { size: 8.5, align: 'center', wrap: true });
        applyStyle(ws.getRow(r + 1).getCell(2), {
            bold: true,
            size: 9,
            align: 'left',
            wrap: true,
            border: true,
        });
        r += 2;

        ws.getRow(r + 1).getCell(1).value = 14;
        ws.getRow(r + 1).getCell(2).value = 'KONDISI TANGKI';
        mergeCells(ws, r, 0, r + 1, 0);
        mergeCells(ws, r, 1, r + 1, 1);
        for (let i = 0; i < 3; i++) {
            const c = 2 + i * 2;
            ws.getRow(r + 1).getCell(c + 1).value =
                slots[i].kondisi_tangki === 'kosong' ? '✓' : '';
            ws.getRow(r + 1).getCell(c + 2).value =
                slots[i].kondisi_tangki === 'tidak_kosong' ? '✓' : '';
            ws.getRow(r + 2).getCell(c + 1).value = 'KOSONG';
            ws.getRow(r + 2).getCell(c + 2).value = 'T. KOSONG';
        }
        styleRange(ws, r, 0, r + 1, 7, { size: 8.5, align: 'center' });
        applyStyle(ws.getRow(r + 1).getCell(2), {
            bold: true,
            size: 9,
            align: 'left',
            border: true,
        });
        r += 2;
    }

    // Footer penanda tangan: Kiri TRANSPORTIR, Kanan PETUGAS PENERIMA + TTD BARCODE
    r++;
    const dateLine = `${(receipt.lokasi_ttd || 'KENDARI').toUpperCase()}, ${formatIndonesianDateShort(receipt.tanggal_ttd || receipt.tanggal)}`;
    ws.getRow(r + 1).getCell(5).value = dateLine;
    mergeCells(ws, r, 4, r, 7);
    applyStyle(ws.getRow(r + 1).getCell(5), {
        bold: true,
        size: 9,
        align: 'center',
    });
    r++;

    const qrRowStart = r;
    ws.getRow(r + 1).height = 56;
    if (receipt.petugas_qr) {
        const qrBase64 = await loadImageBase64(receipt.petugas_qr);
        if (qrBase64) {
            const qrId = workbook.addImage({
                base64: qrBase64,
                extension: 'png',
            });
            ws.addImage(qrId, {
                tl: { col: 5.5, row: qrRowStart + 0.08 },
                ext: { width: 64, height: 64 },
            });
        }
    }
    r++;

    ws.getRow(r + 1).getCell(1).value =
        (receipt.nama_transportir || '....................').toUpperCase();
    mergeCells(ws, r, 0, r, 2);
    applyStyle(ws.getRow(r + 1).getCell(1), {
        bold: true,
        size: 9,
        align: 'center',
    });

    ws.getRow(r + 1).getCell(5).value =
        (receipt.nama_petugas_penerima || '....................').toUpperCase();
    mergeCells(ws, r, 4, r, 7);
    applyStyle(ws.getRow(r + 1).getCell(5), {
        bold: true,
        size: 9,
        align: 'center',
    });
    r++;

    ws.getRow(r + 1).getCell(1).value = 'TRANSPORTIR';
    mergeCells(ws, r, 0, r, 2);
    applyStyle(ws.getRow(r + 1).getCell(1), {
        bold: true,
        size: 9,
        align: 'center',
    });

    ws.getRow(r + 1).getCell(5).value = 'PETUGAS PENERIMA';
    mergeCells(ws, r, 4, r, 7);
    applyStyle(ws.getRow(r + 1).getCell(5), {
        bold: true,
        size: 9,
        align: 'center',
    });

    const slugUnit = unitName.toLowerCase().replace(/[^a-z0-9]+/g, '-');
    await downloadWorkbook(
        workbook,
        `penerimaan-bbm-${receipt.transport_mode}-${slugUnit}-${receipt.tanggal}.xlsx`,
    );
}
