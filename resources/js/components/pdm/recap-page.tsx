import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import {
    ClipboardList,
    Download,
    ExternalLink,
    FileSpreadsheet,
} from 'lucide-react';
import { Fragment, useState } from 'react';
import { toast } from 'sonner';
import { OperasiSelect } from '@/components/operasi/filter-select';
import { OPERASI_MONTHS } from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { PdmDocumentHeader } from '@/components/pdm/document-header';
import { PdmInputToolbar } from '@/components/pdm/input-toolbar';
import { Button } from '@/components/ui/button';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { usePermissions } from '@/hooks/use-permissions';
import {
    buildDocumentHeader,
    createSheet,
    downloadWorkbook,
    mergeCells,
    paintSheet,
    setColWidths,
    SPECS,
} from '@/lib/jadwal-excel';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import pdmFormulir from '@/routes/pdm/formulir';
import pdmInput from '@/routes/pdm/input';
import forms from '@/routes/pdm/input/forms';
import type { IdName } from '@/types';

type RecapColumn = {
    key: string;
    label: string;
    group?: string;
    unit?: string;
    align?: string;
};

type RecapGroup = {
    id: number;
    machine: string;
    machine_id: number | null;
    date: string;
    date_label: string;
    meta: { label: string; value: string }[];
    rows: Record<string, string>[];
    notes: { label: string; text: string }[];
    url: string;
};

export type PdmRecapPageProps = {
    form: { key: string; title: string; description: string };
    kop_lines: string[];
    unit: IdName;
    filters: {
        unit_id: number;
        month: number;
        year: number;
        machine_id: number | null;
    };
    options: { units: IdName[]; years: number[]; machines: IdName[] };
    recap: {
        source: string;
        formulir_title: string;
        columns: RecapColumn[];
        groups: RecapGroup[];
        machines: number;
        total_rows: number;
    };
    formulir_url: string;
    can_write_formulir: boolean;
};

const HEAD = 'bg-[#ffeb84] text-foreground';

/**
 * Laporan Pengukuran Kualitas Pelumas / Vibrasi PdM (user, 2026-12-11): a
 * read-only recap of every Formulir PdM saved in the month, per mesin &
 * tanggal uji — the values are edited in the formulir itself.
 */
