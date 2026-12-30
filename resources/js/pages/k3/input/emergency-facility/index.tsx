import { Head, router } from '@inertiajs/react';
import { Plus, RefreshCw, Save, Trash2 } from 'lucide-react';
import { Fragment, useState } from 'react';
import { InputPageHeader } from '@/components/input-page-header';
import {
    K3InputExportButtons,
    K3MobilePdfButton,
} from '@/components/k3/input-export-buttons';
import {
    K3MobileFilterCard,
    K3MobileHeader,
} from '@/components/k3/mobile-page-shell';
import { MobileRowEditor } from '@/components/mobile/row-editor';
import type { RowField } from '@/components/mobile/row-editor';
import { StickyActionBar } from '@/components/mobile/sticky-action-bar';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { AutoWrapCellInput } from '@/components/ui/auto-wrap-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { dashboard } from '@/routes';
import k3Input from '@/routes/k3/input';
import emergencyFacility from '@/routes/k3/input/emergency-facility';
import type { IdName } from '@/types';

type ServerRow = {
    id: number | null;
    grup: string;
    nama_peralatan: string;
    jml_total: number;
    jml_ready: number;
    jml_not_ready: number;
    lokasi: string;
    kendala: string;
    tindak_lanjut: string;
};

type Row = ServerRow & { _key: number };

/** Counts pulled from the month's K3 inputs (null: no matching input). */
type AutoCounts = {
    jml_total: number;
    jml_ready: number;
    jml_not_ready: number;
    sumber: string;
} | null;

const normName = (value: string) =>
    value.toLowerCase().replace(/\s+/g, ' ').trim();

type Props = {
    unit: { id: number; name: string };
    filters: { unit_id: number; month: number; year: number };
    groups: string[];
    rows: ServerRow[];
    auto: AutoCounts[];
    has_saved: boolean;
    options: { units: IdName[]; years: number[] };
    can_write: boolean;
};

const hydrate = (rows: ServerRow[]): Row[] =>
    rows.map((r, i) => ({ ...r, _key: i }));

