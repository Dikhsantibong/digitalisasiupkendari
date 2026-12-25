// Must stay first: adds methods older Safari / Firefox lack before Inertia loads.
import '@/lib/polyfills';
import { createInertiaApp } from '@inertiajs/react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { ConnectionStatus } from '@/components/connection-status';
import { PdfDownloadOverlay } from '@/components/pdf-download-overlay';
import { PhotoPicker } from '@/components/photo-picker';
import { PhotoViewer } from '@/components/photo-viewer';
import { SessionMonitor } from '@/components/session-monitor';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';
// Captures the PWA install prompt early, before the login page offers it.
import '@/lib/install-prompt';
import { registerServiceWorker } from '@/lib/notifications';

const appName = import.meta.env.VITE_APP_NAME || 'KIT-SIPP';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'auth/login' ||
                name === 'maintenance' ||
                name === 'error' ||
                name.startsWith('public/'):
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
                {/* "Menyiapkan PDF…" while an Unduh PDF link is being served. */}
                <PdfDownloadOverlay />
                {/* Every photo of the app opens here, over the page, instead of in a new tab. */}
                <PhotoViewer />
                {/* "Kamera" or "Galeri" when a photo field is tapped on a phone. */}
                <PhotoPicker />
                {/* confirmAction(), confirmDelete(), … — never the browser's own window. */}
                <ConfirmDialog />
                {/* "Tidak ada koneksi internet" — only after real requests fail. */}
                <ConnectionStatus />
                {/* "Sesi Anda Telah Berakhir" — notifies desktop & mobile users and returns to /login. */}
                <SessionMonitor />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();

// Recover once if a browser hits a stale/broken lazy chunk after a deploy.
window.addEventListener('vite:preloadError', (event) => {
    try {
        const key = `vite-preload-reload:${window.location.pathname}`;

        if (sessionStorage.getItem(key)) {
            return;
        }

        sessionStorage.setItem(key, '1');
    } catch {
        return;
    }

    event.preventDefault();
    window.location.reload();
});

// The service worker that shows push notifications (pengingat jadwal & absen) on the device.
void registerServiceWorker()?.catch(() => undefined);
