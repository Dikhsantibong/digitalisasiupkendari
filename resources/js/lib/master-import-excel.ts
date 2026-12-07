import ExcelJS from 'exceljs';
import { applyStyle, downloadWorkbook, XLSX_COLORS } from '@/lib/jadwal-excel';

export const SHEET_NAMES = {
    GUIDE: 'PETUNJUK',
    REF: '_REF',
    PEGAWAI: 'PEGAWAI',
    TANGKI_BBM: 'TANGKI_BBM',
    PELUMAS: 'PELUMAS',
    KWH_METER: 'KWH_METER',
} as const;

export type MasterSheetKey = 'pegawai' | 'tangki_bbm' | 'pelumas' | 'kwh_meter';

export type EnumOption = {
    value: string;
    label: string;
};

export type BbmTypeOption = {
    id: number;
    code: string;
    name: string;
};

export type MasterImportReferences = {
    bbm_types: BbmTypeOption[];
    positions: string[];
    tank_jenis: EnumOption[];
    tank_fuel_types: EnumOption[];
    lubricant_units: EnumOption[];
    kwh_categories: EnumOption[];
    regu: string[];
};

export type EmployeeImportRow = {
    row_number?: number;
    nama: string;
    nip: string;
    jabatan: string;
    regu: string;
    leader_shift: string;
    aktif: string;
};

export type FuelTankImportRow = {
    row_number?: number;
    kode: string;
    nama: string;
    jenis_tangki: string;
    jenis_bbm: string;
    kelompok_bbm: string;
    kapasitas_liter: string;
    tangki_harian: string;
    urutan: string;
    aktif: string;
};

export type LubricantImportRow = {
    row_number?: number;
    kode: string;
    nama: string;
    satuan: string;
    urutan: string;
    aktif: string;
};

export type KwhMeterImportRow = {
    row_number?: number;
    nama: string;
    kategori: string;
    nama_mesin: string;
    urutan: string;
    aktif: string;
};

export type UnitSnapshot = {
    unit: {
        id: number;
        code: string | null;
        name: string;
        service_unit: string | null;
    };
    counts: Record<MasterSheetKey, number>;
    machines: string[];
    bbm_types?: BbmTypeOption[];
    existing: {
        pegawai: EmployeeImportRow[];
        tangki_bbm: FuelTankImportRow[];
        pelumas: LubricantImportRow[];
        kwh_meter: KwhMeterImportRow[];
    };
};

export type ParsedMasterWorkbook = {
    templateUnitId: number | null;
    templateUnitCode: string | null;
    templateUnitName: string | null;
    templateVersion: string | null;
    foundSheets: MasterSheetKey[];
    sheets: {
        pegawai: EmployeeImportRow[];
        tangki_bbm: FuelTankImportRow[];
        pelumas: LubricantImportRow[];
        kwh_meter: KwhMeterImportRow[];
    };
};

export const HEADERS: Record<MasterSheetKey, readonly string[]> = {
    pegawai: [
        'Nama Lengkap *',
        'NIP / NID',
        'Jabatan',
        'Regu',
        'Leader Shift (Ya/Tidak)',
        'Aktif (Ya/Tidak)',
    ],
    tangki_bbm: [
        'Kode Tangki',
        'Nama Tangki *',
        'Jenis Tangki',
        'Jenis BBM *',
        'Kelompok BBM *',
        'Kapasitas (Liter)',
        'Tangki Harian (Ya/Tidak)',
        'Urutan',
        'Aktif (Ya/Tidak)',
    ],
    pelumas: [
        'Kode Pelumas',
        'Nama Pelumas *',
        'Satuan *',
        'Urutan',
        'Aktif (Ya/Tidak)',
    ],
    kwh_meter: [
        'Nama kWh Meter *',
        'Kategori *',
        'Nama Mesin',
        'Urutan',
        'Aktif (Ya/Tidak)',
    ],
};

