import { Head } from '@inertiajs/react';
import { DocumentEditor } from '@/components/document/document-editor';
import type { DocumentEditorMode } from '@/components/document/document-editor';
import type { ReportWorkflowState } from '@/components/document/report-workflow-panel';
import type { DocumentGrid } from '@/lib/spreadsheet';
import { dashboard } from '@/routes';
import laporan from '@/routes/har/laporan';
import pengusahaan from '@/routes/har/laporan/pengusahaan';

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

export default function HarLaporanPengusahaan({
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
            <Head title="Dokumen Laporan Pemeliharaan" />
            <DocumentEditor
                title={`Laporan Pemeliharaan — ${filters.ul_name}`}
                description="Laporan bulanan terisi otomatis. Edit sebagai teks (seperti Word), simpan, lalu unduh PDF atau Excel."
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
                baseName={`Laporan-Pengusahaan-${filters.unit_id}-${filters.month}-${filters.year}`}
                xlsxHeaderLines={[
                    { text: 'UNIT INDUK PEMBANGKITAN DAN PENYALURAN SULAWESI', bold: true },
                    { text: 'UNIT PELAKSANA PENGENDALIAN PEMBANGKITAN KENDARI', bold: true },
                    { text: 'SISTEM MANAJEMEN TERINTEGRASI (9001-14001-45001-SMK3-SMP)' },
                ]}
                saveUrl={pengusahaan.store().url}
                regenerateUrl={pengusahaan.regenerate().url}
                saveExtra={{ unit_id: filters.unit_id, month: filters.month, year: filters.year }}
                allowGrid={false}
            />
        </>
    );
}

HarLaporanPengusahaan.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Laporan Pemeliharaan Pembangkit', href: laporan.index() },
        { title: 'Laporan Pemeliharaan', href: laporan.index() },
    ],
};