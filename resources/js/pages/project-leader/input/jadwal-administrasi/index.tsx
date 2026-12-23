import { ProjectLeaderSheetPage } from '@/components/project-leader/sheet-page';
import type { ProjectSheetProps } from '@/components/project-leader/sheet-page';
import { dashboard } from '@/routes';
import input from '@/routes/project-leader/input';
import sheet from '@/routes/project-leader/input/sheet';

export default function ProjectLeaderJadwalAdministrasi(
    props: ProjectSheetProps,
) {
    return <ProjectLeaderSheetPage {...props} />;
}

ProjectLeaderJadwalAdministrasi.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Project Leader', href: input.index() },
        {
            title: 'Jadwal Administrasi Program',
            href: sheet.show('jadwal-administrasi'),
        },
    ],
};
