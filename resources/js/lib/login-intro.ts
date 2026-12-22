/**
 * The PLN logo animation shown once after logging in, before the Beranda
 * (user, 2026-12-22). The login form marks it when it is sent and clears it
 * when the login fails; the app layout plays it on the first page after login
 * (after the 2FA step too) and clears it.
 */
const KEY = 'login-intro-pending';

function storage(): Storage | null {
    try {
        return typeof window === 'undefined' ? null : window.sessionStorage;
    } catch {
        return null;
    }
}

export function markLoginIntro(): void {
    try {
        storage()?.setItem(KEY, '1');
    } catch {
        // Private mode / storage full: the Beranda simply opens without it.
    }
}

export function clearLoginIntro(): void {
    try {
        storage()?.removeItem(KEY);
    } catch {
        // Nothing to clear.
    }
}

export function hasLoginIntro(): boolean {
    try {
        return storage()?.getItem(KEY) === '1';
    } catch {
        return false;
    }
}
