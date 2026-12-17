import { Plus, Trash2 } from 'lucide-react';
import React from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { formatNum } from '../types';
import type { PelumasRow } from '../types';

type Props = {
    pelumasRows: PelumasRow[];
    pelumasTotals: PelumasRow;
    onAddPelumasRow: () => void;
    onUpdatePelumasRow: (
        index: number,
        field: keyof PelumasRow,
        val: string | number,
    ) => void;
    onRemovePelumasRow: (index: number) => void;
    catatan: string;
    setCatatan: (val: string) => void;
};

const xlTh =
    'border border-black bg-yellow-200 px-1.5 py-1.5 text-center text-[11px] font-bold text-black uppercase dark:border-white/60 dark:bg-yellow-800 dark:text-yellow-50';
const xlTd = 'h-8 border border-black p-0 dark:border-white/60';
const xlCell =
    'h-8 w-full rounded-none border-0 bg-transparent px-1.5 text-xs shadow-none outline-none focus:bg-yellow-50 focus-visible:border-0 focus-visible:ring-0 dark:bg-transparent dark:focus:bg-yellow-950/40';

export function PelumasEditorSection({
    pelumasRows,
    pelumasTotals,
    onAddPelumasRow,
    onUpdatePelumasRow,
    onRemovePelumasRow,
    catatan,
    setCatatan,
}: Props) {
    return (
        <div className="space-y-4">
            <section className="flex flex-col gap-2">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 className="text-sm font-semibold text-foreground">
                            Tabel Pemeriksaan Fisik Minyak Pelumas
                        </h2>
                        <p className="text-xs text-muted-foreground">
                            Pemeriksaan saldo awal, penerimaan, pemakaian,
                            pengiriman, saldo administrasi, dan stok fisik
                            pelumas.
                        </p>
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={onAddPelumasRow}
                        className="h-8 gap-1.5 text-xs"
                    >
                        <Plus className="size-3.5" />
                        Tambah Jenis Pelumas
                    </Button>
                </div>

                <div className="overflow-x-auto">
                    <table className="w-full border-collapse border-2 border-black text-xs dark:border-white">
                        <thead>
                            <tr>
                                <th className={`${xlTh} w-10`}>No</th>
                                <th className={`${xlTh} min-w-36 text-left`}>
                                    Jenis Pelumas
                                </th>
                                <th className={`${xlTh} w-20`}>Satuan</th>
                                <th className={`${xlTh} min-w-24 text-right`}>
                                    Persediaan Awal
                                </th>
                                <th className={`${xlTh} min-w-24 text-right`}>
                                    Penerimaan
                                </th>
                                <th className={`${xlTh} min-w-24 text-right`}>
                                    Stock
                                </th>
                                <th className={`${xlTh} min-w-24 text-right`}>
                                    Pemakaian
                                </th>
                                <th className={`${xlTh} min-w-24 text-right`}>
                                    Pengiriman
                                </th>
                                <th className={`${xlTh} min-w-24 text-right`}>
                                    Saldo Adm
                                </th>
                                <th className={`${xlTh} min-w-24 text-right`}>
                                    Stock Fisik
                                </th>
                                <th className={`${xlTh} min-w-24 text-right`}>
                                    Selisih
                                </th>
                                <th className={`${xlTh} w-10`}>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            {pelumasRows.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={12}
                                        className={`${xlTd} p-4 text-center text-muted-foreground`}
                                    >
                                        Belum ada data master pelumas. Klik
                                        &ldquo;Tambah Jenis Pelumas&rdquo; untuk
                                        menambahkan.
                                    </td>
                                </tr>
                            ) : (
                                pelumasRows.map((row, idx) => (
                                    <tr
                                        key={idx}
                                        className="hover:bg-yellow-50/40 dark:hover:bg-yellow-950/10"
                                    >
                                        <td
                                            className={`${xlTd} bg-yellow-50/60 text-center font-medium dark:bg-yellow-950/20`}
                                        >
                                            {idx + 1}
                                        </td>
                                        <td className={xlTd}>
                                            <Input
                                                value={row.jenis}
                                                onChange={(e) =>
                                                    onUpdatePelumasRow(
                                                        idx,
                                                        'jenis',
                                                        e.target.value,
                                                    )
                                                }
                                                className={`${xlCell} font-semibold`}
                                            />
                                        </td>
                                        <td className={xlTd}>
                                            <Input
                                                value={row.satuan}
                                                onChange={(e) =>
                                                    onUpdatePelumasRow(
                                                        idx,
                                                        'satuan',
                                                        e.target.value,
                                                    )
                                                }
                                                className={xlCell}
                                            />
                                        </td>
                                        <td className={xlTd}>
                                            <Input
                                                type="number"
                                                step="any"
                                                value={row.awal}
                                                onChange={(e) =>
                                                    onUpdatePelumasRow(
                                                        idx,
                                                        'awal',
                                                        Number(
                                                            e.target.value,
                                                        ) || 0,
                                                    )
                                                }
                                                className={`${xlCell} text-right font-mono`}
                                            />
                                        </td>
                                        <td className={xlTd}>
                                            <Input
                                                type="number"
                                                step="any"
                                                value={row.penerimaan}
                                                onChange={(e) =>
                                                    onUpdatePelumasRow(
                                                        idx,
                                                        'penerimaan',
                                                        Number(
                                                            e.target.value,
                                                        ) || 0,
                                                    )
                                                }
                                                className={`${xlCell} text-right font-mono`}
                                            />
                                        </td>
                                        <td
                                            className={`${xlTd} bg-muted/20 px-2 text-right font-mono font-bold`}
                                        >
                                            {formatNum(row.stock)}
                                        </td>
                                        <td className={xlTd}>
                                            <Input
                                                type="number"
                                                step="any"
                                                value={row.pemakaian}
                                                onChange={(e) =>
                                                    onUpdatePelumasRow(
                                                        idx,
                                                        'pemakaian',
                                                        Number(
                                                            e.target.value,
                                                        ) || 0,
                                                    )
                                                }
                                                className={`${xlCell} text-right font-mono`}
                                            />
                                        </td>
                                        <td className={xlTd}>
                                            <Input
                                                type="number"
                                                step="any"
                                                value={row.pengiriman}
                                                onChange={(e) =>
                                                    onUpdatePelumasRow(
                                                        idx,
                                                        'pengiriman',
                                                        Number(
                                                            e.target.value,
                                                        ) || 0,
                                                    )
                                                }
                                                className={`${xlCell} text-right font-mono`}
                                            />
                                        </td>
                                        <td
                                            className={`${xlTd} bg-muted/20 px-2 text-right font-mono font-bold`}
                                        >
                                            {formatNum(row.administrasi)}
                                        </td>
                                        <td className={xlTd}>
                                            <Input
                                                type="number"
                                                step="any"
                                                value={row.fisik_liter}
                                                onChange={(e) =>
                                                    onUpdatePelumasRow(
                                                        idx,
                                                        'fisik_liter',
                                                        Number(
                                                            e.target.value,
                                                        ) || 0,
                                                    )
                                                }
                                                className={`${xlCell} text-right font-mono font-semibold`}
                                            />
                                        </td>
                                        <td
                                            className={`${xlTd} px-2 text-right font-mono font-bold ${
                                                row.selisih < 0
                                                    ? 'text-destructive'
                                                    : row.selisih > 0
                                                      ? 'text-emerald-600'
                                                      : 'text-foreground'
                                            }`}
                                        >
                                            {row.selisih > 0
                                                ? `+${formatNum(row.selisih)}`
                                                : formatNum(row.selisih)}
                                        </td>
                                        <td className={`${xlTd} text-center`}>
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                onClick={() =>
                                                    onRemovePelumasRow(idx)
                                                }
                                                className="size-7 rounded-none text-muted-foreground hover:text-destructive"
                                                title="Hapus baris"
                                            >
                                                <Trash2 className="size-3.5" />
                                            </Button>
                                        </td>
                                    </tr>
                                ))
                            )}

                            {pelumasRows.length > 0 && (
                                <tr className="bg-muted/40 font-bold text-foreground">
                                    <td
                                        colSpan={3}
                                        className={`${xlTd} text-center tracking-wide`}
                                    >
                                        TOTAL
                                    </td>
                                    <td
                                        className={`${xlTd} px-2 text-right font-mono`}
                                    >
                                        {formatNum(pelumasTotals.awal)}
                                    </td>
                                    <td
                                        className={`${xlTd} px-2 text-right font-mono`}
                                    >
                                        {formatNum(pelumasTotals.penerimaan)}
                                    </td>
                                    <td
                                        className={`${xlTd} bg-muted/60 px-2 text-right font-mono`}
                                    >
                                        {formatNum(pelumasTotals.stock)}
                                    </td>
                                    <td
                                        className={`${xlTd} px-2 text-right font-mono`}
                                    >
                                        {formatNum(pelumasTotals.pemakaian)}
                                    </td>
                                    <td
                                        className={`${xlTd} px-2 text-right font-mono`}
                                    >
                                        {formatNum(pelumasTotals.pengiriman)}
                                    </td>
                                    <td
                                        className={`${xlTd} bg-muted/60 px-2 text-right font-mono`}
                                    >
                                        {formatNum(pelumasTotals.administrasi)}
                                    </td>
                                    <td
                                        className={`${xlTd} px-2 text-right font-mono`}
                                    >
                                        {formatNum(pelumasTotals.fisik_liter)}
                                    </td>
                                    <td
                                        className={`${xlTd} px-2 text-right font-mono font-bold ${
                                            pelumasTotals.selisih < 0
                                                ? 'text-destructive'
                                                : pelumasTotals.selisih > 0
                                                  ? 'text-emerald-600'
                                                  : ''
                                        }`}
                                    >
                                        {pelumasTotals.selisih > 0
                                            ? `+${formatNum(pelumasTotals.selisih)}`
                                            : formatNum(pelumasTotals.selisih)}
                                    </td>
                                    <td className={xlTd} />
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </section>

            {/* Catatan */}
            <div className="overflow-x-auto">
                <table className="w-full table-fixed border-collapse border-2 border-black text-xs dark:border-white">
                    <tbody>
                        <tr>
                            <th
                                scope="row"
                                className={`${xlTh} w-52 text-left normal-case`}
                            >
                                Catatan Tambahan Pelumas
                            </th>
                            <td className="border border-black p-0 dark:border-white/60">
                                <Textarea
                                    rows={2}
                                    value={catatan}
                                    onChange={(e) => setCatatan(e.target.value)}
                                    placeholder="Tuliskan catatan teknis kondisi minyak pelumas bila ada..."
                                    className="min-h-14 w-full rounded-none border-0 bg-transparent px-2 py-1.5 text-xs shadow-none outline-none focus:bg-yellow-50 focus-visible:border-0 focus-visible:ring-0 dark:bg-transparent dark:focus:bg-yellow-950/40"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    );
}
