import { Head, router, setLayoutProps } from '@inertiajs/react';
import { ChevronRight, FileCog, LayoutGrid } from 'lucide-react';
import { useState } from 'react';
import { K3MobileHeader } from '@/components/k3/mobile-page-shell';
import { PageHeader } from '@/components/page-header';
import {
    MenuFillBadge,
    MenuFillLines,
} from '@/components/pengusahaan/menu-fill';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { usePermissions } from '@/hooks/use-permissions';
import { MENU_FILL_KINDS } from '@/lib/menu-fill';
import type { MenuFillKind } from '@/lib/menu-fill';
import {
    PENGUSAHAAN_MENU_GROUPS,
    PENGUSAHAAN_MENUS,
    PENGUSAHAAN_MODULES,
    pengusahaanMenuTitle,
} from '@/lib/pengusahaan-menus';
import type {
    PengusahaanMenu,
    PengusahaanModuleKey,
    PengusahaanSectionKey,
} from '@/lib/pengusahaan-menus';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import documentTemplate from '@/routes/operasi/document-template';

type Props = {
    module: { key: PengusahaanModuleKey; title: string };
    section: { key: PengusahaanSectionKey; title: string };
};

/**
 * Akses 2 — Pengusahaan (TL & Staf): the pages of one menu section of one
 * module, read from PENGUSAHAAN_MENUS and filtered by the user's permissions.
 * Menus with a `group` (Operasi Input: Bahan Bakar, Pelumas, kWh, Rekap) follow under a sub-heading.
 * Every menu says whether it must be filled in, fills itself or only shows
 * figures (user, 2026-12-30); the row above the cards counts and filters them.
 */
export default function PengusahaanHub({ module, section }: Props) {
    const { can } = usePermissions();
    const compact = useCompactLayout();
    const menus = PENGUSAHAAN_MENUS.filter(
        (menu) =>
            menu.module === module.key &&
            menu.section === section.key &&
            can(menu.permission),
    );
    const [kind, setKind] = useState<MenuFillKind | null>(null);
    const kinds = (Object.keys(MENU_FILL_KINDS) as MenuFillKind[])
        .map((key) => ({
            key,
            count: menus.filter((menu) => menu.fill.kind === key).length,
        }))
        .filter(({ count }) => count > 0);
    const groups = [undefined, ...PENGUSAHAAN_MENU_GROUPS]
        .map((group) => ({
            group,
            items: menus.filter(
                (menu) =>
                    menu.group === group &&
                    (kind === null || menu.fill.kind === kind),
            ),
        }))
        .filter(({ items }) => items.length > 0);
    const { hub, report } = PENGUSAHAAN_MODULES.find(
        (item) => item.key === module.key,
    )!;
    const menuTitle = pengusahaanMenuTitle(section.key, module.key);
    // A section with a name of its own is told apart by the divisi: "Berita Acara Operasi".
    const title =
        menuTitle === section.title
            ? `${section.title} ${module.title}`
            : menuTitle;

    setLayoutProps({
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title, href: hub(section.key) },
        ],
    });

    const filter = kinds.length > 1 && (
        <KindFilter
            kinds={kinds}
            total={menus.length}
            value={kind}
            onChange={setKind}
        />
    );

    if (compact) {
        return (
            <>
                <Head title={title} />
                <div className="flex flex-1 flex-col gap-3 p-3 pb-16">
                    <K3MobileHeader title={title} backHref={dashboard().url} />
                    {filter}
                    {menus.length === 0 ? (
                        <div className="rounded-xl border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
                            Belum ada menu tersedia.
                        </div>
                    ) : (
                        groups.map(({ group, items }) => (
                            <section
                                key={group ?? 'utama'}
                                className="flex flex-col gap-2"
                            >
                                {group && (
                                    <p className="text-[11.5px] font-semibold tracking-wide text-muted-foreground uppercase">
                                        {group}
                                    </p>
                                )}
                                <div className="flex flex-col gap-2">
                                    {items.map((menu) => {
                                        const Icon = menu.icon;

                                        return (
                                            <button
                                                key={menu.title}
                                                type="button"
                                                disabled={menu.href === null}
                                                onClick={() =>
                                                    menu.href &&
                                                    router.get(menu.href)
                                                }
                                                className="flex w-full items-center gap-3 rounded-xl border border-border bg-card p-3 text-left transition active:scale-[0.99] disabled:opacity-60"
                                            >
                                                <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                                    <Icon className="size-4" />
                                                </span>
                                                <span className="min-w-0 flex-1">
                                                    <span className="block truncate text-[14px] font-medium text-foreground">
                                                        {menu.title}
                                                    </span>
                                                    <span className="text-[12px] text-muted-foreground">
                                                        {menu.href === null
                                                            ? 'Sementara Disusun'
                                                            : MENU_FILL_KINDS[
                                                                  menu.fill.kind
                                                              ].label}
                                                    </span>
                                                </span>
                                                <ChevronRight className="size-4 shrink-0 text-muted-foreground" />
                                            </button>
                                        );
                                    })}
                                </div>
                            </section>
                        ))
                    )}
                </div>
            </>
        );
    }

    return (
        <>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={`Data yang diisi di sini menjadi isi ${report}.`}
                    actions={
                        module.key === 'operasi' &&
                        section.key === 'formulir' &&
                        can('operasi.master.manage') ? (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.get(documentTemplate.index().url)
                                }
                                className="gap-2"
                            >
                                <FileCog className="size-4" />
                                Kelola Template BA
                            </Button>
                        ) : undefined
                    }
                />

                {filter}

                {menus.length === 0 ? (
                    <div className="flex flex-col items-center justify-center rounded-lg border border-dashed border-border bg-card/60 p-12 text-center">
                        <div className="mb-3 flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary">
                            <LayoutGrid className="size-6" />
                        </div>
                        <h3 className="text-base font-semibold text-foreground">
                            Belum ada menu
                        </h3>
                        <p className="mt-1 max-w-md text-sm text-muted-foreground">
                            Belum ada halaman {title} yang tersedia untuk akun
                            Anda.
                        </p>
                    </div>
                ) : (
                    groups.map(({ group, items }) => (
                        <section
                            key={group ?? 'utama'}
                            className="flex flex-col gap-3"
                        >
                            {group && (
                                <h2 className="mt-2 text-sm font-semibold text-muted-foreground">
                                    {group}
                                </h2>
                            )}
                            <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                                {items.map((menu) => (
                                    <MenuCard key={menu.title} menu={menu} />
                                ))}
                            </div>
                        </section>
                    ))
                )}
            </div>
        </>
    );
}

