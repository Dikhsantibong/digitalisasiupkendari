---
paths:
  - 'app/Http/Controllers/Logistik/**'
---

# Logistik

## Modul LOGISTIK & GUDANG — pola & RBAC
Modul baru Logistik & Gudang mengikuti pola HAR (template terdekat). RBAC: PermissionGroup::Logistik, permission `logistik.{input.view,input.write,laporan.view,master.view_any,master.manage}`, role `koordinator_logistik` (KoordinatorLogistik, scope Unit; was tl_logistik, dropped 2026-11-09 — the report is verified by the Koordinator Logistik and approved by the TL Pemeliharaan) + Manager UL dapat `logistik.laporan.view`. Registry: `work_modules` seed `logistik`. Routes di `routes/logistik.php` (prefix/name `logistik.`) — saat ini hanya hub `jadwal.index`, `input.index`, `laporan.index`; sub-halaman menyusul. Controller di `app/Http/Controllers/Logistik/`, gate tiap aksi dengan hasPermissionTo(PermissionName::Logistik*) + canAccessUnit. Halaman React `resources/js/pages/logistik/{jadwal,input,laporan}`. Transaksi wajib ber-unit_id (trait BelongsToUnit). Setelah tambah route jalankan `php artisan wayfinder:generate --with-form`. Selalu update `PRD.md` (§8.8) setiap modul berubah. Menu: 7 jadwal (harian, pemeliharaan, piket on-call, patrol-check stok, 5S5R, meeting, pembuatan IK) + 5 laporan (patrol check, inventaris lainnya, peralatan/material/tools, kondisi stok tools&material, permit to work).

## Logistik: mesin sheet & form tabel, laporan dari pdfView
Jadwal & input berbentuk matriks (kode per tanggal/bulan/slot/level) = sheet di `App\Support\LogistikJadwal::SHEETS` (layout kegiatan|pelaksana|shift|ik|patrol|aplikasi|checklist|maturity, `menu` jadwal|input, tabel `logistik_jadwal_rows`) via `JadwalSheetController`. Input tabel bebas = subclass `App\Support\LogistikForms\LogistikForm` di `LogistikForms::ALL` (kolom computed formula/count_filled/percent dihitung ulang saat baca, jangan disimpan; tabel `logistik_form_rows`) via `FormController`. Tambah jadwal/input baru lewat definisi, bukan controller baru. Setiap controller sediakan `pdfView()`; Laporan Logistik (`LogistikDocumentBuilder::sources()`) menyisipkan view PDF itu sebagai fragmen ber-CSS scoped — kop harus di <body> (bukan partial di <head>) agar ikut tersisip. Tanpa tanda tangan, dropdown komponen React. Update `PRD.md` (§8.8).

## Logistik: satu folder halaman per form & per sheet
FormController merender `logistik/input/{form}/index`, JadwalSheetController merender `logistik/{menu}/{sheet}/index` (menu dari LogistikJadwal::SHEETS: jadwal|input). Tambah form/sheet baru WAJIB juga membuat halaman tipis di folder itu yang merender `LogistikFormInputPage` (components/logistik/form-input-page.tsx) atau `LogistikJadwalSheetPage` (components/logistik/jadwal-sheet-page.tsx) + breadcrumb helper. URL/route tidak berubah. inertia.testing.ensure_pages_exist=true → tes gagal bila folder lupa dibuat. Tipe kolom form: date & check (+exclusive = satu centang per baris per grup).

## Logistik: isi otomatis Senin & Jumat, panel shift, keterangan T, HP entry-flow (2026-12-03)
`JadwalSheetController::autoFill` melayani `AUTO_FILL_SHEETS` (5s5r, piket-patrol-check, piket) dan hanya menandai `R` pada Senin & Jumat (`AUTO_FILL_WEEKDAYS`) yang Shift Pagi di Jadwal Shift; `D` & eviden dipertahankan. Jadwal Shift desktop diisi lewat panel kode (seperti Jadwal FLM, klik/geser sel) + "Isi Otomatis (Pagi)" di klien (hari merah = OF) — bukan dropdown. Patrol Checklist: tiap tanggal T wajib keterangan → `logistik_jadwal_rows.day_notes` (col → teks; server membuang catatan hari yang bukan T), tampil di PDF. ScheduleCatalog logistik non-shift punya `assign_permissions` [LogistikInputWrite] supaya baris tanpa employee_id tetap jadi tugas akun Logistik unit. HP: layout `patrol` → components/logistik/patrol-check-mobile.tsx, `checklist` → checklist-5s5r-mobile.tsx, form dengan kolom d{n}_n/d{n}_t → daily-check-form-mobile.tsx.

## Inventaris Lainnya: one N / T cell per date on the desktop too (user, 2026-12-31)
User: "cek tampilan layout patrol check, harusnya tidak ada tanda bulat di kolom seperti ini". `form-input-page.tsx` folds the pair `d{n}_n` / `d{n}_t` into one cell, as on the Patrol Checklist (`PATROL_NEXT` and `patrolTone` in `lib/jadwal-mark.ts`, `useDragCells`). No tick boxes in date columns. The definition keeps two columns per date: the PDF and Excel print them with ✓ like the paper form.

## Inspeksi 5S5R per date, and the shared PTW page (user, 2026-12-31)
- The `checklist` layout has the dates of the month as columns (`LogistikJadwal::columns`); the page edits one date (`filters.day`, `?day=`). The rencana of an item without its own target is `CHECKLIST_RENCANA` (15), never the number of columns: use `LogistikJadwal::defaultTarget()`. Months filled in before hold pelaksanaan 1–15, read as dates 1–15. The photos stay per item per month.
- Permit To Work of Operasi, PdM and Logistik is one page, `components/operasi/permit-to-work-page.tsx`: change it there, for all three. In a Logistik form a column of type `image` is a required photo (`LogistikFormRows`).
