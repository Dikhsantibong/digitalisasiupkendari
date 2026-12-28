---
paths:
  - 'app/Support/UpKendari*.php'
  - 'app/Services/UpKendari/**'
  - 'app/Http/Controllers/UpKendari/**'
  - 'resources/js/pages/up-kendari/**'
  - 'resources/js/components/up-kendari/**'
  - 'resources/views/up-kendari/**'
  - 'routes/up-kendari.php'
---

# UP Kendari (Project & Tim CBM PDM)

## Sheets, forms and inputs are catalogs, not pages
User (2026-12-24). Three catalogs in `app/Support` drive everything: `UpKendariJadwal::SHEETS` (yearly unit × week sheets), `UpKendariFormulir::FORMS` (measurements) and `UpKendariProject::INPUTS` (what the report prints besides those). Add a sheet, form or input there plus a thin page under `resources/js/pages/up-kendari/**`; do not write a new controller or table. Jadwal rows are always the open power units of Master Unit per UL, never a typed list; the plan of a closed unit stays in the table and is back when the unit is opened (formulir records: `UpKendariFormulirRecord::ofOpenSites()`).

## No signatures, no approval
Jadwal, formulir and the semester report carry no TTD and no workflow (the user gave none), so there is no DRAFT watermark and these pages are not in `InputCatalog`. GAP and STATUS of a formulir are typed: the user gave no formula. Ask before adding any of these.

## Files of Input Project are private
They live on disk `local` under `up-kendari/{input}/` and are served only by route `up-kendari.files` (`/up-kendari/berkas/...`). Formulir photos are on the public disk under `up-kendari/formulir/` and go through `PublicMediaController::url()`. A saved path is kept only when the record already owned it.

## Report per semester
`LaporanBuilder::contents()` is the single source of the order: Daftar Isi, sections and the index page all read it. An item with `format => false` waits for a layout of the user and prints "belum ada data". Item views get `inReport => true` and their own CSS scope `upk-v-{key}-{view}`. The document keeps photo URLs; `embedPhotos()` turns them into data URIs for the PDF. PDFs of IK/sertifikat/lampiran are appended by `ReportAttachmentMerger::appendPdfs()`. After changing the body raise `LaporanController::BODY_VERSION`.

## Phone and desktop follow the other modules
User (2026-12-24): "tampilan di mobile dan desktop tetap konsisten dengan halaman yang lain". Desktop: `SheetPageHeader`, filter card, `ExportActions`, `SheetKop`, `excel-sheet`; hubs through `UpKendariHubPage`. Phone: `MobileEntryList` → `MobileFrame` form → back to the list. These pages stay out of `INPUT_PAGE` in `use-mobile-module.ts` so year and unit filters remain visible.
