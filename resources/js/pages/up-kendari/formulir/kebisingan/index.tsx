import { UpKendariFormulirPage } from '@/components/up-kendari/formulir-page';
import type { FormulirPageProps } from '@/components/up-kendari/formulir-page';
import { dashboard } from '@/routes';
import upKendariFormulir from '@/routes/up-kendari/formulir';
import sheet from '@/routes/up-kendari/formulir/sheet';

export default function UpKendariFormulirKebisingan(props: FormulirPageProps) {
    return <UpKendariFormulirPage {...props} />;
}

UpKendariFormulirKebisingan.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Formulir UP Kendari', href: upKendariFormulir.index() },
        { title: 'Kebisingan', href: sheet.index('kebisingan') },
    ],
};
