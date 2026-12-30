---
paths:
  - 'resources/js/**'
---

# Js

## Regenerate Wayfinder with --with-form
The Vite wayfinder plugin runs with `formVariants: true` (vite.config.ts), so pages use `Controller.action.form(...)`. If you regenerate from the CLI, you MUST pass `php artisan wayfinder:generate --with-form`; the plain command drops the `.form()` variant and breaks tsc across every page. Prefer letting the dev server/build regenerate; only use the CLI with the flag.

## Desktop pages follow design.md (flat, 6px radius, tokens)
Desktop pages: no gradients/blur/glow, no shadow on cards, radius `rounded-md` (not xl/2xl), colours from tokens (bg-card, border-border, text-foreground, primary) not hex, one accent (PLN blue / chart-1) — amber/emerald/red only for semantic status. Use `PageHeader`, `SummaryCard`, `StatusBadge`, `EmptyState`; filter areas use `bg-secondary`; text ≥ 12px. The phone shells (layouts/mobile, components/mobile, `compact` branches) intentionally keep the user-approved mobile style (rounded-xl tiles, pastel icons).

## Never show the word "Pengusahaan" to users
Keputusan user (2026-11-17): the Akses 2 (TL & Staf) menus, pages, reports, PDF/Excel and DB display texts carry the divisi name only — "Laporan Operasi", "Laporan Pemeliharaan", "Laporan K3 & KAM", "Operasi · kWh". The input menus carry the name of the report they fill ("Input Laporan Operasi", user 2026-12-30; see js-components.md). Akses 1 (Laporan Project) is named with "Project" ("Laporan Project Operasi"; in the sidebar Input/Formulir get " Laporan Project" via projectTitle() when the account also holds the divisi's Akses 2). Technical identifiers keep "pengusahaan" (routes, permissions *.pengusahaan.*, document type 'pengusahaan', class names) — never rename those. Migration 2026_11_17_103106 fixed stored permission names, role descriptions and saved documents.

## Connection notice: confirmed by real requests only
User (2026-11-26): components/connection-status.tsx (mounted once in app.tsx withApp, so every page incl. login, desktop & phone) never trusts navigator.onLine alone — on `offline` or Inertia `networkError` it fetches /up (no-store) twice 2.5 s apart and shows a notice only if both fail ("Tidak ada koneksi internet" when navigator.onLine is false, else "Tidak dapat terhubung ke server"); retries every 5 s and shows "Koneksi kembali tersambung" for 3 s. Keep /up (bootstrap/app.php health) reachable without auth.

## Browser support: Safari/iOS 15.4+, not just newest Chrome
User (2026-12-07): the app showed a blank black/white page on iOS Safari and non-Chrome browsers. vite.config.ts `build.target` is pinned to es2020/chrome100/edge100/firefox100/safari15/ios15 (Vite 8's default is Safari 16.4+) and `resources/js/lib/polyfills.ts` must stay the first import of app.tsx (adds at/findLast/toSorted/toReversed/toSpliced/with/Object.hasOwn when missing). Don't raise the target or drop the polyfill; if new code uses a newer built-in (e.g. Set methods, Promise.withResolvers, structuredClone-only paths), add it to polyfills.ts. Adding @vitejs/plugin-legacy needs user approval (dependency).

## Draft input otomatis (useInputDraft)
User (2026-12-16): unsaved input of Patrol Check & 5S5R (every division) and the Logsheet is kept as a draft on the device by `hooks/use-input-draft.ts` + `components/input-draft-notice.tsx`. Storage = IndexedDB `kit-sipp-drafts` (structured clone, so picked eviden File objects are kept too — never localStorage, which cannot hold photos), key `v1:{userId}:{page key incl. unit/period/mesin/entry}`, 14-day expiry. Pass `value` (current state incl. uploads), `pristine` (state built from the saved props, memoized, same shape with empty uploads), `onRestore` (set every state; `setDirty(value !== pristine)` so "Buang Draft" clears dirty), `enabled: can_write`, and the page's `dirty` flag; call `draft.clear()` in every save/auto-fill onSuccess. Wired in: PdM `form-input-page` (all PdM forms), K3 patrol, Operasi/HAR/K3 program-5s5r, Operasi patrol-check-mesin (monthly + `patrol-check-checklist-view` per entry), HAR patrol-check-parameter & `har/lembar-page` (all HAR lembar), Logistik `jadwal-sheet-page` (all logistik sheets), Operator Logsheet (grid + hour dialog; not in review/koreksi mode). Never write a draft to the server; the "Draft" status of a logsheet is a different thing (saved, not submitted).

## Loading: shimmer, never an empty screen (user, 2026-12-23)
- `Skeleton` (components/ui/skeleton.tsx) shimmers through `.shimmer` in app.css (one compositor layer; do not animate `background-position`, it made pages stall). A whole outline gets `shimmer-group` on its wrapper: one band instead of one per bar. Bars use `bg-primary/10`; `bg-muted` is invisible on the phone's background.
- `components/page-loading.tsx` (mounted once in AppLayout) covers the content area when a GET visit to another page takes over 250 ms. Saves, async/partial/prefetch visits and same-page `preserveState` filters never show it.
- Download a PDF with `downloadPdf(url)` from `lib/pdf-download.ts`; plain links with `download=1` go through it by themselves. Never `window.location.href = pdf` or `window.open('')`: use `/menyiapkan-dokumen` for a tab whose address comes later.
- `partials/boot-outline.blade.php` shows until `#app` has content; pure CSS, keep it free of scripts.

## Photos open in the one PhotoViewer, never in a new tab (user, 2026-12-24)
User: tapping a photo showed the app icon first, then a bare photo without a close button, and the phone's back button quit the app ("buatkan … bagaimana aplikasi premium memuat foto"). In the installed app `target="_blank"` is a new window. `components/photo-viewer.tsx` is mounted once in app.tsx; `lib/photo-viewer.ts` finds the photos, `lib/photo-gestures.ts` does pinch / double tap / wheel / swipe.
- A page needs no code and no dialog of its own. `<a target="_blank" href={url}><img src={url} /></a>` is recognised by itself; otherwise put `data-photo` on the `<img>` or link, or `data-photo={url}` on a button (`data-photo-title` = caption, else the img's alt). Never `data-photo={false}`: React prints "false"; use `|| undefined`. `FilePreviewThumb` already has it.
- Photos within two levels up (one field, one table row) are swiped through together.
- A link whose image is not the file it opens (QR of a TTD, a PDF tile) keeps its new tab.
- Back closes the photo: `lib/screen-history.ts` (shared with the camera) pushes an `{overPage: true}` history entry and stops its popstate before Inertia, which would otherwise rebuild the page and lose an unsaved form. The listener is added while the module loads (before createInertiaApp); keep it there. A new full screen over the page uses `openScreen(onClose)` / `closeScreen()` too.

## Photo fields offer Kamera or Galeri on a phone, from one PhotoPicker (user, 2026-12-24)
User: photos for a report must not fill the phone's memory. `components/photo-picker.tsx` is mounted once in app.tsx; `lib/photo-picker.ts` catches the tap on every `<input type="file">` that accepts JPG (phones & tablets only, a computer keeps its file window) and hands the photos to that same input as a normal `change`.
- A page needs no code: a plain `<input type="file" accept="image/*">` (add `multiple` for several shots, `application/pdf` when a PDF is fine) with its usual `onChange`. No `capture` attribute and no getUserMedia in a page; always write `accept`.
- The camera runs inside the app (`lib/camera.ts`, getUserMedia, HTTPS only): the photo exists only in memory, as a JPG under the 1.4 MB upload limit. `capture="environment"` is only the fallback when permission is refused, because the phone's own camera app may keep a copy.
- If a Permissions-Policy header is ever added, it must keep `camera=(self)`.

## Ask with lib/confirm-dialog, never window.confirm / alert / prompt
User (2026-12-26): the browser's own "site says:" box is not wanted anywhere. `lib/confirm-dialog.ts` + the one `<ConfirmDialog />` mounted in app.tsx answer with a promise: `confirmDelete(title, description?)`, `confirmDiscard()` (unsaved input), `confirmReset()`, `confirmLeaveDraft()`, `confirmAction({title, description, confirmLabel, destructive, opensTab})`, `promptText({title, label, value})` → string | null.
- ALWAYS `await` it: an un-awaited promise is truthy and would delete without an answer. A guard helper that asks (confirmLeave, mayLeave) is async too, and so are its callers.
- Title = the question with the object's name, button = the verb (Hapus, Kirim, Lanjutkan). A message without a question is `toast.error(...)`.
- `opensTab: true` when the yes opens a new tab (window.open), else the browser blocks it.
- On the phone Back = Batal through `lib/screen-history.ts`.
- Only `beforeunload` (closing or reloading the tab) stays the browser's own box; no page can replace it.

## Shared code never imports a page (else that page is a 500 on refresh)
`app.blade.php` preloads `resources/js/pages/{component}.tsx` with @vite, so every page needs its own entry in `public/build/manifest.json`. A page imported by a file outside `resources/js/pages` (components, layouts, lib) is merged into a shared chunk by the production build and loses that entry: clicking to it works, but opening or refreshing it gives a 500 "Unable to locate file in Vite manifest". `npm run dev` hides it. Put the shared part in `resources/js/components/**` and keep the page a thin wrapper with its `layout` (Rencana & Realisasi: `components/har/rencana-realisasi-page.tsx`, 2026-12-28). Guarded by tests/Feature/PageImportTest.php.
