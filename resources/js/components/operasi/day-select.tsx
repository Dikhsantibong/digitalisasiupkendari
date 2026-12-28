import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export type DayOption = {
    day: number;
    /** e.g. "Sen, 28". */
    label: string;
    /** The day already holds saved input; marked "Terisi" in the list. */
    filled?: boolean;
};

/**
 * The "Tanggal" filter of a desktop sheet that is filled in per day: previous
 * day, a dropdown with the days of the month, next day. It stands next to
 * Bulan and Tahun in the filter card and replaces the panel of day tiles
 * (user, 2026-12-28).
 */
export function DaySelect({
    days,
    value,
    onChange,
}: {
    days: DayOption[];
    value: number;
    onChange: (day: number) => void;
}) {
    const index = days.findIndex((option) => option.day === value);
    const previous = days[index - 1];
    const next = index >= 0 ? days[index + 1] : undefined;

    return (
        <div className="flex flex-col gap-1 text-[13px]">
            <span className="text-muted-foreground">Tanggal</span>
            <div className="flex items-center gap-1">
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    disabled={!previous}
                    onClick={() => previous && onChange(previous.day)}
                    aria-label="Tanggal sebelumnya"
                    title="Tanggal sebelumnya"
                >
                    <ChevronLeft className="size-4" />
                </Button>
                <Select
                    value={index >= 0 ? String(value) : ''}
                    onValueChange={(day) => day && onChange(Number(day))}
                >
                    <SelectTrigger className="h-9 w-40" aria-label="Tanggal">
                        <SelectValue placeholder="Pilih tanggal" />
                    </SelectTrigger>
                    <SelectContent>
                        {days.map((option) => (
                            <SelectItem
                                key={option.day}
                                value={String(option.day)}
                            >
                                <span className="tabular-nums">
                                    {option.label}
                                </span>
                                {option.filled && (
                                    <span className="text-xs font-medium text-emerald-700 dark:text-emerald-400">
                                        Terisi
                                    </span>
                                )}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    disabled={!next}
                    onClick={() => next && onChange(next.day)}
                    aria-label="Tanggal berikutnya"
                    title="Tanggal berikutnya"
                >
                    <ChevronRight className="size-4" />
                </Button>
            </div>
        </div>
    );
}
