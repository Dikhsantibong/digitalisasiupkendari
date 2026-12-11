import { pdmFormBreadcrumbs } from '@/components/pdm/form-input-page';
import { PdmRecapPage } from '@/components/pdm/recap-page';
import type { PdmRecapPageProps } from '@/components/pdm/recap-page';

/**
 * Laporan Pengukuran Kualitas Pelumas — rekap seluruh Formulir PdM pada periode (user, 2026-12-11):
 * App\Services\Pdm\PdmFormulirRecap, form `pelumas`.
 */
export default function PelumasInput(props: PdmRecapPageProps) {
    return <PdmRecapPage {...props} />;
}

PelumasInput.layout = {
    breadcrumbs: pdmFormBreadcrumbs(
        'pelumas',
        'Laporan Pengukuran Kualitas Pelumas',
    ),
};
