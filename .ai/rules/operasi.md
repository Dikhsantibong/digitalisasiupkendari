---
paths:
  - 'app/Services/Operasi/**'
---

# Operasi

## Modul OPERASI — registry generik (laporan, master) & satu service kalkulasi
Semua rumus operasi HANYA di `App\Services\Operasi\OperasiCalculator` (carry-over stand awal, faktor kalibrasi, produksi/pemakaian, subtotal periode, rekap jam dari Star-Stop, SFC) — dipakai grid, laporan, BA. Jangan duplikasi rumus di controller/frontend.
Laporan: daftar di `Reports\ReportRegistry` (kelas implement `OperasiReport`), satu `LaporanController` render semua. Master data operasi (feeder/tangki/pelumas/faktor/kode status): daftar di `Master\OperasiMasterRegistry` (skema field), satu `MasterController` generik (validasi + form otomatis dari skema). Berita Acara: `BeritaAcaraBuilder` + `DocumentTemplateService` (nomor surat tetap, override per unit) + Blade dompdf; nomor surat JANGAN auto-increment. Helper tanggal/terbilang: `App\Support\Indonesian`. Tambah laporan/master/dokumen = tambah 1 kelas/entri registry, tanpa controller/route baru.

## Pengusahaan Operasi recap sheets are computed and correctable
Recap sheets (Kinerja Unit Mesin, Daftar Inventarisasi Mesin, Data Kinerja Pembangkit Termal, Ikhtisar Sentral) are never typed in. A `*Sheet` service builds the automatic values from the input sheets (Stand kWh Harian → kWh via `OperasiCalculator`; the Jam sheets; Beban Tertinggi; Pemakaian BBM/Pelumas; Penerimaan BBM). Only the user's corrections are stored, in `operasi_rekaps` (`jenis` + `overrides`, keyed by row/field or by path). The UI marks a corrected cell and offers a reset. Do not copy computed values into new tables. Kinerja Termal formulas and constants (860 / 10289 / 0.949) live in `KinerjaTermalSheet`.

## Beban Tertinggi diambil dari LOAD Logsheet Operator
Keputusan user (2026-10-30): Beban Tertinggi (MesinHarianJenis::BebanTinggi) tidak diinput lagi. `MesinHarianSheet::bebanTertinggi()` = LOAD (kW) tertinggi per mesin per hari dari operator_logsheet_readings (parameter code LOAD); hari tanpa logsheet memakai nilai lama yang tersimpan. Semua pembaca (halaman, PDF/Laporan Pengusahaan, IkhtisarSentralSheet, InventarisMesinSheet) WAJIB memakai bebanTertinggi(), bukan sanitize(record->readings). store() hanya menyimpan daya mampu & catatan (readings ditimpa dari logsheet). Halaman memakai prop `from_logsheet` → sel read-only. Test helper: tests/Concerns/RecordsLogsheetLoad.

## Commissioning & Performance Test are planned per month
Since 2026-12-05 (user): `operasi_commissioning_tests` and `operasi_performance_test_mesins` beban_50/75/100/realisasi hold month numbers "1".."12" (12 columns, one test per machine per month). Trait `App\Models\Concerns\HasMonthlyLoadPlan` reads legacy "m-w" keys as their month, keeps one load per month (100 > 75 > 50) and saves month keys. ScheduleCatalog uses match `month` (reminder on the 1st). Commissioning Peralatan stays weekly ("m-w").
