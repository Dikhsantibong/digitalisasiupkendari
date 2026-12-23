import { WorkforcePage } from '@/components/project-leader/workforce-page';
import type { WorkforceProps } from '@/components/project-leader/workforce-page';
import { dashboard } from '@/routes';
import input from '@/routes/project-leader/input';
import tenagaKerja from '@/routes/project-leader/tenaga-kerja';

export default function ProjectLeaderTenagaKerja(props: WorkforceProps) {
    return <WorkforcePage {...props} />;
}

ProjectLeaderTenagaKerja.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Project Leader', href: input.index() },
        { title: 'Data Tenaga Kerja', href: tenagaKerja.edit() },
    ],
};
