import { ProjectLeaderSheetPage } from '@/components/project-leader/sheet-page';
import type { ProjectSheetProps } from '@/components/project-leader/sheet-page';
import { dashboard } from '@/routes';
import input from '@/routes/project-leader/input';
import sheet from '@/routes/project-leader/input/sheet';

export default function ProjectLeaderGratifikasi(props: ProjectSheetProps) {
    return <ProjectLeaderSheetPage {...props} />;
}

ProjectLeaderGratifikasi.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Project Leader', href: input.index() },
        {
            title: 'Gratifikasi & Konflik Kepentingan',
            href: sheet.show('gratifikasi'),
        },
    ],
};
