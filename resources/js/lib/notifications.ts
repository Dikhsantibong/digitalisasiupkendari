import {
    Activity,
    Bell,
    Building2,
    ClipboardList,
    Factory,
    FileCheck2,
    HardHat,
    Megaphone,
    Package,
    TriangleAlert,
    UserRoundCheck,
    Wrench,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import NotificationController from '@/actions/App/Http/Controllers/NotificationController';
import PushSubscriptionController from '@/actions/App/Http/Controllers/PushSubscriptionController';
import { notifySessionExpired } from '@/lib/session-guard';

export type AppNotification = {
    id: string;
    category: string | null;
    module: string;
    title: string;
    body: string;
    url: string | null;
    read: boolean;
    created_at: string | null;
};

export type NotificationFeed = { unread: number; items: AppNotification[] };

/** Label, icon and tone of each module a notification can come from. */
export const NOTIFICATION_MODULES: Record<
    string,
    { label: string; icon: LucideIcon; tone: string }
> = {
    operasi: {
        label: 'Operasi',
        icon: Factory,
        tone: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
    },
    operator: {
        label: 'Absensi',
        icon: UserRoundCheck,
        tone: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
    },
    har: {
        label: 'Pemeliharaan',
        icon: Wrench,
        tone: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
    },
    k3: {
        label: 'K3 & Keamanan',
        icon: HardHat,
        tone: 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
    },
    pdm: {
        label: 'PdM & MATLEV',
        icon: Activity,
        tone: 'bg-violet-500/10 text-violet-600 dark:text-violet-400',
    },
    logistik: {
        label: 'Logistik & Gudang',
        icon: Package,
        tone: 'bg-teal-500/10 text-teal-600 dark:text-teal-400',
    },
    up_kendari: {
        label: 'UP Kendari',
        icon: Building2,
        tone: 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400',
    },
    umum: { label: 'Umum', icon: Bell, tone: 'bg-primary/10 text-primary' },
};

/** Event categories that stand out from the module colour (kejadian = alert, laporan = approval). */
const CATEGORY_LOOK: Record<string, { icon: LucideIcon; tone: string }> = {
    kejadian: {
        icon: TriangleAlert,
        tone: 'bg-red-500/10 text-red-600 dark:text-red-400',
    },
    pekerjaan: {
        icon: ClipboardList,
        tone: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
    },
    laporan: {
        icon: FileCheck2,
        tone: 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400',
    },
    pengumuman: { icon: Megaphone, tone: 'bg-primary/10 text-primary' },
};

export function notificationModule(module: string, category?: string | null) {
    const base = NOTIFICATION_MODULES[module] ?? NOTIFICATION_MODULES.umum;
    const look = category ? CATEGORY_LOOK[category] : undefined;

    return look ? { ...base, ...look } : base;
}

const RELATIVE = new Intl.RelativeTimeFormat('id-ID', { numeric: 'auto' });
const DATE_TIME = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
});

/** "5 menit lalu", "kemarin", or a date for older ones — formatted in the viewer's own time zone. */
export function timeAgo(iso: string | null, now: number): string {
    if (!iso) {
        return '';
    }

    const seconds = Math.round((new Date(iso).getTime() - now) / 1000);
    const abs = Math.abs(seconds);

    if (abs < 60) {
        return 'baru saja';
    }

    if (abs < 3600) {
        return RELATIVE.format(Math.round(seconds / 60), 'minute');
    }

    if (abs < 86400) {
        return RELATIVE.format(Math.round(seconds / 3600), 'hour');
    }

    if (abs < 7 * 86400) {
        return RELATIVE.format(Math.round(seconds / 86400), 'day');
    }

    return DATE_TIME.format(new Date(iso));
}

function xsrfToken(): string {
    const row = document.cookie
        .split('; ')
        .find((cookie) => cookie.startsWith('XSRF-TOKEN='));

    return row ? decodeURIComponent(row.split('=')[1]) : '';
}

/** A same-origin JSON request with the session's CSRF token (outside Inertia page visits). */
export async function jsonRequest<T>(
    method: 'GET' | 'POST' | 'DELETE',
    url: string,
    body?: unknown,
): Promise<T> {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });

    if (!response.ok) {
        if (response.status === 401 || response.status === 419) {
            notifySessionExpired();
        }

        throw new RequestError(response.status);
    }

    return (await response.json()) as T;
}

