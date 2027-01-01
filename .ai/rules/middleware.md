---
paths:
  - 'app/Http/Middleware/**'
---

# Middleware

## Per-unit switch: operators' Pengusahaan Operasi input (units.operator_pengusahaan)
Whether a unit's operators/project leader fill the Pengusahaan Operasi inputs is a per-unit setting in Master Unit (section "Hak Akses Unit", units.operator_pengusahaan, default true; the containerized units start false). Enforced twice: AccessControl::resolvePermissionNames drops operasi.pengusahaan.input when none of the user's units allows it (menus disappear), and middleware EnsureOperatorPengusahaanUnit (web) refuses operasi.pengusahaan.* for the unit_id asked (or the default first visible active unit) when that unit is off — only for users without operasi.pengusahaan.view/.write (TL & Staf) or .input_all (Koordinator Operasi, 2026-12-29), who are unaffected. Per-role grants stay in Role & Akses. Future per-unit access switches belong in that Master Unit section with the same two-layer enforcement.

## Audit barcode (StampDocumentAuditQr): the Logsheet Operator only
User (2026-12-31): only `operator.logsheet.pdf` carries the corner audit barcode; no other PDF is stamped or recorded (before: every PDF except SLA). The middleware can only stamp a response with string content: never return a report PDF with `response()->file()`. `report-pdf.show` carries a signed `from` (the report's own URL) so the snapshot names the right report.

## ExportPdfLayout: `?layout=1` on a PDF route
Any GET with `layout=1` runs the action under `PdfViewRecorder` and answers the printed page as JSON (html, styles, orientation, filename) for the Excel. The action is untouched, so its 403/404 and filters apply. It must stay after StampDocumentAuditQr in the web group. Recordings can nest (the recorder keeps the outer one in a static); inside this class `App::` is a facade, so never call protected facade method names such as `App::resolved()`. `Pdf::loadHTML` pages are recorded too (view `reports.recorded-html`).

## ShowPdfWaitingPage: a PDF opened in a tab first shows shimmering sheets
User (2026-12-23): "jangan tampilkan halaman kosong tanpa sebab, terutama saat download pdf atau preview pdf". Global middleware (outside the web group, no session): a GET with `Sec-Fetch-Dest: document` on a path ending in `/pdf` or `/…-pdf`, without `download=1`, answers `reports/pdf-loading`, which reloads the same address with `_muat=<token>`; that parameter is taken off again from query and QUERY_STRING (raw, so signed links stay valid). Iframes, `fetch`, downloads and browsers without Sec-Fetch go straight on. A new PDF route gets this by ending in `/pdf` or `-pdf`. The sheets and styles are shared with `reports/pdf-waiting` through `reports/partials/pdf-waiting-{styles,sheets}`.

## EnsureReportPeriodIsOpen: on every route of a report that is submitted
Route middleware (not in the web group). See http-controllers.md, "The report of a month is locked until 10 days before its submission". It merges the newest open month into a request without one, so a controller default of `now()` is only reached when this month is open.
