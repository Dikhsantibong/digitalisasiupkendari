---
paths:
  - 'app/Services/Dashboard/**'
---

# Dashboard

## Dashboard shows only real data, one deferred prop per module
Keputusan user (2026-11-08): the dashboard never uses dummy/sample figures (DashboardDummyData removed). Each module section is built by App\Services\Dashboard\{Operasi,Har,K3,Logistik,Pdm}Dashboard from the existing input sheets/services (KwhSheet, MesinHarianSheet, PersediaanSheet, KinerjaTermalSheet, WO/SR via report_periods, K3MonitoringService::statusFor, Kondisi Stok form, HarVibration…) — reuse those services, do not re-derive formulas. The payload shape is the contract of resources/js/pages/dashboard.tsx. Controller passes each module as Inertia::defer(…, '<module>') (tests use loadDeferredProps); empty input = 0 / "Belum ada data", KPI without a source = null ("—"), delta null when the period compared with has no figure. Sources listed in PRD.md §7.2.

## Dashboard figures equal the reports: opname, Fuel Facility, shared sheets
User (2026-12-29): data already in the report showed as 0 on the dashboard.
- Operasi and Logistik are built `withOpname: true` inside `UlReportScope::withSheetsOf($units, …)`. BBM usage, Persediaan and penerimaan come only from `FuelFigures`; never read `operasi_pemakaian_bbm` / `operasi_persediaan` directly for a new panel, they hold only what was typed.
- `checked` (dashboard only): a day of one mesin above a month at full load × 0,5 L/kWh is a wrong stand: left out, listed in `left_out`, never corrected in the data. A daya < 50 is MW (`DashboardSupport::kilowatt`). Reports and the Laporan UL keep the raw figures.
- K3 curve and compliance read `K3PengusahaanTimeFrame` (one sheet per UL, on its induk unit); `K3ActivityPlan` has no page any more and is only the fallback.
- The UP office (`UnitType::Up`) is no row of the Operasi figures.
- No page fills `work_orders.service_cost` / `material_cost`: the cost KPI is null and the panel says so.

## The dashboard has a period: month or year (`DashboardPeriod`)
User (2027-01-02): "saya ingin ada filter pertahun dan perbulan". `?month=&year=` or `?periode=tahun&year=`, the running month without a query.
- A builder takes `Carbon|DashboardPeriod`: the reports (ModuleResume, Laporan UL) pass a Carbon and must keep exactly their figures; the dashboard passes the period. Ask it for `months()`, `previous()`, `trend()`, `figures()`, `sums()`; never count months in a builder or use `now()` for a figure.
- A past period leaves out what is dated after `end`. What no month keeps (backlog WO, sertifikat, APAR) is today's and says "saat ini" on the screen (`CURRENT_KPIS` in pages/dashboard.tsx).
- A panel subtitle names its period (`periodLabel`, `trendLabel`), never a fixed "bulan ini" or "6 bulan terakhir". A yearly chart gets its month names from the server.
- Operasi and Logistik read ± 2.000 queries a month, so months that are over are kept by `FinishedMonths`. A figure that reads a **new table** needs that table in `DATED`, `MONTHLY` or `MASTERS` (`FinishedMonthsTest` fails otherwise), and a write to a listed table must move `updated_at`: no `DB::table()->update()`, `saveQuietly` without timestamps, or child rows without `touch()` on the parent (logsheet readings).
- The phone has no period filter: its Beranda replaces this page.

## Kepatuhan names people and checks Start Stop before "tidak input"
Keputusan user (2026-12-21): every kepatuhan finding is attributed by App\Services\Dashboard\ComplianceResponsibility (logsheet/mutasi → regu scheduled in that shift via Jadwal Shift P/S/M, malam before 08:00 = previous date; belum diterima → next shift's regu; tugas → PIC/regu/team; penjadwalan → coordinator). `buildForPeriod(maxItems: null)` (kepatuhan page) adds `violators`; the dashboard (`build()`) leaves it null — keep the heavy roll-up off the dashboard.
Before a logsheet hour counts as missing, SuperAdminOversight checks operator_start_stops: an hour when the machine's last event ≤ that hour is a stop is excused (`stopped_slots_count`); all missing hours excused → issue_type `stop_tanpa_status`. Hours of a template sheet whose `fill_statuses` contains RSH (CCR 2 Mirrlees Poasia, Langara Beban Mesin) are never excused. Don't hard-code unit names for this exception — use the template's fill_statuses.

## Kepatuhan export: PDF, Excel, WhatsApp
User (2026-12-21): /monitoring/kepatuhan has PDF (monitoring.kepatuhan.pdf → MonitoringController::kepatuhanPdf, view monitoring/kepatuhan-pdf.blade.php, built by the same kepatuhanData() as the page so filters/access match), Excel via ExportActions (`?layout=1` of that PDF) and "Salin WhatsApp" (lib/kepatuhan-whatsapp.ts, client-side from the page props, WhatsApp *bold*/_italic_, max 30 rows). The WhatsApp text is a polite reminder (user, 2026-12-21): greeting + "Dengan hormat … mohon bantuannya", never the words patuh / tidak patuh — say what is "belum diinput / belum dibuat" — and end with a thank you. A new field in the oversight/violators payload that should be reported must be added to the blade AND the WhatsApp text.

## Kepatuhan findings (WhatsApp detail)
User (2026-12-21): violators rows carry `findings` (every finding, uncapped; `details` stays capped at 6 for the table). Logsheet = date · machine(s) · empty hours as ranges per shift (`hourRanges`, "08.00–10.00 (pagi)"), a fully empty day "belum diinput sama sekali (N jam)"; mutasi = date · shift Pagi, Sore, Malam · status; same day + same text merge into one line (mergeFindings). lib/kepatuhan-whatsapp.ts groups them per category (max 15 lines each). Keep the wording polite: belum diinput / belum dibuat, never patuh.

## Dashboard has no summary cards and no Pusat Pengawasan
User (2026-12-22): the dashboard no longer shows the 4 summary cards (Unit Pembangkit / Unit Layanan / Kapasitas / Pengguna) nor the Pusat Pengawasan & Kepatuhan Operasional section; DashboardController sends neither `summary` nor `superAdminOversight` (scope has no `oversight`). That data lives only in Monitoring → Kepatuhan (`monitoring.kepatuhan`, prop `oversight`, same SuperAdminOversight service). Test the oversight builder via that route or `SuperAdminOversight::build()`, not the dashboard.

## Phone Beranda summary is an optional prop
User (2026-12-22): `beranda` on the dashboard is `Inertia::optional` → App\Services\Dashboard\MobileHomeSummary::build(): `missed` (ScheduleTaskTracker::missedForUser — scheduled inputs of the last 7 days, today excluded, requires_input && !completed; same assignment rules as forUser, via the shared private `tasksOn()`), `activity` (own ActivityLog per local WITA day, 7 days, no logged_in/out) and `attendance` (EmployeePresence days & late this month, null without employee). Only the phone home requests it; keep it out of the desktop page load. Date filters on `work_date` use whereDate (SQLite tests store a time part).

## UP Kendari has its own dashboard
User (2026-12-24): "di akunnya mereka ada dashboard tersendiri berdasarkan data data tersebut". An account of the Tim CBM PDM of UP Kendari (whoever holds up_kendari.jadwal.view / formulir.view; since 2026-12-29 not the Project Koordinator, Admin Project or pegawai_up) opens up-kendari/dashboard (App\Services\UpKendari\UpKendariDashboard: jadwal rencana vs realisasi and the measurements), not the module sections. Same rule: real data only.
