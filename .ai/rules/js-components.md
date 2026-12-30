---
paths:
  - resources/js/components/app-sidebar.tsx
  - 'resources/js/components/**'
---

# Js Components

## Input menus are named after the report they fill
User (2026-12-30), asked which name shows that the input becomes the non project report, chose "Input Laporan Operasi" (over "Input Laporan Pengusahaan" and "Input Laporan Non Project"). It replaces the divisi names of 2026-11-18.
- Akses 2 (non-Project): "Input Laporan Operasi", "Input Laporan Pemeliharaan", "Input Laporan K3", "Formulir Laporan K3" from `pengusahaanMenuTitle()` (`lib/pengusahaan-menus.ts`, `menuReport` per module). A section with its own module name (Operasi "Berita Acara") stays as is.
- Akses 1: "Input Laporan Project" / "Formulir Laporan Project" (projectTitle) when the account holds both; the page heading and breadcrumb add the divisi ("Input Laporan Project Operasi").
- A new page repeats the menu's name in its breadcrumb and back button; `tests/Unit/InputMenuNameTest.php` checks it. On the phone the Laporan Project inputs sit in the groups `opp-input`, `harp-input`, `k3p-input`, the others in `op-input`, `har-input`, `k3-input`: never mix the two in one group.
- "Formulir Pemeliharaan" (Prelube … Tegangan Baterai, /har/formulir-pemeliharaan) is a menu of its own and keeps its name. Logistik & PdM have one Input only and keep "Input"; Fuel Facility and UP Kendari keep "Input Project".
- IK Logistik & PdM (logistik/pdm.input.instruksi-kerja) reuse BaseInstruksiKerjaController with approvedBy() = TL Pemeliharaan.

## Long menus become dropdown groups
Keputusan user (2026-11-19): the Super Admin and any role whose flat menu would exceed LONG_MENU_ROWS (18 rows = group headings + items + sub-items, see app-sidebar.tsx `collapsibleGroups`) get NavCollapsible groups (except "Umum"; the group of the current page opens); short menus stay flat NavMain. Keep new groups counted by the same menuRows reduce.

## Phone layouts: MonitoringFilterBar grid, PhoneExportActions row, Log Aktivitas cards
Each is phone-only (useCompactLayout); the desktop markup must stay as it is.
- MonitoringFilterBar (components/monitoring/shared.tsx): a 2-column grid. Select triggers and inputs are forced to w-full. A child `label` containing a search icon, or a child `div` containing buttons (Rentang Audit), spans both columns. Children keep their desktop width classes.
- PhoneExportActions: a `grid-cols-2` wrapper; Pratinjau PDF and Unduh sit side by side and the 3rd child onward takes a full row.
- admin/activity-logs: MobileEntryList + MobileEntryCard, as in admin/feedback.
Do not stack these vertically again.

## Report status badges wrap on a phone: StatusBadge `wrap` (2026-12-25)
User: "ada bagian yang melewati layar hp" on Persetujuan. A report status is a whole sentence ("Diajukan Koordinator — Menunggu Persetujuan Project Leader") and Badge is `whitespace-nowrap shrink-0`, so it made the page 486px wide on a 390px phone.
- Any StatusBadge that prints a report status (ReportStatus / ReportModule::statusLabel) gets `wrap`: below md it breaks into lines, the desktop stays one line. Leave it off for short labels ("Tersimpan"), or they start wrapping beside a long title.
- Beside a title it still crushes the text: put it under the title on a phone while the report is not final (SignedList in laporan/approval-inbox.tsx, the phone list of portal/laporan.tsx). "Final" stays beside the title.