const HINTS: Record<MasterSheetKey, readonly string[]> = {
    pegawai: [
        'Wajib diisi. Nama lengkap pegawai',
        'Opsional (unik). Contoh: 8812345KP',
        'Pilih dropdown / tulis jabatan (Project Leader, Operator, Harmes, dll)',
        'Kosongkan jika Non-Shift, atau pilih A / B / C / D',
        'Pilih Ya jika Leader Shift Regu (butuh Regu)',
        'Pilih Ya / Tidak (bawaan: Ya)',
    ],
    tangki_bbm: [
        'Opsional. Contoh: T-01',
        'Wajib diisi. Contoh: Tangki Timbun HSD #1',
        'Pilih: Storage / Setlink / Transfer / Service',
        'Wajib diisi (pilih dropdown: HSD, B30, B40, MFO, dll)',
        'Wajib diisi: HSD atau MFO',
        'Angka dalam liter. Contoh: 100000',
        'Pilih Ya jika tangki harian, selain itu Tidak',
        'Angka urutan tampil (1, 2, 3...)',
        'Pilih Ya / Tidak (bawaan: Ya)',
    ],
    pelumas: [
        'Opsional. Contoh: OIL-01',
        'Wajib diisi (unik per unit). Contoh: Meditran SX 15W/40',
        'Wajib diisi: Liter / Drum / Kg (Grease)',
        'Angka urutan tampil (1, 2, 3...)',
        'Pilih Ya / Tidak (bawaan: Ya)',
    ],
    kwh_meter: [
        'Wajib diisi. Contoh: kWh Produksi Mesin #1',
        'Wajib diisi: kWh Produksi / kWh PS / Susut Trafo / kWh Netto',
        'Opsional. Harus sama persis dengan nama mesin di unit ini',
        'Angka urutan tampil (1, 2, 3...)',
        'Pilih Ya / Tidak (bawaan: Ya)',
    ],
};

const COLUMN_WIDTHS: Record<MasterSheetKey, readonly number[]> = {
    pegawai: [32, 20, 28, 12, 22, 16],
    tangki_bbm: [16, 30, 18, 16, 18, 18, 22, 12, 16],
    pelumas: [18, 36, 18, 12, 16],
    kwh_meter: [34, 22, 28, 12, 16],
};

const EXCEL_COLORS = {
    plnDarkBlue: '0B6AA2',
    plnBlue: '0C7DBB',
    plnLightBlue: 'EAF4FB',
    warningBg: 'FEE2E2',
    warningText: '991B1B',
    amberBg: 'FEF3C7',
    amberText: '92400E',
    subtleText: '40566B',
    border: 'CFE1EE',
} as const;

const WARNING_LINE =
    'PERINGATAN: JANGAN UBAH NAMA SHEET, BARIS HEADER (BARIS 1–4), ATAU URUTAN KOLOM! Isi data mulai Baris 5. Sheet kosong tidak mengubah data lama.';

const VALIDATION_MAX_ROW = 300;

/**
 * Build and download an official `.xlsx` Master Data template tailored to a single
 * unit, including format-preservation warnings and `_REF` dropdown validations.
 */
