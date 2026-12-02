import { Head, Link } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { PDM_FORMULIR_MENUS } from '@/lib/pdm-formulir-menus';
import { dashboard } from '@/routes';
import pdmFormulir from '@/routes/pdm/formulir';

/**
 * Formulir PdM hub (user, 2026-12-03 — fase 1): the technical formulir per
 * mesin & tanggal uji, moved from Formulir Pemeliharaan (Akses 2 HAR).
 */
export default function PdmFormulirIndex() {
    return (
        <>
            <Head title="Formulir PdM" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Formulir PdM"
                    description="Formulir teknis pemeliharaan prediktif per mesin & tanggal uji — isi data, simpan, dan cetak PDF."
                />

                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    {PDM_FORMULIR_MENUS.map((item) => {
                        const Icon = item.icon;

                        return (
                            <div
                                key={item.slug}
                                className="flex flex-col justify-between gap-4 rounded-md border border-border bg-card p-4.5 shadow-xs transition-all hover:border-primary/40"
                            >
                                <div>
                                    <div className="mb-2.5 flex size-9 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                        <Icon className="size-4.5" />
                                    </div>
                                    <h2 className="text-sm leading-snug font-semibold text-foreground">
                                        {item.title}
                                    </h2>
                                    <p className="mt-1.5 text-xs leading-relaxed text-muted-foreground">
                                        {item.description}
                                    </p>
                                </div>

                                <Button
                                    asChild
                                    className="w-full justify-center gap-2 text-xs"
                                >
                                    <Link href={item.href}>
                                        <Icon className="size-3.5" />
                                        Buka {item.title}
                                    </Link>
                                </Button>
                            </div>
                        );
                    })}
                </div>
            </div>
        </>
    );
}

PdmFormulirIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Formulir PdM', href: pdmFormulir.index() },
    ],
};
