import type { LucideIcon } from 'lucide-react';
import type { MenuFill } from '@/lib/menu-fill';

/**
 * The sections of the phone card menu, in display order. `home` is the shorter
 * heading on the phone home (a shell holds one module, so "Jadwal" is enough);
 * `label` stays the full name for the page top bar and the desktop sidebar.
 */
export const MOBILE_MENU_GROUPS = [
    // Super Admin phone shell (user, 2026-12-11): review first, then the laporan.
    { key: 'sa-review', label: 'Review Input & Laporan' },
    { key: 'sa-laporan', label: 'Laporan Semua Modul' },
    { key: 'umum', label: 'Umum' },
    { key: 'monitoring', label: 'Monitoring' },
    // Project Leader: one Laporan page & the SLA gabungan (like its desktop sidebar).
    { key: 'pl-laporan', label: 'Laporan & SLA' },
    { key: 'pl-input', label: 'Input Project Leader' },
    // The field roles' phone menu: the regular inputs (Laporan Project) apart from the Pengusahaan ones.
    {
        key: 'operasi',
        label: 'Input Laporan Project Operasi',
        home: 'Input Laporan Project',
    },
    { key: 'opu-input', label: 'Input Laporan Operasi' },
    {
        key: 'opu-bbm',
        label: 'Operasi · Bahan Bakar',
        home: 'Operasi · Bahan Bakar',
    },
    {
        key: 'opu-pelumas',
        label: 'Operasi · Pelumas',
        home: 'Operasi · Pelumas',
    },
    { key: 'opu-kwh', label: 'Operasi · kWh', home: 'Operasi · kWh' },
    {
        key: 'opu-rekap',
        label: 'Operasi · Rekap',
        home: 'Operasi · Rekap',
    },
    { key: 'op-jadwal', label: 'Jadwal Operasi', home: 'Jadwal' },
    // An input section is named after the report it fills (user, 2026-12-30): `opp-` / `harp-` / `k3p-` = Laporan Project.
    {
        key: 'opp-input',
        label: 'Input Laporan Project Operasi',
        home: 'Input Laporan Project',
    },
    { key: 'op-input', label: 'Input Laporan Operasi' },
    { key: 'op-bbm', label: 'Bahan Bakar Operasi', home: 'Bahan Bakar' },
    { key: 'op-pelumas', label: 'Pelumas Operasi', home: 'Pelumas' },
    { key: 'op-kwh', label: 'kWh Operasi', home: 'kWh' },
    { key: 'op-rekap', label: 'Rekap Operasi', home: 'Rekap' },
    { key: 'op-formulir', label: 'Berita Acara Operasi', home: 'Berita Acara' },
    { key: 'op-laporan', label: 'Laporan Operasi' },
    { key: 'har-jadwal', label: 'Jadwal Pemeliharaan', home: 'Jadwal' },
    {
        key: 'harp-input',
        label: 'Input Laporan Project Pemeliharaan',
        home: 'Input Laporan Project',
    },
    { key: 'har-input', label: 'Input Laporan Pemeliharaan' },
    { key: 'har-formulir', label: 'Formulir Pemeliharaan' },
    { key: 'har-laporan', label: 'Laporan Pemeliharaan' },
    { key: 'laporan-project', label: 'Laporan Project' },
    { key: 'k3p-jadwal', label: 'Jadwal K3 & Lingkungan', home: 'Jadwal' },
    {
        key: 'k3p-input',
        label: 'Input Laporan Project K3',
        home: 'Input Laporan Project',
    },
    {
        key: 'k3p-formulir',
        label: 'Formulir Laporan Project K3',
        home: 'Formulir Laporan Project',
    },
    { key: 'k3p-laporan', label: 'Monitoring & Laporan K3' },
    { key: 'k3-input', label: 'Input Laporan K3' },
    { key: 'k3-formulir', label: 'Formulir Laporan K3' },
    { key: 'k3-laporan', label: 'Laporan K3 & Keamanan' },
    // Super Admin: the K3 Pengusahaan (Akses 2) pages apart from the K3 Project ones of the same name.
    { key: 'sa-k3u-input', label: 'Input Laporan K3' },
    { key: 'sa-k3u-formulir', label: 'Formulir Laporan K3' },
    { key: 'log-jadwal', label: 'Jadwal Logistik & Gudang', home: 'Jadwal' },
    { key: 'log-input', label: 'Input Logistik & Gudang' },
    { key: 'log-laporan', label: 'Laporan Logistik & Gudang' },
    { key: 'pdm-jadwal', label: 'Jadwal PdM & MATLEV', home: 'Jadwal' },
    { key: 'pdm-input', label: 'Input PdM & MATLEV' },
    { key: 'pdm-formulir', label: 'Formulir PdM' },
    { key: 'pdm-laporan', label: 'Laporan PdM & MATLEV' },
    {
        key: 'ff-input',
        label: 'Input Project Fuel Facility',
        home: 'Input Project',
    },
    { key: 'upk-dashboard', label: 'Dashboard UP Kendari', home: 'Dashboard' },
    {
        key: 'upk-koordinator',
        label: 'Koordinator Project UP Kendari',
        home: 'Koordinator Project',
    },
    // Tim CBM PDM (user, 2026-12-29): the jadwal, input, formulir & laporan of UP Kendari.
    { key: 'upk-jadwal', label: 'Tim CBM PDM · Jadwal' },
    { key: 'upk-project', label: 'Tim CBM PDM · Input Project' },
    { key: 'upk-formulir', label: 'Tim CBM PDM · Formulir' },
    { key: 'upk-laporan', label: 'Tim CBM PDM · Laporan' },
] as const;

