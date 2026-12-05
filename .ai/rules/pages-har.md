---
paths:
  - 'resources/js/components/har/**, resources/js/pages/har/**'
---

# Pages Har

## HAR input tables use the Excel sheet style
Desktop input tables in Pemeliharaan (har-formulir, lembar-page, tabel-page, patrol-check-parameter, 5S5R, logbook mutasi) use the Excel look: table `border-collapse border-2 border-black dark:border-white`, cells `border border-black dark:border-white/60`, yellow headers (`bg-yellow-200 text-black`), borderless inputs with `focus:bg-yellow-50 focus-visible:ring-0` (no blue focus ring). Patrol Check Parameter keeps its coloured group headers but with black borders. Phone (`compact`) branches keep the card editors.

## 5S5R Pemeliharaan is non-shift — no shift picker
User 2026-12-05: har/input/program-5s5r (and every non-shift division: HAR, K3, PdM, Logistik) must not offer a shift choice; only Operasi/Operator inputs pick a shift. The server sends one slot per day (`HarProgram5s5r::DAILY_SHIFT`, `days(dailyOnly: true)`, `options.shifts` = [DAILY_SHIFT]); never re-add the Pagi/Sore/Malam picker or 'Shift …' labels. Legacy Sore/Malam rows stay stored and the PDF prints them with their shift label.
