import React from 'react';
import { Input } from '@/components/ui/input';

type Props = {
    docNumber: string;
    setDocNumber: (val: string) => void;
    docTitle: string;
    setDocTitle: (val: string) => void;
    revision: string;
    setRevision: (val: string) => void;
    revisionDate: string;
    setRevisionDate: (val: string) => void;
    hari: string;
    setHari: (val: string) => void;
    tanggalTerbilang: string;
    setTanggalTerbilang: (val: string) => void;
    bulanTerbilang: string;
    setBulanTerbilang: (val: string) => void;
    tahunTerbilang: string;
    setTahunTerbilang: (val: string) => void;
    tanggalPenuh: string;
    setTanggalPenuh: (val: string) => void;
    printPlaceDate: string;
    setPrintPlaceDate: (val: string) => void;
};

const xlTh =
    'border border-black bg-yellow-200 px-2 py-1.5 text-left text-[11px] font-bold text-black dark:border-white/60 dark:bg-yellow-800 dark:text-yellow-50';
const xlTd = 'h-8 border border-black p-0 dark:border-white/60';
const xlCell =
    'h-8 w-full rounded-none border-0 bg-transparent px-2 text-xs shadow-none outline-none focus:bg-yellow-50 focus-visible:border-0 focus-visible:ring-0 dark:bg-transparent dark:focus:bg-yellow-950/40';

export function DocumentMetadataCard({
    docNumber,
    setDocNumber,
    docTitle,
    setDocTitle,
    revision,
    setRevision,
    revisionDate,
    setRevisionDate,
    hari,
    setHari,
    tanggalTerbilang,
    setTanggalTerbilang,
    bulanTerbilang,
    setBulanTerbilang,
    tahunTerbilang,
    setTahunTerbilang,
    tanggalPenuh,
    setTanggalPenuh,
    printPlaceDate,
    setPrintPlaceDate,
}: Props) {
    return (
        <section className="flex flex-col gap-2">
            <div className="overflow-x-auto">
                <table className="w-full table-fixed border-collapse border-2 border-black text-xs dark:border-white">
                    <tbody>
                        <tr>
                            <th scope="row" className={`${xlTh} w-40`}>
                                Nomor Dokumen
                            </th>
                            <td className={xlTd}>
                                <Input
                                    value={docNumber}
                                    onChange={(e) =>
                                        setDocNumber(e.target.value)
                                    }
                                    placeholder="Contoh: 021/OPS/BA-HSD"
                                    className={`${xlCell} font-mono`}
                                />
                            </td>
                            <th scope="row" className={`${xlTh} w-40`}>
                                Judul Dokumen
                            </th>
                            <td className={xlTd}>
                                <Input
                                    value={docTitle}
                                    onChange={(e) =>
                                        setDocTitle(e.target.value)
                                    }
                                    placeholder="BERITA ACARA PEMERIKSAAN..."
                                    className={`${xlCell} font-semibold`}
                                />
                            </td>
                        </tr>
                        <tr>
                            <th scope="row" className={`${xlTh} w-40`}>
                                Tanggal
                            </th>
                            <td className={xlTd}>
                                <Input
                                    value={tanggalPenuh}
                                    onChange={(e) =>
                                        setTanggalPenuh(e.target.value)
                                    }
                                    placeholder="01 Desember 2026"
                                    className={xlCell}
                                />
                            </td>
                            <th scope="row" className={`${xlTh} w-40`}>
                                Tempat &amp; Tgl Cetak
                            </th>
                            <td className={xlTd}>
                                <Input
                                    value={printPlaceDate}
                                    onChange={(e) =>
                                        setPrintPlaceDate(e.target.value)
                                    }
                                    placeholder="Kendari, 01 Desember 2026"
                                    className={xlCell}
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <details className="text-xs">
                <summary className="cursor-pointer font-medium text-muted-foreground select-none hover:text-foreground">
                    Pengaturan Lanjutan (Revisi &amp; Narasi Tanggal Terbilang)
                </summary>
                <div className="mt-2 overflow-x-auto">
                    <table className="w-full table-fixed border-collapse border-2 border-black text-xs dark:border-white">
                        <tbody>
                            <tr>
                                <th scope="row" className={`${xlTh} w-32`}>
                                    Revisi
                                </th>
                                <td className={xlTd}>
                                    <Input
                                        value={revision}
                                        onChange={(e) =>
                                            setRevision(e.target.value)
                                        }
                                        placeholder="00"
                                        className={xlCell}
                                    />
                                </td>
                                <th scope="row" className={`${xlTh} w-32`}>
                                    Tgl Revisi
                                </th>
                                <td className={xlTd}>
                                    <Input
                                        type="date"
                                        value={revisionDate}
                                        onChange={(e) =>
                                            setRevisionDate(e.target.value)
                                        }
                                        className={xlCell}
                                    />
                                </td>
                                <th scope="row" className={`${xlTh} w-28`}>
                                    Hari
                                </th>
                                <td className={xlTd}>
                                    <Input
                                        value={hari}
                                        onChange={(e) =>
                                            setHari(e.target.value)
                                        }
                                        placeholder="Senin"
                                        className={xlCell}
                                    />
                                </td>
                            </tr>
                            <tr>
                                <th scope="row" className={`${xlTh} w-32`}>
                                    Tgl Terbilang
                                </th>
                                <td className={xlTd}>
                                    <Input
                                        value={tanggalTerbilang}
                                        onChange={(e) =>
                                            setTanggalTerbilang(e.target.value)
                                        }
                                        placeholder="satu"
                                        className={xlCell}
                                    />
                                </td>
                                <th scope="row" className={`${xlTh} w-32`}>
                                    Bulan
                                </th>
                                <td className={xlTd}>
                                    <Input
                                        value={bulanTerbilang}
                                        onChange={(e) =>
                                            setBulanTerbilang(e.target.value)
                                        }
                                        placeholder="Desember"
                                        className={xlCell}
                                    />
                                </td>
                                <th scope="row" className={`${xlTh} w-28`}>
                                    Tahun Terbilang
                                </th>
                                <td className={xlTd}>
                                    <Input
                                        value={tahunTerbilang}
                                        onChange={(e) =>
                                            setTahunTerbilang(e.target.value)
                                        }
                                        placeholder="dua ribu dua puluh enam"
                                        className={xlCell}
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </details>
        </section>
    );
}
