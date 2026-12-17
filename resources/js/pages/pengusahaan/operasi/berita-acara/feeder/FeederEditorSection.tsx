import { ImagePlus, Loader2, Plus, Trash2, Upload } from 'lucide-react';
import React from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatNum } from '../types';
import type { AttachmentItem, FeederRow, FeederTotals } from '../types';

type Props = {
    feederRows: FeederRow[];
    feederTotals: FeederTotals;
    onAddFeederRow: () => void;
    onUpdateFeederName: (index: number, val: string) => void;
    onUpdateFeederReading: (
        index: number,
        direction: 'export' | 'import',
        field: 'awal' | 'akhir' | 'f_kali',
        val: number,
    ) => void;
    onUpdateFeederKeterangan: (index: number, val: string) => void;
    onRemoveFeederRow: (index: number) => void;
    catatan: string;
    setCatatan: (val: string) => void;

    // Attachments
    attachments: AttachmentItem[];
    isUploading: boolean;
    uploadError: string | null;
    onUploadImages: (e: React.ChangeEvent<HTMLInputElement>) => void;
    onUpdateAttachmentCaption: (index: number, caption: string) => void;
    onRemoveAttachment: (index: number) => void;
};

const xlTh =
    'border border-black bg-yellow-200 px-1.5 py-1.5 text-center text-[11px] font-bold text-black uppercase dark:border-white/60 dark:bg-yellow-800 dark:text-yellow-50';
const xlTd = 'h-8 border border-black p-0 dark:border-white/60';
const xlCell =
    'h-8 w-full rounded-none border-0 bg-transparent px-1.5 text-xs shadow-none outline-none focus:bg-yellow-50 focus-visible:border-0 focus-visible:ring-0 dark:bg-transparent dark:focus:bg-yellow-950/40';