export type MobileMenuGroup = (typeof MOBILE_MENU_GROUPS)[number]['key'];

/** Heading of a section on the phone home. */
export function mobileGroupHomeLabel(
    group: (typeof MOBILE_MENU_GROUPS)[number],
): string {
    return 'home' in group ? group.home : group.label;
}

export type MobileMenu = {
    key: string;
    group: MobileMenuGroup;
    title: string;
    /** Short label for the menu tile; falls back to the title. */
    short?: string;
    description: string;
    icon: LucideIcon;
    /** Tailwind classes for the icon tile, e.g. `bg-sky-500/10 text-sky-600`. */
    tone: string;
    href: string;
    /** Page component the menu opens, used to title the shell's top bar. */
    component: string;
    /** Shown only when the user holds one of these permissions (set per role in Role & Akses). */
    permission: string | string[];
    /** When set, shown only when the user holds one of these role names (presentation; server enforces access). */
    roles?: string[];
    /**
     * For a module page opened to field staff: the permission of the roles
     * that already reach it from their own module menu. The desktop sidebar
     * lists the page as a field menu only for users without it.
     */
    coveredBy?: string | string[];
    /** What must be typed on the page and what fills itself: a word under the tile (lib/menu-fill.ts). */
    fill?: MenuFill;
};

export type MobileModule = {
    key: string;
    enabled: boolean;
    title: string;
    subtitle: string;
    /** Role names that get this shell on a phone (presentation only; the server still authorises every route). */
    roles: string[];
    /** Pages that are replaced by the card menu on a phone, e.g. the post-login dashboard. */
    homeComponents: string[];
    /** Home URL the shell's back button returns to. */
    homeHref: string;
    menus: MobileMenu[];
    /**
     * A shell spanning several modules (Project Leader): its home shows each
     * section's full name ("Jadwal Operasi") instead of the short one ("Jadwal").
     */
    fullGroupLabels?: boolean;
    /**
     * Every page the account opens stays in the shell on a phone, not only the
     * menu pages (Project Leader, user 2026-11-26: "layout mobile di seluruh
     * halamannya") — a page outside the menus is titled by its last breadcrumb
     * and its back arrow goes to the breadcrumb before it.
     */
    allPages?: boolean;
    /**
     * With `allPages`: a back arrow that would go to one of these paths goes
     * to the menu page of `component` instead (the Project Leader opens the
     * report documents from its one Laporan page, not the per-module ones).
     */
    backTo?: { paths: RegExp; component: string };
    /** Menu keys shown as large cards on top of the home (Super Admin review). */
    featured?: string[];
};
