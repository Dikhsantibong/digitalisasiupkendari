---
paths:
  - 'app/Services/Har/**'
---

# Har

## Modul PEMELIHARAAN (HAR) — seam WorkOrderSource & reuse fondasi Operasi
Akses WO/SR HANYA lewat interface `App\Services\Har\WorkOrderSource` (jangan query tabel work_orders/service_requests langsung dari controller/laporan). Default binding di AppServiceProvider = `ManualWorkOrderSource` (baca tabel lokal per unit+report_period). `WpcWorkOrderSource` = placeholder (throw) untuk integrasi DB WPC PLN nanti — swap binding saja, tanpa ubah controller/laporan. Kolom `source` (enum WorkOrderSource: manual|wpc) bedakan asal. Config WPC di `config/har.php` sengaja kosong; jangan hardcode IP 192.168.3.85.
Pakai ulang fondasi modul Operasi (JANGAN duplikasi): RBAC (PermissionName `har.*`, grup Pemeliharaan; TL Pemeliharaan penuh, Manager UL view), `work_modules` (seed `pemeliharaan`), `report_periods` (per unit+bulan+tahun), document template engine (`document_templates`/`DocumentTemplateService`/`DocumentGridBuilder`), report registry (pola `OperasiReport`+`ReportRegistry`), helper `App\Support\Indonesian`, dan komponen grid (`components/operasi/grid.tsx` + `useExcelPaste`). Master pemeliharaan (maintenance_types/cycles, wo_statuses, work_groups, sr_categories) = GLOBAL (tanpa unit_id); transaksi ber-unit pakai trait `BelongsToUnit`. Nomor dokumen ISO tetap per jenis sheet (editable, bukan auto-generate). Foto lampiran ke storage (path), bukan blob.

## Laporan Pemeliharaan embeds HAR formulir/input via pdfView parts
HarDocumentBuilder::sources() embeds every HAR jadwal lembar, formulir (Daily Meeting, Logbook Mutasi, LH-05) and input table (HarTabels, patrol-check per machine, 5S5R) from its controller's public pdfView() as ScopedHtmlFragment parts. The body uses `.har-section` (+ `.har-landscape`) and the PDF goes through OrientationPdfMerger::renderSections. A new HAR formulir/input must expose pdfView() and be added to sources(); bump DocumentController::BODY_VERSION on layout changes. In the embedded PDF views, avoid body-cell rowspan (dompdf breaks it across pages) and size wide tables in %, not px.

## Patrol Check Pemeliharaan: temuan per sel "T"
User (2026-12-16): the flow follows the Operasi patrol check. `har_lembar_rows.findings` = `{"<grid column>": {catatan, tindak_lanjut: ''|flm|cm, eviden}}`, kept only for cells still "T" (`PatrolCheckPemeliharaanLembar::sanitize`); only this lembar has `hasFindings()`. Photos: `finding_files[rowIndex][column]` → `har-lembar/{unit}/temuan/`; an `eviden` path is kept only if it was already this document's own temuan photo, and unused ones are deleted after the save. Tindak lanjut is required **on the client only** (cells newly set to T); the server stays permissive so a T saved before this, and older clients, still save. The PDF prints a TEMUAN TIDAK NORMAL table (`pdfFindings`, photos embedded). On phones the month's eviden block is only at the end of the form, not on the list page.

## Logbook Mutasi Harian: auto-fill (HarLogbookAutoFill)
User (2026-12-16): the day's Pemeliharaan inputs are pulled into `har_logbook_mutasis` rutin / non_rutin. A pulled row has `sumber` (stable source key, e.g. `patrol-check:{machine}`, `work-order:{id}`) and is rebuilt from its source on every sync; rows without `sumber` are hand-typed and never touched (the store keeps `sumber`, the page shows those rows as "Otomatis" read-only). A logbook is only created on a day with activity. Sync runs hourly (`har:sync-logbook-mutasi`: today and yesterday; `--date/--days/--unit` for a backfill) and on the logbook page GET (today and the opened date, never a future date). A new Pemeliharaan input source must be added to `HarLogbookAutoFill::entries()`.

## Patrol Check Pemeliharaan templates per unit (user 2026-12-21)
HAR templates live in `har_patrol_check_templates` (codes: containerized-default, pltd-poasia, pltd-wua-wua, pltd-langara) and are assigned per machine (`machines.har_patrol_check_template_id`). PLTD Langara uses its own copy of the Wua-Wua items (not the Wua-Wua row) so each can be edited apart. Assign a template in a migration only to the unit's machines on null / the default template, never to other units; a saved month keeps the template its rows match (`PatrolCheckPemeliharaanLembar::forMachine`), so don't rewrite saved rows unless the user asks.
