<?php

namespace App\Services\K3;

use App\Http\Controllers\PublicMediaController;
use App\Models\K3CctvList;
use App\Models\K3FireAlarmInspection;
use App\Models\K3HydrantInspection;
use App\Models\K3KondisiK3;
use App\Models\K3PatrolEvidence;
use App\Models\K3Program5s5rEvidence;
use Illuminate\Support\Facades\Storage;

/**
 * Evidence photos uploaded on the K3 inputs of a period (Daftar CCTV, Inspeksi
 * Fire Alarm, Inspeksi Hydrant, Unsafe Action & Condition and Patroli
 * Keamanan). The Lampiran Dokumentasi K3 page and the Laporan K3 list them
 * next to the uploaded attachments, read-only (user, 2026-12-05): a photo is
 * changed or removed on its own input page.
 *
 * @phpstan-type Photo array{title: string, category: string, url: string, path: string|null, source_url: string}
 */
class K3EvidencePhotos
{
    /**
     * @return list<Photo>
     */
    public function forPeriod(int $unitId, int $month, int $year): array
    {
        $period = fn ($query) => $query->where('unit_id', $unitId)->where('year', $year)->where('month', $month)
            ->orderBy('sort_order')->orderBy('id');
        $photos = [];

        foreach ($period(K3CctvList::query())->get() as $cctv) {
            $name = trim('CCTV '.($cctv->no_cctv ?? '').' — '.($cctv->titik_lokasi ?? ''), ' —');
            $photos[] = $this->photo($cctv->foto_terpasang, $name.' (terpasang)', 'Eviden Daftar CCTV', '/k3/input/cctv');
            $photos[] = $this->photo($cctv->foto_tampilan, $name.' (tampilan)', 'Eviden Daftar CCTV', '/k3/input/cctv');
        }

        foreach ($period(K3FireAlarmInspection::query())->get() as $alarm) {
            $photos[] = $this->photo($alarm->foto_eviden, 'Fire Alarm — '.($alarm->lokasi ?: '-'), 'Eviden Inspeksi Fire Alarm', '/k3/input/fire-alarm');
        }

        foreach ($period(K3HydrantInspection::query())->get() as $hydrant) {
            $photos[] = $this->photo($hydrant->foto, 'Hydrant — '.($hydrant->lokasi ?: '-'), 'Eviden Inspeksi Hydrant', '/k3/input/hydrant');
        }

        foreach ($period(K3KondisiK3::query())->get() as $finding) {
            $label = ($finding->kategori ?: 'Temuan').' — '.str((string) $finding->temuan)->limit(60);
            $photos[] = $this->photo($finding->eviden_sebelum, $label.' (sebelum)', 'Eviden Unsafe Action & Condition', '/k3/input/kondisi-k3');
            $photos[] = $this->photo($finding->eviden_sesudah, $label.' (sesudah)', 'Eviden Unsafe Action & Condition', '/k3/input/kondisi-k3');
        }

        foreach ($period(K3PatrolEvidence::query())->get() as $index => $evidence) {
            $photos[] = $this->photo($evidence->path, 'Patroli Keamanan — foto '.($index + 1), 'Eviden Patroli Keamanan', '/k3/input/patrol');
        }

        foreach ($period(K3Program5s5rEvidence::query()->orderBy('day'))->get() as $index => $evidence) {
            $photos[] = $this->photo($evidence->path, 'Program 5S 5R K3 — Tgl '.$evidence->day.' (foto '.($index + 1).')', 'Eviden Program 5S 5R K3', '/k3/input/program-5s5r');
        }

        return array_values(array_filter($photos));
    }

    /**
     * The disk path of a stored photo value: a `/media/public/…` URL from the
     * upload endpoints, a `/storage/…` URL or a bare path on the public disk.
     */
    public static function diskPath(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || str_contains($value, '..')) {
            return null;
        }

        $path = (string) parse_url($value, PHP_URL_PATH);
        foreach (['/media/public/', '/storage/'] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $path = substr($path, strlen($prefix));

                break;
            }
        }
        $path = ltrim($path, '/');

        return $path !== '' && Storage::disk('public')->exists($path) ? $path : null;
    }

    /**
     * @return Photo|null
     */
    private function photo(?string $value, string $title, string $category, string $sourceUrl): ?array
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $path = self::diskPath($value);

        return [
            'title' => $title,
            'category' => $category,
            'url' => $path !== null ? PublicMediaController::url($path) : $value,
            'path' => $path,
            'source_url' => $sourceUrl,
        ];
    }
}