/** A failed same-origin JSON request, with its HTTP status. */
export class RequestError extends Error {
    constructor(public status: number) {
        super(`Request failed: ${status}`);
        this.name = 'RequestError';
    }
}

export function fetchFeed(): Promise<NotificationFeed> {
    return jsonRequest<NotificationFeed>(
        'GET',
        NotificationController.feed().url,
    );
}

export function markRead(id: string): Promise<{ unread: number }> {
    return jsonRequest<{ unread: number }>(
        'POST',
        NotificationController.markRead(id).url,
    );
}

export function markAllRead(): Promise<{ unread: number }> {
    return jsonRequest<{ unread: number }>(
        'POST',
        NotificationController.markAllRead().url,
    );
}

export type TestNotificationResult = {
    unread: number;
    pushed: boolean;
    push_configured?: boolean;
    has_subscription?: boolean;
};

export function sendTestNotification(): Promise<TestNotificationResult> {
    return jsonRequest<TestNotificationResult>(
        'POST',
        NotificationController.test().url,
    );
}

/* ---------------------------------------------------------------------------
 * Push to the device ("Izinkan notifikasi")
 * ------------------------------------------------------------------------- */

export type PushState =
    | 'unsupported'
    | 'insecure'
    | 'denied'
    | 'default'
    | 'granted'
    | 'local'
    | 'subscribed';

const LOCAL_NOTIF_KEY = 'kitsipp_local_notif';

export function isLocalNotificationEnabled(): boolean {
    if (
        typeof window === 'undefined' ||
        !('Notification' in window) ||
        Notification.permission !== 'granted'
    ) {
        return false;
    }

    try {
        return window.localStorage.getItem(LOCAL_NOTIF_KEY) === '1';
    } catch {
        return false;
    }
}

export function setLocalNotificationEnabled(enabled: boolean): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        if (enabled) {
            window.localStorage.setItem(LOCAL_NOTIF_KEY, '1');
        } else {
            window.localStorage.removeItem(LOCAL_NOTIF_KEY);
        }
    } catch {
        // Ignore storage quota or private-mode errors.
    }
}

/**
 * Displays a native browser notification immediately when permission is granted
 * (used as a fallback when cloud push services are blocked, or to preview
 * local notifications immediately).
 */
export async function showBrowserNotification(
    title: string,
    options?: { body?: string; tag?: string; url?: string },
): Promise<boolean> {
    if (
        typeof window === 'undefined' ||
        !('Notification' in window) ||
        Notification.permission !== 'granted'
    ) {
        return false;
    }

    const body = options?.body ?? '';
    const tag = options?.tag;
    const url = options?.url ?? '/notifikasi';

    try {
        if ('serviceWorker' in navigator && window.isSecureContext) {
            const registration =
                await navigator.serviceWorker.getRegistration('/');

            if (registration?.active) {
                await registration.showNotification(title, {
                    body,
                    icon: '/apple-touch-icon.png',
                    badge: '/apple-touch-icon.png',
                    tag,
                    data: { url },
                });

                return true;
            }
        }

        const notification = new Notification(title, {
            body,
            icon: '/apple-touch-icon.png',
            tag,
        });

        notification.onclick = () => {
            window.focus();

            if (url.startsWith('/') && !url.startsWith('//')) {
                window.location.assign(url);
            }

            notification.close();
        };

        return true;
    } catch {
        return false;
    }
}

export function pushSupported(): boolean {
    return (
        typeof window !== 'undefined' &&
        'serviceWorker' in navigator &&
        'PushManager' in window &&
        'Notification' in window
    );
}

/** Registers the service worker once per page load (push needs it). */
export function registerServiceWorker(): Promise<ServiceWorkerRegistration> | null {
    if (!pushSupported() || !window.isSecureContext) {
        return null;
    }

    return navigator.serviceWorker.register('/sw.js', {
        scope: '/',
        updateViaCache: 'none',
    });
}

