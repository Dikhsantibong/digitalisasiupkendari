---
paths:
  - 'resources/js/pages/pengusahaan/**'
---

# Pengusahaan

## Pengusahaan (Akses 2) pages live in pages/pengusahaan/{modul}/
Akses 2 — Pengusahaan pages go in resources/js/pages/pengusahaan/{k3|har|operasi}/{nama-halaman}/index.tsx, one folder per page. Controllers render 'pengusahaan/{modul}/{nama}/index'. Do NOT put them under pages/{modul}/pengusahaan/, which is Akses 1 territory. pages/pengusahaan/index.tsx is the shared hub. Route names stay {modul}.pengusahaan.{nama}.*. Pengusahaan input pages have no signature (tanda tangan/paraf) inputs or signature blocks.

## Tarik dari Input K3 (Pengusahaan K3)
User (2026-12-11): 12 Pengusahaan K3 sheets have a "Tarik dari Input Project" button (named "Tarik dari Input K3" until 2026-12-30) (`components/pengusahaan/project-pull-button.tsx`). It partial-reloads the optional prop `project_pull` (`Inertia::optional`, built by `App\Services\K3\PengusahaanProjectPull::for(pageKey, unit, year, month)`), and the page drops `items`/`header` into its own state with its own `_key` hydration. Pulls are never saved by themselves, and the button asks before replacing dirty or saved sheets. The pull returns rows in the page's exact item shape (dates dd/mm/yyyy, the sheet's own option words, e.g. hydrant "Normal", APAR lower-case, ITK Y/N/NA). A new sheet with a project counterpart → add a key to `PengusahaanProjectPull::SOURCES` + the prop + the button, never change the sheet format. In the mobile filter card, place the button after the card, not inside `extra`.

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

## Excel copy & paste on every input table (2026-12-22, rebuilt 2026-12-29)
User (2026-12-29): "hasil paste ke aplikasi masih berantakan dan tidak sama persis dengan excel … harusnya saat saya control v ke aplikasi ini maka langsung datanya masuk".

- `resources/js/components/sheet-clipboard.tsx` (logic in `lib/sheet-clipboard.ts`) gives every hand-built `<table>` Excel-style block select, Ctrl+C and Ctrl+V, desktop only. `AppLayout` wraps the pages in `SHEET_CLIPBOARD_PAGES`: all input and formulir pages, not the jadwal, the logsheet or the Instruksi Kerja editors. A new input folder must be added there.
- **Numbers go through `lib/sheet-number.ts`, never through a page's own parse.** Excel gives the text it shows: "8.713" is 8713, "30.207,64" is 30207.64. `numberStyleOf` reads the style from the whole block (Indonesian unless a figure proves otherwise), `readSheetNumber` gives the plain form a field holds ("8713.27"). A number field is `type="number"` or has `inputMode="decimal"|"numeric"`: **give every numeric cell that inputMode**, or the raw text is written and most onChange filters refuse it silently. A text field that keeps the figure as typed (rekap-penerimaan-bbm) has `data-sheet-number="text"`, so Excel still gets a number.
- Decimals hidden by the Excel format never reach the browser; that is Excel's limit, not a bug.
- Writing order (`settle`): the whole block in one React event, then what was not taken, one field per render with the FULL value, and only a column that refuses that value is rounded (3, 2, 1, 0 decimals). Never round before the retry: a page whose onChange reads the last render's rows would lose decimals. Never write field by field with `flushSync` from the start (31×30 took ~34 s; now 775 cells take ~0,15 s).
- Where a block starts: the focused cell or the block's top-left; a clicked label or heading moves on to the first field; a TGL / NO column copied along is laid over the row labels (`startByLabels`, 3 or more matching rows), headings included; with no cell chosen it goes into the page's only fillable table.
- The labels give the ROWS, the chosen cell gives the COLUMNS (`startBeside`, 2026-12-29): TGL + one machine pasted on MAK #3 of Stand kWh Harian must land on MAK #3, not on MAK #1, and TGL itself is never written (`BlockStart.labels`). Under a heading that spans columns, a block chosen by its first field starts at the first column of that heading. Too wide to fit from there = a copy of the whole table, so column 0. Without labels, `startInRect` puts a block of as many rows as there are numbered days at day 1 (not in "Bln lalu").
- Group titles copied without their column arrive as empty lines (`carriesTitles`, PERIODE II of Pemakaian Pelumas); without that check every day below shifts by one.
- A paste is never silent. A table without fields that is worked out from another page carries `data-sheet-source="Stand kWh Harian"` and `data-sheet-source-url={...}`; Ctrl+V there names that page with a "Buka" button (Energi Dibangkit, Energi Pemakaian Sendiri, kWh Rekap, Transfer Pricing, SFC). Give a new computed table the same attributes; do not make it fillable (kWh figures are never stored).
- The toast names what was skipped, rounded or did not fit, and has "Batalkan". Pasting only fills the form: the user still presses Simpan.
- Dropdowns (`ui/select`) and tick boxes in a cell take a paste through `lib/sheet-choice.ts`: `SelectTrigger` registers the `SelectItem`s written inside its `Select`. Items rendered by a component of their own are not seen. Don't use Radix's hidden `<select>` (`form=`) for new cells: it reports '' for a value that is not among its items yet.
- A choice that moves its row to another group (Kategori of Material & Peralatan) has `data-paste-skip` on its cell: written halfway a block it would shift every row after it. A field that only appears after a choice (Uraian Kondisi) is filled in a second round (`again` in `fill`).
- Copy: `cellCopy` (`lib/copy-table-excel.ts`) sends numbers as "8713,27" with `x:num`, and texts Excel would change (0812, 1-2) as text. Without `x:num` Excel with Indonesian settings keeps "8713.27" as text and reads "123.456" as 123456.
- A cell without an enabled field (TOTAL, computed) is skipped. Opt a table out with `data-sheet-clipboard="off"`, a field with `data-copy-skip`. A table that reads the paste itself (`InputSheet`, Start Stop) carries `data-sheet-paste="own"`; without a chosen cell these add the rows under the data, never over it.
- `OperasiGrid` (react-data-grid) has its own block range, copy and paste in `components/operasi/grid.tsx` (`useExcelPaste`), with the same number rules.

