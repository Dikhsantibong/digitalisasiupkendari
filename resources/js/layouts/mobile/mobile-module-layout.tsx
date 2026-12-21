import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    BadgeCheck,
    ChevronRight,
    Menu,
    Search,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { ReviewPeriodBar } from '@/components/mobile/review-period-bar';
import { CoordinatorScheduleBanner } from '@/components/notifications/coordinator-schedule-banner';
import { NotificationBell } from '@/components/notifications/notification-bell';
import { TodayScheduleCard } from '@/components/notifications/schedule-tasks';
import { AttendanceAlertBanner } from '@/components/operator/attendance-alert-banner';
import {
    FingerprintPending,
    useAttendancePending,
} from '@/components/operator/attendance-pending';
import { LogsheetAlertBanner } from '@/components/operator/logsheet-alert-banner';
import { MutasiAlertBanner } from '@/components/operator/mutasi-alert-banner';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import {
    isReviewPeriodPage,
    MobileShellContext,
} from '@/hooks/use-mobile-module';
import type { ResolvedMobileModule } from '@/hooks/use-mobile-module';
import {
    MOBILE_MENU_GROUPS,
    mobileGroupHomeLabel,
} from '@/layouts/mobile/types';
import type { MobileMenu, MobileMenuGroup } from '@/layouts/mobile/types';
import { cn } from '@/lib/utils';
import type { Auth } from '@/types';

const DATE_FORMAT = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

/** How long the splash stays on the first load of a session, in ms. */
const SPLASH_MS = 600;
const SPLASH_KEY = 'mobile-shell-splash-shown';

/** A menu grid needs the search box and section filter from this many menus. */
const FILTER_FROM = 9;

/**
 * Full-screen loading shown while the phone layout starts, so the desktop
 * page (the dashboard and its charts) never flashes on a phone.
 */
export function MobileSplash() {
    return (
        <div className="fixed inset-0 z-50 flex flex-col items-center justify-center gap-5 bg-background">
            <div className="rounded-2xl bg-white p-3 shadow-sm ring-1 ring-border">
                <img
                    src="/logo/sidebar-logo.png"
                    alt="PLN Nusantara Power"
                    className="h-10 w-auto"
                />
            </div>
            <div className="size-8 animate-spin rounded-full border-[3px] border-primary/20 border-t-primary" />
            <p className="text-[13px] font-medium text-muted-foreground">
                Menyiapkan menu…
            </p>
        </div>
    );
}

/**
 * The account menu of the phone shell: a hamburger button (visible on the blue
 * header and on the white top bar alike) with the user and Log out — no
 * Settings for the field roles.
 */
function UserButton({ onDark = false }: { onDark?: boolean }) {
    const auth = usePage().props.auth as Auth;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                className={cn(
                    'flex size-10 items-center justify-center rounded-xl outline-none focus-visible:ring-2 focus-visible:ring-ring active:scale-95',
                    onDark
                        ? 'bg-white/15 text-white ring-1 ring-white/25'
                        : 'bg-muted text-foreground',
                )}
                aria-label="Menu akun"
            >
                <Menu className="size-5" />
            </DropdownMenuTrigger>
            <DropdownMenuContent className="w-60" align="end">
                <UserMenuContent user={auth.user} />
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function MenuTile({ menu }: { menu: MobileMenu }) {
    const attendancePending = useAttendancePending();
    // Red dot on Absen while an absen is still owed by the Jadwal Shift.
    const Icon =
        menu.key === 'presensi' && attendancePending
            ? FingerprintPending
            : menu.icon;

    return (
        <Link
            href={menu.href}
            prefetch
            className="flex min-w-0 flex-col items-center gap-2 rounded-xl py-1.5 text-center transition outline-none focus-visible:ring-2 focus-visible:ring-ring active:scale-95 active:bg-muted/70"
            title={menu.title}
        >
            <span
                className={cn(
                    'flex size-12 shrink-0 items-center justify-center rounded-2xl',
                    menu.tone,
                )}
            >
                <Icon className="size-[22px]" strokeWidth={1.8} />
            </span>
            <span className="line-clamp-2 w-full text-[11px] leading-[1.3] font-medium tracking-[-0.01em] [overflow-wrap:anywhere] hyphens-auto text-foreground max-[370px]:text-[10.5px]">
                {menu.short ?? menu.title}
            </span>
        </Link>
    );
}

function MenuGrid({ menus }: { menus: MobileMenu[] }) {
    return (
        <div className="grid grid-cols-4 gap-x-0.5 gap-y-3">
            {menus.map((menu) => (
                <MenuTile key={menu.key} menu={menu} />
            ))}
        </div>
    );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="flex flex-col gap-3 rounded-2xl border border-border/60 bg-card px-2 pt-3.5 pb-3 max-[370px]:px-1">
            <h2 className="px-1.5 text-[12px] font-semibold tracking-[0.06em] text-muted-foreground uppercase">
                {title}
            </h2>
            {children}
        </section>
    );
}

