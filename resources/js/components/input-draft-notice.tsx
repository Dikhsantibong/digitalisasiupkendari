import { FileClock, RotateCcw } from 'lucide-react';
import type { ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import type { InputDraft } from '@/hooks/use-input-draft';

const timeFormat = new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
});

/**
 * Tells the user their unsaved input is kept as a draft on this device
 * ({@see useInputDraft}) and offers "Buang Draft". Renders nothing while the
 * page matches the saved data.
 */
export function InputDraftNotice({
    draft,
    className = '',
    children,
}: {
    draft: InputDraft;
    className?: string;
    /** Extra buttons after "Buang Draft", e.g. Simpan on a long page. */
    children?: ReactNode;
}) {
    if (!draft.isDirty) {
        return null;
    }

    return (
        <div
            role="status"
            className={`flex flex-wrap items-center gap-x-3 gap-y-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200 ${className}`}
        >
            <FileClock className="size-4 shrink-0" />
            <span className="min-w-0 flex-1">
                {draft.restoredAt !== null ? (
                    <>
                        <strong>Draft dipulihkan</strong> (terakhir diubah{' '}
                        {timeFormat.format(draft.restoredAt)}). Tekan{' '}
                        <strong>Simpan</strong> agar data tersimpan.
                    </>
                ) : (
                    <>
                        <strong>Draft</strong>: perubahan belum disimpan, tetap
                        tersimpan di perangkat ini walau halaman ditutup. Tekan{' '}
                        <strong>Simpan</strong> agar data tersimpan.
                    </>
                )}
            </span>
            <Button
                type="button"
                variant="outline"
                size="sm"
                className="h-7 gap-1.5 bg-background text-xs"
                onClick={draft.discard}
            >
                <RotateCcw className="size-3.5" />
                Buang Draft
            </Button>
            {children}
        </div>
    );
}