## Start Stop Mesin & Persediaan BBM sources (2026-12-22)
- `pengusahaan/operasi/start-stop-mesin/index.tsx` only wraps `components/operator/start-stop-sheet.tsx` (also the Operator page). Change the sheet there, and keep the operator page's props/behaviour identical; both pages pass `pdfUrl` so Simpan/Excel/PDF sit in the filter card.
- `components/operasi/persediaan-page.tsx` takes `penerimaan_source` (BBM): `entries` already include the Fuel Facility figures; cells show sky (from Fuel Facility) / amber (corrected) tones and "Samakan Penerimaan" resets them client-side. The save payload is unchanged — the server keeps only the differences.

## Stand kWh Harian lists every machine on desktop (2026-12-22)
User (2026-12-22): desktop has no Mesin filter — `AllMachinesSheet` in `pages/pengusahaan/operasi/stand-kwh/index.tsx` shows every machine side by side (7 columns each, sticky TGL, "Bln lalu" opening row, TOT row), like the PDF. Only the phone layout keeps the Mesin picker and the per-machine opening/faktor card. Save payload and props are unchanged.

## Rekap Penerimaan BBM & FJK pages (2026-12-22)
- `pengusahaan/operasi/rekap-penerimaan-bbm/index.tsx` is FIELDS-driven: a new column = add it to `FIELDS` + `LABELS` (+ `NUMBER_FIELDS` if numeric), the blank-row defaults and one `<th>`; the PHP `RekapPenerimaanBbmSheet::FIELDS` must list the same keys. Cells are plain `<input>`s in `<td>` so the global SheetClipboard copy/paste keeps working — do not wrap them in custom editors. Sky = Fuel Facility value, amber = corrected.
- `pengusahaan/operasi/fjk/index.tsx`: transposed sheet (rows = Excel lines, 2 columns per machine); JK cells sky/amber vs Jam Operasi, "Samakan JK" resets; payload `machines[id]` with `openings` null when carried and unchanged.

## RR Pemeliharaan phone tile menu; BA Operasi phone layout
User 2026-12-22. `components/har/rencana-realisasi-page.tsx` (page `pengusahaan/har/rencana-realisasi`, also rendered for Jadwal Pengukuran Air / Monitoring Pelumas): on compact the scope tabs are a 2-col tile grid (SCOPE_ICON, number, label, "x/y mesin terisi"); a tile opens the sheet (`phoneSheetOpen`), "‹ Semua lembar" returns. Desktop keeps the horizontal tabs. BA editor (HSD/MFO/Pelumas/Feeder/Transaksi Energi), BA Fisik Pelumas, TUG 9 and RincianShell: compact branch = MonthStepper, DocCards, data dokumen in MobileDocumentFold, DocumentActionBar (PDF bottom-right). BA/TUG keep their period (excluded from INPUT_PAGE).

## Every Akses 2 menu has a `fill` mark: Harus diisi / Otomatis, bisa dikoreksi / Hanya dilihat
User (2026-12-30): "di beritahu data mana yang harus di inputkan, mana yang hanya untuk monitoring saja, atau angkanya terisi otomatis tetapi bisa di edit".
- `fill` in `lib/pengusahaan-menus.ts` is required per menu (types, labels and icons in `lib/menu-fill.ts`): `isi` = something can only be typed on that page every period; `otomatis` = complete without typing, figures can be corrected; `lihat` = no save route. Judge by what the person has to do, after reading the page's controller and sheet service, never by the menu's name.
- The texts say what is typed (`isi`), where the rest comes from (`otomatis`, starts with "dari …" or names the figure first) and which Input Laporan Project page the pull button copies (`tarik`). Keep the source out of `description`, or the card says it twice.
- **When a page gets or loses an automatic source, change its `fill` in the same edit.** The old descriptions still said "diisi manual" (kWh / kCal) and "bisa diambil dari Star-Stop" long after the pages filled themselves.
- Shown by `MenuFillBadge` / `MenuFillLines` (hub cards), `PageFillBadge` (inside `PageHeader` and `InputPageHeader`, found by URL; a page with a heading of its own adds it) and on the phone under the tile and in the top bar (`MobileMenu.fill`).
- `tests/Unit/MenuFillTest.php` compares every mark with the routes.
