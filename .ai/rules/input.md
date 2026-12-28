---
paths:
  - 'resources/js/pages/k3/input/**'
---

# Input

## K3 input pages: one folder per route slug
As in har/input, every K3 input page is resources/js/pages/k3/input/{route-slug}/index.tsx, and its controller renders 'k3/input/{route-slug}/index'. The folder is named after the URL slug (accident, apar-check, attachment, certificate, inspection, patrol, …), not a plural. The hub stays at k3/input/index.tsx. When adding or renaming a page, also update its component string in layouts/mobile/menus/k3-project.ts and in the tests' ->component() assertions; route names and URLs are independent of the folder.

## K3 phone inputs follow the Operasi phone inputs
Decided by the user on 2026-12-03, for the compact branch only; desktop JSX stays as it is.
- No PDF/Export on the phone list: K3MobilePdfButton renders a hidden marker inside the shell.
- The bottom bar is Tambah (outline lg) / Simpan (lg). Simpan is disabled when not dirty and reads "Tersimpan".
- An empty month shows "Belum ada data. Tekan Tambah untuk mengisi." and never blank placeholder cards. Accident and Kondisi K3 drop the hydrated blank rows on compact.
- Lists use MobileEntryCard: tap to edit, Hapus on the form screen. Subtitles skip empty values instead of printing "-".
- No unit or person dropdowns on the phone. Optional header fields (e.g. Inspeksi Ketua/Tim) sit in a collapsed <details>.

## K3 photos are uploaded, never typed as links
Decided by the user on 2026-12-03 (Daftar CCTV, eviden Inspeksi Fire Alarm). A photo column uses components/k3/photo-field.tsx (K3PhotoField).
- It posts to the controller's own `upload` action (route `k3.input.{slug}.upload`, K3InputWrite permission, image max 10MB, stored under k3/{slug}). This follows Kondisi K3.
- The row stores the returned media URL.
- The photo is required (user, 2026-12-28): CCTV foto terpasang always and foto tampilan while ON, Fire Alarm and Hydrant every row, Kondisi K3 sebelum always and sesudah once Closed.
- On the phone, use a RowField with type 'custom' and render it. On desktop, use size="sm" in the table cell.

## Every desktop input row has a Hapus action
Decided by the user on 2026-12-04. Every desktop input table, in K3 and elsewhere, has an Aksi column with a trash button.
- Fixed master rows (Kesiapan Fasilitas Darurat, APAR, Inspeksi, Patroli) clear the row's values. The backend deletes or skips blank rows on save.
- Free rows remove the row.
- Keep the column visible. react-data-grid virtualizes off-screen columns, so give wide text columns flexible widths (`minmax(...)`) or freeze Aksi next to the frozen leading columns.
- New rows are added inline on desktop (see jadwal.md). Entry dialogs and forms are for the phone only.
