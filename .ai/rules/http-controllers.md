---
paths:
  - 'app/Services/Reports/**, app/Http/Controllers/LaporanUlController.php'
---

# Http Controllers

## Laporan UL is a document with its own approval chain (UlReportWorkflow)
Keputusan user (2026-11-18): each Laporan UL opens as a DocumentEditor document (pages/laporan/ul/document.tsx; body by UlReportDocumentBuilder + reports/ul-document/*, stored in ul_report_documents, BODY_VERSION) with approval Admin UL ajukan → one TL per bidang of the UL's induk unit (first active unit; ReportSignatories::holder, delegation-aware) in UlReportWorkflow::CHAINS → Manager UL sahkan → Final. It is SEPARATE from ReportWorkflowService/report_workflows (do not add UL kinds to ReportModule). The panel reuses report-workflow-panel via the optional workflow.action_urls; the Persetujuan inbox appends UlReportWorkflow::queue items carrying action_url/reject_url. TL/Manager UL open only the reports they approve (LaporanUlController::target isApprover); the hub stays laporan_ul.view only.

## Laporan UL Pengusahaan has no Lembar Pengesahan
User (2026-12-22): kind `pengusahaan` of the Laporan UL skips section III (Lembar Pengesahan): `body.blade.php` sets `$withPengesahan = kind !== 'pengusahaan'`, numbering continues from III. A document saved before is shown through `UlReportDocumentBuilder::savedBody()`, which strips `#sec-3` + its Daftar Isi row at display/PDF time only (stored HTML untouched; "Muat Ulang dari Data" renumbers cleanly). Logistik and K3L keep the page and `withCurrentSignatures()`. Use `savedBody()`, never `withCurrentSignatures()` directly, in LaporanUlController.

## Laporan UL: Operasi figures equal the Laporan Operasi non project
User (2026-12-28): the UL's BBM, pelumas and kWh must follow the opname like the Laporan Operasi. `ModuleResume::aggregate('operasi')` (its only caller is `UlReport`) reads the units inside `UlReportScope::withUlSheets()` and calls `OperasiDashboard::build(withOpname: true)`.
- `withUlSheets`: a TL files one sheet per UL on the induk unit, so `first()` of a unit also reads the induk's and its TL's sheet. Only for sheets keyed by mesin (`MACHINE_SHEETS`); never add Persediaan (keyed by jenis BBM, it would count twice).
- Persediaan BBM filed once for several units is read together (`filedTogether` + `runForTeamLeader`), else the opening stock misses the BBM of the other units.
- The Dashboard reads `withOpname` too since 2026-12-29 (user: "pastikan dashboard menarik data yang benar"), inside `withSheetsOf()` (several ULs) and with `checked`; see dashboard.md. The Resume Bulanan still shows what was typed: do not switch it on there without the user asking.
- New figures reach a saved document only through "Muat Ulang dari Data"; do not raise BODY_VERSION for it.

## Sampul Laporan UL
User (2026-12-28): the three Laporan UL use the shared `reports/partials/pengusahaan-cover` through `reports/ul-document/cover.blade.php`, with `rightLogo => false` (PLN Nusantara Power only). `savedBody()` swaps the former `k3-cover` for it at display/PDF time and keeps the title, UL, units and periode as saved. The `k3-cover` styles stay: the Laporan Project still uses them.

## Laporan UL: kop, logo, footer and indicator table
User (2027-01-02): the first kop line is `UlReportDocumentBuilder::KOP` ("PLN NUSANTARA POWER UP KENDARI"; never Jasa Pendukung Teknis, which stays on the Laporan Project), the left logo is 190 px wide at its own ratio (`.kop-logo-left` in `styles.blade.php`, sized there and not inline), and the PDF footer is `UlReportDocumentBuilder::footer($ul)` ("… - LAPORAN UNIT PEMBANGKIT PLTD POASIA"). The Indikator Utama table has no Perubahan / Penilaian column; the trend is only in Ringkasan Arah Data. Saved documents follow at display/PDF time through `savedBody()` and `savedGrid()`: use both, never the stored HTML or grid directly.

## The report of a month is locked until 10 days before its submission (ReportPeriodLock)
User (2027-01-02): everyone but the Super Admin opens the report of a month only from 10 days before its last date (WITA), so nobody submits January while December is due. `EnsureReportPeriodIsOpen` guards the routes: a page without a month gets the newest open month, a page with a locked month is redirected there with a toast, PDF and POST answer 403; `ReportWorkflowService::submit()` checks again. A new route that opens, prints, saves or submits a report belongs inside that middleware. Pages take their Bulan/Tahun options from `hooks/use-report-period-lock.ts` and show `<ReportPeriodNotice />`; the prop `reportPeriodLock` exists only behind the middleware, so shared filters (`UlFilters`) stay unlocked elsewhere (Keuangan). Input pages, Dashboard, Resume Bulanan, SLA and Monitoring of the running month stay open. Tests that open a report freeze the clock on or after the opening day, or ask for an older month.
