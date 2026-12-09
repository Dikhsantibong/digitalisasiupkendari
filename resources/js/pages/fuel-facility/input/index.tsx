import { Droplets, Fuel, SquarePen, Thermometer } from 'lucide-react';
import { FuelFacilityHubPage } from '@/components/fuel-facility/hub-page';
import type {
    FuelFacilityHubItem,
    FuelFacilityHubProps,
} from '@/components/fuel-facility/hub-page';
import { dashboard } from '@/routes';
import fuelFacilityInput from '@/routes/fuel-facility/input';
import fuelFacilityAnalisaAirPendingin from '@/routes/fuel-facility/input/analisa-air-pendingin';
import fuelFacilityPenerimaanBbm from '@/routes/fuel-facility/input/penerimaan-bbm';

/**
 * Input Project Fuel Facility (user, 2026-12-02). The buttons come first;
 * give an item its `href` once its table page is built.
 */
const INPUT: FuelFacilityHubItem[] = [
    {
        title: 'Input Penerimaan BBM',
        description:
            'Formulir penerimaan BBM Via Mobil Transportir & Via Kapal Pengangkut BBM.',
        icon: Fuel,
        href: fuelFacilityPenerimaanBbm.index().url,
    },
    {
        // Logsheet Fuel Facility removed; Analisa Air Pendingin added (user, 2026-12-09).
        title: 'Analisa Air Pendingin',
        description:
            'Form analisa air pendingin Make Up / Raw Water per tanggal: pH, TDS, Conductivity & CaCO₃.',
        icon: Thermometer,
        href: fuelFacilityAnalisaAirPendingin.index().url,
    },
    {
        title: 'Penentuan Kualitas Air',
        description:
            'Pemeriksaan & penentuan kualitas air pada bahan bakar / tangki.',
        icon: Droplets,
    },
];

export default function FuelFacilityInputIndex(props: FuelFacilityHubProps) {
    return (
        <FuelFacilityHubPage
            {...props}
            title="Input Project Fuel Facility"
            description="Pilih unit & periode, lalu isi input project Fuel Facility."
            indexUrl={fuelFacilityInput.index().url}
            items={INPUT}
            emptyIcon={SquarePen}
            actionLabel="Buka Input"
            emptyText="Menu Input Project Fuel Facility sudah disiapkan. Halaman inputnya akan ditambahkan berikutnya."
        />
    );
}

FuelFacilityInputIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        {
            title: 'Input Project Fuel Facility',
            href: fuelFacilityInput.index(),
        },
    ],
};
