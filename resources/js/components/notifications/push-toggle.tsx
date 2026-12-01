import { usePage } from '@inertiajs/react';
import { BellOff, BellRing, Loader2, Send, Smartphone } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import {
    currentPushState,
    disablePush,
    enablePush,
    PushSetupError,
    sendTestNotification,
    showBrowserNotification,
} from '@/lib/notifications';
import type { PushState } from '@/lib/notifications';
import { cn } from '@/lib/utils';

/** This device's push state, re-read when the tab becomes visible (the user may change it in the browser). */
export function usePushState() {
    const [state, setState] = useState<PushState | null>(null);

    useEffect(() => {
        let alive = true;
        const read = () => {
            void currentPushState().then((next) => alive && setState(next));
        };

        read();
        document.addEventListener('visibilitychange', read);

        return () => {
            alive = false;
            document.removeEventListener('visibilitychange', read);
        };
    }, []);

    return [state, setState] as const;
}

const IOS =
    typeof navigator !== 'undefined' &&
    /iphone|ipad|ipod/i.test(navigator.userAgent);

/**
 * "Izinkan notifikasi" for this device: asks the browser's permission and
 * subscribes the device to the signed-in account; falls back to local browser
 * notifications when cloud push services are unreachable, and once on offers
 * a test and a switch-off. `compact` is the slim strip inside the bell panel.
 */
