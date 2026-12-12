import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import {
    HAR_FORMULIR_MENUS,
    PDM_FORMULIR_MENUS,
} from '@/lib/pdm-formulir-menus';
import { dashboard } from '@/routes';
import formulirPemeliharaan from '@/routes/har/formulir-pemeliharaan';
import pdmFormulir from '@/routes/pdm/formulir';

/**
 * Formulir hub per mesin & tanggal uji (user, 2026-12-11): `scope` har is the
 * Formulir Pemeliharaan (/har/formulir-pemeliharaan: Prelube … Tegangan
 * Baterai), `scope` pdm the Formulir PdM (Kualitas Pelumas, Vibrasi, Tekanan
 * Pembakaran).
 */
export default function PdmFormulirIndex({
    scope = 'pdm',
}: {
    scope?: 'har' | 'pdm';
}) {
    const isHar = scope === 'har';
    const title = isHar ? 'Formulir Pemeliharaan' : 'Formulir PdM';

    setLayoutProps({
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            {
                title,
                href: isHar ? formulirPemeliharaan.index() : pdmFormulir.index(),
            },
        ],
    });

    return (
        <>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={
                        isHar
                            ? 'Formulir pemeliharaan P1 – P5 per mesin & tanggal uji — isi data, simpan, dan cetak PDF.'
                            : 'Formulir pemeliharaan prediktif per mesin & tanggal uji — isi data, simpan, dan cetak PDF.'
                    }
                />

                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    {(isHar ? HAR_FORMULIR_MENUS : PDM_FORMULIR_MENUS).map((item) => {
                        const Icon = item.icon;

                        return (
                            <div
                                key={item.slug}
                                className="flex flex-col justify-between gap-4 rounded-md border border-border bg-card p-5 transition-all hover:border-primary/50"
                            >
                                <div>
                                    <div className="mb-3 flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                        <Icon className="size-5" />
                                    </div>
                                    <h2 className="text-base font-semibold text-foreground">
                                        {item.title}
                                    </h2>
                                    <p className="mt-1 text-[13px] text-muted-foreground">
                                        {item.description}
                                    </p>
                                </div>

                                <div className="pt-2">
                                    <Button
                                        asChild
                                        className="w-full justify-center gap-2"
                                    >
                                        <Link href={item.href}>
                                            <Icon className="size-4" />
                                            Buka {item.title}
                                        </Link>
                                    </Button>
                                </div>
                            </div>
                        );
                    })}
                </div>
            </div>
        </>
    );
}
