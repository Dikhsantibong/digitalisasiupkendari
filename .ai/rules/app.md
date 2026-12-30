---
paths:
  - 'app/**'
---

# App

## Authorise by permission, never by role name
Never branch on a role name (`$user->hasRole(...)`) to authorise a business action — check a permission or a policy instead (`$user->can('report_unit.approve', $unit)`). `hasRole()` exists only for presentation and the Super Admin gate bypass.

The permission catalogue lives in `App\Enums\PermissionName`; role→permission defaults live in `App\Enums\RoleName::defaultPermissions()`. A new module adds enum cases + mapping and re-runs `RolePermissionSeeder` — no migration, no new authorisation code.

Unit/UL scope is resolved only in `App\Services\AccessControl` (memoised per request) and applied to queries via the `visibleTo($user)` scope on Unit, ServiceUnit, and ActivityLog. Do not re-derive scope in a controller. Call `$user->forgetAccessCache()` after changing assignments or role permissions.

## UP Kendari view-only roles use the Portal and are blocked from writes by middleware
Manager UP, TL/Asman Operasi/Pemeliharaan/K3 UP are Global-scope roles with `portal.view` + `portal.readonly`. `User::isReadOnly()` drives `EnsureReadOnlyAccess` (rejects every non-GET except logout/notifications/profile/password/2FA) — when adding a new account-level POST route they need, add it to that allowlist. `usesPortal()` (also Manager UL, not read-only) redirects dashboard → `portal.index` and renders PortalLayout. Pages must hide edit buttons via `can_write && ! isReadOnly()`; bidang filtering goes through `Monitoring\ModuleAccess`.

## PRD.md is the only application-flow document
Keputusan user (2026-11-04): seluruh dokumen alur (concept.md, modul-*.md, prompt-implementasi-*.md) digabung ke `PRD.md` di root. Setiap perubahan alur, role, permission, menu, atau modul WAJIB di-update di PRD.md (bagian modul di §8, aturan hitung §10, isu terbuka §15, keputusan user di §16 Riwayat Keputusan). JANGAN membuat lagi file modul-*.md / prompt-implementasi-*.md terpisah. `design.md` tetap terpisah (design system UI). Komentar kode merujuk ke PRD.md §x.

## Short account e-mails (App\Support\AccountEmail)
Keputusan user (2026-11-19): application accounts use `{jabatan}.{unit}@upkendari.co.id` with abbreviations (pl, sl, tl.ops/har/ophar/k3, koord.*, ofc.*, pic.pdm, staf.*, opN, unit; unit = code without the PLTD prefix and hyphens, other types keep theirs: poasiacont, pltgkolaka; UL accounts admin.{UL} / mgr.{UL}). Never build an account e-mail by hand: use AccountEmail::forUnit($prefix, $unitCode) or AccountEmail::short($email) (idempotent; personal names keep the full name to stay unique). Existing accounts were renamed by migration 2026_11_19_121442; FortifyServiceProvider::authenticateUsing also accepts a legacy address (mapped with AccountEmail::short, incl. the TL Ophar variant) — keep that fallback.

## Administrasi & Keuangan per UL (keuangan.*)
Keputusan user (2026-11-20): routes/keuangan.php (keuangan.cash-card.{index,store,pdf,bukti}, keuangan.supplier.{index,store,update,destroy}) with Keuangan\CashCardController / SupplierController + Concerns\HandlesKeuangan (gate keuangan.* + ServiceUnit::visibleTo). Per UL (service_unit_id): suppliers (Master Supplier: name, email, npwp, ktp_path; used ones are deactivated, never deleted), cash_card_reports (unique UL+month+year, saldo_awal) + cash_card_entries (rows, supplier_id of the same UL only, photos json of public-disk paths under keuangan/cash-card/{ul}/{Y-m}; removed photos are deleted after save). Role jof_administrasi_umum (scope UL, EmployeePosition::JofAdministrasiUmum is UL-level like Manager UL) writes; Manager UL & Admin UL get keuangan.view only (migration 2026_11_20_043000, JofAccountSeeder → jof.{UL}@…). Services\Keuangan\CashCardDocument builds the laporan (running saldo, signers Manager UL / JOF from singleton_key) and per-row Bukti Penerimaan Kas Kecil + Lampiran (row photos + supplier KTP/email/NPWP as data URIs) for views keuangan/cash-card-pdf & keuangan/bukti-pdf.

The Laporan Administrasi Keuangan opened from the Laporan UL card is an editable document (Keuangan\DocumentController, keuangan.document.{show,pdf,store,regenerate}, page keuangan/dokumen with DocumentEditor): Services\Keuangan\KeuanganDocumentBuilder::template = #keu-laporan (.keu-lap, the cash card table) then #keu-bukti (.keu-bukti, page-break-before; photos as /storage URLs, re-embedded as data URIs in pdf()). Saved per UL+month in keuangan_documents; bump KeuanganDocumentBuilder::BODY_VERSION only when old saved docs must be rebuilt.

## TL scope: own unit only, plus the UL's containerized units (merangkap)
User 2026-12-20 (replaces the UL-wide view of 2026-12-02): a TL Operasi / TL Pemeliharaan (`AccessControl::CONTAINERIZED_TEAM_LEADERS`) assigned to a unit with `tl_structure` `terpisah` also leads the `containerized` units of the same UL, which have no TL. They are in both `accessibleUnitIds()` and `assignedUnitIds()`, so the TL also decides there (pengajuan absensi, mutasi) next to the Project Leader. A unit with its own TL Ophar (PLTD Langara) is never added, and TL Ophar / TL K3 keep their unit. Never widen a TL to the whole UL again. Decisions of a unit's leaders use `assignedUnitIds()` / `isAssignedToUnit()`. Report signers: the TL step of a containerized unit is the TL Operasi of its UL, for the K3 reports its TL K3 (user, 2026-12-23 and 2026-12-25, `ReportSignatories::approver()`). `units.tl_structure` defaults to `terpisah` in the DB: set it explicitly in tests.

