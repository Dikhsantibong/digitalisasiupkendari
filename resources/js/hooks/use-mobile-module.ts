import { usePage } from '@inertiajs/react';
import { BadgeCheck, Bell, History, ShieldCheck, UserCog } from 'lucide-react';
import { createContext, useContext } from 'react';
import { useIsMobile } from '@/hooks/use-mobile';
import { MOBILE_MODULES } from '@/layouts/mobile/modules';
import type { MobileMenu, MobileModule } from '@/layouts/mobile/modules';
import type { Auth, BreadcrumbItem } from '@/types';

/** Account pages every shell user reaches (from the bell or account menu), shown inside the shell rather than the desktop layout. */
const SHELL_PAGES: MobileMenu[] = [
    {
        key: 'notifikasi',
        group: 'umum',
        title: 'Notifikasi',
        description: 'Pengingat jadwal & absen',
        icon: Bell,
        tone: 'bg-primary/10 text-primary',
        href: '/notifikasi',
        component: 'notifications/index',
        permission: [],
    },
    {
        // Team Leader / Koordinator / Project Leader: what waits for their decision (card on the shell home).
        key: 'persetujuan',
        group: 'umum',
        title: 'Persetujuan',
        description: 'Laporan & pengajuan menunggu keputusan Anda',
        icon: BadgeCheck,
        tone: 'bg-primary/10 text-primary',
        href: '/persetujuan',
        component: 'laporan/persetujuan',
        permission: [],
    },
    {
        // Every account: its own saved inputs & changes (footer tab "Aktivitas").
        key: 'riwayat',
        group: 'umum',
        title: 'Aktivitas Saya',
        description: 'Input & perubahan yang Anda simpan',
        icon: History,
        tone: 'bg-primary/10 text-primary',
        href: '/riwayat',
        component: 'riwayat/index',
        permission: [],
    },
    {
        key: 'profil',
        group: 'umum',
        title: 'Profil & Pengaturan',
        description: 'Informasi akun, email, kata sandi & tanda tangan',
        icon: UserCog,
        tone: 'bg-primary/10 text-primary',
        href: '/settings/profile',
        component: 'settings/profile',
        permission: [],
    },
    {
        key: 'keamanan',
        group: 'umum',
        title: 'Keamanan Akun',
        description: 'Kata sandi & autentikasi dua faktor',
        icon: ShieldCheck,
        tone: 'bg-primary/10 text-primary',
        href: '/settings/security',
        component: 'settings/security',
        permission: [],
    },
];

export type ResolvedMobileModule = {
    module: MobileModule;
    /** Menus the user may open. */
    menus: MobileMenu[];
    /** The current page is the module's home (render the card menu). */
    isHome: boolean;
    /** The menu matching the current page — or, on a sub-page, the menu it was opened from. */
    current: MobileMenu | null;
    /** Top bar title: the menu's title, or the sub-page's own (e.g. "Laporan Pengusahaan"). */
    title: string;
    /** Where the top bar's back arrow goes: the module home, or the parent menu of a sub-page. */
    backHref: string;
};

/**
 * Titles of pages opened from a menu page in the same folder (document
 * editors, previews …), shown in the shell's top bar.
 */
const SUB_PAGE_TITLES: Record<string, string> = {
    document: 'Dokumen Laporan',
    pengusahaan: 'Laporan Divisi',
    monthly: 'Laporan Bulanan',
    spreadsheet: 'Spreadsheet Laporan',
    editor: 'Isi Berita Acara',
    preview: 'Pratinjau PDF',
};

/**
 * The menu a sub-page belongs to: the menu whose page sits in the same folder
 * as `{folder}/index` (e.g. operasi/laporan/pengusahaan → operasi/laporan/index,
 * pengusahaan/operasi/berita-acara/editor → …/berita-acara/index).
 */
function parentMenuOf(
    component: string,
    menus: MobileMenu[],
): MobileMenu | null {
    const slash = component.lastIndexOf('/');

    if (slash < 0 || component.endsWith('/index')) {
        return null;
    }

    const index = `${component.slice(0, slash)}/index`;

    return menus.find((menu) => menu.component === index) ?? null;
}

/**
 * The mobile module whose shell would wrap the current page on a phone: for a
 * user holding one of the module's roles, on the module's home or one of its
 * menu pages. The viewport is not considered here (unknown while rendering on
 * the server).
 */