function MobileHome({ resolved }: { resolved: ResolvedMobileModule }) {
    const auth = usePage().props.auth as Auth;
    const roleLabel = auth.roles.map((role) => role.display_name).join(', ');
    const [query, setQuery] = useState('');
    const [section, setSection] = useState<MobileMenuGroup | 'all'>('all');

    const sections = useMemo(
        () =>
            MOBILE_MENU_GROUPS.map((group) => ({
                key: group.key,
                // A multi-module shell: the more descriptive of the two names (never a bare "Jadwal").
                label: resolved.module.fullGroupLabels
                    ? [group.label, mobileGroupHomeLabel(group)].sort(
                          (a, b) => b.length - a.length,
                      )[0]
                    : mobileGroupHomeLabel(group),
                menus: resolved.menus.filter(
                    (menu) => menu.group === group.key,
                ),
            })).filter((group) => group.menus.length > 0),
        [resolved.menus, resolved.module.fullGroupLabels],
    );
    const withFilters = resolved.menus.length >= FILTER_FROM;
    const featured = (resolved.module.featured ?? [])
        .map((key) => resolved.menus.find((menu) => menu.key === key))
        .filter((menu): menu is MobileMenu => menu !== undefined);
    const search = query.trim().toLowerCase();
    const results =
        search === ''
            ? []
            : resolved.menus.filter((menu) =>
                  `${menu.title} ${menu.short ?? ''} ${menu.description}`
                      .toLowerCase()
                      .includes(search),
              );
    const shown =
        section === 'all'
            ? sections
            : sections.filter((group) => group.key === section);

    return (
        <div className="flex flex-col gap-4 px-4 pt-4 pb-8">
            <Head title={resolved.module.title} />
            <header className="flex items-center justify-between gap-3 rounded-2xl bg-linear-to-br from-[#0b6aa2] to-[#085a8c] px-4 py-3.5 text-white shadow-sm">
                <div className="min-w-0">
                    <h1 className="truncate text-[18px] leading-tight font-semibold">
                        Halo, {auth.user.name.split(' ')[0]}
                    </h1>
                    <p className="mt-0.5 line-clamp-2 text-[12.5px] leading-snug text-white/80">
                        {roleLabel ? `${roleLabel} · ` : ''}
                        {DATE_FORMAT.format(new Date())}
                    </p>
                </div>
                <div className="flex shrink-0 items-center gap-2">
                    <NotificationBell variant="onDark" />
                    <UserButton onDark />
                </div>
            </header>

            {/* The absen still owed by the user's Jadwal Shift: visible right on the mobile home screen. */}
            <AttendanceAlertBanner className="mx-0 mt-0 rounded-2xl p-3.5 shadow-sm" />

            {/* The logsheet reading hours still to fill while on duty (user, 2026-12-11). */}
            <LogsheetAlertBanner className="mx-0 mt-0 rounded-2xl p-3.5 shadow-sm" />

            {/* Operator on shift (all operators since 2026-12-21): hand over the Lembar Mutasi, from 1 hour before the shift ends. */}
            <MutasiAlertBanner className="mx-0 mt-0 rounded-2xl p-3.5 shadow-sm" />

            {/* Koordinator: alert when monthly schedules in their division are still uncreated. */}
            <CoordinatorScheduleBanner className="mx-0 mt-0 rounded-2xl p-3.5 shadow-sm" />

            {/* Today's personal / regu schedule tasks for the signed-in user. */}
            <TodayScheduleCard variant="mobile" />

            {/* Approvers (Team Leader, Koordinator, Project Leader): what waits for their decision. */}
            {auth.approvals != null && (
                <Link
                    href="/persetujuan"
                    className={cn(
                        'flex items-center gap-3 rounded-2xl border px-4 py-3 shadow-sm active:bg-muted',
                        auth.approvals > 0
                            ? 'border-primary/30 bg-primary/5'
                            : 'border-border bg-card',
                    )}
                >
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <BadgeCheck className="size-5" />
                    </span>
                    <span className="min-w-0 flex-1">
                        <span className="block text-[15px] font-semibold text-foreground">
                            Persetujuan
                        </span>
                        <span className="block text-[12.5px] text-muted-foreground">
                            {auth.isSuperAdmin
                                ? auth.approvals > 0
                                    ? `${auth.approvals} menunggu di seluruh unit · riwayat`
                                    : 'Pantau persetujuan & riwayatnya'
                                : auth.approvals > 0
                                  ? `${auth.approvals} menunggu keputusan Anda`
                                  : 'Tidak ada yang menunggu keputusan Anda'}
                        </span>
                    </span>
                    {auth.approvals > 0 && (
                        <span className="rounded-full bg-primary px-2 py-0.5 text-[12px] font-semibold text-primary-foreground tabular-nums">
                            {auth.approvals}
                        </span>
                    )}
                    <ChevronRight className="size-4 text-muted-foreground" />
                </Link>
            )}

            {/* Super Admin: the review pages as large cards on top (user, 2026-12-11). */}
            {featured.length > 0 && search === '' && (
                <section className="flex flex-col gap-2">
                    <h2 className="px-1 text-[13px] font-semibold text-foreground">
                        Mulai Review
                    </h2>
                    <div className="grid grid-cols-1 gap-2 min-[400px]:grid-cols-2">
                        {featured.map((menu) => (
                            <Link
                                key={menu.key}
                                href={menu.href}
                                className="flex items-center gap-3 rounded-2xl border border-border bg-card px-3.5 py-3 shadow-sm active:bg-muted"
                            >
                                <span
                                    className={cn(
                                        'flex size-10 shrink-0 items-center justify-center rounded-xl',
                                        menu.tone,
                                    )}
                                >
                                    <menu.icon className="size-5" />
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block text-[14px] leading-tight font-semibold text-foreground">
                                        {menu.title}
                                    </span>
                                    <span className="mt-0.5 line-clamp-2 block text-[12px] leading-snug text-muted-foreground">
                                        {menu.description}
                                    </span>
                                </span>
                                <ChevronRight className="size-4 shrink-0 text-muted-foreground" />
                            </Link>
                        ))}
                    </div>
                </section>
            )}

            {resolved.menus.length === 0 ? (
                <p className="rounded-2xl border border-dashed border-border p-6 text-center text-[13px] text-muted-foreground">
                    Belum ada menu yang dapat Anda akses.
                </p>
            ) : (
                <>
                    {withFilters && (
                        <div className="sticky top-[var(--impersonation-h,0px)] z-20 -mx-4 flex flex-col gap-3 bg-muted/40 px-4 py-2 backdrop-blur-md">
                            <label className="flex h-11 items-center gap-2.5 rounded-xl border border-border/70 bg-card px-3.5 focus-within:border-primary/50 focus-within:ring-2 focus-within:ring-primary/15">
                                <Search className="size-[18px] shrink-0 text-muted-foreground" />
                                <input
                                    value={query}
                                    onChange={(e) => setQuery(e.target.value)}
                                    placeholder="Cari menu..."
                                    className="min-w-0 flex-1 bg-transparent text-[14px] outline-none placeholder:text-muted-foreground"
                                />
                                {query && (
                                    <button
                                        type="button"
                                        onClick={() => setQuery('')}
                                        aria-label="Hapus pencarian"
                                        className="-mr-1 flex size-8 items-center justify-center rounded-lg active:bg-muted"
                                    >
                                        <X className="size-4 text-muted-foreground" />
                                    </button>
                                )}
                            </label>
                            {search === '' && sections.length > 1 && (
                                // Only this strip scrolls sideways; the next chip peeks in as the cue.
                                <div className="-mx-4 flex [scrollbar-width:none] gap-2 overflow-x-auto overscroll-x-contain px-4 [&::-webkit-scrollbar]:hidden">
                                    {[
                                        {
                                            key: 'all' as const,
                                            label: 'Semua',
                                            count: resolved.menus.length,
                                        },
                                        ...sections.map((group) => ({
                                            key: group.key,
                                            label: group.label,
                                            count: group.menus.length,
                                        })),
                                    ].map((chip) => (
                                        <button
                                            key={chip.key}
                                            type="button"
                                            onClick={() => setSection(chip.key)}
                                            aria-pressed={section === chip.key}
                                            className={cn(
                                                'flex h-9 shrink-0 items-center gap-1.5 rounded-full border px-3.5 text-[13px] font-medium whitespace-nowrap transition active:scale-95',
                                                section === chip.key
                                                    ? 'border-primary bg-primary text-primary-foreground'
                                                    : 'border-border/70 bg-card text-foreground',
                                            )}
                                        >
                                            {chip.label}
                                            <span
                                                className={cn(
                                                    'text-[12px] tabular-nums',
                                                    section === chip.key
                                                        ? 'opacity-80'
                                                        : 'text-muted-foreground',
                                                )}
                                            >
                                                {chip.count}
                                            </span>
                                        </button>
                                    ))}
                                    <span
                                        className="w-px shrink-0"
                                        aria-hidden
                                    />
                                </div>
                            )}
                        </div>
                    )}

                    {search !== '' ? (
                        results.length === 0 ? (
                            <p className="py-6 text-center text-[13px] text-muted-foreground">
                                Tidak ada menu "{query}".
                            </p>
                        ) : (
                            <Section
                                title={`Hasil pencarian · ${results.length}`}
                            >
                                <MenuGrid menus={results} />
                            </Section>
                        )
                    ) : (
                        <>
                            {shown.map((group) => (
                                <Section key={group.key} title={group.label}>
                                    <MenuGrid menus={group.menus} />
                                </Section>
                            ))}
                        </>
                    )}
                </>
            )}

            <div className="mt-1 flex items-center justify-center">
                <img
                    src="/logo/sidebar-logo.png"
                    alt="PLN Nusantara Power"
                    className="h-6 w-auto opacity-60"
                />
            </div>
        </div>
    );
}

