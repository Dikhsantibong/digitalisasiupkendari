---
paths:
  - 'app/Http/Controllers/**'
---

# Controllers

## Instruksi Kerja input is shared across modules
IK Pemeliharaan (har_instruksi_kerjas) and IK Operasi (operasi_instruksi_kerjas) share App\Http\Controllers\BaseInstruksiKerjaController (validation, store/destroy/pdf, present, signatories). The PDF/document view is resources/views/har/instruksi-kerja/*. The React editor is components/instruksi-kerja/editor-page.tsx. A module only adds a model + migration (same columns), templates (App\Support\{Har,Operasi}IkTemplates, parts built with HarIkTemplates::section), a subclass controller (model, page, route prefix, permissions, preparedBy jabatan/position) and a thin page passing routes + copy. Routes are {module}.input.instruksi-kerja.{index,store,pdf,destroy}; destroy takes a numeric id. Change the editor/preview and document.blade.php together.

## Jadwal Kegiatan of every divisi is shared (Harian, Mingguan, Bulanan, Non Rutin)
Operasi (operasi_jadwal_kegiatans, operasi.jadwal.kegiatan.*), Pemeliharaan (har_jadwal_harians + grup, har.jadwal.harian.*) and K3 (k3_kegiatan_rutins, k3.jadwal.kegiatan-rutin.*) extend App\Http\Controllers\BaseJadwalKegiatanController and render components/jadwal/kegiatan-jadwal-page.tsx through a thin page passing titles + routes. Groups come from App\Support\JadwalKegiatanGroups (harian, mingguan, bulanan, non_rutin; mirrored in resources/js/lib/jadwal-kegiatan.ts); a row without grup is saved as harian. PdM keeps its own category-header sheet (I. Harian … IV. Non Rutin) and Logistik its LogistikJadwal 'kegiatan' sections (key 'mesin' titled Harian). Add a new divisi by a model with the same columns + a subclass controller + a thin page.

## Bagian Fuel Facility (`fuel-facility`)
Core sejajar Operasi/HAR/K3/PdM/Logistik (user, 2026-12-02). Route di `routes/fuel-facility.php` (prefix `fuel-facility`, nama `fuel-facility.*`), controller di `App\Http\Controllers\FuelFacility`, halaman `resources/js/pages/fuel-facility/**`. Gate selalu `fuel_facility.input.view` (lihat) / `fuel_facility.input.write` (isi); pemegang: Koordinator Fuel Facility, Project Leader, Akun Unit. Halaman baru = route + kartu di `JADWAL`/`INPUT` hub (`pages/fuel-facility/{jadwal,input}/index.tsx`) + tile di `layouts/mobile/menus/fuel-facility.ts`. Izin baru ditambahkan lewat migrasi `syncWithoutDetaching` (jangan re-run RolePermissionSeeder). Logsheet Fuel Facility dihapus (2026-12-09); **Analisa Air Pendingin** (`AnalisaAirPendinginController`, tabel `fuel_facility_cooling_water_analyses` unik unit+tahun+bulan, `readings` json tanggal→field) — angka divalidasi per sel lewat `FuelFacilityCoolingWaterAnalysis::FIELDS` (batas maks), koma desimal & "-" diterima; HP memakai pola entry-flow (daftar tanggal → MobileFormScreen).

## Riwayat (/riwayat) = the account's own activity log
User (2026-12-22): RiwayatController (route riwayat.index, every signed-in account) lists the user's own ActivityLog rows (no logged_in/out), periods 7/30/90 days (`hari`, default 30), max 200 rows with the full `total`. Page pages/riwayat/index.tsx ("Aktivitas Saya"), the footer tab Aktivitas on phones. It relies on controllers logging through ActivityLogger — log new inputs there so they show up.

## Laporan Input Data Aplikasi: one sheet for every bagian
User (2027-01-02, with a layout picture; "terapkan juga di pdm dan logistik"). Operasi, Pemeliharaan and PdM share the table `input_aplikasis` (column `module`) and `BaseInputAplikasiController`; a module adds only a subclass (module, title, page, permissions), its routes, its page with `moduleRoutes`, and its line in the report builder, InputCatalog and JadwalRealisasiSync. Logistik keeps its sheet `input-aplikasi` (LogistikJadwal). All of them print `reports/input-aplikasi-pdf` (kop Jasa Pendukung Teknis 6 KIT, orange header, 1 per day): change the layout there, not per module. The page is `LogistikJadwalSheetPage`, so a change for the layout `aplikasi` reaches all four.