export async function downloadMasterImportTemplate(
    snapshot: UnitSnapshot,
    references: MasterImportReferences,
    includeExisting: boolean,
): Promise<void> {
    const workbook = new ExcelJS.Workbook();
    workbook.creator = 'KIT-SIPP — PT PLN Nusantara Power UP Kendari';
    workbook.created = new Date();

    const refRanges = buildReferenceSheet(workbook, snapshot, references);
    buildGuideSheet(workbook, snapshot, references);

    buildDataSheet(workbook, {
        sheetName: SHEET_NAMES.PEGAWAI,
        key: 'pegawai',
        title: `TEMPLATE IMPORT MASTER PEGAWAI — ${snapshot.unit.name.toUpperCase()}`,
        rows: (includeExisting ? snapshot.existing.pegawai : []).map((r) => [
            r.nama,
            r.nip,
            r.jabatan,
            r.regu,
            r.leader_shift,
            r.aktif,
        ]),
        textColumns: [2],
        validations: [
            refRanges.positions
                ? {
                      col: 3,
                      formula: refRanges.positions,
                      errorStyle: 'warning',
                      errorTitle: 'Saran Jabatan',
                      error: 'Jabatan penanda tangan resmi harus sesuai daftar. Tekan Continue jika mengisi jabatan lapangan/staf lain.',
                  }
                : null,
            refRanges.regu
                ? {
                      col: 4,
                      formula: refRanges.regu,
                      errorStyle: 'stop',
                      errorTitle: 'Regu Tidak Valid',
                      error: 'Pilih salah satu Regu: A, B, C, atau D (atau kosongkan untuk Non-Shift).',
                  }
                : null,
            {
                col: 5,
                formula: refRanges.yaTidak,
                errorStyle: 'stop',
                errorTitle: 'Nilai Tidak Valid',
                error: 'Pilih Ya atau Tidak.',
            },
            {
                col: 6,
                formula: refRanges.yaTidak,
                errorStyle: 'stop',
                errorTitle: 'Nilai Tidak Valid',
                error: 'Pilih Ya atau Tidak.',
            },
        ],
    });

    buildDataSheet(workbook, {
        sheetName: SHEET_NAMES.TANGKI_BBM,
        key: 'tangki_bbm',
        title: `TEMPLATE IMPORT TANGKI BBM — ${snapshot.unit.name.toUpperCase()}`,
        rows: (includeExisting ? snapshot.existing.tangki_bbm : []).map((r) => [
            r.kode,
            r.nama,
            r.jenis_tangki,
            r.jenis_bbm,
            r.kelompok_bbm,
            r.kapasitas_liter !== '' && !Number.isNaN(Number(r.kapasitas_liter))
                ? Number(r.kapasitas_liter)
                : r.kapasitas_liter,
            r.tangki_harian,
            r.urutan !== '' && !Number.isNaN(Number(r.urutan))
                ? Number(r.urutan)
                : r.urutan,
            r.aktif,
        ]),
        textColumns: [1],
        validations: [
            refRanges.tankJenis
                ? {
                      col: 3,
                      formula: refRanges.tankJenis,
                      errorStyle: 'stop',
                      errorTitle: 'Jenis Tangki Tidak Valid',
                      error: 'Pilih Storage, Setlink, Transfer, atau Service.',
                  }
                : null,
            refRanges.bbmTypes
                ? {
                      col: 4,
                      formula: refRanges.bbmTypes,
                      errorStyle: 'stop',
                      errorTitle: 'Jenis BBM Tidak Valid',
                      error: 'Pilih Jenis BBM dari daftar master aplikasi.',
                  }
                : null,
            refRanges.tankFuelTypes
                ? {
                      col: 5,
                      formula: refRanges.tankFuelTypes,
                      errorStyle: 'stop',
                      errorTitle: 'Kelompok BBM Tidak Valid',
                      error: 'Pilih HSD atau MFO.',
                  }
                : null,
            {
                col: 7,
                formula: refRanges.yaTidak,
                errorStyle: 'stop',
                errorTitle: 'Nilai Tidak Valid',
                error: 'Pilih Ya atau Tidak.',
            },
            {
                col: 9,
                formula: refRanges.yaTidak,
                errorStyle: 'stop',
                errorTitle: 'Nilai Tidak Valid',
                error: 'Pilih Ya atau Tidak.',
            },
        ],
    });

    buildDataSheet(workbook, {
        sheetName: SHEET_NAMES.PELUMAS,
        key: 'pelumas',
        title: `TEMPLATE IMPORT JENIS PELUMAS — ${snapshot.unit.name.toUpperCase()}`,
        rows: (includeExisting ? snapshot.existing.pelumas : []).map((r) => [
            r.kode,
            r.nama,
            r.satuan,
            r.urutan !== '' && !Number.isNaN(Number(r.urutan))
                ? Number(r.urutan)
                : r.urutan,
            r.aktif,
        ]),
        textColumns: [1],
        validations: [
            refRanges.lubricantUnits
                ? {
                      col: 3,
                      formula: refRanges.lubricantUnits,
                      errorStyle: 'stop',
                      errorTitle: 'Satuan Tidak Valid',
                      error: 'Pilih Liter, Drum, atau Kg (Grease).',
                  }
                : null,
            {
                col: 5,
                formula: refRanges.yaTidak,
                errorStyle: 'stop',
                errorTitle: 'Nilai Tidak Valid',
                error: 'Pilih Ya atau Tidak.',
            },
        ],
    });

    buildDataSheet(workbook, {
        sheetName: SHEET_NAMES.KWH_METER,
        key: 'kwh_meter',
        title: `TEMPLATE IMPORT KWH METER — ${snapshot.unit.name.toUpperCase()}`,
        rows: (includeExisting ? snapshot.existing.kwh_meter : []).map((r) => [
            r.nama,
            r.kategori,
            r.nama_mesin,
            r.urutan !== '' && !Number.isNaN(Number(r.urutan))
                ? Number(r.urutan)
                : r.urutan,
            r.aktif,
        ]),
        textColumns: [],
        validations: [
            refRanges.kwhCategories
                ? {
                      col: 2,
                      formula: refRanges.kwhCategories,
                      errorStyle: 'stop',
                      errorTitle: 'Kategori Tidak Valid',
                      error: 'Pilih kWh Produksi, kWh PS, Susut Trafo, atau kWh Netto.',
                  }
                : null,
            refRanges.machines
                ? {
                      col: 3,
                      formula: refRanges.machines,
                      errorStyle: 'stop',
                      errorTitle: 'Nama Mesin Tidak Dikenal',
                      error: `Pilih mesin yang terdaftar di unit ${snapshot.unit.name}, atau kosongkan.`,
                  }
                : null,
            {
                col: 5,
                formula: refRanges.yaTidak,
                errorStyle: 'stop',
                errorTitle: 'Nilai Tidak Valid',
                error: 'Pilih Ya atau Tidak.',
            },
        ],
    });

    const slug = (snapshot.unit.code || snapshot.unit.name)
        .replace(/[^A-Za-z0-9_-]+/g, '_')
        .replace(/^_+|_+$/g, '');
    const suffix = includeExisting ? '_Data_Existing' : '';
    await downloadWorkbook(workbook, `Template_Master_${slug}${suffix}.xlsx`);
}

