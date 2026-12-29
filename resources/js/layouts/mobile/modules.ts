import { FUEL_FACILITY_MENUS } from '@/layouts/mobile/menus/fuel-facility';
import { HAR_PENGUSAHAAN_MENUS } from '@/layouts/mobile/menus/har-pengusahaan';
import { HAR_PROJECT_MENUS } from '@/layouts/mobile/menus/har-project';
import { K3_PENGUSAHAAN_MENUS } from '@/layouts/mobile/menus/k3-pengusahaan';
import { K3_PROJECT_MENUS } from '@/layouts/mobile/menus/k3-project';
import { LAPORAN_PROJECT_MENUS } from '@/layouts/mobile/menus/laporan-project';
import { LOGISTIK_MENUS } from '@/layouts/mobile/menus/logistik';
import {
    MONITORING_ALL_MENUS,
    MONITORING_FUEL_FACILITY_MENUS,
    MONITORING_HAR_MENUS,
    MONITORING_K3_MENUS,
    MONITORING_LOGISTIK_MENUS,
    MONITORING_OPERASI_MENUS,
    MONITORING_OPHAR_MENUS,
    MONITORING_PDM_MENUS,
} from '@/layouts/mobile/menus/monitoring';
import { OPERASI_MENUS } from '@/layouts/mobile/menus/operasi';
import { OPERASI_PENGUSAHAAN_MENUS } from '@/layouts/mobile/menus/operasi-pengusahaan';
import { OPERASI_PROJECT_MENUS } from '@/layouts/mobile/menus/operasi-project';
import { PDM_MENUS } from '@/layouts/mobile/menus/pdm';
import { PEMELIHARAAN_MENUS } from '@/layouts/mobile/menus/pemeliharaan';
import {
    MODULE_LAPORAN_PAGES,
    PROJECT_LEADER_INPUT_MENUS,
    PROJECT_LEADER_LAPORAN_MENUS,
    uniqueMenus,
} from '@/layouts/mobile/menus/project-leader';
import {
    SUPER_ADMIN_FEATURED,
    SUPER_ADMIN_MENUS,
} from '@/layouts/mobile/menus/super-admin';
import {
    NON_SHIFT_ATTENDANCE_MENUS,
    OPERATOR_LOGSHEET_MENUS,
    UMUM_MENUS,
} from '@/layouts/mobile/menus/umum';
import { UP_KENDARI_MENUS } from '@/layouts/mobile/menus/up-kendari';
import type { MobileMenu, MobileModule } from '@/layouts/mobile/types';
import { OPERATOR_PENGUSAHAAN_INPUT } from '@/lib/pengusahaan-menus';
import { dashboard } from '@/routes';

export type { MobileMenu, MobileModule } from '@/layouts/mobile/types';

/** The non-shift staff of UP Kendari: Pegawai, and one role per jabatan of its Project & Tim CBM PDM. */
export const UP_KENDARI_ROLES = [
    'pegawai_up',
    'project_koordinator_up',
    'admin_project_up',
    'koordinator_cbm_pdm_up',
    'officer_cbm_pdm_up',
];

/**
 * Registry of modules that get the phone-only shell (no sidebar, no header,
 * a card menu as home). On tablet/desktop these pages render the normal app
 * layout, untouched.
 *
 * - Add a module: append an entry.
 * - Pause a module: set `enabled: false`.
 * - Remove it for good: delete the entry. Nothing else references it.
 * - Add a menu: append it to a list in `layouts/mobile/menus/`. Each menu is
 *   shown only to users holding its permission, which a Super Admin grants or
 *   withdraws per role in Role & Akses.
 */
/** The Operasi section of the field roles' phone menu, kept apart from their regular inputs. */
const PENGUSAHAAN_GROUP: Partial<
    Record<MobileMenu['group'], MobileMenu['group']>
> = {
    'op-input': 'opu-input',
    'op-bbm': 'opu-bbm',
    'op-pelumas': 'opu-pelumas',
    'op-kwh': 'opu-kwh',
    'op-rekap': 'opu-rekap',
};

/**
 * The operators' & Project Leader's Operasi cards, in two parts on the phone:
 * - "Input Operasi (Laporan Project)": the field inputs (operasi.lapangan.*);
 * - "Operasi · …": the Operasi inputs (operasi.pengusahaan.input —
 *   not the Berita Acara nor the Laporan). The Pengusahaan pages that are also
 *   field inputs (Input Harian, Stand Meter, Pemakaian Pelumas) sit here once,
 *   open to either permission.
 */
