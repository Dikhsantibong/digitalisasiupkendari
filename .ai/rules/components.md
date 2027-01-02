---
paths:
  - 'resources/js/pages/**, resources/js/components/**'
---

# Components

## Desktop input/jadwal tables use the `excel-sheet` class
Every desktop input or jadwal sheet table gets `className="excel-sheet …"` (resources/css/app.css). The class gives a black grid (2px outer border), yellow thead headers (components layer, so a th with its own bg-*/text-* keeps it), borderless cell inputs with a yellow-50 focus, and no blue focus ring. It skips the phone card layout (table[data-mc]). react-data-grid sheets get the same look from OPERASI_GRID_STYLES (components/operasi/grid.tsx). Do not tag kop/document tables (tbody only) or the hidden print copy inside .print-container.

## Every input page has an Excel export (generic fallback in the top bar)
Keputusan user (2026-11-06): every input / jadwal / formulir / Pengusahaan / Operator page must offer Excel. Pages with their own export keep it (ExcelJS in resources/js/lib/*-excel.ts, mirroring the PDF; e.g. lib/kondisi-abnormal-excel.ts with the eviden photos). Any other such page gets components/generic-excel-button.tsx in AppSidebarHeader (desktop only): it appears when the page shows at least one table and no button of its own containing "Excel", and lib/table-excel.ts exports the visible tables as shown (kop via buildDocumentHeader, merged th/td, input/textarea/select values, ✓ for ticked boxes, the heading above each table as caption; phone card tables [data-mc] and nested tables skipped). Pages built on react-data-grid (div grid, virtualised) are not covered by the fallback — give them their own export. A new page with a real export should label its button "Excel" so the fallback hides.

## Charts (components/dashboard/charts.tsx) are flat and drawn 1:1
User (2026-12-22): every chart is flat 2D — no 3D floor/prism/ribbon, bevel, shadow or gradient. BarsChart, LinesChart and SCurve measure their box (ResizeObserver, `useBoxSize`) and draw the SVG at real pixel size: never a fixed viewBox with `preserveAspectRatio="none"` (it stretches text). Axis text 11px, recessive dashed grid, 2px lines, rounded bar tops, axis labels thinned when they would collide, tooltips on hover. `viewWidth` is accepted but ignored. Series values may contain null (empty slot): lines break, tooltip shows "—". For many categories (per mesin/unit) use `HBarsChart`. The server PNG charts for PDF/Excel reports are a separate class (App\Services\Reports\Chart3d).

## Required foto eviden: REQUIRED_MARK, REQUIRED_BOX, showValidationErrors
User (2026-12-28), `resources/js/lib/required-mark.ts`. Since 2027-01-02 a photo is only required while `useEvidenceRequired('<input>')` (`hooks/use-evidence-required.ts`, set on Pengaturan Eviden) says so: never write REQUIRED_MARK, `required` or "(wajib)" for a foto eviden without it (`tests/Unit/EvidenceInputTest.php`). A label or `th` of a required photo gets `REQUIRED_MARK`: the red asterisk is drawn by CSS, so the generic Excel export and "Salin ke Excel", which read the heading text, stay unchanged (never type a "*" into a `th`). Phone rows: `required` on the RowField (a boolean, or a function of the row for a conditional photo). Every photo that is needed also passes `required` to EvidencePhotoField / K3PhotoField (KegiatanPhotos takes it too), which turns the empty box red (`REQUIRED_BOX`). A photo that is only needed in some rows (foto akhir once Close, foto tampilan while ON, T / D items of Logistik) leaves its heading unmarked: there the red box alone tells. Every save of such a page has `onError: showValidationErrors` — a refused save without it looks like a button that does nothing.

## Jadwal pages: what is typed must also go into `days_manual`
A jadwal row has `days` / `realisasi` (shown: the typed values merged with the realisasi synced from the inputs) and `days_manual` / `realisasi_manual` (typed only). **The save sends the manual map.** An edit that patches only `days` looks right on screen and is gone after Simpan: that lost Waktu tentatif, the shift letters and the marks of the Jadwal FLM and the Maturity Level choice of Logistik (fixed 2026-12-28: `withDay()` in operasi/jadwal/flm, `updateRow()` in logistik/jadwal-sheet-page).

## No panel of day tiles, on any page, desktop or phone (user, 2026-12-22, repeated 2026-12-28)
User: "panel tanggal seperti ini harusnya sudah tidak ada, karena sebelumnya sudah saya minta untuk hilangkan di seluruh halaman". The first round only cleaned the phone; the desktop Program 5S5R of Operasi, Pemeliharaan and K3 still had "Pilih Tanggal Pelaksanaan". Never build a row or grid of day boxes to choose a date.
- Desktop: `components/operasi/day-select.tsx` (`DaySelect`: ‹ Tanggal ›, filled days marked "Terisi") in the filter card, right after Tahun. It takes no row of its own.
- Phone: the entry list names the day; a month sheet edited day by day uses `components/mobile/day-strip.tsx` (one row, tap = dropdown list).
- When the user asks to remove something "di seluruh halaman", check the desktop and the phone branch.

## Jadwal cells: `useDragCells` and the one mark of `lib/jadwal-mark`
User (2026-12-31): "tambahkan fungsi saat geser cursornya, bisa ganti status sekaligus … di jadwal kegiatan harian semua bagian. kemudian harusnya iconsnya konsisten, jangan campur antara angka dan ceklist"; then: "jangan pakai icons bulat, kosongkan saja jika datanya tidak ada". Every cell of a jadwal that changes status on a click gets `{...dragCell({ value, next, apply, group })}` from `hooks/use-drag-cells.ts` in place of `onClick`.
- `apply` must update the state from its current value (`setRows((rows) => …)`): one drag changes several cells between two renders.
- One mark: `DONE_MARK` ✓, in a RENCANA row as well as a REALISASI row. No "1", no bare "R", no ○ or ●; a cell without data is empty (no hidden text either: the Excel export reads the cell). Where one cell holds both, a planned day is empty and coloured, and its PDF and Excel do the same with a legend. The stored value ('1', 'R', 'D') stays as it is. `tests/Unit/ScheduleMarkTest.php` guards this.
- `lib/keep-in-place.ts` holds the table under the cursor: the draft notice of the first change pushes it down about 100 px. Try a drag from a clean page, not only from a dirty one.
- Only the mouse drags. A finger scrolls the table, so touch taps.
- Not used where a click opens a menu or a brush is chosen first (P0–P5, the shift rows of the FLM).
- The Patrol Check sheets use it too (user, 2027-01-02: "buat bisa checklist sekaligus, dengan cara di hold cursornya kemudian di geser"): `har/lembar-page`, `operasi/input/patrol-check-mesin`, `operasi/patrol-check-checklist-view`, `pdm/form-input-page`, `logistik/form-input-page`. Put `dragCell` on the `<td>` and leave the button or Checkbox inside without its own handler, or one click toggles twice. N / Ya gets `locked` where the cell already holds T / TN / Tidak: a drag must not wipe a finding and its photo, a click still replaces it. `ScheduleMarkTest` guards the five files.
