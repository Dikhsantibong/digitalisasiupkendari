import { Fuel, SquarePen, Thermometer } from 'lucide-react';
import type { MobileMenu } from '@/layouts/mobile/types';
import fuelFacilityInput from '@/routes/fuel-facility/input';
import fuelFacilityAnalisaAirPendingin from '@/routes/fuel-facility/input/analisa-air-pendingin';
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
    {
        key: 'ff-analisa-air-pendingin',
        group: 'ff-input',
        title: 'Analisa Air Pendingin',
        short: 'Air Pendingin',
        description: 'Form analisa air pendingin Make Up / Raw Water',
        icon: Thermometer,
        tone: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
        href: fuelFacilityAnalisaAirPendingin.index().url,
        component: 'fuel-facility/input/analisa-air-pendingin/index',
        permission: 'fuel_facility.input.view',
    },
];