export function FeederEditorSection({
    feederRows,
    feederTotals,
    onAddFeederRow,
    onUpdateFeederName,
    onUpdateFeederReading,
    onUpdateFeederKeterangan,
    onRemoveFeederRow,
    catatan,
    setCatatan,

    attachments,
    isUploading,
    uploadError,
    onUploadImages,
    onUpdateAttachmentCaption,
    onRemoveAttachment,
}: Props) {
    return (
        <div className="space-y-4">
            {/* Section 1: Feeder Data Table */}
            <section className="flex flex-col gap-2">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 className="text-sm font-semibold text-foreground">
                            Tabel Pemeriksaan kWh Meter Feeder
                        </h2>
                        <p className="text-xs text-muted-foreground">
                            Pemeriksaan stand awal, stand akhir, faktor kali,
                            dan energi tersalur (Export &amp; Import) per
                            outgoing feeder.
                        </p>
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={onAddFeederRow}
                        className="h-8 gap-1.5 text-xs"
                    >
                        <Plus className="size-3.5" />
                        Tambah Feeder
                    </Button>
                </div>

                <div className="overflow-x-auto">
                    <table className="w-full border-collapse border-2 border-black text-xs dark:border-white">
                        <thead>
                            <tr>
                                <th rowSpan={2} className={`${xlTh} w-10`}>
                                    NO
                                </th>
                                <th
                                    rowSpan={2}
                                    className={`${xlTh} min-w-36 text-left`}
                                >
                                    KWH FEEDER
                                </th>
                                <th colSpan={5} className={xlTh}>
                                    TERSALUR KWH
                                </th>
                                <th
                                    rowSpan={2}
                                    className={`${xlTh} min-w-44 text-left`}
                                >
                                    KETERANGAN
                                </th>
                                <th rowSpan={2} className={`${xlTh} w-12`}>
                                    AKSI
                                </th>
                            </tr>
                            <tr>
                                <th className={`${xlTh} w-16`}>TIPE</th>
                                <th className={`${xlTh} min-w-24 text-right`}>
                                    AWAL
                                </th>
                                <th className={`${xlTh} min-w-24 text-right`}>
                                    AKHIR
                                </th>
                                <th className={`${xlTh} min-w-20 text-right`}>
                                    F. KALI
                                </th>
                                <th className={`${xlTh} min-w-24 text-right`}>
                                    HASIL
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {feederRows.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={9}
                                        className={`${xlTd} p-6 text-center text-muted-foreground`}
                                    >
                                        Belum ada feeder yang terdaftar pada
                                        unit ini. Klik &ldquo;Tambah
                                        Feeder&rdquo; untuk menambahkan feeder.
                                    </td>
                                </tr>
                            ) : (
                                feederRows.map((row, idx) => (
                                    <React.Fragment key={idx}>
                                        {/* Row 1: Export */}
                                        <tr className="hover:bg-yellow-50/40 dark:hover:bg-yellow-950/10">
                                            <td
                                                rowSpan={2}
                                                className={`${xlTd} bg-yellow-50/60 text-center align-middle font-medium dark:bg-yellow-950/20`}
                                            >
                                                {idx + 1}
                                            </td>
                                            <td
                                                rowSpan={2}
                                                className={`${xlTd} align-middle`}
                                            >
                                                <Input
                                                    value={row.feeder_name}
                                                    onChange={(e) =>
                                                        onUpdateFeederName(
                                                            idx,
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="Nama Feeder"
                                                    className={`${xlCell} font-semibold`}
                                                />
                                            </td>
                                            <td
                                                className={`${xlTd} px-1.5 text-center`}
                                            >
                                                <Badge
                                                    variant="outline"
                                                    className="border-primary/30 bg-primary/5 text-[10px] text-primary"
                                                >
                                                    Export
                                                </Badge>
                                            </td>
                                            <td className={xlTd}>
                                                <Input
                                                    type="number"
                                                    step="any"
                                                    value={row.export.awal}
                                                    onChange={(e) =>
                                                        onUpdateFeederReading(
                                                            idx,
                                                            'export',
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
                                                    value={row.export.akhir}
                                                    onChange={(e) =>
                                                        onUpdateFeederReading(
                                                            idx,
                                                            'export',
                                                            'akhir',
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
                                                    value={row.export.f_kali}
                                                    onChange={(e) =>
                                                        onUpdateFeederReading(
                                                            idx,
                                                            'export',
                                                            'f_kali',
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
                                                {row.export.hasil > 0
                                                    ? formatNum(
                                                          row.export.hasil,
                                                      )
                                                    : '-'}
                                            </td>
                                            <td
                                                rowSpan={2}
                                                className={`${xlTd} align-middle`}
                                            >
                                                <Input
                                                    value={row.keterangan || ''}
                                                    onChange={(e) =>
                                                        onUpdateFeederKeterangan(
                                                            idx,
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="Keterangan status / beban feeder..."
                                                    className={xlCell}
                                                />
                                            </td>
                                            <td
                                                rowSpan={2}
                                                className={`${xlTd} text-center align-middle`}
                                            >
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        onRemoveFeederRow(idx)
                                                    }
                                                    className="size-7 rounded-none text-muted-foreground hover:text-destructive"
                                                    title="Hapus feeder ini"
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </Button>
                                            </td>
                                        </tr>
                                        {/* Row 2: Import */}
                                        <tr className="hover:bg-yellow-50/40 dark:hover:bg-yellow-950/10">
                                            <td
                                                className={`${xlTd} px-1.5 text-center`}
                                            >
                                                <Badge
                                                    variant="outline"
                                                    className="border-border bg-muted text-[10px] text-muted-foreground"
                                                >
                                                    Import
                                                </Badge>
                                            </td>
                                            <td className={xlTd}>
                                                <Input
                                                    type="number"
                                                    step="any"
                                                    value={row.import.awal}
                                                    onChange={(e) =>
                                                        onUpdateFeederReading(
                                                            idx,
                                                            'import',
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
                                                    value={row.import.akhir}
                                                    onChange={(e) =>
                                                        onUpdateFeederReading(
                                                            idx,
                                                            'import',
                                                            'akhir',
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
                                                    value={row.import.f_kali}
                                                    onChange={(e) =>
                                                        onUpdateFeederReading(
                                                            idx,
                                                            'import',
                                                            'f_kali',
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
                                                {row.import.hasil > 0
                                                    ? formatNum(
                                                          row.import.hasil,
                                                      )
                                                    : '-'}
                                            </td>
                                        </tr>
                                    </React.Fragment>
                                ))
                            )}

                            {/* Summary Rows */}
                            {feederRows.length > 0 && (
                                <>
                                    <tr className="bg-muted/40 font-semibold text-foreground">
                                        <td
                                            colSpan={6}
                                            className={`${xlTd} text-center font-bold tracking-wide`}
                                        >
                                            JUMLAH EXPORT
                                        </td>
                                        <td
                                            className={`${xlTd} px-2 text-right font-mono font-bold`}
                                        >
                                            {feederTotals.jumlah_export > 0
                                                ? formatNum(
                                                      feederTotals.jumlah_export,
                                                  )
                                                : '-'}
                                        </td>
                                        <td colSpan={2} className={xlTd} />
                                    </tr>
                                    <tr className="bg-muted/40 font-semibold text-foreground">
                                        <td
                                            colSpan={6}
                                            className={`${xlTd} text-center font-bold tracking-wide`}
                                        >
                                            JUMLAH IMPORT
                                        </td>
                                        <td
                                            className={`${xlTd} px-2 text-right font-mono font-bold`}
                                        >
                                            {feederTotals.jumlah_import > 0
                                                ? formatNum(
                                                      feederTotals.jumlah_import,
                                                  )
                                                : '-'}
                                        </td>
                                        <td colSpan={2} className={xlTd} />
                                    </tr>
                                    <tr className="bg-primary/10 font-bold text-primary">
                                        <td
                                            colSpan={6}
                                            className={`${xlTd} text-center tracking-wide`}
                                        >
                                            TOTAL UNIT PLTD
                                        </td>
                                        <td
                                            className={`${xlTd} px-2 text-right font-mono text-sm font-bold`}
                                        >
                                            {formatNum(feederTotals.total_unit)}
                                        </td>
                                        <td colSpan={2} className={xlTd} />
                                    </tr>
                                </>
                            )}
                        </tbody>
                    </table>
                </div>
            </section>

            {/* Section 2: Catatan Feeder */}
            <div className="overflow-x-auto">
                <table className="w-full table-fixed border-collapse border-2 border-black text-xs dark:border-white">
                    <tbody>
                        <tr>
                            <th
                                scope="row"
                                className={`${xlTh} w-52 text-left normal-case`}
                            >
                                Catatan Tambahan Feeder
                            </th>
                            <td className="border border-black p-0 dark:border-white/60">
                                <Textarea
                                    rows={2}
                                    value={catatan}
                                    onChange={(e) => setCatatan(e.target.value)}
                                    placeholder="Tuliskan catatan teknis kWh meter feeder bila ada (misal: pengalihan beban ke GI, penggantian CT/PT meter, dsb.)..."
                                    className="min-h-14 w-full rounded-none border-0 bg-transparent px-2 py-1.5 text-xs shadow-none outline-none focus:bg-yellow-50 focus-visible:border-0 focus-visible:ring-0 dark:bg-transparent dark:focus:bg-yellow-950/40"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {/* Section 3: Lampiran Gambar / Dokumentasi Foto Feeder */}
            <div className="space-y-3 rounded-md border border-border bg-card p-3.5">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border pb-2">
                    <div>
                        <h4 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                            <ImagePlus className="size-4 text-primary" />
                            Lampiran Foto Dokumentasi (kWh Meter Feeder)
                        </h4>
                        <p className="text-xs text-muted-foreground">
                            Unggah foto dokumentasi fisik kWh meter feeder
                            sebagai bukti eviden berita acara.
                        </p>
                    </div>
                    <label className="cursor-pointer">
                        <input
                            type="file"
                            multiple
                            accept="image/png,image/jpeg,image/webp"
                            className="hidden"
                            onChange={onUploadImages}
                            disabled={isUploading}
                        />
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            className="pointer-events-none h-8 cursor-pointer gap-1.5 text-xs"
                            disabled={isUploading}
                        >
                            {isUploading ? (
                                <Loader2 className="size-3.5 animate-spin" />
                            ) : (
                                <Upload className="size-3.5" />
                            )}
                            {isUploading ? 'Mengunggah...' : 'Unggah Foto'}
                        </Button>
                    </label>
                </div>

                {uploadError && (
                    <div className="rounded-md border border-destructive/20 bg-destructive/10 p-2.5 text-xs text-destructive">
                        {uploadError}
                    </div>
                )}

                {attachments.length === 0 ? (
                    <div className="rounded-md border border-dashed border-border p-4 text-center text-xs text-muted-foreground">
                        Belum ada foto dokumentasi yang diunggah. Klik
                        &ldquo;Unggah Foto&rdquo; di atas untuk melampirkan
                        eviden kWh meter feeder.
                    </div>
                ) : (
                    <div className="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
                        {attachments.map((item, idx) => (
                            <div
                                key={item.id || idx}
                                className="group relative space-y-2 rounded-md border border-border bg-muted/10 p-2"
                            >
                                <div className="relative aspect-4/3 w-full overflow-hidden rounded bg-muted">
                                    <img
                                        src={item.url}
                                        alt={item.caption || 'Lampiran'}
                                        className="h-full w-full object-cover"
                                    />
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="destructive"
                                        onClick={() => onRemoveAttachment(idx)}
                                        className="absolute top-1.5 right-1.5 size-7 opacity-90 shadow-xs hover:opacity-100"
                                        title="Hapus foto ini"
                                    >
                                        <Trash2 className="size-3.5" />
                                    </Button>
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-[10px] text-muted-foreground">
                                        Keterangan Foto
                                    </Label>
                                    <Input
                                        value={item.caption}
                                        onChange={(e) =>
                                            onUpdateAttachmentCaption(
                                                idx,
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Contoh: kWh Meter Feeder KONDA"
                                        className="h-7 text-xs"
                                    />
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
}
