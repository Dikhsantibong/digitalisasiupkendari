---
paths:
  - 'app/Support/ProjectLeaderSheets.php'
  - 'app/Services/ProjectLeader/**'
  - 'app/Http/Controllers/ProjectLeader/**'
  - 'app/Http/Requests/ProjectLeader/**'
  - 'resources/js/pages/project-leader/**'
  - 'resources/js/components/project-leader/**'
  - 'resources/js/lib/project-leader-menus.ts'
  - 'resources/views/project-leader/**'
  - 'routes/project-leader.php'
---

# Project Leader: Laporan Koordinator Project & Integritas

## As little input as possible
User (2026-12-24): "buatkan secara efisien untuk inputannya, untuk bagian yang perlu di masukan di data master pegawai maka tolong masukan saja". What the app already knows is drawn, never typed again: formasi, absensi, penyampaian laporan, BPJS, DPLK and struktur organisasi. Data of a person belongs in `employees`; only what is left over is a lembar in `ProjectLeaderSheets::SHEETS` (columns, default rows, `carry`). Add a lembar there plus a thin page and a row in `project-leader-menus.ts`; no new table or controller.

## Data Tenaga Kerja writes to Master Pegawai
`WorkforceController::update` accepts only employees of `WorkforceRoster` and only the columns sent. These are personal numbers: the activity log names the columns and never a value, the page keeps no draft on the device, and tests and seeds use made-up values. Name, jabatan and sertifikat stay read-only here. A pasted Excel block is placed by name (`placeByName` in `lib/input-sheet.ts`).

## Who counts as tenaga kerja
`WorkforceRoster` is the single list for every part of the report, in the order of the Formasi: active employees of the unit without Manager UL, JOF, Team Leaders and their Staf. PLTD Wua-Wua also counts the Tim CBM PDM of UP Kendari, as in the user's Excel. An unknown jabatan keeps its own name; do not drop it.

## A new month takes over the last filled month
`SheetStore` copies the rows of the last filled month and empties the columns in `carry` (null = start empty: gratifikasi, respon layanan). Nothing is stored until Simpan, and the page says which month the rows came from. An empty lembar prints NIHIL.

## Signed by the Project Leader, then the Manager UL
`ReportModule::isProjectLeader()`: sequence 0 Project Leader "Dibuat Oleh" (signed when diajukan), 3 Manager UL "Mengetahui" → FINAL. No verify or approve step. The Manager UL has no `project_leader.*` permission and reads the report read-only through `employee.update` (who already sees this personal data in Master Pegawai).
The reports print KTP, BPJS and account numbers, so `ModuleAccess::reportModules()` lists them only for `project_leader.view` or `employee.update`: never for the kantor induk, a TL or a Koordinator. One exception by the user (2026-12-29): the Project Koordinator of UP Kendari reads the same data in the menu Koordinator Project (`up_kendari.koordinator.view`, see up-kendari.md). The unit UP Kendari is never a choice here.

## Formats the user has not given
Jadwal Meeting JPT, Pemenuhan Hak Normatif and Struktur Organisasi are our own proposal, and bagian I-III of Jadwal Administrasi were cut off in the picture (default rows derived from the SLA criteria). Follow the user's format as soon as it comes; raise `DocumentController::BODY_VERSION` after changing the body.
