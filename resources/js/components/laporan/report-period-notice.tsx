import { Lock } from 'lucide-react';
import { useReportPeriodLock } from '@/hooks/use-report-period-lock';

/** At the end of a report's filter row: when the next month opens (nothing for the Super Admin). */
export function ReportPeriodNotice() {
    const { notice } = useReportPeriodLock();

    if (notice === null) {
        return null;
    }

    return (
        <p className="flex min-h-9 min-w-0 flex-1 basis-72 items-center gap-2 text-[13px] leading-snug text-muted-foreground">
            <Lock className="size-3.5 shrink-0" aria-hidden />
            {notice}
        </p>
    );
}
