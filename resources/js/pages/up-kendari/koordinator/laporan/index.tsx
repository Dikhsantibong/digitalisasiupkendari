import { Head, router } from '@inertiajs/react';
import { Download, Eye } from 'lucide-react';
import { DocumentReadView } from '@/components/document/document-read-view';
import { OPERASI_MONTHS } from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    KoordinatorFilterCard,
    PeriodFilter,
} from '@/components/up-kendari/koordinator-parts';
import { dashboard } from '@/routes';
import laporan from '@/routes/up-kendari/koordinator/laporan';

type Filters = { month: number; year: number };

type Props = {
    filters: Filters;
    options: { years: number[] };
    content: string;
    content_styles: string;
};

/** Only the cover for now (user, 2026-12-29): the data is to be added later. */
export default function KoordinatorLaporan({
    filters,
    options,
    content,
    content_styles,
}: Props) {
    const period = `${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`;
    const pdf = (download: boolean) =>
        laporan.pdf({
            query: { ...filters, ...(download ? { download: 1 } : {}) },
        }).url;

    return (
        <>
            <Head title="Laporan Koordinator Project" />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Laporan Koordinator Project"
                    description="Laporan bulanan Koordinator Project UP Kendari."
                />

                <div className="grid min-w-0 items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,520px)]">
                    <div className="flex min-w-0 flex-col gap-4">
                        <KoordinatorFilterCard>
                            <PeriodFilter
                                month={filters.month}
                                year={filters.year}
                                years={options.years}
                                onChange={(patch) =>
                                    router.get(
                                        laporan.index().url,
                                        { ...filters, ...patch },
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                            replace: true,
                                        },
                                    )
                                }
                            />
                        </KoordinatorFilterCard>

                        <section
                            className="rounded-md border border-border bg-card"
                            aria-labelledby="isi-laporan"
                        >
                            <h2
                                id="isi-laporan"
                                className="border-b border-border px-4 py-3 text-base font-semibold text-foreground"
                            >
                                Isi Laporan {period}
                            </h2>
                            <ul className="divide-y divide-border text-[13px]">
                                <li className="flex items-center justify-between gap-3 px-4 py-2.5">
                                    <span className="text-foreground">
                                        Sampul
                                    </span>
                                    <StatusBadge tone="success">
                                        Siap cetak
                                    </StatusBadge>
                                </li>
                                <li className="flex items-center justify-between gap-3 px-4 py-2.5">
                                    <span className="text-muted-foreground">
                                        Data laporan
                                    </span>
                                    <StatusBadge tone="neutral">
                                        Menyusul
                                    </StatusBadge>
                                </li>
                            </ul>
                            <div className="flex flex-wrap gap-2 border-t border-border p-4">
                                <Button asChild>
                                    <a
                                        href={pdf(false)}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <Eye className="size-4" />
                                        Buka PDF
                                    </a>
                                </Button>
                                <Button variant="outline" asChild>
                                    <a href={pdf(true)}>
                                        <Download className="size-4" />
                                        Unduh PDF
                                    </a>
                                </Button>
                            </div>
                        </section>
                    </div>

                    <div
                        className="min-w-0 overflow-hidden rounded-md border border-border"
                        aria-label={`Pratinjau sampul ${period}`}
                    >
                        <DocumentReadView
                            html={content}
                            contentStyles={content_styles}
                        />
                    </div>
                </div>
            </div>
        </>
    );
}

KoordinatorLaporan.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Laporan Koordinator Project', href: laporan.index() },
    ],
};
