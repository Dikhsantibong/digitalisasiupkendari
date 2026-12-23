import { UpKendariHubPage } from '@/components/up-kendari/hub-page';
import { UP_KENDARI_PROJECT } from '@/lib/up-kendari-project-menus';
import { dashboard } from '@/routes';
import upKendariProject from '@/routes/up-kendari/project';
import input from '@/routes/up-kendari/project/input';

export default function UpKendariProjectIndex() {
    return (
        <UpKendariHubPage
            title="Input Project UP Kendari"
            description="Pilih data yang melengkapi Laporan CBM, PDM & Maturity Level."
            items={UP_KENDARI_PROJECT.map((item) => ({
                ...item,
                href: input.index(item.key),
            }))}
        />
    );
}

UpKendariProjectIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Project UP Kendari', href: upKendariProject.index() },
    ],
};
