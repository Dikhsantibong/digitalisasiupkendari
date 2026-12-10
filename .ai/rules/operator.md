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