export async function currentPushState(): Promise<PushState> {
    if (
        typeof window === 'undefined' ||
        !('Notification' in window) ||
        !('serviceWorker' in navigator)
    ) {
        return 'unsupported';
    }

    if (!window.isSecureContext) {
        return 'insecure';
    }

    if (!pushSupported()) {
        return 'unsupported';
    }

    if (Notification.permission === 'denied') {
        return 'denied';
    }

    if (Notification.permission === 'default') {
        return 'default';
    }

    try {
        const registration = await navigator.serviceWorker.getRegistration('/');
        const subscription = await registration?.pushManager.getSubscription();

        if (subscription) {
            return 'subscribed';
        }
    } catch {
        // Fall through to local-notification check if pushManager cannot be read.
    }

    return isLocalNotificationEnabled() ? 'local' : 'granted';
}

function urlBase64ToUint8Array(base64: string): Uint8Array<ArrayBuffer> {
    const clean = base64.trim();

    if (clean === '') {
        throw new Error('Empty VAPID public key');
    }

    const padding = '='.repeat((4 - (clean.length % 4)) % 4);
    const raw = window.atob(
        (clean + padding).replace(/-/g, '+').replace(/_/g, '/'),
    );
    const bytes = new Uint8Array(new ArrayBuffer(raw.length));

    for (let i = 0; i < raw.length; i++) {
        bytes[i] = raw.charCodeAt(i);
    }

    // Standard Web Push VAPID public keys are 65-byte uncompressed P-256 points (0x04 || X || Y).
    if (bytes.length !== 65 || bytes[0] !== 0x04) {
        throw new Error('Invalid VAPID public key length or format');
    }

    return bytes;
}

export type PushSetupErrorCode =
    | 'invalid_vapid'
    | 'permission_denied'
    | 'push_service_unreachable'
    | 'sw_error'
    | 'server_error';

/**
 * A step of "Izinkan notifikasi" that failed, with a message the user can act
 * on (shown in the toast instead of a bare "gagal").
 */
export class PushSetupError extends Error {
    constructor(
        message: string,
        public reason?: unknown,
        public code?: PushSetupErrorCode,
    ) {
        super(message);
        this.name = 'PushSetupError';
    }
}

const SW_TIMEOUT_MS = 15000;

/**
 * This page's service worker, registered when missing and waited for until it
 * is active, with a time limit: `navigator.serviceWorker.ready` never settles
 * when the browser refuses service workers (in-app/embedded browsers, some
 * private modes, blocked site data), which left the button spinning.
 */
async function activeRegistration(): Promise<ServiceWorkerRegistration> {
    let registration: ServiceWorkerRegistration;

    try {
        const existing = await navigator.serviceWorker.getRegistration('/');
        registration =
            existing ??
            (await navigator.serviceWorker.register('/sw.js', {
                scope: '/',
                updateViaCache: 'none',
            }));
    } catch (error) {
        throw new PushSetupError(
            'Browser ini menolak layanan notifikasi (service worker). Buka aplikasi langsung di Chrome/Edge/Firefox (bukan browser di dalam aplikasi lain atau mode penyamaran), lalu coba lagi.',
            error,
            'sw_error',
        );
    }

    if (registration.active && registration.active.state !== 'redundant') {
        return registration;
    }

    const worker = registration.installing ?? registration.waiting;
    const activated = new Promise<void>((resolve, reject) => {
        if (registration.active && registration.active.state !== 'redundant') {
            resolve();

            return;
        }

        if (!worker) {
            void navigator.serviceWorker.ready.then(() => resolve());

            return;
        }

        if (worker.state === 'activated') {
            resolve();

            return;
        }

        worker.addEventListener('statechange', () => {
            if (worker.state === 'activated' || registration.active) {
                resolve();
            } else if (worker.state === 'redundant') {
                reject(new Error('service worker redundant'));
            }
        });
    });
    const readyPromise = navigator.serviceWorker.ready.then((readyReg) => {
        registration = readyReg;
    });
    const timeout = new Promise<never>((_, reject) =>
        window.setTimeout(
            () => reject(new Error('service worker timeout')),
            SW_TIMEOUT_MS,
        ),
    );

    try {
        await Promise.race([Promise.all([activated, readyPromise]), timeout]);
    } catch (error) {
        throw new PushSetupError(
            'Layanan notifikasi di browser belum siap. Muat ulang halaman, lalu coba lagi.',
            error,
            'sw_error',
        );
    }

    if (!registration.active) {
        throw new PushSetupError(
            'Service worker belum aktif di browser. Muat ulang halaman lalu coba lagi.',
            undefined,
            'sw_error',
        );
    }

    return registration;
}

