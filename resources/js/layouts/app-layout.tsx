import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { AnnouncementBannerModal } from '@/components/announcement-banner-modal';
import { AccountSwitcher } from '@/components/impersonation/account-switcher';
import { ImpersonationBanner } from '@/components/impersonation/impersonation-banner';
import { LoginIntro } from '@/components/login-intro';
import { MaintenanceBanner } from '@/components/maintenance-banner';
import { MobileTableCards } from '@/components/mobile/table-cards';
import { CoordinatorScheduleBanner } from '@/components/notifications/coordinator-schedule-banner';
import { CustomNotificationPanels } from '@/components/notifications/custom-notification-panels';
import { ProfileCompletionBanner } from '@/components/notifications/profile-completion-banner';
import { ReportSubmissionBanner } from '@/components/notifications/report-submission-banner';
import { ScheduleTaskBanner } from '@/components/notifications/schedule-tasks';
import { AttendanceAlertBanner } from '@/components/operator/attendance-alert-banner';
import { LogsheetAlertBanner } from '@/components/operator/logsheet-alert-banner';
import { MutasiAlertBanner } from '@/components/operator/mutasi-alert-banner';
import { PageLoading } from '@/components/page-loading';
import { SheetClipboard } from '@/components/sheet-clipboard';
import { useIsMobile } from '@/hooks/use-mobile';
import { useMobileModuleCandidate } from '@/hooks/use-mobile-module';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import MobileModuleLayout, {
    MobileSplash,
} from '@/layouts/mobile/mobile-module-layout';
import PortalLayout from '@/layouts/portal/portal-layout';
import { syncAuthState } from '@/lib/session-guard';
import type { Auth, BreadcrumbItem } from '@/types';

/** Pages whose hand-built input tables become cards on a phone (MobileTableCards). */
/** Pages whose input tables copy & paste like Excel on the desktop; the Instruksi Kerja editors have their own paste. */
const SHEET_CLIPBOARD_PAGES =
    /^(?!.*\/(instruksi-kerja|dokumen-ik)\/)(pengusahaan\/(operasi|k3|har)|(k3|har|pdm)\/(input|formulir)|(operasi|logistik|fuel-facility)\/input|up-kendari\/formulir|project-leader\/input\/(?!jadwal-meeting)[\w-]+|operator\/(start-stop|opname-(bbm|pelumas|kwh)))\//;

const TABLE_CARD_PAGES =
    /^(k3|pengusahaan\/(k3|har|operasi)|operasi\/(jadwal|input)|har\/(jadwal|input|formulir)|pdm\/(jadwal|input)|logistik\/(jadwal|input))\//;

export default function AppLayout(props: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    // Pindah Akun: the banner while working as another user, and the Super Admin's switcher.
    return (
        <>
            {/* The circle animation once after login, before the Beranda. */}
            <LoginIntro />
            <AnnouncementBannerModal />
            <ImpersonationBanner />
            <AccountSwitcher />
            {/* The outline of the next page while it is being fetched. */}
            <PageLoading />
            <AppLayoutContent {...props} />
        </>
    );
}

function AppLayoutContent({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    // On a phone, pages of a module registered in layouts/mobile/modules.ts
    // swap to the sidebar-less mobile shell.
    const candidate = useMobileModuleCandidate(breadcrumbs);
    const isMobile = useIsMobile();
    const { component, props } = usePage();
    const isAuthenticated = Boolean((props.auth as Auth | undefined)?.user);

    useEffect(() => {
        syncAuthState(isAuthenticated, component);
    }, [isAuthenticated, component]);
    const page = (
        <>
            {/* Mode Maintenance active reminder — Super Admin only. */}
            <MaintenanceBanner />
            {/* What the Super Admin wrote himself on Pengaturan Notifikasi. */}
            <CustomNotificationPanels />
            {/* The absen still owed by the user's Jadwal Shift (operators & project leader). */}
            <AttendanceAlertBanner />
            <LogsheetAlertBanner />
            <MutasiAlertBanner />
            {/* The own data of Master Pegawai still to fill in (everyone but the TL and Manager UL). */}
            <ProfileCompletionBanner />
            {/* Koordinator & Staf: the reports to submit, from the last date of the month. */}
            <ReportSubmissionBanner />
            {/* Koordinator reminder when monthly schedules in their division are still empty. */}
            <CoordinatorScheduleBanner />
            {/* Today's scheduled input duties still waiting for the user / their regu. */}
            <ScheduleTaskBanner />
            <MobileTableCards
                enabled={isMobile && TABLE_CARD_PAGES.test(component)}
            >
                {SHEET_CLIPBOARD_PAGES.test(component) ? (
                    <SheetClipboard enabled={!isMobile}>
                        {children}
                    </SheetClipboard>
                ) : (
                    children
                )}
            </MobileTableCards>
        </>
    );

    // Kantor induk UP Kendari & Manager UL: the view-focused Portal Pemantauan instead of the sidebar app.
    if ((props.auth as Auth | undefined)?.usesPortal) {
        return <PortalLayout breadcrumbs={breadcrumbs}>{page}</PortalLayout>;
    }

    if (candidate && isMobile) {
        return (
            <MobileModuleLayout resolved={candidate}>{page}</MobileModuleLayout>
        );
    }

    const layout = (
        <AppLayoutTemplate breadcrumbs={breadcrumbs}>{page}</AppLayoutTemplate>
    );

    if (candidate) {
        // The server renders before the viewport is known: small screens show
        // the splash (not the desktop page and its dashboard charts) until the
        // browser switches to the mobile shell.
        return (
            <>
                <div className="md:hidden">
                    <MobileSplash />
                </div>
                <div className="hidden md:contents">{layout}</div>
            </>
        );
    }

    return layout;
}
