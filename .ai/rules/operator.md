---
paths:
  - 'resources/js/pages/operator/**'
---

# Operator

## Operator pages live in one folder per page
Like har/input and k3/input, every Operator page is resources/js/pages/operator/{slug}/index.tsx (absensi, logsheet, mutasi, presensi), rendered as Inertia::render('operator/{slug}/index'). A new Operator page gets its own folder. Update the controller render name, the phone menu `component` in layouts/mobile/menus/umum.ts and the tests' ->component() together; ensure_pages_exist makes the tests fail if the file is missing.

## Absen location goes through useGeolocation
The presensi page reads the location with resources/js/hooks/use-geolocation.ts and shows GeoPermissionHelp (components/operator/geo-permission-help.tsx) when it fails. The hook asks on open, re-asks on permission 'change', focus and visibilitychange, and retries timeouts. getCurrentPosition never re-shows a prompt for a blocked ("denied") site permission; GeoPermissionHelp renders the browser's own <geolocation> element (Chrome 144+, created imperatively, feature-detected with 'HTMLGeolocationElement' in window) whose tap re-opens the prompt, and its 'location' event feeds geo.accept. The user rejected a written how-to (2026-12-04): keep it to a button. A dismissed prompt / phone GPS off re-asks on the next pointerdown. Don't add a second watchPosition in the page.

## Review logsheet: Salin ke Excel (user, 2026-12-11)
Review mode toolbar has "Salin ke Excel": copies every `table[data-logsheet-copy]` via `lib/copy-table-excel.ts` (`copyTablesToClipboard`: text/html with colspan/rowspan + inline fills/borders, plus TSV; execCommand fallback). New logsheet tables that should be copied need the `data-logsheet-copy` attribute; mark cells/elements to leave out with `data-copy-skip`. Don't replace Export Excel with it — both stay.

## Lists with truncated text in phone banners: `grid-cols-1` + `min-w-0`
User 2026-12-20: the logsheet reminder (components/operator/logsheet-alert-banner.tsx) made the phone page scroll sideways. A `grid` without an explicit phone column gets an `auto` track that grows with `truncate`d (nowrap) text. Always start from `grid-cols-1` (= minmax(0,1fr)) and put `min-w-0` on the items; check `document.documentElement.scrollWidth <= innerWidth` at 360 px.

## Lembar Mutasi on the phone: neutral shift switch on the running shift (user, 2026-12-22)
The shift picker on phone AND desktop is the shared `ShiftSwitch` (neutral segmented `radiogroup`: bg-muted, selected = bg-background shadow — never the old amber/orange/indigo tones; user, 2026-12-22). Phone (compact) only: one plain card with Tanggal, the switch and only the notes that matter (carried_from, locked); desktop keeps its filter bar, status pill and info card. The server sends `current_slot` {tanggal, shift} (= `MutasiController::currentSlot()`, WITA, before 08:00 = yesterday's malam; `resolveSlot` defaults to it); the running shift is labelled "Sekarang" and, when another sheet is open, a "Kembali ke shift sekarang" link returns to it. Mesin rows are a divided list (no card in a card), labels fit one line ("Level BBM (cm)"), Level pelumas / Status mesin / Regu chips use `ChoiceChips columns` (one row).

## Desktop: month table → Detail, for every account (user, 2026-12-23)
Logsheet, Opname BBM/Pelumas/kWh and Lembar Mutasi open on a month table on desktop, whoever opens them ("siapapun yang akses"), so nobody steps through dates to review.
- The page component is a thin wrapper: `!compact && month_list` → `components/operator/{logsheet,opname,mutasi}-month-list.tsx`, else the sheet as before. Shared parts (filter, table, rows, Aksi column, `SheetNav`) are in `components/operator/month-list.tsx`.
- `SheetNav` ("Daftar {bulan}" + sebelumnya/berikutnya) sits above every desktop sheet; leaving a sheet with unsaved input asks first.
- A phone ignores `month_list`: don't change its views from here. Links to one sheet must carry its date (`log_date` / `tanggal`), or desktop lands on the table.
- Keep the tables within 1119 px (1440 screen with sidebar): the Catatan column of Opname only shows when a note exists; the Aksi column is sticky.

## Jadwal Shift: no day strip on the phone; Ubah Kehadiran dialog (user, 2026-12-24)
- The phone Jadwal Shift shows one date row (‹ Kamis, 24 Desember 2026 ›, tap = the phone's calendar). Never bring back the horizontal strip of day tiles ("jangan gunakan panel itu"), nor the shared DayStrip, whose centre tap opens the same strip.
- The chosen day lives in `AbsensiPage` (`phoneDay`), above the keyed sheet, so a save keeps it; a date in another month goes through `?day=`.
- Right-click on a desktop cell only opens "Ubah Status Kehadiran"; painting is left button only (`e.button === 0`).
- Master data ends Sore at "24:00", which a time field and `date_format:H:i` refuse: prefill "00:00". Server errors of the dialog are shown inside it.
