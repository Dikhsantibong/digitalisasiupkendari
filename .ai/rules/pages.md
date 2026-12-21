---
paths:
  - 'resources/js/pages/**'
---

# Pages

## HP operator: TANPA filter unit/bulan/tahun/tanggal/shift (menggantikan aturan CompactFilters)
Keputusan user (2026-10-29): di tampilan HP (cabang compact) halaman input operator TIDAK menampilkan filter Unit/Bulan/Tahun/Tanggal/Shift sama sekali — unit dari akun, periode = sekarang, shift logsheet otomatis dari regu (`LogsheetController::reguOf`: regu Jadwal Shift tanggal itu, else `employees.regu`). Komponen compact-filters sudah dihapus. Yang tetap tampil hanya pilihan yang memang bagian input (Mesin di Patrol Check & Logsheet, hari & shift di 5S5R, hari di Patrol). Tanpa PageHeader/deskripsi, KPI, PDF/Excel di HP. Desktop tetap lengkap.

## Laporan hub (/laporan) is one dense table on desktop
Keputusan user (2026-12-21): pages/laporan/index.tsx shows every report in a single table on desktop (Modul rowSpan with Resume Bulanan link, Laporan, Jenis, Status, Aksi) — no per-module boxes with half-width cards that leave the page empty. The compact (useCompactLayout) branch keeps the card layout; don't change mobile when editing the desktop table.
