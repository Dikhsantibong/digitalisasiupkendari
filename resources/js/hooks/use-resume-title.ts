import { useCompactLayout } from '@/hooks/use-mobile-module';
import { usePermissions } from '@/hooks/use-permissions';

export const MONITORING_USER = 'Monitoring User';

/**
 * The name of the resume page (user, 2026-12-24): "Monitoring User" for whoever
 * sees every employee, "Resume Statistik" for an employee's own resume. The
 * phone keeps the old name, except for the Super Admin.
 */
export function useResumeTitle(): string {
    const { can, isSuperAdmin } = usePermissions();
    const compact = useCompactLayout();
    // Same rule as ResumeController::seesAll().
    const seesAll =
        can('operator.absensi.write') ||
        (can('operator.absensi.view') && !can('operator.presensi'));

    return seesAll && (!compact || isSuperAdmin)
        ? MONITORING_USER
        : 'Resume Statistik';
}
