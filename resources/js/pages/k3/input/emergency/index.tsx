import { Head, router } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useCallback, useMemo, useState } from 'react';
import DataGrid, { textEditor } from 'react-data-grid';
import type { Column, ColumnOrColumnGroup } from 'react-data-grid';
import 'react-data-grid/lib/styles.css';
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
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { OPERASI_GRID_STYLES, useExcelPaste } from '@/components/operasi/grid';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { dashboard } from '@/routes';
import k3Input from '@/routes/k3/input';
import emergency from '@/routes/k3/input/emergency';
import type { IdName } from '@/types';

type RowData = {
    equipment_id: number;
    equipment_name: string;
    jml_total: string | number | null;
    jml_ready: string | number | null;
    jml_not_ready: string | number | null;
    persen_kesiapan: string;
    kendala: string | null;
    tindak_lanjut: string | null;
};

type GridRow = RowData & { [key: string]: number | string | null };

type Props = {
    filters: { unit_id: number; month: number; year: number; week: string };
    rows: RowData[];
    options: {
        units: IdName[];
        years: number[];
        weeks: { value: string; label: string }[];
    };
    can_write: boolean;
};

const readiness = (row: GridRow): string => {
    const total = Number(row.jml_total);
    const ready = Number(row.jml_ready);

    if (!Number.isFinite(total) || total <= 0) {
        return '—';
    }

    return `${Math.round((ready / total) * 1000) / 10}%`;
};

