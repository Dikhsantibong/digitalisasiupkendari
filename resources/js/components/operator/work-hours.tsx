import { useForm } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { MobileFormScreen } from '@/components/mobile/entry-screen';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { hoursHint, shiftLabel } from '@/lib/work-hours';
import type { WorkHours, WorkStamp } from '@/lib/work-hours';
import resume from '@/routes/operator/resume';

export function StampText({ stamp }: { stamp: WorkStamp }) {
    return (
        <>
            {stamp.time}
            {stamp.other_day && (
                <span className="ml-1 text-xs font-normal text-muted-foreground">
                    ({stamp.other_day})
                </span>
            )}
        </>
    );
}

/** ‹ date › — a typed date is only asked for once its year is complete. */
export function WorkDateStepper({
    value,
    max,
    onChange,
    className,
}: {
    value: string;
    max: string;
    onChange: (date: string) => void;
    className?: string;
}) {
    const [draft, setDraft] = useState(value);
    const [shown, setShown] = useState(value);

    if (shown !== value) {
        setShown(value);
        setDraft(value);
    }

    const step = (days: number) => {
        const day = new Date(`${value}T00:00:00Z`);
        day.setUTCDate(day.getUTCDate() + days);
        onChange(day.toISOString().slice(0, 10));
    };

    return (
        <div
            className={cn(
                'flex flex-col gap-1 text-[13px] text-muted-foreground',
                className,
            )}
        >
            <span>Tanggal jam kerja</span>
            <div className="flex items-center gap-1">
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    className="size-9 shrink-0"
                    aria-label="Hari sebelumnya"
                    onClick={() => step(-1)}
                >
                    <ChevronLeft className="size-4" />
                </Button>
                <Input
                    type="date"
                    aria-label="Tanggal jam kerja"
                    value={draft}
                    max={max}
                    onChange={(event) => {
                        const next = event.target.value;
                        setDraft(next);

                        if (next >= '2000-01-01') {
                            onChange(next > max ? max : next);
                        }
                    }}
                    onBlur={() => setDraft(value)}
                    className="h-9 min-w-0 flex-1 text-[13px] text-foreground sm:w-36"
                />
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    className="size-9 shrink-0"
                    aria-label="Hari berikutnya"
                    disabled={value >= max}
                    onClick={() => step(1)}
                >
                    <ChevronRight className="size-4" />
                </Button>
            </div>
        </div>
    );
}

/** One employee's jam kerja on one date, picked to be corrected. */
export type WorkHoursTarget = {
    employeeId: number;
    name: string;
    /** Jabatan · regu. */
    detail: string;
    date: string;
    dateLabel: string;
    hours: WorkHours;
};

const FORM_ID = 'jam-kerja-form';

/**
 * The Super Admin's correction of a jam datang & jam pulang (user, 2026-12-24):
 * a dialog, or a full screen on the phone.
 */
export function WorkHoursEditor({
    target,
    compact,
    onClose,
}: {
    target: WorkHoursTarget;
    compact: boolean;
    onClose: () => void;
}) {
    const { hours } = target;
    const { data, setData, put, processing, errors } = useForm({
        employee_id: target.employeeId,
        date: target.date,
        check_in: hours.check_in?.time ?? '',
        check_out: hours.check_out?.time ?? '',
    });
    const start = hours.shift?.start ?? null;
    const end = hours.shift?.end ?? null;
    const hint = hoursHint(hours.shift, data.check_in, data.check_out);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        put(resume.hours().url, {
            preserveScroll: true,
            // The kepatuhan does not follow the absen: it is not counted again.
            only: ['employees', 'selected', 'days', 'hours'],
            onSuccess: onClose,
        });
    };

    const fields = (
        <form
            id={FORM_ID}
            onSubmit={submit}
            className="flex flex-col gap-3 text-[13px]"
        >
            <div className="rounded-md border border-border bg-muted/40 p-3">
                <p className="font-semibold break-words text-foreground">
                    {target.name}
                </p>
                <p className="text-xs break-words text-muted-foreground">
                    {target.detail}
                </p>
                <p className="mt-1 text-xs text-muted-foreground">
                    {target.dateLabel} · Jadwal:{' '}
                    <span className="font-medium text-foreground">
                        {shiftLabel(hours.shift)}
                    </span>
                </p>
            </div>

            <div className="grid grid-cols-2 gap-3">
                <div className="flex min-w-0 flex-col gap-1.5">
                    <Label htmlFor="check-in">Jam datang (WITA)</Label>
                    <Input
                        id="check-in"
                        type="time"
                        value={data.check_in}
                        onChange={(event) =>
                            setData('check_in', event.target.value)
                        }
                        aria-invalid={Boolean(errors.check_in)}
                    />
                </div>
                <div className="flex min-w-0 flex-col gap-1.5">
                    <Label htmlFor="check-out">Jam pulang (WITA)</Label>
                    <Input
                        id="check-out"
                        type="time"
                        value={data.check_out}
                        onChange={(event) =>
                            setData('check_out', event.target.value)
                        }
                        aria-invalid={Boolean(errors.check_out)}
                    />
                </div>
            </div>

            <InputError
                message={errors.check_in ?? errors.check_out ?? errors.date}
            />

            {hint && <p className="text-muted-foreground">{hint}</p>}

            <div className="flex flex-wrap gap-2">
                {start !== null && end !== null && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            setData({
                                ...data,
                                check_in: start,
                                check_out: end,
                            })
                        }
                    >
                        Isi sesuai jadwal
                    </Button>
                )}
                {data.check_out !== '' && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setData('check_out', '')}
                    >
                        Kosongkan jam pulang
                    </Button>
                )}
            </div>
        </form>
    );

    if (compact) {
        return (
            <MobileFormScreen
                title="Ubah Jam Kerja"
                subtitle={target.name}
                onBack={onClose}
                formId={FORM_ID}
                saving={processing}
            >
                {fields}
            </MobileFormScreen>
        );
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !processing) {
                    onClose();
                }
            }}
        >
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Ubah Jam Kerja</DialogTitle>
                    <DialogDescription>
                        Jadwal Shift, rekap kehadiran, dan laporan ikut berubah.
                    </DialogDescription>
                </DialogHeader>
                {fields}
                <DialogFooter>
                    <Button
                        type="button"
                        variant="secondary"
                        onClick={onClose}
                        disabled={processing}
                    >
                        Batal
                    </Button>
                    <Button type="submit" form={FORM_ID} disabled={processing}>
                        {processing ? 'Menyimpan…' : 'Simpan'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
