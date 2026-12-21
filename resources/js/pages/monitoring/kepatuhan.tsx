import { Head, router } from '@inertiajs/react';
import { Loader2, MessageCircle } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { SuperAdminOversightSection } from '@/components/dashboard/super-admin-oversight';
import type { SuperAdminOversightData } from '@/components/dashboard/super-admin-oversight';
import { ExportActions, PhoneExportActions } from '@/components/export-actions';
import { KepatuhanViolators } from '@/components/monitoring/kepatuhan-violators';
import type { ViolatorsData } from '@/components/monitoring/kepatuhan-violators';
import {
    MonitoringFilterBar,
    MonitoringTabs,
    filterQuery,
} from '@/components/monitoring/shared';
import type {
    MonitoringCapabilities,
    MonitoringFilters,
    MonitoringOptions,
} from '@/components/monitoring/shared';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { copyText, kepatuhanWhatsappText } from '@/lib/kepatuhan-whatsapp';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import monitoring from '@/routes/monitoring';

type KepatuhanFilters = MonitoringFilters & {
    range: '7d' | 'month';
};

type Props = {
    filters: KepatuhanFilters;
    options: MonitoringOptions;
    capabilities?: MonitoringCapabilities;
    period_label: string;
    oversight: SuperAdminOversightData & { violators?: ViolatorsData | null };
};

export default function KepatuhanMonitoring({
    filters,
    options,
    capabilities,
    period_label,
    oversight,
}: Props) {
    const [copying, setCopying] = useState(false);
    const query = { ...filterQuery(filters), range: filters.range };
    const pdfUrl = monitoring.kepatuhan.pdf({ query }).url;
    const unitLabel =
        options.units?.find((unit) => unit.id === filters.unit_id)?.name ??
        'Semua Unit';

    /** Kepatuhan as a WhatsApp message, copied to paste into a group. */
    const copyWhatsapp = async () => {
        setCopying(true);
        const pageUrl = new URL(
            monitoring.kepatuhan({ query }).url,
            window.location.origin,
        ).toString();
        const copied = await copyText(
            kepatuhanWhatsappText(oversight, unitLabel, pageUrl),
        );
        setCopying(false);

        if (copied) {
            toast.success('Pesan WhatsApp disalin. Tempel di grup WhatsApp.');
        } else {
            toast.error('Gagal menyalin. Coba lagi.');
        }
    };

    const whatsappButton = (
        <Button
            type="button"
            variant="outline"
            onClick={copyWhatsapp}
            disabled={copying}
            className="gap-1.5"
            title="Salin ringkasan kepatuhan sebagai pesan WhatsApp"
        >
            {copying ? (
                <Loader2 className="size-4 animate-spin" />
            ) : (
                <MessageCircle className="size-4 text-green-600" />
            )}
            Salin WhatsApp
        </Button>
    );

    const changeRange = (nextRange: '7d' | 'month') => {
        if (nextRange === filters.range) {
            return;
        }

        router.get(
            monitoring.kepatuhan.url(),
            {
                ...filterQuery(filters),
                range: nextRange,
            },
            {
                preserveState: false,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    return (
        <>
            <Head title="Monitoring Kepatuhan & Pengawasan" />

            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <PageHeader
                    title="Monitoring Kepatuhan & Pengawasan"
                    description={`Audit shift regu, logsheet & status mesin, jadwal tugas belum diinput, koordinator belum menjadwalkan, dan serah terima mutasi — ${period_label}`}
                    actions={
                        <PhoneExportActions
                            pdfUrl={pdfUrl}
                            name="Kepatuhan & Pengawasan"
                        >
                            {whatsappButton}
                        </PhoneExportActions>
                    }
                />

                <MonitoringTabs filters={filters} capabilities={capabilities} />

                <MonitoringFilterBar
                    url={monitoring.kepatuhan.url()}
                    filters={filters}
                    options={options}
                >
                    <div className="flex flex-col gap-1">
                        <span className="text-[11px] font-medium text-muted-foreground">
                            Rentang Audit
                        </span>
                        <div className="inline-flex h-8 items-center rounded-md border border-border bg-background p-0.5">
                            {(
                                [
                                    ['7d', '7 Hari Terakhir'],
                                    ['month', 'Sebulan Penuh'],
                                ] as const
                            ).map(([value, label]) => (
                                <button
                                    key={value}
                                    type="button"
                                    onClick={() => changeRange(value)}
                                    className={cn(
                                        'h-full cursor-pointer rounded-[4px] px-2.5 text-[12px] font-medium transition',
                                        filters.range === value
                                            ? 'bg-primary text-primary-foreground shadow-xs'
                                            : 'text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>
                    </div>
                    <ExportActions
                        pdfUrl={pdfUrl}
                        name="Kepatuhan & Pengawasan"
                    >
                        {whatsappButton}
                    </ExportActions>
                </MonitoringFilterBar>

                {oversight.violators && (
                    <KepatuhanViolators
                        data={oversight.violators}
                        windowLabel={oversight.window_label}
                    />
                )}

                <SuperAdminOversightSection
                    key={`${filters.service_unit_id ?? 'all'}-${filters.unit_id ?? 'all'}-${filters.month}-${filters.year}-${filters.range}`}
                    data={oversight}
                    hideUnitFilter
                />
            </div>
        </>
    );
}

KepatuhanMonitoring.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Monitoring', href: monitoring.index() },
        {
            title: 'Kepatuhan & Pengawasan',
            href: monitoring.kepatuhan(),
        },
    ],
};