export function PushToggle({ compact = false }: { compact?: boolean }) {
    const notifications = usePage().props.notifications;
    const publicKey = notifications?.push_public_key ?? null;
    const pushConfigured = notifications?.push_configured ?? publicKey !== null;
    const [state, setState] = usePushState();
    const [busy, setBusy] = useState(false);

    // The bell strip only nudges when something can be done on this device; the Notifikasi page always explains.
    const nothingToDo =
        state === 'subscribed' ||
        state === 'local' ||
        state === 'insecure' ||
        (state === 'unsupported' && !IOS);

    if (state === null || (compact && nothingToDo)) {
        return null;
    }

    const run = async (action: () => Promise<PushState>, success?: string) => {
        setBusy(true);

        try {
            const next = await action();
            setState(next);

            if (next === 'subscribed' && success) {
                toast.success(success);
            } else if (next === 'local') {
                toast.warning(
                    pushConfigured
                        ? 'Notifikasi browser aktif saat aplikasi terbuka. Layanan push latar belakang browser belum terjangkau.'
                        : 'Notifikasi browser aktif saat aplikasi terbuka. Kunci VAPID server belum diatur.',
                );
            } else if (next === 'denied') {
                toast.error(
                    'Izin notifikasi ditolak. Aktifkan dari pengaturan situs di browser Anda.',
                );
            }
        } catch (error) {
            // The failing step says what to do; the raw cause stays in the console for support.
            console.error(
                '[notifikasi]',
                error instanceof PushSetupError
                    ? (error.reason ?? error)
                    : error,
            );
            toast.error(
                error instanceof PushSetupError
                    ? error.message
                    : 'Gagal mengatur notifikasi di perangkat ini. Coba lagi.',
            );
            void currentPushState().then(setState);
        } finally {
            setBusy(false);
        }
    };

    const test = async () => {
        setBusy(true);

        try {
            const result = await sendTestNotification();

            if (state === 'local') {
                const shown = await showBrowserNotification(
                    'Notifikasi aktif',
                    {
                        body: 'Pengingat jadwal & absen akan muncul seperti ini saat aplikasi terbuka.',
                        tag: 'test-local',
                        url: '/notifikasi',
                    },
                );

                toast[shown ? 'success' : 'warning'](
                    shown
                        ? 'Notifikasi uji ditampilkan di browser Anda.'
                        : 'Notifikasi uji tersimpan di lonceng, namun popup browser diblokir sistem.',
                );

                return;
            }

            if (result.pushed) {
                toast.success('Notifikasi uji dikirim ke perangkat Anda.');
            } else if (result.push_configured === false) {
                toast.warning(
                    'Notifikasi uji tersimpan, tetapi kunci VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY belum lengkap di server.',
                );
            } else if (result.has_subscription === false) {
                toast.warning(
                    'Notifikasi uji tersimpan, tetapi perangkat ini belum terdaftar di server. Klik Matikan lalu Izinkan notifikasi lagi.',
                );
            } else {
                toast.warning(
                    'Notifikasi uji tersimpan, tetapi pengiriman push gagal di server (periksa log Laravel / koneksi push).',
                );
            }
        } catch {
            toast.error('Gagal mengirim notifikasi uji.');
        } finally {
            setBusy(false);
        }
    };

    const localMessage = pushConfigured
        ? 'Notifikasi aktif saat aplikasi terbuka. Push latar belakang (saat browser ditutup) tidak terjangkau oleh browser/jaringan ini (di Brave aktifkan "Gunakan layanan Google untuk pesan push").'
        : 'Notifikasi aktif saat aplikasi terbuka. Kunci Web Push (VAPID) belum diatur di server sehingga push saat aplikasi tertutup belum aktif.';

    const message: Record<PushState, string> = {
        unsupported: IOS
            ? 'Di iPhone/iPad, tambahkan aplikasi ke Layar Utama (Bagikan → Tambah ke Layar Utama), lalu buka dari ikon tersebut untuk mengizinkan notifikasi.'
            : 'Browser ini belum mendukung notifikasi push. Gunakan Chrome, Edge, atau Firefox terbaru.',
        insecure:
            'Notifikasi push hanya bisa diaktifkan saat aplikasi dibuka melalui HTTPS.',
        denied: 'Notifikasi diblokir untuk situs ini. Buka pengaturan situs di browser (ikon gembok di bilah alamat) → Notifikasi → Izinkan.',
        default:
            'Izinkan notifikasi agar pengingat & kejadian penting muncul di HP/PC walaupun aplikasi sedang ditutup.',
        granted:
            'Izin sudah diberikan. Aktifkan agar perangkat ini menerima pengingat.',
        local: localMessage,
        subscribed: 'Perangkat ini menerima notifikasi pengingat & kejadian.',
    };
    const canEnable = state === 'default' || state === 'granted';
    const isActive = state === 'subscribed' || state === 'local';

    return (
        <div
            className={cn(
                'flex gap-3 rounded-md border',
                compact
                    ? 'items-center border-primary/20 bg-primary/5 p-2.5'
                    : 'flex-col border-border bg-card p-4 sm:flex-row sm:items-center',
            )}
        >
            <span
                className={cn(
                    'flex shrink-0 items-center justify-center rounded-md',
                    compact ? 'size-9' : 'size-11',
                    state === 'subscribed'
                        ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'
                        : state === 'local'
                          ? 'bg-amber-500/10 text-amber-600 dark:text-amber-400'
                          : 'bg-primary/10 text-primary',
                )}
            >
                {isActive ? (
                    <BellRing className="size-5" />
                ) : (
                    <Smartphone className="size-5" />
                )}
            </span>
            <div className="min-w-0 flex-1">
                {!compact && (
                    <p className="text-sm font-semibold text-foreground">
                        {state === 'subscribed'
                            ? 'Notifikasi di perangkat ini aktif'
                            : state === 'local'
                              ? 'Notifikasi browser aktif (aplikasi terbuka)'
                              : 'Notifikasi di perangkat ini belum aktif'}
                    </p>
                )}
                <p
                    className={cn(
                        'text-muted-foreground',
                        compact
                            ? 'text-[12px] leading-snug'
                            : 'mt-0.5 text-[13px]',
                    )}
                >
                    {message[state]}
                </p>
            </div>
            <div className="flex shrink-0 flex-wrap gap-2">
                {canEnable && (
                    <Button
                        size="sm"
                        disabled={busy}
                        onClick={() =>
                            void run(
                                () => enablePush(publicKey),
                                'Notifikasi di perangkat ini aktif.',
                            )
                        }
                    >
                        {busy ? (
                            <Loader2 className="size-4 animate-spin" />
                        ) : (
                            <BellRing className="size-4" />
                        )}
                        Izinkan notifikasi
                    </Button>
                )}
                {isActive && (
                    <>
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={busy}
                            onClick={() => void test()}
                        >
                            <Send className="size-4" />
                            Kirim uji
                        </Button>
                        {state === 'local' && publicKey !== null && (
                            <Button
                                size="sm"
                                variant="outline"
                                disabled={busy}
                                onClick={() =>
                                    void run(
                                        () => enablePush(publicKey),
                                        'Notifikasi push latar belakang aktif.',
                                    )
                                }
                            >
                                <BellRing className="size-4" />
                                Coba push latar belakang
                            </Button>
                        )}
                        <Button
                            size="sm"
                            variant="ghost"
                            disabled={busy}
                            onClick={() => void run(disablePush)}
                            className="text-muted-foreground"
                        >
                            <BellOff className="size-4" />
                            Matikan
                        </Button>
                    </>
                )}
            </div>
        </div>
    );
}