export default function EmergencyFacilityInput({
    unit,
    filters,
    groups,
    rows: initial,
    auto,
    has_saved,
    options,
    can_write,
}: Props) {
    const [rows, setRows] = useState<Row[]>(() => hydrate(initial));
    const compact = useCompactLayout();
    const [nextKey, setNextKey] = useState(initial.length);
    // Pulled counts by equipment name (user, 2026-12-05).
    const autoByName = new Map<string, NonNullable<AutoCounts>>();
    initial.forEach((row, index) => {
        const counts = auto[index];

        if (counts) {
            autoByName.set(normName(row.nama_peralatan), counts);
        }
    });
    const autoSources = [
        ...new Set([...autoByName.values()].map((c) => c.sumber)),
    ];
    // An unsaved month opens already filled from the inputs: Simpan stores it.
    const [dirty, setDirty] = useState(!has_saved && autoByName.size > 0);
    const [saving, setSaving] = useState(false);

    const signature = `${filters.unit_id}-${filters.month}-${filters.year}`;
    const [sig, setSig] = useState(signature);

    if (sig !== signature) {
        setSig(signature);
        setRows(hydrate(initial));
        setNextKey(initial.length);
        setDirty(!has_saved && autoByName.size > 0);
    }

    /** Tarik Data Otomatis: overwrite the counts of rows that have a matching input. */
    const pullAuto = () => {
        setRows((current) =>
            current.map((row) => {
                const counts = autoByName.get(normName(row.nama_peralatan));

                return counts
                    ? {
                          ...row,
                          jml_total: counts.jml_total,
                          jml_ready: counts.jml_ready,
                          jml_not_ready: counts.jml_not_ready,
                      }
                    : row;
            }),
        );
        setDirty(true);
    };

    const autoNote =
        autoByName.size > 0 ? (
            <div className="rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-[12px] text-sky-900 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200">
                {has_saved
                    ? `${autoByName.size} peralatan punya data dari input K3 bulan ini (${autoSources.join(', ')}). Tekan "Tarik Data Otomatis" untuk memperbarui jumlahnya.`
                    : `Jumlah ${autoByName.size} peralatan ditarik otomatis dari input K3 bulan ini (${autoSources.join(', ')}). Periksa lalu tekan Simpan.`}
            </div>
        ) : null;

    // Groups present in data but not in the default order still get rendered.
    const orderedGroups = [
        ...groups,
        ...rows.map((r) => r.grup).filter((g) => !groups.includes(g)),
    ].filter((g, i, a) => a.indexOf(g) === i);

    const visit = (patch: Partial<Props['filters']>) =>
        router.get(
            emergencyFacility.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const updateNum = (
        key: number,
        field: 'jml_total' | 'jml_ready',
        value: string,
    ) => {
        setRows((p) =>
            p.map((r) =>
                r._key === key
                    ? { ...r, [field]: Math.max(0, parseInt(value, 10) || 0) }
                    : r,
            ),
        );
        setDirty(true);
    };
    const updateText = (
        key: number,
        field: 'nama_peralatan' | 'lokasi' | 'kendala' | 'tindak_lanjut',
        value: string,
    ) => {
        setRows((p) =>
            p.map((r) => (r._key === key ? { ...r, [field]: value } : r)),
        );
        setDirty(true);
    };
    const addItem = (grup: string) => {
        setRows((p) => [
            ...p,
            {
                _key: nextKey,
                id: null,
                grup,
                nama_peralatan: '',
                jml_total: 0,
                jml_ready: 0,
                jml_not_ready: 0,
                lokasi: '',
                kendala: '',
                tindak_lanjut: '',
            },
        ]);
        setNextKey((k) => k + 1);
        setDirty(true);
    };
    const remove = (key: number) => {
        setRows((p) => p.filter((r) => r._key !== key));
        setDirty(true);
    };

    const save = (onSaved?: () => void) => {
        setSaving(true);
        const ordered = orderedGroups.flatMap((g) =>
            rows.filter((r) => r.grup === g),
        );
        router.post(
            emergencyFacility.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                rows: ordered.map((r) => ({
                    id: r.id,
                    grup: r.grup,
                    nama_peralatan: r.nama_peralatan,
                    jml_total: r.jml_total,
                    jml_ready: r.jml_ready,
                    jml_not_ready: Math.max(0, r.jml_total - r.jml_ready),
                    lokasi: r.lokasi,
                    kendala: r.kendala,
                    tindak_lanjut: r.tindak_lanjut,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setDirty(false);
                    onSaved?.();
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    const totalCols = can_write ? 9 : 8;

    const mobileFields: RowField<Row>[] = [
        { key: 'nama_peralatan', label: 'Nama Peralatan', span: 2 },
        {
            key: 'jml_total',
            label: 'Jumlah Total',
            type: 'number',
            group: 'Kesiapan',
            span: 1,
        },
        { key: 'jml_ready', label: 'Jumlah Ready', type: 'number', span: 1 },
        {
            key: 'jml_not_ready',
            label: 'Not Ready · % Kesiapan',
            type: 'display',
            span: 2,
            display: (r) =>
                `${Math.max(0, r.jml_total - r.jml_ready)} · ${r.jml_total > 0 ? `${Math.round((r.jml_ready / r.jml_total) * 100)}%` : '-'}`,
        },
        {
            key: 'lokasi',
            label: 'Lokasi Penempatan',
            group: 'Keterangan',
            span: 2,
        },
        { key: 'kendala', label: 'Kendala', type: 'textarea', span: 2 },
        {
            key: 'tindak_lanjut',
            label: 'Tindak Lanjut',
            type: 'textarea',
            span: 2,
        },
    ];

    if (compact) {
        return (
            <>
                <Head title="Pemeriksaan Emergency Facility" />
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 ${can_write ? 'pb-24' : 'pb-20'}`}
                >
                    <K3MobileHeader
                        title="Emergency Facility"
                        backHref={k3Input.index().url}
                    />

                    {autoNote}
                    {can_write && autoByName.size > 0 && (
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={pullAuto}
                            className="self-start"
                        >
                            <RefreshCw className="size-4" />
                            Tarik Data Otomatis
                        </Button>
                    )}

                    <K3MobileFilterCard
                        unitId={filters.unit_id}
                        units={options.units}
                        onUnitChange={(v) => visit({ unit_id: v })}
                        month={filters.month}
                        onMonthChange={(v) => visit({ month: v })}
                        year={filters.year}
                        years={options.years}
                        onYearChange={(v) => visit({ year: v })}
                    />

                    <div className="flex flex-col gap-4">
                        {orderedGroups.map((grup) => {
                            const items = rows.filter((r) => r.grup === grup);

                            return (
                                <div key={grup} className="flex flex-col gap-2">
                                    <p className="text-[12px] font-semibold tracking-wide text-muted-foreground uppercase">
                                        {grup}
                                    </p>
                                    <MobileRowEditor<Row>
                                        rows={items}
                                        fields={mobileFields}
                                        title={(r) =>
                                            r.nama_peralatan || 'Peralatan baru'
                                        }
                                        subtitle={(r) =>
                                            `Ready ${r.jml_ready}/${r.jml_total}${r.jml_total > 0 ? ` · ${Math.round((r.jml_ready / r.jml_total) * 100)}%` : ''}`
                                        }
                                        onChange={(i, k, v) => {
                                            const row = items[i];

                                            if (
                                                k === 'jml_total' ||
                                                k === 'jml_ready'
                                            ) {
                                                updateNum(
                                                    row._key,
                                                    k,
                                                    String(v),
                                                );
                                            } else {
                                                updateText(
                                                    row._key,
                                                    k as
                                                        | 'nama_peralatan'
                                                        | 'lokasi'
                                                        | 'kendala'
                                                        | 'tindak_lanjut',
                                                    String(v ?? ''),
                                                );
                                            }
                                        }}
                                        onRemove={(i) => remove(items[i]._key)}
                                        canWrite={can_write}
                                        rowKey={(r) => r._key}
                                        removeLabel="Hapus peralatan"
                                        confirmRemove={false}
                                        flow={{
                                            bar: false,
                                            onSave: (done) => save(done),
                                            saving,
                                            dirty: dirty,
                                            formSubtitle:
                                                'Fasilitas Tanggap Darurat',
                                        }}
                                    />
                                    {can_write && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => addItem(grup)}
                                            className="h-9 w-full justify-center gap-1.5 text-xs"
                                        >
                                            <Plus className="size-4" />
                                            Tambah — {grup}
                                        </Button>
                                    )}
                                </div>
                            );
                        })}
                    </div>

                    <StickyActionBar>
                        <K3MobilePdfButton
                            input="emergency-facility"
                            query={{
                                unit_id: filters.unit_id,
                                month: filters.month,
                                year: filters.year,
                            }}
                        />
                        {can_write && (
                            <Button
                                size="lg"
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
                    </StickyActionBar>
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Pemeriksaan Emergency Facility" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <InputPageHeader
                    back={k3Input.index()}
                    backLabel="Kembali ke Input Laporan Project"
                    title="Pemeriksaan Emergency Facility"
                    unit={unit.name}
                    period={`${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`}
                    dirty={dirty}
                    hint="% Kesiapan dihitung otomatis dari Jml Ready ÷ Jml Total."
                    actions={
                        <>
                            {can_write && (
                                <>
                                    {autoByName.size > 0 && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={pullAuto}
                                            className="gap-2"
                                        >
                                            <RefreshCw className="size-4" />
                                            Tarik Data Otomatis
                                        </Button>
                                    )}
                                    <Button
                                        size="sm"
                                        onClick={() => save()}
                                        disabled={saving || !dirty}
                                        className="gap-2"
                                    >
                                        <Save className="size-4" />
                                        {saving ? 'Menyimpan…' : 'Simpan'}
                                    </Button>
                                </>
                            )}
                            <K3InputExportButtons
                                input="emergency-facility"
                                query={{
                                    unit_id: filters.unit_id,
                                    month: filters.month,
                                    year: filters.year,
                                }}
                            />
                        </>
                    }
                />
                {autoNote}
                <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                    <OperasiSelect
                        label="Unit"
                        value={String(filters.unit_id)}
                        onChange={(v) => visit({ unit_id: Number(v) })}
                        options={options.units.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))}
                    />
                    <OperasiSelect
                        label="Bulan"
                        value={String(filters.month)}
                        onChange={(v) => visit({ month: Number(v) })}
                        options={OPERASI_MONTHS.map((l, i) => ({
                            value: String(i + 1),
                            label: l,
                        }))}
                    />
                    <OperasiSelect
                        label="Tahun"
                        value={String(filters.year)}
                        onChange={(v) => visit({ year: Number(v) })}
                        options={options.years.map((y) => ({
                            value: String(y),
                            label: String(y),
                        }))}
                    />
                </div>

                {compact ? (
                    <div className="flex flex-col gap-4">
                        {orderedGroups.map((grup) => {
                            const items = rows.filter((r) => r.grup === grup);

                            return (
                                <div key={grup} className="flex flex-col gap-2">
                                    <p className="text-[12px] font-semibold tracking-wide text-muted-foreground uppercase">
                                        {grup}
                                    </p>
                                    <MobileRowEditor<Row>
                                        rows={items}
                                        fields={mobileFields}
                                        title={(r) =>
                                            r.nama_peralatan || 'Peralatan baru'
                                        }
                                        subtitle={(r) =>
                                            `Ready ${r.jml_ready}/${r.jml_total}${r.jml_total > 0 ? ` · ${Math.round((r.jml_ready / r.jml_total) * 100)}%` : ''}`
                                        }
                                        onChange={(i, k, v) => {
                                            const row = items[i];

                                            if (
                                                k === 'jml_total' ||
                                                k === 'jml_ready'
                                            ) {
                                                updateNum(
                                                    row._key,
                                                    k,
                                                    String(v),
                                                );
                                            } else {
                                                updateText(
                                                    row._key,
                                                    k as
                                                        | 'nama_peralatan'
                                                        | 'lokasi'
                                                        | 'kendala'
                                                        | 'tindak_lanjut',
                                                    String(v ?? ''),
                                                );
                                            }
                                        }}
                                        onRemove={(i) => remove(items[i]._key)}
                                        canWrite={can_write}
                                        rowKey={(r) => r._key}
                                        removeLabel="Hapus peralatan"
                                        confirmRemove={false}
                                    />
                                    {can_write && (
                                        <Button
                                            variant="outline"
                                            onClick={() => addItem(grup)}
                                            className="h-auto min-h-9 max-w-full gap-1.5 self-start py-2 text-left whitespace-normal"
                                        >
                                            <Plus className="size-4" />
                                            Tambah Item — {grup}
                                        </Button>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                ) : (
                    <div className="overflow-x-auto bg-card">
                        <table className="excel-sheet w-full border-collapse text-xs">
                            <thead className="bg-muted/50">
                                <tr className="[&>th]:border [&>th]:border-border [&>th]:p-2 [&>th]:font-bold [&>th]:text-foreground">
                                    <th className="w-10">No</th>
                                    <th className="text-left">
                                        Nama Peralatan
                                    </th>
                                    <th className="w-16">Jml Total</th>
                                    <th className="w-16">Jml Ready</th>
                                    <th className="w-16">Not Ready</th>
                                    <th className="w-16">% Kesiapan</th>
                                    <th className="text-left">
                                        Lokasi Penempatan
                                    </th>
                                    <th className="text-left">Kendala</th>
                                    <th className="text-left">Tindak Lanjut</th>
                                    {can_write && (
                                        <th className="w-12">Aksi</th>
                                    )}
                                </tr>
                            </thead>
                            <tbody>
                                {orderedGroups.map((grup) => {
                                    const items = rows.filter(
                                        (r) => r.grup === grup,
                                    );

                                    return (
                                        <Fragment key={grup}>
                                            <tr className="bg-muted/70">
                                                <td
                                                    colSpan={totalCols}
                                                    className="border border-border p-1.5 text-left text-xs font-bold tracking-wide text-foreground uppercase"
                                                >
                                                    {grup}
                                                </td>
                                            </tr>
                                            {items.map((row, li) => {
                                                const notReady = Math.max(
                                                    0,
                                                    row.jml_total -
                                                        row.jml_ready,
                                                );
                                                const pct =
                                                    row.jml_total > 0
                                                        ? Math.round(
                                                              (row.jml_ready /
                                                                  row.jml_total) *
                                                                  100,
                                                          )
                                                        : 0;

                                                return (
                                                    <tr
                                                        key={row._key}
                                                        className="hover:bg-muted/20 [&>td]:border [&>td]:border-border [&>td]:p-1"
                                                    >
                                                        <td className="text-center">
                                                            {li + 1}
                                                        </td>
                                                        <td className="min-w-[220px] align-middle whitespace-normal">
                                                            <AutoWrapCellInput
                                                                value={
                                                                    row.nama_peralatan
                                                                }
                                                                onChange={(
                                                                    val,
                                                                ) =>
                                                                    updateText(
                                                                        row._key,
                                                                        'nama_peralatan',
                                                                        val,
                                                                    )
                                                                }
                                                                readOnly={
                                                                    !can_write
                                                                }
                                                            />
                                                        </td>
                                                        <td className="text-center">
                                                            {can_write ? (
                                                                <Input
                                                                    type="number"
                                                                    min="0"
                                                                    value={
                                                                        row.jml_total ||
                                                                        ''
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        updateNum(
                                                                            row._key,
                                                                            'jml_total',
                                                                            e
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    className="h-8 w-14 text-center text-xs"
                                                                    placeholder="0"
                                                                />
                                                            ) : (
                                                                row.jml_total
                                                            )}
                                                        </td>
                                                        <td className="text-center">
                                                            {can_write ? (
                                                                <Input
                                                                    type="number"
                                                                    min="0"
                                                                    value={
                                                                        row.jml_ready ||
                                                                        ''
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        updateNum(
                                                                            row._key,
                                                                            'jml_ready',
                                                                            e
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    className="h-8 w-14 text-center text-xs"
                                                                    placeholder="0"
                                                                />
                                                            ) : (
                                                                row.jml_ready
                                                            )}
                                                        </td>
                                                        <td className="text-center font-medium">
                                                            {notReady}
                                                        </td>
                                                        <td
                                                            className={`text-center font-bold ${pct >= 100 ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'}`}
                                                        >
                                                            {row.jml_total > 0
                                                                ? `${pct}%`
                                                                : '-'}
                                                        </td>
                                                        <td className="min-w-[160px] align-middle whitespace-normal">
                                                            <AutoWrapCellInput
                                                                value={
                                                                    row.lokasi
                                                                }
                                                                onChange={(
                                                                    val,
                                                                ) =>
                                                                    updateText(
                                                                        row._key,
                                                                        'lokasi',
                                                                        val,
                                                                    )
                                                                }
                                                                emptyFallback="-"
                                                                readOnly={
                                                                    !can_write
                                                                }
                                                            />
                                                        </td>
                                                        <td className="min-w-[140px] align-middle whitespace-normal">
                                                            <AutoWrapCellInput
                                                                value={
                                                                    row.kendala
                                                                }
                                                                onChange={(
                                                                    val,
                                                                ) =>
                                                                    updateText(
                                                                        row._key,
                                                                        'kendala',
                                                                        val,
                                                                    )
                                                                }
                                                                emptyFallback="-"
                                                                readOnly={
                                                                    !can_write
                                                                }
                                                            />
                                                        </td>
                                                        <td className="min-w-[140px] align-middle whitespace-normal">
                                                            <AutoWrapCellInput
                                                                value={
                                                                    row.tindak_lanjut
                                                                }
                                                                onChange={(
                                                                    val,
                                                                ) =>
                                                                    updateText(
                                                                        row._key,
                                                                        'tindak_lanjut',
                                                                        val,
                                                                    )
                                                                }
                                                                emptyFallback="-"
                                                                readOnly={
                                                                    !can_write
                                                                }
                                                            />
                                                        </td>
                                                        {can_write && (
                                                            <td className="text-center">
                                                                <Button
                                                                    variant="ghost"
                                                                    size="icon"
                                                                    className="size-7 text-muted-foreground hover:text-destructive"
                                                                    onClick={() =>
                                                                        remove(
                                                                            row._key,
                                                                        )
                                                                    }
                                                                >
                                                                    <Trash2 className="size-4" />
                                                                </Button>
                                                            </td>
                                                        )}
                                                    </tr>
                                                );
                                            })}
                                            {can_write && (
                                                <tr>
                                                    <td
                                                        colSpan={totalCols}
                                                        className="border border-border p-1.5"
                                                    >
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                addItem(grup)
                                                            }
                                                            className="gap-1.5 text-xs"
                                                        >
                                                            <Plus className="size-3.5" />
                                                            Tambah Item — {grup}
                                                        </Button>
                                                    </td>
                                                </tr>
                                            )}
                                        </Fragment>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </>
    );
}

EmergencyFacilityInput.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Laporan Project K3', href: k3Input.index() },
        {
            title: 'Pemeriksaan Emergency Facility',
            href: emergencyFacility.index(),
        },
    ],
};
