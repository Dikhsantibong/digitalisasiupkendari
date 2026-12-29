<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesPengusahaanUl;
use App\Http\Controllers\Controller;
use App\Models\K3PengusahaanJamKerja;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Reports\UlReportScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PengusahaanJamKerjaController extends Controller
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

        [$record, $history] = UlReportScope::run($induk, function () use ($induk, $year, $month): array {
            $record = UlReportScope::first(K3PengusahaanJamKerja::query()
                ->where('unit_id', $induk->id)
                ->where('year', $year)
                ->where('month', $month)
            );

            $history = K3PengusahaanJamKerja::query()
                ->where('unit_id', $induk->id)
                ->selectRaw('year, month, SUM(total_jam_kerja_seluruh) as total_jam_kerja_seluruh, MAX(updated_at) as last_updated')
                ->groupBy('year', 'month')
                ->orderByDesc('year')
                ->orderByDesc('month')
                ->limit(12)
                ->get()
                ->map(fn (K3PengusahaanJamKerja $r): array => [
                    'year' => (int) $r->year,
                    'month' => (int) $r->month,
                    'total_jam_kerja_seluruh' => (float) $r->total_jam_kerja_seluruh,
                    'updated_at' => $r->getAttribute('last_updated') ? Carbon::parse((string) $r->getAttribute('last_updated'))->format('Y-m-d H:i') : null,
                ])
                ->all();

            return [$record, $history];
        });

        return Inertia::render('pengusahaan/k3/jam-kerja/index', [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'options' => [
                'units' => $options->all(),
                'years' => range($now->year - 3, $now->year + 1),
            ],
            'record' => $record ? $record->toArray() : $this->defaultData($induk, $year, $month),
            'has_saved' => $record !== null,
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
            'karyawan_tetap' => ['nullable', 'integer', 'min:0'],
            'karyawan_tetap_shift' => ['nullable', 'integer', 'min:0'],
            'karyawan_tidak_tetap' => ['nullable', 'integer', 'min:0'],
            'karyawan_tidak_tetap_shift' => ['nullable', 'integer', 'min:0'],
            'hari_tetap' => ['nullable', 'integer', 'min:0'],
            'jam_tetap' => ['nullable', 'numeric', 'min:0'],
            'lembur_tetap' => ['nullable', 'numeric', 'min:0'],
            'hari_tetap_shift' => ['nullable', 'integer', 'min:0'],
            'jam_tetap_shift' => ['nullable', 'numeric', 'min:0'],
            'lembur_tetap_shift' => ['nullable', 'numeric', 'min:0'],
            'hari_tidak_tetap' => ['nullable', 'integer', 'min:0'],
            'jam_tidak_tetap' => ['nullable', 'numeric', 'min:0'],
            'lembur_tidak_tetap' => ['nullable', 'numeric', 'min:0'],
            'hari_tidak_tetap_shift' => ['nullable', 'integer', 'min:0'],
            'jam_tidak_tetap_shift' => ['nullable', 'numeric', 'min:0'],
            'lembur_tidak_tetap_shift' => ['nullable', 'numeric', 'min:0'],
            'cuti_orang' => ['nullable', 'integer', 'min:0'],
            'cuti_hari' => ['nullable', 'integer', 'min:0'],
            'cuti_jam' => ['nullable', 'numeric', 'min:0'],
            'ijin_orang' => ['nullable', 'integer', 'min:0'],
            'ijin_hari' => ['nullable', 'integer', 'min:0'],
            'ijin_jam' => ['nullable', 'numeric', 'min:0'],
            'sakit_orang' => ['nullable', 'integer', 'min:0'],
            'sakit_hari' => ['nullable', 'integer', 'min:0'],
            'sakit_jam' => ['nullable', 'numeric', 'min:0'],
            'catatan' => ['nullable', 'string', 'max:3000'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $totals = K3PengusahaanJamKerja::computeTotals($validated);
        $otherIds = $this->otherUlUnitIds($induk);

        DB::transaction(function () use ($induk, $otherIds, $year, $month, $validated, $totals, $user): void {
            K3PengusahaanJamKerja::query()->updateOrCreate(
                [
                    'unit_id' => $induk->id,
                    'year' => $year,
                    'month' => $month,
                ],
                array_merge($validated, $totals, [
                    'unit_id' => $induk->id,
                    'input_by' => $user->id,
                ])
            );

            $this->cleanupSiblingUnitRows(K3PengusahaanJamKerja::class, $otherIds, [
                'year' => $year,
                'month' => $month,
            ]);
        });

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan Laporan Hari Kerja dan Jam Kerja Karyawan {$ulLabel} {$month}/{$year}",
            $induk,
            unit: $induk->id,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Laporan Hari Kerja dan Jam Kerja Karyawan berhasil disimpan.',
        ]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultData(Unit $unit, int $year, int $month): array
    {
        $daysInMonth = Carbon::createFromDate($year, $month, 1)->daysInMonth;

        $data = [
            'unit_id' => $unit->id,
            'year' => $year,
            'month' => $month,
            'no_dokumen' => 'FMZ-08.4.4.10',
            'tgl_berlaku' => '15 Okt 2014',
            'revisi' => '0.0',
            'halaman' => '1 dari 1',
            'karyawan_tetap' => 7,
            'karyawan_tetap_shift' => 0,
            'karyawan_tidak_tetap' => 29,
            'karyawan_tidak_tetap_shift' => 12,
            'hari_tetap' => 22,
            'jam_tetap' => 8,
            'lembur_tetap' => 0,
            'hari_tetap_shift' => 0,
            'jam_tetap_shift' => 8,
            'lembur_tetap_shift' => 0,
            'hari_tidak_tetap' => 22,
            'jam_tidak_tetap' => 8,
            'lembur_tidak_tetap' => 0,
            'hari_tidak_tetap_shift' => $daysInMonth,
            'jam_tidak_tetap_shift' => 8,
            'lembur_tidak_tetap_shift' => 732,
            'cuti_orang' => 0,
            'cuti_hari' => 0,
            'cuti_jam' => 0,
            'ijin_orang' => 1,
            'ijin_hari' => 1,
            'ijin_jam' => 8,
            'sakit_orang' => 2,
            'sakit_hari' => 2,
            'sakit_jam' => 16,
            'catatan' => '',
        ];

        return array_merge($data, K3PengusahaanJamKerja::computeTotals($data));
    }
}