## Pengusahaan input pages (Operasi, Pemeliharaan) are per lingkup TL
User 2026-12-20: `ResolvesOperasiUl` splits a UL with `UlReportScope::teamLeaderGroups()`: each TL Ophar unit alone, the other units (own unit + containerized) together; a group's sheets live on its first unit. It applies to every account that fills these sheets or cannot reach the whole UL (`UlReportScope::worksPerTeamLeader()`); read-only whole-UL accounts (Manager UL, UP) keep the combined view. Saves delete the sheets of `otherUlUnitIds()`, so always take it (and `unitIdsFor()`) after `resolveOperasiUl()`, which switches the request to the TL scope; a FormRequest runs earlier and must use `UlReportScope::unitIdsForUser()`. K3 pages and the Laporan per bidang (`ResolvesUlReport`) still combine the whole UL.

## Uploaded photos: serve through /media/public, never /storage
- Build photo URLs with `PublicMediaController::url($path)` (and check `Storage::disk('public')->exists`), not `Storage::disk('public')->url()` — the `/storage` link 404s on the production server. A new upload folder must be added to `PublicMediaController::ALLOWED_PREFIXES` (e.g. `operasi-flm/` added 2026-12-05 for FLM eviden), otherwise every photo answers 403: `operasi-ptw/` was forgotten until 2026-12-31. The test of an upload must open the photo (`get(PublicMediaController::url($path))->assertOk()`), not only check that its URL is filled.

## "Ingat saya": logout ends this device only, a new password ends all
User (2026-12-22): the login checkbox "Ingat saya" (name `remember`, sent as `on`) issues Laravel's remember cookie, so reopening the app (`/`, `/login`, the PWA start `/dashboard`) goes straight to the dashboard without a password. Fortify's logout is replaced by App\Http\Controllers\Auth\AuthenticatedSessionController (bound over Fortify's in FortifyServiceProvider::register) which calls `logoutCurrentDevice()`: the default `logout()` cycles the account's single remember token and signs every other remembered device out (shared control-room PC → operator's phone). `User::booted` rotates `remember_token` whenever the password changes — that is how all devices are revoked. Never call `Auth::logout()` for a normal sign-out; deactivation (EnsureUserIsActive) still uses it on purpose.

## Long work after a request: DetachedArtisan
PHP-FPM in production cuts off long `defer()` work (2026-12-09), and there is no queue worker. Start it as an Artisan command with `App\Support\DetachedArtisan::start('command', ...$arguments)` (nohup / start /B, PHP CLI from reports.pdf_php_binary, Windows system variables handed on). Used by the report PDFs and the broadcast. Always keep a fallback in the web process for servers where a process cannot start.

## Foto eviden is required: App\Support\RequiredEvidence (user, 2026-12-28)
Every store with a foto eviden refuses an entry without one. List each entry with `photo($field, $entry, $hasPhoto, $savedWithout)` and call `validate()` **before any upload reaches the disk**; the message names the first three entries, so a page must not prefix it with "Baris #n". `$savedWithout` = that same entry was already saved without a photo before this rule: it stays savable, a new one does not. For a photo per month or per item (5S5R, patrol, Logistik) that exemption also needs `nothingNew($now, $before)`. A saved photo can only be replaced: `kept()` compares the posted path with the current one. Program 5S 5R of three modules share `program5s5r()`. Server-side syncs (patrol → FLM / Kondisi Abnormal, auto-fill) do not go through it. A new input with a foto eviden needs this check plus a case in RequiredEvidenceTest; tests that fill such an input must send a photo with `Storage::fake('public')`. Optional on purpose (no foto eviden): lampiran Pengajuan & Feedback, nota Cash Card, KTP Supplier, berkas pegawai, foto Berita Acara, banner. Table of what is required when: PRD §10.6. Front end: components.md.

## Closed units (units.is_active = false) do not exist for anybody
User (2026-12-28): only the units the application was introduced to are open; the Super Admin opens the others in Unit Pembangkit (`admin.units.access`, Super Admin only). A closed unit, its data and its accounts are hidden everywhere, global accounts included, and nothing is deleted. The one gate is `AccessControl` (`closedUnitIds()`, `closedServiceUnitIds()`): `visibleTo()`, `canAccessUnit()`, `accessibleUnitIds()` and the UL counterparts already leave them out, also for the Super Admin. So:
- Never read units with a bare `Unit::query()` for a list, a filter or a total: use `visibleTo($user)`, or `where('is_active', true)` where there is no user. A table without `BelongsToUnit` takes `AccessControl::withoutClosedUnits($query)`; rows without a unit stay.
- Lists of accounts and every message to accounts take `User::withOpenAccess()` (`isLockedOut()` for one account; `EnsureUserIsActive` signs it out).
- Only the menus Unit Pembangkit and Unit Layanan use `manageableBy()`, where the Super Admin also finds the closed ones.
- A new unit list needs a line in `tests/Feature/Admin/UnitAccessTest.php`.

## Class names in the exact letter case of their file
The PCs run Windows, the server Linux: `HarInspeksiP0p5` loads here and is "Class not found" there (Jadwal Kegiatan Pemeliharaan, 2026-12-29). `tests/Unit/ClassNameCaseTest.php` checks every `App\…` name (under a second): run it after adding or renaming a class.
