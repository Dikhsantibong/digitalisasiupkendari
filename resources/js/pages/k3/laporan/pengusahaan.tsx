import { Head } from '@inertiajs/react';
import { DocumentEditor } from '@/components/document/document-editor';
import type { DocumentEditorMode } from '@/components/document/document-editor';
import type { ReportWorkflowState } from '@/components/document/report-workflow-panel';
import type { DocumentGrid } from '@/lib/spreadsheet';
import { dashboard } from '@/routes';
import laporan from '@/routes/k3/laporan';
import pengusahaan from '@/routes/k3/laporan/pengusahaan';

type Props = {
    /** Per UL (2026-12-04): unit_id is the UL's induk unit the document is filed on. */
    filters: {
        unit_id: number;
        service_unit_id: number | null;
        ul_name: string;
        month: number;
        year: number;
    };
    document_number: string;
    content: string;
    content_styles: string;
    letterhead: string;
    grid: DocumentGrid;
    format: DocumentEditorMode;
    has_saved: boolean;
    pdf_url: string;
    can_write: boolean;
    /** Approval: Koordinator mengajukan → Team Leader menyetujui → Manager UL mengesahkan. */
    workflow: ReportWorkflowState;
};

export default function K3LaporanPengusahaan({
    filters,
    document_number,
    content,
    content_styles,
    letterhead,
    grid,
    format,
    has_saved,
    pdf_url,
    can_write,
    workflow,
}: Props) {
    return (
        <>
            <Head title="Dokumen Laporan K3 & KAM" />
            <DocumentEditor
                title={`Laporan K3 & KAM — ${filters.ul_name}`}
                description="Laporan kinerja K3 & KAM terisi otomatis dari seluruh input & formulir K3 (Time Frame, APAR, Hydrant, Buku Tamu, Jam Kerja, P3K, Sertifikasi, dll.). Edit sebagai teks, simpan, lalu unduh PDF multi-orientasi (Portrait & Landscape). Dokumen yang sudah disimpan: tekan Muat Ulang dari Data untuk mengambil isi terbaru."
                backUrl={laporan.index().url}
                backLabel="Kembali"
                numberLabel="No. Dokumen"
                documentNumber={document_number}
                content={content}
                contentStyles={content_styles}
                letterhead={letterhead}
                grid={grid}
                format={format}
                hasSaved={has_saved}
                pdfUrl={pdf_url}
                canEdit={can_write}
                workflow={workflow}
                baseName={`Laporan-Pengusahaan-K3-${filters.unit_id}-${filters.month}-${filters.year}`}
                xlsxHeaderLines={[
                    { text: 'PT PLN NUSANTARA POWER', bold: true },
                    {
                        text: 'UNIT PELAKSANA PENGENDALIAN PEMBANGKITAN KENDARI',
                        bold: true,
                    },
                    { text: 'LAPORAN KINERJA K3 & KEAMANAN' },
                ]}
                saveUrl={pengusahaan.store().url}
                regenerateUrl={pengusahaan.regenerate().url}
                saveExtra={{
                    unit_id: filters.unit_id,
                    month: filters.month,
                    year: filters.year,
                }}
                allowGrid={false}
            />
        </>
    );
}

K3LaporanPengusahaan.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Laporan K3 Lingkungan Pembangkit', href: laporan.index() },
        { title: 'Laporan K3 & KAM', href: laporan.index() },
    ],
};