/** The marks of this hub with their number of menus; one shows only its menus. */
function KindFilter({
    kinds,
    total,
    value,
    onChange,
}: {
    kinds: { key: MenuFillKind; count: number }[];
    total: number;
    value: MenuFillKind | null;
    onChange: (kind: MenuFillKind | null) => void;
}) {
    return (
        <div
            role="group"
            aria-label="Saring menu menurut cara pengisian"
            className="flex flex-wrap gap-2"
        >
            {[{ key: null, count: total }, ...kinds].map(({ key, count }) => {
                const Icon =
                    key === null ? LayoutGrid : MENU_FILL_KINDS[key].icon;

                return (
                    <button
                        key={key ?? 'semua'}
                        type="button"
                        aria-pressed={value === key}
                        onClick={() => onChange(key)}
                        className={cn(
                            'flex h-9 items-center gap-2 rounded-md border px-3 text-[13px] font-medium transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring',
                            value === key
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-card text-foreground hover:bg-muted',
                        )}
                    >
                        <Icon className="size-4" />
                        {key === null ? 'Semua' : MENU_FILL_KINDS[key].label}
                        <span className="tabular-nums opacity-80">{count}</span>
                    </button>
                );
            })}
        </div>
    );
}

function MenuCard({ menu }: { menu: PengusahaanMenu }) {
    const Icon = menu.icon;

    return (
        <div className="flex flex-col justify-between gap-4 rounded-md border border-border bg-card p-5 transition-all hover:border-primary/50">
            <div>
                <div className="mb-3 flex items-center justify-between gap-2">
                    <div className="flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary">
                        <Icon className="size-5" />
                    </div>
                    {menu.href === null ? (
                        <Badge
                            variant="outline"
                            className="text-[11px] font-normal text-muted-foreground"
                        >
                            Sementara Disusun
                        </Badge>
                    ) : (
                        <MenuFillBadge fill={menu.fill} />
                    )}
                </div>
                <h3 className="text-base font-semibold text-foreground">
                    {menu.title}
                </h3>
                <p className="mt-1 text-[13px] text-muted-foreground">
                    {menu.description}
                </p>
                <div className="mt-3 border-t border-border pt-3 text-[13px] text-foreground">
                    <MenuFillLines fill={menu.fill} />
                </div>
            </div>
            <Button
                className="h-auto min-h-9 w-full justify-center gap-2 whitespace-normal"
                disabled={menu.href === null}
                onClick={() => menu.href && router.get(menu.href)}
            >
                <Icon className="size-4" />
                {menu.href === null ? 'Sedang disiapkan' : `Buka ${menu.title}`}
            </Button>
        </div>
    );
}
