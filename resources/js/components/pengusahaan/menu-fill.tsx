import { usePage } from '@inertiajs/react';
import { StatusBadge } from '@/components/status-badge';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { usePermissions } from '@/hooks/use-permissions';
import { MENU_FILL_KINDS, menuFillLines } from '@/lib/menu-fill';
import type { MenuFill } from '@/lib/menu-fill';
import { pengusahaanMenuOfUrl } from '@/lib/pengusahaan-menus';

/** "Harus diisi", "Otomatis, bisa dikoreksi" or "Hanya dilihat". */
export function MenuFillBadge({ fill }: { fill: MenuFill }) {
    const { label, icon: Icon, tone } = MENU_FILL_KINDS[fill.kind];

    return (
        <StatusBadge tone={tone}>
            <Icon />
            {label}
        </StatusBadge>
    );
}

/** What is typed on the page and where the other figures come from. */
export function MenuFillLines({ fill }: { fill: MenuFill }) {
    return (
        <dl className="flex flex-col gap-0.5">
            {menuFillLines(fill).map((line) => (
                <div key={line.label}>
                    <dt className="inline font-semibold">{line.label}:</dt>{' '}
                    <dd className="inline">{line.text}</dd>
                </div>
            ))}
        </dl>
    );
}

/**
 * The mark of the open page, beside its title; the explanation shows on hover
 * or focus. Nothing on a page that is not in PENGUSAHAAN_MENUS, nor for an
 * account without that menu (Work Order is also a page of Akses 1).
 */
export function PageFillBadge() {
    const { url } = usePage();
    const { can } = usePermissions();
    const menu = pengusahaanMenuOfUrl(url);

    if (menu === undefined || !can(menu.permission)) {
        return null;
    }

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <button
                    type="button"
                    className="no-print inline-flex cursor-help rounded-md outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <MenuFillBadge fill={menu.fill} />
                </button>
            </TooltipTrigger>
            <TooltipContent side="bottom" align="start">
                <MenuFillLines fill={menu.fill} />
            </TooltipContent>
        </Tooltip>
    );
}
