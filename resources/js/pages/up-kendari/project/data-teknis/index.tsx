import { UpKendariProjectPage } from '@/components/up-kendari/project-page';
import type { ProjectPageProps } from '@/components/up-kendari/project-page';
import { dashboard } from '@/routes';
import upKendariProject from '@/routes/up-kendari/project';
import input from '@/routes/up-kendari/project/input';

export default function UpKendariProjectDataTeknis(props: ProjectPageProps) {
    return <UpKendariProjectPage {...props} />;
}

UpKendariProjectDataTeknis.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Project UP Kendari', href: upKendariProject.index() },
        { title: 'Data Teknis & Peralatan', href: input.index('data-teknis') },
    ],
};
