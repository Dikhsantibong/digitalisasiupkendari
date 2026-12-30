import { Head, router } from '@inertiajs/react';
import { BookOpen, Download, Plus, Save, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import {
    formScreenOpen,
    MobileEntryCard,
    MobileEntryList,
    MobileFrame,
} from '@/components/mobile/entry-flow';
import { MobileRowEditor } from '@/components/mobile/row-editor';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { usePermissions } from '@/hooks/use-permissions';
import { confirmDelete, confirmDiscard } from '@/lib/confirm-dialog';
import { dashboard } from '@/routes';
import harFormulir from '@/routes/har/formulir';
import logbookRoutes from '@/routes/har/formulir/logbook-mutasi';
import type { IdName } from '@/types';

type Row = Record<string, string | null>;
type ListKey = 'absensi' | 'apd' | 'rutin' | 'non_rutin';
type Lists = Record<ListKey, Row[]>;
type Logbook = Lists & { id: number; tanggal: string };

type Props = {
    unit: IdName;
    filters: {
        unit_id: number;
        month: number;
        year: number;
        tanggal: string | null;
    };
    options: { units: IdName[]; years: number[] };
    logbooks: {
        id: number;
        tanggal: string;
        hadir: number;
        pekerjaan: number;
    }[];
    logbook: Logbook | null;
    template: Lists;
    can_write: boolean;
};

type Section = {
    key: ListKey;
    title: string;
    columns: { key: string; label: string; width?: string }[];
};

const SECTIONS: Section[] = [
    {
        key: 'absensi',
        title: 'A. Absensi',
        columns: [
            { key: 'nama', label: 'Nama' },
            { key: 'jabatan', label: 'Jabatan', width: 'w-48' },
            { key: 'keterangan', label: 'Keterangan', width: 'w-40' },
            { key: 'paraf', label: 'Paraf', width: 'w-24' },
        ],
    },
    {
        key: 'apd',
        title: 'B. Kesiapan APD',
        columns: [
            { key: 'item', label: 'Item APD' },
            { key: 'keterangan', label: 'Keterangan' },
        ],
    },
    {
        key: 'rutin',
        title: 'C. Job Harian Rutin',
        columns: [
            { key: 'uraian', label: 'Uraian Pekerjaan' },
            { key: 'keterangan', label: 'Keterangan' },
        ],
    },
    {
        key: 'non_rutin',
        title: 'D. Job Harian Non Rutin',
        columns: [
            { key: 'uraian', label: 'Uraian Pekerjaan' },
            { key: 'keterangan', label: 'Keterangan' },
        ],
    },
];

const cellInput =
    'h-8 rounded-none border-0 bg-transparent px-2 text-xs shadow-none focus:bg-yellow-50 focus-visible:border-0 focus-visible:ring-0 dark:focus:bg-yellow-950/40';
const blankRow = (section: Section): Row =>
    Object.fromEntries(section.columns.map((c) => [c.key, null]));
const formatDate = (iso: string) => {
    const [y, m, d] = iso.split('-').map(Number);

    return `${d} ${OPERASI_MONTHS[m - 1]} ${y}`;
};
const pickLists = (source: Lists): Lists => ({
    absensi: source.absensi,
    apd: source.apd,
    rutin: source.rutin,
    non_rutin: source.non_rutin,
});

/**
 * Formulir Logbook Mutasi Harian Tim Pemeliharaan: satu logbook per tanggal
 * (absensi, APD, job rutin/non rutin). Masuk Laporan Pemeliharaan. Unsafe
 * Action & Condition dicatat hanya di K3 → Kondisi K3.
 */
export default function HarLogbookMutasiPage({
    unit,
    filters,
    options,
    logbooks,
    logbook,
    template,
    can_write,
}: Props) {
    const compact = useCompactLayout();
    const { can } = usePermissions();
    // Phone (user, 2026-11-27): the month's logbooks as cards; a logbook opens on its own screen (?form=1).
    const formOpen = compact && formScreenOpen();
    const today = new Date();
    const sameMonth =
        today.getFullYear() === filters.year &&
        today.getMonth() + 1 === filters.month;
    const defaultDate = `${filters.year}-${String(filters.month).padStart(2, '0')}-${String(sameMonth ? today.getDate() : 1).padStart(2, '0')}`;
    const [tanggal, setTanggal] = useState(logbook?.tanggal ?? defaultDate);
    const [lists, setLists] = useState<Lists>(() =>
        pickLists(logbook ?? template),
    );
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);

    const go = async (
        query: Partial<Props['filters']> & { form?: 1 | null },
    ) => {
        if (dirty && !(await confirmDiscard())) {
            return;
        }

        router.get(logbookRoutes.index().url, {
            unit_id: filters.unit_id,
            month: filters.month,
            year: filters.year,
            ...(formOpen ? { form: 1 } : {}),
            ...query,
        });
    };

    const update = (key: ListKey, rows: Row[]) => {
        setLists((current) => ({ ...current, [key]: rows }));
        setDirty(true);
    };

    const save = () => {
        setSaving(true);
        router.post(
            logbookRoutes.store().url,
            { unit_id: filters.unit_id, tanggal, ...lists },
            {
                onSuccess: () => {
                    setDirty(false);

                    // Phone: saved — back to the list of logbooks.
                    if (formOpen) {
                        router.get(logbookRoutes.index().url, {
                            unit_id: filters.unit_id,
                            month: filters.month,
                            year: filters.year,
                        });
                    }
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    const remove = async () => {
        if (
            logbook &&
            (await confirmDelete(
                `Hapus logbook mutasi ${formatDate(logbook.tanggal)}?`,
            ))
        ) {
            router.delete(logbookRoutes.destroy(logbook.id).url);
        }
    };

    if (compact && !formOpen) {
        return (
            <>
                <Head title={`Logbook Mutasi Harian - ${unit.name}`} />
                <MobileEntryList
                    heading={`Logbook ${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`}
                    count={logbooks.length}
                    empty="Belum ada logbook mutasi bulan ini. Tekan Tambah untuk mengisi."
                    canWrite={can_write}
                    onAdd={() => go({ tanggal: null, form: 1 })}
                    onSave={() => undefined}
                >
                    {logbooks.map((item) => (
                        <MobileEntryCard
                            key={item.id}
                            title={formatDate(item.tanggal)}
                            meta={[
                                ['Hadir', `${item.hadir} orang`],
                                ['Pekerjaan', `${item.pekerjaan} pekerjaan`],
                            ]}
                            onClick={() =>
                                go({ tanggal: item.tanggal, form: 1 })
                            }
                        />
                    ))}
                </MobileEntryList>
            </>
        );
    }

    return (
        <>
            <Head title={`Logbook Mutasi Harian - ${unit.name}`} />
            <MobileFrame
                phone={compact}
                className={`flex flex-1 flex-col gap-3 p-3 md:gap-4 md:p-6 ${compact ? 'pb-28' : ''}`}
                screen={{
                    title: logbook
                        ? formatDate(logbook.tanggal)
                        : 'Logbook baru',
                    subtitle: 'Logbook Mutasi Harian',
                    onBack: () => go({ tanggal: null, form: null }),
                    canWrite: can_write,
                    onSave: save,
                    saving,
                    saveDisabled: !dirty && logbook !== null,
                    onDelete: logbook ? remove : undefined,
                    deleteLabel: 'Hapus logbook',
                    extraAction: logbook ? (
                        <Button
                            size="lg"
                            variant="outline"
                            onClick={() =>
                                window.open(
                                    logbookRoutes.pdf(logbook.id).url,
                                    '_blank',
                                )
                            }
                            className="gap-1.5"
                        >
                            <Download className="size-4 text-rose-600" />
                            PDF
                        </Button>
                    ) : undefined,
                }}
            >
                <PageHeader
                    title="Logbook Mutasi Harian Tim Pemeliharaan"
                    description={`Absensi, kesiapan APD, job harian rutin & non rutin — ${unit.name} · ${OPERASI_MONTHS[filters.month - 1]} ${filters.year}.`}
                    actions={
                        !compact && can('har.input.view') ? (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.get(harFormulir.index().url, {
                                        unit_id: filters.unit_id,
                                    })
                                }
                            >
                                Kembali
                            </Button>
                        ) : undefined
                    }
                />

                <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                    <OperasiSelect
                        label="Unit"
                        value={String(filters.unit_id)}
                        onChange={(v) =>
                            go({ unit_id: Number(v), tanggal: null })
                        }
                        options={options.units.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))}
                    />
                    <OperasiSelect
                        label="Bulan"
                        value={String(filters.month)}
                        onChange={(v) =>
                            go({ month: Number(v), tanggal: null })
                        }
                        options={OPERASI_MONTHS.map((label, i) => ({
                            value: String(i + 1),
                            label,
                        }))}
                    />
                    <OperasiSelect
                        label="Tahun"
                        value={String(filters.year)}
                        onChange={(v) => go({ year: Number(v), tanggal: null })}
                        options={options.years.map((y) => ({
                            value: String(y),
                            label: String(y),
                        }))}
                    />
                </div>

                <div className="flex flex-col items-start gap-3 lg:flex-row lg:gap-4">
                    {compact ? null : (
                        <aside
                            className="w-full shrink-0 rounded-md border border-border bg-card lg:w-72"
                            aria-label="Daftar logbook"
                        >
                            <div className="flex items-center justify-between border-b border-border p-3">
                                <span className="text-sm font-semibold">
                                    Logbook {OPERASI_MONTHS[filters.month - 1]}
                                </span>
                                {can_write && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => go({ tanggal: null })}
                                        className="h-7 gap-1 text-xs"
                                    >
                                        <Plus className="size-3.5" />
                                        Baru
                                    </Button>
                                )}
                            </div>
                            {logbooks.length === 0 ? (
                                <p className="p-3 text-xs text-muted-foreground">
                                    Belum ada logbook tersimpan bulan ini.
                                </p>
                            ) : (
                                <ul className="divide-y divide-border">
                                    {logbooks.map((item) => (
                                        <li key={item.id}>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    go({
                                                        tanggal: item.tanggal,
                                                    })
                                                }
                                                className={`w-full px-3 py-2 text-left text-xs transition-colors hover:bg-muted/40 ${logbook?.id === item.id ? 'bg-primary/10 font-semibold text-primary' : ''}`}
                                            >
                                                <div>
                                                    {formatDate(item.tanggal)}
                                                </div>
                                                <div className="text-muted-foreground">
                                                    {item.hadir} hadir ·{' '}
                                                    {item.pekerjaan} pekerjaan
                                                </div>
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </aside>
                    )}

                    <section
                        className="flex w-full min-w-0 flex-1 flex-col gap-3 rounded-md border border-border bg-card p-3 md:gap-4 md:p-4"
                        aria-label="Editor logbook"
                    >
                        {!compact && (
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="flex items-center gap-2 text-sm font-semibold">
                                    <BookOpen className="size-4 text-primary" />
                                    {logbook
                                        ? `Logbook ${formatDate(logbook.tanggal)}`
                                        : 'Logbook baru'}
                                </h2>
                                <div className="flex flex-wrap gap-2">
                                    {logbook && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                window.open(
                                                    logbookRoutes.pdf(
                                                        logbook.id,
                                                    ).url,
                                                    '_blank',
                                                )
                                            }
                                            className="gap-1.5"
                                        >
                                            <Download className="size-4 text-rose-600" />
                                            PDF
                                        </Button>
                                    )}
                                    {logbook && can_write && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={remove}
                                            className="gap-1.5 text-destructive"
                                        >
                                            <Trash2 className="size-4" />
                                            Hapus
                                        </Button>
                                    )}
                                    {can_write && (
                                        <Button
                                            size="sm"
                                            onClick={() => save()}
                                            disabled={
                                                saving ||
                                                (!dirty && logbook !== null)
                                            }
                                            className="gap-1.5"
                                        >
                                            <Save className="size-4" />
                                            {saving ? 'Menyimpan…' : 'Simpan'}
                                        </Button>
                                    )}
                                </div>
                            </div>
                        )}

                        <div className="flex items-end justify-between gap-2">
                            <div className="flex max-w-xs flex-1 flex-col gap-1">
                                <Label
                                    htmlFor="logbook-tanggal"
                                    className="text-xs"
                                >
                                    Hari / Tanggal
                                </Label>
                                <Input
                                    id="logbook-tanggal"
                                    type="date"
                                    value={tanggal}
                                    onChange={(e) => {
                                        setTanggal(e.target.value);
                                        setDirty(true);
                                    }}
                                    disabled={!can_write || logbook !== null}
                                    className="h-9 text-sm"
                                />
                            </div>
                        </div>

                        <p className="rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-xs text-sky-900 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-100">
                            Job harian rutin & non rutin terisi otomatis dari
                            seluruh input Pemeliharaan pada tanggal ini (tanda{' '}
                            <strong>Otomatis</strong>) dan tersimpan otomatis
                            setiap jam. Baris yang ditambahkan manual tetap
                            tersimpan.
                        </p>

                        {SECTIONS.map((section) => (
                            <div
                                key={section.key}
                                className="flex flex-col gap-2"
                            >
                                <h3 className="text-xs font-semibold tracking-wide text-primary uppercase">
                                    {section.title}
                                </h3>
                                {compact ? (
                                    <MobileRowEditor
                                        rows={lists[section.key]}
                                        canWrite={can_write}
                                        title={(row, index) =>
                                            row[section.columns[0].key] ||
                                            `Baris ${index + 1}`
                                        }
                                        subtitle={(row) =>
                                            [
                                                row.sumber ? 'Otomatis' : null,
                                                ...section.columns
                                                    .slice(1)
                                                    .map(
                                                        (column) =>
                                                            row[column.key],
                                                    ),
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')
                                        }
                                        onChange={(index, key, value) =>
                                            update(
                                                section.key,
                                                lists[section.key].map(
                                                    (r, i) =>
                                                        i === index
                                                            ? {
                                                                  ...r,
                                                                  [key]:
                                                                      value ===
                                                                      ''
                                                                          ? null
                                                                          : String(
                                                                                value,
                                                                            ),
                                                              }
                                                            : r,
                                                ),
                                            )
                                        }
                                        onRemove={(index) =>
                                            update(
                                                section.key,
                                                lists[section.key].filter(
                                                    (_, i) => i !== index,
                                                ),
                                            )
                                        }
                                        fields={section.columns.map(
                                            (column) => ({
                                                key: column.key,
                                                label: column.label,
                                            }),
                                        )}
                                    />
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full min-w-[560px] border-collapse border-2 border-black text-xs dark:border-white">
                                            <thead className="bg-yellow-200 text-center font-bold text-black uppercase dark:bg-yellow-800 dark:text-yellow-50">
                                                <tr>
                                                    <th className="h-8 w-10 border border-black p-1.5 dark:border-white/60">
                                                        No
                                                    </th>
                                                    {section.columns.map(
                                                        (column) => (
                                                            <th
                                                                key={column.key}
                                                                className={`h-8 border border-black p-1.5 dark:border-white/60 ${column.width ?? ''}`}
                                                            >
                                                                {column.label}
                                                            </th>
                                                        ),
                                                    )}
                                                    {can_write && (
                                                        <th
                                                            className="h-8 w-9 border border-black dark:border-white/60"
                                                            aria-label="Aksi"
                                                        />
                                                    )}
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {lists[section.key].length ===
                                                    0 && (
                                                    <tr>
                                                        <td
                                                            colSpan={
                                                                section.columns
                                                                    .length + 2
                                                            }
                                                            className="h-8 border border-black p-2 text-center text-muted-foreground dark:border-white/60"
                                                        >
                                                            Belum ada baris.
                                                        </td>
                                                    </tr>
                                                )}
                                                {lists[section.key].map(
                                                    (row, index) => (
                                                        <tr key={index}>
                                                            <td className="h-8 border border-black text-center dark:border-white/60">
                                                                {index + 1}
                                                                {row.sumber && (
                                                                    <span
                                                                        className="block text-[9px] font-semibold text-sky-700 dark:text-sky-300"
                                                                        title="Ditarik otomatis dari input Pemeliharaan"
                                                                    >
                                                                        Otomatis
                                                                    </span>
                                                                )}
                                                            </td>
                                                            {section.columns.map(
                                                                (column) => (
                                                                    <td
                                                                        key={
                                                                            column.key
                                                                        }
                                                                        className="h-8 border border-black p-0 dark:border-white/60"
                                                                    >
                                                                        <Input
                                                                            value={
                                                                                row[
                                                                                    column
                                                                                        .key
                                                                                ] ??
                                                                                ''
                                                                            }
                                                                            onChange={(
                                                                                e,
                                                                            ) =>
                                                                                update(
                                                                                    section.key,
                                                                                    lists[
                                                                                        section
                                                                                            .key
                                                                                    ].map(
                                                                                        (
                                                                                            r,
                                                                                            i,
                                                                                        ) =>
                                                                                            i ===
                                                                                            index
                                                                                                ? {
                                                                                                      ...r,
                                                                                                      [column.key]:
                                                                                                          e
                                                                                                              .target
                                                                                                              .value ===
                                                                                                          ''
                                                                                                              ? null
                                                                                                              : e
                                                                                                                    .target
                                                                                                                    .value,
                                                                                                  }
                                                                                                : r,
                                                                                    ),
                                                                                )
                                                                            }
                                                                            className={
                                                                                cellInput
                                                                            }
                                                                            disabled={
                                                                                !can_write
                                                                            }
                                                                            readOnly={Boolean(
                                                                                row.sumber,
                                                                            )}
                                                                            title={
                                                                                row.sumber
                                                                                    ? 'Ditarik otomatis — ubah di halaman input asalnya'
                                                                                    : undefined
                                                                            }
                                                                            aria-label={`${column.label} ${section.title} baris ${index + 1}`}
                                                                        />
                                                                    </td>
                                                                ),
                                                            )}
                                                            {can_write && (
                                                                <td className="h-8 border border-black text-center dark:border-white/60">
                                                                    {!row.sumber && (
                                                                        <button
                                                                            type="button"
                                                                            onClick={() =>
                                                                                update(
                                                                                    section.key,
                                                                                    lists[
                                                                                        section
                                                                                            .key
                                                                                    ].filter(
                                                                                        (
                                                                                            _,
                                                                                            i,
                                                                                        ) =>
                                                                                            i !==
                                                                                            index,
                                                                                    ),
                                                                                )
                                                                            }
                                                                            className="text-muted-foreground hover:text-destructive"
                                                                            aria-label="Hapus baris"
                                                                        >
                                                                            <X className="size-3.5" />
                                                                        </button>
                                                                    )}
                                                                </td>
                                                            )}
                                                        </tr>
                                                    ),
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                                {can_write && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            update(section.key, [
                                                ...lists[section.key],
                                                blankRow(section),
                                            ])
                                        }
                                        className="w-fit gap-1 text-xs"
                                    >
                                        <Plus className="size-3.5" />
                                        Tambah Baris
                                    </Button>
                                )}
                            </div>
                        ))}

                        {!compact && (
                            <p className="text-xs text-muted-foreground">
                                Baris tanpa nama/uraian tidak disimpan.
                                Menyimpan tanggal yang sudah ada akan
                                memperbarui logbook tanggal tersebut.
                            </p>
                        )}
                    </section>
                </div>
            </MobileFrame>
        </>
    );
}

HarLogbookMutasiPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        {
            title: 'Formulir Laporan Project Pemeliharaan',
            href: harFormulir.index(),
        },
        { title: 'Logbook Mutasi Harian', href: logbookRoutes.index() },
    ],
};
