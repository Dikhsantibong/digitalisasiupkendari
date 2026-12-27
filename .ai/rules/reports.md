---
paths:
  - 'app/Services/Reports/**'
  - 'resources/views/reports/partials/pengusahaan-cover*'
  - 'app/Http/Controllers/Concerns/EmbedsReportLogo.php'
---

# Reports

## Laporan multi-orientasi: satu section per butir Daftar Isi
Laporan K3 Pembangkit & Operasi Pembangkit: body = satu div per butir Daftar Isi (`.k3-section`/`.op-section`, id `sec-*`), tambah `.k3-landscape`/`.op-landscape` untuk halaman landscape. PDF via `OrientationPdfMerger::renderSections(styles, body, sectionClass, landscapeClass, footer, unnumberedPages: 1)` — mengelompokkan section berurutan per orientasi, merge jadi 1 PDF, sampul tanpa nomor, dan mengisi teks `<a href="#sec-x">…</a>` di Daftar Isi dengan halaman nyata (suffix di luar link, mis. "4.a"). Aturan K3: formulir (k3/formulir) portrait, tabel lain landscape. Butir tanpa data = partial no-data (garis merah), bukan baris "Belum ada data" di tabel. Ubah layout → naikkan BODY_VERSION controller.

## Laporan Pembangkit signers & workflow come from ReportWorkflowService
Signers of the 5 Laporan Project (operasi, har, k3, logistik, pdm) are resolved ONLY by ReportSignatories::holder(unit, EmployeePosition) via employees.singleton_key — never LIKE on position, never hardcoded names. Keputusan user (2026-12-16) — chain = ReportModule::pengesahanSigners(): sequence 0 Koordinator divisi "Disusun Oleh" (signed by the submission itself, never acts; no Staf/Office), 1 Project Leader "Disetujui Oleh" (action `verify`, button "Setujui"), 2 Team Leader sesuai modul "Mengetahui" (`approve`, "Ketahui"), 3 Manager UL "Mengetahui" (`ratify`, "Ketahui", last → FINAL). Printed Lembar Pengesahan (signature-block, 4 signers, 2×2, no colspan): top left PL · top right Koordinator, bottom left TL · bottom right Manager UL. reportSigners() = [] (no Office/PIC PDM); the in-report block `ttd-laporan` = PL (left) + Koordinator (right) taken from the chain, marks only when FINAL. Texts per report: ReportModule::statusLabel() / actionLabels() (sent as workflow.action_labels; ApprovalInbox queue `action_button`). Workflows diajukan before 2026-12-16 have no step 0: they keep their frozen chain and wording (ReportWorkflowService::isEarlierChain) — never migrate them. Blades print signature_blocks (tables id="ttd-pengesahan"/"ttd-laporan", no nested tables) and controllers refresh them in saved HTML with withCurrentSignatures(). Status/transitions/audit live in report_workflows(+_steps, _logs); store/regenerate must call ensureReportEditable(). Signing is authorised by employees.user_id == step employee. A containerized unit's step 2 is the TL Operasi of its UL (user, 2026-12-23), for the K3 reports the TL K3 of its UL (user, 2026-12-25), see `ReportSignatories::approver()`.

## Jadwal pages are signed PL left · Koordinator right (2026-12-16)
Every jadwal PDF (har/k3/logistik/operasi/pdm jadwal views, reports/jadwal-kegiatan-pdf via `signatureDivision`, har lembar menu jadwal) ends with `@include('reports.partials.jadwal-signatures', ['unit' => $unit ?? null, 'division' => …])`: Project Leader "Disetujui Oleh" left, Koordinator divisi "Disusun Oleh" right, names from holder(), dotted line when empty. A new jadwal PDF view must include it (JadwalSignaturesTest scans the folders). PdM jadwal sheets keep their own signer pickers (PdmJadwalSigners): harian disetujui = Project Leader; patrol-check & 5S5R PDFs no longer print the TL "Mengetahui" column.

