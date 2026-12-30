---
paths:
  - 'resources/js/pages/k3/**'
---

# Pages K3

## K3 & pengusahaan K3 phone layout: no tables
On phones (useCompactLayout), K3 and pengusahaan/k3 pages must not show input tables. AppLayout wraps these pages (TABLE_CARD_PAGES regex) in MobileTableCards, which turns any <table> into one labelled card per row. It only activates on the phone; opt a table out with data-keep-table. Day × row matrices get a dedicated compact branch: MobileTimelineForm (tick RENC/REAL), MobileMatrixForm (value/shift per date), or DayStrip. The desktop JSX stays untouched in the `compact ? mobile : desktop` ternary. Fixed-width kops and grids must stay responsive: phone classes first, the original desktop classes behind `sm:`.

## Desktop opening of K3 input, jadwal, Formulir Project and Akses 2 pages: `InputPageHeader`, like Operasi
User (2026-12-27): "agar konsisten dengan bagian bagian lain seperti operasi" (reference: Patrol Check Mesin). Every `k3/input/*`, `k3/jadwal/*`, `k3/formulir/*` and `pengusahaan/k3/*` page opens on desktop with `components/input-page-header.tsx`: `back` + `backLabel` ("Kembali ke Input K3" / "Kembali ke Formulir K3" / "Kembali ke Jadwal"), title, `unit`, `period`, and `dirty`/`saved`. Do not go back to `PageHeader` or an icon-only back button there.
- Always set `.layout.breadcrumbs` with the hub in the middle: Dashboard › "Input Laporan Project K3" / "Input Laporan K3" (or the jadwal / formulir hub) › page.
- `hint` only explains how to fill the page; never repeat the title or the form number. Unsaved changes are shown once: pass `dirty`, and do not add "Ada perubahan belum disimpan" to the filter card as well.
- Buttons in `actions` are `size="sm"`; Simpan, Excel and PDF of Akses 2 and Formulir Project pages stand there through `ExportActions inline`.
- Kop: Akses 2 sheets use `components/pengusahaan/k3-kop.tsx` (`K3Kop`; the document box is passed as `[label, value, onChange]` and `onEdit` marks the sheet dirty), Input/Jadwal sheets use `SheetKop`. Pass the page's own print class through `className`.
- `components/jadwal/kegiatan-jadwal-page.tsx` is shared with Operasi and Pemeliharaan: a change to its header changes all three.

## Formulir Project K3 (5 pages): one sheet like Akses 2, signers static, quick to fill
User (2026-12-28): layout "sama seperti formulir akses pengusahaan", "tidak ada panel metadata", "yang bertanda tangan buat statis saja" (phone too), and "inputannya sangat user friendly". All five pages (`formulir-record-page.tsx` for four, `formulir/metode-pengujian`) share `components/k3/formulir-document.tsx` (state, phone), `formulir-sheet.tsx` (desktop) and `formulir-tools.tsx`; never build a form page of its own.
- No Metadata / Penandatangan / Page Settings panel and no signer picker on any screen. Signer names are text from Data Pegawai. No. Dokumen, Revisi and Tgl. Efektif are typed in the kop (desktop); margins and line spacing stand in Pratinjau PDF.
- "Salin dari {periode}" (only while the period has no record) loads the optional prop `salinan`; "Isi Tanggal Semua" and "Setel Semua Baik" fill EMPTY cells only, never overwrite an answer. A row whose good answer is not obvious (temuan) is skipped (`goodAnswer`).
- Typing: Enter / ↑ / ↓ move in the column (`FormulirKeys`), a lone "-" is selected on focus, Ctrl+S saves, Ctrl+C / Ctrl+V through `SheetClipboard` (`SHEET_CLIPBOARD_PAGES`). Cell dropdowns take a paste by themselves (`lib/sheet-choice.ts`, see pengusahaan.md); the older ones here still use `form="isi-formulir"`.
- Drafts through `useInputDraft` + `InputDraftNotice`; the desktop save bar is `fixed`, because `<main>` hides overflow and `sticky` does not work in it. "Buang Draft" replaces the old Reset button.
- Phone: choices are `ChoiceChips` (one tap, second tap empties) and "Berikutnya" opens the next row.
- The phone never renders any of this; it has its own opening in the compact branch.

