---
paths:
  - 'app/Services/Jadwal/**'
---

# Services Jadwal

## Jadwal Kegiatan: realisasi from the inputs, ✓ everywhere
User (2026-12-23): the Jadwal Kegiatan of K3, Operasi, Pemeliharaan, PdM and Logistik is ticked from the real input of each activity. `JadwalRealisasiSync::kegiatanDaysForRows()` is the only source for page, PDF and laporan; add a new activity in `kegiatanSources()` (keywords on whole words, `except` list). An activity without its own input stays hand-ticked: never guess it from another input. Synced days are merged at read time and never saved; the page sends `jadwal_manual` only. They stay adjustable by hand (user, 2026-12-23): input days taken off are saved in `jadwal_off` and applied with `JadwalRealisasiSync::withoutOffDays()` wherever the days are merged; the pages use `toggleRealisasiDay()` / `markRealisasiDays()` of `lib/day-list.ts`. Red days are clickable too. Symbol is ✓ (green = input, grey = manual), also on red days, so ticks = realisasi. Future days cannot be ticked. Logistik keeps 1 = Rencana, ✓ = Realisasi.
