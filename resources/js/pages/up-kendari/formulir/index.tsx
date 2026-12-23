import { UpKendariHubPage } from '@/components/up-kendari/hub-page';
import { UP_KENDARI_FORMULIR } from '@/lib/up-kendari-formulir-menus';
import { dashboard } from '@/routes';
import upKendariFormulir from '@/routes/up-kendari/formulir';
import sheet from '@/routes/up-kendari/formulir/sheet';

export default function UpKendariFormulirIndex() {
    return (
        <UpKendariHubPage
            title="Formulir UP Kendari"
            description="Pilih formulir pengukuran dan pengambilan data CBM/PDM."
            items={UP_KENDARI_FORMULIR.map((form) => ({
                ...form,
                href: sheet.index(form.key),
            }))}
        />
    );
}

UpKendariFormulirIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Formulir UP Kendari', href: upKendariFormulir.index() },
    ],
};
