import { useCallback, useEffect, useRef, useState } from 'react';
import { geolocationErrorMessage } from '@/lib/geo';

export type GeoPosition = {
    latitude: number;
    longitude: number;
    accuracy: number;
};

/**
 * Why the position is missing:
 * - `denied`: the site's location permission is blocked. The browser does not
 *   let a page show its prompt again; it must be allowed in the site settings.
 * - `blocked`: the browser reports a denial while the site permission is not
 *   blocked, so it is the phone (location off, or the browser app without
 *   location permission).
 * - `unavailable` / `timeout`: retried automatically.
 * - `insecure` / `unsupported`: geolocation cannot work on this page.
 */
export type GeoErrorKind =
    | 'denied'
    | 'blocked'
    | 'unavailable'
    | 'timeout'
    | 'insecure'
    | 'unsupported';

export type GeoError = { kind: GeoErrorKind; message: string };

const RETRY_MS = 4_000;

/**
 * Reads the device location for absen masuk/pulang and keeps trying (user,
 * 2026-12-04: no more dead "izin lokasi ditolak"):
 * - asks for permission as soon as the page opens, and again whenever the
 *   browser still allows a prompt (e.g. the prompt was only dismissed);
 * - follows the permission: once it is allowed in the site settings, or the
 *   user comes back to the tab, the location is read again without reloading;
 * - retries a timeout / unavailable fix, falling back to network accuracy.
 * `request()` must be called from a tap to show the browser prompt again.
 */
export function useGeolocation(enabled: boolean) {
    const supported =
        typeof navigator !== 'undefined' && 'geolocation' in navigator;
    const secure =
        typeof window === 'undefined' ||
        window.isSecureContext ||
        ['localhost', '127.0.0.1'].includes(window.location.hostname);

    const [position, setPosition] = useState<GeoPosition | null>(null);
    const [error, setError] = useState<GeoError | null>(
        !supported
            ? {
                  kind: 'unsupported',
                  message: 'Browser ini tidak mendukung lokasi.',
              }
            : !secure
              ? {
                    kind: 'insecure',
                    message:
                        'Lokasi hanya bisa dibaca lewat alamat aman (https). Buka aplikasi lewat alamat https.',
                }
              : null,
    );
    const [permission, setPermission] = useState<PermissionState | null>(null);
    const [requesting, setRequesting] = useState(false);
    const watchId = useRef<number | null>(null);
    const retryTimer = useRef<number | null>(null);
    const hasFix = useRef(false);
    const startRef = useRef<() => void>(() => undefined);

    const onPosition = useCallback((p: GeolocationPosition) => {
        hasFix.current = true;
        setError(null);
        setRequesting(false);
        setPosition({
            latitude: p.coords.latitude,
            longitude: p.coords.longitude,
            accuracy: p.coords.accuracy,
        });
    }, []);

    const stopWatch = useCallback(() => {
        if (watchId.current !== null) {
            navigator.geolocation.clearWatch(watchId.current);
            watchId.current = null;
        }

        if (retryTimer.current !== null) {
            window.clearTimeout(retryTimer.current);
            retryTimer.current = null;
        }
    }, []);

    const classify = useCallback(
        async (geoError: GeolocationPositionError): Promise<GeoError> => {
            if (geoError.code !== geoError.PERMISSION_DENIED) {
                return {
                    kind:
                        geoError.code === geoError.TIMEOUT
                            ? 'timeout'
                            : 'unavailable',
                    message: geolocationErrorMessage(geoError),
                };
            }

            const state = await queryPermission();
            setPermission(state);

            return state === 'denied' || state === null
                ? {
                      kind: 'denied',
                      message:
                          'Izin lokasi untuk situs ini masih diblokir. Izinkan lokasi, lalu lokasi akan terbaca otomatis.',
                  }
                : {
                      kind: 'blocked',
                      message:
                          'Lokasi HP belum bisa dibaca. Nyalakan Lokasi/GPS dan izinkan lokasi untuk aplikasi browser di pengaturan HP.',
                  };
        },
        [],
    );

    const start = useCallback(() => {
        if (!enabled || !supported || !secure) {
            return;
        }

        stopWatch();
        setRequesting(true);

        const onError = (geoError: GeolocationPositionError) => {
            hasFix.current = false;
            void classify(geoError).then((next) => {
                setRequesting(false);
                setError(next);

                if (next.kind === 'timeout' || next.kind === 'unavailable') {
                    // A quick network fix while GPS keeps searching, then watch again.
                    navigator.geolocation.getCurrentPosition(
                        onPosition,
                        () => undefined,
                        {
                            enableHighAccuracy: false,
                            maximumAge: 60_000,
                            timeout: 10_000,
                        },
                    );
                    retryTimer.current = window.setTimeout(
                        () => startRef.current(),
                        RETRY_MS,
                    );
                }
            });
        };

        watchId.current = navigator.geolocation.watchPosition(
            onPosition,
            onError,
            { enableHighAccuracy: true, maximumAge: 10_000, timeout: 20_000 },
        );
    }, [enabled, supported, secure, stopWatch, classify, onPosition]);

    useEffect(() => {
        startRef.current = start;
    }, [start]);

    /** From a tap: shows the browser prompt again when the browser allows it. */
    const request = useCallback(() => {
        setPosition(null);
        start();
    }, [start]);

    useEffect(() => {
        if (!enabled || !supported || !secure) {
            return;
        }

        // Ask as soon as the page opens (next tick, outside the render pass).
        const firstAsk = window.setTimeout(start, 0);

        let status: PermissionStatus | null = null;
        const onChange = () => {
            setPermission(status?.state ?? null);

            if (status?.state !== 'denied') {
                start();
            }
        };

        void navigator.permissions
            ?.query({ name: 'geolocation' })
            .then((result) => {
                status = result;
                setPermission(result.state);
                result.addEventListener('change', onChange);
            })
            .catch(() => undefined);

        // Back from the settings / another app: read the location again.
        const onReturn = () => {
            if (document.visibilityState === 'visible' && !hasFix.current) {
                start();
            }
        };
        document.addEventListener('visibilitychange', onReturn);
        window.addEventListener('focus', onReturn);

        return () => {
            window.clearTimeout(firstAsk);
            stopWatch();
            status?.removeEventListener('change', onChange);
            document.removeEventListener('visibilitychange', onReturn);
            window.removeEventListener('focus', onReturn);
        };
    }, [enabled, supported, secure, start, stopWatch]);

    return { supported, position, error, permission, requesting, request };
}

async function queryPermission(): Promise<PermissionState | null> {
    try {
        const status = await navigator.permissions?.query({
            name: 'geolocation',
        });

        return status?.state ?? null;
    } catch {
        return null;
    }
}
