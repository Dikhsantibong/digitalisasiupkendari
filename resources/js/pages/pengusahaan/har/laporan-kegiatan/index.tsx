import { Head, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronRight,
    Cog,
    Copy,
    ListPlus,
    Plus,
    RotateCcw,
    Save,
    Trash2,
    Zap,
} from 'lucide-react';
import { Fragment, useState } from 'react';
import type { ReactNode } from 'react';
import { ExportActions } from '@/components/export-actions';
import { KegiatanPhotos } from '@/components/har/kegiatan-photos';
import type { SavedPhoto } from '@/components/har/kegiatan-photos';
import {
    EntryBadge,
    MobileEntryCard,
    MobileFormScreen,
} from '@/components/mobile/entry-screen';
import { StickyActionBar } from '@/components/mobile/sticky-action-bar';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useCompactLayout, useInMobileShell } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import harPengusahaan from '@/routes/har/pengusahaan';
import laporanKegiatan from '@/routes/har/pengusahaan/laporan-kegiatan';
import type { IdName } from '@/types';

type Category = 'mesin' | 'listrik';

type ServerGroup = {
    mesin: string;
    judul: string;
    jenis_har: string;
    uraian: string[];
};

type TextField =
    | 'hasil_pekerjaan'
    | 'material_nama'
    | 'material_no_part'
    | 'jumlah'
    | 'data'
    | 'no_lh05'
    | 'no_sr_ba'
    | 'no_tug9'
    | 'no_wo_spki';

type ServerEntry = {
    id?: number;
    activity_date: string;
    groups: ServerGroup[];
    photos?: SavedPhoto[];
} & Record<TextField, string>;

/** On screen the activity lines are edited as one text, a line each. */
type Group = {
    mesin: string;
    judul: string;
    jenis_har: string;
    uraian: string;
};

type Entry = {
    key: number;
    /** The saved entry (keeps its pembangkit on save). */
    id?: number;
    activity_date: string;
    groups: Group[];
    /** Eviden foto already saved, and the files chosen since (user, 2026-12-11). */
    photos: SavedPhoto[];
    newPhotos: File[];
} & Record<TextField, string>;

type Props = {
    filters: { unit_id: number; month: number; year: number };
    reports: Record<Category, ServerEntry[]>;
    machines: string[];
    /** Harmes / Harlist / Koordinator: the pembangkit they are limited to (null = the whole UL, TL). */
    scope_units?: string[] | null;
    document: { number: string; revision: string; date: string };
    options: { units: IdName[]; years: number[] };
    can_write: boolean;
};

const TABS: {
    key: Category;
    label: string;
    title: string;
    srLabel: string;
    woLabel: string;
}[] = [
    {
        key: 'mesin',
        label: 'Pemeliharaan Mesin',
        title: 'LAPORAN KEGIATAN PEMELIHARAAN MESIN PEMBANGKIT',
        srLabel: 'NO. SR',
        woLabel: 'NO. WO',
    },
    {
        key: 'listrik',
        label: 'Pemeliharaan Listrik & Kontrol',
        title: 'LAPORAN KEGIATAN PEMELIHARAAN LISTRIK & KONTROL PEMBANGKIT',
        srLabel: 'NO. BA',
        woLabel: 'NO. SPKI',
    },
];

const JENIS_HAR = ['PREVENTIV', 'P0', 'P1', 'P2', 'P3', 'P4', 'P5', 'K', '-'];

const HASIL = ['Baik', 'Belum Selesai', 'Menunggu Material'];

const JUDUL = [
    'PREVENTIV MAINTENANCE P1',
    'PREVENTIV MAINTENANCE P2',
    'PEMELIHARAAN P3',
    'PEMELIHARAAN P4',
    'PEMELIHARAAN P5',
    'CORRECTIVE MAINTENANCE',
    'UMUM',
];

const KETERANGAN_FIELDS: {
    key: TextField;
    label: (tab: (typeof TABS)[number]) => string;
    placeholder: (tab: (typeof TABS)[number]) => string;
    shortPlaceholder: (tab: (typeof TABS)[number]) => string;
    wide?: boolean;
}[] = [
    {
        key: 'data',
        label: () => 'DATA',
        placeholder: () => 'Contoh: Ada / -',
        shortPlaceholder: () => 'Ada / -',
    },
    {
        key: 'no_lh05',
        label: () => 'NO. LH 05',
        placeholder: () => 'Contoh: LH05/001',
        shortPlaceholder: () => 'LH05/...',
    },
    {
        key: 'no_sr_ba',
        label: (tab) => tab.srLabel,
        placeholder: (tab) =>
            tab.key === 'mesin' ? 'Contoh: SR-001' : 'Contoh: BA-001',
        shortPlaceholder: (tab) => (tab.key === 'mesin' ? 'SR-...' : 'BA-...'),
    },
    {
        key: 'no_tug9',
        label: () => 'NO. TUG 9',
        placeholder: () => 'Contoh: TUG9/012',
        shortPlaceholder: () => 'TUG9/...',
    },
    {
        key: 'no_wo_spki',
        label: (tab) => tab.woLabel,
        placeholder: (tab) =>
            tab.key === 'mesin'
                ? 'Contoh (1 nomor per baris):\nWO13410'
                : 'Contoh (1 nomor per baris):\nSPKI/001',
        shortPlaceholder: (tab) => (tab.key === 'mesin' ? 'WO...' : 'SPKI/...'),
        wide: true,
    },
];

const PRINT_CSS = `
@media print {
    @page { size: A4 landscape; margin: 6mm; }
    body * { visibility: hidden !important; }
    .print-container, .print-container * { visibility: visible !important; }
    .print-container { position: absolute !important; left: 0 !important; top: 0 !important; width: 100% !important; background: #fff !important; color: #000 !important; }
    .no-print { display: none !important; }
}
`;

const cell = 'border border-black align-middle dark:border-neutral-500';
const head =
    'border border-black px-1 py-1 text-center text-[10px] font-bold dark:border-neutral-500';
const field =
    'w-full bg-transparent text-[11px] focus:bg-background focus:outline-none print:hidden';

let nextKey = 1;

const blankGroup = (): Group => ({
    mesin: '',
    judul: '',
    jenis_har: '',
    uraian: '',
});

const blankEntry = (): Entry => ({
    key: nextKey++,
    activity_date: '',
    groups: [blankGroup()],
    hasil_pekerjaan: 'Baik',
    material_nama: '',
    material_no_part: '',
    jumlah: '',
    data: '',
    no_lh05: '',
    no_sr_ba: '',
    no_tug9: '',
    no_wo_spki: '',
    photos: [],
    newPhotos: [],
});

const toEntries = (entries: ServerEntry[]): Entry[] =>
    entries.map((entry) => ({
        ...blankEntry(),
        ...entry,
        key: nextKey++,
        photos: entry.photos ?? [],
        newPhotos: [],
        groups: (entry.groups.length
            ? entry.groups
            : [{ mesin: '', judul: '', jenis_har: '', uraian: [] }]
        ).map((g) => ({
            mesin: g.mesin ?? '',
            judul: g.judul ?? '',
            jenis_har: g.jenis_har ?? '',
            uraian: (g.uraian ?? []).join('\n'),
        })),
    }));

