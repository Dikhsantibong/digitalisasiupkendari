import { ChevronDown, Plus, Trash2 } from 'lucide-react';
import React from 'react';
import {
    DocAddButton,
    DocCard,
    DocField,
    DocNotes,
    DocNumberInput,
    DocRow,
    MobileDocumentFold,
} from '@/components/mobile/document-form';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { ENERGI_METERS } from '../types';
import type {
    EnergiMeter,
    EnergiPeriode,
    EnergiPihak,
    EnergiReading,
    EnergiRow,
    EnergiTotals,
} from '../types';

export type EnergiForm = {
    periode: EnergiPeriode;
    rows: EnergiRow[];
    ps: number | null;
    pihak: EnergiPihak;
};

type Props = {
    value: EnergiForm;
    onChange: (next: EnergiForm) => void;
    totals: EnergiTotals;
    catatan: string;
    setCatatan: (val: string) => void;
};

const EMPTY_READING: EnergiReading = {
    awal: null,
    akhir: null,
    f_kali: null,
    hasil: null,
};

/** Meter transaksi = (stand akhir − stand awal) × faktor kali; empty while a stand is missing. */
export function energiHasil(reading: EnergiReading): number | null {
    if (reading.awal === null || reading.akhir === null) {
        return null;
    }

    return (
        Math.round(
            (reading.akhir - reading.awal) * (reading.f_kali ?? 1) * 100,
        ) / 100
    );
}

/** The JUMLAH rows, as BeritaAcaraBuilder::energyTotals computes them. */
export function energiTotals(
    rows: EnergiRow[],
    ps: number | null,
): EnergiTotals {
    const sum = (meter: EnergiMeter) =>
        Math.round(
            rows.reduce((total, row) => total + (row[meter]?.hasil ?? 0), 0) *
                100,
        ) / 100;
    const kwhOut = sum('kwh_out');
    const kwhIn = sum('kwh_in');
    const kwhPs = Math.round((ps ?? 0) * 100) / 100;

    return {
        kwh_out: kwhOut,
        kvarh_out: sum('kvarh_out'),
        kwh_in: kwhIn,
        kvarh_in: sum('kvarh_in'),
        kwh_ps: kwhPs,
        nett: Math.round((kwhOut - kwhIn - kwhPs) * 100) / 100,
    };
}

const formatHasil = (v: number | null | undefined) =>
    v === null || v === undefined || v === 0
        ? '-'
        : new Intl.NumberFormat('id-ID', {
              minimumFractionDigits: 1,
              maximumFractionDigits: 1,
          }).format(v);

const toNumber = (raw: string): number | null =>
    raw.trim() === '' || Number.isNaN(Number(raw)) ? null : Number(raw);

const xlTh =
    'border border-black bg-yellow-200 px-1.5 py-1.5 text-center text-[11px] font-bold text-black uppercase dark:border-white/60 dark:bg-yellow-800 dark:text-yellow-50';
const xlTd = 'h-8 border border-black p-0 dark:border-white/60';
const xlCell =
    'h-8 w-full rounded-none border-0 bg-transparent px-1.5 text-xs shadow-none outline-none focus:bg-yellow-50 focus-visible:border-0 focus-visible:ring-0 dark:bg-transparent dark:focus:bg-yellow-950/40';

const TOTAL_ROWS: { key: keyof EnergiTotals; label: string }[] = [
    { key: 'kwh_out', label: 'Jumlah kWh Out (Export)' },
    { key: 'kvarh_out', label: 'Jumlah kVarh Out (Export)' },
    { key: 'kwh_in', label: 'Jumlah kWh In (Import)' },
    { key: 'kvarh_in', label: 'Jumlah kVarh In (Import)' },
    { key: 'kwh_ps', label: 'Jumlah kWh PS' },
];

