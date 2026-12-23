---
paths:
  - 'resources/js/components/har/**, resources/js/pages/har/**'
---

# Pages Har

## HAR input tables use the Excel sheet style
Desktop input tables in Pemeliharaan (har-formulir, lembar-page, tabel-page, patrol-check-parameter, 5S5R, logbook mutasi) use the Excel look: table `border-collapse border-2 border-black dark:border-white`, cells `border border-black dark:border-white/60`, yellow headers (`bg-yellow-200 text-black`), borderless inputs with `focus:bg-yellow-50 focus-visible:ring-0` (no blue focus ring). Patrol Check Parameter keeps its coloured group headers but with black borders. Phone (`compact`) branches keep the card editors.

## 5S5R Pemeliharaan is non-shift — no shift picker
User 2026-12-05: har/input/program-5s5r (and every non-shift division: HAR, K3, PdM, Logistik) must not offer a shift choice; only Operasi/Operator inputs pick a shift. The server sends one slot per day (`HarProgram5s5r::DAILY_SHIFT`, `days(dailyOnly: true)`, `options.shifts` = [DAILY_SHIFT]); never re-add the Pagi/Sore/Malam picker or 'Shift …' labels. Legacy Sore/Malam rows stay stored and the PDF prints them with their shift label.

## Work Order & Service Request: desktop sheet without a dialog (2026-12-23)
User (2026-12-23): "tidak perlu pakai modal", type like Excel and paste from Excel, dropdowns in the cells must be the app's own React component (`ui/select`), never a plain HTML `<select>`; the phone must not change.
- Desktop = `components/input-sheet.tsx` (`InputSheet`) + `hooks/use-input-sheet.ts` (rows by `_key`, new rows, checks) + `lib/input-sheet.ts` (clipboard parsing incl. quoted multi-line cells, dates, option matching). Material/Jasa lines: `components/har/wo-material-sheet.tsx`, a second sheet under the first. Reuse these for another page that needs paste with new rows; use the `K3InputSheet` / SheetClipboard for the rest.
- `InputSheet` handles paste itself (document listener in the capture phase, before SheetClipboard); block select and Ctrl+C still come from SheetClipboard, so the page must be in `SHEET_CLIPBOARD_PAGES`. The dropdown trigger stops `pointerdown` in the capture phase on purpose: Radix would open on press and swallow `mousedown`, and a block could not be dragged from it.
- Nothing is saved until Simpan, and Simpan always sends every filled row, not only the filtered ones: the server deletes rows of the period that are not sent. It also skips rows without a number and turns unknown codes into null, so `rowsToSave()` refuses those first. Never bypass it.
- Options come from the active master data plus the codes already stored (`withStored(…, initialRows)`), or an inactive machine would be flagged. Never pass the edited rows there: every typo would become valid.
- Options added for the Project Leader (2026-12-24), all off by default: column `type: 'check'`, `readOnly`, `pattern`, `aliases`; props `fixed` (no adding or removing rows) and `matchBy` (paste placed by name); `useInputSheet({ unique: false })`. Keep new ones additive: SR and WO share this component.
- The phone (`compact`) keeps its cards, `modalForm` in MobileFormScreen and autosave.
