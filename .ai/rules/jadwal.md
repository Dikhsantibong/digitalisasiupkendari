---
paths:
  - 'resources/js/pages/k3/jadwal/**'
---

# Jadwal

## Jadwal K3 on phones opens read-only
On phones, jadwal pages open in view mode, showing the selected date's schedule. Input happens on desktop, or on the phone after the "Ubah Jadwal" button (MobileModeBar). Implement this with page state `mobileEditing` passed as `editing` / `onEditingChange` to MobileTimelineForm or MobileMatrixForm. Gate the header write actions (Tambah / Tandai / Simpan) with `can_write && (!compact || mobileEditing || dirty)`: Simpan stays reachable while there are unsaved changes, and desktop is unaffected.

## Desktop Tambah adds an inline row; dialogs are phone-only
Decided by the user on 2026-12-04: desktop tables are filled like Excel.
- On desktop, a Tambah button appends a blank row (`addBlankRow`) whose cells are typed in place (AutoWrapCellInput / inline input / select). Use `onClick={compact ? openDialog : addBlankRow}`, because the header bar also shows on the phone in edit mode.
- On save, filter through `rowsReadyToSave` (resources/js/lib/inline-rows.ts). It drops untouched blank rows and stops with a toast when a row has data but no name, since the backend requires `rows.*.kegiatan|uraian|nama|instruksi_kerja`.
- On Call desktop picks shift codes with a per-cell `<select>` (SHIFT_OPTIONS). The phone keeps MobileMatrixForm and the person dialog.