## Penanda tangan lintas unit (report_signer_delegations)
Who signs a Laporan Pembangkit is resolved ONLY by ReportSignatories::holder(unit, jabatan). A Super Admin setting (Administrasi → Penanda Tangan Laporan, admin.report-signers.*, ReportSignerDelegation) can delegate a unit's jabatan to the holder of the same jabatan at another unit (one level, no chains), e.g. TL Pemeliharaan PLTD Poasia also signs PLTD Poasia Containerized. Use holder() (delegation-aware) for signers; ownHolder() only for "the unit's own employee". SignerDelegations::save may grant the signer's unit-scoped roles at the delegated unit (stored in granted_assignment_ids) and remove() revokes only those. Workflow steps freeze the employee at ajukan, so a change applies to reports diajukan afterwards.

## Laporan Pengusahaan go through the same workflow (no Koordinator)
Unchanged by the 2026-12-16 Laporan Project chain. `ReportModule` also has `operasi-pengusahaan`, `har-pengusahaan`, `k3-pengusahaan` (`isPengusahaan()`, `base()`): diajukan by the divisi's Staf (`*.pengusahaan.write`), Team Leader menyetujui, Manager UL mengesahkan — no Koordinator, no Project Leader / Office signers (`reportSigners()` = []). Signers carry an explicit `sequence` (TL = 2, Manager = 3), so after ajukan the status is `awaitingStep(first sequence)` = VERIFIKASI, shown as "Diajukan — Menunggu Persetujuan Team Leader" via `ReportModule::statusLabel()` — always use that, never `$status->label()`, when showing a workflow status. Document / PDF links: `ReportModule::documentUrl()` / `pdfUrl()`. Nobody acts on the first acting step (sequence ≥ 1) of a report they submitted themselves.

## Signers are printed by name, never by jabatan
Keputusan user (2026-11-09): every signer in Laporan Project & Pengusahaan (and the formulir/jadwal inside them) prints the person's name from Data Pegawai. Resolve holders with ReportSignatories::holder() (not LIKE on position); a saved form with an employee id shows the employee's CURRENT name (ReportSignatories::nameFor), a typed name (e.g. Plh.) is kept unless it is a jabatan text (isJabatanText). No holder → empty name (dotted line), never "Manager UL"/"Project Leader"/a fixed person. PdM jadwal signers go through Services\Pdm\PdmJadwalSigners::apply(); Operasi Pengusahaan "Dibuat Oleh" = the Staf who submitted. Names like "Project Leader — PLTD Poasia" are placeholder employees from EmployeeSeeder: fix them in Data Pegawai, not in code.

## Resume Bulanan: one payload for page, PDF and Excel
Keputusan user (2026-11-09): every module has a Resume Bulanan (/laporan/resume/{operasi|pemeliharaan|k3|logistik|pdm}, ModuleResumeController) built ONLY by App\Services\Reports\ModuleResume from the Dashboard services (real data). The payload (kpis with delta/trend/assessment, insights "Ringkasan Arah Data", charts, sections) feeds the page, the PDF (reports/resume-pdf.blade.php, A4 LANDSCAPE) and the Excel (resources/js/lib/resume-excel.ts, landscape). Keputusan user (2026-11-12): the resume is CHART-FIRST and 3D — every chart is a PNG drawn by App\Services\Reports\Chart3d (columns grouped/stacked with a 3D line, 3D lines with threshold, pie for "Komposisi …", donut for status, gauges, horizontal bars; heatmap → 3D columns) via ModuleResume::image(); the same image is shown on the page, in the PDF and embedded in the Excel main sheet (2 per row); tables are only an appendix (PDF: last pages, Excel: sheet "Data Tabel", page: <details>). Keep charts complete: every model the data suits plus "Akumulasi" (running-total) charts and kumulatif table columns. A new chart type = a Chart3d method + a case in ModuleResume::image(); do not change Chart3d::pie()/bars() output (the Laporan Operasi Resume Statistik uses them). Access = ModuleResume::allows (any laporan view of the module) + unit scope.

## One approval inbox for every approver
Keputusan user (2026-11-09): Team Leader, Koordinator and Project Leader input AND approve. Their inbox comes only from App\Services\Reports\ApprovalInbox (queue = open workflow step of the user's employee; requests = operators' AttendanceRequest MenungguPersetujuan for operator.absensi.write holders, never their own; history; acknowledgements = in-report "Mengetahui" steps). Shown by the Persetujuan page (approvals.index), the dashboard props approvals + inputTodo, the Manager UL home, and auth.approvals (sidebar count; null = approves nothing). UI = components/laporan/approval-inbox.tsx; actions post to the EXISTING report-workflow.* and operator.pengajuan.* routes — never add a second approve path. Accounts that approve nothing must keep their screens unchanged.

