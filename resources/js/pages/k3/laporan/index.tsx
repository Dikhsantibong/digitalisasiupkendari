import { Head, router } from '@inertiajs/react';
import { Building2, ChevronRight, FilePen } from 'lucide-react';
import {
    K3MobileFilterCard,
    K3MobileHeader,
} from '@/components/k3/mobile-page-shell';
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
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { usePermissions } from '@/hooks/use-permissions';
import { dashboard } from '@/routes';
import laporan from '@/routes/k3/laporan';
import document from '@/routes/k3/laporan/document';
import pengusahaan from '@/routes/k3/laporan/pengusahaan';
import type { IdName } from '@/types';

type Props = {
    filters: UlLaporanFilters;
    options: { uls: IdName[]; units: IdName[]; years: number[] };
};

export default function K3LaporanIndex({ filters, options }: Props) {
    const compact = useCompactLayout();
    const { can } = usePermissions();
    const visit = (patch: Partial<Props['filters']>) => {
        router.get(
            laporan.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    // Laporan Project: per unit. Laporan per bidang: per UL (every unit combined).
    const query = { query: unitReportQuery(filters) };
    const bidangQuery = { query: ulReportQuery(filters) };

    if (compact) {
        return (
            <>
                <Head title="Laporan K3 Lingkungan Pembangkit" />
                <div className="flex flex-1 flex-col gap-3 p-3">
                    <K3MobileHeader title="Laporan K3 Lingkungan Pembangkit" />

                    <K3MobileFilterCard
                        unitId={filters.service_unit_id ?? filters.unit_id}
                        units={
                            options.uls.length > 0 ? options.uls : options.units
                        }
                        unitLabel={
                            options.uls.length > 0
                                ? 'Unit Layanan (UL)'
                                : 'Unit'
                        }
                        onUnitChange={(v) =>
                            visit(
                                options.uls.length > 0
                                    ? { service_unit_id: v }
                                    : { unit_id: v },
                            )
                        }
                        month={filters.month}
                        onMonthChange={(v) => visit({ month: v })}
                        year={filters.year}
                        years={options.years}
                        onYearChange={(v) => visit({ year: v })}
                    />

                    <div className="flex flex-col gap-2">
                        {can('k3.laporan.view') && (
                            <div className="flex items-center gap-2 rounded-xl border border-border bg-card p-3">
                                <button
                                    type="button"
                                    onClick={() =>
                                        router.get(document.edit(query).url)
                                    }
                                    className="flex min-w-0 flex-1 items-center gap-3 text-left transition active:scale-[0.99]"
                                >
                                    <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                        <FilePen className="size-5" />
                                    </div>
                                    <span className="min-w-0 flex-1 text-[13.5px] font-semibold text-foreground">
                                        Laporan Project K3 Lingkungan
                                    </span>
                                    <ChevronRight className="size-4 shrink-0 text-muted-foreground" />
                                </button>
                                <ReportAttachmentsButton
                                    module="k3"
                                    target={unitReportQuery(filters)}
                                    reportTitle="Laporan Project K3 Lingkungan"
                                    size="sm"
                                />
                            </div>
                        )}
                        {can([
                            'k3.pengusahaan.view',
                            'k3.pengusahaan.submit',
                        ]) && (
                            <div className="flex items-center gap-2 rounded-xl border border-border bg-card p-3">
                                <button
                                    type="button"
                                    onClick={() =>
                                        router.get(
                                            pengusahaan.edit(bidangQuery).url,
                                        )
                                    }
                                    className="flex min-w-0 flex-1 items-center gap-3 text-left transition active:scale-[0.99]"
                                >
                                    <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                        <Building2 className="size-5" />
                                    </div>
                                    <span className="min-w-0 flex-1 text-[13.5px] font-semibold text-foreground">
                                        Laporan K3 &amp; KAM
                                    </span>
                                    <ChevronRight className="size-4 shrink-0 text-muted-foreground" />
                                </button>
                                <ReportAttachmentsButton
                                    module="k3-pengusahaan"
                                    target={ulReportQuery(filters)}
                                    reportTitle="Laporan K3 & KAM"
                                    size="sm"
                                />
                            </div>
                        )}
                    </div>

                    <ResumeCard
                        module="k3"
                        filters={unitReportQuery(filters)}
                    />
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Laporan K3 Lingkungan Pembangkit" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Laporan K3 Lingkungan Pembangkit"
                    description="Pilih UL & periode, lalu lihat & cetak laporan K3 lingkungan pembangkit, atau buka dokumen untuk diedit."
                />

                <UlPeriodFilterBar
                    filters={filters}
                    uls={options.uls}
                    units={options.units}
                    years={options.years}
                    onChange={visit}
                />

                <div className="flex flex-col gap-4">
                    <div className="grid gap-4 md:grid-cols-2">
                        {can('k3.laporan.view') && (
                            <div className="flex flex-col justify-between gap-4 rounded-md border border-l-4 border-border border-l-primary bg-card p-5 shadow-xs">
                                <div>
                                    <h2 className="text-base font-semibold text-foreground">
                                        Laporan Project K3 Lingkungan
                                    </h2>
                                    <p className="mt-1.5 text-[13px] leading-relaxed text-muted-foreground">
                                        Tersusun sesuai daftar isi (I–VII) dan
                                        terisi otomatis dari input K3 — poin
                                        yang belum ada datanya ditandai garis
                                        merah. PDF menggabungkan halaman
                                        Portrait (formulir) &amp; Landscape
                                        (tabel) dengan nomor halaman daftar isi
                                        otomatis.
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
                                            router.get(document.edit(query).url)
                                        }
                                    >
                                        <FilePen className="size-4" />
                                        Buka Dokumen (Lihat, Edit &amp; Cetak)
                                    </Button>
                                    <LaporanExportButtons
                                        editUrl={document.edit(query).url}
                                        component="k3/laporan/document"
                                        pdfUrl={document.pdf(query).url}
                                        baseName={`Laporan-K3-${filters.unit_id}-${filters.month}-${filters.year}`}
                                    />
                                    <ReportAttachmentsButton
                                        module="k3"
                                        target={unitReportQuery(filters)}
                                        reportTitle="Laporan Project K3 Lingkungan"
                                    />
                                </div>
                            </div>
                        )}

                        {can([
                            'k3.pengusahaan.view',
                            'k3.pengusahaan.submit',
                        ]) && (
                            <div className="flex flex-col justify-between gap-4 rounded-md border border-l-4 border-border border-l-primary bg-card p-5 shadow-xs">
                                <div>
                                    <div className="flex items-center justify-between gap-2">
                                        <h2 className="text-base font-semibold text-foreground">
                                            Laporan K3 &amp; KAM
                                        </h2>
                                    </div>
                                    <p className="mt-1.5 text-[13px] leading-relaxed text-muted-foreground">
                                        Laporan K3 &amp; KAM mencakup sampul
                                        resmi, evaluasi keselamatan kerja,
                                        checklist patroli, APAR, emergency
                                        facility, sertifikasi peralatan, dan
                                        lampiran foto (gabungan Portrait &amp;
                                        Landscape).
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        onClick={() =>
                                            router.get(
                                                pengusahaan.edit(bidangQuery)
                                                    .url,
                                            )
                                        }
                                    >
                                        <Building2 className="size-4" />
                                        Buka Dokumen (Lihat, Edit &amp; Cetak)
                                    </Button>
                                    <LaporanExportButtons
                                        editUrl={
                                            pengusahaan.edit(bidangQuery).url
                                        }
                                        component="k3/laporan/pengusahaan"
                                        pdfUrl={
                                            pengusahaan.pdf(bidangQuery).url
                                        }
                                        baseName={`Laporan-K3-KAM-UL-${filters.service_unit_id ?? filters.unit_id}-${filters.month}-${filters.year}`}
                                    />
                                    <ReportAttachmentsButton
                                        module="k3-pengusahaan"
                                        target={ulReportQuery(filters)}
                                        reportTitle="Laporan K3 & KAM"
                                    />
                                </div>
                            </div>
                        )}
                    </div>

                    <ResumeCard
                        module="k3"
                        filters={unitReportQuery(filters)}
                    />
                </div>
            </div>
        </>
    );
}

K3LaporanIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Laporan K3 Lingkungan Pembangkit', href: laporan.index() },
    ],
};
