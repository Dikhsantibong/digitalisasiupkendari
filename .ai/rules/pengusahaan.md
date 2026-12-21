---
paths:
  - 'resources/js/pages/pengusahaan/**'
---

# Pengusahaan

## Pengusahaan (Akses 2) pages live in pages/pengusahaan/{modul}/
Akses 2 — Pengusahaan pages go in resources/js/pages/pengusahaan/{k3|har|operasi}/{nama-halaman}/index.tsx, one folder per page. Controllers render 'pengusahaan/{modul}/{nama}/index'. Do NOT put them under pages/{modul}/pengusahaan/, which is Akses 1 territory. pages/pengusahaan/index.tsx is the shared hub. Route names stay {modul}.pengusahaan.{nama}.*. Pengusahaan input pages have no signature (tanda tangan/paraf) inputs or signature blocks.

## Tarik dari Input K3 (Pengusahaan K3)
User (2026-12-11): 12 Pengusahaan K3 sheets have a "Tarik dari Input K3" button (`components/pengusahaan/project-pull-button.tsx`). It partial-reloads the optional prop `project_pull` (`Inertia::optional`, built by `App\Services\K3\PengusahaanProjectPull::for(pageKey, unit, year, month)`), and the page drops `items`/`header` into its own state with its own `_key` hydration. Pulls are never saved by themselves, and the button asks before replacing dirty or saved sheets. The pull returns rows in the page's exact item shape (dates dd/mm/yyyy, the sheet's own option words, e.g. hydrant "Normal", APAR lower-case, ITK Y/N/NA). A new sheet with a project counterpart → add a key to `PengusahaanProjectPull::SOURCES` + the prop + the button, never change the sheet format. In the mobile filter card, place the button after the card, not inside `extra`.

## Pengusahaan K3 tables: padded cells, neutral chips
User (2026-12-11): table text must not touch the grid line. A bare `<input>`/`<textarea>`/`<select>` inside an `excel-sheet` cell gets `padding-inline: 0.5rem` from app.css (base layer), so do not add `px-0` to such fields. Summary chips in the filter card use the neutral style `rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground`, with icons in `text-muted-foreground`. Use `text-red-700 dark:text-red-400` only for problem counts. Avoid colourful tinted pills, gradients, and decorative shadows.

## Excel & PDF of every Akses 2 menu: ExportActions in the filter card, never in the header
User (2026-12-21): every Pengusahaan menu (Operasi, Pemeliharaan, Logistik, K3) has Excel and PDF in the same place.
- Use `components/export-actions.tsx` as the last child of the filter card (`PdmInputToolbar` takes it through `actions`). The page's own buttons go in as `children` (Tarik Data, Reset, Simpan); the component adds "Excel" then "PDF". Put no buttons in PageHeader / the title row on desktop.
- The Excel is made from the page the PDF route prints: same URL + `?layout=1` (middleware `ExportPdfLayout` → `downloadPageLayoutWorkbook`). A new menu only needs a PDF route built with `Pdf::loadView` / `RendersReportPdf`; do not write a separate ExcelJS template for it.
- In the PDF Blade, give each page wrapper `data-sheet="Nama"` to name its Excel sheet.
- Desktop only: `ExportActions` renders nothing on the phone layout. Pages whose phone view shared the header keep those buttons with `PhoneExportActions`.
- Shared pages (Rencana & Realisasi also used by Akses 1 Jadwal, PTW Operasi) show it only in the Pengusahaan / read-only use.
- Tested by tests/Feature/Reports/PengusahaanExportTest.php: add a new menu to its data provider.
- Tables with `rowspan` pairs (RENC / REAL) must not break across PDF pages: dompdf shifts the second row. Give the joined rows `page-break-before: avoid` (see k3/laporan/partials/pengusahaan-section). Column widths in px must be scaled to the paper, or the last columns are cut (logistik/input/form-pdf).
