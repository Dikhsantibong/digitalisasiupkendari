import plnLogo from '@/components/pln-logo.webp?inline';

/**
 * The PLN Nusantara Power logo of the app's own screens (phone shell, portal,
 * login, error pages). A small copy (374 × 96, 10 KB) of
 * public/logo/sidebar-logo.png built into the script, so it is painted together
 * with the screen instead of popping in after a 131 KB download (user,
 * 2026-12-23). Documents, PDF and Excel keep the full-size PNG.
 */
export function PlnLogo({ className }: { className?: string }) {
    return (
        <img
            src={plnLogo}
            alt="PLN Nusantara Power"
            width={374}
            height={96}
            decoding="sync"
            draggable={false}
            className={className}
        />
    );
}
