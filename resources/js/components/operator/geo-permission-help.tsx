import { Loader2, LocateFixed } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { GeoError } from '@/hooks/use-geolocation';

/**
 * What to do when the absen location cannot be read (user, 2026-12-04): a
 * button that asks the browser again, and — when the browser no longer shows
 * its prompt — the short steps to allow it. The page reads the location by
 * itself as soon as it is allowed ({@see useGeolocation}).
 */
export function GeoPermissionHelp({
    error,
    requesting,
    onRequest,
}: {
    error: GeoError;
    requesting: boolean;
    onRequest: () => void;
}) {
    const retrying = error.kind === 'timeout' || error.kind === 'unavailable';
    const canRequest =
        error.kind !== 'unsupported' && error.kind !== 'insecure';

    return (
        <div className="space-y-2">
            <p className="text-rose-700 dark:text-rose-300">
                {error.message}
                {retrying && ' Mencoba lagi otomatis…'}
            </p>

            {error.kind === 'denied' && (
                <ol className="list-decimal space-y-0.5 pl-4 text-[12px] text-muted-foreground">
                    <li>
                        Ketuk ikon <b>gembok / ⓘ</b> di sebelah kiri alamat
                        situs (Chrome), atau <b>aA</b> → Setelan Situs Web
                        (Safari).
                    </li>
                    <li>
                        Pilih <b>Izin</b> → <b>Lokasi</b> → <b>Izinkan</b>.
                    </li>
                    <li>Kembali ke halaman ini — lokasi terbaca otomatis.</li>
                </ol>
            )}

            {error.kind === 'blocked' && (
                <ol className="list-decimal space-y-0.5 pl-4 text-[12px] text-muted-foreground">
                    <li>
                        Nyalakan <b>Lokasi / GPS</b> dari panel notifikasi HP.
                    </li>
                    <li>
                        Pengaturan HP → Aplikasi → <b>Chrome</b> (browser yang
                        dipakai) → Izin → <b>Lokasi</b> → Izinkan.
                    </li>
                    <li>Kembali ke halaman ini — lokasi terbaca otomatis.</li>
                </ol>
            )}

            {canRequest && (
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
                    {requesting ? 'Meminta lokasi…' : 'Minta Izin Lokasi'}
                </Button>
            )}
        </div>
    );
}