## Super Admin Persetujuan = read-only monitor
User (2026-12-11): the Super Admin opens `approvals.index` too, but ApprovalController branches to `monitor()` → page `admin/persetujuan/index`, data ONLY from `App\Services\Reports\SuperAdminApprovals` (pending: laporan workflow incl. Laporan UL with the open step + signer, AttendanceRequest MenungguPersetujuan, logsheet unit-days not yet TL-reviewed, OperatorMutasi diserahkan & not diterima — scoped by `Unit::visibleTo`; history per month from report_workflow_logs / ul_report_logs, attendance_requests.decided_at, operator_logsheet_reviews, operator_mutasis.diterima_at; filters month/year/type/unit_id). The user chose "lihat & pantau saja": the Super Admin never approves / rejects (no signer employee; ReportWorkflowService::actionableStep stays employee-bound) — rows only link to the deciding page. `ApprovalInbox::applies()` stays false for Super Admin (dashboard unchanged); `auth.approvals` for Super Admin = `SuperAdminApprovals::pendingCount()` (sidebar "Persetujuan (n)", mobile home card, menu `sa-persetujuan`).

## SLA per divisi: criteria in SlaCatalog, scored only by SlaReport
Keputusan user (2026-11-17): every divisi has an SLA menu (/sla/{operasi|pemeliharaan|logistik|pdm|k3|project-leader}, SlaController, sidebar item "SLA" after Laporan) in the contract's SLA sheet format (KDD056.PJ/612/UPKD/2026). Criteria text, jenis, target and data sources live ONLY in App\Services\Reports\SlaCatalog (sources: InputCatalog key, `report:<ReportModule>`, `group:<group>` / `group:*`, optional count mode); App\Services\Reports\SlaReport scores them (bobot = jenis 1 → 2, jenis 2 → 1; % < 100 = Denda; denda = bobot/10 × 9% × tagihan; no source or future month = not scored). One payload for the page (pages/laporan/sla.tsx), PDF (reports/sla-pdf.blade.php, landscape) and Excel (lib/sla-excel.ts). Access = SlaReport::allows (laporan view of every module of the divisi) + unit scope. The user will revise the criteria/sources — change the catalog, not the scoring.

## Laporan SLA gabungan: cover + every divisi + rekap in one file
Keputusan user (2026-11-17): Super Admin's SLA output is ONE file — cover (user's design, drawn by App\Services\Reports\SlaCover on public/images/sla/cover-bg.png: logos, title, Nama Pembangkit / Periode Pelaporan / Tahun) then every SlaCatalog divisi in catalogue order and the Rekapitulasi. PDF = sla.combined.pdf (cover portrait + reports/sla-pdf.blade.php landscape with $slas list + recap, merged with setasign\Fpdi\Fpdi); Excel = lib/sla-excel.ts downloadSlaCombinedWorkbook from sla.combined.data (sheet Sampul + SLA). Access = SlaReport::allowsCombined (every divisi). reports/sla-pdf.blade.php always takes a list ($slas) — the per-divisi PDF passes one.

## SLA is Super Admin only for now (SlaReport::SUPER_ADMIN_ONLY)
Keputusan user (2026-11-17): the SLA menu, pages, PDF/Excel and the Laporan SLA gabungan are open to the Super Admin only for now. The switch is SlaReport::SUPER_ADMIN_ONLY (checked in SlaReport::allows, so allowsCombined follows) plus `isSuperAdmin &&` on the five sidebar SLA items in app-sidebar.tsx. To open it per divisi again: set the constant to false, drop the isSuperAdmin guard in the sidebar, and update SlaReportTest::test_only_the_super_admin_opens_the_sla_for_now. Do not open it without the user's decision.

