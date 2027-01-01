import { cn } from '@/lib/utils';

/** The one logsheet a unit fills for all its mesin, next to the logsheets per mesin. */
export type UnitSheet = {
    name: string;
    /** Whether the page shows this sheet now. */
    open: boolean;
    /** Hours filled / in the day. */
    filled: number;
    total: number;
    /** Kop of the paper form, for the Excel file. */
    title: string;
    document: string | null;
};

/**
 * Which logsheet of the unit is open (user, 2027-01-01, PLTD Langara): the ones
 * per mesin, or the one sheet filled every hour for all mesin. Only units with
 * such a sheet show it.
 */
export function LogsheetKindSwitch({
    sheet,
    onPick,
    className,
}: {
    sheet: UnitSheet;
    /** True = the sheet for all mesin. */
    onPick: (forUnit: boolean) => void;
    className?: string;
}) {
    const choices = [
        { forUnit: false, label: 'Per Mesin', hint: 'Satu lembar tiap mesin' },
        {
            forUnit: true,
            label: sheet.name,
            hint: `Semua mesin · ${sheet.filled}/${sheet.total} jam`,
        },
    ];

    return (
        <div
            role="radiogroup"
            aria-label="Jenis logsheet"
            className={cn(
                'grid grid-cols-2 gap-1 rounded-md border border-border bg-card p-1',
                className,
            )}
        >
            {choices.map(({ forUnit, label, hint }) => {
                const active = sheet.open === forUnit;

                return (
                    <button
                        key={label}
                        type="button"
                        role="radio"
                        aria-checked={active}
                        onClick={() => !active && onPick(forUnit)}
                        className={cn(
                            'flex min-w-0 flex-col items-center justify-center rounded-md px-2 py-1.5 text-center transition outline-none focus-visible:ring-2 focus-visible:ring-ring md:px-4',
                            active
                                ? 'bg-primary/10 text-primary'
                                : 'text-foreground hover:bg-muted active:bg-muted',
                        )}
                    >
                        <span className="text-[13px] leading-tight font-semibold">
                            {label}
                        </span>
                        <span
                            className={cn(
                                'mt-0.5 text-xs leading-tight tabular-nums',
                                !active && 'text-muted-foreground',
                            )}
                        >
                            {hint}
                        </span>
                    </button>
                );
            })}
        </div>
    );
}
