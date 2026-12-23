import { Head, setLayoutProps } from '@inertiajs/react';
import { DocumentEditor } from '@/components/document/document-editor';
import type { DocumentEditorMode } from '@/components/document/document-editor';
import type { ReportWorkflowState } from '@/components/document/report-workflow-panel';
import type { DocumentGrid } from '@/lib/spreadsheet';
import { dashboard } from '@/routes';
import hub from '@/routes/laporan';
import laporanRoutes from '@/routes/project-leader/laporan';

type Props = {
    laporan: { key: string; title: string };
    filters: { unit_id: number; month: number; year: number };
    document_number: string;
    content: string;
    content_styles: string;
    letterhead: string;
    grid: DocumentGrid;
    format: DocumentEditorMode;
    has_saved: boolean;
    pdf_url: string;
    can_write: boolean;
    workflow: ReportWorkflowState;
};

export default function ProjectLeaderLaporanDocument({
    laporan,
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
    // The phone shows the last breadcrumb as the title: the report's own name.
    setLayoutProps({
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Laporan', href: hub.hub({ query: filters }) },
            {
                title: laporan.title,
                href: laporanRoutes.edit(laporan.key, { query: filters }),
            },
        ],
    });

    return (
        <>
            <Head title={laporan.title} />
            <DocumentEditor
                title={laporan.title}
                description="Terisi otomatis dari Master Pegawai, absensi, dan Input Project Leader. Edit sebagai teks (seperti Word), simpan, lalu unduh PDF atau Excel."
                backUrl={hub.hub({ query: filters }).url}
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
                baseName={`${laporan.title.replace(/[^A-Za-z]+/g, '-')}-${filters.unit_id}-${filters.month}-${filters.year}`}
                xlsxHeaderLines={[
                    {
                        text: 'JASA PENDUKUNG TEKNIS UP KENDARI 11 & 6 SITE - KIT',
                        bold: true,
                    },
                    { text: laporan.title.toUpperCase(), bold: true },
                ]}
                saveUrl={laporanRoutes.store(laporan.key).url}
                regenerateUrl={laporanRoutes.regenerate(laporan.key).url}
                saveExtra={{
                    unit_id: filters.unit_id,
                    month: filters.month,
                    year: filters.year,
                }}
                workflow={workflow}
                allowGrid={false}
            />
        </>
    );
}

ProjectLeaderLaporanDocument.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Laporan', href: hub.hub() },
        { title: 'Laporan Project Leader', href: hub.hub() },
    ],
};