## K3 menus removed 2026-12-05 — do not re-add
User decision (2026-12-05): On Call, Jadwal Instruksi Kerja K3L, Time Frame (Jadwal K3), Patrol Check Fire Fighting, Daftar Inventaris APD and Monitoring K3 were removed (pages, controllers, PDF blades deleted; old URLs redirect to the hub in routes/k3.php; models + data kept). Pembuatan IK, Dokumen IK and Pengusahaan Time Frame stay. Jadwal Kegiatan Rutin (Harian/Mingguan/Bulanan/Non Rutin) was removed then RESTORED by the user the same day — keep it. Jadwal Pekerjaan Rutin K3L & Lingkungan 11 KIT was removed instead (covered by Kegiatan Rutin): route redirects to /k3/jadwal, data kept, Laporan K3 still reads `K3PekerjaanRutin` (default list `K3PekerjaanRutin::DEFAULT_URAIAN`). Jadwal Inspeksi Checklist / Jadwal APAR were deferred by the user — ask before building them.

## K3 input lists are edited in the table (no Master K3 menu, no confirm)
User 2026-12-05: Master K3 & Keamanan menu/page removed (`/k3/master/*` redirects to the input hub). APAR (rfid/location/jenis), Kesiapan Fasilitas Darurat (group_name/name), Inspeksi Checklist (item_ref per form_code) and Patroli (code/name) are kept in their input tables via `components/k3/input-sheet.tsx` (`K3InputSheet`, Excel-like: input per cell, paste, Tambah, trash). Hapus never asks confirm: the row leaves locally, its id goes in `removed: []` on Simpan; the controller sets `is_active = false` and deletes only the current period's data (history kept). Rows with a null id create the list item; identity edits update it. Mobile: `MobileRowEditor confirmRemove={false}` on K3 inputs (default stays true for other modules). Don't reintroduce `window.confirm` on K3 input rows (Lampiran file delete is the exception: immediate permanent delete). Kondisi K3 `periode` is a date (Y-m-d, date picker bounded to the filter month); legacy free text arrives as `periode_lama` and is kept when no date is picked (`K3KondisiK3Form::periodeToStore`).

User (2026-12-10): never label the K3 kegiatan jadwal "Kegiatan Rutin" in the UI — it is "Jadwal Kegiatan Harian, Mingguan, Bulanan & Non Rutin K3L KIT" (short: "Jadwal Harian, Mingguan, Bulanan K3L") on desktop AND phone (page config.title, mobile menu k3-project.ts, controller label, ScheduleCatalog/InputCatalog). Route names/URL `k3.jadwal.kegiatan-rutin.*` and table `k3_kegiatan_rutins` stay.

## Inspeksi APAR/APAB: Merek and Berat (kg) live on the tube, not on the check
User (2026-12-24): the APAR/APAB input has a Merek column (free text, between Lokasi and Jenis APAR; phone form too). It is saved to `fire_extinguishers.merk` with rfid/location/jenis, so it is filled once for every month and flows to the PDF, Excel, Laporan K3 and Pengusahaan APAR/APAB. The identity keys are `sometimes`: a payload without `merk` keeps the stored one, null clears it. The label for users is "Merek", never "Merk", on this input and its PDF/Excel. The column min-widths of the desktop sheet are tuned to fit 1440px with the sidebar pinned without cutting RFID, Merek or Jenis; re-measure when adding a column. Berat (kg) (user, 2026-12-25; `berat_kg`, after Jenis APAR) works the same way; the date columns were narrowed (`DATE_COLUMN`) to make room for it. On the phone its field keeps an emptied value empty (`parse`), otherwise a number field turns it into 0.
