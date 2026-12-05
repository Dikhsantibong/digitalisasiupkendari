---
paths:
  - 'resources/js/pages/k3/**'
---

# Pages K3

## K3 & pengusahaan K3 phone layout: no tables
On phones (useCompactLayout), K3 and pengusahaan/k3 pages must not show input tables. AppLayout wraps these pages (TABLE_CARD_PAGES regex) in MobileTableCards, which turns any <table> into one labelled card per row. It only activates on the phone; opt a table out with data-keep-table. Day × row matrices get a dedicated compact branch: MobileTimelineForm (tick RENC/REAL), MobileMatrixForm (value/shift per date), or DayStrip. The desktop JSX stays untouched in the `compact ? mobile : desktop` ternary. Fixed-width kops and grids must stay responsive: phone classes first, the original desktop classes behind `sm:`.

## K3 menus removed 2026-12-05 — do not re-add
User decision (2026-12-05): On Call, Jadwal Instruksi Kerja K3L, Time Frame (Jadwal K3), Jadwal Kegiatan Rutin, Patrol Check Fire Fighting, Daftar Inventaris APD and Monitoring K3 were removed (pages, controllers, PDF blades deleted; old URLs redirect to the hub in routes/k3.php; models + data kept). Pembuatan IK, Dokumen IK and Pengusahaan Time Frame stay. Jadwal Inspeksi Checklist / Jadwal APAR were deferred by the user — ask before building them.

## Hapus on master-based K3 lists = deactivate
Inspeksi APAR and Kesiapan Fasilitas Darurat: Hapus asks confirm, drops the row locally and sends its master id in `removed: []` on Simpan; the controller sets the master `is_active = false` and deletes only the current period's check (history kept). Mobile uses MobileRowEditor `onRemove`/`removeLabel`. Kondisi K3 `periode` is a date (Y-m-d, date picker bounded to the filter month); legacy free text arrives as `periode_lama` and is kept when no date is picked (`K3KondisiK3Form::periodeToStore`).
