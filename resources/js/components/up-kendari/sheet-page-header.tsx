import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

/** The desktop opening of a sheet, as on the Jadwal & Formulir pages of every divisi. */
export function SheetPageHeader({
    back,
    title,
    badges = [],
    saved,
    description,
    actions,
}: {
    back: NonNullable<InertiaLinkProps['href']>;
    title: string;
    badges?: string[];
    /** Whether the opened record is stored; absent = no mark. */
    saved?: boolean;
    description: string;
    actions?: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div className="flex min-w-0 items-center gap-3">
                <Button
                    variant="outline"
                    size="icon"
                    className="shrink-0"
                    asChild
                >
                    <Link href={back} title="Kembali" aria-label="Kembali">
                        <ArrowLeft className="size-4" />
                    </Link>
                </Button>
                <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        <h1 className="text-xl font-bold text-foreground">
                            {title}
                        </h1>
                        {badges.filter(Boolean).map((badge, index) => (
                            <Badge
                                key={badge}
                                variant="outline"
                                className={
                                    index === 0
                                        ? 'border-primary/30 bg-primary/10 text-primary'
                                        : undefined
                                }
                            >
                                {badge}
                            </Badge>
                        ))}
                        {saved === true && (
                            <Badge
                                variant="secondary"
                                className="bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                            >
                                Tersimpan
                            </Badge>
                        )}
                        {saved === false && (
                            <Badge
                                variant="outline"
                                className="border-amber-300 text-amber-700 dark:text-amber-300"
                            >
                                Belum disimpan
                            </Badge>
                        )}
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {description}
                    </p>
                </div>
            </div>
            {actions}
        </div>
    );
}

/** Beside the filters while the sheet holds unsaved changes. */
export function UnsavedMark() {
    return (
        <div className="flex items-center gap-1.5 pb-2 text-xs font-medium text-amber-600 dark:text-amber-400">
            <span className="size-2 animate-pulse rounded-full bg-amber-500" />
            Ada perubahan belum disimpan
        </div>
    );
}

/** The kop above a sheet: PLN NP logo, the title lines, then MKP or the document box. */
export function SheetKop({
    lines,
    document,
}: {
    lines: string[];
    /** Label and value of the document box; absent = the MKP logo. */
    document?: [label: string, value: string][];
}) {
    return (
        <div className="border-b border-border p-4">
            <div className="grid grid-cols-12 border border-black dark:border-border">
                <div className="col-span-3 flex items-center justify-center border-r border-black p-2 dark:border-border">
                    <img
                        src="/logo/sidebar-logo.png"
                        alt="PLN Nusantara Power"
                        className="max-h-12 object-contain"
                    />
                </div>
                <div className="col-span-6 flex flex-col text-center text-xs font-bold text-foreground">
                    {lines.map((line) => (
                        <div
                            key={line}
                            className="flex flex-1 items-center justify-center border-b border-black px-2 py-1.5 uppercase last:border-b-0 dark:border-border"
                        >
                            {line}
                        </div>
                    ))}
                </div>
                <div className="col-span-3 flex items-center justify-center border-l border-black p-2 dark:border-border">
                    {document ? (
                        <dl className="grid w-full grid-cols-[auto_1fr] gap-x-2 text-[11px] text-foreground">
                            {document.map(([label, value]) => (
                                <div key={label} className="contents">
                                    <dt>{label}</dt>
                                    <dd className="truncate">: {value}</dd>
                                </div>
                            ))}
                        </dl>
                    ) : (
                        <img
                            src="/logo/mkp.jpg"
                            alt="Mitra Karya Prima"
                            className="max-h-12 object-contain"
                        />
                    )}
                </div>
            </div>
        </div>
    );
}