export function TransaksiEnergiEditorSection({
    value,
    onChange,
    totals,
    catatan,
    setCatatan,
}: Props) {
    const { periode, rows, ps, pihak } = value;

    const setRows = (next: EnergiRow[]) => onChange({ ...value, rows: next });

    const updateRow = (index: number, patch: Partial<EnergiRow>) =>
        setRows(
            rows.map((row, i) => (i === index ? { ...row, ...patch } : row)),
        );

    const updateReading = (
        index: number,
        meter: EnergiMeter,
        field: 'awal' | 'akhir' | 'f_kali',
        raw: string,
    ) => {
        const reading = { ...rows[index][meter], [field]: toNumber(raw) };
        updateRow(index, {
            [meter]: { ...reading, hasil: energiHasil(reading) },
        } as Partial<EnergiRow>);
    };

    const addRow = () =>
        setRows([
            ...rows,
            {
                merk: '',
                unit: '',
                kwh_out: { ...EMPTY_READING, f_kali: 1 },
                kvarh_out: EMPTY_READING,
                kwh_in: EMPTY_READING,
                kvarh_in: EMPTY_READING,
            },
        ]);

    const setPeriode = (patch: Partial<EnergiPeriode>) =>
        onChange({ ...value, periode: { ...periode, ...patch } });
    const setPihak = (patch: Partial<EnergiPihak>) =>
        onChange({ ...value, pihak: { ...pihak, ...patch } });
    const compact = useCompactLayout();

    // Phone: one folded card per mesin (its four meters), PS, the totals, catatan; periode & pihak folded.
    if (compact) {
        const pihakFields: [keyof EnergiPihak, string][] = [
            ['pembangkit', 'Pembangkit (kolom Team Leader)'],
            ['ul', 'Unit Layanan (kolom Manager)'],
            ['pln_instansi', 'Instansi PLN (Persero)'],
            ['pln_unit', 'Unit PLN (ULP)'],
            ['pln_nama', 'Nama penanda tangan PLN'],
            ['pln_jabatan', 'Jabatan'],
        ];

        return (
            <div className="flex flex-col gap-3">
                <div className="flex items-center justify-between gap-2">
                    <h2 className="text-[14px] font-semibold text-foreground">
                        kWh mesin pembangkit ({rows.length})
                    </h2>
                    <DocAddButton label="Mesin" onClick={addRow} />
                </div>

                {rows.length === 0 ? (
                    <p className="rounded-xl border border-dashed border-border p-4 text-center text-[12.5px] text-muted-foreground">
                        Belum ada mesin aktif. Ketuk + Mesin.
                    </p>
                ) : (
                    rows.map((row, idx) => (
                        <details
                            key={idx}
                            open={!row.merk}
                            className="group rounded-xl border border-border bg-card"
                        >
                            <summary className="flex min-h-14 cursor-pointer list-none items-center gap-3 px-3 py-2 [&::-webkit-details-marker]:hidden">
                                <span className="flex min-w-0 flex-1 flex-col">
                                    <span className="truncate text-[14px] font-semibold text-foreground">
                                        {[row.merk, row.unit]
                                            .filter(Boolean)
                                            .join(' ') || 'Mesin baru'}
                                    </span>
                                    <span className="text-[11.5px] text-muted-foreground">
                                        kWh out{' '}
                                        {formatHasil(row.kwh_out?.hasil)}
                                    </span>
                                </span>
                                <ChevronDown className="size-4 shrink-0 text-muted-foreground transition-transform group-open:rotate-180" />
                            </summary>
                            <div className="flex flex-col gap-3 border-t border-border p-3">
                                <div className="grid grid-cols-2 gap-2">
                                    <DocField label="Merk">
                                        <Input
                                            value={row.merk}
                                            onChange={(e) =>
                                                updateRow(idx, {
                                                    merk: e.target.value,
                                                })
                                            }
                                            className="h-10 text-[14px]"
                                        />
                                    </DocField>
                                    <DocField label="Unit">
                                        <Input
                                            value={row.unit}
                                            onChange={(e) =>
                                                updateRow(idx, {
                                                    unit: e.target.value,
                                                })
                                            }
                                            className="h-10 text-[14px]"
                                        />
                                    </DocField>
                                </div>
                                {ENERGI_METERS.map((meter) => {
                                    const reading =
                                        row[meter.key] ?? EMPTY_READING;

                                    return (
                                        <div
                                            key={meter.key}
                                            className="flex flex-col gap-2 rounded-lg bg-muted/40 p-2.5"
                                        >
                                            <div className="flex items-center justify-between text-[12.5px]">
                                                <span className="font-semibold text-foreground">
                                                    {meter.label}
                                                </span>
                                                <span className="font-mono font-semibold text-foreground">
                                                    {formatHasil(reading.hasil)}
                                                </span>
                                            </div>
                                            <div className="grid grid-cols-3 gap-2">
                                                {(
                                                    [
                                                        ['awal', 'Stand awal'],
                                                        [
                                                            'akhir',
                                                            'Stand akhir',
                                                        ],
                                                        ['f_kali', 'F. kali'],
                                                    ] as const
                                                ).map(([field, name]) => (
                                                    <DocField
                                                        key={field}
                                                        label={name}
                                                    >
                                                        <DocNumberInput
                                                            value={
                                                                reading[field]
                                                            }
                                                            placeholder=""
                                                            onChange={(raw) =>
                                                                updateReading(
                                                                    idx,
                                                                    meter.key,
                                                                    field,
                                                                    raw,
                                                                )
                                                            }
                                                            label={`${meter.label} ${name}`}
                                                            className="w-full bg-background text-[13.5px]"
                                                        />
                                                    </DocField>
                                                ))}
                                            </div>
                                        </div>
                                    );
                                })}
                                <button
                                    type="button"
                                    onClick={() =>
                                        setRows(
                                            rows.filter((_, i) => i !== idx),
                                        )
                                    }
                                    className="inline-flex min-h-10 items-center justify-center gap-1.5 self-end rounded-lg px-3 text-[12.5px] font-medium text-destructive active:bg-destructive/10"
                                >
                                    <Trash2 className="size-3.5" />
                                    Hapus mesin ini
                                </button>
                            </div>
                        </details>
                    ))
                )}

                <DocCard
                    title="Jumlah"
                    hint="Meter transaksi = (akhir − awal) × faktor kali"
                >
                    <DocRow
                        label="kWh pemakaian sendiri (PS)"
                        value={ps ?? ''}
                        onChange={(raw) =>
                            onChange({ ...value, ps: toNumber(raw) })
                        }
                    />
                    {TOTAL_ROWS.filter(({ key }) => key !== 'kwh_ps').map(
                        ({ key, label }) => (
                            <DocRow
                                key={key}
                                label={label}
                                display={formatHasil(totals[key])}
                            />
                        ),
                    )}
                    <DocRow
                        label="Total kWh (NETT)"
                        display={formatHasil(totals.nett)}
                        strong
                        tone="text-primary"
                    />
                </DocCard>

                <DocNotes value={catatan} onChange={setCatatan} />

                <MobileDocumentFold
                    title="Periode & pihak penandatangan"
                    hint={`${periode.bulan || 'Bulan laporan'} · ${pihak.pln_nama || 'Pihak PLN belum diisi'}`}
                >
                    <DocField label="Bulan laporan">
                        <Input
                            value={periode.bulan}
                            onChange={(e) =>
                                setPeriode({ bulan: e.target.value })
                            }
                            className="h-11 text-[14px]"
                        />
                    </DocField>
                    <DocField label="Periode pencatatan">
                        <Input
                            value={periode.pencatatan}
                            onChange={(e) =>
                                setPeriode({ pencatatan: e.target.value })
                            }
                            className="h-11 text-[14px]"
                        />
                    </DocField>
                    <DocField label="Jam pencatatan (WITA)">
                        <Input
                            value={periode.jam}
                            onChange={(e) =>
                                setPeriode({ jam: e.target.value })
                            }
                            className="h-11 text-[14px]"
                        />
                    </DocField>
                    {pihakFields.map(([field, label]) => (
                        <DocField key={field} label={label}>
                            <Input
                                value={pihak[field]}
                                onChange={(e) =>
                                    setPihak({ [field]: e.target.value })
                                }
                                className="h-11 text-[14px]"
                            />
                        </DocField>
                    ))}
                </MobileDocumentFold>
            </div>
        );
    }

    return (
        <div className="space-y-4">
            <section className="grid gap-3 rounded-md border border-border bg-card p-3.5 sm:grid-cols-3">
                <div className="grid gap-1.5">
                    <Label htmlFor="energi-bulan">Bulan laporan</Label>
                    <Input
                        id="energi-bulan"
                        value={periode.bulan}
                        onChange={(e) => setPeriode({ bulan: e.target.value })}
                    />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="energi-pencatatan">
                        Periode pencatatan
                    </Label>
                    <Input
                        id="energi-pencatatan"
                        value={periode.pencatatan}
                        onChange={(e) =>
                            setPeriode({ pencatatan: e.target.value })
                        }
                    />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="energi-jam">Jam pencatatan (WITA)</Label>
                    <Input
                        id="energi-jam"
                        value={periode.jam}
                        onChange={(e) => setPeriode({ jam: e.target.value })}
                    />
                </div>
            </section>

            <section className="flex flex-col gap-2">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 className="text-sm font-semibold text-foreground">
                            A. kWh Mesin Pembangkit
                        </h2>
                        <p className="text-xs text-muted-foreground">
                            kWh Out diambil dari Stand kWh Meter Transfer
                            Pricing (stand awal bulan &amp; awal bulan
                            berikutnya). kVarh dan kWh In diisi bila ada. Meter
                            transaksi = (akhir − awal) × faktor kali.
                        </p>
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={addRow}
                        className="h-8 gap-1.5 text-xs"
                    >
                        <Plus className="size-3.5" />
                        Tambah Mesin
                    </Button>
                </div>

                <div className="overflow-x-auto">
                    <table className="w-full border-collapse border-2 border-black text-xs dark:border-white">
                        <thead>
                            <tr>
                                <th rowSpan={2} className={`${xlTh} w-10`}>
                                    No
                                </th>
                                <th colSpan={3} className={xlTh}>
                                    Penggerak
                                </th>
                                <th rowSpan={2} className={`${xlTh} min-w-28`}>
                                    Stand Awal
                                </th>
                                <th rowSpan={2} className={`${xlTh} min-w-28`}>
                                    Stand Akhir
                                </th>
                                <th rowSpan={2} className={`${xlTh} min-w-20`}>
                                    Faktor Kali
                                </th>
                                <th rowSpan={2} className={`${xlTh} min-w-28`}>
                                    Meter Transaksi (kWh)
                                </th>
                                <th rowSpan={2} className={`${xlTh} w-12`}>
                                    Aksi
                                </th>
                            </tr>
                            <tr>
                                <th className={`${xlTh} min-w-32`}>Merk</th>
                                <th className={`${xlTh} w-16`}>Unit</th>
                                <th className={`${xlTh} min-w-32`}>Jenis</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={9}
                                        className={`${xlTd} p-6 text-center text-muted-foreground`}
                                    >
                                        Belum ada mesin aktif pada unit ini.
                                        Klik &ldquo;Tambah Mesin&rdquo; untuk
                                        menambahkan.
                                    </td>
                                </tr>
                            )}
                            {rows.map((row, idx) => (
                                <React.Fragment key={idx}>
                                    {ENERGI_METERS.map((meter, meterIdx) => {
                                        const reading =
                                            row[meter.key] ?? EMPTY_READING;

                                        return (
                                            <tr
                                                key={meter.key}
                                                className="hover:bg-yellow-50/40 dark:hover:bg-yellow-950/10"
                                            >
                                                {meterIdx === 0 && (
                                                    <>
                                                        <td
                                                            rowSpan={4}
                                                            className={`${xlTd} bg-yellow-50/60 text-center align-middle font-medium dark:bg-yellow-950/20`}
                                                        >
                                                            {idx + 1}
                                                        </td>
                                                        <td
                                                            rowSpan={4}
                                                            className={`${xlTd} align-middle`}
                                                        >
                                                            <Input
                                                                value={row.merk}
                                                                onChange={(e) =>
                                                                    updateRow(
                                                                        idx,
                                                                        {
                                                                            merk: e
                                                                                .target
                                                                                .value,
                                                                        },
                                                                    )
                                                                }
                                                                placeholder="Merk"
                                                                aria-label={`Merk mesin ${idx + 1}`}
                                                                className={`${xlCell} text-center font-semibold`}
                                                            />
                                                        </td>
                                                        <td
                                                            rowSpan={4}
                                                            className={`${xlTd} align-middle`}
                                                        >
                                                            <Input
                                                                value={row.unit}
                                                                onChange={(e) =>
                                                                    updateRow(
                                                                        idx,
                                                                        {
                                                                            unit: e
                                                                                .target
                                                                                .value,
                                                                        },
                                                                    )
                                                                }
                                                                aria-label={`Unit mesin ${idx + 1}`}
                                                                className={`${xlCell} text-center`}
                                                            />
                                                        </td>
                                                    </>
                                                )}
                                                <td
                                                    className={`${xlTd} px-1.5 whitespace-nowrap`}
                                                >
                                                    {meter.label}
                                                </td>
                                                {(
                                                    [
                                                        'awal',
                                                        'akhir',
                                                        'f_kali',
                                                    ] as const
                                                ).map((field) => (
                                                    <td
                                                        key={field}
                                                        className={xlTd}
                                                    >
                                                        <Input
                                                            type="number"
                                                            step="any"
                                                            value={
                                                                reading[
                                                                    field
                                                                ] ?? ''
                                                            }
                                                            onChange={(e) =>
                                                                updateReading(
                                                                    idx,
                                                                    meter.key,
                                                                    field,
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            aria-label={`${meter.label} ${field === 'f_kali' ? 'faktor kali' : `stand ${field}`} mesin ${idx + 1}`}
                                                            className={`${xlCell} text-right font-mono`}
                                                        />
                                                    </td>
                                                ))}
                                                <td
                                                    className={`${xlTd} bg-muted/20 px-2 text-right font-mono font-semibold`}
                                                >
                                                    {formatHasil(reading.hasil)}
                                                </td>
                                                {meterIdx === 0 && (
                                                    <td
                                                        rowSpan={4}
                                                        className={`${xlTd} text-center align-middle`}
                                                    >
                                                        <Button
                                                            type="button"
                                                            size="icon"
                                                            variant="ghost"
                                                            onClick={() =>
                                                                setRows(
                                                                    rows.filter(
                                                                        (
                                                                            _,
                                                                            i,
                                                                        ) =>
                                                                            i !==
                                                                            idx,
                                                                    ),
                                                                )
                                                            }
                                                            className="size-7 text-destructive hover:bg-destructive/10"
                                                            aria-label={`Hapus mesin ${idx + 1}`}
                                                        >
                                                            <Trash2 className="size-3.5" />
                                                        </Button>
                                                    </td>
                                                )}
                                            </tr>
                                        );
                                    })}
                                </React.Fragment>
                            ))}
                            <tr>
                                <td className={`${xlTd} text-center`}>
                                    {rows.length + 1}
                                </td>
                                <td
                                    className={`${xlTd} text-center font-semibold`}
                                >
                                    PS
                                </td>
                                <td className={xlTd} />
                                <td className={`${xlTd} px-1.5`}>kWh</td>
                                <td colSpan={3} className={xlTd} />
                                <td className={xlTd}>
                                    <Input
                                        type="number"
                                        step="any"
                                        value={ps ?? ''}
                                        onChange={(e) =>
                                            onChange({
                                                ...value,
                                                ps: toNumber(e.target.value),
                                            })
                                        }
                                        aria-label="kWh pemakaian sendiri (PS)"
                                        className={`${xlCell} text-right font-mono`}
                                    />
                                </td>
                                <td className={xlTd} />
                            </tr>
                            {TOTAL_ROWS.map(({ key, label }) => (
                                <tr
                                    key={key}
                                    className="bg-muted/40 font-semibold text-foreground"
                                >
                                    <td
                                        colSpan={7}
                                        className={`${xlTd} px-2 italic`}
                                    >
                                        {label}
                                    </td>
                                    <td
                                        className={`${xlTd} px-2 text-right font-mono`}
                                    >
                                        {formatHasil(totals[key])}
                                    </td>
                                    <td className={xlTd} />
                                </tr>
                            ))}
                            <tr className="bg-primary/10 font-bold text-primary">
                                <td colSpan={7} className={`${xlTd} px-2`}>
                                    Total kWh (NETT)
                                </td>
                                <td
                                    className={`${xlTd} px-2 text-right font-mono text-sm`}
                                >
                                    {formatHasil(totals.nett)}
                                </td>
                                <td className={xlTd} />
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <div className="grid gap-1.5">
                <Label htmlFor="energi-catatan">Catatan</Label>
                <Textarea
                    id="energi-catatan"
                    rows={2}
                    value={catatan}
                    onChange={(e) => setCatatan(e.target.value)}
                    placeholder="Misal: kWh meter MAN #1 dilakukan penggantian baru pada tanggal …, sehingga stand kWh meter berubah."
                />
            </div>

            <section className="grid gap-3 rounded-md border border-border bg-card p-3.5">
                <div>
                    <h2 className="text-sm font-semibold text-foreground">
                        Pihak penandatangan
                    </h2>
                    <p className="text-xs text-muted-foreground">
                        Team Leader Operasi dan Manager UL diambil otomatis dari
                        pemegang jabatan unit. Isi pihak PT PLN (Persero)
                        penerima energi.
                    </p>
                </div>
                <div className="grid gap-3 sm:grid-cols-2">
                    <div className="grid gap-1.5">
                        <Label htmlFor="energi-pembangkit">
                            Pembangkit (kolom Team Leader)
                        </Label>
                        <Input
                            id="energi-pembangkit"
                            value={pihak.pembangkit}
                            onChange={(e) =>
                                setPihak({ pembangkit: e.target.value })
                            }
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="energi-ul">
                            Unit Layanan (kolom Manager)
                        </Label>
                        <Input
                            id="energi-ul"
                            value={pihak.ul}
                            onChange={(e) => setPihak({ ul: e.target.value })}
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="energi-pln-instansi">
                            Instansi PLN (Persero)
                        </Label>
                        <Input
                            id="energi-pln-instansi"
                            value={pihak.pln_instansi}
                            onChange={(e) =>
                                setPihak({ pln_instansi: e.target.value })
                            }
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="energi-pln-unit">Unit PLN (ULP)</Label>
                        <Input
                            id="energi-pln-unit"
                            value={pihak.pln_unit}
                            onChange={(e) =>
                                setPihak({ pln_unit: e.target.value })
                            }
                            placeholder="ULP …"
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="energi-pln-nama">
                            Nama penanda tangan PLN
                        </Label>
                        <Input
                            id="energi-pln-nama"
                            value={pihak.pln_nama}
                            onChange={(e) =>
                                setPihak({ pln_nama: e.target.value })
                            }
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="energi-pln-jabatan">Jabatan</Label>
                        <Input
                            id="energi-pln-jabatan"
                            value={pihak.pln_jabatan}
                            onChange={(e) =>
                                setPihak({ pln_jabatan: e.target.value })
                            }
                        />
                    </div>
                </div>
            </section>
        </div>
    );
}