/**
 * Parse an uploaded `.xlsx` file generated from the official template. Rejects
 * files whose sheet names or Row 4 header columns were altered.
 */
export async function parseMasterImportWorkbook(
    file: File,
): Promise<ParsedMasterWorkbook> {
    const buffer = await file.arrayBuffer();
    const workbook = new ExcelJS.Workbook();
    await workbook.xlsx.load(buffer);

    const refMeta = readRefMetadata(workbook.getWorksheet(SHEET_NAMES.REF));

    const foundSheets: MasterSheetKey[] = [];
    const sheets: ParsedMasterWorkbook['sheets'] = {
        pegawai: [],
        tangki_bbm: [],
        pelumas: [],
        kwh_meter: [],
    };

    const mapping: Array<{ key: MasterSheetKey; sheetName: string }> = [
        { key: 'pegawai', sheetName: SHEET_NAMES.PEGAWAI },
        { key: 'tangki_bbm', sheetName: SHEET_NAMES.TANGKI_BBM },
        { key: 'pelumas', sheetName: SHEET_NAMES.PELUMAS },
        { key: 'kwh_meter', sheetName: SHEET_NAMES.KWH_METER },
    ];

    for (const { key, sheetName } of mapping) {
        const ws = workbook.getWorksheet(sheetName);

        if (!ws) {
            continue;
        }

        foundSheets.push(key);
        validateHeaders(ws, sheetName, HEADERS[key]);

        const rawRows = readDataRows(ws, HEADERS[key].length);

        if (key === 'pegawai') {
            sheets.pegawai = rawRows.map(({ rowNumber, cells }) => ({
                row_number: rowNumber,
                nama: cells[0],
                nip: cells[1],
                jabatan: cells[2],
                regu: cells[3],
                leader_shift: cells[4],
                aktif: cells[5],
            }));
        } else if (key === 'tangki_bbm') {
            sheets.tangki_bbm = rawRows.map(({ rowNumber, cells }) => ({
                row_number: rowNumber,
                kode: cells[0],
                nama: cells[1],
                jenis_tangki: cells[2],
                jenis_bbm: cells[3],
                kelompok_bbm: cells[4],
                kapasitas_liter: cells[5],
                tangki_harian: cells[6],
                urutan: cells[7],
                aktif: cells[8],
            }));
        } else if (key === 'pelumas') {
            sheets.pelumas = rawRows.map(({ rowNumber, cells }) => ({
                row_number: rowNumber,
                kode: cells[0],
                nama: cells[1],
                satuan: cells[2],
                urutan: cells[3],
                aktif: cells[4],
            }));
        } else if (key === 'kwh_meter') {
            sheets.kwh_meter = rawRows.map(({ rowNumber, cells }) => ({
                row_number: rowNumber,
                nama: cells[0],
                kategori: cells[1],
                nama_mesin: cells[2],
                urutan: cells[3],
                aktif: cells[4],
            }));
        }
    }

    if (foundSheets.length === 0) {
        throw new Error(
            'Format file Excel tidak sesuai template resmi. Sheet PEGAWAI, TANGKI_BBM, PELUMAS, atau KWH_METER tidak ditemukan.',
        );
    }

    return {
        ...refMeta,
        foundSheets,
        sheets,
    };
}

