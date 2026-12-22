---
paths:
  - 'resources/js/components/har/**'
---

# Components Har

## HarLembarPage phone: yearly sheets open on this week; Bulan (rekap) hidden
User 2026-12-22. On a phone the lembar edits one grid column at a time; the initial column is `m{bulan}w{ceil(tgl/7)≤4}` for yearly sheets (Pemeriksaan Blackstart: keys m1w1…m12w4) in the current year, else today's date label, else the first column. "Bulan (rekap)" is in OperasiSelect's PERIOD_FILTERS, so it is hidden with Unit/Bulan/Tahun on simplified phone pages.