## Laporan UL: built only by UlReport from ModuleResume::aggregate
Keputusan user (2026-11-18): the Admin UL has a Laporan UL (/laporan-ul, LaporanUlController) — Laporan Pengusahaan Pembangkit (operasi, pemeliharaan, k3), Laporan Logistik, Laporan K3 Lingkungan — built ONLY by App\Services\Reports\UlReport from every active unit of the service unit, via ModuleResume::aggregate($module, $units, …) (the dashboard builders over several units; never re-derive figures). One payload feeds the page (pages/laporan/ul/show.tsx, deferred), the PDF (reports/ul-pdf.blade.php, landscape), the Excel (lib/ul-excel.ts) and the PPT bulanan (lib/ul-ppt.ts, pptxgenjs, from laporan-ul.ppt-data). Access = permission laporan_ul.view (Admin UL + Super Admin; not Manager UL) + ServiceUnit::visibleTo. "Laporan Administrasi Keuangan" is a disabled placeholder until the user provides its menu. A new report kind = an entry in UlReport::KINDS.

## Laporan Pengusahaan Pembangkit (UL): dibuat TL Operasi, disahkan Manager UL
Keputusan user (2026-11-18): the Laporan UL "pengusahaan" chain is only TL Operasi (caption "Membuat", printed "Dibuat Oleh") → Manager UL (Mengesahkan); TL Pemeliharaan & TL K3 are NOT in it and the Admin UL (who still prepares & submits) is not printed — UlReportWorkflow::CHAINS['pengusahaan'] + TL_MAKES, UlReportDocumentBuilder::signatures/validation. Logistik (TL Pemeliharaan) and K3L (TL K3) keep Admin UL "Dibuat Oleh" + TL "Menyetujui" + Manager UL. Change the chain only in UlReportWorkflow::CHAINS / TL_MAKES.

## TL structure per unit: Terpisah / TL Ophar / Containerized
Keputusan user (2026-11-18): units.tl_structure (App\Enums\UnitTlStructure). Terpisah only PLTD-POASIA, PLTD-WUAWUA, PLTD-BAUBAU, PLTD-KOLAKA (TL Operasi + TL Pemeliharaan + TL K3); Ophar = every other unit (EmployeePosition::TeamLeaderOphar / role tl_ophar = union of tl_operasi + tl_pemeliharaan permissions, holds Operasi AND Pemeliharaan incl. Logistik & PdM; TL K3 stays); Containerized (name contains "containerized") = no TL. APPROVAL steps (report workflow, logsheet review) use `ReportSignatories::approver()`: the TL Operasi of the UL's Terpisah unit takes the TL step (user, 2026-12-23), except the K3 reports, where that unit's TL K3 does (user, 2026-12-25); without such a unit the Project Leader. Names on other forms keep `holder()` (Project Leader). Never look up a TL by position text: ask ReportSignatories::holder(unit, TeamLeaderOperasi|Pemeliharaan|K3) and print ReportSignatories::positionLabel(); both map through effectivePosition() (UnitTlStructure::holderPosition), which also reads the column when the unit was loaded without it. Keep ReportModule/UlReportWorkflow asking the classic TL jabatan. DB default 'terpisah' (factories/tests behave as before); real units set by migration 2026_11_18_155423 (TL Operasi employee+account → TL Ophar keeping e-mail, TL Pemeliharaan + containerized TL deactivated not deleted, unsigned steps moved). New units: UnitRequest suggests the structure from the name; UnitAccountProvisioner (create_accounts checkbox) makes Akun Unit, Project Leader, TL by structure, Koordinator/Office/PIC with employees; initial password "password" for now (user 2026-11-19, UnitAccountProvisioner::INITIAL_PASSWORD), list flashed as provisioned_accounts. Seeders (Organization/Employee/DemoAccount/DummyMasterAlignment) follow the structure.

## Reports print the TL Ophar as "TL Operasi B" (text only)
User 2026-12-20: every report (PDF, Excel, on-screen document, report workflow panel, QR verification page) names the TL Ophar "TL Operasi B". The role label, `EmployeePosition::TeamLeaderOphar->value`, employees.position, singleton keys and workflow steps stay "Team Leader Ophar" — never rename those.
- New print points: `ReportSignatories::positionLabel()`, `$position->reportLabel()`, or `EmployeePosition::reportText($saved)` for a jabatan read from a record (`reportTexts()` for arrays/grids). Never compare or look up with those results; use `effectivePosition()` / `->value`.
- `App\Support\ReportPdf` (bound to `dompdf.wrapper`) replaces the text in every PDF, `DefersReportDocument` in the on-screen documents; both cover documents saved earlier, so saved data is not rewritten.
- App screens that are not a report (Master, Role & Akses, Persetujuan inbox, Monitoring) keep the real jabatan.