function buildReferenceSheet(
    workbook: ExcelJS.Workbook,
    snapshot: UnitSnapshot,
    references: MasterImportReferences,
) {
    const ws = workbook.addWorksheet(SHEET_NAMES.REF, {
        state: 'veryHidden',
    });

    const writeCol = (
        col: number,
        header: string,
        values: string[],
    ): string | null => {
        ws.getRow(1).getCell(col).value = header;
        values.forEach((val, idx) => {
            ws.getRow(idx + 2).getCell(col).value = val;
        });

        if (values.length === 0) {
            return null;
        }

        const colLetter = ws.getColumn(col).letter;

        return `=${SHEET_NAMES.REF}!$${colLetter}$2:$${colLetter}$${values.length + 1}`;
    };

    const bbmTypeOptions = snapshot.bbm_types ?? references.bbm_types;
    const positions = writeCol(1, 'Jabatan', references.positions);
    const bbmTypes = writeCol(
        2,
        'JenisBBM',
        bbmTypeOptions.map((b) => b.code),
    );
    const tankFuelTypes = writeCol(
        3,
        'KelompokBBM',
        references.tank_fuel_types.map((t) => t.label),
    );
    const tankJenis = writeCol(
        4,
        'JenisTangki',
        references.tank_jenis.map((t) => t.label),
    );
    const lubricantUnits = writeCol(
        5,
        'SatuanPelumas',
        references.lubricant_units.map((u) => u.label),
    );
    const kwhCategories = writeCol(
        6,
        'KategoriKwh',
        references.kwh_categories.map((k) => k.label),
    );
    const regu = writeCol(7, 'Regu', references.regu);
    const yaTidak = writeCol(8, 'YaTidak', ['Ya', 'Tidak'])!;
    const machines = writeCol(9, 'MesinUnit', snapshot.machines);

    // Metadata keys in columns K-L for cross-unit warning checks on upload.
    const meta: Array<[string, string]> = [
        ['template_version', '1.0'],
        ['unit_id', String(snapshot.unit.id)],
        ['unit_code', snapshot.unit.code ?? ''],
        ['unit_name', snapshot.unit.name],
    ];
    ws.getRow(1).getCell(11).value = 'meta_key';
    ws.getRow(1).getCell(12).value = 'meta_value';
    meta.forEach(([k, v], idx) => {
        ws.getRow(idx + 2).getCell(11).value = k;
        ws.getRow(idx + 2).getCell(12).value = v;
    });

    return {
        positions,
        bbmTypes,
        tankFuelTypes,
        tankJenis,
        lubricantUnits,
        kwhCategories,
        regu,
        yaTidak,
        machines,
    };
}

