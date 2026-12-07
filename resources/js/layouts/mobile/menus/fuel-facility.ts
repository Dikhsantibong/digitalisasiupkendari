import { CalendarRange, Fuel, SquarePen } from 'lucide-react';
import type { MobileMenu } from '@/layouts/mobile/types';
import fuelFacilityInput from '@/routes/fuel-facility/input';
import fuelFacilityPenerimaanBbm from '@/routes/fuel-facility/input/penerimaan-bbm';
import fuelFacilityJadwal from '@/routes/fuel-facility/jadwal';

/**
 * Phone menus of the bagian Fuel Facility (Koordinator Fuel Facility, user
 * 2026-12-02): the Jadwal and Input Project hubs, like the desktop sidebar.
 * Each page built later gets its own tile here.
 */
export const FUEL_FACILITY_MENUS: MobileMenu[] = [
    {
        key: 'ff-jadwal',
        group: 'ff-jadwal',
        title: 'Jadwal Fuel Facility',
        short: 'Jadwal',
        description: 'Jadwal Fuel Facility',
        icon: CalendarRange,
        tone: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
        href: fuelFacilityJadwal.index().url,
        component: 'fuel-facility/jadwal/index',
        permission: 'fuel_facility.input.view',
    },
    {
        key: 'ff-input',
        group: 'ff-input',
        title: 'Input Project Fuel Facility',
        short: 'Input Project',
        description: 'Input Project Fuel Facility',
        icon: SquarePen,
        tone: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
        href: fuelFacilityInput.index().url,
        component: 'fuel-facility/input/index',
        permission: 'fuel_facility.input.view',
    },
    {
        key: 'ff-penerimaan-bbm',
        group: 'ff-input',
        title: 'Input Penerimaan BBM',
        short: 'Penerimaan BBM',
        description: 'Formulir penerimaan BBM Via Mobil & Via Kapal',
        icon: Fuel,
        tone: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
        href: fuelFacilityPenerimaanBbm.index().url,
        component: 'fuel-facility/input/penerimaan-bbm/index',
        permission: 'fuel_facility.input.view',
    },
];
