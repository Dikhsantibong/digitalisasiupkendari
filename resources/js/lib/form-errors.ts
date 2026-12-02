import { toast } from 'sonner';

/**
 * Displays the first validation error returned by Inertia `onError` so
 * desktop and mobile save failures are never swallowed silently.
 */
export function showValidationErrors(
    errors: Record<string, string | string[] | undefined>,
    fallback = 'Gagal menyimpan data. Periksa kembali isian Anda.',
): void {
    const first = Object.values(errors)
        .flatMap((value) => (Array.isArray(value) ? value : [value]))
        .find(
            (value): value is string =>
                typeof value === 'string' && value.trim() !== '',
        );

    toast.error(first ?? fallback);
}
