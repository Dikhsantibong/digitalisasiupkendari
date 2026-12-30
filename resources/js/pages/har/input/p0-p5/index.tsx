import { Head, router } from '@inertiajs/react';
import { CheckCheck, FileDown, Save, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import { ChoiceChips } from '@/components/mobile/choice-chips';
import {
    EntryBadge,
    MobileEntryCard,
    MobileEntryList,
    MobileFormScreen,
} from '@/components/mobile/entry-flow';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { showValidationErrors } from '@/lib/form-errors';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import harInput from '@/routes/har/input';
import inspeksiP0P5 from '@/routes/har/input/p0-p5';

type Code = 'N' | 'T';

type Day = {
    day: number;
    date: string;
    dow: string;
    is_red: boolean;
    code: string | null;
    realisasi: string | null;
    done: boolean;
    results: Record<string, Code>;
    mulai: string;
    selesai: string;
    catatan: string;
};

type Props = {
    unit: { id: number; name: string };
    filters: {
        unit_id: number;
        month: number;
        year: number;
        machine_id: number | null;
        day: number | null;
    };
    options: {
        units: { id: number; name: string }[];
        years: number[];
        machines: { id: number; name: string; planned: number; done: number }[];
    };
    items: string[];
    days: Day[];
    can_write: boolean;
};

const CODE_LABELS: Record<string, string> = {
    N: '✓ Normal',
    T: '✗ Tidak Normal',
};

const codeTone = (code: string) =>
    code === 'T'
        ? 'border-rose-600 bg-rose-600 text-white'
        : 'border-emerald-600 bg-emerald-600 text-white';

const nextCode = (current: Code | undefined): Code | undefined =>
    current === undefined ? 'N' : current === 'N' ? 'T' : undefined;

/**
 * Laporan Pemeriksaan P0 - P5 / Job Card Pemeliharaan (user 2026-12-02):
 * N / T per item on the dates planned in the Jadwal P0 - P5 of the machine.
 * Saving marks the jadwal's realisasi with the planned code.
 */
export default function InspeksiP0P5Index({
    unit,
    filters,
    options,
    items,
    days,
    can_write,
}: Props) {
    const compact = useCompactLayout();
    const [entries, setEntries] = useState<Day[]>(days);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const [openDay, setOpenDay] = useState<number | null>(() =>
        compact && filters.day && days.some((d) => d.day === filters.day)
            ? filters.day
            : null,
    );

    const machine = options.machines.find((m) => m.id === filters.machine_id);
    const open = entries.find((d) => d.day === openDay) ?? null;

    const visit = (patch: Partial<Props['filters']>) =>
        router.get(
            inspeksiP0P5.index().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                machine_id: filters.machine_id ?? undefined,
                ...patch,
            },
            { preserveScroll: true },
        );

    const update = (day: number, patch: Partial<Day>) => {
        setEntries((prev) =>
            prev.map((d) => (d.day === day ? { ...d, ...patch } : d)),
        );
        setDirty(true);
    };

    const setResult = (day: number, item: string, code: Code | undefined) => {
        const entry = entries.find((d) => d.day === day);

        if (!entry) {
            return;
        }

        const results = { ...entry.results };

        if (code) {
            results[item] = code;
        } else {
            delete results[item];
        }

        update(day, { results });
    };

    const allNormal = (day: number) =>
        update(day, {
            results: Object.fromEntries(items.map((i) => [i, 'N' as Code])),
        });

    const clearDay = (day: number) =>
        update(day, {
            results: {},
            mulai: '',
            selesai: '',
            catatan: '',
        });

    const save = (onSaved?: () => void) => {
        if (!filters.machine_id) {
            return;
        }

        setSaving(true);
        router.post(
            inspeksiP0P5.store().url,
            {
                unit_id: filters.unit_id,
                machine_id: filters.machine_id,
                month: filters.month,
                year: filters.year,
                days: entries.map((d) => ({
                    day: d.day,
                    results: d.results,
                    mulai: d.mulai || null,
                    selesai: d.selesai || null,
                    catatan: d.catatan || null,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    setEntries((page.props as unknown as Props).days);
                    setDirty(false);
                    onSaved?.();
                },
                onError: (errors) => showValidationErrors(errors),
                onFinish: () => setSaving(false),
            },
        );
    };

    const pdfUrl = filters.machine_id
        ? inspeksiP0P5.pdf({
              query: {
                  unit_id: filters.unit_id,
                  machine_id: filters.machine_id,
                  month: filters.month,
                  year: filters.year,
              },
          }).url
        : null;

    const machineSelect = (
        <OperasiSelect
            label="Mesin"
            value={filters.machine_id ? String(filters.machine_id) : ''}
            onChange={(v) => visit({ machine_id: Number(v), day: null })}
            options={options.machines.map((m) => ({
                value: String(m.id),
                label: `${m.name} (${m.done}/${m.planned})`,
            }))}
            className={compact ? 'w-full' : 'w-56'}
        />
    );

    const periodLabel = `${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`;
    const filled = (d: Day) => Object.keys(d.results).length;
    const abnormal = (d: Day) =>
        Object.values(d.results).filter((v) => v === 'T').length;

    const emptyText = useMemo(
        () =>
            machine
                ? `Belum ada jadwal P0 - P5 untuk ${machine.name} di ${periodLabel}. Atur tanggalnya di Jadwal P0 - P5.`
                : 'Belum ada mesin aktif di unit ini.',
        [machine, periodLabel],
    );

    if (compact) {
        return (
            <>
                <Head title="Laporan P0 - P5" />
                {open ? (
                    <MobileFormScreen
                        title={`${open.code ?? ''} · ${open.dow}, ${open.day} ${periodLabel}`}
                        subtitle={machine?.name}
                        onBack={() => setOpenDay(null)}
                        onSave={() => save(() => setOpenDay(null))}
                        saving={saving}
                        canWrite={can_write}
                    >
                        <div className="flex flex-col gap-4">
                            {can_write && (
                                <Button
                                    variant="outline"
                                    onClick={() => allNormal(open.day)}
                                    className="gap-1.5 self-start"
                                >
                                    <CheckCheck className="size-4" />
                                    Semua Normal
                                </Button>
                            )}
                            {items.map((item, idx) => (
                                <div
                                    key={item}
                                    className="flex flex-col gap-2 border-b border-border pb-3 last:border-b-0 last:pb-0"
                                >
                                    <p className="text-[13px] font-medium">
                                        <span className="mr-1 text-muted-foreground tabular-nums">
                                            {idx + 1}.
                                        </span>
                                        {item}
                                    </p>
                                    <ChoiceChips
                                        options={['N', 'T']}
                                        labels={CODE_LABELS}
                                        tone={codeTone}
                                        value={open.results[item] ?? ''}
                                        disabled={!can_write}
                                        onChange={(v) =>
                                            setResult(
                                                open.day,
                                                item,
                                                (v || undefined) as
                                                    Code | undefined,
                                            )
                                        }
                                    />
                                </div>
                            ))}
                            <div className="grid grid-cols-2 gap-3">
                                <label className="flex flex-col gap-1 text-[13px]">
                                    <span className="text-muted-foreground">
                                        Mulai (WITA)
                                    </span>
                                    <Input
                                        type="time"
                                        value={open.mulai}
                                        disabled={!can_write}
                                        onChange={(e) =>
                                            update(open.day, {
                                                mulai: e.target.value,
                                            })
                                        }
                                    />
                                </label>
                                <label className="flex flex-col gap-1 text-[13px]">
                                    <span className="text-muted-foreground">
                                        Selesai (WITA)
                                    </span>
                                    <Input
                                        type="time"
                                        value={open.selesai}
                                        disabled={!can_write}
                                        onChange={(e) =>
                                            update(open.day, {
                                                selesai: e.target.value,
                                            })
                                        }
                                    />
                                </label>
                            </div>
                            <label className="flex flex-col gap-1 text-[13px]">
                                <span className="text-muted-foreground">
                                    Catatan
                                </span>
                                <Textarea
                                    rows={3}
                                    value={open.catatan}
                                    disabled={!can_write}
                                    placeholder="Temuan / tindak lanjut (opsional)"
                                    onChange={(e) =>
                                        update(open.day, {
                                            catatan: e.target.value,
                                        })
                                    }
                                />
                            </label>
                        </div>
                    </MobileFormScreen>
                ) : (
                    <MobileEntryList
                        heading={`Jadwal ${periodLabel}`}
                        count={entries.length}
                        empty={emptyText}
                        canWrite={can_write}
                        onSave={() => save()}
                        saving={saving}
                        dirty={dirty}
                        above={machineSelect}
                    >
                        {entries.map((d) => (
                            <MobileEntryCard
                                key={d.day}
                                title={`${d.dow}, ${d.day} ${periodLabel}`}
                                subtitle={`${filled(d)} / ${items.length} item diperiksa`}
                                badge={
                                    <div className="flex items-center gap-1">
                                        <EntryBadge tone="info">
                                            {d.code ?? '—'}
                                        </EntryBadge>
                                        <EntryBadge
                                            tone={
                                                abnormal(d) > 0
                                                    ? 'danger'
                                                    : d.done
                                                      ? 'done'
                                                      : 'open'
                                            }
                                        >
                                            {abnormal(d) > 0
                                                ? `${abnormal(d)} T`
                                                : d.done
                                                  ? 'Selesai'
                                                  : 'Belum'}
                                        </EntryBadge>
                                    </div>
                                }
                                meta={
                                    d.mulai || d.selesai
                                        ? [
                                              [
                                                  'Waktu',
                                                  `${d.mulai || '—'} – ${d.selesai || '—'}`,
                                              ],
                                          ]
                                        : undefined
                                }
                                onClick={() => setOpenDay(d.day)}
                            />
                        ))}
                    </MobileEntryList>
                )}
            </>
        );
    }

    return (
        <>
            <Head title="Laporan Pemeriksaan P0 - P5" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Laporan Pemeriksaan P0 - P5"
                    description="Job Card Pemeliharaan: isi N (normal) / T (tidak normal) pada tanggal yang dijadwalkan di Jadwal P0 - P5. Tanggal yang sudah diisi otomatis tercatat di realisasi jadwal."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {pdfUrl && (
                                <Button variant="outline" asChild>
                                    <a href={pdfUrl}>
                                        <FileDown className="size-4" />
                                        Unduh PDF
                                    </a>
                                </Button>
                            )}
                            {can_write && (
                                <Button
                                    onClick={() => save()}
                                    disabled={saving || !dirty}
                                >
                                    <Save className="size-4" />
                                    {saving
                                        ? 'Menyimpan…'
                                        : dirty
                                          ? 'Simpan'
                                          : 'Tersimpan'}
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="flex flex-wrap items-end gap-3">
                    <OperasiSelect
                        label="Unit"
                        value={String(filters.unit_id)}
                        onChange={(v) =>
                            visit({ unit_id: Number(v), machine_id: null })
                        }
                        options={options.units.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))}
                        className="w-52"
                    />
                    {machineSelect}
                    <OperasiSelect
                        label="Bulan"
                        value={String(filters.month)}
                        onChange={(v) => visit({ month: Number(v) })}
                        options={OPERASI_MONTHS.map((m, i) => ({
                            value: String(i + 1),
                            label: m,
                        }))}
                        className="w-36"
                    />
                    <OperasiSelect
                        label="Tahun"
                        value={String(filters.year)}
                        onChange={(v) => visit({ year: Number(v) })}
                        options={options.years.map((y) => ({
                            value: String(y),
                            label: String(y),
                        }))}
                        className="w-28"
                    />
                </div>

                {entries.length === 0 ? (
                    <div className="rounded-md border border-dashed border-border bg-card p-8 text-center text-[13px] text-muted-foreground">
                        {emptyText}
                    </div>
                ) : (
                    <div className="overflow-x-auto bg-card">
                        <table className="excel-sheet w-full border-collapse border-2 border-black text-[12.5px] dark:border-white">
                            <thead className="text-[11.5px] font-bold uppercase">
                                <tr>
                                    <th className="w-10 border border-black bg-yellow-200 text-black dark:border-white dark:bg-yellow-800 dark:text-yellow-50 px-2 py-2 text-center">
                                        NO
                                    </th>
                                    <th className="min-w-72 border border-black bg-yellow-200 text-black dark:border-white dark:bg-yellow-800 dark:text-yellow-50 px-2 py-2 text-left">
                                        JENIS PEMERIKSAAN / BERSIHKAN ·{' '}
                                        {unit.name}
                                    </th>
                                    {entries.map((d) => (
                                        <th
                                            key={d.day}
                                            className={cn(
                                                'min-w-16 border border-black bg-yellow-200 text-black dark:border-white dark:bg-yellow-800 dark:text-yellow-50 px-1 py-1.5 text-center',
                                                d.is_red &&
                                                    'bg-rose-200 text-rose-700 dark:bg-rose-900 dark:text-rose-100',
                                            )}
                                        >
                                            <div className="text-[13px] font-bold tabular-nums">
                                                {d.day}
                                            </div>
                                            <div>{d.dow}</div>
                                            <div className="mt-0.5 inline-block rounded bg-primary/10 px-1.5 text-[11px] font-semibold text-primary">
                                                {d.code ?? '—'}
                                            </div>
                                            {can_write && (
                                                <div className="mt-1 flex flex-col items-center gap-0.5">
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            allNormal(d.day)
                                                        }
                                                        className="block w-full text-[10.5px] font-semibold text-emerald-800 normal-case hover:underline dark:text-emerald-300"
                                                    >
                                                        Semua N
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            clearDay(d.day)
                                                        }
                                                        title="Hapus isian tanggal ini"
                                                        className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-destructive normal-case hover:underline"
                                                    >
                                                        <Trash2 className="size-2.5" />
                                                        Hapus
                                                    </button>
                                                </div>
                                            )}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {items.map((item, idx) => (
                                    <tr
                                        key={item}
                                        className="hover:bg-muted/30"
                                    >
                                        <td className="border border-black dark:border-white/60 px-2 text-center font-semibold text-muted-foreground tabular-nums">
                                            {idx + 1}
                                        </td>
                                        <td className="border border-black dark:border-white/60 px-2 py-1.5">{item}</td>
                                        {entries.map((d) => {
                                            const value = d.results[item];

                                            return (
                                                <td
                                                    key={d.day}
                                                    className="border border-black dark:border-white/60 p-0.5 text-center"
                                                >
                                                    <button
                                                        type="button"
                                                        disabled={!can_write}
                                                        aria-label={`${item} tanggal ${d.day}`}
                                                        onClick={() =>
                                                            setResult(
                                                                d.day,
                                                                item,
                                                                nextCode(value),
                                                            )
                                                        }
                                                        className={cn(
                                                            'h-7 w-full text-[12.5px] font-bold transition disabled:cursor-default',
                                                            value === 'N' &&
                                                                'bg-emerald-600/15 text-emerald-700 dark:text-emerald-400',
                                                            value === 'T' &&
                                                                'bg-rose-600/15 text-rose-700 dark:text-rose-400',
                                                            !value &&
                                                                'hover:bg-yellow-50 dark:hover:bg-yellow-950/40',
                                                        )}
                                                    >
                                                        {value ?? ''}
                                                    </button>
                                                </td>
                                            );
                                        })}
                                    </tr>
                                ))}
                                {(
                                    [
                                        ['mulai', 'MULAI (WITA)'],
                                        ['selesai', 'SELESAI (WITA)'],
                                    ] as const
                                ).map(([key, label]) => (
                                    <tr
                                        key={key}
                                        className="bg-muted/40"
                                    >
                                        <td className="border border-black dark:border-white/60" />
                                        <td className="border border-black dark:border-white/60 px-2 py-1.5 font-semibold">
                                            {label}
                                        </td>
                                        {entries.map((d) => (
                                            <td
                                                key={d.day}
                                                className="border border-black dark:border-white/60 p-0"
                                            >
                                                <Input
                                                    type="time"
                                                    value={d[key]}
                                                    disabled={!can_write}
                                                    onChange={(e) =>
                                                        update(d.day, {
                                                            [key]: e.target
                                                                .value,
                                                        })
                                                    }
                                                    className="h-8 rounded-none border-0 bg-transparent px-1 text-[12px] shadow-none focus-visible:ring-0 focus:bg-yellow-50 dark:focus:bg-yellow-950/40"
                                                />
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                                <tr className="bg-muted/40">
                                    <td className="border border-black dark:border-white/60" />
                                    <td className="border border-black dark:border-white/60 px-2 py-1.5 font-semibold">
                                        CATATAN
                                    </td>
                                    {entries.map((d) => (
                                        <td
                                            key={d.day}
                                            className="border border-black dark:border-white/60 p-0"
                                        >
                                            <Input
                                                value={d.catatan}
                                                disabled={!can_write}
                                                placeholder="—"
                                                onChange={(e) =>
                                                    update(d.day, {
                                                        catatan: e.target.value,
                                                    })
                                                }
                                                className="h-8 rounded-none border-0 bg-transparent px-1 text-[12px] shadow-none focus-visible:ring-0 focus:bg-yellow-50 dark:focus:bg-yellow-950/40"
                                            />
                                        </td>
                                    ))}
                                </tr>
                            </tbody>
                        </table>
                    </div>
                )}
                <p className="text-[12px] text-muted-foreground">
                    Klik sel untuk mengganti: kosong → N (normal) → T (tidak
                    normal) → kosong. Kolom tanggal mengikuti rencana di Jadwal
                    P0 - P5; kosongkan satu tanggal untuk menghapus isian dan
                    tanda realisasinya.
                </p>
            </div>
        </>
    );
}

InspeksiP0P5Index.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Laporan Project Pemeliharaan', href: harInput.index() },
        { title: 'Laporan P0 - P5', href: inspeksiP0P5.index() },
    ],
};