function buildGuideSheet(
    workbook: ExcelJS.Workbook,
    snapshot: UnitSnapshot,
    references: MasterImportReferences,
): void {
    const ws = workbook.addWorksheet(SHEET_NAMES.GUIDE);
    ws.getColumn(1).width = 28;
    ws.getColumn(2).width = 44;
    ws.getColumn(3).width = 48;

    ws.mergeCells('A1:C1');
    const titleCell = ws.getCell('A1');
    titleCell.value = `TEMPLATE IMPORT MASTER DATA PEMBANGKIT — ${snapshot.unit.name.toUpperCase()}`;
    applyStyle(titleCell, {
        fill: EXCEL_COLORS.plnDarkBlue,
        color: XLSX_COLORS.white,
        bold: true,
        size: 13,
        align: 'left',
        border: true,
    });
    ws.getRow(1).height = 28;

    ws.mergeCells('A2:C2');
    const unitInfoCell = ws.getCell('A2');
    unitInfoCell.value = `Target Unit Pembangkit: ${snapshot.unit.name}${snapshot.unit.code ? ` (${snapshot.unit.code})` : ''}${snapshot.unit.service_unit ? ` · ${snapshot.unit.service_unit}` : ''}`;
    applyStyle(unitInfoCell, {
        fill: EXCEL_COLORS.plnLightBlue,
        color: '0C4A6B',
        bold: true,
        size: 10,
        border: true,
    });
    ws.getRow(2).height = 22;

    ws.mergeCells('A4:C4');
    const warnHeader = ws.getCell('A4');
    warnHeader.value =
        'PERINGATAN PENTING — DILARANG MENGUBAH FORMAT EXCEL INI!';
    applyStyle(warnHeader, {
        fill: EXCEL_COLORS.warningBg,
        color: EXCEL_COLORS.warningText,
        bold: true,
        size: 11,
        border: true,
    });
    ws.getRow(4).height = 24;

    const rules = [
        '1. Dilarang mengubah, menambah, atau menghapus nama sheet (PEGAWAI, TANGKI_BBM, PELUMAS, KWH_METER).',
        '2. Dilarang mengubah, menambah, memindahkan, atau menghapus Baris 1 s/d Baris 4 (Judul, Peringatan, Petunjuk, dan Header Kolom) pada seluruh sheet.',
        '3. Mulai pengisian data dari BARIS KE-5 ke bawah pada masing-masing sheet.',
        '4. Kolom bertanda * wajib diisi. Gunakan pilihan DROPDOWN pada sel agar ejaan sesuai dengan sistem.',
        '5. Jika suatu kategori data tidak ingin diisi/diubah (mis. Pelumas atau kWh Meter), BIARKAN SHEET TERSEBUT KOSONG. Sistem tidak akan menghapus data lama pada sheet yang kosong.',
        '6. Data yang diimpor dari file ini dikhususkan hanya untuk unit target yang dipilih oleh Super Admin saat mengunggah kembali ke sistem.',
    ];

    rules.forEach((line, idx) => {
        const r = 5 + idx;
        ws.mergeCells(`A${r}:C${r}`);
        const cell = ws.getCell(`A${r}`);
        cell.value = line;
        applyStyle(cell, {
            fill: 'FFF5F5',
            color: EXCEL_COLORS.warningText,
            size: 10,
            wrap: true,
            border: true,
        });
        ws.getRow(r).height = 22;
    });

    let row = 12;
    const sectionHeader = (label: string) => {
        ws.mergeCells(`A${row}:C${row}`);
        const c = ws.getCell(`A${row}`);
        c.value = label;
        applyStyle(c, {
            fill: EXCEL_COLORS.plnBlue,
            color: XLSX_COLORS.white,
            bold: true,
            size: 10,
            border: true,
        });
        ws.getRow(row).height = 22;
        row++;
    };

    const writeRow = (
        cols: [string, string, string],
        bold = false,
        fill?: string,
    ) => {
        cols.forEach((val, i) => {
            const c = ws.getRow(row).getCell(i + 1);
            c.value = val;
            applyStyle(c, {
                bold,
                fill,
                size: 10,
                wrap: true,
                border: true,
            });
        });
        ws.getRow(row).height = 20;
        row++;
    };

    sectionHeader('RINGKASAN SHEET DATA');
    writeRow(
        ['Nama Sheet', 'Tujuan Data Master', 'Keterangan'],
        true,
        EXCEL_COLORS.plnLightBlue,
    );
    writeRow([
        'PEGAWAI',
        'Master Data Pegawai Unit',
        'Nama, NIP/NID, Jabatan, Regu (A–D), Leader Shift, Status Aktif',
    ]);
    writeRow([
        'TANGKI_BBM',
        'Master Tangki BBM Unit',
        'Kode, Nama Tangki, Jenis Tangki, Jenis BBM, Kelompok BBM, Kapasitas',
    ]);
    writeRow([
        'PELUMAS',
        'Master Jenis Pelumas Unit',
        'Kode, Nama Pelumas, Satuan (Liter / Drum / Kg), Urutan',
    ]);
    writeRow([
        'KWH_METER',
        'Master kWh Meter Unit',
        'Nama kWh Meter, Kategori (Produksi / PS / Susut Trafo / Netto), Mesin',
    ]);

    row++;
    sectionHeader('DAFTAR REFERENSI VALID');
    writeRow(
        ['Kategori', 'Nilai yang Diperbolehkan', 'Catatan'],
        true,
        EXCEL_COLORS.plnLightBlue,
    );
    const bbmTypeOptions = snapshot.bbm_types ?? references.bbm_types;
    writeRow([
        'Jenis BBM',
        bbmTypeOptions.length > 0
            ? bbmTypeOptions.map((b) => `${b.code} (${b.name})`).join(', ')
            : '(Belum ada Jenis BBM pada unit ini)',
        'Wajib cocok dengan master Jenis BBM unit ini',
    ]);
    writeRow([
        'Kelompok BBM',
        references.tank_fuel_types.map((t) => t.label).join(', '),
        'Penerimaan Opname BBM',
    ]);
    writeRow([
        'Jenis Tangki',
        references.tank_jenis.map((t) => t.label).join(', '),
        'Storage/Setlink = Opname Fisik; Service = Opname Admin',
    ]);
    writeRow([
        'Satuan Pelumas',
        references.lubricant_units.map((u) => u.label).join(', '),
        'Kg (Grease) ditotal terpisah dari liter pelumas',
    ]);
    writeRow([
        'Kategori kWh Meter',
        references.kwh_categories.map((k) => k.label).join(', '),
        'Pengelompokan pada Opname kWh',
    ]);
    writeRow([
        `Mesin Unit (${snapshot.unit.name})`,
        snapshot.machines.length > 0
            ? snapshot.machines.join(', ')
            : '(Belum ada mesin di Master Mesin)',
        'Digunakan pada kolom Nama Mesin di sheet KWH_METER',
    ]);
    writeRow([
        'Jabatan Resmi Unit',
        references.positions.join(', '),
        'Jabatan penanda tangan resmi hanya 1 pegawai aktif per unit',
    ]);
}