export function PdmRecapPage({
    form,
    kop_lines,
    unit,
    filters,
    options,
    recap,
    formulir_url,
    can_write_formulir,
}: PdmRecapPageProps) {
    const { can } = usePermissions();
    const compact = useCompactLayout();
    const hasPdmInput = can('pdm.input.view');
    const backHref = hasPdmInput
        ? pdmInput.index().url
        : pdmFormulir.index().url;

    setLayoutProps({
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            hasPdmInput
                ? { title: 'Input PdM & Maturity Level', href: pdmInput.index() }
                : { title: 'Formulir PdM', href: pdmFormulir.index() },
            { title: form.title, href: forms.index(form.key) },
        ],
    });

    const [exporting, setExporting] = useState(false);
    const periodLabel = `${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`;
    const machineName =
        options.machines.find((m) => m.id === filters.machine_id)?.name ?? null;
    const query = {
        unit_id: filters.unit_id,
        month: filters.month,
        year: filters.year,
        ...(filters.machine_id ? { machine_id: filters.machine_id } : {}),
    };
    const { columns, groups } = recap;
    const groupNames = columns
        .map((c) => c.group)
        .filter((g, i, all): g is string => !!g && all.indexOf(g) === i);
    const hasUnits = columns.some((c) => c.unit);

    const visit = (patch: Partial<PdmRecapPageProps['filters']>) => {
        const next = { ...query, ...patch };

        router.get(
            forms.index(form.key).url,
            Object.fromEntries(
                Object.entries(next).filter(([, v]) => v !== null && v !== 0),
            ),
            { preserveScroll: true },
        );
    };

    const exportExcel = async () => {
        setExporting(true);

        try {
            const lead = ['No', 'Mesin', 'Tanggal Uji'];
            const rowTop = [
                ...lead,
                ...columns.map((c) => c.group ?? c.label),
                'Status / Kesimpulan',
            ];
            const rowSub = [
                '',
                '',
                '',
                ...columns.map((c) => (c.group ? c.label : (c.unit ?? ''))),
                '',
            ];
            const rowUnit = [
                '',
                '',
                '',
                ...columns.map((c) => (c.group ? (c.unit ?? '') : '')),
                '',
            ];
            const headRows = hasUnits
                ? [rowTop, rowSub, rowUnit]
                : [rowTop, rowSub];
            const body: (string | number)[][] = [];
            const spans: [number, number][] = [];

            groups.forEach((g, index) => {
                const rows = g.rows.length > 0 ? g.rows : [{}];
                spans.push([body.length, rows.length]);
                rows.forEach((row, r) =>
                    body.push([
                        r === 0 ? index + 1 : '',
                        r === 0 ? g.machine : '',
                        r === 0 ? g.date_label : '',
                        ...columns.map((c) => row[c.key] ?? ''),
                        r === 0
                            ? g.notes
                                  .map((n) => `${n.label}: ${n.text}`)
                                  .join('\n')
                            : '',
                    ]),
                );
            });

            const sheetRows = [[], [], [], [], ...headRows, ...body];
            const { workbook, worksheet } = createSheet(
                form.title.slice(0, 31),
                sheetRows,
            );
            const totalCols = columns.length + 4;
            const headTop = 4;
            const headBottom = headTop + headRows.length - 1;
            const dataStart = headBottom + 1;

            paintSheet(worksheet, sheetRows.length, totalCols, (r, c) => {
                if (r < headTop) {
                    return null;
                }

                if (r <= headBottom) {
                    return {
                        fill: 'FFEB84',
                        bold: r === headTop || r === headTop + 1,
                        align: 'center',
                        valign: 'center',
                        border: true,
                        size: r > headTop + 1 ? 8 : undefined,
                    };
                }

                const col = columns[c - 3];

                return c === 1
                    ? { ...SPECS.cell, bold: true }
                    : c === totalCols - 1
                      ? { ...SPECS.cellLeft, wrap: true, size: 8 }
                      : col && col.align !== 'c'
                        ? SPECS.cellLeft
                        : SPECS.cell;
            });

            // Header merges: the lead & last columns span the header rows, a group spans its columns.
            [0, 1, 2, totalCols - 1].forEach((c) =>
                mergeCells(worksheet, headTop, c, headBottom, c),
            );
            columns.forEach((c, i) => {
                if (!c.group) {
                    mergeCells(
                        worksheet,
                        headTop,
                        i + 3,
                        hasUnits ? headTop + 1 : headBottom,
                        i + 3,
                    );
                }
            });
            groupNames.forEach((name) => {
                const first = columns.findIndex((c) => c.group === name);
                const count = columns.filter((c) => c.group === name).length;

                if (count > 1) {
                    mergeCells(
                        worksheet,
                        headTop,
                        first + 3,
                        headTop,
                        first + 3 + count - 1,
                    );
                }
            });
            spans.forEach(([start, length]) => {
                if (length > 1) {
                    [0, 1, 2, totalCols - 1].forEach((c) =>
                        mergeCells(
                            worksheet,
                            dataStart + start,
                            c,
                            dataStart + start + length - 1,
                            c,
                        ),
                    );
                }
            });

            const widths = [
                5,
                16,
                16,
                ...columns.map((c) => (c.align === 'c' ? 10 : 22)),
                40,
            ];
            setColWidths(worksheet, widths);

            await buildDocumentHeader(
                { workbook, worksheet },
                {
                    totalCols,
                    colWidths: widths,
                    titleLines: [
                        kop_lines[0] ?? '',
                        kop_lines[1] ?? unit.name,
                        'BAGIAN PdM PEMBANGKIT',
                    ],
                    barTitle: `${form.title.toUpperCase()} — ${periodLabel.toUpperCase()}${machineName ? ` · ${machineName}` : ''}`,
                },
            );

            await downloadWorkbook(
                workbook,
                `Rekap_${form.title.replace(/\s+/g, '_')}_${unit.name.replace(/\s+/g, '_')}_${filters.month}_${filters.year}.xlsx`,
            );
        } catch {
            toast.error('Gagal membuat file Excel.');
        } finally {
            setExporting(false);
        }
    };

    const headerCell =
        'border border-black px-1.5 py-1 text-center font-semibold';

    return (
        <>
            <Head title={form.title} />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={form.title}
                    description={
                        compact
                            ? undefined
                            : `${form.description} — ${unit.name} · ${periodLabel}${machineName ? ` · ${machineName}` : ''}.`
                    }
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {!compact && (
                                <Button
                                    variant="outline"
                                    onClick={() => router.get(backHref)}
                                >
                                    Kembali
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                onClick={exportExcel}
                                disabled={exporting || groups.length === 0}
                                className="gap-1.5"
                            >
                                <FileSpreadsheet className="size-4 text-emerald-600" />
                                {exporting ? 'Menyiapkan…' : 'Excel'}
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    window.open(
                                        forms.pdf(form.key, { query }).url,
                                        '_blank',
                                    )
                                }
                                className="gap-1.5"
                            >
                                <Download className="size-4 text-rose-600" />
                                PDF
                            </Button>
                            <Button asChild className="gap-1.5">
                                <Link href={formulir_url}>
                                    <ClipboardList className="size-4" />
                                    {can_write_formulir
                                        ? 'Isi Formulir'
                                        : 'Buka Formulir'}
                                </Link>
                            </Button>
                        </div>
                    }
                />

                <div className="flex flex-wrap items-end gap-3">
                    <PdmInputToolbar
                        filters={filters}
                        options={options}
                        onChange={visit}
                    />
                    <div className="rounded-md border border-border bg-card p-3">
                        <OperasiSelect
                            label="Mesin"
                            value={String(filters.machine_id ?? 0)}
                            onChange={(value) =>
                                visit({ machine_id: Number(value) || null })
                            }
                            options={[
                                { value: '0', label: 'Semua Mesin' },
                                ...options.machines.map((m) => ({
                                    value: String(m.id),
                                    label: m.name,
                                })),
                            ]}
                        />
                    </div>
                </div>

                <div className="grid grid-cols-3 gap-2 sm:max-w-xl">
                    {(
                        [
                            ['Formulir', groups.length],
                            ['Mesin', recap.machines],
                            [
                                recap.source === 'vibration'
                                    ? 'Titik Ukur'
                                    : 'Baris Uji',
                                recap.total_rows,
                            ],
                        ] as const
                    ).map(([label, value]) => (
                        <div
                            key={label}
                            className="rounded-md border border-border bg-card px-3 py-2"
                        >
                            <div className="text-[12px] text-muted-foreground">
                                {label}
                            </div>
                            <div className="text-lg font-semibold tabular-nums">
                                {value}
                            </div>
                        </div>
                    ))}
                </div>

                <p className="text-[13px] text-muted-foreground">
                    Rekap otomatis dari seluruh {recap.formulir_title} pada
                    periode ini (berdasarkan tanggal uji). Untuk menambah atau
                    mengubah angka, buka formulirnya — laporan ini ikut
                    diperbarui, termasuk di Laporan Project PdM.
                </p>

                <PdmDocumentHeader
                    lines={kop_lines}
                    period={`Rekap ${periodLabel}${machineName ? ` · Mesin ${machineName}` : ' · Semua Mesin'}`}
                />

                {groups.length === 0 ? (
                    <div className="rounded-md border border-dashed border-border bg-card px-4 py-10 text-center">
                        <p className="text-sm font-medium">
                            Belum ada {recap.formulir_title} pada {periodLabel}
                            {machineName ? ` untuk ${machineName}` : ''}.
                        </p>
                        <p className="mt-1 text-[13px] text-muted-foreground">
                            Isi formulirnya terlebih dahulu; hasilnya otomatis
                            tampil di rekap ini.
                        </p>
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-md border border-border bg-card">
                        <table className="w-full min-w-[960px] border-collapse text-xs">
                            <thead className={cn(HEAD, 'text-[11px]')}>
                                <tr>
                                    {['No', 'Mesin', 'Tanggal Uji'].map(
                                        (label) => (
                                            <th
                                                key={label}
                                                rowSpan={hasUnits ? 3 : 2}
                                                className={headerCell}
                                            >
                                                {label}
                                            </th>
                                        ),
                                    )}
                                    {columns.map((c, i) =>
                                        !c.group ? (
                                            <th
                                                key={c.key}
                                                rowSpan={2}
                                                className={headerCell}
                                            >
                                                {c.label}
                                            </th>
                                        ) : i === 0 ||
                                          columns[i - 1].group !== c.group ? (
                                            <th
                                                key={c.group}
                                                colSpan={
                                                    columns.filter(
                                                        (x) =>
                                                            x.group === c.group,
                                                    ).length
                                                }
                                                className={headerCell}
                                            >
                                                {c.group}
                                            </th>
                                        ) : null,
                                    )}
                                    <th
                                        rowSpan={hasUnits ? 3 : 2}
                                        className={cn(headerCell, 'min-w-56')}
                                    >
                                        Status / Kesimpulan
                                    </th>
                                    <th
                                        rowSpan={hasUnits ? 3 : 2}
                                        className={headerCell}
                                    >
                                        Formulir
                                    </th>
                                </tr>
                                <tr>
                                    {columns
                                        .filter((c) => c.group)
                                        .map((c) => (
                                            <th
                                                key={`sub-${c.key}`}
                                                className={headerCell}
                                            >
                                                {c.label}
                                            </th>
                                        ))}
                                </tr>
                                {hasUnits && (
                                    <tr>
                                        {columns.map((c) => (
                                            <th
                                                key={`unit-${c.key}`}
                                                className="border border-black bg-[#fff6c7] px-1 py-0.5 text-center text-[10px] font-normal"
                                            >
                                                {c.unit ?? ''}
                                            </th>
                                        ))}
                                    </tr>
                                )}
                            </thead>
                            <tbody>
                                {groups.map((g, index) => {
                                    const rows =
                                        g.rows.length > 0 ? g.rows : [{}];

                                    return (
                                        <Fragment key={g.id}>
                                            {rows.map((row, r) => (
                                                <tr
                                                    key={r}
                                                    className={
                                                        index % 2 === 1
                                                            ? 'bg-muted/30'
                                                            : undefined
                                                    }
                                                >
                                                    {r === 0 && (
                                                        <>
                                                            <td
                                                                rowSpan={
                                                                    rows.length
                                                                }
                                                                className="border border-black px-1.5 text-center"
                                                            >
                                                                {index + 1}
                                                            </td>
                                                            <td
                                                                rowSpan={
                                                                    rows.length
                                                                }
                                                                className="border border-black px-2 text-center font-semibold"
                                                            >
                                                                {g.machine}
                                                                {g.meta.length >
                                                                    0 && (
                                                                    <div className="mt-0.5 text-[10px] font-normal text-muted-foreground">
                                                                        {g.meta
                                                                            .map(
                                                                                (
                                                                                    m,
                                                                                ) =>
                                                                                    `${m.label}: ${m.value}`,
                                                                            )
                                                                            .join(
                                                                                ' · ',
                                                                            )}
                                                                    </div>
                                                                )}
                                                            </td>
                                                            <td
                                                                rowSpan={
                                                                    rows.length
                                                                }
                                                                className="border border-black px-2 text-center whitespace-nowrap"
                                                            >
                                                                {g.date_label}
                                                            </td>
                                                        </>
                                                    )}
                                                    {columns.map((c) => (
                                                        <td
                                                            key={c.key}
                                                            className={cn(
                                                                'border border-black px-1.5 py-1',
                                                                c.align === 'c'
                                                                    ? 'text-center tabular-nums'
                                                                    : '',
                                                            )}
                                                        >
                                                            {row[c.key] ?? ''}
                                                        </td>
                                                    ))}
                                                    {r === 0 && (
                                                        <>
                                                            <td
                                                                rowSpan={
                                                                    rows.length
                                                                }
                                                                className="border border-black px-2 py-1 align-top text-[11px] whitespace-pre-line"
                                                            >
                                                                {g.notes
                                                                    .length ===
                                                                0
                                                                    ? '-'
                                                                    : g.notes.map(
                                                                          (
                                                                              n,
                                                                          ) => (
                                                                              <div
                                                                                  key={
                                                                                      n.label
                                                                                  }
                                                                                  className="mb-1 last:mb-0"
                                                                              >
                                                                                  <span className="font-semibold">
                                                                                      {
                                                                                          n.label
                                                                                      }

                                                                                      :
                                                                                  </span>{' '}
                                                                                  {
                                                                                      n.text
                                                                                  }
                                                                              </div>
                                                                          ),
                                                                      )}
                                                            </td>
                                                            <td
                                                                rowSpan={
                                                                    rows.length
                                                                }
                                                                className="border border-black px-1.5 text-center"
                                                            >
                                                                <Link
                                                                    href={g.url}
                                                                    className="inline-flex items-center gap-1 text-[12px] font-medium text-primary hover:underline"
                                                                >
                                                                    Buka
                                                                    <ExternalLink className="size-3" />
                                                                </Link>
                                                            </td>
                                                        </>
                                                    )}
                                                </tr>
                                            ))}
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