const lines = (text: string): string[] =>
    text
        .split('\n')
        .map((line) => line.replace(/^\s*-\s*/, '').trim())
        .filter(Boolean);

const machineOptions = (machines: string[], current: string): string[] => {
    const unique = Array.from(new Set([...machines, 'UMUM']));
    const trimmed = current.trim();

    if (trimmed !== '' && !unique.includes(trimmed)) {
        return [trimmed, ...unique];
    }

    return unique;
};

const cloneEntry = (entry: Entry, resetMeta = false): Entry => ({
    ...entry,
    key: resetMeta ? nextKey++ : entry.key,
    activity_date: resetMeta ? '' : entry.activity_date,
    no_wo_spki: resetMeta ? '' : entry.no_wo_spki,
    photos: resetMeta ? [] : entry.photos,
    newPhotos: resetMeta ? [] : entry.newPhotos,
    groups: entry.groups.map((g) => ({ ...g })),
});

const hasilTone = (hasil: string): 'done' | 'open' | 'info' => {
    const normalized = hasil.trim().toLowerCase();

    if (normalized === 'baik') {
        return 'done';
    }

    if (normalized.includes('belum') || normalized.includes('menunggu')) {
        return 'open';
    }

    return 'info';
};

const printDate = (iso: string): string => {
    if (!iso) {
        return '';
    }

    const [y, m, d] = iso.split('-').map(Number);

    return `${String(d).padStart(2, '0')}-${OPERASI_MONTHS[m - 1] ?? ''}-${String(y).slice(-2)}`;
};

/**
 * Akses 2 — Laporan Kegiatan Pemeliharaan Mesin Pembangkit and
 * Listrik & Kontrol Pembangkit. Each numbered entry has one or more machine
 * groups (title, jenis HAR and activity lines) and shared result, material and
 * keterangan columns — laid out like the paper form, printed A4 landscape.
 */