function sameKey(subscription: PushSubscription, key: Uint8Array): boolean {
    const current = subscription.options?.applicationServerKey;

    if (!current) {
        return true;
    }

    const bytes = new Uint8Array(current);

    return (
        bytes.length === key.length && bytes.every((byte, i) => byte === key[i])
    );
}

function waitMs(ms: number): Promise<void> {
    return new Promise((resolve) => window.setTimeout(resolve, ms));
}

/**
 * This device's subscription for the server's VAPID key. One made with an
 * older key (the server's keys were regenerated) can receive nothing and
 * blocks a new subscribe (InvalidStateError), so it is replaced.
 */
async function deviceSubscription(
    registration: ServiceWorkerRegistration,
    publicKey: string,
): Promise<PushSubscription> {
    let key: Uint8Array<ArrayBuffer>;

    try {
        key = urlBase64ToUint8Array(publicKey);
    } catch (error) {
        throw new PushSetupError(
            'Kunci notifikasi server (VAPID_PUBLIC_KEY) tidak valid atau belum diatur. Minta admin menjalankan php artisan webpush:vapid dan php artisan config:clear di server.',
            error,
            'invalid_vapid',
        );
    }

    const existing = await registration.pushManager.getSubscription();

    if (existing && sameKey(existing, key)) {
        return existing;
    }

    if (existing) {
        await existing.unsubscribe().catch(() => false);
    }

    const subscribe = (reg: ServiceWorkerRegistration) =>
        reg.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: key,
        });
    let failure: unknown;

    try {
        return await subscribe(registration);
    } catch (error) {
        failure = error;
    }

    if (
        failure instanceof DOMException &&
        (failure.name === 'InvalidStateError' || failure.name === 'AbortError')
    ) {
        // Stale key or transient push registration lock: clean up, wait briefly, and retry once.
        const stale = await registration.pushManager
            .getSubscription()
            .catch(() => null);
        await stale?.unsubscribe().catch(() => false);
        await waitMs(300);

        try {
            const refreshedReg = await activeRegistration();

            return await subscribe(refreshedReg);
        } catch (error) {
            failure = error;
        }
    }

    if (failure instanceof DOMException) {
        if (
            failure.name === 'InvalidAccessError' ||
            failure.name === 'InvalidCharacterError'
        ) {
            throw new PushSetupError(
                'Kunci VAPID_PUBLIC_KEY server ditolak oleh browser. Periksa konfigurasi .env (VAPID_PUBLIC_KEY & VAPID_SUBJECT) di server lalu jalankan php artisan config:clear.',
                failure,
                'invalid_vapid',
            );
        }

        if (failure.name === 'NotAllowedError') {
            throw new PushSetupError(
                'Izin notifikasi ditolak. Aktifkan dari pengaturan situs di browser Anda.',
                failure,
                'permission_denied',
            );
        }

        if (failure.name === 'SecurityError') {
            throw new PushSetupError(
                'Notifikasi push memerlukan koneksi HTTPS yang valid pada domain server.',
                failure,
                'sw_error',
            );
        }
    }

    throw new PushSetupError(
        'Layanan push latar belakang browser tidak dapat dihubungi. Pastikan internet aktif, HTTPS valid; di Brave aktifkan "Gunakan layanan Google untuk pesan push", di HP pastikan Google Play Services aktif.',
        failure,
        'push_service_unreachable',
    );
}

function storeFailureMessage(error: unknown): string {
    const status = error instanceof RequestError ? error.status : 0;

    if (status === 419 || status === 401) {
        return 'Sesi login sudah berakhir. Muat ulang halaman (atau login lagi), lalu coba lagi.';
    }

    if (status === 0) {
        return 'Tidak dapat terhubung ke server. Periksa koneksi internet, lalu coba lagi.';
    }

    return `Server gagal menyimpan perangkat ini (kode ${status}). Coba lagi atau hubungi admin.`;
}

/**
 * Asks the browser for permission (must run from a tap), subscribes this
 * device and stores the subscription for the signed-in account. If cloud push
 * (FCM/WNS) is unreachable or VAPID is missing, activates local browser
 * notifications ('local') while the app is open instead of failing silently.
 */
