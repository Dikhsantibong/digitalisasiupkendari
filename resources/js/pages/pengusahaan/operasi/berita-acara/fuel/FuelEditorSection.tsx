import { Plus, Trash2 } from 'lucide-react';
import React from 'react';
import {
    DocAddButton,
    DocCard,
    DocItemRow,
    DocNotes,
    DocRow,
} from '@/components/mobile/document-form';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { formatNum } from '../types';
import type { FisikItem, PemakaianItem } from '../types';

type Props = {
    fuelLabel?: string;
    persediaanAwal: number;
    setPersediaanAwal: (val: number) => void;
    penerimaanRange: string;
    setPenerimaanRange: (val: string) => void;
    penerimaanTotal: number;
    setPenerimaanTotal: (val: number) => void;
    jumlahStock: number;
    pemakaianList: PemakaianItem[];
    pemakaianTotal: number;
    onAddPemakaian: () => void;
    onUpdatePemakaian: (
        index: number,
        field: keyof PemakaianItem,
        val: string | number,
    ) => void;
    onRemovePemakaian: (index: number) => void;
    pengirimanTotal: number;
    setPengirimanTotal: (val: number) => void;
    administrasiTotal: number;
    fisikList: FisikItem[];
    fisikTotal: number;
    onAddFisik: () => void;
    onUpdateFisik: (
        index: number,
        field: keyof FisikItem,
        val: string | number,
    ) => void;
    onRemoveFisik: (index: number) => void;
    selisihTotal: number;
    catatan: string;
    setCatatan: (val: string) => void;
};

const xlTh =
    'border border-black bg-yellow-200 px-2 py-1.5 text-center text-[11px] font-bold text-black uppercase dark:border-white/60 dark:bg-yellow-800 dark:text-yellow-50';
const xlTd = 'h-8 border border-black p-0 dark:border-white/60';
const xlCell =
    'h-8 w-full rounded-none border-0 bg-transparent px-2 text-xs shadow-none outline-none focus:bg-yellow-50 focus-visible:border-0 focus-visible:ring-0 dark:bg-transparent dark:focus:bg-yellow-950/40';