export default function LaporanKegiatanPage({
    filters,
    reports,
    machines,
    scope_units = null,
    document,
    options,
    can_write,
}: Props) {
    const compact = useCompactLayout();
    const inShell = useInMobileShell();
    const [category, setCategory] = useState<Category>('mesin');
    const [editing, setEditing] = useState<{
        entry: Entry;
        isNew: boolean;
    } | null>(null);
    const [entries, setEntries] = useState<Record<Category, Entry[]>>(() => ({
        mesin: toEntries(reports.mesin),
        listrik: toEntries(reports.listrik),
    }));
    const [dirty, setDirty] = useState<Record<Category, boolean>>({
        mesin: false,
        listrik: false,
    });
    const [saving, setSaving] = useState(false);

    const signature = `${filters.unit_id}-${filters.month}-${filters.year}`;
    const [lastSignature, setLastSignature] = useState(signature);

    if (signature !== lastSignature) {
        setLastSignature(signature);
        setEntries({
            mesin: toEntries(reports.mesin),
            listrik: toEntries(reports.listrik),
        });
        setDirty({ mesin: false, listrik: false });
        setEditing(null);
    }

    const tab = TABS.find((t) => t.key === category) ?? TABS[0];
    const rows = entries[category];
    const anyDirty = dirty.mesin || dirty.listrik;
    const monthTitle = `${(OPERASI_MONTHS[filters.month - 1] ?? '').toUpperCase()} ${filters.year}`;

    const visit = (patch: Partial<Props['filters']>) => {
        if (
            anyDirty &&
            !window.confirm(
                'Ada perubahan belum disimpan. Yakin ingin berpindah periode?',
            )
        ) {
            return;
        }

        router.get(
            laporanKegiatan.index().url,
            { ...filters, ...patch },
            { preserveScroll: true, replace: true },
        );
    };

    const change = (next: (current: Entry[]) => Entry[]) => {
        setEntries((prev) => ({ ...prev, [category]: next(prev[category]) }));
        setDirty((prev) => ({ ...prev, [category]: true }));
    };

    const setEntry = (key: number, patch: Partial<Entry>) =>
        change((current) =>
            current.map((e) => (e.key === key ? { ...e, ...patch } : e)),
        );

    const setGroup = (key: number, index: number, patch: Partial<Group>) =>
        change((current) =>
            current.map((e) =>
                e.key === key
                    ? {
                          ...e,
                          groups: e.groups.map((g, i) =>
                              i === index ? { ...g, ...patch } : g,
                          ),
                      }
                    : e,
            ),
        );

    const addEntry = () => change((current) => [...current, blankEntry()]);

    const duplicate = (key: number) =>
        change((current) =>
            current.flatMap((e) =>
                e.key === key
                    ? [
                          e,
                          {
                              ...e,
                              key: nextKey++,
                              activity_date: '',
                              groups: e.groups.map((g) => ({ ...g })),
                              no_wo_spki: '',
                              photos: [],
                              newPhotos: [],
                          },
                      ]
                    : [e],
            ),
        );

    const remove = (key: number) => {
        if (window.confirm('Hapus kegiatan ini?')) {
            change((current) => current.filter((e) => e.key !== key));
        }
    };

    const addGroup = (key: number) =>
        change((current) =>
            current.map((e) =>
                e.key === key
                    ? { ...e, groups: [...e.groups, blankGroup()] }
                    : e,
            ),
        );

    const removeGroup = (key: number, index: number) =>
        change((current) =>
            current.map((e) =>
                e.key === key && e.groups.length > 1
                    ? { ...e, groups: e.groups.filter((_, i) => i !== index) }
                    : e,
            ),
        );

    const reset = () => {
        if (
            window.confirm(
                'Batalkan seluruh perubahan dan kembalikan ke data tersimpan?',
            )
        ) {
            setEntries({
                mesin: toEntries(reports.mesin),
                listrik: toEntries(reports.listrik),
            });
            setDirty({ mesin: false, listrik: false });
        }
    };

    const submitCategoryEntries = (
        cat: Category,
        nextList: Entry[],
        onSaved?: () => void,
        onDone?: () => void,
    ) =>
        router.post(
            laporanKegiatan.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                category: cat,
                entries: nextList.map((e) => ({
                    id: e.id ?? null,
                    activity_date: e.activity_date || null,
                    groups: e.groups.map((g) => ({
                        mesin: g.mesin,
                        judul: g.judul,
                        jenis_har: g.jenis_har,
                        uraian: lines(g.uraian),
                    })),
                    hasil_pekerjaan: e.hasil_pekerjaan,
                    material_nama: e.material_nama,
                    material_no_part: e.material_no_part,
                    jumlah: e.jumlah,
                    data: e.data,
                    no_lh05: e.no_lh05,
                    no_sr_ba: e.no_sr_ba,
                    no_tug9: e.no_tug9,
                    no_wo_spki: e.no_wo_spki,
                    photos: e.photos.map((photo) => photo.path),
                    new_photos: e.newPhotos,
                })),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) => {
                    // The saved entries come back in the same order: take their stored photos.
                    const saved =
                        (page.props.reports as Props['reports'] | undefined)?.[
                            cat
                        ] ?? [];
                    const withPhotos = nextList.map((e, i) => ({
                        ...e,
                        photos: saved[i]?.photos ?? e.photos,
                        newPhotos: [],
                    }));
                    setEntries((prev) => ({ ...prev, [cat]: withPhotos }));
                    setDirty((prev) => ({ ...prev, [cat]: false }));
                    onSaved?.();
                },
                onFinish: onDone,
            },
        );

    const post = (cat: Category, onDone: () => void) =>
        submitCategoryEntries(cat, entries[cat], undefined, onDone);

    // Saves every changed report (Mesin and/or Listrik & Kontrol), one after the other.
    const save = () => {
        const pending = (['mesin', 'listrik'] as Category[]).filter(
            (c) => dirty[c],
        );

        if (pending.length === 0) {
            return;
        }

        setSaving(true);
        const next = (index: number) => {
            if (index >= pending.length) {
                setSaving(false);

                return;
            }

            post(pending[index], () => next(index + 1));
        };

        next(0);
    };

    const textCell = (
        entry: Entry,
        key: TextField,
        rowSpan: number,
        placeholder = '',
        className = '',
    ) => (
        <td
            rowSpan={rowSpan}
            className={cn(cell, 'p-1 text-center text-[11px]', className)}
        >
            {can_write && (
                <textarea
                    value={entry[key]}
                    onChange={(e) =>
                        setEntry(entry.key, { [key]: e.target.value })
                    }
                    rows={Math.max(1, entry[key].split('\n').length)}
                    placeholder={placeholder}
                    className={cn(
                        field,
                        'resize-none text-center placeholder:text-neutral-400',
                    )}
                    aria-label={key}
                />
            )}
            <span
                className={cn(
                    'whitespace-pre-line',
                    can_write && 'hidden print:inline',
                )}
            >
                {entry[key]}
            </span>
        </td>
    );

    const actions = (
        <>
            {anyDirty && (
                <Button
                    variant="outline"
                    onClick={reset}
                    disabled={saving}
                    className="gap-1.5"
                >
                    <RotateCcw className="size-4" />
                    Reset
                </Button>
            )}
            {can_write && (
                <Button
                    variant="outline"
                    onClick={addEntry}
                    className="gap-1.5"
                >
                    <Plus className="size-4" />
                    Tambah Kegiatan
                </Button>
            )}
            {can_write && (
                <Button
                    onClick={save}
                    disabled={saving || !anyDirty}
                    className="gap-1.5"
                >
                    <Save className="size-4" />
                    {saving ? 'Menyimpan…' : 'Simpan'}
                </Button>
            )}
        </>
    );

    const datalists = (
        <>
            <datalist id="lk-jenis">
                {JENIS_HAR.map((j) => (
                    <option key={j} value={j} />
                ))}
            </datalist>
            <datalist id="lk-judul">
                {JUDUL.map((j) => (
                    <option key={j} value={j} />
                ))}
            </datalist>
            <datalist id="lk-hasil">
                {HASIL.map((h) => (
                    <option key={h} value={h} />
                ))}
            </datalist>
        </>
    );

    const saveDraft = () => {
        if (!editing || saving) {
            return;
        }

        const nextList = editing.isNew
            ? [...entries[category], editing.entry]
            : entries[category].map((item) =>
                  item.key === editing.entry.key ? editing.entry : item,
              );

        setSaving(true);
        submitCategoryEntries(
            category,
            nextList,
            () => setEditing(null),
            () => setSaving(false),
        );
    };

    const deleteDraft = () => {
        if (
            !editing ||
            editing.isNew ||
            saving ||
            !window.confirm('Hapus kegiatan ini?')
        ) {
            return;
        }

        const nextList = entries[category].filter(
            (item) => item.key !== editing.entry.key,
        );

        setSaving(true);
        submitCategoryEntries(
            category,
            nextList,
            () => setEditing(null),
            () => setSaving(false),
        );
    };

    const patchDraft = (patch: Partial<Entry>) =>
        setEditing((prev) =>
            prev ? { ...prev, entry: { ...prev.entry, ...patch } } : prev,
        );

    const patchDraftGroup = (index: number, patch: Partial<Group>) =>
        setEditing((prev) =>
            prev
                ? {
                      ...prev,
                      entry: {
                          ...prev.entry,
                          groups: prev.entry.groups.map((g, i) =>
                              i === index ? { ...g, ...patch } : g,
                          ),
                      },
                  }
                : prev,
        );

    const addDraftGroup = () =>
        setEditing((prev) =>
            prev
                ? {
                      ...prev,
                      entry: {
                          ...prev.entry,
                          groups: [...prev.entry.groups, blankGroup()],
                      },
                  }
                : prev,
        );

    const removeDraftGroup = (index: number) =>
        setEditing((prev) =>
            prev && prev.entry.groups.length > 1
                ? {
                      ...prev,
                      entry: {
                          ...prev.entry,
                          groups: prev.entry.groups.filter(
                              (_, i) => i !== index,
                          ),
                      },
                  }
                : prev,
        );

    if (compact) {
        const monthLabel = OPERASI_MONTHS[filters.month - 1] ?? '';
        const today = new Date();
        const isCurrentPeriod =
            today.getFullYear() === filters.year &&
            today.getMonth() + 1 === filters.month;
        const todayIso = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
        const newEntry = (): Entry => ({
            ...blankEntry(),
            activity_date: isCurrentPeriod ? todayIso : '',
        });
        const draft = editing?.entry;
        const materialFilled = draft
            ? [draft.material_nama, draft.material_no_part, draft.jumlah].some(
                  (v) => v.trim() !== '',
              )
            : false;
        const documentsFilled = draft
            ? KETERANGAN_FIELDS.filter((f) => draft[f.key].trim() !== '').length
            : 0;

        return (
            <>
                <Head title={`Laporan Kegiatan Pemeliharaan — ${tab.label}`} />
                {datalists}

                <div
                    className={cn(
                        'flex flex-1 flex-col gap-3 p-4',
                        can_write ? 'pb-28' : 'pb-8',
                    )}
                >
                    {!inShell && (
                        <button
                            type="button"
                            onClick={() =>
                                router.get(harPengusahaan.index('input').url)
                            }
                            className="inline-flex w-fit items-center gap-1.5 text-xs font-medium text-muted-foreground hover:text-foreground"
                        >
                            <ArrowLeft className="size-3.5" />
                            Kembali ke Input Pemeliharaan
                        </button>
                    )}

                    <div className="flex flex-col gap-2.5 rounded-xl border border-border bg-card p-3">
                        <p className="text-[13px] text-muted-foreground">
                            Periode{' '}
                            <span className="font-semibold text-foreground">
                                {monthLabel} {filters.year}
                            </span>
                        </p>
                        {scope_units && (
                            <p className="text-xs text-muted-foreground">
                                Data &amp; pilihan mesin:{' '}
                                <span className="font-semibold text-foreground">
                                    {scope_units.join(', ')}
                                </span>
                            </p>
                        )}
                        {options.units.length > 1 && (
                            <OperasiSelect
                                label="Unit Layanan (UL)"
                                value={String(filters.unit_id)}
                                onChange={(v) => visit({ unit_id: Number(v) })}
                                options={options.units.map((u) => ({
                                    value: String(u.id),
                                    label: u.name,
                                }))}
                                className="w-full"
                            />
                        )}
                        <div className="grid grid-cols-2 gap-2">
                            <OperasiSelect
                                label="Bulan"
                                value={String(filters.month)}
                                onChange={(v) => visit({ month: Number(v) })}
                                options={OPERASI_MONTHS.map((label, index) => ({
                                    value: String(index + 1),
                                    label,
                                }))}
                                className="w-full"
                            />
                            <OperasiSelect
                                label="Tahun"
                                value={String(filters.year)}
                                onChange={(v) => visit({ year: Number(v) })}
                                options={options.years.map((y) => ({
                                    value: String(y),
                                    label: String(y),
                                }))}
                                className="w-full"
                            />
                        </div>
                    </div>

                    {/* Mesin | Listrik & Kontrol — one tap, no separate step. */}
                    <div
                        role="tablist"
                        aria-label="Jenis kegiatan"
                        className="grid grid-cols-2 gap-1 rounded-xl bg-muted p-1"
                    >
                        {[
                            {
                                key: 'mesin' as Category,
                                label: 'Mesin',
                                icon: Cog,
                            },
                            {
                                key: 'listrik' as Category,
                                label: 'Listrik & Kontrol',
                                icon: Zap,
                            },
                        ].map((item) => {
                            const Icon = item.icon;
                            const active = category === item.key;

                            return (
                                <button
                                    key={item.key}
                                    type="button"
                                    role="tab"
                                    aria-selected={active}
                                    onClick={() => setCategory(item.key)}
                                    className={cn(
                                        'flex items-center justify-center gap-1.5 rounded-lg px-2 py-2.5 text-[13px] font-semibold transition',
                                        active
                                            ? 'bg-card text-foreground shadow-sm'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    <Icon className="size-4 shrink-0" />
                                    <span className="truncate">
                                        {item.label}
                                    </span>
                                    <span
                                        className={cn(
                                            'rounded-full px-1.5 text-[11px]',
                                            active
                                                ? 'bg-primary/10 text-primary'
                                                : 'bg-background/60',
                                        )}
                                    >
                                        {entries[item.key].length}
                                    </span>
                                </button>
                            );
                        })}
                    </div>

                    {rows.length === 0 ? (
                        <div className="flex flex-col items-center gap-2 rounded-xl border border-dashed border-border bg-card/60 px-6 py-10 text-center">
                            <span className="flex size-11 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                {category === 'mesin' ? (
                                    <Cog className="size-5" />
                                ) : (
                                    <Zap className="size-5" />
                                )}
                            </span>
                            <p className="text-[13.5px] font-semibold text-foreground">
                                Belum ada kegiatan
                            </p>
                            <p className="text-[12.5px] text-muted-foreground">
                                {can_write
                                    ? `Tekan "Tambah Kegiatan" di bawah untuk mencatat pemeliharaan ${category === 'mesin' ? 'mesin' : 'listrik & kontrol'}.`
                                    : `Belum ada kegiatan ${tab.label.toLowerCase()} pada ${monthLabel} ${filters.year}.`}
                            </p>
                        </div>
                    ) : (
                        <div className="flex flex-col gap-2.5">
                            <p className="px-0.5 text-[12px] text-muted-foreground">
                                Ketuk kegiatan untuk melihat atau mengubah.
                            </p>
                            {rows.map((entry, index) => {
                                const machineNames = Array.from(
                                    new Set(
                                        entry.groups
                                            .map((g) => g.mesin.trim())
                                            .filter(Boolean),
                                    ),
                                );
                                const firstJudul =
                                    entry.groups
                                        .map((g) => g.judul.trim())
                                        .find(Boolean) ?? '';
                                const allUraian = entry.groups.flatMap((g) =>
                                    lines(g.uraian),
                                );
                                const jenisList = Array.from(
                                    new Set(
                                        entry.groups
                                            .map((g) => g.jenis_har.trim())
                                            .filter(Boolean),
                                    ),
                                ).join(', ');
                                const hasil = entry.hasil_pekerjaan.trim();

                                return (
                                    <MobileEntryCard
                                        key={entry.key}
                                        leading={index + 1}
                                        title={
                                            machineNames.length > 0
                                                ? machineNames.join(', ')
                                                : firstJudul ||
                                                  `Kegiatan #${index + 1}`
                                        }
                                        subtitle={
                                            allUraian.length > 0
                                                ? `${allUraian[0]}${allUraian.length > 1 ? ` (+${allUraian.length - 1} lainnya)` : ''}`
                                                : firstJudul || undefined
                                        }
                                        badge={
                                            hasil ? (
                                                <EntryBadge
                                                    tone={hasilTone(hasil)}
                                                >
                                                    {hasil}
                                                </EntryBadge>
                                            ) : undefined
                                        }
                                        meta={[
                                            [
                                                'Tanggal',
                                                printDate(
                                                    entry.activity_date,
                                                ) || '—',
                                            ],
                                            ['Jenis HAR', jenisList || '—'],
                                        ]}
                                        onClick={() =>
                                            setEditing({
                                                entry: cloneEntry(entry),
                                                isNew: false,
                                            })
                                        }
                                    />
                                );
                            })}
                        </div>
                    )}
                </div>

                {can_write && editing === null && (
                    <StickyActionBar>
                        <Button
                            size="lg"
                            className="col-span-full w-full gap-1.5"
                            onClick={() =>
                                setEditing({ entry: newEntry(), isNew: true })
                            }
                        >
                            <Plus className="size-4" />
                            Tambah Kegiatan{' '}
                            {category === 'mesin'
                                ? 'Mesin'
                                : 'Listrik & Kontrol'}
                        </Button>
                    </StickyActionBar>
                )}

                {editing !== null && draft !== undefined && (
                    <MobileFormScreen
                        title={editing.isNew ? 'Tambah Kegiatan' : 'Kegiatan'}
                        subtitle={`${tab.label} · ${monthLabel} ${filters.year}`}
                        onBack={() => setEditing(null)}
                        onSave={saveDraft}
                        saving={saving}
                        canWrite={can_write}
                        onDelete={
                            !editing.isNew && can_write
                                ? deleteDraft
                                : undefined
                        }
                    >
                        <MobileField label="Tanggal kegiatan">
                            <Input
                                type="date"
                                value={draft.activity_date}
                                onChange={(e) =>
                                    patchDraft({
                                        activity_date: e.target.value,
                                    })
                                }
                                disabled={!can_write}
                                className="h-11 text-sm"
                            />
                        </MobileField>

                        {draft.groups.map((group, g) => (
                            <div
                                key={g}
                                className="flex flex-col gap-3 rounded-xl border border-border bg-muted/20 p-3"
                            >
                                <div className="flex items-center justify-between">
                                    <span className="text-[13px] font-semibold text-foreground">
                                        {draft.groups.length > 1
                                            ? `Mesin ${g + 1}`
                                            : 'Mesin & pekerjaan'}
                                    </span>
                                    {can_write && draft.groups.length > 1 && (
                                        <button
                                            type="button"
                                            onClick={() => removeDraftGroup(g)}
                                            className="inline-flex items-center gap-1 text-xs font-medium text-destructive"
                                        >
                                            <Trash2 className="size-3.5" />
                                            Hapus
                                        </button>
                                    )}
                                </div>

                                <MobileField label="Mesin" as="div">
                                    <Select
                                        value={group.mesin}
                                        onValueChange={(value) =>
                                            patchDraftGroup(g, {
                                                mesin: value,
                                            })
                                        }
                                        disabled={!can_write}
                                    >
                                        <SelectTrigger
                                            aria-label="Mesin"
                                            className="h-11 w-full bg-background text-sm data-[size=default]:h-11"
                                        >
                                            <SelectValue placeholder="Pilih mesin" />
                                        </SelectTrigger>
                                        <SelectContent position="popper">
                                            {machineOptions(
                                                machines,
                                                group.mesin,
                                            ).map((m) => (
                                                <SelectItem
                                                    key={m}
                                                    value={m}
                                                    className="py-2.5 text-sm"
                                                >
                                                    {m}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </MobileField>

                                <MobileField label="Jenis HAR" as="div">
                                    <ChoiceChips
                                        options={JENIS_HAR}
                                        value={group.jenis_har}
                                        onChange={(value) =>
                                            patchDraftGroup(g, {
                                                jenis_har: value,
                                            })
                                        }
                                        disabled={!can_write}
                                    />
                                </MobileField>

                                <MobileField label="Pekerjaan yang dilakukan (satu per baris)">
                                    <Textarea
                                        value={group.uraian}
                                        onChange={(e) =>
                                            patchDraftGroup(g, {
                                                uraian: e.target.value,
                                            })
                                        }
                                        disabled={!can_write}
                                        rows={4}
                                        placeholder={
                                            'Contoh:\nPengecekan tekanan kompresi\nPembersihan filter oli'
                                        }
                                        className="text-sm"
                                    />
                                </MobileField>

                                <MobileField label="Judul kegiatan (opsional)">
                                    <Input
                                        list="lk-judul"
                                        value={group.judul}
                                        onChange={(e) =>
                                            patchDraftGroup(g, {
                                                judul: e.target.value,
                                            })
                                        }
                                        disabled={!can_write}
                                        placeholder="Contoh: PREVENTIV MAINTENANCE P2"
                                        className="h-11 text-sm"
                                    />
                                </MobileField>
                            </div>
                        ))}

                        {can_write && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={addDraftGroup}
                                className="w-full gap-1.5"
                            >
                                <ListPlus className="size-4" />
                                Tambah mesin lain
                            </Button>
                        )}

                        <MobileField label="Hasil pekerjaan" as="div">
                            <ChoiceChips
                                options={HASIL}
                                value={draft.hasil_pekerjaan}
                                onChange={(value) =>
                                    patchDraft({ hasil_pekerjaan: value })
                                }
                                disabled={!can_write}
                            />
                        </MobileField>

                        <FoldSection
                            title="Material terpakai"
                            hint={materialFilled ? 'Terisi' : 'Opsional'}
                            defaultOpen={materialFilled}
                        >
                            <MobileField label="Nama material">
                                <Input
                                    value={draft.material_nama}
                                    onChange={(e) =>
                                        patchDraft({
                                            material_nama: e.target.value,
                                        })
                                    }
                                    disabled={!can_write}
                                    placeholder="Contoh: Filter oli"
                                    className="h-11 text-sm"
                                />
                            </MobileField>
                            <div className="grid grid-cols-2 gap-2">
                                <MobileField label="No. part">
                                    <Input
                                        value={draft.material_no_part}
                                        onChange={(e) =>
                                            patchDraft({
                                                material_no_part:
                                                    e.target.value,
                                            })
                                        }
                                        disabled={!can_write}
                                        placeholder="PN-12345"
                                        className="h-11 text-sm"
                                    />
                                </MobileField>
                                <MobileField label="Jumlah">
                                    <Input
                                        value={draft.jumlah}
                                        onChange={(e) =>
                                            patchDraft({
                                                jumlah: e.target.value,
                                            })
                                        }
                                        disabled={!can_write}
                                        placeholder="2 bh"
                                        className="h-11 text-sm"
                                    />
                                </MobileField>
                            </div>
                        </FoldSection>

                        <FoldSection
                            title="Eviden foto"
                            hint={
                                draft.photos.length + draft.newPhotos.length > 0
                                    ? `${draft.photos.length + draft.newPhotos.length} foto`
                                    : 'Opsional'
                            }
                            defaultOpen={
                                draft.photos.length + draft.newPhotos.length > 0
                            }
                        >
                            <KegiatanPhotos
                                photos={draft.photos}
                                files={draft.newPhotos}
                                onChange={(photos, newPhotos) =>
                                    patchDraft({ photos, newPhotos })
                                }
                                disabled={!can_write}
                            />
                        </FoldSection>

                        <FoldSection
                            title="Nomor dokumen"
                            hint={
                                documentsFilled > 0
                                    ? `${documentsFilled} terisi`
                                    : 'Opsional'
                            }
                            defaultOpen={documentsFilled > 0}
                        >
                            <div className="grid grid-cols-2 gap-2">
                                {KETERANGAN_FIELDS.map((f) => (
                                    <div
                                        key={f.key}
                                        className={f.wide ? 'col-span-2' : ''}
                                    >
                                        <MobileField label={f.label(tab)}>
                                            {f.wide ? (
                                                <Textarea
                                                    value={draft[f.key]}
                                                    onChange={(e) =>
                                                        patchDraft({
                                                            [f.key]:
                                                                e.target.value,
                                                        })
                                                    }
                                                    disabled={!can_write}
                                                    rows={2}
                                                    className="text-sm"
                                                    placeholder={f.placeholder(
                                                        tab,
                                                    )}
                                                />
                                            ) : (
                                                <Input
                                                    value={draft[f.key]}
                                                    onChange={(e) =>
                                                        patchDraft({
                                                            [f.key]:
                                                                e.target.value,
                                                        })
                                                    }
                                                    disabled={!can_write}
                                                    placeholder={f.shortPlaceholder(
                                                        tab,
                                                    )}
                                                    className="h-11 text-sm"
                                                />
                                            )}
                                        </MobileField>
                                    </div>
                                ))}
                            </div>
                        </FoldSection>

                        {!editing.isNew && can_write && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() =>
                                    setEditing({
                                        entry: cloneEntry(draft, true),
                                        isNew: true,
                                    })
                                }
                                className="w-full gap-1.5 text-muted-foreground"
                            >
                                <Copy className="size-4" />
                                Salin jadi kegiatan baru
                            </Button>
                        )}
                    </MobileFormScreen>
                )}
            </>
        );
    }

    return (
        <>
            <Head title={`Laporan Kegiatan Pemeliharaan — ${tab.label}`} />
            <style>{PRINT_CSS}</style>
            {datalists}

            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="no-print flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                    <div className="flex min-w-0 items-start gap-3">
                        {!inShell && (
                            <Button
                                variant="outline"
                                size="icon"
                                onClick={() =>
                                    router.get(
                                        harPengusahaan.index('input').url,
                                    )
                                }
                                title="Kembali ke Input Pemeliharaan"
                                className="shrink-0"
                            >
                                <ArrowLeft className="size-4" />
                            </Button>
                        )}
                        <div className="min-w-0">
                            <h1 className="text-lg font-bold text-foreground md:text-xl">
                                Laporan Kegiatan Pemeliharaan
                            </h1>
                            <p className="text-xs text-muted-foreground">
                                Kegiatan pemeliharaan mesin serta listrik &amp;
                                kontrol pembangkit per bulan: uraian per mesin,
                                jenis HAR, material dan keterangan.
                            </p>
                            {scope_units && (
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Menampilkan data &amp; mesin{' '}
                                    <span className="font-semibold text-foreground">
                                        {scope_units.join(', ')}
                                    </span>{' '}
                                    saja.
                                </p>
                            )}
                        </div>
                    </div>
                </div>

                <div className="no-print flex flex-col gap-3 rounded-lg border border-border bg-card p-3 sm:flex-row sm:flex-wrap sm:items-end">
                    <OperasiSelect
                        label="Unit Layanan (UL)"
                        value={String(filters.unit_id)}
                        onChange={(v) => visit({ unit_id: Number(v) })}
                        options={options.units.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))}
                        className="w-full sm:w-48"
                    />
                    <OperasiSelect
                        label="Bulan"
                        value={String(filters.month)}
                        onChange={(v) => visit({ month: Number(v) })}
                        options={OPERASI_MONTHS.map((label, index) => ({
                            value: String(index + 1),
                            label,
                        }))}
                        className="w-full sm:w-40"
                    />
                    <OperasiSelect
                        label="Tahun"
                        value={String(filters.year)}
                        onChange={(v) => visit({ year: Number(v) })}
                        options={options.years.map((y) => ({
                            value: String(y),
                            label: String(y),
                        }))}
                        className="w-full sm:w-32"
                    />
                    {anyDirty && (
                        <div className="flex items-center gap-1.5 pb-2 text-xs font-medium text-amber-600 dark:text-amber-400">
                            <span className="size-2 animate-pulse rounded-full bg-amber-500" />
                            Ada perubahan belum disimpan
                        </div>
                    )}
                    <ExportActions
                        pdfUrl={
                            laporanKegiatan.pdf({
                                query: {
                                    unit_id: filters.unit_id,
                                    month: filters.month,
                                    year: filters.year,
                                },
                            }).url
                        }
                        name="Laporan Kegiatan Pemeliharaan"
                        dirty={anyDirty}
                    >
                        {actions}
                    </ExportActions>
                </div>

                <div className="no-print flex gap-1.5 overflow-x-auto pb-1">
                    {TABS.map((t, index) => (
                        <button
                            key={t.key}
                            type="button"
                            onClick={() => setCategory(t.key)}
                            className={cn(
                                'shrink-0 rounded-lg border px-3 py-1.5 text-xs font-semibold transition',
                                t.key === category
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-card text-foreground hover:bg-muted',
                            )}
                        >
                            {index + 1}. {t.label} ({entries[t.key].length})
                            {dirty[t.key] ? ' •' : ''}
                        </button>
                    ))}
                </div>

                <div className="print-container overflow-x-auto rounded-md border border-border bg-white p-2 text-black">
                    <div className="min-w-[1200px]">
                        {/* Kop */}
                        <table className="w-full border-collapse">
                            <tbody>
                                <tr>
                                    <td className="w-48 border border-black p-2">
                                        <img
                                            src="/logo/sidebar-logo.png"
                                            alt="PLN Nusantara Power"
                                            className="max-h-10 object-contain"
                                        />
                                    </td>
                                    <td className="border border-black p-2 text-center">
                                        <div className="text-sm font-bold">
                                            PT. PLN NUSANTARA POWER
                                        </div>
                                        <div className="text-sm font-bold">
                                            UNIT PEMBANGKITAN KENDARI
                                        </div>
                                    </td>
                                    <td className="w-48 border border-black p-2">
                                        <img
                                            src="/logo/k3.png"
                                            alt="K3"
                                            className="ml-auto max-h-10 object-contain"
                                        />
                                    </td>
                                </tr>
                                <tr>
                                    <td
                                        colSpan={2}
                                        className="border border-black p-3 text-center text-[13px] font-bold"
                                    >
                                        {tab.title} BULAN {monthTitle}
                                    </td>
                                    <td className="border border-black p-1.5 text-[10px]">
                                        <dl className="grid grid-cols-[76px_1fr]">
                                            <dt>No. Dokumen</dt>
                                            <dd>: {document.number}</dd>
                                            <dt>Revisi</dt>
                                            <dd>: {document.revision}</dd>
                                            <dt>Tanggal</dt>
                                            <dd>: {document.date}</dd>
                                        </dl>
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <table className="excel-sheet mt-1 w-full border-collapse">
                            <thead>
                                <tr>
                                    <th rowSpan={2} className={cn(head, 'w-8')}>
                                        NO
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className={cn(head, 'w-28')}
                                    >
                                        TANGGAL
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className={cn(head, 'w-24')}
                                    >
                                        MESIN
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className={cn(head, 'min-w-80')}
                                    >
                                        URAIAN KEGIATAN
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className={cn(head, 'w-20')}
                                    >
                                        JENIS HAR
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className={cn(head, 'w-16')}
                                    >
                                        HSL. PEK.
                                    </th>
                                    <th colSpan={2} className={head}>
                                        MATERIAL TERPAKAI
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className={cn(head, 'w-24')}
                                    >
                                        JUMLAH
                                    </th>
                                    <th
                                        colSpan={KETERANGAN_FIELDS.length}
                                        className={head}
                                    >
                                        KETERANGAN
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className={cn(head, 'no-print w-32')}
                                    >
                                        EVIDEN FOTO
                                    </th>
                                    {can_write && (
                                        <th
                                            rowSpan={2}
                                            className={cn(
                                                head,
                                                'no-print w-20',
                                            )}
                                            aria-label="Aksi"
                                        />
                                    )}
                                </tr>
                                <tr>
                                    <th className={cn(head, 'w-32')}>NAMA</th>
                                    <th className={cn(head, 'w-20')}>
                                        NO. PART
                                    </th>
                                    {KETERANGAN_FIELDS.map((f) => (
                                        <th
                                            key={f.key}
                                            className={cn(
                                                head,
                                                f.wide ? 'w-36' : 'w-16',
                                            )}
                                        >
                                            {f.label(tab)}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {rows.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={
                                                10 +
                                                KETERANGAN_FIELDS.length +
                                                (can_write ? 1 : 0)
                                            }
                                            className={cn(
                                                cell,
                                                'p-6 text-center text-xs text-neutral-500',
                                            )}
                                        >
                                            Belum ada kegiatan bulan ini. Klik
                                            &quot;Tambah Kegiatan&quot;.
                                        </td>
                                    </tr>
                                )}
                                {rows.map((entry, index) => {
                                    const span = entry.groups.length;

                                    return (
                                        <Fragment key={entry.key}>
                                            {entry.groups.map((group, g) => (
                                                <tr key={g}>
                                                    {g === 0 && (
                                                        <>
                                                            <td
                                                                rowSpan={span}
                                                                className={cn(
                                                                    cell,
                                                                    'text-center text-[11px]',
                                                                )}
                                                            >
                                                                {index + 1}
                                                            </td>
                                                            <td
                                                                rowSpan={span}
                                                                className={cn(
                                                                    cell,
                                                                    'p-1 text-center text-[11px]',
                                                                )}
                                                            >
                                                                {can_write && (
                                                                    <input
                                                                        type="date"
                                                                        value={
                                                                            entry.activity_date
                                                                        }
                                                                        onChange={(
                                                                            e,
                                                                        ) =>
                                                                            setEntry(
                                                                                entry.key,
                                                                                {
                                                                                    activity_date:
                                                                                        e
                                                                                            .target
                                                                                            .value,
                                                                                },
                                                                            )
                                                                        }
                                                                        className={
                                                                            field
                                                                        }
                                                                        aria-label={`Tanggal kegiatan ${index + 1}`}
                                                                    />
                                                                )}
                                                                <span
                                                                    className={
                                                                        can_write
                                                                            ? 'hidden print:inline'
                                                                            : ''
                                                                    }
                                                                >
                                                                    {printDate(
                                                                        entry.activity_date,
                                                                    )}
                                                                </span>
                                                            </td>
                                                        </>
                                                    )}
                                                    <td
                                                        className={cn(
                                                            cell,
                                                            'p-1 text-center text-[11px]',
                                                        )}
                                                    >
                                                        {can_write && (
                                                            <select
                                                                value={
                                                                    group.mesin
                                                                }
                                                                onChange={(e) =>
                                                                    setGroup(
                                                                        entry.key,
                                                                        g,
                                                                        {
                                                                            mesin: e
                                                                                .target
                                                                                .value,
                                                                        },
                                                                    )
                                                                }
                                                                aria-label={`Mesin kegiatan ${index + 1}`}
                                                                className={cn(
                                                                    field,
                                                                    'text-center',
                                                                )}
                                                            >
                                                                <option value="">
                                                                    Pilih mesin
                                                                </option>
                                                                {machineOptions(
                                                                    machines,
                                                                    group.mesin,
                                                                ).map((m) => (
                                                                    <option
                                                                        key={m}
                                                                        value={
                                                                            m
                                                                        }
                                                                    >
                                                                        {m}
                                                                    </option>
                                                                ))}
                                                            </select>
                                                        )}
                                                        <span
                                                            className={
                                                                can_write
                                                                    ? 'hidden print:inline'
                                                                    : ''
                                                            }
                                                        >
                                                            {group.mesin}
                                                        </span>
                                                    </td>
                                                    <td
                                                        className={cn(
                                                            cell,
                                                            'p-0 text-[11px]',
                                                        )}
                                                    >
                                                        {can_write && (
                                                            <div className="flex flex-col gap-0.5 p-1 print:hidden">
                                                                <input
                                                                    list="lk-judul"
                                                                    value={
                                                                        group.judul
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        setGroup(
                                                                            entry.key,
                                                                            g,
                                                                            {
                                                                                judul: e
                                                                                    .target
                                                                                    .value,
                                                                            },
                                                                        )
                                                                    }
                                                                    placeholder="Judul, mis. PREVENTIV MAINTENANCE P2"
                                                                    className={cn(
                                                                        field,
                                                                        'font-bold underline',
                                                                    )}
                                                                />
                                                                <textarea
                                                                    value={
                                                                        group.uraian
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        setGroup(
                                                                            entry.key,
                                                                            g,
                                                                            {
                                                                                uraian: e
                                                                                    .target
                                                                                    .value,
                                                                            },
                                                                        )
                                                                    }
                                                                    rows={Math.max(
                                                                        3,
                                                                        group.uraian.split(
                                                                            '\n',
                                                                        )
                                                                            .length,
                                                                    )}
                                                                    placeholder="Satu kegiatan per baris"
                                                                    className={cn(
                                                                        field,
                                                                        'resize-y leading-5',
                                                                    )}
                                                                />
                                                                {entry.groups
                                                                    .length >
                                                                    1 && (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() =>
                                                                            removeGroup(
                                                                                entry.key,
                                                                                g,
                                                                            )
                                                                        }
                                                                        className="no-print self-start text-[10px] text-destructive hover:underline"
                                                                    >
                                                                        Hapus
                                                                        mesin
                                                                        ini
                                                                    </button>
                                                                )}
                                                            </div>
                                                        )}
                                                        <div
                                                            className={
                                                                can_write
                                                                    ? 'hidden print:block'
                                                                    : ''
                                                            }
                                                        >
                                                            {group.judul && (
                                                                <div className="border-b border-black px-1 py-0.5 font-bold underline">
                                                                    {
                                                                        group.judul
                                                                    }
                                                                </div>
                                                            )}
                                                            {lines(
                                                                group.uraian,
                                                            ).map((line, i) => (
                                                                <div
                                                                    key={i}
                                                                    className="border-b border-black px-1 py-0.5 last:border-b-0"
                                                                >
                                                                    - {line}
                                                                </div>
                                                            ))}
                                                        </div>
                                                    </td>
                                                    <td
                                                        className={cn(
                                                            cell,
                                                            'p-1 text-center text-[11px]',
                                                        )}
                                                    >
                                                        {can_write && (
                                                            <input
                                                                list="lk-jenis"
                                                                value={
                                                                    group.jenis_har
                                                                }
                                                                onChange={(e) =>
                                                                    setGroup(
                                                                        entry.key,
                                                                        g,
                                                                        {
                                                                            jenis_har:
                                                                                e
                                                                                    .target
                                                                                    .value,
                                                                        },
                                                                    )
                                                                }
                                                                placeholder="-"
                                                                className={cn(
                                                                    field,
                                                                    'text-center',
                                                                )}
                                                            />
                                                        )}
                                                        <span
                                                            className={
                                                                can_write
                                                                    ? 'hidden print:inline'
                                                                    : ''
                                                            }
                                                        >
                                                            {group.jenis_har}
                                                        </span>
                                                    </td>
                                                    {g === 0 && (
                                                        <>
                                                            {textCell(
                                                                entry,
                                                                'hasil_pekerjaan',
                                                                span,
                                                                'Baik',
                                                            )}
                                                            {textCell(
                                                                entry,
                                                                'material_nama',
                                                                span,
                                                                'Nama material',
                                                            )}
                                                            {textCell(
                                                                entry,
                                                                'material_no_part',
                                                                span,
                                                                'No. part',
                                                            )}
                                                            {textCell(
                                                                entry,
                                                                'jumlah',
                                                                span,
                                                                '2 bh',
                                                            )}
                                                            {KETERANGAN_FIELDS.map(
                                                                (f) => (
                                                                    <Fragment
                                                                        key={
                                                                            f.key
                                                                        }
                                                                    >
                                                                        {textCell(
                                                                            entry,
                                                                            f.key,
                                                                            span,
                                                                            f.shortPlaceholder(
                                                                                tab,
                                                                            ),
                                                                            f.wide
                                                                                ? 'font-bold'
                                                                                : '',
                                                                        )}
                                                                    </Fragment>
                                                                ),
                                                            )}
                                                            <td
                                                                rowSpan={span}
                                                                className={cn(
                                                                    cell,
                                                                    'no-print p-1',
                                                                )}
                                                            >
                                                                <KegiatanPhotos
                                                                    photos={
                                                                        entry.photos
                                                                    }
                                                                    files={
                                                                        entry.newPhotos
                                                                    }
                                                                    onChange={(
                                                                        photos,
                                                                        newPhotos,
                                                                    ) =>
                                                                        setEntry(
                                                                            entry.key,
                                                                            {
                                                                                photos,
                                                                                newPhotos,
                                                                            },
                                                                        )
                                                                    }
                                                                    disabled={
                                                                        !can_write
                                                                    }
                                                                    size="sm"
                                                                />
                                                            </td>
                                                            {can_write && (
                                                                <td
                                                                    rowSpan={
                                                                        span
                                                                    }
                                                                    className={cn(
                                                                        cell,
                                                                        'no-print p-1',
                                                                    )}
                                                                >
                                                                    <div className="flex flex-col items-center gap-1">
                                                                        <IconButton
                                                                            label="Tambah mesin"
                                                                            onClick={() =>
                                                                                addGroup(
                                                                                    entry.key,
                                                                                )
                                                                            }
                                                                        >
                                                                            <ListPlus className="size-3.5" />
                                                                        </IconButton>
                                                                        <IconButton
                                                                            label="Duplikat kegiatan"
                                                                            onClick={() =>
                                                                                duplicate(
                                                                                    entry.key,
                                                                                )
                                                                            }
                                                                        >
                                                                            <Copy className="size-3.5" />
                                                                        </IconButton>
                                                                        <IconButton
                                                                            label="Hapus kegiatan"
                                                                            onClick={() =>
                                                                                remove(
                                                                                    entry.key,
                                                                                )
                                                                            }
                                                                            danger
                                                                        >
                                                                            <Trash2 className="size-3.5" />
                                                                        </IconButton>
                                                                    </div>
                                                                </td>
                                                            )}
                                                        </>
                                                    )}
                                                </tr>
                                            ))}
                                        </Fragment>
                                    );
                                })}
                            </tbody>
                        </table>

                        {rows.some((e) => e.photos.length > 0) && (
                            <div className="mt-3 hidden break-before-page print:block">
                                <div className="mb-2 text-center text-xs font-bold">
                                    LAMPIRAN EVIDEN FOTO — {tab.title} BULAN{' '}
                                    {monthTitle}
                                </div>
                                {rows.map((entry, index) =>
                                    entry.photos.length === 0 ? null : (
                                        <div
                                            key={entry.key}
                                            className="mb-2 break-inside-avoid"
                                        >
                                            <div className="text-[11px] font-bold">
                                                {index + 1}.{' '}
                                                {printDate(entry.activity_date)}{' '}
                                                {entry.groups
                                                    .map((g) => g.mesin)
                                                    .filter(Boolean)
                                                    .join(', ')}
                                            </div>
                                            <div className="mt-1 flex flex-wrap gap-2">
                                                {entry.photos.map((photo) => (
                                                    <img
                                                        key={photo.path}
                                                        src={photo.url}
                                                        alt="Eviden kegiatan"
                                                        className="h-40 border border-black object-contain"
                                                    />
                                                ))}
                                            </div>
                                        </div>
                                    ),
                                )}
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </>
    );
}

function MobileField({
    label,
    children,
    as = 'label',
}: {
    label: string;
    children: ReactNode;
    as?: 'label' | 'div';
}) {
    const Wrapper = as;

    return (
        <Wrapper className="flex flex-col gap-1.5 text-[12.5px] font-medium text-muted-foreground">
            {label}
            {children}
        </Wrapper>
    );
}

/** Tap-to-pick options (phone): a value not in the list stays visible as its own selected chip. */
function ChoiceChips({
    options,
    value,
    onChange,
    disabled,
}: {
    options: string[];
    value: string;
    onChange: (value: string) => void;
    disabled?: boolean;
}) {
    const current = value.trim();
    const all =
        current !== '' && !options.includes(current)
            ? [current, ...options]
            : options;

    return (
        <div className="flex flex-wrap gap-1.5">
            {all.map((option) => {
                const active = option === current;

                return (
                    <button
                        key={option}
                        type="button"
                        aria-pressed={active}
                        disabled={disabled}
                        onClick={() => onChange(active ? '' : option)}
                        className={cn(
                            'min-h-9 rounded-full border px-3 text-[13px] font-medium transition disabled:opacity-60',
                            active
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-background text-foreground active:bg-muted',
                        )}
                    >
                        {option}
                    </button>
                );
            })}
        </div>
    );
}

/** Optional part of the phone form, folded until opened (open at once when it already has data). */
function FoldSection({
    title,
    hint,
    defaultOpen,
    children,
}: {
    title: string;
    hint: string;
    defaultOpen: boolean;
    children: ReactNode;
}) {
    return (
        <details
            open={defaultOpen}
            className="group rounded-xl border border-border bg-card"
        >
            <summary className="flex cursor-pointer list-none items-center justify-between gap-2 px-3 py-3 text-[13px] font-semibold text-foreground [&::-webkit-details-marker]:hidden">
                {title}
                <span className="flex items-center gap-1.5 text-[11.5px] font-medium text-muted-foreground">
                    {hint}
                    <ChevronRight className="size-4 transition group-open:rotate-90" />
                </span>
            </summary>
            <div className="flex flex-col gap-2.5 border-t border-border p-3">
                {children}
            </div>
        </details>
    );
}

function IconButton({
    label,
    onClick,
    danger = false,
    children,
}: {
    label: string;
    onClick: () => void;
    danger?: boolean;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            title={label}
            aria-label={label}
            className={cn(
                'rounded p-1 text-muted-foreground transition hover:bg-muted',
                danger ? 'hover:text-destructive' : 'hover:text-primary',
            )}
        >
            {children}
        </button>
    );
}

LaporanKegiatanPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Pemeliharaan', href: harPengusahaan.index('input') },
        {
            title: 'Laporan Kegiatan Pemeliharaan',
            href: laporanKegiatan.index(),
        },
    ],
};