export async function enablePush(publicKey: string | null): Promise<PushState> {
    if (!pushSupported()) {
        throw new PushSetupError(
            'Browser ini belum mendukung notifikasi push. Gunakan Chrome, Edge, atau Firefox terbaru.',
        );
    }

    if (!window.isSecureContext) {
        throw new PushSetupError(
            'Notifikasi push hanya bisa diaktifkan saat aplikasi dibuka melalui HTTPS.',
        );
    }

    const permission = await Notification.requestPermission();

    if (permission !== 'granted') {
        return permission === 'denied' ? 'denied' : 'default';
    }

    const cleanKey = publicKey?.trim() ?? '';

    if (cleanKey === '') {
        setLocalNotificationEnabled(true);

        return 'local';
    }

    const registration = await activeRegistration();
    let subscription: PushSubscription;

    try {
        subscription = await deviceSubscription(registration, cleanKey);
    } catch (error) {
        if (
            error instanceof PushSetupError &&
            error.code === 'push_service_unreachable'
        ) {
            // Cloud push endpoint (FCM/WNS) blocked or unreachable: keep local notifications active while the tab is open.
            console.warn(
                '[notifikasi] layanan push cloud gagal, beralih ke notifikasi browser lokal:',
                error.reason,
            );
            setLocalNotificationEnabled(true);

            return 'local';
        }

        throw error;
    }

    try {
        await storeSubscription(subscription);
    } catch (error) {
        throw new PushSetupError(
            storeFailureMessage(error),
            error,
            'server_error',
        );
    }

    setLocalNotificationEnabled(false);

    return 'subscribed';
}

async function storeSubscription(
    subscription: PushSubscription,
): Promise<void> {
    const json = subscription.toJSON();
    const encodings = (
        PushManager as unknown as { supportedContentEncodings?: string[] }
    ).supportedContentEncodings ?? ['aes128gcm'];

    await jsonRequest('POST', PushSubscriptionController.store().url, {
        endpoint: json.endpoint,
        keys: json.keys,
        contentEncoding: encodings.includes('aes128gcm')
            ? 'aes128gcm'
            : 'aesgcm',
    });
}

let synced = false;

/**
 * Once per page load of a signed-in user: re-links this device's existing
 * subscription to the current account (after a log-in, or when another
 * account used the device before). Asks nothing of the user.
 */
export async function syncPushSubscription(force = false): Promise<void> {
    if (
        (synced && !force) ||
        !pushSupported() ||
        !window.isSecureContext ||
        Notification.permission !== 'granted'
    ) {
        return;
    }

    synced = true;

    try {
        const registration = await navigator.serviceWorker.getRegistration('/');
        const subscription = await registration?.pushManager.getSubscription();

        if (subscription) {
            await storeSubscription(subscription);
        }
    } catch {
        synced = false;
    }
}

/**
 * Before log-out: unlink this device from the account so a signed-out phone
 * gets no more reminders. The browser keeps its subscription, so the next
 * log-in re-links it without asking again.
 */
export async function detachPushForLogout(): Promise<void> {
    if (!pushSupported() || !window.isSecureContext) {
        return;
    }

    try {
        const registration = await navigator.serviceWorker.getRegistration('/');
        const subscription = await registration?.pushManager.getSubscription();

        if (subscription) {
            await jsonRequest(
                'DELETE',
                PushSubscriptionController.destroy().url,
                { endpoint: subscription.endpoint },
            );
        }
    } catch {
        // Logging out must never be blocked by this.
    }

    synced = false;
}

/** Stops push and local browser notifications on this device (other devices stay active). */
export async function disablePush(): Promise<PushState> {
    const registration = await navigator.serviceWorker.getRegistration('/');
    const subscription = await registration?.pushManager.getSubscription();

    if (subscription) {
        try {
            await jsonRequest(
                'DELETE',
                PushSubscriptionController.destroy().url,
                { endpoint: subscription.endpoint },
            );
        } catch (error) {
            throw new PushSetupError(
                error instanceof RequestError &&
                    (error.status === 419 || error.status === 401)
                    ? 'Sesi login sudah berakhir. Muat ulang halaman, lalu coba lagi.'
                    : 'Tidak dapat menghubungi server untuk mematikan notifikasi. Coba lagi.',
                error,
            );
        }

        await subscription.unsubscribe().catch(() => false);
    }

    setLocalNotificationEnabled(false);

    return 'granted';
}