## Laporan per bidang are per UL (UlReportScope)
Decided by the user on 2026-12-04. Laporan Operasi, Laporan Pemeliharaan and Laporan K3 & KAM (the `*.laporan.pengusahaan.*` documents) are filed per UL, not per unit.

**One table for the whole UL.** Every active unit of the UL is combined into one table with no per-unit grouping: the induk unit's machines first, then the next unit's. The report prints the UL name ("UL PLTD Poasia" → "PLTD Poasia").

**Filed on the induk unit.** The document, workflow and signers live on the UL's induk unit (its first active unit by id).
- Controllers resolve the induk unit through `Concerns\ResolvesUlReport` (`ulTarget`, `ulIndukForUnit`).
- `service_unit_id` selects the UL. An old `unit_id` opens that unit's UL.
- A unit outside any UL keeps its own report.

**Build inside `UlReportScope::run($induk, fn)`.** Always build these documents inside `run()`.
- During the build, a global scope on input models widens `unit_id = induk` to every unit of the UL. Machines, feeders, aux sources, fuel tanks and kWh meters are ordered unit by unit.
- Signer, account, document and workflow models are never widened (`UlReportScope::UNSCOPED`).
- The scope is inactive everywhere else, so menus and inputs stay per unit.

**Records kept once per unit and month go through `UlReportScope::first($query)`, never `->first()`.** This covers readings, OperasiRekap, K3 forms with items and similar records. Inside `run()` it combines the units' records:
- Keyed arrays are merged.
- Lists and relations are appended.
- Amounts are added, except keys in `NOT_SUMMED`.
- Text is taken from the first unit that has it.

**Do not write to the database while building.** Writes inside `run()` would be widened too.

**Landing pages filter by UL.** The Laporan pages of Operasi, HAR and K3 filter by "Unit Layanan (UL)" through `components/laporan/ul-laporan-filters.tsx`. The Laporan Project and the Resume stay per unit: pick the unit with `ProjectUnitSelect` inside the Project card.

**Bump `BODY_VERSION` when you change what is combined.**
- UlReportScope re-adds its global scope (and the Unit rename listener) on every run(): Laravel drops global scopes when models are re-booted (between tests, long-lived workers), so never cache "registered" in a static flag. Keyed arrays merge induk-first (mergeKeyed); lists are concatenated.

