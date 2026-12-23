import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import {
    DOCUMENT_LABELS,
    jadwalWeeks,
    MONTHS,
    settingsConflict,
    sortWeeks,
    weekLabel,
} from '@/lib/up-kendari-jadwal';
import type {
    JadwalActivity,
    JadwalDefinition,
    JadwalRow,
    JadwalSettings,
} from '@/lib/up-kendari-jadwal';

/**
 * Everything of the sheet around the unit rows: the document numbers, the
 * months of five weeks, the full-height kegiatan and the item list. Applied to
 * the page; stored with "Simpan".
 */
export function JadwalSettingsDialog({
    definition,
    settings,
    rows,
    onApply,
    onClose,
}: {
    definition: JadwalDefinition;
    settings: JadwalSettings;
    rows: JadwalRow[];
    onApply: (settings: JadwalSettings) => void;
    onClose: () => void;
}) {
    const [form, setForm] = useState(settings);
    const [items, setItems] = useState(settings.items.join('\n'));
    const weeks = jadwalWeeks(form.five_week_months);

    const setActivity = (index: number, patch: Partial<JadwalActivity>) =>
        setForm((current) => ({
            ...current,
            activities: current.activities.map((activity, position) =>
                position === index ? { ...activity, ...patch } : activity,
            ),
        }));

    const addActivity = () => {
        const taken = new Set([
            ...form.activities.map((activity) => activity.week),
            ...rows.flatMap((row) => [...row.rencana, ...row.realisasi]),
        ]);
        const free = weeks.find((week) => !taken.has(week.key));

        if (!free) {
            toast.error('Semua minggu sudah terisi.');

            return;
        }

        setForm((current) => ({
            ...current,
            activities: [...current.activities, { week: free.key, label: '' }],
        }));
    };

    const apply = () => {
        const order = sortWeeks(form.activities.map((a) => a.week));
        const next: JadwalSettings = {
            ...form,
            red_weeks: form.red_weeks.filter((key) =>
                weeks.some((week) => week.key === key),
            ),
            activities: [...form.activities]
                .map((a) => ({ ...a, label: a.label.trim() }))
                .sort((a, b) => order.indexOf(a.week) - order.indexOf(b.week)),
            items: items
                .split('\n')
                .map((item) => item.trim())
                .filter(Boolean),
        };

        if (next.activities.some((activity) => activity.label === '')) {
            toast.error('Nama kegiatan belum diisi.');

            return;
        }

        const conflict = settingsConflict(next, rows);

        if (conflict) {
            toast.error(conflict);

            return;
        }

        onApply(next);
        onClose();
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="flex max-h-[88dvh] flex-col sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Atur Lembar</DialogTitle>
                    <DialogDescription>
                        {definition.title} tahun ini. Tersimpan setelah Anda
                        menekan Simpan di halaman.
                    </DialogDescription>
                </DialogHeader>

                <div className="-mx-1 flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto px-1">
                    {definition.document_box && (
                        <section className="flex flex-col gap-2">
                            <h3 className="text-sm font-semibold">
                                Kop dokumen
                            </h3>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                {DOCUMENT_LABELS.map(([field, label]) => (
                                    <label
                                        key={field}
                                        className="flex flex-col gap-1 text-[13px] text-muted-foreground"
                                    >
                                        {label}
                                        <Input
                                            value={form.document[field]}
                                            maxLength={60}
                                            onChange={(event) =>
                                                setForm((current) => ({
                                                    ...current,
                                                    document: {
                                                        ...current.document,
                                                        [field]:
                                                            event.target.value,
                                                    },
                                                }))
                                            }
                                        />
                                    </label>
                                ))}
                            </div>
                        </section>
                    )}

                    <section className="flex flex-col gap-2">
                        <h3 className="text-sm font-semibold">
                            Bulan dengan 5 minggu
                        </h3>
                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            {MONTHS.map((month, index) => (
                                <label
                                    key={month}
                                    className="flex min-h-9 items-center gap-2 text-[13px]"
                                >
                                    <Checkbox
                                        checked={form.five_week_months.includes(
                                            index + 1,
                                        )}
                                        onCheckedChange={(checked) =>
                                            setForm((current) => ({
                                                ...current,
                                                five_week_months:
                                                    checked === true
                                                        ? [
                                                              ...current.five_week_months,
                                                              index + 1,
                                                          ].sort(
                                                              (a, b) => a - b,
                                                          )
                                                        : current.five_week_months.filter(
                                                              (item) =>
                                                                  item !==
                                                                  index + 1,
                                                          ),
                                            }))
                                        }
                                    />
                                    {month}
                                </label>
                            ))}
                        </div>
                    </section>

                    {definition.activities && (
                        <section className="flex flex-col gap-2">
                            <h3 className="text-sm font-semibold">
                                Kegiatan seluruh unit
                            </h3>
                            <p className="text-[13px] text-muted-foreground">
                                Tertulis tegak menutup satu kolom minggu,
                                misalnya workshop, training atau kalibrasi alat.
                            </p>
                            {form.activities.map((activity, index) => (
                                <div key={index} className="flex gap-2">
                                    <Select
                                        value={activity.week}
                                        onValueChange={(week) =>
                                            setActivity(index, { week })
                                        }
                                    >
                                        <SelectTrigger
                                            className="w-36 shrink-0"
                                            aria-label="Minggu kegiatan"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {weeks
                                                .filter(
                                                    (week) =>
                                                        week.key ===
                                                            activity.week ||
                                                        !form.activities.some(
                                                            (other) =>
                                                                other.week ===
                                                                week.key,
                                                        ),
                                                )
                                                .map((week) => (
                                                    <SelectItem
                                                        key={week.key}
                                                        value={week.key}
                                                    >
                                                        {weekLabel(week.key)}
                                                    </SelectItem>
                                                ))}
                                        </SelectContent>
                                    </Select>
                                    <Input
                                        value={activity.label}
                                        maxLength={120}
                                        placeholder="Nama kegiatan"
                                        aria-label="Nama kegiatan"
                                        onChange={(event) =>
                                            setActivity(index, {
                                                label: event.target.value,
                                            })
                                        }
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="shrink-0 text-muted-foreground hover:text-destructive"
                                        aria-label={`Hapus kegiatan ${activity.label}`}
                                        onClick={() =>
                                            setForm((current) => ({
                                                ...current,
                                                activities:
                                                    current.activities.filter(
                                                        (_, position) =>
                                                            position !== index,
                                                    ),
                                            }))
                                        }
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                </div>
                            ))}
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="self-start"
                                onClick={addActivity}
                            >
                                <Plus className="size-4" /> Tambah kegiatan
                            </Button>
                        </section>
                    )}

                    {definition.has_items && (
                        <label className="flex flex-col gap-2">
                            <span className="text-sm font-semibold">
                                Item CBM Rutin Quarterly
                            </span>
                            <span className="text-[13px] text-muted-foreground">
                                Satu baris untuk satu item.
                            </span>
                            <Textarea
                                rows={5}
                                value={items}
                                onChange={(event) =>
                                    setItems(event.target.value)
                                }
                            />
                        </label>
                    )}
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button type="button" onClick={apply}>
                        Terapkan
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