type ValidationRule = {
    col: number;
    formula: string;
    errorStyle: 'stop' | 'warning';
    errorTitle: string;
    error: string;
};

function buildDataSheet(
    workbook: ExcelJS.Workbook,
    config: {
        sheetName: string;
        key: MasterSheetKey;
        title: string;
        rows: Array<Array<string | number>>;
        textColumns: number[];
        validations: Array<ValidationRule | null>;
    },
): void {
    const ws = workbook.addWorksheet(config.sheetName, {
        views: [{ state: 'frozen', ySplit: 4 }],
    });

    const headers = HEADERS[config.key];
    const hints = HINTS[config.key];
    const widths = COLUMN_WIDTHS[config.key];
    const lastColLetter = ws.getColumn(headers.length).letter;

    widths.forEach((w, idx) => {
        ws.getColumn(idx + 1).width = w;
    });

    // Row 1: Title banner
    ws.mergeCells(`A1:${lastColLetter}1`);
    const titleCell = ws.getCell('A1');
    titleCell.value = config.title;
    applyStyle(titleCell, {
        fill: EXCEL_COLORS.plnDarkBlue,
        color: XLSX_COLORS.white,
        bold: true,
        size: 12,
        border: true,
    });
    ws.getRow(1).height = 26;

    // Row 2: Format preservation warning
    ws.mergeCells(`A2:${lastColLetter}2`);
    const warnCell = ws.getCell('A2');
    warnCell.value = WARNING_LINE;
    applyStyle(warnCell, {
        fill: EXCEL_COLORS.warningBg,
        color: EXCEL_COLORS.warningText,
        bold: true,
        size: 9.5,
        wrap: true,
        border: true,
    });
    ws.getRow(2).height = 28;

    // Row 3: Column guidance
    hints.forEach((hint, idx) => {
        const cell = ws.getRow(3).getCell(idx + 1);
        cell.value = hint;
        applyStyle(cell, {
            fill: EXCEL_COLORS.plnLightBlue,
            color: EXCEL_COLORS.subtleText,
            italic: true,
            size: 8.5,
            wrap: true,
            border: true,
        });
    });
    ws.getRow(3).height = 30;

    // Row 4: Canonical column headers
    headers.forEach((header, idx) => {
        const cell = ws.getRow(4).getCell(idx + 1);
        cell.value = header;
        applyStyle(cell, {
            fill: EXCEL_COLORS.plnBlue,
            color: XLSX_COLORS.white,
            bold: true,
            size: 10,
            align: 'center',
            wrap: true,
            border: true,
        });
    });
    ws.getRow(4).height = 24;

    const totalStyledRows = Math.max(config.rows.length + 15, 25);
    const maxValidationRow = Math.max(
        VALIDATION_MAX_ROW,
        config.rows.length + 50,
    );

    // Populate existing rows (if requested) starting at Row 5
    config.rows.forEach((rowValues, rowIdx) => {
        const excelRow = ws.getRow(5 + rowIdx);
        excelRow.height = 20;
        rowValues.forEach((val, colIdx) => {
            const cell = excelRow.getCell(colIdx + 1);
            cell.value = val;

            if (config.textColumns.includes(colIdx + 1)) {
                cell.numFmt = '@';
            }

            applyStyle(cell, { size: 10, border: true });
        });
    });

    // Grid styling on initial blank input rows so the sheet looks ready to fill
    for (let r = 5 + config.rows.length; r < 5 + totalStyledRows; r++) {
        const excelRow = ws.getRow(r);
        excelRow.height = 20;

        for (let c = 1; c <= headers.length; c++) {
            const cell = excelRow.getCell(c);

            if (config.textColumns.includes(c)) {
                cell.numFmt = '@';
            }

            applyStyle(cell, { size: 10, border: true });
        }
    }

    // Apply dropdown data validations referencing hidden `_REF` ranges
    for (const rule of config.validations) {
        if (!rule) {
            continue;
        }

        const validation: ExcelJS.DataValidation = {
            type: 'list',
            allowBlank: true,
            showErrorMessage: true,
            errorStyle: rule.errorStyle,
            errorTitle: rule.errorTitle,
            error: rule.error,
            formulae: [rule.formula],
        };

        for (let r = 5; r <= maxValidationRow; r++) {
            ws.getRow(r).getCell(rule.col).dataValidation = validation;
        }
    }
}