## Report PDFs: never hand dompdf/libxml multi-MB inline images
User (2026-12-08): a saved report with 3 base64 photos (16 MB HTML) printed ONE BLANK PAGE in production (newer libxml refuses the document; local libxml 2.9.14 does not). `OrientationPdfMerger::renderSections` therefore runs `externalizeLargeImages()` first (data:image ≥150k base64 chars → downscaled file in storage/app/pdf-tmp inside dompdf's chroot, deleted in finally) and parses with LIBXML_PARSEHUGE. A cached report PDF must be checked before caching (Operasi: pages ≥ op-section count, `LaporanDocumentController::pdfPageCount`), and bump the cache key version when a bad PDF may already be cached.
Root cause found (2026-12-08): production PCRE has NO JIT, so pcre.backtrack_limit (1M) applies — `src=(["'])[^"']*logo/…` over a multi-MB `src="data:…"` returns null. Never write `(string) preg_replace*(…)` on report HTML: use `App\Support\SafeRegex::replace/replaceCallback` (keeps the subject + logs on failure), make `[^"']*` scans skip data URIs (`(?!data:)`), and test big-HTML regexes with `ini_set('pcre.jit', '0')` (see tests/Feature/Reports/LargeReportHtmlTest.php).

## Report PDFs render in the background (BackgroundReportPdf)
User (2026-12-09): big units hit nginx "504 Gateway Time-out" on the PDF preview (dompdf 30–60 s+). Every report `pdf()` (Operasi/Har/K3/Logistik/Pdm documents, Operasi/Har/K3 pengusahaan, Laporan UL) builds its HTML in the request (~1 s) and hands the dompdf part as a closure to `App\Services\Reports\BackgroundReportPdf::respond()`: it serves a stored PDF, or returns the `reports.pdf-waiting` page and renders after the response via `defer()` (no queue worker on production). Rules:
- Key parts must include EVERYTHING printed (template/BODY_VERSION, CSS, body, `attachmentsSignature()`); strip per-request temp paths from the body.
- Never run slow work (dompdf, attachment merge) before `respond()`; keep it inside the closure. Temp files the closure needs are removed by the `$cleanup` closure passed to `respond()`.
- Code that depends on `UlReportScope` must re-enter it inside the closure (it runs after the request scope is gone).
- Throw from the closure when the output is wrong: nothing is stored and the waiting page shows "Coba lagi".
- Tests run inline (`REPORT_PDF_BACKGROUND=false` in phpunit.xml: renders every time, stores nothing). To test background mode: `config(['reports.pdf_background' => true, 'cache.stores.file' => ['driver' => 'array']])`, `Storage::fake('local')`, `withoutDefer()`.

## Report sections render one by one: cached by content, in parallel (SectionPdfRenderer)
User (2026-12-09): the background render still took minutes. `OrientationPdfMerger::renderSections` renders every top-level section as its own dompdf document via `SectionPdfRenderer::renderMany()`: parts are kept in storage/app/private/report-pdf-parts under sha1(VERSION, orientation, CSS, HTML with the pdf-tmp/<random>/ folder stripped, tracked ids) and misses run in `php artisan reports:render-pdf-parts` workers (Process::pool, config reports.pdf_workers, PHP CLI from reports.pdf_php_binary or PhpExecutableFinder — PHP_BINARY is FPM under the web server). A failed worker is only logged: its parts render in-process. Rules:
- Bump `SectionPdfRenderer::VERSION` whenever rendering options change (it invalidates every kept part).
- Keep `isFontSubsettingEnabled` on for parts — without it every section embeds the full DejaVu font (25 MB PDFs).
- Do not embed big transparent PNGs in report kop/headers: dompdf decodes alpha PNGs pixel by pixel per document (`EmbedsReportLogo::printLogo` keeps a 600 px copy).
- Tests run with REPORT_PDF_WORKERS=1 and REPORT_PDF_PART_CACHE=false (phpunit.xml); SectionPdfRendererTest sets its own cache dir and uses Process::fake() for the parallel path.

## The background render runs in a detached CLI process (reports:render-pdf)
User (2026-12-09): on production the status stayed "rendering" forever — PHP-FPM time/memory limits killed the `defer()` render. `BackgroundReportPdf::start()` now serializes the job (SerializableClosure, signed with APP_KEY) to storage/app/pdf-tmp/jobs and starts `nohup php artisan reports:render-pdf FILE &` (config reports.pdf_detached); `defer()` is only the fallback when the process does not claim the job within 12 s. Rules:
- Render and cleanup closures passed to `respond()` MUST be `static fn` capturing only serializable values (ids, strings, arrays) — never `$this`, models with closures, or requests. Temp files go through `respond()`'s `$cleanup` argument (runs after the render, or at once when nothing renders), not a separate `defer()`.
- The render beats `report-pdf-rendering:{key}` on every finished section (`SectionPdfRenderer::$progress`); no beat for 180 s = dead → idle once (page restarts it), failed from the 2nd attempt. `pdf_retry` clears the attempts.
- Tests run with REPORT_PDF_DETACHED=false (phpunit.xml).

## Uploaded photos go into PDFs through App\Support\PdfPhoto
User (2026-12-09): photos (up to 1600 px) were embedded at full size, making PDFs heavy and slow. Use `PdfPhoto::dataUri($path)` (public disk) for every eviden/Patrol/5S5R photo in a PDF view: a copy of at most 800 px is kept in `config('reports.pdf_photo_cache')` keyed by path+size+mtime and reused; small photos are embedded unchanged. Never base64 the original file for a PDF again.

## DRAFT watermark until FINAL (user, 2026-12-11)
Every Laporan Project (Operasi/Har/K3/Logistik/Pdm document) and Laporan per divisi (Operasi/Har/K3 pengusahaan) PDF passes `draftWatermark: $this->isReportDraft(module, unit, month, year)` to `BackgroundReportPdf::respond()`; respond then adds a key part (draft and final PDFs are cached apart) and wraps the render with `DraftWatermarkPdf::stamp()` (FPDI, ExtGState alpha, rotated "DRAFT" on every page incl. attachments). Draft = workflow status is not `ReportStatus::Final` (`ReportWorkflowService::isFinal`). A new report `pdf()` must pass the same argument. The document read view shows it via `data-report-draft` (document-editor.tsx) + CSS in app.css. Tests count `(DRAFT) Tj` by reading streams via their /Length (binary streams may end in \r).

## The month's IK is part of each Laporan Project (2026-12-11)
User (2026-12-11): BaseInstruksiKerjaController::monthDocs/monthPdfView = IK with tanggal in the month, or no tanggal and created_at in the month (same rule as the SLA "Dok. IK" realisasi in OperasiReportTables). Har/Logistik/PdM DocumentBuilder add it as the last 'input' part (key `instruksi-kerja`, portrait, only when there are IK); PdM adds it in build() only — embeddableParts (Laporan Pemeliharaan pengusahaan) keeps every IK as before, never both. Operasi: OperasiReportTables::lampiran adds `sec-lampiran-ik` (lampiran-section `portrait`), listed in the VI. Lampiran TOC and PDF_LAMPIRAN_IDS. K3 already attaches its period's Dokumen IK (K3ReportBuilder::dokumenIk).

## Faster report PDFs (2026-12-21): what must stay
- `SectionStyles` gives each section only the CSS rules that can match it; `SectionPdfRenderer::VERSION` = 3, up to 8 workers. A rule whose selector depends on something outside its section will not print.
- `App\Support\PrintLogo` flattens kop logos onto white (covers keep transparency): alpha PNGs are what made dompdf slow.
- `MergedReportPdf` writes identical streams of several sources once.
- The waiting page polls the signed `report-pdf.status` link and opens `report-pdf.show` (`ReportPdfFileController`). Never poll the report URL itself: it rebuilds the whole report (~1 s) each time.
- `BackgroundReportPdf::processEnvironment()` hands the system's variables + a writable TEMP to the render process: under `php artisan serve` on Windows they are lost, and the render then fails ("Path must not be empty", MySQL 2002).

## K3 reports of a containerized unit: TL K3 of the UL signs (2026-12-25)
User (2026-12-25): Laporan Project K3 and Laporan Pengusahaan K3 are signed by the TL K3 & Keamanan, never the TL Operasi. For a unit without a TL, `ReportSignatories::approver()` takes the TL K3 of the UL's Terpisah unit; if that unit has none registered, submission reports the missing jabatan (no fallback to the TL Operasi).
- The TL K3's unit access is NOT widened (user, 2026-12-20). A signer may only READ the report of the unit and month they must sign, and its attachments: `InteractsWithReportWorkflow::signsRequestedReport()`. Store, regenerate and attachment changes still need unit access.
- Migration 2026_12_24_162510 moved only unsigned K3 TL steps of containerized units; signed steps stay as they were.

## Sampul Laporan Operasi, Pemeliharaan & K3: one corporate cover, no photo (user, 2026-12-28)
`reports/partials/pengusahaan-cover` + `-cover-styles` (needs `$bleed` = minus the report's @page margins) with the artwork `public/images/laporan/sampul.svg`, inlined by `EmbedsReportLogo`. Only its look was asked to change: keep every text and logo.
- dompdf: absolute boxes in mm, no gradient, flex or opacity. TinyMCE's default CSS pads table cells: keep the `.pc-cover .pc-header td` weight.
- No @page bleed on screen: `.mce-content-body .pc-cover` (partial), `buildReadViewCss` (document-sections.ts) and `pageStyles` (report-layout-workbook.ts) reset it. Change them together.
- Documents saved with the photo cover get this one through `withCurrentCover()` when shown and printed. Never rewrite them, never delete `background/bg-login.jpeg` (login page), and do not raise BODY_VERSION for a look: it drops edited text.