export default function EmergencyInput({
    filters,
    rows: initialRows,
    options,
    can_write,
}: Props) {
    const [rows, setRows] = useState<GridRow[]>(initialRows);
    /** Equipment taken off the list; sent on Simpan (master is_active = false). */
    const [removed, setRemoved] = useState<number[]>([]);
    const compact = useCompactLayout();
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);

    const signature = `${filters.unit_id}-${filters.month}-${filters.year}-${filters.week}`;
    const [lastSignature, setLastSignature] = useState(signature);

    if (signature !== lastSignature) {
        setLastSignature(signature);
        setRows(initialRows);
        setRemoved([]);
        setDirty(false);
    }

    const gridHeight = Math.min(Math.max(rows.length, 3) * 35 + 44, 560);

    const visit = (patch: Partial<Props['filters']>) => {
        router.get(
            emergency.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    /** Hapus: the equipment leaves the list once saved (its master is deactivated). */
    const removeRow = useCallback((equipmentId: number) => {
        setRows((current) =>
            current.filter((row) => row.equipment_id !== equipmentId),
        );
        setRemoved((current) =>
            current.includes(equipmentId) ? current : [...current, equipmentId],
        );
        setDirty(true);
    }, []);

    const columns = useMemo<readonly ColumnOrColumnGroup<GridRow>[]>(() => {
        const editable = (
            key: keyof RowData,
            name: string,
            width = 100,
        ): Column<GridRow> => ({
            key: key as string,
            name,
            width,
            editable: can_write,
            renderEditCell: textEditor,
            headerCellClass: 'rdg-sub-header',
            cellClass: 'text-center',
        });

        const cols: Column<GridRow>[] = [
            {
                key: 'equipment_name',
                name: 'Fasilitas Darurat',
                // Shares the free width so the Aksi column stays in view (user, 2026-12-04).
                width: 'minmax(240px, 2fr)',
                frozen: true,
                headerCellClass: 'rdg-group-header',
                cellClass: 'font-medium',
            },
            editable('jml_total', 'Total', 80),
            editable('jml_ready', 'Ready', 80),
            editable('jml_not_ready', 'Not Ready', 90),
            {
                key: 'persen_kesiapan',
                name: '% Kesiapan',
                width: 100,
                headerCellClass: 'rdg-sub-header',
                cellClass: 'text-center font-semibold',
                renderCell: ({ row }) => readiness(row),
            },
            {
                key: 'kendala',
                name: 'Kendala',
                width: 'minmax(140px, 1fr)',
                editable: can_write,
                renderEditCell: textEditor,
                headerCellClass: 'rdg-sub-header',
            },
            {
                key: 'tindak_lanjut',
                name: 'Tindak Lanjut',
                width: 'minmax(140px, 1fr)',
                editable: can_write,
                renderEditCell: textEditor,
                headerCellClass: 'rdg-sub-header',
            },
        ];

        if (can_write) {
            cols.push({
                key: 'actions',
                name: 'Aksi',
                width: 64,
                headerCellClass: 'rdg-sub-header',
                cellClass: 'text-center',
                renderCell: ({ row }) => (
                    <button
                        type="button"
                        onClick={() => {
                            if (
                                window.confirm(
                                    `Hapus ${row.equipment_name} dari daftar? Peralatan dinonaktifkan di Master K3 setelah Simpan; data periode lain tetap tersimpan.`,
                                )
                            ) {
                                removeRow(row.equipment_id);
                            }
                        }}
                        aria-label="Hapus peralatan dari daftar"
                        title="Hapus peralatan dari daftar"
                        className="text-destructive hover:opacity-80"
                    >
                        <Trash2 className="mx-auto size-4" />
                    </button>
                ),
            });
        }

        return cols;
    }, [can_write, removeRow]);

    const { onSelectedCellChange, onPaste } = useExcelPaste<GridRow>({
        columns,
        rows,
        onChange: (next) => {
            setRows(next);
            setDirty(true);
        },
    });

    const save = (onSaved?: () => void) => {
        setSaving(true);
        router.post(
            emergency.store().url,
            {
                unit_id: filters.unit_id,
                month: filters.month,
                year: filters.year,
                week: filters.week,
                removed,
                rows: rows.map((row) => ({
                    equipment_id: row.equipment_id,
                    jml_total: Number(row.jml_total) || 0,
                    jml_ready: Number(row.jml_ready) || 0,
                    jml_not_ready: Number(row.jml_not_ready) || 0,
                    kendala: row.kendala,
                    tindak_lanjut: row.tindak_lanjut,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setDirty(false);
                    setRemoved([]);
                    onSaved?.();
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    const mobileFields: RowField<GridRow>[] = [
        {
            key: 'equipment_name',
            label: 'Nama Fasilitas Darurat',
            type: 'display',
            span: 2,
        },
        {
            key: 'jml_total',
            label: 'Jumlah Total',
            type: 'number',
            span: 1,
            parse: (v) => (v === '' ? null : Number(v)),
        },
        {
            key: 'jml_ready',
            label: 'Jumlah Ready',
            type: 'number',
            span: 1,
            parse: (v) => (v === '' ? null : Number(v)),
        },
        {
            key: 'jml_not_ready',
            label: 'Jumlah Not Ready',
            type: 'number',
            span: 1,
            parse: (v) => (v === '' ? null : Number(v)),
        },
        {
            key: 'persen_kesiapan',
            label: '% Kesiapan',
            type: 'display',
            span: 1,
            display: (row) => readiness(row),
        },
        { key: 'kendala', label: 'Kendala', type: 'textarea', span: 2 },
        {
            key: 'tindak_lanjut',
            label: 'Tindak Lanjut',
            type: 'textarea',
            span: 2,
        },
    ];

    return (
        <>
            <Head title="Input K3 — Kesiapan Fasilitas Darurat" />
            {compact ? (
                <div
                    className={`flex flex-1 flex-col gap-3 p-3 ${can_write ? 'pb-24' : 'pb-20'}`}
                >
                    <K3MobileHeader
                        title="Kesiapan Fasilitas Darurat"
                        backHref={k3Input.index().url}
                    />

                    <K3MobileFilterCard
                        unitId={filters.unit_id}
                        units={options.units}
                        onUnitChange={(v) => visit({ unit_id: v })}
                        month={filters.month}
                        onMonthChange={(v) => visit({ month: v })}
                        year={filters.year}
                        years={options.years}
                        onYearChange={(v) => visit({ year: v })}
                        extra={
                            <OperasiSelect
                                label="Periode"
                                value={filters.week}
                                onChange={(value) => visit({ week: value })}
                                options={options.weeks}
                                className="w-full"
                            />
                        }
                    />

                    {rows.length === 0 ? (
                        <div className="rounded-xl border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
                            Belum ada fasilitas darurat pada master.
                        </div>
                    ) : (
                        <>
                            <div className="flex justify-end">
                                <K3MobilePdfButton
                                    input="emergency"
                                    query={{
                                        unit_id: filters.unit_id,
                                        month: filters.month,
                                        year: filters.year,
                                        week: filters.week,
                                    }}
                                />
                            </div>
                            <MobileRowEditor<GridRow>
                                rows={rows}
                                rowKey={(row) => row.equipment_id}
                                title={(row) => row.equipment_name}
                                subtitle={(row) =>
                                    `Ready ${row.jml_ready ?? 0}/${row.jml_total ?? 0} · ${readiness(row)}`
                                }
                                canWrite={can_write}
                                fields={mobileFields}
                                onRemove={
                                    can_write
                                        ? (index) => {
                                              const target = rows[index];

                                              if (target) {
                                                  removeRow(
                                                      target.equipment_id,
                                                  );
                                              }
                                          }
                                        : undefined
                                }
                                removeLabel="Hapus peralatan dari daftar"
                                onChange={(index, key, value) => {
                                    setRows((current) =>
                                        current.map((row, i) =>
                                            i === index
                                                ? { ...row, [key]: value }
                                                : row,
                                        ),
                                    );
                                    setDirty(true);
                                }}
                                flow={{
                                    onSave: (done) => save(done),
                                    saving,
                                    dirty: dirty,
                                    formSubtitle: 'Kondisi Darurat',
                                }}
                            />
                        </>
                    )}
                </div>
            ) : (
                <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                    <PageHeader
                        title="Kesiapan Fasilitas Darurat"
                        description="Ready/Not Ready tiap fasilitas darurat per periode (bulanan atau mingguan). % kesiapan dihitung otomatis dari Ready/Total."
                        actions={
                            <div className="flex flex-wrap gap-2">
                                <K3InputExportButtons
                                    input="emergency"
                                    query={{
                                        unit_id: filters.unit_id,
                                        month: filters.month,
                                        year: filters.year,
                                        week: filters.week,
                                    }}
                                />
                                {can_write && (
                                    <Button
                                        onClick={() => save()}
                                        disabled={saving || rows.length === 0}
                                    >
                                        {saving ? 'Menyimpan…' : 'Simpan'}
                                    </Button>
                                )}
                            </div>
                        }
                    />

                    <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                        <OperasiSelect
                            label="Unit"
                            value={String(filters.unit_id)}
                            onChange={(value) =>
                                visit({ unit_id: Number(value) })
                            }
                            options={options.units.map((u) => ({
                                value: String(u.id),
                                label: u.name,
                            }))}
                        />
                        <OperasiSelect
                            label="Bulan"
                            value={String(filters.month)}
                            onChange={(value) =>
                                visit({ month: Number(value) })
                            }
                            options={OPERASI_MONTHS.map((label, index) => ({
                                value: String(index + 1),
                                label,
                            }))}
                        />
                        <OperasiSelect
                            label="Tahun"
                            value={String(filters.year)}
                            onChange={(value) => visit({ year: Number(value) })}
                            options={options.years.map((y) => ({
                                value: String(y),
                                label: String(y),
                            }))}
                        />
                        <OperasiSelect
                            label="Periode"
                            value={filters.week}
                            onChange={(value) => visit({ week: value })}
                            options={options.weeks}
                        />
                        {dirty && !saving && (
                            <span className="text-[13px] text-amber-600">
                                Ada perubahan belum disimpan.
                            </span>
                        )}
                    </div>

                    {rows.length === 0 ? (
                        <div className="rounded-md border border-dashed border-border p-8 text-center text-sm text-muted-foreground">
                            Belum ada fasilitas darurat. Tambahkan lewat Master
                            K3 &amp; Keamanan → Fasilitas Darurat.
                        </div>
                    ) : compact ? (
                        <MobileRowEditor<GridRow>
                            rows={rows}
                            rowKey={(row) => row.equipment_id}
                            title={(row) => row.equipment_name}
                            subtitle={(row) =>
                                `Ready ${row.jml_ready ?? 0}/${row.jml_total ?? 0} · ${readiness(row)}`
                            }
                            canWrite={can_write}
                            fields={mobileFields}
                            onRemove={
                                can_write
                                    ? (index) => {
                                          const target = rows[index];

                                          if (target) {
                                              removeRow(target.equipment_id);
                                          }
                                      }
                                    : undefined
                            }
                            removeLabel="Hapus peralatan dari daftar"
                            onChange={(index, key, value) => {
                                setRows((current) =>
                                    current.map((row, i) =>
                                        i === index
                                            ? { ...row, [key]: value }
                                            : row,
                                    ),
                                );
                                setDirty(true);
                            }}
                        />
                    ) : (
                        <div
                            className="operasi-grid overflow-hidden rounded-md border border-border"
                            onPaste={onPaste}
                        >
                            <style>{OPERASI_GRID_STYLES}</style>
                            <DataGrid
                                className="rdg-light"
                                style={{ blockSize: `${gridHeight}px` }}
                                columns={columns}
                                rows={rows}
                                rowKeyGetter={(row) => row.equipment_id}
                                onRowsChange={(next) => {
                                    setRows(next);
                                    setDirty(true);
                                }}
                                onSelectedCellChange={onSelectedCellChange}
                            />
                        </div>
                    )}
                </div>
            )}
        </>
    );
}

EmergencyInput.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Kesiapan Fasilitas Darurat', href: emergency.index() },
    ],
};
