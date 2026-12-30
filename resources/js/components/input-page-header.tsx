import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { ArrowLeft, Info } from 'lucide-react';
import type { ReactNode } from 'react';
import { PageFillBadge } from '@/components/pengusahaan/menu-fill';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

/**
 * The desktop opening of an input or jadwal page, as on Patrol Check Mesin
 * (Operasi): "Kembali ke …", then the title with the unit, the period and the
 * status on one line, and the actions on the right. How to fill the page goes
 * in `hint`. A phone has its own opening, so render this on desktop only.
 */
export function InputPageHeader({
    back,
    onBack,
    backLabel,
    title,
    unit,
    period,
    children,
    saved,
    dirty = false,
    hint,
    actions,
}: {
    /** The hub this page belongs to; absent = no back button. */
    back?: InertiaLinkProps['href'];
    /** Takes over a click on the back button, e.g. to ask about unsaved changes first. */
    onBack?: () => void;
    backLabel: string;
    title: string;
    unit?: string;
    period?: string;
    /** Extra badges of the page itself, e.g. NIHIL. */
    children?: ReactNode;
    /** Whether this period is stored; absent = no mark. */
    saved?: boolean;
    /** Unsaved changes; goes before the `saved` mark. */
    dirty?: boolean;
    hint?: ReactNode;
    /** Buttons `size="sm"`. */
    actions?: ReactNode;
}) {
    return (
        <div className="no-print flex flex-col gap-2">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex min-w-0 items-center gap-3">
                    {back && (
                        <Button
                            variant="outline"
                            size="sm"
                            className="shrink-0 gap-2"
                            asChild
                        >
                            <Link
                                href={back}
                                onClick={
                                    onBack &&
                                    ((event) => {
                                        event.preventDefault();
                                        onBack();
                                    })
                                }
                            >
                                <ArrowLeft className="size-4" />
                                {backLabel}
                            </Link>
                        </Button>
                    )}
                    <div className="flex min-w-0 flex-wrap items-center gap-2">
                        <h1 className="text-xl font-bold tracking-tight text-foreground">
                            {title}
                        </h1>
                        <PageFillBadge />
                        {unit && (
                            <Badge
                                variant="secondary"
                                className="font-semibold"
                            >
                                {unit}
                            </Badge>
                        )}
                        {period && <Badge variant="outline">{period}</Badge>}
                        {children}
                        {dirty ? (
                            <Badge
                                variant="destructive"
                                className="animate-pulse"
                            >
                                Belum Disimpan
                            </Badge>
                        ) : (
                            <SavedBadge saved={saved} />
                        )}
                    </div>
                </div>
                {actions && (
                    <div className="flex flex-wrap items-center gap-2">
                        {actions}
                    </div>
                )}
            </div>
            {hint && (
                <p className="flex items-start gap-1.5 text-xs text-muted-foreground">
                    <Info className="mt-px size-3.5 shrink-0" />
                    <span>{hint}</span>
                </p>
            )}
        </div>
    );
}

function SavedBadge({ saved }: { saved?: boolean }) {
    if (saved === undefined) {
        return null;
    }

    return saved ? (
        <Badge
            variant="secondary"
            className="bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
        >
            Tersimpan
        </Badge>
    ) : (
        <Badge
            variant="outline"
            className="border-amber-300 text-amber-700 dark:text-amber-300"
        >
            Draf Baru
        </Badge>
    );
}
