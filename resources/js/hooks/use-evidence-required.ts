import { usePage } from '@inertiajs/react';

/** The values of App\Enums\EvidenceInput (tests/Unit/EvidenceInputTest.php keeps the two lists equal). */
export type EvidenceInput =
    | 'operasi-patrol-check'
    | 'operasi-flm-awal'
    | 'operasi-flm-akhir'
    | 'operasi-abnormal'
    | 'operasi-ptw'
    | 'operasi-program-5s5r'
    | 'har-patrol-temuan'
    | 'har-patrol-bulanan'
    | 'har-abnormal'
    | 'har-program-5s5r'
    | 'har-laporan-kegiatan'
    | 'har-daily-meeting'
    | 'k3-patroli'
    | 'k3-patrol-security'
    | 'k3-temuan-sebelum'
    | 'k3-temuan-sesudah'
    | 'k3-cctv-terpasang'
    | 'k3-cctv-tampilan'
    | 'k3-fire-alarm'
    | 'k3-hydrant'
    | 'k3-program-5s5r'
    | 'logistik-patrol'
    | 'logistik-checklist'
    | 'pdm-patrol-check-pdm'
    | 'pdm-checklist-patrol-check'
    | 'pdm-checklist-5s5r'
    | 'pdm-kualitas-pelumas'
    | 'pdm-laporan-kegiatan'
    | 'up-kendari-dokumentasi-ukur';

/**
 * Whether the foto eviden of an input is wajib: yes, unless the Super Admin
 * switched it off on Administrasi → Pengaturan Eviden (user, 2027-01-02). The
 * red asterisk, the red box and every "(wajib)" of a photo follow it; the
 * server checks the same setting. A sheet shared by several inputs passes
 * `logistik-{layout}` or `pdm-{form key}`.
 */
export function useEvidenceRequired(
    input: EvidenceInput | `logistik-${string}` | `pdm-${string}`,
): boolean {
    return !(usePage().props.optionalEvidence ?? []).includes(input);
}
