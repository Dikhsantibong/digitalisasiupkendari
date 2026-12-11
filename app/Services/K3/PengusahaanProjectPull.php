<?php

namespace App\Services\K3;

use App\Enums\AccidentCategory;
use App\Http\Controllers\K3\EmergencyFacilityCheckController;
use App\Models\AccidentReport;
use App\Models\FireExtinguisher;
use App\Models\FireExtinguisherCheck;
use App\Models\Inspection;
use App\Models\InspectionChecklist;
use App\Models\K3CctvList;
use App\Models\K3EmergencyFacilityCheck;
use App\Models\K3FireAlarmInspection;
use App\Models\K3HydrantInspection;
use App\Models\K3MetodePengujianPeralatan;
use App\Models\K3PengusahaanPemeriksaanP3k;
use App\Models\K3RambuInspection;
use App\Models\P3kBox;
use App\Models\PatrolLocation;
use App\Models\SecurityPatrol;
use App\Models\Unit;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * "Tarik dari Input K3" for the Akses 2 — Pengusahaan K3 input sheets (user,
 * 2026-12-11): reads the matching Input Project K3 of the same unit & month
 * and returns it in exactly the shape the Pengusahaan page already uses
 * (`record.items` / `rows` of its controller, dates as dd/mm/yyyy), so the
 * page only drops it into its form. Nothing is saved here — the user adjusts
 * the sheet and saves it with the page's own Simpan.
 *
 * Keys = the Pengusahaan page folder. Pages without a project counterpart
 * (APAT, Apel Keamanan, Buku Tamu, Jam Kerja, Time Frame, Alat Tanggap
 * Darurat, Inventaris APD, Sertifikat, Evaluasi Pengujian) are not listed.
 *
 * @phpstan-type Pull array{source: string, count: int, items: list<array<string, mixed>>, header: array<string, mixed>}
 */
class PengusahaanProjectPull
{
    /** Page key => the Input K3 page it pulls from (shown on the button / toast). */
    public const SOURCES = [
        'apar-apab' => 'Inspeksi APAR',
        'hydrant' => 'Inspeksi Hydrant',
        'fire-alarm' => 'Inspeksi Fire Alarm',
        'inspeksi-rambu' => 'Inspeksi Rambu K3',
        'laporan-cctv' => 'Daftar CCTV',
        'emergency-facility' => 'Pemeriksaan Emergency Facility',
        'kecelakaan-instalasi' => 'Kecelakaan & PAK/PAHK',
        'kecelakaan-masyarakat' => 'Kecelakaan & PAK/PAHK',
        'metode-pengujian' => 'Metode Pengujian Peralatan',
        'patrol-security' => 'Patrol Security',
        'inspeksi-tempat-kerja' => 'Inspeksi Tempat Kerja',
        'pemeriksaan-p3k' => 'Pemeriksaan Isi P3K',
    ];

    /** Words that make a checked condition "not good". */
    private const BAD = ['tidak baik', 'rusak', 'bocor', 'kurang', 'kosong', 'tidak normal', 'tidak ada', 'hilang', 'off', 'mati', 'retak', 'tersumbat', 'penyok', 'berkarat', 'lebih'];

