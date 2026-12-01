import {
    CalendarClock,
    CalendarRange,
    FileText,
    Fuel,
    ShieldCheck,
    Sparkles,
    Wrench,
} from 'lucide-react';
import { FuelFacilityHubPage } from '@/components/fuel-facility/hub-page';
import type {
    FuelFacilityHubItem,
    FuelFacilityHubProps,
} from '@/components/fuel-facility/hub-page';
import { dashboard } from '@/routes';
import fuelFacilityJadwal from '@/routes/fuel-facility/jadwal';

/**
 * Jadwal Fuel Facility (user, 2026-12-02). The buttons come first; give an
 * item its `href` once its table page is built.
 */
const JADWAL: FuelFacilityHubItem[] = [
    {
        title: 'Jadwal Penerimaan BBM',
        description:
            'Rencana & realisasi penerimaan bahan bakar di fuel facility.',
        icon: Fuel,
    },
    {
        title: 'Jadwal FLM',
        description: 'Jadwal First Line Maintenance peralatan fuel facility.',
        icon: Wrench,
    },
    {
        title: 'Jadwal 5S5R',
        description:
            'Jadwal pelaksanaan Ringkas, Rapi, Resik, Rawat, Rajin di area fuel facility.',
        icon: Sparkles,
    },
    {
        title: 'Jadwal Meeting Shift',
        description:
            'Jadwal briefing serah terima & koordinasi antar shift fuel facility.',
        icon: CalendarClock,
    },
    {
        title: 'Jadwal Pembuatan IK',
        description:
            'Penyusunan & pemutakhiran Instruksi Kerja (IK) fuel facility.',
        icon: FileText,
    },
    {
        title: 'Jadwal Patrol Check Area BBM',
        description: 'Jadwal patrol check rutin area tangki & instalasi BBM.',
        icon: ShieldCheck,
    },
];

export default function FuelFacilityJadwalIndex(props: FuelFacilityHubProps) {
    return (
        <FuelFacilityHubPage
            {...props}
            title="Jadwal Fuel Facility"
            description="Pilih unit & periode, lalu kelola jadwal kegiatan Fuel Facility."
            indexUrl={fuelFacilityJadwal.index().url}
            items={JADWAL}
            emptyIcon={CalendarRange}
            actionLabel="Buka Jadwal"
            emptyText="Menu Jadwal Fuel Facility sudah disiapkan. Halaman jadwalnya akan ditambahkan berikutnya."
        />
    );
}

FuelFacilityJadwalIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Jadwal Fuel Facility', href: fuelFacilityJadwal.index() },
    ],
};
