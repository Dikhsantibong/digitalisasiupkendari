/**
 * Red asterisk behind the label or column heading of a required photo (user,
 * 2026-12-28). Drawn by CSS, so the exports and "Salin ke Excel" that read the
 * heading text stay as they were; it is not printed.
 */
export const REQUIRED_MARK =
    "after:ml-0.5 after:text-destructive after:content-['*'] print:after:content-none";

/** Empty upload box of a photo this row still needs. */
export const REQUIRED_BOX = 'border-destructive/70 text-destructive';

/**
 * Logistik & Gudang: a Patrol Checklist item with a Tidak Normal (T) day and an
 * Inspeksi 5S5R item that was done (D) need their foto eviden.
 */
export const needsEvidence = (
    layout: string,
    days: Record<string, string | null | undefined>,
): boolean => {
    const code =
        layout === 'patrol' ? 'T' : layout === 'checklist' ? 'D' : null;

    return code !== null && Object.values(days).includes(code);
};
