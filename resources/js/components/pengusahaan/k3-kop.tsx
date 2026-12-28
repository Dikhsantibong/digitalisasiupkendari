import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** A line of the document box: its label, its value and what stores an edit. */
export type K3KopField = [
    label: string,
    value: string,
    onChange: (value: string) => void,
];

/** "UNIT LAYANAN PUSAT LISTRIK TENAGA DIESEL PLTD …" as printed on the K3 forms. */
function serviceUnitLine(unitName: string): string {
    const name = unitName.toUpperCase();

    return name.startsWith('ULPLTD') || name.startsWith('UP')
        ? `UNIT LAYANAN ${name}`
        : `UNIT LAYANAN PUSAT LISTRIK TENAGA DIESEL ${name}`;
}

/**
 * The kop of an Akses 2 — K3 sheet, framed like the kop of the Operasi sheets:
 * one table of three columns with the PLN logo, the stacked title lines, and
 * the K3 emblem above the document box (No. Dokumen, Revisi, Tanggal).
 */
export function K3Kop({
    className,
    unitName,
    unitLine = serviceUnitLine(unitName),
    lines = ['PT. PLN NUSANTARA POWER', 'UNIT PEMBANGKITAN KENDARI', unitLine],
    emblem = { src: '/logo/k3.png', alt: 'Logo K3' },
    title,
    subtitle,
    canWrite = false,
    onEdit,
    document,
    aside,
}: {
    /** The page's own print class (`xx-header-box`). */
    className?: string;
    unitName: string;
    unitLine?: string;
    /** The lines above the title; the Formulir Project prints its own. */
    lines?: string[];
    emblem?: { src: string; alt: string };
    title: ReactNode;
    subtitle?: ReactNode;
    canWrite?: boolean;
    /** Called after every edit of the document box, e.g. to mark the sheet dirty. */
    onEdit?: () => void;
    document?: K3KopField[];
    /** Below the emblem when the form has no document box. */
    aside?: ReactNode;
}) {
    return (
        <div
            className={cn(
                'grid grid-cols-[minmax(7rem,12rem)_minmax(0,1fr)_15rem] items-stretch border-2 border-black text-foreground dark:border-border',
                className,
            )}
        >
            <div className="flex items-center justify-center border-r-2 border-black p-2 dark:border-border">
                <KopLogo
                    src="/logo/sidebar-logo.png"
                    alt="PLN Nusantara Power"
                />
            </div>

            <div className="flex flex-col text-center text-xs font-bold uppercase">
                {lines.map((line) => (
                    <div
                        key={line}
                        className="border-b border-black px-2 py-1.5 dark:border-border"
                    >
                        {line}
                    </div>
                ))}
                <div className="flex flex-1 flex-col items-center justify-center gap-0.5 px-2 py-2">
                    <h2 className="text-sm font-bold">{title}</h2>
                    {subtitle && <div>{subtitle}</div>}
                </div>
            </div>

            <div className="flex flex-col border-l-2 border-black dark:border-border">
                <div className="flex flex-1 items-center justify-center p-2">
                    <KopLogo {...emblem} />
                </div>
                {aside && (
                    <div className="border-t border-black px-2 py-1.5 text-center text-[11px] leading-tight dark:border-border">
                        {aside}
                    </div>
                )}
                {document?.map(([label, value, onChange]) => (
                    <div
                        key={label}
                        className="flex border-t border-black text-[11px] dark:border-border"
                    >
                        <div className="w-24 shrink-0 border-r border-black px-2 py-1 font-semibold whitespace-nowrap dark:border-border">
                            {label}
                        </div>
                        <div className="min-w-0 flex-1 px-2 py-1">
                            {canWrite ? (
                                <input
                                    type="text"
                                    value={value}
                                    onChange={(e) => {
                                        onChange(e.target.value);
                                        onEdit?.();
                                    }}
                                    aria-label={label}
                                    className="w-full bg-transparent focus:outline-none"
                                />
                            ) : (
                                value
                            )}
                        </div>
                    </div>
                ))}
            </div>
        </div>
    );
}

function KopLogo({ src, alt }: { src: string; alt: string }) {
    return (
        <img
            src={src}
            alt={alt}
            className="max-h-12 max-w-full object-contain"
            onError={(e) => {
                e.currentTarget.style.display = 'none';
            }}
        />
    );
}
