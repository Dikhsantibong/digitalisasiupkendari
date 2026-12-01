import { Link, usePage } from '@inertiajs/react';
import { Wrench } from 'lucide-react';
import maintenanceRoutes from '@/routes/admin/maintenance';
import type { Auth } from '@/types';

/**
 * Sticky notice shown exclusively to Super Admin when Application Maintenance
 * Mode is active so they never forget that regular users are locked out.
 */
export function MaintenanceBanner() {
    const { props } = usePage();
    const auth = props.auth as Auth | undefined;
    const state = props.maintenance;

    if (!auth?.isSuperAdmin || !state?.enabled) {
        return null;
    }

    return (
        <div
            role="status"
            className="flex flex-wrap items-center justify-between gap-2 border-b border-amber-300 bg-amber-50 px-4 py-2 text-[13px] font-medium text-amber-950 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-100"
        >
            <span className="flex items-center gap-2">
                <Wrench className="size-4 shrink-0 text-amber-600 dark:text-amber-400" />
                <span>
                    <b>Mode Maintenance sedang AKTIF</b> — pengguna selain Super
                    Admin sementara tidak dapat mengakses aplikasi.
                </span>
            </span>
            <Link
                href={maintenanceRoutes.index()}
                className="inline-flex shrink-0 items-center rounded border border-amber-400 bg-white px-2.5 py-1 text-[12px] font-semibold text-amber-950 transition hover:bg-amber-100 dark:border-amber-700 dark:bg-amber-900/60 dark:text-amber-50 dark:hover:bg-amber-900"
            >
                Kelola Mode Maintenance
            </Link>
        </div>
    );
}
