import { CalendarRange, ClipboardList, Droplets } from 'lucide-react';
import { UpKendariHubPage } from '@/components/up-kendari/hub-page';
import type { HubItem } from '@/components/up-kendari/hub-page';
import { dashboard } from '@/routes';
import upKendariJadwal from '@/routes/up-kendari/jadwal';
import jadwalSheet from '@/routes/up-kendari/jadwal/sheet';

/** The jadwal sheets of UP Kendari (App\Support\UpKendariJadwal::SHEETS). */
const SHEETS: HubItem[] = [
    {
        key: 'cbm-quarterly',
        title: 'Condition Based Maintenance Quarterly',
        description:
            'Kunjungan CBM tiap triwulan ke seluruh pembangkit, beserta workshop, training dan kalibrasi alat.',
        icon: CalendarRange,
        href: jadwalSheet.index('cbm-quarterly'),
    },
    {
        key: 'tim-cbm-pdm',
        title: 'Tim CBM PDM dan MATLEV',
        description:
            'Kunjungan tim CBM PDM dan MATLEV ke seluruh pembangkit selama setahun.',
        icon: ClipboardList,
        href: jadwalSheet.index('tim-cbm-pdm'),
    },
    {
        key: 'air-pendingin',
        title: 'Pengujian Kualitas Air Pendingin Engine',
        description:
            'Pengujian air pendingin engine tiap bulan di seluruh pembangkit, beserta lama perjalanannya.',
        icon: Droplets,
        href: jadwalSheet.index('air-pendingin'),
    },
];

export default function UpKendariJadwalIndex() {
    return (
        <UpKendariHubPage
            title="Jadwal UP Kendari"
            description="Pilih jadwal untuk melihat atau mengisi rencana dan realisasinya."
            items={SHEETS}
        />
    );
}

UpKendariJadwalIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Jadwal UP Kendari', href: upKendariJadwal.index() },
    ],
};