const OPERATOR_OPERASI_MENUS: MobileMenu[] = (() => {
    const toList = (permission: string | string[]) =>
        Array.isArray(permission) ? permission : [permission];
    const fieldOf = (component: string) =>
        OPERASI_MENUS.find((menu) => menu.component === component);
    const pengusahaan = OPERASI_PENGUSAHAAN_MENUS.filter(
        (menu) => PENGUSAHAAN_GROUP[menu.group] !== undefined,
    ).map((menu): MobileMenu => {
        const field = fieldOf(menu.component);

        return {
            ...menu,
            key: `operator-${menu.key}`,
            group: PENGUSAHAAN_GROUP[menu.group] as MobileMenu['group'],
            permission: [
                ...(field ? toList(field.permission) : []),
                OPERATOR_PENGUSAHAAN_INPUT,
            ],
            // Desktop: a field input page keeps its sidebar place for the roles without the Pengusahaan hub.
            ...(field?.coveredBy ? { coveredBy: field.coveredBy } : {}),
        };
    });
    const shared = new Set(pengusahaan.map((menu) => menu.component));

    return [
        ...OPERASI_MENUS.filter((menu) => !shared.has(menu.component)),
        ...pengusahaan,
    ];
})();

/** The same menus under another section of the phone home; the sections not named keep theirs. */
const regroup = (
    menus: MobileMenu[],
    groups: Partial<Record<MobileMenu['group'], MobileMenu['group']>>,
): MobileMenu[] =>
    menus.map((menu) => ({ ...menu, group: groups[menu.group] ?? menu.group }));

/** The inputs of Akses 2 the Koordinator fills too (user, 2026-12-29): not the Berita Acara, Formulir & Laporan. */
const KOORDINATOR_OPERASI_MENUS = OPERASI_PENGUSAHAAN_MENUS.filter(
    (menu) => PENGUSAHAAN_GROUP[menu.group] !== undefined,
);
const KOORDINATOR_K3_MENUS = regroup(
    K3_PENGUSAHAAN_MENUS.filter((menu) => menu.group === 'k3-input'),
    { 'k3-input': 'k3p-input' },
);

