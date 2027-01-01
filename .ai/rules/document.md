---
paths:
  - 'resources/js/components/document/**'
---

# Document

## Report documents on phones: scaled A4 page
DocumentEditor passes `fitPage` to RichTextEditor: on screens narrower than an A4 page (794px) the TinyMCE body is laid out at 794px and scaled with CSS zoom to the editor width (wider jadwal tables scroll inside the editor); desktop is untouched. TinyMCE `mobile` config hides the floating table toolbar. Pratinjau PDF on phones (useIsMobile) shows "Buka Pratinjau PDF / Unduh PDF" instead of the iframe (Android Chrome cannot render PDF inline). Applies to every module's laporan document & pengusahaan page — fix layout issues here, not per page.

## Report documents load in two steps (deferred body, lazy editors)
The laporan document & pengusahaan controllers (Operasi/Har/K3/Logistik/Pdm) return document_number, content, content_styles, letterhead and grid through `DefersReportDocument::deferredDocument()` — one Inertia deferred group `document`, the body built once. DocumentEditor shows a skeleton until those props exist. Text mode opens as `DocumentReadView` (plain iframe); TinyMCE (`rich-text-editor`, ~1.2 MB) and x-data-spreadsheet are `React.lazy` chunks loaded only on "Edit Teks" / Excel. The TinyMCE editor is uncontrolled (`contentRef`): read the HTML with `currentHtml()` on save and on leaving the editor. Save posts with `preserveState` + `only: [workflow, has_saved, format, can_write]` so the document is not rebuilt. Tests: assert those props via `$page->loadDeferredProps('document', ...)`; collect props by reference in a `function () use (&$x)` closure, never inside an arrow fn (captures by value).

## Read view needs its own screen fixes for print-only report CSS
The document page opens in DocumentReadView (a plain iframe, NOT TinyMCE), so rules scoped to `.mce-content-body` (cover bleed fixes etc.) do not apply there. Covers (.op-cover, .har-cover, .k3-cover, .pc-cover) are drawn for dompdf with negative page-bleed margins and a fixed 210mm width: the read view re-centres them as a whole A4 page in its own CSS — add any new cover class there too. contentStyles may contain literal <style>…</style> tags (e.g. k3 pengusahaan-styles): strip them before injecting into the iframe's <style>, or the early "</style>" drops every later rule.

## Report Excel is a multi-sheet book built from the document HTML
DocumentEditor's Excel mode and "Unduh Excel" use lib/report-book.ts: the report HTML (same as the PDF) is split into one sheet per top-level `*-section` (cover `*-cover` = "Sampul"), named from the Daftar Isi anchor (`<a href="#section-id">`) or the kop title, shortened to 31 chars. The grid is a book: `{...sheet1, sheets: DocumentGrid[]}`; cells may carry `noborder`. Unsaved / html-format documents build the book client-side; a saved grid is used as is (old single grids still work). Server: DocumentGridBuilder::gridToHtml prints `sheets` one per page. New report sections must keep a `<prefix>-section` class and an id listed in the Daftar Isi so they get their own, well-named sheet.

## Read view scroll: build once, let content-visibility skip off-screen sheets
User (2026-12-08, "tidak berat saat di scroll"): DocumentReadView keeps a sheet mounted once built when the browser supports `content-visibility` (wrapper gets `content-visibility: auto; contain-intrinsic-size: auto <h>px`), builds the remaining sheets one per idle callback, and only falls back to mount/unmount virtualization on browsers without it. Images get `decoding=async` + `loading=lazy`. No `backdrop-blur` on the sticky toolbar (repaints every scroll frame). Keep these when changing the read view.

## Document page opens on the PDF preview (user, 2026-12-08; one component since 2026-12-21)
There is ONE `DocumentEditor` (no skeleton page, no LoadedDocumentEditor): the approval panel and the PDF iframe mount at once; Teks, Excel and Unduh Excel stay disabled with an inline "Menyiapkan mode Teks & Excel…" until the deferred `document` group is there (`loaded`). `editedHtml === null` means "as sent". Simpan stays hidden in pdf mode, so a saved grid is never overwritten by opening the page. Never put an empty or whole-page loading state back (user: "pastikan tidak ada halaman kosong").

## Approval ladder: one component, components/approval-steps.tsx
User (2026-12-21): the jenjang must be readable at a glance: horizontal stepper from lg, vertical below; number / check / cross, jabatan, nama, status + time, catatan. User (2027-01-01): the same ladder shows where a report is and who signs next on the Persetujuan pages too. `ApprovalSteps` (panel) and `ApprovalProcess` (rows, collapsed below lg) live in components/approval-steps.tsx and are used by report-workflow-panel, `ReportQueue` and admin/persetujuan: change it there, never per page.

## Laporan Project: approvers review the PDF only (2026-12-22)
User (2026-12-22): `ReportWorkflowService::present()` sends `review_only` = the user's employee holds pengesahan steps of a non-pengusahaan, non-earlier-chain workflow and none of them is sequence 0 (the Koordinator / penyusun). DocumentEditor then hides the mode toggle and opens Pratinjau PDF only (UI-level; endpoints keep their own checks). The Laporan Project pages (`pages/{operasi,har,k3,logistik,pdm}/laporan/document.tsx`) pass `allowGrid={false}`: no Excel edit mode there (Unduh Excel stays). User (2026-12-22): the non-project Laporan Pengusahaan pages (`pages/{operasi,har,k3}/laporan/pengusahaan.tsx`) pass `allowGrid={false}` too — only Pratinjau PDF + Edit Teks, Unduh Excel stays; their descriptions no longer mention "spreadsheet".
