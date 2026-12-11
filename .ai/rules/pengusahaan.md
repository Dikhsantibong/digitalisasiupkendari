---
paths:
  - 'resources/js/pages/pengusahaan/**'
---

# Pengusahaan

## Pengusahaan (Akses 2) pages live in pages/pengusahaan/{modul}/
Akses 2 — Pengusahaan pages go in resources/js/pages/pengusahaan/{k3|har|operasi}/{nama-halaman}/index.tsx, one folder per page. Controllers render 'pengusahaan/{modul}/{nama}/index'. Do NOT put them under pages/{modul}/pengusahaan/, which is Akses 1 territory. pages/pengusahaan/index.tsx is the shared hub. Route names stay {modul}.pengusahaan.{nama}.*. Pengusahaan input pages have no signature (tanda tangan/paraf) inputs or signature blocks.

## Tarik dari Input K3 (Pengusahaan K3)
User (2026-12-11): 12 Pengusahaan K3 sheets have a "Tarik dari Input K3" button (`components/pengusahaan/project-pull-button.tsx`). It partial-reloads the optional prop `project_pull` (`Inertia::optional`, built by `App\Services\K3\PengusahaanProjectPull::for(pageKey, unit, year, month)`), and the page drops `items`/`header` into its own state with its own `_key` hydration. Pulls are never saved by themselves, and the button asks before replacing dirty or saved sheets. The pull returns rows in the page's exact item shape (dates dd/mm/yyyy, the sheet's own option words, e.g. hydrant "Normal", APAR lower-case, ITK Y/N/NA). A new sheet with a project counterpart → add a key to `PengusahaanProjectPull::SOURCES` + the prop + the button, never change the sheet format. In the mobile filter card, place the button after the card, not inside `extra`.

## Pengusahaan K3 tables: padded cells, neutral chips
User (2026-12-11): table text must not touch the grid line. A bare `<input>`/`<textarea>`/`<select>` inside an `excel-sheet` cell gets `padding-inline: 0.5rem` from app.css (base layer), so do not add `px-0` to such fields. Summary chips in the filter card use the neutral style `rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground`, with icons in `text-muted-foreground`. Use `text-red-700 dark:text-red-400` only for problem counts. Avoid colourful tinted pills, gradients, and decorative shadows.
