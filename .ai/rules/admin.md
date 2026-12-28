---
paths:
  - 'app/Http/Controllers/Admin/**'
  - 'app/Http/Requests/Admin/**'
---

# Admin

## Super Admin bypasses every policy — guard invariants in the controller
`AuthServiceProvider` registers `Gate::before` granting Super Admin everything, so any rule written inside a policy is invisible to them.

Structural invariants (system roles cannot be deleted, a user cannot delete their own account) must therefore be enforced with an explicit `abort_if(...)` in the controller, alongside — not inside — the `authorize()` call. See `RoleController::destroy` and `UserController::destroy`.

The bypass is deliberate: it means permissions added by future modules reach Super Admin without re-seeding.

## Master Mesin Data Pembangkit columns (2026-12-22)
`machines` has optional `tahun_operasi`, `trafo_merk`, `trafo_tegangan`, `trafo_kapasitas_kva`, `sistem`, `tegangan_jaringan`, `daya_mampu_gross_kw`, `daya_mampu_netto_kw`, `status_pembangkit`, `slo_expired_at` (form section "Data Pembangkit"). They feed the Laporan Operasi Data Pembangkit / NERC-GADS / Heat Rate pages; keep MachineRequest, `MachineController::presentMachine`, `types/models.ts` and `machine-form.tsx` in step. All power columns are kW (since 2026-12-28 filled from the user's workbook in MW × 1000 by `Services\Master\MachinePowerData`, data in `database/migrations/data/daya_mesin_2026_12_28.json`; a cell without a figure there never overwrites the master, 0 is a real value).

## Master Pegawai personal data (2026-12-23)
`employees` holds contract_status, address, id_card_number (KTP), npwp, personal_email (not the login e-mail), phone, education_level, notes; `employee_certificates` the sertifikat (name + optional scan). The list is open to many roles, so personal data goes only through `presentPersonalData()` / `withPersonalData()` to holders of `employee.update`; the columns are `#[Hidden]` on the model. Scans live on the private `local` disk under `pegawai/{id}`, never `public`. The berkas ijazah was removed (user, 2026-12-28): no input, route or Excel column; `diploma_path` and the old files stay, hidden. Do not bring it back. Every employee fills in the own data on the profile page (`ProfileController::updateEmployee`, `ProfileEmployeeRequest`), never notes / jabatan / unit; "Tidak punya" is stored in `not_owned_data` (field names), never as "-" in the column. Since 2026-12-24 also bpjs_kpj, bpjs_member_code, bpjs_health_number, dplk_account_number and `valid_until` of a certificate; the Project Leader fills the tenaga kerja of the own unit through Data Tenaga Kerja (project-leader.md), the only other way in. The certificate list is synced only when the request carries `sync_certificates`. Deleting an employee deletes that folder, so every test that saves or deletes employees must call `Storage::fake('local')`: a test once removed the real `pegawai/1`.

## Master Pegawai: unit, UL and account are checked on the server (2026-12-28)
A list limited with `visibleTo()` in the form is no protection: `exists` accepts any id. `EmployeeRequest::validateScope()` refuses a unit_id / service_unit_id / user_id outside the scope of who saves, before the other checks (their messages name the holder of a jabatan in the chosen unit). `User::linkableBy($editor)` is the only definition of the accounts to choose from (form and request): an assignment in the own units / UL and no Global role, because the linked account signs the reports of that jabatan. An unchanged value always passes, and `options()` always contains the account linked now, active or not. Any other form that a non-global role saves needs the same check on its ids.

## DMN, DMN/SLO and DMP of a mesin
`machines.daya_mampu_netto_kw` = DMN, `daya_mampu_slo_kw` = DMN on the Sertifikat Laik Operasi (user, 2026-12-28; shown beside DMN, never used as a substitute), `daya_mampu_pasok_kw` = DMP (user, 2026-12-25); DMP null means the same as DMN — read it as `daya_mampu_pasok_kw ?? daya_mampu_netto_kw`, never copy DMN into it.
