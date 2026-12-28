---
paths:
  - 'app/Enums/**'
---

# Enums

## Two accesses per module: Akses 1 Laporan Project vs Akses 2 Pengusahaan
Operasi, Pemeliharaan and K3 each have two accesses.
- Akses 1 — Laporan Project: permissions `{m}.input.*`, `{m}.laporan.view` and master. Held by the Koordinator roles (Koordinator and Office accounts) and the Project Leader (`project_leader_operasi`, which reads every laporan).
- Akses 2 — Pengusahaan: permissions `{m}.pengusahaan.view` and `.write`. Held by the TL and Staf roles.
TL keeps `{m}.laporan.view` only to approve (menyetujui) the Laporan Pembangkit; do not give TL input permissions again. Akses 2 pages live in `resources/js/lib/pengusahaan-menus.ts` (PENGUSAHAAN_MENUS): add a page there with its module and section (jadwal, input or formulir), and the hub page (PengusahaanController, route `{m}.pengusahaan.index`) and the sidebar pick it up. Both reports have ONE door: the module's Laporan page (sidebar item "Laporan"), opened with `{m}.laporan.view` OR `{m}.pengusahaan.view`, with each card behind its own permission. Do not add a separate Laporan Pengusahaan menu. Authorise new Akses 2 pages with the module's pengusahaan permission, or with a new permission in the `*Pengusahaan` group.

## Operator: hanya menu inti Operator + Input Operasi (tanpa Pengusahaan)
Keputusan user (2026-10-30): role Operator TIDAK memegang operasi.pengusahaan.input (dicabut dari RoleName + migrasi 2026_10_29_194439) maupun operasi.lapangan.{daily_report,star_stop,feeder,auxiliary,fuel_receipt,resource_pembangkit} (halaman yang pindah ke Pengusahaan; migrasi 2026_10_29_195253 membersihkan DB lama). Operator = menu Operator (Absensi, Logsheet Mesin, Start Stop Engine, Lembar Mutasi, Pengajuan, Resume) + Input Operasi lapangan. Project Leader tetap punya operasi.pengusahaan.input. Start Stop Engine (Operator\StartStopController, operator.start-stop.*, tabel operator_start_stops, izin operator.logsheet.view/write): stop penyebab_stop=gangguan = Jumlah Kali Gangguan (MesinHarianSheet::kaliGangguan / readingsOf), halaman Kali Gangguan read-only (from_start_stop).

## Akun Unit (role akun_unit)
Keputusan user (2026-11-08): one account per unit for every divisi (RoleName::AkunUnit, scope Unit, permissions RoleName::unitAccountPermissions(): view & write of every module's input/jadwal/formulir/Pengusahaan, operator logsheet, laporan view, master view — no master manage, user/role management or approvals). Accounts unit.{unit}@upkendari.co.id (short, AccountEmail) from database/seeders/UnitAccountSeeder (idempotent, new ones start with password "password"). The role reached existing databases through migration 2026_11_08_023711_create_akun_unit_role (syncWithoutDetaching, other roles untouched) — add future roles the same way instead of re-running RolePermissionSeeder on a live database. Unit scoping comes from the role assignment (Unit::visibleTo / canAccessUnit); no extra code.

## Project Leader: full Akses 1 of every module, named "Project Leader"
Keputusan user (2026-11-19): role project_leader_operasi is labelled "Project Leader" (code unchanged) and holds RoleName::projectLeaderModulePermissions() — input view/write, laporan view, master view_any/manage of operasi, har, k3, logistik, pdm plus operator logsheet & monitoring, scoped to its unit by the role assignment. It does NOT get `*.pengusahaan.*` (Akses 2 / TL menus, e.g. har Input Logistik). Existing DBs got it via migration 2026_11_19_055824 (syncWithoutDetaching + users.position text).

## Pegawai UP Kendari (role pegawai_up) & unit UP Kendari
Keputusan user (2026-12-21): unit UP-KENDARI (UnitType::Up, no machines, no UL) is the kantor induk unit; its non-shift employees hold role pegawai_up (Unit scope, in nonShiftPresensiRoles, default permissions only operator.presensi + notifications → Absensi, Pengajuan Absensi, Resume Saya). Not the global read-only Portal roles (manager_up, tl_*_up, asman_*). Grant further UP Kendari menus by adding permissions to PegawaiUp via a migration (syncWithoutDetaching), never by re-running RolePermissionSeeder on the real DB. The unit/role migration inserts the unit only when units already exist, so test databases stay without it — tests run that migration themselves.

## Structure of UP Kendari (UpKendariPosition)
User (2026-12-23): the unit UP-KENDARI has its own structure — Project (Project Koordinator, Admin Project) and Tim CBM PDM (Koordinator Tim CBM PDM, Officer CBM PDM) — and its own menus and semester report (see up-kendari.md). The jabatan live in `App\Enums\UpKendariPosition` (stored in employees.position), NOT in EmployeePosition: that one lists the signers of the Laporan Pembangkit. Since 2026-12-28 every jabatan has its own role (`UpKendariPosition::role()`: project_koordinator_up, admin_project_up, koordinator_cbm_pdm_up, officer_cbm_pdm_up), label = jabatan, permissions equal to PegawaiUp: a new permission for PegawaiUp goes to these four as well, and code that asks for pegawai_up must accept them. The seven people (Agung Saputra is an Officer) moved fully from PLTD Wua-Wua (no Koordinator PdM role there any more); the PIC PDM of PLTD Wua-Wua was not on the user's list and stays there. Their login e-mails still end in `.wuawua`: never derive the unit from an e-mail.
