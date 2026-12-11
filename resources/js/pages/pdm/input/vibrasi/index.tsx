import { pdmFormBreadcrumbs } from '@/components/pdm/form-input-page';
import { PdmRecapPage } from '@/components/pdm/recap-page';
import type { PdmRecapPageProps } from '@/components/pdm/recap-page';

/**
 * Laporan Pengukuran Vibrasi Mesin & Generator — rekap seluruh Formulir PdM pada periode (user, 2026-12-11):
 * App\Services\Pdm\PdmFormulirRecap, form `vibrasi`.
 */
export default function VibrasiInput(props: PdmRecapPageProps) {
    return <PdmRecapPage {...props} />;
}

VibrasiInput.layout = {
    breadcrumbs: pdmFormBreadcrumbs(
        'vibrasi',
        'Laporan Pengukuran Vibrasi Mesin & Generator',
    ),
};
