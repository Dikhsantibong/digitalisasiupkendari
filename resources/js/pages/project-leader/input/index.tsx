import { UpKendariHubPage } from '@/components/up-kendari/hub-page';
import { PROJECT_LEADER_INPUTS } from '@/lib/project-leader-menus';
import { dashboard } from '@/routes';
import input from '@/routes/project-leader/input';

export default function ProjectLeaderInputIndex() {
    return (
        <UpKendariHubPage
            title="Input Project Leader"
            description="Isian untuk Laporan Koordinator Project dan Laporan Integritas Layanan Publik. Formasi, absensi, BPJS, DPLK, dan struktur organisasi terisi otomatis."
            items={PROJECT_LEADER_INPUTS}
        />
    );
}

ProjectLeaderInputIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Project Leader', href: input.index() },
    ],
};
