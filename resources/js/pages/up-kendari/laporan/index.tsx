import { Head, router } from '@inertiajs/react';
import { CheckCircle2, CircleDashed, FilePen } from 'lucide-react';
import { LaporanExportButtons } from '@/components/laporan/laporan-export-buttons';
import { OperasiSelect } from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import laporan from '@/routes/up-kendari/laporan';
import document from '@/routes/up-kendari/laporan/document';

/** One line of the Daftar Isi (LaporanBuilder::outline). */
type ReportContent = {
    no: string;
    title: string;
    level: number;
    /** null = a heading without a page of its own. */
    key: string | null;
    saved: boolean;
    /** false = its format is still to be given. */
    format: boolean;
};

type Props = {
    filters: { semester: number; year: number };
    options: { years: number[] };
    contents: ReportContent[];
    has_saved: boolean;
};

const SEMESTERS = [
    { value: '1', label: 'Semester I' },
    { value: '2', label: 'Semester II' },
];

export default function UpKendariLaporanIndex({
    filters,
    options,
    contents,
    has_saved,
}: Props) {
    const items = contents.filter((item) => item.key !== null);
    const savedCount = items.filter((item) => item.saved).length;
    const period = `Semester ${filters.semester === 1 ? 'I' : 'II'} Tahun ${filters.year}`;
    const query = { query: filters };
    const chapters = contents.filter((item) => item.level === 0);

    const visit = (patch: Partial<Props['filters']>) =>
        router.get(
            laporan.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    return (
        <>
            <Head title="Laporan CBM, PDM & Maturity Level" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Laporan CBM, PDM & Maturity Level"
                    description="Pilih semester, lalu lihat & cetak laporan UP Kendari, atau buka dokumen untuk diedit."
                />

                <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                    <OperasiSelect
                        label="Semester"
                        value={String(filters.semester)}
                        onChange={(value) => visit({ semester: Number(value) })}
                        options={SEMESTERS}
                    />
                    <OperasiSelect
                        label="Tahun"
                        value={String(filters.year)}
                        onChange={(value) => visit({ year: Number(value) })}
                        options={options.years.map((year) => ({
                            value: String(year),
                            label: String(year),
                        }))}
                    />
                </div>

                <div className="flex flex-col justify-between gap-4 rounded-md border border-l-4 border-border border-l-primary bg-card p-5 shadow-xs sm:flex-row sm:items-center">
                    <div className="min-w-0">
                        <h2 className="text-base font-semibold text-foreground">
                            Laporan CBM, PDM &amp; Maturity Level UPDK Kendari
                        </h2>
                        <p className="mt-1.5 text-[13px] leading-relaxed text-muted-foreground">
                            Tersusun Sampul, Daftar Isi, Resume Statistik, lalu
                            seluruh jadwal, data pengukuran, dan lampiran
                            semester ini.{' '}
                            {has_saved
                                ? 'Dokumen semester ini sudah disimpan. Buka dokumen dan pilih muat ulang untuk mengambil data terbaru.'
                                : 'Isinya terambil otomatis dari menu Jadwal, Formulir, dan Input Project.'}
                        </p>
                    </div>
                    <div className="flex shrink-0 flex-wrap gap-2">
                        <Button
                            onClick={() => router.get(document.edit(query).url)}
                        >
                            <FilePen className="size-4" />
                            Buka Dokumen (Lihat, Edit &amp; Cetak)
                        </Button>
                        <LaporanExportButtons
                            editUrl={document.edit(query).url}
                            component="up-kendari/laporan/document"
                            pdfUrl={document.pdf(query).url}
                            baseName={`Laporan-CBM-PDM-UP-Kendari-Semester-${filters.semester}-${filters.year}`}
                        />
                    </div>
                </div>

                <section
                    className="rounded-md border border-border bg-card"
                    aria-labelledby="isi-laporan"
                >
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border p-4">
                        <div>
                            <h2
                                id="isi-laporan"
                                className="text-base font-semibold text-foreground"
                            >
                                Isi Laporan — {period}
                            </h2>
                            <p className="mt-0.5 text-[13px] text-muted-foreground">
                                Urutan sesuai Daftar Isi. Bagian yang belum ada
                                datanya tetap tercetak dengan keterangan.
                            </p>
                        </div>
                        <StatusBadge
                            tone={
                                savedCount === items.length ? 'success' : 'info'
                            }
                        >
                            {savedCount} dari {items.length} bagian terisi
                        </StatusBadge>
                    </div>

                    <div className="grid grid-cols-1 gap-4 p-4 md:grid-cols-2 xl:grid-cols-3">
                        {chapters.map((chapter) => (
                            <div key={chapter.no} className="min-w-0">
                                <h3 className="mb-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                    {chapter.no} {chapter.title}
                                </h3>
                                <ol className="divide-y divide-border rounded-md border border-border">
                                    {contents
                                        .filter(
                                            (item) =>
                                                item.level > 0 &&
                                                item.no.startsWith(chapter.no),
                                        )
                                        .map((item) => (
                                            <ContentLine
                                                key={item.no}
                                                item={item}
                                            />
                                        ))}
                                </ol>
                            </div>
                        ))}
                    </div>
                </section>
            </div>
        </>
    );
}

function ContentLine({ item }: { item: ReportContent }) {
    if (item.key === null) {
        return (
            <li className="bg-secondary/60 px-3 py-2 text-[13px] font-semibold text-foreground">
                {item.no} {item.title}
            </li>
        );
    }

    return (
        <li
            className={cn(
                'flex items-center justify-between gap-3 px-3 py-2 text-[13px]',
                item.level > 1 && 'pl-6',
            )}
        >
            <span className="flex min-w-0 items-center gap-2">
                {item.saved ? (
                    <CheckCircle2
                        className="size-4 shrink-0 text-emerald-600"
                        aria-hidden
                    />
                ) : (
                    <CircleDashed
                        className="size-4 shrink-0 text-muted-foreground"
                        aria-hidden
                    />
                )}
                <span className="text-foreground">
                    {item.no} {item.title}
                </span>
            </span>
            <span className="shrink-0">
                <StatusBadge tone={item.saved ? 'success' : 'neutral'}>
                    {item.saved
                        ? 'Terisi'
                        : item.format
                          ? 'Belum ada data'
                          : 'Menunggu format'}
                </StatusBadge>
            </span>
        </li>
    );
}

UpKendariLaporanIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        {
            title: 'Laporan CBM, PDM & Maturity Level',
            href: laporan.index(),
        },
    ],
};
