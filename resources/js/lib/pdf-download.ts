/**
 * Downloads a PDF without leaving the page: the server makes the file on the
 * spot, so `components/pdf-download-overlay.tsx` shows shimmering sheets until
 * it is there (user, 2026-12-23). A plain link gave no sign at all.
 */
export type PdfDownload = { startedAt: number } | null;

let current: PdfDownload = null;
let controller: AbortController | null = null;
const listeners = new Set<() => void>();

function set(next: PdfDownload) {
    current = next;
    listeners.forEach((listener) => listener());
}

export function subscribePdfDownload(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

export const pdfDownloadState = (): PdfDownload => current;

export function cancelPdfDownload() {
    controller?.abort();
}

/** The name the server gives the file (`filename*` first, for names outside ASCII). */
function fileNameOf(response: Response): string {
    const header = response.headers.get('Content-Disposition') ?? '';
    const encoded = header.match(/filename\*=(?:utf-8|UTF-8)''([^;]+)/);

    if (encoded) {
        return decodeURIComponent(encoded[1]);
    }

    return header.match(/filename="?([^";]+)"?/)?.[1] ?? 'dokumen.pdf';
}

export async function downloadPdf(url: string): Promise<void> {
    if (current) {
        return;
    }

    controller = new AbortController();
    set({ startedAt: Date.now() });

    try {
        const response = await fetch(url, {
            credentials: 'same-origin',
            signal: controller.signal,
        });
        const isPdf = response.headers
            .get('Content-Type')
            ?.startsWith('application/pdf');

        if (!response.ok || !isPdf) {
            // The login page, an error page or a report still being rendered: let the browser show it.
            window.location.assign(url);

            return;
        }

        const link = document.createElement('a');
        const file = URL.createObjectURL(await response.blob());
        link.href = file;
        link.download = fileNameOf(response);
        document.body.append(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(file), 60_000);
    } catch {
        if (!controller.signal.aborted) {
            window.location.assign(url);
        }
    } finally {
        set(null);
    }
}

/** True for a link of this app that downloads a PDF. */
function isPdfDownload(link: HTMLAnchorElement): boolean {
    const url = new URL(link.href, window.location.href);

    return (
        url.origin === window.location.origin &&
        /\/(?:[\w-]+-)?pdf$/.test(url.pathname) &&
        url.searchParams.get('download') === '1'
    );
}

/** Every "Unduh PDF" link goes through downloadPdf, without a change on its page. */
export function installPdfDownloadLinks(): () => void {
    const onClick = (event: MouseEvent) => {
        const link =
            event.target instanceof Element
                ? event.target.closest<HTMLAnchorElement>('a[href]')
                : null;

        if (
            !link ||
            event.defaultPrevented ||
            event.button !== 0 ||
            event.ctrlKey ||
            event.metaKey ||
            event.shiftKey ||
            !isPdfDownload(link)
        ) {
            return;
        }

        event.preventDefault();
        void downloadPdf(link.href);
    };

    document.addEventListener('click', onClick);

    return () => document.removeEventListener('click', onClick);
}
