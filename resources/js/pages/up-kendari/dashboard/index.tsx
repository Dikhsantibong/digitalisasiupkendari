import { Deferred, Head } from '@inertiajs/react';
import {
    UpKendariDashboardSection,
    UpKendariDashboardSkeleton,
} from '@/components/up-kendari/dashboard-section';
import type { UpKendariDashboardData } from '@/components/up-kendari/dashboard-section';
import { dashboard } from '@/routes';
import upKendari from '@/routes/up-kendari';

/** The dashboard section on a page of its own, opened from the phone's Beranda. */
export default function UpKendariDashboard({
    up_kendari: data,
}: {
    up_kendari?: UpKendariDashboardData;
}) {
    return (
        <>
            <Head title="Dashboard UP Kendari" />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <Deferred
                    data="up_kendari"
                    fallback={<UpKendariDashboardSkeleton />}
                >
                    {() => data && <UpKendariDashboardSection data={data} />}
                </Deferred>
            </div>
        </>
    );
}

UpKendariDashboard.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Dashboard UP Kendari', href: upKendari.dashboard() },
    ],
};
