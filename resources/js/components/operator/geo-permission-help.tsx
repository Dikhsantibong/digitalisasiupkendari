import { Loader2, LocateFixed } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { Button } from '@/components/ui/button';
import type { GeoError } from '@/hooks/use-geolocation';

/** Chrome 144+: the browser's own location button can show the prompt again after a block. */
const hasGeolocationElement =
    typeof window !== 'undefined' && 'HTMLGeolocationElement' in window;

type GeolocationElement = HTMLElement & {
    position?: GeolocationPosition | null;
    error?: GeolocationPositionError | null;
};

/**
 * Shown only while the absen location cannot be read (user, 2026-12-04: ask
 * for the permission again instead of a how-to). A blocked site permission
 * gets the browser's `<geolocation>` button, whose tap shows the browser's
 * permission prompt again; otherwise a button asks again via the Geolocation
 * API. Devices that already allow location never see this.
 */
export function GeoPermissionHelp({
    error,
    requesting,
    onRequest,
    onLocated,
}: {
    error: GeoError;
    requesting: boolean;
    onRequest: () => void;
    onLocated: (position: GeolocationPosition) => void;
}) {
    const retrying = error.kind === 'timeout' || error.kind === 'unavailable';
    const canRequest =
        error.kind !== 'unsupported' && error.kind !== 'insecure';
    const useBrowserButton = error.kind === 'denied' && hasGeolocationElement;

    return (
        <div className="space-y-2">
            <p className="text-rose-700 dark:text-rose-300">
                {error.message}
                {retrying && ' Mencoba lagi otomatis…'}
            </p>

            {error.kind === 'denied' && !hasGeolocationElement && (
                <p className="text-[12px] text-muted-foreground">
                    Browser ini belum bisa meminta ulang izin yang diblokir.
                    Perbarui Chrome, atau ketuk ikon gembok di alamat situs →
                    Lokasi → Izinkan.
                </p>
            )}

            {useBrowserButton ? (
                <BrowserLocationButton onLocated={onLocated} />
            ) : (
                canRequest && (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        className="h-8 gap-1.5 text-xs"
                        disabled={requesting}
                        onClick={onRequest}
                    >
                        {requesting ? (
                            <Loader2 className="size-3.5 animate-spin" />
                        ) : (
                            <LocateFixed className="size-3.5" />
                        )}
                        {requesting ? 'Meminta lokasi…' : 'Izinkan Lokasi'}
                    </Button>
                )
            )}
        </div>
    );
}

/**
 * The browser-rendered `<geolocation>` element, created imperatively (React
 * does not know the tag). Its tap opens the browser's permission prompt, also
 * after the site was blocked, and reports the position through `location`.
 */
function BrowserLocationButton({
    onLocated,
}: {
    onLocated: (position: GeolocationPosition) => void;
}) {
    const host = useRef<HTMLDivElement>(null);
    const latest = useRef(onLocated);

    useEffect(() => {
        latest.current = onLocated;
    }, [onLocated]);

    useEffect(() => {
        const container = host.current;

        if (!container) {
            return;
        }

        const element = document.createElement(
            'geolocation',
        ) as GeolocationElement;
        element.setAttribute('accuracymode', 'precise');
        // Button look; the browser requires opacity 1 and readable contrast.
        Object.assign(element.style, {
            padding: '8px 14px',
            border: '1px solid #0e7490',
            borderRadius: '8px',
            background: '#ecfeff',
            color: '#155e75',
            fontSize: '14px',
            fontWeight: '600',
        });
        const onLocation = () => {
            if (element.position) {
                latest.current(element.position);
            }
        };
        element.addEventListener('location', onLocation);
        container.appendChild(element);

        return () => {
            element.removeEventListener('location', onLocation);
            element.remove();
        };
    }, []);

    return <div ref={host} className="flex" />;
}
