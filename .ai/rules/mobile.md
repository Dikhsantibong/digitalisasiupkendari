---
paths:
  - 'resources/js/layouts/mobile/**'
---

# Mobile

## Menu lapangan: izin per halaman + registry mobile modular
Setiap halaman input Operasi (14) & HAR input/formulir (27) punya izin sendiri `operasi.lapangan.{key}` / `har.lapangan.{key}` (PermissionName::operasiLapangan()/harLapangan(), grup Role & Akses "Operasi/Pemeliharaan — Input Lapangan"); controller cek via trait `Concerns\AuthorizesFieldInput::allowsFieldInput($user, izinModul, izinHalaman)` — TL tetap lewat izin modul. Menu HP didaftarkan di `layouts/mobile/menus/{umum,operasi,pemeliharaan}.ts` (group, permission, coveredBy); sidebar desktop membangun grup dari FIELD_MENUS. Halaman yang diisi lapangan WAJIB punya cabang `useCompactLayout()` tanpa tabel, pakai komponen `components/mobile/*` (MobileRowEditor, MobileRecordList, MobileGridForm, DayStrip, ChoiceChips, StickyActionBar); OperasiGrid otomatis jadi form per-tanggal di HP. Desktop tidak boleh berubah: semua tampilan HP di balik `compact`.

## Phone menus follow the two accesses (Akses 1 vs Akses 2)
Phone shells are listed in layouts/mobile/modules.ts.
- The `k3-pengusahaan` shell (roles tl_k3, staf_k3) builds its menus from PENGUSAHAAN_MENUS (menus/k3-pengusahaan.ts), so a registered K3 Pengusahaan page appears on the phone automatically, gated by `k3.pengusahaan.view`.
- The operator shell includes LAPORAN_PROJECT_MENUS (menus/laporan-project.ts), gated by `{m}.laporan.view`, so only the Project Leader (Akses 1) sees them.
- Never add a Pengusahaan menu to an Akses 1 shell, or a Laporan Project menu to the Pengusahaan shell.
- Pengusahaan K3 sheets use components/pengusahaan/k3-sheet.tsx (desktop table plus phone MobileRowEditor) and k3-cells.tsx (CellSelect, CellDate stored as DD/MM/YYYY, K3_OPTIONS).

## PdM & Logistik phone shells
koordinator_logistik (koordinator/office logistik) has a phone shell from menus/logistik.ts, and koordinator_pdm (koordinator/pic pdm) has one from menus/pdm.ts. Groups are log-* and pdm-*, gated by {m}.input.view / {m}.laporan.view. pdm/(jadwal|input) and logistik/(jadwal|input) are in TABLE_CARD_PAGES, so row tables become cards automatically. Day grids get their own compact branch instead:
- every Logistik grid sheet (LogistikJadwalSheetPage, 8 layouts) renders components/logistik/jadwal-sheet-mobile.tsx (date strip + code chips; jadwal sheets are view-first, input sheets open for input);
- the 4 PdM jadwal pages and pdm/input/realisasi-prediktif use MobileTimelineForm.
Desktop output must stay unchanged; phone views sit behind useCompactLayout. A new PdM/Logistik page must be added to these menus.

## Operasi phone shells (Akses 1 & Akses 2)
koordinator_operasi → shell `operasi-project` (menus/operasi-project.ts: Jadwal op-jadwal, Input op-input from OPERASI_MENUS coveredBy operasi.input.view + Instruksi Kerja, Laporan). tl_operasi & staf_operasi → shell `operasi-pengusahaan` (menus/operasi-pengusahaan.ts, built from PENGUSAHAAN_MENUS module operasi + Laporan). Manager UL has NO phone shell (full app, read-only). `operasi/(jadwal|input)` and `pengusahaan/operasi` are in TABLE_CARD_PAGES. Operasi jadwal grids have their own compact branch: monthly → MobileTimelineForm/MobileDayValuesForm (monthTimelineDays, fieldsOf for per-row fields), yearly months → YEAR_MONTH_DAYS, yearly M1–M4 weeks → YEAR_WEEK_DAYS + weekKeyOf (`{month}-{week}` keys). Commissioning Test Mesin → cards with status ChoiceChips.