export function useMobileModuleCandidate(
    breadcrumbs: BreadcrumbItem[] = [],
): ResolvedMobileModule | null {
    const page = usePage();
    const auth = page.props.auth as Auth | undefined;
    const roleNames = (auth?.roles ?? []).map((role) => role.name);
    const permissions = auth?.permissions ?? [];
    const allowed = (menu: MobileMenu) => {
        if (menu.roles && menu.roles.length > 0) {
            return menu.roles.some((role) => roleNames.includes(role));
        }

        return (
            (auth?.isSuperAdmin ?? false) ||
            (Array.isArray(menu.permission)
                ? menu.permission
                : [menu.permission]
            ).some((name) => permissions.includes(name))
        );
    };

    for (const module of MOBILE_MODULES) {
        if (
            !module.enabled ||
            !module.roles.some((role) => roleNames.includes(role))
        ) {
            continue;
        }

        const menus = module.menus.filter((menu) => allowed(menu));
        // Menus sharing one page (BA HSD / MFO / Pelumas / Feeder → berita-acara/editor): the one of this URL.
        const path = page.url.split('?')[0];
        const sameComponent = menus.filter(
            (item) => item.component === page.component,
        );
        const menu =
            sameComponent.find((item) => item.href.split('?')[0] === path) ??
            sameComponent[0] ??
            SHELL_PAGES.find((item) => item.component === page.component) ??
            null;
        // A page opened from a menu page (document editor, preview …) stays in the shell; back returns to that menu.
        const parent = menu ? null : parentMenuOf(page.component, menus);
        const current = menu ?? parent;
        const isHome = module.homeComponents.includes(page.component);

        if (isHome || current) {
            const subPage = page.component.slice(
                page.component.lastIndexOf('/') + 1,
            );

            return {
                module,
                menus,
                isHome,
                current,
                title: parent
                    ? (SUB_PAGE_TITLES[subPage] ?? parent.title)
                    : (current?.title ?? module.title),
                backHref: parent ? parent.href : module.homeHref,
            };
        }

        if (module.allPages) {
            // A page outside the menus (a document, a hub, the settings …) stays in the shell too.
            const hrefOf = (item: BreadcrumbItem | undefined) =>
                item === undefined
                    ? null
                    : typeof item.href === 'string'
                      ? item.href
                      : item.href.url;
            const last = breadcrumbs[breadcrumbs.length - 1];
            const previous =
                breadcrumbs.length > 1
                    ? hrefOf(breadcrumbs[breadcrumbs.length - 2])
                    : null;
            const redirect =
                previous !== null &&
                module.backTo?.paths.test(previous.split('?')[0])
                    ? menus.find(
                          (item) => item.component === module.backTo?.component,
                      )
                    : undefined;
            // Back to that menu page for the same unit & period as the page open now.
            const query =
                typeof window === 'undefined' ? '' : window.location.search;

            return {
                module,
                menus,
                isHome: false,
                current: null,
                title: last?.title ?? module.title,
                backHref: redirect
                    ? `${redirect.href.split('?')[0]}${query}`
                    : (previous ?? module.homeHref),
            };
        }
    }

    return null;
}

/**
 * Resolves which mobile module shell (if any) wraps the current page: only on a
 * phone-sized viewport. Returns null everywhere else so the normal layout
 * renders.
 */
export function useMobileModule(): ResolvedMobileModule | null {
    const candidate = useMobileModuleCandidate();
    const isMobile = useIsMobile();

    return isMobile ? candidate : null;
}

export const MobileShellContext = createContext(false);

/** True when the page is rendered inside a mobile module shell, so it can adapt its layout. */
export function useInMobileShell(): boolean {
    return useContext(MobileShellContext);
}

/**
 * True on a phone-sized viewport or inside a mobile module shell: input pages
 * then swap their tables for touch-friendly cards. Tablets and desktops keep
 * the full table layout.
 */
export function useCompactLayout(): boolean {
    const inMobileShell = useInMobileShell();
    const isMobile = useIsMobile();

    return inMobileShell || isMobile;
}

/**
 * The input, jadwal & formulir pages of every module — not the hubs, the
 * Laporan pages, nor the documents (Berita Acara, TUG 9) that are made for a
 * past month.
 */
const INPUT_PAGE =
    /^(?:(?:har|k3|logistik|pdm|operasi|fuel-facility)\/(?:input|jadwal|formulir)\/(?!index$)|pengusahaan\/(?:har|k3)\/|pengusahaan\/operasi\/(?!berita-acara|ba-|tug-)|operator\/)/;

/**
 * An input page filled on a phone inside the module shell: it drops the page
 * description, the unit / bulan / tahun filters and the summary cards — the
 * unit is the account's and the period the current one. Desktop, the Laporan
 * pages and users without a shell (Manager UL, Super Admin) keep them.
 */
export function useSimplifiedMobileInput(): boolean {
    const inMobileShell = useInMobileShell();
    const { component } = usePage();

    return inMobileShell && INPUT_PAGE.test(component);
}

/**
 * Super Admin shell: the input / jadwal / formulir pages get one Unit, Bulan
 * & Tahun bar (ReviewPeriodBar) in place of the filters they drop on a phone.
 * The operator pages keep their own (date-based) pickers.
 */
export function isReviewPeriodPage(component: string): boolean {
    return INPUT_PAGE.test(component) && !component.startsWith('operator/');
}

/**
 * Super Admin shell, operator pages (Logsheet, Mutasi, Absensi …): they drop
 * their Unit filter on a phone too, so they get the ReviewPeriodBar with the
 * unit, and Bulan / Tahun only when the page is monthly (user, 2026-12-22: the
 * Logsheet stayed on the first unit, PLTD Bau-Bau).
 */
export function isReviewUnitPage(component: string): boolean {
    return INPUT_PAGE.test(component) && component.startsWith('operator/');
}