    /**
     * The pulled sheet for a page, or null when the page has no project input.
     *
     * @return Pull|null
     */
    public function for(string $page, Unit $unit, int $year, int $month): ?array
    {
        if (! isset(self::SOURCES[$page])) {
            return null;
        }

        [$items, $header] = match ($page) {
            'apar-apab' => $this->apar($unit, $year, $month),
            'hydrant' => $this->hydrant($unit, $year, $month),
            'fire-alarm' => $this->fireAlarm($unit, $year, $month),
            'inspeksi-rambu' => $this->rambu($unit, $year, $month),
            'laporan-cctv' => $this->cctv($unit, $year, $month),
            'emergency-facility' => $this->emergencyFacility($unit, $year, $month),
            'kecelakaan-instalasi' => $this->accidents($unit, $year, $month, AccidentCategory::Instalasi),
            'kecelakaan-masyarakat' => $this->accidents($unit, $year, $month, AccidentCategory::Masyarakat),
            'metode-pengujian' => $this->metodePengujian($unit, $year, $month),
            'patrol-security' => $this->patrol($unit, $year, $month),
            'inspeksi-tempat-kerja' => $this->tempatKerja($unit, $year, $month),
            'pemeriksaan-p3k' => $this->p3k($unit, $year, $month),
        };

        return [
            'source' => self::SOURCES[$page],
            // Kecelakaan: a month reported only as "nihil" is pulled data too.
            'count' => (int) ($header['reports'] ?? count($items)),
            'items' => $items,
            'header' => $header,
        ];
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, mixed>} */
    private function apar(Unit $unit, int $year, int $month): array
    {
        $checks = FireExtinguisherCheck::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->get()->keyBy('fire_extinguisher_id');

        if ($checks->isEmpty()) {
            return [[], []];
        }

        $extinguishers = FireExtinguisher::query()
            ->where('unit_id', $unit->id)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $checks->keys()))
            ->orderBy('sort_order')->orderBy('location')
            ->get();

        $items = [];
        foreach ($extinguishers->values() as $idx => $ext) {
            $check = $checks->get($ext->id);
            $keterangan = trim((string) ($check?->keterangan ?? ''));

            if ($check?->exp_date !== null) {
                $exp = 'Exp '.$check->exp_date->format('d/m/Y');
                $keterangan = $keterangan === '' ? $exp : $keterangan.' · '.$exp;
            }

            $items[] = [
                'id' => null,
                'no_urut' => $idx + 1,
                'no_rfid' => $ext->rfid ?? '',
                'lokasi' => $ext->location ?: $unit->name,
                'tgl_periksa' => $this->dmy($check?->tgl_periksa),
                'merk_apar' => $ext->merk ?? '',
                'jenis_apar' => $ext->jenis ?? '',
                'berat_kg' => $ext->berat_kg !== null ? (float) $ext->berat_kg : null,
                'kondisi_tabung' => $this->lower($check?->kondisi_tabung, 'baik'),
                'kondisi_nozzle_selang' => $this->lower($check?->kondisi_nozzle, 'baik'),
                'indikator_tekanan' => $this->pressure($check?->indikator_tekanan),
                'kondisi_pin_segel' => $this->lower($check?->kondisi_pin_segel, 'baik'),
                'keterangan' => $check === null ? 'Belum diperiksa di Input K3' : $keterangan,
                'sort_order' => $idx,
            ];
        }

        return [$items, []];
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, mixed>} */
    private function hydrant(Unit $unit, int $year, int $month): array
    {
        $rows = K3HydrantInspection::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('sort_order')->orderBy('no_urut')->get();

        $items = $rows->values()->map(function (K3HydrantInspection $row, int $idx): array {
            $tekanan = trim((string) $row->tekanan);
            $notes = array_filter([
                $tekanan !== '' && ! in_array(Str::lower($tekanan), ['baik', 'kurang', 'tidak ada'], true) ? 'Tekanan '.$tekanan : null,
                trim((string) $row->keterangan) ?: null,
            ]);

            return [
                'id' => null,
                'no_urut' => $idx + 1,
                'lokasi' => trim(implode(' — ', array_filter([$row->lokasi, $row->jenis]))) ?: '-',
                'tanggal_periksa' => $this->dmy($row->tanggal),
                'hose' => $this->normalWord($row->hose),
                'nozzle' => $this->normalWord($row->nozzle),
                'box_hydrant' => $this->goodWord($row->box),
                'kondisi_tekanan_air' => $this->isBad($tekanan) ? 'Kurang' : ($tekanan === '' ? 'Baik' : (in_array($tekanan, ['Baik', 'Kurang', 'Tidak Ada'], true) ? $tekanan : 'Baik')),
                'keterangan' => implode(' · ', $notes),
                'sort_order' => $idx,
            ];
        })->all();

        return [$items, ['tanggal_periksa' => $this->dmy($rows->pluck('tanggal')->filter()->first())]];
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, mixed>} */
    private function fireAlarm(Unit $unit, int $year, int $month): array
    {
        $rows = K3FireAlarmInspection::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('sort_order')->orderBy('no_urut')->get();

        $items = $rows->values()->map(fn (K3FireAlarmInspection $row, int $idx): array => [
            'id' => null,
            'no_urut' => $idx + 1,
            'lokasi' => $row->lokasi ?: '-',
            'tanggal_periksa' => $this->dmy($row->tanggal_periksa),
            'kondisi' => $row->kondisi ?: 'Baik',
            'panel_indikator' => $row->panel_indikator ?: 'Normal',
            'keterangan' => $row->keterangan ?? '',
            'sort_order' => $idx,
        ])->all();

        return [$items, ['tanggal_periksa' => $this->dmy($rows->pluck('tanggal_periksa')->filter()->first())]];
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, mixed>} */
    private function rambu(Unit $unit, int $year, int $month): array
    {
        $rows = K3RambuInspection::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('sort_order')->orderBy('no_urut')->get();

        $items = $rows->values()->map(function (K3RambuInspection $row, int $idx): array {
            $kondisi = trim((string) $row->kondisi);

            return [
                'id' => null,
                'no_id' => $idx + 1,
                'rambu_k3' => $row->rambu ?: '-',
                'lokasi' => $row->lokasi ?: '-',
                'tingkat_pelanggaran' => $this->isBad($kondisi) ? 'Ringan' : 'Nihil',
                'keterangan' => trim((string) $row->keterangan) !== '' ? (string) $row->keterangan : 'Perhatian',
                'sort_order' => $idx,
            ];
        })->all();

        return [$items, []];
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, mixed>} */
    private function cctv(Unit $unit, int $year, int $month): array
    {
        $rows = K3CctvList::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('sort_order')->orderBy('no_urut')->get();

        $items = $rows->values()->map(function (K3CctvList $row, int $idx): array {
            $status = Str::lower(trim((string) $row->status));
            $off = in_array($status, ['off', 'mati', 'rusak', 'tidak aktif'], true);

            return [
                'id' => null,
                'no_urut' => $idx + 1,
                'tanggal' => $this->dmy($row->tanggal),
                'lokasi_cctv' => trim(implode(' — ', array_filter([$row->no_cctv, $row->titik_lokasi]))) ?: '-',
                'waktu_pantau' => 'Setiap Saat',
                'kondisi_pantau' => $off ? 'Offline' : 'Aman',
                'keterangan' => $row->keterangan ?? '',
                'sort_order' => $idx,
            ];
        })->all();

        return [$items, []];
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, mixed>} */
    private function emergencyFacility(Unit $unit, int $year, int $month): array
    {
        $saved = K3EmergencyFacilityCheck::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('sort_order')->get();

        $rows = $saved->isNotEmpty()
            ? $saved->map(fn (K3EmergencyFacilityCheck $r): array => [
                'grup' => $r->grup, 'nama_peralatan' => $r->nama_peralatan,
                'jml_total' => (int) $r->jml_total, 'jml_ready' => (int) $r->jml_ready, 'jml_not_ready' => (int) $r->jml_not_ready,
                'lokasi' => $r->lokasi ?? '', 'kendala' => $r->kendala ?? '', 'tindak_lanjut' => $r->tindak_lanjut ?? '',
            ])->all()
            : app(K3EmergencyFacilityAuto::class)->fill($unit, $month, $year, EmergencyFacilityCheckController::defaultRowsForUnit($unit));

        if ($saved->isEmpty() && collect($rows)->sum(fn (array $r): int => (int) $r['jml_total']) === 0) {
            return [[], []];
        }

        $items = collect($rows)->values()->map(function (array $r, int $idx): array {
            $total = (int) $r['jml_total'];
            $ready = (int) $r['jml_ready'];

            return [
                'id' => null,
                'grup' => (string) $r['grup'],
                'no_urut' => $idx + 1,
                'nama_peralatan' => (string) $r['nama_peralatan'],
                'jml_total' => (string) $total,
                'jml_ready' => (string) $ready,
                'jml_not_ready' => (string) max(0, $total - $ready),
                'persen_kesiapan' => $total > 0 ? round($ready / $total * 100).'%' : '-',
                'lokasi' => (string) ($r['lokasi'] ?? ''),
                'kendala' => (string) ($r['kendala'] ?? ''),
                'tindak_lanjut' => (string) ($r['tindak_lanjut'] ?? ''),
                'sort_order' => $idx,
            ];
        })->all();

        return [$items, []];
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, mixed>} */
    private function accidents(Unit $unit, int $year, int $month, AccidentCategory $category): array
    {
        $reports = AccidentReport::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->where('category', $category->value)
            ->orderBy('incident_date')->orderBy('id')->get();

        if ($reports->isEmpty()) {
            return [[], []];
        }

        $cases = $reports->reject(fn (AccidentReport $r): bool => (bool) $r->is_nihil)->values();

        $items = $cases->map(fn (AccidentReport $r, int $idx): array => [
            'id' => null,
            'no_urut' => $idx + 1,
            'tanggal_kejadian' => $this->dmy($r->incident_date),
            'fungsi' => $r->fungsi ?? '',
            'lokasi_kejadian' => $r->lokasi ?? '',
            'luka_ringan' => (int) $r->luka_ringan,
            'luka_berat' => (int) $r->luka_berat,
            'meninggal' => (int) $r->meninggal,
            'kerugian_material' => (float) ($r->kerugian_material ?? 0),
            'keterangan' => $r->keterangan ?? '',
        ])->all();

        return [$items, ['is_nihil' => $items === [], 'reports' => $reports->count()]];
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, mixed>} */
    private function metodePengujian(Unit $unit, int $year, int $month): array
    {
        $rows = K3MetodePengujianPeralatan::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('sort_order')->orderBy('id')->get();

        $items = $rows->values()->map(fn (K3MetodePengujianPeralatan $r, int $idx): array => [
            'id' => null,
            'no_urut' => (string) ($r->no_urut ?: $idx + 1),
            'nama_peralatan' => $r->nama_peralatan ?? '',
            'no_pengesahan' => $r->no_pengesahan ?: '-',
            'nama_kategori_alat' => $r->nama_kategori_alat ?: '-',
            'uji_visual' => $r->uji_visual ?: '-',
            'uji_fungsi' => $r->uji_fungsi ?: '-',
            'uji_beban' => $r->uji_beban ?: '-',
            'uji_hydro' => $r->uji_hydro ?: '-',
            'ndt' => $r->ndt ?: '-',
            'uji_ultrasonic_thickness' => $r->uji_ultrasonic_thickness ?: '-',
            'uji_ketahanan' => $r->uji_ketahanan ?: '-',
            'sertifikasi_terakhir' => $r->sertifikasi_terakhir ?: '-',
            'sertifikasi_ulang' => $r->sertifikasi_ulang ?: '-',
            'keterangan' => $r->keterangan ?? '',
            'sort_order' => $idx,
        ])->all();

        return [$items, []];
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, mixed>} */
    private function patrol(Unit $unit, int $year, int $month): array
    {
        $start = Carbon::createFromDate($year, $month, 1)->startOfDay();
        $daysInMonth = $start->daysInMonth;

        $patrols = SecurityPatrol::query()
            ->where('unit_id', $unit->id)
            ->whereBetween('patrol_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
            ->get(['patrol_date', 'patrol_location_id', 'total_scan']);

        if ($patrols->isEmpty()) {
            return [[], []];
        }

        $locations = PatrolLocation::query()
            ->where('unit_id', $unit->id)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $patrols->pluck('patrol_location_id')->unique()))
            ->orderBy('sort_order')->orderBy('code')->get();

        $items = $locations->values()->map(function (PatrolLocation $loc, int $idx) use ($patrols, $daysInMonth): array {
            $scans = [];
            for ($d = 1; $d <= $daysInMonth; $d++) {
                $scans[(string) $d] = 0;
            }

            foreach ($patrols->where('patrol_location_id', $loc->id) as $patrol) {
                $day = (string) $patrol->patrol_date->day;
                $scans[$day] += (int) $patrol->total_scan;
            }

            return [
                'id' => null,
                'lokasi_kode' => $loc->code,
                'lokasi_nama' => $loc->name ?: $loc->code,
                'scans' => $scans,
                'total' => array_sum($scans),
                'persentase' => 0.0,
                'sort_order' => $idx,
            ];
        })->all();

        return [$items, []];
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, mixed>} */
    private function tempatKerja(Unit $unit, int $year, int $month): array
    {
        $inspection = $this->inspection($unit, $year, $month, 'tempat-kerja');

        if ($inspection === null || $inspection->results->isEmpty()) {
            return [[], []];
        }

        $texts = $this->checklistTexts($unit, 'tempat-kerja');
        $counters = [];
        $items = [];

        foreach ($inspection->results->sortBy('sort_order')->values() as $idx => $result) {
            $full = $texts[(string) $result->item_ref] ?? (string) $result->item_ref;
            $parts = explode(' — ', $full, 2);
            $category = count($parts) === 2 ? trim($parts[0]) : 'UMUM';
            $counters[$category] = ($counters[$category] ?? 0) + 1;

            $items[] = [
                'id' => null,
                'category' => $category,
                'no_urut' => $counters[$category],
                'item' => count($parts) === 2 ? trim($parts[1]) : trim($full),
                'status' => $this->ynStatus($result->kondisi),
                'comment' => trim(implode(' · ', array_filter([$result->catatan, $result->tindak_lanjut]))),
                'sort_order' => $idx,
            ];
        }

        $team = $this->team($inspection->inspector_team);

        return [$items, [
            'tanggal_inspeksi' => $this->dmy($inspection->inspection_date),
            'tim_inspektur' => implode(', ', $team),
            'ketua_tim' => $inspection->ketua_tim ?? '',
            'inspektur' => implode(', ', array_values(array_diff($team, [$inspection->ketua_tim]))),
            'catatan' => $inspection->keterangan ?? '',
        ]];
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, mixed>} */
    private function p3k(Unit $unit, int $year, int $month): array
    {
        $inspection = $this->inspection($unit, $year, $month, 'isi-p3k');

        if ($inspection === null || $inspection->results->isEmpty()) {
            return [[], []];
        }

        $boxes = P3kBox::query()->where('unit_id', $unit->id)
            ->orderBy('sort_order')->orderBy('code')->get();
        $locationOf = $boxes->mapWithKeys(fn (P3kBox $b): array => [$b->code => $b->location ?: $b->code]);
        $locations = $boxes->where('is_active', true)->map(fn (P3kBox $b): string => $b->location ?: $b->code)->values()->all()
            ?: K3PengusahaanPemeriksaanP3k::DEFAULT_LOCATIONS;

        $texts = $this->checklistTexts($unit, 'isi-p3k');
        $items = [];

        foreach ($inspection->results->sortBy('sort_order')->values() as $idx => $result) {
            $counts = [];
            foreach ($locations as $location) {
                $counts[$location] = null;
            }

            foreach ((array) json_decode((string) $result->nilai, true) as $code => $value) {
                $location = $locationOf[$code] ?? (string) $code;
                $counts[$location] = is_numeric($value) ? (int) $value : null;
            }

            $items[] = [
                'id' => null,
                'no_urut' => $idx + 1,
                'nama_isi' => $texts[(string) $result->item_ref] ?? (string) $result->item_ref,
                'standar_jumlah' => $idx === 0 ? 20 : ($idx <= 4 ? 2 : 1),
                'satuan' => 'buah',
                'kondisi_lokasi' => $counts,
                'keterangan' => trim(implode(' · ', array_filter([$result->catatan, $result->tindak_lanjut]))),
                'sort_order' => $idx,
            ];
        }

        $allLocations = array_values(array_unique(array_merge($locations, ...array_map(fn (array $i): array => array_keys($i['kondisi_lokasi']), $items))));

        return [$items, ['locations' => $allLocations, 'catatan' => $inspection->keterangan ?? '']];
    }

    private function inspection(Unit $unit, int $year, int $month, string $formCode): ?Inspection
    {
        return Inspection::query()->with('results')
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->where('form_code', $formCode)->first();
    }

    /**
     * Checklist text by id and by text: results store either (seeded rows keep the id).
     *
     * @return array<string, string>
     */
    private function checklistTexts(Unit $unit, string $formCode): array
    {
        return InspectionChecklist::query()->where('unit_id', $unit->id)->where('form_code', $formCode)
            ->get(['id', 'item_text'])
            ->mapWithKeys(fn (InspectionChecklist $c): array => [(string) $c->id => (string) $c->item_text])
            ->all();
    }

    /** @return list<string> */
    private function team(mixed $team): array
    {
        $list = is_array($team) ? $team : (json_decode((string) $team, true) ?? array_filter(array_map('trim', explode(',', (string) $team))));

        return array_values(array_filter(array_map(fn (mixed $n): string => trim((string) $n), (array) $list)));
    }

    private function ynStatus(?string $kondisi): ?string
    {
        $value = Str::lower(trim((string) $kondisi));

        return match (true) {
            $value === '' => null,
            in_array($value, ['y', 'ya', 'ada', 'baik', 'sesuai', 'ok'], true) => 'Y',
            in_array($value, ['na', 'n/a', '-', 'tidak berlaku'], true) => 'NA',
            default => 'N',
        };
    }

    private function dmy(mixed $date): string
    {
        if ($date instanceof CarbonInterface) {
            return $date->format('d/m/Y');
        }

        $value = trim((string) $date);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m) === 1) {
            return "{$m[3]}/{$m[2]}/{$m[1]}";
        }

        return $value;
    }

    private function isBad(?string $value): bool
    {
        $value = Str::lower(trim((string) $value));

        return $value !== '' && Str::contains($value, self::BAD);
    }

    private function lower(?string $value, string $fallback): string
    {
        $value = Str::lower(trim((string) $value));

        return $value === '' || $value === 'normal' ? $fallback : $value;
    }

    private function pressure(?string $value): string
    {
        $value = Str::lower(trim((string) $value));

        return match (true) {
            $value === '' || in_array($value, ['normal', 'ok', 'baik', 'hijau'], true) => 'ok',
            Str::contains($value, ['kurang', 'rendah', 'merah']) => 'kurang',
            Str::contains($value, ['lebih', 'tinggi']) => 'lebih',
            default => $value,
        };
    }

    /** Hydrant hose / nozzle: the sheet says "Normal" for a good item. */
    private function normalWord(?string $value): string
    {
        $value = trim((string) $value);

        return $value === '' || in_array(Str::lower($value), ['baik', 'normal', 'ok'], true) ? 'Normal' : Str::title($value);
    }

    private function goodWord(?string $value): string
    {
        $value = trim((string) $value);

        return $value === '' || in_array(Str::lower($value), ['baik', 'normal', 'ok'], true) ? 'Baik' : Str::title($value);
    }
}