## Phone home design (all shells)
One MobileHome in mobile-module-layout.tsx serves every shell. Order: compact blue header → search (h-11) → horizontal chip strip (only this scrolls sideways, scrollbar hidden, next chip peeks) → sections in light cards, 4-col grid. Since 2026-12-22 the user wants "Akses Cepat" back on Beranda (see "Phone footer, Beranda & Semua Menu" below) — computed by `quickMenusOf()`, still no `quick` list in MobileModule and no usage tracking. Jadwal groups carry `home: 'Jadwal'` in MOBILE_MENU_GROUPS (heading/chip on the home); `label` stays the full name for the top bar & desktop sidebar. Tile labels must not break mid-word at 360px (max-[370px] tweaks); verify 360/390/430 after changing tiles.

## Project Leader & Manager UL on the phone
Keputusan user (2026-11-19): project_leader_operasi has its own shell `project-leader` (first in MOBILE_MODULES; removed from the operator shell's roles) built with uniqueMenus() from PROJECT_LEADER_LAPORAN_MENUS (group pl-laporan: Laporan hub + SLA gabungan), UMUM, the project menus of all five modules, the operator Operasi menus and PEMELIHARAAN_MENUS, minus MODULE_LAPORAN_PAGES (one Laporan page, like its desktop sidebar); `fullGroupLabels: true` makes the home use the longer group name (never several bare "Jadwal"). FIELD_MENUS skips this shell so the desktop sidebar is unchanged. The Manager UL stays in PortalLayout; pages/portal/manager.tsx has a phone branch (useIsMobile): compact 3-col counters, tabs Sahkan/Status/Riwayat/Resume, status per unit as cards — desktop markup untouched.

## Project Leader shell wraps every page (allPages)
User (2026-11-26): MobileModule `allPages: true` (project-leader only) keeps any page of the account in the phone shell, not only its menus; title = last breadcrumb (AppLayout passes breadcrumbs to useMobileModuleCandidate), back = previous breadcrumb, and `backTo` sends /{operasi,har,k3,logistik,pdm}/laporan back to the Laporan hub (laporan/index) with the current query. Other shells keep menu-only matching.

## Super Admin phone shell (review)
User (2026-12-11): `super-admin` is the first MobileModule (roles ['super_admin'], allPages, fullGroupLabels, menus from `layouts/mobile/menus/super-admin.ts`, `featured` = the large "Mulai Review" cards on MobileHome). It reuses the other modules' menus under `sa-*` keys (groups `sa-review`, `sa-laporan`, `sa-k3u-*`) and is excluded from FIELD_MENUS like project-leader — never let it change the desktop sidebar. Input pages drop their filters on a phone, so inside this shell `ReviewPeriodBar` (components/mobile/review-period-bar.tsx; `isReviewPeriodPage()` = INPUT_PAGE except operator/*) sits under the top bar and rewrites only `unit_id` / `month` / `year` (unit change drops machine_id/day/…); units come from the shared prop `reviewUnits` (HandleInertiaRequests, Super Admin only, null otherwise).

## UP Kendari phone shell
Keputusan user (2026-12-21): role pegawai_up and the four roles of the Project & CBM PDM team (`UP_KENDARI_ROLES`, 2026-12-28; also used by the sidebar) get shell `up-kendari` (layouts/mobile/modules.ts) with only NON_SHIFT_ATTENDANCE_MENUS; add new UP Kendari menus there when they arrive. On desktop the sidebar's Operator group is labelled "Absensi" for `UP_KENDARI_ROLES` only (presentation).

## Phone home header panel: pattern, animated mascot, search inside
User (2026-12-22, from the user's mock-up & assets): the Beranda header is brand blue (`HEADER_BLUE` #1d63b8) with the user's pattern `public/images/mobile/header-pattern.webp` (batik clouds, circuit, towers; 820 px, ~83 KB) behind a left-to-right blue fade (keeps name & search readable), the PLN worker `components/mobile/hero-mascot.tsx` bottom-right — the source frames cut both arms at the left/right edges and the body at the bottom, so it sits flush right (`-right-px`), 8px below the bottom (`-bottom-2`, the float never shows the cut) and its left edge fades (mask-image, with -webkit- for Safari 15) (still frame `mascot-still.webp` ~14 KB first, the animated `mascot.webp` 30 frames ~270 KB swapped in on requestIdleCallback/setTimeout; `motion-safe:animate-hero-float` in app.css; reduce-motion = still), logo plate + bell/menu (frosted `ON_HERO_BUTTON`) on top, "Halo, {first name} 👋", role · date (text-sky-100), and the search INSIDE the panel (mr-[84px] so it clears the mascot; SearchBox sets text-foreground — the header's white would hide the typed text). The old overlapping sticky search is gone on Beranda (Semua Menu keeps a sticky search). Re-export assets small (PIL, webp); never ship the 5 MB originals. Menu tiles, sections, chips stay as they were.

## Phone footer, Beranda & Semua Menu (user, 2026-12-22)
Every phone shell has a footer (`layouts/mobile/bottom-nav.tsx`, from the user's mock-up): floating white bar, rounded ends, active tab blue (#1584c6) with a short line under it, Semua Menu = raised blue round button in the middle. Tabs: Beranda · Aktivitas (`/riwayat`, own activity log; Super Admin → Log Aktivitas User) · Semua Menu · Persetujuan (whoever has `auth.approvals` ≠ null or is Super Admin; red number = auth.approvals) — else Absen (number 1 while an absen is owed) · Profil (`/settings/profile`). No Notifikasi tab (the bell stays in the header) and no Laporan tab. Red numbers only for what needs action.
- The footer shows only on the shell home and the tab pages (`activeTabOf`); pages opened from a menu keep the back arrow and their own bottom bars (Tambah/Simpan) — never show both. Tab pages have no back arrow.
- Beranda and Semua Menu are two views of the home (`/dashboard?tampil=menu[&seksi=group]`), switched on the client with `router.push` (no server request); MenuView = top bar + sticky search & chips + sections.
- Beranda (dense): blue header + overlapping search → banners (absen, logsheet, mutasi, koordinator schedule) → `components/mobile/beranda-summary.tsx` (figure strip: tugas hari ini x/y, terlewat 7 hari, hadir bulan ini; then Tugas Jadwal Hari Ini; own activity 7-day bars; Tugas terlewat list) → Akses Cepat (shift inputs logsheet/start-stop/mutasi/opname first, then `operasi`/`*-input` groups, max 8) → Umum (the rest of `umum`) → "Semua menu" row. No Persetujuan card (the footer tab carries it). Super Admin keeps "Mulai Review" instead of the summary/Akses Cepat.
- The summary is the dashboard's `Inertia::optional('beranda')` (App\Services\Dashboard\MobileHomeSummary), fetched by `router.reload({ only: ['beranda'] })` when Beranda mounts; desktop never loads it.

## Beranda entrance animation (user, 2026-12-22)
Phone Beranda only: Akses Cepat / Umum icons pop in one after another (`MenuGrid popFrom` → `MenuTile popOrder`, `motion-safe:animate-tile-pop` + label `animate-tile-fade`, delay `popDelay`, capped at 12), the "Aktivitas input Anda" bars grow from the baseline (`animate-bar-grow`, origin-bottom, staggered, plus `transition-[height]` for reloads) and the task progress bar fills (`animate-bar-grow-x`). Keyframes live in app.css `@theme`; transform/opacity only and always behind `motion-safe:`. Don't add the tile pop to search results or Semua Menu (the whole Semua Menu screen pops up instead, see "Screen-to-screen motion").

## Phone Jadwal pages are trimmed centrally in app.css via main[data-shell-page]
User 2026-12-22. The shell `<main>` carries `data-shell-page={component}`; app.css hides, only for `*='/jadwal/'` pages: the h1 + sibling badge/description, an ArrowLeft back button next to the h1, FileSpreadsheet (Excel) buttons, a Printer (Cetak) button whose toolbar also has a Download (PDF) button (PdM's Printer "Cetak / PDF" stays), and the kop grid with img[src$='/logo/mkp.jpg'] (+ its single-child wrapper). Never nest :has() in these selectors — one invalid selector drops the whole rule. Buttons inside [role=dialog] (EntryScreen) are excluded. Page-specific extras (recap tables, click-cell hints, KPI tiles, text-only kop, P0–P5/patrol legends) are hidden in the page with `cn(..., compact && 'hidden')` or a `<span data-mobile-hidden hidden />` marker inside filter bars. CoordinatorScheduleBanner is one tappable line in shell pages; the Beranda passes `full`. Menus sharing a component resolve by exact href (BA Pelumas/Feeder/MFO titles).

## Super Admin phone: ReviewPeriodBar also on operator/* pages (unit only when date-based)
On a phone, operator pages (Logsheet, Mutasi, Opname, Start Stop, Absensi, Resume, Pengajuan) hide their Unit filter (useSimplifiedMobileInput), and their controllers fall back to the first unit by name (PLTD Bau-Bau). So the super-admin shell renders `<ReviewPeriodBar periodWhenMonthly />` when `isReviewUnitPage(component)` is true, i.e. INPUT_PAGE && operator/*. In that mode it shows Unit only, unless the page's `filters` carry month/year. It is skipped when `filters.unit_id` is absent (logsheet-template). Changing the unit drops the UNIT_SCOPED_KEYS: engine_id, lembar, day, form, employee_id. Keep `isReviewPeriodPage` (Unit · Bulan · Tahun) for the non-operator input/jadwal/formulir pages.

## Screen-to-screen motion (user, 2026-12-23: "animasi pop up dan smooth")
Phone shell only. `lib/shell-motion.ts` `SHELL_MOTION.{open,close,page,back,tab}` is passed to Inertia's `viewTransition` (footer tabs, goToHomeView, menu tiles, back arrow); it sets `html[data-shell-motion]` while the transition runs and the keyframes sit at the end of app.css under that attribute, so desktop is never touched.
- The old screen fades out first (~110 ms) and the new one pops in right behind it: a plain cross-fade showed both texts at once. Transform/opacity only; the footer (`data-shell-nav`) has its own view-transition-name and stays put.
- Without View Transitions (older browser, phone back button) the home views use `motion-safe:animate-shell-in` (fill `backwards`: a lasting transform would break the sticky search bar). Reduced motion skips the transition.
- Beranda's `router.reload({ only: ['beranda'] })` must keep `preserveUrl: true`: its late answer otherwise puts /dashboard back and throws the user out of Semua Menu.
- Pictures on a home view must be paintable at once: `PlnLogo` (components/pln-logo.tsx, inlined 10 KB copy) instead of `/logo/sidebar-logo.png` on app screens, `keepImage()` (lib/keep-image.ts) + `decoding="sync"` for the header pattern & mascot. Documents, PDF and Excel keep the full PNG.

## Lists rise in, controls answer the touch (user, 2026-12-23: "easy in premium", "feel premium saat klik")
Phone only; end of app.css + `lib/press-feedback.ts`.
- `list-rise` goes on the card itself (not a wrapper: the stagger is `:nth-child`). MobileEntryCard, MobileRecordList, row-editor, compact-rows, day/timeline forms and MobileTableCards rows already have it; a page with hand-made phone cards adds the class. Nested ones don't play. compact-rows drops it while searching.
- It plays when a card is mounted: keep stable keys, or every keystroke replays it. Keep fill `backwards` and only a `0%` keyframe (cards may have their own opacity).
- `screen-rise` is MobileFormScreen's entrance.
- `installPressFeedback()` runs once in the shell: any button / link / tab / option sinks and springs back via the Web Animations API, without classes and without touching clicks. Opt out with `data-no-press`. Don't add new `active:scale-*`.
- All of it is off with reduced motion.
