import { ExternalLink, QrCode, Ship, Truck } from 'lucide-react';
import { StatusBadge } from '@/components/status-badge';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';

export type RekapPenerimaanRow = {
    id: number;
    no: number;
    transport_mode: 'mobil' | 'kapal';
    tanggal: string;
    unit: string;
    transportir_laut: string;
    transportir: string;
    no_polisi: string;
    no_do_bl: string;
    jam: string;
    penerima_nama: string;
    penerima_qr: string;
    penerima_verify_url: string;
    volume_liter: string;
};

export type RekapPenerimaanData = {
    document_number: string;
    revisi: string;
    tanggal_dokumen: string;
    halaman: string;
    rows: RekapPenerimaanRow[];
};

const MIN_PAPER_ROWS = 12;

/**
 * 1:1 PLN Nusantara Power IMS "FORMULIR REKAP PENERIMAAN BBM" sheet
 * (FMKD-309-4.1.3.c.d.a.003), auto-populated from Mobil & Kapal receipts.
 */
export function RekapPenerimaanBbmSheet({
    rekap,
    onSelectReceipt,
}: {
    rekap: RekapPenerimaanData;
    onSelectReceipt?: (id: number) => void;
}) {
    const compact = useCompactLayout();

    if (compact) {
        return (
            <div className="flex flex-col gap-2.5">
                {rekap.rows.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-border bg-card px-4 py-8 text-center text-xs text-muted-foreground">
                        Belum ada data penerimaan BBM pada periode ini untuk
                        direkap otomatis.
                    </div>
                ) : (
                    rekap.rows.map((row) => {
                        const isKapal = row.transport_mode === 'kapal';

                        return (
                            <div
                                key={row.id}
                                className="flex flex-col gap-2 rounded-xl border border-border bg-card p-3.5"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <div className="flex items-center gap-2 text-xs font-semibold">
                                        <span className="flex size-6 items-center justify-center rounded-md bg-primary/10 text-primary">
                                            {row.no}
                                        </span>
                                        <span>{row.unit}</span>
                                    </div>
                                    <StatusBadge
                                        tone={isKapal ? 'warning' : 'info'}
                                    >
                                        {isKapal ? (
                                            <Ship className="mr-1 size-3" />
                                        ) : (
                                            <Truck className="mr-1 size-3" />
                                        )}
                                        {isKapal ? 'Kapal' : 'Mobil'}
                                    </StatusBadge>
                                </div>

                                <dl className="grid grid-cols-2 gap-x-3 gap-y-1.5 text-xs">
                                    <div>
                                        <dt className="text-[11px] text-muted-foreground">
                                            Tanggal
                                        </dt>
                                        <dd className="font-medium">
                                            {row.tanggal || '—'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-[11px] text-muted-foreground">
                                            {isKapal
                                                ? 'Transportir Laut'
                                                : 'Transportir'}
                                        </dt>
                                        <dd className="font-medium">
                                            {(isKapal
                                                ? row.transportir_laut
                                                : row.transportir) || '—'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-[11px] text-muted-foreground">
                                            No. Polisi
                                        </dt>
                                        <dd className="font-medium">
                                            {row.no_polisi || '—'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-[11px] text-muted-foreground">
                                            No DO/BL
                                        </dt>
                                        <dd className="font-medium">
                                            {row.no_do_bl || '—'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-[11px] text-muted-foreground">
                                            Jam
                                        </dt>
                                        <dd className="font-medium">
                                            {row.jam || '—'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-[11px] text-muted-foreground">
                                            Volume (Liter)
                                        </dt>
                                        <dd className="font-semibold">
                                            {row.volume_liter || '—'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-[11px] text-muted-foreground">
                                            Penerima
                                        </dt>
                                        <dd className="font-medium">
                                            {row.penerima_nama || '—'}
                                        </dd>
                                    </div>
                                </dl>

                                <div className="flex items-center justify-between border-t border-border pt-2">
                                    <a
                                        href={row.penerima_verify_url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="inline-flex items-center gap-1.5 text-[11px] font-medium text-primary"
                                    >
                                        <QrCode className="size-3.5" />
                                        TTD Barcode Penerima
                                        <ExternalLink className="size-3" />
                                    </a>
                                    {onSelectReceipt && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                onSelectReceipt(row.id)
                                            }
                                            className="text-xs font-medium text-primary hover:underline"
                                        >
                                            Buka Formulir
                                        </button>
                                    )}
                                </div>
                            </div>
                        );
                    })
                )}
            </div>
        );
    }

    const totalRows = Math.max(MIN_PAPER_ROWS, rekap.rows.length);

    return (
        <div className="overflow-x-auto rounded-md border border-border bg-white p-4">
            <div className="mx-auto min-w-[960px] bg-white text-black">
                {/* KOP DOKUMEN IMS */}
                <table className="mb-3 w-full border-collapse border-2 border-black">
                    <tbody>
                        <tr>
                            <td
                                rowSpan={3}
                                className="w-[19%] border border-black p-2 text-center align-middle"
                            >
                                <img
                                    src="/logo/sidebar-logo.png"
                                    alt="PLN Nusantara Power"
                                    className="mx-auto h-11 w-auto object-contain"
                                />
                            </td>
                            <td className="w-[57%] border border-black px-3 py-1 text-center text-sm font-bold tracking-wide">
                                PT PLN NUSANTARA POWER
                            </td>
                            <td
                                rowSpan={3}
                                className="w-[24%] border border-black p-0 align-middle"
                            >
                                <table className="w-full border-collapse text-[11px]">
                                    <tbody>
                                        <tr className="border-b border-black">
                                            <td className="w-24 px-2 py-0.5 font-medium">
                                                No. Dokum
                                            </td>
                                            <td className="px-2 py-0.5 font-medium">
                                                : {rekap.document_number}
                                            </td>
                                        </tr>
                                        <tr className="border-b border-black">
                                            <td className="px-2 py-0.5 font-medium">
                                                Revisi
                                            </td>
                                            <td className="px-2 py-0.5">
                                                : {rekap.revisi}
                                            </td>
                                        </tr>
                                        <tr className="border-b border-black">
                                            <td className="px-2 py-0.5 font-medium">
                                                Tanggal
                                            </td>
                                            <td className="px-2 py-0.5">
                                                : {rekap.tanggal_dokumen}
                                            </td>
                                        </tr>
                                        <tr>
                                            <td className="px-2 py-0.5 font-medium">
                                                Halaman
                                            </td>
                                            <td className="px-2 py-0.5">
                                                : {rekap.halaman}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </td>
                        </tr>
                        <tr>
                            <td className="border border-black px-3 py-1 text-center text-sm font-bold tracking-wide">
                                INTEGRATED MANAGEMENT SYSTEM
                            </td>
                        </tr>
                        <tr>
                            <td className="border border-black px-3 py-2 text-center text-sm font-bold tracking-wide uppercase">
                                FORMULIR REKAP PENERIMAAN BBM
                            </td>
                        </tr>
                    </tbody>
                </table>

                {/* TABEL REKAP PENERIMAAN BBM */}
                <table className="w-full table-fixed border-collapse border-2 border-black text-xs text-black">
                    <colgroup>
                        <col className="w-10" />
                        <col className="w-36" />
                        <col className="w-36" />
                        <col className="w-36" />
                        <col className="w-28" />
                        <col className="w-32" />
                        <col className="w-24" />
                        <col className="w-36" />
                        <col className="w-16" />
                        <col className="w-36" />
                    </colgroup>
                    <thead>
                        <tr className="bg-neutral-100 text-[11px] font-bold uppercase">
                            <th
                                rowSpan={2}
                                className="border border-black px-1.5 py-2 text-center"
                            >
                                NO
                            </th>
                            <th
                                rowSpan={2}
                                className="border border-black px-2 py-2 text-center"
                            >
                                UNIT
                            </th>
                            <th
                                rowSpan={2}
                                className="border border-black px-1.5 py-2 text-center"
                            >
                                TRANSPORTIR LAUT
                            </th>
                            <th
                                rowSpan={2}
                                className="border border-black px-1.5 py-2 text-center"
                            >
                                TRANSPORTIR
                            </th>
                            <th
                                rowSpan={2}
                                className="border border-black px-1.5 py-2 text-center"
                            >
                                NO. POLISI
                            </th>
                            <th
                                rowSpan={2}
                                className="border border-black px-1.5 py-2 text-center"
                            >
                                NO DO/BL
                            </th>
                            <th
                                rowSpan={2}
                                className="border border-black px-1.5 py-2 text-center"
                            >
                                JAM
                            </th>
                            <th
                                colSpan={2}
                                className="border border-black px-1.5 py-1 text-center"
                            >
                                PENERIMA
                            </th>
                            <th
                                rowSpan={2}
                                className="border border-black px-1.5 py-2 text-center"
                            >
                                KETERANGAN VOLUME (LITER)
                            </th>
                        </tr>
                        <tr className="bg-neutral-100 text-[10px] font-bold uppercase">
                            <th className="border border-black px-1.5 py-1 text-center">
                                NAMA
                            </th>
                            <th className="border border-black px-1.5 py-1 text-center">
                                TTD
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {Array.from({ length: totalRows }).map((_, index) => {
                            const row = rekap.rows[index];
                            const clickable = Boolean(row && onSelectReceipt);

                            return (
                                <tr
                                    key={row ? row.id : `empty-${index}`}
                                    onClick={() =>
                                        row &&
                                        onSelectReceipt &&
                                        onSelectReceipt(row.id)
                                    }
                                    className={cn(
                                        'h-10',
                                        clickable &&
                                            'cursor-pointer transition-colors hover:bg-yellow-50',
                                    )}
                                >
                                    <td className="border border-black px-1.5 py-1 text-center font-medium">
                                        {index + 1}
                                    </td>
                                    <td className="border border-black px-2 py-1 text-xs">
                                        {row?.unit ?? ''}
                                    </td>
                                    <td className="border border-black px-2 py-1 text-xs">
                                        {row?.transportir_laut ?? ''}
                                    </td>
                                    <td className="border border-black px-2 py-1 text-xs">
                                        {row?.transportir ?? ''}
                                    </td>
                                    <td className="border border-black px-2 py-1 text-center text-xs">
                                        {row?.no_polisi ?? ''}
                                    </td>
                                    <td className="border border-black px-2 py-1 text-center text-xs">
                                        {row?.no_do_bl ?? ''}
                                    </td>
                                    <td className="border border-black px-2 py-1 text-center text-xs">
                                        {row?.jam ?? ''}
                                    </td>
                                    <td className="border border-black px-2 py-1 text-xs">
                                        {row?.penerima_nama ?? ''}
                                    </td>
                                    <td
                                        className="border border-black p-1 text-center"
                                        onClick={(e) => e.stopPropagation()}
                                    >
                                        {row?.penerima_qr ? (
                                            <a
                                                href={row.penerima_verify_url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                title="Verifikasi TTD Barcode"
                                                className="inline-flex items-center justify-center"
                                            >
                                                <img
                                                    src={row.penerima_qr}
                                                    alt="TTD Barcode"
                                                    className="size-8 border border-neutral-300 bg-white"
                                                />
                                            </a>
                                        ) : null}
                                    </td>
                                    <td className="border border-black px-2 py-1 text-center text-xs font-medium">
                                        {row?.volume_liter ?? ''}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
