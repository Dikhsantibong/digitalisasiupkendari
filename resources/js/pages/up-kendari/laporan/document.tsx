import { Head } from '@inertiajs/react';
import { DocumentEditor } from '@/components/document/document-editor';
import type { DocumentEditorMode } from '@/components/document/document-editor';
import type { DocumentGrid } from '@/lib/spreadsheet';
import { dashboard } from '@/routes';
import laporan from '@/routes/up-kendari/laporan';
import document from '@/routes/up-kendari/laporan/document';

type Props = {
    filters: { semester: number; year: number };
    period_label: string;
    document_number: string;
    content: string;
    content_styles: string;
    letterhead: string;
    grid: DocumentGrid;
    format: DocumentEditorMode;
    has_saved: boolean;
    pdf_url: string;
    can_write: boolean;
};

export default function UpKendariLaporanDocument({
    filters,
    period_label,
    document_number,
    content,
    content_styles,
    letterhead,
    grid,
    format,
    has_saved,
    pdf_url,
    can_write,
}: Props) {
    return (
        <>
            <Head title="Dokumen Laporan CBM, PDM & Maturity Level" />
            <DocumentEditor
                title="Dokumen Laporan CBM, PDM & Maturity Level"
                description={`${period_label}, terisi otomatis dari Jadwal, Formulir, dan Input Project. Edit sebagai teks (seperti Word), simpan, lalu unduh PDF atau Excel.`}
                backUrl={laporan.index({ query: filters }).url}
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
                baseName={`Laporan-CBM-PDM-UP-Kendari-Semester-${filters.semester}-${filters.year}`}
                xlsxHeaderLines={[
                    { text: 'PLN NUSANTARA POWER UPDK KENDARI', bold: true },
                    {
                        text: 'LAPORAN CBM, PDM & MATURITY LEVEL',
                        bold: true,
                    },
                ]}
                saveUrl={document.store().url}
                regenerateUrl={document.regenerate().url}
                saveExtra={{ semester: filters.semester, year: filters.year }}
                allowGrid={false}
            />
        </>
    );
}

UpKendariLaporanDocument.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        {
            title: 'Laporan CBM, PDM & Maturity Level',
            href: laporan.index(),
        },
        { title: 'Dokumen', href: laporan.index() },
    ],
};
