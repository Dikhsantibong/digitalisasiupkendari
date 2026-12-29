import { Head, router } from '@inertiajs/react';
import { Building2, FilePenLine } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { LaporanExportButtons } from '@/components/laporan/laporan-export-buttons';
import { ReportAttachmentsButton } from '@/components/laporan/report-attachments-button';
import { ResumeCard } from '@/components/laporan/resume-card';
import {
    ProjectUnitSelect,
    UlPeriodFilterBar,
    ulReportQuery,
    unitReportQuery,
} from '@/components/laporan/ul-laporan-filters';
import type { UlLaporanFilters } from '@/components/laporan/ul-laporan-filters';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/hooks/use-permissions';
import { dashboard } from '@/routes';
import laporan from '@/routes/operasi/laporan';
import document from '@/routes/operasi/laporan/document';
import pengusahaan from '@/routes/operasi/laporan/pengusahaan';
import type { IdName } from '@/types';

type ReportDef = {
    code: string;
    title: string;
    description: string;
    requires_engine: boolean;
};

type Filters = UlLaporanFilters;

type Props = {
    filters: Filters;
    reports: ReportDef[];
    options: {
        uls: IdName[];
        units: IdName[];
        machines?: IdName[];
        years: number[];
    };
};

export default function LaporanIndex({ filters, reports, options }: Props) {
    const { can } = usePermissions();
    const visit = (patch: Partial<Filters>) => {
        router.get(
            laporan.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    // Laporan Project: per unit. Laporan Operasi: per UL (every unit combined).
    const reportQuery = () => unitReportQuery(filters);
    const bidangQuery = () => ulReportQuery(filters);

    const openDocument = (report: ReportDef) => {
        router.get(document.edit(report.code, { query: reportQuery() }).url);
    };

    return (
        <>
            <Head title="Laporan Operasi Pembangkit" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Laporan Operasi Pembangkit"
                    description="Pilih UL dan periode, lalu satu klik untuk melihat & mencetak."
                />

                <UlPeriodFilterBar
                    filters={filters}
                    uls={options.uls}
                    units={options.units}
                    years={options.years}
                    onChange={visit}
                />

                {reports.length === 0 ? (
                    <EmptyState
                        title="Belum ada laporan"
                        description="Belum ada laporan terdaftar."
                    />
                ) : (
                    <div className="flex flex-col gap-4">
                        <div className="grid gap-4 md:grid-cols-2">
                            {can('operasi.laporan.view') &&
                                reports.map((report) => (
                                    <div
                                        key={report.code}
                                        className="flex flex-col justify-between gap-4 rounded-md border border-border border-l-4 border-l-primary bg-card p-5 shadow-xs"
                                    >
                                        <div>
                                            <h2 className="text-base font-semibold text-foreground">
                                                {report.title}
                                            </h2>
                                            <p className="mt-1.5 text-[13px] leading-relaxed text-muted-foreground">
                                                {report.description}
                                            </p>
                                            <div className="mt-3">
                                                <ProjectUnitSelect
                                                    filters={filters}
                                                    uls={options.uls}
                                                    units={options.units}
                                                    onChange={visit}
                                                />
                                            </div>
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                onClick={() =>
                                                    openDocument(report)
                                                }
                                                className="max-w-full max-sm:h-auto max-sm:py-2 max-sm:text-left max-sm:whitespace-normal"
                                            >
                                                <FilePenLine className="size-4" />
                                                Buka Dokumen Laporan Project (Lihat,
                                                Edit &amp; Cetak)
                                            </Button>
                                            <LaporanExportButtons
                                                editUrl={document.edit(report.code, { query: reportQuery() }).url}
                                                component="operasi/laporan/document"
                                                pdfUrl={document.pdf(report.code, { query: reportQuery() }).url}
                                                baseName={`Laporan-${report.code}-${filters.unit_id}-${filters.month}-${filters.year}`}
                                            />
                                            <ReportAttachmentsButton
                                                module="operasi"
                                                target={reportQuery()}
                                                reportTitle={report.title}
                                            />
                                        </div>
                                    </div>
                                ))}

                            {/* Laporan Operasi (Akses 2 — data dari input Operasi) */}
                            {can([
                                'operasi.pengusahaan.view',
                                'operasi.pengusahaan.submit',
                            ]) && (
                                <div className="flex flex-col justify-between gap-4 rounded-md border border-border border-l-4 border-l-primary bg-card p-5 shadow-xs">
                                    <div>
                                        <h2 className="text-base font-semibold text-foreground">
                                            Laporan Operasi
                                        </h2>
                                        <p className="mt-1.5 text-[13px] leading-relaxed text-muted-foreground">
                                            Ringkasan kinerja, produksi &amp;
                                            pemakaian sendiri, BBM &amp;
                                            pelumas, feeder, pasokan cadangan,
                                            star-stop, resource pembangkit dan
                                            status berita acara — terisi
                                            otomatis dari input Operasi seluruh
                                            unit dalam UL (gabungan Portrait
                                            &amp; Landscape).
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            onClick={() =>
                                                router.get(
                                                    pengusahaan.edit({
                                                        query: bidangQuery(),
                                                    }).url,
                                                )
                                            }
                                            className="max-w-full max-sm:h-auto max-sm:py-2 max-sm:text-left max-sm:whitespace-normal"
                                        >
                                            <Building2 className="size-4" />
                                            Buka Dokumen Laporan Operasi (Lihat,
                                            Edit &amp; Cetak)
                                        </Button>
                                        <LaporanExportButtons
                                            editUrl={pengusahaan.edit({ query: bidangQuery() }).url}
                                            component="operasi/laporan/pengusahaan"
                                            pdfUrl={pengusahaan.pdf({ query: bidangQuery() }).url}
                                            baseName={`Laporan-Operasi-UL-${filters.service_unit_id ?? filters.unit_id}-${filters.month}-${filters.year}`}
                                        />
                                        <ReportAttachmentsButton
                                            module="operasi-pengusahaan"
                                            target={bidangQuery()}
                                            reportTitle="Laporan Operasi"
                                        />
                                    </div>
                                </div>
                            )}
                        </div>

                        <ResumeCard
                            module="operasi"
                            filters={unitReportQuery(filters)}
                        />
                    </div>
                )}
            </div>
        </>
    );
}

LaporanIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Laporan Operasi Pembangkit', href: laporan.index() },
    ],
};
