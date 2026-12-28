---
paths:
  - 'app/Services/Monitoring/**'
---

# Monitoring

## Menu Monitoring: input catalog & permission
Menu Monitoring (routes monitoring.{index,input,laporan}, MonitoringController) is gated by `monitoring.view` (PermissionName::MonitoringView, group Monitoring; only Super Admin by default, grantable per role) and always scoped to Unit::visibleTo. Kelengkapan Input reads tables directly through App\Services\Monitoring\InputCatalog: when a module gets a new input page/table, add it there (kind month|year|date|daily|daily_day|daily_engine|period|count, route of the page). MonitoringTest asserts every catalog route & table exists. Verifikasi Laporan (ReportMonitoring) derives status/age/turn from report_workflows + steps + logs; "macet" = waiting ≥ 3 days at one step. A new `ReportModule` must also be added to `ModuleAccess` (a bidang, or `reportModules()` for reports outside a bidang), or Verifikasi Laporan and the Portal do not show it.

## Completeness counts what the page fills itself, and sheets shared by units
User (2026-12-29): a sheet whose data is already in the report must not read 0%. A catalog entry lists its automatic origins in `sources` (`table` + optional `filled` columns, `derived`, or `parts`, with `every` when all parts are needed). A new page that is filled from other data must declare them.
Sheets stored once per lingkup TL (`InputCompleteness::TEAM_LEADER_SHEETS`) or per UL (`k3_pengusahaan_*`) count for every unit through `UlReportScope::sheetHeads()`; add a new shared table to that list. A UP office without input has percent null, so it never lowers an average.

## Monitoring Logsheet: access, parameters, time slots
`monitoring.logsheet` (`LogsheetMonitoring`) is for bidang Operasi AND Pemeliharaan: capability `logsheet` = Super Admin || `operator.logsheet.view` || area pemeliharaan (Koordinator/TL Pemeliharaan, user 2026-12-02). Links to `operator.logsheet.*` render only with `can_open_logsheet`. Parameters offered = active sheet's numeric params + every numeric param with readings on the machine in the two periods (old templates stay comparable); default = a load param that has readings. `operator_logsheet_readings.time_slot` is a MySQL TIME ("08:00:00") — always key by substr(0,5) before matching sheet slots ("08:00"); SQLite tests store "01:00", so add a "01:00:00" reading when testing slot matching. Parse values with the comma-aware `number()`, never `(float)` or `is_numeric` alone.

## Operasi Patrol Check monitoring reads both input formats
`OperationalMonitoring::operasiPatrol` counts checklist entries and every monthly-format N/T mark (`OperasiPatrolCheckMesin::checkMark` normalizes N/NORMAL/V/✓ → N and T/TN/TIDAK NORMAL/ABNORMAL → T) and returns per-sheet `sheets` rows (Hasil Input Patrol Check Mesin table). Use checkMark instead of comparing raw `=== 'N'`.

## Monitoring Logsheet charts: flat, empty = null
User (2026-12-22): charts are flat 2D (no 3D labels "Garis 3D/Batang 3D"). An hour/day/machine without a reading is `null` in `hourly_comparison`, `daily_comparison.metrics.{avg,peak}` and `machine_comparison.metrics.{avg_load,peak_load}` (counts `slots` / `days_filled` stay 0), so lines break and labels show "—" instead of a misleading 0. "Perbandingan Antar Mesin" uses `HBarsChart` (one row per machine, sorted, value at bar end) — never a vertical bar chart with rotated machine names.