export function FuelEditorSection({
    fuelLabel = 'BBM',
    persediaanAwal,
    setPersediaanAwal,
    penerimaanRange,
    setPenerimaanRange,
    penerimaanTotal,
    setPenerimaanTotal,
    jumlahStock,
    pemakaianList,
    pemakaianTotal,
    onAddPemakaian,
    onUpdatePemakaian,
    onRemovePemakaian,
    pengirimanTotal,
    setPengirimanTotal,
    administrasiTotal,
    fisikList,
    fisikTotal,
    onAddFisik,
    onUpdateFisik,
    onRemoveFisik,
    selisihTotal,
    catatan,
    setCatatan,
}: Props) {
    const compact = useCompactLayout();

    // Phone: the same figures as label → value rows, one card per part of the BA.
    if (compact) {
        const toNumber = (value: string) => Number(value) || 0;
        const selisihLabel =
            selisihTotal === 0
                ? 'Nihil / sesuai'
                : selisihTotal > 0
                  ? 'Lebih fisik (+)'
                  : 'Kurang fisik (−)';

        return (
            <div className="flex flex-col gap-3">
                <DocCard title={`Persediaan ${fuelLabel}`} hint="Dalam liter">
                    <DocRow
                        label="1. Persediaan awal"
                        hint="Saldo akhir bulan sebelumnya"
                        value={persediaanAwal}
                        onChange={(value) => setPersediaanAwal(toNumber(value))}
                    />
                    <div className="flex flex-col gap-1.5 py-2">
                        <DocRow
                            label={`2. Penerimaan ${fuelLabel}`}
                            value={penerimaanTotal}
                            onChange={(value) =>
                                setPenerimaanTotal(toNumber(value))
                            }
                        />
                        <Input
                            value={penerimaanRange}
                            onChange={(e) => setPenerimaanRange(e.target.value)}
                            placeholder="Keterangan, mis. Tgl 01 s/d 31 Desember 2026"
                            aria-label="Keterangan penerimaan"
                            className="h-10 text-[13px]"
                        />
                    </div>
                    <DocRow
                        label="A. Jumlah stock"
                        hint="Persediaan awal + penerimaan"
                        display={formatNum(jumlahStock)}
                        strong
                        tone="text-primary"
                    />
                </DocCard>

                <DocCard
                    title="3. Pemakaian mesin pembangkit"
                    hint="Liter per mesin"
                    action={
                        <DocAddButton label="Mesin" onClick={onAddPemakaian} />
                    }
                >
                    {pemakaianList.length === 0 ? (
                        <p className="py-3 text-center text-[12.5px] text-muted-foreground">
                            Belum ada mesin. Ketuk + Mesin.
                        </p>
                    ) : (
                        pemakaianList.map((item, idx) => (
                            <DocItemRow
                                key={idx}
                                name={item.mesin}
                                onNameChange={(value) =>
                                    onUpdatePemakaian(idx, 'mesin', value)
                                }
                                namePlaceholder="Nama mesin (mis. MAK #1)"
                                value={item.liter}
                                onValueChange={(value) =>
                                    onUpdatePemakaian(idx, 'liter', value)
                                }
                                valueLabel="Liter pemakaian"
                                onRemove={() => onRemovePemakaian(idx)}
                            />
                        ))
                    )}
                    <DocRow
                        label={`B. Jumlah pemakaian (${pemakaianList.length})`}
                        display={formatNum(pemakaianTotal)}
                        strong
                    />
                </DocCard>

                <DocCard title="Pengiriman & administrasi">
                    <DocRow
                        label="C. Pengiriman ke unit lain"
                        hint="Transfer keluar unit (jika ada)"
                        value={pengirimanTotal}
                        onChange={(value) =>
                            setPengirimanTotal(toNumber(value))
                        }
                    />
                    <DocRow
                        label="D. Persediaan administrasi"
                        hint="A − B − C"
                        display={formatNum(administrasiTotal)}
                        strong
                    />
                </DocCard>

                <DocCard
                    title="4. Pemeriksaan fisik (sounding)"
                    hint="Liter per tangki"
                    action={
                        <DocAddButton label="Tangki" onClick={onAddFisik} />
                    }
                >
                    {fisikList.length === 0 ? (
                        <p className="py-3 text-center text-[12.5px] text-muted-foreground">
                            Belum ada tangki. Ketuk + Tangki.
                        </p>
                    ) : (
                        fisikList.map((item, idx) => (
                            <DocItemRow
                                key={idx}
                                name={item.tangki}
                                onNameChange={(value) =>
                                    onUpdateFisik(idx, 'tangki', value)
                                }
                                namePlaceholder="Nama tangki (mis. Storage 1)"
                                value={item.liter}
                                onValueChange={(value) =>
                                    onUpdateFisik(idx, 'liter', value)
                                }
                                valueLabel="Liter hasil sounding"
                                onRemove={() => onRemoveFisik(idx)}
                            />
                        ))
                    )}
                    <DocRow
                        label="E. Persediaan menurut fisik"
                        display={formatNum(fisikTotal)}
                        strong
                        tone="text-primary"
                    />
                    <DocRow
                        label="F. Selisih fisik vs administrasi"
                        hint={`E − D · ${selisihLabel}`}
                        display={
                            selisihTotal > 0
                                ? `+${formatNum(selisihTotal)}`
                                : formatNum(selisihTotal)
                        }
                        strong
                        tone={
                            selisihTotal === 0
                                ? 'text-foreground'
                                : selisihTotal > 0
                                  ? 'text-emerald-700 dark:text-emerald-400'
                                  : 'text-destructive'
                        }
                    />
                </DocCard>

                <DocNotes
                    title="Catatan / alasan selisih"
                    value={catatan}
                    onChange={setCatatan}
                    placeholder="Alasan teknis selisih BBM bila ada (mis. penguapan, kalibrasi sounding)"
                />
            </div>
        );
    }

    return (
        <div className="space-y-4">
            <section className="flex flex-col gap-2">
                <div className="overflow-x-auto">
                    <table className="w-full border-collapse border-2 border-black text-xs dark:border-white">
                        <thead>
                            <tr>
                                <th className={`${xlTh} w-12`}>NO</th>
                                <th className={`${xlTh} min-w-56 text-left`}>
                                    URAIAN ({fuelLabel})
                                </th>
                                <th className={`${xlTh} min-w-52 text-left`}>
                                    KETERANGAN
                                </th>
                                <th className={`${xlTh} w-44 text-right`}>
                                    VOLUME (LITER)
                                </th>
                                <th className={`${xlTh} w-12`}>AKSI</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr className="hover:bg-yellow-50/40 dark:hover:bg-yellow-950/10">
                                <td
                                    className={`${xlTd} bg-yellow-50/60 text-center font-semibold dark:bg-yellow-950/20`}
                                >
                                    1
                                </td>
                                <td className={`${xlTd} px-2 font-medium`}>
                                    Persediaan Awal
                                </td>
                                <td
                                    className={`${xlTd} px-2 text-muted-foreground`}
                                >
                                    Saldo akhir bulan sebelumnya
                                </td>
                                <td className={xlTd}>
                                    <Input
                                        type="number"
                                        step="any"
                                        value={persediaanAwal}
                                        onChange={(e) =>
                                            setPersediaanAwal(
                                                Number(e.target.value) || 0,
                                            )
                                        }
                                        className={`${xlCell} text-right font-mono`}
                                    />
                                </td>
                                <td className={`${xlTd} text-center`}>—</td>
                            </tr>

                            <tr className="hover:bg-yellow-50/40 dark:hover:bg-yellow-950/10">
                                <td
                                    className={`${xlTd} bg-yellow-50/60 text-center font-semibold dark:bg-yellow-950/20`}
                                >
                                    2
                                </td>
                                <td className={`${xlTd} px-2 font-medium`}>
                                    Penerimaan BBM ({fuelLabel})
                                </td>
                                <td className={xlTd}>
                                    <Input
                                        value={penerimaanRange}
                                        onChange={(e) =>
                                            setPenerimaanRange(e.target.value)
                                        }
                                        placeholder="Contoh: Tgl 01 s/d 31 Desember 2026"
                                        className={xlCell}
                                    />
                                </td>
                                <td className={xlTd}>
                                    <Input
                                        type="number"
                                        step="any"
                                        value={penerimaanTotal}
                                        onChange={(e) =>
                                            setPenerimaanTotal(
                                                Number(e.target.value) || 0,
                                            )
                                        }
                                        className={`${xlCell} text-right font-mono font-semibold`}
                                    />
                                </td>
                                <td className={`${xlTd} text-center`}>—</td>
                            </tr>

                            <tr className="bg-muted/40 font-bold">
                                <td className={`${xlTd} text-center`}>A</td>
                                <td className={`${xlTd} px-2`} colSpan={2}>
                                    Jumlah Stock (Persediaan Awal + Penerimaan)
                                </td>
                                <td
                                    className={`${xlTd} px-2 text-right font-mono text-primary`}
                                >
                                    {formatNum(jumlahStock)}
                                </td>
                                <td className={xlTd} />
                            </tr>

                            <tr className="bg-yellow-50/80 dark:bg-yellow-950/20">
                                <td className={`${xlTd} text-center font-bold`}>
                                    3
                                </td>
                                <td
                                    className={`${xlTd} px-2 font-bold`}
                                    colSpan={3}
                                >
                                    Pemakaian Bahan Bakar Mesin Pembangkit
                                </td>
                                <td className={`${xlTd} px-1 text-center`}>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={onAddPemakaian}
                                        className="h-6 gap-1 px-2 text-[11px]"
                                        title="Tambah Mesin"
                                    >
                                        <Plus className="size-3" />
                                        Mesin
                                    </Button>
                                </td>
                            </tr>

                            {pemakaianList.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={5}
                                        className={`${xlTd} p-3 text-center text-muted-foreground`}
                                    >
                                        Belum ada rincian mesin. Klik tombol +
                                        Mesin di kanan untuk menambahkan.
                                    </td>
                                </tr>
                            ) : (
                                pemakaianList.map((item, idx) => (
                                    <tr
                                        key={idx}
                                        className="hover:bg-yellow-50/40 dark:hover:bg-yellow-950/10"
                                    >
                                        <td
                                            className={`${xlTd} bg-yellow-50/60 text-center font-medium dark:bg-yellow-950/20`}
                                        >
                                            3.{idx + 1}
                                        </td>
                                        <td className={xlTd}>
                                            <Input
                                                value={item.mesin}
                                                onChange={(e) =>
                                                    onUpdatePemakaian(
                                                        idx,
                                                        'mesin',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="Nama Mesin (misal: MAK #1)"
                                                className={xlCell}
                                            />
                                        </td>
                                        <td
                                            className={`${xlTd} px-2 text-muted-foreground`}
                                        >
                                            Pemakaian mesin
                                        </td>
                                        <td className={xlTd}>
                                            <Input
                                                type="number"
                                                step="any"
                                                value={item.liter}
                                                onChange={(e) =>
                                                    onUpdatePemakaian(
                                                        idx,
                                                        'liter',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="0"
                                                className={`${xlCell} text-right font-mono`}
                                            />
                                        </td>
                                        <td className={`${xlTd} text-center`}>
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                onClick={() =>
                                                    onRemovePemakaian(idx)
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

                            <tr className="bg-muted/40 font-bold">
                                <td className={`${xlTd} text-center`}>B</td>
                                <td className={`${xlTd} px-2`} colSpan={2}>
                                    Jumlah Pemakaian Mesin (3)
                                </td>
                                <td
                                    className={`${xlTd} px-2 text-right font-mono`}
                                >
                                    {formatNum(pemakaianTotal)}
                                </td>
                                <td className={xlTd} />
                            </tr>

                            <tr className="hover:bg-yellow-50/40 dark:hover:bg-yellow-950/10">
                                <td
                                    className={`${xlTd} bg-yellow-50/60 text-center font-semibold dark:bg-yellow-950/20`}
                                >
                                    C
                                </td>
                                <td className={`${xlTd} px-2 font-medium`}>
                                    Jumlah Pengiriman ke Unit Lain
                                </td>
                                <td
                                    className={`${xlTd} px-2 text-muted-foreground`}
                                >
                                    Transfer keluar unit (jika ada)
                                </td>
                                <td className={xlTd}>
                                    <Input
                                        type="number"
                                        step="any"
                                        value={pengirimanTotal}
                                        onChange={(e) =>
                                            setPengirimanTotal(
                                                Number(e.target.value) || 0,
                                            )
                                        }
                                        className={`${xlCell} text-right font-mono`}
                                    />
                                </td>
                                <td className={`${xlTd} text-center`}>—</td>
                            </tr>

                            <tr className="bg-muted/40 font-bold">
                                <td className={`${xlTd} text-center`}>D</td>
                                <td className={`${xlTd} px-2`} colSpan={2}>
                                    Persediaan Menurut Administrasi (A − B − C)
                                </td>
                                <td
                                    className={`${xlTd} px-2 text-right font-mono`}
                                >
                                    {formatNum(administrasiTotal)}
                                </td>
                                <td className={xlTd} />
                            </tr>

                            <tr className="bg-yellow-50/80 dark:bg-yellow-950/20">
                                <td className={`${xlTd} text-center font-bold`}>
                                    4
                                </td>
                                <td
                                    className={`${xlTd} px-2 font-bold`}
                                    colSpan={3}
                                >
                                    Pemeriksaan Fisik (Sounding Tangki BBM)
                                </td>
                                <td className={`${xlTd} px-1 text-center`}>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={onAddFisik}
                                        className="h-6 gap-1 px-2 text-[11px]"
                                        title="Tambah Tangki"
                                    >
                                        <Plus className="size-3" />
                                        Tangki
                                    </Button>
                                </td>
                            </tr>

                            {fisikList.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={5}
                                        className={`${xlTd} p-3 text-center text-muted-foreground`}
                                    >
                                        Belum ada data tangki sounding. Klik
                                        tombol + Tangki di kanan untuk
                                        menambahkan.
                                    </td>
                                </tr>
                            ) : (
                                fisikList.map((item, idx) => (
                                    <tr
                                        key={idx}
                                        className="hover:bg-yellow-50/40 dark:hover:bg-yellow-950/10"
                                    >
                                        <td
                                            className={`${xlTd} bg-yellow-50/60 text-center font-medium dark:bg-yellow-950/20`}
                                        >
                                            4.{idx + 1}
                                        </td>
                                        <td className={xlTd}>
                                            <Input
                                                value={item.tangki}
                                                onChange={(e) =>
                                                    onUpdateFisik(
                                                        idx,
                                                        'tangki',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="Nama Tangki (misal: Tangki Storage 1)"
                                                className={xlCell}
                                            />
                                        </td>
                                        <td
                                            className={`${xlTd} px-2 text-muted-foreground`}
                                        >
                                            Hasil sounding fisik
                                        </td>
                                        <td className={xlTd}>
                                            <Input
                                                type="number"
                                                step="any"
                                                value={item.liter}
                                                onChange={(e) =>
                                                    onUpdateFisik(
                                                        idx,
                                                        'liter',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="0"
                                                className={`${xlCell} text-right font-mono`}
                                            />
                                        </td>
                                        <td className={`${xlTd} text-center`}>
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                onClick={() =>
                                                    onRemoveFisik(idx)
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

                            <tr className="bg-muted/40 font-bold">
                                <td className={`${xlTd} text-center`}>E</td>
                                <td className={`${xlTd} px-2`} colSpan={2}>
                                    Jumlah Persediaan Menurut Fisik
                                </td>
                                <td
                                    className={`${xlTd} px-2 text-right font-mono text-primary`}
                                >
                                    {formatNum(fisikTotal)}
                                </td>
                                <td className={xlTd} />
                            </tr>

                            <tr
                                className={`font-bold ${
                                    selisihTotal === 0
                                        ? 'bg-muted/30'
                                        : selisihTotal > 0
                                          ? 'bg-emerald-500/10 text-emerald-900 dark:text-emerald-200'
                                          : 'bg-destructive/10 text-destructive'
                                }`}
                            >
                                <td className={`${xlTd} text-center`}>F</td>
                                <td className={`${xlTd} px-2`}>
                                    Selisih Fisik vs Administrasi (E − D)
                                </td>
                                <td className={`${xlTd} px-2`}>
                                    <Badge
                                        variant="outline"
                                        className="text-[10px]"
                                    >
                                        {selisihTotal === 0
                                            ? 'Nihil / Sesuai'
                                            : selisihTotal > 0
                                              ? 'Lebih Fisik (+)'
                                              : 'Kurang Fisik (-)'}
                                    </Badge>
                                </td>
                                <td
                                    className={`${xlTd} px-2 text-right font-mono`}
                                >
                                    {selisihTotal > 0
                                        ? `+${formatNum(selisihTotal)}`
                                        : formatNum(selisihTotal)}
                                </td>
                                <td className={xlTd} />
                            </tr>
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
                                Catatan / Alasan Selisih
                            </th>
                            <td className="border border-black p-0 dark:border-white/60">
                                <Textarea
                                    rows={2}
                                    value={catatan}
                                    onChange={(e) => setCatatan(e.target.value)}
                                    placeholder="Tuliskan alasan teknis selisih BBM bila ada (misal: penguapan, kalibrasi sounding tangki, dsb.)..."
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
