import type { ReactNode } from 'react';
import { MachineStatusBadge } from '@/components/operator/machine-status-bar';
import { cn } from '@/lib/utils';

type Fact = { label: string; value: string; unit?: string };

type SheetTab = {
    key: string;
    name: string;
    interval: string | null;
    filled?: number;
    total?: number;
};

/**
 * What the reviewer has open (user, 2027-01-01): the mesin with its status and
 * the figures of the day, then the choice of lembar. The readings follow below.
 */
export function LogsheetReviewDetail({
    title,
    unitName,
    formName,
    status,
    note,
    facts,
    sheets,
    activeSheet,
    allSheets,
    onSelectSheet,
    children,
}: {
    title: string;
    /** Only for a TL of a whole UL, whose list holds several units. */
    unitName?: string | null;
    /** The logsheet form the mesin is filled on. */
    formName?: string | null;
    status: { code: string | null; label: string };
    /** Reason of the status; leave out for the sheet of all mesin. */
    note?: string | null;
    facts: Fact[];
    sheets: SheetTab[];
    /** The lembar shown; null = all of them. */
    activeSheet: string | null;
    /** Whether "Semua Lembar" is offered (not in mode koreksi, which edits one lembar). */
    allSheets: boolean;
    onSelectSheet: (key: string | null) => void;
    children?: ReactNode;
}) {
    const tabs: { key: string | null; name: string; detail: string }[] = [
        ...(allSheets
            ? [
                  {
                      key: null,
                      name: 'Semua Lembar',
                      detail: `${sheets.length} lembar`,
                  },
              ]
            : []),
        ...sheets.map((sheet) => ({
            key: sheet.key,
            name: sheet.name,
            detail: `${sheet.interval ? `${sheet.interval} · ` : ''}${sheet.filled ?? 0}/${sheet.total ?? 0} jam`,
        })),
    ];

    return (
        <section
            id="logsheet-mesin"
            className="scroll-mt-4 rounded-md border border-border bg-card"
        >
            <div className="flex flex-wrap items-center gap-x-2.5 gap-y-1 px-3 pt-3">
                <h2 className="text-base font-semibold text-foreground">
                    {title}
                </h2>
                {unitName && (
                    <span className="text-[13px] text-muted-foreground">
                        {unitName}
                    </span>
                )}
                {status.code && <MachineStatusBadge code={status.code} />}
                <span className="text-[13px] text-muted-foreground">
                    {status.label}
                </span>
                {formName && (
                    <span className="ml-auto text-xs text-muted-foreground">
                        Form logsheet: {formName}
                    </span>
                )}
            </div>

            <dl className="mx-3 my-2.5 flex flex-wrap gap-x-8 gap-y-2">
                {facts.map((fact) => (
                    <div key={fact.label}>
                        <dt className="text-xs text-muted-foreground">
                            {fact.label}
                        </dt>
                        <dd className="text-sm font-semibold text-foreground tabular-nums">
                            {fact.value}
                            {fact.unit && fact.value !== '—' && (
                                <span className="text-xs font-normal text-muted-foreground">
                                    {' '}
                                    {fact.unit}
                                </span>
                            )}
                        </dd>
                    </div>
                ))}
                {note !== undefined && (
                    <div className="max-w-xl">
                        <dt className="text-xs text-muted-foreground">
                            Keterangan
                        </dt>
                        <dd className="text-sm font-semibold text-foreground">
                            {note || '—'}
                        </dd>
                    </div>
                )}
            </dl>

            {children && <div className="px-3 pb-3">{children}</div>}

            {sheets.length > 1 && (
                <div
                    role="tablist"
                    aria-label="Lembar logsheet"
                    className="flex flex-wrap gap-1.5 border-t border-border px-3 py-2"
                >
                    {tabs.map((tab) => {
                        const selected = tab.key === activeSheet;

                        return (
                            <button
                                key={tab.key ?? 'semua'}
                                type="button"
                                role="tab"
                                aria-selected={selected}
                                onClick={() =>
                                    !selected && onSelectSheet(tab.key)
                                }
                                className={cn(
                                    'rounded-md border px-2.5 py-1 text-left transition',
                                    selected
                                        ? 'border-primary bg-primary/10 text-primary'
                                        : 'border-border bg-card text-foreground hover:bg-muted',
                                )}
                            >
                                <span className="block text-[13px] leading-tight font-semibold whitespace-nowrap">
                                    {tab.name}
                                </span>
                                <span
                                    className={cn(
                                        'block text-xs whitespace-nowrap tabular-nums',
                                        !selected && 'text-muted-foreground',
                                    )}
                                >
                                    {tab.detail}
                                </span>
                            </button>
                        );
                    })}
                </div>
            )}
        </section>
    );
}
