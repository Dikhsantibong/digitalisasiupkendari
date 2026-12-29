<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesPengusahaanUl;
use App\Http\Controllers\Controller;
use App\Models\K3PengusahaanJamKerja;
use App\Models\K3PengusahaanJamKerjaBulanan;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Reports\UlReportScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PengusahaanJamKerjaBulananController extends Controller
{
    use AuthorizesFieldInput, ResolvesPengusahaanUl;

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::K3PengusahaanView, PermissionName::K3PengusahaanInput), 403);

        [$induk, $options, $ulLabel] = $this->resolvePengusahaanUl($request, $user, forbidForeign: true);

        $now = Carbon::now();
        $month = max(1, min(12, (int) ($request->integer('month') ?: $now->month)));
        $year = (int) ($request->integer('year') ?: $now->year);

        [$record, $detailRecord, $prevRecord, $history] = UlReportScope::run($induk, function () use ($induk, $year, $month): array {
            $record = UlReportScope::first(K3PengusahaanJamKerjaBulanan::query()
                ->where('unit_id', $induk->id)
                ->where('year', $year)
                ->where('month', $month)
            );

            $detailRecord = UlReportScope::first(K3PengusahaanJamKerja::query()
                ->where('unit_id', $induk->id)
                ->where('year', $year)
                ->where('month', $month)
            );

            $prevDate = Carbon::createFromDate($year, $month, 1)->subMonth();
            $prevRecord = UlReportScope::first(K3PengusahaanJamKerjaBulanan::query()
                ->where('unit_id', $induk->id)
                ->where('year', $prevDate->year)
                ->where('month', $prevDate->month)
            );

            $history = K3PengusahaanJamKerjaBulanan::query()
                ->where('unit_id', $induk->id)
                ->selectRaw('year, month, SUM(jam_kerja_komulatif_bulan_ini) as jam_kerja_komulatif_bulan_ini, MAX(updated_at) as last_updated')
                ->groupBy('year', 'month')
                ->orderByDesc('year')
                ->orderByDesc('month')
                ->limit(12)
                ->get()
                ->map(fn (K3PengusahaanJamKerjaBulanan $r): array => [
                    'year' => (int) $r->year,
                    'month' => (int) $r->month,
                    'jam_kerja_komulatif_bulan_ini' => (float) $r->jam_kerja_komulatif_bulan_ini,
                    'updated_at' => $r->getAttribute('last_updated') ? Carbon::parse((string) $r->getAttribute('last_updated'))->format('Y-m-d H:i') : null,
                ])
                ->all();

            return [$record, $detailRecord, $prevRecord, $history];
        });

        $komulatifLalu = $prevRecord ? (float) $prevRecord->jam_kerja_komulatif_bulan_ini : null;

        return Inertia::render('pengusahaan/k3/jam-kerja-bulanan/index', [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'options' => [
                'units' => $options->all(),
                'years' => range($now->year - 3, $now->year + 1),
            ],
            'record' => $record ? $record->toArray() : $this->buildDefaultData($induk, $year, $month, $detailRecord, $komulatifLalu),
            'has_saved' => $record !== null,
            'has_detail_record' => $detailRecord !== null,
            'komulatif_lalu_suggested' => $komulatifLalu,
            'history' => $history,
            'can_write' => $this->allowsFieldInput($user, PermissionName::K3PengusahaanWrite, PermissionName::K3PengusahaanInput),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::K3PengusahaanWrite, PermissionName::K3PengusahaanInput), 403);

        [$induk, , $ulLabel] = $this->resolvePengusahaanUl($request, $user, requireParam: true);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'no_dokumen' => ['nullable', 'string', 'max:100'],
            'tgl_berlaku' => ['nullable', 'string', 'max:100'],
            'revisi' => ['nullable', 'string', 'max:50'],
            'halaman' => ['nullable', 'string', 'max:50'],
            'jam_kerja_komulatif_bulan_lalu' => ['nullable', 'numeric', 'min:0'],
            'karyawan_tetap' => ['nullable', 'integer', 'min:0'],
            'karyawan_tetap_shift' => ['nullable', 'integer', 'min:0'],
            'karyawan_tidak_tetap' => ['nullable', 'integer', 'min:0'],
            'karyawan_tidak_tetap_shift' => ['nullable', 'integer', 'min:0'],
            'hari_kerja' => ['nullable', 'integer', 'min:0'],
            'jam_kerja_standart_karyawan' => ['nullable', 'numeric', 'min:0'],
            'jam_kerja_lembur_karyawan' => ['nullable', 'numeric', 'min:0'],
            'jam_absensi_karyawan' => ['nullable', 'numeric', 'min:0'],
            'catatan' => ['nullable', 'string', 'max:3000'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $computed = K3PengusahaanJamKerjaBulanan::computeRows($validated);
        $otherIds = $this->otherUlUnitIds($induk);

        DB::transaction(function () use ($induk, $otherIds, $year, $month, $validated, $computed, $user): void {
            K3PengusahaanJamKerjaBulanan::query()->updateOrCreate(
                [
                    'unit_id' => $induk->id,
                    'year' => $year,
                    'month' => $month,
                ],
                array_merge($validated, $computed, [
                    'unit_id' => $induk->id,
                    'input_by' => $user->id,
                ])
            );

            $this->cleanupSiblingUnitRows(K3PengusahaanJamKerjaBulanan::class, $otherIds, [
                'year' => $year,
                'month' => $month,
            ]);
        });

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan Laporan Bulanan Jumlah Jam Kerja Karyawan {$ulLabel} {$month}/{$year}",
            $induk,
            unit: $induk->id,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Laporan Bulanan Jumlah Jam Kerja Karyawan berhasil disimpan.',
        ]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDefaultData(
        Unit $unit,
        int $year,
        int $month,
        ?K3PengusahaanJamKerja $detailRecord,
        ?float $komulatifLalu
    ): array {
        if ($detailRecord) {
            $data = [
                'unit_id' => $unit->id,
                'year' => $year,
                'month' => $month,
                'no_dokumen' => 'FMZ-08.4.4.11',
                'tgl_berlaku' => '15 Okt 2014',
                'revisi' => '0.0',
                'halaman' => '1 dari 1',
                'jam_kerja_komulatif_bulan_lalu' => $komulatifLalu ?? 10020.0,
                'karyawan_tetap' => $detailRecord->karyawan_tetap,
                'karyawan_tetap_shift' => $detailRecord->karyawan_tetap_shift,
                'karyawan_tidak_tetap' => $detailRecord->karyawan_tidak_tetap,
                'karyawan_tidak_tetap_shift' => $detailRecord->karyawan_tidak_tetap_shift,
                'hari_kerja' => $detailRecord->hari_tetap ?: 22,
                'jam_kerja_standart_karyawan' => $detailRecord->total_jam_kerja_orang,
                'jam_kerja_lembur_karyawan' => $detailRecord->total_lembur,
                'jam_absensi_karyawan' => $detailRecord->total_absensi_jam,
                'catatan' => '',
            ];
        } else {
            $data = [
                'unit_id' => $unit->id,
                'year' => $year,
                'month' => $month,
                'no_dokumen' => 'FMZ-08.4.4.11',
                'tgl_berlaku' => '15 Okt 2014',
                'revisi' => '0.0',
                'halaman' => '1 dari 1',
                'jam_kerja_komulatif_bulan_lalu' => $komulatifLalu ?? 10020.0,
                'karyawan_tetap' => 7,
                'karyawan_tetap_shift' => 0,
                'karyawan_tidak_tetap' => 29,
                'karyawan_tidak_tetap_shift' => 12,
                'hari_kerja' => 22,
                'jam_kerja_standart_karyawan' => 9312.0,
                'jam_kerja_lembur_karyawan' => 732.0,
                'jam_absensi_karyawan' => 24.0,
                'catatan' => '',
            ];
        }

        return array_merge($data, K3PengusahaanJamKerjaBulanan::computeRows($data));
    }
}
