import { Head } from '@inertiajs/react';
import {
    AlarmClock,
    BookOpenCheck,
    CheckCircle2,
    ClipboardCheck,
    Handshake,
    Inbox,
    UserCheck,
} from 'lucide-react';
import type { ReactNode } from 'react';
import {
    LogsheetReviewQueue,
    MutasiQueue,
    ReportQueue,
    RequestQueue,
    SignedList,
} from '@/components/laporan/approval-inbox';
import type {
    HistoryItem,
    LogsheetReviewItem,
    MutasiHandoverItem,
    QueueItem,
    RequestItem,
} from '@/components/laporan/approval-inbox';
import { OvertimeQueue } from '@/components/operator/lembur-spkl';
import type { LemburRow } from '@/components/operator/lembur-spkl';
import { PageHeader } from '@/components/page-header';
import { dashboard } from '@/routes';
import approvals from '@/routes/approvals';

type Props = {
    employee: { name: string; position: string } | null;
    queue: QueueItem[];
    requests: RequestItem[];
    /** Form lembur (SPKL) at the user's signature. */
    overtimes?: LemburRow[];
    mutasi_handovers?: MutasiHandoverItem[];
    history: HistoryItem[];
    acknowledgements: HistoryItem[];
    is_signer?: boolean;
    decides_requests: boolean;
    receives_mutasi?: boolean;
    /** Daily Logsheet Operator review (Koordinator Operasi → TL Operasi), user 2026-12-11. */
    logsheet_reviews?: LogsheetReviewItem[];
    reviews_logsheet?: boolean;
};

function Section({
    title,
    icon,
    count,
    children,
}: {
    title: string;
    icon: ReactNode;
    count?: number;
    children: ReactNode;
}) {
    return (
        <section className="flex flex-col rounded-md border border-border bg-card">
            <div className="flex items-center gap-2 border-b border-border px-4 py-3">
                <span className="text-primary">{icon}</span>
                <h2 className="flex-1 text-base font-semibold text-foreground">
                    {title}
                    {count !== undefined && (
                        <span className="ml-2 rounded-sm bg-muted px-1.5 text-[12px] font-medium text-muted-foreground tabular-nums">
                            {count}
                        </span>
                    )}
                </h2>
            </div>
            {children}
        </section>
    );
}

/**
 * Persetujuan: the Team Leader, Koordinator, Project Leader and Shift Leader
 * find here everything that waits for their decision — reports at their step,
 * the operators' pengajuan, and handed-over Lembar Mutasi — plus what they
 * signed and the Laporan Project they sign "Mengetahui" in.
 */
export default function Persetujuan({
    employee,
    queue,
    requests,
    overtimes = [],
    mutasi_handovers = [],
    history,
    acknowledgements,
    is_signer = true,
    decides_requests,
    receives_mutasi = false,
    logsheet_reviews = [],
    reviews_logsheet = false,
}: Props) {
    const waiting =
        queue.length +
        requests.length +
        overtimes.length +
        mutasi_handovers.length +
        logsheet_reviews.length;

    return (
        <>
            <Head title="Persetujuan" />
            <div className="flex min-w-0 flex-col gap-5 p-4 md:p-6">
                <PageHeader
                    title="Persetujuan"
                    description={`${employee ? `${employee.name} · ${employee.position} · ` : ''}${waiting > 0 ? `${waiting} hal menunggu keputusan Anda.` : 'Tidak ada yang menunggu keputusan Anda.'}`}
                />

                {(receives_mutasi || mutasi_handovers.length > 0) && (
                    <Section
                        title="Serah Terima Lembar Mutasi"
                        icon={<Handshake className="size-5" />}
                        count={mutasi_handovers.length}
                    >
                        <MutasiQueue items={mutasi_handovers} />
                    </Section>
                )}

                {(reviews_logsheet || logsheet_reviews.length > 0) && (
                    <Section
                        title="Review Logsheet Harian"
                        icon={<ClipboardCheck className="size-5" />}
                        count={logsheet_reviews.length}
                    >
                        <LogsheetReviewQueue items={logsheet_reviews} />
                    </Section>
                )}

                {(is_signer || queue.length > 0) && (
                    <Section
                        title="Laporan Menunggu Persetujuan Anda"
                        icon={<Inbox className="size-5" />}
                        count={queue.length}
                    >
                        <ReportQueue
                            items={queue}
                            emptyHint="Laporan muncul di sini (dan lewat notifikasi) saat tiba giliran Anda di alur pengesahan."
                        />
                    </Section>
                )}

                {decides_requests && (
                    <Section
                        title="Pengajuan Absensi (Izin / Cuti / Tukar Shift)"
                        icon={<UserCheck className="size-5" />}
                        count={requests.length}
                    >
                        <RequestQueue items={requests} />
                    </Section>
                )}

                {overtimes.length > 0 && (
                    <Section
                        title="Form Lembur (SPKL)"
                        icon={<AlarmClock className="size-5" />}
                        count={overtimes.length}
                    >
                        <OvertimeQueue items={overtimes} />
                    </Section>
                )}

                {(is_signer ||
                    history.length > 0 ||
                    acknowledgements.length > 0) && (
                    <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                        {(is_signer || history.length > 0) && (
                            <Section
                                title="Riwayat Tanda Tangan Anda"
                                icon={<CheckCircle2 className="size-5" />}
                                count={history.length}
                            >
                                <SignedList
                                    items={history}
                                    emptyText="Belum ada laporan yang Anda tanda tangani di alur pengesahan."
                                />
                            </Section>
                        )}

                        {acknowledgements.length > 0 && (
                            <Section
                                title="Laporan Project yang Anda Ketahui"
                                icon={<BookOpenCheck className="size-5" />}
                                count={acknowledgements.length}
                            >
                                <p className="border-b border-border px-4 py-2 text-[12px] text-muted-foreground">
                                    Tanda tangan "Mengetahui" Anda tercetak
                                    otomatis saat laporan FINAL — tidak perlu
                                    aksi, buka PDF untuk mereview.
                                </p>
                                <SignedList
                                    items={acknowledgements}
                                    emptyText=""
                                />
                            </Section>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

Persetujuan.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Persetujuan', href: approvals.index() },
    ],
};