/**
 * Phone-only shell for a registered module (see `layouts/mobile/modules.ts`):
 * no sidebar, no app header. The module's home shows a compact, searchable
 * menu grid; its pages get a slim top bar with a back button.
 */
export default function MobileModuleLayout({
    resolved,
    children,
}: {
    resolved: ResolvedMobileModule;
    children: ReactNode;
}) {
    const { component } = usePage();
    // A short splash on the first load of a session, while the phone layout settles.
    const [booting, setBooting] = useState(() => {
        try {
            return window.sessionStorage.getItem(SPLASH_KEY) === null;
        } catch {
            return false;
        }
    });

    useEffect(() => {
        if (!booting) {
            return;
        }

        const timer = window.setTimeout(() => {
            setBooting(false);

            try {
                window.sessionStorage.setItem(SPLASH_KEY, '1');
            } catch {
                // Private mode: the splash simply shows again next time.
            }
        }, SPLASH_MS);

        return () => window.clearTimeout(timer);
    }, [booting]);

    if (booting) {
        return <MobileSplash />;
    }

    return (
        <MobileShellContext.Provider value={true}>
            <div className="min-h-dvh bg-muted/40">
                {resolved.isHome ? (
                    <MobileHome resolved={resolved} />
                ) : (
                    <>
                        <header className="sticky top-[var(--impersonation-h,0px)] z-30 flex h-14 items-center gap-2 border-b border-border bg-background/95 px-2 backdrop-blur">
                            <Link
                                href={resolved.backHref}
                                className="flex size-10 items-center justify-center rounded-full text-foreground active:bg-muted"
                                aria-label="Kembali"
                            >
                                <ArrowLeft className="size-5" />
                            </Link>
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-[15px] leading-tight font-semibold text-foreground">
                                    {resolved.title}
                                </p>
                                <p className="truncate text-[11px] text-muted-foreground">
                                    {MOBILE_MENU_GROUPS.find(
                                        (group) =>
                                            group.key ===
                                            resolved.current?.group,
                                    )?.label ?? resolved.module.title}
                                </p>
                            </div>
                            <div className="flex items-center gap-1.5 pr-1">
                                <NotificationBell variant="muted" />
                                <UserButton />
                            </div>
                        </header>
                        {/* Super Admin: pick any unit & period for the input pages under review (user, 2026-12-11). */}
                        {resolved.module.key === 'super-admin' &&
                            isReviewPeriodPage(component) && (
                                <ReviewPeriodBar />
                            )}
                        <main className="flex flex-col pb-24">{children}</main>
                    </>
                )}
            </div>
        </MobileShellContext.Provider>
    );
}
