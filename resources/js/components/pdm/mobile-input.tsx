import type { ReactNode } from 'react';
import { MobileDocumentFold } from '@/components/mobile/document-form';
import { useCompactLayout } from '@/hooks/use-mobile-module';

/**
 * Phone layout of the PdM input pages (user, 2026-12-11 — "tiru layout
 * operator, fokus pada penginputan"): on a phone the page opens straight on the
 * input. The kop, the Kembali / Excel / PDF / Simpan row, the info notes and
 * the unit / periode filters are left out (the top bar has the back arrow, the
 * bottom bar Simpan); the document's extra data (Catatan, No. Dokumen, Lokasi,
 * PIC …) folds into one closed panel. Desktop renders exactly as before.
 */

/** Renders its children on desktop only (kop, toolbar buttons, info notes). */
export function PdmDesktopOnly({ children }: { children: ReactNode }) {
    const compact = useCompactLayout();

    return compact ? null : <>{children}</>;
}

/**
 * The page's document data (Catatan, No. Dokumen, header fields): unchanged on
 * desktop; on a phone one folded panel at the end, opened when `filled`. The
 * same panel as the Berita Acara Operasi documents (components/mobile/document-form).
 */
export const PdmMobileFold = MobileDocumentFold;
