---
paths:
  - 'app/Services/Monitoring/**'
---

# Monitoring

## Menu Monitoring: input catalog & permission
Menu Monitoring (routes monitoring.{index,input,laporan}, MonitoringController) is gated by `monitoring.view` (PermissionName::MonitoringView, group Monitoring; only Super Admin by default, grantable per role) and always scoped to Unit::visibleTo. Kelengkapan Input reads tables directly through App\Services\Monitoring\InputCatalog: when a module gets a new input page/table, add it there (kind month|year|date|daily|daily_day|daily_engine|period|count, route of the page). MonitoringTest asserts every catalog route & table exists. Verifikasi Laporan (ReportMonitoring) derives status/age/turn from report_workflows + steps + logs; "macet" = waiting ≥ 3 days at one step.

## Monitoring Logsheet: access, parameters, time slots
`monitoring.logsheet` (`LogsheetMonitoring`) is for bidang Operasi AND Pemeliharaan: capability `logsheet` = Super Admin || `operator.logsheet.view` || area pemeliharaan (Koordinator/TL Pemeliharaan, user 2026-12-02). Links to `operator.logsheet.*` render only with `can_open_logsheet`. Parameters offered = active sheet's numeric params + every numeric param with readings on the machine in the two periods (old templates stay comparable); default = a load param that has readings. `operator_logsheet_readings.time_slot` is a MySQL TIME ("08:00:00") — always key by substr(0,5) before matching sheet slots ("08:00"); SQLite tests store "01:00", so add a "01:00:00" reading when testing slot matching. Parse values with the comma-aware `number()`, never `(float)` or `is_numeric` alone.

## Operasi Patrol Check monitoring reads both input formats
`OperationalMonitoring::operasiPatrol` counts checklist entries and every monthly-format N/T mark (`OperasiPatrolCheckMesin::checkMark` normalizes N/NORMAL/V/✓ → N and T/TN/TIDAK NORMAL/ABNORMAL → T) and returns per-sheet `sheets` rows (Hasil Input Patrol Check Mesin table). Use checkMark instead of comparing raw `=== 'N'`.
