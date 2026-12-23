import { Link, router, usePage } from '@inertiajs/react';
import {
    BadgeCheck,
    ClipboardList,
    Fingerprint,
    House,
    LayoutGrid,
    UserRound,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { MouseEvent } from 'react';
import { useAttendancePending } from '@/components/operator/attendance-pending';
import type { ResolvedMobileModule } from '@/hooks/use-mobile-module';
import type { MobileMenu } from '@/layouts/mobile/types';
import { SHELL_MOTION } from '@/lib/shell-motion';
import type { ShellMotion } from '@/lib/shell-motion';
import { cn } from '@/lib/utils';
import type { Auth } from '@/types';

/** The two views of the shell home: Beranda (quick access) and Semua Menu. */
export type HomeView = 'beranda' | 'menu';

export type MobileTab = {
    key: string;
    label: string;
    icon: LucideIcon;
    href: string;
    /** Page components this tab opens (the footer stays visible on them). */
    components: string[];
    /** A view of the shell home instead of a page. */
    homeView?: HomeView;
    /** With `homeView: 'menu'`: the section the menu view opens on. */
    section?: string;
    /** How many things on this tab wait for the user (a number on the icon). */
    badge?: number;
    /** The raised round button in the middle (Semua Menu). */
    center?: boolean;
};

/** Query keys of the home URL: `?tampil=menu&seksi={group}`. */
export const VIEW_PARAM = 'tampil';
export const SECTION_PARAM = 'seksi';

export const RIWAYAT_HREF = '/riwayat';
const PERSETUJUAN_HREF = '/persetujuan';
const PROFIL_HREF = '/settings/profile';

/** Laporan groups of the phone menus (Akses 1, Akses 2, Project Leader, Super Admin). */
export function isLaporanGroup(group: string): boolean {
    return group.endsWith('laporan') || group === 'laporan-project';
}

/** The home view & section named by a page URL. */
export function homeViewOf(url: string): {
    view: HomeView;
    section: string | null;
} {
    const params = new URLSearchParams(url.split('?')[1] ?? '');

    return {
        view: params.get(VIEW_PARAM) === 'menu' ? 'menu' : 'beranda',
        section: params.get(SECTION_PARAM),
    };
}

function menuViewHref(homeHref: string, section: string | null = null): string {
    const params = new URLSearchParams({ [VIEW_PARAM]: 'menu' });

    if (section) {
        params.set(SECTION_PARAM, section);
    }

    return `${homeHref}?${params.toString()}`;
}

/**
 * The footer tabs of a phone shell (user, 2026-12-22, from the user's mock-up):
 * Beranda · Aktivitas · Semua Menu (the raised round button in the middle) ·
 * Persetujuan · Profil. Persetujuan is the approvers' tab (Team Leader,
 * Koordinator, Project Leader, Super Admin); the roles that approve nothing
 * (Operator, Staf, Pegawai UP) get Absen in that place. Aktivitas is the
 * account's own Riwayat — for the Super Admin, every user's activity log.
 */
export function useMobileTabs(resolved: ResolvedMobileModule): MobileTab[] {
    const auth = usePage().props.auth as Auth;
    const attendancePending = useAttendancePending();
    const { menus, module } = resolved;
    const isSuperAdmin = module.key === 'super-admin';
    const isApprover = isSuperAdmin || auth.approvals != null;
    const byKey = (key: string): MobileMenu | undefined =>
        menus.find((menu) => menu.key === key);
    const activityLogs = isSuperAdmin ? byKey('sa-activity-logs') : undefined;
    const presensi = byKey('presensi');

    const tabs: MobileTab[] = [
        {
            key: 'beranda',
            label: 'Beranda',
            icon: House,
            href: module.homeHref,
            components: [],
            homeView: 'beranda',
        },
        {
            key: 'aktivitas',
            label: 'Aktivitas',
            icon: ClipboardList,
            href: activityLogs?.href ?? RIWAYAT_HREF,
            components: [activityLogs?.component ?? 'riwayat/index'],
        },
        {
            key: 'menu',
            label: 'Semua Menu',
            icon: LayoutGrid,
            href: menuViewHref(module.homeHref),
            components: [],
            homeView: 'menu',
            center: true,
        },
    ];

    if (isApprover) {
        tabs.push({
            key: 'persetujuan',
            label: 'Persetujuan',
            icon: BadgeCheck,
            href: byKey('sa-persetujuan')?.href ?? PERSETUJUAN_HREF,
            components: ['laporan/persetujuan', 'admin/persetujuan/index'],
            badge: auth.approvals ?? 0,
        });
    } else if (presensi) {
        tabs.push({
            key: 'absen',
            label: 'Absen',
            icon: Fingerprint,
            href: presensi.href,
            components: [presensi.component],
            badge: attendancePending ? 1 : 0,
        });
    }

    tabs.push({
        key: 'profil',
        label: 'Profil',
        icon: UserRound,
        href: PROFIL_HREF,
        components: ['settings/profile', 'settings/security'],
    });

    return tabs;
}

/** The tab the current page belongs to, or null on a page opened from a menu (no footer there). */
export function activeTabOf(
    tabs: MobileTab[],
    resolved: ResolvedMobileModule,
    component: string,
    url: string,
): MobileTab | null {
    if (resolved.isHome) {
        const { view, section } = homeViewOf(url);

        return (
            tabs.find(
                (tab) =>
                    tab.homeView === view &&
                    (tab.section ?? null) ===
                        (view === 'menu' ? section : null),
            ) ??
            tabs.find((tab) => tab.homeView === view && !tab.section) ??
            null
        );
    }

    return tabs.find((tab) => tab.components.includes(component)) ?? null;
}

/** How the screen moves to a tab: Semua Menu pops up, leaving it folds it back. */
function motionTo(tab: MobileTab, fromView: string | undefined): ShellMotion {
    if (tab.homeView === 'menu') {
        return 'open';
    }

    return fromView === 'menu' ? 'close' : 'tab';
}

/**
 * The phone shell's footer (the user's mock-up): a floating white bar with
 * rounded ends, Semua Menu as a raised blue round button in the middle, the
 * active tab in the brand blue with a short line under it, and a red number on
 * a tab while something there waits for the user (Persetujuan: reports &
 * requests to decide; Absen: 1 while an absen is owed). Only on the shell home
 * and the tab pages — a page opened from a menu keeps its own bottom bar
 * (Tambah / Simpan) and a back arrow instead.
 */
export function MobileBottomNav({
    tabs,
    active,
    onHomeView,
}: {
    tabs: MobileTab[];
    active: MobileTab | null;
    /** On the shell home: switch its view without a server round trip. */
    onHomeView?: (tab: MobileTab) => void;
}) {
    return (
        <nav
            aria-label="Navigasi utama"
            data-shell-nav
            className="pointer-events-none fixed inset-x-0 bottom-0 z-30 px-3 pb-[max(env(safe-area-inset-bottom),10px)]"
        >
            <ul
                className="pointer-events-auto mx-auto grid h-[66px] max-w-xl rounded-[26px] bg-background/95 shadow-[0_10px_30px_-12px_rgba(15,60,100,0.35)] ring-1 ring-slate-900/[0.06] backdrop-blur"
                style={{
                    gridTemplateColumns: `repeat(${tabs.length}, minmax(0, 1fr))`,
                }}
            >
                {tabs.map((tab) => {
                    const isActive = active?.key === tab.key;
                    const Icon = tab.icon;
                    const onClick =
                        tab.homeView && onHomeView
                            ? (event: MouseEvent) => {
                                  event.preventDefault();
                                  onHomeView(tab);
                              }
                            : undefined;
                    const badge =
                        tab.badge != null && tab.badge > 0 ? (
                            <span className="absolute -top-1.5 left-3.5 min-w-[18px] rounded-full bg-red-600 px-1 text-center text-[10.5px] leading-[18px] font-semibold text-white tabular-nums ring-2 ring-background">
                                {tab.badge > 99 ? '99+' : tab.badge}
                            </span>
                        ) : null;

                    return (
                        <li key={tab.key} className="min-w-0">
                            <Link
                                href={tab.href}
                                onClick={onClick}
                                prefetch={tab.homeView ? false : true}
                                viewTransition={
                                    SHELL_MOTION[
                                        motionTo(tab, active?.homeView)
                                    ]
                                }
                                aria-current={isActive ? 'page' : undefined}
                                aria-label={tab.label}
                                className={cn(
                                    'relative flex h-full flex-col items-center justify-end gap-1 pb-2.5 outline-none [-webkit-tap-highlight-color:transparent] active:opacity-80',
                                    isActive
                                        ? 'text-[#1584c6]'
                                        : 'text-slate-500',
                                )}
                            >
                                {tab.center ? (
                                    <span
                                        className={cn(
                                            'absolute -top-5 flex size-[52px] items-center justify-center rounded-full bg-[#1584c6] text-white shadow-[0_8px_18px_-8px_rgba(21,132,198,0.75)] ring-4 ring-muted/90 transition-transform',
                                            isActive && 'scale-105',
                                        )}
                                    >
                                        <Icon
                                            className="size-6"
                                            strokeWidth={2}
                                        />
                                    </span>
                                ) : (
                                    <span className="relative">
                                        <Icon
                                            className="size-[22px]"
                                            strokeWidth={isActive ? 2.2 : 1.8}
                                        />
                                        {badge}
                                    </span>
                                )}
                                <span
                                    className={cn(
                                        'px-0.5 text-[11px] leading-none whitespace-nowrap',
                                        !tab.center && 'max-w-full truncate',
                                        isActive || tab.center
                                            ? 'font-semibold'
                                            : 'font-medium',
                                        tab.center && 'text-[#1584c6]',
                                    )}
                                >
                                    {tab.label}
                                </span>
                                {isActive && !tab.center && (
                                    <span
                                        className="absolute bottom-1 h-[3px] w-6 rounded-full bg-[#1584c6]"
                                        aria-hidden
                                    />
                                )}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}

/** Switches the shell home to a view (Beranda / Semua Menu / Laporan) on the client: no server request. */
export function goToHomeView(tab: MobileTab, currentUrl: string): void {
    if (tab.href === currentUrl) {
        window.scrollTo({ top: 0, behavior: 'smooth' });

        return;
    }

    // Inertia scrolls to the top with the new view, so the old one leaves from where it was.
    router.push({
        url: tab.href,
        preserveScroll: false,
        preserveState: false,
        viewTransition:
            SHELL_MOTION[motionTo(tab, homeViewOf(currentUrl).view)],
    });
}
