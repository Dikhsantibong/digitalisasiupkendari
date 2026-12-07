import { Fuel, SquarePen } from 'lucide-react';
import type { MobileMenu } from '@/layouts/mobile/types';
import fuelFacilityInput from '@/routes/fuel-facility/input';
import fuelFacilityPenerimaanBbm from '@/routes/fuel-facility/input/penerimaan-bbm';

/**
 * Phone menus of the bagian Fuel Facility (Koordinator Fuel Facility, user
 * 2026-12-02): the Input Project hub and active input pages, like the desktop sidebar.
 */
export const FUEL_FACILITY_MENUS: MobileMenu[] = [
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
