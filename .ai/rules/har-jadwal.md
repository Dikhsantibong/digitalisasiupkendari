---
paths:
  - 'resources/js/pages/har/jadwal/**'
---

# Har Jadwal

## Jadwal Pemeliharaan on phones opens read-only
As for K3, HAR jadwal pages on a phone open in view mode and switch to input with "Ubah Jadwal". The pages: Harian, P0–P5, Piket On Call, Patrol Check, Meeting, Pembuatan IK, and the jadwal HarLembarPage sheets. Pattern: page state `mobileEditing`, compact branch using MobileTimelineForm (tick cells; `initialDay`/`dayLabel` for monthly plans) or MobileDayValuesForm (code/number cells, e.g. P0–P5), and header write actions gated with `can_write && (!compact || mobileEditing || dirty)`. The phone shells are `har-project` (koordinator_pemeliharaan, menus/har-project.ts) and `har-pengusahaan` (tl_pemeliharaan, staf_pemeliharaan, built from PENGUSAHAAN_MENUS). HAR input and formulir pages are also in AppLayout's TABLE_CARD_PAGES, so leftover tables become cards on a phone.

## Jadwal 5S 5R Pemeliharaan is linked to its input (user 2026-12-21)
`har/jadwal/program-5s-5r` (HarJadwal5s5r, day maps {day: 1}, like Meeting Pemeliharaan) takes its realisasi from Input Program 5S 5R Pemeliharaan via `JadwalRealisasiSync::har5s5rDays()` (items + eviden days), on the page and in the PDF. Notifications: ScheduleCatalog `har:5s-5r` (PIC = employee_id, no PIC → `HarFieldStaff::forUnit`), completed in `ScheduleTaskTracker::isHar5s5rCompleted`. A new HAR jadwal must be added to: the hub list (pages/har/jadwal/index.tsx, also its isAvailable/buttonLabel chains), menus/har-project.ts, Monitoring InputCatalog and ScheduleCatalog.

## P0–P5 cell colour: 'none' = Tanpa Warna (user, 2026-12-22)
`rows.*.warna.{rencana,realisasi}[day]` is 'yellow' | 'green' | 'none'; a missing key keeps the automatic colour (realisasi: P2/any value → yellow, P3 → green). "Tanpa Warna" stores 'none' so the cell stays plain (bold value, red-day tint kept) on the page, in the Excel (`fillForDay`), the PDF (`har/jadwal/p0-p5-pdf`) and Laporan HAR (`har/laporan/document-body`). Never treat 'none' as "delete the key" — that brings the automatic colour back.
