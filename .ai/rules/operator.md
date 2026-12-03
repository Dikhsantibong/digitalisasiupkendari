---
paths:
  - 'resources/js/pages/operator/**'
---

# Operator

## Operator pages live in one folder per page
Like har/input and k3/input, every Operator page is resources/js/pages/operator/{slug}/index.tsx (absensi, logsheet, mutasi, presensi), rendered as Inertia::render('operator/{slug}/index'). A new Operator page gets its own folder. Update the controller render name, the phone menu `component` in layouts/mobile/menus/umum.ts and the tests' ->component() together; ensure_pages_exist makes the tests fail if the file is missing.

## Absen location goes through useGeolocation
The presensi page reads the location with resources/js/hooks/use-geolocation.ts and shows GeoPermissionHelp (components/operator/geo-permission-help.tsx) when it fails. The hook asks on open, re-asks on permission 'change', focus and visibilitychange, and retries timeouts. Browsers never re-show a prompt for a blocked ("denied") site permission, so don't try to force one — show the steps and let the hook pick up the location once it is allowed. Don't add a second watchPosition in the page.