export const MOBILE_MODULES: MobileModule[] = [
    {
        // Super Admin (user, 2026-12-11): a phone layout to review the inputs of every user
        // and every part, and the reports. Desktop is unchanged (left out of FIELD_MENUS).
        key: 'super-admin',
        enabled: true,
        title: 'Super Admin',
        subtitle: 'Review input & laporan seluruh unit',
        roles: ['super_admin'],
        homeComponents: ['dashboard'],
        homeHref: dashboard().url,
        fullGroupLabels: true,
        allPages: true,
        featured: SUPER_ADMIN_FEATURED,
        menus: SUPER_ADMIN_MENUS,
    },
    {
        // Project Leader (user, 2026-11-19): the full Akses 1 of every module of its unit
        // — Jadwal, Input & Formulir of Operasi, Pemeliharaan, K3, Logistik and PdM —
        // plus its operator & field menus, and one "Laporan & SLA" group (no Laporan per module).
        key: 'project-leader',
        enabled: true,
        title: 'Project Leader',
        subtitle: 'Seluruh modul unit Anda',
        roles: ['project_leader_operasi'],
        homeComponents: ['dashboard'],
        homeHref: dashboard().url,
        fullGroupLabels: true,
        // Every page of the account in the phone shell (documents, hubs, settings …), not only its menus.
        allPages: true,
        backTo: {
            paths: /^\/(?:operasi|har|k3|logistik|pdm)\/laporan$/,
            component: 'laporan/index',
        },
        menus: uniqueMenus(
            [
                ...PROJECT_LEADER_LAPORAN_MENUS,
                ...PROJECT_LEADER_INPUT_MENUS,
                ...UMUM_MENUS,
                ...MONITORING_ALL_MENUS,
                ...OPERASI_PROJECT_MENUS,
                ...OPERATOR_OPERASI_MENUS,
                ...HAR_PROJECT_MENUS,
                ...PEMELIHARAAN_MENUS,
                ...K3_PROJECT_MENUS,
                ...LOGISTIK_MENUS,
                ...PDM_MENUS,
                ...FUEL_FACILITY_MENUS,
            ].filter(
                (menu) =>
                    !MODULE_LAPORAN_PAGES.has(menu.component) &&
                    !menu.key.startsWith('harp-pdm-ukur-') &&
                    !menu.key.startsWith('har-pdm-ukur-'),
            ),
        ),
    },
    {
        key: 'operator',
        enabled: true,
        title: 'Operator',
        subtitle: 'Menu lapangan sesuai peran Anda',
        roles: ['operator', 'harmes', 'harlist'],
        homeComponents: ['dashboard'],
        homeHref: dashboard().url,
        // The operators also fill the Operasi inputs (not the Berita Acara / Laporan Pengusahaan).
        menus: [
            ...UMUM_MENUS,
            ...OPERATOR_OPERASI_MENUS,
            ...PEMELIHARAAN_MENUS,
            ...LAPORAN_PROJECT_MENUS,
        ],
    },
    {
        // Akses 1 — Laporan Project Operasi on a phone: Koordinator Operasi.
        key: 'operasi-project',
        enabled: true,
        title: 'Operasi',
        subtitle: 'Jadwal, input & laporan project operasi',
        roles: ['koordinator_operasi'],
        homeComponents: ['dashboard'],
        homeHref: dashboard().url,
        menus: [
            ...NON_SHIFT_ATTENDANCE_MENUS,
            ...OPERATOR_LOGSHEET_MENUS,
            ...MONITORING_OPERASI_MENUS,
            ...regroup(OPERASI_PROJECT_MENUS, {
                'op-input': 'op-project-input',
            }),
            ...KOORDINATOR_OPERASI_MENUS,
        ],
    },
    {
        // TL Ophar (TL Operasi + TL Pemeliharaan in one, user 2026-11-18): both Akses 2 on one phone home (tanpa absen).
        key: 'ophar-pengusahaan',
        enabled: true,
        title: 'Operasi & Pemeliharaan',
        subtitle: 'Input, berita acara, formulir & laporan',
        roles: ['tl_ophar'],
        homeComponents: ['dashboard'],
        homeHref: dashboard().url,
        menus: [
            ...OPERATOR_LOGSHEET_MENUS,
            ...MONITORING_OPHAR_MENUS,
            ...OPERASI_PENGUSAHAAN_MENUS,
            ...HAR_PENGUSAHAAN_MENUS,
        ],
    },
    {
        // Akses 2 — Operasi on a phone: TL Operasi (tanpa absen; Manager UL keeps the full app).
        key: 'operasi-pengusahaan',
        enabled: true,
        title: 'Operasi',
        subtitle: 'Input harian, berita acara & laporan operasi',
        roles: ['tl_operasi'],
        homeComponents: ['dashboard'],
        homeHref: dashboard().url,
        menus: [
            ...OPERATOR_LOGSHEET_MENUS,
            ...MONITORING_OPERASI_MENUS,
            ...OPERASI_PENGUSAHAAN_MENUS,
        ],
    },
    {
        // Staf Operasi (Akses 2 + absen non shift): input harian, berita acara, laporan & absen.
        key: 'staf-operasi',
        enabled: true,
        title: 'Operasi',
        subtitle: 'Input harian, berita acara & laporan operasi',
        roles: ['staf_operasi'],
        homeComponents: ['dashboard'],
        homeHref: dashboard().url,
        menus: [...NON_SHIFT_ATTENDANCE_MENUS, ...OPERASI_PENGUSAHAAN_MENUS],
    },
    {
        // Akses 1 — Laporan Project Pemeliharaan on a phone: Koordinator (& Office) Pemeliharaan.
        key: 'har-project',
        enabled: true,
        title: 'Pemeliharaan',
        subtitle: 'Jadwal, input & laporan project pemeliharaan',
        roles: ['koordinator_pemeliharaan'],
        homeComponents: ['dashboard'],
        homeHref: dashboard().url,
        menus: [
            ...NON_SHIFT_ATTENDANCE_MENUS,
            ...MONITORING_HAR_MENUS,
            ...HAR_PROJECT_MENUS,
        ],
    },
    {
        // Akses 2 — Pemeliharaan on a phone: TL Pemeliharaan (tanpa absen).
        key: 'har-pengusahaan',
        enabled: true,
        title: 'Pemeliharaan',
        subtitle: 'Work order, service request & formulir pemeliharaan',
        roles: ['tl_pemeliharaan'],
        homeComponents: ['dashboard'],
        homeHref: dashboard().url,
        menus: [...MONITORING_HAR_MENUS, ...HAR_PENGUSAHAAN_MENUS],
    },
    {
        // Staf Pemeliharaan (Akses 2 + absen non shift).
        key: 'staf-har',
        enabled: true,
        title: 'Pemeliharaan',
        subtitle: 'Work order, service request & formulir pemeliharaan',
        roles: ['staf_pemeliharaan'],
        homeComponents: ['dashboard'],
        homeHref: dashboard().url,
        menus: [...NON_SHIFT_ATTENDANCE_MENUS, ...HAR_PENGUSAHAAN_MENUS],
    },
    {
        // Akses 1 — Laporan Project K3 on a phone: Koordinator (& Office) K3.
        key: 'k3-project',
        enabled: true,
        title: 'K3 & Keamanan',
        subtitle: 'Jadwal, input & laporan project K3',
        roles: ['koordinator_k3'],
        homeComponents: ['dashboard'],
        homeHref: dashboard().url,
        menus: [
            ...NON_SHIFT_ATTENDANCE_MENUS,
            ...MONITORING_K3_MENUS,
            ...regroup(K3_PROJECT_MENUS, { 'k3p-input': 'k3p-project-input' }),
            ...KOORDINATOR_K3_MENUS,
        ],
    },
    {
        // Akses 2 — K3 on a phone: TL K3 (tanpa absen).
        key: 'k3-pengusahaan',
        enabled: true,
        title: 'K3 & Keamanan',
        subtitle: 'Input K3 sesuai peran Anda',
        roles: ['tl_k3'],
        homeComponents: ['dashboard'],
        homeHref: dashboard().url,
        menus: [...MONITORING_K3_MENUS, ...K3_PENGUSAHAAN_MENUS],
    },
    {
        // Staf K3 (Akses 2 + absen non shift).
        key: 'staf-k3',
        enabled: true,
        title: 'K3 & Keamanan',
        subtitle: 'Input K3 sesuai peran Anda',
        roles: ['staf_k3'],
        homeComponents: ['dashboard'],
        homeHref: dashboard().url,
        menus: [...NON_SHIFT_ATTENDANCE_MENUS, ...K3_PENGUSAHAAN_MENUS],
    },
    {
        // Logistik & Gudang on a phone: Koordinator Logistik & Gudang.
        key: 'logistik',
        enabled: true,
        title: 'Logistik & Gudang',
        subtitle: 'Jadwal, input & laporan logistik & gudang',
        roles: ['koordinator_logistik'],
        homeComponents: ['dashboard'],
        homeHref: dashboard().url,
        menus: [
            ...NON_SHIFT_ATTENDANCE_MENUS,
            ...MONITORING_LOGISTIK_MENUS,
            ...LOGISTIK_MENUS,
        ],
    },
    {
        // PdM & Maturity Level on a phone: Koordinator PdM.
        key: 'pdm',
        enabled: true,
        title: 'PdM & Maturity Level',
        subtitle: 'Jadwal, input & laporan PdM & MATLEV',
        roles: ['koordinator_pdm'],
        homeComponents: ['dashboard'],
        homeHref: dashboard().url,
        menus: [
            ...NON_SHIFT_ATTENDANCE_MENUS,
            ...MONITORING_PDM_MENUS,
            ...PDM_MENUS,
        ],
    },
    {
        // Fuel Facility on a phone: Koordinator Fuel Facility (user, 2026-12-02).
        key: 'fuel-facility',
        enabled: true,
        title: 'Fuel Facility',
        subtitle: 'Input project Fuel Facility',
        roles: ['koordinator_fuel_facility'],
        homeComponents: ['dashboard'],
        homeHref: dashboard().url,
        menus: [
            ...NON_SHIFT_ATTENDANCE_MENUS,
            ...MONITORING_FUEL_FACILITY_MENUS,
            ...FUEL_FACILITY_MENUS,
        ],
    },
    {
        // Pegawai non-shift UP Kendari (user, 2026-12-21): Absensi, Pengajuan & Resume Saya, and their dashboard, Jadwal & Formulir (2026-12-24).
        key: 'up-kendari',
        enabled: true,
        title: 'UP Kendari',
        subtitle: 'Absensi, jadwal & formulir UP Kendari',
        roles: UP_KENDARI_ROLES,
        homeComponents: ['dashboard'],
        homeHref: dashboard().url,
        menus: [...NON_SHIFT_ATTENDANCE_MENUS, ...UP_KENDARI_MENUS],
    },
];

/** Module pages opened to field staff, reused by the desktop sidebar (see MobileMenu.coveredBy). */
// The Project Leader shell only repeats menus of the other shells: left out so the sidebar stays as it was.
export const FIELD_MENUS: MobileMenu[] = MOBILE_MODULES.filter(
    (module) => module.key !== 'project-leader' && module.key !== 'super-admin',
)
    .flatMap((module) => module.menus)
    .filter((menu) => menu.coveredBy !== undefined);
