---
paths:
  - 'app/Http/Controllers/Admin/**'
---

# Admin

## Super Admin bypasses every policy — guard invariants in the controller
`AuthServiceProvider` registers `Gate::before` granting Super Admin everything, so any rule written inside a policy is invisible to them.

Structural invariants (system roles cannot be deleted, a user cannot delete their own account) must therefore be enforced with an explicit `abort_if(...)` in the controller, alongside — not inside — the `authorize()` call. See `RoleController::destroy` and `UserController::destroy`.

The bypass is deliberate: it means permissions added by future modules reach Super Admin without re-seeding.

## Master Mesin Data Pembangkit columns (2026-12-22)
`machines` has optional `tahun_operasi`, `trafo_merk`, `trafo_tegangan`, `trafo_kapasitas_kva`, `sistem`, `tegangan_jaringan`, `daya_mampu_gross_kw`, `daya_mampu_netto_kw`, `status_pembangkit`, `slo_expired_at` (form section "Data Pembangkit"). They feed the Laporan Operasi Data Pembangkit / NERC-GADS / Heat Rate pages; keep MachineRequest, `MachineController::presentMachine`, `types/models.ts` and `machine-form.tsx` in step. `capacity_kw` is kW — local data often holds MW (1,70); do not "fix" it in code, tell the user.
