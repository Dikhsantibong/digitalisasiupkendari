import { Head, router } from '@inertiajs/react';
import { FilePen } from 'lucide-react';
import { LaporanExportButtons } from '@/components/laporan/laporan-export-buttons';
import { ReportAttachmentsButton } from '@/components/laporan/report-attachments-button';
import { ReportPeriodNotice } from '@/components/laporan/report-period-notice';
import { ResumeCard } from '@/components/laporan/resume-card';
import { OperasiSelect } from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { useReportPeriodLock } from '@/hooks/use-report-period-lock';
import { dashboard } from '@/routes';
import laporan from '@/routes/logistik/laporan';
import document from '@/routes/logistik/laporan/document';
import type { IdName } from '@/types';

type Props = {
    filters: { unit_id: number; month: number; year: number };
    options: { units: IdName[]; years: number[] };
};

export default function LogistikLaporanIndex({ filters, options }: Props) {
    const period = useReportPeriodLock();
    const visit = (patch: Partial<Props['filters']>) => {
        router.get(
            laporan.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const query = {
        query: {
            unit_id: filters.unit_id,
            month: filters.month,
            year: filters.year,
        },
    };

    return (
        <>
            <Head title="Laporan Logistik & Gudang" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Laporan Logistik & Gudang"
                    description="Pilih unit & periode, lalu lihat & cetak laporan logistik & gudang pembangkit, atau buka dokumen untuk diedit."
                />

                <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                    <OperasiSelect
                        label="Unit"
                        value={String(filters.unit_id)}
                        onChange={(value) => visit({ unit_id: Number(value) })}
                        options={options.units.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))}
                    />
                    <OperasiSelect
                        label="Bulan"
                        value={String(filters.month)}
                        onChange={(value) => visit({ month: Number(value) })}
                        options={period.monthOptions(filters.year)}
                    />
                    <OperasiSelect
                        label="Tahun"
                        value={String(filters.year)}
                        onChange={(value) =>
                            visit(period.inYear(Number(value), filters.month))
                        }
                        options={period.yearOptions(options.years)}
                    />
                    <ReportPeriodNotice />
                </div>

                <div className="flex flex-col gap-4">
                    <div className="flex flex-col justify-between gap-4 rounded-md border border-l-4 border-border border-l-primary bg-card p-5 shadow-xs sm:flex-row sm:items-center">
                        <div className="min-w-0">
                            <h2 className="text-base font-semibold text-foreground">
                                Laporan Project Logistik &amp; Gudang
                            </h2>
                            <p className="mt-1.5 text-[13px] leading-relaxed text-muted-foreground">
                                Tersusun Sampul, Lembar Pengesahan, Daftar Isi,
                                lalu seluruh tabel jadwal &amp; input logistik
                                &amp; gudang — terisi otomatis dari data
                                tersimpan (atau isian bawaan halaman bila belum
                                disimpan). PDF menggabungkan halaman Portrait
                                &amp; Landscape dengan nomor halaman daftar isi
                                otomatis.
                            </p>
                        </div>
                        <div className="flex shrink-0 flex-wrap gap-2">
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
                                component="logistik/laporan/document"
                                pdfUrl={document.pdf(query).url}
                                baseName={`Laporan-Logistik-${filters.unit_id}-${filters.month}-${filters.year}`}
                            />
                            <ReportAttachmentsButton
                                module="logistik"
                                target={{
                                    unit_id: filters.unit_id,
                                    month: filters.month,
                                    year: filters.year,
                                }}
                                reportTitle="Laporan Project Logistik & Gudang"
                            />
                        </div>
                    </div>

                    <ResumeCard module="logistik" filters={filters} />
                </div>
            </div>
        </>
    );
}

LogistikLaporanIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Laporan Logistik & Gudang', href: laporan.index() },
    ],
};
