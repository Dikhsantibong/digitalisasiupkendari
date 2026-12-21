---
paths:
  - 'app/Services/Reports/**, app/Http/Controllers/LaporanUlController.php'
---

# Http Controllers

## Laporan UL is a document with its own approval chain (UlReportWorkflow)
Keputusan user (2026-11-18): each Laporan UL opens as a DocumentEditor document (pages/laporan/ul/document.tsx; body by UlReportDocumentBuilder + reports/ul-document/*, stored in ul_report_documents, BODY_VERSION) with approval Admin UL ajukan → one TL per bidang of the UL's induk unit (first active unit; ReportSignatories::holder, delegation-aware) in UlReportWorkflow::CHAINS → Manager UL sahkan → Final. It is SEPARATE from ReportWorkflowService/report_workflows (do not add UL kinds to ReportModule). The panel reuses report-workflow-panel via the optional workflow.action_urls; the Persetujuan inbox appends UlReportWorkflow::queue items carrying action_url/reject_url. TL/Manager UL open only the reports they approve (LaporanUlController::target isApprover); the hub stays laporan_ul.view only.

## Laporan UL Pengusahaan has no Lembar Pengesahan
User (2026-12-22): kind `pengusahaan` of the Laporan UL skips section III (Lembar Pengesahan): `body.blade.php` sets `$withPengesahan = kind !== 'pengusahaan'`, numbering continues from III. A document saved before is shown through `UlReportDocumentBuilder::savedBody()`, which strips `#sec-3` + its Daftar Isi row at display/PDF time only (stored HTML untouched; "Muat Ulang dari Data" renumbers cleanly). Logistik and K3L keep the page and `withCurrentSignatures()`. Use `savedBody()`, never `withCurrentSignatures()` directly, in LaporanUlController.