function readRefMetadata(ws: ExcelJS.Worksheet | undefined): {
    templateUnitId: number | null;
    templateUnitCode: string | null;
    templateUnitName: string | null;
    templateVersion: string | null;
} {
    if (!ws) {
        return {
            templateUnitId: null,
            templateUnitCode: null,
            templateUnitName: null,
            templateVersion: null,
        };
    }

    const map: Record<string, string> = {};

    for (let r = 2; r <= Math.min(ws.rowCount, 20); r++) {
        const key = cellToString(ws.getRow(r).getCell(11).value);
        const val = cellToString(ws.getRow(r).getCell(12).value);

        if (key !== '') {
            map[key] = val;
        }
    }

    const parsedUnitId = Number(map.unit_id);

    return {
        templateUnitId:
            map.unit_id && Number.isInteger(parsedUnitId) && parsedUnitId > 0
                ? parsedUnitId
                : null,
        templateUnitCode: map.unit_code || null,
        templateUnitName: map.unit_name || null,
        templateVersion: map.template_version || null,
    };
}

function validateHeaders(
    ws: ExcelJS.Worksheet,
    sheetName: string,
    expectedHeaders: readonly string[],
): void {
    const headerRow = ws.getRow(4);

    for (let i = 0; i < expectedHeaders.length; i++) {
        const actual = cellToString(headerRow.getCell(i + 1).value);
        const expected = expectedHeaders[i];

        if (actual.toLowerCase() !== expected.toLowerCase()) {
            throw new Error(
                `Format header pada sheet "${sheetName}" kolom ${i + 1} telah berubah (terbaca "${actual || '(kosong)'}", seharusnya "${expected}"). Pastikan Anda tidak mengubah format template resmi.`,
            );
        }
    }
}

function readDataRows(
    ws: ExcelJS.Worksheet,
    colCount: number,
): Array<{ rowNumber: number; cells: string[] }> {
    const rows: Array<{ rowNumber: number; cells: string[] }> = [];

    for (let r = 5; r <= ws.rowCount; r++) {
        const row = ws.getRow(r);
        const cells: string[] = [];
        let hasValue = false;

        for (let c = 1; c <= colCount; c++) {
            const val = cellToString(row.getCell(c).value);
            cells.push(val);

            if (val !== '') {
                hasValue = true;
            }
        }

        if (hasValue) {
            rows.push({ rowNumber: r, cells });
        }
    }

    return rows;
}

function cellToString(value: ExcelJS.CellValue): string {
    if (value === null || value === undefined) {
        return '';
    }

    if (
        typeof value === 'string' ||
        typeof value === 'number' ||
        typeof value === 'boolean'
    ) {
        return String(value).trim();
    }

    if (value instanceof Date) {
        return value.toISOString().slice(0, 10);
    }

    if (typeof value === 'object') {
        if ('richText' in value && Array.isArray(value.richText)) {
            return value.richText
                .map((part) => part.text ?? '')
                .join('')
                .trim();
        }

        if ('text' in value && typeof value.text === 'string') {
            return value.text.trim();
        }

        if ('result' in value) {
            return cellToString(value.result as ExcelJS.CellValue);
        }
    }

    return '';
}
