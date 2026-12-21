---
paths:
  - 'resources/js/lib/report-layout-workbook.ts, resources/js/lib/report-book.ts, resources/js/components/laporan/laporan-export-buttons.tsx'
---

# Laporan

## Laporan Excel download = PDF layout
User (2026-11-26): the laporan Excel must look exactly like the PDF. The Laporan page Excel button and the document page "Unduh Excel" use downloadReportLayoutWorkbook(content, content_styles): the document is laid out in a hidden iframe with its styles at A4 width (718px portrait / 1047px landscape for a lembar with a *landscape class, 794px cover), then every cell/text/img/svg is measured and the snapped edges become the sheet's columns/rows (merges, borders, fills, fonts, images). Only an edited/saved Excel grid is written by report-workbook as before. reportBlocks() in report-book.ts is the shared lembar splitter; pageGroups keeps its wrappers in the DOM so they can be measured.

## How the Excel stays equal to the PDF (2026-12-21)
- Fonts: the PDF's DejaVu Sans is measured and written as Verdana (same proportions, present on every Windows/Mac). Column width = px / 7.
- The cover is ONE picture (SVG foreignObject). Single-line text gets shrinkToFit, wrapped text a slightly smaller font, so nothing breaks inside a word.
- Every lembar is its own sheet, Sampul first, and has its own `tabColor(index)` (report-book.ts; also used by report-workbook for saved grids). Daftar Isi numbers are sheet numbers with a link; "-" = only in the PDF.
- ExcelJS gives merged cells ONE shared style object: after `mergeCells` give every cell its own style, or the last border written wins on all of them.
- PDF-only lampiran (daily Patrol Check / 5S5R sheets, uploaded attachments) are not in the Excel.
