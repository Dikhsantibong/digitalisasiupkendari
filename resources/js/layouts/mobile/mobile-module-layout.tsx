import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronRight,
    LayoutGrid,
    Menu,
    Search,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { BerandaSummary } from '@/components/mobile/beranda-summary';
import { HeroMascot, STILL_SRC } from '@/components/mobile/hero-mascot';
import { ReviewPeriodBar } from '@/components/mobile/review-period-bar';
import { CoordinatorScheduleBanner } from '@/components/notifications/coordinator-schedule-banner';
import { CustomNotificationPanels } from '@/components/notifications/custom-notification-panels';
import { NotificationBell } from '@/components/notifications/notification-bell';
import { ProfileCompletionBanner } from '@/components/notifications/profile-completion-banner';
import { ReportSubmissionBanner } from '@/components/notifications/report-submission-banner';
import { TodayScheduleCard } from '@/components/notifications/schedule-tasks';
import { AttendanceAlertBanner } from '@/components/operator/attendance-alert-banner';
import {
    FingerprintPending,
    useAttendancePending,
} from '@/components/operator/attendance-pending';
import { LogsheetAlertBanner } from '@/components/operator/logsheet-alert-banner';
import { MutasiAlertBanner } from '@/components/operator/mutasi-alert-banner';
import { PlnLogo } from '@/components/pln-logo';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import {
    isReviewPeriodPage,
    isReviewUnitPage,
    MobileShellContext,
} from '@/hooks/use-mobile-module';
import type { ResolvedMobileModule } from '@/hooks/use-mobile-module';
import {
    activeTabOf,
    goToHomeView,
    homeViewOf,
    isLaporanGroup,
    MobileBottomNav,
    useMobileTabs,
} from '@/layouts/mobile/bottom-nav';
import type { MobileTab } from '@/layouts/mobile/bottom-nav';
import {
    MOBILE_MENU_GROUPS,
    mobileGroupHomeLabel,
} from '@/layouts/mobile/types';
import type { MobileMenu, MobileMenuGroup } from '@/layouts/mobile/types';
import { keepImage } from '@/lib/keep-image';
import { MENU_FILL_KINDS } from '@/lib/menu-fill';
import type { MenuFill } from '@/lib/menu-fill';
import { installPressFeedback } from '@/lib/press-feedback';
import { isShellMoving, SHELL_MOTION } from '@/lib/shell-motion';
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
 * Home header panel of the phone shell (user's mock-up, 2026-12-22): brand
 * blue with the user's pattern (batik clouds, circuit, towers) behind, the
 * animated PLN worker on the right, frosted glass on its two buttons, and the
 * menu search inside the panel. Assets in public/images/mobile (compressed).
 */
const HEADER_BLUE = 'bg-[#1d63b8]';
const HEADER_PATTERN = '/images/mobile/header-pattern.webp';
const ON_HERO_BUTTON =
    'bg-white/10 text-white ring-1 ring-white/20 backdrop-blur-md';

/**
 * Full-screen loading shown while the phone layout starts, so the desktop
 * page (the dashboard and its charts) never flashes on a phone.
 */
export function MobileSplash() {
    return (
        <div className="fixed inset-0 z-50 flex flex-col items-center justify-center gap-5 bg-background">
            <div className="rounded-2xl bg-white p-3 shadow-sm ring-1 ring-border">
                <PlnLogo className="h-10 w-auto" />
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
                    onDark ? ON_HERO_BUTTON : 'bg-muted text-foreground',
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

/** Delay of the n-th tile's entrance pop (capped, so a long list does not wait). */
const popDelay = (order: number) => `${80 + Math.min(order, 12) * 35}ms`;

function MenuTile({
    menu,
    popOrder,
}: {
    menu: MobileMenu;
    /** Beranda (user, 2026-12-22): the icon pops in, n-th in line. */
    popOrder?: number;
}) {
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
            viewTransition={SHELL_MOTION.page}
            className="flex min-w-0 flex-col items-center gap-2 rounded-xl py-1.5 text-center transition outline-none [-webkit-tap-highlight-color:transparent] focus-visible:ring-2 focus-visible:ring-ring active:scale-95 active:bg-muted/70"
            title={menu.title}
        >
            <span
                className={cn(
                    'flex size-12 shrink-0 items-center justify-center rounded-2xl',
                    menu.tone,
                    popOrder !== undefined && 'motion-safe:animate-tile-pop',
                )}
                style={
                    popOrder === undefined
                        ? undefined
                        : { animationDelay: popDelay(popOrder) }
                }
            >
                <Icon className="size-[22px]" strokeWidth={1.8} />
            </span>
            <span
                className={cn(
                    'w-full text-[11px] leading-[1.3] font-medium tracking-[-0.01em] [overflow-wrap:anywhere] hyphens-auto text-foreground max-[370px]:text-[10.5px]',
                    popOrder !== undefined && 'motion-safe:animate-tile-fade',
                )}
                style={
                    popOrder === undefined
                        ? undefined
                        : { animationDelay: popDelay(popOrder + 1) }
                }
            >
                <span className="line-clamp-2">{menu.short ?? menu.title}</span>
                {menu.fill && <FillWord fill={menu.fill} />}
            </span>
        </Link>
    );
}

/** Under a tile: whether the page must be filled in, fills itself, or only shows figures (user, 2026-12-30). */
function FillWord({ fill }: { fill: MenuFill }) {
    return (
        <span
            className={cn(
                'mt-0.5 block text-[10.5px] font-normal hyphens-none',
                fill.kind === 'isi'
                    ? 'text-amber-700 dark:text-amber-400'
                    : fill.kind === 'otomatis'
                      ? 'text-sky-700 dark:text-sky-400'
                      : 'text-muted-foreground',
            )}
        >
            {MENU_FILL_KINDS[fill.kind].short}
        </span>
    );
}

function MenuGrid({
    menus,
    popFrom,
}: {
    menus: MobileMenu[];
    /** Beranda only: pop the icons in on first show, starting at this place in line. */
    popFrom?: number;
}) {
    return (
        <div className="grid grid-cols-4 gap-x-0.5 gap-y-3">
            {menus.map((menu, index) => (
                <MenuTile
                    key={menu.key}
                    menu={menu}
                    popOrder={
                        popFrom === undefined ? undefined : popFrom + index
                    }
                />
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

/**
 * Umum menus that are shift inputs (Operator): first in Beranda's Akses Cepat.
 * The other Umum menus (Absensi, Izin & Tukar Shift, Resume, Feedback) stay in
 * the Umum section under it.
 */
const QUICK_UMUM = [
    'logsheet',
    'start-stop',
    'mutasi',
    'opname-bbm',
    'opname-pelumas',
    'opname-kwh',
];

/** Akses Cepat holds two rows of four. */
const QUICK_MAX = 8;

/** Groups holding a role's regular inputs (not jadwal, formulir, rekap or laporan). */
function isInputGroup(group: string): boolean {
    return group === 'operasi' || /(^|-)input$/.test(group);
}

/**
 * Beranda's "Akses Cepat" (user, 2026-12-22): the inputs the role fills most —
 * the shift inputs (Logsheet, Start Stop, Lembar Mutasi, Opname) first, then
 * its input menus in module order. The Super Admin, who reviews rather than
 * inputs, gets its "Mulai Review" cards instead.
 */
function quickMenusOf(resolved: ResolvedMobileModule): MobileMenu[] {
    if ((resolved.module.featured ?? []).length > 0) {
        return [];
    }

    const shift = QUICK_UMUM.map((key) =>
        resolved.menus.find((menu) => menu.key === key),
    ).filter((menu): menu is MobileMenu => menu !== undefined);
    const inputs = resolved.menus.filter(
        (menu) => isInputGroup(menu.group) && !shift.includes(menu),
    );

    return [...shift, ...inputs].slice(0, QUICK_MAX);
}

/** The menu sections of a shell, in MOBILE_MENU_GROUPS order. */
function useMenuSections(resolved: ResolvedMobileModule) {
    return useMemo(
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
}

function searchMenus(menus: MobileMenu[], query: string): MobileMenu[] {
    const search = query.trim().toLowerCase();

    return search === ''
        ? []
        : menus.filter((menu) =>
              `${menu.title} ${menu.short ?? ''} ${menu.description}`
                  .toLowerCase()
                  .includes(search),
          );
}

function SearchBox({
    query,
    onChange,
    className,
}: {
    query: string;
    onChange: (value: string) => void;
    className?: string;
}) {
    return (
        <label
            className={cn(
                'flex h-11 items-center gap-2.5 rounded-xl border border-border/70 bg-card px-3.5 text-foreground focus-within:border-primary/50 focus-within:ring-2 focus-within:ring-primary/15',
                className,
            )}
        >
            <Search className="size-[18px] shrink-0 text-muted-foreground" />
            <input
                value={query}
                onChange={(e) => onChange(e.target.value)}
                placeholder="Cari menu..."
                className="min-w-0 flex-1 bg-transparent text-[14px] outline-none placeholder:text-muted-foreground"
            />
            {query && (
                <button
                    type="button"
                    onClick={() => onChange('')}
                    aria-label="Hapus pencarian"
                    className="-mr-1 flex size-8 items-center justify-center rounded-lg active:bg-muted"
                >
                    <X className="size-4 text-muted-foreground" />
                </button>
            )}
        </label>
    );
}

function SearchResults({
    query,
    results,
}: {
    query: string;
    results: MobileMenu[];
}) {
    return results.length === 0 ? (
        <p className="py-6 text-center text-[13px] text-muted-foreground">
            Tidak ada menu "{query}".
        </p>
    ) : (
        <Section title={`Hasil pencarian · ${results.length}`}>
            <MenuGrid menus={results} />
        </Section>
    );
}

/**
 * The white top bar of the shell's pages. A page opened from a menu gets a back
 * arrow; a footer tab page (Riwayat, Persetujuan, Semua Menu …) does not.
 */
function ShellTopBar({
    title,
    subtitle,
    backHref,
}: {
    title: string;
    subtitle: string;
    backHref?: string;
}) {
    return (
        <header
            className={cn(
                'sticky top-[var(--impersonation-h,0px)] z-30 flex h-14 items-center gap-2 border-b border-border bg-background/95 pr-2 backdrop-blur',
                backHref ? 'pl-2' : 'pl-4',
            )}
        >
            {backHref && (
                <Link
                    href={backHref}
                    viewTransition={SHELL_MOTION.back}
                    className="flex size-10 items-center justify-center rounded-full text-foreground active:bg-muted"
                    aria-label="Kembali"
                >
                    <ArrowLeft className="size-5" />
                </Link>
            )}
            <div className="min-w-0 flex-1">
                <p className="truncate text-[15px] leading-tight font-semibold text-foreground">
                    {title}
                </p>
                <p className="truncate text-[11px] text-muted-foreground">
                    {subtitle}
                </p>
            </div>
            <div className="flex items-center gap-1.5 pr-1">
                <NotificationBell variant="muted" />
                <UserButton />
            </div>
        </header>
    );
}

/** The CSS entrance of a home view that no screen transition brings in. */
function useViewEntrance(): string {
    const [entrance] = useState(() =>
        isShellMoving() ? '' : 'motion-safe:animate-shell-in',
    );

    return entrance;
}

/** What needs the user now: absen, logsheet, mutasi, the own profile, the reports to submit, the coordinator's schedules. */
function HomeAlerts() {
    return (
        <>
            {/* What the Super Admin wrote himself on Pengaturan Notifikasi (user, 2026-12-29). */}
            <CustomNotificationPanels
                full
                className="mx-0 mt-0 rounded-2xl p-3.5 shadow-sm"
            />

            {/* The absen still owed by the user's Jadwal Shift: visible right on the mobile home screen. */}
            <AttendanceAlertBanner className="mx-0 mt-0 rounded-2xl p-3.5 shadow-sm" />

            {/* The logsheet reading hours still to fill while on duty (user, 2026-12-11). */}
            <LogsheetAlertBanner className="mx-0 mt-0 rounded-2xl p-3.5 shadow-sm" />

            {/* Operator on shift (all operators since 2026-12-21): hand over the Lembar Mutasi, from 1 hour before the shift ends. */}
            <MutasiAlertBanner className="mx-0 mt-0 rounded-2xl p-3.5 shadow-sm" />

            {/* The own data of Master Pegawai still to fill in (user, 2026-12-28). */}
            <ProfileCompletionBanner
                full
                className="mx-0 mt-0 rounded-2xl p-3.5 shadow-sm"
            />

            {/* Koordinator & Staf: the reports to submit, from the last date of the month (user, 2026-12-29). */}
            <ReportSubmissionBanner
                full
                className="mx-0 mt-0 rounded-2xl p-3.5 shadow-sm"
            />

            {/* Koordinator: alert when monthly schedules in their division are still uncreated. */}
            <CoordinatorScheduleBanner
                full
                className="mx-0 mt-0 rounded-2xl p-3.5 shadow-sm"
            />
        </>
    );
}

/**
 * Beranda (footer tab 1): the blue header (pattern, mascot, search inside), what
 * needs the user now, the dense summary (figures, today's tasks, activity
 * chart, missed tasks), Akses Cepat and Umum, then a link to every menu.
 */
function BerandaView({
    resolved,
    menuTab,
    onOpenMenu,
}: {
    resolved: ResolvedMobileModule;
    menuTab: MobileTab | undefined;
    onOpenMenu: (tab: MobileTab) => void;
}) {
    const auth = usePage().props.auth as Auth;
    const roleLabel = auth.roles.map((role) => role.display_name).join(', ');
    const [query, setQuery] = useState('');
    const withSearch = resolved.menus.length >= FILTER_FROM;
    const featured = (resolved.module.featured ?? [])
        .map((key) => resolved.menus.find((menu) => menu.key === key))
        .filter((menu): menu is MobileMenu => menu !== undefined);
    const quick = useMemo(() => quickMenusOf(resolved), [resolved]);
    const umum = resolved.menus.filter(
        (menu) => menu.group === 'umum' && !quick.includes(menu),
    );
    const results = searchMenus(resolved.menus, query);
    const entrance = useViewEntrance();

    return (
        <div className={cn('flex flex-col gap-4 px-4 pt-4 pb-28', entrance)}>
            <Head title={resolved.module.title} />
            <header
                className={cn(
                    'relative isolate overflow-hidden rounded-[22px] text-white shadow-[0_12px_26px_-16px_rgba(16,70,140,0.8)]',
                    HEADER_BLUE,
                )}
            >
                {/* The user's pattern; the left stays calmer so the name & search read well. */}
                <img
                    src={HEADER_PATTERN}
                    alt=""
                    aria-hidden
                    decoding="sync"
                    className="pointer-events-none absolute inset-0 -z-10 size-full object-cover object-[72%_45%] opacity-70"
                />
                <div
                    className="pointer-events-none absolute inset-0 -z-10 bg-[linear-gradient(90deg,#1b58aa_0%,rgba(29,99,184,0.75)_48%,rgba(29,99,184,0)_80%)]"
                    aria-hidden
                />
                <HeroMascot className="absolute -right-px -bottom-2 h-[160px] w-auto" />

                <div className="relative px-4 pt-3 pb-4">
                    <div className="flex items-center justify-between gap-3">
                        <span className="flex h-9 items-center rounded-xl bg-white px-2.5 shadow-sm">
                            <PlnLogo className="h-5 w-auto" />
                        </span>
                        <div className="flex shrink-0 items-center gap-2">
                            <NotificationBell variant="onDark" />
                            <UserButton onDark />
                        </div>
                    </div>
                    <div className="mr-[84px]">
                        <h1 className="mt-4 truncate text-[22px] leading-tight font-bold tracking-[-0.01em]">
                            Halo, {auth.user.name.split(' ')[0]}{' '}
                            <span aria-hidden>👋</span>
                        </h1>
                        <p className="mt-1 line-clamp-2 text-[12.5px] leading-snug text-sky-100">
                            {roleLabel ? `${roleLabel} · ` : ''}
                            {DATE_FORMAT.format(new Date())}
                        </p>
                    </div>
                    {withSearch && (
                        <SearchBox
                            query={query}
                            onChange={setQuery}
                            className="mt-4 mr-[84px] border-white/70 shadow-[0_6px_16px_-10px_rgba(8,40,90,0.6)]"
                        />
                    )}
                </div>
            </header>

            {query.trim() !== '' ? (
                <SearchResults query={query} results={results} />
            ) : (
                <>
                    <HomeAlerts />

                    {/* Dense part (user, 2026-12-22): figures, today's tasks, own activity chart, missed tasks. The Super Admin reviews instead. */}
                    {featured.length === 0 ? (
                        <BerandaSummary
                            today={<TodayScheduleCard variant="mobile" />}
                        />
                    ) : (
                        <TodayScheduleCard variant="mobile" />
                    )}

                    {/* Super Admin: the review pages as large cards on top (user, 2026-12-11). */}
                    {featured.length > 0 && (
                        <section className="flex flex-col gap-2">
                            <h2 className="px-1 text-[13px] font-semibold text-foreground">
                                Mulai Review
                            </h2>
                            <div className="grid grid-cols-1 gap-2 min-[400px]:grid-cols-2">
                                {featured.map((menu) => (
                                    <Link
                                        key={menu.key}
                                        href={menu.href}
                                        viewTransition={SHELL_MOTION.page}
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
                            {quick.length > 0 && (
                                <Section title="Akses Cepat">
                                    <MenuGrid menus={quick} popFrom={0} />
                                </Section>
                            )}
                            {umum.length > 0 && (
                                <Section title="Umum">
                                    <MenuGrid
                                        menus={umum}
                                        popFrom={quick.length}
                                    />
                                </Section>
                            )}
                            {menuTab && (
                                <Link
                                    href={menuTab.href}
                                    onClick={(event) => {
                                        event.preventDefault();
                                        onOpenMenu(menuTab);
                                    }}
                                    className="flex items-center gap-3 rounded-2xl border border-border/60 bg-card px-4 py-3.5 active:bg-muted"
                                >
                                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                        <LayoutGrid className="size-5" />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block text-[14px] font-semibold text-foreground">
                                            Semua menu
                                        </span>
                                        <span className="block text-[12.5px] text-muted-foreground">
                                            {resolved.menus.length} menu ·{' '}
                                            {
                                                new Set(
                                                    resolved.menus.map(
                                                        (menu) => menu.group,
                                                    ),
                                                ).size
                                            }{' '}
                                            bagian
                                        </span>
                                    </span>
                                    <ChevronRight className="size-4 text-muted-foreground" />
                                </Link>
                            )}
                        </>
                    )}
                </>
            )}
        </div>
    );
}

/**
 * Semua Menu (footer tab, also the Laporan tab of a shell with several
 * laporan menus): every menu in its sections, with the search and the section
 * chips sticking under the top bar.
 */
function MenuView({
    resolved,
    initialSection,
}: {
    resolved: ResolvedMobileModule;
    initialSection: string | null;
}) {
    const sections = useMenuSections(resolved);
    const [query, setQuery] = useState('');
    const [section, setSection] = useState<MobileMenuGroup | 'all'>(
        () =>
            sections.find((group) => group.key === initialSection)?.key ??
            'all',
    );
    const withSearch = resolved.menus.length >= FILTER_FROM;
    const results = searchMenus(resolved.menus, query);
    const shown =
        section === 'all'
            ? sections
            : sections.filter((group) => group.key === section);
    const title =
        section !== 'all' && isLaporanGroup(section) ? 'Laporan' : 'Semua Menu';
    const entrance = useViewEntrance();

    return (
        <div className={cn('pb-28', entrance)}>
            <Head title={title} />
            <ShellTopBar
                title={title}
                subtitle={`${resolved.module.title} · ${resolved.menus.length} menu`}
            />
            {(withSearch || sections.length > 1) && (
                <div className="sticky top-[calc(var(--impersonation-h,0px)+56px)] z-20 flex flex-col gap-2.5 border-b border-border/60 bg-muted/40 px-4 py-2.5 backdrop-blur-md">
                    {withSearch && (
                        <SearchBox query={query} onChange={setQuery} />
                    )}
                    {query.trim() === '' && sections.length > 1 && (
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
                            <span className="w-px shrink-0" aria-hidden />
                        </div>
                    )}
                </div>
            )}
            <div className="flex flex-col gap-4 px-4 pt-4">
                {resolved.menus.length === 0 ? (
                    <p className="rounded-2xl border border-dashed border-border p-6 text-center text-[13px] text-muted-foreground">
                        Belum ada menu yang dapat Anda akses.
                    </p>
                ) : query.trim() !== '' ? (
                    <SearchResults query={query} results={results} />
                ) : (
                    shown.map((group) => (
                        <Section key={group.key} title={group.label}>
                            <MenuGrid menus={group.menus} />
                        </Section>
                    ))
                )}
            </div>
        </div>
    );
}

/**
 * Phone-only shell for a registered module (see `layouts/mobile/modules.ts`):
 * no sidebar, no app header. A footer (bottom-nav.tsx) switches between
 * Beranda, Riwayat, Semua Menu and the role's own tabs; a page opened from a
 * menu gets a slim top bar with a back button instead of the footer.
 */
export default function MobileModuleLayout({
    resolved,
    children,
}: {
    resolved: ResolvedMobileModule;
    children: ReactNode;
}) {
    const { component, url } = usePage();
    const tabs = useMobileTabs(resolved);
    const activeTab = activeTabOf(tabs, resolved, component, url);
    const withFooter = resolved.isHome || activeTab !== null;
    const homeView = homeViewOf(url);
    const showHomeView = (tab: MobileTab) => goToHomeView(tab, url);
    // A short splash on the first load of a session, while the phone layout settles.
    const [booting, setBooting] = useState(() => {
        try {
            return window.sessionStorage.getItem(SPLASH_KEY) === null;
        } catch {
            return false;
        }
    });

    // The header pictures load behind the splash and stay ready for the next return to Beranda.
    // Every control of the phone shell answers the touch (lib/press-feedback.ts).
    useEffect(() => installPressFeedback(), []);

    useEffect(() => {
        keepImage(HEADER_PATTERN);
        keepImage(STILL_SRC);
    }, []);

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
                    homeView.view === 'menu' ? (
                        <MenuView
                            key={url}
                            resolved={resolved}
                            initialSection={homeView.section}
                        />
                    ) : (
                        <BerandaView
                            resolved={resolved}
                            menuTab={tabs.find((tab) => tab.key === 'menu')}
                            onOpenMenu={showHomeView}
                        />
                    )
                ) : (
                    <>
                        <ShellTopBar
                            title={resolved.title}
                            subtitle={[
                                resolved.current?.fill &&
                                    MENU_FILL_KINDS[resolved.current.fill.kind]
                                        .label,
                                MOBILE_MENU_GROUPS.find(
                                    (group) =>
                                        group.key === resolved.current?.group,
                                )?.label ?? resolved.module.title,
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                            backHref={
                                activeTab === null
                                    ? resolved.backHref
                                    : undefined
                            }
                        />
                        {/* Super Admin: pick any unit & period for the input pages under review (user, 2026-12-11). */}
                        {resolved.module.key === 'super-admin' &&
                            (isReviewPeriodPage(component) ||
                                isReviewUnitPage(component)) && (
                                <ReviewPeriodBar
                                    periodWhenMonthly={isReviewUnitPage(
                                        component,
                                    )}
                                />
                            )}
                        <main
                            data-shell-page={component}
                            className={cn(
                                'flex flex-col',
                                withFooter ? 'pb-28' : 'pb-24',
                            )}
                        >
                            {children}
                        </main>
                    </>
                )}
                {withFooter && (
                    <MobileBottomNav
                        tabs={tabs}
                        active={activeTab}
                        onHomeView={resolved.isHome ? showHomeView : undefined}
                    />
                )}
            </div>
        </MobileShellContext.Provider>
    );
}
