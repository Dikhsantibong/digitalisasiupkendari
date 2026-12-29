import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Activity, Droplets, Gauge } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/hooks/use-permissions';
import {
    HAR_FORMULIR_MENUS,
    PDM_FORMULIR_MENUS,
} from '@/lib/pdm-formulir-menus';
import { dashboard } from '@/routes';
import formulirPemeliharaan from '@/routes/har/formulir-pemeliharaan';
import pdmFormulir from '@/routes/pdm/formulir';
import pdmForms from '@/routes/pdm/input/forms';

type HubCard = {
    key: string;
    title: string;
    description: string;
    icon: LucideIcon;
    href: string;
    permission: string[];
};

const pdmFormulirPermissions = (slug: string): string[] => [
    'pdm.input.view',
    'har.input.view',
    'har.pengusahaan.view',
    `har.lapangan.${slug.replace(/-/g, '_')}`,
];

/**
 * Formulir hub per mesin & tanggal uji (user, 2026-12-11): `scope` har is the
 * Formulir Pemeliharaan (/har/formulir-pemeliharaan: Prelube … Tegangan
 * Baterai), `scope` pdm the Formulir PdM (Kualitas Pelumas, Vibrasi, Tekanan
 * Pembakaran, Kualitas Air Pendingin) plus monthly measurement recaps.
 */
export default function PdmFormulirIndex({
    scope = 'pdm',
}: {
    scope?: 'har' | 'pdm';
}) {
    const { can } = usePermissions();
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

    const cards: HubCard[] = (isHar ? HAR_FORMULIR_MENUS : PDM_FORMULIR_MENUS)
        .map((item) => ({
            key: item.slug,
            title: item.title,
            description: item.description,
            icon: item.icon,
            href: item.href,
            permission: pdmFormulirPermissions(item.slug),
        }))
        .concat(
            isHar
                ? []
                : [
                      {
                          key: 'air-pendingin',
                          title: 'Pengukuran Kualitas Air Pendingin',
                          description:
                              'Parameter kualitas air pendingin mesin: pH, hardness, conductivity, temperatur, CaCO3 (Kittiwake), dan test strips.',
                          icon: Droplets,
                          href: pdmForms.index('air-pendingin').url,
                          permission: [
                              'pdm.input.view',
                              'har.input.view',
                              'har.pengusahaan.view',
                              'har.lapangan.air_pendingin',
                          ],
                      },
                  ],
        )
        .filter((item) => can(item.permission));

    const recapCards: HubCard[] = isHar
        ? []
        : [
              {
                  key: 'rekap-pelumas',
                  title: 'Laporan Pengukuran Kualitas Pelumas',
                  description:
                      'Rekap otomatis hasil seluruh Formulir Kualitas Pelumas pada periode ini per mesin & tanggal uji.',
                  icon: Gauge,
                  href: pdmForms.index('pelumas').url,
                  permission: [
                      'pdm.input.view',
                      'pdm.laporan.view',
                      'har.input.view',
                      'har.pengusahaan.view',
                      'har.lapangan.lube_quality',
                  ],
              },
              {
                  key: 'rekap-vibrasi',
                  title: 'Laporan Pengukuran Vibrasi Mesin & Generator',
                  description:
                      'Rekap otomatis hasil seluruh Formulir Pengukuran Vibrasi pada periode ini per titik ukur & tanggal uji.',
                  icon: Activity,
                  href: pdmForms.index('vibrasi').url,
                  permission: [
                      'pdm.input.view',
                      'pdm.laporan.view',
                      'har.input.view',
                      'har.pengusahaan.view',
                      'har.lapangan.vibration',
                  ],
              },
          ].filter((item) => can(item.permission));

    const renderCard = (item: HubCard) => {
        const Icon = item.icon;

        return (
            <div
                key={item.key}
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
                    <Button asChild className="w-full justify-center gap-2">
                        <Link href={item.href}>
                            <Icon className="size-4" />
                            Buka {item.title}
                        </Link>
                    </Button>
                </div>
            </div>
        );
    };

    return (
        <>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={
                        isHar
                            ? 'Formulir pemeliharaan P1 – P5 per mesin & tanggal uji — isi data, simpan, dan cetak PDF.'
                            : 'Formulir pemeliharaan prediktif & pengukuran PdM/MATLEV per mesin & tanggal uji — isi data, simpan, dan cetak PDF.'
                    }
                />

                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    {cards.map(renderCard)}
                </div>

                {recapCards.length > 0 && (
                    <div className="mt-2 flex flex-col gap-3">
                        <h2 className="text-sm font-semibold text-foreground">
                            Rekap Pengukuran Bulanan
                        </h2>
                        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                            {recapCards.map(renderCard)}
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}
