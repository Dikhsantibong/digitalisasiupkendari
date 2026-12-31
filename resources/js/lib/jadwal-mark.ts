/**
 * The one mark of every schedule sheet (user, 2026-12-31: "icons-nya konsisten,
 * jangan campur antara angka dan ceklist", then "jangan pakai icons bulat,
 * kosongkan saja jika datanya tidak ada"). A sheet with a RENCANA and a
 * REALISASI row ticks both; where one cell holds both, a day that is only
 * planned stays empty and is told by its colour.
 */
export const DONE_MARK = '✓';

/** Belongs in the hint of a sheet that uses `useDragCells`. */
export const DRAG_HINT =
    'Tekan lalu geser untuk mengisi beberapa sel sekaligus.';

/** A Patrol Check sheet has one cell per date: empty → N (normal) → T (tidak normal) → empty. */
export const PATROL_NEXT: Record<string, string> = { '': 'N', N: 'T', T: '' };

/** The colours of such a cell. */
export const patrolTone = (code: string) =>
    code === 'N'
        ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
        : code === 'T'
          ? 'bg-rose-200 text-rose-800 dark:bg-rose-950 dark:text-rose-300'
          : 'hover:bg-muted';
